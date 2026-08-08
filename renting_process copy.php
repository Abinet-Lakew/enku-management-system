<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// Check if product ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: renting.php?error=invalid_product");
    exit;
}

$product_id = intval($_GET['id']);

// Fetch product details
$productQuery = $conn->prepare("
    SELECT p.*, 
           (SELECT filename FROM product_images WHERE product_id = p.id AND is_main = 1 LIMIT 1) as main_image
    FROM products p 
    WHERE p.id = ? AND p.is_available = 1
");

if (!$productQuery) {
    die("Database error: " . $conn->error);
}

$productQuery->bind_param("i", $product_id);
$productQuery->execute();
$productResult = $productQuery->get_result();

if ($productResult->num_rows === 0) {
    header("Location: renting.php?error=product_not_found");
    exit;
}

$product = $productResult->fetch_assoc();

// Get product image
$imagesQuery = $conn->prepare("
    SELECT filename 
    FROM product_images 
    WHERE product_id = ? 
    ORDER BY is_main DESC
");
$imagesQuery->bind_param("i", $product_id);
$imagesQuery->execute();
$imagesResult = $imagesQuery->get_result();
$all_images = [];
while ($img = $imagesResult->fetch_assoc()) {
    $all_images[] = $img['filename'];
}

// Fetch available variants
$variantsQuery = $conn->prepare("
    SELECT pv.* 
    FROM product_variants pv 
    WHERE pv.product_id = ? 
    AND pv.is_available = 1
    AND pv.quantity > 0
    ORDER BY 
        CASE 
            WHEN pv.size = 'XS' THEN 1
            WHEN pv.size = 'S' THEN 2
            WHEN pv.size = 'M' THEN 3
            WHEN pv.size = 'L' THEN 4
            WHEN pv.size = 'XL' THEN 5
            WHEN pv.size = 'XXL' THEN 6
            WHEN pv.size = 'XXXL' THEN 7
            ELSE 8
        END
");

$variants = [];
$available_sizes = [];
$variant_prices = [];
$variant_stock = [];

if ($variantsQuery) {
    $variantsQuery->bind_param("i", $product_id);
    $variantsQuery->execute();
    $variantsResult = $variantsQuery->get_result();
    
    while ($variant = $variantsResult->fetch_assoc()) {
        $variants[] = $variant;
        $available_sizes[] = $variant['size'];
        $variant_prices[$variant['size']] = $product['price'] + $variant['price_adjustment'];
        $variant_stock[$variant['size']] = $variant['quantity'];
    }
    $variantsQuery->close();
}

// Initialize variables
$error = '';
$success = '';
$cart_count = 0;

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Calculate cart count
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'];
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $sizes = $_POST['size'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $rental_days = intval($_POST['rental_days'] ?? 1);
    $start_date = $_POST['start_date'] ?? date('Y-m-d');
    $end_date = $_POST['end_date'] ?? date('Y-m-d', strtotime('+1 day'));
    
    // Validate data
    $errors = [];
    $selected_sizes = [];
    $total_quantity = 0;
    
    // Check if at least one size is selected
    if (empty($sizes) || count($sizes) === 0) {
        $errors[] = "Please select at least one size.";
    } else {
        // Validate each size and quantity
        foreach ($sizes as $index => $size) {
            $quantity = intval($quantities[$index] ?? 0);
            
            if (empty($size) || $quantity < 1) {
                $errors[] = "Please select a valid size and quantity for all rows.";
                break;
            }
            
            if ($quantity < 1 || $quantity > 10) {
                $errors[] = "Quantity must be between 1 and 10 for size $size.";
                break;
            }
            
            // Check stock
            if (isset($variant_stock[$size])) {
                if ($quantity > $variant_stock[$size]) {
                    $errors[] = "Only {$variant_stock[$size]} items available for size $size.";
                    break;
                }
            } else {
                $errors[] = "Size $size is no longer available.";
                break;
            }
            
            $selected_sizes[] = ['size' => $size, 'quantity' => $quantity];
            $total_quantity += $quantity;
        }
    }
    
    if ($rental_days < 1 || $rental_days > 30) {
        $errors[] = "Rental days must be between 1 and 30.";
    }
    
    // Validate dates
    if (empty($start_date) || empty($end_date)) {
        $errors[] = "Please select both start and end dates.";
    } else {
        $start_date_obj = new DateTime($start_date);
        $end_date_obj = new DateTime($end_date);
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        
        if ($start_date_obj < $today) {
            $errors[] = "Start date cannot be in the past.";
        }
        
        if ($end_date_obj <= $start_date_obj) {
            $errors[] = "End date must be after start date.";
        }
    }
    
    if (empty($errors)) {
        // Determine which button was clicked
        if (isset($_POST['add_to_cart'])) {
            // Add to Cart - each size as separate item
            foreach ($selected_sizes as $item) {
                $size = $item['size'];
                $quantity = $item['quantity'];
                
                $price_per_day = $variant_prices[$size] ?? $product['price'];
                $total_price = $price_per_day * $rental_days * $quantity;
                $deposit_amount = 500 * $rental_days * $quantity;
                $item_total = $total_price + $deposit_amount;
                
                // Generate unique cart item ID
                $cart_item_id = 'cart_' . $product_id . '_' . $size . '_' . time() . '_' . rand(1000, 9999);
                
                // Add to cart
                $_SESSION['cart'][$cart_item_id] = [
                    'cart_item_id' => $cart_item_id,
                    'product_id' => $product_id,
                    'name' => $product['name'],
                    'price_per_day' => $price_per_day,
                    'size' => $size,
                    'quantity' => $quantity,
                    'rental_days' => $rental_days,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'total_price' => $total_price,
                    'deposit_amount' => $deposit_amount,
                    'item_total' => $item_total,
                    'image' => $all_images[0] ?? 'placeholder.jpg'
                ];
            }
            
            // Update cart count
            $cart_count = 0;
            foreach ($_SESSION['cart'] as $item) {
                $cart_count += $item['quantity'];
            }
            
            $success = "$total_quantity item(s) added to cart successfully!";
            
        } elseif (isset($_POST['quick_checkout'])) {
            // Quick Checkout - requires login
            if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'user') {
                // Store product data for after login
                $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
                $_SESSION['quick_checkout_data'] = [
                    'product_id' => $product_id,
                    'selected_sizes' => $selected_sizes,
                    'rental_days' => $rental_days,
                    'start_date' => $start_date,
                    'end_date' => $end_date
                ];
                header("Location: login.php?redirect=quick_checkout");
                exit;
            }
            
            // For direct checkout, we'll store multiple items
            $_SESSION['direct_checkout_items'] = [];
            $total_amount = 0;
            
            foreach ($selected_sizes as $item) {
                $size = $item['size'];
                $quantity = $item['quantity'];
                
                $price_per_day = $variant_prices[$size] ?? $product['price'];
                $total_price = $price_per_day * $rental_days * $quantity;
                $deposit_amount = 500 * $rental_days * $quantity;
                $item_total = $total_price + $deposit_amount;
                
                $_SESSION['direct_checkout_items'][] = [
                    'product_id' => $product_id,
                    'name' => $product['name'],
                    'size' => $size,
                    'quantity' => $quantity,
                    'rental_days' => $rental_days,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'price_per_day' => $price_per_day,
                    'total_price' => $total_price,
                    'deposit_amount' => $deposit_amount,
                    'item_total' => $item_total,
                    'image' => $all_images[0] ?? 'placeholder.jpg'
                ];
                
                $total_amount += $item_total;
            }
            
            // Store first item as direct_checkout for compatibility
            if (!empty($_SESSION['direct_checkout_items'])) {
                $_SESSION['direct_checkout'] = $_SESSION['direct_checkout_items'][0];
                $_SESSION['direct_checkout']['total_amount'] = $total_amount;
            }
            
            // Redirect to checkout
            header("Location: checkout.php");
            exit;
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Get product image
$main_image = !empty($all_images) ? 'uploads/' . $all_images[0] : 'assets/placeholder.jpg';

// Check if Quick Checkout should be disabled
$disable_quick_checkout = empty($available_sizes);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['name']); ?> - Rent | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
        }
        
        .product-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 2rem 0;
            margin-bottom: 2rem;
            border-bottom: 1px solid #dee2e6;
        }
        
        .price-tag {
            background: var(--primary-color);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: bold;
            font-size: 1.1rem;
            display: inline-block;
        }
        
        .product-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .btn-cart {
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            padding: 0.75rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-cart:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }
        
        .btn-quick-checkout {
            background: linear-gradient(135deg, var(--success-color) 0%, #218838 100%);
            color: white;
            padding: 0.75rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-quick-checkout:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.3);
        }
        
        .cart-badge {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            text-decoration: none;
            z-index: 1000;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
        }
        
        .cart-badge:hover {
            transform: scale(1.1);
        }
        
        .cart-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--danger-color);
            color: white;
            font-size: 0.8rem;
            width: 25px;
            height: 25px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .size-row {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid #e9ecef;
            transition: all 0.3s ease;
        }
        
        .size-row:hover {
            border-color: var(--primary-color);
            box-shadow: 0 3px 10px rgba(212, 175, 55, 0.1);
        }
        
        .size-row-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }
        
        .size-row-title {
            font-weight: 600;
            color: #495057;
        }
        
        .remove-size {
            background: var(--danger-color);
            color: white;
            border: none;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .remove-size:hover {
            background: #c82333;
            transform: rotate(90deg);
        }
        
        .add-size-btn {
            background: transparent;
            color: var(--primary-color);
            border: 2px dashed var(--primary-color);
            padding: 0.75rem;
            border-radius: 8px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .add-size-btn:hover {
            background: rgba(212, 175, 55, 0.1);
            border-style: solid;
        }
        
        .stock-badge {
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
        }
        
        .stock-available {
            background: #d4edda;
            color: #155724;
        }
        
        .stock-low {
            background: #fff3cd;
            color: #856404;
        }
        
        .stock-out {
            background: #f8d7da;
            color: #721c24;
        }
        
        .price-display {
            font-size: 0.9rem;
            color: #6c757d;
        }
        
        .price-amount {
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .summary-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            border: 1px solid #dee2e6;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .summary-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #e9ecef;
        }
        
        .summary-total {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--primary-color);
            border-top: 2px solid #dee2e6;
            padding-top: 1rem;
            margin-top: 0.5rem;
        }
        
        .size-selection-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .table-header {
            background: #343a40;
            color: white;
            padding: 1rem;
            font-weight: 600;
        }
        
        .table-row {
            display: grid;
            grid-template-columns: 2fr 2fr 1fr 2fr 1fr;
            gap: 1rem;
            padding: 1rem;
            align-items: center;
            border-bottom: 1px solid #e9ecef;
        }
        
        .table-row:last-child {
            border-bottom: none;
        }
        
        @media (max-width: 768px) {
            .table-row {
                grid-template-columns: 1fr;
                gap: 0.5rem;
            }
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }
        
        .empty-state-icon {
            font-size: 4rem;
            color: #dee2e6;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<!-- Product Header -->
<div class="product-header">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="display-4 fw-bold mb-3"><?php echo htmlspecialchars($product['name']); ?></h1>
                <p class="lead mb-0">Rent this beautiful traditional dress</p>
            </div>
            <div class="col-md-4 text-end">
                <div class="price-tag">
                    From <?php echo number_format($product['price'], 2); ?> ETB / day
                </div>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <!-- Alerts -->
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $success; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Product Image -->
        <div class="col-lg-6 mb-4">
            <img src="<?php echo $main_image; ?>" 
                 alt="<?php echo htmlspecialchars($product['name']); ?>" 
                 class="product-image">
        </div>

        <!-- Rental Form -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white py-3">
                    <h3 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Rent This Dress</h3>
                </div>
                
                <div class="card-body p-4">
                    <form method="POST" id="rentalForm">
                        <!-- Size Selection Section -->
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <label class="form-label fw-bold">Select Sizes <span class="text-danger">*</span></label>
                                <span class="badge bg-primary" id="selectedSizesCount">0 sizes selected</span>
                            </div>
                            
                            <div id="sizeSelectionContainer">
                                <!-- Size rows will be added here dynamically -->
                            </div>
                            
                            <?php if (empty($available_sizes)): ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    This product is currently out of stock.
                                </div>
                            <?php else: ?>
                                <button type="button" id="addSizeBtn" class="add-size-btn">
                                    <i class="fas fa-plus-circle me-2"></i> Add Another Size
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Rental Dates -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Start Date <span class="text-danger">*</span></label>
                                <input type="date"
                                       name="start_date"
                                       class="form-control"
                                       value="<?php echo date('Y-m-d'); ?>"
                                       min="<?php echo date('Y-m-d'); ?>"
                                       id="startDate"
                                       required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">End Date <span class="text-danger">*</span></label>
                                <input type="date"
                                       name="end_date"
                                       class="form-control"
                                       value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                       min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                       id="endDate"
                                       required>
                            </div>
                        </div>

                        <!-- Rental Days -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">Rental Days</label>
                            <input type="number"
                                   name="rental_days"
                                   class="form-control"
                                   value="1"
                                   min="1" max="30"
                                   id="rentalDays"
                                   readonly
                                   style="background-color: #f8f9fa;">
                            <small class="text-muted">Calculated automatically based on dates</small>
                        </div>

                        <!-- Price Summary -->
                        <div class="summary-card mb-4">
                            <h6 class="mb-3"><i class="fas fa-receipt me-2"></i>Price Summary</h6>
                            <div class="summary-item">
                                <span>Rental Fee:</span>
                                <span id="rentalFee">0.00 ETB</span>
                            </div>
                            <div class="summary-item">
                                <span>Refundable Deposit:</span>
                                <span id="depositAmount">0.00 ETB</span>
                            </div>
                            <div class="summary-item">
                                <span>Number of Items:</span>
                                <span id="totalItems">0</span>
                            </div>
                            <div class="summary-item">
                                <span>Rental Days:</span>
                                <span id="displayRentalDays">1</span>
                            </div>
                            <div class="summary-item summary-total">
                                <span>Total Amount:</span>
                                <strong class="text-success" id="totalAmount">0.00 ETB</strong>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="d-grid gap-2">
                            <button type="submit" name="add_to_cart" class="btn btn-cart btn-lg py-3" 
                                    id="addToCartBtn"
                                    <?php echo empty($available_sizes) ? 'disabled' : ''; ?>>
                                <i class="fas fa-cart-plus me-2"></i> Add to Cart
                            </button>
                            
                            <button type="submit" name="quick_checkout" class="btn btn-quick-checkout btn-lg py-3" 
                                    id="quickCheckoutBtn"
                                    <?php echo empty($available_sizes) ? 'disabled' : ''; ?>>
                                <i class="fas fa-bolt me-2"></i> Quick Checkout
                            </button>
                            
                            <?php if ($cart_count > 0): ?>
                            <a href="cart.php" class="btn btn-outline-secondary btn-lg py-3">
                                <i class="fas fa-shopping-cart me-2"></i> View Cart (<?php echo $cart_count; ?> items)
                            </a>
                            <?php endif; ?>
                            
                            <a href="renting.php" class="btn btn-outline-dark btn-lg py-3">
                                <i class="fas fa-arrow-left me-2"></i> Continue Shopping
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Available Sizes Info -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light py-3">
                    <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Available Sizes & Pricing</h5>
                </div>
                <div class="card-body">
                    <div class="size-selection-table">
                        <div class="table-header d-none d-md-block">
                            <div class="table-row">
                                <div>Size</div>
                                <div>Price per Day</div>
                                <div>Available Stock</div>
                                <div>Price Adjustment</div>
                                <div>Status</div>
                            </div>
                        </div>
                        
                        <?php if (empty($variants)): ?>
                            <div class="empty-state p-4">
                                <div class="empty-state-icon">
                                    <i class="fas fa-box-open"></i>
                                </div>
                                <h5>No sizes available</h5>
                                <p class="mb-0">This product is currently out of stock.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($variants as $variant): 
                                $stock = $variant['quantity'];
                                $price = $product['price'] + $variant['price_adjustment'];
                                $stock_class = $stock > 5 ? 'stock-available' : ($stock > 0 ? 'stock-low' : 'stock-out');
                                $stock_text = $stock > 5 ? 'In Stock' : ($stock > 0 ? 'Low Stock' : 'Out of Stock');
                            ?>
                            <div class="table-row">
                                <div>
                                    <strong class="d-md-none me-2">Size:</strong>
                                    <span class="badge bg-dark"><?php echo htmlspecialchars($variant['size']); ?></span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Price:</strong>
                                    <span class="price-amount"><?php echo number_format($price, 2); ?> ETB</span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Stock:</strong>
                                    <span><?php echo $stock; ?></span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Adjustment:</strong>
                                    <span class="<?php echo $variant['price_adjustment'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                        <?php echo $variant['price_adjustment'] >= 0 ? '+' : ''; ?>
                                        <?php echo number_format($variant['price_adjustment'], 2); ?> ETB
                                    </span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Status:</strong>
                                    <span class="stock-badge <?php echo $stock_class; ?>">
                                        <?php echo $stock_text; ?>
                                    </span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Cart floating badge -->
<?php if ($cart_count > 0): ?>
    <a href="cart.php" class="cart-badge">
        <i class="fas fa-shopping-cart"></i>
        <span class="cart-count"><?php echo $cart_count; ?></span>
    </a>
<?php endif; ?>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Store variant data from PHP
    const variants = <?php echo json_encode($variants); ?>;
    const basePrice = <?php echo $product['price']; ?>;
    const variantPrices = <?php echo json_encode($variant_prices); ?>;
    const variantStock = <?php echo json_encode($variant_stock); ?>;
    const availableSizes = <?php echo json_encode($available_sizes); ?>;
    
    let sizeRowCount = 0;
    let selectedSizes = new Set();
    
    document.addEventListener('DOMContentLoaded', function() {
        const sizeContainer = document.getElementById('sizeSelectionContainer');
        const addSizeBtn = document.getElementById('addSizeBtn');
        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        const rentalDays = document.getElementById('rentalDays');
        const displayRentalDays = document.getElementById('displayRentalDays');
        
        // Initialize with one size row
        addSizeRow();
        
        // Add size row function
        function addSizeRow(selectedSize = '', quantity = 1) {
            const rowId = `sizeRow_${sizeRowCount}`;
            const sizeSelectId = `size_${sizeRowCount}`;
            const quantityId = `quantity_${sizeRowCount}`;
            
            const rowHTML = `
                <div class="size-row" id="${rowId}">
                    <div class="size-row-header">
                        <span class="size-row-title">Size Selection #${sizeRowCount + 1}</span>
                        ${sizeRowCount > 0 ? `
                        <button type="button" class="remove-size" onclick="removeSizeRow('${rowId}')">
                            <i class="fas fa-times"></i>
                        </button>
                        ` : ''}
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Size</label>
                            <select name="size[]" 
                                    class="form-select size-select" 
                                    id="${sizeSelectId}"
                                    data-row-id="${rowId}"
                                    required>
                                <option value="">Select Size</option>
                                ${generateSizeOptions(selectedSize)}
                            </select>
                            <div class="price-display mt-1" id="priceDisplay_${sizeRowCount}">
                                Price: <span class="price-amount">0.00 ETB/day</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Quantity</label>
                            <div class="input-group">
                                <button type="button" class="btn btn-outline-secondary" onclick="decrementQuantity('${quantityId}')">
                                    <i class="fas fa-minus"></i>
                                </button>
                                <input type="number" 
                                       name="quantity[]" 
                                       class="form-control text-center" 
                                       id="${quantityId}"
                                       value="${quantity}"
                                       min="1" 
                                       max="10"
                                       data-row-id="${rowId}"
                                       required>
                                <button type="button" class="btn btn-outline-secondary" onclick="incrementQuantity('${quantityId}')">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                            <div class="stock-info mt-1 small" id="stockInfo_${sizeRowCount}">
                                Available: <span class="text-muted">Select a size</span>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            sizeContainer.insertAdjacentHTML('beforeend', rowHTML);
            
            // Set initial values if provided
            if (selectedSize) {
                document.getElementById(sizeSelectId).value = selectedSize;
                updateSizeInfo(sizeSelectId);
            }
            
            sizeRowCount++;
            updateSelectedSizesCount();
        }
        
        // Generate size options
        function generateSizeOptions(selectedSize = '') {
            let options = '';
            availableSizes.forEach(size => {
                const stock = variantStock[size] || 0;
                const price = variantPrices[size] || basePrice;
                const isSelected = size === selectedSize;
                const disabled = selectedSizes.has(size) && !isSelected;
                
                options += `<option value="${size}" 
                    data-price="${price}" 
                    data-stock="${stock}"
                    ${isSelected ? 'selected' : ''}
                    ${disabled ? 'disabled' : ''}>
                    ${size} (${stock} available) - ${price.toFixed(2)} ETB/day
                </option>`;
            });
            return options;
        }
        
        // Update size info when selection changes
        function updateSizeInfo(selectId) {
            const select = document.getElementById(selectId);
            const rowId = select.dataset.rowId;
            const size = select.value;
            const priceDisplay = document.getElementById(`priceDisplay_${rowId.split('_')[1]}`);
            const stockInfo = document.getElementById(`stockInfo_${rowId.split('_')[1]}`);
            
            if (size) {
                const price = variantPrices[size] || basePrice;
                const stock = variantStock[size] || 0;
                
                priceDisplay.innerHTML = `Price: <span class="price-amount">${price.toFixed(2)} ETB/day</span>`;
                
                let stockClass = 'text-success';
                let stockText = `${stock} available`;
                
                if (stock === 0) {
                    stockClass = 'text-danger';
                    stockText = 'Out of stock';
                } else if (stock < 3) {
                    stockClass = 'text-warning';
                    stockText = `Only ${stock} left`;
                }
                
                stockInfo.innerHTML = `Available: <span class="${stockClass}">${stockText}</span>`;
                
                // Update selected sizes set
                selectedSizes.add(size);
            } else {
                priceDisplay.innerHTML = 'Price: <span class="price-amount">0.00 ETB/day</span>';
                stockInfo.innerHTML = 'Available: <span class="text-muted">Select a size</span>';
            }
            
            updateAllSizeSelects();
            updatePriceSummary();
        }
        
        // Update all size selects to disable already selected sizes
        function updateAllSizeSelects() {
            const allSelects = document.querySelectorAll('.size-select');
            allSelects.forEach(select => {
                const currentValue = select.value;
                const options = select.querySelectorAll('option');
                
                options.forEach(option => {
                    if (option.value && option.value !== currentValue) {
                        option.disabled = selectedSizes.has(option.value);
                    }
                });
            });
        }
        
        // Update price summary
        function updatePriceSummary() {
            let totalRentalFee = 0;
            let totalDeposit = 0;
            let totalItems = 0;
            const days = parseInt(rentalDays.value) || 1;
            
            // Get all size rows
            const sizeRows = document.querySelectorAll('.size-row');
            sizeRows.forEach(row => {
                const sizeSelect = row.querySelector('.size-select');
                const quantityInput = row.querySelector('input[type="number"]');
                
                if (sizeSelect && sizeSelect.value && quantityInput) {
                    const size = sizeSelect.value;
                    const quantity = parseInt(quantityInput.value) || 0;
                    const price = variantPrices[size] || basePrice;
                    
                    if (quantity > 0) {
                        const rentalFee = price * days * quantity;
                        const deposit = 500 * days * quantity;
                        
                        totalRentalFee += rentalFee;
                        totalDeposit += deposit;
                        totalItems += quantity;
                    }
                }
            });
            
            // Update summary display
            document.getElementById('rentalFee').textContent = totalRentalFee.toFixed(2) + ' ETB';
            document.getElementById('depositAmount').textContent = totalDeposit.toFixed(2) + ' ETB';
            document.getElementById('totalItems').textContent = totalItems;
            document.getElementById('totalAmount').textContent = (totalRentalFee + totalDeposit).toFixed(2) + ' ETB';
            
            // Update button states
            const hasValidSelection = totalItems > 0;
            document.getElementById('addToCartBtn').disabled = !hasValidSelection;
            document.getElementById('quickCheckoutBtn').disabled = !hasValidSelection;
        }
        
        // Calculate rental days
        function calculateDays() {
            if (startDate.value && endDate.value) {
                const start = new Date(startDate.value);
                const end = new Date(endDate.value);
                const diffTime = Math.abs(end - start);
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                
                if (diffDays > 0 && diffDays <= 30) {
                    rentalDays.value = diffDays;
                    displayRentalDays.textContent = diffDays;
                    updatePriceSummary();
                }
            }
        }
        
        // Event Listeners
        if (addSizeBtn) {
            addSizeBtn.addEventListener('click', function() {
                if (sizeRowCount < availableSizes.length) {
                    addSizeRow();
                } else {
                    alert('Maximum number of different sizes reached.');
                }
            });
        }
        
        // Delegated event listeners for dynamic elements
        sizeContainer.addEventListener('change', function(e) {
            if (e.target.classList.contains('size-select')) {
                const previousSize = e.target.dataset.previousValue;
                if (previousSize) {
                    selectedSizes.delete(previousSize);
                }
                e.target.dataset.previousValue = e.target.value;
                updateSizeInfo(e.target.id);
            }
        });
        
        sizeContainer.addEventListener('input', function(e) {
            if (e.target.name === 'quantity[]') {
                // Validate quantity against stock
                const rowId = e.target.dataset.rowId;
                const sizeSelect = document.querySelector(`#${rowId} .size-select`);
                
                if (sizeSelect && sizeSelect.value) {
                    const stock = variantStock[sizeSelect.value] || 0;
                    const quantity = parseInt(e.target.value) || 0;
                    
                    if (quantity > stock) {
                        e.target.value = stock;
                        alert(`Maximum ${stock} items available for size ${sizeSelect.value}`);
                    } else if (quantity > 10) {
                        e.target.value = 10;
                        alert('Maximum quantity per size is 10');
                    } else if (quantity < 1) {
                        e.target.value = 1;
                    }
                }
                
                updatePriceSummary();
            }
        });
        
        startDate.addEventListener('change', calculateDays);
        endDate.addEventListener('change', calculateDays);
        
        // Initial calculation
        calculateDays();
        updatePriceSummary();
    });
    
    // Global functions
    function removeSizeRow(rowId) {
        const row = document.getElementById(rowId);
        if (row) {
            const sizeSelect = row.querySelector('.size-select');
            if (sizeSelect && sizeSelect.value) {
                selectedSizes.delete(sizeSelect.value);
            }
            row.remove();
            sizeRowCount--;
            updateSelectedSizesCount();
            updateAllSizeSelects();
            updatePriceSummary();
        }
    }
    
    function incrementQuantity(inputId) {
        const input = document.getElementById(inputId);
        const currentValue = parseInt(input.value) || 0;
        const rowId = input.dataset.rowId;
        const sizeSelect = document.querySelector(`#${rowId} .size-select`);
        
        if (sizeSelect && sizeSelect.value) {
            const stock = variantStock[sizeSelect.value] || 0;
            if (currentValue < Math.min(stock, 10)) {
                input.value = currentValue + 1;
                updatePriceSummary();
            } else {
                alert(`Maximum ${Math.min(stock, 10)} items allowed for this size`);
            }
        } else {
            if (currentValue < 10) {
                input.value = currentValue + 1;
                updatePriceSummary();
            }
        }
    }
    
    function decrementQuantity(inputId) {
        const input = document.getElementById(inputId);
        const currentValue = parseInt(input.value) || 1;
        if (currentValue > 1) {
            input.value = currentValue - 1;
            updatePriceSummary();
        }
    }
    
    function updateSelectedSizesCount() {
        const count = document.querySelectorAll('.size-row').length;
        document.getElementById('selectedSizesCount').textContent = `${count} size${count !== 1 ? 's' : ''} selected`;
    }
    
    // Form validation
    document.getElementById('rentalForm').addEventListener('submit', function(e) {
        const submitter = e.submitter;
        const sizeRows = document.querySelectorAll('.size-row');
        let isValid = true;
        let errorMessage = '';
        
        // Check if at least one size is selected
        if (sizeRows.length === 0) {
            isValid = false;
            errorMessage = 'Please add at least one size.';
        }
        
        // Validate each row
        sizeRows.forEach(row => {
            const sizeSelect = row.querySelector('.size-select');
            const quantityInput = row.querySelector('input[type="number"]');
            
            if (!sizeSelect.value) {
                isValid = false;
                errorMessage = 'Please select a size for all rows.';
            }
            
            if (!quantityInput.value || parseInt(quantityInput.value) < 1) {
                isValid = false;
                errorMessage = 'Please enter a valid quantity for all rows.';
            }
        });
        
        // Validate dates
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        
        if (!startDate || !endDate) {
            isValid = false;
            errorMessage = 'Please select both start and end dates.';
        } else {
            const start = new Date(startDate);
            const end = new Date(endDate);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            if (start < today) {
                isValid = false;
                errorMessage = 'Start date cannot be in the past.';
            } else if (end <= start) {
                isValid = false;
                errorMessage = 'End date must be after start date.';
            }
        }
        
        if (!isValid) {
            e.preventDefault();
            alert(errorMessage);
            return false;
        }
        
        // Quick checkout confirmation
        if (submitter.name === 'quick_checkout') {
            if (!confirm('Quick Checkout will take you directly to checkout. Continue?')) {
                e.preventDefault();
                return false;
            }
        }
        
        return true;
    });
</script>

</body>
</html>
