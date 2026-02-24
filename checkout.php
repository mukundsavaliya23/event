<?php
session_start();

require_once 'classes/Database.php';
require_once 'classes/Cart.php';

$db = new Database();
$conn = $db->conn;
$cart = new Cart($conn);

function safeText($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$result = $cart->getCartItems();
$items = [];
$total = 0.0;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $productId = (int)($row['product_id'] ?? 0);
        if ($productId <= 0) {
            continue;
        }

        $productSql = "SELECT id, name, price, image FROM products WHERE id = {$productId} LIMIT 1";
        $productResult = $conn->query($productSql);
        $product = $productResult ? $productResult->fetch_assoc() : null;

        if (!$product) {
            continue;
        }

        $price = (float)$product['price'];
        $total += $price;

        $items[] = [
            'id' => (int)$product['id'],
            'name' => (string)$product['name'],
            'price' => $price,
            'image' => (string)$product['image'],
            'quantity' => 1,
        ];
    }
}

if (empty($items)) {
    header('Location: cart.php?empty=1');
    exit;
}

$_SESSION['checkout_items'] = $items;
$_SESSION['checkout_total'] = $total;

$placeOrderError = $_SESSION['place_order_error'] ?? '';
unset($_SESSION['place_order_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h3 class="mb-4">Billing Details</h3>

                    <?php if ($placeOrderError !== ''): ?>
                        <div class="alert alert-danger"><?php echo safeText($placeOrderError); ?></div>
                    <?php endif; ?>

                    <form method="post" action="place_order.php">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name</label>
                                <input name="customer_name" type="text" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input name="customer_email" type="email" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Phone</label>
                                <input name="customer_phone" type="text" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Shipping Address</label>
                                <textarea name="shipping_address" class="form-control" rows="4" required></textarea>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <a href="cart.php" class="btn btn-outline-secondary">Back to cart</a>
                            <button type="submit" class="btn btn-primary">Place Order</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h4 class="mb-3">Order Summary</h4>

                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($items as $item): ?>
                            <li class="list-group-item d-flex justify-content-between px-0">
                                <div>
                                    <div class="fw-medium"><?php echo safeText($item['name']); ?></div>
                                    <small class="text-muted">Qty: <?php echo (int)$item['quantity']; ?></small>
                                </div>
                                <span>RS.<?php echo number_format((float)$item['price'], 2); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="d-flex justify-content-between fs-5">
                        <strong>Total</strong>
                        <strong>RS.<?php echo number_format($total, 2); ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
