<?php
session_start();
include 'connection.php';
include 'admin/item_tracking_functions.php'; // Add item tracking functions

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'user') {
    $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';
$payment_initiated = false;
$booking_created = false;
$booking_id = 0;
$manual_payment_instructions = '';

// Get user details
$userQuery = $conn->prepare("SELECT id, first_name, last_name, email, phone, address FROM users WHERE id = ?");
$userQuery->bind_param("i", $user_id);
$userQuery->execute();
$userResult = $userQuery->get_result();
$user = $userResult->fetch_assoc();

if (!$user) {
    die("User not found in database. User ID: $user_id");
}

// Get items for checkout
$items = [];
$total_amount = 0;
$total_items = 0;
$checkout_type = 'cart';

if (isset($_SESSION['direct_checkout_items'])) {
    $checkout_type = 'direct_multi';
    $items = $_SESSION['direct_checkout_items'];
    foreach ($items as $item) {
        $total_amount += $item['item_total'];
        $total_items += $item['quantity'];
    }
} elseif (isset($_SESSION['direct_checkout'])) {
    $checkout_type = 'direct_single';
    $items[] = $_SESSION['direct_checkout'];
    $total_amount = $_SESSION['direct_checkout']['item_total'];
    $total_items = $_SESSION['direct_checkout']['quantity'];
} elseif (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
    $checkout_type = 'cart';
    $items = $_SESSION['cart'];
    foreach ($items as $item) {
        $total_amount += $item['item_total'];
        $total_items += $item['quantity'];
    }
} else {
    $_SESSION['cart_error'] = "No items to checkout.";
    header("Location: cart.php");
    exit;
}

// Check availability before checkout
foreach ($items as $item) {
    $available = getAvailableQuantity($conn, $item['product_id'], $item['size']);
    if ($available < $item['quantity']) {
        $error = "Sorry, only $available item(s) available for size {$item['size']} of {$item['name']}";
        break;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    if (isset($_POST['initiate_chapa_payment'])) {
        // Get form data
        $first_name = $conn->real_escape_string(trim($_POST['first_name']));
        $last_name = $conn->real_escape_string(trim($_POST['last_name']));
        $contact_phone = $conn->real_escape_string(trim($_POST['contact_phone']));
        $emergency_contact = $conn->real_escape_string(trim($_POST['emergency_contact'] ?? ''));
        $contact_email = $conn->real_escape_string(trim($_POST['contact_email']));
        $delivery_address = $conn->real_escape_string(trim($_POST['delivery_address']));
        $special_requests = $conn->real_escape_string(trim($_POST['special_requests'] ?? ''));
        $delivery_type = $conn->real_escape_string(trim($_POST['delivery_type'] ?? 'delivery'));
        
        // Validate required fields
        if (empty($first_name) || empty($last_name) || empty($contact_phone) || empty($contact_email) || empty($delivery_address)) {
            $error = "Please fill in all required fields marked with *";
        } else {
            // Generate booking number
            $booking_number = 'BK-' . date('YmdHis') . '-' . rand(1000, 9999);
            
            // Generate Chapa transaction reference
            $chapa_reference = 'ENKU-' . date('YmdHis') . '-' . rand(1000, 9999);
            
            // Calculate totals
            $booking_items = [];
            $total_rental = 0;
            $total_deposit = 0;
            
            if ($checkout_type === 'direct_multi') {
                foreach ($_SESSION['direct_checkout_items'] as $item) {
                    $booking_items[] = [
                        'product_id' => $item['product_id'],
                        'size' => $item['size'],
                        'quantity' => $item['quantity'],
                        'rental_days' => $item['rental_days'],
                        'start_date' => $item['start_date'],
                        'end_date' => $item['end_date'],
                        'price_per_day' => $item['price_per_day'],
                        'total_price' => $item['total_price'],
                        'deposit_amount' => $item['deposit_amount']
                    ];
                    $total_rental += $item['total_price'];
                    $total_deposit += $item['deposit_amount'];
                }
                $notes = "Quick Checkout - " . count($booking_items) . " sizes";
            } elseif ($checkout_type === 'direct_single') {
                $item = $_SESSION['direct_checkout'];
                $booking_items[] = [
                    'product_id' => $item['product_id'],
                    'size' => $item['size'],
                    'quantity' => $item['quantity'],
                    'rental_days' => $item['rental_days'],
                    'start_date' => $item['start_date'],
                    'end_date' => $item['end_date'],
                    'price_per_day' => $item['price_per_day'],
                    'total_price' => $item['total_price'],
                    'deposit_amount' => $item['deposit_amount']
                ];
                $total_rental = $item['total_price'];
                $total_deposit = $item['deposit_amount'];
                $notes = "Quick Checkout - Product ID: " . $item['product_id'];
            } else {
                foreach ($_SESSION['cart'] as $item) {
                    $booking_items[] = [
                        'product_id' => $item['product_id'],
                        'size' => $item['size'],
                        'quantity' => $item['quantity'],
                        'rental_days' => $item['rental_days'],
                        'start_date' => $item['start_date'],
                        'end_date' => $item['end_date'],
                        'price_per_day' => $item['price_per_day'],
                        'total_price' => $item['total_price'],
                        'deposit_amount' => $item['deposit_amount']
                    ];
                    $total_rental += $item['total_price'];
                    $total_deposit += $item['deposit_amount'];
                }
                $notes = "Cart Checkout - " . count($booking_items) . " items";
            }
            
            $total_amount = $total_rental + $total_deposit;
            
            // Validate email format
            if (!filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid email format";
            } elseif ($total_amount < 10) {
                $error = "Minimum payment amount is 10 ETB for test payments. Your total is " . number_format($total_amount, 2) . " ETB.";
            } else {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Create booking with pending status
                    $bookingQuery = $conn->prepare("
                        INSERT INTO bookings (
                            user_id, first_name, last_name, contact_phone, emergency_contact,
                            contact_email, delivery_address, special_requests, total_amount, 
                            status, payment_status, booking_number, notes, delivery_type,
                            payment_gateway, chapa_reference, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?, ?, ?, 'chapa', ?, NOW())
                    ");
                    
                    $bookingQuery->bind_param(
                        "isssssssdssss",
                        $user_id,
                        $first_name,
                        $last_name,
                        $contact_phone,
                        $emergency_contact,
                        $contact_email,
                        $delivery_address,
                        $special_requests,
                        $total_amount,
                        $booking_number,
                        $notes,
                        $delivery_type,
                        $chapa_reference
                    );
                    
                    if (!$bookingQuery->execute()) {
                        throw new Exception("Execute failed: " . $bookingQuery->error);
                    }
                    
                    $booking_id = $conn->insert_id;
                    $bookingQuery->close();
                    
                    // Store booking items and assign physical items
                    $assigned_items_log = [];
                    
                    foreach ($booking_items as $item) {
                        $itemQuery = $conn->prepare("
                            INSERT INTO booking_items (
                                booking_id, product_id, size, quantity, rental_days,
                                start_date, end_date, price_per_day, total_price, deposit_amount
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        
                        $itemQuery->bind_param(
                            "iisiiissdd",
                            $booking_id,
                            $item['product_id'],
                            $item['size'],
                            $item['quantity'],
                            $item['rental_days'],
                            $item['start_date'],
                            $item['end_date'],
                            $item['price_per_day'],
                            $item['total_price'],
                            $item['deposit_amount']
                        );
                        
                        if (!$itemQuery->execute()) {
                            throw new Exception("Item execute failed: " . $itemQuery->error);
                        }
                        
                        $booking_item_id = $conn->insert_id;
                        $itemQuery->close();
                        
                        // Assign physical items to this booking item
                        $assignment_result = assignItemsToBooking(
                            $conn, 
                            $booking_item_id, 
                            $booking_id, 
                            $item['product_id'], 
                            $item['size'], 
                            $item['quantity']
                        );
                        
                        if (!$assignment_result['success']) {
                            throw new Exception("Item assignment failed: " . $assignment_result['message']);
                        }
                        
                        $assigned_items_log[] = [
                            'product_id' => $item['product_id'],
                            'size' => $item['size'],
                            'assigned_items' => $assignment_result['assigned_items']
                        ];
                    }
                    
                    // Add assigned items to notes
                    if (!empty($assigned_items_log)) {
                        $items_note = "\n\nAssigned Items:";
                        foreach ($assigned_items_log as $log) {
                            $items_note .= "\n- Size {$log['size']}: " . implode(', ', $log['assigned_items']);
                        }
                        
                        $update_notes = $conn->prepare("UPDATE bookings SET notes = CONCAT(notes, ?) WHERE id = ?");
                        $update_notes->bind_param("si", $items_note, $booking_id);
                        $update_notes->execute();
                        $update_notes->close();
                    }
                    
                    $conn->commit();
                    
                    // Mark booking as created
                    $booking_created = true;
                    
                    // Clear cart
                    if ($checkout_type === 'direct_multi') {
                        unset($_SESSION['direct_checkout_items']);
                    } elseif ($checkout_type === 'direct_single') {
                        unset($_SESSION['direct_checkout']);
                    } else {
                        unset($_SESSION['cart']);
                    }
                    
                    // =======================
                    // ALTERNATIVE PAYMENT METHODS
                    // =======================
                    
                    // Check if user selected manual payment
                    if (isset($_POST['payment_method']) && $_POST['payment_method'] === 'manual') {
                        $manual_payment_instructions = generateManualPaymentInstructions($booking_number, $total_amount);
                        
                        // Update booking to indicate manual payment
                        $updateQuery = $conn->prepare("UPDATE bookings SET payment_method = 'manual', notes = CONCAT(notes, ?) WHERE id = ?");
                        $manual_note = "\n\nPayment Instructions: Customer selected manual payment. Instructions sent.";
                        $updateQuery->bind_param("si", $manual_note, $booking_id);
                        $updateQuery->execute();
                        $updateQuery->close();
                        
                        // Store booking ID in session for success page
                        $_SESSION['last_booking_id'] = $booking_id;
                        $_SESSION['last_booking_number'] = $booking_number;
                        
                        // Redirect to success page with manual payment info
                        header("Location: checkout_success.php?id=" . $booking_id . "&manual=1");
                        exit;
                    }
                    
                    // =======================
                    // CHAPA INITIALIZATION (with fallback)
                    // =======================
                    
                    $CHAPA_SECRET_KEY = "CHASECK_TEST-i3AVI4Y5muwJlG3CH6RS0OMmIl411uGb";
                    
                    // Determine base URL dynamically
                    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https://" : "http://";
                    $host = $_SERVER['HTTP_HOST'];
                    $base_url = $protocol . $host;
                    
                    // Try to detect if we're on localhost
                    $is_localhost = (strpos($host, 'localhost') !== false) || 
                                    (strpos($host, '127.0.0.1') !== false) ||
                                    (strpos($host, '192.168') !== false);
                    
                    if ($is_localhost) {
                        // For localhost, use manual payment fallback
                        $manual_payment_instructions = generateManualPaymentInstructions($booking_number, $total_amount);
                        
                        // Update booking for manual payment
                        $updateQuery = $conn->prepare("
                            UPDATE bookings 
                            SET payment_gateway = 'manual_fallback', 
                                payment_status = 'pending',
                                notes = CONCAT(notes, ?) 
                            WHERE id = ?
                        ");
                        $fallback_note = "\n\nChapa payment failed (localhost detected). Using manual payment fallback.";
                        $updateQuery->bind_param("si", $fallback_note, $booking_id);
                        $updateQuery->execute();
                        $updateQuery->close();
                        
                        $_SESSION['last_booking_id'] = $booking_id;
                        $_SESSION['last_booking_number'] = $booking_number;
                        
                        // Redirect to success page with manual payment
                        header("Location: checkout_success.php?id=" . $booking_id . "&manual=1");
                        exit;
                    }
                    
                    // For production/live server, try Chapa
                    $return_url = $base_url . "/checkout_success.php?id=" . $booking_id;
                    $callback_url = $base_url . "/chapa_callback.php";
                    
                    $pay_amount = round((float)$total_amount, 2);
                    
                    // Normalize Ethiopian phone number
                    $phone = preg_replace('/\D/', '', $contact_phone);
                    if (strlen($phone) === 9) {
                        $phone = "251" . $phone;
                    }
                    if (strlen($phone) === 10 && str_starts_with($phone, '0')) {
                        $phone = "251" . substr($phone, 1);
                    }
                    
                    // Prepare payment data
                    $payment_data = [
                        "amount" => number_format($pay_amount, 2, '.', ''),
                        "currency" => "ETB",
                        "email" => $contact_email,
                        "first_name" => $first_name,
                        "last_name" => $last_name,
                        "phone_number" => $phone,
                        "tx_ref" => $chapa_reference,
                        "return_url" => $return_url,
                        "callback_url" => $callback_url,
                        "customization" => [
                            "title" => "Enku Design",
                            "description" => "Booking " . $booking_number
                        ]
                    ];
                    
                    $ch = curl_init("https://api.chapa.co/v1/transaction/initialize");
                    
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => [
                            "Authorization: Bearer $CHAPA_SECRET_KEY",
                            "Content-Type: application/json",
                            "Accept: application/json"
                        ],
                        CURLOPT_POSTFIELDS => json_encode($payment_data),
                        CURLOPT_TIMEOUT => 10, // Shorter timeout for faster fallback
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_SSL_VERIFYHOST => 2,
                    ]);
                    
                    $response = curl_exec($ch);
                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $curl_error = curl_error($ch);
                    curl_close($ch);
                    
                    if ($curl_error || $http_code !== 200) {
                        // Chapa failed, use manual payment fallback
                        throw new Exception("Chapa payment gateway temporarily unavailable. Using manual payment option.");
                    }
                    
                    $result = json_decode($response, true);
                    
                    if (!isset($result['status']) || $result['status'] !== 'success') {
                        // Chapa API error, use manual fallback
                        throw new Exception("Payment gateway error. Please use manual payment option.");
                    }
                    
                    // ✅ SUCCESS → REDIRECT TO CHAPA CHECKOUT
                    $_SESSION['pending_booking_id'] = $booking_id;
                    $_SESSION['last_booking_id'] = $booking_id;
                    $_SESSION['last_booking_number'] = $booking_number;
                    $_SESSION['last_chapa_reference'] = $chapa_reference;
                    
                    $payment_initiated = true;
                    
                    // Redirect to Chapa checkout
                    header("Location: " . $result['data']['checkout_url']);
                    exit;
                    
                } catch (Exception $e) {
                    if ($booking_created && !$payment_initiated) {
                        // Booking was created but payment failed
                        // Don't rollback, just update notes
                        $error_note = "\n\nPayment Gateway Error: " . $e->getMessage() . 
                                     "\nFallback to manual payment initiated.";
                        
                        $updateQuery = $conn->prepare("
                            UPDATE bookings 
                            SET payment_gateway = 'manual_fallback', 
                                notes = CONCAT(notes, ?) 
                            WHERE id = ?
                        ");
                        $updateQuery->bind_param("si", $error_note, $booking_id);
                        $updateQuery->execute();
                        $updateQuery->close();
                        
                        // Generate manual payment instructions
                        $manual_payment_instructions = generateManualPaymentInstructions($booking_number, $total_amount);
                        
                        // Store in session
                        $_SESSION['last_booking_id'] = $booking_id;
                        $_SESSION['last_booking_number'] = $booking_number;
                        
                        // Set success message with manual payment instructions
                        $success = "Booking created successfully! Payment gateway is temporarily unavailable. " . 
                                   "Please use manual payment method below.";
                    } else {
                        $conn->rollback();
                        $error = "Checkout failed: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// Function to generate manual payment instructions
function generateManualPaymentInstructions($booking_number, $total_amount) {
    $instructions = "<h5>Manual Payment Instructions</h5>";
    $instructions .= "<div class='alert alert-info'>";
    $instructions .= "<strong>Booking Number:</strong> " . $booking_number . "<br>";
    $instructions .= "<strong>Amount to Pay:</strong> " . number_format($total_amount, 2) . " ETB<br><br>";
    $instructions .= "<strong>Payment Methods:</strong><br>";
    $instructions .= "1. <strong>CBE Birr:</strong> 1000XXXXXXXXX<br>";
    $instructions .= "2. <strong>TeleBirr:</strong> 0911-XXXXXX<br>";
    $instructions .= "3. <strong>Bank Transfer:</strong><br>";
    $instructions .= "   - Bank: Commercial Bank of Ethiopia<br>";
    $instructions .= "   - Account: 1000XXXXXXXXX<br>";
    $instructions .= "   - Account Name: Enku Design<br><br>";
    $instructions .= "<strong>Important:</strong><br>";
    $instructions .= "- Use Booking Number as payment reference<br>";
    $instructions .= "- Send payment proof to WhatsApp: +251-XXX-XXXXXX<br>";
    $instructions .= "- Your booking will be confirmed within 1 hour after payment verification";
    $instructions .= "</div>";
    
    return $instructions;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
            --chapa-color: #2C3E50;
            --success-color: #28a745;
            --warning-color: #ffc107;
        }
        
        body {
            background: #f8f9fa;
            font-family: 'Inter', sans-serif;
        }
        
        .checkout-header {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            padding: 3rem 0 2rem;
            margin-bottom: 2rem;
            border-radius: 0 0 30px 30px;
        }
        
        .checkout-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
            margin-bottom: 1.5rem;
            border: none;
            overflow: hidden;
        }
        
        .checkout-card-header {
            background: linear-gradient(135deg, #2C3E50 0%, #34495E 100%);
            color: white;
            padding: 1.5rem;
            border-bottom: none;
        }
        
        .checkout-card-body {
            padding: 2rem;
        }
        
        .btn-chapa {
            background: linear-gradient(135deg, #2C3E50 0%, #34495E 100%);
            color: white;
            padding: 1.2rem 2rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-top: 1.5rem;
        }
        
        .btn-manual {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 1.2rem 2rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-top: 1.5rem;
        }
        
        .btn-chapa:hover, .btn-manual:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.15);
        }
        
        .btn-chapa:disabled, .btn-manual:disabled {
            background: #6c757d;
            cursor: not-allowed;
        }
        
        .chapa-features {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            border-left: 4px solid var(--chapa-color);
        }
        
        .manual-features {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            border-left: 4px solid var(--success-color);
        }
        
        .payment-option-card {
            border: 2px solid #dee2e6;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .payment-option-card:hover {
            border-color: var(--primary-color);
            background: #f8f9fa;
        }
        
        .payment-option-card.selected {
            border-color: var(--primary-color);
            background: rgba(212, 175, 55, 0.05);
        }
        
        .payment-icon {
            font-size: 2rem;
            margin-right: 1rem;
            color: var(--chapa-color);
        }
        
        .manual-icon {
            color: var(--success-color);
        }
        
        .chapa-icon {
            color: var(--chapa-color);
        }
        
        .chapa-feature-item, .manual-feature-item {
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
            font-size: 0.95rem;
        }
        
        .chapa-feature-item i, .manual-feature-item i {
            color: var(--success-color);
            margin-right: 12px;
            font-size: 1.2rem;
        }
        
        .order-item {
            display: flex;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 2px solid #f0f0f0;
            transition: background 0.3s ease;
        }
        
        .order-item:hover {
            background: #f8f9fa;
        }
        
        .order-item:last-child {
            border-bottom: none;
        }
        
        .order-item-img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 10px;
            margin-right: 1.5rem;
            border: 3px solid #f0f0f0;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.15);
        }
        
        .required::after {
            content: " *";
            color: #dc3545;
        }
        
        .checkout-type-badge {
            position: absolute;
            top: -12px;
            right: 30px;
            background: var(--success-color);
            color: white;
            padding: 8px 20px;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 600;
            z-index: 1;
            box-shadow: 0 4px 10px rgba(40, 167, 69, 0.3);
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
            padding-bottom: 0.8rem;
            border-bottom: 1px solid #eee;
        }
        
        .summary-total {
            font-size: 1.3rem;
            font-weight: bold;
            padding-top: 1rem;
            margin-top: 1rem;
            border-top: 3px solid #dee2e6;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.98);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }
        
        .loading-spinner {
            width: 70px;
            height: 70px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid var(--chapa-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .test-mode-banner {
            background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%);
            color: #212529;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
            margin-bottom: 1.5rem;
            text-align: center;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.2);
        }
        
        .bank-logos {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 1.5rem;
            justify-content: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .bank-logo {
            width: 50px;
            height: 50px;
            background: white;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: bold;
            color: #444;
            box-shadow: 0 3px 8px rgba(0,0,0,0.1);
        }
        
        .alert-custom {
            border-radius: 12px;
            border: none;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }
        
        .availability-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .availability-good { background: #d4edda; color: #155724; }
        .availability-low { background: #fff3cd; color: #856404; }
        .availability-none { background: #f8d7da; color: #721c24; }
        
        .manual-instructions {
            background: #e7f3ff;
            border: 1px solid #b6d4fe;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            display: none;
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="text-center">
        <div class="loading-spinner"></div>
        <p class="mt-3 fs-5 fw-bold">Processing Payment</p>
        <p class="text-muted">Please wait while we redirect you to secure payment...</p>
    </div>
</div>

<div class="checkout-header">
    <div class="container">
        <h1 class="display-5 fw-bold mb-3">Complete Your Booking</h1>
        <p class="lead mb-0">
            <?php 
            if ($checkout_type === 'direct_multi') {
                echo 'Multi-Size Quick Checkout';
            } elseif ($checkout_type === 'direct_single') {
                echo 'Quick Checkout';
            } else {
                echo 'Cart Checkout';
            }
            ?> - 
            <span class="fw-bold"><?php echo $total_items; ?> item<?php echo $total_items != 1 ? 's' : ''; ?></span>
        </p>
    </div>
</div>

<div class="container pb-5">
    <?php if ($error): ?>
        <div class="alert alert-danger alert-custom alert-dismissible fade show mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                <div>
                    <h5 class="alert-heading mb-1">Checkout Error</h5>
                    <p class="mb-0"><?php echo htmlspecialchars($error); ?></p>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success alert-custom alert-dismissible fade show mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-check-circle fa-2x me-3"></i>
                <div>
                    <h5 class="alert-heading mb-1">Success!</h5>
                    <p class="mb-0"><?php echo htmlspecialchars($success); ?></p>
                    <?php if ($manual_payment_instructions): ?>
                        <div class="mt-3">
                            <?php echo $manual_payment_instructions; ?>
                        </div>
                        <div class="mt-3">
                            <a href="checkout_success.php?id=<?php echo $booking_id; ?>&manual=1" class="btn btn-success">
                                <i class="fas fa-check me-2"></i> View Booking Details
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (!$success && !$booking_created): ?>
    <div class="test-mode-banner">
        <i class="fas fa-vial me-2"></i> Choose your preferred payment method below
    </div>
    
    <form method="POST" id="checkoutForm" novalidate>
        <input type="hidden" name="initiate_chapa_payment" value="1">
        <input type="hidden" name="payment_method" id="payment_method" value="chapa">
        
        <div class="row">
            <!-- Contact Information -->
            <div class="col-lg-8">
                <div class="checkout-card">
                    <div class="checkout-card-header">
                        <h4 class="mb-0"><i class="fas fa-user-circle me-2"></i>Contact Information</h4>
                    </div>
                    <div class="checkout-card-body">
                        <div class="row">
                            <div class="col-md-6 mb-4">
                                <label class="form-label required">First Name</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" 
                                           name="first_name" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6 mb-4">
                                <label class="form-label required">Last Name</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" 
                                           name="last_name" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>"
                                           required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-4">
                                <label class="form-label required">Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" 
                                           name="contact_email" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6 mb-4">
                                <label class="form-label required">Phone Number</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                    <input type="tel" 
                                           name="contact_phone" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                           pattern="^(09|07|251|\+251)[0-9]{8,9}$"
                                           required>
                                </div>
                                <small class="text-muted">Format: 09xxxxxxxx, 07xxxxxxxx, 251xxxxxxxxx, or +251xxxxxxxxx</small>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label required">Delivery Address</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                                <textarea name="delivery_address" 
                                          class="form-control" 
                                          rows="3"
                                          required><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label required">Delivery Type</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-truck"></i></span>
                                <select name="delivery_type" class="form-select" required>
                                    <option value="delivery" selected>Home Delivery</option>
                                    <option value="pickup">Store Pickup</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Special Requests</label>
                            <textarea name="special_requests" class="form-control" rows="2" placeholder="Any special instructions..."></textarea>
                        </div>
                    </div>
                </div>
                
                <!-- Order Items -->
                <div class="checkout-card">
                    <div class="checkout-card-header">
                        <h4 class="mb-0"><i class="fas fa-shopping-bag me-2"></i>Order Summary</h4>
                    </div>
                    <div class="checkout-card-body">
                        <?php foreach ($items as $item): 
                            $available = getAvailableQuantity($conn, $item['product_id'], $item['size']);
                            $availability_class = $available >= $item['quantity'] ? 'availability-good' : 
                                                ($available > 0 ? 'availability-low' : 'availability-none');
                        ?>
                        <div class="order-item">
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center mb-2">
                                    <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($item['name']); ?></h6>
                                    <span class="availability-badge <?php echo $availability_class; ?>">
                                        <?php echo $available; ?> available
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <span class="badge bg-primary px-3 py-2">Size: <?php echo htmlspecialchars($item['size']); ?></span>
                                    <span class="badge bg-secondary px-3 py-2">Qty: <?php echo $item['quantity']; ?></span>
                                    <span class="badge bg-info text-dark px-3 py-2"><?php echo $item['rental_days']; ?> days</span>
                                </div>
                                <small class="text-muted">Each item will be tracked with a unique code</small>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold fs-4">
                                    <?php echo number_format($item['item_total'], 2); ?> ETB
                                </div>
                                <small class="text-muted">Includes deposit</small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        
                        <div class="mt-4 pt-4 border-top">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong class="fs-5">Total Amount:</strong>
                                    <p class="text-muted mb-0">Includes rental + deposit</p>
                                </div>
                                <div class="fs-2 fw-bold text-success">
                                    <?php echo number_format($total_amount, 2); ?> ETB
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Order Summary & Payment -->
            <div class="col-lg-4">
                <div class="sticky-top" style="top: 20px;">
                    <!-- Payment Method Selection -->
                    <div class="checkout-card mb-4">
                        <div class="checkout-card-header position-relative">
                            <h4 class="mb-0"><i class="fas fa-credit-card me-2"></i>Payment Method</h4>
                        </div>
                        <div class="checkout-card-body">
                            <!-- Chapa Option -->
                            <div class="payment-option-card selected" id="chapaOption" onclick="selectPayment('chapa')">
                                <div class="d-flex align-items-center">
                                    <div class="payment-icon chapa-icon">
                                        <i class="fas fa-credit-card"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-1">Chapa Online Payment</h6>
                                        <p class="text-muted mb-0">Pay instantly with all Ethiopian banks</p>
                                    </div>
                                    <div class="ms-auto">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="payment_radio" id="chapaRadio" checked>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Manual Payment Option -->
                            <div class="payment-option-card" id="manualOption" onclick="selectPayment('manual')">
                                <div class="d-flex align-items-center">
                                    <div class="payment-icon manual-icon">
                                        <i class="fas fa-money-bill-wave"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-1">Manual Payment</h6>
                                        <p class="text-muted mb-0">Bank transfer, CBE Birr, or TeleBirr</p>
                                    </div>
                                    <div class="ms-auto">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="payment_radio" id="manualRadio">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Details -->
                    <div class="checkout-card">
                        <div class="checkout-card-header position-relative">
                            <h4 class="mb-0"><i class="fas fa-receipt me-2"></i>Payment Details</h4>
                        </div>
                        <div class="checkout-card-body">
                            <div class="summary-row">
                                <span>Subtotal</span>
                                <span class="fw-bold"><?php echo number_format($total_amount, 2); ?> ETB</span>
                            </div>
                            
                            <!-- Chapa Features (shown by default) -->
                            <div id="chapaFeatures">
                                <?php if ($total_amount < 10): ?>
                                <div class="alert alert-warning mt-3">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>Minimum Amount Required:</strong> 10 ETB for Chapa test payments
                                </div>
                                <?php endif; ?>
                                
                                <div class="chapa-features mt-3">
                                    <div class="chapa-feature-item">
                                        <i class="fas fa-check"></i>
                                        <span>All Ethiopian banks supported</span>
                                    </div>
                                    <div class="chapa-feature-item">
                                        <i class="fas fa-check"></i>
                                        <span>Secure SSL encrypted payment</span>
                                    </div>
                                    <div class="chapa-feature-item">
                                        <i class="fas fa-check"></i>
                                        <span>Instant payment confirmation</span>
                                    </div>
                                </div>
                                
                                <!-- Bank Logos -->
                                <div class="bank-logos mt-3">
                                    <div class="bank-logo">CBE</div>
                                    <div class="bank-logo">Awash</div>
                                    <div class="bank-logo">Dashen</div>
                                    <div class="bank-logo">Abyssinia</div>
                                    <div class="bank-logo">Abay</div>
                                    <div class="bank-logo">+15</div>
                                </div>
                            </div>
                            
                            <!-- Manual Payment Instructions (hidden by default) -->
                            <div id="manualFeatures" class="manual-features" style="display: none;">
                                <div class="manual-feature-item">
                                    <i class="fas fa-check"></i>
                                    <span>Bank transfer or mobile money</span>
                                </div>
                                <div class="manual-feature-item">
                                    <i class="fas fa-check"></i>
                                    <span>Payment confirmation within 1 hour</span>
                                </div>
                                <div class="manual-feature-item">
                                    <i class="fas fa-check"></i>
                                    <span>Booking reserved for 24 hours</span>
                                </div>
                                
                                <div class="manual-instructions" id="manualInstructions">
                                    <h6><i class="fas fa-info-circle me-2"></i>Payment Instructions:</h6>
                                    <p class="small mb-2">1. Complete payment via CBE Birr, TeleBirr, or bank transfer</p>
                                    <p class="small mb-2">2. Send payment proof to WhatsApp: +251-XXX-XXXXXX</p>
                                    <p class="small mb-0">3. Your booking will be confirmed after verification</p>
                                </div>
                            </div>
                            
                            <div class="form-check mt-4 mb-3">
                                <input class="form-check-input" type="checkbox" id="termsCheck" required>
                                <label class="form-check-label" for="termsCheck">
                                    I agree to the <a href="terms.php" class="text-decoration-none fw-bold">Terms & Conditions</a>
                                </label>
                            </div>
                            
                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="trackingCheck" required>
                                <label class="form-check-label" for="trackingCheck">
                                    I understand that each item will be tracked with a unique code
                                </label>
                            </div>
                            
                            <!-- Chapa Payment Button -->
                            <button type="submit" 
                                    class="btn btn-chapa"
                                    id="chapaSubmitBtn"
                                    <?php echo ($total_amount < 10) ? 'disabled' : ''; ?>>
                                <i class="fas fa-lock me-2"></i> 
                                <?php echo ($total_amount < 10) ? 'Minimum 10 ETB Required' : 'Pay with Chapa'; ?>
                            </button>
                            
                            <!-- Manual Payment Button -->
                            <button type="submit" 
                                    class="btn btn-manual"
                                    id="manualSubmitBtn"
                                    style="display: none;">
                                <i class="fas fa-money-bill-wave me-2"></i> 
                                Continue with Manual Payment
                            </button>
                            
                            <p class="text-center text-muted mt-3 mb-0">
                                <i class="fas fa-shield-alt me-1"></i> Your payment is secure and encrypted
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    let selectedPaymentMethod = 'chapa';
    
    function selectPayment(method) {
        selectedPaymentMethod = method;
        document.getElementById('payment_method').value = method;
        
        // Update UI
        document.getElementById('chapaOption').classList.toggle('selected', method === 'chapa');
        document.getElementById('manualOption').classList.toggle('selected', method === 'manual');
        
        document.getElementById('chapaRadio').checked = method === 'chapa';
        document.getElementById('manualRadio').checked = method === 'manual';
        
        // Show/hide features
        document.getElementById('chapaFeatures').style.display = method === 'chapa' ? 'block' : 'none';
        document.getElementById('manualFeatures').style.display = method === 'manual' ? 'block' : 'none';
        
        // Show/hide buttons
        document.getElementById('chapaSubmitBtn').style.display = method === 'chapa' ? 'flex' : 'none';
        document.getElementById('manualSubmitBtn').style.display = method === 'manual' ? 'flex' : 'none';
        
        // Show manual instructions
        if (method === 'manual') {
            document.getElementById('manualInstructions').style.display = 'block';
        }
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('checkoutForm');
        const chapaSubmitBtn = document.getElementById('chapaSubmitBtn');
        const manualSubmitBtn = document.getElementById('manualSubmitBtn');
        const termsCheck = document.getElementById('termsCheck');
        const trackingCheck = document.getElementById('trackingCheck');
        const loadingOverlay = document.getElementById('loadingOverlay');
        
        form.addEventListener('submit', function(event) {
            event.preventDefault();
            
            if (!termsCheck.checked) {
                alert('Please agree to the Terms & Conditions to proceed.');
                termsCheck.focus();
                return false;
            }
            
            if (!trackingCheck.checked) {
                alert('Please acknowledge the item tracking policy.');
                trackingCheck.focus();
                return false;
            }
            
            // Only show loading for Chapa payments
            if (selectedPaymentMethod === 'chapa' && loadingOverlay) {
                loadingOverlay.style.display = 'flex';
            }
            
            // Disable buttons to prevent double submission
            if (selectedPaymentMethod === 'chapa') {
                chapaSubmitBtn.disabled = true;
                chapaSubmitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Processing...';
            } else {
                manualSubmitBtn.disabled = true;
                manualSubmitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Creating Booking...';
            }
            
            form.submit();
        });
        
        // Form validation
        const requiredFields = form.querySelectorAll('[required]');
        requiredFields.forEach(field => {
            field.addEventListener('blur', function() {
                if (!this.value.trim()) {
                    this.classList.add('is-invalid');
                } else {
                    this.classList.remove('is-invalid');
                }
            });
        });
        
        // Phone number validation
        const phoneInput = document.querySelector('input[name="contact_phone"]');
        if (phoneInput) {
            phoneInput.addEventListener('input', function() {
                const pattern = /^(09|07|251|\+251)[0-9]{8,9}$/;
                if (!pattern.test(this.value)) {
                    this.classList.add('is-invalid');
                } else {
                    this.classList.remove('is-invalid');
                }
            });
        }
    });
</script>

</body>
</html>