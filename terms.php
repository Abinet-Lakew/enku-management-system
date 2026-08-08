<?php
header("ngrok-skip-browser-warning: true");
session_start();
$page_title = "Terms & Conditions";

// Check if user came from checkout page
$from_checkout = isset($_GET['from_checkout']) || 
                 (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'checkout.php') !== false);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms & Conditions | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #d4af37;
            --secondary-color: #1e3c72;
            --text-color: #333;
            --light-bg: #f8f9fa;
            --border-color: #e0e0e0;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--text-color);
            line-height: 1.6;
            background-color: var(--light-bg);
        }
        
        .terms-header {
            background: linear-gradient(135deg, var(--secondary-color) 0%, #2a5298 100%);
            color: white;
            padding: 5rem 0 3rem;
            margin-bottom: 3rem;
            position: relative;
            overflow: hidden;
        }
        
        .terms-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,224L48,213.3C96,203,192,181,288,181.3C384,181,480,203,576,192C672,181,768,139,864,128C960,117,1056,139,1152,149.3C1248,160,1344,160,1392,160L1440,160L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>');
            background-size: cover;
            background-position: bottom;
        }
        
        .terms-header h1 {
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 1rem;
            position: relative;
        }
        
        .terms-header .lead {
            opacity: 0.9;
            font-weight: 300;
            position: relative;
        }
        
        .terms-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 15px;
        }
        
        .terms-sidebar {
            position: sticky;
            top: 30px;
            height: fit-content;
        }
        
        .terms-sidebar .nav-link {
            color: #555;
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 5px;
            font-weight: 500;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }
        
        .terms-sidebar .nav-link:hover {
            color: var(--secondary-color);
            background-color: rgba(30, 60, 114, 0.05);
            border-left: 3px solid var(--primary-color);
        }
        
        .terms-sidebar .nav-link.active {
            color: var(--secondary-color);
            background-color: rgba(30, 60, 114, 0.1);
            border-left: 3px solid var(--primary-color);
            font-weight: 600;
        }
        
        .terms-content {
            background: white;
            border-radius: 12px;
            padding: 3rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            margin-bottom: 3rem;
        }
        
        .terms-section {
            margin-bottom: 3rem;
            scroll-margin-top: 30px;
        }
        
        .terms-section:last-child {
            margin-bottom: 0;
        }
        
        .section-title {
            color: var(--secondary-color);
            font-weight: 700;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--primary-color);
            position: relative;
        }
        
        .section-title::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 60px;
            height: 2px;
            background: var(--primary-color);
        }
        
        .highlight-box {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.08) 0%, rgba(30, 60, 114, 0.03) 100%);
            border-left: 4px solid var(--primary-color);
            padding: 1.5rem;
            border-radius: 8px;
            margin: 1.5rem 0;
        }
        
        .warning-box {
            background: linear-gradient(135deg, rgba(220, 53, 69, 0.08) 0%, rgba(255, 193, 7, 0.03) 100%);
            border-left: 4px solid #dc3545;
            padding: 1.5rem;
            border-radius: 8px;
            margin: 1.5rem 0;
        }
        
        .info-box {
            background: linear-gradient(135deg, rgba(13, 110, 253, 0.08) 0%, rgba(25, 135, 84, 0.03) 100%);
            border-left: 4px solid #0d6efd;
            padding: 1.5rem;
            border-radius: 8px;
            margin: 1.5rem 0;
        }
        
        .term-item {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid var(--border-color);
        }
        
        .term-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .term-title {
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .term-title i {
            color: var(--primary-color);
        }
        
        .fee-table {
            width: 100%;
            border-collapse: collapse;
            margin: 1.5rem 0;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        .fee-table th {
            background: var(--secondary-color);
            color: white;
            font-weight: 600;
            padding: 1rem;
            text-align: left;
        }
        
        .fee-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            vertical-align: top;
        }
        
        .fee-table tr:nth-child(even) {
            background-color: rgba(0, 0, 0, 0.015);
        }
        
        .fee-table tr:hover {
            background-color: rgba(212, 175, 55, 0.03);
        }
        
        .badge-primary {
            background-color: var(--primary-color);
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-right: 8px;
        }
        
        .badge-secondary {
            background-color: var(--secondary-color);
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-right: 8px;
        }
        
        /* Back to Checkout Button - LEFT SIDE */
        .back-to-checkout-btn {
            position: fixed;
            bottom: 30px;
            left: 30px;
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            padding: 15px 25px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1rem;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 6px 20px rgba(212, 175, 55, 0.3);
            transition: all 0.3s ease;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(20px);
            border: none;
            cursor: pointer;
        }
        
        .back-to-checkout-btn.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        
        .back-to-checkout-btn:hover {
            background: linear-gradient(135deg, #c19b2c 0%, var(--primary-color) 100%);
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(212, 175, 55, 0.4);
            color: white;
            text-decoration: none;
        }
        
        .back-to-checkout-btn:active {
            transform: translateY(-1px);
        }
        
        .acceptance-box {
            background: linear-gradient(135deg, rgba(25, 135, 84, 0.08) 0%, rgba(13, 110, 253, 0.03) 100%);
            border: 2px solid #198754;
            border-radius: 10px;
            padding: 2rem;
            margin-top: 2rem;
            text-align: center;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px solid var(--border-color);
        }
        
        .btn-checkout-back {
            background: linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
        }
        
        .btn-checkout-back:hover {
            background: linear-gradient(135deg, #c19b2c 0%, var(--primary-color) 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(212, 175, 55, 0.3);
            color: white;
        }
        
        .btn-secondary-outline {
            background: white;
            color: var(--secondary-color);
            border: 2px solid var(--secondary-color);
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
        }
        
        .btn-secondary-outline:hover {
            background: var(--secondary-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(30, 60, 114, 0.2);
        }
        
        @media (max-width: 768px) {
            .terms-content {
                padding: 2rem 1.5rem;
            }
            
            .terms-header {
                padding: 3rem 0 2rem;
            }
            
            .fee-table {
                font-size: 0.9rem;
            }
            
            .fee-table th,
            .fee-table td {
                padding: 0.75rem;
            }
            
            .back-to-checkout-btn {
                bottom: 20px;
                left: 20px;
                right: auto;
                padding: 12px 20px;
                font-size: 0.9rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn-checkout-back,
            .btn-secondary-outline {
                width: 100%;
                justify-content: center;
            }
        }
        
        .timeline-item {
            position: relative;
            padding-left: 2rem;
            margin-bottom: 1.5rem;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 8px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--primary-color);
        }
        
        .timeline-item::after {
            content: '';
            position: absolute;
            left: 5px;
            top: 20px;
            bottom: -1.5rem;
            width: 2px;
            background: var(--border-color);
        }
        
        .timeline-item:last-child::after {
            display: none;
        }
        
        .accept-checkbox {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 2rem;
            border: 2px solid #e9ecef;
        }
        
        .accept-checkbox label {
            font-weight: 500;
            color: var(--secondary-color);
        }
        
        .accept-checkbox .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        /* Rental Terms Specific Styling */
        .rental-card {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
        }
        
        .rental-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-color: var(--primary-color);
        }
        
        .rental-card .card-title {
            color: var(--secondary-color);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .rental-card .card-text {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0;
        }
        
        .rental-badge {
            background: var(--primary-color);
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .color-swatch {
            width: 20px;
            height: 20px;
            border-radius: 4px;
            display: inline-block;
            margin-right: 8px;
            vertical-align: middle;
        }
        
        .color-primary {
            background-color: var(--primary-color);
        }
        
        .color-secondary {
            background-color: var(--secondary-color);
        }
        
        /* Professional refinements */
        .text-muted-light {
            color: #666 !important;
        }
        
        .border-light {
            border-color: #e9ecef !important;
        }
        
        .shadow-subtle {
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05) !important;
        }
        
        .bg-soft-primary {
            background-color: rgba(212, 175, 55, 0.05) !important;
        }
        
        .bg-soft-secondary {
            background-color: rgba(30, 60, 114, 0.05) !important;
        }
        
        .text-primary-dark {
            color: #a8821c !important;
        }
        
        .text-secondary-light {
            color: #2a5298 !important;
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<!-- Back to Checkout Button (Floating on LEFT side) -->
<?php if ($from_checkout): ?>
<button class="back-to-checkout-btn" id="backToCheckoutBtn">
    <i class="fas fa-arrow-left"></i>
    <span>Back to Checkout</span>
</button>
<?php endif; ?>

<!-- Header -->
<div class="terms-header">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <h1 class="display-4 fw-bold">Terms & Conditions</h1>
                <p class="lead mb-4">Last Updated: <?php echo date('F d, Y'); ?></p>
                <p class="mb-0">Please read these terms carefully before using Enku Design's rental services.</p>
                
                <?php if ($from_checkout): ?>
                <div class="alert alert-light mt-3 d-inline-block" style="background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); max-width: 600px;">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Important:</strong> You must accept these terms to complete your checkout.
                </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-4 text-lg-end">
                <div class="d-inline-block bg-white text-dark p-3 rounded-3 shadow">
                    <i class="fas fa-file-contract fa-3x text-primary mb-2"></i>
                    <h5 class="mb-1">Legal Agreement</h5>
                    <small>By using our service, you agree to these terms</small>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="container terms-container">
    <div class="row">
        <!-- Sidebar Navigation -->
        <div class="col-lg-3 mb-4">
            <div class="terms-sidebar">
                <div class="list-group list-group-flush">
                    <a class="nav-link active" href="#section-overview">
                        <i class="fas fa-home me-2"></i> Overview
                    </a>
                    <a class="nav-link" href="#section-rental">
                        <i class="fas fa-calendar-alt me-2"></i> Rental Terms
                    </a>
                    <a class="nav-link" href="#section-payments">
                        <i class="fas fa-credit-card me-2"></i> Payments & Fees
                    </a>
                    <a class="nav-link" href="#section-refunds">
                        <i class="fas fa-undo me-2"></i> Refunds & Deposits
                    </a>
                    <a class="nav-link" href="#section-late">
                        <i class="fas fa-clock me-2"></i> Late Returns
                    </a>
                    <a class="nav-link" href="#section-damage">
                        <i class="fas fa-exclamation-triangle me-2"></i> Damage & Loss
                    </a>
                    <a class="nav-link" href="#section-cancellation">
                        <i class="fas fa-ban me-2"></i> Cancellations
                    </a>
                    <a class="nav-link" href="#section-privacy">
                        <i class="fas fa-shield-alt me-2"></i> Privacy Policy
                    </a>
                    <a class="nav-link" href="#section-liability">
                        <i class="fas fa-balance-scale me-2"></i> Liability
                    </a>
                    <a class="nav-link" href="#section-contact">
                        <i class="fas fa-headset me-2"></i> Contact & Support
                    </a>

                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-9">
            <div class="terms-content">
                <!-- Overview Section -->
                <section id="section-overview" class="terms-section">
                    <h2 class="section-title">1. Overview & Agreement</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-handshake"></i> Acceptance of Terms</h4>
                        <p>By accessing and using the Enku Design rental platform, you acknowledge that you have read, understood, and agree to be bound by these Terms and Conditions. If you do not agree with any part of these terms, you must not use our services.</p>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-user-check"></i> Eligibility Requirements</h4>
                        <p>To rent from Enku Design, you must:</p>
                        <div class="timeline-item">
                            <strong>Be at least 18 years old</strong>
                            <p class="mb-0">Valid government-issued ID required for verification</p>
                        </div>
                        <div class="timeline-item">
                            <strong>Have a valid payment method</strong>
                            <p class="mb-0">All major credit/debit cards and mobile money accepted</p>
                        </div>
                        <div class="timeline-item">
                            <strong>Provide accurate contact information</strong>
                            <p class="mb-0">Including phone number and delivery address</p>
                        </div>
                    </div>
                    
                    <div class="highlight-box">
                        <h5><i class="fas fa-lightbulb me-2"></i> Important Note</h5>
                        <p class="mb-0">These terms constitute a legally binding agreement between you and Enku Design. We reserve the right to update these terms at any time, with changes effective upon posting.</p>
                    </div>
                </section>
                
                <!-- Rental Terms Section -->
                <section id="section-rental" class="terms-section">
                    <h2 class="section-title">2. Rental Terms & Conditions</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-calendar-check"></i> Rental Period</h4>
                        <p>The rental period begins on the confirmed start date and ends on the specified return date. All items must be returned by 6:00 PM on the return date unless an extension has been approved.</p>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-truck"></i> Delivery & Pickup</h4>
                        <p>Delivery and pickup services are available within Addis Ababa. Delivery fees vary based on location and will be clearly displayed during checkout. Customers must be present to receive and return items.</p>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-edit"></i> Extension Requests</h4>
                        <p>Extensions must be requested at least 24 hours before the scheduled return time. Approval is subject to item availability. Additional rental charges will apply for approved extensions.</p>
                    </div>
                    
                    <div class="info-box">
                        <h5><i class="fas fa-clipboard-check me-2"></i> Inspection Protocol</h5>
                        <p class="mb-2">Upon delivery and return, our staff will conduct a joint inspection with you to:</p>
                        <ul class="mb-0">
                            <li>Verify item condition</li>
                            <li>Note any pre-existing damage</li>
                            <li>Confirm item count and accessories</li>
                        </ul>
                    </div>
                </section>
                
                <!-- Payments & Fees Section -->
                <section id="section-payments" class="terms-section">
                    <h2 class="section-title">3. Payments, Fees & Charges</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-money-bill-wave"></i> Payment Structure</h4>
                        <p>All rentals require full payment upfront, consisting of:</p>
                        <table class="fee-table">
                            <thead>
                                <tr>
                                    <th>Fee Type</th>
                                    <th>Description</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="badge-primary">Rental Fee</span></td>
                                    <td>Daily rate × rental days</td>
                                    <td>Variable</td>
                                </tr>
                                <tr>
                                    <td><span class="badge-secondary">Security Deposit</span></td>
                                    <td>Refundable after return inspection</td>
                                    <td>30-50% of item value</td>
                                </tr>
                                <tr>
                                    <td><span class="badge-primary">Delivery Fee</span></td>
                                    <td>Based on location (if applicable)</td>
                                    <td>50-200 ETB</td>
                                </tr>
                                <tr>
                                    <td><span class="badge-secondary">Cleaning Fee</span></td>
                                    <td>For excessively dirty items</td>
                                    <td>100-300 ETB</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-clock"></i> Late Return Fees</h4>
                        <p>Late returns incur additional charges calculated as follows:</p>
                        <div class="warning-box">
                            <h6><i class="fas fa-exclamation-circle me-2"></i> Late Return Charges</h6>
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>First 2 hours:</strong> 20% of daily rate</p>
                                    <p class="mb-1"><strong>2-6 hours:</strong> 50% of daily rate</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>6-24 hours:</strong> Full day rate</p>
                                    <p class="mb-0"><strong>Beyond 24 hours:</strong> Additional day + 25% penalty</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
                
                <!-- Refunds & Deposits Section -->
                <section id="section-refunds" class="terms-section">
                    <h2 class="section-title">4. Refunds & Security Deposits</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-undo"></i> Deposit Refund Policy</h4>
                        <p>Security deposits are refunded within <strong>3-5 business days</strong> after item return, subject to the following conditions:</p>
                        
                        <div class="timeline-item">
                            <strong>Full Refund</strong>
                            <p>Items returned on time, in original condition, clean and undamaged</p>
                        </div>
                        
                        <div class="timeline-item">
                            <strong>Partial Refund</strong>
                            <p>Minor stains or wrinkles: 100-300 ETB cleaning fee deducted</p>
                        </div>
                        
                        <div class="timeline-item">
                            <strong>No Refund</strong>
                            <p>Significant damage, loss, or items returned excessively late</p>
                        </div>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-exchange-alt"></i> Cancellation Refunds</h4>
                        <p>Cancellation refunds depend on when the cancellation occurs:</p>
                        <table class="fee-table">
                            <thead>
                                <tr>
                                    <th>Cancellation Time</th>
                                    <th>Refund Amount</th>
                                    <th>Conditions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>More than 48 hours before rental</td>
                                    <td>100% refund</td>
                                    <td>Full refund of all payments</td>
                                </tr>
                                <tr>
                                    <td>24-48 hours before rental</td>
                                    <td>50% refund</td>
                                    <td>50% of rental fee, full deposit refund</td>
                                </tr>
                                <tr>
                                    <td>Less than 24 hours before rental</td>
                                    <td>No refund</td>
                                    <td>Deposit refunded only</td>
                                </tr>
                                <tr>
                                    <td>After delivery</td>
                                    <td>No refund</td>
                                    <td>No exceptions</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                
                <!-- Late Returns Section -->
                <section id="section-late" class="terms-section">
                    <h2 class="section-title">5. Late Return Policy</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-hourglass-half"></i> Grace Period</h4>
                        <p>We provide a <strong>30-minute grace period</strong> beyond the scheduled return time without additional charges. After this period, late fees apply as specified in Section 3.</p>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-phone-alt"></i> Communication Requirements</h4>
                        <p>If you anticipate being late, you must:</p>
                        <div class="warning-box">
                            <ul class="mb-0">
                                <li>Contact us at least 2 hours before the scheduled return time</li>
                                <li>Provide an estimated new return time</li>
                                <li>Accept any applicable late fees</li>
                                <li>Understand that items may be reserved for other customers</li>
                            </ul>
                        </div>
                        <p class="mt-3">Failure to communicate may result in additional penalties and affect future rental privileges.</p>
                    </div>
                </section>
                
                <!-- Damage & Loss Section -->
                <section id="section-damage" class="terms-section">
                    <h2 class="section-title">6. Damage, Loss & Theft</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-tools"></i> Damage Assessment</h4>
                        <p>All damage is assessed by our trained staff and categorized as follows:</p>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card h-100 border-light shadow-subtle bg-soft-primary">
                                    <div class="card-body">
                                        <h6 class="text-success"><i class="fas fa-check-circle me-2"></i>Normal Wear</h6>
                                        <p class="small mb-0 text-muted-light">Minor wrinkles, light dust - No charge</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card h-100 border-light shadow-subtle bg-soft-primary">
                                    <div class="card-body">
                                        <h6 class="text-warning"><i class="fas fa-exclamation-triangle me-2"></i>Minor Damage</h6>
                                        <p class="small mb-0 text-muted-light">Small stains, loose threads - 100-500 ETB</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mt-3">
                                <div class="card h-100 border-light shadow-subtle bg-soft-primary">
                                    <div class="card-body">
                                        <h6 class="text-danger"><i class="fas fa-times-circle me-2"></i>Major Damage</h6>
                                        <p class="small mb-0 text-muted-light">Tears, significant stains - Up to 50% of item value</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mt-3">
                                <div class="card h-100 border-light shadow-subtle bg-soft-primary">
                                    <div class="card-body">
                                        <h6 class="text-dark"><i class="fas fa-ban me-2"></i>Total Loss</h6>
                                        <p class="small mb-0 text-muted-light">Irreparable damage or theft - Full item value + 25%</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-shield-alt"></i> Theft Protection</h4>
                        <p>Customers are responsible for rented items until they are returned to our staff. In case of theft:</p>
                        <div class="warning-box">
                            <h6><i class="fas fa-exclamation-triangle me-2"></i> Theft Protocol</h6>
                            <ul class="mb-0">
                                <li>File a police report within 24 hours</li>
                                <li>Provide case number to Enku Design</li>
                                <li>Security deposit will be forfeited</li>
                                <li>Additional charges may apply up to full item value</li>
                            </ul>
                        </div>
                    </div>
                </section>
                
                <!-- Cancellation Section -->
                <section id="section-cancellation" class="terms-section">
                    <h2 class="section-title">7. Cancellation Policy</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-calendar-times"></i> Customer Cancellations</h4>
                        <p>Customers may cancel bookings through their account dashboard or by contacting customer service. Refund eligibility follows the schedule in Section 4.</p>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-store-slash"></i> Merchant Cancellations</h4>
                        <p>Enku Design reserves the right to cancel bookings under the following circumstances:</p>
                        <ul>
                            <li>Item unavailable due to unforeseen circumstances</li>
                            <li>Suspected fraudulent activity</li>
                            <li>Violation of rental terms</li>
                            <li>Force majeure events</li>
                        </ul>
                        <p>In such cases, customers will receive a <strong>full refund</strong> within 5 business days.</p>
                    </div>
                </section>
                
                <!-- Privacy Policy Section -->
                <section id="section-privacy" class="terms-section">
                    <h2 class="section-title">8. Privacy & Data Protection</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-database"></i> Data Collection</h4>
                        <p>We collect and process the following information:</p>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="rental-card">
                                    <h6 class="card-title">Personal Information</h6>
                                    <ul class="small mb-0">
                                        <li>Name, email, phone number</li>
                                        <li>Delivery address</li>
                                        <li>Payment information (encrypted)</li>
                                        <li>ID verification documents</li>
                                    </ul>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="rental-card">
                                    <h6 class="card-title">Usage Data</h6>
                                    <ul class="small mb-0">
                                        <li>Rental history</li>
                                        <li>Payment history</li>
                                        <li>Communication records</li>
                                        <li>Device and browser information</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-lock"></i> Data Usage & Protection</h4>
                        <p>Your data is used for:</p>
                        <div class="highlight-box">
                            <ul class="mb-0">
                                <li><strong>Processing rentals and payments</strong> - To fulfill your orders</li>
                                <li><strong>Delivery coordination</strong> - To ensure timely delivery</li>
                                <li><strong>Customer support</strong> - To assist with inquiries</li>
                                <li><strong>Legal compliance</strong> - To meet regulatory requirements</li>
                                <li><strong>Service improvement</strong> - Using anonymized data</li>
                            </ul>
                        </div>
                        <p class="mt-3">We implement industry-standard security measures including encryption, secure servers, and access controls to protect your information.</p>
                    </div>
                </section>
                
                <!-- Liability Section -->
                <section id="section-liability" class="terms-section">
                    <h2 class="section-title">9. Liability & Limitations</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-user-injured"></i> Customer Liability</h4>
                        <p>Customers assume full responsibility for:</p>
                        <div class="warning-box">
                            <ul class="mb-0">
                                <li>Proper care and handling of rented items</li>
                                <li>Returning items on time and in specified condition</li>
                                <li>Costs associated with damage, loss, or theft</li>
                                <li>Any injuries caused by misuse of rented items</li>
                            </ul>
                        </div>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-building"></i> Company Liability</h4>
                        <p>Enku Design's liability is limited to:</p>
                        <div class="info-box">
                            <ul class="mb-0">
                                <li>Refund of rental fees for unavailable items</li>
                                <li>Replacement of defective items (at our discretion)</li>
                                <li>Maximum liability not exceeding total rental amount</li>
                            </ul>
                        </div>
                        <p class="mt-3">We are not liable for:</p>
                        <div class="highlight-box">
                            <ul class="mb-0">
                                <li>Consequential or incidental damages</li>
                                <li>Loss of data or profits</li>
                                <li>Injuries from proper item use</li>
                                <li>Events beyond reasonable control</li>
                            </ul>
                        </div>
                    </div>
                </section>
                
                <!-- Contact Section -->
                <section id="section-contact" class="terms-section">
                    <h2 class="section-title">10. Contact & Dispute Resolution</h2>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-headset"></i> Customer Support</h4>
                        <p>For questions, concerns, or disputes:</p>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="rental-card text-center">
                                    <i class="fas fa-phone fa-2x text-primary mb-3"></i>
                                    <h6 class="card-title">Phone Support</h6>
                                    <p class="card-text mb-1"><strong>Primary:</strong> +251 11 123 4567</p>
                                    <p class="card-text mb-0"><strong>WhatsApp:</strong> +251 91 123 4567</p>
                                    <small class="text-muted">9:00 AM - 8:00 PM, 7 days/week</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="rental-card text-center">
                                    <i class="fas fa-envelope fa-2x text-primary mb-3"></i>
                                    <h6 class="card-title">Email Support</h6>
                                    <p class="card-text mb-1"><strong>General:</strong> info@enkudesign.com</p>
                                    <p class="card-text mb-0"><strong>Support:</strong> support@enkudesign.com</p>
                                    <small class="text-muted">Response within 24 hours</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="term-item">
                        <h4 class="term-title"><i class="fas fa-gavel"></i> Dispute Resolution</h4>
                        <p>In case of disputes:</p>
                        <div class="timeline-item">
                            <strong>Step 1: Informal Resolution</strong>
                            <p>Contact customer support within 7 days of the issue</p>
                        </div>
                        <div class="timeline-item">
                            <strong>Step 2: Formal Complaint</strong>
                            <p>Submit written complaint via email with supporting evidence</p>
                        </div>
                        <div class="timeline-item">
                            <strong>Step 3: Mediation</strong>
                            <p>If unresolved, parties agree to mediation in Addis Ababa</p>
                        </div>
                        <div class="timeline-item">
                            <strong>Step 4: Legal Action</strong>
                            <p>As last resort, disputes will be settled in Ethiopian courts</p>
                        </div>
                    </div>
                    
                    <div class="acceptance-box">
                        <h4><i class="fas fa-file-signature me-2"></i> Acceptance Confirmation</h4>
                        <p>By using Enku Design's services, you confirm that you have read, understood, and agree to all terms and conditions outlined in this document.</p>
                        <p class="mb-0"><strong>Document Version:</strong> 2.1 | <strong>Effective Date:</strong> <?php echo date('F d, Y'); ?></p>
                    </div>
                    
                    <!-- Acceptance Checkbox and Action Buttons -->
                    <?php if ($from_checkout): ?>
                    <div class="accept-checkbox">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="acceptTermsCheckbox">
                            <label class="form-check-label" for="acceptTermsCheckbox">
                                <strong>I have read, understood, and agree to all terms and conditions stated above.</strong>
                            </label>
                        </div>
                    </div>
                    
                    <div class="action-buttons">
                        <button class="btn btn-checkout-back" onclick="goBackToCheckout()" id="acceptAndContinueBtn" disabled>
                            <i class="fas fa-check-circle me-2"></i> Accept & Continue to Checkout
                        </button>
                        <button class="btn btn-secondary-outline" onclick="window.print()">
                            <i class="fas fa-print me-2"></i> Print Terms
                        </button>
                        <button class="btn btn-secondary-outline" onclick="downloadPDF()">
                            <i class="fas fa-download me-2"></i> Download PDF
                        </button>
                    </div>
                    <?php else: ?>
                    <div class="text-center mt-5 pt-3 border-top">
                        <p class="text-muted mb-2">
                            <i class="fas fa-print me-1"></i>
                            <a href="javascript:void(0)" onclick="window.print()" class="text-decoration-none">Print Terms</a> | 
                            <a href="javascript:void(0)" onclick="downloadPDF()" class="text-decoration-none ms-2">Download PDF</a>
                        </p>
                        <p class="small text-muted mb-0">© <?php echo date('Y'); ?> Enku Design. All rights reserved.</p>
                    </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Function to go back to checkout
    function goBackToCheckout() {
        <?php if ($from_checkout): ?>
        // Check if terms are accepted
        const termsCheckbox = document.getElementById('acceptTermsCheckbox');
        if (!termsCheckbox.checked) {
            alert('Please accept the terms and conditions to continue with checkout.');
            termsCheckbox.focus();
            return false;
        }
        
        // Store acceptance in localStorage or sessionStorage
        localStorage.setItem('termsAccepted', 'true');
        sessionStorage.setItem('termsAccepted', 'true');
        
        // Determine how to go back
        if (document.referrer && document.referrer.includes('checkout.php')) {
            // Go back to previous page (checkout)
            window.history.back();
        } else {
            // Redirect to checkout page
            window.location.href = 'checkout.php';
        }
        <?php else: ?>
        // For non-checkout users, go to home
        window.location.href = 'index.php';
        <?php endif; ?>
    }
    
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            
            const targetId = this.getAttribute('href');
            if(targetId === '#') return;
            
            const targetElement = document.querySelector(targetId);
            if(targetElement) {
                // Update active state in sidebar
                document.querySelectorAll('.terms-sidebar .nav-link').forEach(link => {
                    link.classList.remove('active');
                });
                this.classList.add('active');
                
                // Smooth scroll to target
                window.scrollTo({
                    top: targetElement.offsetTop - 100,
                    behavior: 'smooth'
                });
            }
        });
    });
    
    // Show/hide back to checkout button on scroll (LEFT side)
    const backToCheckoutBtn = document.getElementById('backToCheckoutBtn');
    
    if (backToCheckoutBtn) {
        window.addEventListener('scroll', function() {
            if (window.pageYOffset > 300) {
                backToCheckoutBtn.classList.add('show');
            } else {
                backToCheckoutBtn.classList.remove('show');
            }
        });
        
        // Add click event to floating button
        backToCheckoutBtn.addEventListener('click', goBackToCheckout);
    }
    
    // Highlight current section in sidebar on scroll
    window.addEventListener('scroll', function() {
        const sections = document.querySelectorAll('.terms-section');
        const scrollPosition = window.pageYOffset + 150;
        
        let currentSection = '';
        
        sections.forEach(section => {
            const sectionTop = section.offsetTop;
            const sectionHeight = section.clientHeight;
            
            if (scrollPosition >= sectionTop && scrollPosition < sectionTop + sectionHeight) {
                currentSection = section.getAttribute('id');
            }
        });
        
        document.querySelectorAll('.terms-sidebar .nav-link').forEach(link => {
            link.classList.remove('active');
            if (link.getAttribute('href') === `#${currentSection}`) {
                link.classList.add('active');
            }
        });
    });
    
    // PDF Download function (placeholder)
    function downloadPDF() {
        alert('PDF download functionality coming soon! For now, please use the print function.');
        // In production, you would link to an actual PDF file
        // window.open('terms.pdf', '_blank');
    }
    
    // Terms acceptance checkbox handler
    const acceptTermsCheckbox = document.getElementById('acceptTermsCheckbox');
    const acceptAndContinueBtn = document.getElementById('acceptAndContinueBtn');
    
    if (acceptTermsCheckbox && acceptAndContinueBtn) {
        acceptTermsCheckbox.addEventListener('change', function() {
            acceptAndContinueBtn.disabled = !this.checked;
        });
        
        // Check if already accepted
        if (localStorage.getItem('termsAccepted') === 'true' || 
            sessionStorage.getItem('termsAccepted') === 'true') {
            acceptTermsCheckbox.checked = true;
            acceptAndContinueBtn.disabled = false;
        }
    }
    
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Auto-accept if user scrolls to bottom (optional feature)
    <?php if ($from_checkout): ?>
    window.addEventListener('scroll', function() {
        const scrollPosition = window.pageYOffset;
        const windowHeight = window.innerHeight;
        const documentHeight = document.documentElement.scrollHeight;
        
        // If user scrolls to near bottom (90%), auto-check the acceptance checkbox
        if ((scrollPosition + windowHeight) >= (documentHeight - 100)) {
            const checkbox = document.getElementById('acceptTermsCheckbox');
            if (checkbox && !checkbox.checked) {
                checkbox.checked = true;
                if (acceptAndContinueBtn) {
                    acceptAndContinueBtn.disabled = false;
                }
                
                // Show a notification
                const notification = document.createElement('div');
                notification.className = 'alert alert-success alert-dismissible fade show';
                notification.style.position = 'fixed';
                notification.style.bottom = '100px';
                notification.style.right = '30px';
                notification.style.zIndex = '1001';
                notification.style.maxWidth = '300px';
                notification.innerHTML = `
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Terms Accepted!</strong>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                document.body.appendChild(notification);
                
                // Auto-dismiss after 5 seconds
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.remove();
                    }
                }, 5000);
            }
        }
    });
    <?php endif; ?>
    
    // Add keyboard shortcut for going back to checkout (Ctrl+B)
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'b' && <?php echo $from_checkout ? 'true' : 'false'; ?>) {
            e.preventDefault();
            goBackToCheckout();
        }
    });
    
    // Show scroll percentage indicator
    window.addEventListener('scroll', function() {
        const scrollPosition = window.pageYOffset;
        const windowHeight = window.innerHeight;
        const documentHeight = document.documentElement.scrollHeight;
        const scrollPercentage = (scrollPosition / (documentHeight - windowHeight)) * 100;
        
        // Update back button text based on scroll percentage
        const backButton = document.getElementById('backToCheckoutBtn');
        if (backButton) {
            if (scrollPercentage > 80) {
                backButton.innerHTML = '<i class="fas fa-check-circle"></i><span>Ready to Checkout</span>';
                backButton.style.background = 'linear-gradient(135deg, #28a745 0%, #20c997 100%)';
            } else {
                backButton.innerHTML = '<i class="fas fa-arrow-left"></i><span>Back to Checkout</span>';
                backButton.style.background = 'linear-gradient(135deg, var(--primary-color) 0%, #c19b2c 100%)';
            }
        }
    });
</script>

</body>
</html>