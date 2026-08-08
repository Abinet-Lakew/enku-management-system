<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// Initialize variables
$error = '';
$success = '';
$form_data = [];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and validate form data
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    
    // Store form data for repopulation
    $form_data = [
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'subject' => $subject,
        'message' => $message
    ];
    
    // Validate required fields
    $errors = [];
    
    if (empty($name)) {
        $errors[] = "Name is required.";
    } elseif (strlen($name) > 100) {
        $errors[] = "Name must be less than 100 characters.";
    }
    
    if (empty($email)) {
        $errors[] = "Email address is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email must be less than 100 characters.";
    }
    
    if (!empty($phone) && strlen($phone) > 20) {
        $errors[] = "Phone number must be less than 20 characters.";
    }
    
    if (!empty($subject) && strlen($subject) > 200) {
        $errors[] = "Subject must be less than 200 characters.";
    }
    
    if (empty($message)) {
        $errors[] = "Message is required.";
    }
    
    // If no errors, insert into database
    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO contact_messages 
                (name, email, phone, subject, message, status, created_at) 
                VALUES (?, ?, ?, ?, ?, 'unread', NOW())
            ");
            
            $stmt->bind_param("sssss", $name, $email, $phone, $subject, $message);
            
            if ($stmt->execute()) {
                $success = "Thank you for your message! We'll get back to you soon.";
                // Clear form data after successful submission
                $form_data = [];
                
                // Send email notification (optional)
                // $this->sendEmailNotification($name, $email, $subject, $message);
                
            } else {
                $error = "Sorry, there was an error submitting your message. Please try again.";
            }
            
            $stmt->close();
            
        } catch (Exception $e) {
            $error = "Database error: " . $e->getMessage();
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Get cart count for badge
$cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us | Enku Design - Traditional Ethiopian Dress Rentals</title>
    <meta name="description" content="Get in touch with Enku Design for traditional Ethiopian dress rentals. Contact our team for inquiries, support, and bookings.">
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Animate.css -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --gold: #D4AF37;
            --dark-gold: #B8860B;
            --light-gold: #F4D03F;
            --cream-gold: #FFF8DC;
            --rich-gold: #C5A028;
            --warm-gold: #E6B325;
            --accent-red: #8B0000;
            --dark-red: #660000;
            --dark-charcoal: #1A1A1A;
            --light-cream: #FDF6E3;
            --warm-white: #FFFEF9;
            --soft-gray: #F5F5F5;
            --medium-gray: #E8E8E8;
            --text-dark: #2C1810;
            --text-light: #5D4037;
            --brown: #3E2723;
            --facebook-blue: #1877F2;
            --instagram-purple: #E4405F;
            --twitter-blue: #1DA1F2;
            --youtube-red: #FF0000;
            --linkedin-blue: #0A66C2;
            --pinterest-red: #BD081C;
            --tiktok-black: #000000;
            --whatsapp-green: #25D366;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            background: linear-gradient(135deg, #FFF8DC 0%, #FFFEF9 100%);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        h1, h2, h3, h4, h5 {
            font-family: 'Playfair Display', serif;
            font-weight: 600;
        }
        
        /* Enhanced Hero Section */
        .contact-hero {
            position: relative;
            min-height: 80vh;
            background: linear-gradient(rgba(26, 26, 26, 0.9), rgba(42, 32, 10, 0.9)), 
                        url('https://images.unsplash.com/photo-1515378791036-0648a3ef77b2?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            color: var(--warm-white);
            padding: 150px 0 100px;
            display: flex;
            align-items: center;
            overflow: hidden;
        }
        
        .contact-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(212, 175, 55, 0.2), rgba(196, 160, 40, 0.3));
            z-index: 1;
        }
        
        .floating-elements {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 1;
        }
        
        .floating-element {
            position: absolute;
            background: rgba(212, 175, 55, 0.15);
            border-radius: 50%;
            animation: float 6s ease-in-out infinite;
        }
        
        .fe1 {
            width: 120px;
            height: 120px;
            top: 20%;
            left: 10%;
            animation-delay: 0s;
        }
        
        .fe2 {
            width: 80px;
            height: 80px;
            bottom: 30%;
            right: 15%;
            animation-delay: 2s;
        }
        
        .fe3 {
            width: 60px;
            height: 60px;
            top: 40%;
            right: 25%;
            animation-delay: 4s;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }
        
        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 800px;
            margin: 0 auto;
            text-align: center;
        }
        
        .hero-title {
            font-size: 3.8rem;
            font-weight: 800;
            margin-bottom: 25px;
            text-shadow: 2px 2px 8px rgba(0,0,0,0.5);
            background: linear-gradient(to right, var(--gold), var(--light-gold), #FFD700);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            animation: titleGlow 3s ease-in-out infinite alternate;
        }
        
        @keyframes titleGlow {
            from { text-shadow: 0 0 20px rgba(212, 175, 55, 0.5); }
            to { text-shadow: 0 0 30px rgba(212, 175, 55, 0.8), 0 0 40px rgba(212, 175, 55, 0.6); }
        }
        
        .hero-subtitle {
            font-size: 1.4rem;
            margin-bottom: 40px;
            color: var(--cream-gold);
            font-weight: 300;
            letter-spacing: 0.8px;
            line-height: 1.8;
            opacity: 0.95;
        }
        
        .hero-badge {
            display: inline-block;
            background: rgba(212, 175, 55, 0.25);
            backdrop-filter: blur(10px);
            padding: 12px 30px;
            border-radius: 50px;
            border: 2px solid var(--gold);
            margin-bottom: 30px;
        }
        
        .badge-text {
            color: var(--gold);
            font-weight: 600;
            letter-spacing: 2px;
            font-size: 0.9rem;
        }
        
        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        
        .loading-overlay.show {
            opacity: 1;
            visibility: visible;
        }
        
        .loading-spinner {
            width: 70px;
            height: 70px;
            border: 5px solid rgba(212, 175, 55, 0.2);
            border-radius: 50%;
            border-top-color: var(--gold);
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Contact Form Section */
        .contact-form-section {
            padding: 120px 0;
            background: linear-gradient(135deg, #FFFEF9 0%, #FFF8DC 100%);
        }
        
        .form-card {
            background: white;
            border-radius: 30px;
            box-shadow: 0 25px 60px rgba(212, 175, 55, 0.15);
            padding: 50px;
            border: 3px solid var(--gold);
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }
        
        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(to right, var(--gold), var(--rich-gold));
        }
        
        .form-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M11 18c3.866 0 7-3.134 7-7s-3.134-7-7-7-7 3.134-7 7 3.134 7 7 7zm48 25c3.866 0 7-3.134 7-7s-3.134-7-7-7-7 3.134-7 7 3.134 7 7 7zm-43-7c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zm63 31c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zM34 90c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zm56-76c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zM12 86c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm28-65c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm23-11c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm-6 60c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm29 22c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zM32 63c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm57-13c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm-9-21c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM60 91c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM35 41c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM12 60c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2z' fill='%23d4af37' fill-opacity='0.05' fill-rule='evenodd'/%3E%3C/svg%3E");
            opacity: 0.3;
            z-index: 0;
        }
        
        .form-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 35px 70px rgba(212, 175, 55, 0.25);
            border-color: var(--rich-gold);
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 40px;
            position: relative;
            z-index: 1;
        }
        
        .form-title {
            font-size: 2.8rem;
            color: var(--text-dark);
            margin-bottom: 15px;
            font-weight: 700;
            background: linear-gradient(to right, var(--gold), var(--dark-gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .form-subtitle {
            color: var(--text-light);
            font-size: 1.2rem;
            max-width: 600px;
            margin: 0 auto;
            line-height: 1.6;
        }
        
        /* Enhanced Alert Messages */
        .alert-container {
            position: fixed;
            top: 30px;
            right: 30px;
            z-index: 9999;
            min-width: 350px;
            max-width: 400px;
        }
        
        .alert-custom {
            border-radius: 20px;
            border: none;
            padding: 25px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            animation: slideInRight 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            backdrop-filter: blur(10px);
            border-left: 6px solid transparent;
        }
        
        .alert-success {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.1), rgba(212, 175, 55, 0.2));
            color: #5d4037;
            border-left-color: var(--gold);
        }
        
        .alert-danger {
            background: linear-gradient(135deg, rgba(139, 0, 0, 0.1), rgba(139, 0, 0, 0.2));
            color: #5d4037;
            border-left-color: var(--accent-red);
        }
        
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @keyframes slideOutRight {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }
        
        /* FIXED: Enhanced Form Inputs - Working Version */
        .form-group {
            position: relative;
            margin-bottom: 35px;
            z-index: 1;
        }
        
        .form-label {
            position: absolute;
            top: -10px;
            left: 15px;
            color: var(--text-light);
            background: white;
            padding: 0 10px;
            font-size: 0.9rem;
            font-weight: 500;
            pointer-events: none;
            z-index: 2;
            transition: all 0.3s ease;
            opacity: 0;
            transform: translateY(10px);
        }
        
        .form-label.active {
            opacity: 1;
            transform: translateY(0);
            color: var(--gold);
            font-weight: 600;
        }
        
        .form-control {
            width: 100%;
            padding: 18px 20px;
            border: 2px solid var(--medium-gray);
            border-radius: 15px;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            background: white;
            color: var(--text-dark);
            z-index: 1;
            position: relative;
            height: auto;
            line-height: 1.5;
        }
        
        .form-control:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.2);
            transform: translateY(-2px);
            outline: none;
            padding-top: 22px;
            padding-bottom: 14px;
        }
        
        .form-control.has-value {
            padding-top: 22px;
            padding-bottom: 14px;
        }
        
        .form-control::placeholder {
            color: var(--text-light);
            opacity: 0.7;
            font-size: 1rem;
        }
        
        .form-control:focus::placeholder {
            opacity: 0.5;
        }
        
        .form-control.error {
            border-color: var(--accent-red);
            box-shadow: 0 0 0 4px rgba(139, 0, 0, 0.1);
        }
        
        .error-message {
            color: var(--accent-red);
            font-size: 0.85rem;
            margin-top: 8px;
            padding-left: 5px;
            display: none;
        }
        
        /* Character Counter - Fixed positioning */
        .char-counter {
            position: absolute;
            bottom: -22px;
            right: 15px;
            font-size: 0.8rem;
            color: var(--text-light);
            background: white;
            padding: 2px 8px;
            border-radius: 10px;
            z-index: 3;
        }
        
        .char-counter.warning {
            color: var(--warm-gold);
            font-weight: 600;
        }
        
        .char-counter.danger {
            color: var(--accent-red);
            font-weight: bold;
        }
        
        /* Enhanced Submit Button - FIXED */
        .btn-submit {
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            color: var(--text-dark);
            border: none;
            padding: 20px 50px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1.2rem;
            letter-spacing: 0.8px;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.3);
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            text-transform: uppercase;
            cursor: pointer;
            pointer-events: auto !important;
            z-index: 10;
        }
        
        .btn-submit::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.7s ease;
        }
        
        .btn-submit:hover {
            background: linear-gradient(135deg, var(--rich-gold), var(--gold));
            transform: translateY(-5px) scale(1.02);
            box-shadow: 0 20px 40px rgba(212, 175, 55, 0.4);
            color: var(--text-dark);
        }
        
        .btn-submit:hover::before {
            left: 100%;
        }
        
        .btn-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none !important;
        }
        
        .btn-submit.loading {
            background: var(--medium-gray);
            cursor: wait;
        }
        
        /* Social Connect Section */
        .social-connect-section {
            padding: 100px 0;
            background: linear-gradient(135deg, var(--dark-charcoal) 0%, #2C1810 100%);
            color: var(--warm-white);
            position: relative;
            overflow: hidden;
        }
        
        .social-connect-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(to right, var(--gold), var(--rich-gold));
            z-index: 1;
        }
        
        .social-connect-section::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(to right, var(--rich-gold), var(--gold));
            z-index: 1;
        }
        
        .social-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 30px;
            margin-top: 50px;
        }
        
        .social-card {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 25px;
            padding: 40px 30px;
            text-align: center;
            backdrop-filter: blur(10px);
            border: 2px solid rgba(212, 175, 55, 0.3);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-decoration: none;
            color: var(--warm-white);
            position: relative;
            overflow: hidden;
            z-index: 1;
        }
        
        .social-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, var(--facebook-blue) 0%, #166FE5 100%);
            opacity: 0;
            transition: opacity 0.4s ease;
            z-index: -1;
        }
        
        .social-card.facebook::before {
            background: linear-gradient(135deg, var(--facebook-blue) 0%, #166FE5 100%);
        }
        
        .social-card.instagram::before {
            background: linear-gradient(45deg, #405DE6, #5851DB, #833AB4, #C13584, #E1306C, #FD1D1D);
        }
        
        .social-card.twitter::before {
            background: linear-gradient(135deg, var(--twitter-blue) 0%, #1A91DA 100%);
        }
        
        .social-card.youtube::before {
            background: linear-gradient(135deg, var(--youtube-red) 0%, #CC0000 100%);
        }
        
        .social-card.linkedin::before {
            background: linear-gradient(135deg, var(--linkedin-blue) 0%, #004182 100%);
        }
        
        .social-card.pinterest::before {
            background: linear-gradient(135deg, var(--pinterest-red) 0%, #9C0C1C 100%);
        }
        
        .social-card.tiktok::before {
            background: linear-gradient(135deg, var(--tiktok-black) 0%, #25F4EE 50%, #FE2C55 100%);
        }
        
        .social-card.whatsapp::before {
            background: linear-gradient(135deg, var(--whatsapp-green) 0%, #128C7E 100%);
        }
        
        .social-card:hover {
            transform: translateY(-15px) scale(1.05);
            border-color: var(--gold);
            box-shadow: 0 20px 40px rgba(0,0,0,0.5);
            color: white;
        }
        
        .social-card:hover::before {
            opacity: 1;
        }
        
        .social-icon {
            width: 90px;
            height: 90px;
            background: rgba(212, 175, 55, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            font-size: 2.5rem;
            color: var(--gold);
            box-shadow: 0 10px 20px rgba(0,0,0,0.3);
            transition: all 0.3s ease;
            position: relative;
            z-index: 2;
            border: 2px solid var(--gold);
        }
        
        .social-card:hover .social-icon {
            transform: rotateY(180deg) scale(1.2);
            background: white;
            border-color: white;
        }
        
        .social-card.facebook:hover .social-icon {
            color: var(--facebook-blue);
        }
        
        .social-card.instagram:hover .social-icon {
            background: radial-gradient(circle at 30% 107%, #fdf497 0%, #fdf497 5%, #fd5949 45%, #d6249f 60%, #285AEB 90%);
            color: white;
        }
        
        .social-card.twitter:hover .social-icon {
            color: var(--twitter-blue);
        }
        
        .social-card.youtube:hover .social-icon {
            color: var(--youtube-red);
        }
        
        .social-card.linkedin:hover .social-icon {
            color: var(--linkedin-blue);
        }
        
        .social-card.pinterest:hover .social-icon {
            color: var(--pinterest-red);
        }
        
        .social-card.tiktok:hover .social-icon {
            color: white;
            background: linear-gradient(45deg, #25F4EE, #FE2C55);
        }
        
        .social-card.whatsapp:hover .social-icon {
            color: var(--whatsapp-green);
        }
        
        .social-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 10px;
            position: relative;
            z-index: 2;
            color: var(--gold);
        }
        
        .social-handle {
            font-size: 1.2rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }
        
        .social-card:hover .social-handle {
            opacity: 1;
            font-weight: 500;
            color: white;
        }
        
        .social-card:hover .social-title {
            color: white;
        }
        
        .social-stats {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 15px;
            position: relative;
            z-index: 2;
        }
        
        .stat-item {
            background: rgba(212, 175, 55, 0.2);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            backdrop-filter: blur(5px);
            transition: all 0.3s ease;
            color: var(--gold);
        }
        
        .social-card:hover .stat-item {
            background: rgba(255, 255, 255, 0.3);
            color: white;
        }
        
        /* Contact Methods */
        .contact-methods {
            padding: 100px 0;
            background: linear-gradient(135deg, #FFFEF9 0%, #FFF8DC 100%);
        }
        
        .method-card {
            background: white;
            border-radius: 25px;
            padding: 40px 30px;
            text-align: center;
            box-shadow: 0 15px 40px rgba(212, 175, 55, 0.1);
            border: 2px solid transparent;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            height: 100%;
            position: relative;
            overflow: hidden;
        }
        
        .method-card:hover {
            transform: translateY(-15px);
            box-shadow: 0 25px 50px rgba(212, 175, 55, 0.2);
            border-color: var(--gold);
        }
        
        .method-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(to right, var(--gold), var(--rich-gold));
        }
        
        .method-icon {
            width: 90px;
            height: 90px;
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            font-size: 2.5rem;
            color: white;
            box-shadow: 0 10px 25px rgba(212, 175, 55, 0.3);
            transition: all 0.3s ease;
        }
        
        .method-card:hover .method-icon {
            transform: rotateY(180deg) scale(1.2);
        }
        
        .method-title {
            font-size: 1.8rem;
            color: var(--text-dark);
            margin-bottom: 15px;
            font-weight: 700;
        }
        
        .method-info {
            color: var(--text-light);
            font-size: 1.1rem;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        .method-action {
            margin-top: 20px;
        }
        
        .method-btn {
            background: transparent;
            color: var(--gold);
            border: 2px solid var(--gold);
            padding: 12px 25px;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            cursor: pointer;
        }
        
        .method-btn:hover {
            background: var(--gold);
            color: var(--text-dark);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(212, 175, 55, 0.2);
        }
        
        /* Enhanced FAQ Section */
        .faq-section {
            padding: 100px 0;
            background: linear-gradient(135deg, #FFF8DC 0%, #FFF0C2 100%);
        }
        
        .faq-container {
            max-width: 900px;
            margin: 0 auto;
        }
        
        .faq-item {
            background: white;
            border-radius: 20px;
            margin-bottom: 20px;
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.1);
            border: 2px solid transparent;
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .faq-item:hover {
            border-color: var(--gold);
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(212, 175, 55, 0.15);
        }
        
        .faq-question {
            padding: 25px 30px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #ffffff 0%, #FFFEF9 100%);
        }
        
        .faq-question h5 {
            color: var(--text-dark);
            font-weight: 600;
            margin: 0;
            font-size: 1.3rem;
        }
        
        .faq-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            transition: all 0.3s ease;
        }
        
        .faq-item.active .faq-icon {
            transform: rotate(180deg);
        }
        
        .faq-answer {
            padding: 0 30px;
            max-height: 0;
            overflow: hidden;
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        
        .faq-item.active .faq-answer {
            padding: 25px 30px;
            max-height: 500px;
        }
        
        .faq-answer p {
            color: var(--text-light);
            font-size: 1.1rem;
            line-height: 1.6;
            margin: 0;
        }
        
        /* Interactive Map */
        .map-section {
            padding: 100px 0;
            background: white;
        }
        
        .map-container {
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(212, 175, 55, 0.15);
            height: 500px;
            position: relative;
            border: 3px solid var(--gold);
        }
        
        .map-overlay {
            position: absolute;
            top: 30px;
            left: 30px;
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            max-width: 350px;
            z-index: 1000;
            border: 2px solid var(--gold);
        }
        
        .map-overlay h4 {
            color: var(--text-dark);
            margin-bottom: 15px;
            font-weight: 700;
        }
        
        .map-overlay p {
            color: var(--text-light);
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        /* Chat Assistant */
        .chat-assistant {
            position: fixed;
            bottom: 30px;
            right: 30px;
            z-index: 1000;
        }
        
        .chat-toggle {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-dark);
            font-size: 1.8rem;
            box-shadow: 0 15px 35px rgba(212, 175, 55, 0.4);
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 3px solid white;
        }
        
        .chat-toggle:hover {
            transform: scale(1.15) rotate(15deg);
            box-shadow: 0 20px 45px rgba(212, 175, 55, 0.6);
        }
        
        .chat-toggle .fa-times {
            display: none;
        }
        
        .chat-toggle.active .fa-comment {
            display: none;
        }
        
        .chat-toggle.active .fa-times {
            display: block;
        }
        
        .chat-window {
            position: absolute;
            bottom: 90px;
            right: 0;
            width: 350px;
            background: white;
            border-radius: 25px;
            box-shadow: 0 25px 50px rgba(212, 175, 55, 0.25);
            display: none;
            overflow: hidden;
            border: 3px solid var(--gold);
        }
        
        .chat-window.active {
            display: block;
            animation: slideUp 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        
        @keyframes slideUp {
            from { transform: translateY(30px) scale(0.8); opacity: 0; }
            to { transform: translateY(0) scale(1); opacity: 1; }
        }
        
        .chat-header {
            background: linear-gradient(135deg, var(--text-dark) 0%, #2C1810 100%);
            color: var(--gold);
            padding: 20px 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px solid var(--gold);
        }
        
        .chat-body {
            padding: 25px;
            max-height: 400px;
            overflow-y: auto;
        }
        
        .chat-message {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
        }
        
        .chat-message.bot .message-content {
            background: #f8f8f8;
            color: var(--text-dark);
            border: 1px solid var(--medium-gray);
        }
        
        .chat-message.user .message-content {
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            color: var(--text-dark);
        }
        
        .message-content {
            padding: 15px;
            border-radius: 20px;
            max-width: 80%;
            font-size: 0.95rem;
            line-height: 1.4;
        }
        
        .chat-input {
            padding: 20px 25px;
            border-top: 2px solid var(--medium-gray);
        }
        
        /* Cart Badge Enhanced */
        .cart-badge {
            position: fixed;
            bottom: 110px;
            right: 30px;
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            color: var(--text-dark);
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            box-shadow: 0 15px 35px rgba(212, 175, 55, 0.4);
            z-index: 999;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-decoration: none;
            border: 3px solid white;
        }
        
        .cart-badge:hover {
            transform: scale(1.15) rotate(15deg);
            color: var(--text-dark);
            box-shadow: 0 20px 45px rgba(212, 175, 55, 0.6);
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--accent-red);
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            font-weight: 900;
            border: 3px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        /* Quick Contact Bar */
        .quick-contact-bar {
            position: fixed;
            top: 50%;
            right: 0;
            transform: translateY(-50%);
            z-index: 998;
            display: flex;
            flex-direction: column;
            gap: 15px;
            padding-right: 10px;
        }
        
        .quick-contact-btn {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--gold), var(--rich-gold));
            border-radius: 15px 0 0 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-dark);
            font-size: 1.3rem;
            box-shadow: -5px 5px 15px rgba(212, 175, 55, 0.3);
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .quick-contact-btn:hover {
            width: 200px;
            border-radius: 15px;
            justify-content: flex-start;
            padding-left: 20px;
            gap: 15px;
            background: linear-gradient(135deg, var(--rich-gold), var(--gold));
        }
        
        .quick-contact-btn span {
            display: none;
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--text-dark);
        }
        
        .quick-contact-btn:hover span {
            display: inline;
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .hero-title {
                font-size: 3.2rem;
            }
            
            .form-title {
                font-size: 2.5rem;
            }
        }
        
        @media (max-width: 992px) {
            .contact-hero {
                min-height: auto;
                padding: 120px 0 80px;
            }
            
            .hero-title {
                font-size: 2.8rem;
            }
            
            .form-card {
                padding: 40px 30px;
            }
            
            .map-overlay {
                position: relative;
                top: 0;
                left: 0;
                max-width: 100%;
                margin-bottom: 30px;
            }
            
            .quick-contact-bar {
                display: none;
            }
        }
        
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.3rem;
            }
            
            .hero-subtitle {
                font-size: 1.2rem;
            }
            
            .form-title {
                font-size: 2rem;
            }
            
            .form-card {
                padding: 30px 20px;
            }
            
            .form-control {
                padding: 16px 18px;
            }
            
            .form-control:focus,
            .form-control.has-value {
                padding-top: 20px;
                padding-bottom: 12px;
            }
            
            .chat-window {
                width: 300px;
                right: -20px;
            }
            
            .social-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .hero-title {
                font-size: 2rem;
            }
            
            .form-title {
                font-size: 1.8rem;
            }
            
            .btn-submit {
                padding: 18px 30px;
                font-size: 1.1rem;
            }
            
            .chat-window {
                width: 280px;
                right: -40px;
            }
            
            .cart-badge {
                bottom: 90px;
                right: 20px;
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
            
            .form-label {
                font-size: 0.85rem;
                left: 12px;
            }
        }
        
        /* Additional Gold Text Classes */
        .text-gold {
            color: var(--gold) !important;
        }
        
        .section-title {
            font-size: 2.5rem;
            margin-bottom: 15px;
            background: linear-gradient(to right, var(--gold), var(--dark-gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .section-subtitle {
            color: var(--text-light);
            font-size: 1.1rem;
            max-width: 600px;
            margin: 0 auto;
        }
        
        /* Social Media Hover Effects Enhancement */
        .social-card:hover .social-icon i {
            animation: bounce 0.5s ease;
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }
        
        /* Section Header */
        .section-header {
            text-align: center;
            margin-bottom: 50px;
        }
        
        .section-header .section-title {
            font-size: 2.8rem;
            margin-bottom: 15px;
        }
        
        .section-header .section-subtitle {
            font-size: 1.2rem;
            color: var(--text-light);
            max-width: 700px;
            margin: 0 auto;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php include 'nav.php'; ?>
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="text-center">
            <div class="loading-spinner mb-4"></div>
            <h4 class="fw-bold" style="color: var(--text-dark);">Sending Message...</h4>
            <p style="color: var(--text-light);">Please wait a moment</p>
        </div>
    </div>
    
    <!-- Alert Container -->
    <div class="alert-container" id="alertContainer">
        <?php if ($success): ?>
            <div class="alert alert-success alert-custom animate__animated animate__bounceIn mb-3" role="alert" id="successAlert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-check-circle fa-2x me-3" style="color: var(--gold);"></i>
                    <div>
                        <h5 class="mb-1 fw-bold">Success!</h5>
                        <p class="mb-0"><?php echo $success; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-custom animate__animated animate__shakeX mb-3" role="alert" id="errorAlert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fa-2x me-3" style="color: var(--accent-red);"></i>
                    <div>
                        <h5 class="mb-1 fw-bold">Error</h5>
                        <p class="mb-0"><?php echo $error; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Hero Section -->
    <section class="contact-hero">
        <div class="floating-elements">
            <div class="floating-element fe1"></div>
            <div class="floating-element fe2"></div>
            <div class="floating-element fe3"></div>
        </div>
        
        <div class="container">
            <div class="hero-content animate__animated animate__fadeInUp">
                <div class="hero-badge animate__animated animate__bounceInDown">
                    <span class="badge-text">24/7 Support Available</span>
                </div>
                
                <h1 class="hero-title">We're Here to Help</h1>
                
                <p class="hero-subtitle">
                    Have questions about our traditional Ethiopian dresses? Need assistance with your booking? 
                    Our dedicated team is ready to provide you with exceptional support and guidance.
                </p>
                
                <div class="hero-actions animate__animated animate__fadeInUp animate__delay-1s">
                    <a href="#contactFormSection" class="btn btn-submit me-3" style="width: auto;">
                        <i class="fas fa-envelope me-2"></i> Send Message
                    </a>
                    <a href="#socialConnect" class="btn btn-outline-light" style="border-color: var(--gold); color: var(--gold);">
                        <i class="fab fa-facebook-f me-2"></i> Connect With Us
                    </a>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Contact Form Section -->
    <section class="contact-form-section" id="contactFormSection">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="form-card animate__animated animate__fadeIn">
                        <div class="form-header">
                            <h2 class="form-title">Send Us a Message</h2>
                            <p class="form-subtitle">
                                Fill out the form below and we'll get back to you as soon as possible. 
                                Our average response time is less than 2 hours during business hours.
                            </p>
                        </div>
                        
                        <form method="POST" id="contactForm" novalidate>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="text" 
                                               name="name" 
                                               class="form-control <?php echo !empty($form_data['name']) ? 'has-value' : ''; ?>" 
                                               id="name"
                                               value="<?php echo htmlspecialchars($form_data['name'] ?? ''); ?>"
                                               placeholder="Enter your full name"
                                               required>
                                        <label for="name" class="form-label <?php echo !empty($form_data['name']) ? 'active' : ''; ?>">Full Name *</label>
                                        <div class="error-message" id="nameError"></div>
                                        <div class="char-counter" id="nameCounter"></div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="email" 
                                               name="email" 
                                               class="form-control <?php echo !empty($form_data['email']) ? 'has-value' : ''; ?>" 
                                               id="email"
                                               value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>"
                                               placeholder="Enter your email address"
                                               required>
                                        <label for="email" class="form-label <?php echo !empty($form_data['email']) ? 'active' : ''; ?>">Email Address *</label>
                                        <div class="error-message" id="emailError"></div>
                                        <div class="char-counter" id="emailCounter"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="tel" 
                                               name="phone" 
                                               class="form-control <?php echo !empty($form_data['phone']) ? 'has-value' : ''; ?>" 
                                               id="phone"
                                               value="<?php echo htmlspecialchars($form_data['phone'] ?? ''); ?>"
                                               placeholder="Enter your phone number (optional)">
                                        <label for="phone" class="form-label <?php echo !empty($form_data['phone']) ? 'active' : ''; ?>">Phone Number</label>
                                        <div class="error-message" id="phoneError"></div>
                                        <div class="char-counter" id="phoneCounter"></div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="text" 
                                               name="subject" 
                                               class="form-control <?php echo !empty($form_data['subject']) ? 'has-value' : ''; ?>" 
                                               id="subject"
                                               value="<?php echo htmlspecialchars($form_data['subject'] ?? ''); ?>"
                                               placeholder="Enter message subject (optional)">
                                        <label for="subject" class="form-label <?php echo !empty($form_data['subject']) ? 'active' : ''; ?>">Subject</label>
                                        <div class="error-message" id="subjectError"></div>
                                        <div class="char-counter" id="subjectCounter"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <textarea name="message" 
                                          class="form-control <?php echo !empty($form_data['message']) ? 'has-value' : ''; ?>" 
                                          id="message"
                                          rows="6"
                                          placeholder="Type your message here..."
                                          required><?php echo htmlspecialchars($form_data['message'] ?? ''); ?></textarea>
                                <label for="message" class="form-label <?php echo !empty($form_data['message']) ? 'active' : ''; ?>">Your Message *</label>
                                <div class="error-message" id="messageError"></div>
                                <div class="char-counter" id="messageCounter"></div>
                            </div>
                            
                            <div class="text-center mt-5">
                                <button type="submit" class="btn-submit" id="submitBtn">
                                    <i class="fas fa-paper-plane me-2"></i> Send Message
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Social Connect Section -->
    <section class="social-connect-section" id="socialConnect">
        <div class="container">
            <div class="section-header text-center mb-5">
                <h2 class="section-title text-white animate__animated animate__fadeInUp">
                    <i class="fas fa-share-alt me-3"></i>Connect With Us
                </h2>
                <p class="section-subtitle text-light animate__animated animate__fadeInUp">
                    Follow us on social media for updates, promotions, and traditional fashion inspiration
                </p>
            </div>
            
            <div class="social-grid">
                <a href="https://facebook.com/enkudesign" target="_blank" class="social-card facebook animate__animated animate__fadeInUp">
                    <div class="social-icon">
                        <i class="fab fa-facebook-f"></i>
                    </div>
                    <h4 class="social-title">Facebook</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Follow</span>
                        <span class="stat-item">Like</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
                
                <a href="https://instagram.com/enkudesign" target="_blank" class="social-card instagram animate__animated animate__fadeInUp" style="animation-delay: 0.1s">
                    <div class="social-icon">
                        <i class="fab fa-instagram"></i>
                    </div>
                    <h4 class="social-title">Instagram</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Follow</span>
                        <span class="stat-item">Like</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
                
                <a href="https://twitter.com/enkudesign" target="_blank" class="social-card twitter animate__animated animate__fadeInUp" style="animation-delay: 0.2s">
                    <div class="social-icon">
                        <i class="fab fa-twitter"></i>
                    </div>
                    <h4 class="social-title">Twitter</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Follow</span>
                        <span class="stat-item">Retweet</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
                
                <a href="https://youtube.com/@enkudesign" target="_blank" class="social-card youtube animate__animated animate__fadeInUp" style="animation-delay: 0.3s">
                    <div class="social-icon">
                        <i class="fab fa-youtube"></i>
                    </div>
                    <h4 class="social-title">YouTube</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Subscribe</span>
                        <span class="stat-item">Like</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
                
                <a href="https://linkedin.com/company/enkudesign" target="_blank" class="social-card linkedin animate__animated animate__fadeInUp" style="animation-delay: 0.4s">
                    <div class="social-icon">
                        <i class="fab fa-linkedin-in"></i>
                    </div>
                    <h4 class="social-title">LinkedIn</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Connect</span>
                        <span class="stat-item">Follow</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
                
                <a href="https://pinterest.com/enkudesign" target="_blank" class="social-card pinterest animate__animated animate__fadeInUp" style="animation-delay: 0.5s">
                    <div class="social-icon">
                        <i class="fab fa-pinterest-p"></i>
                    </div>
                    <h4 class="social-title">Pinterest</h4>
                    <p class="social-handle">@enkudesign</p>
                    <div class="social-stats">
                        <span class="stat-item">Pin</span>
                        <span class="stat-item">Save</span>
                        <span class="stat-item">Share</span>
                    </div>
                </a>
            </div>
        </div>
    </section>
    
    <!-- Contact Methods -->
    <section class="contact-methods" id="contactMethods">
        <div class="container">
            <div class="section-header text-center mb-5">
                <h2 class="section-title animate__animated animate__fadeInUp">
                    <i class="fas fa-phone-alt me-3"></i>Other Ways to Reach Us
                </h2>
                <p class="section-subtitle animate__animated animate__fadeInUp">
                    Choose the communication method that works best for you
                </p>
            </div>
            
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="method-card animate__animated animate__fadeInUp">
                        <div class="method-icon">
                            <i class="fas fa-phone"></i>
                        </div>
                        <h3 class="method-title">Call Us</h3>
                        <div class="method-info">
                            <p>Speak directly with our customer service team</p>
                            <h4 style="color: var(--gold);">+251 912 345 678</h4>
                        </div>
                        <div class="method-action">
                            <a href="tel:+251912345678" class="method-btn">
                                <i class="fas fa-phone me-2"></i> Call Now
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="method-card animate__animated animate__fadeInUp" style="animation-delay: 0.1s">
                        <div class="method-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <h3 class="method-title">Email Us</h3>
                        <div class="method-info">
                            <p>Send us an email and we'll respond within 2 hours</p>
                            <h4 style="color: var(--gold);">info@enkudesign.com</h4>
                        </div>
                        <div class="method-action">
                            <a href="mailto:info@enkudesign.com" class="method-btn">
                                <i class="fas fa-envelope me-2"></i> Send Email
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="method-card animate__animated animate__fadeInUp" style="animation-delay: 0.2s">
                        <div class="method-icon">
                            <i class="fas fa-store"></i>
                        </div>
                        <h3 class="method-title">Visit Us</h3>
                        <div class="method-info">
                            <p>Visit our showroom to see our collection in person</p>
                            <h4 style="color: var(--gold);">Addis Ababa, Ethiopia</h4>
                        </div>
                        <div class="method-action">
                            <button class="method-btn" onclick="showLocation()">
                                <i class="fas fa-map-marker-alt me-2"></i> Get Directions
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- FAQ Section -->
    <section class="faq-section">
        <div class="container">
            <div class="section-header text-center mb-5">
                <h2 class="section-title animate__animated animate__fadeInUp">
                    <i class="fas fa-question-circle me-3"></i>Frequently Asked Questions
                </h2>
                <p class="section-subtitle animate__animated animate__fadeInUp">
                    Find quick answers to common questions
                </p>
            </div>
            
            <div class="faq-container">
                <div class="faq-item animate__animated animate__fadeInUp">
                    <div class="faq-question">
                        <h5>What is your rental process?</h5>
                        <div class="faq-icon">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                    <div class="faq-answer">
                        <p>Our rental process is simple: Browse our collection, select your preferred dress, choose rental dates, provide delivery information, and make payment. We deliver the dress to your doorstep and pick it up after your event. You can also visit our showroom for fittings.</p>
                    </div>
                </div>
                
                <div class="faq-item animate__animated animate__fadeInUp" style="animation-delay: 0.1s">
                    <div class="faq-question">
                        <h5>How long does delivery take?</h5>
                        <div class="faq-icon">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                    <div class="faq-answer">
                        <p>For Addis Ababa, we offer same-day delivery for bookings made before 12 PM. For other cities, delivery takes 2-3 business days depending on your location. We provide tracking information so you can monitor your delivery in real-time.</p>
                    </div>
                </div>
                
                <div class="faq-item animate__animated animate__fadeInUp" style="animation-delay: 0.2s">
                    <div class="faq-question">
                        <h5>What if the dress doesn't fit?</h5>
                        <div class="faq-icon">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                    <div class="faq-answer">
                        <p>We provide detailed size charts for each product. If the dress doesn't fit upon delivery, contact us within 2 hours and we'll arrange an exchange if available. We recommend booking a day before your event to allow time for adjustments.</p>
                    </div>
                </div>
                
                <div class="faq-item animate__animated animate__fadeInUp" style="animation-delay: 0.3s">
                    <div class="faq-question">
                        <h5>Do you offer custom designs?</h5>
                        <div class="faq-icon">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                    <div class="faq-answer">
                        <p>Yes! We offer custom designs for special occasions. Contact us with your requirements, and our designers will work with you to create your dream traditional dress. Custom designs typically take 2-3 weeks for completion.</p>
                    </div>
                </div>
                
                <div class="faq-item animate__animated animate__fadeInUp" style="animation-delay: 0.4s">
                    <div class="faq-question">
                        <h5>What is your cancellation policy?</h5>
                        <div class="faq-icon">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                    <div class="faq-answer">
                        <p>You can cancel your booking up to 48 hours before the rental period for a full refund. Cancellations within 48 hours are subject to a 50% cancellation fee. For same-day cancellations, please contact our support team immediately.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Map Section -->
    <section class="map-section">
        <div class="container">
            <div class="section-header text-center mb-5">
                <h2 class="section-title animate__animated animate__fadeInUp">
                    <i class="fas fa-map-marked-alt me-3"></i>Visit Our Showroom
                </h2>
                <p class="section-subtitle animate__animated animate__fadeInUp">
                    Experience our collection in person at our beautiful showroom
                </p>
            </div>
            
            <div class="map-container">
                <div class="map-overlay animate__animated animate__fadeInLeft">
                    <h4>Enku Design Showroom</h4>
                    <p>
                        <i class="fas fa-map-marker-alt" style="color: var(--gold); margin-right: 8px;"></i>
                        Bole Road, Near Friendship Center<br>
                        Addis Ababa, Ethiopia
                    </p>
                    <p>
                        <i class="fas fa-clock" style="color: var(--gold); margin-right: 8px;"></i>
                        <strong>Hours:</strong><br>
                        Mon-Fri: 8:30 AM - 8:00 PM<br>
                        Sat-Sun: 9:00 AM - 6:00 PM
                    </p>
                    <button class="btn btn-submit btn-sm" onclick="getDirections()">
                        <i class="fas fa-directions me-2"></i> Get Directions
                    </button>
                </div>
                
                <!-- Google Maps Embed -->
                <iframe 
                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3940.1586706799183!2d38.76223797478299!3d9.039408290993757!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x164b85f8825bf305%3A0xe1d48d5b5f6b5b1a!2sAddis%20Ababa%2C%20Ethiopia!5e0!3m2!1sen!2s!4v1633084800000!5m2!1sen!2s" 
                    width="100%" 
                    height="100%" 
                    style="border:0;" 
                    allowfullscreen="" 
                    loading="lazy">
                </iframe>
            </div>
        </div>
    </section>
    
    <!-- Quick Contact Bar -->
    <div class="quick-contact-bar">
        <a href="tel:+251912345678" class="quick-contact-btn">
            <i class="fas fa-phone"></i>
            <span>Call Now</span>
        </a>
        <a href="https://wa.me/251912345678" target="_blank" class="quick-contact-btn">
            <i class="fab fa-whatsapp"></i>
            <span>WhatsApp</span>
        </a>
        <a href="mailto:info@enkudesign.com" class="quick-contact-btn">
            <i class="fas fa-envelope"></i>
            <span>Email Us</span>
        </a>
        <a href="#socialConnect" class="quick-contact-btn">
            <i class="fas fa-share-alt"></i>
            <span>Social Media</span>
        </a>
    </div>
    
    <!-- Chat Assistant -->
    <div class="chat-assistant">
        <div class="chat-toggle" id="chatToggle">
            <i class="fas fa-comment"></i>
            <i class="fas fa-times"></i>
        </div>
        
        <div class="chat-window" id="chatWindow">
            <div class="chat-header">
                <div>
                    <h5 class="mb-1">Enku Design Assistant</h5>
                    <small class="text-light">We're here to help!</small>
                </div>
                <div class="online-status">
                    <span class="badge" style="background: var(--gold); color: var(--text-dark);">Online</span>
                </div>
            </div>
            
            <div class="chat-body" id="chatBody">
                <div class="chat-message bot">
                    <div class="message-content">
                        Hello! I'm your Enku Design assistant. How can I help you today?
                    </div>
                </div>
            </div>
            
            <div class="chat-input">
                <div class="input-group">
                    <input type="text" class="form-control" id="chatInput" placeholder="Type your message...">
                    <button class="btn btn-submit" id="sendChat" style="padding: 10px 20px; width: auto;">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cart Badge -->
    <?php if ($cart_count > 0): ?>
        <a href="cart.php" class="cart-badge">
            <i class="fas fa-shopping-cart"></i>
            <span class="cart-count"><?php echo $cart_count; ?></span>
        </a>
    <?php endif; ?>
    
    <!-- Footer -->
    <?php include 'footer.php'; ?>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    
    <script>
        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Page loaded, initializing form...');
            
            // Fix for form labels with pre-filled values
            initializeFormLabels();
            
            // Initialize form validation
            initFormValidation();
            
            // Initialize character counters
            initCharacterCounters();
            
            // Initialize chat assistant
            initChatAssistant();
            
            // Initialize FAQ accordion
            initFAQAccordion();
            
            // Initialize scroll animations
            initScrollAnimations();
            
            // Auto-hide alerts
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert-custom');
                alerts.forEach(alert => {
                    fadeOutAlert(alert);
                });
            }, 5000);
            
            // Smooth scroll for anchor links
            initSmoothScroll();
            
            // Initialize social media hover effects
            initSocialMediaEffects();
            
            // Test button click
            document.getElementById('submitBtn').addEventListener('click', function(e) {
                console.log('Submit button clicked!');
            });
        });
        
        // FIXED: Proper form label initialization
        function initializeFormLabels() {
            const formControls = document.querySelectorAll('.form-control');
            
            formControls.forEach(control => {
                const label = control.parentElement.querySelector('.form-label');
                
                // Initialize label state based on input value
                updateLabelState(control, label);
                
                // Add event listeners
                control.addEventListener('focus', function() {
                    this.classList.add('has-value');
                    label.classList.add('active');
                });
                
                control.addEventListener('blur', function() {
                    if (this.value.trim() === '') {
                        this.classList.remove('has-value');
                        label.classList.remove('active');
                    }
                });
                
                control.addEventListener('input', function() {
                    updateLabelState(this, label);
                    
                    // Update has-value class for real-time changes
                    if (this.value.trim() !== '') {
                        this.classList.add('has-value');
                    } else {
                        this.classList.remove('has-value');
                    }
                });
            });
        }
        
        function updateLabelState(input, label) {
            if (input.value.trim() !== '') {
                input.classList.add('has-value');
                label.classList.add('active');
            } else {
                input.classList.remove('has-value');
                label.classList.remove('active');
            }
        }
        
        function initFormValidation() {
            const form = document.getElementById('contactForm');
            const submitBtn = document.getElementById('submitBtn');
            const inputs = form.querySelectorAll('.form-control[required]');
            
            console.log('Form validation initialized', { form, submitBtn, inputs: inputs.length });
            
            // Real-time validation
            inputs.forEach(input => {
                input.addEventListener('blur', function() {
                    validateField(this);
                });
                
                input.addEventListener('input', function() {
                    clearError(this);
                });
            });
            
            // Form submission - FIXED: Remove preventDefault for normal form submission
            form.addEventListener('submit', function(e) {
                console.log('Form submit event triggered');
                
                // Validate all fields
                let isValid = true;
                inputs.forEach(input => {
                    if (!validateField(input)) {
                        isValid = false;
                    }
                });
                
                if (!isValid) {
                    e.preventDefault(); // Only prevent if invalid
                    showToast('Please fix the errors in the form', 'warning');
                    return;
                }
                
                // Show loading overlay
                showLoading();
                
                // Change button state
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Sending...';
                submitBtn.disabled = true;
                submitBtn.classList.add('loading');
                
                // Allow form to submit naturally - remove timeout
                console.log('Form is valid, submitting...');
            });
            
            // Also handle button click directly as backup
            submitBtn.addEventListener('click', function(e) {
                console.log('Submit button clicked directly');
                
                // Trigger form submit
                form.dispatchEvent(new Event('submit'));
            });
        }
        
        function validateField(field) {
            const value = field.value.trim();
            const errorElement = document.getElementById(field.id + 'Error');
            
            // Clear previous error
            clearError(field);
            
            // Required validation
            if (field.hasAttribute('required') && !value) {
                showError(field, errorElement, 'This field is required');
                return false;
            }
            
            // Email validation
            if (field.type === 'email' && value) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(value)) {
                    showError(field, errorElement, 'Please enter a valid email address');
                    return false;
                }
            }
            
            // Phone validation
            if (field.id === 'phone' && value) {
                const phoneRegex = /^[\d\s\-\+\(\)]+$/;
                if (!phoneRegex.test(value)) {
                    showError(field, errorElement, 'Please enter a valid phone number');
                    return false;
                }
            }
            
            // Max length validation
            const maxLength = field.getAttribute('maxlength');
            if (maxLength && value.length > maxLength) {
                showError(field, errorElement, `Maximum ${maxLength} characters allowed`);
                return false;
            }
            
            return true;
        }
        
        function showError(field, errorElement, message) {
            field.classList.add('error');
            errorElement.textContent = message;
            errorElement.style.display = 'block';
            
            // Add shake animation
            field.classList.add('animate__animated', 'animate__shakeX');
            setTimeout(() => {
                field.classList.remove('animate__animated', 'animate__shakeX');
            }, 1000);
        }
        
        function clearError(field) {
            field.classList.remove('error');
            const errorElement = document.getElementById(field.id + 'Error');
            if (errorElement) {
                errorElement.style.display = 'none';
            }
        }
        
        function initCharacterCounters() {
            const fields = [
                { id: 'name', max: 100 },
                { id: 'email', max: 100 },
                { id: 'phone', max: 20 },
                { id: 'subject', max: 200 },
                { id: 'message', max: 1000 }
            ];
            
            fields.forEach(field => {
                const input = document.getElementById(field.id);
                const counter = document.getElementById(field.id + 'Counter');
                
                if (!input || !counter) return;
                
                function updateCounter() {
                    const length = input.value.length;
                    counter.textContent = `${length}/${field.max}`;
                    
                    if (length > field.max * 0.8) {
                        counter.classList.add('warning');
                    } else {
                        counter.classList.remove('warning');
                    }
                    
                    if (length > field.max) {
                        counter.classList.add('danger');
                        input.classList.add('error');
                    } else {
                        counter.classList.remove('danger');
                        input.classList.remove('error');
                    }
                }
                
                input.addEventListener('input', updateCounter);
                updateCounter(); // Initial update
            });
        }
        
        function initSocialMediaEffects() {
            const socialCards = document.querySelectorAll('.social-card');
            
            socialCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    const icon = this.querySelector('.social-icon i');
                    icon.classList.add('animate__animated', 'animate__rubberBand');
                    
                    setTimeout(() => {
                        icon.classList.remove('animate__animated', 'animate__rubberBand');
                    }, 1000);
                });
            });
        }
        
        function initChatAssistant() {
            const chatToggle = document.getElementById('chatToggle');
            const chatWindow = document.getElementById('chatWindow');
            const chatInput = document.getElementById('chatInput');
            const sendChat = document.getElementById('sendChat');
            const chatBody = document.getElementById('chatBody');
            
            const responses = [
                "Our traditional Ethiopian dresses are perfect for weddings, cultural ceremonies, and special occasions. Each piece is carefully crafted to preserve our heritage.",
                "You can rent our dresses for 1-7 days. The price varies based on the dress and rental duration. Delivery is free within Addis Ababa for orders above 1000 ETB.",
                "Yes! We offer custom designs for special occasions. Contact our design team with your requirements, and we'll create your dream traditional dress.",
                "Our showroom is open Monday to Friday from 8:30 AM to 8:00 PM, and Saturday to Sunday from 9:00 AM to 6:00 PM. We're located on Bole Road, near Friendship Center.",
                "If the dress doesn't fit upon delivery, please contact us within 2 hours and we'll arrange an exchange if available. We recommend booking a day before your event.",
                "You can reach our customer support at +251 912 345 678 or email us at info@enkudesign.com. We're available 24/7 to assist you.",
                "Yes, we deliver to all major cities in Ethiopia. Delivery typically takes 2-3 business days outside of Addis Ababa.",
                "Our dresses are professionally cleaned and sanitized after every rental. We use eco-friendly cleaning products to ensure quality and safety.",
                "You can browse our complete collection on our website or visit our showroom to see the dresses in person. Our staff will be happy to assist you."
            ];
            
            const greetings = ["hello", "hi", "hey", "good morning", "good afternoon", "good evening"];
            const helpKeywords = ["help", "support", "assistance", "question", "query"];
            const priceKeywords = ["price", "cost", "how much", "rental fee"];
            const deliveryKeywords = ["delivery", "shipping", "pickup", "time"];
            const sizeKeywords = ["size", "fit", "measurement"];
            const locationKeywords = ["location", "address", "showroom", "store"];
            const customKeywords = ["custom", "design", "tailor", "special"];
            const contactKeywords = ["contact", "phone", "email", "whatsapp"];
            
            chatToggle.addEventListener('click', function() {
                chatWindow.classList.toggle('active');
                chatToggle.classList.toggle('active');
                
                if (chatWindow.classList.contains('active')) {
                    chatInput.focus();
                }
            });
            
            function sendMessage(message, isUser = false) {
                const messageDiv = document.createElement('div');
                messageDiv.className = `chat-message ${isUser ? 'user' : 'bot'}`;
                
                const contentDiv = document.createElement('div');
                contentDiv.className = 'message-content';
                contentDiv.textContent = message;
                
                messageDiv.appendChild(contentDiv);
                chatBody.appendChild(messageDiv);
                
                // Scroll to bottom
                chatBody.scrollTop = chatBody.scrollHeight;
            }
            
            function getBotResponse(userMessage) {
                const lowerMessage = userMessage.toLowerCase();
                
                if (greetings.some(g => lowerMessage.includes(g))) {
                    return "Hello! I'm your Enku Design assistant. How can I help you today?";
                }
                
                if (helpKeywords.some(k => lowerMessage.includes(k))) {
                    return "I'm here to help! You can ask me about our dresses, rental process, pricing, delivery, or anything else about Enku Design.";
                }
                
                if (priceKeywords.some(k => lowerMessage.includes(k))) {
                    return "Our rental prices start from 300 ETB per day, depending on the dress. You can view detailed pricing on our website or contact us for specific quotes.";
                }
                
                if (deliveryKeywords.some(k => lowerMessage.includes(k))) {
                    return "We offer same-day delivery in Addis Ababa for orders placed before 12 PM. For other cities, delivery takes 2-3 business days. Delivery is free for orders above 1000 ETB within Addis Ababa.";
                }
                
                if (sizeKeywords.some(k => lowerMessage.includes(k))) {
                    return "We provide detailed size charts for all our dresses. If you're unsure about sizing, you can visit our showroom for a fitting or contact our support team for assistance.";
                }
                
                if (locationKeywords.some(k => lowerMessage.includes(k))) {
                    return "Our showroom is located on Bole Road, near Friendship Center in Addis Ababa. We're open Monday-Friday 8:30 AM-8:00 PM and Saturday-Sunday 9:00 AM-6:00 PM.";
                }
                
                if (customKeywords.some(k => lowerMessage.includes(k))) {
                    return "Yes, we offer custom designs! Our designers work with you to create your dream traditional dress. Custom orders typically take 2-3 weeks. Contact our design team for more information.";
                }
                
                if (contactKeywords.some(k => lowerMessage.includes(k))) {
                    return "You can contact us at +251 912 345 678 (phone/WhatsApp) or email us at info@enkudesign.com. Our customer support is available 24/7.";
                }
                
                // Random response for other questions
                return responses[Math.floor(Math.random() * responses.length)];
            }
            
            sendChat.addEventListener('click', function() {
                const message = chatInput.value.trim();
                if (!message) return;
                
                sendMessage(message, true);
                chatInput.value = '';
                
                // Simulate typing delay
                setTimeout(() => {
                    const response = getBotResponse(message);
                    sendMessage(response, false);
                }, 1000);
            });
            
            chatInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    sendChat.click();
                }
            });
            
            // Quick action buttons
            const quickActions = [
                { text: "Rental Prices", keyword: "price" },
                { text: "Delivery Info", keyword: "delivery" },
                { text: "Showroom Hours", keyword: "location" },
                { text: "Custom Designs", keyword: "custom" }
            ];
            
            const actionsContainer = document.createElement('div');
            actionsContainer.className = 'quick-actions mt-3';
            
            quickActions.forEach(action => {
                const button = document.createElement('button');
                button.className = 'btn btn-sm btn-outline-gold me-2 mb-2';
                button.style.borderColor = 'var(--gold)';
                button.style.color = 'var(--gold)';
                button.textContent = action.text;
                button.addEventListener('click', function() {
                    chatInput.value = action.text;
                    sendChat.click();
                });
                actionsContainer.appendChild(button);
            });
            
            chatBody.appendChild(actionsContainer);
        }
        
        function initFAQAccordion() {
            const faqItems = document.querySelectorAll('.faq-item');
            
            faqItems.forEach(item => {
                const question = item.querySelector('.faq-question');
                const answer = item.querySelector('.faq-answer');
                
                question.addEventListener('click', function() {
                    // Close all other items
                    faqItems.forEach(otherItem => {
                        if (otherItem !== item && otherItem.classList.contains('active')) {
                            otherItem.classList.remove('active');
                            otherItem.querySelector('.faq-answer').style.maxHeight = '0';
                        }
                    });
                    
                    // Toggle current item
                    item.classList.toggle('active');
                    
                    if (item.classList.contains('active')) {
                        answer.style.maxHeight = answer.scrollHeight + 'px';
                    } else {
                        answer.style.maxHeight = '0';
                    }
                });
            });
        }
        
        function initScrollAnimations() {
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -100px 0px'
            };
            
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const element = entry.target;
                        
                        if (element.classList.contains('animate__animated')) {
                            const animationClass = Array.from(element.classList)
                                .find(cls => cls.startsWith('animate__'));
                            element.classList.add(animationClass);
                        }
                        
                        observer.unobserve(element);
                    }
                });
            }, observerOptions);
            
            // Observe all animated elements
            document.querySelectorAll('.animate__animated').forEach(el => {
                observer.observe(el);
            });
        }
        
        function initSmoothScroll() {
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function(e) {
                    const href = this.getAttribute('href');
                    if (href === '#') return;
                    
                    e.preventDefault();
                    const target = document.querySelector(href);
                    if (target) {
                        window.scrollTo({
                            top: target.offsetTop - 100,
                            behavior: 'smooth'
                        });
                    }
                });
            });
        }
        
        function showLoading() {
            document.getElementById('loadingOverlay').classList.add('show');
        }
        
        function hideLoading() {
            document.getElementById('loadingOverlay').classList.remove('show');
        }
        
        function fadeOutAlert(alert) {
            alert.style.animation = 'slideOutRight 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards';
            setTimeout(() => {
                if (alert.parentElement) {
                    alert.remove();
                }
            }, 500);
        }
        
        function showToast(message, type = 'info') {
            const icons = {
                success: 'fas fa-check-circle',
                error: 'fas fa-exclamation-circle',
                warning: 'fas fa-exclamation-triangle',
                info: 'fas fa-info-circle'
            };
            
            const colors = {
                success: 'var(--gold)',
                error: 'var(--accent-red)',
                warning: 'var(--warm-gold)',
                info: 'var(--gold)'
            };
            
            const toast = document.createElement('div');
            toast.className = 'alert-custom alert-' + type;
            toast.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="${icons[type]} fa-2x me-3" style="color: ${colors[type]};"></i>
                    <div>
                        <h6 class="mb-1 fw-bold">${type.charAt(0).toUpperCase() + type.slice(1)}</h6>
                        <p class="mb-0">${message}</p>
                    </div>
                </div>
            `;
            
            document.getElementById('alertContainer').appendChild(toast);
            
            // Auto remove after 4 seconds
            setTimeout(() => {
                fadeOutAlert(toast);
            }, 4000);
        }
        
        function showLocation() {
            const modalHtml = `
                <div class="modal fade" id="locationModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">
                                    <i class="fas fa-map-marker-alt me-2"></i>Our Location
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Address</h6>
                                        <p class="mb-3">
                                            <i class="fas fa-map-pin" style="color: var(--gold); margin-right: 8px;"></i>
                                            Bole Road, Near Friendship Center<br>
                                            Addis Ababa, Ethiopia
                                        </p>
                                        
                                        <h6>Hours</h6>
                                        <p class="mb-3">
                                            <i class="fas fa-clock" style="color: var(--gold); margin-right: 8px;"></i>
                                            Monday - Friday: 8:30 AM - 8:00 PM<br>
                                            Saturday - Sunday: 9:00 AM - 6:00 PM
                                        </p>
                                        
                                        <h6>Contact</h6>
                                        <p class="mb-0">
                                            <i class="fas fa-phone" style="color: var(--gold); margin-right: 8px;"></i>
                                            +251 912 345 678<br>
                                            <i class="fas fa-envelope" style="color: var(--gold); margin-right: 8px;"></i>
                                            info@enkudesign.com
                                        </p>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="map-placeholder" style="height: 300px; border-radius: 15px; overflow: hidden;">
                                            <iframe 
                                                src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3940.1586706799183!2d38.76223797478299!3d9.039408290993757!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x164b85f8825bf305%3A0xe1d48d5b5f6b5b1a!2sAddis%20Ababa%2C%20Ethiopia!5e0!3m2!1sen!2s!4v1633084800000!5m2!1sen!2s" 
                                                width="100%" 
                                                height="100%" 
                                                style="border:0;" 
                                                allowfullscreen="" 
                                                loading="lazy">
                                            </iframe>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                <a href="https://maps.google.com/?q=Addis+Ababa+Ethiopia" target="_blank" class="btn btn-submit" style="width: auto;">
                                    <i class="fas fa-directions me-2"></i> Get Directions
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Remove existing modal
            const existingModal = document.getElementById('locationModal');
            if (existingModal) {
                existingModal.remove();
            }
            
            // Add new modal
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('locationModal'));
            modal.show();
        }
        
        function getDirections() {
            window.open('https://maps.google.com/?q=Addis+Ababa+Ethiopia', '_blank');
        }
        
        // Parallax effect for hero
        window.addEventListener('scroll', function() {
            const scrolled = window.pageYOffset;
            const hero = document.querySelector('.contact-hero');
            
            if (hero) {
                hero.style.backgroundPositionY = `${scrolled * 0.5}px`;
            }
            
            // Update floating elements
            document.querySelectorAll('.floating-element').forEach((el, i) => {
                const speed = 0.3 + (i * 0.1);
                el.style.transform = `translateY(${scrolled * speed * 0.05}px) rotate(${scrolled * 0.1}deg)`;
            });
        });
    </script>
</body>
</html>