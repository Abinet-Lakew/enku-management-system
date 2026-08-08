<?php
session_start();
include 'connection.php';

// Check if booking ID and number are provided
if (!isset($_GET['id']) || !isset($_GET['booking_number'])) {
    header("Location: renting.php");
    exit;
}

$booking_id = intval($_GET['id']);
$booking_number = $_GET['booking_number'];

// Fetch booking details
$bookingQuery = $conn->prepare("
    SELECT b.*, 
           p.name AS product_name,
           p.price AS price_per_day,
           u.full_name AS customer_name,
           u.email AS customer_email
    FROM bookings b
    JOIN products p ON b.product_id = p.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.booking_number = ?
");

if (!$bookingQuery) {
    die("Database error: " . $conn->error);
}

$bookingQuery->bind_param("is", $booking_id, $booking_number);
$bookingQuery->execute();
$bookingResult = $bookingQuery->get_result();

if ($bookingResult->num_rows === 0) {
    header("Location: renting.php");
    exit;
}

$booking = $bookingResult->fetch_assoc();

// Calculate rental days
$start_date = new DateTime($booking['start_date']);
$end_date = new DateTime($booking['end_date']);
$rental_days = $start_date->diff($end_date)->days;
if ($rental_days == 0) $rental_days = 1;

// Format dates
$created_date = date('F j, Y', strtotime($booking['created_at']));
$delivery_date = date('F j, Y', strtotime($booking['start_date']));
$return_date = date('F j, Y', strtotime($booking['end_date']));

// Get cart count
$cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Confirmation | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --gold: #C9A43B;
            --deep-gold: #B8941F;
            --dark-red: #8B0000;
            --dark-brown: #3E2723;
        }
        body {
            background: linear-gradient(135deg, #f9f5f0 0%, #f0e6d6 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .success-hero {
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            color: white;
            padding: 80px 0;
            text-align: center;
            margin-bottom: 40px;
            border-radius: 0 0 30px 30px;
        }
        .success-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
            border: 2px solid var(--gold);
        }
        .success-header {
            background: var(--dark-brown);
            color: white;
            padding: 30px;
            text-align: center;
            border-bottom: 3px solid var(--gold);
        }
        .success-icon {
            font-size: 4rem;
            color: var(--gold);
            margin-bottom: 20px;
        }
        .booking-number {
            background: var(--gold);
            color: var(--dark-brown);
            padding: 10px 25px;
            border-radius: 30px;
            font-weight: 800;
            font-size: 1.3rem;
            display: inline-block;
            margin: 10px 0;
        }
        .info-box {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid var(--gold);
            transition: all 0.3s;
        }
        .info-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .info-label {
            color: var(--dark-brown);
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 8px;
        }
        .info-value {
            color: #333;
            font-size: 1.1rem;
            font-weight: 500;
        }
        .total-box {
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            color: var(--dark-brown);
            padding: 30px;
            border-radius: 15px;
            text-align: center;
            margin: 30px 0;
            border: 3px solid var(--dark-brown);
        }
        .total-amount {
            font-size: 3.5rem;
            font-weight: 900;
            margin: 15px 0;
        }
        .status-badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.9rem;
            margin: 0 5px;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 2px solid #ffeaa7;
        }
        .status-confirmed {
            background: #d1ecf1;
            color: #0c5460;
            border: 2px solid #bee5eb;
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<?php if ($cart_count > 0): ?>
    <a href="cart.php" class="cart-badge">
        <i class="fas fa-shopping-cart"></i>
        <span class="cart-count"><?php echo $cart_count; ?></span>
    </a>
<?php endif; ?>

<div class="success-hero">
    <div class="container">
        <div class="success-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        <h1 class="display-4 fw-bold mb-3">Booking Confirmed!</h1>
        <p class="lead mb-4">Thank you for choosing Enku Design.</p>

        <div class="booking-number">
            <i class="fas fa-hashtag me-2"></i><?php echo htmlspecialchars($booking['booking_number']); ?>
        </div>

        <div class="mt-4">
            <span class="status-badge status-<?php echo $booking['status']; ?>">
                Status: <?php echo ucfirst($booking['status']); ?>
            </span>
            <span class="status-badge status-<?php echo $booking['payment_status']; ?>">
                Payment: <?php echo ucfirst($booking['payment_status']); ?>
            </span>
        </div>
    </div>
</div>

<div class="container">
    <div class="row">
        <div class="col-lg-8">

            <div class="success-card">
                <div class="success-header">
                    <h3><i class="fas fa-receipt me-2"></i>Booking Details</h3>
                </div>
                <div class="card-body p-4">

                    <div class="timeline mb-4">
                        <p><strong>Booking Created:</strong> <?php echo $created_date; ?></p>
                        <p><strong>Delivery Date:</strong> <?php echo $delivery_date; ?></p>
                        <p><strong>Return Date:</strong> <?php echo $return_date; ?></p>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="info-box">
                                <div class="info-label">Product</div>
                                <div class="info-value">
                                    <h5><?php echo htmlspecialchars($booking['product_name']); ?></h5>
                                    <p>Size: <?php echo htmlspecialchars($booking['size']); ?></p>
                                    <p>Duration: <?php echo $rental_days; ?> day(s)</p>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-box">
                                <div class="info-label">Rental Period</div>
                                <div class="info-value">
                                    <p><?php echo $booking['start_date']; ?> → <?php echo $booking['end_date']; ?></p>
                                    <p>Total: <?php echo $rental_days; ?> days</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="info-box mb-4">
                        <div class="info-label">Customer</div>
                        <div class="info-value">
                            <p><?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></p>
                            <p><?php echo htmlspecialchars($booking['contact_phone']); ?></p>
                            <p><?php echo htmlspecialchars($booking['contact_email']); ?></p>
                        </div>
                    </div>

                    <div class="info-box mb-4">
                        <div class="info-label">Delivery Address</div>
                        <div class="info-value">
                            <?php echo nl2br(htmlspecialchars($booking['delivery_address'])); ?>
                        </div>
                    </div>

                    <?php if (!empty($booking['special_requests'])): ?>
                    <div class="info-box mb-4">
                        <div class="info-label">Special Requests</div>
                        <div class="info-value">
                            <?php echo nl2br(htmlspecialchars($booking['special_requests'])); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>
            </div>

        </div>

        <div class="col-lg-4">

            <div class="total-box">
                <div class="info-label">Total Amount</div>
                <div class="total-amount"><?php echo number_format($booking['total_amount'], 2); ?> ETB</div>
                <p><?php echo $rental_days; ?> days × <?php echo number_format($booking['price_per_day'], 2); ?> ETB/day</p>
                <p>Payment Method: <strong><?php echo ucfirst($booking['payment_method']); ?></strong></p>
            </div>

            <div class="success-card">
                <div class="card-body p-4">
                    <a href="my_bookings.php" class="btn btn-warning w-100 mb-2">
                        <i class="fas fa-list me-2"></i> View All Bookings
                    </a>
                    <a href="renting.php" class="btn btn-outline-warning w-100">
                        <i class="fas fa-shopping-bag me-2"></i> Continue Shopping
                    </a>
                </div>
            </div>

        </div>
    </div>
</div>

<?php include 'footer.php'; ?>

</body>
</html>
