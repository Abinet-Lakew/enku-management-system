<?php
session_start();
include 'connection.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: renting.php");
    exit;
}

$booking_id = intval($_GET['id']);

// Fetch booking details
$query = $conn->prepare("
    SELECT b.*, u.email as user_email 
    FROM bookings b
    LEFT JOIN users u ON b.user_id = u.id
    WHERE b.id = ?
");
$query->bind_param("i", $booking_id);
$query->execute();
$result = $query->get_result();
$booking = $result->fetch_assoc();

if (!$booking) {
    header("Location: renting.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Confirmation | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include 'nav.php'; ?>
    
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card border-success">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0"><i class="fas fa-check-circle me-2"></i>Booking Confirmed!</h4>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-4">
                            <div class="display-1 text-success mb-3">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <h3>Thank You for Your Booking!</h3>
                            <p class="text-muted">Your booking has been received and is being processed.</p>
                        </div>
                        
                        <div class="alert alert-info">
                            <h5 class="alert-heading"><i class="fas fa-info-circle me-2"></i>Booking Details</h5>
                            <hr>
                            <div class="row">
                                <div class="col-md-6">
                                    <p><strong>Booking Number:</strong><br>
                                    <span class="text-primary"><?php echo htmlspecialchars($booking['booking_number']); ?></span></p>
                                    
                                    <p><strong>Total Amount:</strong><br>
                                    <span class="text-success"><?php echo number_format($booking['total_amount'], 2); ?> ETB</span></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Status:</strong><br>
                                    <span class="badge bg-warning text-dark"><?php echo ucfirst($booking['status']); ?></span></p>
                                    
                                    <p><strong>Payment Status:</strong><br>
                                    <span class="badge bg-info"><?php echo ucfirst($booking['payment_status']); ?></span></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-grid gap-2 d-md-flex justify-content-md-center mt-4">
                            <a href="user_bookings.php" class="btn btn-primary me-md-2">
                                <i class="fas fa-clipboard-list me-2"></i>View My Bookings
                            </a>
                            <a href="renting.php" class="btn btn-outline-secondary">
                                <i class="fas fa-shopping-bag me-2"></i>Continue Shopping
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
</body>
</html>