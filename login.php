<?php
header("ngrok-skip-browser-warning: true");
session_start();
require_once 'connection.php';

// Already logged in - redirect based on role
if (isset($_SESSION['user_id'], $_SESSION['user_role'])) {
    if ($_SESSION['user_role'] === 'admin') {
        header("Location: admin/index.php");
    } else {
        $_SESSION['welcome_message'] = "You are already logged in! Welcome back!";
        header("Location: renting.php");
    }
    exit;
}

// Login required message
$login_message = $_SESSION['login_required_message'] ?? null;
unset($_SESSION['login_required_message']);

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Please enter both email and password.";
    } else {
        $stmt = $conn->prepare("
            SELECT id, full_name, email, password, role, first_name, last_name
            FROM users
            WHERE email = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // PASSWORD CHECK
            if (hash('sha256', $password) === $user['password']) {

                // SESSION
                $_SESSION['user_id']    = $user['id'];
                $_SESSION['user_name']  = $user['full_name'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name']  = $user['last_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role']  = $user['role'];

                // REDIRECT based on role
                if (isset($_SESSION['redirect_after_login'])) {
                    $redirect = $_SESSION['redirect_after_login'];
                    unset($_SESSION['redirect_after_login']);
                    header("Location: $redirect");
                } else {
                    if ($user['role'] === 'admin') {
                        header("Location: admin/index.php");
                    } else {
                        $_SESSION['welcome_message'] = "Welcome! You can select and book your choice.";
                        header("Location: renting.php");
                    }
                }
                exit;

            } else {
                $error = "Invalid email or password.";
            }
        } else {
            $error = "Invalid email or password.";
        }

        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-gold: #D4AF37;
            --dark-charcoal: #2C2C2C;
            --light-cream: #FDF6E3;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        .login-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.1);
            border: 2px solid rgba(212, 175, 55, 0.1);
            width: 100%;
            max-width: 450px;
            transition: all 0.3s ease;
        }
        
        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 50px rgba(212, 175, 55, 0.15);
        }
        
        .login-header {
            text-align: center;
            padding: 30px 30px 20px;
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
        }
        
        .login-header h2 {
            color: var(--dark-charcoal);
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .login-header p {
            color: #666;
            margin-bottom: 0;
        }
        
        .login-body {
            padding: 30px;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark-charcoal);
            margin-bottom: 8px;
        }
        
        .form-control {
            border: 2px solid rgba(212, 175, 55, 0.2);
            border-radius: 12px;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            border-color: var(--primary-gold);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.1);
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--primary-gold), #B8860B);
            color: var(--dark-charcoal);
            border: none;
            padding: 14px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            width: 100%;
            margin-top: 10px;
        }
        
        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(212, 175, 55, 0.3);
        }
        
        .login-footer {
            text-align: center;
            padding: 20px;
            border-top: 1px solid rgba(212, 175, 55, 0.1);
            color: #666;
        }
        
        .login-footer a {
            color: var(--primary-gold);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }
        
        .login-footer a:hover {
            color: #B8860B;
        }
        
        .alert {
            border-radius: 12px;
            border: none;
        }
        
        .brand-logo {
            color: var(--primary-gold);
            font-weight: 700;
            font-size: 1.5rem;
            margin-bottom: 20px;
        }
        
        .already-logged-in-alert {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<div class="login-container">
    <div class="login-card">
        <div class="login-header">
            <div class="brand-logo">
                <i class="fas fa-crown me-2"></i>Enku Design
            </div>
            <h2>Welcome Back</h2>
            <p>Sign in to your account</p>
        </div>
        
        <div class="login-body">
            <?php if (isset($_SESSION['user_id'])): ?>
                <div class="alert alert-info already-logged-in-alert">
                    <i class="fas fa-info-circle me-2"></i>You are already logged in! Redirecting to booking page...
                </div>
                <script>
                    setTimeout(function() {
                        window.location.href = 'renting.php';
                    }, 2000);
                </script>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($login_message): ?>
                <div class="alert alert-warning alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($login_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="mb-4">
                    <label class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0">
                            <i class="fas fa-envelope text-muted"></i>
                        </span>
                        <input type="email" name="email" class="form-control border-start-0" 
                               placeholder="Enter your email" required>
                    </div>
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0">
                            <i class="fas fa-lock text-muted"></i>
                        </span>
                        <input type="password" name="password" class="form-control border-start-0" 
                               placeholder="Enter your password" required>
                    </div>
                </div>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="rememberMe">
                    <label class="form-check-label" for="rememberMe">Remember me</label>
                    <a href="forgot-password.php" class="float-end">Forgot password?</a>
                </div>
                
                <button type="submit" class="btn btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i> Login to Account
                </button>
            </form>
            
            <div class="text-center mt-4">
                <p class="text-muted">Don't have an account? 
                    <a href="register.php" class="fw-bold">Create one now</a>
                </p>
                <!-- Admin login link removed as requested -->
            </div>
        </div>
        
        <div class="login-footer">
            <small>&copy; <?php echo date('Y'); ?> Enku Design. All rights reserved.</small>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Simple form validation
    document.querySelector('form').addEventListener('submit', function(e) {
        const email = this.querySelector('[name="email"]');
        const password = this.querySelector('[name="password"]');
        
        if (!email.value || !password.value) {
            e.preventDefault();
            if (!email.value) {
                email.focus();
            } else {
                password.focus();
            }
        }
    });
</script>
</body>
</html>