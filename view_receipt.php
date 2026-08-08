<?php
session_start();
require_once 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$booking_id = $_GET['id'] ?? 0;
$print = $_GET['print'] ?? '';

// Include receipt functions
include_once 'receipt_functions.php';

// Get receipt from database
$query = "SELECT r.*, b.booking_number, b.user_id 
          FROM receipts r 
          JOIN bookings b ON r.booking_id = b.id 
          WHERE r.booking_id = ? AND b.user_id = ? 
          ORDER BY r.generated_at DESC LIMIT 1";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $booking_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$receipt = $result->fetch_assoc();
$stmt->close();

if (!$receipt) {
    // Try to generate receipt on the fly if not in database
    $booking_query = "SELECT b.*, u.full_name, u.email, u.phone FROM bookings b 
                     JOIN users u ON b.user_id = u.id 
                     WHERE b.id = ? AND b.user_id = ?";
    $booking_stmt = $conn->prepare($booking_query);
    $booking_stmt->bind_param("ii", $booking_id, $user_id);
    $booking_stmt->execute();
    $booking_result = $booking_stmt->get_result();
    $booking = $booking_result->fetch_assoc();
    $booking_stmt->close();
    
    if ($booking) {
        $user_query = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $user_query->bind_param("i", $user_id);
        $user_query->execute();
        $user_result = $user_query->get_result();
        $user_details = $user_result->fetch_assoc();
        $user_query->close();
        
        // Generate receipt
        $receipt_html = generateReceiptHTML($booking, $conn, $user_details);
        
        // Save receipt to database
        $receipt_number = 'RCPT-' . date('Ymd') . '-' . str_pad($booking_id, 6, '0', STR_PAD_LEFT);
        $save_receipt = $conn->prepare("INSERT INTO receipts 
            (booking_id, receipt_number, receipt_html, generated_at, generated_by) 
            VALUES (?, ?, ?, NOW(), ?)");
        $save_receipt->bind_param("issi", $booking_id, $receipt_number, $receipt_html, $user_id);
        $save_receipt->execute();
        $save_receipt->close();
    } else {
        die("Booking not found or you don't have permission to view it.");
    }
} else {
    $receipt_html = $receipt['receipt_html'];
}

// Output the receipt HTML
header('Content-Type: text/html; charset=utf-8');
echo $receipt_html;

if ($print === 'auto') {
    echo '<script>window.onload = function() { window.print(); }</script>';
}

$conn->close();
?>