<?php
session_start();
include 'connection.php';

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    // Check for redirect URL
    if (isset($_SESSION['redirect_after_login'])) {
        $redirect_url = $_SESSION['redirect_after_login'];
        unset($_SESSION['redirect_after_login']);
        header("Location: " . $redirect_url);
        exit;
    }
    
    // Redirect based on role
    if ($_SESSION['user_role'] == 'admin') {
        header("Location: admin/index.php");
    } else {
        // Changed from index.php to renting.php
        header("Location: renting.php");
    }
    exit;
}

// Check for login required message
if (isset($_SESSION['login_required_message'])) {
    $register_message = $_SESSION['login_required_message'];
    unset($_SESSION['login_required_message']);
} else {
    $register_message = null;
}

$error = "";
$success = "";

// Process registration
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    // Validate data
    $errors = [];
    
    if (empty($full_name)) $errors[] = "Full name is required";
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required";
    if (empty($password)) $errors[] = "Password is required";
    if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters";
    if ($password !== $confirm_password) $errors[] = "Passwords do not match";
    
    // Check if email already exists
    if (empty($errors)) {
        $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $checkResult = $checkEmail->get_result();
        
        if ($checkResult->num_rows > 0) {
            $errors[] = "Email already registered. Please login.";
        }
        $checkEmail->close();
    }
    
    if (empty($errors)) {
        // Hash password (using SHA256 to match existing users)
        $hashed_password = hash('sha256', $password);
        
        // Split full name into first and last name
        $name_parts = explode(' ', $full_name, 2);
        $first_name = $name_parts[0] ?? '';
        $last_name = $name_parts[1] ?? '';
        
        // Insert user with 'user' role by default
        $stmt = $conn->prepare("
            INSERT INTO users (
                full_name, first_name, last_name, email, password, 
                phone, address, role
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'user')
        ");
        
        if ($stmt) {
            $stmt->bind_param(
                "sssssss",
                $full_name,
                $first_name,
                $last_name,
                $email,
                $hashed_password,
                $phone,
                $address
            );
            
            if ($stmt->execute()) {
                $user_id = $stmt->insert_id;
                
                // Auto-login after registration
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_name'] = $full_name;
                $_SESSION['first_name'] = $first_name;
                $_SESSION['last_name'] = $last_name;
                $_SESSION['user_role'] = 'user';
                
                $success = "Registration successful! You are now logged in.";
                
                // Check for redirect URL
                if (isset($_SESSION['redirect_after_login'])) {
                    $redirect_url = $_SESSION['redirect_after_login'];
                    unset($_SESSION['redirect_after_login']);
                    
                    // Clear any booking messages
                    if (isset($_SESSION['login_required_message'])) {
                        unset($_SESSION['login_required_message']);
                    }
                    
                    header("Location: " . $redirect_url);
                    exit;
                } else {
                    // CHANGED: Redirect to renting.php instead of index.php
                    header("Location: renting.php");
                    exit;
                }
            } else {
                $error = "Registration failed. Please try again.";
            }
            
            $stmt->close();
        } else {
            $error = "Database error. Please try again.";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --gold: #C9A43B;
            --deep-gold: #B8941F;
            --cream: #FFF8F0;
            --dark-red: #8B0000;
            --dark-brown: #3E2723;
        }
        
        body {
            background-color: var(--cream);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        .register-hero {
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            color: white;
            padding: 60px 0;
            text-align: center;
            margin-bottom: 40px;
        }
        
        .register-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .register-header {
            background: var(--dark-brown);
            color: white;
            padding: 25px;
            text-align: center;
            border-bottom: 3px solid var(--gold);
        }
        
        .form-control:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 0.25rem rgba(201, 164, 59, 0.25);
        }
        
        .btn-register {
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            color: var(--dark-brown);
            border: none;
            padding: 15px;
            font-size: 1.1rem;
            font-weight: 700;
            border-radius: 10px;
            width: 100%;
            transition: all 0.3s;
        }
        
        .btn-register:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
            color: var(--dark-brown);
        }
        
        .login-link {
            color: var(--gold);
            font-weight: 600;
        }
        
        .login-link:hover {
            color: var(--deep-gold);
            text-decoration: underline;
        }
        
        .password-strength {
            height: 5px;
            margin-top: 5px;
            border-radius: 2px;
            transition: all 0.3s;
        }
        
        .strength-weak {
            background-color: #dc3545;
            width: 25%;
        }
        
        .strength-medium {
            background-color: #ffc107;
            width: 50%;
        }
        
        .strength-strong {
            background-color: #28a745;
            width: 100%;
        }
        
        .benefits-section {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 40px 0;
            border-radius: 15px;
            margin-top: 40px;
        }
        
        .benefit-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: var(--dark-brown);
            font-size: 1.5rem;
        }
        
        .registration-prompt {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            border: 3px solid #ffc107;
            color: #856404;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.2);
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php include 'nav.php'; ?>

    <!-- Register Hero -->
    <div class="register-hero">
        <div class="container">
            <h1 class="display-4 fw-bold mb-3">Create Your Account</h1>
            <p class="lead mb-0">Register to book traditional dresses and enjoy special features</p>
        </div>
    </div>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <!-- Registration Prompt for Booking -->
                <?php if (isset($register_message)): ?>
                <div class="registration-prompt">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-shopping-bag fa-2x text-warning me-3"></i>
                        <div>
                            <h5 class="mb-1">Complete Your Booking</h5>
                            <p class="mb-0"><?php echo $register_message; ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['booking_product_name'])): ?>
                <div class="registration-prompt">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-tshirt fa-2x text-warning me-3"></i>
                        <div>
                            <h5 class="mb-1">Book "<?php echo htmlspecialchars($_SESSION['booking_product_name']); ?>"</h5>
                            <p class="mb-0">Register to book this beautiful traditional dress</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="register-card">
                    <div class="register-header">
                        <h3 class="mb-0"><i class="fas fa-user-plus me-2"></i>Register for Enku Design</h3>
                    </div>
                    
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" id="registerForm">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                    <input type="text" 
                                           name="full_name" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                                           required
                                           placeholder="Enter your full name">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email Address <span class="text-danger">*</span></label>
                                    <input type="email" 
                                           name="email" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                           required
                                           placeholder="example@email.com">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input type="tel" 
                                           name="phone" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                           placeholder="0911223344">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Password <span class="text-danger">*</span></label>
                                    <input type="password" 
                                           name="password" 
                                           id="password"
                                           class="form-control" 
                                           required
                                           minlength="6"
                                           placeholder="At least 6 characters">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password" 
                                           name="confirm_password" 
                                           id="confirmPassword"
                                           class="form-control" 
                                           required
                                           placeholder="Re-enter your password">
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Address</label>
                                <textarea name="address" 
                                          class="form-control"
                                          rows="3"
                                          placeholder="Enter your delivery address (optional)"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="mb-4 form-check">
                                <input type="checkbox" class="form-check-input" id="termsCheck" required>
                                <label class="form-check-label" for="termsCheck">
                                    I agree to the <a href="#" class="login-link">Terms & Conditions</a> and <a href="#" class="login-link">Privacy Policy</a>
                                </label>
                            </div>
                            
                            <button type="submit" class="btn btn-register mb-3" id="registerBtn">
                                <i class="fas fa-user-plus me-2"></i> Create Account
                            </button>
                            
                            <div class="text-center mt-3">
                                <p>Already have an account? 
                                    <a href="login.php" class="login-link">Login here</a>
                                </p>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Benefits Section -->
                <div class="benefits-section">
                    <div class="container">
                        <h5 class="text-center text-dark-brown mb-4">Benefits of Registration</h5>
                        <div class="row">
                            <div class="col-md-4 mb-4 text-center">
                                <div class="benefit-icon">
                                    <i class="fas fa-calendar-alt"></i>
                                </div>
                                <h6>Book Dresses</h6>
                                <p class="small text-muted">Reserve traditional dresses for your events</p>
                            </div>
                            <div class="col-md-4 mb-4 text-center">
                                <div class="benefit-icon">
                                    <i class="fas fa-history"></i>
                                </div>
                                <h6>Booking History</h6>
                                <p class="small text-muted">Track all your previous rentals</p>
                            </div>
                            <div class="col-md-4 mb-4 text-center">
                                <div class="benefit-icon">
                                    <i class="fas fa-percent"></i>
                                </div>
                                <h6>Special Offers</h6>
                                <p class="small text-muted">Get exclusive discounts and promotions</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Simple form validation
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const termsCheck = document.getElementById('termsCheck').checked;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (!termsCheck) {
                e.preventDefault();
                alert('You must agree to the terms and conditions!');
                return false;
            }
            
            // Show loading on button click
            const btn = document.getElementById('registerBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Creating Account...';
            btn.disabled = true;
            
            return true;
        });
    </script>
</body>
</html>