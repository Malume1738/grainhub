<?php
require_once '../config.php';
require_once '../auth.php';

$error = '';
$success = '';

// Kama tayari ameingia, pelekwa kwenye dashboard
if (is_admin_logged_in()) {
    header("Location: dashboard.php");
    exit();
}

// Kuchakua maelezo ya kujiandikisha
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = clean_input($_POST['first_name']);
    $last_name = clean_input($_POST['last_name']);
    $email = clean_input($_POST['email']);
    $phone = clean_input($_POST['phone']);
    $password = clean_input($_POST['password']);
    $confirm_password = clean_input($_POST['confirm_password']);
    
    $result = register_admin($first_name, $last_name, $email, $phone, $password, $confirm_password);
    
    if ($result === true) {
        $success = "Registration successful! You can now login.";
    } else {
        $error = $result;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Registration | GrainHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #ff3366;
            --dark: #2d3436;
            --light-bg: #f8f9fa;
            --border-color: #e0e0e0;
            --focus-shadow: 0 0 0 0.25rem rgba(255, 51, 102, 0.15);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #fff5f7 0%, #ffeef2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            padding: 20px 0;
        }
        
        .register-container {
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(255, 51, 102, 0.15);
            overflow: hidden;
            transition: var(--transition);
        }
        
        .register-container:hover {
            box-shadow: 0 25px 70px rgba(255, 51, 102, 0.2);
        }
        
        .register-left {
            background: linear-gradient(135deg, var(--dark), #3a4043);
            color: white;
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .register-left::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent, rgba(255, 51, 102, 0.1), transparent);
            animation: shimmer 3s infinite linear;
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        .brand-logo {
            font-family: 'Poppins', sans-serif;
            font-weight: 800;
            font-size: 2.8rem;
            margin-bottom: 25px;
            position: relative;
            z-index: 1;
        }
        
        /* Enhanced Input Styling */
        .register-form .form-group {
            margin-bottom: 1.5rem;
            position: relative;
        }
        
        .register-form .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .register-form .input-group {
            position: relative;
            border-radius: 14px;
            overflow: hidden;
            transition: var(--transition);
        }
        
        .register-form .input-group:focus-within {
            transform: translateY(-2px);
            box-shadow: var(--focus-shadow);
        }
        
        .register-form .input-group-text {
            background: linear-gradient(135deg, var(--primary), #ff6b81);
            border: none;
            color: white;
            padding: 0 20px;
            min-width: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            transition: var(--transition);
        }
        
        .register-form .form-control {
            padding: 16px 20px;
            border: 2px solid var(--border-color);
            border-left: none;
            border-radius: 0 14px 14px 0;
            font-size: 1rem;
            font-weight: 500;
            transition: var(--transition);
            height: 55px;
            background-color: var(--light-bg);
        }
        
        .register-form .form-control:focus {
            background-color: white;
            border-color: var(--primary);
            box-shadow: none;
        }
        
        .register-form .form-control:hover {
            background-color: white;
        }
        
        .register-form .input-group:has(.form-control:focus) .input-group-text {
            background: linear-gradient(135deg, var(--dark), #444);
        }
        
        .input-hint {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 5px;
            padding-left: 5px;
        }
        
        .password-strength {
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
            position: relative;
        }
        
        .password-strength::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            width: 0;
            background: var(--primary);
            transition: width 0.3s ease;
        }
        
        .btn-register {
            background: linear-gradient(135deg, var(--primary), #ff6b81);
            color: white;
            border: none;
            padding: 18px;
            border-radius: 14px;
            font-weight: 600;
            font-size: 1.1rem;
            width: 100%;
            transition: var(--transition);
            margin-top: 10px;
            letter-spacing: 0.5px;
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
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-register:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(255, 51, 102, 0.4);
        }
        
        .btn-register:hover::before {
            left: 100%;
        }
        
        .btn-register:active {
            transform: translateY(-1px);
        }
        
        .login-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 700;
            position: relative;
            padding: 2px 0;
            transition: var(--transition);
        }
        
        .login-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary);
            transition: width 0.3s ease;
        }
        
        .login-link:hover {
            color: #ff0040;
        }
        
        .login-link:hover::after {
            width: 100%;
        }
        
        .alert {
            border-radius: 14px;
            border: none;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border-left: 4px solid #28a745;
            color: #155724;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            border-left: 4px solid #dc3545;
            color: #721c24;
        }
        
        .alert-link {
            font-weight: 700;
            text-decoration: none;
            color: #ff3366;
        }
        
        @media (max-width: 992px) {
            .register-left {
                padding: 40px 30px;
            }
            
            .register-form .form-control {
                height: 52px;
                padding: 15px 18px;
            }
        }
        
        @media (max-width: 768px) {
            .register-container {
                margin: 0 10px;
            }
            
            .brand-logo {
                font-size: 2.2rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-11 col-xl-10">
                <div class="row register-container">
                    <!-- Left Column -->
                    <div class="col-lg-6 register-left d-none d-lg-block">
                        <div class="text-center">
                            <i class="fas fa-user-shield fa-4x mb-4" style="color: #ff3366;"></i>
                            <h1 class="brand-logo">GrainHub <span style="color: #ff3366;">Admin</span></h1>
                            <p class="lead mb-4">Create your administrator account to manage the grain products ecommerce system with advanced security features.</p>
                            <div class="mt-5 pt-3">
                                <div class="d-flex align-items-center justify-content-center gap-4 mb-4">
                                    <div class="text-center">
                                        <i class="fas fa-shield-alt fa-2x" style="color: #ff3366;"></i>
                                        <h5 class="mt-3">Bank-Level Security</h5>
                                        <small>256-bit encryption</small>
                                    </div>
                                    <div class="text-center">
                                        <i class="fas fa-bolt fa-2x" style="color: #ff3366;"></i>
                                        <h5 class="mt-3">Fast Setup</h5>
                                        <small>Get started in minutes</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column - Registration Form -->
                    <div class="col-lg-6 p-4 p-md-5">
                        <div class="text-center mb-4 d-lg-none">
                            <i class="fas fa-user-shield fa-3x" style="color: #ff3366;"></i>
                            <h2 class="brand-logo mt-2" style="color: #ff3366; font-size: 2.2rem;">Admin Registration</h2>
                        </div>
                        
                        <h2 class="text-center mb-4 fw-bold" style="color: var(--dark);">Create Admin Account</h2>
                        <p class="text-center text-muted mb-5">Fill in your details to create a new administrator account</p>
                        
                        <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-exclamation-circle me-3"></i>
                                <div><?php echo $error; ?></div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-check-circle me-3"></i>
                                <div>
                                    <?php echo $success; ?>
                                    <div class="mt-2">
                                        <a href="index.php" class="alert-link">
                                            <i class="fas fa-sign-in-alt me-1"></i> Click here to login
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        <?php endif; ?>
                        
                        <form method="POST" class="register-form" id="registrationForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="first_name" class="form-label">
                                            <i class="fas fa-user-circle"></i> First Name
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                                   required placeholder="Enter first name">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="last_name" class="form-label">
                                            <i class="fas fa-user-circle"></i> Last Name
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                                            <input type="text" class="form-control" id="last_name" name="last_name" 
                                                   required placeholder="Enter last name">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="email" class="form-label">
                                    <i class="fas fa-envelope"></i> Email Address
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           required placeholder="admin@grainhub.co.tz">
                                </div>
                                <div class="input-hint">
                                    <i class="fas fa-info-circle"></i> Use your official email address
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone" class="form-label">
                                    <i class="fas fa-phone-alt"></i> Phone Number
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                    <input type="tel" class="form-control" id="phone" name="phone" required 
                                           placeholder="+255 123 456 789">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="password" class="form-label">
                                            <i class="fas fa-key"></i> Password
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                            <input type="password" class="form-control" id="password" name="password" 
                                                   required minlength="6" placeholder="Create password">
                                        </div>
                                        <div class="password-strength" id="passwordStrength"></div>
                                        <div class="input-hint">
                                            <i class="fas fa-shield-alt"></i> Minimum 6 characters with letters & numbers
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="confirm_password" class="form-label">
                                            <i class="fas fa-key"></i> Confirm Password
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                            <input type="password" class="form-control" id="confirm_password" 
                                                   name="confirm_password" required placeholder="Confirm password">
                                        </div>
                                        <div id="passwordMatch" class="input-hint"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-register mb-4">
                                <i class="fas fa-user-plus me-2"></i> Create Admin Account
                            </button>
                            
                            <div class="text-center pt-3">
                                <p class="mb-0" style="color: var(--dark);">
                                    Already have an account? 
                                    <a href="index.php" class="login-link">Login here</a>
                                </p>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password strength indicator
        const passwordInput = document.getElementById('password');
        const passwordStrength = document.getElementById('passwordStrength');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatch = document.getElementById('passwordMatch');
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            if (password.length >= 6) strength += 25;
            if (/[A-Z]/.test(password)) strength += 25;
            if (/[0-9]/.test(password)) strength += 25;
            if (/[^A-Za-z0-9]/.test(password)) strength += 25;
            
            passwordStrength.style.width = strength + '%';
            passwordStrength.style.background = strength < 50 ? '#dc3545' : 
                                               strength < 75 ? '#ffc107' : '#28a745';
        });
        
        confirmPasswordInput.addEventListener('input', function() {
            if (passwordInput.value !== this.value && this.value.length > 0) {
                passwordMatch.innerHTML = '<i class="fas fa-times text-danger"></i> Passwords do not match';
                passwordMatch.style.color = '#dc3545';
            } else if (this.value.length > 0) {
                passwordMatch.innerHTML = '<i class="fas fa-check text-success"></i> Passwords match';
                passwordMatch.style.color = '#28a745';
            } else {
                passwordMatch.innerHTML = '';
            }
        });
        
        // Form validation
        document.getElementById('registrationForm').addEventListener('submit', function(e) {
            if (passwordInput.value !== confirmPasswordInput.value) {
                e.preventDefault();
                alert('Please make sure passwords match!');
                confirmPasswordInput.focus();
            }
        });
    </script>
</body>
</html>