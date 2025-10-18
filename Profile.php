<?php
require_once './include/config.php';

// --- SETUP ---
$userId = $_SESSION['user_id'];
$userType = $_SESSION['user_type']; // Get user type from session for security checks
define('UPLOAD_PATH', 'uploads/');
$fullName = $_SESSION['full_name'];

// --- FORM HANDLING ---

// 1. Handle Profile Details Update
if (isset($_POST['update_details'])) {
    $fullName = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);

    if (empty($fullName) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = "Invalid data provided. Please check your full name and email.";
    } else {
        try {
            $stmt = $conn->prepare("UPDATE users SET full_name = :full_name, email = :email, phone = :phone WHERE user_id = :user_id");
            $stmt->execute([':full_name' => $fullName, ':email' => $email, ':phone' => $phone, ':user_id' => $userId]);
            $_SESSION['full_name'] = $fullName;
            $_SESSION['email'] = $email;
            $_SESSION['success'] = "Profile details updated successfully!";
        } catch (PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
    }
    header("Location: profile.php");
    exit();
}

// 2. Handle Password Change
if (isset($_POST['change_password'])) {
    if ($userType !== 'admin') {
        $_SESSION['error'] = "You do not have permission to change passwords.";
        header("Location: profile.php");
        exit();
    }

    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];

    $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = :user_id");
    $stmt->execute([':user_id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($currentPassword, $user['password'])) {
        $_SESSION['error'] = "Current password is incorrect.";
    } elseif ($newPassword !== $confirmPassword) {
        $_SESSION['error'] = "New passwords do not match.";
    } elseif (strlen($newPassword) < 8) {
        $_SESSION['error'] = "Password must be at least 8 characters long.";
    } else {

        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = :password WHERE user_id = :user_id");
        $stmt->execute([':password' => $hashedPassword, ':user_id' => $userId]);
        $_SESSION['success'] = "Password changed successfully!";

    }
    header("Location: profile.php");
    exit();
}

// 3. Handle Profile Picture Upload
if (isset($_POST['update_picture'])) {
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $fileName = $_FILES['profile_picture']['name'];
        $fileTmpName = $_FILES['profile_picture']['tmp_name'];
        $fileSize = $_FILES['profile_picture']['size'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($fileExt, $allowed)) {
            $_SESSION['error'] = "Invalid file type. Only JPG, PNG, and GIF are allowed.";
        } elseif ($fileSize > 2000000) {
            $_SESSION['error'] = "File size exceeds the 2MB limit.";
        } else {
            $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $userId]);
            $oldPicture = $stmt->fetchColumn();
            $newFileName = 'user_' . $userId . '_' . uniqid('', true) . '.' . $fileExt;
            $destination = UPLOAD_PATH . $newFileName;
            if (move_uploaded_file($fileTmpName, $destination)) {
                $stmt = $conn->prepare("UPDATE users SET profile_picture = :profile_picture WHERE user_id = :user_id");
                $stmt->execute([':profile_picture' => $newFileName, ':user_id' => $userId]);
                if ($oldPicture && file_exists(UPLOAD_PATH . $oldPicture)) {
                    unlink(UPLOAD_PATH . $oldPicture);
                }
                $_SESSION['success'] = "Profile picture updated successfully!";
            } else {
                $_SESSION['error'] = "Failed to upload the file.";
            }
        }
    } else {
        $_SESSION['error'] = "Please select a file to upload.";
    }
    header("Location: profile.php");
    exit();
}

// 4. Handle Profile Picture Deletion
if (isset($_POST['delete_picture'])) {
    $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = :user_id");
    $stmt->execute([':user_id' => $userId]);
    $pictureToDelete = $stmt->fetchColumn();
    if ($pictureToDelete) {
        $stmt = $conn->prepare("UPDATE users SET profile_picture = NULL WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        if (file_exists(UPLOAD_PATH . $pictureToDelete)) {
            unlink(UPLOAD_PATH . $pictureToDelete);
        }
        $_SESSION['success'] = "Profile picture removed.";
    } else {
        $_SESSION['error'] = "No profile picture to remove.";
    }
    header("Location: profile.php");
    exit();
}

// --- DATA FETCHING for display ---
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = :user_id");
$stmt->bindParam(':user_id', $userId);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <?php include './include/head.php'; ?>
    <style>
        /* Improved navbar and sidebar styles */
        .sidebar {
            width: 280px;
            min-height: 100vh;
            transition: all 0.3s;
            position: fixed;
            z-index: 1050;
            left: 0;
            top: 0;
            background-color: #f8f9fa;
            border-right: 1px solid #dee2e6;
        }
        
        .main-content {
            margin-left: 280px;
            transition: all 0.3s;
        }
        
         .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
                box-shadow: 5px 0 15px rgba(0, 0, 0, 0.1);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .navbar-mobile {
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            
            .container-fluid {
                padding-top: 70px;
            }
        }
        
        .sidebar-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0,0,0,0.5);
            z-index: 1040;
            display: none;
        }
        
        /* Profile specific styles */
        .profile-header {
            background: linear-gradient(to right, #6a11cb 0%, #2575fc 100%);
            color: white;
            padding: 2rem;
            border-radius: 0.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }
        
        .profile-avatar-lg {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            font-weight: bold;
            border: 4px solid white;
        }
        
        .profile-avatar-lg img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        
        .profile-details h3 { font-weight: 600; }
        .profile-details p { font-size: 1rem; opacity: 0.9; }
        .card-header h5 { font-weight: 600; }
        .card { box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); transition: transform 0.2s; }
        .card:hover { transform: translateY(-5px); }
        
        /* Responsive adjustments */
        @media (max-width: 767.98px) {
            .profile-header {
                padding: 1.5rem;
            }
            
            .profile-avatar-lg {
                width: 80px;
                height: 80px;
                font-size: 2rem;
            }
            
            .profile-details h3 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>

<body>
    <!-- Mobile Navbar -->

    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
            <button class="sidebar-toggler" id="sidebarToggler">
                <i class="fas fa-bars"></i>
            </button>
            <span class="navbar-brand mb-0 h1">My Profile</span>
            <div class="d-flex align-items-center">
                <div class="dropdown">
                    <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                        <div class="user-avatar me-2"><?php echo strtoupper(substr($fullName, 0, 1)); ?></div>
                        <span><?php echo htmlspecialchars($fullName); ?> (<?php echo ucfirst($userType); ?>)</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                        <li><a class="dropdown-item" href="Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="Login/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </nav>
    
    <!-- Sidebar Backdrop -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    
    <?php include './include/sidebar.php'; ?>

    <div class="main-content" id="mainContent">
        <div class="container-fluid py-4">
            <!-- Alert Messages -->
            <?php if (isset($_SESSION['success'])) : ?>
                <div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])) : ?>
                <div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInDown" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Profile Header -->
            <div class="profile-header animate__animated animate__fadeIn">
                <div class="row align-items-center">
                    <div class="col-md-3 text-center mb-3 mb-md-0">
                        <div class="profile-avatar-lg">
                            <?php if (!empty($user['profile_picture']) && file_exists(UPLOAD_PATH . $user['profile_picture'])) : ?>
                                <img src="<?php echo UPLOAD_PATH . htmlspecialchars($user['profile_picture']); ?>" alt="Profile Picture">
                            <?php else : ?>
                                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-9 profile-details">
                        <h3><?php echo htmlspecialchars($user['full_name']); ?></h3>
                        <p class="mb-1"><i class="fas fa-user-tag fa-fw me-2"></i><?php echo ucfirst($user['user_type']); ?></p>
                        <p class="mb-1"><i class="fas fa-envelope fa-fw me-2"></i><?php echo htmlspecialchars($user['email']); ?></p>
                        <?php if (!empty($user['phone'])) : ?>
                            <p class="mb-1"><i class="fas fa-phone fa-fw me-2"></i><?php echo htmlspecialchars($user['phone']); ?></p>
                        <?php endif; ?>
                        <p class="mb-0 text-white-50"><i class="fas fa-calendar-alt fa-fw me-2"></i>Member since <?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <!-- Edit Details Card -->
                <div class="col-lg-<?php echo ($user['user_type'] === 'admin') ? '6' : '12'; ?>">
                    <div class="card animate__animated animate__fadeInUp">
                        <div class="card-header"><h5 class="mb-0"><i class="fas fa-user-edit me-2"></i>Edit Details</h5></div>
                        <div class="card-body">
                            <form method="POST" action="profile.php" class="needs-validation" novalidate>
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">Full Name</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                    <div class="invalid-feedback">Please provide your full name.</div>
                                </div>
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                                    <div class="invalid-feedback">Please provide a valid email.</div>
                                </div>
                                <div class="mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                </div>
                                <button type="submit" name="update_details" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Changes</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Change Password Card -->
                <?php if ($user['user_type'] === 'admin') : ?>
                    <div class="col-lg-6">
                        <div class="card animate__animated animate__fadeInUp" style="animation-delay: 0.1s;">
                            <div class="card-header"><h5 class="mb-0"><i class="fas fa-key me-2"></i>Change Password</h5></div>
                            <div class="card-body">
                                <form method="POST" action="profile.php" class="needs-validation" novalidate>
                                    <div class="mb-3">
                                        <label for="current_password" class="form-label">Current Password</label>
                                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                                        <div class="invalid-feedback">Current password is required.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="new_password" class="form-label">New Password</label>
                                        <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
                                        <div class="invalid-feedback">Password must be at least 8 characters.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                        <div class="invalid-feedback">Please confirm your new password.</div>
                                    </div>
                                    <button type="submit" name="change_password" class="btn btn-warning"><i class="fas fa-lock me-2"></i>Update Password</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php require("include/footer.php"); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar toggle functionality
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggler = document.getElementById('sidebarToggler');
            const sidebar = document.querySelector('.sidebar');
            const sidebarBackdrop = document.getElementById('sidebarBackdrop');
            const mainContent = document.getElementById('mainContent');
            
            if (sidebarToggler) {
                sidebarToggler.addEventListener('click', function() {
                    sidebar.classList.toggle('show');
                    sidebarBackdrop.style.display = sidebar.classList.contains('show') ? 'block' : 'none';
                    document.body.style.overflow = sidebar.classList.contains('show') ? 'hidden' : 'auto';
                });
            }
            
            if (sidebarBackdrop) {
                sidebarBackdrop.addEventListener('click', function() {
                    sidebar.classList.remove('show');
                    this.style.display = 'none';
                    document.body.style.overflow = 'auto';
                });
            }

            // Close sidebar when clicking on a nav link (mobile)
            document.querySelectorAll('.sidebar .nav-link').forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth < 992) {
                        sidebar.classList.remove('show');
                        sidebarBackdrop.style.display = 'none';
                        document.body.style.overflow = 'auto';
                    }
                });
            });

            // Form validation
            (function() {
                'use strict'
                var forms = document.querySelectorAll('.needs-validation')
                Array.prototype.slice.call(forms)
                    .forEach(function(form) {
                        form.addEventListener('submit', function(event) {
                            if (!form.checkValidity()) {
                                event.preventDefault()
                                event.stopPropagation()
                            }
                            form.classList.add('was-validated')
                        }, false)
                    })
            })();
        });
    </script>
</body>
</html>