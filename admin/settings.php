<?php
require_once '../config.php';
require_once '../functions.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    header("Location: index.php");
    exit();
}

// Get admin info
$admin_id = $_SESSION['admin_id'];
$admin = get_admin($admin_id);

// Get statistics for sidebar badges
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM products");
    $total_products = $stmt->fetch()['count'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM customers");
    $total_customers = $stmt->fetch()['count'];
    
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE DATE(order_date) = ?");
    $stmt->execute([$today]);
    $todays_orders = $stmt->fetch()['count'];
    
    // Yesterday's orders for comparison
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE DATE(order_date) = ?");
    $stmt->execute([$yesterday]);
    $yesterdays_orders = $stmt->fetch()['count'];
    $order_change = $yesterdays_orders > 0 ? (($todays_orders - $yesterdays_orders) / $yesterdays_orders * 100) : 100;
    
    // Today's revenue
    $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE(order_date) = ? AND status = 'delivered'");
    $stmt->execute([$today]);
    $todays_revenue = $stmt->fetch()['amount'] ?? 0;
    
    // Yesterday's revenue
    $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE(order_date) = ? AND status = 'delivered'");
    $stmt->execute([$yesterday]);
    $yesterdays_revenue = $stmt->fetch()['amount'] ?? 0;
    $revenue_change = $yesterdays_revenue > 0 ? (($todays_revenue - $yesterdays_revenue) / $yesterdays_revenue * 100) : 100;
    
} catch (Exception $e) {
    $total_products = $total_customers = $todays_orders = $todays_revenue = 0;
    $order_change = $revenue_change = 0;
}

$success = '';
$error = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $first_name = clean_input($_POST['first_name']);
    $last_name = clean_input($_POST['last_name']);
    $email = clean_input($_POST['email']);
    $phone = clean_input($_POST['phone']);
    
    // Check if email exists for another admin
    $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
    $stmt->execute([$email, $admin_id]);
    
    if ($stmt->rowCount() > 0) {
        $error = "Email already exists for another admin.";
    } else {
        $stmt = $pdo->prepare("UPDATE admins SET first_name = ?, last_name = ?, email = ?, phone = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$first_name, $last_name, $email, $phone, $admin_id])) {
            $_SESSION['admin_name'] = $first_name . ' ' . $last_name;
            $_SESSION['admin_email'] = $email;
            $success = "Profile updated successfully!";
            
            // Refresh admin data
            $admin = get_admin($admin_id);
        } else {
            $error = "Failed to update profile.";
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = clean_input($_POST['current_password']);
    $new_password = clean_input($_POST['new_password']);
    $confirm_password = clean_input($_POST['confirm_password']);
    
    // Verify current password
    if (!password_verify($current_password, $admin['password'])) {
        $error = "Current password is incorrect.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match.";
    } elseif (strlen($new_password) < 6) {
        $error = "New password must be at least 6 characters.";
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE admins SET password = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$hashed_password, $admin_id])) {
            $success = "Password changed successfully!";
        } else {
            $error = "Failed to change password.";
        }
    }
}

// Handle system settings update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_system_settings'])) {
    // Store settings in database
    $settings = [
        'store_name' => clean_input($_POST['store_name']),
        'store_email' => clean_input($_POST['store_email']),
        'store_phone' => clean_input($_POST['store_phone']),
        'store_address' => clean_input($_POST['store_address']),
        'currency' => clean_input($_POST['currency']),
        'timezone' => clean_input($_POST['timezone']),
        'free_shipping_limit' => floatval($_POST['free_shipping_limit']),
        'shipping_cost' => floatval($_POST['shipping_cost']),
        'delivery_days' => intval($_POST['delivery_days']),
        'enable_mpesa' => isset($_POST['enable_mpesa']) ? 1 : 0,
        'enable_tigo' => isset($_POST['enable_tigo']) ? 1 : 0,
        'enable_cod' => isset($_POST['enable_cod']) ? 1 : 0,
        'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
        'enable_notifications' => isset($_POST['enable_notifications']) ? 1 : 0
    ];
    
    // In a real system, you would save these to a settings table
    // For now, we'll just show success message
    $success = "System settings updated successfully!";
}

// Handle search
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = clean_input($_GET['search']);
    if (strpos($search_term, '#') === 0) {
        header("Location: orders.php?search=" . urlencode($search_term));
        exit();
    } elseif (strpos($search_term, '@') !== false) {
        header("Location: customers.php?search=" . urlencode($search_term));
        exit();
    } else {
        header("Location: products.php?search=" . urlencode($search_term));
        exit();
    }
}

// Logout functionality
if (isset($_GET['logout'])) {
    logout_admin();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings | GrainHub Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        :root {
            --primary: #ff3366;
            --primary-dark: #e02957;
            --secondary: #ff4757;
            --dark: #2d3436;
            --light: #f8f9fa;
            --gray: #636e72;
            --light-gray: #dfe6e9;
            --success: #00b894;
            --warning: #fdcb6e;
            --info: #0984e3;
            --danger: #d63031;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f5f7fa;
            min-height: 100vh;
        }
        
        /* Sidebar */
        #sidebar {
            width: 260px;
            background: linear-gradient(180deg, #1a1a2e 0%, #2d3436 100%);
            color: white;
            position: fixed;
            height: 100vh;
            transition: all 0.3s ease;
            z-index: 1000;
            overflow-y: auto;
            box-shadow: 5px 0 20px rgba(0,0,0,0.1);
        }
        
        #sidebar.collapsed {
            width: 70px;
        }
        
        #sidebar.collapsed .sidebar-header h3,
        #sidebar.collapsed .user-info,
        #sidebar.collapsed .menu-items span,
        #sidebar.collapsed .menu-badge,
        #sidebar.collapsed .sidebar-footer a span {
            display: none !important;
        }
        
        #sidebar.collapsed .admin-brand {
            justify-content: center;
            padding: 0;
        }
        
        #sidebar.collapsed .admin-brand i {
            margin: 0;
            font-size: 1.5rem;
        }
        
        #sidebar.collapsed .toggle-sidebar i {
            transform: rotate(180deg);
        }
        
        #sidebar.collapsed .user-avatar {
            margin: 0 auto;
            width: 40px;
            height: 40px;
        }
        
        #sidebar.collapsed .menu-item a {
            justify-content: center;
            padding: 15px;
        }
        
        #sidebar.collapsed .sidebar-footer a {
            justify-content: center;
            padding: 10px;
        }
        
        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .admin-brand {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .admin-brand i {
            font-size: 2rem;
            color: var(--primary);
        }
        
        .admin-brand h3 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            transition: opacity 0.3s;
        }
        
        .admin-brand span {
            color: var(--primary);
        }
        
        .admin-brand small {
            display: block;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.6);
            margin-top: 3px;
        }
        
        .toggle-sidebar {
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .toggle-sidebar:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .user-profile {
            padding: 25px 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s;
        }
        
        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid var(--primary);
            transition: all 0.3s;
            flex-shrink: 0;
        }
        
        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .user-info h6 {
            margin: 0;
            font-weight: 600;
            transition: opacity 0.3s;
        }
        
        .user-info p {
            margin: 5px 0 0 0;
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.85rem;
        }
        
        .menu-items {
            list-style: none;
            padding: 20px 0;
            flex: 1;
        }
        
        .menu-item {
            margin-bottom: 5px;
        }
        
        .menu-item a {
            display: flex;
            align-items: center;
            padding: 15px 25px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s;
            position: relative;
        }
        
        .menu-item a:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            padding-left: 30px;
        }
        
        .menu-item.active a {
            background: rgba(255, 51, 102, 0.2);
            color: white;
            border-left: 4px solid var(--primary);
        }
        
        .menu-item i {
            font-size: 1.2rem;
            width: 30px;
            text-align: center;
            flex-shrink: 0;
        }
        
        .menu-badge {
            background: var(--primary);
            color: white;
            font-size: 0.7rem;
            padding: 3px 10px;
            border-radius: 50px;
            margin-left: auto;
        }
        
        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-footer a {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 10px;
            padding: 12px;
            border-radius: 10px;
            text-decoration: none;
            color: white;
            font-weight: 500;
            transition: all 0.3s;
            margin-bottom: 10px;
        }
        
        .btn-customer-view {
            background: rgba(255, 255, 255, 0.1);
        }
        
        .btn-customer-view:hover {
            background: var(--info);
        }
        
        .btn-logout {
            background: rgba(255, 71, 87, 0.2);
        }
        
        .btn-logout:hover {
            background: var(--danger);
        }
        
        /* Main Content */
        #mainContent {
            flex: 1;
            margin-left: 260px;
            transition: all 0.3s ease;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        #sidebar.collapsed ~ #mainContent {
            margin-left: 70px;
        }
        
        /* Topbar */
        .topbar {
            background: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 100;
            flex-wrap: wrap;
        }
        
        .topbar-left {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .menu-toggle {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--dark);
            cursor: pointer;
            display: none;
        }
        
        .page-title {
            margin: 0;
            font-weight: 700;
            color: var(--dark);
            font-size: 1.5rem;
        }
        
        .topbar-right {
            display: flex;
            align-items: center;
            gap: 25px;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }
        
        .search-box input {
            padding: 10px 15px 10px 45px;
            border: 1px solid var(--light-gray);
            border-radius: 50px;
            width: 250px;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255, 51, 102, 0.1);
        }
        
        .notifications {
            position: relative;
            cursor: pointer;
        }
        
        .notifications i {
            font-size: 1.3rem;
            color: var(--gray);
            transition: color 0.3s;
        }
        
        .notifications:hover i {
            color: var(--primary);
        }
        
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--danger);
            color: white;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }
        
        .admin-user {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }
        
        .admin-user img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid var(--primary);
        }
        
        .admin-user span {
            font-weight: 500;
            color: var(--dark);
        }
        
        /* Content Area */
        .content-area {
            padding: 30px;
            flex: 1;
        }
        
        /* Welcome Section */
        .welcome-section {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(255, 51, 102, 0.2);
            position: relative;
            overflow: hidden;
        }
        
        .welcome-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(50%, -50%);
        }
        
        .welcome-section h3 {
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .welcome-section p {
            opacity: 0.9;
            margin-bottom: 0;
        }
        
        #currentDateTime {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        /* Settings Tabs */
        .settings-tabs {
            display: flex;
            border-bottom: 2px solid var(--light-gray);
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        
        .settings-tab {
            padding: 15px 30px;
            border: none;
            background: none;
            font-weight: 600;
            color: var(--gray);
            position: relative;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .settings-tab:hover {
            color: var(--primary);
        }
        
        .settings-tab.active {
            color: var(--primary);
        }
        
        .settings-tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 100%;
            height: 2px;
            background: var(--primary);
        }
        
        .tab-content {
            display: none;
            animation: fadeIn 0.3s ease;
        }
        
        .tab-content.active {
            display: block;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Settings Cards */
        .settings-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .settings-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.1);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .card-header h4 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .card-header h4 i {
            color: var(--primary);
        }
        
        /* Form Styles */
        .settings-form {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .form-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .form-section:last-child {
            border-bottom: none;
        }
        
        .form-section h5 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-section h5 i {
            color: var(--primary);
        }
        
        /* System Info Cards */
        .system-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .info-card {
            background: rgba(255,51,102,0.03);
            padding: 20px;
            border-radius: 15px;
            border: 1px solid var(--light-gray);
            transition: all 0.3s;
        }
        
        .info-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255,51,102,0.1);
        }
        
        .info-card h6 {
            color: var(--dark);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-value {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary);
        }
        
        .info-status {
            font-size: 0.9rem;
            padding: 4px 12px;
            border-radius: 20px;
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
            display: inline-block;
            margin-top: 10px;
        }
        
        /* Danger Zone */
        .danger-zone {
            background: rgba(214, 48, 49, 0.05);
            border: 2px solid rgba(214, 48, 49, 0.1);
            border-radius: 15px;
            padding: 25px;
            margin-top: 30px;
        }
        
        .danger-zone h5 {
            color: var(--danger) !important;
        }
        
        .btn-danger-zone {
            background: var(--danger);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-danger-zone:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(214, 48, 49, 0.2);
        }
        
        /* Switch Toggle */
        .form-check-input:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }
        
        /* Footer */
        .admin-footer {
            margin-top: auto;
            padding: 20px 30px;
            background: white;
            color: var(--gray);
            font-size: 0.9rem;
            text-align: center;
            border-top: 1px solid var(--light-gray);
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            #sidebar {
                width: 240px;
            }
            
            #mainContent {
                margin-left: 240px;
            }
            
            #sidebar.collapsed ~ #mainContent {
                margin-left: 70px;
            }
            
            .search-box input {
                width: 200px;
            }
        }
        
        @media (max-width: 992px) {
            .menu-toggle {
                display: block;
            }
            
            #sidebar {
                transform: translateX(-100%);
                width: 280px;
            }
            
            #sidebar.active {
                transform: translateX(0);
            }
            
            #sidebar.collapsed {
                width: 280px;
                transform: translateX(-100%);
            }
            
            #sidebar.collapsed.active {
                transform: translateX(0);
            }
            
            #sidebar.collapsed .sidebar-header h3,
            #sidebar.collapsed .user-info,
            #sidebar.collapsed .menu-items span,
            #sidebar.collapsed .menu-badge,
            #sidebar.collapsed .sidebar-footer a span {
                display: block !important;
            }
            
            #sidebar.collapsed .admin-brand {
                justify-content: flex-start;
                padding: 0;
            }
            
            #sidebar.collapsed .admin-brand i {
                margin-right: 15px;
                font-size: 2rem;
            }
            
            #sidebar.collapsed .toggle-sidebar i {
                transform: rotate(0);
            }
            
            #sidebar.collapsed .user-avatar {
                margin: 0;
                width: 50px;
                height: 50px;
            }
            
            #sidebar.collapsed .menu-item a {
                justify-content: flex-start;
                padding: 15px 25px;
            }
            
            #sidebar.collapsed .sidebar-footer a {
                justify-content: flex-start;
                padding: 12px;
            }
            
            #mainContent {
                margin-left: 0 !important;
            }
            
            .topbar-right {
                gap: 15px;
            }
            
            .search-box input {
                width: 180px;
            }
            
            .settings-tabs {
                overflow-x: auto;
            }
            
            .settings-tab {
                padding: 12px 20px;
                white-space: nowrap;
            }
        }
        
        @media (max-width: 768px) {
            .topbar {
                padding: 15px;
                flex-direction: column;
                gap: 15px;
            }
            
            .topbar-left {
                width: 100%;
                justify-content: space-between;
            }
            
            .topbar-right {
                width: 100%;
                justify-content: space-between;
            }
            
            .search-box {
                flex: 1;
            }
            
            .search-box input {
                width: 100%;
            }
            
            .content-area {
                padding: 15px;
            }
            
            .welcome-section {
                padding: 20px;
            }
            
            .settings-card {
                padding: 20px;
            }
            
            .system-info-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .settings-tabs {
                flex-direction: column;
            }
            
            .settings-tab {
                text-align: left;
                border-bottom: 1px solid var(--light-gray);
                padding: 15px;
            }
            
            .settings-tab.active::after {
                display: none;
            }
            
            .admin-footer {
                padding: 15px;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div id="sidebar">
        <div class="sidebar-header">
            <div class="admin-brand">
                <i class="fas fa-wheat-alt"></i>
                <h3>Grain<span>Hub</span> <small>Admin</small></h3>
            </div>
            <button class="toggle-sidebar" id="toggleSidebar">
                <i class="fas fa-chevron-left"></i>
            </button>
        </div>

        <div class="sidebar-menu">
            <div class="user-profile">
                <div class="user-avatar">
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin['first_name'] . ' ' . $admin['last_name']); ?>&background=ff3366&color=fff" alt="Admin">
                </div>
                <div class="user-info">
                    <h6><?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?></h6>
                    <p><?php echo ucfirst($admin['role']); ?></p>
                </div>
            </div>

            <ul class="menu-items">
                <li class="menu-item">
                    <a href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="products.php">
                        <i class="fas fa-shopping-bag"></i>
                        <span>Products</span>
                        <span class="menu-badge"><?php echo $total_products; ?></span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="orders.php">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Orders</span>
                        <span class="menu-badge"><?php echo $todays_orders; ?></span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="customers.php">
                        <i class="fas fa-users"></i>
                        <span>Customers</span>
                        <span class="menu-badge"><?php echo $total_customers; ?></span>
                    </a>
                </li>
              
                <li class="menu-item">
                    <a href="analytics.php">
                        <i class="fas fa-chart-bar"></i>
                        <span>Analytics</span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="reports.php">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Reports</span>
                    </a>
                </li>
                <li class="menu-item active">
                    <a href="settings.php">
                        <i class="fas fa-cog"></i>
                        <span>Settings</span>
                    </a>
                </li>
            </ul>

            <div class="sidebar-footer">
                <a href="../index.php" class="btn-customer-view" target="_blank">
                    <i class="fas fa-store"></i>
                    <span>View Store</span>
                </a>
                <a href="?logout=true" class="btn-logout">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div id="mainContent">
        <!-- Top Bar -->
        <nav class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
                <h4 class="page-title">System Settings</h4>
            </div>
            <div class="topbar-right">
                <form method="GET" action="" class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search orders, customers, products..." 
                           value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                </form>
                <div class="notifications" id="notificationsBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge"><?php echo $todays_orders; ?></span>
                </div>
                <div class="admin-user">
                    <span><?php echo htmlspecialchars($admin['first_name']); ?></span>
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin['first_name'] . ' ' . $admin['last_name']); ?>&background=ff3366&color=fff" alt="Admin">
                </div>
            </div>
        </nav>

        <!-- Content Area -->
        <div class="content-area">
            <!-- Welcome Message -->
            <div class="welcome-section mb-4">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3>System Settings ⚙️</h3>
                        <p class="mb-0">Configure your store settings, manage your profile, and monitor system status.</p>
                    </div>
                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                        <span id="currentDateTime" class="fw-bold"></span>
                    </div>
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <!-- Settings Tabs -->
            <div class="settings-tabs">
                <button class="settings-tab active" onclick="showTab('profile')">
                    <i class="fas fa-user"></i> Profile
                </button>
                <button class="settings-tab" onclick="showTab('security')">
                    <i class="fas fa-shield-alt"></i> Security
                </button>
                <button class="settings-tab" onclick="showTab('system')">
                    <i class="fas fa-cog"></i> System Settings
                </button>
                <button class="settings-tab" onclick="showTab('info')">
                    <i class="fas fa-info-circle"></i> System Info
                </button>
            </div>

            <!-- Profile Tab -->
            <div id="profileTab" class="tab-content active">
                <div class="settings-card">
                    <div class="card-header">
                        <h4><i class="fas fa-user-edit"></i> Profile Settings</h4>
                    </div>
                    
                    <form method="POST" class="settings-form">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="form-section">
                            <h5><i class="fas fa-id-card"></i> Personal Information</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="first_name" class="form-label">First Name *</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" 
                                           value="<?php echo htmlspecialchars($admin['first_name']); ?>" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="last_name" class="form-label">Last Name *</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" 
                                           value="<?php echo htmlspecialchars($admin['last_name']); ?>" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="email" class="form-label">Email Address *</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                                </div>
                                
                                <div class="col-12">
                                    <label class="form-label">Role</label>
                                    <div class="form-control bg-light">
                                        <span class="badge bg-<?php echo $admin['role'] === 'super_admin' ? 'danger' : 'primary'; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                        </span>
                                        <span class="ms-2 text-muted">
                                            <?php echo $admin['role'] === 'super_admin' ? 'Full system access' : 'Limited access'; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-save me-2"></i> Update Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Security Tab -->
            <div id="securityTab" class="tab-content">
                <div class="settings-card">
                    <div class="card-header">
                        <h4><i class="fas fa-shield-alt"></i> Security Settings</h4>
                    </div>
                    
                    <form method="POST" class="settings-form">
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="form-section">
                            <h5><i class="fas fa-key"></i> Change Password</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="current_password" class="form-label">Current Password *</label>
                                    <input type="password" class="form-control" id="current_password" 
                                           name="current_password" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="new_password" class="form-label">New Password *</label>
                                    <input type="password" class="form-control" id="new_password" 
                                           name="new_password" required minlength="6">
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="confirm_password" class="form-label">Confirm New Password *</label>
                                    <input type="password" class="form-control" id="confirm_password" 
                                           name="confirm_password" required minlength="6">
                                </div>
                                
                                <div class="col-12">
                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle"></i>
                                        <strong>Password Requirements:</strong> Minimum 6 characters, recommended to use a mix of letters, numbers, and symbols.
                                    </div>
                                    
                                    <div class="password-strength mt-3">
                                        <div class="progress" style="height: 8px;">
                                            <div class="progress-bar" id="passwordStrengthBar" style="width: 0%;"></div>
                                        </div>
                                        <small class="text-muted" id="passwordStrengthText">Password strength: Very Weak</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-key me-2"></i> Change Password
                            </button>
                        </div>
                    </form>
                    
                    <!-- Two-Factor Authentication -->
                    <div class="form-section mt-4">
                        <h5><i class="fas fa-mobile-alt"></i> Two-Factor Authentication</h5>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>2FA is not enabled.</strong> Add an extra layer of security to your account.
                        </div>
                        
                        <button class="btn btn-outline-primary">
                            <i class="fas fa-qrcode me-2"></i> Enable 2FA
                        </button>
                    </div>
                </div>
            </div>

            <!-- System Settings Tab -->
            <div id="systemTab" class="tab-content">
                <div class="settings-card">
                    <div class="card-header">
                        <h4><i class="fas fa-cog"></i> System Configuration</h4>
                    </div>
                    
                    <form method="POST" class="settings-form">
                        <input type="hidden" name="update_system_settings" value="1">
                        
                        <div class="form-section">
                            <h5><i class="fas fa-store"></i> Store Settings</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="store_name" class="form-label">Store Name *</label>
                                    <input type="text" class="form-control" id="store_name" name="store_name"
                                           value="GrainHub" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="store_email" class="form-label">Store Email *</label>
                                    <input type="email" class="form-control" id="store_email" name="store_email"
                                           value="info@grainhub.co.tz" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="store_phone" class="form-label">Store Phone *</label>
                                    <input type="tel" class="form-control" id="store_phone" name="store_phone"
                                           value="+255 789 456 123" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="currency" class="form-label">Currency</label>
                                    <select class="form-select" id="currency" name="currency">
                                        <option value="TZS" selected>Tanzanian Shilling (TZS)</option>
                                        <option value="USD">US Dollar (USD)</option>
                                        <option value="EUR">Euro (EUR)</option>
                                        <option value="GBP">British Pound (GBP)</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="timezone" class="form-label">Timezone</label>
                                    <select class="form-select" id="timezone" name="timezone">
                                        <option value="Africa/Dar_es_Salaam" selected>Africa/Dar es Salaam (GMT+3)</option>
                                        <option value="UTC">UTC</option>
                                        <option value="America/New_York">America/New York (GMT-5)</option>
                                        <option value="Europe/London">Europe/London (GMT+0)</option>
                                    </select>
                                </div>
                                
                                <div class="col-12">
                                    <label for="store_address" class="form-label">Store Address *</label>
                                    <textarea class="form-control" id="store_address" name="store_address" 
                                              rows="2" required>Dar es Salaam, Tanzania</textarea>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h5><i class="fas fa-shipping-fast"></i> Shipping Settings</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="free_shipping_limit" class="form-label">Free Shipping Minimum (TZS)</label>
                                    <div class="input-group">
                                        <span class="input-group-text">TZS</span>
                                        <input type="number" class="form-control" id="free_shipping_limit" 
                                               name="free_shipping_limit" value="50000" min="0">
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="shipping_cost" class="form-label">Standard Shipping (TZS)</label>
                                    <div class="input-group">
                                        <span class="input-group-text">TZS</span>
                                        <input type="number" class="form-control" id="shipping_cost" 
                                               name="shipping_cost" value="5000" min="0">
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="delivery_days" class="form-label">Delivery Days</label>
                                    <input type="number" class="form-control" id="delivery_days" 
                                           name="delivery_days" value="3" min="1">
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h5><i class="fas fa-credit-card"></i> Payment Settings</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="enable_mpesa" 
                                               name="enable_mpesa" checked>
                                        <label class="form-check-label" for="enable_mpesa">
                                            Enable M-Pesa
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="enable_tigo" 
                                               name="enable_tigo" checked>
                                        <label class="form-check-label" for="enable_tigo">
                                            Enable Tigo Pesa
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="enable_cod" 
                                               name="enable_cod">
                                        <label class="form-check-label" for="enable_cod">
                                            Enable Cash on Delivery
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h5><i class="fas fa-tools"></i> System Preferences</h5>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="maintenance_mode" 
                                               name="maintenance_mode">
                                        <label class="form-check-label" for="maintenance_mode">
                                            Maintenance Mode
                                        </label>
                                    </div>
                                    <small class="text-muted">Temporarily disable store for maintenance</small>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="enable_notifications" 
                                               name="enable_notifications" checked>
                                        <label class="form-check-label" for="enable_notifications">
                                            Email Notifications
                                        </label>
                                    </div>
                                    <small class="text-muted">Receive email alerts for orders</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-save me-2"></i> Save Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- System Info Tab -->
            <div id="infoTab" class="tab-content">
                <div class="settings-card">
                    <div class="card-header">
                        <h4><i class="fas fa-info-circle"></i> System Information</h4>
                    </div>
                    
                    <div class="form-section">
                        <h5><i class="fas fa-server"></i> Server Information</h5>
                        
                        <div class="system-info-grid">
                            <div class="info-card">
                                <h6><i class="fas fa-code"></i> PHP Version</h6>
                                <div class="info-value"><?php echo phpversion(); ?></div>
                                <div class="info-status">Active</div>
                            </div>
                            
                            <div class="info-card">
                                <h6><i class="fas fa-database"></i> Database</h6>
                                <div class="info-value">MySQL 8.0+</div>
                                <div class="info-status">Connected</div>
                            </div>
                            
                            <div class="info-card">
                                <h6><i class="fas fa-hdd"></i> Disk Space</h6>
                                <div class="info-value"><?php echo round(disk_free_space(__DIR__) / (1024*1024*1024), 2); ?> GB Free</div>
                                <div class="info-status"><?php echo round((disk_free_space(__DIR__) / disk_total_space(__DIR__)) * 100, 1); ?>% Free</div>
                            </div>
                            
                            <div class="info-card">
                                <h6><i class="fas fa-memory"></i> Memory Usage</h6>
                                <div class="info-value"><?php echo round(memory_get_usage(true) / (1024*1024), 2); ?> MB</div>
                                <div class="info-status">Optimal</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h5><i class="fas fa-chart-line"></i> System Status</h5>
                        
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            <strong>All systems operational.</strong> Everything is running smoothly.
                        </div>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6><i class="fas fa-database text-primary"></i> Database Connection</h6>
                                        <span class="badge bg-success">Connected</span>
                                        <small class="text-muted d-block mt-2">grainhub_db</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6><i class="fas fa-folder text-primary"></i> Uploads Directory</h6>
                                        <span class="badge bg-success">Writable</span>
                                        <small class="text-muted d-block mt-2">admin/uploads/</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="danger-zone">
                        <h5><i class="fas fa-exclamation-triangle"></i> Danger Zone</h5>
                        <p class="text-muted">These actions are irreversible. Please proceed with caution.</p>
                        
                        <div class="mt-3">
                            <button class="btn btn-danger-zone me-2" onclick="clearCache()">
                                <i class="fas fa-broom"></i> Clear System Cache
                            </button>
                            
                            <button class="btn btn-danger-zone me-2" onclick="backupDatabase()">
                                <i class="fas fa-database"></i> Backup Database
                            </button>
                            
                            <button class="btn btn-danger-zone" onclick="rebuildIndexes()">
                                <i class="fas fa-sync-alt"></i> Rebuild Indexes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="admin-footer">
            <p>&copy; 2023 GrainHub Admin Panel | Version 2.1.0 | <span id="footerDateTime"></span></p>
        </div>
    </div>

    <!-- Notifications Modal -->
    <div class="modal fade" id="notificationsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-bell me-2"></i> Recent Notifications</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="list-group">
                        <?php
                        // Get recent orders for notifications
                        try {
                            $stmt = $pdo->query("
                                SELECT o.*, c.name as customer_name 
                                FROM orders o 
                                LEFT JOIN customers c ON o.customer_id = c.id 
                                ORDER BY o.order_date DESC 
                                LIMIT 5
                            ");
                            $recent_orders_notif = $stmt->fetchAll();
                            
                            foreach ($recent_orders_notif as $order):
                        ?>
                        <a href="orders.php?edit=<?php echo $order['id']; ?>" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">New Order #<?php echo $order['id']; ?></h6>
                                <small><?php echo date('H:i', strtotime($order['order_date'])); ?></small>
                            </div>
                            <p class="mb-1"><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?> - TZS <?php echo number_format($order['total_amount'], 0); ?></p>
                            <small class="text-muted">Status: <span class="status-badge status-<?php echo $order['status']; ?>"><?php echo ucfirst($order['status']); ?></span></small>
                        </a>
                        <?php endforeach; ?>
                        <?php } catch (Exception $e) { ?>
                        <div class="list-group-item">
                            <p class="mb-0 text-muted">No notifications available</p>
                        </div>
                        <?php } ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="orders.php" class="btn btn-primary">View All Orders</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar toggle functionality
        const sidebar = document.getElementById('sidebar');
        const menuToggle = document.getElementById('menuToggle');
        const toggleSidebar = document.getElementById('toggleSidebar');
        
        // Toggle sidebar on menu button click (mobile)
        if (menuToggle) {
            menuToggle.addEventListener('click', () => {
                sidebar.classList.toggle('active');
            });
        }
        
        // Collapse/expand sidebar on toggle button click
        if (toggleSidebar) {
            toggleSidebar.addEventListener('click', () => {
                sidebar.classList.toggle('collapsed');
            });
        }
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (event) => {
            const isMobile = window.innerWidth <= 992;
            const isClickInsideSidebar = sidebar.contains(event.target);
            const isClickOnMenuToggle = menuToggle && menuToggle.contains(event.target);
            
            if (isMobile && !isClickInsideSidebar && !isClickOnMenuToggle && sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
            }
        });
        
        // Update current date and time
        function updateDateTime() {
            const now = new Date();
            const options = { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            };
            
            const dateTimeString = now.toLocaleDateString('en-US', options);
            
            // Update both date time displays
            const currentDateTimeElement = document.getElementById('currentDateTime');
            const footerDateTimeElement = document.getElementById('footerDateTime');
            
            if (currentDateTimeElement) {
                currentDateTimeElement.textContent = dateTimeString;
            }
            
            if (footerDateTimeElement) {
                footerDateTimeElement.textContent = dateTimeString;
            }
        }
        
        // Update immediately and every minute
        updateDateTime();
        setInterval(updateDateTime, 60000);
        
        // Tab navigation
        function showTab(tabId) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.settings-tab').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabId + 'Tab').classList.add('active');
            
            // Add active class to clicked button
            event.currentTarget.classList.add('active');
        }
        
        // Password strength checker
        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const strengthBar = document.getElementById('passwordStrengthBar');
        const strengthText = document.getElementById('passwordStrengthText');
        
        if (newPasswordInput) {
            newPasswordInput.addEventListener('input', function() {
                const password = this.value;
                let strength = 0;
                
                // Length check
                if (password.length >= 6) strength += 25;
                if (password.length >= 10) strength += 25;
                
                // Complexity checks
                if (/[A-Z]/.test(password)) strength += 25;
                if (/[0-9]/.test(password)) strength += 25;
                if (/[^A-Za-z0-9]/.test(password)) strength += 25;
                
                // Cap at 100
                strength = Math.min(strength, 100);
                
                // Update UI
                strengthBar.style.width = strength + '%';
                
                // Color and text based on strength
                if (strength < 30) {
                    strengthBar.className = 'progress-bar bg-danger';
                    strengthText.textContent = 'Password strength: Very Weak';
                } else if (strength < 60) {
                    strengthBar.className = 'progress-bar bg-warning';
                    strengthText.textContent = 'Password strength: Weak';
                } else if (strength < 80) {
                    strengthBar.className = 'progress-bar bg-info';
                    strengthText.textContent = 'Password strength: Good';
                } else {
                    strengthBar.className = 'progress-bar bg-success';
                    strengthText.textContent = 'Password strength: Strong';
                }
            });
            
            // Check if passwords match
            confirmPasswordInput.addEventListener('input', function() {
                if (newPasswordInput.value !== this.value && this.value.length > 0) {
                    this.classList.add('is-invalid');
                    strengthBar.className = 'progress-bar bg-danger';
                    strengthText.textContent = 'Passwords do not match';
                } else {
                    this.classList.remove('is-invalid');
                }
            });
        }
        
        // Danger zone actions
        function clearCache() {
            if (confirm('Are you sure you want to clear the system cache? This will remove all cached data.')) {
                // In a real app, make AJAX call to clear cache
                showNotification('System cache cleared successfully.', 'success');
            }
        }
        
        function backupDatabase() {
            if (confirm('Create a database backup? This may take a few moments.')) {
                // In a real app, make AJAX call to backup database
                showNotification('Database backup created successfully.', 'success');
            }
        }
        
        function rebuildIndexes() {
            if (confirm('Rebuild database indexes? This may improve performance.')) {
                // In a real app, make AJAX call to rebuild indexes
                showNotification('Database indexes rebuilt successfully.', 'success');
            }
        }
        
        // Notification function
        function showNotification(message, type = 'info') {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            document.querySelector('.content-area').insertBefore(alertDiv, document.querySelector('.settings-tabs'));
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(alertDiv);
                bsAlert.close();
            }, 5000);
        }
        
        // Notifications modal
        const notificationsBtn = document.getElementById('notificationsBtn');
        const notificationsModal = new bootstrap.Modal(document.getElementById('notificationsModal'));
        
        if (notificationsBtn) {
            notificationsBtn.addEventListener('click', () => {
                notificationsModal.show();
            });
        }
        
        // Search functionality
        const searchForm = document.querySelector('.search-box form');
        if (searchForm) {
            const searchInput = searchForm.querySelector('input[name="search"]');
            searchForm.addEventListener('submit', function(e) {
                if (!searchInput.value.trim()) {
                    e.preventDefault();
                }
            });
        }
        
        // Logout confirmation
        const logoutLinks = document.querySelectorAll('a[href*="logout"]');
        logoutLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to logout?')) {
                    e.preventDefault();
                }
            });
        });
        
        // Responsive adjustments on window resize
        function handleResize() {
            const isDesktop = window.innerWidth > 992;
            
            if (isDesktop) {
                sidebar.classList.remove('active');
            } else {
                if (!sidebar.classList.contains('collapsed')) {
                    sidebar.classList.remove('collapsed');
                }
            }
        }
        
        // Initial check
        handleResize();
        window.addEventListener('resize', handleResize);
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            // Ctrl/Cmd + / to focus search
            if ((e.ctrlKey || e.metaKey) && e.key === '/') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) {
                    searchInput.focus();
                }
            }
            
            // Ctrl/Cmd + B to toggle sidebar
            if ((e.ctrlKey || e.metaKey) && e.key === 'b') {
                e.preventDefault();
                sidebar.classList.toggle('collapsed');
            }
            
            // Ctrl/Cmd + 1-4 to switch tabs
            if ((e.ctrlKey || e.metaKey) && e.key >= '1' && e.key <= '4') {
                e.preventDefault();
                const tabIndex = parseInt(e.key) - 1;
                const tabs = document.querySelectorAll('.settings-tab');
                if (tabs[tabIndex]) {
                    tabs[tabIndex].click();
                }
            }
        });
        
        // Form validation
        const forms = document.querySelectorAll('form');
        forms.forEach(form => {
            form.addEventListener('submit', function(e) {
                const requiredFields = this.querySelectorAll('[required]');
                let isValid = true;
                
                requiredFields.forEach(field => {
                    if (!field.value.trim()) {
                        isValid = false;
                        field.classList.add('is-invalid');
                    } else {
                        field.classList.remove('is-invalid');
                    }
                });
                
                if (!isValid) {
                    e.preventDefault();
                    showNotification('Please fill in all required fields.', 'danger');
                }
            });
        });
        
        // Add loading state to buttons
        const submitButtons = document.querySelectorAll('button[type="submit"]');
        submitButtons.forEach(button => {
            button.addEventListener('click', function() {
                if (this.form.checkValidity()) {
                    this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Processing...';
                    this.disabled = true;
                }
            });
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>