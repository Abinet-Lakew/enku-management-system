<?php
// receipt_functions.php
// This file contains functions for generating receipts

// Function to validate if a date is valid (not null, not zero dates)
function isValidDate($date_string) {
    if (empty($date_string) || 
        $date_string == '0000-00-00' || 
        $date_string == '0000-00-00 00:00:00' || 
        $date_string == '1970-01-01' ||
        strtotime($date_string) === false) {
        return false;
    }
    return true;
}

// Function to format date safely
function formatSafeDate($date_string, $format = 'M d, Y') {
    if (!isValidDate($date_string)) {
        return 'Not set';
    }
    
    $timestamp = strtotime($date_string);
    if (!$timestamp) {
        return 'Not set';
    }
    
    return date($format, $timestamp);
}

// Function to format short date
function formatShortDate($date_string) {
    if (!isValidDate($date_string)) {
        return '';
    }
    
    $timestamp = strtotime($date_string);
    if (!$timestamp) {
        return '';
    }
    
    return date('M d', $timestamp);
}

function generateReceiptHTML($booking, $conn, $user_details) {
    // Get assigned product items - FIXED: Removed pv.color as it doesn't exist
    $items_query = "SELECT 
                        pi.item_code,
                        p.name as product_name,
                        p.designer,
                        bi.size,
                        bi.quantity,
                        bi.price_per_day,
                        bi.rental_days,
                        (bi.price_per_day * bi.rental_days * bi.quantity) as item_total
                    FROM booking_item_assignments bia
                    JOIN product_items pi ON bia.product_item_id = pi.id
                    JOIN booking_items bi ON bia.booking_item_id = bi.id
                    JOIN products p ON bi.product_id = p.id
                    WHERE bia.booking_id = ?
                    ORDER BY p.name, bi.size";
    
    $stmt = $conn->prepare($items_query);
    $stmt->bind_param("i", $booking['id']);
    $stmt->execute();
    $items_result = $stmt->get_result();
    $assigned_items = [];
    $total_items = 0;
    
    while ($item = $items_result->fetch_assoc()) {
        $assigned_items[] = $item;
        $total_items += $item['quantity'];
    }
    $stmt->close();
    
    // If no assigned items, try to get booking items directly
    if (empty($assigned_items)) {
        $backup_query = "SELECT 
                            'N/A' as item_code,
                            p.name as product_name,
                            p.designer,
                            bi.size,
                            bi.quantity,
                            bi.price_per_day,
                            bi.rental_days,
                            (bi.price_per_day * bi.rental_days * bi.quantity) as item_total
                        FROM booking_items bi
                        JOIN products p ON bi.product_id = p.id
                        WHERE bi.booking_id = ?
                        ORDER BY p.name, bi.size";
        
        $backup_stmt = $conn->prepare($backup_query);
        $backup_stmt->bind_param("i", $booking['id']);
        $backup_stmt->execute();
        $backup_result = $backup_stmt->get_result();
        
        while ($item = $backup_result->fetch_assoc()) {
            $assigned_items[] = $item;
            $total_items += $item['quantity'];
        }
        $backup_stmt->close();
    }
    
    // Format dates
    $created_date = formatSafeDate($booking['created_at'], 'F d, Y H:i:s');
    $receipt_date = date('F d, Y H:i:s');
    $start_date = formatSafeDate($booking['calculated_start_date'] ?? $booking['start_date'], 'F d, Y');
    $end_date = formatSafeDate($booking['calculated_end_date'] ?? $booking['estimated_return_date'] ?? $booking['end_date'], 'F d, Y');
    
    // Calculate days
    $rental_days = 0;
    $start_date_raw = $booking['calculated_start_date'] ?? $booking['start_date'];
    $end_date_raw = $booking['calculated_end_date'] ?? $booking['estimated_return_date'] ?? $booking['end_date'];
    
    if ($start_date_raw && $end_date_raw && $start_date_raw != 'Not set' && $end_date_raw != 'Not set') {
        try {
            $start = new DateTime($start_date_raw);
            $end = new DateTime($end_date_raw);
            $rental_days = $start->diff($end)->days + 1; // Inclusive
        } catch (Exception $e) {
            $rental_days = 0;
        }
    }
    
    // Generate receipt HTML
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Receipt - <?php echo htmlspecialchars($booking['booking_number']); ?></title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
                font-family: 'Arial', sans-serif;
            }
            
            body {
                background-color: #f8f9fa;
                padding: 20px;
            }
            
            .receipt-container {
                max-width: 800px;
                margin: 0 auto;
                background: white;
                padding: 40px;
                box-shadow: 0 0 20px rgba(0,0,0,0.1);
                border-radius: 10px;
            }
            
            .receipt-header {
                text-align: center;
                margin-bottom: 40px;
                padding-bottom: 20px;
                border-bottom: 3px solid #4a6bff;
            }
            
            .receipt-header h1 {
                color: #4a6bff;
                margin-bottom: 10px;
                font-size: 2.5em;
            }
            
            .receipt-header .subtitle {
                color: #666;
                font-size: 1.1em;
            }
            
            .company-info {
                background: #f8f9ff;
                padding: 20px;
                border-radius: 8px;
                margin-bottom: 30px;
                border-left: 4px solid #4a6bff;
            }
            
            .customer-info {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 30px;
                margin-bottom: 30px;
            }
            
            .info-box {
                padding: 20px;
                background: #f8f9fa;
                border-radius: 8px;
            }
            
            .info-box h3 {
                color: #4a6bff;
                margin-bottom: 15px;
                font-size: 1.2em;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            
            .info-box p {
                margin-bottom: 8px;
                color: #333;
            }
            
            .items-table {
                width: 100%;
                border-collapse: collapse;
                margin: 30px 0;
            }
            
            .items-table th {
                background: #4a6bff;
                color: white;
                padding: 15px;
                text-align: left;
                font-weight: 600;
            }
            
            .items-table td {
                padding: 15px;
                border-bottom: 1px solid #e9ecef;
            }
            
            .items-table tr:nth-child(even) {
                background: #f8f9fa;
            }
            
            .items-table tr:hover {
                background: #e9ecef;
            }
            
            .total-section {
                text-align: right;
                margin-top: 30px;
                padding-top: 20px;
                border-top: 2px solid #4a6bff;
            }
            
            .total-row {
                display: flex;
                justify-content: flex-end;
                margin-bottom: 10px;
                font-size: 1.1em;
            }
            
            .total-label {
                width: 200px;
                text-align: right;
                padding-right: 20px;
                color: #666;
            }
            
            .total-value {
                width: 150px;
                text-align: right;
                font-weight: 600;
            }
            
            .total-grand {
                font-size: 1.4em;
                color: #4a6bff;
                font-weight: 700;
                margin-top: 10px;
                padding-top: 10px;
                border-top: 2px solid #dee2e6;
            }
            
            .footer {
                margin-top: 40px;
                padding-top: 20px;
                border-top: 1px solid #dee2e6;
                text-align: center;
                color: #666;
            }
            
            .receipt-meta {
                display: flex;
                justify-content: space-between;
                margin-bottom: 20px;
                padding: 15px;
                background: #f8f9fa;
                border-radius: 8px;
                font-size: 0.9em;
            }
            
            .item-code {
                font-family: monospace;
                background: #e9ecef;
                padding: 3px 8px;
                border-radius: 4px;
                font-size: 0.9em;
            }
            
            .barcode {
                text-align: center;
                margin: 30px 0;
                padding: 20px;
                background: #f8f9fa;
                border-radius: 8px;
            }
            
            .print-btn {
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 12px 24px;
                background: #4a6bff;
                color: white;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                display: flex;
                align-items: center;
                gap: 8px;
                box-shadow: 0 4px 12px rgba(74, 107, 255, 0.3);
                z-index: 1000;
            }
            
            .print-btn:hover {
                background: #3a5bff;
                transform: translateY(-2px);
                box-shadow: 0 6px 16px rgba(74, 107, 255, 0.4);
            }
            
            @media print {
                body {
                    padding: 0;
                }
                
                .receipt-container {
                    box-shadow: none;
                    padding: 20px;
                    max-width: 100%;
                }
                
                .print-btn {
                    display: none;
                }
                
                .no-print {
                    display: none;
                }
            }
        </style>
    </head>
    <body>
        <button class="print-btn" onclick="window.print()">
            <i class="fas fa-print"></i> Print Receipt
        </button>
        
        <div class="receipt-container">
            <div class="receipt-header">
                <h1>ENKU DESIGN</h1>
                <p class="subtitle">Premium Fashion Rental Receipt</p>
                <div class="receipt-meta">
                    <div><strong>Receipt #:</strong> RCPT-<?php echo strtoupper($booking['booking_number']); ?></div>
                    <div><strong>Date:</strong> <?php echo $receipt_date; ?></div>
                    <div><strong>Original Booking:</strong> <?php echo $created_date; ?></div>
                </div>
            </div>
            
            <div class="company-info">
                <h2><i class="fas fa-store"></i> Enku Design Rental Services</h2>
                <p>Addis Ababa, Ethiopia</p>
                <p>Phone: +251 911 234 567 | Email: info@enkudesign.com</p>
                <p>Website: www.enkudesign.com</p>
                <p><strong>VAT/TIN:</strong> ET0000123456</p>
            </div>
            
            <div class="customer-info">
                <div class="info-box">
                    <h3><i class="fas fa-user-circle"></i> Customer Information</h3>
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($user_details['full_name']); ?></p>
                    <p><strong>Email:</strong> <?php echo htmlspecialchars($user_details['email']); ?></p>
                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($user_details['phone']); ?></p>
                    <p><strong>Customer ID:</strong> CUST-<?php echo str_pad($user_details['id'], 6, '0', STR_PAD_LEFT); ?></p>
                </div>
                
                <div class="info-box">
                    <h3><i class="fas fa-calendar-alt"></i> Rental Information</h3>
                    <p><strong>Booking #:</strong> <?php echo htmlspecialchars($booking['booking_number']); ?></p>
                    <p><strong>Rental Period:</strong> <?php echo $rental_days; ?> days</p>
                    <p><strong>Start Date:</strong> <?php echo $start_date; ?></p>
                    <p><strong>End Date:</strong> <?php echo $end_date; ?></p>
                    <p><strong>Delivery Type:</strong> <?php echo ucfirst($booking['delivery_type']); ?></p>
                    <?php if ($booking['delivery_type'] === 'delivery'): ?>
                        <p><strong>Delivery Address:</strong> <?php echo htmlspecialchars($booking['delivery_address'] ?? 'Not specified'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (!empty($assigned_items)): ?>
            <h2><i class="fas fa-boxes"></i> Rented Items</h2>
            <table class="items-table">
                <thead>
                    <tr>
                        <th>Item Code</th>
                        <th>Product Name</th>
                        <th>Designer</th>
                        <th>Size</th>
                        <th>Qty</th>
                        <th>Daily Rate</th>
                        <th>Days</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $subtotal = 0;
                    foreach ($assigned_items as $item): 
                        $item_subtotal = $item['item_total'];
                        $subtotal += $item_subtotal;
                    ?>
                    <tr>
                        <td>
                            <span class="item-code"><?php echo htmlspecialchars($item['item_code']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                        <td><?php echo htmlspecialchars($item['designer'] ?? 'Enku Design'); ?></td>
                        <td><?php echo htmlspecialchars($item['size'] ?? 'OS'); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td>ETB <?php echo number_format($item['price_per_day'], 2); ?></td>
                        <td><?php echo $item['rental_days']; ?></td>
                        <td>ETB <?php echo number_format($item_subtotal, 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div class="total-section">
                <div class="total-row">
                    <div class="total-label">Subtotal:</div>
                    <div class="total-value">ETB <?php echo number_format($subtotal, 2); ?></div>
                </div>
                
                <?php if (!empty($booking['delivery_fee']) && $booking['delivery_fee'] > 0): ?>
                <div class="total-row">
                    <div class="total-label">Delivery Fee:</div>
                    <div class="total-value">ETB <?php echo number_format($booking['delivery_fee'], 2); ?></div>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($booking['insurance_fee']) && $booking['insurance_fee'] > 0): ?>
                <div class="total-row">
                    <div class="total-label">Insurance:</div>
                    <div class="total-value">ETB <?php echo number_format($booking['insurance_fee'], 2); ?></div>
                </div>
                <?php endif; ?>
                
                <div class="total-row">
                    <div class="total-label">Deposit:</div>
                    <div class="total-value">ETB <?php echo number_format($booking['deposit_amount'], 2); ?></div>
                </div>
                
                <div class="total-row total-grand">
                    <div class="total-label">Total Amount:</div>
                    <div class="total-value">ETB <?php echo number_format($booking['total_amount'], 2); ?></div>
                </div>
                
                <?php if ($booking['payment_status'] === 'paid'): ?>
                <div class="total-row" style="color: #28a745; font-weight: 600;">
                    <div class="total-label">Payment Status:</div>
                    <div class="total-value">
                        <i class="fas fa-check-circle"></i> PAID
                        <?php if (!empty($booking['payment_method'])): ?>
                            <br><small>(<?php echo ucfirst($booking['payment_method']); ?>)</small>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="barcode no-print">
                <p><strong>Booking Reference:</strong> <?php echo htmlspecialchars($booking['booking_number']); ?></p>
                <div style="font-family: monospace; font-size: 20px; letter-spacing: 2px; padding: 10px; background: white; border: 1px solid #ccc; display: inline-block;">
                    ▮▮ ▮▮▮ ▮▮▮ ▮▮▮ ▮▮▮ ▮▮
                </div>
                <p><small>Scan this code for reference</small></p>
            </div>
            <?php endif; ?>
            
            <div class="footer">
                <p><strong>Terms & Conditions:</strong></p>
                <ol style="text-align: left; margin: 10px 0; padding-left: 20px; font-size: 0.9em;">
                    <li>All items must be returned in their original condition</li>
                    <li>Late returns incur a fee of ETB 500 per day</li>
                    <li>Damages will be charged from the security deposit</li>
                    <li>Deposit will be refunded within 7 business days after return</li>
                    <li>For returns, please contact us at returns@enkudesign.com</li>
                </ol>
                
                <div style="margin-top: 30px; padding: 15px; background: #f8f9fa; border-radius: 5px;">
                    <p>Thank you for choosing Enku Design!</p>
                    <p><i class="fas fa-heart" style="color: #e74c3c;"></i> Look good. Feel confident. Repeat.</p>
                </div>
                
                <div style="margin-top: 20px; font-size: 0.8em; color: #999;">
                    <p>This is a computer-generated receipt. No signature required.</p>
                    <p>Receipt ID: RCPT<?php echo date('YmdHis') . str_pad($booking['id'], 6, '0', STR_PAD_LEFT); ?></p>
                </div>
            </div>
        </div>
        
        <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
        <script>
            // Auto print option
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('print') === 'auto') {
                window.print();
            }
            
            // Add watermark for print
            window.addEventListener('beforeprint', () => {
                const watermark = document.createElement('div');
                watermark.innerHTML = `
                    <div style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; opacity: 0.05; z-index: 9999;">
                        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-45deg); font-size: 100px; color: #000; font-weight: bold;">
                            ENKU DESIGN
                        </div>
                    </div>
                `;
                document.body.appendChild(watermark);
            });
        </script>
    </body>
    </html>
    <?php
    return ob_get_clean();
}
?>