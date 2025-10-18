<?php
require_once '../include/config.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}



try {
    $Departments_stmt = $conn->query("SELECT department_id, department_name FROM departments ORDER BY department_name ASC");
    $Departments = $Departments_stmt->fetchAll(PDO::FETCH_ASSOC);
     // Instead of echoing the array, you should iterate through it
      foreach ($Departments as $Department) {
     // Now you can use the department data, for example:
     }
} catch (PDOException $e) {
    $_SESSION['error'] = "Database Error: Could not fetch department list. " . $e->getMessage();
    $Departments = []; 
}




$error = '';
$login_attempts = $_SESSION['login_attempts'] ?? 0;
$last_attempt = $_SESSION['last_attempt'] ?? 0;
$lockout_time = 300; // 5 minutes in seconds

// Check if account is temporarily locked
if ($login_attempts >= 5 && (time() - $last_attempt) < $lockout_time) {
    $remaining_time = $lockout_time - (time() - $last_attempt);
    $error = "Too many failed attempts. Please try again in " . ceil($remaining_time / 60) . " minutes.";
} elseif ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $remember_me = isset($_POST['remember_me']);

    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password";
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM users WHERE username = :username");
            $stmt->bindParam(':username', $username);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // First check if account is active
                if ($user['status'] == 'inactive') {
                    $error = "Your account is inactive. Please contact the administrator.";
                }
                // Then check if account is locked
                elseif ($user['is_locked'] == 1 && (time() - strtotime($user['lock_time'])) < $lockout_time) {
                    $remaining_time = $lockout_time - (time() - strtotime($user['lock_time']));
                    $error = "Account is locked. Please try again in " . ceil($remaining_time / 60) . " minutes.";
                }
                // Then verify password
                elseif (password_verify($password, $user['password'])) {
                    // Successful login - reset attempts
                    unset($_SESSION['login_attempts']);
                    unset($_SESSION['last_attempt']);

                    // Set session variables
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['user_type'] = $user['user_type'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['branch_id'] = $user['branch_id'];
                    $_SESSION['department_id'] = $user['department_id'];
                    $_SESSION['last_activity'] = time();

                    // Set remember me cookie if requested
                    if ($remember_me) {
                        $token = bin2hex(random_bytes(32));
                        $expiry = time() + 60 * 60 * 24 * 30; // 30 days
                        
                        setcookie('remember_token', $token, $expiry, '/');
                        
                        // Store token in database
                        $update = $conn->prepare("UPDATE users SET remember_token = :token, token_expiry = FROM_UNIXTIME(:expiry) WHERE user_id = :user_id");
                        $update->bindParam(':token', $token);
                        $update->bindParam(':expiry', $expiry);
                        $update->bindParam(':user_id', $user['user_id']);
                        $update->execute();
                    }

                    // Update last login and reset lock status
                    $update = $conn->prepare("UPDATE users SET last_login = NOW(), login_attempts = 0, is_locked = 0, lock_time = NULL WHERE user_id = :user_id");
                    $update->bindParam(':user_id', $user['user_id']);
                    $update->execute();

                    // Regenerate session ID
                    session_regenerate_id(true);

                    // Redirect
                    header("Location: ../index.php");
                    exit();
                } else {
                    // Failed attempt
                    $_SESSION['login_attempts'] = $login_attempts + 1;
                    $_SESSION['last_attempt'] = time();
                    
                    // Update database attempts
                    $db_attempts = $user['login_attempts'] + 1;
                    $update = $conn->prepare("UPDATE users SET login_attempts = :attempts WHERE user_id = :user_id");
                    $update->bindParam(':attempts', $db_attempts);
                    $update->bindParam(':user_id', $user['user_id']);
                    $update->execute();
                    
                    // Lock account if too many attempts
                    if ($db_attempts >= 5) {
                        $lock = $conn->prepare("UPDATE users SET is_locked = 1, lock_time = NOW() WHERE user_id = :user_id");
                        $lock->bindParam(':user_id', $user['user_id']);
                        $lock->execute();
                        $error = "Too many failed attempts. Your account has been locked for 5 minutes.";
                    } else {
                        $remaining_attempts = 5 - $db_attempts;
                        $error = "Invalid username or password. You have $remaining_attempts attempts remaining.";
                    }
                }
            } else {
                $error = "Invalid username or password";
                $_SESSION['login_attempts'] = $login_attempts + 1;
                $_SESSION['last_attempt'] = time();
            }
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            $error = "A system error occurred. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/css/toastr.min.css">
    <style>
        :root {
            --primary-color: #667eea;
            --secondary-color: #764ba2;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
        }
        
        body {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Poppins', sans-serif;
            overflow: hidden;
        }

        .login-container {
            position: relative;
            z-index: 1;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.97);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
            transform-style: preserve-3d;
            transform: perspective(1000px);
            transition: all 0.5s ease;
            overflow: hidden;
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .login-card:hover {
            transform: perspective(1000px) rotateY(5deg) rotateX(2deg);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }

        .login-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            padding: 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .login-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
            transform: rotate(30deg);
            animation: shine 8s infinite linear;
        }

        @keyframes shine {
            0% { transform: rotate(30deg) translate(-10%, -10%); }
            100% { transform: rotate(30deg) translate(10%, 10%); }
        }

        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.25rem rgba(118, 75, 162, 0.25);
        }

        .btn-login {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            border: none;
            transition: all 0.3s;
            letter-spacing: 1px;
            font-weight: 600;
            position: relative;
            overflow: hidden;
        }

        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
            background: linear-gradient(135deg, var(--secondary-color) 0%, var(--primary-color) 100%);
        }

        .btn-login:active {
            transform: translateY(1px);
        }

        .btn-login::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(255,255,255,0.2) 0%, rgba(255,255,255,0) 100%);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .btn-login:hover::after {
            transform: translateX(100%);
        }

        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
            transition: all 0.3s;
        }

        .password-toggle:hover {
            color: var(--secondary-color);
        }

        .form-floating {
            position: relative;
            margin-bottom: 1.5rem;
        }

        .alert {
            border-radius: 10px;
            border: none;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .logo {
            width: 90px;
            height: 90px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.15);
            transition: all 0.5s ease;
            position: relative;
            z-index: 2;
        }

        .logo:hover {
            transform: rotate(360deg) scale(1.1);
        }

        .logo i {
            font-size: 45px;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .form-check-input:checked {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
        }

        .forgot-password {
            color: var(--secondary-color);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }

        .forgot-password:hover {
            color: var(--primary-color);
            text-decoration: underline;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 2rem;
        }

        .footer-links a {
            color: var(--dark-color);
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s;
        }

        .footer-links a:hover {
            color: var(--secondary-color);
            transform: translateY(-2px);
        }

        .particles {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
        }

        .particle {
            position: absolute;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            animation: float linear infinite;
        }

        @keyframes float {
            0% { transform: translateY(0) rotate(0deg); }
            100% { transform: translateY(-100vh) rotate(360deg); }
        }

        .social-login {
            margin-top: 2rem;
            text-align: center;
        }

        .social-login p {
            position: relative;
            margin-bottom: 1.5rem;
            color: #6c757d;
        }

        .social-login p::before,
        .social-login p::after {
            content: '';
            position: absolute;
            top: 50%;
            width: 30%;
            height: 1px;
            background: #dee2e6;
        }

        .social-login p::before {
            left: 0;
        }

        .social-login p::after {
            right: 0;
        }

        .social-buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
        }

        .social-btn {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
            transition: all 0.3s;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .social-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
        }

        .social-btn.google {
            background: #DB4437;
        }

        .social-btn.facebook {
            background: #4267B2;
        }

        .social-btn.twitter {
            background: #1DA1F2;
        }

        .progress-container {
            height: 5px;
            background: #e9ecef;
            border-radius: 5px;
            margin-bottom: 1rem;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            transition: width 0.5s ease;
        }

        .password-strength {
            font-size: 0.8rem;
            text-align: right;
            margin-top: -0.5rem;
            margin-bottom: 1rem;
            color: #6c757d;
        }

        .strength-weak {
            color: var(--danger-color);
        }

        .strength-medium {
            color: var(--warning-color);
        }

        .strength-strong {
            color: var(--success-color);
        }
    </style>
</head>

<body>
    <!-- Animated Background Particles -->
    <div class="particles" id="particles"></div>

    <div class="container login-container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="login-card animate__animated animate__fadeIn">
                    <div class="login-header">
                        <div class="logo">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <h3 class="mb-2">H&D Associative</h3>
                        <p class="mb-0">Student Management System</p>
                    </div>
                    <div class="card-body p-4 pt-5">
                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger animate__animated animate__shakeX"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>

                        <form action="login.php" method="POST" autocomplete="off" id="loginForm">
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control" id="username" name="username" placeholder="Username" required value="admin">
                                <label for="username"><i class="fas fa-user me-2"></i>Username</label>
                            </div>
                            
                            <div class="form-floating mb-3 position-relative">
                                <input type="password" class="form-control" id="password" name="password" placeholder="Password" required value="password">
                                <label for="password"><i class="fas fa-lock me-2"></i>Password</label>
                                <span class="password-toggle" onclick="togglePassword()">
                                    <i class="fas fa-eye" id="toggleIcon"></i>
                                </span>
                            </div>
                            
                            <div class="progress-container" id="passwordStrengthContainer" style="display: none;">
                                <div class="progress-bar" id="passwordStrengthBar"></div>
                            </div>
                            <div class="password-strength" id="passwordStrengthText"></div>
                            
                        
                            
                            <div class="d-grid mb-3">
                                <button type="submit" class="btn btn-login btn-primary btn-block py-3" id="loginButton">
                                    <i class="fas fa-sign-in-alt me-2"></i>LOGIN
                                    <span class="spinner-border spinner-border-sm ms-2 d-none" id="loginSpinner" role="status" aria-hidden="true"></span>
                                </button>
                            </div>
                            
                           
                        </form>
                        
                        
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php require("../include/footer.php"); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/js/toastr.min.js"></script>
    <script>
        // Create animated particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            const particleCount = 20;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.classList.add('particle');
                
                // Random size between 5px and 15px
                const size = Math.random() * 10 + 5;
                particle.style.width = `${size}px`;
                particle.style.height = `${size}px`;
                
                // Random position
                particle.style.left = `${Math.random() * 100}%`;
                particle.style.bottom = `-${size}px`;
                
                // Random opacity
                particle.style.opacity = Math.random() * 0.5 + 0.1;
                
                // Random animation duration (10s to 20s) and delay (0s to 10s)
                const duration = Math.random() * 10 + 10;
                const delay = Math.random() * 10;
                particle.style.animation = `float ${duration}s linear ${delay}s infinite`;
                
                particlesContainer.appendChild(particle);
            }
        }
        
        // Toggle password visibility
        function togglePassword() {
            const password = document.getElementById('password');
            const icon = document.getElementById('toggleIcon');
            
            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        // Form submission handler
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const loginButton = document.getElementById('loginButton');
            const spinner = document.getElementById('loginSpinner');
            
            // Show loading spinner
            loginButton.disabled = true;
            spinner.classList.remove('d-none');
            
            // Simulate network delay for demo
            setTimeout(() => {
                spinner.classList.add('d-none');
                loginButton.disabled = false;
            }, 1500);
        });
        
        // Password strength real-time feedback
        document.getElementById('password').addEventListener('input', updatePasswordStrength);
        
        // Initialize particles when DOM is loaded
        document.addEventListener('DOMContentLoaded', function() {
            createParticles();
            
            // Demo toast notification
            setTimeout(() => {
                toastr.options = {
                    positionClass: 'toast-bottom-right',
                    progressBar: true,
                    timeOut: 5000,
                    closeButton: true
                };
                toastr.info('Welcome to our student management system!', 'Hello there');
            }, 1000);
        });
    </script>
</body>

</html>