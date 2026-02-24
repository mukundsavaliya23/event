<?php
session_start();

require_once 'classes/Database.php';
require_once 'classes/Cart.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: checkout.php');
    exit;
}

$items = $_SESSION['checkout_items'] ?? [];
if (empty($items)) {
    $_SESSION['place_order_error'] = 'Your cart is empty.';
    header('Location: checkout.php');
    exit;
}

$customerName = trim((string)($_POST['customer_name'] ?? ''));
$customerEmail = trim((string)($_POST['customer_email'] ?? ''));
$customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
$shippingAddress = trim((string)($_POST['shipping_address'] ?? ''));

if ($customerName === '' || $customerEmail === '' || $customerPhone === '' || $shippingAddress === '') {
    $_SESSION['place_order_error'] = 'Please fill all checkout fields.';
    header('Location: checkout.php');
    exit;
}

if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['place_order_error'] = 'Invalid email address.';
    header('Location: checkout.php');
    exit;
}

function getTableColumns(mysqli $conn, string $table): array
{
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM `{$table}`");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $columns[] = (string)($row['Field'] ?? '');
        }
    }

    return $columns;
}

function pickColumn(array $columns, array $candidates): ?string
{
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }

    return null;
}

function bindDynamicParams(mysqli_stmt $stmt, string $types, array $values): bool
{
    $refs = [];
    $params = array_merge([$types], $values);

    foreach ($params as $key => $value) {
        $refs[$key] = &$params[$key];
    }

    return call_user_func_array([$stmt, 'bind_param'], $refs);
}

$db = new Database();
$conn = $db->conn;
$cart = new Cart($conn);

$totalAmount = 0.0;
foreach ($items as $item) {
    $totalAmount += (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 1);
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_name VARCHAR(120) NOT NULL,
        customer_email VARCHAR(150) NOT NULL,
        customer_phone VARCHAR(30) NOT NULL,
        shipping_address TEXT NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        order_status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        product_id INT NOT NULL,
        product_name VARCHAR(150) NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(10,2) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(order_id)
    )"
);

$orderColumns = getTableColumns($conn, 'orders');
$itemColumns = getTableColumns($conn, 'order_items');

$orderFieldMap = [
    'customer_name' => pickColumn($orderColumns, ['customer_name', 'name', 'full_name']),
    'customer_email' => pickColumn($orderColumns, ['customer_email', 'email']),
    'customer_phone' => pickColumn($orderColumns, ['customer_phone', 'phone', 'mobile', 'contact']),
    'shipping_address' => pickColumn($orderColumns, ['shipping_address', 'address']),
    'total_amount' => pickColumn($orderColumns, ['total_amount', 'total', 'grand_total', 'amount']),
    'order_status' => pickColumn($orderColumns, ['order_status', 'status']),
    'created_at' => pickColumn($orderColumns, ['created_at', 'created', 'order_date', 'date']),
];

$itemFieldMap = [
    'order_id' => pickColumn($itemColumns, ['order_id', 'oid']),
    'product_id' => pickColumn($itemColumns, ['product_id', 'pid']),
    'product_name' => pickColumn($itemColumns, ['product_name', 'name']),
    'quantity' => pickColumn($itemColumns, ['quantity', 'qty']),
    'unit_price' => pickColumn($itemColumns, ['unit_price', 'price']),
    'created_at' => pickColumn($itemColumns, ['created_at', 'created', 'date']),
];

if (!$orderFieldMap['customer_name'] || !$orderFieldMap['total_amount']) {
    $_SESSION['place_order_error'] = 'Checkout failed: unsupported orders table schema.';
    header('Location: checkout.php');
    exit;
}

if (!$itemFieldMap['order_id'] || !$itemFieldMap['product_id'] || !$itemFieldMap['quantity']) {
    $_SESSION['place_order_error'] = 'Checkout failed: unsupported order_items table schema.';
    header('Location: checkout.php');
    exit;
}

$conn->begin_transaction();

try {
    $status = 'pending';
    $now = date('Y-m-d H:i:s');

    $orderInsertCols = [];
    $orderInsertVals = [];
    $orderTypes = '';

    $orderPairs = [
        [$orderFieldMap['customer_name'], $customerName, 's'],
        [$orderFieldMap['customer_email'], $customerEmail, 's'],
        [$orderFieldMap['customer_phone'], $customerPhone, 's'],
        [$orderFieldMap['shipping_address'], $shippingAddress, 's'],
        [$orderFieldMap['total_amount'], $totalAmount, 'd'],
        [$orderFieldMap['order_status'], $status, 's'],
        [$orderFieldMap['created_at'], $now, 's'],
    ];

    foreach ($orderPairs as $pair) {
        if ($pair[0]) {
            $orderInsertCols[] = "`{$pair[0]}`";
            $orderInsertVals[] = $pair[1];
            $orderTypes .= $pair[2];
        }
    }

    $orderSql = 'INSERT INTO orders (' . implode(', ', $orderInsertCols) . ') VALUES (' . implode(', ', array_fill(0, count($orderInsertCols), '?')) . ')';
    $orderStmt = $conn->prepare($orderSql);
    if (!$orderStmt) {
        throw new Exception('Order statement preparation failed: ' . $conn->error);
    }

    if (!bindDynamicParams($orderStmt, $orderTypes, $orderInsertVals)) {
        throw new Exception('Order bind failed: ' . $orderStmt->error);
    }

    if (!$orderStmt->execute()) {
        throw new Exception('Order insert failed: ' . $orderStmt->error);
    }

    $orderId = (int)$conn->insert_id;

    foreach ($items as $item) {
        $productId = (int)($item['id'] ?? 0);
        $productName = (string)($item['name'] ?? 'Product');
        $quantity = (int)($item['quantity'] ?? 1);
        $unitPrice = (float)($item['price'] ?? 0);

        $itemInsertCols = [];
        $itemInsertVals = [];
        $itemTypes = '';

        $itemPairs = [
            [$itemFieldMap['order_id'], $orderId, 'i'],
            [$itemFieldMap['product_id'], $productId, 'i'],
            [$itemFieldMap['product_name'], $productName, 's'],
            [$itemFieldMap['quantity'], $quantity, 'i'],
            [$itemFieldMap['unit_price'], $unitPrice, 'd'],
            [$itemFieldMap['created_at'], $now, 's'],
        ];

        foreach ($itemPairs as $pair) {
            if ($pair[0]) {
                $itemInsertCols[] = "`{$pair[0]}`";
                $itemInsertVals[] = $pair[1];
                $itemTypes .= $pair[2];
            }
        }

        $itemSql = 'INSERT INTO order_items (' . implode(', ', $itemInsertCols) . ') VALUES (' . implode(', ', array_fill(0, count($itemInsertCols), '?')) . ')';
        $itemStmt = $conn->prepare($itemSql);
        if (!$itemStmt) {
            throw new Exception('Order item statement preparation failed: ' . $conn->error);
        }

        if (!bindDynamicParams($itemStmt, $itemTypes, $itemInsertVals)) {
            throw new Exception('Order item bind failed: ' . $itemStmt->error);
        }

        if (!$itemStmt->execute()) {
            throw new Exception('Order item insert failed: ' . $itemStmt->error);
        }

        $cart->removeFromCart($productId);
    }

    $conn->commit();

    unset($_SESSION['checkout_items'], $_SESSION['checkout_total']);

    header('Location: order_success.php?order_id=' . $orderId);
    exit;
} catch (Throwable $e) {
    $conn->rollback();

    $_SESSION['place_order_error'] = 'Could not place order. Please try again. ' . $e->getMessage();
    header('Location: checkout.php');
    exit;
}
