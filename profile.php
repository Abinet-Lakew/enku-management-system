<?php
header("ngrok-skip-browser-warning: true");
session_start();
include 'connection.php';

// Debug mode
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'profile.php';
    $_SESSION['login_required_message'] = "Please login to access your profile.";
    header("Location: login.php");
    exit;
}

$user_id = intval($_SESSION['user_id']);

// Check if user is admin - redirect them out
$role_check = $conn->prepare("SELECT role FROM users WHERE id = ?");
$role_check->bind_param("i", $user_id);
$role_check->execute();
$role_check->bind_result($role);
$role_check->fetch();
$role_check->close();

if ($role === 'admin') {
    $_SESSION['admin_redirect_message'] = "Admins should use the admin panel to manage profiles.";
    header("Location: admin/index.php");
    exit;
}

// Initialize variables
$success_message = "";
$error_message = "";
$user_info = [];

// Handle profile information update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Handle profile information update
    if (isset($_POST['update_profile'])) {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        
        // Validate input
        $errors = [];
        
        if (empty($full_name)) {
            $errors[] = "Full name is required";
        } elseif (strlen($full_name) < 2) {
            $errors[] = "Full name must be at least 2 characters";
        }
        
        if (empty($email)) {
            $errors[] = "Email is required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        // Check if email exists (excluding current user)
        $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $email_check->bind_param("si", $email, $user_id);
        $email_check->execute();
        $email_check->store_result();
        
        if ($email_check->num_rows > 0) {
            $errors[] = "Email already exists";
        }
        $email_check->close();
        
        // Phone validation
        if (!empty($phone) && !preg_match('/^[0-9]{10,15}$/', $phone)) {
            $errors[] = "Invalid phone number format (10-15 digits)";
        }
        
        if (empty($errors)) {
            // Build update query
            $update_sql = "UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, updated_at = NOW() WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ssssi", $full_name, $email, $phone, $address, $user_id);
            
            if ($update_stmt->execute()) {
                // Update session variables
                $_SESSION['user_name'] = $full_name;
                $_SESSION['user_email'] = $email;
                
                $success_message = "Profile updated successfully!";
            } else {
                $error_message = "Error updating profile: " . $update_stmt->error;
            }
            $update_stmt->close();
        } else {
            $error_message = implode("<br>", $errors);
        }
    }
    
    // Handle password change
    elseif (isset($_POST['change_password'])) {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');
        
        $errors = [];
        
        if (empty($current_password)) {
            $errors[] = "Current password is required";
        }
        
        if (empty($new_password)) {
            $errors[] = "New password is required";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "New password must be at least 6 characters";
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = "New passwords do not match";
        }
        
        if (empty($errors)) {
            // Verify current password
            $current_password_hashed = hash('sha256', $current_password);
            
            $verify_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $verify_stmt->bind_param("i", $user_id);
            $verify_stmt->execute();
            $verify_stmt->bind_result($hashed_password);
            $verify_stmt->fetch();
            $verify_stmt->close();
            
            if ($current_password_hashed === $hashed_password) {
                // Update password
                $new_hashed_password = hash('sha256', $new_password);
                $update_pw_stmt = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                $update_pw_stmt->bind_param("si", $new_hashed_password, $user_id);
                
                if ($update_pw_stmt->execute()) {
                    $success_message = "Password changed successfully!";
                } else {
                    $error_message = "Error changing password: " . $update_pw_stmt->error;
                }
                $update_pw_stmt->close();
            } else {
                $error_message = "Current password is incorrect";
            }
        } else {
            $error_message = implode("<br>", $errors);
        }
    }
    
    // Handle profile picture upload
    elseif (isset($_POST['upload_profile_picture'])) {
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $max_size = 5 * 1024 * 1024; // 5MB
            $file_type = $_FILES['profile_picture']['type'];
            $file_size = $_FILES['profile_picture']['size'];
            
            if (in_array($file_type, $allowed_types) && $file_size <= $max_size) {
                $upload_dir = 'uploads/profile_pictures/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
                $destination = $upload_dir . $new_filename;
                
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $destination)) {
                    // Update profile picture in database
                    $update_pic = $conn->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                    $update_pic->bind_param("si", $new_filename, $user_id);
                    if ($update_pic->execute()) {
                        // Update session
                        $_SESSION['profile_picture'] = $new_filename;
                        
                        $success_message = "Profile picture updated successfully!";
                    } else {
                        $error_message = "Error updating profile picture in database.";
                    }
                    $update_pic->close();
                } else {
                    $error_message = "Error uploading file.";
                }
            } else {
                $error_message = "Invalid file type or size too large (max 5MB). Allowed: JPG, PNG, GIF, WebP";
            }
        } else {
            $error_message = "Please select a valid image file.";
        }
    }
}

// Get user information
$user_query = $conn->prepare("
    SELECT id, full_name, email, phone, address, profile_picture, role, is_verified, 
           created_at, updated_at 
    FROM users WHERE id = ?
");
$user_query->bind_param("i", $user_id);
$user_query->execute();
$user_result = $user_query->get_result();

if ($user_result->num_rows > 0) {
    $user_info = $user_result->fetch_assoc();
    
    // Format dates
    $user_info['created_at_formatted'] = date('F j, Y', strtotime($user_info['created_at']));
    $user_info['updated_at_formatted'] = !empty($user_info['updated_at']) && $user_info['updated_at'] != '0000-00-00 00:00:00' 
        ? date('F j, Y', strtotime($user_info['updated_at'])) 
        : 'Never';
} else {
    session_destroy();
    header("Location: login.php");
    exit;
}
$user_query->close();

// Get cart count
$cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Enku Design</title>
    
    <!-- CSS Libraries -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3a0ca3;
            --success: #4cc9f0;
            --dark: #212529;
            --light: #f8f9fa;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        
        h1, h2, h3, h4, h5 {
            font-family: 'Playfair Display', serif;
            font-weight: 600;
        }
        
        .page-header {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            padding: 60px 0 40px;
            margin-bottom: 40px;
            border-radius: 0 0 30px 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            overflow: hidden;
        }
        
        .profile-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 40px;
            position: relative;
            overflow: hidden;
        }
        
        .profile-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,112C672,96,768,96,864,112C960,128,1056,160,1152,160C1248,160,1344,128,1392,112L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>');
            background-size: cover;
            background-position: bottom;
        }
        
        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 5px solid rgba(255,255,255,0.3);
            overflow: hidden;
            background: white;
            position: relative;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .avatar-initials {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            font-size: 60px;
            font-weight: bold;
        }
        
        .profile-content {
            padding: 40px;
        }
        
        .form-section {
            background: var(--light);
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 25px;
            border-left: 4px solid var(--primary);
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        .form-control, .form-select, textarea.form-control {
            border: 1px solid #ced4da;
            border-radius: 8px;
            padding: 12px 15px;
            font-size: 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus, textarea.form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(67, 97, 238, 0.15);
            outline: none;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 12px 25px;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(67, 97, 238, 0.3);
        }
        
        .password-strength {
            height: 5px;
            background: #e9ecef;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        
        .strength-bar {
            height: 100%;
            width: 0;
            border-radius: 3px;
            transition: all 0.3s ease;
        }
        
        .upload-zone {
            border: 2px dashed #dee2e6;
            border-radius: 10px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: white;
        }
        
        .upload-zone:hover {
            border-color: var(--primary);
            background: #f8f9ff;
        }
        
        .upload-zone.dragover {
            border-color: var(--primary);
            background: #eef2ff;
        }
        
        @media (max-width: 768px) {
            .profile-avatar {
                width: 120px;
                height: 120px;
            }
            
            .profile-header {
                padding: 30px 20px;
                text-align: center;
            }
            
            .profile-content {
                padding: 20px;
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
            <div class="col-lg-8">
                <h1 class="display-4 fw-bold mb-3 animate__animated animate__fadeInDown">
                    <i class="fas fa-user-circle me-3"></i>My Profile
                </h1>
                <p class="lead mb-0 fs-5 opacity-75 animate__animated animate__fadeInUp animate__delay-1s">
                    Manage your personal information and account settings
                </p>
            </div>
            <div class="col-lg-4 text-lg-end mt-4 mt-lg-0">
                <a href="my_bookings.php" class="btn btn-light btn-lg shadow-sm">
                    <i class="fas fa-history me-2"></i> View My Bookings
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container pb-5">
    <!-- Messages -->
    <?php if ($success_message): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4 animate__animated animate__fadeInDown">
        <div class="d-flex align-items-center">
            <i class="fas fa-check-circle fa-2x me-3"></i>
            <div class="flex-grow-1">
                <h5 class="alert-heading mb-1">Success!</h5>
                <p class="mb-0"><?php echo $success_message; ?></p>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4 animate__animated animate__fadeInDown">
        <div class="d-flex align-items-center">
            <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
            <div class="flex-grow-1">
                <h5 class="alert-heading mb-1">Attention Required!</h5>
                <p class="mb-0"><?php echo $error_message; ?></p>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Profile Card -->
    <div class="profile-card animate__animated animate__fadeIn">
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="row align-items-center">
                <div class="col-md-3 text-center text-md-start mb-4 mb-md-0">
                    <div class="profile-avatar mx-auto mx-md-0 position-relative">
                        <?php 
                        $profile_picture = $user_info['profile_picture'] ?? '';
                        $profile_picture_path = 'uploads/profile_pictures/' . $profile_picture;
                        $has_profile_picture = !empty($profile_picture) && file_exists($profile_picture_path);
                        ?>
                        
                        <?php if ($has_profile_picture): ?>
                        <img src="<?php echo $profile_picture_path; ?>" 
                             alt="<?php echo htmlspecialchars($user_info['full_name']); ?>"
                             id="profileImage"
                             onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\"avatar-initials\">" . strtoupper(substr($user_info['full_name'], 0, 1)) . "</div>';">
                        <?php else: ?>
                        <div class="avatar-initials" id="initialsDisplay">
                            <?php echo strtoupper(substr($user_info['full_name'], 0, 1)); ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="position-absolute bottom-0 end-0 bg-primary text-white rounded-circle p-2" 
                             style="cursor: pointer;" 
                             data-bs-toggle="modal" 
                             data-bs-target="#uploadPhotoModal">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-9 position-relative">
                    <h2 class="display-5 fw-bold mb-2"><?php echo htmlspecialchars($user_info['full_name']); ?></h2>
                    <div class="d-flex flex-wrap gap-3 mb-3">
                        <span class="badge bg-light text-dark d-inline-flex align-items-center">
                            <i class="fas fa-envelope me-2 text-primary"></i>
                            <?php echo htmlspecialchars($user_info['email']); ?>
                        </span>
                        <?php if (!empty($user_info['phone'])): ?>
                        <span class="badge bg-light text-dark d-inline-flex align-items-center">
                            <i class="fas fa-phone me-2 text-primary"></i>
                            <?php echo htmlspecialchars($user_info['phone']); ?>
                        </span>
                        <?php endif; ?>
                        <span class="badge bg-success d-inline-flex align-items-center">
                            <i class="fas fa-user-check me-2"></i>
                            <?php echo $user_info['is_verified'] ? 'Verified' : 'Not Verified'; ?>
                        </span>
                    </div>
                    <div class="text-light opacity-75">
                        <i class="fas fa-calendar-alt me-2"></i>
                        Member since <?php echo $user_info['created_at_formatted']; ?>
                    </div>
                    
                    <div class="position-absolute bottom-0 end-0">
                        <a href="logout.php" class="btn btn-outline-light">
                            <i class="fas fa-sign-out-alt me-2"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profile Content -->
        <div class="profile-content">
            <div class="row">
                <!-- Personal Information -->
                <div class="col-lg-6">
                    <div class="form-section">
                        <h3 class="mb-4">
                            <i class="fas fa-user me-2 text-primary"></i>Personal Information
                        </h3>
                        <form method="POST" id="profileForm">
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" 
                                       name="full_name" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?>"
                                       required
                                       placeholder="Enter your full name">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" 
                                       name="email" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_info['email'] ?? ''); ?>"
                                       required
                                       placeholder="your@email.com">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" 
                                       name="phone" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_info['phone'] ?? ''); ?>"
                                       placeholder="0911223344">
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Delivery Address</label>
                                <textarea name="address" 
                                          class="form-control" 
                                          rows="3"
                                          placeholder="Enter your complete delivery address"><?php echo htmlspecialchars($user_info['address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Last updated: <?php echo $user_info['updated_at_formatted']; ?>
                                </div>
                                <button type="submit" 
                                        name="update_profile" 
                                        class="btn btn-primary-custom">
                                    <i class="fas fa-save me-2"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="col-lg-6">
                    <div class="form-section">
                        <h3 class="mb-4">
                            <i class="fas fa-lock me-2 text-primary"></i>Change Password
                        </h3>
                        <form method="POST" id="passwordForm">
                            <div class="mb-3">
                                <label class="form-label">Current Password</label>
                                <div class="input-group">
                                    <input type="password" 
                                           name="current_password" 
                                           class="form-control" 
                                           id="currentPassword"
                                           required
                                           placeholder="Enter current password">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('currentPassword')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">New Password</label>
                                <div class="input-group">
                                    <input type="password" 
                                           name="new_password" 
                                           class="form-control" 
                                           id="newPassword"
                                           required
                                           minlength="6"
                                           placeholder="Enter new password"
                                           oninput="checkPasswordStrength()">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('newPassword')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="password-strength mt-2">
                                    <div class="strength-bar" id="passwordStrengthBar"></div>
                                </div>
                                <small id="passwordStrengthText" class="text-muted"></small>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Confirm New Password</label>
                                <div class="input-group">
                                    <input type="password" 
                                           name="confirm_password" 
                                           class="form-control" 
                                           id="confirmPassword"
                                           required
                                           placeholder="Confirm new password"
                                           oninput="checkPasswordMatch()">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirmPassword')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="mt-2" id="passwordMatchMessage"></div>
                            </div>
                            
                            <div class="text-end">
                                <button type="submit" 
                                        name="change_password" 
                                        class="btn btn-primary-custom">
                                    <i class="fas fa-key me-2"></i> Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Upload Photo Modal -->
<div class="modal fade" id="uploadPhotoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-camera me-2"></i>Update Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="uploadPhotoForm">
                <div class="modal-body">
                    <div class="upload-zone" id="uploadZone" onclick="document.getElementById('profilePictureInput').click()">
                        <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
                        <h5>Drag & Drop or Click to Upload</h5>
                        <p class="text-muted mb-3">Upload your profile picture (max 5MB)</p>
                        <input type="file" 
                               name="profile_picture" 
                               id="profilePictureInput" 
                               accept="image/*"
                               class="d-none"
                               onchange="previewImage(this)">
                        <div class="preview-container mt-3" id="previewContainer" style="display: none;">
                            <img src="" id="imagePreview" class="img-fluid rounded" style="max-height: 150px;">
                        </div>
                    </div>
                    
                    <div class="alert alert-info mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        Maximum file size: 5MB. Allowed formats: JPG, PNG, GIF, WebP.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="upload_profile_picture" class="btn btn-primary-custom">
                        <i class="fas fa-save me-2"></i> Save Photo
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Footer -->
<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Initialize animations
    AOS.init({
        duration: 1000,
        once: true
    });

    // Toggle Password Visibility
    function togglePassword(inputId) {
        const input = document.getElementById(inputId);
        if (!input) return;
        
        const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
        input.setAttribute('type', type);
        
        // Toggle eye icon
        const button = input.nextElementSibling;
        if (button && button.tagName === 'BUTTON') {
            const icon = button.querySelector('i');
            if (icon) {
                icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            }
        }
    }

    // Password Strength Checker
    function checkPasswordStrength() {
        const password = document.getElementById('newPassword').value;
        const strengthBar = document.getElementById('passwordStrengthBar');
        const strengthText = document.getElementById('passwordStrengthText');
        
        if (!password) {
            strengthBar.style.width = '0%';
            strengthBar.style.background = '#e9ecef';
            strengthText.textContent = '';
            return;
        }
        
        let strength = 0;
        
        // Length check
        if (password.length >= 6) strength += 25;
        if (password.length >= 8) strength += 25;
        
        // Complexity checks
        if (/[A-Z]/.test(password)) strength += 20;
        if (/[0-9]/.test(password)) strength += 20;
        if (/[^A-Za-z0-9]/.test(password)) strength += 10;
        
        // Update UI
        strengthBar.style.width = Math.min(strength, 100) + '%';
        
        if (strength < 50) {
            strengthBar.style.background = 'linear-gradient(90deg, #dc3545, #e35d6a)';
            strengthText.textContent = 'Weak - Consider adding more characters';
            strengthText.className = 'text-danger';
        } else if (strength < 75) {
            strengthBar.style.background = 'linear-gradient(90deg, #ffc107, #ffca2c)';
            strengthText.textContent = 'Medium - Good, but could be stronger';
            strengthText.className = 'text-warning';
        } else {
            strengthBar.style.background = 'linear-gradient(90deg, #28a745, #34ce57)';
            strengthText.textContent = 'Strong - Excellent password!';
            strengthText.className = 'text-success';
        }
    }

    // Password Match Check
    function checkPasswordMatch() {
        const password = document.getElementById('newPassword').value;
        const confirm = document.getElementById('confirmPassword').value;
        const message = document.getElementById('passwordMatchMessage');
        
        if (!confirm) {
            message.innerHTML = '';
            return;
        }
        
        if (password === confirm) {
            message.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>Passwords match</span>';
        } else {
            message.innerHTML = '<span class="text-danger"><i class="fas fa-times-circle me-1"></i>Passwords do not match</span>';
        }
    }

    // Image Preview for Upload
    function previewImage(input) {
        const preview = document.getElementById('imagePreview');
        const previewContainer = document.getElementById('previewContainer');
        const uploadZone = document.getElementById('uploadZone');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.src = e.target.result;
                previewContainer.style.display = 'block';
                uploadZone.querySelector('h5').textContent = 'Image Preview';
                uploadZone.querySelector('p').textContent = 'Click to change image';
            }
            
            reader.readAsDataURL(input.files[0]);
        }
    }

    // Drag and drop functionality
    document.addEventListener('DOMContentLoaded', function() {
        const uploadZone = document.getElementById('uploadZone');
        const fileInput = document.getElementById('profilePictureInput');
        
        if (uploadZone) {
            // Drag over
            uploadZone.addEventListener('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                uploadZone.classList.add('dragover');
            });
            
            // Drag leave
            uploadZone.addEventListener('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                uploadZone.classList.remove('dragover');
            });
            
            // Drop
            uploadZone.addEventListener('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                uploadZone.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    fileInput.files = files;
                    previewImage(fileInput);
                }
            });
        }
        
        // Form validation
        document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
            const password = document.getElementById('newPassword').value;
            const confirm = document.getElementById('confirmPassword').value;
            
            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match! Please confirm your new password.');
                document.getElementById('confirmPassword').focus();
            }
        });
        
        // Image error handling
        const profileImage = document.getElementById('profileImage');
        if (profileImage) {
            profileImage.onerror = function() {
                this.style.display = 'none';
                const initials = document.getElementById('initialsDisplay');
                if (initials) {
                    initials.style.display = 'flex';
                }
            };
        }
        
        // Add loading animation to buttons
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function() {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Processing...';
                    submitBtn.disabled = true;
                }
            });
        });
    });
</script>

</body>
</html>

<?php
$conn->close();
?>