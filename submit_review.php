<?php
session_start();
require_once 'connection.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'];
    $booking_id = intval($_POST['booking_id']);
    $rating = intval($_POST['rating']);
    $comment = $_POST['comment'] ?? '';
    
    // Check if booking belongs to user and is completed
    $check_query = "SELECT b.*, p.id as product_id 
                    FROM bookings b
                    JOIN booking_items bi ON b.id = bi.booking_id
                    JOIN products p ON bi.product_id = p.id
                    WHERE b.id = ? AND b.user_id = ? AND b.status = 'completed'
                    LIMIT 1";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("ii", $booking_id, $user_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    $booking = $result->fetch_assoc();
    $check_stmt->close();
    
    if ($booking) {
        // Check if review already exists
        $existing_query = "SELECT id FROM reviews WHERE user_id = ? AND product_id = ?";
        $existing_stmt = $conn->prepare($existing_query);
        $existing_stmt->bind_param("ii", $user_id, $booking['product_id']);
        $existing_stmt->execute();
        $existing_result = $existing_stmt->get_result();
        $existing_stmt->close();
        
        if ($existing_result->num_rows === 0) {
            // Insert new review
            $insert_query = "INSERT INTO reviews (user_id, product_id, rating, comment, created_at) 
                             VALUES (?, ?, ?, ?, NOW())";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("iiis", $user_id, $booking['product_id'], $rating, $comment);
            
            if ($insert_stmt->execute()) {
                $_SESSION['success_message'] = "Thank you for your review!";
            } else {
                $_SESSION['error_message'] = "Error submitting review: " . $conn->error;
            }
            $insert_stmt->close();
        } else {
            $_SESSION['error_message'] = "You have already reviewed this product.";
        }
    } else {
        $_SESSION['error_message'] = "Invalid booking or booking not completed.";
    }
    
    header("Location: user_history.php");
    exit;
} else {
    header("Location: user_history.php");
    exit;
}
?>