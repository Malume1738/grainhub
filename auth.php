<?php
require_once 'config.php';
require_once 'functions.php';

// Kazi ya kuregister admin
function register_admin($first_name, $last_name, $email, $phone, $password, $confirm_password) {
    global $pdo;
    
    // Angalia ikiwa password zinafanana
    if ($password !== $confirm_password) {
        return "Passwords do not match";
    }
    
    // Angalia ikiwa email tayari imesajiliwa
    $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->rowCount() > 0) {
        return "Email already registered";
    }
    
    // Weka password kwa usalama
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Ingiza data kwenye database
    $stmt = $pdo->prepare("INSERT INTO admins (first_name, last_name, email, phone, password) VALUES (?, ?, ?, ?, ?)");
    
    if ($stmt->execute([$first_name, $last_name, $email, $phone, $hashed_password])) {
        return true;
    } else {
        return "Registration failed. Please try again.";
    }
}

// Kazi ya kuingia admin
function login_admin($email, $password) {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ?");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();
    
    if ($admin && password_verify($password, $admin['password'])) {
        // Weka session
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_email'] = $admin['email'];
        $_SESSION['admin_name'] = $admin['first_name'] . ' ' . $admin['last_name'];
        $_SESSION['admin_role'] = $admin['role'];
        
        return true;
    }
    
    return "Invalid email or password";
}

// Kazi ya kutoka kwenye mfumo
function logout_admin() {
    session_destroy();
    header("Location: " . ADMIN_URL . "index.php");
    exit();
}
?>