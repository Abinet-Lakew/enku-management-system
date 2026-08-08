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

// Get product images
$imagesQuery = $conn->prepare("
    SELECT filename, is_main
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

// REAL-TIME AVAILABILITY CHECK - Get actual available items count
$availabilityQuery = $conn->prepare("
    SELECT 
        pv.id as variant_id,
        pv.size,
        pv.price_adjustment,
        pv.is_available,
        COUNT(CASE WHEN pi.status = 'available' AND (pi.current_booking_id IS NULL OR pi.current_booking_id = 0) THEN 1 END) as available_count,
        COUNT(pi.id) as total_count,
        GROUP_CONCAT(pi.item_code ORDER BY pi.id) as item_codes
    FROM product_variants pv
    LEFT JOIN product_items pi ON pv.id = pi.variant_id
    WHERE pv.product_id = ? 
        AND pv.is_available = 1
    GROUP BY pv.id
    HAVING available_count > 0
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
$variant_details = [];

if ($availabilityQuery) {
    $availabilityQuery->bind_param("i", $product_id);
    $availabilityQuery->execute();
    $availabilityResult = $availabilityQuery->get_result();
    
    while ($variant = $availabilityResult->fetch_assoc()) {
        $variants[] = $variant;
        $available_sizes[] = $variant['size'];
        $variant_prices[$variant['size']] = $product['price'] + $variant['price_adjustment'];
        $variant_stock[$variant['size']] = $variant['available_count'];
        $variant_details[$variant['size']] = [
            'available_count' => $variant['available_count'],
            'total_count' => $variant['total_count'],
            'variant_id' => $variant['variant_id'],
            'item_codes' => $variant['item_codes'] ? explode(',', $variant['item_codes']) : []
        ];
    }
    $availabilityQuery->close();
}

// Check for upcoming bookings that might affect availability
$upcomingBookingsQuery = $conn->prepare("
    SELECT 
        bi.size,
        SUM(bi.quantity) as booked_quantity,
        b.start_date
    FROM booking_items bi
    JOIN bookings b ON bi.booking_id = b.id
    WHERE bi.product_id = ?
        AND b.status IN ('confirmed', 'ready', 'active', 'ending_soon')
        AND b.start_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        AND b.end_date >= CURDATE()
    GROUP BY bi.size, b.start_date
");
$upcomingBookingsQuery->bind_param("i", $product_id);
$upcomingBookingsQuery->execute();
$upcomingResult = $upcomingBookingsQuery->get_result();
$upcoming_bookings = [];
while ($booking = $upcomingResult->fetch_assoc()) {
    $upcoming_bookings[$booking['size']][$booking['start_date']] = $booking['booked_quantity'];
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
        // Validate each size and quantity with REAL-TIME availability check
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
            
            // REAL-TIME STOCK CHECK with date conflict checking
            if (isset($variant_stock[$size])) {
                $available_count = $variant_stock[$size];
                
                // Check for overlapping bookings on selected dates
                $conflict_check = $conn->prepare("
                    SELECT SUM(bi.quantity) as booked_quantity
                    FROM booking_items bi
                    JOIN bookings b ON bi.booking_id = b.id
                    WHERE bi.product_id = ?
                        AND bi.size = ?
                        AND b.status IN ('confirmed', 'ready', 'active', 'ending_soon')
                        AND (
                            (b.start_date <= ? AND b.end_date >= ?) OR
                            (b.start_date <= ? AND b.end_date >= ?) OR
                            (? BETWEEN b.start_date AND b.end_date) OR
                            (? BETWEEN b.start_date AND b.end_date)
                        )
                ");
                $conflict_check->bind_param("isssssss", $product_id, $size, $end_date, $start_date, $start_date, $end_date, $start_date, $end_date);
                $conflict_check->execute();
                $conflict_result = $conflict_check->get_result();
                $conflict = $conflict_result->fetch_assoc();
                $conflict_check->close();
                
                $booked_for_dates = $conflict['booked_quantity'] ?? 0;
                $actually_available = $available_count - $booked_for_dates;
                
                if ($quantity > $actually_available) {
                    $errors[] = "Only $actually_available items available for size $size on selected dates.";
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
        
        // Check minimum rental period
        $min_return = new DateTime($start_date);
        $min_return->modify('+1 day');
        if ($end_date_obj < $min_return) {
            $errors[] = "Minimum rental period is 1 day.";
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
                
                // Reserve items temporarily (store in session)
                $_SESSION['temp_reservations'][$cart_item_id] = [
                    'product_id' => $product_id,
                    'size' => $size,
                    'quantity' => $quantity,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'reserved_at' => time()
                ];
                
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
                    'image' => $all_images[0] ?? 'placeholder.jpg',
                    'reserved_until' => time() + 1800 // Reserve for 30 minutes
                ];
            }
            
            // Update cart count
            $cart_count = 0;
            foreach ($_SESSION['cart'] as $item) {
                $cart_count += $item['quantity'];
            }
            
            $success = "$total_quantity item(s) added to cart successfully! Items reserved for 30 minutes.";
            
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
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
        
        .product-image-container {
            position: relative;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .product-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            transition: transform 0.3s ease;
        }
        
        .product-image:hover {
            transform: scale(1.02);
        }
        
        .image-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            z-index: 10;
        }
        
        .btn-cart {
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            padding: 1rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }
        
        .btn-cart:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(212, 175, 55, 0.3);
        }
        
        .btn-quick-checkout {
            background: linear-gradient(135deg, var(--success-color) 0%, #218838 100%);
            color: white;
            padding: 1rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }
        
        .btn-quick-checkout:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.3);
        }
        
        .cart-badge {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            text-decoration: none;
            z-index: 1000;
            box-shadow: 0 5px 20px rgba(0,0,0,0.3);
            transition: all 0.3s ease;
        }
        
        .cart-badge:hover {
            transform: scale(1.15) rotate(10deg);
            box-shadow: 0 8px 25px rgba(0,0,0,0.4);
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--danger-color);
            color: white;
            font-size: 0.9rem;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            border: 2px solid white;
        }
        
        .size-row {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 10px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            border: 2px solid #e9ecef;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .size-row::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: var(--primary-color);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }
        
        .size-row:hover {
            border-color: var(--primary-color);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.15);
            transform: translateY(-2px);
        }
        
        .size-row:hover::before {
            transform: scaleY(1);
        }
        
        .size-row-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .size-row-title {
            font-weight: 600;
            color: #495057;
            font-size: 1.1rem;
        }
        
        .remove-size {
            background: var(--danger-color);
            color: white;
            border: none;
            width: 35px;
            height: 35px;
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
            box-shadow: 0 3px 10px rgba(220, 53, 69, 0.3);
        }
        
        .add-size-btn {
            background: transparent;
            color: var(--primary-color);
            border: 2px dashed var(--primary-color);
            padding: 1rem;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
            font-size: 1rem;
        }
        
        .add-size-btn:hover {
            background: rgba(212, 175, 55, 0.1);
            border-style: solid;
            transform: translateY(-2px);
        }
        
        .stock-badge {
            font-size: 0.85rem;
            padding: 0.35rem 0.75rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .stock-available {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .stock-low {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .stock-critical {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        .price-display {
            font-size: 0.95rem;
            color: #495057;
            margin-top: 0.5rem;
        }
        
        .price-amount {
            font-weight: bold;
            color: var(--primary-color);
            font-size: 1.1rem;
        }
        
        .summary-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 12px;
            padding: 1.75rem;
            border: 2px solid #e9ecef;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        
        .summary-item {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #e9ecef;
            transition: background-color 0.2s ease;
        }
        
        .summary-item:hover {
            background-color: rgba(0,0,0,0.02);
        }
        
        .summary-total {
            font-size: 1.3rem;
            font-weight: bold;
            color: var(--primary-color);
            border-top: 3px solid var(--primary-color);
            padding-top: 1.25rem;
            margin-top: 0.75rem;
            background: linear-gradient(135deg, #fff9e6 0%, #fff4d1 100%);
            border-radius: 0 0 8px 8px;
            padding: 1.25rem;
            margin: 1rem -1.75rem -1.75rem;
        }
        
        .size-selection-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        
        .table-header {
            background: linear-gradient(135deg, #343a40 0%, #212529 100%);
            color: white;
            padding: 1.25rem;
            font-weight: 600;
        }
        
        .table-row {
            display: grid;
            grid-template-columns: 1.5fr 1.5fr 1fr 1.5fr 1.5fr;
            gap: 1rem;
            padding: 1.25rem;
            align-items: center;
            border-bottom: 1px solid #e9ecef;
            transition: background-color 0.2s ease;
        }
        
        .table-row:hover {
            background-color: #f8f9fa;
        }
        
        .table-row:last-child {
            border-bottom: none;
        }
        
        @media (max-width: 768px) {
            .table-row {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }
        }
        
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: #6c757d;
        }
        
        .empty-state-icon {
            font-size: 5rem;
            color: #e9ecef;
            margin-bottom: 1.5rem;
            opacity: 0.5;
        }
        
        .availability-pulse {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 8px;
            animation: availabilityPulse 2s infinite;
        }
        
        @keyframes availabilityPulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.3); opacity: 0.7; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        .availability-good {
            background-color: #28a745;
        }
        
        .availability-warning {
            background-color: #ffc107;
        }
        
        .availability-critical {
            background-color: #dc3545;
        }
        
        .date-highlight {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 0.75rem;
            border-radius: 4px;
            margin: 0.5rem 0;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .quantity-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid #dee2e6;
            background: white;
            color: #495057;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .quantity-btn:hover {
            border-color: var(--primary-color);
            background-color: #fff9e6;
            transform: scale(1.1);
        }
        
        .quantity-btn:active {
            transform: scale(0.95);
        }
        
        .quantity-input {
            width: 60px;
            text-align: center;
            font-weight: bold;
            font-size: 1.1rem;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            padding: 0.5rem;
        }
        
        .quantity-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(212, 175, 55, 0.25);
        }
        
        .progress-indicator {
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            overflow: hidden;
            margin: 1rem 0;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), #ffd700);
            transition: width 0.3s ease;
        }
        
        .tooltip-custom {
            position: relative;
            display: inline-block;
        }
        
        .tooltip-custom .tooltiptext {
            visibility: hidden;
            width: 200px;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 10px;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            margin-left: -100px;
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 0.85rem;
        }
        
        .tooltip-custom:hover .tooltiptext {
            visibility: visible;
            opacity: 1;
        }
        
        .loading-spinner {
            display: none;
            text-align: center;
            padding: 2rem;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid var(--primary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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
                <p class="lead mb-2"><?php echo htmlspecialchars($product['designer'] ?? 'Traditional Design'); ?></p>
                <p class="text-muted mb-0"><i class="fas fa-tag me-2"></i><?php echo htmlspecialchars($product['work_type'] ?? 'Traditional Dress'); ?></p>
            </div>
            <div class="col-md-4 text-end">
                <div class="price-tag mb-2">
                    From <?php echo number_format($product['price'], 2); ?> ETB / day
                </div>
                <div class="availability-indicator">
                    <span class="availability-pulse availability-<?php echo empty($available_sizes) ? 'critical' : 'good'; ?>"></span>
                    <small class="text-muted">
                        <?php echo empty($available_sizes) ? 'Out of Stock' : count($available_sizes) . ' sizes available'; ?>
                    </small>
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
            <div class="product-image-container">
                <span class="image-badge">
                    <i class="fas fa-camera me-1"></i> <?php echo count($all_images); ?> photos
                </span>
                <img src="<?php echo $main_image; ?>" 
                     alt="<?php echo htmlspecialchars($product['name']); ?>" 
                     class="product-image"
                     id="mainProductImage">
            </div>
            
            <!-- Thumbnail Gallery -->
            <?php if (count($all_images) > 1): ?>
            <div class="mt-3">
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($all_images as $index => $image): ?>
                        <img src="uploads/<?php echo $image; ?>" 
                             alt="Thumbnail <?php echo $index + 1; ?>"
                             class="img-thumbnail" 
                             style="width: 80px; height: 80px; object-fit: cover; cursor: pointer;"
                             onclick="document.getElementById('mainProductImage').src = 'uploads/<?php echo $image; ?>'"
                             onmouseover="this.style.borderColor='var(--primary-color)'"
                             onmouseout="this.style.borderColor='#dee2e6'">
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Product Details -->
            <div class="mt-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Product Details</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless mb-0">
                            <tr>
                                <td style="width: 120px;"><strong>Designer:</strong></td>
                                <td><?php echo htmlspecialchars($product['designer'] ?? 'Traditional'); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Material:</strong></td>
                                <td><?php echo htmlspecialchars($product['material'] ?? 'Traditional Fabric'); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Color:</strong></td>
                                <td><?php echo htmlspecialchars($product['color'] ?? 'Traditional Colors'); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Type:</strong></td>
                                <td><?php echo htmlspecialchars($product['work_type'] ?? 'Traditional Dress'); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rental Form -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-lg">
                <div class="card-header bg-dark text-white py-3">
                    <h3 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Book This Dress</h3>
                </div>
                
                <div class="card-body p-4">
                    <div class="progress-indicator">
                        <div class="progress-bar" id="formProgress" style="width: 25%;"></div>
                    </div>
                    
                    <form method="POST" id="rentalForm">
                        <!-- Size Selection Section -->
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-ruler-vertical me-2"></i>Select Sizes 
                                    <span class="text-danger">*</span>
                                </label>
                                <span class="badge bg-primary px-3 py-2" id="selectedSizesCount">
                                    <i class="fas fa-check-circle me-1"></i> 0 sizes selected
                                </span>
                            </div>
                            
                            <div id="sizeSelectionContainer">
                                <!-- Size rows will be added here dynamically -->
                            </div>
                            
                            <?php if (empty($available_sizes)): ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    This product is currently out of stock. Please check back later.
                                </div>
                            <?php else: ?>
                                <button type="button" id="addSizeBtn" class="add-size-btn mt-3">
                                    <i class="fas fa-plus-circle me-2"></i> Add Another Size
                                </button>
                                <small class="text-muted d-block mt-2">
                                    <i class="fas fa-info-circle me-1"></i> 
                                    You can select multiple sizes with different quantities
                                </small>
                            <?php endif; ?>
                        </div>

                        <!-- Rental Dates -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">
                                <i class="fas fa-calendar-day me-2"></i>Rental Period 
                                <span class="text-danger">*</span>
                            </label>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Start Date</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-play-circle"></i>
                                            </span>
                                            <input type="date"
                                                   name="start_date"
                                                   class="form-control"
                                                   value="<?php echo date('Y-m-d'); ?>"
                                                   min="<?php echo date('Y-m-d'); ?>"
                                                   id="startDate"
                                                   required>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">End Date</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-stop-circle"></i>
                                            </span>
                                            <input type="date"
                                                   name="end_date"
                                                   class="form-control"
                                                   value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                                   min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                                   id="endDate"
                                                   required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="dateAvailabilityInfo" class="mt-2">
                                <!-- Real-time availability info will appear here -->
                            </div>
                        </div>

                        <!-- Rental Days -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">
                                <i class="fas fa-clock me-2"></i>Rental Duration
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-calendar-check"></i>
                                </span>
                                <input type="number"
                                       name="rental_days"
                                       class="form-control"
                                       value="1"
                                       min="1" max="30"
                                       id="rentalDays"
                                       readonly
                                       style="background-color: #f8f9fa;">
                                <span class="input-group-text">days</span>
                            </div>
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted">Calculated automatically based on dates</small>
                                <small class="text-muted">Max: 30 days</small>
                            </div>
                        </div>

                        <!-- Price Summary -->
                        <div class="summary-card mb-4">
                            <h6 class="mb-3">
                                <i class="fas fa-receipt me-2"></i>Price Summary
                                <span class="float-end">
                                    <i class="fas fa-sync-alt" id="refreshSummary" style="cursor: pointer; color: var(--primary-color);"></i>
                                </span>
                            </h6>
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

                        <!-- Real-time Stock Alert -->
                        <div id="stockAlert" class="alert alert-info d-none">
                            <i class="fas fa-bell me-2"></i>
                            <span id="stockAlertMessage"></span>
                        </div>

                        <!-- Action Buttons -->
                        <div class="d-grid gap-3 mt-4">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <button type="submit" name="add_to_cart" class="btn btn-cart w-100 py-3" 
                                            id="addToCartBtn"
                                            <?php echo empty($available_sizes) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-cart-plus me-2"></i> Add to Cart
                                        <span class="badge bg-white text-dark ms-2" id="cartItemCount">0</span>
                                    </button>
                                </div>
                                <div class="col-md-6">
                                    <button type="submit" name="quick_checkout" class="btn btn-quick-checkout w-100 py-3" 
                                            id="quickCheckoutBtn"
                                            <?php echo empty($available_sizes) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-bolt me-2"></i> Quick Checkout
                                    </button>
                                </div>
                            </div>
                            
                            <div class="row g-3">
                                <?php if ($cart_count > 0): ?>
                                <div class="col-md-6">
                                    <a href="cart.php" class="btn btn-outline-primary w-100 py-3">
                                        <i class="fas fa-shopping-cart me-2"></i> View Cart
                                        <span class="badge bg-danger ms-2"><?php echo $cart_count; ?></span>
                                    </a>
                                </div>
                                <?php endif; ?>
                                <div class="<?php echo $cart_count > 0 ? 'col-md-6' : 'col-12'; ?>">
                                    <a href="renting.php" class="btn btn-outline-dark w-100 py-3">
                                        <i class="fas fa-arrow-left me-2"></i> Continue Shopping
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Additional Info -->
                        <div class="mt-4 pt-3 border-top">
                            <div class="row g-2">
                                <div class="col-6">
                                    <small class="text-muted">
                                        <i class="fas fa-shield-alt me-1"></i> Secure Payment
                                    </small>
                                </div>
                                <div class="col-6 text-end">
                                    <small class="text-muted">
                                        <i class="fas fa-truck me-1"></i> Free Delivery in Addis
                                    </small>
                                </div>
                                <div class="col-6">
                                    <small class="text-muted">
                                        <i class="fas fa-undo me-1"></i> Easy Returns
                                    </small>
                                </div>
                                <div class="col-6 text-end">
                                    <small class="text-muted">
                                        <i class="fas fa-headset me-1"></i> 24/7 Support
                                    </small>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Available Sizes Info -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg">
                <div class="card-header bg-light py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-layer-group me-2"></i>Real-time Availability & Pricing
                        </h5>
                        <span class="badge bg-info">
                            <i class="fas fa-sync-alt me-1"></i> Live Updates
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="size-selection-table">
                        <div class="table-header d-none d-md-block">
                            <div class="table-row">
                                <div>Size</div>
                                <div>Price per Day</div>
                                <div>Available / Total</div>
                                <div>Price Adjustment</div>
                                <div>Availability Status</div>
                            </div>
                        </div>
                        
                        <?php if (empty($variants)): ?>
                            <div class="empty-state p-4">
                                <div class="empty-state-icon">
                                    <i class="fas fa-box-open"></i>
                                </div>
                                <h5>No sizes available</h5>
                                <p class="mb-0">This product is currently out of stock. New stock arriving soon!</p>
                                <button class="btn btn-outline-primary mt-3" onclick="window.location.reload()">
                                    <i class="fas fa-sync-alt me-2"></i> Check Again
                                </button>
                            </div>
                        <?php else: ?>
                            <?php foreach ($variants as $variant): 
                                $stock = $variant['available_count'];
                                $total = $variant['total_count'];
                                $price = $product['price'] + $variant['price_adjustment'];
                                
                                $percentage = $total > 0 ? ($stock / $total) * 100 : 0;
                                
                                if ($stock > 5) {
                                    $stock_class = 'stock-available';
                                    $stock_text = 'In Stock';
                                    $pulse_class = 'availability-good';
                                } elseif ($stock > 0) {
                                    $stock_class = 'stock-low';
                                    $stock_text = 'Low Stock';
                                    $pulse_class = 'availability-warning';
                                } else {
                                    $stock_class = 'stock-critical';
                                    $stock_text = 'Out of Stock';
                                    $pulse_class = 'availability-critical';
                                }
                            ?>
                            <div class="table-row">
                                <div>
                                    <strong class="d-md-none me-2">Size:</strong>
                                    <span class="badge bg-dark px-3 py-2"><?php echo htmlspecialchars($variant['size']); ?></span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Price:</strong>
                                    <span class="price-amount"><?php echo number_format($price, 2); ?> ETB</span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Stock:</strong>
                                    <span class="tooltip-custom" title="<?php echo $stock; ?> available out of <?php echo $total; ?> total items">
                                        <span class="badge bg-secondary">
                                            <?php echo $stock; ?> / <?php echo $total; ?>
                                        </span>
                                        <div class="progress mt-1" style="height: 5px; width: 100px;">
                                            <div class="progress-bar <?php echo $stock_class; ?>" 
                                                 style="width: <?php echo $percentage; ?>%"></div>
                                        </div>
                                    </span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Adjustment:</strong>
                                    <span class="<?php echo $variant['price_adjustment'] >= 0 ? 'text-success' : 'text-danger'; ?> fw-bold">
                                        <?php echo $variant['price_adjustment'] >= 0 ? '+' : ''; ?>
                                        <?php echo number_format($variant['price_adjustment'], 2); ?> ETB
                                    </span>
                                </div>
                                <div>
                                    <strong class="d-md-none me-2">Status:</strong>
                                    <span class="stock-badge <?php echo $stock_class; ?>">
                                        <span class="availability-pulse <?php echo $pulse_class; ?>"></span>
                                        <?php echo $stock_text; ?>
                                    </span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <div class="p-3 bg-light">
                                <div class="row">
                                    <div class="col-md-6">
                                        <small class="text-muted">
                                            <i class="fas fa-info-circle me-1"></i>
                                            Availability updates in real-time as customers book
                                        </small>
                                    </div>
                                    <div class="col-md-6 text-end">
                                        <small class="text-muted">
                                            Last updated: <?php echo date('H:i:s'); ?>
                                            <button class="btn btn-sm btn-outline-secondary ms-2" onclick="checkRealTimeAvailability()">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Loading Spinner -->
<div class="loading-spinner" id="loadingSpinner">
    <div class="spinner"></div>
    <p>Checking real-time availability...</p>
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
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
    // Store variant data from PHP
    const variants = <?php echo json_encode($variants); ?>;
    const basePrice = <?php echo $product['price']; ?>;
    const variantPrices = <?php echo json_encode($variant_prices); ?>;
    const variantStock = <?php echo json_encode($variant_stock); ?>;
    const variantDetails = <?php echo json_encode($variant_details); ?>;
    const availableSizes = <?php echo json_encode($available_sizes); ?>;
    const productId = <?php echo $product_id; ?>;
    const upcomingBookings = <?php echo json_encode($upcoming_bookings); ?>;
    
    let sizeRowCount = 0;
    let selectedSizes = new Set();
    let realTimeAvailability = {};
    let isCheckingAvailability = false;
    
    document.addEventListener('DOMContentLoaded', function() {
        initializePage();
        setupEventListeners();
        checkRealTimeAvailability();
        
        // Auto-refresh availability every 30 seconds
        setInterval(checkRealTimeAvailability, 30000);
    });
    
    function initializePage() {
        const sizeContainer = document.getElementById('sizeSelectionContainer');
        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        const rentalDays = document.getElementById('rentalDays');
        const displayRentalDays = document.getElementById('displayRentalDays');
        
        // Initialize with one size row
        addSizeRow();
        
        // Initialize date pickers
        if (startDate && endDate) {
            const today = new Date().toISOString().split('T')[0];
            startDate.min = today;
            
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            endDate.min = tomorrow.toISOString().split('T')[0];
            
            // Set max dates (30 days from now)
            const maxDate = new Date();
            maxDate.setDate(maxDate.getDate() + 30);
            startDate.max = maxDate.toISOString().split('T')[0];
            endDate.max = maxDate.toISOString().split('T')[0];
        }
        
        // Update progress indicator
        updateFormProgress();
    }
    
    function setupEventListeners() {
        const addSizeBtn = document.getElementById('addSizeBtn');
        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        const refreshSummary = document.getElementById('refreshSummary');
        const sizeContainer = document.getElementById('sizeSelectionContainer');
        
        if (addSizeBtn) {
            addSizeBtn.addEventListener('click', function() {
                if (sizeRowCount < availableSizes.length) {
                    addSizeRow();
                    updateFormProgress();
                } else {
                    showToast('Maximum number of different sizes reached.', 'warning');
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
                updateFormProgress();
                checkDateAvailability();
            }
        });
        
        sizeContainer.addEventListener('input', function(e) {
            if (e.target.name === 'quantity[]') {
                validateQuantity(e.target);
                updatePriceSummary();
                checkStockForAllSelections();
            }
        });
        
        if (startDate && endDate) {
            startDate.addEventListener('change', function() {
                calculateDays();
                checkDateAvailability();
                updateFormProgress();
            });
            
            endDate.addEventListener('change', function() {
                calculateDays();
                checkDateAvailability();
                updateFormProgress();
            });
        }
        
        if (refreshSummary) {
            refreshSummary.addEventListener('click', function() {
                updatePriceSummary();
                showToast('Price summary refreshed', 'success');
            });
        }
        
        // Form submission
        document.getElementById('rentalForm').addEventListener('submit', validateForm);
    }
    
    function addSizeRow(selectedSize = '', quantity = 1) {
        const rowId = `sizeRow_${sizeRowCount}`;
        const sizeSelectId = `size_${sizeRowCount}`;
        const quantityId = `quantity_${sizeRowCount}`;
        
        const rowHTML = `
            <div class="size-row" id="${rowId}">
                <div class="size-row-header">
                    <span class="size-row-title">
                        <i class="fas fa-tshirt me-2"></i>Size Selection #${sizeRowCount + 1}
                    </span>
                    ${sizeRowCount > 0 ? `
                    <button type="button" class="remove-size" onclick="removeSizeRow('${rowId}')" title="Remove this size">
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
                        <div class="price-display mt-2" id="priceDisplay_${sizeRowCount}">
                            <i class="fas fa-tag me-1"></i> Price: 
                            <span class="price-amount">0.00 ETB/day</span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Quantity</label>
                        <div class="quantity-control">
                            <button type="button" class="quantity-btn" onclick="decrementQuantity('${quantityId}')" title="Decrease quantity">
                                <i class="fas fa-minus"></i>
                            </button>
                            <input type="number" 
                                   name="quantity[]" 
                                   class="form-control quantity-input" 
                                   id="${quantityId}"
                                   value="${quantity}"
                                   min="1" 
                                   max="10"
                                   data-row-id="${rowId}"
                                   required>
                            <button type="button" class="quantity-btn" onclick="incrementQuantity('${quantityId}')" title="Increase quantity">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                        <div class="stock-info mt-2 small" id="stockInfo_${sizeRowCount}">
                            <i class="fas fa-box me-1"></i> Available: 
                            <span class="text-muted">Select a size</span>
                        </div>
                    </div>
                </div>
                <div class="real-time-availability mt-2" id="realTimeInfo_${sizeRowCount}"></div>
            </div>
        `;
        
        document.getElementById('sizeSelectionContainer').insertAdjacentHTML('beforeend', rowHTML);
        
        // Set initial values if provided
        if (selectedSize) {
            document.getElementById(sizeSelectId).value = selectedSize;
            updateSizeInfo(sizeSelectId);
        }
        
        sizeRowCount++;
        updateSelectedSizesCount();
    }
    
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
                ${size} - ${price.toFixed(2)} ETB/day (${stock} available)
            </option>`;
        });
        return options;
    }
    
    function updateSizeInfo(selectId) {
        const select = document.getElementById(selectId);
        const rowId = select.dataset.rowId;
        const size = select.value;
        const priceDisplay = document.getElementById(`priceDisplay_${rowId.split('_')[1]}`);
        const stockInfo = document.getElementById(`stockInfo_${rowId.split('_')[1]}`);
        
        if (size) {
            const price = variantPrices[size] || basePrice;
            const stock = realTimeAvailability[size] || variantStock[size] || 0;
            
            priceDisplay.innerHTML = `<i class="fas fa-tag me-1"></i> Price: 
                <span class="price-amount">${price.toFixed(2)} ETB/day</span>`;
            
            let stockClass = 'text-success';
            let stockText = `${stock} available`;
            let stockIcon = 'fa-check-circle';
            
            if (stock === 0) {
                stockClass = 'text-danger';
                stockText = 'Out of stock';
                stockIcon = 'fa-times-circle';
            } else if (stock < 3) {
                stockClass = 'text-warning';
                stockText = `Only ${stock} left!`;
                stockIcon = 'fa-exclamation-triangle';
            }
            
            stockInfo.innerHTML = `<i class="fas ${stockIcon} me-1"></i> Available: 
                <span class="${stockClass} fw-bold">${stockText}</span>`;
            
            // Update selected sizes set
            selectedSizes.add(size);
            
            // Update real-time info
            updateRealTimeInfoForRow(rowId, size);
        } else {
            priceDisplay.innerHTML = '<i class="fas fa-tag me-1"></i> Price: <span class="price-amount">0.00 ETB/day</span>';
            stockInfo.innerHTML = '<i class="fas fa-box me-1"></i> Available: <span class="text-muted">Select a size</span>';
        }
        
        updateAllSizeSelects();
        updatePriceSummary();
        checkStockForAllSelections();
    }
    
    function updateRealTimeInfoForRow(rowId, size) {
        const realTimeDiv = document.getElementById(`realTimeInfo_${rowId.split('_')[1]}`);
        if (!realTimeDiv) return;
        
        const stock = realTimeAvailability[size] || variantStock[size] || 0;
        const details = variantDetails[size] || {};
        
        let html = '';
        if (stock < 3 && stock > 0) {
            html = `
                <div class="alert alert-warning py-2 mb-0">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <small>Low stock alert! Only ${stock} item(s) available.</small>
                </div>
            `;
        } else if (stock === 0) {
            html = `
                <div class="alert alert-danger py-2 mb-0">
                    <i class="fas fa-times-circle me-2"></i>
                    <small>This size is currently out of stock.</small>
                </div>
            `;
        }
        
        realTimeDiv.innerHTML = html;
    }
    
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
    
    function updatePriceSummary() {
        let totalRentalFee = 0;
        let totalDeposit = 0;
        let totalItems = 0;
        const days = parseInt(document.getElementById('rentalDays').value) || 1;
        
        // Get all size rows
        const sizeRows = document.querySelectorAll('.size-row');
        sizeRows.forEach(row => {
            const sizeSelect = row.querySelector('.size-select');
            const quantityInput = row.querySelector('.quantity-input');
            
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
        document.getElementById('cartItemCount').textContent = totalItems;
        document.getElementById('totalAmount').textContent = (totalRentalFee + totalDeposit).toFixed(2) + ' ETB';
        
        // Update button states
        const hasValidSelection = totalItems > 0;
        document.getElementById('addToCartBtn').disabled = !hasValidSelection;
        document.getElementById('quickCheckoutBtn').disabled = !hasValidSelection;
        
        // Update progress indicator
        document.getElementById('formProgress').style.width = hasValidSelection ? '75%' : '25%';
    }
    
    function calculateDays() {
        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        const rentalDays = document.getElementById('rentalDays');
        const displayRentalDays = document.getElementById('displayRentalDays');
        
        if (startDate.value && endDate.value) {
            const start = new Date(startDate.value);
            const end = new Date(endDate.value);
            const diffTime = Math.abs(end - start);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
            
            if (diffDays > 0 && diffDays <= 30) {
                rentalDays.value = diffDays;
                displayRentalDays.textContent = diffDays;
                updatePriceSummary();
            } else if (diffDays > 30) {
                showToast('Maximum rental period is 30 days', 'warning');
                endDate.value = '';
                rentalDays.value = 1;
                displayRentalDays.textContent = '1';
            }
        }
    }
    
    async function checkRealTimeAvailability() {
        if (isCheckingAvailability) return;
        
        isCheckingAvailability = true;
        showLoading(true);
        
        try {
            const response = await fetch(`check_availability.php?product_id=${productId}`);
            const data = await response.json();
            
            if (data.success) {
                realTimeAvailability = data.availability;
                
                // Update all size displays
                const sizeRows = document.querySelectorAll('.size-row');
                sizeRows.forEach(row => {
                    const sizeSelect = row.querySelector('.size-select');
                    if (sizeSelect && sizeSelect.value) {
                        updateSizeInfo(sizeSelect.id);
                    }
                });
                
                // Update table display
                updateAvailabilityTable(data.availability);
                
                showToast('Availability updated', 'success');
            }
        } catch (error) {
            console.error('Error checking availability:', error);
        } finally {
            isCheckingAvailability = false;
            showLoading(false);
        }
    }
    
    function updateAvailabilityTable(availability) {
        const tableRows = document.querySelectorAll('.table-row');
        tableRows.forEach(row => {
            const sizeBadge = row.querySelector('.badge.bg-dark');
            if (sizeBadge) {
                const size = sizeBadge.textContent.trim();
                if (availability[size] !== undefined) {
                    const stockSpan = row.querySelector('.badge.bg-secondary');
                    if (stockSpan) {
                        const details = variantDetails[size];
                        if (details) {
                            stockSpan.innerHTML = `${availability[size]} / ${details.total_count}`;
                            
                            // Update progress bar
                            const percentage = details.total_count > 0 ? 
                                (availability[size] / details.total_count) * 100 : 0;
                            const progressBar = row.querySelector('.progress-bar');
                            if (progressBar) {
                                progressBar.style.width = `${percentage}%`;
                                
                                // Update class based on availability
                                progressBar.className = 'progress-bar ';
                                if (availability[size] > 5) {
                                    progressBar.classList.add('stock-available');
                                } else if (availability[size] > 0) {
                                    progressBar.classList.add('stock-low');
                                } else {
                                    progressBar.classList.add('stock-critical');
                                }
                            }
                        }
                    }
                    
                    // Update status badge
                    const statusBadge = row.querySelector('.stock-badge');
                    if (statusBadge) {
                        let stockClass, stockText, pulseClass;
                        
                        if (availability[size] > 5) {
                            stockClass = 'stock-available';
                            stockText = 'In Stock';
                            pulseClass = 'availability-good';
                        } else if (availability[size] > 0) {
                            stockClass = 'stock-low';
                            stockText = 'Low Stock';
                            pulseClass = 'availability-warning';
                        } else {
                            stockClass = 'stock-critical';
                            stockText = 'Out of Stock';
                            pulseClass = 'availability-critical';
                        }
                        
                        statusBadge.className = `stock-badge ${stockClass}`;
                        statusBadge.innerHTML = `
                            <span class="availability-pulse ${pulseClass}"></span>
                            ${stockText}
                        `;
                    }
                }
            }
        });
    }
    
    async function checkDateAvailability() {
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        const infoDiv = document.getElementById('dateAvailabilityInfo');
        
        if (!startDate || !endDate) return;
        
        const sizeRows = document.querySelectorAll('.size-row');
        let hasConflict = false;
        let conflictMessages = [];
        
        for (const row of sizeRows) {
            const sizeSelect = row.querySelector('.size-select');
            const quantityInput = row.querySelector('.quantity-input');
            
            if (sizeSelect && sizeSelect.value && quantityInput) {
                const size = sizeSelect.value;
                const quantity = parseInt(quantityInput.value) || 0;
                
                if (quantity > 0) {
                    try {
                        const response = await fetch('check_date_availability.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({
                                product_id: productId,
                                size: size,
                                quantity: quantity,
                                start_date: startDate,
                                end_date: endDate
                            })
                        });
                        
                        const data = await response.json();
                        
                        if (!data.available) {
                            hasConflict = true;
                            conflictMessages.push(data.message);
                        }
                    } catch (error) {
                        console.error('Error checking date availability:', error);
                    }
                }
            }
        }
        
        if (hasConflict) {
            infoDiv.innerHTML = `
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    ${conflictMessages.join('<br>')}
                </div>
            `;
        } else {
            infoDiv.innerHTML = `
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    All selected items are available for your chosen dates.
                </div>
            `;
        }
    }
    
    function checkStockForAllSelections() {
        const sizeRows = document.querySelectorAll('.size-row');
        let lowStockCount = 0;
        let outOfStockCount = 0;
        let alertMessage = '';
        
        sizeRows.forEach(row => {
            const sizeSelect = row.querySelector('.size-select');
            const quantityInput = row.querySelector('.quantity-input');
            
            if (sizeSelect && sizeSelect.value && quantityInput) {
                const size = sizeSelect.value;
                const quantity = parseInt(quantityInput.value) || 0;
                const stock = realTimeAvailability[size] || variantStock[size] || 0;
                
                if (stock === 0) {
                    outOfStockCount++;
                } else if (stock < 3) {
                    lowStockCount++;
                }
            }
        });
        
        const stockAlert = document.getElementById('stockAlert');
        const stockAlertMessage = document.getElementById('stockAlertMessage');
        
        if (outOfStockCount > 0) {
            alertMessage = `${outOfStockCount} selected size(s) are out of stock. Please update your selection.`;
            stockAlert.className = 'alert alert-danger';
            stockAlert.classList.remove('d-none');
        } else if (lowStockCount > 0) {
            alertMessage = `${lowStockCount} selected size(s) have low stock. Book now to secure your items!`;
            stockAlert.className = 'alert alert-warning';
            stockAlert.classList.remove('d-none');
        } else {
            stockAlert.classList.add('d-none');
        }
        
        stockAlertMessage.textContent = alertMessage;
    }
    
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
            updateFormProgress();
            checkStockForAllSelections();
        }
    }
    
    function incrementQuantity(inputId) {
        const input = document.getElementById(inputId);
        const currentValue = parseInt(input.value) || 0;
        const rowId = input.dataset.rowId;
        const sizeSelect = document.querySelector(`#${rowId} .size-select`);
        
        if (sizeSelect && sizeSelect.value) {
            const stock = realTimeAvailability[sizeSelect.value] || variantStock[sizeSelect.value] || 0;
            if (currentValue < Math.min(stock, 10)) {
                input.value = currentValue + 1;
                updatePriceSummary();
                checkStockForAllSelections();
            } else {
                showToast(`Maximum ${Math.min(stock, 10)} items allowed for this size`, 'warning');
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
            checkStockForAllSelections();
        }
    }
    
    function validateQuantity(input) {
        const rowId = input.dataset.rowId;
        const sizeSelect = document.querySelector(`#${rowId} .size-select`);
        
        if (sizeSelect && sizeSelect.value) {
            const stock = realTimeAvailability[sizeSelect.value] || variantStock[sizeSelect.value] || 0;
            const quantity = parseInt(input.value) || 0;
            
            if (quantity > stock) {
                input.value = stock;
                showToast(`Maximum ${stock} items available for size ${sizeSelect.value}`, 'warning');
            } else if (quantity > 10) {
                input.value = 10;
                showToast('Maximum quantity per size is 10', 'warning');
            } else if (quantity < 1) {
                input.value = 1;
            }
        }
    }
    
    function updateSelectedSizesCount() {
        const count = document.querySelectorAll('.size-row').length;
        const badge = document.getElementById('selectedSizesCount');
        if (badge) {
            badge.innerHTML = `<i class="fas fa-check-circle me-1"></i> ${count} size${count !== 1 ? 's' : ''} selected`;
        }
    }
    
    function updateFormProgress() {
        const sizeRows = document.querySelectorAll('.size-row');
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        
        let progress = 25;
        
        if (sizeRows.length > 0) {
            progress = 50;
            
            let hasValidSize = false;
            sizeRows.forEach(row => {
                const sizeSelect = row.querySelector('.size-select');
                if (sizeSelect && sizeSelect.value) {
                    hasValidSize = true;
                }
            });
            
            if (hasValidSize) progress = 75;
        }
        
        if (startDate && endDate) {
            progress = 100;
        }
        
        document.getElementById('formProgress').style.width = `${progress}%`;
    }
    
    function validateForm(e) {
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
            const quantityInput = row.querySelector('.quantity-input');
            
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
            } else if ((end - start) / (1000 * 60 * 60 * 24) > 30) {
                isValid = false;
                errorMessage = 'Maximum rental period is 30 days.';
            }
        }
        
        if (!isValid) {
            e.preventDefault();
            showToast(errorMessage, 'danger');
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
    }
    
    function showToast(message, type = 'info') {
        // Remove existing toast
        const existingToast = document.querySelector('.toast-custom');
        if (existingToast) existingToast.remove();
        
        // Create new toast
        const toast = document.createElement('div');
        toast.className = `toast-custom position-fixed top-0 end-0 m-3 p-3 bg-${type} text-white rounded shadow-lg`;
        toast.style.zIndex = '9999';
        toast.style.minWidth = '300px';
        toast.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'warning' ? 'exclamation-triangle' : type === 'danger' ? 'times-circle' : 'info-circle'} me-2"></i>
                <span>${message}</span>
            </div>
        `;
        
        document.body.appendChild(toast);
        
        // Animate in
        toast.style.transform = 'translateX(100%)';
        toast.style.transition = 'transform 0.3s ease';
        setTimeout(() => toast.style.transform = 'translateX(0)', 10);
        
        // Auto remove
        setTimeout(() => {
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
    
    function showLoading(show) {
        const spinner = document.getElementById('loadingSpinner');
        if (spinner) {
            spinner.style.display = show ? 'block' : 'none';
        }
    }
</script>

</body>
</html>