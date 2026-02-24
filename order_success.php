<?php
session_start();

$orderId = (int)($_GET['order_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Success</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center" style="min-height: 100vh;">
<div class="container">
    <div class="card border-0 shadow-sm mx-auto" style="max-width: 600px;">
        <div class="card-body text-center p-5">
            <h1 class="h3 mb-3">Thank you! Your order is confirmed.</h1>
            <p class="text-muted mb-4">Order ID: <strong>#<?php echo $orderId; ?></strong></p>
            <a href="product.php" class="btn btn-primary">Continue Shopping</a>
        </div>
    </div>
</div>
</body>
</html>
