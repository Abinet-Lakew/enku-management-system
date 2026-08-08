<?php
header("ngrok-skip-browser-warning: true");
session_start();
ob_start(); // Start output buffering to fix header issues
require_once 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'view_booking_details.php?id=' . ($_GET['id'] ?? '');
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Customer';
$user_role = $_SESSION['user_role'] ?? 'user';
$page_title = "Booking Details - Enku Design";

// Initialize variables
$success_message = '';
$error_message = '';
$is_admin = ($user_role === 'admin');

// Get booking ID
$booking_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($booking_id == 0) {
    header("Location: my_bookings.php");
    exit;
}

// Verify user has access to this booking
if (!$is_admin) {
    $access_check = $conn->prepare("SELECT id FROM bookings WHERE id = ? AND user_id = ?");
    $access_check->bind_param("ii", $booking_id, $user_id);
    $access_check->execute();
    $access_result = $access_check->get_result();
    if ($access_result->num_rows == 0) {
        $_SESSION['error_message'] = "You don't have permission to view this booking.";
        header("Location: my_bookings.php");
        exit;
    }
    $access_check->close();
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handlePostRequests($conn, $booking_id, $user_id, $user_name, $user_role);
}

// Get booking details
$booking = getBookingDetailsExtended($conn, $booking_id, $user_id, $is_admin);
if (!$booking) {
    $_SESSION['error_message'] = "Booking not found.";
    header("Location: my_bookings.php");
    exit;
}

// Get booking items with product details
$booking_items = getBookingItemsWithProducts($conn, $booking_id);
$booking_notes = getBookingNotes($conn, $booking_id);
$booking_notifications = getBookingNotifications($conn, $booking_id, $user_id);
$booking_extensions = getBookingExtensions($conn, $booking_id);
$booking_fee_logs = getBookingFeeLogs($conn, $booking_id);



/**
 * Handle all POST requests for booking details
 */
function handlePostRequests($conn, $booking_id, $user_id, $user_name, $user_role) {
    global $success_message, $error_message;
    
    require_once 'admin/notification_functions.php';
    
    if (isset($_POST['cancel_booking'])) {
        handleBookingCancellation($conn, $booking_id, $user_id, $_POST);
    }
    
    elseif (isset($_POST['request_modification'])) {
        handleModificationRequest($conn, $booking_id, $user_id, $user_name, $_POST);
    }
    
    elseif (isset($_POST['contact_support'])) {
        handleSupportContact($conn, $booking_id, $user_id, $_POST);
    }
    
    elseif (isset($_POST['add_booking_note'])) {
        handleAddBookingNote($conn, $booking_id, $user_id, $user_name, $user_role, $_POST);
    }
    
    elseif (isset($_POST['mark_notification_read'])) {
        $notification_id = intval($_POST['notification_id']);
        markNotificationsAsRead($conn, $user_id, [$notification_id]);
        $_SESSION['success_message'] = "Notification marked as read.";
        header("Location: view_booking_details.php?id=" . $booking_id);
        exit;
    }
    
    elseif (isset($_POST['mark_all_notifications_read'])) {
        markNotificationsAsRead($conn, $user_id, null, $booking_id);
        $_SESSION['success_message'] = "All notifications marked as read.";
        header("Location: view_booking_details.php?id=" . $booking_id);
        exit;
    }
    
    // Redirect after processing
    if ($success_message || $error_message) {
        $_SESSION['success_message'] = $success_message;
        $_SESSION['error_message'] = $error_message;
        header("Location: view_booking_details.php?id=" . $booking_id);
        exit;
    }
}

/**
 * Handle booking cancellation
 */
function handleBookingCancellation($conn, $booking_id, $user_id, $post_data) {
    global $success_message, $error_message, $is_admin;
    
    require_once 'admin/notification_functions.php';
    
    $reason = isset($post_data['cancel_reason']) ? $conn->real_escape_string($post_data['cancel_reason']) : '';
    
    // Check if booking can be cancelled
    $booking = getBookingForCancellation($conn, $booking_id, $user_id, $is_admin);
    if (!$booking) {
        $error_message = "Booking cannot be cancelled. Only pending or confirmed bookings can be cancelled.";
        return;
    }
    
    $conn->begin_transaction();
    try {
        // Update booking status
        $update_query = $conn->prepare("UPDATE bookings SET status = 'cancelled', notes = CONCAT(COALESCE(notes, ''), ?) WHERE id = ?");
        $note_text = "\n\n[Cancelled by user on " . date('Y-m-d H:i:s') . "]\nReason: " . $reason;
        $update_query->bind_param("si", $note_text, $booking_id);
        $update_query->execute();
        $update_query->close();
        
        // Free up assigned items
        freeAssignedItems($conn, $booking_id);
        
        // Send notifications
        $admin = getAdminUser($conn);
        if ($admin) {
            addNotification($conn, $admin['id'], $booking_id, 
                'Booking Cancelled', 
                'Customer has cancelled booking #' . $booking['booking_number'] . '. Reason: ' . $reason,
                'warning', 'booking_cancelled');
        }
        
        addNotification($conn, $user_id, $booking_id, 
            'Booking Cancelled', 
            'Your booking #' . $booking['booking_number'] . ' has been cancelled successfully.',
            'info', 'booking_cancelled');
        
        $conn->commit();
        $success_message = "Booking cancelled successfully!";
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error cancelling booking: " . $e->getMessage();
    }
}

/**
 * Handle modification request
 */
function handleModificationRequest($conn, $booking_id, $user_id, $user_name, $post_data) {
    global $success_message, $error_message;
    
    require_once 'admin/notification_functions.php';
    
    $request_text = isset($post_data['modification_request']) ? $conn->real_escape_string($post_data['modification_request']) : '';
    
    if (empty($request_text)) {
        $error_message = "Please provide details for your modification request.";
        return;
    }
    
    // Check if booking can be modified
    if (!in_array(getBookingStatus($conn, $booking_id), ['pending', 'confirmed'])) {
        $error_message = "Modification requests can only be made for pending or confirmed bookings.";
        return;
    }
    
    // Add note to booking
    $note_query = $conn->prepare("
        INSERT INTO booking_notes (booking_id, note, admin_name) 
        VALUES (?, ?, ?)
    ");
    $note_text = "Modification Request from Customer:\n" . $request_text;
    $note_query->bind_param("iss", $booking_id, $note_text, $user_name);
    
    if ($note_query->execute()) {
        $booking = getBookingDetails($conn, $booking_id);
        $admin = getAdminUser($conn);
        
        if ($admin) {
            addNotification($conn, $admin['id'], $booking_id, 
                'Modification Request', 
                'Customer has requested modification for booking #' . $booking['booking_number'] . ".\n\nRequest: " . $request_text,
                'info', 'modification_requested');
        }
        
        addNotification($conn, $user_id, $booking_id, 
            'Modification Request Submitted', 
            'Your modification request for booking #' . $booking['booking_number'] . ' has been submitted. We\'ll contact you soon.',
            'info', 'modification_requested');
        
        $success_message = "Modification request submitted successfully!";
    } else {
        $error_message = "Error submitting modification request.";
    }
    $note_query->close();
}

/**
 * Handle support contact
 */
function handleSupportContact($conn, $booking_id, $user_id, $post_data) {
    global $success_message, $error_message;
    
    $subject = isset($post_data['subject']) ? $conn->real_escape_string($post_data['subject']) : '';
    $message = isset($post_data['message']) ? $conn->real_escape_string($post_data['message']) : '';
    
    if (empty($subject) || empty($message)) {
        $error_message = "Please fill in both subject and message fields.";
        return;
    }
    
    // Get user info
    $user_query = $conn->prepare("SELECT full_name, email, phone FROM users WHERE id = ?");
    $user_query->bind_param("i", $user_id);
    $user_query->execute();
    $user_result = $user_query->get_result();
    $user_info = $user_result->fetch_assoc();
    $user_query->close();
    
    // Insert into contact_messages
    $contact_query = $conn->prepare("
        INSERT INTO contact_messages (name, email, phone, subject, message, status) 
        VALUES (?, ?, ?, ?, ?, 'unread')
    ");
    $contact_query->bind_param("sssss", 
        $user_info['full_name'],
        $user_info['email'],
        $user_info['phone'] ?? '',
        $subject,
        $message
    );
    
    if ($contact_query->execute()) {
        $booking = getBookingDetails($conn, $booking_id);
        
        addNotification($conn, $user_id, $booking_id, 
            'Support Message Sent', 
            'Your support message regarding booking #' . $booking['booking_number'] . ' has been sent. We\'ll respond within 24 hours.',
            'info', 'support_contacted');
        
        $success_message = "Support message sent successfully! We'll get back to you soon.";
    } else {
        $error_message = "Error sending support message.";
    }
    $contact_query->close();
}

/**
 * Handle add booking note
 */
function handleAddBookingNote($conn, $booking_id, $user_id, $user_name, $user_role, $post_data) {
    global $success_message, $error_message;
    
    $note_text = isset($post_data['note_text']) ? $conn->real_escape_string($post_data['note_text']) : '';
    
    if (empty($note_text)) {
        $error_message = "Please enter a note.";
        return;
    }
    
    $note_query = $conn->prepare("
        INSERT INTO booking_notes (booking_id, note, admin_name) 
        VALUES (?, ?, ?)
    ");
    $note_query->bind_param("iss", $booking_id, $note_text, $user_name);
    
    if ($note_query->execute()) {
        $success_message = "Note added successfully!";
    } else {
        $error_message = "Error adding note.";
    }
    $note_query->close();
}

/**
 * Helper functions
 */
function getBookingDetailsExtended($conn, $booking_id, $user_id, $is_admin) {
    $where_condition = "b.id = ?";
    $params = [$booking_id];
    $types = "i";
    
    if (!$is_admin) {
        $where_condition .= " AND b.user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
    
    $query = "
        SELECT 
            b.*,
            u.email as user_email,
            u.phone as user_phone,
            u.full_name as user_full_name,
            DATE_FORMAT(b.created_at, '%b %d, %Y %h:%i %p') as created_formatted,
            DATE_FORMAT(b.estimated_delivery_date, '%b %d, %Y') as delivery_date_formatted,
            DATE_FORMAT(b.estimated_return_date, '%b %d, %Y') as return_date_formatted,
            DATE_FORMAT(b.actual_delivery_date, '%b %d, %Y') as actual_delivery_formatted,
            DATE_FORMAT(b.actual_return_date, '%b %d, %Y') as actual_return_formatted,
            DATEDIFF(b.estimated_return_date, CURDATE()) as days_remaining,
            CASE 
                WHEN b.status = 'active' AND DATEDIFF(b.estimated_return_date, CURDATE()) <= 1 THEN 'ending_soon'
                WHEN b.status = 'active' AND DATEDIFF(b.estimated_return_date, CURDATE()) <= 0 THEN 'overdue'
                ELSE b.status
            END as display_status,
            (SELECT SUM(fee_amount) FROM late_fee_logs WHERE booking_id = b.id) as total_late_fees_logged
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.id
        WHERE $where_condition
        LIMIT 1
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    return $booking;
}

function getBookingItemsWithProducts($conn, $booking_id) {
    $query = "
        SELECT 
            bi.*,
            p.name as product_name,
            p.designer,
            p.color,
            p.material,
            p.work_type,
            pi.filename as product_image,
            GROUP_CONCAT(DISTINCT pia.item_code ORDER BY pia.item_code SEPARATOR ', ') as assigned_items,
            GROUP_CONCAT(DISTINCT pia.id) as assigned_item_ids
        FROM booking_items bi
        LEFT JOIN products p ON bi.product_id = p.id
        LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_main = 1
        LEFT JOIN booking_item_assignments bia ON bi.id = bia.booking_item_id
        LEFT JOIN product_items pia ON bia.product_item_id = pia.id
        WHERE bi.booking_id = ?
        GROUP BY bi.id
        ORDER BY bi.id
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $items = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $items;
}

function getBookingNotes($conn, $booking_id) {
    $query = "
        SELECT 
            bn.*,
            DATE_FORMAT(bn.created_at, '%b %d, %Y %h:%i %p') as note_time
        FROM booking_notes bn
        WHERE bn.booking_id = ?
        ORDER BY bn.created_at DESC
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $notes = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $notes;
}

function getBookingNotifications($conn, $booking_id, $user_id) {
    $query = "
        SELECT 
            n.*,
            DATE_FORMAT(n.created_at, '%b %d, %Y %h:%i %p') as notification_time
        FROM notifications n
        WHERE n.booking_id = ? AND n.user_id = ?
        ORDER BY n.created_at DESC
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $notifications = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $notifications;
}

function getBookingExtensions($conn, $booking_id) {
    $query = "
        SELECT 
            re.*,
            DATE_FORMAT(re.created_at, '%b %d, %Y %h:%i %p') as created_formatted,
            DATE_FORMAT(re.approved_at, '%b %d, %Y %h:%i %p') as approved_formatted
        FROM return_extensions re
        WHERE re.booking_id = ?
        ORDER BY re.created_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $extensions = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $extensions;
}

function getBookingFeeLogs($conn, $booking_id) {
    $query = "
        SELECT 
            lfl.*,
            DATE_FORMAT(lfl.created_at, '%b %d, %Y %h:%i %p') as created_formatted
        FROM late_fee_logs lfl
        WHERE lfl.booking_id = ?
        ORDER BY lfl.created_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $logs = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $logs;
}

function getBookingForCancellation($conn, $booking_id, $user_id, $is_admin) {
    $where_condition = "id = ?";
    $params = [$booking_id];
    $types = "i";
    
    if (!$is_admin) {
        $where_condition .= " AND user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
    
    $query = "SELECT status, booking_number, delivery_type FROM bookings WHERE $where_condition AND status IN ('pending', 'confirmed')";
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    return $booking;
}

function getBookingStatus($conn, $booking_id) {
    $query = "SELECT status FROM bookings WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    return $booking['status'] ?? null;
}

function getBookingDetails($conn, $booking_id) {
    $query = "SELECT booking_number FROM bookings WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    return $booking;
}

function getAdminUser($conn) {
    $query = "SELECT id FROM users WHERE role = 'admin' LIMIT 1";
    $result = $conn->query($query);
    return $result->fetch_assoc();
}

function freeAssignedItems($conn, $booking_id) {
    $query = "SELECT product_item_id FROM booking_item_assignments WHERE booking_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($item = $result->fetch_assoc()) {
        $update_item = $conn->prepare("UPDATE product_items SET status = 'available', current_booking_id = NULL WHERE id = ?");
        $update_item->bind_param("i", $item['product_item_id']);
        $update_item->execute();
        $update_item->close();
    }
    $stmt->close();
}

function getUnreadNotificationCount($conn, $booking_id, $user_id) {
    $query = "SELECT COUNT(*) as count FROM notifications WHERE booking_id = ? AND user_id = ? AND is_read = 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $count = $result->fetch_assoc()['count'];
    $stmt->close();
    
    return $count;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title . ' #' . $booking['booking_number']; ?></title>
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
            --light: #f8f9fa;
            --dark: #343a40;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        .page-header {
            background: linear-gradient(135deg, rgba(74, 107, 255, 0.05) 0%, rgba(255, 255, 255, 1) 100%);
            padding: 40px 0 30px;
            margin-bottom: 30px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .main-content-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
            border: 1px solid #e9ecef;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #2c3e50;
            padding: 20px 25px;
            border-radius: 12px 12px 0 0 !important;
        }
        
        .info-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        
        .status-badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-pending { background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%); color: #856404; border: 1px solid #ffeaa7; }
        .status-confirmed { background: linear-gradient(135deg, #d1ecf1 0%, #a8e6cf 100%); color: #0c5460; border: 1px solid #a8e6cf; }
        .status-ready { background: linear-gradient(135deg, #cce5ff 0%, #a5d8ff 100%); color: #004085; border: 1px solid #a5d8ff; }
        .status-active { background: linear-gradient(135deg, #d4edda 0%, #b5ead7 100%); color: #155724; border: 1px solid #b5ead7; }
        .status-ending_soon { background: linear-gradient(135deg, #fff3cd 0%, #ffd93d 100%); color: #856404; border: 1px solid #ffd93d; }
        .status-overdue { background: linear-gradient(135deg, #f8d7da 0%, #ff9aa2 100%); color: #721c24; border: 1px solid #ff9aa2; }
        .status-returned { background: linear-gradient(135deg, #ffe5cc 0%, #ffcc8a 100%); color: #663c00; border: 1px solid #ffcc8a; }
        .status-completed { background: linear-gradient(135deg, #e2e3e5 0%, #d1d1d1 100%); color: #383d41; border: 1px solid #d1d1d1; }
        .status-cancelled { background: linear-gradient(135deg, #f8d7da 0%, #ff9aa2 100%); color: #721c24; border: 1px solid #ff9aa2; }
        
        .payment-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .payment-pending { background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%); color: #856404; }
        .payment-paid { background: linear-gradient(135deg, #d4edda 0%, #b5ead7 100%); color: #155724; }
        .payment-failed { background: linear-gradient(135deg, #f8d7da 0%, #ff9aa2 100%); color: #721c24; }
        
        .notification-item {
            padding: 16px;
            border-bottom: 1px solid #e9ecef;
            transition: all 0.2s;
            border-left: 4px solid transparent;
            border-radius: 8px;
            margin-bottom: 8px;
            background: white;
        }
        
        .notification-item:hover {
            background: #f8f9fa;
            transform: translateX(5px);
        }
        
        .notification-item.unread {
            background: linear-gradient(135deg, #f0f7ff 0%, #e8f4ff 100%);
            border-left-color: var(--primary);
        }
        
        .note-item {
            padding: 16px;
            border-left: 4px solid #17a2b8;
            background: white;
            border-radius: 8px;
            margin-bottom: 10px;
            border: 1px solid #e9ecef;
        }
        
        .timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #dee2e6;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -23px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--primary);
        }
        
        .overdue-badge {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 10px 20px;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, #3a56d4 100%);
            border: 1px solid #3a56d4;
            color: white;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, #3a56d4 0%, var(--primary) 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(74, 107, 255, 0.3);
        }
        
        .btn-outline-primary {
            border: 2px solid var(--primary);
            color: var(--primary);
            background: transparent;
        }
        
        .btn-outline-primary:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-outline-danger {
            border: 2px solid var(--danger);
            color: var(--danger);
            background: transparent;
        }
        
        .btn-outline-danger:hover {
            background: var(--danger);
            color: white;
        }
        
        .btn-outline-warning {
            border: 2px solid var(--warning);
            color: var(--warning);
            background: transparent;
        }
        
        .btn-outline-warning:hover {
            background: var(--warning);
            color: #212529;
        }
        
        .btn-outline-info {
            border: 2px solid var(--info);
            color: var(--info);
            background: transparent;
        }
        
        .btn-outline-info:hover {
            background: var(--info);
            color: white;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            padding: 16px 20px;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        .alert-info {
            background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
            color: #0c5460;
            border-left: 4px solid #17a2b8;
        }
        
        .alert-warning {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        
        .table th {
            font-weight: 600;
            color: var(--primary);
            border-bottom: 2px solid var(--primary);
        }
        
        .form-control, .form-select, .form-textarea {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 10px 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus, .form-textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(74, 107, 255, 0.1);
        }
        
        @media (max-width: 768px) {
            .page-header {
                padding: 30px 0 20px;
            }
            
            .card-body {
                padding: 20px;
            }
            
            .info-card {
                padding: 20px;
            }
        }
        
        .loading-spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(74, 107, 255, 0.3);
            border-radius: 50%;
            border-top-color: var(--primary);
            animation: spin 1s ease-in-out infinite;
            margin-right: 8px;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .text-primary { color: var(--primary) !important; }
        .text-success { color: var(--success) !important; }
        .text-warning { color: var(--warning) !important; }
        .text-danger { color: var(--danger) !important; }
        .text-info { color: var(--info) !important; }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

    <!-- Page Header -->
    <div class="page-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="display-5 fw-bold mb-2 text-primary">Booking Details</h1>
                    <p class="lead text-muted mb-0">Booking #<?php echo htmlspecialchars($booking['booking_number']); ?></p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-flex justify-content-end gap-2">
                        <a href="my_bookings.php" class="btn btn-outline-primary">
                            <i class="fas fa-arrow-left me-1"></i> Back to Bookings
                        </a>
                        <?php if ($is_admin): ?>
                        <a href="admin/bookings.php?view=<?php echo $booking_id; ?>" class="btn btn-primary">
                            <i class="fas fa-cog me-1"></i> Admin Panel
                        </a>
                        <?php endif; ?>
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

        <!-- Main Booking Card -->
        <div class="main-content-card">
            <!-- Booking Header -->
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <h4 class="mb-1">Booking #<?php echo htmlspecialchars($booking['booking_number']); ?></h4>
                        <p class="mb-0 text-muted">
                            <i class="fas fa-calendar-alt me-2"></i>
                            Created: <?php echo $booking['created_formatted']; ?>
                        </p>
                    </div>
                    <div class="mt-3 mt-md-0">
                        <span class="status-badge status-<?php echo $booking['display_status']; ?> me-2">
                            <?php echo ucfirst(str_replace('_', ' ', $booking['display_status'])); ?>
                        </span>
                        <?php if ($unread_count = getUnreadNotificationCount($conn, $booking_id, $user_id)): ?>
                        <span class="badge bg-danger" title="<?php echo $unread_count; ?> unread notifications">
                            <i class="fas fa-bell me-1"></i> <?php echo $unread_count; ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Booking Content -->
            <div class="card-body">
                <div class="row">
                    <!-- Left Column: Booking Details -->
                    <div class="col-lg-8">
                        <!-- Status Overview -->
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-info-circle me-2"></i>Booking Overview
                            </h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <h6 class="text-muted mb-2">Booking Status</h6>
                                    <span class="status-badge status-<?php echo $booking['display_status']; ?> d-inline-block">
                                        <?php echo ucfirst(str_replace('_', ' ', $booking['display_status'])); ?>
                                    </span>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <h6 class="text-muted mb-2">Payment Status</h6>
                                    <span class="payment-badge payment-<?php echo $booking['payment_status']; ?> d-inline-block">
                                        <?php echo ucfirst($booking['payment_status']); ?>
                                    </span>
                                    <?php if ($booking['chapa_reference']): ?>
                                    <small class="d-block mt-1 text-muted">
                                        Ref: <?php echo substr($booking['chapa_reference'], 0, 10); ?>...
                                    </small>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <h6 class="text-muted mb-2">Delivery Status</h6>
                                    <span class="payment-badge payment-<?php echo $booking['delivery_status']; ?> d-inline-block">
                                        <?php echo ucfirst(str_replace('_', ' ', $booking['delivery_status'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="row mt-3">
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Total Amount</h6>
                                    <h3 class="text-primary">ETB <?php echo number_format($booking['total_amount'], 2); ?></h3>
                                    <?php if ($booking['late_fee_total'] > 0): ?>
                                    <small class="text-danger">
                                        <i class="fas fa-clock me-1"></i>
                                        Late Fee: ETB <?php echo number_format($booking['late_fee_total'], 2); ?>
                                    </small>
                                    <?php endif; ?>
                                    <?php if ($booking['deposit_amount'] > 0): ?>
                                    <div>
                                        <small class="text-info">
                                            <i class="fas fa-shield-alt me-1"></i>
                                            Deposit: ETB <?php echo number_format($booking['deposit_amount'], 2); ?>
                                        </small>
                                        <?php if ($booking['deposit_refunded'] > 0): ?>
                                        <br><small class="text-success">
                                            <i class="fas fa-check-circle me-1"></i>
                                            Refunded: ETB <?php echo number_format($booking['deposit_refunded'], 2); ?>
                                        </small>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($booking['estimated_delivery_date']): ?>
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Delivery Date</h6>
                                    <h5><?php echo $booking['delivery_date_formatted']; ?></h5>
                                    <?php if ($booking['actual_delivery_date']): ?>
                                    <small class="text-success">
                                        <i class="fas fa-check-circle me-1"></i>
                                        Delivered: <?php echo $booking['actual_delivery_formatted']; ?>
                                    </small>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($booking['estimated_return_date']): ?>
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Return Date</h6>
                                    <h5><?php echo $booking['return_date_formatted']; ?></h5>
                                    <?php if ($booking['actual_return_date']): ?>
                                    <small class="text-success">
                                        <i class="fas fa-check-circle me-1"></i>
                                        Returned: <?php echo $booking['actual_return_formatted']; ?>
                                    </small>
                                    <?php endif; ?>
                                    
                                    <?php if ($booking['days_remaining'] !== null): ?>
                                    <div class="mt-2">
                                        <span class="fw-bold <?php echo $booking['days_remaining'] <= 0 ? 'text-danger' : ($booking['days_remaining'] <= 2 ? 'text-warning' : 'text-success'); ?>">
                                            <i class="fas fa-clock me-1"></i>
                                            <?php if ($booking['days_remaining'] <= 0): ?>
                                                Overdue by <?php echo abs($booking['days_remaining']); ?> day(s)
                                                <span class="badge bg-danger overdue-badge ms-2">OVERDUE</span>
                                            <?php elseif ($booking['days_remaining'] == 1): ?>
                                                1 day remaining
                                                <span class="badge bg-warning ms-2">DUE TOMORROW</span>
                                            <?php else: ?>
                                                <?php echo $booking['days_remaining']; ?> days remaining
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Delivery Type</h6>
                                    <h5>
                                        <i class="fas fa-<?php echo $booking['delivery_type'] == 'pickup' ? 'store' : 'truck'; ?> me-2"></i>
                                        <?php echo ucfirst($booking['delivery_type']); ?>
                                    </h5>
                                    <?php if ($booking['delivery_fee'] > 0): ?>
                                    <small class="text-muted">
                                        Delivery Fee: ETB <?php echo number_format($booking['delivery_fee'], 2); ?>
                                    </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Customer Information -->
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-user me-2"></i>Customer Information
                            </h5>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Full Name</h6>
                                    <p class="mb-1"><?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></p>
                                    <?php if ($booking['user_email']): ?>
                                    <small class="text-muted"><?php echo htmlspecialchars($booking['user_email']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-muted mb-2">Phone</h6>
                                    <p class="mb-1"><?php echo htmlspecialchars($booking['contact_phone']); ?></p>
                                    <?php if ($booking['emergency_contact']): ?>
                                    <small class="text-muted">Emergency: <?php echo htmlspecialchars($booking['emergency_contact']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <div class="col-12 mb-3">
                                    <h6 class="text-muted mb-2">Delivery Address</h6>
                                    <p class="mb-1"><?php echo nl2br(htmlspecialchars($booking['delivery_address'])); ?></p>
                                </div>
                                <?php if (!empty($booking['special_requests'])): ?>
                                <div class="col-12">
                                    <div class="alert alert-info p-3">
                                        <h6 class="fw-bold mb-2">
                                            <i class="fas fa-sticky-note me-2"></i>Special Requests
                                        </h6>
                                        <p class="mb-0"><?php echo nl2br(htmlspecialchars($booking['special_requests'])); ?></p>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Booking Items -->
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-box me-2"></i>Booking Items
                            </h5>
                            <?php if (!empty($booking_items)): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Size</th>
                                                <th>Qty</th>
                                                <th>Days</th>
                                                <th>Price/Day</th>
                                                <th>Total</th>
                                                <th>Deposit</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            $total_items = 0;
                                            $total_days = 0;
                                            $total_amount = 0;
                                            $total_deposit = 0;
                                            foreach ($booking_items as $item): 
                                                $total_items += $item['quantity'];
                                                $total_days += $item['rental_days'];
                                                $total_amount += $item['total_price'];
                                                $total_deposit += $item['deposit_amount'];
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php if (!empty($item['product_image'])): ?>
                                                        <img src="uploads/<?php echo htmlspecialchars($item['product_image']); ?>" 
                                                             alt="Product" class="img-thumbnail me-3" style="width: 50px; height: 50px; object-fit: cover;">
                                                        <?php endif; ?>
                                                        <div>
                                                            <strong class="d-block"><?php echo htmlspecialchars($item['product_name'] ?? 'Product'); ?></strong>
                                                            <?php if (!empty($item['designer'])): ?>
                                                            <small class="text-muted">by <?php echo htmlspecialchars($item['designer']); ?></small>
                                                            <?php endif; ?>
                                                            <?php if (!empty($item['assigned_items'])): ?>
                                                            <div class="mt-1">
                                                                <small class="text-success">
                                                                    <i class="fas fa-check-circle me-1"></i>
                                                                    Assigned: <?php echo $item['assigned_items']; ?>
                                                                </small>
                                                            </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($item['size']); ?></td>
                                                <td><?php echo $item['quantity']; ?></td>
                                                <td><?php echo $item['rental_days']; ?></td>
                                                <td>ETB <?php echo number_format($item['price_per_day'], 2); ?></td>
                                                <td>ETB <?php echo number_format($item['total_price'], 2); ?></td>
                                                <td>ETB <?php echo number_format($item['deposit_amount'], 2); ?></td>
                                                <td>
                                                    <span class="badge <?php echo $item['item_status'] === 'returned' ? 'bg-success' : ($item['item_status'] === 'assigned' ? 'bg-primary' : ($item['item_status'] === 'dispatched' ? 'bg-info' : 'bg-secondary')); ?>">
                                                        <?php echo ucfirst($item['item_status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr class="table-light">
                                                <th colspan="2">Total</th>
                                                <th><?php echo $total_items; ?> items</th>
                                                <th><?php echo $total_days; ?> days</th>
                                                <th></th>
                                                <th>ETB <?php echo number_format($total_amount, 2); ?></th>
                                                <th>ETB <?php echo number_format($total_deposit, 2); ?></th>
                                                <th></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted">No items found in this booking.</p>
                            <?php endif; ?>
                        </div>

                        <!-- Booking Notes -->
                        <?php if (!empty($booking_notes)): ?>
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-sticky-note me-2"></i>Booking Notes
                            </h5>
                            <div class="notes-list">
                                <?php foreach ($booking_notes as $note): ?>
                                <div class="note-item">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <strong><?php echo htmlspecialchars($note['admin_name']); ?></strong>
                                        <small class="text-muted"><?php echo $note['note_time']; ?></small>
                                    </div>
                                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($note['note'])); ?></p>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Right Column: Actions & Notifications -->
                    <div class="col-lg-4">
                        <!-- Quick Actions -->
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-bolt me-2"></i>Quick Actions
                            </h5>
                            <div class="action-buttons d-grid gap-2">
                                <?php if (in_array($booking['status'], ['pending', 'confirmed', 'active'])): ?>
                                <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modifyModal">
                                    <i class="fas fa-edit me-2"></i> Request Modification
                                </button>
                                
                                <?php if (in_array($booking['status'], ['pending', 'confirmed'])): ?>
                                <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal">
                                    <i class="fas fa-times me-2"></i> Cancel Booking
                                </button>
                                <?php endif; ?>
                                <?php endif; ?>
                                
                                <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supportModal">
                                    <i class="fas fa-question-circle me-2"></i> Contact Support
                                </button>
                                
                                <button class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#addNoteModal">
                                    <i class="fas fa-plus me-2"></i> Add Note
                                </button>
                                
                                <?php if ($is_admin): ?>
                                <a href="admin/bookings.php?view=<?php echo $booking_id; ?>" class="btn btn-primary">
                                    <i class="fas fa-cog me-2"></i> Admin Panel
                                </a>
                                <?php endif; ?>
                                
                                <?php if (in_array($booking['status'], ['ready']) && $booking['delivery_type'] == 'delivery' && empty($booking['user_received_at'])): ?>
                                <button class="btn btn-success" data-bs-toggle="modal" 
                                        data-bs-target="#receiptModal<?php echo $booking_id; ?>">
                                    <i class="fas fa-check-circle me-2"></i> Confirm Receipt
                                </button>
                                <?php endif; ?>
                                
                                <?php if (in_array($booking['status'], ['active', 'ending_soon', 'overdue'])): ?>
                                <button class="btn btn-warning" data-bs-toggle="modal" 
                                        data-bs-target="#returnModal<?php echo $booking_id; ?>">
                                    <i class="fas fa-undo me-2"></i> Return Request
                                </button>
                                <button class="btn btn-info" data-bs-toggle="modal" 
                                        data-bs-target="#extendModal<?php echo $booking_id; ?>">
                                    <i class="fas fa-calendar-plus me-2"></i> Extend Rental
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Booking Timeline -->
                        <div class="info-card mb-4">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-history me-2"></i>Booking Timeline
                            </h5>
                            <div class="timeline">
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Booking Created</strong>
                                        <small class="text-muted float-end"><?php echo $booking['created_formatted']; ?></small>
                                    </div>
                                    <p class="mb-0 small">Booking #<?php echo $booking['booking_number']; ?> was created.</p>
                                </div>
                                
                                <?php if ($booking['status'] === 'confirmed'): ?>
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Booking Confirmed</strong>
                                        <small class="text-muted float-end">After creation</small>
                                    </div>
                                    <p class="mb-0 small">Your booking has been confirmed by Enku Design.</p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($booking['payment_status'] === 'paid'): ?>
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Payment Received</strong>
                                        <small class="text-muted float-end">Payment completed</small>
                                    </div>
                                    <p class="mb-0 small">Payment of ETB <?php echo number_format($booking['total_amount'], 2); ?> received.</p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($booking['delivery_status'] === 'ready'): ?>
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Items Ready</strong>
                                        <small class="text-muted float-end">Prepared for <?php echo $booking['delivery_type']; ?></small>
                                    </div>
                                    <p class="mb-0 small">Your items are ready for <?php echo $booking['delivery_type']; ?>.</p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (in_array($booking['delivery_status'], ['delivered', 'picked_up'])): ?>
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Items <?php echo ucfirst(str_replace('_', ' ', $booking['delivery_status'])); ?></strong>
                                        <small class="text-muted float-end">Delivery completed</small>
                                    </div>
                                    <p class="mb-0 small">Items have been <?php echo $booking['delivery_status']; ?>.</p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($booking['status'] === 'completed'): ?>
                                <div class="timeline-item">
                                    <div class="mb-2">
                                        <strong>Booking Completed</strong>
                                        <small class="text-muted float-end">Rental period ended</small>
                                    </div>
                                    <p class="mb-0 small">Booking has been completed successfully.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Recent Notifications -->
                        <?php if (!empty($booking_notifications)): ?>
                        <div class="info-card">
                            <h5 class="mb-4 fw-bold text-primary">
                                <i class="fas fa-bell me-2"></i>Recent Notifications
                            </h5>
                            <div class="notification-list">
                                <?php foreach ($booking_notifications as $notification): 
                                    $notification_class = $notification['type'];
                                    if ($notification['notification_type'] == 'overdue_notification') $notification_class = 'danger';
                                    if ($notification['notification_type'] == 'booking_completed') $notification_class = 'success';
                                    if ($notification['notification_type'] == 'payment_received') $notification_class = 'success';
                                ?>
                                <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?>" 
                                     data-id="<?php echo $notification['id']; ?>">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($notification['title']); ?></h6>
                                        <small class="text-muted"><?php echo $notification['notification_time']; ?></small>
                                    </div>
                                    <p class="mb-2 small"><?php echo nl2br(htmlspecialchars($notification['message'])); ?></p>
                                    <?php if (!$notification['is_read']): ?>
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                        <button type="submit" name="mark_notification_read" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-check me-1"></i> Mark as Read
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <?php if ($unread_count > 0): ?>
                            <form method="POST" class="mt-3">
                                <button type="submit" name="mark_all_notifications_read" class="btn btn-outline-success w-100">
                                    <i class="fas fa-check-double me-2"></i> Mark All as Read
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Include booking-specific modals from my_bookings.php -->
        <?php 
        // Include the modals file that contains receipt, return, extend modals
        if (file_exists('user_booking_modals.php')) {
            include 'user_booking_modals.php';
        }
        ?>
    </div>

    <!-- Action Modals -->
    <!-- Modify Modal -->
    <div class="modal fade" id="modifyModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-primary">
                            <i class="fas fa-edit me-2"></i>Request Modification
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Modification Request</label>
                            <textarea name="modification_request" class="form-control" rows="5" 
                                      placeholder="Please describe what changes you would like to make (e.g., change delivery date, modify items, etc.)..." 
                                      required></textarea>
                            <small class="text-muted">Please include specific details about the changes you need.</small>
                        </div>
                        <div class="alert alert-info">
                            <div class="d-flex">
                                <i class="fas fa-info-circle fa-lg me-3"></i>
                                <div>
                                    <strong>Important:</strong> Our team will review your request and contact you within 24 hours. 
                                    Modifications are subject to availability and may incur additional charges.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="request_modification" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-1"></i> Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cancel Modal -->
    <div class="modal fade" id="cancelModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>Cancel Booking
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="booking_id" value="<?php echo $booking_id; ?>">
                        <div class="text-center mb-4">
                            <i class="fas fa-times-circle fa-4x text-danger mb-3"></i>
                            <h5>Are you sure?</h5>
                        </div>
                        <p class="mb-3">You are about to cancel booking <strong class="text-danger">#<?php echo htmlspecialchars($booking['booking_number']); ?></strong>.</p>
                        
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Cancellation Reason</label>
                            <textarea name="cancel_reason" class="form-control" rows="3" 
                                      placeholder="Please provide a reason for cancellation..." required></textarea>
                        </div>
                        
                        <div class="alert alert-warning">
                            <div class="d-flex">
                                <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
                                <div>
                                    <strong>Cancellation Policy:</strong>
                                    <?php if ($booking['payment_status'] === 'paid'): ?>
                                    <br>- Paid bookings may be subject to cancellation fees.
                                    <br>- Security deposits will be refunded within 7-10 business days.
                                    <?php else: ?>
                                    <br>- No cancellation fees for unpaid bookings.
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Booking</button>
                        <button type="submit" name="cancel_booking" class="btn btn-danger">
                            <i class="fas fa-times me-1"></i> Confirm Cancellation
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Support Modal -->
    <div class="modal fade" id="supportModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-primary">
                            <i class="fas fa-question-circle me-2"></i>Contact Support
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Subject</label>
                            <input type="text" name="subject" class="form-control" 
                                   value="Regarding booking #<?php echo $booking['booking_number']; ?>" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Message</label>
                            <textarea name="message" class="form-control" rows="6" 
                                      placeholder="How can we help you with this booking? Please provide as much detail as possible..." 
                                      required></textarea>
                        </div>
                        <div class="alert alert-info">
                            <div class="d-flex">
                                <i class="fas fa-info-circle fa-lg me-3"></i>
                                <div>
                                    <strong>Support Information:</strong>
                                    <br>- Our support team typically responds within 24 hours.
                                    <br>- For urgent matters, please call us at +251-XXX-XXXXXX.
                                    <br>- Include your booking number for faster assistance.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="contact_support" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-1"></i> Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Note Modal -->
    <div class="modal fade" id="addNoteModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-info">
                            <i class="fas fa-plus me-2"></i>Add Note
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Note</label>
                            <textarea name="note_text" class="form-control" rows="5" 
                                      placeholder="Add a note about this booking. This will be visible to you and our staff..." 
                                      required></textarea>
                            <small class="text-muted">Useful for tracking changes, issues, or special instructions.</small>
                        </div>
                        <div class="alert alert-info">
                            <div class="d-flex">
                                <i class="fas fa-info-circle fa-lg me-3"></i>
                                <div>
                                    Notes are visible to:<br>
                                    - You (the customer)<br>
                                    - Enku Design staff<br>
                                    <?php if ($is_admin): ?>
                                    - All administrators
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_booking_note" class="btn btn-info">
                            <i class="fas fa-save me-1"></i> Save Note
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Include Footer -->
    <?php require_once 'footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Auto-refresh page every 5 minutes
    setTimeout(() => {
        window.location.reload();
    }, 300000);
    
    // Scroll to notifications section if there are unread notifications
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('notifications') === 'unread') {
            const notificationsSection = document.querySelector('.info-card:has(.notification-item.unread)');
            if (notificationsSection) {
                notificationsSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
        
        // Add click handler for notification items
        document.querySelectorAll('.notification-item').forEach(item => {
            item.addEventListener('click', function(e) {
                if (!e.target.closest('button') && !e.target.closest('a')) {
                    const form = this.querySelector('form');
                    if (form && form.querySelector('button[type="submit"]')) {
                        form.submit();
                    }
                }
            });
        });
        
        // Form submission loading indicators
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function() {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn) {
                    const originalText = submitBtn.innerHTML;
                    submitBtn.innerHTML = '<span class="loading-spinner"></span> Processing...';
                    submitBtn.disabled = true;
                    
                    // Re-enable after 5 seconds if form doesn't submit
                    setTimeout(() => {
                        submitBtn.innerHTML = originalText;
                        submitBtn.disabled = false;
                    }, 5000);
                }
            });
        });
        
        // Auto-dismiss alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Initialize tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
        
        // Auto-focus on modal textareas when shown
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('shown.bs.modal', function () {
                const textarea = this.querySelector('textarea');
                if (textarea) {
                    textarea.focus();
                }
            });
        });
        
        // Add fade-in animation to cards
        document.querySelectorAll('.info-card').forEach((card, index) => {
            card.style.animationDelay = `${index * 0.1}s`;
            card.classList.add('fade-in');
        });
    });
    
    // Handle AJAX notification marking
    function markNotificationRead(notificationId) {
        fetch('mark_notification_read.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ notification_id: notificationId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const notificationItem = document.querySelector(`.notification-item[data-id="${notificationId}"]`);
                if (notificationItem) {
                    notificationItem.classList.remove('unread');
                    
                    // Update unread badge if exists
                    const badge = document.querySelector('.badge.bg-danger');
                    if (badge) {
                        const count = parseInt(badge.textContent) - 1;
                        if (count > 0) {
                            badge.textContent = count;
                        } else {
                            badge.remove();
                        }
                    }
                }
            }
        })
        .catch(error => console.error('Error:', error));
    }
    
    // Pulse animation for overdue badge
    const style = document.createElement('style');
    style.textContent = `
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
    `;
    document.head.appendChild(style);
    </script>
</body>
</html>
<?php
$conn->close();
ob_end_flush(); // End output buffering and send output
?>