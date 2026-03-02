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

// Get statistics from database
$today = date('Y-m-d');
$week_start = date('Y-m-d', strtotime('monday this week'));
$month_start = date('Y-m-01');

// Calculate statistics with error handling
try {
    // Today's orders
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE DATE(order_date) = ?");
    $stmt->execute([$today]);
    $todays_orders = $stmt->fetch()['count'];
    
    // Yesterday's orders for comparison
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE DATE(order_date) = ?");
    $stmt->execute([$yesterday]);
    $yesterdays_orders = $stmt->fetch()['count'];
    $order_change = $yesterdays_orders > 0 ? (($todays_orders - $yesterdays_orders) / $yesterdays_orders * 100) : 100;
    
    // Total customers
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM customers");
    $total_customers = $stmt->fetch()['count'];
    
    // Last month customers
    $last_month = date('Y-m-01', strtotime('-1 month'));
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM customers WHERE created_at >= ? AND created_at < ?");
    $stmt->execute([$last_month, $month_start]);
    $last_month_customers = $stmt->fetch()['count'];
    $customer_change = $last_month_customers > 0 ? (($total_customers - $last_month_customers) / $last_month_customers * 100) : 100;
    
    // Total products
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM products");
    $total_products = $stmt->fetch()['count'];
    
    // Out of stock products
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM products WHERE stock <= 0");
    $out_of_stock = $stmt->fetch()['count'];
    
    // Today's revenue
    $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE(order_date) = ? AND status = 'delivered'");
    $stmt->execute([$today]);
    $todays_revenue = $stmt->fetch()['amount'] ?? 0;
    
    // Yesterday's revenue
    $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE(order_date) = ? AND status = 'delivered'");
    $stmt->execute([$yesterday]);
    $yesterdays_revenue = $stmt->fetch()['amount'] ?? 0;
    $revenue_change = $yesterdays_revenue > 0 ? (($todays_revenue - $yesterdays_revenue) / $yesterdays_revenue * 100) : 100;
    
    // Weekly revenue data for chart
    $weekly_data = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $day_name = date('D', strtotime($day));
        $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE(order_date) = ? AND status = 'delivered'");
        $stmt->execute([$day]);
        $amount = $stmt->fetch()['amount'] ?? 0;
        $weekly_data[] = [
            'day' => $day_name,
            'amount' => $amount
        ];
    }
    
    // Monthly revenue data
    $monthly_data = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $stmt = $pdo->prepare("SELECT SUM(total_amount) as amount FROM orders WHERE DATE_FORMAT(order_date, '%Y-%m') = ? AND status = 'delivered'");
        $stmt->execute([$month]);
        $amount = $stmt->fetch()['amount'] ?? 0;
        $monthly_data[] = [
            'month' => date('M', strtotime($month)),
            'amount' => $amount
        ];
    }
    
    // Get recent orders
    $stmt = $pdo->query("
        SELECT o.*, c.name as customer_name, c.email as customer_email 
        FROM orders o 
        LEFT JOIN customers c ON o.customer_id = c.id 
        ORDER BY o.order_date DESC 
        LIMIT 8
    ");
    $recent_orders = $stmt->fetchAll();
    
    // Get top selling products
    $stmt = $pdo->query("
        SELECT p.id, p.name, p.image, p.price, SUM(oi.quantity) as total_sold,
               (SUM(oi.quantity) * p.price) as total_revenue
        FROM order_items oi 
        JOIN products p ON oi.product_id = p.id 
        JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'delivered'
        GROUP BY p.id 
        ORDER BY total_sold DESC 
        LIMIT 5
    ");
    $top_products = $stmt->fetchAll();
    
    // Get order status distribution
    $stmt = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM orders 
        GROUP BY status
    ");
    $status_distribution = $stmt->fetchAll();
    
    // Get recent activities
    $activities = [];
    
    // Recent orders as activities
    foreach ($recent_orders as $order) {
        $activities[] = [
            'type' => 'order',
            'icon' => 'fas fa-shopping-cart',
            'color' => 'var(--secondary)',
            'title' => 'New Order Received',
            'description' => "Order #{$order['id']} from " . ($order['customer_name'] ?: 'Guest'),
            'time' => $order['order_date'],
            'amount' => $order['total_amount']
        ];
    }
    
    // Recent registrations (last 5)
    $stmt = $pdo->query("
        SELECT name, email, created_at 
        FROM customers 
        ORDER BY created_at DESC 
        LIMIT 3
    ");
    $recent_customers = $stmt->fetchAll();
    
    foreach ($recent_customers as $customer) {
        $activities[] = [
            'type' => 'customer',
            'icon' => 'fas fa-user-plus',
            'color' => 'var(--success)',
            'title' => 'New Customer Registered',
            'description' => "{$customer['name']} ({$customer['email']})",
            'time' => $customer['created_at'],
            'amount' => null
        ];
    }
    
    // Sort activities by time
    usort($activities, function($a, $b) {
        return strtotime($b['time']) - strtotime($a['time']);
    });
    
    // Take only latest 6 activities
    $activities = array_slice($activities, 0, 6);
    
} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $todays_orders = $total_customers = $total_products = $todays_revenue = 0;
    $order_change = $customer_change = $revenue_change = 0;
    $weekly_data = $monthly_data = $recent_orders = $top_products = $status_distribution = $activities = [];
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | GrainHub</title>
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
        
        /* Stats Cards */
        .stats-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.05);
            transition: all 0.3s;
            border-left: 4px solid var(--primary);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(255, 51, 102, 0.1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(255,51,102,0.05), rgba(255,71,87,0.05));
            opacity: 0;
            transition: opacity 0.3s;
        }
        
        .stat-card:hover::before {
            opacity: 1;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 1.5rem;
            position: relative;
            z-index: 1;
        }
        
        .stat-info {
            position: relative;
            z-index: 1;
        }
        
        .stat-info h3 {
            font-size: 2rem;
            font-weight: 800;
            margin: 0;
            color: var(--dark);
            line-height: 1;
        }
        
        .stat-info p {
            color: var(--gray);
            margin: 5px 0 0 0;
            font-size: 0.9rem;
        }
        
        .stat-change {
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 600;
            font-size: 0.85rem;
            margin-top: 10px;
        }
        
        .stat-change.up {
            color: var(--success);
        }
        
        .stat-change.down {
            color: var(--danger);
        }
        
        /* Charts and Tables Section */
        .content-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.05);
            transition: all 0.3s;
        }
        
        .content-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.08);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .card-header h5 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .card-header h5 i {
            color: var(--primary);
        }
        
        .card-header select {
            padding: 8px 15px;
            border-radius: 8px;
            border: 1px solid var(--light-gray);
            background: white;
            color: var(--dark);
            font-size: 0.9rem;
        }
        
        .btn-view-all {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }
        
        .btn-view-all:hover {
            color: var(--primary-dark);
            transform: translateX(3px);
        }
        
        /* Chart Container */
        .chart-container {
            position: relative;
            height: 250px;
            width: 100%;
        }
        
        /* Recent Orders Table */
        .table-responsive {
            overflow-x: auto;
        }
        
        .admin-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .admin-table thead {
            background: rgba(255, 51, 102, 0.05);
        }
        
        .admin-table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid var(--light-gray);
            white-space: nowrap;
        }
        
        .admin-table td {
            padding: 15px;
            border-bottom: 1px solid var(--light-gray);
            color: var(--dark);
        }
        
        .admin-table tbody tr:hover {
            background: rgba(255, 51, 102, 0.02);
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending {
            background: rgba(253, 203, 110, 0.2);
            color: #e17055;
        }
        
        .status-processing {
            background: rgba(9, 132, 227, 0.2);
            color: var(--info);
        }
        
        .status-delivered {
            background: rgba(0, 184, 148, 0.2);
            color: var(--success);
        }
        
        .status-cancelled {
            background: rgba(214, 48, 49, 0.2);
            color: var(--danger);
        }
        
        /* Top Products */
        .top-products-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .top-product-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: rgba(255, 51, 102, 0.03);
            border-radius: 12px;
            transition: all 0.3s;
        }
        
        .top-product-item:hover {
            background: rgba(255, 51, 102, 0.08);
            transform: translateX(5px);
        }
        
        .product-rank {
            width: 35px;
            height: 35px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            flex-shrink: 0;
        }
        
        .product-image-small {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
        }
        
        .product-image-small img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-details {
            flex: 1;
        }
        
        .product-details h6 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
        }
        
        .product-details p {
            margin: 5px 0 0 0;
            color: var(--gray);
            font-size: 0.85rem;
        }
        
        .product-sales {
            font-weight: 700;
            color: var(--primary);
            text-align: right;
        }
        
        /* Quick Actions */
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .quick-action-btn {
            background: white;
            border: 2px solid var(--light-gray);
            border-radius: 12px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            color: var(--dark);
            text-align: center;
        }
        
        .quick-action-btn:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            color: var(--primary);
            text-decoration: none;
        }
        
        .quick-action-btn i {
            font-size: 2rem;
            color: var(--primary);
        }
        
        .quick-action-btn span {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        /* Recent Activities */
        .activities-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .activity-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            padding: 15px;
            border-radius: 12px;
            background: rgba(255, 51, 102, 0.03);
            transition: all 0.3s;
        }
        
        .activity-item:hover {
            background: rgba(255, 51, 102, 0.08);
            transform: translateX(5px);
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-content h6 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
        }
        
        .activity-content p {
            margin: 5px 0 0 0;
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .activity-time {
            font-size: 0.8rem;
            color: var(--gray);
            margin-top: 5px;
        }
        
        /* Order Status Distribution */
        .status-distribution {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .status-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 15px;
            background: rgba(255, 51, 102, 0.03);
            border-radius: 10px;
        }
        
        .status-label {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .status-color {
            width: 12px;
            height: 12px;
            border-radius: 50%;
        }
        
        .status-count {
            font-weight: 600;
            color: var(--dark);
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
            
            .stats-section {
                grid-template-columns: repeat(2, 1fr);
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
            
            .content-row {
                grid-template-columns: 1fr;
            }
            
            .stats-section {
                grid-template-columns: 1fr;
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
            
            .admin-table th,
            .admin-table td {
                padding: 10px;
                font-size: 0.9rem;
            }
            
            .quick-actions-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 576px) {
            .quick-actions-grid {
                grid-template-columns: 1fr;
            }
            
            .admin-footer {
                padding: 15px;
                font-size: 0.8rem;
            }
            
            .topbar-left .page-title {
                font-size: 1.2rem;
            }
            
            .stat-card {
                padding: 20px;
            }
            
            .stat-info h3 {
                font-size: 1.5rem;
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
                <li class="menu-item active">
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
                <li class="menu-item">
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
                <a href="logout.php" class="btn-logout">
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
                <h4 class="page-title">Dashboard Overview</h4>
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
                        <h3>Welcome back, <?php echo htmlspecialchars($admin['first_name']); ?>! 👋</h3>
                        <p class="mb-0">Here's what's happening with your store today.</p>
                    </div>
                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                        <span id="currentDateTime" class="fw-bold"></span>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-section">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(255, 71, 87, 0.1);">
                        <i class="fas fa-shopping-cart" style="color: var(--secondary);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $todays_orders; ?></h3>
                        <p>Today's Orders</p>
                        <div class="stat-change <?php echo $order_change >= 0 ? 'up' : 'down'; ?>">
                            <i class="fas fa-arrow-<?php echo $order_change >= 0 ? 'up' : 'down'; ?>"></i>
                            <?php echo abs(round($order_change, 1)); ?>% from yesterday
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(9, 132, 227, 0.1);">
                        <i class="fas fa-money-bill-wave" style="color: var(--info);"></i>
                    </div>
                    <div class="stat-info">
                        <h3>TZS <?php echo number_format($todays_revenue, 0); ?></h3>
                        <p>Today's Revenue</p>
                        <div class="stat-change <?php echo $revenue_change >= 0 ? 'up' : 'down'; ?>">
                            <i class="fas fa-arrow-<?php echo $revenue_change >= 0 ? 'up' : 'down'; ?>"></i>
                            <?php echo abs(round($revenue_change, 1)); ?>% from yesterday
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(0, 184, 148, 0.1);">
                        <i class="fas fa-users" style="color: var(--success);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo number_format($total_customers); ?></h3>
                        <p>Total Customers</p>
                        <div class="stat-change <?php echo $customer_change >= 0 ? 'up' : 'down'; ?>">
                            <i class="fas fa-arrow-<?php echo $customer_change >= 0 ? 'up' : 'down'; ?>"></i>
                            <?php echo abs(round($customer_change, 1)); ?>% from last month
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(253, 203, 110, 0.1);">
                        <i class="fas fa-box-open" style="color: #e17055;"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_products; ?></h3>
                        <p>Total Products</p>
                        <div class="stat-change <?php echo $out_of_stock > 0 ? 'down' : 'up'; ?>">
                            <i class="fas fa-<?php echo $out_of_stock > 0 ? 'exclamation-triangle' : 'check-circle'; ?>"></i>
                            <?php echo $out_of_stock; ?> out of stock
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts & Recent Orders -->
            <div class="content-row">
                <!-- Sales Chart -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-line"></i> Sales Overview</h5>
                        <select id="chartPeriod" class="form-select form-select-sm" style="width: auto;">
                            <option value="week">This Week</option>
                            <option value="month">This Month</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="salesChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-clipboard-list"></i> Recent Orders</h5>
                        <a href="orders.php" class="btn-view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($recent_orders)): ?>
                                        <?php foreach ($recent_orders as $order): ?>
                                        <tr>
                                            <td><strong>#GH<?php echo str_pad($order['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                                            <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                                            <td>TZS <?php echo number_format($order['total_amount'], 0); ?></td>
                                            <td>
                                                <?php
                                                $status_class = 'status-' . $order['status'];
                                                $status_text = ucfirst($order['status']);
                                                ?>
                                                <span class="status-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-shopping-cart fa-2x mb-3"></i>
                                                <p>No recent orders</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Products & Quick Actions -->
            <div class="content-row">
                <!-- Top Products -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-star"></i> Top Selling Products</h5>
                    </div>
                    <div class="card-body">
                        <div class="top-products-list">
                            <?php if (!empty($top_products)): ?>
                                <?php foreach ($top_products as $index => $product): ?>
                                <div class="top-product-item">
                                    <div class="product-rank"><?php echo $index + 1; ?></div>
                                    <div class="product-image-small">
                                        <?php if ($product['image'] && file_exists('../uploads/' . $product['image'])): ?>
                                        <img src="../uploads/<?php echo $product['image']; ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                        <?php else: ?>
                                        <img src="https://images.unsplash.com/photo-1592924357228-91a4daadcfea?ixlib=rb-4.0.3&auto=format&fit=crop&w=100&q=80" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                        <?php endif; ?>
                                    </div>
                                    <div class="product-details">
                                        <h6><?php echo htmlspecialchars($product['name']); ?></h6>
                                        <p>TZS <?php echo number_format($product['price'], 0); ?> / kg</p>
                                    </div>
                                    <div class="product-sales">
                                        <?php echo number_format($product['total_sold'] ?? 0); ?> kg
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-box-open fa-2x mb-3"></i>
                                    <p>No sales data available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-bolt"></i> Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="quick-actions-grid">
                            <a href="products.php?action=add" class="quick-action-btn">
                                <i class="fas fa-plus-circle"></i>
                                <span>Add Product</span>
                            </a>
                            
                            <a href="orders.php" class="quick-action-btn">
                                <i class="fas fa-shopping-cart"></i>
                                <span>Manage Orders</span>
                            </a>
                            
                            <a href="customers.php" class="quick-action-btn">
                                <i class="fas fa-users"></i>
                                <span>View Customers</span>
                            </a>
                            
                            <a href="reports.php" class="quick-action-btn">
                                <i class="fas fa-chart-bar"></i>
                                <span>View Reports</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Order Status & Recent Activities -->
            <div class="content-row">
                <!-- Order Status Distribution -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-pie"></i> Order Status</h5>
                    </div>
                    <div class="card-body">
                        <div class="status-distribution">
                            <?php if (!empty($status_distribution)): ?>
                                <?php foreach ($status_distribution as $status): ?>
                                <?php
                                $status_color = match($status['status']) {
                                    'pending' => '#fdcb6e',
                                    'processing' => '#0984e3',
                                    'delivered' => '#00b894',
                                    'cancelled' => '#d63031',
                                    default => '#636e72'
                                };
                                ?>
                                <div class="status-item">
                                    <div class="status-label">
                                        <div class="status-color" style="background: <?php echo $status_color; ?>;"></div>
                                        <span><?php echo ucfirst($status['status']); ?></span>
                                    </div>
                                    <div class="status-count"><?php echo $status['count']; ?></div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-chart-pie fa-2x mb-3"></i>
                                    <p>No order data available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="content-card">
                    <div class="card-header">
                        <h5><i class="fas fa-history"></i> Recent Activities</h5>
                    </div>
                    <div class="card-body">
                        <div class="activities-list">
                            <?php if (!empty($activities)): ?>
                                <?php foreach ($activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-icon" style="background: <?php echo $activity['color']; ?>20; color: <?php echo $activity['color']; ?>;">
                                        <i class="<?php echo $activity['icon']; ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <h6><?php echo $activity['title']; ?></h6>
                                        <p><?php echo $activity['description']; ?></p>
                                        <div class="activity-time">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('M d, H:i', strtotime($activity['time'])); ?>
                                        </div>
                                    </div>
                                    <?php if ($activity['amount']): ?>
                                    <div class="activity-amount" style="font-weight: 600; color: var(--primary);">
                                        TZS <?php echo number_format($activity['amount'], 0); ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-history fa-2x mb-3"></i>
                                    <p>No recent activities</p>
                                </div>
                            <?php endif; ?>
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
                        <?php foreach ($recent_orders as $order): ?>
                        <a href="orders.php?edit=<?php echo $order['id']; ?>" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">New Order #<?php echo $order['id']; ?></h6>
                                <small><?php echo date('H:i', strtotime($order['order_date'])); ?></small>
                            </div>
                            <p class="mb-1"><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?> - TZS <?php echo number_format($order['total_amount'], 0); ?></p>
                            <small class="text-muted">Status: <span class="status-badge status-<?php echo $order['status']; ?>"><?php echo ucfirst($order['status']); ?></span></small>
                        </a>
                        <?php endforeach; ?>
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
        
        // Sales Chart
        const salesChartCtx = document.getElementById('salesChart').getContext('2d');
        
        // Weekly data
        const weeklyLabels = <?php echo json_encode(array_column($weekly_data, 'day')); ?>;
        const weeklyData = <?php echo json_encode(array_column($weekly_data, 'amount')); ?>;
        
        // Monthly data
        const monthlyLabels = <?php echo json_encode(array_column($monthly_data, 'month')); ?>;
        const monthlyData = <?php echo json_encode(array_column($monthly_data, 'amount')); ?>;
        
        let salesChart = new Chart(salesChartCtx, {
            type: 'line',
            data: {
                labels: weeklyLabels,
                datasets: [{
                    label: 'Revenue (TZS)',
                    data: weeklyData,
                    borderColor: '#ff3366',
                    backgroundColor: 'rgba(255, 51, 102, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'TZS ' + context.raw.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'TZS ' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        
        // Chart period switcher
        const chartPeriod = document.getElementById('chartPeriod');
        if (chartPeriod) {
            chartPeriod.addEventListener('change', function() {
                if (this.value === 'week') {
                    salesChart.data.labels = weeklyLabels;
                    salesChart.data.datasets[0].data = weeklyData;
                } else {
                    salesChart.data.labels = monthlyLabels;
                    salesChart.data.datasets[0].data = monthlyData;
                }
                salesChart.update();
            });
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
        
        handleResize();
        window.addEventListener('resize', handleResize);
        
        // Auto-refresh data every 60 seconds
        setInterval(() => {
            location.reload();
        }, 60000);
        
        // Add animation to stat cards on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);
        
        document.querySelectorAll('.stat-card').forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
            observer.observe(card);
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            // Ctrl/Cmd + / to focus search
            if ((e.ctrlKey || e.metaKey) && e.key === '/') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
            }
            
            // Ctrl/Cmd + B to toggle sidebar
            if ((e.ctrlKey || e.metaKey) && e.key === 'b') {
                e.preventDefault();
                sidebar.classList.toggle('collapsed');
            }
            
            // Esc to close modals
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(modal => {
                    bootstrap.Modal.getInstance(modal).hide();
                });
            }
        });
    </script>
</body>
</html>