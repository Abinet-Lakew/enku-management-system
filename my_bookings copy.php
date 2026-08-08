<?php
session_start();
ob_start();
require_once 'connection.php';
require_once 'admin/notification_functions.php';
require_once 'admin/notification_functions_enhanced.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'my_bookings.php';
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Customer';
$page_title = "My Bookings - Enku Design";

// Initialize variables
$success_message = '';
$error_message = '';

// Function to validate if a date is valid (not null, not zero dates)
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

// Function to format short date
function formatShortDate($date_string) {
    if (!isValidDate($date_string)) {
        return '';
    }
    
    $timestamp = strtotime($date_string);
    if (!$timestamp) {
        return '';
    }
    
    return date('M d', $timestamp);
}

// Function to get unread notification count
function getUserUnreadNotificationCount($conn, $user_id) {
    $query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row['count'] ?? 0;
}

// Function to get notification details
function getNotificationDetails($conn, $notification_id, $user_id) {
    $query = "SELECT * FROM notifications WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $notification_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $notification = $result->fetch_assoc();
    $stmt->close();
    return $notification;
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Confirm receipt (for delivery)
    if (isset($_POST['confirm_receipt'])) {
        $booking_id = intval($_POST['booking_id']);
        $receipt_condition = $_POST['receipt_condition'] ?? 'good';
        
        // Get booking details
        $query = "SELECT delivery_type FROM bookings WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $booking_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking = $result->fetch_assoc();
        $stmt->close();
        
        if ($booking && $booking['delivery_type'] === 'delivery') {
            // Auto-activate rental
            try {
                $result = activateRental($conn, $booking_id, 0, 'customer');
                
                // Update delivery status
                $update_delivery = $conn->prepare("UPDATE bookings SET 
                    user_received_at = NOW(),
                    delivery_status = 'delivered',
                    collected_by = ?
                    WHERE id = ?");
                $update_delivery->bind_param("si", $user_name, $booking_id);
                $update_delivery->execute();
                $update_delivery->close();
                
                // Send notification
                sendBookingNotification($conn, $booking_id, 'delivery_confirmed', [
                    '{condition}' => ucfirst($receipt_condition),
                    '{start_date}' => date('M d, Y', strtotime($result['start_date'])),
                    '{end_date}' => date('M d, Y', strtotime($result['end_date']))
                ]);
                
                $_SESSION['success_message'] = "Receipt confirmed! Rental activated until " . formatSafeDate($result['end_date']);
            } catch (Exception $e) {
                $_SESSION['error_message'] = "Error activating rental: " . $e->getMessage();
            }
        } else {
            $_SESSION['error_message'] = "Error confirming receipt.";
        }
    }
    
    // Confirm pickup (for pickup)
    if (isset($_POST['confirm_pickup'])) {
        $booking_id = intval($_POST['booking_id']);
        
        // Get booking details
        $query = "SELECT delivery_type FROM bookings WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $booking_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking = $result->fetch_assoc();
        $stmt->close();
        
        if ($booking && $booking['delivery_type'] === 'pickup') {
            try {
                // Auto-activate rental
                $result = activateRental($conn, $booking_id, 0, 'customer');
                
                // Update pickup status
                $update_pickup = $conn->prepare("UPDATE bookings SET 
                    collection_confirmed_at = NOW(),
                    delivery_status = 'picked_up',
                    collected_by = ?
                    WHERE id = ?");
                $update_pickup->bind_param("si", $user_name, $booking_id);
                $update_pickup->execute();
                $update_pickup->close();
                
                // Send notification
                sendBookingNotification($conn, $booking_id, 'pickup_confirmed', [
                    '{start_date}' => date('M d, Y', strtotime($result['start_date'])),
                    '{end_date}' => date('M d, Y', strtotime($result['end_date']))
                ]);
                
                $_SESSION['success_message'] = "Pickup confirmed! Rental activated until " . formatSafeDate($result['end_date']);
            } catch (Exception $e) {
                $_SESSION['error_message'] = "Error confirming pickup: " . $e->getMessage();
            }
        } else {
            $_SESSION['error_message'] = "Error confirming pickup.";
        }
    }
    
    // Return request
    if (isset($_POST['submit_return_request'])) {
        $booking_id = intval($_POST['booking_id']);
        $return_date = $_POST['return_date'] ?? date('Y-m-d');
        $return_method = $_POST['return_method'] ?? 'shop';
        $notes = $_POST['notes'] ?? '';
        
        $return_data = [
            'return_date' => $return_date,
            'return_method' => $return_method,
            'notes' => $notes
        ];
        
        try {
            handleReturnRequest($conn, $booking_id, $user_id, $return_data);
            $_SESSION['success_message'] = "Return request submitted successfully!";
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error submitting return request: " . $e->getMessage();
        }
        header("Location: my_bookings.php");
        exit;
    }
    
    // Mark single notification as read
    if (isset($_POST['mark_notification_read']) && isset($_POST['notification_id'])) {
        $notification_id = intval($_POST['notification_id']);
        $update_query = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $update_query->bind_param("ii", $notification_id, $user_id);
        if ($update_query->execute()) {
            $_SESSION['success_message'] = "Notification marked as read";
        } else {
            $_SESSION['error_message'] = "Error marking notification as read";
        }
        $update_query->close();
    }
    
    // Mark all notifications as read
    if (isset($_POST['mark_all_notifications_read'])) {
        $update_query = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $update_query->bind_param("i", $user_id);
        if ($update_query->execute()) {
            $_SESSION['success_message'] = "All notifications marked as read";
        } else {
            $_SESSION['error_message'] = "Error marking all notifications as read";
        }
        $update_query->close();
    }
    
    // Delete single notification
    if (isset($_POST['delete_notification']) && isset($_POST['notification_id'])) {
        $notification_id = intval($_POST['notification_id']);
        
        // First, verify the notification belongs to the user
        $notification = getNotificationDetails($conn, $notification_id, $user_id);
        
        if ($notification) {
            $delete_query = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            $delete_query->bind_param("ii", $notification_id, $user_id);
            if ($delete_query->execute()) {
                $_SESSION['success_message'] = "Notification deleted successfully";
            } else {
                $_SESSION['error_message'] = "Error deleting notification: " . $conn->error;
            }
            $delete_query->close();
        } else {
            $_SESSION['error_message'] = "Notification not found or you don't have permission";
        }
    }
    
    // Delete all read notifications
    if (isset($_POST['delete_all_read_notifications'])) {
        $delete_query = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND is_read = 1");
        $delete_query->bind_param("i", $user_id);
        if ($delete_query->execute()) {
            $affected = $delete_query->affected_rows;
            $_SESSION['success_message'] = "Deleted $affected read notification" . ($affected != 1 ? 's' : '');
        } else {
            $_SESSION['error_message'] = "Error deleting read notifications: " . $conn->error;
        }
        $delete_query->close();
    }
    
    // Close notification (mark as read)
    if (isset($_POST['close_notification']) && isset($_POST['notification_id'])) {
        $notification_id = intval($_POST['notification_id']);
        
        // Mark as read
        $update_query = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $update_query->bind_param("ii", $notification_id, $user_id);
        if ($update_query->execute()) {
            $_SESSION['success_message'] = "Notification closed";
        } else {
            $_SESSION['error_message'] = "Error closing notification";
        }
        $update_query->close();
    }
    
    // Delete all notifications (read and unread)
    if (isset($_POST['delete_all_notifications'])) {
        $delete_query = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
        $delete_query->bind_param("i", $user_id);
        if ($delete_query->execute()) {
            $affected = $delete_query->affected_rows;
            $_SESSION['success_message'] = "Deleted $affected notification" . ($affected != 1 ? 's' : '');
        } else {
            $_SESSION['error_message'] = "Error deleting all notifications: " . $conn->error;
        }
        $delete_query->close();
    }
    
    // Redirect to refresh page after POST
    header("Location: my_bookings.php");
    exit;
}

// Function to get user's bookings with proper date handling
function getUserBookings($conn, $user_id) {
    $status_filter = $_GET['status'] ?? 'all';
    $search = $_GET['search'] ?? '';
    
    $where_conditions = ["b.user_id = ?"];
    $params = [$user_id];
    $types = "i";
    
    // Apply status filter
    if ($status_filter === 'all') {
        // Show all active bookings (excluding completed and cancelled by default)
        $where_conditions[] = "b.status NOT IN ('completed', 'cancelled')";
    } elseif ($status_filter === 'completed' || $status_filter === 'cancelled') {
        // Show only completed or cancelled bookings when explicitly requested
        $where_conditions[] = "b.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    } elseif ($status_filter !== 'all') {
        $where_conditions[] = "b.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }
    
    if (!empty($search)) {
        $where_conditions[] = "(b.booking_number LIKE ? OR p.name LIKE ?)";
        $search_param = "%$search%";
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= "ss";
    }
    
    $where_clause = implode(" AND ", $where_conditions);
    
    // Get booking items to calculate proper rental period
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
                CASE 
                    WHEN b.status = 'active' AND b.estimated_return_date IS NOT NULL AND b.estimated_return_date != '0000-00-00' AND b.estimated_return_date != '1970-01-01' THEN
                        CASE 
                            WHEN b.estimated_return_date < CURDATE() THEN 'overdue'
                            WHEN DATEDIFF(b.estimated_return_date, CURDATE()) <= 1 THEN 'ending_soon'
                            ELSE 'active'
                        END
                    ELSE b.status
                END AS display_status
              FROM bookings b
              LEFT JOIN booking_items bi ON b.id = bi.booking_id
              LEFT JOIN products p ON bi.product_id = p.id
              WHERE $where_clause
              GROUP BY b.id
              ORDER BY 
                CASE 
                    WHEN b.status = 'active' AND b.estimated_return_date IS NOT NULL AND b.estimated_return_date != '0000-00-00' AND b.estimated_return_date != '1970-01-01' AND b.estimated_return_date < CURDATE() THEN 1
                    WHEN b.status = 'active' AND b.estimated_return_date IS NOT NULL AND b.estimated_return_date != '0000-00-00' AND b.estimated_return_date != '1970-01-01' AND DATEDIFF(b.estimated_return_date, CURDATE()) <= 1 THEN 2
                    WHEN b.status = 'active' THEN 3
                    WHEN b.status = 'ready' THEN 4
                    WHEN b.status = 'confirmed' THEN 5
                    WHEN b.status = 'pending' THEN 6
                    WHEN b.status = 'returned' THEN 7
                    WHEN b.status = 'return_requested' THEN 8
                    WHEN b.status = 'cancelled' THEN 9
                    WHEN b.status = 'completed' THEN 10
                    ELSE 11
                END,
                b.created_at DESC";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        // Get booking items for each booking to determine rental period
        foreach ($bookings as &$booking) {
            $items_query = "SELECT start_date, end_date, rental_days 
                           FROM booking_items 
                           WHERE booking_id = ? 
                           ORDER BY start_date ASC";
            $items_stmt = $conn->prepare($items_query);
            $items_stmt->bind_param("i", $booking['id']);
            $items_stmt->execute();
            $items_result = $items_stmt->get_result();
            $items = $items_result->fetch_all(MYSQLI_ASSOC);
            $items_stmt->close();
            
            // Calculate earliest start date and latest end date from items
            $earliest_start = null;
            $latest_end = null;
            $max_rental_days = 0;
            
            foreach ($items as $item) {
                // Check if item has valid dates
                if (isValidDate($item['start_date']) && (!$earliest_start || strtotime($item['start_date']) < strtotime($earliest_start))) {
                    $earliest_start = $item['start_date'];
                }
                
                if (isValidDate($item['end_date']) && (!$latest_end || strtotime($item['end_date']) > strtotime($latest_end))) {
                    $latest_end = $item['end_date'];
                }
                
                if ($item['rental_days'] > $max_rental_days) {
                    $max_rental_days = $item['rental_days'];
                }
            }
            
            // If booking has invalid dates but items have valid dates, use items dates
            if (!isValidDate($booking['start_date']) && $earliest_start) {
                $booking['calculated_start_date'] = $earliest_start;
            } else {
                $booking['calculated_start_date'] = $booking['start_date'];
            }
            
            if (!isValidDate($booking['estimated_return_date']) && !isValidDate($booking['end_date']) && $latest_end) {
                $booking['calculated_end_date'] = $latest_end;
            } elseif (isValidDate($booking['estimated_return_date'])) {
                $booking['calculated_end_date'] = $booking['estimated_return_date'];
            } else {
                $booking['calculated_end_date'] = $booking['end_date'];
            }
            
            // Calculate days remaining if we have valid dates
            if (isValidDate($booking['calculated_end_date']) && $booking['status'] === 'active') {
                $end_timestamp = strtotime($booking['calculated_end_date']);
                $today_timestamp = strtotime(date('Y-m-d'));
                $booking['days_remaining'] = ceil(($end_timestamp - $today_timestamp) / (60 * 60 * 24));
            } else {
                $booking['days_remaining'] = null;
            }
        }
        unset($booking); // Break the reference
        
    } else {
        $bookings = [];
        error_log("Error preparing query: " . $conn->error);
    }
    
    return $bookings;
}

// Function to get booking statistics
function getBookingStatistics($conn, $user_id) {
    $query = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) as ready,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'return_requested' THEN 1 ELSE 0 END) as return_requested,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(total_amount) as total_spent
              FROM bookings 
              WHERE user_id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();
    
    return $stats;
}

// Get user's bookings, notifications, and stats
$bookings = getUserBookings($conn, $user_id);
$notifications = getUserNotifications($conn, $user_id, false, 10);
$unread_count = getUserUnreadNotificationCount($conn, $user_id);
$stats = getBookingStatistics($conn, $user_id);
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
        
        .stat-card {
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: transform 0.3s, box-shadow 0.3s;
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.05);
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
        
        .booking-grid-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            border: 1px solid rgba(0,0,0,0.05);
            height: 100%;
        }
        
        .booking-grid-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .booking-grid-card.urgent {
            border-left: 4px solid var(--danger);
        }
        
        .booking-image-container {
            height: 200px;
            overflow: hidden;
            position: relative;
        }
        
        .booking-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .status-badge {
            font-size: 12px;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-indicator {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .status-pending .status-indicator { background: var(--warning); }
        .status-confirmed .status-indicator { background: var(--info); }
        .status-ready .status-indicator { background: var(--primary); }
        .status-active .status-indicator { background: var(--success); }
        .status-ending_soon .status-indicator { background: var(--warning); }
        .status-overdue .status-indicator { background: var(--danger); }
        .status-return_requested .status-indicator { background: #e67e22; }
        .status-returned .status-indicator { background: #ffc107; }
        .status-completed .status-indicator { background: var(--dark); }
        .status-cancelled .status-indicator { background: #6c757d; }
        
        .rental-timeline {
            display: flex;
            justify-content: space-between;
            margin: 20px 0;
            position: relative;
        }
        
        .rental-timeline::before {
            content: '';
            position: absolute;
            top: 10px;
            left: 0;
            right: 0;
            height: 2px;
            background: #e9ecef;
            z-index: 1;
        }
        
        .timeline-step {
            position: relative;
            z-index: 2;
            text-align: center;
            flex: 1;
        }
        
        .timeline-step.completed {
            color: var(--success);
        }
        
        .timeline-step.current {
            color: var(--primary);
            font-weight: 600;
        }
        
        .timeline-step.future {
            color: #adb5bd;
        }
        
        .action-cards {
            margin-top: auto;
        }
        
        .action-card {
            border-radius: 8px;
            border: 1px solid #dee2e6;
        }
        
        .action-card.urgent-action {
            border-color: var(--danger);
            background: rgba(220, 53, 69, 0.05);
        }
        
        .filter-badge {
            display: inline-block;
            padding: 8px 16px;
            margin: 0 5px 5px 0;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            color: #495057;
            text-decoration: none;
        }
        
        .filter-badge:hover {
            background: #e9ecef;
            border-color: #ced4da;
            text-decoration: none;
            color: #495057;
        }
        
        .filter-badge.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .bookings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .notifications-section {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .notification-item {
            padding: 20px;
            border-bottom: 1px solid #f1f3f4;
            transition: background-color 0.3s;
        }
        
        .notification-item:last-child {
            border-bottom: none;
        }
        
        .notification-item.unread {
            background-color: rgba(13, 110, 253, 0.05);
            border-left: 4px solid #0d6efd;
        }
        
        .notification-item:hover {
            background-color: #f8f9fa;
        }
        
        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .notification-icon.success {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        
        .notification-icon.warning {
            background: rgba(255, 193, 7, 0.1);
            color: #ffc107;
        }
        
        .notification-icon.danger {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }
        
        .notification-icon.info {
            background: rgba(23, 162, 184, 0.1);
            color: #17a2b8;
        }
        
        .notification-icon.primary {
            background: rgba(13, 110, 253, 0.1);
            color: #0d6efd;
        }
        
        .notification-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            background: #dc3545;
            border-radius: 50%;
            margin-right: 8px;
        }
        
        .notification-actions {
            margin-top: 10px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .notification-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .notification-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .notification-filter-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
        }
        
        .notification-filter-badge.active {
            background: #0d6efd;
            color: white;
            border-color: #0d6efd;
        }
        
        .notification-filter-badge:hover {
            background: #e9ecef;
        }
        
        .booking-archive-notice {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .no-notifications {
            text-align: center;
            padding: 40px 20px;
            background: #f8f9fa;
            border-radius: 10px;
            border: 2px dashed #dee2e6;
        }
        
        .date-info {
            background: #f8f9fa;
            border-radius: 6px;
            padding: 10px;
            margin: 10px 0;
            border-left: 3px solid var(--primary);
        }
        
        .date-info.warning {
            border-left-color: var(--warning);
            background: #fff3cd;
        }
        
        @media (max-width: 768px) {
            .bookings-grid {
                grid-template-columns: 1fr;
            }
            
            .notification-controls {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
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
                    <h1 class="display-5 fw-bold mb-2">My Rental Bookings</h1>
                    <p class="lead mb-0 opacity-90">Track your rentals and manage returns</p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-flex justify-content-end gap-2">
                        <a href="#notifications" class="btn btn-light position-relative">
                            <i class="fas fa-bell me-1"></i> Notifications
                            <?php if ($unread_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    <?php echo $unread_count; ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container pb-5">
        <!-- Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show mb-4">
                <div class="d-flex align-items-center">
                    <i class="fas fa-check-circle fa-lg me-3"></i>
                    <div class="flex-grow-1"><?php echo $_SESSION['success_message']; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
                    <div class="flex-grow-1"><?php echo $_SESSION['error_message']; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Archive Notice -->
        <div class="booking-archive-notice">
            <div class="d-flex align-items-center">
                <i class="fas fa-archive fa-2x me-3"></i>
                <div>
                    <h5 class="mb-1">Completed Bookings Archived</h5>
                    <p class="mb-0">Completed bookings are automatically archived. View them by selecting the "Completed" filter below.</p>
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(74, 107, 255, 0.15) 0%, rgba(74, 107, 255, 0.3) 100%); color: var(--primary);">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3 class="mb-1 display-6"><?php echo $stats['total'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Bookings</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(40, 167, 69, 0.15) 0%, rgba(40, 167, 69, 0.3) 100%); color: var(--success);">
                        <i class="fas fa-play-circle"></i>
                    </div>
                    <h3 class="mb-1 display-6"><?php echo $stats['active'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Active Rentals</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(255, 193, 7, 0.15) 0%, rgba(255, 193, 7, 0.3) 100%); color: var(--warning);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h3 class="mb-1 display-6"><?php echo ($stats['return_requested'] ?? 0) + ($stats['returned'] ?? 0); ?></h3>
                    <p class="text-muted mb-0 fw-medium">Pending Returns</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, rgba(23, 162, 184, 0.15) 0%, rgba(23, 162, 184, 0.3) 100%); color: var(--info);">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <h3 class="mb-1 display-6">ETB <?php echo number_format($stats['total_spent'] ?? 0, 0); ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Spent</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4 border-0 shadow-sm">
            <div class="card-body p-4">
                <div class="row align-items-center">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <div class="d-flex flex-wrap gap-2">
                            <a href="?status=all" class="filter-badge <?php echo ($_GET['status'] ?? 'all') === 'all' ? 'active' : ''; ?>">All Active</a>
                            <a href="?status=active" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'active' ? 'active' : ''; ?>">Active</a>
                            <a href="?status=ready" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'ready' ? 'active' : ''; ?>">Ready</a>
                            <a href="?status=pending" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'pending' ? 'active' : ''; ?>">Pending</a>
                            <a href="?status=completed" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'completed' ? 'active' : ''; ?>">Completed</a>
                            <a href="?status=cancelled" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <form method="GET" class="d-flex">
                            <input type="hidden" name="status" value="<?php echo htmlspecialchars($_GET['status'] ?? 'all'); ?>">
                            <div class="input-group">
                                <input type="text" class="form-control border-end-0" name="search" placeholder="Search bookings..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                                <button class="btn btn-primary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bookings Grid -->
        <?php if (!empty($bookings)): ?>
            <div class="bookings-grid">
                <?php foreach ($bookings as $booking): 
                    $display_status = $booking['display_status'] ?? $booking['status'];
                    $days_remaining = $booking['days_remaining'] ?? 0;
                    $is_urgent = $display_status === 'overdue' || ($display_status === 'active' && $days_remaining <= 1);
                    
                    // Get dates safely
                    $start_date = $booking['calculated_start_date'] ?? $booking['start_date'];
                    $end_date = $booking['calculated_end_date'] ?? $booking['estimated_return_date'] ?? $booking['end_date'];
                    
                    $has_valid_start_date = isValidDate($start_date);
                    $has_valid_end_date = isValidDate($end_date);
                    
                    // Calculate rental period text
                    $rental_period_text = '';
                    if ($has_valid_start_date && $has_valid_end_date) {
                        $rental_period_text = formatShortDate($start_date) . ' - ' . formatSafeDate($end_date);
                    } elseif ($has_valid_start_date) {
                        $rental_period_text = 'Starts: ' . formatSafeDate($start_date, 'M d');
                    } elseif ($has_valid_end_date) {
                        $rental_period_text = 'Ends: ' . formatSafeDate($end_date, 'M d, Y');
                    } else {
                        $rental_period_text = 'Dates not set';
                    }
                ?>
                <div class="booking-grid-card <?php echo $is_urgent ? 'urgent' : ''; ?>">
                    <!-- Image -->
                    <div class="booking-image-container">
                        <?php if (!empty($booking['product_image'])): ?>
                            <img src="uploads/<?php echo htmlspecialchars($booking['product_image']); ?>" 
                                 alt="Product" class="img-fluid">
                        <?php else: ?>
                            <div class="bg-light d-flex align-items-center justify-content-center h-100">
                                <i class="fas fa-image fa-4x text-muted opacity-50"></i>
                            </div>
                        <?php endif; ?>
                        <div class="position-absolute top-0 end-0 m-3">
                            <span class="status-badge status-<?php echo $display_status; ?>">
                                <span class="status-indicator <?php echo $display_status; ?>"></span>
                                <?php echo ucfirst(str_replace('_', ' ', $display_status)); ?>
                            </span>
                        </div>
                    </div>
                    
                    <!-- Content -->
                    <div class="p-4 d-flex flex-column flex-grow-1">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="mb-2 fw-bold text-dark">#<?php echo htmlspecialchars($booking['booking_number']); ?></h5>
                                <small class="text-muted"><?php echo formatSafeDate($booking['created_at'], 'M d, Y'); ?></small>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold fs-5 text-success">ETB <?php echo number_format($booking['total_amount'], 2); ?></div>
                                <small class="text-muted">Deposit: ETB <?php echo number_format($booking['deposit_amount'], 2); ?></small>
                            </div>
                        </div>
                        
                        <h6 class="text-primary mb-3 fw-semibold">
                            <i class="fas fa-box-open me-2"></i>
                            <?php 
                            $product_names = $booking['product_names'] ?? 'Products';
                            if (strlen($product_names) > 50) {
                                echo htmlspecialchars(substr($product_names, 0, 50)) . '...';
                            } else {
                                echo htmlspecialchars($product_names);
                            }
                            ?>
                        </h6>
                        
                        <!-- Rental Timeline -->
                        <div class="rental-timeline mb-4">
                            <?php 
                            $steps = [
                                ['status' => 'pending', 'label' => 'Booked', 'icon' => 'fa-shopping-cart'],
                                ['status' => 'confirmed', 'label' => 'Confirmed', 'icon' => 'fa-check-circle'],
                                ['status' => 'ready', 'label' => 'Ready', 'icon' => 'fa-box'],
                                ['status' => 'active', 'label' => 'Active', 'icon' => 'fa-play-circle'],
                                ['status' => 'return_requested', 'label' => 'Return', 'icon' => 'fa-undo'],
                                ['status' => 'completed', 'label' => 'Completed', 'icon' => 'fa-check-double']
                            ];
                            
                            $current_step_index = 0;
                            foreach ($steps as $index => $step) {
                                if ($step['status'] === $booking['status']) {
                                    $current_step_index = $index;
                                    break;
                                }
                            }
                            
                            foreach ($steps as $index => $step):
                                $step_class = '';
                                if ($index < $current_step_index) {
                                    $step_class = 'completed';
                                } elseif ($index == $current_step_index) {
                                    $step_class = 'current';
                                } else {
                                    $step_class = 'future';
                                }
                            ?>
                            <div class="timeline-step <?php echo $step_class; ?>">
                                <div class="d-flex flex-column align-items-center">
                                    <i class="fas <?php echo $step['icon']; ?> mb-1 
                                        <?php echo $step_class === 'current' ? 'text-primary fs-5' : 
                                               ($step_class === 'completed' ? 'text-success' : 'text-muted'); ?>"></i>
                                    <small class="fw-medium text-center"><?php echo $step['label']; ?></small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Rental Details -->
                        <div class="mb-4">
                            <div class="date-info <?php echo !$has_valid_start_date || !$has_valid_end_date ? 'warning' : ''; ?>">
                                <p class="mb-2">
                                    <i class="fas fa-<?php echo $booking['delivery_type'] == 'pickup' ? 'store' : 'truck'; ?> me-2 text-muted"></i>
                                    <strong>Delivery:</strong> <?php echo ucfirst($booking['delivery_type']); ?>
                                </p>
                                
                                <?php if ($has_valid_end_date): ?>
                                <p class="mb-2">
                                    <i class="fas fa-calendar-alt me-2 text-muted"></i>
                                    <strong>Return Date:</strong> <?php echo formatSafeDate($end_date); ?>
                                </p>
                                <?php endif; ?>
                                
                                <p class="mb-0">
                                    <i class="fas fa-calendar-day me-2 text-muted"></i>
                                    <strong>Rental Period:</strong> <?php echo $rental_period_text; ?>
                                </p>
                                
                                <?php if ($days_remaining !== null && $booking['status'] === 'active'): ?>
                                <p class="mb-0 mt-2">
                                    <i class="fas fa-clock me-2 text-muted"></i>
                                    <strong>Time Left:</strong>
                                    <span class="fw-bold <?php echo $days_remaining <= 0 ? 'text-danger' : 
                                                           ($days_remaining <= 1 ? 'text-warning' : 'text-success'); ?>">
                                        <?php 
                                        if ($days_remaining <= 0) {
                                            echo 'Overdue by ' . abs($days_remaining) . ' day(s)';
                                        } elseif ($days_remaining == 1) {
                                            echo '1 day remaining';
                                        } else {
                                            echo $days_remaining . ' days remaining';
                                        }
                                        ?>
                                    </span>
                                </p>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (!$has_valid_start_date || !$has_valid_end_date): ?>
                            <div class="alert alert-warning mt-2 mb-0 p-2">
                                <small>
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Rental dates need to be confirmed. Please contact support if this persists.
                                </small>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Action Cards -->
                        <div class="action-cards mt-auto">
                            <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'delivery' && !$booking['user_received_at']): ?>
                            <div class="action-card p-3 mb-3 bg-light">
                                <h6 class="text-primary"><i class="fas fa-truck me-2"></i> Delivery Received?</h6>
                                <p class="mb-3">Confirm that you have received your delivery to activate rental period.</p>
                                <button class="btn btn-success w-100" data-bs-toggle="modal" 
                                        data-bs-target="#receiptModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-check-circle me-1"></i> Confirm Receipt
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'pickup' && !$booking['collection_confirmed_at']): ?>
                            <div class="action-card p-3 mb-3 bg-light">
                                <h6 class="text-primary"><i class="fas fa-store me-2"></i> Pickup Completed?</h6>
                                <p class="mb-3">Confirm that you have picked up your items to activate rental period.</p>
                                <button class="btn btn-success w-100" data-bs-toggle="modal" 
                                        data-bs-target="#pickupModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-check-circle me-1"></i> Confirm Pickup
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'active' && $has_valid_end_date): ?>
                            <div class="action-card p-3 mb-3 <?php echo $days_remaining <= 2 ? 'urgent-action' : ''; ?>">
                                <h6 class="<?php echo $days_remaining <= 2 ? 'text-danger' : 'text-primary'; ?>">
                                    <i class="fas fa-undo me-2"></i> Return Items
                                </h6>
                                <p class="mb-3">Schedule your return before <?php echo formatSafeDate($end_date); ?></p>
                                <button class="btn btn-warning w-100" data-bs-toggle="modal" 
                                        data-bs-target="#returnModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-undo me-1"></i> Request Return
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (in_array($booking['status'], ['cancelled', 'completed', 'returned'])): ?>
                            <div class="action-card p-3 mb-3 bg-light">
                                <h6 class="text-secondary">
                                    <i class="fas fa-history me-2"></i> 
                                    <?php echo ucfirst($booking['status']); ?> Booking
                                </h6>
                                <p class="mb-3">This booking is <?php echo $booking['status']; ?>.</p>
                                <a href="view_booking_details.php?id=<?php echo $booking['id']; ?>" 
                                   class="btn btn-outline-secondary w-100">
                                    <i class="fas fa-eye me-1"></i> View Details
                                </a>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Receipt Confirmation Modal -->
                <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'delivery' && !$booking['user_received_at']): ?>
                <div class="modal fade" id="receiptModal<?php echo $booking['id']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title">Confirm Delivery Receipt</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Item Condition Upon Receipt</label>
                                        <select name="receipt_condition" class="form-select" required>
                                            <option value="excellent">Excellent - Perfect condition</option>
                                            <option value="good" selected>Good - Minor issues</option>
                                            <option value="fair">Fair - Noticeable wear</option>
                                            <option value="poor">Poor - Significant issues</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Notes (Optional)</label>
                                        <textarea name="receipt_notes" class="form-control" rows="3" 
                                                  placeholder="Any issues or comments about the delivery..."></textarea>
                                    </div>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> 
                                        Confirming receipt will activate your rental period starting today.
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="confirm_receipt" class="btn btn-success">
                                        <i class="fas fa-check-circle me-1"></i> Confirm Receipt
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Pickup Confirmation Modal -->
                <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'pickup' && !$booking['collection_confirmed_at']): ?>
                <div class="modal fade" id="pickupModal<?php echo $booking['id']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title">Confirm Pickup</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle"></i> 
                                        Please confirm that you have picked up your rental items from Enku Design Shop.
                                    </div>
                                    <p>By confirming pickup, your rental period will start immediately.</p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="confirm_pickup" class="btn btn-success">
                                        <i class="fas fa-check-circle me-1"></i> Confirm Pickup
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Return Request Modal -->
                <?php if ($booking['status'] === 'active' && $has_valid_end_date): ?>
                <div class="modal fade" id="returnModal<?php echo $booking['id']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title">Request Return</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <?php 
                                    $max_return_date = $end_date;
                                    if (!$has_valid_end_date) {
                                        $max_return_date = date('Y-m-d', strtotime('+30 days'));
                                    }
                                    ?>
                                    <div class="mb-3">
                                        <label class="form-label">Return Date</label>
                                        <input type="date" name="return_date" class="form-control" 
                                               min="<?php echo date('Y-m-d'); ?>" 
                                               max="<?php echo $max_return_date; ?>"
                                               value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Return Method</label>
                                        <select name="return_method" class="form-select" required>
                                            <option value="shop">Return to Enku Design Shop</option>
                                            <option value="enku_delivery">Enku Delivery Pickup (ETB 300 fee)</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Notes (Optional)</label>
                                        <textarea name="notes" class="form-control" rows="3" 
                                                  placeholder="Any special instructions for return..."></textarea>
                                    </div>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> 
                                        Your return request will be sent to Enku Design for confirmation.
                                        You will be notified once it's approved.
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="submit_return_request" class="btn btn-warning">
                                        <i class="fas fa-paper-plane me-1"></i> Submit Return Request
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times fa-4x text-muted mb-4 opacity-50"></i>
                <h4 class="fw-bold mb-3">No Bookings Found</h4>
                <p class="text-muted mb-4">
                    <?php if (($_GET['status'] ?? 'all') !== 'all' && ($_GET['status'] ?? 'all') !== 'completed'): ?>
                        You don't have any <?php echo $_GET['status']; ?> bookings.
                    <?php elseif (($_GET['status'] ?? 'all') === 'completed'): ?>
                        You don't have any completed bookings. Completed bookings are automatically archived from the main view.
                    <?php else: ?>
                        You don't have any active bookings. Try selecting "Completed" from filters to view past bookings.
                    <?php endif; ?>
                </p>
                <div class="d-flex gap-2 justify-content-center">
                    <a href="products.php" class="btn btn-primary px-4 py-2">
                        <i class="fas fa-tshirt me-2"></i> Browse Products
                    </a>
                    <?php if (($_GET['status'] ?? 'all') !== 'completed'): ?>
                        <a href="?status=completed" class="btn btn-outline-primary px-4 py-2">
                            <i class="fas fa-archive me-2"></i> View Completed Bookings
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Notifications Section -->
        <div class="notifications-section mt-5" id="notifications">
            <div class="notification-controls">
                <h3 class="section-title mb-0">
                    <i class="fas fa-bell me-2 text-primary"></i>
                    Notifications
                </h3>
                <div class="d-flex gap-2">
                    <?php if ($unread_count > 0): ?>
                        <form method="POST" class="d-inline">
                            <button type="submit" name="mark_all_notifications_read" class="btn btn-outline-success mark-all-read-btn">
                                <i class="fas fa-check-double me-1"></i> Mark All Read
                            </button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete all read notifications?');">
                        <button type="submit" name="delete_all_read_notifications" class="btn btn-outline-danger">
                            <i class="fas fa-trash me-1"></i> Delete Read
                        </button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete ALL notifications?');">
                        <button type="submit" name="delete_all_notifications" class="btn btn-outline-warning">
                            <i class="fas fa-trash-alt me-1"></i> Delete All
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Notification Filters -->
            <div class="notification-filters">
                <span class="notification-filter-badge active" onclick="filterNotifications('all')">All</span>
                <span class="notification-filter-badge" onclick="filterNotifications('unread')">Unread</span>
                <span class="notification-filter-badge" onclick="filterNotifications('read')">Read</span>
            </div>
            
            <?php if (!empty($notifications)): ?>
                <div class="notification-list" id="notificationList">
                    <?php foreach ($notifications as $notification): 
                        $icon_class = 'info';
                        if (strpos($notification['type'] ?? '', 'success') !== false) $icon_class = 'success';
                        elseif (strpos($notification['type'] ?? '', 'warning') !== false) $icon_class = 'warning';
                        elseif (strpos($notification['type'] ?? '', 'danger') !== false) $icon_class = 'danger';
                        elseif (strpos($notification['type'] ?? '', 'primary') !== false) $icon_class = 'primary';
                        
                        $notification_class = '';
                        if ($notification['is_read'] == 0) $notification_class = 'unread';
                    ?>
                    <div class="notification-item <?php echo $notification_class; ?>" 
                         data-status="<?php echo $notification['is_read'] == 0 ? 'unread' : 'read'; ?>">
                        <div class="d-flex">
                            <div class="notification-icon <?php echo $icon_class; ?>">
                                <i class="fas 
                                    <?php echo $icon_class == 'success' ? 'fa-check-circle' : 
                                          ($icon_class == 'warning' ? 'fa-exclamation-triangle' : 
                                          ($icon_class == 'danger' ? 'fa-exclamation-circle' : 
                                          ($icon_class == 'primary' ? 'fa-info-circle' : 'fa-info-circle'))); ?>">
                                </i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="mb-0 fw-bold">
                                        <?php if (!$notification['is_read']): ?>
                                            <span class="notification-dot"></span>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($notification['title']); ?>
                                    </h6>
                                    <small class="notification-time text-muted">
                                        <?php echo formatSafeDate($notification['created_at'], 'M d, Y H:i'); ?>
                                    </small>
                                </div>
                                <p class="mb-2"><?php echo nl2br(htmlspecialchars($notification['message'])); ?></p>
                                <?php if (!empty($notification['booking_number'])): ?>
                                    <span class="badge bg-light text-dark">
                                        <i class="fas fa-hashtag me-1"></i> <?php echo htmlspecialchars($notification['booking_number']); ?>
                                    </span>
                                <?php endif; ?>
                                <div class="notification-actions">
                                    <?php if (!$notification['is_read']): ?>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                            <button type="submit" name="mark_notification_read" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-check me-1"></i> Mark as Read
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to close this notification?');">
                                        <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                        <button type="submit" name="close_notification" class="btn btn-sm btn-outline-secondary">
                                            <i class="fas fa-times me-1"></i> Close
                                        </button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this notification?');">
                                        <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                        <button type="submit" name="delete_notification" class="btn btn-sm btn-outline-danger">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="text-center mt-4">
                    <a href="notifications.php" class="btn btn-outline-primary">
                        <i class="fas fa-list me-1"></i> View All Notifications
                    </a>
                </div>
            <?php else: ?>
                <div class="no-notifications">
                    <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                    <h5 class="fw-bold mb-2">No notifications yet</h5>
                    <p class="mb-0 text-muted">When you have notifications, they'll appear here</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Auto-dismiss alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Return date validation
    document.querySelectorAll('input[name="return_date"]').forEach(input => {
        input.addEventListener('change', function() {
            const maxDate = this.getAttribute('max');
            if (this.value > maxDate) {
                alert('Return date cannot be later than ' + new Date(maxDate).toLocaleDateString());
                this.value = maxDate;
            }
        });
    });
    
    // Notification filtering
    function filterNotifications(filter) {
        const notificationItems = document.querySelectorAll('.notification-item');
        const filterBadges = document.querySelectorAll('.notification-filter-badge');
        
        // Update active filter badge
        filterBadges.forEach(badge => {
            badge.classList.remove('active');
            if (badge.textContent.toLowerCase() === filter) {
                badge.classList.add('active');
            }
        });
        
        // Show/hide notifications based on filter
        notificationItems.forEach(item => {
            const status = item.getAttribute('data-status');
            
            if (filter === 'all') {
                item.style.display = 'block';
            } else if (filter === 'unread' && status === 'unread') {
                item.style.display = 'block';
            } else if (filter === 'read' && status === 'read') {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });
    }
    
    // Initialize tooltips
    document.addEventListener('DOMContentLoaded', function() {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
    </script>
</body>
</html>
<?php
$conn->close();
ob_end_flush();
?>