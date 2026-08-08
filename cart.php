<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
    header("Location: login.php");
    exit;
}

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_cart'])) {
        $updated_cart = [];
        $has_errors = false;
        $error_msg = "";
        
        foreach ($_POST['quantity'] as $cart_item_id => $quantity) {
            if (isset($_SESSION['cart'][$cart_item_id])) {
                $item = $_SESSION['cart'][$cart_item_id];
                $quantity = intval($quantity);
                
                // Validate quantity
                if ($quantity < 1 || $quantity > 10) {
                    $error_msg = "Quantity must be between 1 and 10.";
                    $has_errors = true;
                    $updated_cart[$cart_item_id] = $item;
                    continue;
                }
                
                // Update item
                $item['quantity'] = $quantity;
                $item['total_price'] = $item['price_per_day'] * $item['rental_days'] * $quantity;
                $item['deposit_amount'] = 500 * $item['rental_days'] * $quantity;
                $item['item_total'] = $item['total_price'] + $item['deposit_amount'];
                
                $updated_cart[$cart_item_id] = $item;
            }
        }
        
        $_SESSION['cart'] = $updated_cart;
        
        if ($has_errors) {
            $_SESSION['cart_error'] = $error_msg;
        } else {
            $_SESSION['cart_success'] = "Cart updated successfully!";
        }
        
        header("Location: cart.php");
        exit;
        
    } elseif (isset($_POST['remove_item'])) {
        $cart_item_id = $_POST['remove_item'];
        if (isset($_SESSION['cart'][$cart_item_id])) {
            unset($_SESSION['cart'][$cart_item_id]);
            $_SESSION['cart_success'] = "Item removed from cart.";
        }
        header("Location: cart.php");
        exit;
        
    } elseif (isset($_POST['clear_cart'])) {
        $_SESSION['cart'] = [];
        $_SESSION['cart_success'] = "Cart cleared successfully!";
        header("Location: cart.php");
        exit;
        
    } elseif (isset($_POST['checkout'])) {
        if (empty($_SESSION['cart'])) {
            $_SESSION['cart_error'] = "Your cart is empty. Please add items before checkout.";
            header("Location: cart.php");
            exit;
        }
        
        // Clear any existing direct checkout
        if (isset($_SESSION['direct_checkout'])) {
            unset($_SESSION['direct_checkout']);
        }
        
        header("Location: checkout.php");
        exit;
    }
}

// Check for messages from session
$error = isset($_SESSION['cart_error']) ? $_SESSION['cart_error'] : '';
$success = isset($_SESSION['cart_success']) ? $_SESSION['cart_success'] : '';

// Clear session messages
unset($_SESSION['cart_error'], $_SESSION['cart_success']);

// Calculate cart totals
$cart = $_SESSION['cart'];
$subtotal = 0;
$total_deposit = 0;
$total_items = 0;

foreach ($cart as $item) {
    $subtotal += $item['total_price'];
    $total_deposit += $item['deposit_amount'];
    $total_items += $item['quantity'];
}

$total_amount = $subtotal + $total_deposit;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
        }
        
        .cart-header {
            background: #f8f9fa;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .empty-cart {
            text-align: center;
            padding: 3rem 1rem;
        }
        
        .cart-item {
            border-bottom: 1px solid #dee2e6;
            padding: 1rem 0;
        }
        
        .btn-checkout {
            background: var(--primary-color);
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
        }
        
        .btn-checkout:hover {
            background: #c19b2c;
        }
        
        .btn-remove {
            background: #dc3545;
            color: white;
            border: none;
            padding: 0.25rem 0.5rem;
            border-radius: 3px;
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<!-- Cart Header -->
<div class="cart-header">
    <div class="container">
        <h1 class="display-4 fw-bold mb-3">Shopping Cart</h1>
        <p class="lead mb-0"><?php echo $total_items; ?> item<?php echo $total_items != 1 ? 's' : ''; ?> in your cart</p>
    </div>
</div>

<div class="container">
    
    <!-- Alerts -->
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $success; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (empty($cart)): ?>
    <div class="empty-cart">
        <div class="empty-cart-icon mb-4">
            <i class="fas fa-shopping-cart fa-5x text-muted"></i>
        </div>
        <h3>Your cart is empty</h3>
        <p>Add some beautiful traditional dresses to your cart!</p>
        <a href="renting.php" class="btn btn-warning btn-lg">
            <i class="fas fa-shopping-bag me-2"></i> Browse Dresses
        </a>
    </div>
    <?php else: ?>
    
    <form method="POST" id="cartForm">
        <div class="row">
            <!-- Cart Items -->
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Cart Items</h4>
                            <button type="submit" name="update_cart" class="btn btn-warning btn-sm">
                                <i class="fas fa-sync-alt me-1"></i> Update Cart
                            </button>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <?php foreach ($cart as $cart_item_id => $item): ?>
                        <div class="cart-item">
                            <div class="row">
                                <div class="col-md-2">
                                    <img src="uploads/<?php echo htmlspecialchars($item['image']); ?>" 
                                         alt="<?php echo htmlspecialchars($item['name']); ?>"
                                         class="img-fluid rounded"
                                         onerror="this.src='assets/placeholder.jpg'">
                                </div>
                                <div class="col-md-6">
                                    <h5><?php echo htmlspecialchars($item['name']); ?></h5>
                                    <div class="mb-2">
                                        <span class="badge bg-light text-dark me-2">Size: <?php echo htmlspecialchars($item['size']); ?></span>
                                        <span class="badge bg-light text-dark"><?php echo $item['rental_days']; ?> days rental</span>
                                    </div>
                                    <div class="text-muted small mb-2">
                                        <i class="fas fa-calendar me-1"></i>
                                        <?php echo date('M d, Y', strtotime($item['start_date'])); ?> - 
                                        <?php echo date('M d, Y', strtotime($item['end_date'])); ?>
                                    </div>
                                    <div class="text-warning fw-bold">
                                        <?php echo number_format($item['price_per_day'], 2); ?> ETB/day
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <input type="number" 
                                           name="quantity[<?php echo $cart_item_id; ?>]"
                                           class="form-control"
                                           value="<?php echo $item['quantity']; ?>"
                                           min="1" max="10">
                                </div>
                                <div class="col-md-2 text-end">
                                    <div class="fw-bold mb-2">
                                        <?php echo number_format($item['item_total'], 2); ?> ETB
                                    </div>
                                    <button type="submit" 
                                            name="remove_item" 
                                            value="<?php echo $cart_item_id; ?>"
                                            class="btn btn-sm btn-danger"
                                            onclick="return confirm('Remove this item?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="card-footer">
                        <div class="d-flex justify-content-between">
                            <a href="renting.php" class="btn btn-outline-secondary">
                                <i class="fas fa-arrow-left me-2"></i> Continue Shopping
                            </a>
                            <div>
                                <button type="submit" name="clear_cart" class="btn btn-danger me-2"
                                        onclick="return confirm('Clear all items from cart?')">
                                    <i class="fas fa-trash-alt me-2"></i> Clear Cart
                                </button>
                                <button type="submit" name="checkout" class="btn btn-checkout">
                                    <i class="fas fa-credit-card me-2"></i> Proceed to Checkout
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Order Summary -->
            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">
                        <h4 class="mb-0">Order Summary</h4>
                    </div>
                    
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal (<?php echo $total_items; ?> items)</span>
                            <span><?php echo number_format($subtotal, 2); ?> ETB</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Refundable Deposit</span>
                            <span><?php echo number_format($total_deposit, 2); ?> ETB</span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between mb-3">
                            <strong>Total Amount</strong>
                            <strong class="text-success"><?php echo number_format($total_amount, 2); ?> ETB</strong>
                        </div>
                        
                        <div class="alert alert-info small">
                            <i class="fas fa-info-circle me-2"></i>
                            The deposit will be refunded after all items are returned in good condition.
                        </div>
                        
                        <button type="submit" name="checkout" class="btn btn-checkout w-100 mb-3">
                            <i class="fas fa-lock me-2"></i> Proceed to Checkout
                        </button>
                        
                        <div class="text-center text-muted small">
                            <i class="fas fa-shield-alt me-1"></i>
                            Secure payment
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Prevent form resubmission
    if (window.history.replaceState) {
        window.history.replaceState(null, null, window.location.href);
    }
</script>

</body>
</html>