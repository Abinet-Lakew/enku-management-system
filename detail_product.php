<?php
session_start();
include 'connection.php';

// ============================================
// INITIALIZATION
// ============================================

// Check if product ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: renting.php");
    exit();
}

$product_id = intval($_GET['id']);
$is_user_logged_in = isset($_SESSION['user_id']) && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'user';

// ============================================
// FETCH PRODUCT DETAILS
// ============================================

// Fetch product details - FIXED: Using booking_items instead of bookings
$query = "
    SELECT p.*,
           (SELECT GROUP_CONCAT(filename) FROM product_images WHERE product_id = p.id) as all_images,
           (SELECT COUNT(*) FROM booking_items WHERE product_id = p.id) as booking_count
    FROM products p
    WHERE p.id = ? AND p.is_available = 1
";

$stmt = $conn->prepare($query);
if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    header("Location: renting.php?error=db_error");
    exit();
}

$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Product not found or not available
    header("Location: renting.php?error=product_not_found");
    exit();
}

$product = $result->fetch_assoc();
$all_images = !empty($product['all_images']) ? explode(',', $product['all_images']) : [];
$main_image = !empty($all_images[0]) ? $all_images[0] : 'default-dress.jpg';

// ============================================
// FETCH PRODUCT VARIANTS WITH PRICE ADJUSTMENTS
// ============================================

$variants_query = "
    SELECT pv.size, pv.quantity, pv.price_adjustment,
           (p.price + pv.price_adjustment) as final_price
    FROM products p
    JOIN product_variants pv ON p.id = pv.product_id
    WHERE p.id = ? AND pv.is_available = 1 AND pv.quantity > 0
    ORDER BY 
        CASE 
            WHEN pv.size = 'XS' THEN 1
            WHEN pv.size = 'S' THEN 2
            WHEN pv.size = 'M' THEN 3
            WHEN pv.size = 'L' THEN 4
            WHEN pv.size = 'XL' THEN 5
            WHEN pv.size = 'XXL' THEN 6
            WHEN pv.size = 'XXXL' THEN 7
            WHEN pv.size = 'Custom' THEN 8
            ELSE 9
        END
";

$variants_stmt = $conn->prepare($variants_query);
if (!$variants_stmt) {
    error_log("Prepare variants failed: " . $conn->error);
    $available_variants = [];
    $total_quantity = 0;
    $base_price = $product['price'];
    $has_variants = false;
} else {
    $variants_stmt->bind_param("i", $product_id);
    $variants_stmt->execute();
    $variants_result = $variants_stmt->get_result();
    $available_variants = [];
    $total_quantity = 0;
    $base_price = $product['price'];
    $has_variants = false;

    while ($variant_row = $variants_result->fetch_assoc()) {
        $available_variants[] = $variant_row;
        $total_quantity += $variant_row['quantity'];
        $has_variants = true;
    }
}

$is_available = $total_quantity > 0;

// If no variants exist or all variants are out of stock, check if product has direct quantity
if (!$has_variants) {
    // Check if product has quantity in products table (legacy support)
    if (isset($product['quantity']) && $product['quantity'] > 0) {
        $available_variants[] = [
            'size' => 'Standard',
            'quantity' => $product['quantity'],
            'price_adjustment' => 0,
            'final_price' => $base_price
        ];
        $total_quantity = $product['quantity'];
        $is_available = true;
        $has_variants = true;
    } else {
        $available_variants[] = [
            'size' => 'Standard',
            'quantity' => 0,
            'price_adjustment' => 0,
            'final_price' => $base_price
        ];
        $total_quantity = 0;
        $is_available = false;
    }
}

// ============================================
// PARSE WORK TYPE FOR DISPLAY
// ============================================
$work_types = [];
if (!empty($product['work_type'])) {
    $work_types = explode(',', $product['work_type']);
    $work_types = array_map('trim', $work_types);
    $work_types = array_filter($work_types);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($product['name']) ?> | Enku Design</title>
    <meta name="description" content="<?= htmlspecialchars($product['description']) ?>">
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --gold: #D4AF37;
            --dark-gold: #B8860B;
            --brown: #8B4513;
            --light-brown: #A0522D;
            --cream: #F5F5DC;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8f9fa;
            color: #333;
        }
        
        .product-detail-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        
        .product-header {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }
        
        .product-title {
            font-family: 'Playfair Display', serif;
            font-size: 2.5rem;
            color: var(--brown);
            margin-bottom: 10px;
        }
        
        .product-designer {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 20px;
        }
        
        .product-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        
        @media (max-width: 768px) {
            .product-content {
                grid-template-columns: 1fr;
            }
        }
        
        .product-images {
            position: sticky;
            top: 20px;
        }
        
        .product-image-container {
            position: relative;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-bottom: 15px;
        }
        
        .main-image {
            width: 100%;
            height: 500px;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        
        .product-image-container:hover .main-image {
            transform: scale(1.02);
        }
        
        .image-thumbnails {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .thumbnail {
            width: 80px;
            height: 80px;
            border-radius: 10px;
            overflow: hidden;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .thumbnail.active {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.3);
        }
        
        .thumbnail:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .thumbnail img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .thumbnail-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.8rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .thumbnail:hover .thumbnail-overlay {
            opacity: 1;
        }
        
        .product-info {
            padding: 30px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        
        .product-price-section {
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .price-display {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--brown);
            margin-bottom: 5px;
        }
        
        .price-unit {
            font-size: 1rem;
            color: #666;
        }
        
        .availability-badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 25px;
            font-weight: 600;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        
        .available {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }
        
        .unavailable {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.3);
        }
        
        .product-description {
            margin-bottom: 25px;
            line-height: 1.7;
            color: #555;
            font-size: 1.05rem;
        }
        
        .product-specs {
            margin-bottom: 30px;
        }
        
        .specs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .spec-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            border-left: 4px solid var(--gold);
        }
        
        .spec-label {
            font-weight: 600;
            color: var(--brown);
            font-size: 0.9rem;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .spec-value {
            color: #555;
            font-size: 1rem;
        }
        
        .size-selection {
            margin-bottom: 30px;
            padding: 25px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            border: 1px solid #dee2e6;
        }
        
        .size-section-title {
            font-weight: 700;
            color: var(--brown);
            margin-bottom: 20px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }
        
        .size-section-title i {
            margin-right: 10px;
            color: var(--gold);
        }
        
        .size-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 15px;
        }
        
        .size-option-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid #dee2e6;
            position: relative;
            overflow: hidden;
        }
        
        .size-option-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border-color: var(--gold);
        }
        
        .size-option-card.selected {
            background: linear-gradient(135deg, var(--gold), var(--dark-gold));
            border-color: var(--gold);
            color: white;
            box-shadow: 0 10px 25px rgba(212, 175, 55, 0.3);
        }
        
        .size-option-card.unavailable {
            opacity: 0.6;
            cursor: not-allowed;
            background: #f8f9fa;
        }
        
        .size-option-card.unavailable:hover {
            transform: none;
            box-shadow: none;
            border-color: #dee2e6;
        }
        
        .size-name {
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--brown);
        }
        
        .size-option-card.selected .size-name {
            color: white;
        }
        
        .size-price {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }
        
        .size-option-card.selected .size-price {
            color: white;
        }
        
        .size-availability {
            font-size: 0.9rem;
            color: #666;
            padding: 4px 10px;
            background: #e9ecef;
            border-radius: 20px;
            display: inline-block;
        }
        
        .size-option-card.selected .size-availability {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        
        .size-option-card.unavailable .size-availability {
            background: #dc3545;
            color: white;
        }
        
        .action-section {
            margin-top: 40px;
            padding: 30px;
            background: linear-gradient(135deg, #fff8e1, #fff3cd);
            border-radius: 15px;
            border: 1px solid var(--gold);
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .btn-rent {
            flex: 2;
            background: linear-gradient(135deg, var(--brown) 0%, var(--light-brown) 100%);
            color: white;
            border: none;
            padding: 18px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1.1rem;
            text-align: center;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(139, 69, 19, 0.3);
        }
        
        .btn-rent:hover {
            background: linear-gradient(135deg, var(--light-brown) 0%, var(--brown) 100%);
            color: white;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(139, 69, 19, 0.4);
        }
        
        .btn-rent:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .btn-rent i, .btn-view-all i {
            margin-right: 10px;
            font-size: 1.2rem;
        }
        
        .btn-view-all {
            flex: 1;
            background: white;
            border: 2px solid var(--gold);
            color: var(--gold);
            padding: 18px;
            border-radius: 10px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .btn-view-all:hover {
            background: var(--gold);
            color: white;
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }
        
        .login-prompt {
            background: rgba(23, 162, 184, 0.1);
            border: 1px solid rgba(23, 162, 184, 0.3);
            border-radius: 10px;
            padding: 20px;
            margin-top: 25px;
            text-align: center;
            color: #0c5460;
        }
        
        .login-prompt i {
            color: #17a2b8;
            margin-right: 10px;
        }
        
        .login-prompt a {
            color: var(--brown);
            font-weight: 600;
            text-decoration: none;
            border-bottom: 2px solid var(--gold);
            padding-bottom: 2px;
            margin: 0 5px;
        }
        
        .login-prompt a:hover {
            color: var(--light-brown);
        }
        
        .product-stats {
            display: flex;
            gap: 20px;
            margin-top: 30px;
            padding: 25px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .stat-item {
            text-align: center;
            flex: 1;
            padding: 15px;
            border-right: 1px solid #eee;
        }
        
        .stat-item:last-child {
            border-right: none;
        }
        
        .stat-value {
            display: block;
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--brown);
            margin-bottom: 5px;
        }
        
        .stat-label {
            display: block;
            font-size: 0.9rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            margin-bottom: 30px;
            color: var(--brown);
            text-decoration: none;
            font-weight: 600;
            padding: 10px 20px;
            background: white;
            border-radius: 50px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        
        .back-link:hover {
            background: var(--gold);
            color: white;
            transform: translateX(-5px);
            text-decoration: none;
        }
        
        .back-link i {
            margin-right: 10px;
            transition: transform 0.3s ease;
        }
        
        .back-link:hover i {
            transform: translateX(-3px);
        }
        
        .category-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }
        
        .category-tag {
            background: rgba(212, 175, 55, 0.1);
            color: var(--gold);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            border: 1px solid rgba(212, 175, 55, 0.3);
        }
        
        .work-type-icon {
            margin-right: 5px;
        }
        
        .selected-size-info {
            background: rgba(212, 175, 55, 0.1);
            border: 2px dashed var(--gold);
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            text-align: center;
            display: none;
        }
        
        .selected-size-info.show {
            display: block;
            animation: fadeIn 0.5s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .size-guide-link {
            text-align: right;
            margin-top: 10px;
        }
        
        .size-guide-link a {
            color: var(--brown);
            text-decoration: none;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
        }
        
        .size-guide-link a:hover {
            color: var(--light-brown);
            text-decoration: underline;
        }
        
        .stock-indicator {
            height: 6px;
            background: #e9ecef;
            border-radius: 3px;
            margin-top: 10px;
            overflow: hidden;
        }
        
        .stock-fill {
            height: 100%;
            background: linear-gradient(135deg, #28a745, #20c997);
            border-radius: 3px;
            transition: width 0.5s ease;
        }
        
        .stock-low .stock-fill {
            background: linear-gradient(135deg, #fd7e14, #ffc107);
        }
        
        .stock-out .stock-fill {
            background: linear-gradient(135deg, #dc3545, #c82333);
            width: 100% !important;
        }
        
        .error-container {
            text-align: center;
            padding: 100px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        
        .error-icon {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 20px;
        }
        
        .error-message {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 30px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php include 'nav.php'; ?>
    
    <div class="product-detail-container">
        <a href="renting.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to All Dresses
        </a>
        
        <?php if (isset($_GET['error'])): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php 
                $errors = [
                    'product_not_found' => 'The product you are looking for is not available or has been removed.',
                    'db_error' => 'Database error occurred. Please try again later.',
                ];
                echo $errors[$_GET['error']] ?? 'An error occurred.';
                ?>
            </div>
        <?php endif; ?>
        
        <div class="product-header">
            <h1 class="product-title"><?= htmlspecialchars($product['name']) ?></h1>
            <div class="product-designer">
                <i class="fas fa-user-tie me-2"></i>Designer: <?= htmlspecialchars($product['designer'] ?? 'Enku Design') ?>
            </div>
            
            <?php if (!empty($work_types)): ?>
            <div class="category-tags">
                <?php foreach ($work_types as $type): ?>
                <span class="category-tag">
                    <i class="fas fa-<?= getCategoryIcon($type) ?> work-type-icon"></i>
                    <?= htmlspecialchars($type) ?>
                </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="product-content">
            <!-- Product Images -->
            <div class="product-images">
                <div class="product-image-container">
                    <img id="mainImage" src="uploads/<?= htmlspecialchars($main_image) ?>" 
                         class="main-image" 
                         alt="<?= htmlspecialchars($product['name']) ?>"
                         onerror="this.src='https://images.unsplash.com/photo-1595777457583-95e059d581b8?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80'">
                </div>
                
                <?php if (count($all_images) > 1): ?>
                <div class="image-thumbnails">
                    <?php foreach ($all_images as $index => $image): ?>
                    <div class="thumbnail <?= $index === 0 ? 'active' : '' ?>" 
                         onclick="changeImage('<?= htmlspecialchars($image) ?>', this)">
                        <img src="uploads/<?= htmlspecialchars($image) ?>" 
                             alt="Thumbnail <?= $index + 1 ?>">
                        <div class="thumbnail-overlay">
                            View
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Product Info -->
            <div class="product-info">
                <div class="product-price-section">
                    <div class="<?= $is_available ? 'availability-badge available' : 'availability-badge unavailable' ?>">
                        <i class="fas fa-<?= $is_available ? 'check-circle' : 'times-circle' ?> me-2"></i>
                        <?= $is_available ? 'AVAILABLE FOR RENTAL' : 'CURRENTLY UNAVAILABLE' ?>
                    </div>
                    
                    <div class="price-display">
                        ETB <?= number_format($base_price, 2) ?>
                        <span class="price-unit">/ day (Base Price)</span>
                    </div>
                    <small class="text-muted">Prices vary by size as shown below</small>
                </div>
                
                <p class="product-description">
                    <?= htmlspecialchars($product['description'] ?? 'This beautiful traditional Ethiopian dress is perfect for special occasions, crafted with exquisite attention to detail and cultural authenticity.') ?>
                </p>
                
                <div class="product-specs">
                    <h5 class="mb-3" style="color: var(--brown); font-weight: 600;">
                        <i class="fas fa-info-circle me-2"></i>Product Details
                    </h5>
                    <div class="specs-grid">
                        <div class="spec-card">
                            <div class="spec-label">Material</div>
                            <div class="spec-value"><?= htmlspecialchars($product['material'] ?? 'Premium Quality Fabric') ?></div>
                        </div>
                        <div class="spec-card">
                            <div class="spec-label">Color</div>
                            <div class="spec-value"><?= htmlspecialchars($product['color'] ?? 'Traditional Colors') ?></div>
                        </div>
                        <div class="spec-card">
                            <div class="spec-label">Total Bookings</div>
                            <div class="spec-value"><?= $product['booking_count'] ?? 0 ?> times</div>
                        </div>
                        <div class="spec-card">
                            <div class="spec-label">Added Date</div>
                            <div class="spec-value"><?= date('M d, Y', strtotime($product['created_at'])) ?></div>
                        </div>
                    </div>
                </div>
                
                <!-- Size Selection Section -->
                <div class="size-selection">
                    <div class="size-section-title">
                        <i class="fas fa-ruler-combined"></i>
                        Available Sizes & Pricing
                    </div>
                    
                    <?php if ($has_variants && count($available_variants) > 0): ?>
                    <div class="size-grid">
                        <?php foreach ($available_variants as $index => $variant): 
                            $is_in_stock = $variant['quantity'] > 0;
                            $stock_percentage = min(100, ($variant['quantity'] / 10) * 100);
                            $stock_class = '';
                            if ($variant['quantity'] <= 2) {
                                $stock_class = 'stock-low';
                            }
                            if ($variant['quantity'] == 0) {
                                $stock_class = 'stock-out';
                            }
                        ?>
                        <div class="size-option-card <?= $index === 0 && $is_in_stock ? 'selected' : '' ?> <?= !$is_in_stock ? 'unavailable' : '' ?>" 
                             data-size="<?= htmlspecialchars($variant['size']) ?>"
                             data-price="<?= $variant['final_price'] ?>"
                             data-quantity="<?= $variant['quantity'] ?>"
                             onclick="<?= $is_in_stock ? "selectSize(this)" : "" ?>">
                            
                            <div class="size-name"><?= htmlspecialchars($variant['size']) ?></div>
                            <div class="size-price">ETB <?= number_format($variant['final_price'], 2) ?></div>
                            <div class="size-availability">
                                <?php if ($is_in_stock): ?>
                                    <?= $variant['quantity'] ?> available
                                <?php else: ?>
                                    Out of stock
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($is_in_stock): ?>
                            <div class="stock-indicator <?= $stock_class ?>">
                                <div class="stock-fill" style="width: <?= $stock_percentage ?>%"></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($variant['price_adjustment'] > 0): ?>
                            <small class="text-muted mt-2 d-block">
                                +ETB <?= number_format($variant['price_adjustment'], 2) ?> adjustment
                            </small>
                            <?php elseif ($variant['price_adjustment'] < 0): ?>
                            <small class="text-success mt-2 d-block">
                                -ETB <?= number_format(abs($variant['price_adjustment']), 2) ?> discount
                            </small>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="selected-size-info" id="selectedSizeInfo">
                        <strong>Selected:</strong> <span id="selectedSizeText"><?= htmlspecialchars($available_variants[0]['size']) ?></span>
                        • <strong>Price:</strong> ETB <span id="selectedPriceText"><?= number_format($available_variants[0]['final_price'], 2) ?></span>/day
                        • <strong>Available:</strong> <span id="selectedQuantityText"><?= $available_variants[0]['quantity'] ?></span> items
                    </div>
                    
                    <div class="size-guide-link">
                        <a href="#">
                            <i class="fas fa-question-circle me-2"></i> Need help with sizing?
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This product is currently out of stock. Please check back later or contact us for custom orders.
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Action Section -->
                <div class="action-section">
                    <h5 class="mb-3" style="color: var(--brown);">
                        <i class="fas fa-shopping-cart me-2"></i>Ready to Rent?
                    </h5>
                    
                    <div class="action-buttons">
                        <?php if ($is_user_logged_in): ?>
                            <?php if ($is_available): ?>
                            <a href="renting_process.php?id=<?= $product_id ?>" class="btn-rent" id="rentButton">
                                <i class="fas fa-calendar-plus"></i> Rent Now
                            </a>
                            <?php else: ?>
                            <button class="btn-rent" disabled>
                                <i class="fas fa-bell"></i> Notify When Available
                            </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <a href="login.php" class="btn-rent">
                                <i class="fas fa-sign-in-alt"></i> Login to Rent
                            </a>
                        <?php endif; ?>
                        
                        <a href="renting.php" class="btn-view-all">
                            <i class="fas fa-tshirt"></i> Browse More
                        </a>
                    </div>
                    
                    <?php if (!$is_user_logged_in): ?>
                    <div class="login-prompt">
                        <i class="fas fa-info-circle"></i>
                        You need an account to rent dresses. 
                        <a href="login.php">Login</a> or <a href="register.php">Create an account</a> to continue.
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Product Stats -->
                <div class="product-stats">
                    <div class="stat-item">
                        <span class="stat-value"><?= $product['booking_count'] ?? 0 ?></span>
                        <span class="stat-label">Times Rented</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value"><?= $total_quantity ?></span>
                        <span class="stat-label">Total Available</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value">
                            <?php 
                            $days_ago = floor((time() - strtotime($product['created_at'])) / (60 * 60 * 24));
                            echo $days_ago == 0 ? 'Today' : $days_ago . ' days';
                            ?>
                        </span>
                        <span class="stat-label">Listed Ago</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <?php include 'footer.php'; ?>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let selectedSize = null;
        let selectedPrice = null;
        
        function changeImage(imageSrc, thumbnailElement) {
            // Update main image
            const mainImage = document.getElementById('mainImage');
            mainImage.style.opacity = '0';
            
            setTimeout(() => {
                mainImage.src = 'uploads/' + imageSrc;
                mainImage.style.opacity = '1';
            }, 200);
            
            // Update active thumbnail
            document.querySelectorAll('.thumbnail').forEach(thumb => {
                thumb.classList.remove('active');
            });
            thumbnailElement.classList.add('active');
        }
        
        function selectSize(sizeElement) {
            // Skip if unavailable
            if (sizeElement.classList.contains('unavailable')) return;
            
            // Remove selected class from all size options
            document.querySelectorAll('.size-option-card').forEach(option => {
                option.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            sizeElement.classList.add('selected');
            
            // Get selected data
            selectedSize = sizeElement.dataset.size;
            selectedPrice = sizeElement.dataset.price;
            const selectedQuantity = sizeElement.dataset.quantity;
            
            // Update selected size info display
            const sizeInfo = document.getElementById('selectedSizeInfo');
            document.getElementById('selectedSizeText').textContent = selectedSize;
            document.getElementById('selectedPriceText').textContent = parseFloat(selectedPrice).toFixed(2);
            document.getElementById('selectedQuantityText').textContent = selectedQuantity;
            
            // Show the info panel with animation
            sizeInfo.classList.add('show');
            
            // Update rent button URL with selected size
            const rentButton = document.getElementById('rentButton');
            if (rentButton) {
                const productId = <?= $product_id ?>;
                rentButton.href = `renting_process.php?id=${productId}&size=${encodeURIComponent(selectedSize)}`;
            }
        }
        
        // Initialize first available size as selected
        document.addEventListener('DOMContentLoaded', function() {
            const firstAvailableSize = document.querySelector('.size-option-card:not(.unavailable)');
            if (firstAvailableSize) {
                selectSize(firstAvailableSize);
            } else {
                // If no size is available, disable rent button
                const rentButton = document.getElementById('rentButton');
                if (rentButton) {
                    rentButton.href = 'javascript:void(0)';
                    rentButton.onclick = function() { return false; };
                    rentButton.style.opacity = '0.6';
                    rentButton.style.cursor = 'not-allowed';
                }
            }
            
            // Add click animation to thumbnails
            document.querySelectorAll('.thumbnail').forEach(thumb => {
                thumb.addEventListener('click', function() {
                    this.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 200);
                });
            });
        });
    </script>
</body>
</html>

<?php
// Helper function to get category icon
function getCategoryIcon($categoryName) {
    $icons = [
        'Wedding' => 'fas fa-ring',
        'Traditional' => 'fas fa-landmark',
        'Ceremonial' => 'fas fa-gem',
        'Modern' => 'fas fa-star',
        'Cultural' => 'fas fa-globe-africa',
        'Festival' => 'fas fa-music',
        'Bridal' => 'fas fa-heart',
        'Formal' => 'fas fa-user-tie',
        'Casual' => 'fas fa-tshirt',
        'Ethiopian' => 'fas fa-flag',
        'Habesha' => 'fas fa-crown',
        'Kemis' => 'fas fa-tshirt',
        'Special Occasion' => 'fas fa-glass-cheers',
        'Kids' => 'fas fa-child'
    ];
    
    if (empty($categoryName)) return 'fas fa-tshirt';
    
    $categoryName = strtolower($categoryName);
    foreach ($icons as $key => $icon) {
        if (strpos($categoryName, strtolower($key)) !== false) {
            return $icon;
        }
    }
    
    return 'fas fa-tshirt';
}
?>