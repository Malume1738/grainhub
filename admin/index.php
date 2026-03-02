<?php
require_once '../config.php';
require_once '../auth.php';

$error = '';

// Kama tayari ameingia, pelekwa kwenye dashboard
if (is_admin_logged_in()) {
    header("Location: dashboard.php");
    exit();
}

// Kuchakua maelezo ya kuingia
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = clean_input($_POST['email']);
    $password = clean_input($_POST['password']);
    
    $result = login_admin($email, $password);
    
    if ($result === true) {
        header("Location: dashboard.php");
        exit();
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
    <title>Admin Login | GrainHub</title>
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
        
        .login-container {
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(255, 51, 102, 0.15);
            overflow: hidden;
            transition: var(--transition);
        }
        
        .login-container:hover {
            box-shadow: 0 25px 70px rgba(255, 51, 102, 0.2);
        }
        
        .login-left {
            background: linear-gradient(135deg, var(--primary), #ff6b81);
            color: white;
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .login-left::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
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
        .login-form .form-group {
            margin-bottom: 1.75rem;
            position: relative;
        }
        
        .login-form .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .login-form .input-group {
            position: relative;
            border-radius: 14px;
            overflow: hidden;
            transition: var(--transition);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }
        
        .login-form .input-group:focus-within {
            transform: translateY(-2px);
            box-shadow: var(--focus-shadow), 0 8px 25px rgba(255, 51, 102, 0.1);
        }
        
        .login-form .input-group-text {
            background: linear-gradient(135deg, var(--primary), #ff6b81);
            border: none;
            color: white;
            padding: 0 22px;
            min-width: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            transition: var(--transition);
        }
        
        .login-form .form-control {
            padding: 18px 22px;
            border: 2px solid var(--border-color);
            border-left: none;
            border-radius: 0 14px 14px 0;
            font-size: 1.05rem;
            font-weight: 500;
            transition: var(--transition);
            height: 58px;
            background-color: var(--light-bg);
        }
        
        .login-form .form-control:focus {
            background-color: white;
            border-color: var(--primary);
            box-shadow: none;
        }
        
        .login-form .form-control:hover {
            background-color: white;
        }
        
        .login-form .input-group:has(.form-control:focus) .input-group-text {
            background: linear-gradient(135deg, var(--dark), #444);
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            z-index: 10;
            padding: 5px;
            transition: var(--transition);
        }
        
        .password-toggle:hover {
            color: var(--primary);
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--primary), #ff6b81);
            color: white;
            border: none;
            padding: 20px;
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
        
        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(255, 51, 102, 0.4);
        }
        
        .btn-login:hover::before {
            left: 100%;
        }
        
        .btn-login:active {
            transform: translateY(-1px);
        }
        
        .register-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 700;
            position: relative;
            padding: 2px 0;
            transition: var(--transition);
        }
        
        .register-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary);
            transition: width 0.3s ease;
        }
        
        .register-link:hover {
            color: #ff0040;
        }
        
        .register-link:hover::after {
            width: 100%;
        }
        
        .store-link {
            color: var(--dark);
            text-decoration: none;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 12px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: var(--transition);
            border: 1px solid #dee2e6;
        }
        
        .store-link:hover {
            background: linear-gradient(135deg, #e9ecef, #dee2e6);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            color: var(--primary);
        }
        
        .alert-danger {
            background: linear-gradient(135deg, rgba(255, 51, 102, 0.1), rgba(255, 107, 129, 0.1));
            border: 2px solid rgba(255, 51, 102, 0.3);
            color: var(--primary);
            border-radius: 14px;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(255, 51, 102, 0.1);
        }
        
        .feature-icon {
            width: 70px;
            height: 70px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 1.8rem;
            transition: var(--transition);
        }
        
        .feature-icon:hover {
            transform: scale(1.1) rotate(5deg);
            background: rgba(255, 255, 255, 0.3);
        }
        
        @media (max-width: 992px) {
            .login-left {
                padding: 40px 30px;
            }
            
            .login-form .form-control {
                height: 55px;
                padding: 16px 20px;
            }
        }
        
        @media (max-width: 768px) {
            .login-container {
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
                <div class="row login-container">
                    <!-- Left Column - Welcome Message -->
                    <div class="col-lg-6 login-left d-none d-lg-block">
                        <div class="text-center">
                            <div class="feature-icon">
                                <i class="fas fa-wheat-alt"></i>
                            </div>
                            <h1 class="brand-logo">GrainHub <span style="color: #ffcc00;">Admin</span></h1>
                            <p class="lead mb-4">Welcome back! Please login to manage your grain products ecommerce system with advanced dashboard controls.</p>
                            <div class="mt-5 pt-3">
                                <div class="row">
                                    <div class="col-6 mb-4">
                                        <i class="fas fa-chart-line fa-2x mb-3"></i>
                                        <h5>Analytics Dashboard</h5>
                                        <small>Real-time insights</small>
                                    </div>
                                    <div class="col-6 mb-4">
                                        <i class="fas fa-cogs fa-2x mb-3"></i>
                                        <h5>Advanced Controls</h5>
                                        <small>Full system access</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column - Login Form -->
                    <div class="col-lg-6 p-4 p-md-5">
                        <div class="text-center mb-4 d-lg-none">
                            <div class="feature-icon" style="width: 60px; height: 60px; font-size: 1.5rem;">
                                <i class="fas fa-wheat-alt"></i>
                            </div>
                            <h2 class="brand-logo mt-2" style="color: var(--primary); font-size: 2.2rem;">GrainHub Admin</h2>
                        </div>
                        
                        <h2 class="text-center mb-3 fw-bold" style="color: var(--dark);">Admin Login</h2>
                        <p class="text-center text-muted mb-5">Enter your credentials to access the admin dashboard</p>
                        
                        <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-exclamation-triangle me-3 fs-5"></i>
                                <div class="flex-grow-1"><?php echo $error; ?></div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        <?php endif; ?>
                        
                        <form method="POST" class="login-form" id="loginForm">
                            <div class="form-group">
                                <label for="email" class="form-label">
                                    <i class="fas fa-envelope"></i> Email Address
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email" required 
                                           placeholder="admin@grainhub.co.tz" autocomplete="username">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="password" class="form-label">
                                    <i class="fas fa-lock"></i> Password
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required 
                                           placeholder="Enter your password" autocomplete="current-password">
                                    <button type="button" class="password-toggle" id="togglePassword">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="rememberMe">
                                    <label class="form-check-label" for="rememberMe" style="color: var(--dark);">
                                        Remember me
                                    </label>
                                </div>
                                <a href="#" class="text-decoration-none" style="color: var(--primary); font-weight: 500;">
                                    <i class="fas fa-key me-1"></i> Forgot Password?
                                </a>
                            </div>
                            
                            <button type="submit" class="btn btn-login mb-4">
                                <i class="fas fa-sign-in-alt me-2"></i> Login to Dashboard
                            </button>
                            
                            <div class="text-center mb-4">
                                <p class="mb-0" style="color: var(--dark);">
                                    Don't have an account? 
                                    <a href="register.php" class="register-link">Register here</a>
                                </p>
                            </div>
                            
                            <hr class="my-4">
                            
                            <div class="text-center">
                                <a href="../index.php" class="store-link">
                                    <i class="fas fa-store me-2"></i> Go to Customer Store
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });
        
        // Form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all required fields!');
            }
        });
        
        // Remember me functionality
        document.getElementById('rememberMe').addEventListener('change', function() {
            if (this.checked) {
                localStorage.setItem('rememberAdmin', 'true');
            } else {
                localStorage.removeItem('rememberAdmin');
            }
        });
        
        // Check for saved email on page load
        window.addEventListener('DOMContentLoaded', function() {
            const savedEmail = localStorage.getItem('adminEmail');
            if (savedEmail) {
                document.getElementById('email').value = savedEmail;
                document.getElementById('rememberMe').checked = true;
            }
        });
        
        // Save email on form submit
        document.getElementById('loginForm').addEventListener('submit', function() {
            if (document.getElementById('rememberMe').checked) {
                localStorage.setItem('adminEmail', document.getElementById('email').value);
            }
        });
    </script>
</body>
</html>