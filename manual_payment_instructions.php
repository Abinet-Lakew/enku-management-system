<?php
session_start();
include 'connection.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    header("Location: login.php");
    exit;
}

$booking_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// Fetch booking details
$bookingQuery = $conn->prepare("
    SELECT * FROM bookings 
    WHERE id = ? AND user_id = ? AND status = 'pending'
");
$bookingQuery->bind_param("ii", $booking_id, $user_id);
$bookingQuery->execute();
$bookingResult = $bookingQuery->get_result();

if ($bookingResult->num_rows === 0) {
    header("Location: my_bookings.php");
    exit;
}

$booking = $bookingResult->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manual Payment Instructions | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .instructions-card {
            max-width: 800px;
            margin: 2rem auto;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            border: 2px solid #d4af37;
        }
        .step {
            padding: 1.5rem;
            border-bottom: 1px solid #eee;
        }
        .step:last-child {
            border-bottom: none;
        }
        .step-number {
            display: inline-block;
            width: 40px;
            height: 40px;
            background: #d4af37;
            color: white;
            border-radius: 50%;
            text-align: center;
            line-height: 40px;
            font-weight: bold;
            margin-right: 1rem;
        }
    </style>
</head>
<body>
<?php include 'nav.php'; ?>

<div class="container py-5">
    <div class="instructions-card">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0"><i class="fas fa-hand-holding-usd me-2"></i>Manual Payment Instructions</h3>
        </div>
        <div class="card-body">
            <div class="alert alert-info">
                <h5 class="alert-heading">Booking #<?php echo $booking['booking_number']; ?></h5>
                <p class="mb-0">Amount: <strong><?php echo number_format($booking['total_amount'], 2); ?> ETB</strong></p>
            </div>
            
            <div class="step">
                <div class="step-number">1</div>
                <h5>Bank Transfer Details</h5>
                <div class="mt-3">
                    <p><strong>Bank:</strong> Commercial Bank of Ethiopia</p>
                    <p><strong>Account Name:</strong> Enku Design PLC</p>
                    <p><strong>Account Number:</strong> 1000254789632</p>
                    <p><strong>Amount:</strong> <?php echo number_format($booking['total_amount'], 2); ?> ETB</p>
                    <p><strong>Reference:</strong> ENKU-<?php echo $booking['booking_number']; ?></p>
                </div>
            </div>
            
            <div class="step">
                <div class="step-number">2</div>
                <h5>Upload Payment Proof</h5>
                <p>After making the payment, please upload the receipt:</p>
                <form action="upload_payment_proof.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="booking_id" value="<?php echo $booking_id; ?>">
                    <div class="mb-3">
                        <label class="form-label">Upload Receipt</label>
                        <input type="file" name="payment_proof" class="form-control" accept="image/*,.pdf" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Transaction Reference (from bank)</label>
                        <input type="text" name="bank_reference" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-upload me-2"></i>Upload Proof
                    </button>
                </form>
            </div>
            
            <div class="step">
                <div class="step-number">3</div>
                <h5>Confirmation</h5>
                <p>Once we verify your payment (usually within 2-4 hours), we will:</p>
                <ul>
                    <li>Confirm your booking</li>
                    <li>Send you a confirmation email</li>
                    <li>Prepare your items for delivery</li>
                </ul>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Important:</strong> Please upload proof within 24 hours to avoid booking cancellation.
                </div>
            </div>
        </div>
        <div class="card-footer text-center">
            <a href="my_bookings.php" class="btn btn-outline-primary me-2">
                <i class="fas fa-history me-1"></i> View My Bookings
            </a>
            <a href="index.php" class="btn btn-primary">
                <i class="fas fa-home me-1"></i> Back to Home
            </a>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>