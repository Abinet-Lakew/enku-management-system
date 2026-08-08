<?php
header("ngrok-skip-browser-warning: true");
session_start();
require_once 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'booking_details.php' . (isset($_GET['id']) ? '?id=' . $_GET['id'] : '');
    $_SESSION['login_required_message'] = "Please login to view booking details.";
    header("Location: login.php");
    exit;
}

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Check if booking ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = "Invalid booking ID.";
    header("Location: profile.php?tab=bookings");
    exit;
}

$booking_id = intval($_GET['id']);

// Initialize variables
$success_message = "";
$error_message = "";
$booking_details = [];
$product_details = [];
$customer_details = [];
$booking_notes = [];

// Handle payment approval
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_payment'])) {
    if ($user_role !== 'admin') {
        $_SESSION['error_message'] = "You don't have permission to approve payments.";
        header("Location: booking_details.php?id=" . $booking_id);
        exit;
    }

    $payment_status = $_POST['payment_status'];
    $admin_note = trim($_POST['admin_note'] ?? '');
    
    // Update payment status
    $update_stmt = $conn->prepare("UPDATE bookings SET payment_status = ? WHERE id = ?");
    $update_stmt->bind_param("si", $payment_status, $booking_id);
    
    if ($update_stmt->execute()) {
        // Add note if provided
        if (!empty($admin_note)) {
            $note_stmt = $conn->prepare("INSERT INTO booking_notes (booking_id, note, admin_name, created_at) VALUES (?, ?, ?, NOW())");
            $admin_name = $_SESSION['user_name'] ?? 'Admin';
            $note_stmt->bind_param("iss", $booking_id, $admin_note, $admin_name);
            $note_stmt->execute();
            $note_stmt->close();
        }
        
        $_SESSION['success_message'] = "Payment status updated successfully!";
        header("Location: booking_details.php?id=" . $booking_id);
        exit;
    } else {
        $error_message = "Error updating payment status: " . $update_stmt->error;
    }
    $update_stmt->close();
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if ($user_role !== 'admin') {
        $_SESSION['error_message'] = "You don't have permission to update booking status.";
        header("Location: booking_details.php?id=" . $booking_id);
        exit;
    }

    $status = $_POST['status'];
    $admin_note = trim($_POST['admin_note'] ?? '');
    
    $update_stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
    $update_stmt->bind_param("si", $status, $booking_id);
    
    if ($update_stmt->execute()) {
        // Add note if provided
        if (!empty($admin_note)) {
            $note_stmt = $conn->prepare("INSERT INTO booking_notes (booking_id, note, admin_name, created_at) VALUES (?, ?, ?, NOW())");
            $admin_name = $_SESSION['user_name'] ?? 'Admin';
            $note_stmt->bind_param("iss", $booking_id, $admin_note, $admin_name);
            $note_stmt->execute();
            $note_stmt->close();
        }
        
        $_SESSION['success_message'] = "Booking status updated successfully!";
        header("Location: booking_details.php?id=" . $booking_id);
        exit;
    } else {
        $error_message = "Error updating booking status: " . $update_stmt->error;
    }
    $update_stmt->close();
}

// Handle add note
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    if ($user_role !== 'admin') {
        $_SESSION['error_message'] = "You don't have permission to add notes.";
        header("Location: booking_details.php?id=" . $booking_id);
        exit;
    }

    $note = trim($_POST['note'] ?? '');
    
    if (!empty($note)) {
        $note_stmt = $conn->prepare("INSERT INTO booking_notes (booking_id, note, admin_name, created_at) VALUES (?, ?, ?, NOW())");
        $admin_name = $_SESSION['user_name'] ?? 'Admin';
        $note_stmt->bind_param("iss", $booking_id, $note, $admin_name);
        
        if ($note_stmt->execute()) {
            $_SESSION['success_message'] = "Note added successfully!";
            header("Location: booking_details.php?id=" . $booking_id);
            exit;
        } else {
            $error_message = "Error adding note: " . $note_stmt->error;
        }
        $note_stmt->close();
    } else {
        $error_message = "Note cannot be empty.";
    }
}

// Get booking details
$query = "
    SELECT b.*, u.full_name, u.email as customer_email, u.phone as customer_phone,
           p.name as product_name, p.designer, p.description as product_description,
           p.price as product_price, p.color, p.material, p.work_type,
           COALESCE(pi.filename, 'default.jpg') as product_image
    FROM bookings b
    LEFT JOIN users u ON b.user_id = u.id
    LEFT JOIN products p ON b.product_id = p.id
    LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_main = 1
    WHERE b.id = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $booking_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Booking not found.";
    header("Location: profile.php?tab=bookings");
    exit;
}

$booking_details = $result->fetch_assoc();
$stmt->close();

// Check if user has permission to view this booking
if ($user_role !== 'admin' && $booking_details['user_id'] != $user_id) {
    $_SESSION['error_message'] = "You don't have permission to view this booking.";
    header("Location: profile.php?tab=bookings");
    exit;
}

// Get booking notes
$notes_query = $conn->prepare("SELECT * FROM booking_notes WHERE booking_id = ? ORDER BY created_at DESC");
$notes_query->bind_param("i", $booking_id);
$notes_query->execute();
$notes_result = $notes_query->get_result();
while ($note = $notes_result->fetch_assoc()) {
    $booking_notes[] = $note;
}
$notes_query->close();

// Format dates
$booking_details['start_date_formatted'] = date('F j, Y', strtotime($booking_details['start_date']));
$booking_details['end_date_formatted'] = date('F j, Y', strtotime($booking_details['end_date']));
$booking_details['created_at_formatted'] = date('F j, Y h:i A', strtotime($booking_details['created_at']));

// Get all payment evidence images
$payment_evidence = [];
if (!empty($booking_details['payment_evidence'])) {
    $payment_evidence = explode(',', $booking_details['payment_evidence']);
}

// Handle success/error messages from redirect
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Close connection at the end
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Details | Enku Design</title>
    
    <!-- CSS Libraries -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-gold: #D4AF37;
            --secondary-gold: #B8860B;
            --accent-red: #B22222;
            --dark-charcoal: #2C2C2C;
            --light-cream: #FDF6E3;
            --warm-white: #FFFEF9;
            --text-dark: #333333;
            --text-light: #666666;
            --brown: #3E2723;
            --ethio-green: #0C7C59;
            --deep-burgundy: #7A1C1C;
            --transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            --shadow-sm: 0 5px 15px rgba(0,0,0,0.08);
            --shadow-md: 0 10px 30px rgba(0,0,0,0.12);
            --shadow-lg: 0 15px 50px rgba(0,0,0,0.15);
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text-dark);
            min-height: 100vh;
            line-height: 1.6;
        }
        
        h1, h2, h3, h4, h5, .display-font {
            font-family: 'Playfair Display', serif;
            font-weight: 600;
        }
        
        .page-header {
            background: linear-gradient(135deg, var(--dark-charcoal) 0%, #1a1a1a 100%);
            color: var(--warm-white);
            padding: 60px 0 30px;
            margin-bottom: 40px;
            border-radius: 0 0 30px 30px;
        }
        
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-pending { background: linear-gradient(135deg, #ffc107, #ffb347); color: #000; }
        .status-confirmed { background: linear-gradient(135deg, #28a745, #20c997); color: white; }
        .status-cancelled { background: linear-gradient(135deg, #dc3545, #e35d6a); color: white; }
        .status-completed { background: linear-gradient(135deg, #17a2b8, #0dcaf0); color: white; }
        
        .payment-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-weight: 500;
            font-size: 13px;
        }
        
        .payment-pending { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .payment-paid { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .payment-refunded { background: #cce5ff; color: #004085; border: 1px solid #b8daff; }
        
        .info-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: var(--shadow-sm);
            border: 1px solid rgba(212, 175, 55, 0.1);
            transition: var(--transition);
        }
        
        .info-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-3px);
        }
        
        .info-label {
            color: var(--text-light);
            font-weight: 500;
            font-size: 14px;
            margin-bottom: 5px;
        }
        
        .info-value {
            color: var(--text-dark);
            font-weight: 600;
            font-size: 16px;
        }
        
        .product-image {
            width: 100%;
            height: 300px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 15px;
        }
        
        .image-fallback {
            width: 100%;
            height: 300px;
            background: linear-gradient(135deg, var(--primary-gold), var(--secondary-gold));
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: bold;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-gold), var(--secondary-gold));
            color: white;
            border: none;
            padding: 12px 24px;
            font-weight: 600;
            border-radius: 10px;
            font-size: 14px;
            transition: var(--transition);
        }
        
        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(212, 175, 55, 0.3);
            color: white;
        }
        
        .btn-success-custom {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            border: none;
            padding: 12px 24px;
            font-weight: 600;
            border-radius: 10px;
            font-size: 14px;
            transition: var(--transition);
        }
        
        .btn-success-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(40, 167, 69, 0.3);
            color: white;
        }
        
        .note-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid var(--primary-gold);
        }
        
        .payment-evidence-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .payment-evidence-image:hover {
            transform: scale(1.05);
            box-shadow: var(--shadow-md);
        }
        
        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: var(--shadow-lg);
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--dark-charcoal), #252525);
            color: white;
            border-radius: 15px 15px 0 0;
            padding: 20px;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid rgba(212, 175, 55, 0.2);
            padding: 10px 15px;
            transition: var(--transition);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.2);
        }
        
        .alert-success-custom {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border: 1px solid #155724;
            border-left: 4px solid #155724;
        }
        
        .alert-danger-custom {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            border: 1px solid #721c24;
            border-left: 4px solid #721c24;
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
            background: var(--primary-gold);
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -26px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--primary-gold);
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.2);
        }
        
        @media (max-width: 768px) {
            .page-header {
                padding: 40px 0 20px;
            }
            
            .product-image, .image-fallback {
                height: 200px;
            }
        }
    </style>
</head>
<body>

<!-- Navigation -->
<?php include 'nav.php'; ?>

<!-- Page Header -->
<div class="page-header">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="display-5 fw-bold mb-3">Booking Details</h1>
                <div class="d-flex align-items-center gap-3">
                    <span class="status-badge status-<?php echo $booking_details['status']; ?>">
                        <?php echo ucfirst($booking_details['status']); ?>
                    </span>
                    <span class="payment-badge payment-<?php echo $booking_details['payment_status']; ?>">
                        <?php echo ucfirst($booking_details['payment_status']); ?>
                    </span>
                    <span class="text-light">Booking #<?php echo htmlspecialchars($booking_details['booking_number']); ?></span>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="profile.php?tab=bookings" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-2"></i> Back to Bookings
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <!-- Messages -->
    <?php if ($success_message): ?>
    <div class="alert alert-success-custom alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fas fa-check-circle fa-lg me-3"></i>
        <div class="flex-grow-1">
            <h5 class="alert-heading mb-1">Success!</h5>
            <p class="mb-0"><?php echo $success_message; ?></p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
    <div class="alert alert-danger-custom alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
        <div class="flex-grow-1">
            <h5 class="alert-heading mb-1">Error!</h5>
            <p class="mb-0"><?php echo $error_message; ?></p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Left Column: Booking Info -->
        <div class="col-lg-8">
            <!-- Product Information -->
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-box me-2 text-primary"></i>Product Information</h4>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <?php 
                        $product_image_path = 'uploads/product_images/' . $booking_details['product_image'];
                        $has_product_image = !empty($booking_details['product_image']) && $booking_details['product_image'] != 'default.jpg' && file_exists($product_image_path);
                        ?>
                        
                        <?php if ($has_product_image): ?>
                        <img src="<?php echo $product_image_path; ?>" 
                             class="product-image"
                             alt="<?php echo htmlspecialchars($booking_details['product_name']); ?>"
                             onerror="this.onerror=null; this.src='data:image/svg+xml;utf8,<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"400\" height=\"300\"><rect width=\"400\" height=\"300\" fill=\"%23f0f0f0\"/><text x=\"50%\" y=\"50%\" font-family=\"Arial\" font-size=\"16\" fill=\"%23666\" text-anchor=\"middle\" dy=\".3em\">No Image</text></svg>'">
                        <?php else: ?>
                        <div class="image-fallback">
                            <?php echo strtoupper(substr($booking_details['product_name'], 0, 2)); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-8">
                        <h3 class="mb-3"><?php echo htmlspecialchars($booking_details['product_name']); ?></h3>
                        <div class="row mb-3">
                            <div class="col-6">
                                <div class="info-label">Designer</div>
                                <div class="info-value"><?php echo htmlspecialchars($booking_details['designer']); ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Color</div>
                                <div class="info-value"><?php echo htmlspecialchars($booking_details['color']); ?></div>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-6">
                                <div class="info-label">Material</div>
                                <div class="info-value"><?php echo htmlspecialchars($booking_details['material']); ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Work Type</div>
                                <div class="info-value"><?php echo htmlspecialchars($booking_details['work_type']); ?></div>
                            </div>
                        </div>
                        <div class="info-label">Description</div>
                        <div class="info-value"><?php echo nl2br(htmlspecialchars($booking_details['product_description'])); ?></div>
                    </div>
                </div>
            </div>

            <!-- Rental Details -->
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-calendar-alt me-2 text-primary"></i>Rental Details</h4>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <div class="info-label">Booking Number</div>
                        <div class="info-value"><?php echo htmlspecialchars($booking_details['booking_number']); ?></div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="info-label">Size</div>
                        <div class="info-value"><?php echo htmlspecialchars($booking_details['size']); ?></div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="info-label">Rental Days</div>
                        <div class="info-value"><?php echo $booking_details['rental_days']; ?> day(s)</div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <div class="info-label">Start Date</div>
                        <div class="info-value"><?php echo $booking_details['start_date_formatted']; ?></div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-label">End Date</div>
                        <div class="info-value"><?php echo $booking_details['end_date_formatted']; ?></div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <div class="info-label">Delivery Type</div>
                        <div class="info-value"><?php echo ucfirst($booking_details['delivery_type']); ?></div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-label">Payment Method</div>
                        <div class="info-value"><?php echo ucfirst(str_replace('_', ' ', $booking_details['payment_method'])); ?></div>
                    </div>
                </div>
                <?php if (!empty($booking_details['special_requests'])): ?>
                <div class="mb-3">
                    <div class="info-label">Special Requests</div>
                    <div class="info-value"><?php echo nl2br(htmlspecialchars($booking_details['special_requests'])); ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($booking_details['delivery_address'])): ?>
                <div class="mb-3">
                    <div class="info-label">Delivery Address</div>
                    <div class="info-value"><?php echo nl2br(htmlspecialchars($booking_details['delivery_address'])); ?></div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Payment Evidence (if exists) -->
            <?php if (!empty($payment_evidence)): ?>
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-receipt me-2 text-primary"></i>Payment Evidence</h4>
                <div class="row">
                    <?php foreach ($payment_evidence as $image): ?>
                    <?php if (!empty($image) && $image != 'null'): ?>
                    <div class="col-md-4 mb-3">
                        <?php
                        $image_path = 'uploads/payment_evidence/' . $image;
                        if (file_exists($image_path)):
                        ?>
                        <img src="<?php echo $image_path; ?>" 
                             class="payment-evidence-image"
                             data-bs-toggle="modal" 
                             data-bs-target="#imageModal"
                             data-image="<?php echo $image_path; ?>"
                             alt="Payment Evidence">
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Admin Notes -->
            <?php if (!empty($booking_notes)): ?>
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-sticky-note me-2 text-primary"></i>Admin Notes</h4>
                <div class="timeline">
                    <?php foreach ($booking_notes as $note): ?>
                    <div class="timeline-item">
                        <div class="note-card">
                            <div class="d-flex justify-content-between mb-2">
                                <strong><?php echo htmlspecialchars($note['admin_name']); ?></strong>
                                <small class="text-muted"><?php echo date('M j, Y h:i A', strtotime($note['created_at'])); ?></small>
                            </div>
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($note['note'])); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column: Customer Info & Actions -->
        <div class="col-lg-4">
            <!-- Customer Information -->
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-user me-2 text-primary"></i>Customer Information</h4>
                <div class="mb-3">
                    <div class="info-label">Full Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($booking_details['full_name']); ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($booking_details['customer_email']); ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($booking_details['customer_phone']); ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Emergency Contact</div>
                    <div class="info-value"><?php echo !empty($booking_details['emergency_contact']) ? htmlspecialchars($booking_details['emergency_contact']) : 'N/A'; ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Booking Created</div>
                    <div class="info-value"><?php echo $booking_details['created_at_formatted']; ?></div>
                </div>
            </div>

            <!-- Payment Information -->
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-money-bill-wave me-2 text-primary"></i>Payment Information</h4>
                <div class="mb-3">
                    <div class="info-label">Product Price</div>
                    <div class="info-value">ETB <?php echo number_format($booking_details['product_price'], 2); ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Rental Days</div>
                    <div class="info-value"><?php echo $booking_details['rental_days']; ?> day(s)</div>
                </div>
                <hr>
                <div class="mb-3">
                    <div class="info-label">Total Amount</div>
                    <div class="info-value display-6 fw-bold text-primary">ETB <?php echo number_format($booking_details['total_amount'], 2); ?></div>
                </div>
                <div class="mb-3">
                    <div class="info-label">Payment Status</div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="payment-badge payment-<?php echo $booking_details['payment_status']; ?>">
                            <?php echo ucfirst($booking_details['payment_status']); ?>
                        </span>
                        <?php if ($booking_details['payment_status'] == 'paid'): ?>
                        <i class="fas fa-check-circle text-success"></i>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($booking_details['bank_name'])): ?>
                <div class="mb-3">
                    <div class="info-label">Bank Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($booking_details['bank_name']); ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($booking_details['transaction_id'])): ?>
                <div class="mb-3">
                    <div class="info-label">Transaction ID</div>
                    <div class="info-value"><?php echo htmlspecialchars($booking_details['transaction_id']); ?></div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Admin Actions -->
            <?php if ($user_role === 'admin'): ?>
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-cog me-2 text-primary"></i>Admin Actions</h4>
                
                <!-- Approve Payment Form -->
                <form method="POST" class="mb-4">
                    <h6 class="mb-3"><i class="fas fa-check-circle me-2 text-success"></i>Approve Payment</h6>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Payment Status</label>
                        <select name="payment_status" class="form-select" required>
                            <option value="pending" <?php echo $booking_details['payment_status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="paid" <?php echo $booking_details['payment_status'] == 'paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="refunded" <?php echo $booking_details['payment_status'] == 'refunded' ? 'selected' : ''; ?>>Refunded</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Admin Note (Optional)</label>
                        <textarea name="admin_note" class="form-control" rows="2" placeholder="Add a note about this payment approval..."></textarea>
                    </div>
                    <button type="submit" name="approve_payment" class="btn btn-success-custom w-100">
                        <i class="fas fa-check me-2"></i> Update Payment Status
                    </button>
                </form>
                
                <!-- Update Status Form -->
                <form method="POST" class="mb-4">
                    <h6 class="mb-3"><i class="fas fa-edit me-2 text-warning"></i>Update Booking Status</h6>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Booking Status</label>
                        <select name="status" class="form-select" required>
                            <option value="pending" <?php echo $booking_details['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="confirmed" <?php echo $booking_details['status'] == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="cancelled" <?php echo $booking_details['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="completed" <?php echo $booking_details['status'] == 'completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Admin Note (Optional)</label>
                        <textarea name="admin_note" class="form-control" rows="2" placeholder="Add a note about this status update..."></textarea>
                    </div>
                    <button type="submit" name="update_status" class="btn btn-primary-custom w-100">
                        <i class="fas fa-save me-2"></i> Update Booking Status
                    </button>
                </form>
                
                <!-- Add Note Form -->
                <form method="POST">
                    <h6 class="mb-3"><i class="fas fa-plus-circle me-2 text-info"></i>Add Admin Note</h6>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Note</label>
                        <textarea name="note" class="form-control" rows="3" required placeholder="Enter your note..."></textarea>
                    </div>
                    <button type="submit" name="add_note" class="btn btn-outline-primary w-100">
                        <i class="fas fa-plus me-2"></i> Add Note
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <!-- Quick Actions -->
            <div class="info-card">
                <h4 class="mb-4"><i class="fas fa-bolt me-2 text-primary"></i>Quick Actions</h4>
                <div class="d-grid gap-2">
                    <a href="my_bookings.php" class="btn btn-outline-primary">
                        <i class="fas fa-list me-2"></i> View All Bookings
                    </a>
                    <?php if ($user_role === 'admin'): ?>
                    <a href="admin/bookings.php" class="btn btn-outline-warning">
                        <i class="fas fa-crown me-2"></i> Manage All Bookings
                    </a>
                    <?php endif; ?>
                    <button class="btn btn-outline-secondary" onclick="window.print()">
                        <i class="fas fa-print me-2"></i> Print Details
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Payment Evidence</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" alt="Payment Evidence">
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<?php include 'footer.php'; ?>

<!-- JavaScript Libraries -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"></script>

<script>
// Image Modal
document.addEventListener('DOMContentLoaded', function() {
    const imageModal = document.getElementById('imageModal');
    if (imageModal) {
        imageModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            const imageSrc = button.getAttribute('data-image');
            const modalImage = document.getElementById('modalImage');
            modalImage.src = imageSrc;
        });
    }
    
    // Auto-hide alerts after 5 seconds
    setTimeout(() => {
        document.querySelectorAll('.alert').forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Print styling
    window.addEventListener('beforeprint', function() {
        document.body.classList.add('print-mode');
    });
    
    window.addEventListener('afterprint', function() {
        document.body.classList.remove('print-mode');
    });
});

// Form submission loading
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function() {
        const submitBtn = this.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Processing...';
            submitBtn.disabled = true;
        }
    });
});
</script>

<style>
@media print {
    .page-header, .info-card h4, .btn, form, .col-lg-4 .info-card:last-child {
        display: none !important;
    }
    
    body {
        background: white !important;
        color: black !important;
    }
    
    .info-card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
        margin-bottom: 20px !important;
        break-inside: avoid;
    }
    
    .container {
        max-width: 100% !important;
        padding: 0 !important;
    }
    
    .row {
        display: block !important;
    }
    
    .col-lg-8, .col-lg-4 {
        width: 100% !important;
        max-width: 100% !important;
        flex: none !important;
    }
}
</style>

</body>
</html>