<?php
session_start();
include 'connection.php';

$booking_id = $_GET['booking_id'] ?? 0;

// Get booking details
$bookingQuery = $conn->prepare("SELECT * FROM bookings WHERE id = ?");
$bookingQuery->bind_param("i", $booking_id);
$bookingQuery->execute();
$booking = $bookingQuery->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Payment Successful | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container text-center py-5">
        <h1 class="text-success"><i class="fas fa-check-circle"></i> Payment Successful!</h1>
        <p class="lead">Thank you for your booking.</p>
        <p>Booking Number: <strong><?php echo $booking['booking_number'] ?? 'N/A'; ?></strong></p>
        <a href="index.php" class="btn btn-primary">Return to Home</a>
    </div>
</body>
</html>