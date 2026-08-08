<?php
header("ngrok-skip-browser-warning: true");
session_start();
ob_start();
require_once 'connection.php';
require_once 'admin/notification_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'user_history.php';
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Customer';
$page_title = "My History - Enku Design";

// Initialize variables
$success_message = '';
$error_message = '';

// Function to validate dates
function isValidDate($date_string) {
    if (empty($date_string) || 
        $date_string == '0000-00-00' || 
        $date_string == '0000-00-00 00:00:00' || 
        $date_string == '1970-01-01' ||
        strtotime($date_string) === false) {
        return false;
    }
    return true;
}

// Function to format date safely
function formatSafeDate($date_string, $format = 'M d, Y') {
    if (!isValidDate($date_string)) {
        return 'Not set';
    }
    
    $timestamp = strtotime($date_string);
    if (!$timestamp) {
        return 'Not set';
    }
    
    return date($format, $timestamp);
}

// Get user's complete booking history
function getUserBookingHistory($conn, $user_id, $year_filter = null, $status_filter = 'all') {
    $where_conditions = ["b.user_id = ?"];
    $params = [$user_id];
    $types = "i";
    
    // Apply year filter
    if ($year_filter && is_numeric($year_filter)) {
        $where_conditions[] = "YEAR(b.created_at) = ?";
        $params[] = $year_filter;
        $types .= "i";
    }
    
    // Apply status filter
    if ($status_filter !== 'all') {
        if ($status_filter === 'completed_cancelled') {
            $where_conditions[] = "b.status IN ('completed', 'cancelled')";
        } elseif ($status_filter === 'active_rentals') {
            $where_conditions[] = "b.status IN ('active', 'ready', 'return_requested', 'returned')";
        } elseif ($status_filter === 'pending_confirmed') {
            $where_conditions[] = "b.status IN ('pending', 'confirmed')";
        } else {
            $where_conditions[] = "b.status = ?";
            $params[] = $status_filter;
            $types .= "s";
        }
    }
    
    $where_clause = implode(" AND ", $where_conditions);
    
    $query = "SELECT 
                b.*,
                GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS product_names,
                (
                    SELECT pi2.filename
                    FROM product_images pi2
                    JOIN booking_items bi2 ON bi2.product_id = pi2.product_id
                    WHERE bi2.booking_id = b.id
                    ORDER BY pi2.is_main DESC, pi2.id ASC
                    LIMIT 1
                ) AS product_image,
                COUNT(DISTINCT bi.id) AS item_count,
                COALESCE(b.actual_return_date, b.return_requested_at, b.end_date) AS history_date
              FROM bookings b
              LEFT JOIN booking_items bi ON b.id = bi.booking_id
              LEFT JOIN products p ON bi.product_id = p.id
              WHERE $where_clause
              GROUP BY b.id
              ORDER BY 
                CASE 
                    WHEN b.status = 'completed' THEN b.completed_at
                    WHEN b.status = 'cancelled' THEN b.updated_at
                    WHEN b.status = 'returned' THEN b.return_processed_at
                    WHEN b.status = 'return_requested' THEN b.return_requested_at
                    WHEN b.status = 'active' THEN b.start_date
                    ELSE b.created_at
                END DESC,
                b.created_at DESC
              LIMIT 100";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        // Get booking items for each booking
        foreach ($bookings as &$booking) {
            // Get booking items
            $items_query = "SELECT 
                            bi.*,
                            p.name as product_name,
                            pv.size
                           FROM booking_items bi
                           LEFT JOIN products p ON bi.product_id = p.id
                           LEFT JOIN product_variants pv ON bi.product_id = pv.product_id AND bi.size = pv.size
                           WHERE bi.booking_id = ?";
            $items_stmt = $conn->prepare($items_query);
            $items_stmt->bind_param("i", $booking['id']);
            $items_stmt->execute();
            $items_result = $items_stmt->get_result();
            $booking['items'] = $items_result->fetch_all(MYSQLI_ASSOC);
            $items_stmt->close();
            
            // Calculate rental period
            $earliest_start = null;
            $latest_end = null;
            
            foreach ($booking['items'] as $item) {
                if (isValidDate($item['start_date']) && (!$earliest_start || strtotime($item['start_date']) < strtotime($earliest_start))) {
                    $earliest_start = $item['start_date'];
                }
                
                if (isValidDate($item['end_date']) && (!$latest_end || strtotime($item['end_date']) > strtotime($latest_end))) {
                    $latest_end = $item['end_date'];
                }
            }
            
            $booking['rental_period'] = '';
            if ($earliest_start && $latest_end) {
                $booking['rental_period'] = formatSafeDate($earliest_start, 'M d') . ' - ' . formatSafeDate($latest_end, 'M d, Y');
            }
            
            // Calculate total rental days
            $total_days = 0;
            foreach ($booking['items'] as $item) {
                if ($item['rental_days'] > $total_days) {
                    $total_days = $item['rental_days'];
                }
            }
            $booking['total_rental_days'] = $total_days;
            
            // Get payment info
            if ($booking['payment_status'] === 'paid') {
                $booking['payment_icon'] = 'fa-check-circle text-success';
                $booking['payment_text'] = 'Paid';
            } else if ($booking['payment_status'] === 'pending') {
                $booking['payment_icon'] = 'fa-clock text-warning';
                $booking['payment_text'] = 'Pending';
            } else if ($booking['payment_status'] === 'failed') {
                $booking['payment_icon'] = 'fa-times-circle text-danger';
                $booking['payment_text'] = 'Failed';
            } else {
                $booking['payment_icon'] = 'fa-question-circle text-muted';
                $booking['payment_text'] = 'Unknown';
            }
            
            // Get delivery/return method
            if ($booking['delivery_type'] === 'delivery') {
                $booking['delivery_icon'] = 'fa-truck';
                $booking['delivery_text'] = 'Delivery';
            } else {
                $booking['delivery_icon'] = 'fa-store';
                $booking['delivery_text'] = 'Pickup';
            }
            
            // Determine history type
            if ($booking['status'] === 'completed') {
                $booking['history_type'] = 'completed';
                $booking['history_icon'] = 'fa-check-double';
                $booking['history_title'] = 'Rental Completed';
                $booking['history_date'] = $booking['completed_at'];
            } elseif ($booking['status'] === 'cancelled') {
                $booking['history_type'] = 'cancelled';
                $booking['history_icon'] = 'fa-times-circle';
                $booking['history_title'] = 'Booking Cancelled';
                $booking['history_date'] = $booking['updated_at'];
            } elseif ($booking['status'] === 'returned') {
                $booking['history_type'] = 'returned';
                $booking['history_icon'] = 'fa-undo';
                $booking['history_title'] = 'Items Returned';
                $booking['history_date'] = $booking['return_processed_at'] ?? $booking['updated_at'];
            } elseif ($booking['status'] === 'active') {
                $booking['history_type'] = 'active';
                $booking['history_icon'] = 'fa-play-circle';
                $booking['history_title'] = 'Active Rental';
                $booking['history_date'] = $booking['start_date'];
            } elseif ($booking['status'] === 'ready') {
                $booking['history_type'] = 'ready';
                $booking['history_icon'] = 'fa-box';
                $booking['history_title'] = 'Items Ready';
                $booking['history_date'] = $booking['ready_at'];
            } else {
                $booking['history_type'] = 'other';
                $booking['history_icon'] = 'fa-calendar';
                $booking['history_title'] = ucfirst($booking['status']);
                $booking['history_date'] = $booking['created_at'];
            }
        }
        unset($booking);
        
    } else {
        $bookings = [];
        error_log("Error preparing query: " . $conn->error);
    }
    
    return $bookings;
}

// Get history statistics
function getHistoryStatistics($conn, $user_id) {
    $query = "SELECT 
                COUNT(*) as total_bookings,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status IN ('active', 'ready', 'return_requested', 'returned') THEN 1 ELSE 0 END) as active_rentals,
                SUM(CASE WHEN status IN ('pending', 'confirmed') THEN 1 ELSE 0 END) as pending_bookings,
                SUM(total_amount) as total_spent,
                AVG(total_amount) as avg_booking_value,
                MIN(created_at) as first_booking_date,
                MAX(created_at) as last_booking_date
              FROM bookings 
              WHERE user_id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();
    
    // Calculate favorite product type (simplified)
    $product_query = "SELECT 
                        p.name,
                        COUNT(bi.id) as rental_count
                      FROM booking_items bi
                      JOIN bookings b ON bi.booking_id = b.id
                      JOIN products p ON bi.product_id = p.id
                      WHERE b.user_id = ?
                      GROUP BY p.name
                      ORDER BY rental_count DESC
                      LIMIT 1";
    
    $product_stmt = $conn->prepare($product_query);
    $product_stmt->bind_param("i", $user_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    $favorite_product = $product_result->fetch_assoc();
    $product_stmt->close();
    
    $stats['favorite_product'] = $favorite_product['name'] ?? 'No data';
    $stats['favorite_rental_count'] = $favorite_product['rental_count'] ?? 0;
    
    return $stats;
}

// Get yearly booking count
function getYearlyHistory($conn, $user_id) {
    $query = "SELECT 
                YEAR(created_at) as year,
                COUNT(*) as booking_count,
                SUM(total_amount) as yearly_spent
              FROM bookings 
              WHERE user_id = ?
              GROUP BY YEAR(created_at)
              ORDER BY year DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $years = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $years;
}

// Get available years for filter
function getAvailableYears($conn, $user_id) {
    $query = "SELECT DISTINCT YEAR(created_at) as year 
              FROM bookings 
              WHERE user_id = ? 
              ORDER BY year DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $years = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $years;
}

// Get user's booking history
$year_filter = $_GET['year'] ?? null;
$status_filter = $_GET['status'] ?? 'all';
$bookings = getUserBookingHistory($conn, $user_id, $year_filter, $status_filter);
$stats = getHistoryStatistics($conn, $user_id);
$yearly_data = getYearlyHistory($conn, $user_id);
$available_years = getAvailableYears($conn, $user_id);

// Handle messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #4a6bff;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
            --info: #17a2b8;
            --dark: #343a40;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Inter', sans-serif;
        }
        
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 3rem 0;
            margin-bottom: 2rem;
        }
        
        .history-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .history-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .history-timeline {
            position: relative;
            padding-left: 30px;
            margin: 30px 0;
        }
        
        .history-timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, var(--primary), var(--info));
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 30px;
        }
        
        .timeline-dot {
            position: absolute;
            left: -33px;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 14px;
            z-index: 2;
        }
        
        .timeline-dot.completed { background: var(--success); }
        .timeline-dot.cancelled { background: var(--danger); }
        .timeline-dot.returned { background: var(--warning); }
        .timeline-dot.active { background: var(--primary); }
        .timeline-dot.ready { background: var(--info); }
        .timeline-dot.other { background: var(--dark); }
        
        .stat-card {
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: transform 0.3s, box-shadow 0.3s;
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.05);
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 24px;
        }
        
        .history-status-badge {
            font-size: 12px;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-completed { background: rgba(40, 167, 69, 0.1); color: var(--success); }
        .status-cancelled { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
        .status-returned { background: rgba(255, 193, 7, 0.1); color: #e67e22; }
        .status-active { background: rgba(74, 107, 255, 0.1); color: var(--primary); }
        .status-ready { background: rgba(23, 162, 184, 0.1); color: var(--info); }
        .status-return_requested { background: rgba(231, 126, 34, 0.1); color: #e67e22; }
        .status-pending { background: rgba(255, 193, 7, 0.1); color: var(--warning); }
        .status-confirmed { background: rgba(23, 162, 184, 0.1); color: var(--info); }
        
        .history-image-container {
            width: 80px;
            height: 80px;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
        }
        
        .history-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .year-filter {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .year-btn {
            padding: 8px 16px;
            border-radius: 20px;
            background: white;
            border: 1px solid #dee2e6;
            color: #495057;
            text-decoration: none;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .year-btn:hover {
            background: #f8f9fa;
            border-color: #ced4da;
            text-decoration: none;
            color: #495057;
        }
        
        .year-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .status-filter {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .status-btn {
            padding: 8px 16px;
            border-radius: 20px;
            background: white;
            border: 1px solid #dee2e6;
            color: #495057;
            text-decoration: none;
            transition: all 0.3s;
            font-weight: 500;
            font-size: 14px;
        }
        
        .status-btn:hover {
            background: #f8f9fa;
            border-color: #ced4da;
            text-decoration: none;
            color: #495057;
        }
        
        .status-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .history-details-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
        }
        
        .item-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .item-list li {
            padding: 8px 0;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
        }
        
        .item-list li:last-child {
            border-bottom: none;
        }
        
        .history-action-btn {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 13px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }
        
        .history-action-btn:hover {
            text-decoration: none;
            transform: translateY(-2px);
        }
        
        @media (max-width: 768px) {
            .history-image-container {
                width: 60px;
                height: 60px;
            }
            
            .year-filter, .status-filter {
                justify-content: center;
            }
            
            .history-timeline {
                padding-left: 20px;
            }
            
            .timeline-dot {
                left: -23px;
                width: 20px;
                height: 20px;
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    
    <!-- Page Header -->
    <div class="page-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="display-5 fw-bold mb-2">My Rental History</h1>
                    <p class="lead mb-0 opacity-90">Track your complete rental journey with Enku Design</p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-flex justify-content-end gap-2">
                        <a href="my_bookings.php" class="btn btn-light">
                            <i class="fas fa-calendar-alt me-1"></i> Current Bookings
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container pb-5">
        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="alert alert-success alert-dismissible fade show mb-4">
                <div class="d-flex align-items-center">
                    <i class="fas fa-check-circle fa-lg me-3"></i>
                    <div class="flex-grow-1"><?php echo $success_message; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
                    <div class="flex-grow-1"><?php echo $error_message; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="row mb-5">
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(74, 107, 255, 0.15) 0%, rgba(74, 107, 255, 0.3) 100%); color: var(--primary);">
                        <i class="fas fa-history"></i>
                    </div>
                    <h3 class="mb-1 display-6"><?php echo $stats['total_bookings'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Bookings</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(40, 167, 69, 0.15) 0%, rgba(40, 167, 69, 0.3) 100%); color: var(--success);">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <h3 class="mb-1 display-6"><?php echo $stats['completed'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Completed</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(255, 193, 7, 0.15) 0%, rgba(255, 193, 7, 0.3) 100%); color: var(--warning);">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <h3 class="mb-1 display-6">ETB <?php echo number_format($stats['total_spent'] ?? 0, 0); ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Spent</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(23, 162, 184, 0.15) 0%, rgba(23, 162, 184, 0.3) 100%); color: var(--info);">
                        <i class="fas fa-star"></i>
                    </div>
                    <h6 class="mb-1 fw-bold"><?php echo htmlspecialchars($stats['favorite_product']); ?></h6>
                    <p class="text-muted mb-0 fw-medium">Favorite Product (<?php echo $stats['favorite_rental_count']; ?> rentals)</p>
                </div>
            </div>
        </div>

        <!-- Yearly Overview -->
        <div class="card mb-4 border-0 shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-4">
                    <i class="fas fa-chart-line me-2 text-primary"></i>
                    Yearly Overview
                </h5>
                <div class="year-filter">
                    <a href="?status=<?php echo $status_filter; ?>" class="year-btn <?php echo !$year_filter ? 'active' : ''; ?>">
                        All Years
                    </a>
                    <?php foreach ($available_years as $year_data): ?>
                        <a href="?year=<?php echo $year_data['year']; ?>&status=<?php echo $status_filter; ?>" 
                           class="year-btn <?php echo $year_filter == $year_data['year'] ? 'active' : ''; ?>">
                            <?php echo $year_data['year']; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                
                <?php if (!empty($yearly_data)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Year</th>
                                    <th>Bookings</th>
                                    <th>Amount Spent</th>
                                    <th>Average per Booking</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($yearly_data as $year): ?>
                                    <tr>
                                        <td>
                                            <a href="?year=<?php echo $year['year']; ?>&status=<?php echo $status_filter; ?>" 
                                               class="text-decoration-none fw-medium">
                                                <?php echo $year['year']; ?>
                                            </a>
                                        </td>
                                        <td><?php echo $year['booking_count']; ?></td>
                                        <td class="fw-bold text-success">ETB <?php echo number_format($year['yearly_spent'], 2); ?></td>
                                        <td class="text-muted">ETB <?php echo number_format($year['yearly_spent'] / max($year['booking_count'], 1), 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-chart-bar fa-3x text-muted mb-3 opacity-50"></i>
                        <p class="text-muted">No yearly data available</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Status Filters -->
        <div class="card mb-4 border-0 shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-4">
                    <i class="fas fa-filter me-2 text-primary"></i>
                    Filter by Status
                </h5>
                <div class="status-filter">
                    <a href="?year=<?php echo $year_filter; ?>" class="status-btn <?php echo $status_filter === 'all' ? 'active' : ''; ?>">
                        All Statuses
                    </a>
                    <a href="?year=<?php echo $year_filter; ?>&status=completed_cancelled" class="status-btn <?php echo $status_filter === 'completed_cancelled' ? 'active' : ''; ?>">
                        <i class="fas fa-history me-1"></i> Completed/Cancelled
                    </a>
                    <a href="?year=<?php echo $year_filter; ?>&status=active_rentals" class="status-btn <?php echo $status_filter === 'active_rentals' ? 'active' : ''; ?>">
                        <i class="fas fa-play-circle me-1"></i> Active Rentals
                    </a>
                    <a href="?year=<?php echo $year_filter; ?>&status=pending_confirmed" class="status-btn <?php echo $status_filter === 'pending_confirmed' ? 'active' : ''; ?>">
                        <i class="fas fa-clock me-1"></i> Pending/Confirmed
                    </a>
                    <a href="?year=<?php echo $year_filter; ?>&status=completed" class="status-btn <?php echo $status_filter === 'completed' ? 'active' : ''; ?>">
                        <i class="fas fa-check-double me-1"></i> Completed
                    </a>
                    <a href="?year=<?php echo $year_filter; ?>&status=cancelled" class="status-btn <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>">
                        <i class="fas fa-times-circle me-1"></i> Cancelled
                    </a>
                </div>
            </div>
        </div>

        <!-- Booking History Timeline -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-4">
                    <i class="fas fa-stream me-2 text-primary"></i>
                    Rental History Timeline
                </h5>
                
                <?php if (!empty($bookings)): ?>
                    <div class="history-timeline">
                        <?php foreach ($bookings as $booking): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot <?php echo $booking['history_type']; ?>">
                                    <i class="fas <?php echo $booking['history_icon']; ?>"></i>
                                </div>
                                
                                <div class="history-card">
                                    <div class="p-4">
                                        <div class="d-flex align-items-start">
                                            <!-- Product Image -->
                                            <?php if (!empty($booking['product_image'])): ?>
                                                <div class="history-image-container me-3">
                                                    <img src="uploads/<?php echo htmlspecialchars($booking['product_image']); ?>" 
                                                         alt="Product" class="img-fluid">
                                                </div>
                                            <?php else: ?>
                                                <div class="history-image-container me-3 bg-light d-flex align-items-center justify-content-center">
                                                    <i class="fas fa-image fa-2x text-muted opacity-50"></i>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Booking Info -->
                                            <div class="flex-grow-1">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <div>
                                                        <h5 class="mb-2 fw-bold text-dark">
                                                            #<?php echo htmlspecialchars($booking['booking_number']); ?>
                                                        </h5>
                                                        <div class="d-flex align-items-center gap-2 mb-2">
                                                            <span class="history-status-badge status-<?php echo $booking['status']; ?>">
                                                                <i class="fas <?php echo $booking['history_icon']; ?>"></i>
                                                                <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                                                            </span>
                                                            <span class="badge bg-light text-dark">
                                                                <i class="fas <?php echo $booking['delivery_icon']; ?> me-1"></i>
                                                                <?php echo $booking['delivery_text']; ?>
                                                            </span>
                                                            <span class="badge bg-light text-dark">
                                                                <i class="fas <?php echo $booking['payment_icon']; ?> me-1"></i>
                                                                <?php echo $booking['payment_text']; ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="text-end">
                                                        <div class="fw-bold fs-5 text-success">ETB <?php echo number_format($booking['total_amount'], 2); ?></div>
                                                        <small class="text-muted">
                                                            <?php echo formatSafeDate($booking['history_date'], 'M d, Y H:i'); ?>
                                                        </small>
                                                    </div>
                                                </div>
                                                
                                                <!-- Product Names -->
                                                <h6 class="text-primary mb-3 fw-semibold">
                                                    <i class="fas fa-box-open me-2"></i>
                                                    <?php 
                                                    $product_names = $booking['product_names'] ?? 'Products';
                                                    if (strlen($product_names) > 60) {
                                                        echo htmlspecialchars(substr($product_names, 0, 60)) . '...';
                                                    } else {
                                                        echo htmlspecialchars($product_names);
                                                    }
                                                    ?>
                                                </h6>
                                                
                                                <!-- Quick Info -->
                                                <div class="row g-3 mb-3">
                                                    <div class="col-md-4">
                                                        <small class="text-muted d-block">Items</small>
                                                        <span class="fw-medium"><?php echo $booking['item_count']; ?> item(s)</span>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <small class="text-muted d-block">Rental Period</small>
                                                        <span class="fw-medium"><?php echo $booking['rental_period'] ?: 'Not set'; ?></span>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <small class="text-muted d-block">Duration</small>
                                                        <span class="fw-medium"><?php echo $booking['total_rental_days']; ?> day(s)</span>
                                                    </div>
                                                </div>
                                                
                                                <!-- Action Buttons -->
                                                <div class="d-flex gap-2 mt-3">
                                                    <a href="view_booking_details.php?id=<?php echo $booking['id']; ?>" 
                                                       class="history-action-btn btn btn-outline-primary">
                                                        <i class="fas fa-eye me-1"></i> View Details
                                                    </a>
                                                    <?php if ($booking['status'] === 'completed'): ?>
                                                        <button type="button" class="history-action-btn btn btn-outline-success" 
                                                                data-bs-toggle="modal" data-bs-target="#reviewModal<?php echo $booking['id']; ?>">
                                                            <i class="fas fa-star me-1"></i> Leave Review
                                                        </button>
                                                    <?php endif; ?>
                                                    <button type="button" class="history-action-btn btn btn-outline-secondary" 
                                                            onclick="toggleDetails(<?php echo $booking['id']; ?>)">
                                                        <i class="fas fa-list me-1"></i> Show Items
                                                    </button>
                                                </div>
                                                
                                                <!-- Detailed Items (Hidden by default) -->
                                                <div class="history-details-card" id="details-<?php echo $booking['id']; ?>" style="display: none;">
                                                    <h6 class="fw-bold mb-3">
                                                        <i class="fas fa-boxes me-2"></i> Rental Items
                                                    </h6>
                                                    <ul class="item-list">
                                                        <?php foreach ($booking['items'] as $item): ?>
                                                            <li>
                                                                <div>
                                                                    <span class="fw-medium"><?php echo htmlspecialchars($item['product_name']); ?></span>
                                                                    <small class="text-muted ms-2">Size: <?php echo htmlspecialchars($item['size']); ?></small>
                                                                </div>
                                                                <div class="text-end">
                                                                    <span class="fw-medium">ETB <?php echo number_format($item['total_price'], 2); ?></span>
                                                                    <small class="text-muted d-block"><?php echo $item['rental_days']; ?> day(s)</small>
                                                                </div>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Review Modal -->
                                <?php if ($booking['status'] === 'completed'): ?>
                                <div class="modal fade" id="reviewModal<?php echo $booking['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form method="POST" action="submit_review.php">
                                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Leave Review</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label">Rating</label>
                                                        <div class="rating-stars">
                                                            <div class="d-flex gap-1">
                                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                    <i class="fas fa-star star-rating" data-rating="<?php echo $i; ?>" 
                                                                       style="cursor: pointer; font-size: 24px; color: #ddd;"></i>
                                                                <?php endfor; ?>
                                                            </div>
                                                            <input type="hidden" name="rating" id="rating-<?php echo $booking['id']; ?>" value="0">
                                                        </div>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Your Review</label>
                                                        <textarea name="comment" class="form-control" rows="4" 
                                                                  placeholder="Share your experience with this rental..."></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="fas fa-paper-plane me-1"></i> Submit Review
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Export Option -->
                    <div class="text-center mt-4">
                        <button class="btn btn-outline-primary" onclick="exportHistory()">
                            <i class="fas fa-download me-1"></i> Export History as PDF
                        </button>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-history fa-4x text-muted mb-4 opacity-50"></i>
                        <h4 class="fw-bold mb-3">No History Found</h4>
                        <p class="text-muted mb-4">
                            <?php if ($year_filter): ?>
                                You don't have any bookings in <?php echo $year_filter; ?>.
                            <?php elseif ($status_filter !== 'all'): ?>
                                You don't have any <?php echo str_replace('_', ' ', $status_filter); ?> bookings.
                            <?php else: ?>
                                You don't have any booking history yet. Start your first rental!
                            <?php endif; ?>
                        </p>
                        <div class="d-flex gap-2 justify-content-center">
                            <a href="products.php" class="btn btn-primary px-4 py-2">
                                <i class="fas fa-tshirt me-2"></i> Browse Products
                            </a>
                            <a href="my_bookings.php" class="btn btn-outline-primary px-4 py-2">
                                <i class="fas fa-calendar-alt me-2"></i> View Current Bookings
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
    // Toggle booking details
    function toggleDetails(bookingId) {
        const detailsDiv = document.getElementById('details-' + bookingId);
        const button = event.target.closest('button');
        
        if (detailsDiv.style.display === 'none') {
            detailsDiv.style.display = 'block';
            button.innerHTML = '<i class="fas fa-times me-1"></i> Hide Items';
        } else {
            detailsDiv.style.display = 'none';
            button.innerHTML = '<i class="fas fa-list me-1"></i> Show Items';
        }
    }
    
    // Star rating functionality
    document.querySelectorAll('.star-rating').forEach(star => {
        star.addEventListener('click', function() {
            const rating = this.getAttribute('data-rating');
            const modalId = this.closest('.modal').id;
            const bookingId = modalId.replace('reviewModal', '');
            const hiddenInput = document.getElementById('rating-' + bookingId);
            
            // Set rating value
            hiddenInput.value = rating;
            
            // Update star colors
            const stars = this.parentElement.querySelectorAll('.star-rating');
            stars.forEach((s, index) => {
                if (index < rating) {
                    s.style.color = '#ffc107';
                } else {
                    s.style.color = '#ddd';
                }
            });
        });
    });
    
    // Export history as PDF
    function exportHistory() {
        // This is a simplified version - in production, use a proper PDF generation library
        alert('PDF export functionality would be implemented here.\nIn production, this would generate a detailed PDF report.');
        
        // Example of what could be done:
        // const { jsPDF } = window.jspdf;
        // const doc = new jsPDF();
        // doc.text('Enku Design - Rental History', 20, 20);
        // doc.text('Customer: <?php echo addslashes($user_name); ?>', 20, 30);
        // doc.text('Generated: ' + new Date().toLocaleDateString(), 20, 40);
        // doc.save('enku-rental-history-<?php echo $user_id; ?>.pdf');
    }
    
    // Auto-dismiss alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Print-friendly view
    function printHistory() {
        window.print();
    }
    </script>
</body>
</html>
<?php
$conn->close();
ob_end_flush();
?>