<?php
header("ngrok-skip-browser-warning: true");
// chapa_callback.php - Fixed for your setup
include 'connection.php';

// Log incoming request
$raw_input = file_get_contents("php://input");
error_log("=== CHAPA CALLBACK RECEIVED ===");
error_log("Raw Input: " . $raw_input);

// Parse JSON input
$input = json_decode($raw_input, true);

if (!$input || !isset($input['tx_ref'])) {
    error_log("ERROR: Invalid callback data or missing tx_ref");
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid callback data']);
    exit;
}

$tx_ref = $input['tx_ref'];
$status = isset($input['status']) ? $input['status'] : '';
$transaction_id = isset($input['id']) ? $input['id'] : '';

error_log("Processing callback - TX_REF: $tx_ref, Status: $status, Transaction ID: $transaction_id");

try {
    // Check if booking exists with this reference
    $checkQuery = $conn->prepare("SELECT id, payment_status FROM bookings WHERE chapa_reference = ?");
    $checkQuery->bind_param("s", $tx_ref);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result();
    
    if ($checkResult->num_rows === 0) {
        error_log("ERROR: No booking found with reference: $tx_ref");
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Booking not found']);
        exit;
    }
    
    $booking = $checkResult->fetch_assoc();
    $checkQuery->close();
    
    // Determine payment status
    if ($status === 'success' || $status === 'completed') {
        $payment_status = 'paid';
        $booking_status = 'confirmed';
    } else {
        $payment_status = 'failed';
        $booking_status = 'cancelled';
    }
    
    // Update booking
    $updateQuery = $conn->prepare("
        UPDATE bookings 
        SET payment_status = ?, 
            status = ?,
            chapa_transaction_id = ?,
            updated_at = NOW()
        WHERE chapa_reference = ?
    ");
    
    $updateQuery->bind_param("ssss", $payment_status, $booking_status, $transaction_id, $tx_ref);
    
    if ($updateQuery->execute()) {
        error_log("SUCCESS: Booking updated - Reference: $tx_ref, Status: $payment_status");
        
        // If payment successful, update inventory
        if ($payment_status === 'paid') {
            // Get booking items
            $itemsQuery = $conn->prepare("
                SELECT bi.product_id, bi.size, bi.quantity 
                FROM booking_items bi
                INNER JOIN bookings b ON bi.booking_id = b.id
                WHERE b.chapa_reference = ?
            ");
            $itemsQuery->bind_param("s", $tx_ref);
            $itemsQuery->execute();
            $itemsResult = $itemsQuery->get_result();
            
            while ($item = $itemsResult->fetch_assoc()) {
                // Update product_variants quantity
                $updateInventory = $conn->prepare("
                    UPDATE product_variants 
                    SET quantity = quantity - ? 
                    WHERE product_id = ? AND size = ?
                ");
                $updateInventory->bind_param("iis", 
                    $item['quantity'], 
                    $item['product_id'], 
                    $item['size']
                );
                $updateInventory->execute();
                $updateInventory->close();
            }
            $itemsQuery->close();
            error_log("SUCCESS: Inventory updated for booking: $tx_ref");
        }
        
        http_response_code(200);
        echo json_encode([
            'status' => 'success', 
            'message' => 'Callback processed successfully',
            'booking_status' => $payment_status
        ]);
    } else {
        error_log("ERROR: Failed to update booking - " . $updateQuery->error);
        http_response_code(500);
        echo json_encode([
            'status' => 'error', 
            'message' => 'Database update failed'
        ]);
    }
    
    $updateQuery->close();
    
} catch (Exception $e) {
    error_log("EXCEPTION: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error', 
        'message' => 'Internal server error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>