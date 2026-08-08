<?php
session_start();

// Clear booking session data
if (isset($_SESSION['last_booking'])) {
    unset($_SESSION['last_booking']);
}

// Also clear cart just in case
if (isset($_SESSION['cart'])) {
    unset($_SESSION['cart']);
}

// Send success response
header('Content-Type: application/json');
echo json_encode(['success' => true]);
?>