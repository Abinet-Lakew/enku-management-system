<?php
session_start();
include 'connection.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    $stmt = $conn->prepare("SELECT id, full_name, email, password, role FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($id, $fullname, $uemail, $hash, $role);
    $stmt->fetch();

    if ($stmt->num_rows > 0 && hash('sha256', $password) === $hash) {
        $_SESSION['user_id'] = $id;
        $_SESSION['full_name'] = $fullname;
        $_SESSION['role'] = $role;

        if ($role == 'admin') {
            header("Location: admin/index.php");
        } else {
            header("Location: index.php");
        }
        exit;
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Enku Design</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --gold: #C9A43B;
            --deep-gold: #B8941F;
            --dark-brown: #3E2723;
        }

        body {
            background: #f9f5f0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .login-wrapper {
            padding: 60px 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 85vh;
        }

        .login-card {
            background: white;
            width: 100%;
            max-width: 500px;
            padding: 40px;
            border-radius: 18px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.1);
            animation: fadeIn 0.8s ease;
        }

        @keyframes fadeIn {
            from {opacity:0; transform: translateY(20px);}
            to {opacity:1; transform: translateY(0);}
        }

        .login-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark-brown);
            margin-bottom: 10px;
        }

        .login-sub {
            color: #777;
            margin-bottom: 25px;
        }

        .form-control {
            padding: 14px;
            border-radius: 10px;
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, var(--gold), var(--deep-gold));
            border: none;
            color: var(--dark-brown);
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 12px;
            transition: 0.3s;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(201,164,59,0.3);
        }

        .forgot-link {
            font-size: 0.9rem;
            color: var(--gold);
            text-decoration: none;
        }

        .forgot-link:hover {
            color: var(--deep-gold);
        }
    </style>
</head>
<body>

<?php include 'nav.php'; ?>

<div class="login-wrapper">
    <div class="login-card">
        <h2 class="login-title text-center">Sign In</h2>
        <p class="login-sub text-center">Access your Enku Design account</p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger text-center">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST" id="loginForm">
            <div class="mb-3">
                <label class="form-label"><i class="fas fa-envelope me-1"></i> Email</label>
                <input type="email" class="form-control" name="email" required placeholder="Enter email">
            </div>

            <div class="mb-3">
                <label class="form-label"><i class="fas fa-lock me-1"></i> Password</label>
                <input type="password" class="form-control" name="password" required placeholder="Enter password">
                <div class="text-end mt-2">
                    <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
                </div>
            </div>

            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt me-2"></i> Login
            </button>
        </form>
    </div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
