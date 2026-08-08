<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'user') {
    header("Location: login.php");
    exit;
}

// Get booking ID from URL
$booking_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($booking_id === 0 && isset($_SESSION['last_booking_id'])) {
    $booking_id = $_SESSION['last_booking_id'];
}

if ($booking_id === 0) {
    // No booking ID found, redirect to home
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch booking details
$bookingQuery = $conn->prepare("
    SELECT b.*, u.email as user_email 
    FROM bookings b 
    LEFT JOIN users u ON b.user_id = u.id 
    WHERE b.id = ? AND b.user_id = ?
");
$bookingQuery->bind_param("ii", $booking_id, $user_id);
$bookingQuery->execute();
$bookingResult = $bookingQuery->get_result();

if ($bookingResult->num_rows === 0) {
    // Booking not found or doesn't belong to user
    header("Location: index.php");
    exit;
}

$booking = $bookingResult->fetch_assoc();

// Fetch booking items with item codes
$itemsQuery = $conn->prepare("
    SELECT bi.*, p.name as product_name, 
           (SELECT filename FROM product_images WHERE product_id = p.id LIMIT 1) as product_image,
           GROUP_CONCAT(DISTINCT pi.item_code ORDER BY pi.item_code SEPARATOR ', ') as item_codes
    FROM booking_items bi 
    LEFT JOIN products p ON bi.product_id = p.id 
    LEFT JOIN booking_item_assignments bia ON bi.id = bia.booking_item_id
    LEFT JOIN product_items pi ON bia.product_item_id = pi.id
    WHERE bi.booking_id = ?
    GROUP BY bi.id
");
$itemsQuery->bind_param("i", $booking_id);
$itemsQuery->execute();
$itemsResult = $itemsQuery->get_result();
$booking_items = [];
$total_rental = 0;
$total_deposit = 0;

while ($item = $itemsResult->fetch_assoc()) {
    $booking_items[] = $item;
    $total_rental += $item['total_price'];
    $total_deposit += $item['deposit_amount'];
}

// Fetch assigned item details for each booking item
$assignedItems = [];
if (count($booking_items) > 0) {
    $itemIds = array_column($booking_items, 'id');
    $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
    
    $assignedQuery = $conn->prepare("
        SELECT bia.booking_item_id, bia.product_item_id, pi.item_code, pi.status as item_status,
               bia.return_condition, bia.return_approved, bia.returned_at
        FROM booking_item_assignments bia
        LEFT JOIN product_items pi ON bia.product_item_id = pi.id
        WHERE bia.booking_item_id IN ($placeholders)
        ORDER BY bia.booking_item_id, pi.item_code
    ");
    
    // Dynamically bind parameters
    $types = str_repeat('i', count($itemIds));
    $assignedQuery->bind_param($types, ...$itemIds);
    $assignedQuery->execute();
    $assignedResult = $assignedQuery->get_result();
    
    while ($assigned = $assignedResult->fetch_assoc()) {
        $assignedItems[$assigned['booking_item_id']][] = $assigned;
    }
}

// Clear session data
unset($_SESSION['last_booking_id']);
unset($_SESSION['last_booking_number']);
unset($_SESSION['last_chapa_reference']);

// Set success message
$success_message = "Your booking #{$booking['booking_number']} has been " . 
                   ($booking['payment_status'] === 'paid' ? 'confirmed!' : 'received. Payment pending.');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
            --success-color: #28a745;
        }
        
        body {
            background: #f8f9fa;
            min-height: 100vh;
        }
        
        .success-header {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            padding: 4rem 0;
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .success-icon {
            width: 100px;
            height: 100px;
            background: var(--success-color);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            font-size: 3rem;
        }
        
        .order-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            overflow: hidden;
            border: 1px solid #e0e0e0;
        }
        
        .order-card-header {
            background: linear-gradient(135deg, #343a40 0%, #495057 100%);
            color: white;
            padding: 1.5rem;
            border-bottom: 1px solid #dee2e6;
        }
        
        .order-card-body {
            padding: 2rem;
        }
        
        .order-item {
            display: flex;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid #f1f1f1;
        }
        
        .order-item:last-child {
            border-bottom: none;
        }
        
        .order-item-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            margin-right: 1.5rem;
            border: 2px solid #e0e0e0;
        }
        
        .summary-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            border: 2px solid #e9ecef;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.8rem;
            padding-bottom: 0.8rem;
            border-bottom: 1px dashed #dee2e6;
        }
        
        .summary-row:last-child {
            border-bottom: none;
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            font-weight: 600;
        }
        
        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #c19b2c 0%, var(--primary-color) 100%);
            color: white;
        }
        
        .info-box {
            background: #e7f3ff;
            border: 1px solid #b6d4fe;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .print-button {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: var(--primary-color);
            color: white;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
            z-index: 1000;
            text-decoration: none;
        }
        
        .contact-box {
            background: white;
            border-radius: 8px;
            padding: 1.5rem;
            text-align: center;
            border: 2px solid #e9ecef;
        }
        
        .whatsapp-btn {
            background: #25D366;
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            font-weight: 600;
        }
        
        .animated-check {
            animation: checkmark 0.5s ease-in-out;
        }
        
        @keyframes checkmark {
            0% {
                transform: scale(0);
                opacity: 0;
            }
            50% {
                transform: scale(1.2);
            }
            100% {
                transform: scale(1);
                opacity: 1;
            }
        }
        
        .payment-badge {
            font-size: 0.9rem;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .badge-paid {
            background: #28a745;
            color: white;
        }
        
        .badge-pending {
            background: #ffc107;
            color: #212529;
        }
        
        .badge-failed {
            background: #dc3545;
            color: white;
        }
        
        .confetti {
            position: fixed;
            width: 10px;
            height: 10px;
            background: var(--primary-color);
            top: -10px;
            z-index: 9999;
            animation: confetti-fall 5s linear forwards;
        }
        
        @keyframes confetti-fall {
            to {
                transform: translateY(100vh) rotate(360deg);
                opacity: 0;
            }
        }
        
        /* Table styles for item details */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }
        
        .items-table th {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 0.75rem;
            text-align: left;
            font-weight: 600;
            color: #495057;
        }
        
        .items-table td {
            border: 1px solid #dee2e6;
            padding: 0.75rem;
            vertical-align: middle;
        }
        
        .items-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .item-code-badge {
            background: #e9ecef;
            color: #495057;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-family: monospace;
            font-size: 0.85rem;
            margin-right: 0.25rem;
            margin-bottom: 0.25rem;
            display: inline-block;
        }
        
        .item-status-badge {
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .status-available { background: #d1ecf1; color: #0c5460; }
        .status-rented { background: #d4edda; color: #155724; }
        .status-returned { background: #d1ecf1; color: #0c5460; }
        .status-maintenance { background: #fff3cd; color: #856404; }
        .status-damaged { background: #f8d7da; color: #721c24; }
        
        .toggle-items-btn {
            background: none;
            border: none;
            color: var(--primary-color);
            font-size: 0.9rem;
            cursor: pointer;
        }
        
        .toggle-items-btn:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

<?php 
// Fix path for includes
$current_dir = dirname($_SERVER['PHP_SELF']);
if ($current_dir === '/enku_design') {
    include 'nav.php';
} else {
    // If accessed directly
    include 'nav.php';
}
?>

<!-- Success Header -->
<div class="success-header animate__animated animate__fadeIn">
    <div class="container">
        <div class="success-icon animated-check">
            <i class="fas fa-check"></i>
        </div>
        <h1 class="display-4 fw-bold mb-3">
            <?php echo $booking['payment_status'] === 'paid' ? 'Booking Confirmed!' : 'Booking Received!'; ?>
        </h1>
        <p class="lead mb-4">Thank you for your order. Your booking has been successfully processed.</p>
        <div class="alert alert-success d-inline-flex align-items-center" role="alert">
            <i class="fas fa-check-circle fa-2x me-3"></i>
            <div>
                <h5 class="alert-heading mb-1">Booking #<?php echo $booking['booking_number']; ?></h5>
                <p class="mb-1">Total Amount: <strong><?php echo number_format($booking['total_amount'], 2); ?> ETB</strong></p>
                <p class="mb-0">Payment Status: 
                    <span class="payment-badge badge-<?php echo $booking['payment_status']; ?>">
                        <?php echo strtoupper($booking['payment_status']); ?>
                    </span>
                </p>
            </div>
        </div>
        
        <?php if ($booking['payment_status'] === 'pending'): ?>
        <div class="alert alert-warning mt-3" style="max-width: 600px; margin: 0 auto;">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Payment Processing:</strong> Your payment is being processed. This may take a few minutes.
            <br>You will receive an email confirmation once the payment is completed.
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="container">
    <div class="row">
        <!-- Left Column: Order Details -->
        <div class="col-lg-8">
            <!-- Order Summary -->
            <div class="order-card mb-4 animate__animated animate__fadeInUp">
                <div class="order-card-header">
                    <h4 class="mb-0"><i class="fas fa-receipt me-2"></i>Order Summary</h4>
                </div>
                <div class="order-card-body">
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h6 class="text-muted mb-2">Booking Information</h6>
                            <p class="mb-1"><strong>Booking #:</strong> <?php echo $booking['booking_number']; ?></p>
                            <p class="mb-1"><strong>Date:</strong> <?php echo date('F d, Y', strtotime($booking['created_at'])); ?></p>
                            <p class="mb-1"><strong>Status:</strong> 
                                <span class="badge bg-<?php echo $booking['status'] === 'confirmed' ? 'success' : 'warning'; ?>">
                                    <?php echo ucfirst($booking['status']); ?>
                                </span>
                            </p>
                            <p class="mb-1"><strong>Payment:</strong> 
                                <span class="badge bg-<?php echo $booking['payment_status'] === 'paid' ? 'success' : ($booking['payment_status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                    <?php echo ucfirst($booking['payment_status']); ?>
                                </span>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-muted mb-2">Delivery Information</h6>
                            <p class="mb-1"><strong>Name:</strong> <?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></p>
                            <p class="mb-1"><strong>Phone:</strong> <?php echo htmlspecialchars($booking['contact_phone']); ?></p>
                            <p class="mb-1"><strong>Email:</strong> <?php echo htmlspecialchars($booking['contact_email']); ?></p>
                            <p class="mb-0"><strong>Address:</strong> <?php echo nl2br(htmlspecialchars($booking['delivery_address'])); ?></p>
                        </div>
                    </div>
                    
                    <!-- Order Items Table -->
                    <h6 class="mb-3">Order Items</h6>
                    <?php if (count($booking_items) > 0): ?>
                        <div class="table-responsive">
                            <table class="items-table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Size</th>
                                        <th>Quantity</th>
                                        <th>Rental Days</th>
                                        <th>Item Codes</th>
                                        <th>Rental Fee</th>
                                        <th>Deposit</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($booking_items as $item): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <?php if (!empty($item['product_image'])): ?>
                                                <img src="uploads/<?php echo htmlspecialchars($item['product_image']); ?>" 
                                                     alt="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                     class="order-item-img me-3"
                                                     style="width: 60px; height: 60px;"
                                                     onerror="this.src='assets/placeholder.jpg'">
                                                <?php else: ?>
                                                <div class="order-item-img bg-light d-flex align-items-center justify-content-center me-3"
                                                     style="width: 60px; height: 60px;">
                                                    <i class="fas fa-image text-muted"></i>
                                                </div>
                                                <?php endif; ?>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                                    <div class="small text-muted mt-1">
                                                        <i class="fas fa-calendar me-1"></i>
                                                        <?php echo date('M d, Y', strtotime($item['start_date'])); ?> - 
                                                        <?php echo date('M d, Y', strtotime($item['end_date'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark"><?php echo htmlspecialchars($item['size']); ?></span>
                                        </td>
                                        <td><?php echo $item['quantity']; ?></td>
                                        <td><?php echo $item['rental_days']; ?></td>
                                        <td>
                                            <?php 
                                            $booking_item_id = $item['id'];
                                            if (isset($assignedItems[$booking_item_id]) && count($assignedItems[$booking_item_id]) > 0) {
                                                foreach ($assignedItems[$booking_item_id] as $assigned) {
                                                    $statusClass = 'status-' . $assigned['item_status'];
                                                    echo '<div class="item-code-badge">' . htmlspecialchars($assigned['item_code']) . '</div>';
                                                }
                                            } else {
                                                echo '<span class="text-muted small">Not assigned yet</span>';
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo number_format($item['total_price'], 2); ?> ETB</td>
                                        <td><?php echo number_format($item['deposit_amount'], 2); ?> ETB</td>
                                        <td class="fw-bold"><?php echo number_format($item['total_price'] + $item['deposit_amount'], 2); ?> ETB</td>
                                    </tr>
                                    
                                    <!-- Detailed item codes row -->
                                    <?php if (isset($assignedItems[$booking_item_id]) && count($assignedItems[$booking_item_id]) > 0): ?>
                                    <tr class="bg-light">
                                        <td colspan="8" class="p-3">
                                            <div class="small">
                                                <strong class="d-block mb-2">Item Details:</strong>
                                                <div class="row">
                                                    <?php foreach ($assignedItems[$booking_item_id] as $assigned): 
                                                        $statusClass = 'status-' . $assigned['item_status'];
                                                    ?>
                                                    <div class="col-md-4 mb-2">
                                                        <div class="border rounded p-2">
                                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                                <code class="small"><?php echo htmlspecialchars($assigned['item_code']); ?></code>
                                                                <span class="item-status-badge <?php echo $statusClass; ?>">
                                                                    <?php echo ucfirst($assigned['item_status']); ?>
                                                                </span>
                                                            </div>
                                                            <?php if ($assigned['returned_at']): ?>
                                                            <div class="small text-muted">
                                                                <i class="fas fa-undo me-1"></i>
                                                                Returned: <?php echo date('M d, Y', strtotime($assigned['returned_at'])); ?>
                                                                <?php if ($assigned['return_condition']): ?>
                                                                <br><i class="fas fa-check-circle me-1"></i>
                                                                Condition: <?php echo ucfirst($assigned['return_condition']); ?>
                                                                <?php endif; ?>
                                                            </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            No items found for this booking.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Next Steps -->
            <div class="order-card mb-4 animate__animated animate__fadeInUp">
                <div class="order-card-header">
                    <h4 class="mb-0"><i class="fas fa-list-check me-2"></i>Next Steps</h4>
                </div>
                <div class="order-card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6><i class="fas fa-truck me-2"></i>Delivery Process</h6>
                            <ul class="small">
                                <li>You will receive a call within 24 hours to schedule delivery</li>
                                <li>Please have your ID ready for verification</li>
                                <li>Inspect items upon delivery and report any issues immediately</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6><i class="fas fa-undo me-2"></i>Return Process</h6>
                            <ul class="small">
                                <li>Return items by the end date: <?php echo !empty($booking_items[0]['end_date']) ? date('M d, Y', strtotime($booking_items[0]['end_date'])) : 'To be scheduled'; ?></li>
                                <li>Deposit refund within 3 business days after return</li>
                                <li>Contact us for extension requests</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Right Column: Order Summary & Actions -->
        <div class="col-lg-4">
            <!-- Order Total -->
            <div class="order-card mb-4 animate__animated animate__fadeInUp">
                <div class="order-card-header">
                    <h4 class="mb-0"><i class="fas fa-calculator me-2"></i>Order Total</h4>
                </div>
                <div class="order-card-body">
                    <div class="summary-box">
                        <div class="summary-row">
                            <span>Rental Fee</span>
                            <span><?php echo number_format($total_rental, 2); ?> ETB</span>
                        </div>
                        <div class="summary-row">
                            <span>Refundable Deposit</span>
                            <span><?php echo number_format($total_deposit, 2); ?> ETB</span>
                        </div>
                        <div class="summary-row">
                            <span class="fs-5">Total Amount</span>
                            <span class="fs-5 text-success fw-bold"><?php echo number_format($booking['total_amount'], 2); ?> ETB</span>
                        </div>
                    </div>
                    
                    <!-- Transaction Info -->
                    <div class="info-box mt-4">
                        <h6><i class="fas fa-credit-card me-2"></i>Transaction Details</h6>
                        <p class="mb-1 small"><strong>Transaction ID:</strong> 
                            <?php echo !empty($booking['chapa_transaction_id']) ? htmlspecialchars($booking['chapa_transaction_id']) : 'Processing...'; ?>
                        </p>
                        <p class="mb-1 small"><strong>Payment Method:</strong> Chapa Payment Gateway</p>
                        <p class="mb-1 small"><strong>Reference:</strong> <?php echo htmlspecialchars($booking['chapa_reference'] ?? 'N/A'); ?></p>
                        <p class="mb-0 small"><strong>Payment Status:</strong> 
                            <span class="badge bg-<?php echo $booking['payment_status'] === 'paid' ? 'success' : ($booking['payment_status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                <?php echo ucfirst($booking['payment_status']); ?>
                            </span>
                        </p>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="d-grid gap-2 mt-4">
                        <a href="my_bookings.php" class="btn btn-primary-custom">
                            <i class="fas fa-history me-2"></i> View My Bookings
                        </a>
                        <a href="renting.php" class="btn btn-outline-primary">
                            <i class="fas fa-shopping-bag me-2"></i> Continue Shopping
                        </a>
                        <button onclick="printReceipt()" class="btn btn-outline-secondary">
                            <i class="fas fa-print me-2"></i> Print Receipt
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Need Help -->
            <div class="contact-box animate__animated animate__fadeInUp">
                <h6 class="mb-3"><i class="fas fa-headset me-2"></i>Need Help?</h6>
                <p class="small mb-3">Contact our customer support for any questions about your order.</p>
                <div class="d-grid gap-2">
                    <a href="tel:+25111234567" class="btn btn-outline-primary">
                        <i class="fas fa-phone me-2"></i> Call +251 11 234 567
                    </a>
                    <a href="mailto:support@enkudesign.com" class="btn btn-outline-success">
                        <i class="fas fa-envelope me-2"></i> Email Support
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Print Button -->
<a href="javascript:void(0)" onclick="printReceipt()" class="print-button">
    <i class="fas fa-print"></i>
</a>

<?php 
// Fix path for footer
if ($current_dir === '/enku_design') {
    include 'footer.php';
} else {
    include 'footer.php';
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Create confetti effect for successful payment
    document.addEventListener('DOMContentLoaded', function() {
        <?php if ($booking['payment_status'] === 'paid'): ?>
        createConfetti();
        <?php endif; ?>
        
        // Prevent page refresh from resubmitting
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    });
    
    function createConfetti() {
        const colors = ['#d4af37', '#28a745', '#007bff', '#ffc107', '#dc3545'];
        const confettiCount = 30;
        
        for (let i = 0; i < confettiCount; i++) {
            const confetti = document.createElement('div');
            confetti.className = 'confetti';
            confetti.style.left = Math.random() * 100 + 'vw';
            confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
            confetti.style.width = Math.random() * 8 + 4 + 'px';
            confetti.style.height = confetti.style.width;
            confetti.style.animationDelay = Math.random() * 2 + 's';
            
            document.body.appendChild(confetti);
            
            // Remove confetti after animation
            setTimeout(() => {
                if (confetti.parentNode) {
                    confetti.remove();
                }
            }, 6000);
        }
    }
    
    // Print function
    function printReceipt() {
        const printContent = `
            <!DOCTYPE html>
            <html>
            <head>
                <title>Receipt - <?php echo $booking['booking_number']; ?></title>
                <style>
                    body { font-family: Arial, sans-serif; padding: 20px; max-width: 800px; margin: 0 auto; }
                    .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
                    .logo { font-size: 24px; font-weight: bold; color: #d4af37; margin-bottom: 10px; }
                    .receipt-info { margin-bottom: 30px; }
                    .info-section { margin-bottom: 20px; }
                    .items-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
                    .items-table th, .items-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                    .items-table th { background: #f8f9fa; }
                    .total-section { text-align: right; font-size: 16px; margin-top: 20px; padding-top: 20px; border-top: 2px solid #333; }
                    .footer { margin-top: 50px; text-align: center; font-size: 12px; color: #666; padding-top: 20px; border-top: 1px solid #ddd; }
                    .item-codes { font-family: monospace; font-size: 11px; color: #666; }
                    @media print {
                        body { padding: 10px; }
                        .no-print { display: none !important; }
                    }
                </style>
            </head>
            <body>
                <div class="header">
                    <div class="logo">ENKU DESIGN</div>
                    <h2>Booking Receipt</h2>
                    <p>Booking #: <?php echo $booking['booking_number']; ?></p>
                    <p>Date: <?php echo date('F d, Y h:i A', strtotime($booking['created_at'])); ?></p>
                    <p>Payment Status: <?php echo ucfirst($booking['payment_status']); ?></p>
                </div>
                
                <div class="receipt-info">
                    <div class="info-section">
                        <h4>Customer Information</h4>
                        <p><strong>Name:</strong> <?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></p>
                        <p><strong>Phone:</strong> <?php echo htmlspecialchars($booking['contact_phone']); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($booking['contact_email']); ?></p>
                        <p><strong>Address:</strong> <?php echo nl2br(htmlspecialchars($booking['delivery_address'])); ?></p>
                    </div>
                    
                    <div class="info-section">
                        <h4>Order Items</h4>
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Size</th>
                                    <th>Qty</th>
                                    <th>Days</th>
                                    <th>Item Codes</th>
                                    <th>Rental</th>
                                    <th>Deposit</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($booking_items as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['size']); ?></td>
                                    <td><?php echo $item['quantity']; ?></td>
                                    <td><?php echo $item['rental_days']; ?></td>
                                    <td class="item-codes">
                                        <?php 
                                        $booking_item_id = $item['id'];
                                        if (isset($assignedItems[$booking_item_id])) {
                                            $codes = [];
                                            foreach ($assignedItems[$booking_item_id] as $assigned) {
                                                $codes[] = $assigned['item_code'];
                                            }
                                            echo htmlspecialchars(implode(', ', $codes));
                                        } else {
                                            echo 'Not assigned';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo number_format($item['total_price'], 2); ?> ETB</td>
                                    <td><?php echo number_format($item['deposit_amount'], 2); ?> ETB</td>
                                    <td><?php echo number_format($item['total_price'] + $item['deposit_amount'], 2); ?> ETB</td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="total-section">
                    <p><strong>Rental Fee:</strong> <?php echo number_format($total_rental, 2); ?> ETB</p>
                    <p><strong>Refundable Deposit:</strong> <?php echo number_format($total_deposit, 2); ?> ETB</p>
                    <p style="font-size: 18px; font-weight: bold; color: #28a745;">
                        <strong>Total Amount:</strong> <?php echo number_format($booking['total_amount'], 2); ?> ETB
                    </p>
                </div>
                
                <div class="footer">
                    <p>Thank you for choosing Enku Design!</p>
                    <p>Contact: +251 11 234 567 | support@enkudesign.com</p>
                    <p>Transaction ID: <?php echo htmlspecialchars($booking['chapa_transaction_id'] ?? 'Processing...'); ?></p>
                    <p>Reference: <?php echo htmlspecialchars($booking['chapa_reference'] ?? 'N/A'); ?></p>
                    <p>Printed on: <?php echo date('F d, Y h:i A'); ?></p>
                </div>
            </body>
            </html>
        `;
        
        const printWindow = window.open('', '_blank', 'width=800,height=600');
        printWindow.document.write(printContent);
        printWindow.document.close();
        printWindow.focus();
        
        // Wait for content to load, then print
        setTimeout(() => {
            printWindow.print();
            // Don't close immediately - let user decide
        }, 500);
    }
</script>

</body>
</html>