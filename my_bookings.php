<?php
header("ngrok-skip-browser-warning: true");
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

// Function to validate if a date is valid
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
    // Confirm receipt (for delivery) - SIMPLIFIED LIKE THE WORKING COPY
    if (isset($_POST['confirm_receipt'])) {
        $booking_id = intval($_POST['booking_id']);
        $receipt_condition = $_POST['receipt_condition'] ?? 'good';
        $receipt_notes = $_POST['receipt_notes'] ?? '';
        
        // Get booking details
        $query = "SELECT delivery_type FROM bookings WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $booking_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking = $result->fetch_assoc();
        $stmt->close();
        
        if ($booking && $booking['delivery_type'] === 'delivery') {
            // Auto-activate rental - SIMPLIFIED LIKE WORKING COPY
            try {
                $result = activateRental($conn, $booking_id, 0, 'customer');
                
                // Update delivery status - SIMPLIFIED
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
                error_log("Receipt confirmation error: " . $e->getMessage());
            }
        } else {
            $_SESSION['error_message'] = "Error confirming receipt.";
        }
    }
    
    // Confirm pickup (for pickup) - SIMPLIFIED LIKE THE WORKING COPY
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
                
                // Update pickup status - SIMPLIFIED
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
                error_log("Pickup confirmation error: " . $e->getMessage());
            }
        } else {
            $_SESSION['error_message'] = "Error confirming pickup.";
        }
    }
    
    // Return request - FIXED LIFECYCLE
    if (isset($_POST['submit_return_request'])) {
        $booking_id = intval($_POST['booking_id']);
        $return_date = $_POST['return_date'] ?? date('Y-m-d');
        $return_method = $_POST['return_method'] ?? 'shop';
        $notes = $_POST['notes'] ?? '';
        
        try {
            // Update booking status directly to 'return_requested'
            $update_query = $conn->prepare("UPDATE bookings SET 
                status = 'return_requested',
                return_requested_at = NOW(),
                requested_return_date = ?,
                return_method = ?,
                notes = CONCAT(COALESCE(notes, ''), ?),
                updated_at = NOW()
                WHERE id = ? AND user_id = ?");
            
            $note_text = "\n\n[Return requested on " . date('Y-m-d H:i:s') . "]\n" .
                       "Requested return date: " . $return_date . "\n" .
                       "Return method: " . $return_method . "\n" .
                       "Customer notes: " . $notes;
            
            $update_query->bind_param("sssii", $return_date, $return_method, $note_text, $booking_id, $user_id);
            $update_query->execute();
            
            if ($update_query->affected_rows > 0) {
                // Send notification to admin
                $admin_query = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
                if ($admin = $admin_query->fetch_assoc()) {
                    // Get booking details for notification
                    $booking_query = $conn->prepare("SELECT b.*, u.full_name as customer_name, u.phone as customer_phone 
                                                     FROM bookings b
                                                     LEFT JOIN users u ON b.user_id = u.id
                                                     WHERE b.id = ?");
                    $booking_query->bind_param("i", $booking_id);
                    $booking_query->execute();
                    $booking_result = $booking_query->get_result();
                    $booking_info = $booking_result->fetch_assoc();
                    $booking_query->close();
                    
                    if ($booking_info) {
                        addNotification($conn, $admin['id'], $booking_id, 
                            'Return Request Received',
                            'Customer has requested return for booking #' . $booking_info['booking_number'] . 
                            '\nReturn Date: ' . $return_date . '\nMethod: ' . $return_method . 
                            '\nCustomer: ' . $booking_info['customer_name'] . '\nPhone: ' . $booking_info['customer_phone'],
                            'info', 'return_requested_admin');
                    }
                }
                
                // Send confirmation to customer
                sendBookingNotification($conn, $booking_id, 'return_request_submitted', [
                    '{return_date}' => date('M d, Y', strtotime($return_date)),
                    '{return_method}' => $return_method === 'enku_delivery' ? 'Enku Delivery Pickup' : 'Return to Shop'
                ]);
                
                $_SESSION['success_message'] = "Return request submitted successfully! Our team will contact you to confirm.";
            } else {
                $_SESSION['error_message'] = "Error submitting return request. Please try again.";
            }
            
            $update_query->close();
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error submitting return request: " . $e->getMessage();
            error_log("Return request error: " . $e->getMessage());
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
                    WHEN b.status = 'return_requested' THEN 7
                    WHEN b.status = 'returned' THEN 8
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
            
            // Check if receipt exists (check multiple possible columns)
            $booking['has_receipt'] = false;
            if (!empty($booking['receipt_id']) || !empty($booking['receipt_confirmed_at']) || 
                (!empty($booking['user_received_at']) && $booking['delivery_type'] === 'delivery') ||
                (!empty($booking['collection_confirmed_at']) && $booking['delivery_type'] === 'pickup')) {
                $booking['has_receipt'] = true;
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
            --primary-dark: #3a56cc;
            --primary-light: #6c8aff;
            --success: #28a745;
            --success-dark: #218838;
            --warning: #ffc107;
            --warning-dark: #e0a800;
            --danger: #dc3545;
            --danger-dark: #c82333;
            --info: #17a2b8;
            --dark: #343a40;
            --light: #f8f9fa;
            --gradient-primary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --gradient-success: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            --gradient-warning: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
            --gradient-danger: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Inter', sans-serif;
            color: #333;
        }
        
        .page-header {
            background: var(--gradient-primary);
            color: white;
            padding: 3.5rem 0;
            margin-bottom: 2.5rem;
            position: relative;
            overflow: hidden;
        }
        
        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,224L48,213.3C96,203,192,181,288,181.3C384,181,480,203,576,192C672,181,768,139,864,138.7C960,139,1056,181,1152,181.3C1248,181,1344,139,1392,117.3L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>');
            background-size: cover;
            background-position: center;
        }
        
        .stat-card {
            border-radius: 16px;
            padding: 25px 20px;
            text-align: center;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            background: white;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            border: none;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }
        
        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.15);
        }
        
        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 28px;
            background: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            position: relative;
            z-index: 1;
        }
        
        .booking-grid-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: none;
            height: 100%;
            position: relative;
        }
        
        .booking-grid-card:hover {
            transform: translateY(-8px) scale(1.01);
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        
        .booking-grid-card.urgent {
            border-top: 4px solid var(--danger);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 8px 25px rgba(220, 53, 69, 0.1); }
            50% { box-shadow: 0 8px 25px rgba(220, 53, 69, 0.3); }
            100% { box-shadow: 0 8px 25px rgba(220, 53, 69, 0.1); }
        }
        
        .booking-image-container {
            height: 220px;
            overflow: hidden;
            position: relative;
        }
        
        .booking-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        
        .booking-grid-card:hover .booking-image-container img {
            transform: scale(1.05);
        }
        
        .status-badge {
            font-size: 12px;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            border: 2px solid white;
        }
        
        .status-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .status-pending { background: linear-gradient(135deg, #ffc107 0%, #ffb347 100%); color: white; }
        .status-confirmed { background: linear-gradient(135deg, #17a2b8 0%, #20c997 100%); color: white; }
        .status-ready { background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%); color: white; }
        .status-active { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; }
        .status-ending_soon { background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%); color: white; }
        .status-overdue { background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%); color: white; }
        .status-return_requested { background: linear-gradient(135deg, #e67e22 0%, #fd7e14 100%); color: white; }
        .status-returned { background: linear-gradient(135deg, #ffc107 0%, #ffb347 100%); color: white; }
        .status-completed { background: linear-gradient(135deg, #343a40 0%, #495057 100%); color: white; }
        .status-cancelled { background: linear-gradient(135deg, #6c757d 0%, #adb5bd 100%); color: white; }
        
        .rental-timeline {
            display: flex;
            justify-content: space-between;
            margin: 25px 0;
            position: relative;
            padding: 0 10px;
        }
        
        .rental-timeline::before {
            content: '';
            position: absolute;
            top: 15px;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(to right, #e9ecef, #dee2e6, #e9ecef);
            z-index: 1;
            border-radius: 2px;
        }
        
        .timeline-step {
            position: relative;
            z-index: 2;
            text-align: center;
            flex: 1;
        }
        
        .timeline-step.completed .step-dot {
            background: var(--success);
            border-color: var(--success);
            box-shadow: 0 0 0 5px rgba(40, 167, 69, 0.2);
        }
        
        .timeline-step.current .step-dot {
            background: var(--primary);
            border-color: var(--primary);
            box-shadow: 0 0 0 5px rgba(74, 107, 255, 0.3);
            transform: scale(1.2);
        }
        
        .timeline-step.future .step-dot {
            background: #e9ecef;
            border-color: #ced4da;
        }
        
        .step-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 3px solid white;
            margin: 0 auto 8px;
            position: relative;
            z-index: 2;
            transition: all 0.3s ease;
        }
        
        .action-cards {
            margin-top: auto;
        }
        
        .action-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .action-card:hover {
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        
        .action-card.urgent-action {
            border-left: 4px solid var(--danger);
            background: linear-gradient(to right, rgba(220, 53, 69, 0.05), rgba(220, 53, 69, 0.02));
        }
        
        .filter-badge {
            display: inline-block;
            padding: 10px 20px;
            margin: 0 8px 8px 0;
            border-radius: 25px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
            border: 2px solid #e0e0e0;
            color: #555;
            text-decoration: none;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .filter-badge:hover {
            background: #f8f9fa;
            border-color: var(--primary-light);
            color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(74, 107, 255, 0.1);
            text-decoration: none;
        }
        
        .filter-badge.active {
            background: var(--gradient-primary);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 5px 15px rgba(74, 107, 255, 0.2);
        }
        
        .bookings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }
        
        .empty-state {
            text-align: center;
            padding: 80px 20px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.05);
            border: 2px dashed #e0e0e0;
        }
        
        .notifications-section {
            background: white;
            border-radius: 20px;
            padding: 35px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.05);
            margin-top: 40px;
        }
        
        .notification-item {
            padding: 25px;
            border-bottom: 1px solid #f1f3f4;
            transition: all 0.3s ease;
            border-radius: 12px;
            margin-bottom: 10px;
        }
        
        .notification-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .notification-item.unread {
            background: linear-gradient(to right, rgba(13, 110, 253, 0.05), rgba(13, 110, 253, 0.02));
            border-left: 4px solid #0d6efd;
            box-shadow: 0 3px 10px rgba(13, 110, 253, 0.1);
        }
        
        .notification-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }
        
        .notification-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            flex-shrink: 0;
            font-size: 22px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .notification-icon.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        
        .notification-icon.warning {
            background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
            color: white;
        }
        
        .notification-icon.danger {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
            color: white;
        }
        
        .notification-icon.info {
            background: linear-gradient(135deg, #17a2b8 0%, #20c997 100%);
            color: white;
        }
        
        .notification-icon.primary {
            background: var(--gradient-primary);
            color: white;
        }
        
        .notification-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            background: #dc3545;
            border-radius: 50%;
            margin-right: 8px;
            animation: blink 1.5s infinite;
        }
        
        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.3; }
        }
        
        .notification-actions {
            margin-top: 15px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .notification-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .notification-filters {
            display: flex;
            gap: 12px;
            margin-bottom: 25px;
        }
        
        .notification-filter-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
            border: 2px solid #dee2e6;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .notification-filter-badge.active {
            background: var(--gradient-primary);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 5px 15px rgba(74, 107, 255, 0.2);
        }
        
        .notification-filter-badge:hover {
            background: #f8f9fa;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .booking-archive-notice {
            background: var(--gradient-primary);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 8px 25px rgba(74, 107, 255, 0.2);
            position: relative;
            overflow: hidden;
        }
        
        .booking-archive-notice::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,224L48,213.3C96,203,192,181,288,181.3C384,181,480,203,576,192C672,181,768,139,864,138.7C960,139,1056,181,1152,181.3C1248,181,1344,139,1392,117.3L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>');
            background-size: cover;
            background-position: center;
        }
        
        .no-notifications {
            text-align: center;
            padding: 60px 20px;
            background: #f8f9fa;
            border-radius: 15px;
            border: 2px dashed #dee2e6;
        }
        
        .date-info {
            background: linear-gradient(to right, rgba(248, 249, 250, 0.8), rgba(248, 249, 250, 0.4));
            border-radius: 12px;
            padding: 20px;
            margin: 15px 0;
            border-left: 5px solid var(--primary);
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .date-info.warning {
            border-left-color: var(--warning);
            background: linear-gradient(to right, rgba(255, 243, 205, 0.8), rgba(255, 243, 205, 0.4));
        }
        
        .receipt-button {
            background: var(--gradient-primary);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 5px 15px rgba(74, 107, 255, 0.2);
        }
        
        .receipt-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(74, 107, 255, 0.3);
            color: white;
        }
        
        .receipt-button-success {
            background: var(--gradient-success);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.2);
        }
        
        .receipt-button-success:hover {
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.3);
        }
        
        .floating-action-button {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gradient-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            box-shadow: 0 8px 25px rgba(74, 107, 255, 0.3);
            z-index: 1000;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .floating-action-button:hover {
            transform: scale(1.1) rotate(90deg);
            color: white;
            box-shadow: 0 12px 30px rgba(74, 107, 255, 0.4);
        }
        
        .modal-content {
            border-radius: 20px;
            border: none;
            box-shadow: 0 20px 50px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        
        .modal-header {
            background: var(--gradient-primary);
            color: white;
            border-bottom: none;
            padding: 25px 30px;
        }
        
        .modal-body {
            padding: 30px;
        }
        
        .modal-footer {
            border-top: 1px solid #f1f3f4;
            padding: 20px 30px;
        }
        
        .btn {
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
        }
        
        .btn-primary {
            background: var(--gradient-primary);
            border: none;
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(74, 107, 255, 0.3);
        }
        
        .btn-success {
            background: var(--gradient-success);
            border: none;
        }
        
        .btn-success:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.3);
        }
        
        .btn-warning {
            background: var(--gradient-warning);
            border: none;
        }
        
        .btn-warning:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(255, 193, 7, 0.3);
        }
        
        .btn-danger {
            background: var(--gradient-danger);
            border: none;
        }
        
        .btn-danger:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(220, 53, 69, 0.3);
        }
        
        .alert {
            border-radius: 12px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .alert-success {
            background: linear-gradient(to right, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            border-left: 5px solid var(--success);
        }
        
        .alert-danger {
            background: linear-gradient(to right, rgba(220, 53, 69, 0.1), rgba(220, 53, 69, 0.05));
            border-left: 5px solid var(--danger);
        }
        
        @media (max-width: 768px) {
            .bookings-grid {
                grid-template-columns: 1fr;
            }
            
            .notification-controls {
                flex-direction: column;
                gap: 20px;
                align-items: flex-start;
            }
            
            .page-header {
                padding: 2.5rem 0;
            }
            
            .floating-action-button {
                bottom: 20px;
                right: 20px;
                width: 50px;
                height: 50px;
                font-size: 20px;
            }
        }
        
        .progress-ring {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: conic-gradient(var(--primary) 0% calc(var(--progress) * 1%), #e9ecef 0%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            position: relative;
        }
        
        .progress-ring::before {
            content: '';
            position: absolute;
            width: 50px;
            height: 50px;
            background: white;
            border-radius: 50%;
        }
        
        .progress-ring span {
            position: relative;
            z-index: 1;
            font-weight: bold;
            font-size: 14px;
            color: var(--primary);
        }
        
        .receipt-confirmed-badge {
            position: absolute;
            top: 15px;
            left: 15px;
            background: var(--gradient-success);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 5px;
            z-index: 2;
            box-shadow: 0 3px 10px rgba(40, 167, 69, 0.3);
        }
        
        .lifecycle-progress {
            display: flex;
            align-items: center;
            margin: 20px 0;
            gap: 10px;
        }
        
        .lifecycle-step {
            flex: 1;
            text-align: center;
            padding: 10px 5px;
            border-radius: 10px;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .lifecycle-step.active {
            background: linear-gradient(to right, rgba(74, 107, 255, 0.1), rgba(74, 107, 255, 0.05));
            color: var(--primary);
            font-weight: 600;
        }
        
        .lifecycle-step.completed {
            background: linear-gradient(to right, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            color: var(--success);
        }
        
        .lifecycle-step-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 8px;
            background: white;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            font-size: 16px;
        }
        
        .lifecycle-step.active .lifecycle-step-icon {
            background: var(--primary);
            color: white;
        }
        
        .lifecycle-step.completed .lifecycle-step-icon {
            background: var(--success);
            color: white;
        }
        
        .receipt-available {
            background: linear-gradient(to right, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            border-left: 4px solid var(--success);
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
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
                    <p class="lead mb-0 opacity-90">Track your rentals, manage returns, and view receipts</p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-flex justify-content-end gap-3">
                        <a href="#notifications" class="btn btn-light position-relative shadow-sm">
                            <i class="fas fa-bell me-2"></i> Notifications
                            <?php if ($unread_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    <?php echo $unread_count; ?>
                                    <span class="visually-hidden">unread notifications</span>
                                </span>
                            <?php endif; ?>
                        </a>
                        <a href="renting.php" class="btn btn-outline-light shadow-sm">
                            <i class="fas fa-plus me-2"></i> New Booking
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
                    <div class="flex-grow-1"><?php echo htmlspecialchars($_SESSION['error_message']); ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Archive Notice -->
        <div class="booking-archive-notice">
            <div class="d-flex align-items-center position-relative">
                <i class="fas fa-archive fa-2x me-3"></i>
                <div>
                    <h5 class="mb-1">Completed Bookings Archived</h5>
                    <p class="mb-0">Completed bookings are automatically archived. View them by selecting the "Completed" filter below.</p>
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-5">
            <div class="col-6 col-md-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: white; color: var(--primary);">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3 class="mb-1 display-6 fw-bold"><?php echo $stats['total'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Bookings</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: white; color: var(--success);">
                        <i class="fas fa-play-circle"></i>
                    </div>
                    <h3 class="mb-1 display-6 fw-bold"><?php echo $stats['active'] ?? 0; ?></h3>
                    <p class="text-muted mb-0 fw-medium">Active Rentals</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: white; color: var(--warning);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h3 class="mb-1 display-6 fw-bold"><?php echo ($stats['return_requested'] ?? 0) + ($stats['returned'] ?? 0); ?></h3>
                    <p class="text-muted mb-0 fw-medium">Pending Returns</p>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: white; color: var(--info);">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <h3 class="mb-1 display-6 fw-bold">ETB <?php echo number_format($stats['total_spent'] ?? 0, 0); ?></h3>
                    <p class="text-muted mb-0 fw-medium">Total Spent</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-5 border-0 shadow-sm">
            <div class="card-body p-4">
                <div class="row align-items-center">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <h5 class="mb-3 fw-bold text-dark">Filter by Status:</h5>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="?status=all" class="filter-badge <?php echo ($_GET['status'] ?? 'all') === 'all' ? 'active' : ''; ?>">
                                <i class="fas fa-layer-group me-1"></i> All Active
                            </a>
                            <a href="?status=active" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'active' ? 'active' : ''; ?>">
                                <i class="fas fa-play-circle me-1"></i> Active
                            </a>
                            <a href="?status=ready" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'ready' ? 'active' : ''; ?>">
                                <i class="fas fa-check-circle me-1"></i> Ready
                            </a>
                            <a href="?status=pending" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'pending' ? 'active' : ''; ?>">
                                <i class="fas fa-clock me-1"></i> Pending
                            </a>
                            <a href="?status=return_requested" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'return_requested' ? 'active' : ''; ?>">
                                <i class="fas fa-undo me-1"></i> Return Requested
                            </a>
                            <a href="?status=returned" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'returned' ? 'active' : ''; ?>">
                                <i class="fas fa-check me-1"></i> Returned
                            </a>
                            <a href="?status=completed" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'completed' ? 'active' : ''; ?>">
                                <i class="fas fa-archive me-1"></i> Completed
                            </a>
                            <a href="?status=cancelled" class="filter-badge <?php echo ($_GET['status'] ?? '') === 'cancelled' ? 'active' : ''; ?>">
                                <i class="fas fa-times-circle me-1"></i> Cancelled
                            </a>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h5 class="mb-3 fw-bold text-dark">Search Bookings:</h5>
                        <form method="GET" class="d-flex">
                            <input type="hidden" name="status" value="<?php echo htmlspecialchars($_GET['status'] ?? 'all'); ?>">
                            <div class="input-group shadow-sm">
                                <input type="text" class="form-control border-end-0 py-3" name="search" placeholder="Search by booking number or product..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                                <button class="btn btn-primary px-4" type="submit">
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
                    $has_receipt = $booking['has_receipt'] ?? false;
                    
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
                    
                    // Calculate progress percentage for active rentals
                    $progress_percentage = 0;
                    if ($booking['status'] === 'active' && $has_valid_start_date && $has_valid_end_date) {
                        $start = strtotime($start_date);
                        $end = strtotime($end_date);
                        $today = strtotime(date('Y-m-d'));
                        
                        if ($end > $start) {
                            $total_days = ($end - $start) / (60 * 60 * 24);
                            $days_passed = ($today - $start) / (60 * 60 * 24);
                            $progress_percentage = min(100, max(0, ($days_passed / $total_days) * 100));
                        }
                    }
                    
                    // Determine lifecycle steps based on status
                    $lifecycle_steps = [
                        ['status' => 'pending', 'icon' => 'fa-shopping-cart', 'label' => 'Booked'],
                        ['status' => 'confirmed', 'icon' => 'fa-check-circle', 'label' => 'Confirmed'],
                        ['status' => 'ready', 'icon' => 'fa-box', 'label' => 'Ready'],
                        ['status' => 'active', 'icon' => 'fa-play-circle', 'label' => 'Active'],
                        ['status' => 'return_requested', 'icon' => 'fa-undo', 'label' => 'Return Requested'],
                        ['status' => 'returned', 'icon' => 'fa-check', 'label' => 'Returned'],
                        ['status' => 'completed', 'icon' => 'fa-check-double', 'label' => 'Completed']
                    ];
                    
                    $current_status = $booking['status'];
                    $current_step_index = 0;
                    
                    // Find current step
                    foreach ($lifecycle_steps as $index => $step) {
                        if ($step['status'] === $current_status) {
                            $current_step_index = $index;
                            break;
                        }
                    }
                ?>
                <div class="booking-grid-card <?php echo $is_urgent ? 'urgent' : ''; ?>">
                    <?php if ($has_receipt): ?>
                    <div class="receipt-confirmed-badge">
                        <i class="fas fa-receipt"></i> Receipt Available
                    </div>
                    <?php endif; ?>
                    
                    <!-- Image -->
                    <div class="booking-image-container">
                        <?php if (!empty($booking['product_image'])): ?>
                            <img src="uploads/<?php echo htmlspecialchars($booking['product_image']); ?>" 
                                 alt="Product" class="img-fluid">
                        <?php else: ?>
                            <div class="bg-gradient-primary d-flex align-items-center justify-content-center h-100">
                                <i class="fas fa-tshirt fa-4x text-white opacity-50"></i>
                            </div>
                        <?php endif; ?>
                        <div class="position-absolute top-0 end-0 m-3">
                            <span class="status-badge status-<?php echo $display_status; ?>">
                                <span class="status-indicator"></span>
                                <?php echo ucfirst(str_replace('_', ' ', $display_status)); ?>
                            </span>
                        </div>
                    </div>
                    
                    <!-- Content -->
                    <div class="p-4 d-flex flex-column flex-grow-1">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="mb-2 fw-bold text-dark">#<?php echo htmlspecialchars($booking['booking_number']); ?></h5>
                                <small class="text-muted d-flex align-items-center gap-2">
                                    <i class="fas fa-calendar-plus"></i>
                                    <?php echo formatSafeDate($booking['created_at'], 'M d, Y'); ?>
                                </small>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold fs-5 text-success">ETB <?php echo number_format($booking['total_amount'], 2); ?></div>
                                <small class="text-muted">Deposit: ETB <?php echo number_format($booking['deposit_amount'], 2); ?></small>
                            </div>
                        </div>
                        
                        <h6 class="text-primary mb-3 fw-semibold d-flex align-items-center">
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
                        
                        <!-- Rental Lifecycle Progress -->
                        <div class="lifecycle-progress mb-4">
                            <?php foreach ($lifecycle_steps as $index => $step): 
                                $step_class = '';
                                if ($index < $current_step_index) {
                                    $step_class = 'completed';
                                } elseif ($index == $current_step_index) {
                                    $step_class = 'active';
                                }
                            ?>
                            <div class="lifecycle-step <?php echo $step_class; ?>">
                                <div class="lifecycle-step-icon">
                                    <i class="fas <?php echo $step['icon']; ?>"></i>
                                </div>
                                <small class="fw-medium"><?php echo $step['label']; ?></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Progress Ring for Active Rentals -->
                        <?php if ($booking['status'] === 'active' && $progress_percentage > 0): ?>
                        <div class="d-flex justify-content-center mb-3">
                            <div class="progress-ring" style="--progress: <?php echo $progress_percentage; ?>">
                                <span><?php echo round($progress_percentage); ?>%</span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Rental Details -->
                        <div class="mb-4">
                            <div class="date-info <?php echo !$has_valid_start_date || !$has_valid_end_date ? 'warning' : ''; ?>">
                                <p class="mb-2 d-flex align-items-center">
                                    <i class="fas fa-<?php echo $booking['delivery_type'] == 'pickup' ? 'store' : 'truck'; ?> me-2 text-primary"></i>
                                    <strong>Delivery:</strong> 
                                    <span class="ms-2"><?php echo ucfirst($booking['delivery_type']); ?></span>
                                </p>
                                
                                <?php if ($has_valid_end_date): ?>
                                <p class="mb-2 d-flex align-items-center">
                                    <i class="fas fa-calendar-alt me-2 text-primary"></i>
                                    <strong>Return Date:</strong> 
                                    <span class="ms-2"><?php echo formatSafeDate($end_date); ?></span>
                                </p>
                                <?php endif; ?>
                                
                                <p class="mb-0 d-flex align-items-center">
                                    <i class="fas fa-calendar-day me-2 text-primary"></i>
                                    <strong>Rental Period:</strong> 
                                    <span class="ms-2"><?php echo $rental_period_text; ?></span>
                                </p>
                                
                                <?php if ($days_remaining !== null && $booking['status'] === 'active'): ?>
                                <p class="mb-0 mt-3 d-flex align-items-center">
                                    <i class="fas fa-clock me-2 text-primary"></i>
                                    <strong>Time Left:</strong>
                                    <span class="ms-2 fw-bold <?php echo $days_remaining <= 0 ? 'text-danger' : 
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
                            <div class="alert alert-warning mt-3 mb-0 p-3 d-flex align-items-center">
                                <i class="fas fa-exclamation-triangle me-3"></i>
                                <small class="flex-grow-1">Rental dates need to be confirmed. Please contact support if this persists.</small>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($has_receipt): ?>
                            <div class="receipt-available mt-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <i class="fas fa-receipt text-success me-2"></i>
                                        <strong>Receipt Available</strong>
                                        <p class="mb-0 text-muted small">You can view your receipt for this booking</p>
                                    </div>
                                    <a href="view_receipt.php?id=<?php echo $booking['id']; ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-eye me-1"></i> View Receipt
                                    </a>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Action Cards -->
                        <div class="action-cards mt-auto">
                            <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'delivery' && !$booking['user_received_at']): ?>
                            <div class="action-card p-4 mb-3">
                                <h6 class="text-primary d-flex align-items-center mb-3">
                                    <i class="fas fa-truck me-2"></i> Delivery Received?
                                </h6>
                                <p class="mb-4 text-muted">Confirm that you have received your delivery to activate rental period.</p>
                                <button class="btn btn-success w-100 py-3" data-bs-toggle="modal" 
                                        data-bs-target="#receiptModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-check-circle me-2"></i> Confirm Receipt
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'pickup' && !$booking['collection_confirmed_at']): ?>
                            <div class="action-card p-4 mb-3">
                                <h6 class="text-primary d-flex align-items-center mb-3">
                                    <i class="fas fa-store me-2"></i> Pickup Completed?
                                </h6>
                                <p class="mb-4 text-muted">Confirm that you have picked up your items to activate rental period.</p>
                                <button class="btn btn-success w-100 py-3" data-bs-toggle="modal" 
                                        data-bs-target="#pickupModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-check-circle me-2"></i> Confirm Pickup
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'active' && $has_valid_end_date): ?>
                            <div class="action-card p-4 mb-3 <?php echo $days_remaining <= 2 ? 'urgent-action' : ''; ?>">
                                <h6 class="<?php echo $days_remaining <= 2 ? 'text-danger' : 'text-primary'; ?> d-flex align-items-center mb-3">
                                    <i class="fas fa-undo me-2"></i> Return Items
                                </h6>
                                <p class="mb-4 text-muted">Schedule your return before <?php echo formatSafeDate($end_date); ?></p>
                                <button class="btn btn-warning w-100 py-3" data-bs-toggle="modal" 
                                        data-bs-target="#returnModal<?php echo $booking['id']; ?>">
                                    <i class="fas fa-undo me-2"></i> Request Return
                                </button>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (in_array($booking['status'], ['cancelled', 'completed'])): ?>
                            <div class="action-card p-4 mb-3">
                                <h6 class="text-secondary d-flex align-items-center mb-3">
                                    <i class="fas fa-history me-2"></i> 
                                    <?php echo ucfirst($booking['status']); ?> Booking
                                </h6>
                                <p class="mb-4 text-muted">This booking is <?php echo $booking['status']; ?>.</p>
                                <div class="d-grid gap-2">
                                    <a href="view_booking_details.php?id=<?php echo $booking['id']; ?>" 
                                       class="btn btn-outline-secondary py-3">
                                        <i class="fas fa-eye me-2"></i> View Details
                                    </a>
                                    <?php if ($has_receipt): ?>
                                    <a href="view_receipt.php?id=<?php echo $booking['id']; ?>" 
                                       class="btn btn-outline-primary py-3">
                                        <i class="fas fa-receipt me-2"></i> View Receipt
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'return_requested'): ?>
                            <div class="action-card p-4 mb-3 bg-info bg-opacity-10">
                                <h6 class="text-info d-flex align-items-center mb-3">
                                    <i class="fas fa-hourglass-half me-2"></i> Return Pending
                                </h6>
                                <p class="mb-4 text-muted">Your return request is being processed. We'll contact you soon.</p>
                                <a href="contact.php" class="btn btn-info w-100 py-3">
                                    <i class="fas fa-headset me-2"></i> Contact Support
                                </a>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($booking['status'] === 'returned'): ?>
                            <div class="action-card p-4 mb-3 bg-warning bg-opacity-10">
                                <h6 class="text-warning d-flex align-items-center mb-3">
                                    <i class="fas fa-check-circle me-2"></i> Returned
                                </h6>
                                <p class="mb-4 text-muted">Items have been returned. Awaiting final processing and deposit refund.</p>
                                <div class="d-grid gap-2">
                                    <a href="contact.php" class="btn btn-outline-warning py-3">
                                        <i class="fas fa-headset me-2"></i> Contact Support
                                    </a>
                                    <?php if ($has_receipt): ?>
                                    <a href="view_receipt.php?id=<?php echo $booking['id']; ?>" 
                                       class="btn btn-outline-primary py-3">
                                        <i class="fas fa-receipt me-2"></i> View Receipt
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Receipt Confirmation Modal -->
                <?php if ($booking['status'] === 'ready' && $booking['delivery_type'] === 'delivery' && !$booking['user_received_at']): ?>
                <div class="modal fade" id="receiptModal<?php echo $booking['id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <form method="POST" id="receiptForm<?php echo $booking['id']; ?>">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title d-flex align-items-center">
                                        <i class="fas fa-check-circle me-2"></i> Confirm Delivery Receipt
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row">
                                        <div class="col-md-6 mb-4">
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle me-2"></i>
                                                Confirming receipt will activate your rental period starting today.
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-4">
                                            <div class="alert alert-success">
                                                <i class="fas fa-receipt me-2"></i>
                                                A receipt will be generated for your records.
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Item Condition Upon Receipt</label>
                                        <select name="receipt_condition" class="form-select form-select-lg" required>
                                            <option value="excellent">⭐ Excellent - Perfect condition</option>
                                            <option value="good" selected>👍 Good - Minor issues</option>
                                            <option value="fair">👌 Fair - Noticeable wear</option>
                                            <option value="poor">⚠️ Poor - Significant issues</option>
                                        </select>
                                        <div class="form-text">Please assess the condition of items upon receipt.</div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Notes (Optional)</label>
                                        <textarea name="receipt_notes" class="form-control" rows="4" 
                                                  placeholder="Any issues or comments about the delivery, packaging, or item condition..."></textarea>
                                    </div>
                                    
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        By confirming receipt, you acknowledge that items have been received in the condition specified above.
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary px-4 py-2" data-bs-dismiss="modal">
                                        <i class="fas fa-times me-1"></i> Cancel
                                    </button>
                                    <button type="submit" name="confirm_receipt" class="btn btn-success px-4 py-2">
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
                            <form method="POST" id="pickupForm<?php echo $booking['id']; ?>">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title d-flex align-items-center">
                                        <i class="fas fa-check-circle me-2"></i> Confirm Pickup
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="text-center mb-4">
                                        <i class="fas fa-store fa-4x text-success mb-3"></i>
                                        <h5>Pickup Confirmation</h5>
                                    </div>
                                    
                                    <div class="alert alert-success mb-4">
                                        <i class="fas fa-check-circle me-2"></i>
                                        Please confirm that you have picked up your rental items from Enku Design Shop.
                                    </div>
                                    
                                    <div class="card mb-4">
                                        <div class="card-body">
                                            <h6 class="card-title mb-3">Pickup Details:</h6>
                                            <ul class="list-unstyled mb-0">
                                                <li class="mb-2 d-flex align-items-center">
                                                    <i class="fas fa-map-marker-alt text-primary me-2"></i>
                                                    <span><strong>Location:</strong> Enku Design Shop</span>
                                                </li>
                                                <li class="mb-2 d-flex align-items-center">
                                                    <i class="fas fa-clock text-primary me-2"></i>
                                                    <span><strong>Hours:</strong> 9:00 AM - 6:00 PM</span>
                                                </li>
                                                <li class="d-flex align-items-center">
                                                    <i class="fas fa-id-card text-primary me-2"></i>
                                                    <span><strong>Required:</strong> Valid ID for collection</span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                    
                                    <p class="mb-4">By confirming pickup, your rental period will start immediately and a receipt will be generated.</p>
                                    
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Once confirmed, you'll be able to view your receipt.
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary px-4 py-2" data-bs-dismiss="modal">
                                        <i class="fas fa-times me-1"></i> Cancel
                                    </button>
                                    <button type="submit" name="confirm_pickup" class="btn btn-success px-4 py-2">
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
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <form method="POST" id="returnForm<?php echo $booking['id']; ?>">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title d-flex align-items-center">
                                        <i class="fas fa-undo me-2"></i> Request Return
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row mb-4">
                                        <div class="col-md-6">
                                            <div class="alert alert-info">
                                                <i class="fas fa-calendar-alt me-2"></i>
                                                <strong>Return By:</strong> <?php echo formatSafeDate($end_date); ?>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="alert <?php echo $days_remaining <= 2 ? 'alert-warning' : 'alert-success'; ?>">
                                                <i class="fas fa-clock me-2"></i>
                                                <strong>Days Left:</strong> <?php echo $days_remaining; ?> days
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <?php 
                                    $max_return_date = $end_date;
                                    if (!$has_valid_end_date) {
                                        $max_return_date = date('Y-m-d', strtotime('+30 days'));
                                    }
                                    ?>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-4">
                                            <label class="form-label fw-bold">Return Date</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-calendar-day"></i></span>
                                                <input type="date" name="return_date" class="form-control" 
                                                       id="returnDate<?php echo $booking['id']; ?>"
                                                       min="<?php echo date('Y-m-d'); ?>" 
                                                       max="<?php echo $max_return_date; ?>"
                                                       value="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                            <div class="form-text">Select when you want to return the items</div>
                                        </div>
                                        
                                        <div class="col-md-6 mb-4">
                                            <label class="form-label fw-bold">Return Method</label>
                                            <select name="return_method" class="form-select" id="returnMethod<?php echo $booking['id']; ?>" required>
                                                <option value="shop">🏪 Return to Enku Design Shop (Free)</option>
                                                <option value="enku_delivery">🚚 Enku Delivery Pickup (ETB 300 fee)</option>
                                            </select>
                                            <div id="returnFee<?php echo $booking['id']; ?>" class="form-text mt-2"></div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Item Condition Notes (Optional)</label>
                                        <textarea name="notes" class="form-control" rows="4" 
                                                  placeholder="Describe the current condition of items, any issues, or special instructions for return..."></textarea>
                                    </div>
                                    
                                    <div class="alert alert-warning">
                                        <div class="d-flex">
                                            <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                                            <div>
                                                <h6 class="alert-heading">Important Notes</h6>
                                                <ul class="mb-0">
                                                    <li>Your return request will be sent to Enku Design for confirmation</li>
                                                    <li>You will be notified once it's approved</li>
                                                    <li>Late returns may incur additional fees</li>
                                                    <li>Please ensure items are clean and in good condition</li>
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="return-summary card">
                                        <div class="card-body">
                                            <h6 class="card-title mb-3">Return Summary:</h6>
                                            <div class="row">
                                                <div class="col-6">
                                                    <small class="text-muted">Original Return Date:</small>
                                                    <div class="fw-bold"><?php echo formatSafeDate($end_date); ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Requested Return Date:</small>
                                                    <div class="fw-bold" id="requestedDateDisplay<?php echo $booking['id']; ?>">
                                                        <?php echo date('M d, Y'); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary px-4 py-2" data-bs-dismiss="modal">
                                        <i class="fas fa-times me-1"></i> Cancel
                                    </button>
                                    <button type="submit" name="submit_return_request" class="btn btn-warning px-4 py-2">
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
                <p class="text-muted mb-4 lead">
                    <?php if (($_GET['status'] ?? 'all') !== 'all' && ($_GET['status'] ?? 'all') !== 'completed'): ?>
                        You don't have any <?php echo htmlspecialchars($_GET['status']); ?> bookings.
                    <?php elseif (($_GET['status'] ?? 'all') === 'completed'): ?>
                        You don't have any completed bookings. Completed bookings are automatically archived from the main view.
                    <?php else: ?>
                        You don't have any active bookings. Try selecting "Completed" from filters to view past bookings.
                    <?php endif; ?>
                </p>
                <div class="d-flex gap-3 justify-content-center">
                    <a href="renting.phpp" class="btn btn-primary px-4 py-3">
                        <i class="fas fa-tshirt me-2"></i> Browse Products
                    </a>
                    <?php if (($_GET['status'] ?? 'all') !== 'completed'): ?>
                        <a href="?status=completed" class="btn btn-outline-primary px-4 py-3">
                            <i class="fas fa-archive me-2"></i> View Completed Bookings
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Notifications Section -->
        <div class="notifications-section mt-5" id="notifications">
            <div class="notification-controls">
                <h3 class="section-title mb-0 d-flex align-items-center">
                    <i class="fas fa-bell me-2 text-primary"></i>
                    Notifications
                    <?php if ($unread_count > 0): ?>
                        <span class="badge bg-danger ms-2"><?php echo $unread_count; ?> new</span>
                    <?php endif; ?>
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
                <span class="notification-filter-badge" onclick="filterNotifications('urgent')">Urgent</span>
            </div>
            
            <?php if (!empty($notifications)): ?>
                <div class="notification-list" id="notificationList">
                    <?php foreach ($notifications as $notification): 
                        $icon_class = 'info';
                        $is_urgent = false;
                        
                        if (strpos($notification['type'] ?? '', 'success') !== false) $icon_class = 'success';
                        elseif (strpos($notification['type'] ?? '', 'warning') !== false) $icon_class = 'warning';
                        elseif (strpos($notification['type'] ?? '', 'danger') !== false) {
                            $icon_class = 'danger';
                            $is_urgent = true;
                        }
                        elseif (strpos($notification['type'] ?? '', 'primary') !== false) $icon_class = 'primary';
                        
                        $notification_class = '';
                        if ($notification['is_read'] == 0) $notification_class = 'unread';
                        if ($is_urgent) $notification_class .= ' urgent-notification';
                    ?>
                    <div class="notification-item <?php echo $notification_class; ?>" 
                         data-status="<?php echo $notification['is_read'] == 0 ? 'unread' : 'read'; ?>"
                         data-urgent="<?php echo $is_urgent ? 'true' : 'false'; ?>">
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
                                        <?php if ($is_urgent): ?>
                                            <i class="fas fa-bolt text-danger me-1"></i>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($notification['title']); ?>
                                    </h6>
                                    <small class="notification-time text-muted">
                                        <?php echo formatSafeDate($notification['created_at'], 'M d, Y H:i'); ?>
                                    </small>
                                </div>
                                <p class="mb-3"><?php echo nl2br(htmlspecialchars($notification['message'])); ?></p>
                                <?php if (!empty($notification['booking_number'])): ?>
                                    <span class="badge bg-light text-dark me-2">
                                        <i class="fas fa-hashtag me-1"></i> <?php echo htmlspecialchars($notification['booking_number']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($is_urgent): ?>
                                    <span class="badge bg-danger">
                                        <i class="fas fa-bolt me-1"></i> Urgent
                                    </span>
                                <?php endif; ?>
                                <div class="notification-actions mt-3">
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
                <div class="text-center mt-5">
                    <a href="notifications.php" class="btn btn-outline-primary px-4 py-2">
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
    
    <!-- Floating Action Button -->
    <a href="renting.php" class="floating-action-button" title="New Booking">
        <i class="fas fa-plus"></i>
    </a>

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
    
    // Return date validation and fee calculation
    document.querySelectorAll('input[name="return_date"]').forEach(input => {
        input.addEventListener('change', function() {
            const bookingId = this.id.replace('returnDate', '');
            const maxDate = this.getAttribute('max');
            
            if (this.value > maxDate) {
                alert('Return date cannot be later than ' + new Date(maxDate).toLocaleDateString());
                this.value = maxDate;
            }
            
            // Update requested date display
            const display = document.getElementById('requestedDateDisplay' + bookingId);
            if (display && this.value) {
                display.textContent = new Date(this.value).toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric'
                });
            }
        });
    });
    
    // Return method fee calculation
    document.querySelectorAll('select[name="return_method"]').forEach(select => {
        select.addEventListener('change', function() {
            const bookingId = this.id.replace('returnMethod', '');
            const feeDisplay = document.getElementById('returnFee' + bookingId);
            
            if (this.value === 'enku_delivery') {
                feeDisplay.innerHTML = '<span class="text-danger fw-bold">Additional fee: ETB 300</span>';
            } else {
                feeDisplay.innerHTML = '<span class="text-success fw-bold">No additional fee</span>';
            }
        });
        
        // Trigger initial calculation
        select.dispatchEvent(new Event('change'));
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
            const isUrgent = item.getAttribute('data-urgent') === 'true';
            
            item.style.display = 'none';
            
            if (filter === 'all') {
                item.style.display = 'block';
            } else if (filter === 'unread' && status === 'unread') {
                item.style.display = 'block';
            } else if (filter === 'read' && status === 'read') {
                item.style.display = 'block';
            } else if (filter === 'urgent' && isUrgent) {
                item.style.display = 'block';
            }
        });
    }
    
    // Initialize tooltips
    document.addEventListener('DOMContentLoaded', function() {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
        
        // Animate progress rings
        document.querySelectorAll('.progress-ring').forEach(ring => {
            const progress = ring.style.getPropertyValue('--progress');
            ring.style.setProperty('--progress', '0');
            
            setTimeout(() => {
                ring.style.setProperty('--progress', progress);
            }, 300);
        });
    });
    
    // Smooth scroll to notifications
    document.querySelectorAll('a[href="#notifications"]').forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const notifications = document.getElementById('notifications');
            if (notifications) {
                notifications.scrollIntoView({ behavior: 'smooth' });
                
                // Highlight notifications section
                notifications.style.animation = 'none';
                setTimeout(() => {
                    notifications.style.animation = 'highlight 2s ease';
                }, 10);
            }
        });
    });
    
    // Add CSS for highlight animation
    const style = document.createElement('style');
    style.textContent = `
        @keyframes highlight {
            0% { background-color: white; }
            50% { background-color: rgba(13, 110, 253, 0.05); }
            100% { background-color: white; }
        }
        
        .urgent-notification {
            border-left: 4px solid #dc3545;
            background: linear-gradient(to right, rgba(220, 53, 69, 0.05), rgba(220, 53, 69, 0.02));
        }
        
        .receipt-confirmed-badge {
            animation: slideIn 0.5s ease;
        }
        
        @keyframes slideIn {
            from { transform: translateX(-20px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
    `;
    document.head.appendChild(style);
    
    // Booking status animation
    document.querySelectorAll('.booking-grid-card').forEach(card => {
        card.addEventListener('mouseenter', function() {
            const statusBadge = this.querySelector('.status-badge');
            if (statusBadge) {
                statusBadge.style.transform = 'scale(1.1)';
            }
        });
        
        card.addEventListener('mouseleave', function() {
            const statusBadge = this.querySelector('.status-badge');
            if (statusBadge) {
                statusBadge.style.transform = 'scale(1)';
            }
        });
    });
    </script>
</body>
</html>
<?php
$conn->close();
ob_end_flush();
?>