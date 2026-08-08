<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// ============================================
// CONFIGURATION & INITIALIZATION
// ============================================
define('ITEMS_PER_PAGE', 12);
define('DEFAULT_SORT', 'newest');

// Check user authentication and role
$is_user_logged_in = isset($_SESSION['user_id']) && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'user';

// Initialize cart count
$cart_count = 0;
if(isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'] ?? 1;
    }
}

// ============================================
// FILTER PARAMETERS
// ============================================
$filter_params = [
    'search' => isset($_GET['search']) ? $conn->real_escape_string(trim($_GET['search'])) : '',
    'category' => isset($_GET['category']) ? $conn->real_escape_string(trim($_GET['category'])) : '',
    'sort' => isset($_GET['sort']) ? $conn->real_escape_string(trim($_GET['sort'])) : DEFAULT_SORT,
    'price' => isset($_GET['price']) ? $_GET['price'] : '',
    'special' => isset($_GET['special']) ? $conn->real_escape_string(trim($_GET['special'])) : '',
    'size' => isset($_GET['size']) ? $conn->real_escape_string(trim($_GET['size'])) : '',
    'page' => max(1, intval($_GET['page'] ?? 1))
];

// ============================================
// DATABASE QUERIES - UPDATED FOR ITEM TRACKING
// ============================================

/**
 * Get categories for filter dropdown
 */
function getCategories($conn) {
    $categories = [];
    $query = "
        SELECT DISTINCT work_type 
        FROM products 
        WHERE work_type IS NOT NULL 
        AND work_type != '' 
        AND is_available = 1
        AND EXISTS (
            SELECT 1 FROM product_variants pv 
            JOIN product_items pi ON pv.id = pi.variant_id
            WHERE pv.product_id = products.id 
            AND pi.status = 'available'
            AND pv.is_available = 1
        )
    ";
    
    $result = $conn->query($query);
    
    if ($result) {
        while($row = $result->fetch_assoc()) {
            $types = explode(',', $row['work_type']);
            foreach($types as $type) {
                $type = trim($type);
                if($type) {
                    if(!isset($categories[$type])) {
                        $categories[$type] = 0;
                    }
                    $categories[$type]++;
                }
            }
        }
    }
    
    // Sort categories by count
    arsort($categories);
    
    return $categories;
}

/**
 * Get sizes for filter dropdown
 */
function getSizes($conn) {
    $sizes = [];
    $query = "
        SELECT DISTINCT pv.size
        FROM product_variants pv
        JOIN product_items pi ON pv.id = pi.variant_id
        WHERE pv.size IS NOT NULL 
        AND pv.size != ''
        AND pv.is_available = 1
        AND pi.status = 'available'
        AND EXISTS (
            SELECT 1 FROM products p 
            WHERE p.id = pv.product_id 
            AND p.is_available = 1
        )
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
    
    $result = $conn->query($query);
    
    if ($result) {
        while($row = $result->fetch_assoc()) {
            $sizes[] = $row['size'];
        }
    }
    
    return $sizes;
}

/**
 * Get available quantity for a specific product and size
 */
function getAvailableQuantity($conn, $product_id, $size) {
    $query = "
        SELECT COUNT(pi.id) as available_count
        FROM product_items pi
        JOIN product_variants pv ON pi.variant_id = pv.id
        WHERE pv.product_id = ? 
        AND pv.size = ?
        AND pi.status = 'available'
        AND pv.is_available = 1
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("is", $product_id, $size);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return $row['available_count'] ?? 0;
}

/**
 * Get products with filters - UPDATED FOR ITEM AVAILABILITY
 */
function getFilteredProducts($conn, $params) {
    $where_conditions = ["p.is_available = 1"];
    $having_conditions = [];
    $joins = [];
    $params_array = [];

    // Search filter
    if (!empty($params['search'])) {
        $where_conditions[] = "(p.name LIKE ? OR p.description LIKE ? OR p.designer LIKE ? OR p.work_type LIKE ?)";
        $search_term = "%{$params['search']}%";
        $params_array = array_merge($params_array, [$search_term, $search_term, $search_term, $search_term]);
    }

    // Category filter
    if (!empty($params['category'])) {
        $where_conditions[] = "p.work_type LIKE ?";
        $params_array[] = "%{$params['category']}%";
    }

    // Price filter
    if (!empty($params['price'])) {
        $price_conditions = [
            '0-300' => "p.price <= 300",
            '300-500' => "p.price > 300 AND p.price <= 500",
            '500-1000' => "p.price > 500 AND p.price <= 1000",
            '1000-2000' => "p.price > 1000 AND p.price <= 2000",
            '2000+' => "p.price > 2000",
            '0-500' => "p.price <= 500"
        ];
        
        if (isset($price_conditions[$params['price']])) {
            $where_conditions[] = $price_conditions[$params['price']];
        }
    }

    // Size filter (requires JOIN with product_variants)
    $size_join_added = false;
    if (!empty($params['size'])) {
        $joins[] = "INNER JOIN product_variants pv ON p.id = pv.product_id";
        $where_conditions[] = "pv.size = ? AND pv.is_available = 1";
        $params_array[] = $params['size'];
        $size_join_added = true;
    }

    // Special filters
    if (!empty($params['special'])) {
        switch ($params['special']) {
            case 'new':
                $where_conditions[] = "p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                break;
            case 'popular':
                $having_conditions[] = "booking_count > 5";
                break;
            case 'featured':
                $where_conditions[] = "p.is_featured = 1";
                break;
        }
    }

    // Check if product has available items in stock
    $where_conditions[] = "EXISTS (
        SELECT 1 FROM product_variants pv2 
        JOIN product_items pi ON pv2.id = pi.variant_id
        WHERE pv2.product_id = p.id 
        AND pv2.is_available = 1
        AND pi.status = 'available'
        " . (!empty($params['size']) ? "AND pv2.size = ?" : "") . "
    )";
    
    if (!empty($params['size']) && $size_join_added) {
        $params_array[] = $params['size'];
    }

    // Build WHERE clause
    $where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

    // Build HAVING clause
    $having_clause = !empty($having_conditions) ? "HAVING " . implode(" AND ", $having_conditions) : "";

    // Build JOIN clause
    $join_clause = implode(" ", $joins);

    // Build ORDER BY clause
    $order_by = match($params['sort']) {
        'price_low' => "ORDER BY p.price ASC",
        'price_high' => "ORDER BY p.price DESC",
        'name' => "ORDER BY p.name ASC",
        'popular' => "ORDER BY booking_count DESC",
        default => "ORDER BY p.created_at DESC"
    };

    // Pagination
    $limit = ITEMS_PER_PAGE;
    $offset = ($params['page'] - 1) * ITEMS_PER_PAGE;
    $pagination_clause = "LIMIT ? OFFSET ?";
    $params_array[] = $limit;
    $params_array[] = $offset;

    // Main query - Get available item count from product_items
    $available_items_select = "(
        SELECT COUNT(pi.id)
        FROM product_variants pv3 
        JOIN product_items pi ON pv3.id = pi.variant_id
        WHERE pv3.product_id = p.id 
        AND pv3.is_available = 1
        AND pi.status = 'available'
    ) as available_items_count";

    $query = "
        SELECT 
            p.*,
            (SELECT filename FROM product_images WHERE product_id = p.id AND is_main = 1 LIMIT 1) as main_image,
            (SELECT GROUP_CONCAT(filename) FROM product_images WHERE product_id = p.id) as all_images,
            (SELECT COUNT(*) FROM booking_items WHERE product_id = p.id) as booking_count,
            {$available_items_select}
        FROM products p
        {$join_clause}
        {$where_clause}
        GROUP BY p.id
        {$having_clause}
        {$order_by}
        {$pagination_clause}
    ";

    // Prepare and execute statement
    $stmt = $conn->prepare($query);
    
    if ($stmt) {
        // Bind parameters if any
        if (!empty($params_array)) {
            $types = '';
            foreach ($params_array as $param) {
                if (is_int($param)) {
                    $types .= 'i';
                } else {
                    $types .= 's';
                }
            }
            $stmt->bind_param($types, ...$params_array);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        return $result;
    } else {
        error_log("Prepare failed: " . $conn->error);
        return false;
    }
}

/**
 * Get total products count for pagination - UPDATED
 */
function getTotalProductsCount($conn, $params) {
    $where_conditions = ["p.is_available = 1"];
    $joins = [];
    $params_array = [];

    // Search filter
    if (!empty($params['search'])) {
        $where_conditions[] = "(p.name LIKE ? OR p.description LIKE ? OR p.designer LIKE ? OR p.work_type LIKE ?)";
        $search_term = "%{$params['search']}%";
        $params_array = array_merge($params_array, [$search_term, $search_term, $search_term, $search_term]);
    }

    // Category filter
    if (!empty($params['category'])) {
        $where_conditions[] = "p.work_type LIKE ?";
        $params_array[] = "%{$params['category']}%";
    }

    // Size filter
    if (!empty($params['size'])) {
        $joins[] = "INNER JOIN product_variants pv ON p.id = pv.product_id";
        $where_conditions[] = "pv.size = ? AND pv.is_available = 1";
        $params_array[] = $params['size'];
    }

    // Check if product has available items
    $where_conditions[] = "EXISTS (
        SELECT 1 FROM product_variants pv2 
        JOIN product_items pi ON pv2.id = pi.variant_id
        WHERE pv2.product_id = p.id 
        AND pv2.is_available = 1
        AND pi.status = 'available'
        " . (!empty($params['size']) ? "AND pv2.size = ?" : "") . "
    )";
    
    if (!empty($params['size'])) {
        $params_array[] = $params['size'];
    }

    $where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";
    $join_clause = implode(" ", $joins);

    $query = "
        SELECT COUNT(DISTINCT p.id) as total
        FROM products p
        {$join_clause}
        {$where_clause}
    ";

    $stmt = $conn->prepare($query);
    
    if ($stmt && !empty($params_array)) {
        $types = str_repeat('s', count($params_array));
        $stmt->bind_param($types, ...$params_array);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } elseif ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    }
    
    return 0;
}

// ============================================
// DATA FETCHING
// ============================================
$products_result = getFilteredProducts($conn, $filter_params);
$total_products = getTotalProductsCount($conn, $filter_params);
$categories = getCategories($conn);
$sizes = getSizes($conn);
$total_pages = ceil($total_products / ITEMS_PER_PAGE);

// ============================================
// HTML GENERATION FUNCTIONS - UPDATED
// ============================================

/**
 * Get category icon
 */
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
        'Special Occasion' => 'fas fa-glass-cheers'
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

/**
 * Generate product card HTML - UPDATED FOR ITEM AVAILABILITY
 */
function generateProductCard($product, $is_user_logged_in) {
    $product_id = $product['id'];
    $main_image = $product['main_image'] ?? 'default-dress.jpg';
    $all_images = !empty($product['all_images']) ? explode(',', $product['all_images']) : [];
    
    if (!empty($main_image) && !in_array($main_image, $all_images)) {
        array_unshift($all_images, $main_image);
    }
    
    $image_count = count($all_images);
    $available_items = $product['available_items_count'] ?? 0;
    $is_available = $available_items > 0;
    
    // Determine stock status
    $stock_status = '';
    $stock_class = '';
    if ($available_items == 0) {
        $stock_status = 'Out of Stock';
        $stock_class = 'stock-out';
    } elseif ($available_items <= 2) {
        $stock_status = 'Low Stock';
        $stock_class = 'stock-low';
    } else {
        $stock_status = 'In Stock';
        $stock_class = 'stock-in';
    }
    
    ob_start(); ?>
    
    <div class="product-card" 
         data-id="<?= $product_id ?>"
         data-category="<?= htmlspecialchars($product['work_type'] ?? 'Traditional') ?>" 
         data-price="<?= $product['price'] ?>"
         data-name="<?= htmlspecialchars($product['name']) ?>">
        
        <!-- Product Image -->
        <div class="product-image-container" onclick="window.location.href='detail_product.php?id=<?= $product_id ?>'">
            <img src="uploads/<?= htmlspecialchars($main_image) ?>" 
                 class="product-image" 
                 alt="<?= htmlspecialchars($product['name']) ?>"
                 onerror="this.src='https://images.unsplash.com/photo-1595777457583-95e059d581b8?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80'">
            
            <?php if($image_count > 1): ?>
            <div class="multi-image-indicator">
                <i class="fas fa-images"></i>
                <?= $image_count ?> Photos
            </div>
            <?php endif; ?>
            
            <!-- Product Badges -->
            <div class="product-badges">
                <?php if($is_available): ?>
                    <?php if($available_items <= 2): ?>
                    <div class="product-badge badge-warning">
                        <i class="fas fa-exclamation-triangle"></i> ONLY <?= $available_items ?> LEFT
                    </div>
                    <?php else: ?>
                    <div class="product-badge badge-success">
                        <i class="fas fa-check-circle"></i> IN STOCK
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                <div class="product-badge badge-danger">
                    <i class="fas fa-times-circle"></i> OUT OF STOCK
                </div>
                <?php endif; ?>
                
                <?php if(strtotime($product['created_at']) > strtotime('-7 days')): ?>
                <div class="product-badge badge-new">
                    <i class="fas fa-bolt"></i> NEW
                </div>
                <?php endif; ?>
                
                <?php if($product['booking_count'] > 10): ?>
                <div class="product-badge badge-popular">
                    <i class="fas fa-fire"></i> POPULAR
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Product Info -->
        <div class="product-info">
            <h3 class="product-title" onclick="window.location.href='detail_product.php?id=<?= $product_id ?>'" style="cursor: pointer;">
                <?= htmlspecialchars($product['name']) ?>
            </h3>
            
            <div class="product-designer">
                <i class="fas fa-user-tie"></i>
                Designer: <?= htmlspecialchars($product['designer'] ?? 'Enku Design') ?>
            </div>
            
            <div class="product-price">
                ETB <?= number_format($product['price'], 2) ?>
                <span class="price-unit">/ day</span>
            </div>
            
            <!-- Stock Status -->
            <div class="stock-status mb-3">
                <span class="badge bg-<?= $is_available ? 'success' : 'danger' ?>">
                    <i class="fas fa-<?= $is_available ? 'check' : 'times' ?> me-1"></i>
                    <?= $stock_status ?>
                </span>
                <?php if($is_available): ?>
                <small class="text-muted ms-2"><?= $available_items ?> item(s) available</small>
                <?php endif; ?>
            </div>
            
            <!-- Product Meta -->
            <div class="product-meta">
                <div class="meta-item">
                    <span class="meta-value"><?= $product['booking_count'] ?? 0 ?></span>
                    <span class="meta-label">Bookings</span>
                </div>
                <div class="meta-item">
                    <span class="meta-value"><?= $available_items ?></span>
                    <span class="meta-label">In Stock</span>
                </div>
                <div class="meta-item">
                    <span class="meta-value"><?= date('M d', strtotime($product['created_at'])) ?></span>
                    <span class="meta-label">Added</span>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="action-buttons">
                <?php if ($is_user_logged_in): ?>
                    <?php if($is_available): ?>
                    <div class="btn-group w-100" role="group">
                        <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-view-details">
                            <i class="fas fa-eye me-2"></i> View Details
                        </a>
                        <a href="renting_process.php?id=<?= $product_id ?>" class="btn btn-rent-now">
                            <i class="fas fa-calendar-plus me-2"></i> Rent Now
                        </a>
                    </div>
                    <?php else: ?>
                    <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-notify-request w-100">
                        <i class="fas fa-bell me-2"></i> Notify When Available
                    </a>
                    <?php endif; ?>
                <?php else: ?>
                <div class="btn-group w-100" role="group">
                    <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-view-details">
                        <i class="fas fa-eye me-2"></i> View Details
                    </a>
                    <a href="login.php" class="btn btn-login-rent">
                        <i class="fas fa-sign-in-alt me-2"></i> Login to Rent
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php return ob_get_clean();
}

/**
 * Generate list item HTML
 */
function generateListItem($product, $is_user_logged_in) {
    $product_id = $product['id'];
    $main_image = $product['main_image'] ?? 'default-dress.jpg';
    $all_images = !empty($product['all_images']) ? explode(',', $product['all_images']) : [];
    
    if (!empty($main_image) && !in_array($main_image, $all_images)) {
        array_unshift($all_images, $main_image);
    }
    
    $image_count = count($all_images);
    $available_items = $product['available_items_count'] ?? 0;
    $is_available = $available_items > 0;
    
    ob_start(); ?>
    
    <div class="product-list-item" 
         data-id="<?= $product_id ?>"
         data-category="<?= htmlspecialchars($product['work_type'] ?? 'Traditional') ?>" 
         data-price="<?= $product['price'] ?>"
         data-name="<?= htmlspecialchars($product['name']) ?>">
        
        <!-- Image Container -->
        <div class="list-image-container" onclick="window.location.href='detail_product.php?id=<?= $product_id ?>'">
            <img src="uploads/<?= htmlspecialchars($main_image) ?>" 
                 class="list-image" 
                 alt="<?= htmlspecialchars($product['name']) ?>"
                 onerror="this.src='https://images.unsplash.com/photo-1595777457583-95e059d581b8?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80'">
            
            <?php if($image_count > 1): ?>
            <div class="multi-image-indicator">
                <i class="fas fa-images"></i>
                <?= $image_count ?> Photos
            </div>
            <?php endif; ?>
            
            <!-- Badges -->
            <div class="product-badges">
                <?php if($is_available): ?>
                    <?php if($available_items <= 2): ?>
                    <div class="product-badge badge-warning">
                        <i class="fas fa-exclamation-triangle"></i> LOW STOCK
                    </div>
                    <?php else: ?>
                    <div class="product-badge badge-success">
                        <i class="fas fa-check-circle"></i> AVAILABLE
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                <div class="product-badge badge-danger">
                    <i class="fas fa-times-circle"></i> OUT OF STOCK
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- List Info -->
        <div class="list-info">
            <div class="list-info-header">
                <div class="list-title-section">
                    <h3 class="list-title" onclick="window.location.href='detail_product.php?id=<?= $product_id ?>'" style="cursor: pointer;">
                        <?= htmlspecialchars($product['name']) ?>
                    </h3>
                    <div class="list-designer">
                        <i class="fas fa-user-tie"></i>
                        Designer: <?= htmlspecialchars($product['designer'] ?? 'Enku Design') ?>
                    </div>
                    <p class="list-description">
                        <?= htmlspecialchars(substr($product['description'] ?? 'Beautiful traditional Ethiopian dress perfect for special occasions.', 0, 150)) ?>...
                    </p>
                    
                    <!-- Stock Info -->
                    <div class="list-stock-info mb-3">
                        <span class="badge bg-<?= $is_available ? 'success' : 'danger' ?>">
                            <i class="fas fa-<?= $is_available ? 'check' : 'times' ?> me-1"></i>
                            <?= $is_available ? 'Available' : 'Out of Stock' ?>
                        </span>
                        <?php if($is_available): ?>
                        <small class="text-muted ms-2"><?= $available_items ?> physical item(s) in stock</small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="list-price-section">
                    <div class="list-price">ETB <?= number_format($product['price'], 2) ?></div>
                    <span class="list-price-unit">/ day</span>
                </div>
            </div>
            
            <!-- Specifications -->
            <div class="list-specifications">
                <div class="list-spec-item">
                    <span class="list-spec-label">Category</span>
                    <span class="list-spec-value"><?= htmlspecialchars($product['work_type'] ?? 'Traditional') ?></span>
                </div>
                <div class="list-spec-item">
                    <span class="list-spec-label">Available Items</span>
                    <span class="list-spec-value"><?= $available_items ?></span>
                </div>
                <div class="list-spec-item">
                    <span class="list-spec-label">Total Bookings</span>
                    <span class="list-spec-value"><?= $product['booking_count'] ?? 0 ?></span>
                </div>
            </div>
            
            <!-- Actions -->
            <div class="list-actions">
                <div class="action-buttons">
                    <?php if ($is_user_logged_in): ?>
                        <?php if($is_available): ?>
                        <div class="btn-group w-100" role="group">
                            <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-view-details">
                                <i class="fas fa-eye me-2"></i> View Details
                            </a>
                            <a href="renting_process.php?id=<?= $product_id ?>" class="btn btn-rent-now">
                                <i class="fas fa-calendar-plus me-2"></i> Rent Now
                            </a>
                        </div>
                        <?php else: ?>
                        <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-notify-request w-100">
                            <i class="fas fa-bell me-2"></i> Notify When Available
                        </a>
                        <?php endif; ?>
                    <?php else: ?>
                    <div class="btn-group w-100" role="group">
                        <a href="detail_product.php?id=<?= $product_id ?>" class="btn btn-view-details">
                            <i class="fas fa-eye me-2"></i> View Details
                        </a>
                        <a href="login.php" class="btn btn-login-rent">
                            <i class="fas fa-sign-in-alt me-2"></i> Login to Rent
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php return ob_get_clean();
}

/**
 * Generate empty state HTML
 */
function generateEmptyState() {
    ob_start(); ?>
    
    <div class="empty-state">
        <div class="empty-icon">
            <i class="fas fa-tshirt"></i>
        </div>
        <h3>No Dresses Found</h3>
        <p>We couldn't find any dresses matching your criteria. Try adjusting your filters or browse our entire collection.</p>
        <button class="cta-button mt-4" onclick="resetFilters()">
            <i class="fas fa-redo me-2"></i> Reset Filters
        </button>
    </div>
    
    <?php return ob_get_clean();
}

/**
 * Generate pagination HTML
 */
function generatePagination($current_page, $total_pages, $filter_params) {
    if ($total_pages <= 1) return '';
    
    $url_params = http_build_query(array_filter($filter_params, function($value, $key) {
        return $value !== '' && $key !== 'page';
    }, ARRAY_FILTER_USE_BOTH));
    
    ob_start(); ?>
    
    <nav aria-label="Page navigation" class="mt-5">
        <ul class="pagination justify-content-center">
            <!-- Previous Page -->
            <li class="page-item <?= $current_page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= $url_params ?>&page=<?= max(1, $current_page - 1) ?>">
                    <i class="fas fa-chevron-left"></i>
                </a>
            </li>
            
            <!-- Page Numbers -->
            <?php for($page = 1; $page <= $total_pages; $page++): ?>
                <?php if($page == $current_page || $page == 1 || $page == $total_pages || 
                         ($page >= $current_page - 2 && $page <= $current_page + 2)): ?>
                <li class="page-item <?= $page == $current_page ? 'active' : '' ?>">
                    <a class="page-link" href="?<?= $url_params ?>&page=<?= $page ?>"><?= $page ?></a>
                </li>
                <?php elseif($page == $current_page - 3 || $page == $current_page + 3): ?>
                <li class="page-item disabled">
                    <span class="page-link">...</span>
                </li>
                <?php endif; ?>
            <?php endfor; ?>
            
            <!-- Next Page -->
            <li class="page-item <?= $current_page >= $total_pages ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= $url_params ?>&page=<?= min($total_pages, $current_page + 1) ?>">
                    <i class="fas fa-chevron-right"></i>
                </a>
            </li>
        </ul>
    </nav>
    
    <?php return ob_get_clean();
}

// ============================================
// HTML OUTPUT GENERATION
// ============================================
$grid_html = '';
$list_html = '';
$products_data = [];

if ($products_result && $products_result->num_rows > 0) {
    while($product = $products_result->fetch_assoc()) {
        $products_data[] = [
            'id' => $product['id'],
            'name' => $product['name'],
            'price' => $product['price'],
            'image' => $product['main_image'],
            'category' => $product['work_type'],
            'available_items' => $product['available_items_count']
        ];
        
        $grid_html .= generateProductCard($product, $is_user_logged_in);
        $list_html .= generateListItem($product, $is_user_logged_in);
    }
} else {
    $grid_html = generateEmptyState();
    $list_html = generateEmptyState();
}

$pagination_html = generatePagination($filter_params['page'], $total_pages, $filter_params);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rent Traditional Ethiopian Dresses | Enku Design</title>
    <meta name="description" content="Rent exquisite traditional Ethiopian dresses for weddings, ceremonies, and special occasions.">
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Animate.css -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <style>
        /* Import CSS from your original file */
        <?php 
        // Check if CSS file exists and include it
        $css_file = 'css/renting.css';
        if (file_exists($css_file)) {
            echo file_get_contents($css_file);
        } else {
            // Fallback basic styles if CSS file is missing
            echo '
            :root {
                --gold: #D4AF37;
                --dark-gold: #B8860B;
                --brown: #8B4513;
                --light-brown: #A0522D;
                --cream: #F5F5DC;
                --dark-cream: #F0E68C;
            }
            
            body {
                font-family: \'Inter\', sans-serif;
                background-color: #f8f9fa;
                color: #333;
            }
            
            .hero-section {
                background: linear-gradient(135deg, var(--brown) 0%, var(--light-brown) 100%);
                color: white;
                padding: 100px 0;
                margin-bottom: 50px;
            }
            
            .hero-title {
                font-family: \'Playfair Display\', serif;
                font-size: 3.5rem;
                font-weight: 700;
                margin-bottom: 20px;
            }
            
            .hero-subtitle {
                font-size: 1.2rem;
                opacity: 0.9;
                margin-bottom: 30px;
            }
            
            .cta-button {
                background: linear-gradient(135deg, var(--gold) 0%, var(--dark-gold) 100%);
                color: white;
                padding: 15px 30px;
                border-radius: 50px;
                text-decoration: none;
                font-weight: 600;
                display: inline-block;
                transition: transform 0.3s ease, box-shadow 0.3s ease;
            }
            
            .cta-button:hover {
                transform: translateY(-3px);
                box-shadow: 0 10px 20px rgba(0,0,0,0.2);
                color: white;
            }
            
            .product-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
                gap: 30px;
                margin-bottom: 50px;
            }
            
            .product-card {
                background: white;
                border-radius: 15px;
                overflow: hidden;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
                transition: transform 0.3s ease, box-shadow 0.3s ease;
            }
            
            .product-card:hover {
                transform: translateY(-10px);
                box-shadow: 0 15px 30px rgba(0,0,0,0.15);
            }
            
            .product-image {
                width: 100%;
                height: 250px;
                object-fit: cover;
                transition: transform 0.3s ease;
            }
            
            .product-card:hover .product-image {
                transform: scale(1.05);
            }
            
            .product-info {
                padding: 20px;
            }
            
            .product-price {
                font-size: 1.5rem;
                font-weight: 700;
                color: var(--brown);
                margin: 10px 0;
            }
            
            .action-buttons {
                margin-top: 15px;
            }
            
            .btn-group {
                display: flex;
                gap: 1px;
            }
            
            .btn-view-details {
                flex: 1;
                background: white;
                border: 2px solid var(--gold);
                color: var(--gold);
                padding: 10px;
                border-radius: 8px 0 0 8px;
                font-weight: 600;
                text-align: center;
                text-decoration: none;
                transition: all 0.3s ease;
            }
            
            .btn-view-details:hover {
                background: var(--gold);
                color: white;
            }
            
            .btn-rent-now {
                flex: 1;
                background: linear-gradient(135deg, var(--brown) 0%, var(--light-brown) 100%);
                color: white;
                border: none;
                padding: 10px;
                border-radius: 0 8px 8px 0;
                font-weight: 600;
                text-align: center;
                text-decoration: none;
                transition: all 0.3s ease;
            }
            
            .btn-rent-now:hover {
                background: linear-gradient(135deg, var(--light-brown) 0%, var(--brown) 100%);
                color: white;
            }
            
            .btn-login-rent {
                flex: 1;
                background: linear-gradient(135deg, #17a2b8, #138496);
                color: white;
                border: none;
                padding: 10px;
                border-radius: 0 8px 8px 0;
                font-weight: 600;
                text-align: center;
                text-decoration: none;
                transition: all 0.3s ease;
            }
            
            .btn-login-rent:hover {
                background: linear-gradient(135deg, #138496, #17a2b8);
                color: white;
            }
            
            .btn-notify-request {
                width: 100%;
                background: linear-gradient(135deg, #6c757d, #5a6268);
                color: white;
                border: none;
                padding: 10px;
                border-radius: 8px;
                font-weight: 600;
                text-align: center;
                text-decoration: none;
                transition: all 0.3s ease;
            }
            
            .btn-notify-request:hover {
                background: linear-gradient(135deg, #5a6268, #6c757d);
                color: white;
            }
            
            .loading-overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(255, 255, 255, 0.95);
                display: flex;
                justify-content: center;
                align-items: center;
                z-index: 9999;
            }
            
            .loading-spinner {
                width: 60px;
                height: 60px;
                border: 5px solid var(--cream);
                border-top: 5px solid var(--gold);
                border-radius: 50%;
                animation: spin 1s linear infinite;
            }
            
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            
            .category-card {
                background: white;
                padding: 20px;
                border-radius: 10px;
                text-align: center;
                cursor: pointer;
                transition: all 0.3s ease;
                border: 2px solid transparent;
            }
            
            .category-card:hover {
                border-color: var(--gold);
                transform: translateY(-5px);
            }
            
            .category-card.active {
                background: linear-gradient(135deg, var(--gold) 0%, var(--dark-gold) 100%);
                color: white;
                border-color: var(--gold);
            }
            
            .category-icon {
                font-size: 2.5rem;
                color: var(--gold);
                margin-bottom: 15px;
            }
            
            .category-card.active .category-icon {
                color: white;
            }
            
            .filter-bar {
                background: white;
                padding: 30px;
                border-radius: 15px;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
                margin-bottom: 30px;
            }
            
            .search-box {
                position: relative;
            }
            
            .search-icon {
                position: absolute;
                left: 15px;
                top: 50%;
                transform: translateY(-50%);
                color: #666;
            }
            
            .search-input {
                padding-left: 45px;
                padding-right: 45px;
                border-radius: 50px;
                border: 2px solid #e0e0e0;
            }
            
            .search-input:focus {
                border-color: var(--gold);
                box-shadow: 0 0 0 0.2rem rgba(212, 175, 55, 0.25);
            }
            
            .search-clear {
                position: absolute;
                right: 15px;
                top: 50%;
                transform: translateY(-50%);
                background: none;
                border: none;
                color: #666;
                cursor: pointer;
            }
            
            .filter-btn {
                background: linear-gradient(135deg, var(--brown) 0%, var(--light-brown) 100%);
                color: white;
                border: none;
                padding: 12px 25px;
                border-radius: 50px;
                font-weight: 600;
                width: 100%;
            }
            
            .filter-btn-reset {
                background: #6c757d;
                margin-top: 10px;
            }
            
            .filter-select {
                border-radius: 10px;
                border: 2px solid #e0e0e0;
            }
            
            .filter-select:focus {
                border-color: var(--gold);
                box-shadow: 0 0 0 0.2rem rgba(212, 175, 55, 0.25);
            }
            
            .empty-state {
                text-align: center;
                padding: 80px 20px;
                background: white;
                border-radius: 15px;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            }
            
            .empty-icon {
                font-size: 4rem;
                color: var(--gold);
                margin-bottom: 20px;
            }
            
            .cart-badge {
                position: fixed;
                bottom: 30px;
                right: 30px;
                background: linear-gradient(135deg, var(--gold) 0%, var(--dark-gold) 100%);
                color: white;
                width: 60px;
                height: 60px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.5rem;
                text-decoration: none;
                box-shadow: 0 5px 15px rgba(0,0,0,0.2);
                z-index: 1000;
                transition: transform 0.3s ease;
            }
            
            .cart-badge:hover {
                transform: scale(1.1);
            }
            
            .cart-count {
                position: absolute;
                top: -5px;
                right: -5px;
                background: #dc3545;
                color: white;
                font-size: 0.8rem;
                width: 25px;
                height: 25px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .section-header {
                text-align: center;
                margin-bottom: 50px;
            }
            
            .section-title {
                font-family: \'Playfair Display\', serif;
                font-size: 2.5rem;
                color: var(--brown);
                margin-bottom: 15px;
            }
            
            .section-subtitle {
                color: #666;
                font-size: 1.1rem;
                max-width: 600px;
                margin: 0 auto;
            }
            
            .view-toggle-container {
                display: flex;
                gap: 10px;
            }
            
            .view-btn {
                background: white;
                border: 2px solid #e0e0e0;
                padding: 8px 15px;
                border-radius: 8px;
                color: #666;
                cursor: pointer;
                transition: all 0.3s ease;
            }
            
            .view-btn.active {
                background: var(--gold);
                border-color: var(--gold);
                color: white;
            }
            
            .product-badge {
                position: absolute;
                top: 15px;
                right: 15px;
                padding: 5px 10px;
                border-radius: 20px;
                font-size: 0.8rem;
                font-weight: 600;
                color: white;
                z-index: 1;
            }
            
            .badge-new {
                background: linear-gradient(135deg, #28a745, #20c997);
            }
            
            .badge-success {
                background: linear-gradient(135deg, #28a745, #20c997);
            }
            
            .badge-warning {
                background: linear-gradient(135deg, #ffc107, #fd7e14);
            }
            
            .badge-danger {
                background: linear-gradient(135deg, #dc3545, #c82333);
            }
            
            .badge-featured {
                background: linear-gradient(135deg, var(--gold), var(--dark-gold));
            }
            
            .badge-popular {
                background: linear-gradient(135deg, #ff6b6b, #ee5a24);
            }
            
            .product-meta {
                display: flex;
                justify-content: space-between;
                margin-top: 15px;
                padding-top: 15px;
                border-top: 1px solid #e0e0e0;
            }
            
            .meta-item {
                text-align: center;
            }
            
            .meta-value {
                display: block;
                font-weight: 700;
                color: var(--brown);
            }
            
            .meta-label {
                display: block;
                font-size: 0.8rem;
                color: #666;
            }
            
            .pagination .page-link {
                color: var(--brown);
                border: 1px solid #e0e0e0;
                margin: 0 3px;
                border-radius: 8px;
            }
            
            .pagination .page-item.active .page-link {
                background: var(--brown);
                border-color: var(--brown);
                color: white;
            }
            
            .pagination .page-link:hover {
                background: #f8f9fa;
                border-color: var(--gold);
                color: var(--brown);
            }
            
            /* List View Styles */
            .product-list-view {
                display: none;
            }
            
            .product-list-item {
                background: white;
                border-radius: 15px;
                overflow: hidden;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
                margin-bottom: 30px;
                display: flex;
                transition: transform 0.3s ease, box-shadow 0.3s ease;
            }
            
            .product-list-item:hover {
                transform: translateY(-5px);
                box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            }
            
            .list-image-container {
                width: 300px;
                min-width: 300px;
                position: relative;
                overflow: hidden;
                cursor: pointer;
            }
            
            .list-image {
                width: 100%;
                height: 100%;
                object-fit: cover;
                transition: transform 0.3s ease;
            }
            
            .product-list-item:hover .list-image {
                transform: scale(1.05);
            }
            
            .list-info {
                flex: 1;
                padding: 20px;
                display: flex;
                flex-direction: column;
            }
            
            .list-info-header {
                display: flex;
                justify-content: space-between;
                margin-bottom: 15px;
            }
            
            .list-title-section {
                flex: 1;
            }
            
            .list-title {
                font-family: \'Playfair Display\', serif;
                font-size: 1.8rem;
                color: var(--brown);
                margin-bottom: 10px;
                cursor: pointer;
            }
            
            .list-designer {
                color: #666;
                font-size: 0.9rem;
                margin-bottom: 10px;
            }
            
            .list-description {
                color: #666;
                font-size: 0.95rem;
                line-height: 1.5;
                margin-bottom: 15px;
            }
            
            .list-price-section {
                text-align: right;
                min-width: 150px;
            }
            
            .list-price {
                font-size: 1.8rem;
                font-weight: 700;
                color: var(--brown);
            }
            
            .list-price-unit {
                color: #666;
                font-size: 0.9rem;
            }
            
            .list-specifications {
                display: flex;
                gap: 20px;
                margin-bottom: 15px;
                padding: 15px 0;
                border-top: 1px solid #e0e0e0;
                border-bottom: 1px solid #e0e0e0;
            }
            
            .list-spec-item {
                flex: 1;
            }
            
            .list-spec-label {
                display: block;
                font-size: 0.8rem;
                color: #666;
                margin-bottom: 5px;
            }
            
            .list-spec-value {
                display: block;
                font-weight: 600;
                color: var(--brown);
            }
            
            .list-actions {
                margin-top: auto;
            }
            
            .action-buttons {
                margin-top: 15px;
            }
            
            .alert-container {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 9999;
                min-width: 300px;
            }
            
            .stock-status {
                display: flex;
                align-items: center;
            }
            
            .list-stock-info {
                display: flex;
                align-items: center;
            }
            
            .availability-badge {
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
            }
            
            .availability-in {
                background: #d4edda;
                color: #155724;
            }
            
            .availability-low {
                background: #fff3cd;
                color: #856404;
            }
            
            .availability-out {
                background: #f8d7da;
                color: #721c24;
            }
            
            .multi-image-indicator {
                position: absolute;
                bottom: 10px;
                left: 10px;
                background: rgba(0,0,0,0.7);
                color: white;
                padding: 3px 8px;
                border-radius: 4px;
                font-size: 12px;
            }
            ';
        }
        ?>
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php include 'nav.php'; ?>
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="text-center">
            <div class="loading-spinner mb-4"></div>
            <h3 class="fw-bold" style="color: var(--brown);">Loading Dresses...</h3>
            <p class="text-muted">Checking item availability...</p>
        </div>
    </div>
    
    <!-- Alert Container -->
    <div class="alert-container" id="alertContainer"></div>
    
    <!-- Cart Badge -->
    <?php if ($is_user_logged_in): ?>
    <a href="cart.php" class="cart-badge">
        <i class="fas fa-shopping-cart"></i>
        <?php if ($cart_count > 0): ?>
            <span class="cart-count"><?= $cart_count ?></span>
        <?php endif; ?>
    </a>
    <?php endif; ?>
    
    <!-- Hero Section -->
    <section class="hero-section" id="hero">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-10 mx-auto hero-content text-center">
                    <h1 class="hero-title animate__animated animate__fadeInUp">Find Your Perfect Traditional Dress</h1>
                    <p class="hero-subtitle animate__animated animate__fadeInUp animate__delay-1s">
                        Browse our exclusive collection of authentic Ethiopian dresses. 
                        Each physical item is tracked with a unique code for quality assurance.
                    </p>
                    <div class="animate__animated animate__fadeInUp animate__delay-2s">
                        <a href="#products" class="cta-button">
                            <i class="fas fa-gem me-3"></i> Explore Collection
                        </a>
                        <?php if (!$is_user_logged_in): ?>
                        <a href="register.php" class="cta-button ms-3" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                            <i class="fas fa-user-plus me-3"></i> Join Now
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Category Section -->
    <section class="category-section" id="categories">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">Browse by Category</h2>
                <p class="section-subtitle">
                    Explore our diverse collection of traditional Ethiopian dresses organized by occasion and style.
                </p>
            </div>
            
            <div class="position-relative">
                <div class="category-container">
                    <!-- All Categories -->
                    <div class="category-card <?= empty($filter_params['category']) ? 'active' : '' ?>" data-category="">
                        <div class="category-icon">
                            <i class="fas fa-th-large"></i>
                        </div>
                        <h4 class="category-name">All Dresses</h4>
                        <span class="category-count"><?= $total_products ?> Items</span>
                    </div>
                    
                    <!-- Category Cards -->
                    <?php foreach($categories as $cat_name => $cat_count): ?>
                    <div class="category-card <?= $filter_params['category'] === $cat_name ? 'active' : '' ?>" 
                         data-category="<?= htmlspecialchars($cat_name) ?>">
                        <div class="category-icon">
                            <i class="<?= getCategoryIcon($cat_name) ?>"></i>
                        </div>
                        <h4 class="category-name"><?= htmlspecialchars($cat_name) ?></h4>
                        <span class="category-count"><?= $cat_count ?> Items</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Filter Section -->
    <section class="filter-section" id="filter">
        <div class="container">
            <div class="filter-header">
                <h2 class="filter-title">Find Your Perfect Dress</h2>
                <p class="filter-subtitle">
                    Use our advanced filters to discover the ideal traditional dress for your special occasion
                </p>
            </div>
            
            <!-- Filter Bar -->
            <div class="filter-bar">
                <form id="filterForm" method="GET" action="">
                    <div class="filter-row">
                        <!-- Search Row -->
                        <div class="row g-3 mb-4">
                            <div class="col-lg-8 col-md-7">
                                <div class="search-box">
                                    <i class="fas fa-search search-icon"></i>
                                    <input type="text" class="form-control search-input" 
                                           name="search" id="searchInput" 
                                           placeholder="Search dresses..."
                                           value="<?= htmlspecialchars($filter_params['search']) ?>">
                                    <?php if(!empty($filter_params['search'])): ?>
                                    <button type="button" class="search-clear" onclick="clearSearch()">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-lg-4 col-md-5">
                                <div class="filter-buttons">
                                    <button type="submit" class="filter-btn">
                                        <i class="fas fa-filter me-2"></i> Apply Filters
                                    </button>
                                    <button type="button" class="filter-btn filter-btn-reset" onclick="resetFilters()">
                                        <i class="fas fa-redo me-2"></i> Reset
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Filter Controls -->
                        <div class="row g-3">
                            <div class="col-lg-3 col-md-6">
                                <div class="filter-col">
                                    <label class="filter-label">
                                        <i class="fas fa-filter"></i> Category
                                    </label>
                                    <select class="form-select filter-select" name="category">
                                        <option value="">All Categories</option>
                                        <?php foreach($categories as $cat_name => $cat_count): ?>
                                        <option value="<?= htmlspecialchars($cat_name) ?>" 
                                                <?= $filter_params['category'] === $cat_name ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat_name) ?> (<?= $cat_count ?>)
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="col-lg-3 col-md-6">
                                <div class="filter-col">
                                    <label class="filter-label">
                                        <i class="fas fa-sort-amount-up"></i> Sort By
                                    </label>
                                    <select class="form-select filter-select" name="sort">
                                        <option value="newest" <?= $filter_params['sort'] === 'newest' ? 'selected' : '' ?>>Newest First</option>
                                        <option value="price_low" <?= $filter_params['sort'] === 'price_low' ? 'selected' : '' ?>>Price: Low to High</option>
                                        <option value="price_high" <?= $filter_params['sort'] === 'price_high' ? 'selected' : '' ?>>Price: High to Low</option>
                                        <option value="popular" <?= $filter_params['sort'] === 'popular' ? 'selected' : '' ?>>Most Popular</option>
                                        <option value="name" <?= $filter_params['sort'] === 'name' ? 'selected' : '' ?>>Name: A to Z</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="col-lg-3 col-md-6">
                                <div class="filter-col">
                                    <label class="filter-label">
                                        <i class="fas fa-tag"></i> Price Range
                                    </label>
                                    <select class="form-select filter-select" name="price">
                                        <option value="">All Prices</option>
                                        <option value="0-300" <?= $filter_params['price'] === '0-300' ? 'selected' : '' ?>>Under 300 ETB</option>
                                        <option value="300-500" <?= $filter_params['price'] === '300-500' ? 'selected' : '' ?>>300-500 ETB</option>
                                        <option value="500-1000" <?= $filter_params['price'] === '500-1000' ? 'selected' : '' ?>>500-1,000 ETB</option>
                                        <option value="1000-2000" <?= $filter_params['price'] === '1000-2000' ? 'selected' : '' ?>>1,000-2,000 ETB</option>
                                        <option value="2000+" <?= $filter_params['price'] === '2000+' ? 'selected' : '' ?>>Above 2,000 ETB</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="col-lg-3 col-md-6">
                                <div class="filter-col">
                                    <label class="filter-label">
                                        <i class="fas fa-ruler"></i> Size
                                    </label>
                                    <select class="form-select size-filter-select" name="size">
                                        <option value="">All Sizes</option>
                                        <?php foreach($sizes as $size): ?>
                                        <option value="<?= htmlspecialchars($size) ?>" 
                                                <?= $filter_params['size'] === $size ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($size) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    
                                    <!-- Quick Size Filters -->
                                    <?php if(!empty($sizes)): ?>
                                    <div class="size-filter-container mt-2">
                                        <?php foreach($sizes as $size): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary m-1 size-filter-btn <?= $filter_params['size'] === $size ? 'active' : '' ?>" 
                                                data-size="<?= htmlspecialchars($size) ?>"
                                                onclick="toggleSizeFilter('<?= htmlspecialchars($size) ?>')">
                                            <?= htmlspecialchars($size) ?>
                                        </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Active Filters -->
                        <div class="active-filters mt-4">
                            <?php 
                            $active_filters = array_filter($filter_params, function($value) {
                                return $value !== '' && $value !== '1'; // Exclude empty and page=1
                            });
                            
                            if (!empty($active_filters)): ?>
                            <span class="me-2">Active Filters:</span>
                            <?php foreach($active_filters as $key => $value): 
                                if ($key === 'page') continue;
                                
                                $display_value = $value;
                                if ($key === 'price') {
                                    $display_value = match($value) {
                                        '0-300' => 'Under 300 ETB',
                                        '300-500' => '300-500 ETB',
                                        '500-1000' => '500-1,000 ETB',
                                        '1000-2000' => '1,000-2,000 ETB',
                                        '2000+' => 'Above 2,000 ETB',
                                        default => $value
                                    };
                                }
                            ?>
                            <div class="active-filter-item d-inline-block bg-light px-3 py-1 rounded me-2 mb-2">
                                <?= ucfirst($key) ?>: <?= htmlspecialchars($display_value) ?>
                                <button class="btn btn-sm btn-link p-0 ms-1 text-danger remove-filter" onclick="removeFilter('<?= $key ?>')">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Results and View Toggle -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="results-counter">
                    <i class="fas fa-boxes"></i>
                    <span id="resultsCount"><?= $total_products ?></span> dresses found
                    <?php if ($total_products === 0): ?>
                    <span class="ms-3 text-warning">
                        <i class="fas fa-exclamation-circle me-1"></i> No dresses available with current filters
                    </span>
                    <?php endif; ?>
                </div>
                
                <div class="view-toggle-container">
                    <button class="view-btn active" data-view="grid">
                        <i class="fas fa-th-large"></i> Grid
                    </button>
                    <button class="view-btn" data-view="list">
                        <i class="fas fa-list"></i> List
                    </button>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Products Section -->
    <section class="product-section" id="products">
        <div class="container">
            <!-- Grid View -->
            <div class="product-grid" id="productsGrid">
                <?= $grid_html ?>
            </div>
            
            <!-- List View -->
            <div class="product-list-view" id="productsListView" style="display: none;">
                <?= $list_html ?>
            </div>
            
            <!-- Pagination -->
            <?= $pagination_html ?>
        </div>
    </section>
    
    <!-- Footer -->
    <?php include 'footer.php'; ?>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    
    <script>
        // Configuration
        const ITEMS_PER_PAGE = <?= ITEMS_PER_PAGE ?>;
        const IS_USER_LOGGED_IN = <?= $is_user_logged_in ? 'true' : 'false' ?>;
        const CURRENT_PAGE = <?= $filter_params['page'] ?>;
        const TOTAL_PAGES = <?= $total_pages ?>;
        const TOTAL_PRODUCTS = <?= $total_products ?>;
        
        // Current view state
        let currentView = 'grid';
        
        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize event listeners
            initializeEventListeners();
            
            // Initialize view toggle
            initializeViewToggle();
            
            // Initialize category cards
            initializeCategoryCards();
            
            // Initialize size filter buttons
            initializeSizeFilterButtons();
            
            // Hide loading overlay
            setTimeout(() => {
                document.getElementById('loadingOverlay').style.display = 'none';
            }, 500);
        });
        
        // ============================================
        // INITIALIZATION FUNCTIONS
        // ============================================
        
        function initializeEventListeners() {
            // Search input with debounce
            let searchTimeout;
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        if(this.value.length >= 2 || this.value.length === 0) {
                            submitFilterForm();
                        }
                    }, 500);
                });
            }
            
            // Filter select changes
            document.querySelectorAll('.filter-select, .size-filter-select').forEach(select => {
                select.addEventListener('change', submitFilterForm);
            });
            
            // Form submission
            const filterForm = document.getElementById('filterForm');
            if (filterForm) {
                filterForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    submitFilterForm();
                });
            }
            
            // Enter key in search
            if (searchInput) {
                searchInput.addEventListener('keypress', function(e) {
                    if(e.key === 'Enter') {
                        e.preventDefault();
                        submitFilterForm();
                    }
                });
            }
        }
        
        function initializeViewToggle() {
            document.querySelectorAll('.view-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    // Update button states
                    document.querySelectorAll('.view-btn').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    
                    // Update view
                    currentView = this.dataset.view;
                    const gridView = document.getElementById('productsGrid');
                    const listView = document.getElementById('productsListView');
                    
                    if(currentView === 'grid') {
                        if (gridView) gridView.style.display = 'grid';
                        if (listView) listView.style.display = 'none';
                    } else {
                        if (gridView) gridView.style.display = 'none';
                        if (listView) listView.style.display = 'block';
                    }
                });
            });
        }
        
        function initializeCategoryCards() {
            document.querySelectorAll('.category-card').forEach(card => {
                card.addEventListener('click', function() {
                    const category = this.dataset.category;
                    const categorySelect = document.querySelector('select[name="category"]');
                    if (categorySelect) {
                        categorySelect.value = category;
                        submitFilterForm();
                    }
                });
            });
        }
        
        function initializeSizeFilterButtons() {
            document.querySelectorAll('.size-filter-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const size = this.dataset.size;
                    toggleSizeFilter(size);
                });
            });
        }
        
        // ============================================
        // FILTER FUNCTIONS
        // ============================================
        
        function submitFilterForm() {
            // Show loading
            showLoading(true);
            
            // Build form data
            const form = document.getElementById('filterForm');
            if (!form) return;
            
            const formData = new FormData(form);
            const params = new URLSearchParams();
            
            for (const [key, value] of formData) {
                if (value) {
                    params.append(key, value);
                }
            }
            
            // Update URL without reload for AJAX
            if (window.history.replaceState) {
                const newUrl = window.location.pathname + '?' + params.toString();
                window.history.replaceState({}, '', newUrl);
            }
            
            // Submit form normally (full page reload)
            form.submit();
        }
        
        function toggleSizeFilter(size) {
            const sizeSelect = document.querySelector('select[name="size"]');
            if (sizeSelect) {
                if (sizeSelect.value === size) {
                    sizeSelect.value = '';
                } else {
                    sizeSelect.value = size;
                }
                submitFilterForm();
            }
        }
        
        function clearSearch() {
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = '';
                submitFilterForm();
            }
        }
        
        function removeFilter(filterName) {
            const input = document.querySelector(`[name="${filterName}"]`);
            if (input) {
                input.value = '';
                submitFilterForm();
            }
        }
        
        function resetFilters() {
            // Reset all form fields
            const searchInput = document.getElementById('searchInput');
            if (searchInput) searchInput.value = '';
            
            document.querySelectorAll('select').forEach(select => {
                select.value = '';
            });
            
            // Reset active classes
            document.querySelectorAll('.category-card').forEach(card => {
                card.classList.remove('active');
            });
            document.querySelectorAll('.size-filter-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Submit form
            submitFilterForm();
        }
        
        // ============================================
        // UTILITY FUNCTIONS
        // ============================================
        
        function showLoading(show) {
            const overlay = document.getElementById('loadingOverlay');
            if (overlay) {
                overlay.style.display = show ? 'flex' : 'none';
            }
        }
        
        function showAlert(message, type = 'info') {
            const alertContainer = document.getElementById('alertContainer');
            if (!alertContainer) return;
            
            const alert = document.createElement('div');
            alert.className = `alert alert-${type} alert-dismissible fade show`;
            alert.role = 'alert';
            alert.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            
            alertContainer.appendChild(alert);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                alert.remove();
            }, 5000);
        }
        
        // ============================================
        // PAGE SCROLL FUNCTIONS
        // ============================================
        
        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                const href = this.getAttribute('href');
                if (href !== '#') {
                    e.preventDefault();
                    const target = document.querySelector(href);
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth' });
                    }
                }
            });
        });
        
        // Show loading on page load
        window.addEventListener('load', () => {
            showLoading(false);
        });
    </script>
</body>
</html>