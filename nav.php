<?php
// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']);
$user_role = $is_logged_in ? ($_SESSION['user_role'] ?? 'user') : 'guest';
$user_name = $is_logged_in ? ($_SESSION['user_name'] ?? 'User') : '';
$cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

// Determine what to show based on user role
$show_user_profile = ($is_logged_in && $user_role === 'user');
$show_admin_profile = ($is_logged_in && $user_role === 'admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enku Design - Traditional Ethiopian Dress Rental</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --navy-blue: #001f3f;
            --midnight-blue: #191970;
            --deep-blue: #00008B;
            --dark-indigo: #2c3e50;
            --gold: #C9A43B;
            --light-gold: #E6D5A8;
            --off-white: #F5F7FA;
            --light-blue: #4A6FA5;
            --transition-speed: 0.4s;
        }
        
        /* Page Load Animation */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        body {
            animation: fadeIn 0.8s ease-out;
        }
        
        /* Loading Overlay */
        #page-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, var(--navy-blue), var(--midnight-blue));
            z-index: 9999;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-direction: column;
            transition: opacity 0.5s ease;
        }
        
        #page-loader.fade-out {
            opacity: 0;
            pointer-events: none;
        }
        
        .loader-spinner {
            width: 70px;
            height: 70px;
            border: 5px solid rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            border-top-color: var(--gold);
            animation: spin 1s ease-in-out infinite;
            margin-bottom: 20px;
        }
        
        .loader-text {
            color: var(--light-gold);
            font-size: 1.2rem;
            font-weight: 500;
            letter-spacing: 2px;
            text-transform: uppercase;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .navbar-custom {
            background: linear-gradient(135deg, var(--navy-blue), var(--midnight-blue));
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
            padding: 12px 0;
            border-bottom: 3px solid var(--gold);
            transition: all var(--transition-speed) ease;
        }
        
        .navbar-scrolled {
            background: linear-gradient(135deg, var(--navy-blue), var(--dark-indigo)) !important;
            padding: 8px 0 !important;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25) !important;
        }
        
        .navbar-brand {
            font-weight: 800;
            font-size: 1.8rem;
            color: var(--off-white) !important;
            letter-spacing: 1px;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.3);
            transition: all var(--transition-speed) ease;
            position: relative;
            overflow: hidden;
        }
        
        .navbar-brand::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: -100%;
            width: 100%;
            height: 2px;
            background: linear-gradient(90deg, transparent, var(--gold), transparent);
            transition: left 0.5s ease;
        }
        
        .navbar-brand:hover::after {
            left: 100%;
        }
        
        .navbar-brand span {
            color: var(--gold);
            background: linear-gradient(to right, var(--gold), var(--light-gold));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            position: relative;
        }
        
        .navbar-brand span::before {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--light-gold);
            transition: width 0.3s ease;
        }
        
        .navbar-brand:hover span::before {
            width: 100%;
        }
        
        .nav-link {
            color: var(--off-white) !important;
            font-weight: 500;
            padding: 10px 18px !important;
            border-radius: 6px;
            transition: all var(--transition-speed) cubic-bezier(0.4, 0, 0.2, 1);
            margin: 0 4px;
            font-size: 1rem;
            position: relative;
            overflow: hidden;
        }
        
        .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: left 0.6s ease;
        }
        
        .nav-link:hover::before {
            left: 100%;
        }
        
        .nav-link:hover {
            background: rgba(255, 255, 255, 0.15);
            color: var(--light-gold) !important;
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        
        .nav-link i {
            transition: transform 0.3s ease;
        }
        
        .nav-link:hover i {
            transform: scale(1.2);
        }
        
        .nav-link.active {
            background: rgba(201, 164, 59, 0.2);
            color: var(--gold) !important;
            font-weight: 600;
            border-left: 3px solid var(--gold);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(201, 164, 59, 0.4); }
            50% { box-shadow: 0 0 0 8px rgba(201, 164, 59, 0); }
        }
        
        /* Active indicator for home and other pages */
        .nav-link.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 50%;
            transform: translateX(-50%);
            width: 6px;
            height: 6px;
            background: var(--gold);
            border-radius: 50%;
            box-shadow: 0 0 10px var(--gold);
        }
        
        .cart-icon {
            position: relative;
        }
        
        .cart-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: linear-gradient(135deg, #ff6b6b, #ee5a52);
            color: white;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            animation: bounce 2s infinite;
        }
        
        @keyframes bounce {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--gold), #D4AF37);
            color: var(--navy-blue) !important;
            border-radius: 25px;
            padding: 8px 25px !important;
            border: 2px solid var(--gold);
            transition: all var(--transition-speed) ease;
            font-weight: 600;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-login:hover::before {
            left: 100%;
        }
        
        .btn-login:hover {
            background: transparent;
            color: var(--gold) !important;
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        
        .btn-register {
            background: transparent;
            color: var(--off-white) !important;
            border-radius: 25px;
            padding: 8px 25px !important;
            border: 2px solid var(--light-blue);
            transition: all var(--transition-speed) ease;
            font-weight: 600;
            position: relative;
            overflow: hidden;
        }
        
        .btn-register::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(74, 111, 165, 0.3), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-register:hover::before {
            left: 100%;
        }
        
        .btn-register:hover {
            background: var(--light-blue);
            color: var(--off-white) !important;
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        
        /* User Dropdown */
        .user-dropdown {
            position: relative;
        }
        
        .user-dropdown-toggle {
            display: flex;
            align-items: center;
            background: linear-gradient(135deg, var(--deep-blue), var(--dark-indigo));
            color: var(--off-white) !important;
            border-radius: 25px;
            padding: 8px 20px !important;
            border: 2px solid var(--gold);
            transition: all var(--transition-speed) ease;
            text-decoration: none;
            font-weight: 600;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }
        
        .user-dropdown-toggle::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .user-dropdown-toggle:hover::before {
            left: 100%;
        }
        
        .user-dropdown-toggle:hover {
            background: linear-gradient(135deg, var(--dark-indigo), var(--deep-blue));
            color: var(--light-gold) !important;
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
        }
        
        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--gold), var(--light-gold));
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 10px;
            color: var(--navy-blue);
            font-weight: 700;
            font-size: 0.9rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            transition: transform 0.3s ease;
        }
        
        .user-dropdown-toggle:hover .user-avatar {
            transform: rotate(15deg) scale(1.1);
        }
        
        .user-name {
            margin-right: 5px;
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .admin-badge {
            background: linear-gradient(135deg, var(--gold), #D4AF37);
            color: var(--navy-blue);
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 700;
            margin-left: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            animation: pulse 2s infinite;
        }
        
        .user-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background: linear-gradient(135deg, var(--navy-blue), var(--dark-indigo));
            min-width: 240px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            border: 2px solid var(--gold);
            z-index: 1000;
            display: none;
            margin-top: 12px;
            overflow: hidden;
            opacity: 0;
            transform: translateY(-10px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .user-dropdown-menu.show {
            display: block;
            opacity: 1;
            transform: translateY(0);
            animation: dropdownSlide 0.3s ease;
        }
        
        @keyframes dropdownSlide {
            from {
                opacity: 0;
                transform: translateY(-10px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        .dropdown-header {
            background: linear-gradient(135deg, var(--deep-blue), var(--midnight-blue));
            color: var(--off-white);
            padding: 20px;
            text-align: center;
            border-bottom: 2px solid var(--gold);
        }
        
        .dropdown-header .user-avatar {
            margin: 0 auto 12px;
            width: 60px;
            height: 60px;
            font-size: 1.4rem;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.3);
            animation: none;
        }
        
        .dropdown-item {
            padding: 14px 20px;
            color: var(--off-white);
            text-decoration: none;
            display: flex;
            align-items: center;
            transition: all 0.3s ease;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .dropdown-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--gold);
            transform: scaleY(0);
            transition: transform 0.3s ease;
            transform-origin: center;
        }
        
        .dropdown-item:hover::before {
            transform: scaleY(1);
        }
        
        .dropdown-item:last-child {
            border-bottom: none;
        }
        
        .dropdown-item:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--light-gold);
            padding-left: 25px;
        }
        
        .dropdown-item i {
            width: 20px;
            margin-right: 12px;
            color: var(--gold);
            transition: transform 0.3s ease;
        }
        
        .dropdown-item:hover i {
            transform: translateX(5px);
        }
        
        .dropdown-divider {
            height: 1px;
            background: rgba(255, 255, 255, 0.1);
            margin: 8px 0;
        }
        
        .logout-item {
            color: #ff9a9a !important;
        }
        
        .logout-item i {
            color: #ff9a9a !important;
        }
        
        .logout-item:hover {
            background: rgba(255, 107, 107, 0.1) !important;
        }
        
        /* Admin Panel Link Style */
        .admin-panel-link {
            background: linear-gradient(135deg, var(--gold), #D4AF37);
            color: var(--navy-blue) !important;
            border-radius: 25px;
            padding: 8px 22px !important;
            border: 2px solid var(--gold);
            transition: all var(--transition-speed) ease;
            text-decoration: none;
            font-weight: 600;
            display: flex;
            align-items: center;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }
        
        .admin-panel-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.5s ease;
        }
        
        .admin-panel-link:hover::before {
            left: 100%;
        }
        
        .admin-panel-link:hover {
            background: linear-gradient(135deg, #D4AF37, var(--gold));
            color: var(--navy-blue) !important;
            border-color: var(--light-gold);
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
        }
        
        /* Admin Logout Button */
        .admin-logout-btn {
            background: transparent;
            color: var(--off-white) !important;
            border: 2px solid var(--light-blue);
            border-radius: 25px;
            padding: 8px 22px !important;
            transition: all var(--transition-speed) ease;
            font-weight: 600;
            margin-left: 10px;
            position: relative;
            overflow: hidden;
        }
        
        .admin-logout-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(74, 111, 165, 0.3), transparent);
            transition: left 0.5s ease;
        }
        
        .admin-logout-btn:hover::before {
            left: 100%;
        }
        
        .admin-logout-btn:hover {
            background: var(--light-blue);
            color: var(--off-white) !important;
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        
        @media (max-width: 991px) {
            .navbar-nav {
                padding: 20px 0;
            }
            
            .nav-link {
                margin: 5px 0;
                padding: 12px 15px !important;
            }
            
            .btn-login, .btn-register, .user-dropdown-toggle, .admin-panel-link, .admin-logout-btn {
                width: 100%;
                margin: 8px 0;
                text-align: center;
                justify-content: center;
            }
            
            .admin-logout-btn {
                margin-left: 0;
            }
            
            .user-dropdown-menu {
                position: static;
                box-shadow: none;
                border: 2px solid var(--gold);
                margin-top: 10px;
                background: var(--navy-blue);
                opacity: 1;
                transform: none;
            }
            
            .navbar-custom {
                padding: 8px 0;
            }
        }
        
        /* Mobile specific */
        .navbar-toggler {
            border: 2px solid var(--gold);
            color: var(--gold);
            padding: 6px 10px;
            transition: all 0.3s ease;
        }
        
        .navbar-toggler:hover {
            transform: rotate(90deg);
        }
        
        .navbar-toggler:focus {
            box-shadow: 0 0 0 3px rgba(201, 164, 59, 0.25);
        }
        
        .navbar-toggler-icon {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba(201, 164, 59, 1)' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
            transition: transform 0.3s ease;
        }
        
        /* Progress bar for page loading */
        #nprogress {
            pointer-events: none;
        }
        
        #nprogress .bar {
            background: linear-gradient(90deg, var(--gold), var(--light-gold));
            position: fixed;
            z-index: 1031;
            top: 0;
            left: 0;
            width: 100%;
            height: 3px;
            box-shadow: 0 0 10px var(--gold), 0 0 5px var(--gold);
        }
        
        #nprogress .peg {
            display: block;
            position: absolute;
            right: 0px;
            width: 100px;
            height: 100%;
            box-shadow: 0 0 10px var(--gold), 0 0 5px var(--gold);
            opacity: 1;
            transform: rotate(3deg) translate(0px, -4px);
        }
        
        /* Add space below fixed navbar */
        .navbar-spacer {
            height: 80px;
            transition: height 0.3s ease;
        }
        
        /* Scroll indicator */
        .scroll-indicator {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--gold), var(--light-gold));
            z-index: 10000;
            width: 0%;
            transition: width 0.1s ease;
        }
    </style>
</head>
<body>
    <!-- Page Loader -->
    <div id="page-loader">
        <div class="loader-spinner"></div>
        <div class="loader-text">Enku Design</div>
    </div>
    
    <!-- Scroll Indicator -->
    <div class="scroll-indicator" id="scrollIndicator"></div>
    
    <nav class="navbar navbar-expand-lg navbar-custom fixed-top">
        <div class="container">
            <!-- Logo -->
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-crown me-2" style="color: var(--gold);"></i>ENKU<span>DESIGN</span>
            </a>
            
            <!-- Mobile Toggle Button -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <!-- Navigation Links -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">
                            <i class="fas fa-home me-1"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="renting.php">
                            <i class="fas fa-tshirt me-1"></i> Rent Dresses
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="about.php">
                            <i class="fas fa-info-circle me-1"></i> About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="contact.php">
                            <i class="fas fa-envelope me-1"></i> Contact
                        </a>
                    </li>
                    
                    <!-- Cart Icon - Only show for regular users -->
                    <?php if ($show_user_profile): ?>
                    <li class="nav-item">
                        <a class="nav-link cart-icon" href="cart.php">
                            <i class="fas fa-shopping-cart"></i>
                            <?php if ($cart_count > 0): ?>
                                <span class="cart-badge"><?php echo $cart_count; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <?php endif; ?>
                    
                    <!-- User Login/Logout Section -->
                    <?php if ($show_user_profile): ?>
                        <!-- Regular User: Show user dropdown with profile -->
                        <li class="nav-item user-dropdown">
                            <a href="#" class="user-dropdown-toggle" id="userDropdownToggle">
                                <div class="user-avatar">
                                    <?php echo strtoupper(substr($user_name, 0, 1)); ?>
                                </div>
                                <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
                                <i class="fas fa-chevron-down ms-2"></i>
                            </a>
                            
                            <div class="user-dropdown-menu" id="userDropdownMenu">
                                <div class="dropdown-header">
                                    <div class="user-avatar">
                                        <?php echo strtoupper(substr($user_name, 0, 1)); ?>
                                    </div>
                                    <div class="user-info">
                                        <strong><?php echo htmlspecialchars($user_name); ?></strong>
                                        <div class="small mt-1">
                                            <span>Customer</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <a href="my_bookings.php" class="dropdown-item">
                                    <i class="fas fa-calendar-alt"></i> My Bookings
                                </a>
                                
                                <a href="profile.php" class="dropdown-item">
                                    <i class="fas fa-user-edit"></i> My Profile
                                </a>
                                 <a href="user_history.php" class="dropdown-item">
                                    <i class="fas fa-user-edit"></i> My History 
                                </a>
                                
                                <a href="cart.php" class="dropdown-item">
                                    <i class="fas fa-shopping-cart"></i> My Cart
                                    <?php if ($cart_count > 0): ?>
                                        <span class="badge bg-gold ms-auto" style="background: var(--gold); color: var(--navy-blue);"><?php echo $cart_count; ?></span>
                                    <?php endif; ?>
                                </a>
                                
                                <div class="dropdown-divider"></div>
                                <a href="logout.php" class="dropdown-item logout-item">
                                    <i class="fas fa-sign-out-alt"></i> Logout
                                </a>
                            </div>
                        </li>
                    
                    <?php elseif ($show_admin_profile): ?>
                        <!-- Admin User: Show admin panel link and logout button -->
                        <li class="nav-item">
                            <a class="nav-link admin-panel-link" href="admin/index.php">
                                <i class="fas fa-crown me-2"></i> Admin Panel
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link admin-logout-btn" href="logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a>
                        </li>
                    
                    <?php else: ?>
                        <!-- Not Logged In: Show login/register buttons -->
                        <li class="nav-item">
                            <a class="nav-link btn-login" href="login.php">
                                <i class="fas fa-sign-in-alt me-1"></i> Login
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link btn-register" href="register.php">
                                <i class="fas fa-user-plus me-1"></i> Register
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Add space below fixed navbar -->
    <div class="navbar-spacer" id="navbarSpacer"></div>

    <!-- Include NProgress for loading bar -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.css">
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize NProgress
        NProgress.configure({ 
            showSpinner: false,
            minimum: 0.1,
            trickleSpeed: 200,
            ease: 'ease',
            speed: 500
        });
        
        // Page load animation
        document.addEventListener('DOMContentLoaded', function() {
            const loader = document.getElementById('page-loader');
            
            // Hide loader after page is loaded
            setTimeout(() => {
                loader.classList.add('fade-out');
                setTimeout(() => {
                    loader.style.display = 'none';
                }, 500);
            }, 800);
        });
        
        // Smooth page transitions
        document.addEventListener('DOMContentLoaded', function() {
            const links = document.querySelectorAll('a:not([href^="#"]):not([href^="javascript:"]):not([target="_blank"]):not([download])');
            
            links.forEach(link => {
                link.addEventListener('click', function(e) {
                    const href = this.getAttribute('href');
                    const isExternal = this.target === '_blank' || this.hasAttribute('download');
                    const isAnchor = href && (href.startsWith('#') || href === '');
                    const isAdminPanel = href && href.includes('admin/');
                    
                    // Don't intercept if it's external, anchor, or has special attributes
                    if (isExternal || isAnchor || this.hasAttribute('data-no-transition')) {
                        return;
                    }
                    
                    // Don't intercept if it's the current page
                    if (href === window.location.pathname.split('/').pop()) {
                        return;
                    }
                    
                    // For admin panel links, allow normal navigation
                    if (isAdminPanel) {
                        return;
                    }
                    
                    e.preventDefault();
                    
                    // Show loading bar
                    NProgress.start();
                    
                    // Add active class to clicked link
                    if (this.classList.contains('nav-link') && !this.classList.contains('user-dropdown-toggle')) {
                        document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                        this.classList.add('active');
                    }
                    
                    // Show loader
                    const loader = document.getElementById('page-loader');
                    loader.style.display = 'flex';
                    loader.classList.remove('fade-out');
                    
                    // Navigate after a short delay for animation
                    setTimeout(() => {
                        window.location.href = href;
                    }, 300);
                });
            });
            
            // Complete loading when page is fully loaded
            window.addEventListener('load', function() {
                NProgress.done();
            });
        });
        
        // Toggle user dropdown
        document.addEventListener('DOMContentLoaded', function() {
            const dropdownToggle = document.getElementById('userDropdownToggle');
            const dropdownMenu = document.getElementById('userDropdownMenu');
            
            if (dropdownToggle && dropdownMenu) {
                dropdownToggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropdownMenu.classList.toggle('show');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!dropdownToggle.contains(e.target) && !dropdownMenu.contains(e.target)) {
                        dropdownMenu.classList.remove('show');
                    }
                });
                
                // Close dropdown on escape key
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        dropdownMenu.classList.remove('show');
                    }
                });
            }
            
            // Navbar scroll effect
            const navbar = document.querySelector('.navbar-custom');
            const navbarSpacer = document.getElementById('navbarSpacer');
            
            window.addEventListener('scroll', function() {
                if (window.scrollY > 50) {
                    navbar.classList.add('navbar-scrolled');
                    navbarSpacer.style.height = '70px';
                } else {
                    navbar.classList.remove('navbar-scrolled');
                    navbarSpacer.style.height = '80px';
                }
                
                // Update scroll indicator
                const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
                const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
                const scrolled = (winScroll / height) * 100;
                document.getElementById("scrollIndicator").style.width = scrolled + "%";
            });
            
            // Update cart count dynamically
            function updateCartCount() {
                fetch('get_cart_count.php')
                    .then(response => response.json())
                    .then(data => {
                        const cartBadge = document.querySelector('.cart-badge');
                        const cartIcon = document.querySelector('.cart-icon');
                        const dropdownCartBadge = document.querySelector('.dropdown-item .badge');
                        
                        if (data.count > 0) {
                            if (cartBadge) {
                                cartBadge.textContent = data.count;
                            } else {
                                const badge = document.createElement('span');
                                badge.className = 'cart-badge';
                                badge.textContent = data.count;
                                cartIcon.appendChild(badge);
                            }
                            
                            // Update dropdown badge if exists
                            if (dropdownCartBadge) {
                                dropdownCartBadge.textContent = data.count;
                            }
                        } else {
                            if (cartBadge) {
                                cartBadge.remove();
                            }
                            if (dropdownCartBadge) {
                                dropdownCartBadge.remove();
                            }
                        }
                    })
                    .catch(error => console.error('Error updating cart count:', error));
            }
            
            // Update every 30 seconds
            setInterval(updateCartCount, 30000);
            
            // Initial update
            updateCartCount();
            
            // Enhanced active page detection
            const currentPath = window.location.pathname;
            const navLinks = document.querySelectorAll('.nav-link:not(.user-dropdown-toggle)');
            
            navLinks.forEach(link => {
                const linkHref = link.getAttribute('href');
                const linkPath = linkHref ? new URL(linkHref, window.location.origin).pathname : '';
                
                // Check for exact match
                if (linkPath === currentPath) {
                    link.classList.add('active');
                    return;
                }
                
                // Check for home page
                if ((currentPath === '/' || currentPath === '/index.php' || currentPath.endsWith('index.php')) && 
                    (linkHref === 'index.php' || linkHref === '/' || linkHref.endsWith('index.php'))) {
                    link.classList.add('active');
                    return;
                }
                
                // Check for admin panel (special case)
                if (linkHref && linkHref.includes('admin/') && currentPath.includes('admin/')) {
                    link.classList.add('active');
                    return;
                }
                
                // Check for partial match (for subpages)
                const currentPage = currentPath.split('/').pop();
                const linkPage = linkHref ? linkHref.split('/').pop() : '';
                
                if (linkPage && linkPage !== '#' && currentPage.includes(linkPage.replace('.php', ''))) {
                    link.classList.add('active');
                }
            });
            
            // Mobile menu close on click
            const navLinksMobile = document.querySelectorAll('.navbar-nav .nav-link');
            const navbarCollapse = document.querySelector('.navbar-collapse');
            
            navLinksMobile.forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth < 992) {
                        const bsCollapse = bootstrap.Collapse.getInstance(navbarCollapse);
                        if (bsCollapse) {
                            bsCollapse.hide();
                        }
                        // Close user dropdown on mobile
                        if (dropdownMenu) {
                            dropdownMenu.classList.remove('show');
                        }
                    }
                });
            });
            
            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 992 && dropdownMenu) {
                    dropdownMenu.classList.remove('show');
                }
                
                // Adjust navbar spacer on resize
                if (window.scrollY > 50) {
                    navbarSpacer.style.height = '70px';
                } else {
                    navbarSpacer.style.height = '80px';
                }
            });
            
            // Initialize navbar scroll state
            if (window.scrollY > 50) {
                navbar.classList.add('navbar-scrolled');
                navbarSpacer.style.height = '70px';
            }
            
            // Initialize scroll indicator
            const scrollIndicator = document.getElementById('scrollIndicator');
            window.dispatchEvent(new Event('scroll'));
            
            // Add hover effect to navbar items
            const navItems = document.querySelectorAll('.nav-item');
            navItems.forEach(item => {
                item.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-2px)';
                });
                item.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
        
        // Add smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                if (targetId === '#') return;
                
                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    window.scrollTo({
                        top: targetElement.offsetTop - 80,
                        behavior: 'smooth'
                    });
                }
            });
        });
    </script>
</body>
</html>