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

// Get filter parameters
$search_query = isset($_GET['search']) ? clean_input($_GET['search']) : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : '';
$region_filter = isset($_GET['region']) ? $_GET['region'] : '';
$customer_type = isset($_GET['type']) ? $_GET['type'] : '';

// Build query with filters
$sql = "SELECT c.*, 
               COUNT(o.id) as order_count,
               SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as total_spent,
               MAX(o.order_date) as last_order_date,
               MIN(o.order_date) as first_order_date
        FROM customers c
        LEFT JOIN orders o ON c.id = o.customer_id
        WHERE 1=1";
        
$params = [];
$count_params = [];

if ($search_query) {
    $sql .= " AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.address LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $count_params = array_merge($count_params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($region_filter) {
    $sql .= " AND c.region = ?";
    $params[] = $region_filter;
    $count_params[] = $region_filter;
}

if ($date_filter) {
    $today = date('Y-m-d');
    if ($date_filter === 'today') {
        $sql .= " AND DATE(c.created_at) = ?";
        $params[] = $today;
        $count_params[] = $today;
    } elseif ($date_filter === 'week') {
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $week_start;
        $count_params[] = $week_start;
    } elseif ($date_filter === 'month') {
        $month_start = date('Y-m-01');
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $month_start;
        $count_params[] = $month_start;
    } elseif ($date_filter === 'year') {
        $year_start = date('Y-01-01');
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $year_start;
        $count_params[] = $year_start;
    }
}

// Customer type filter
if ($customer_type === 'active') {
    $sql .= " AND EXISTS (SELECT 1 FROM orders o2 WHERE o2.customer_id = c.id AND o2.order_date >= DATE_SUB(NOW(), INTERVAL 30 DAY))";
} elseif ($customer_type === 'inactive') {
    $sql .= " AND (NOT EXISTS (SELECT 1 FROM orders o2 WHERE o2.customer_id = c.id AND o2.order_date >= DATE_SUB(NOW(), INTERVAL 90 DAY)) OR NOT EXISTS (SELECT 1 FROM orders o2 WHERE o2.customer_id = c.id))";
} elseif ($customer_type === 'vip') {
    $sql .= " HAVING total_spent > 500000";
} elseif ($customer_type === 'new') {
    $sql .= " AND c.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
}

$sql .= " GROUP BY c.id ORDER BY c.created_at DESC";

// Get customers
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

// Get statistics - FIXED QUERY
$stats_sql = "SELECT 
    COUNT(*) as total_customers,
    COUNT(DISTINCT CASE WHEN DATE(created_at) = CURDATE() THEN id END) as today_customers,
    COUNT(DISTINCT CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN id END) as week_customers,
    (SELECT COUNT(DISTINCT customer_id) FROM orders WHERE customer_id IS NOT NULL AND order_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as active_customers,
    (SELECT AVG(order_count) FROM (SELECT customer_id, COUNT(*) as order_count FROM orders WHERE customer_id IS NOT NULL GROUP BY customer_id) as order_counts) as avg_orders_per_customer,
    (SELECT SUM(total_amount) FROM orders WHERE status = 'delivered' AND customer_id IS NOT NULL) as total_revenue
    FROM customers";
    
try {
    $stmt = $pdo->query($stats_sql);
    $stats = $stmt->fetch();
} catch (Exception $e) {
    $stats = [
        'total_customers' => count($customers),
        'today_customers' => 0,
        'week_customers' => 0,
        'active_customers' => 0,
        'avg_orders_per_customer' => 0,
        'total_revenue' => 0
    ];
}

// Get regions
$regions_sql = "SELECT DISTINCT region FROM customers WHERE region IS NOT NULL AND region != '' ORDER BY region";
try {
    $regions = $pdo->query($regions_sql)->fetchAll();
} catch (Exception $e) {
    $regions = [];
}

// Delete customer
if (isset($_GET['delete'])) {
    $customer_id = intval($_GET['delete']);
    
    $pdo->beginTransaction();
    
    try {
        // Get customer orders
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE customer_id = ?");
        $stmt->execute([$customer_id]);
        $orders = $stmt->fetchAll();
        
        // Delete order items
        foreach ($orders as $order) {
            $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
            $stmt->execute([$order['id']]);
        }
        
        // Delete orders
        $stmt = $pdo->prepare("DELETE FROM orders WHERE customer_id = ?");
        $stmt->execute([$customer_id]);
        
        // Delete customer
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->execute([$customer_id]);
        
        $pdo->commit();
        $_SESSION['success'] = "Customer deleted successfully!";
        header("Location: customers.php");
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Failed to delete customer: " . $e->getMessage();
        header("Location: customers.php");
        exit();
    }
}

// Bulk actions
if (isset($_POST['bulk_action']) && isset($_POST['selected_customers'])) {
    $selected_customers = $_POST['selected_customers'];
    $action = $_POST['bulk_action'];
    
    if (!empty($selected_customers)) {
        $placeholders = str_repeat('?,', count($selected_customers) - 1) . '?';
        
        switch ($action) {
            case 'send_email':
                $_SESSION['success'] = "Preparing to send emails to " . count($selected_customers) . " customers.";
                break;
            case 'export':
                $_SESSION['success'] = "Exporting " . count($selected_customers) . " customers.";
                break;
            case 'delete':
                if (confirm('Are you sure you want to delete ' . count($selected_customers) . ' customers? This cannot be undone.')) {
                    $pdo->beginTransaction();
                    try {
                        // Delete orders and order items for each customer
                        foreach ($selected_customers as $customer_id) {
                            $stmt = $pdo->prepare("SELECT id FROM orders WHERE customer_id = ?");
                            $stmt->execute([$customer_id]);
                            $orders = $stmt->fetchAll();
                            
                            foreach ($orders as $order) {
                                $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
                                $stmt->execute([$order['id']]);
                            }
                            
                            $stmt = $pdo->prepare("DELETE FROM orders WHERE customer_id = ?");
                            $stmt->execute([$customer_id]);
                        }
                        
                        // Delete customers
                        $stmt = $pdo->prepare("DELETE FROM customers WHERE id IN ($placeholders)");
                        $stmt->execute($selected_customers);
                        
                        $pdo->commit();
                        $_SESSION['success'] = count($selected_customers) . " customers deleted successfully!";
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $_SESSION['error'] = "Failed to delete customers: " . $e->getMessage();
                    }
                }
                break;
        }
        
        header("Location: customers.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers | GrainHub Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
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
        
        /* Filters Section */
        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        /* Bulk Actions Bar */
        .bulk-actions-bar {
            background: rgba(255, 51, 102, 0.1);
            border: 2px dashed var(--primary);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            display: none;
        }
        
        .bulk-actions-bar.show {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        /* Customers Container */
        .customers-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        /* Customer Card */
        .customer-card {
            border: 1px solid var(--light-gray);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            transition: all 0.3s;
            position: relative;
        }
        
        .customer-card:hover {
            border-color: var(--primary);
            box-shadow: 0 8px 25px rgba(255,51,102,0.1);
            transform: translateY(-2px);
        }
        
        .customer-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            font-weight: 700;
            margin: 0 auto 20px;
            border: 3px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .customer-stats {
            display: flex;
            justify-content: space-around;
            margin: 20px 0;
            padding: 15px 0;
            border-top: 1px solid var(--light-gray);
            border-bottom: 1px solid var(--light-gray);
        }
        
        .customer-stat {
            text-align: center;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark);
        }
        
        .stat-label-small {
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        /* Customer Tags */
        .customer-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 15px;
        }
        
        .customer-tag {
            padding: 5px 12px;
            background: rgba(255,51,102,0.1);
            color: var(--primary);
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        /* Customer Checkbox */
        .customer-checkbox {
            position: absolute;
            top: 15px;
            left: 15px;
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        
        /* Customer Actions */
        .customer-actions {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            gap: 10px;
        }
        
        .btn-customer-action {
            flex: 1;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-view-orders {
            background: rgba(9, 132, 227, 0.1);
            color: var(--info);
        }
        
        .btn-view-orders:hover {
            background: var(--info);
            color: white;
        }
        
        .btn-send-email {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .btn-send-email:hover {
            background: var(--success);
            color: white;
        }
        
        .btn-delete-customer {
            background: rgba(214, 48, 49, 0.1);
            color: var(--danger);
        }
        
        .btn-delete-customer:hover {
            background: var(--danger);
            color: white;
        }
        
        /* Customer Type Badges */
        .customer-type-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .type-vip {
            background: linear-gradient(135deg, var(--warning), #e17055);
            color: white;
        }
        
        .type-active {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .type-inactive {
            background: rgba(253, 203, 110, 0.1);
            color: #e17055;
        }
        
        .type-new {
            background: rgba(9, 132, 227, 0.1);
            color: var(--info);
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
            
            .stats-section {
                grid-template-columns: 1fr;
            }
            
            .customer-stats {
                flex-direction: column;
                gap: 15px;
            }
            
            .customer-actions {
                flex-direction: column;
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
            
            .bulk-actions-bar {
                flex-direction: column;
                gap: 10px;
            }
        }
        
        @media (max-width: 576px) {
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
                    </a>
                </li>
                <li class="menu-item">
                    <a href="orders.php">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Orders</span>
                    </a>
                </li>
                <li class="menu-item active">
                    <a href="customers.php">
                        <i class="fas fa-users"></i>
                        <span>Customers</span>
                        <span class="menu-badge"><?php echo $stats['total_customers'] ?? 0; ?></span>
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
                <h4 class="page-title">Manage Customers</h4>
            </div>
            <div class="topbar-right">
                <form method="GET" action="" class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search customers by name, email, phone..." 
                           value="<?php echo htmlspecialchars($search_query); ?>">
                </form>
                <div class="notifications" id="notificationsBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge">0</span>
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
                        <h3>Customer Management <i class="fas fa-users ms-2"></i></h3>
                        <p class="mb-0">View and manage all registered customers with detailed insights and filtering options.</p>
                    </div>
                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                        <span class="fw-bold">Total Customers: <?php echo $stats['total_customers'] ?? 0; ?></span>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-section">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(255, 71, 87, 0.1);">
                        <i class="fas fa-users" style="color: var(--secondary);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_customers'] ?? 0; ?></h3>
                        <p>Total Customers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(0, 184, 148, 0.1);">
                        <i class="fas fa-user-plus" style="color: var(--success);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['today_customers'] ?? 0; ?></h3>
                        <p>New Today</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(9, 132, 227, 0.1);">
                        <i class="fas fa-shopping-cart" style="color: var(--info);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['active_customers'] ?? 0; ?></h3>
                        <p>Active (30 days)</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(253, 203, 110, 0.1);">
                        <i class="fas fa-chart-line" style="color: #e17055;"></i>
                    </div>
                    <div class="stat-info">
                        <h3>TZS <?php echo number_format($stats['total_revenue'] ?? 0, 0); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
            </div>
            
            <!-- Filters Section -->
            <div class="filters-section">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Search Customers</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" placeholder="Search by name, email, phone or address..." value="<?php echo htmlspecialchars($search_query); ?>">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Date Filter</label>
                        <select name="date" class="form-select" onchange="this.form.submit()">
                            <option value="">All Time</option>
                            <option value="today" <?php echo $date_filter == 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="week" <?php echo $date_filter == 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $date_filter == 'month' ? 'selected' : ''; ?>>This Month</option>
                            <option value="year" <?php echo $date_filter == 'year' ? 'selected' : ''; ?>>This Year</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Region</label>
                        <select name="region" class="form-select" onchange="this.form.submit()">
                            <option value="">All Regions</option>
                            <?php foreach ($regions as $region): ?>
                                <?php if (!empty($region['region'])): ?>
                                <option value="<?php echo $region['region']; ?>" <?php echo $region_filter == $region['region'] ? 'selected' : ''; ?>>
                                    <?php echo $region['region']; ?>
                                </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Customer Type</label>
                        <select name="type" class="form-select" onchange="this.form.submit()">
                            <option value="">All Types</option>
                            <option value="active" <?php echo $customer_type == 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $customer_type == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="vip" <?php echo $customer_type == 'vip' ? 'selected' : ''; ?>>VIP</option>
                            <option value="new" <?php echo $customer_type == 'new' ? 'selected' : ''; ?>>New (7 days)</option>
                        </select>
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-flex gap-2">
                            <a href="customers.php" class="btn btn-outline-secondary w-50">Clear Filters</a>
                            <button type="button" class="btn btn-outline-primary w-50" onclick="showBulkActions()">
                                <i class="fas fa-tasks me-2"></i>Bulk Actions
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Bulk Actions Bar -->
            <div class="bulk-actions-bar" id="bulkActionsBar">
                <div>
                    <i class="fas fa-check-circle text-primary me-2"></i>
                    <span id="selectedCount">0</span> customers selected
                </div>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" id="bulkActionSelect" style="width: auto;">
                        <option value="">Bulk Actions</option>
                        <option value="send_email">Send Email</option>
                        <option value="export">Export Selected</option>
                        <option value="delete">Delete Selected</option>
                    </select>
                    <button class="btn btn-sm btn-primary" onclick="applyBulkAction()">Apply</button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="clearSelection()">Clear</button>
                </div>
            </div>
            
            <!-- Customers Container -->
            <div class="customers-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4><i class="fas fa-list-alt me-2 text-primary"></i>Customer List (<?php echo count($customers); ?> customers)</h4>
                    
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" onclick="exportCustomers()">
                            <i class="fas fa-file-export me-2"></i>Export All
                        </button>
                        <button class="btn btn-outline-success" onclick="sendBulkEmail()">
                            <i class="fas fa-envelope me-2"></i>Bulk Email
                        </button>
                    </div>
                </div>
                
                <?php if (empty($customers)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-user-friends fa-4x text-muted mb-3"></i>
                    <h4>No Customers Found</h4>
                    <p class="text-muted">No customers match your search criteria.</p>
                </div>
                <?php else: ?>
                <form id="bulkActionForm" method="POST">
                <div class="row">
                    <?php foreach ($customers as $customer): ?>
                    <?php
                    // Generate initials for avatar
                    $name_parts = explode(' ', $customer['name']);
                    $initials = '';
                    foreach ($name_parts as $part) {
                        if (!empty($part)) {
                            $initials .= strtoupper(substr($part, 0, 1));
                        }
                        if (strlen($initials) >= 2) break;
                    }
                    if (empty($initials)) $initials = 'C';
                    
                    // Calculate customer value
                    $customer_value = $customer['total_spent'] ?? 0;
                    $order_count = $customer['order_count'] ?? 0;
                    $last_order = $customer['last_order_date'] ? date('M d, Y', strtotime($customer['last_order_date'])) : 'No orders yet';
                    $first_order = $customer['first_order_date'] ? date('M d, Y', strtotime($customer['first_order_date'])) : 'No orders yet';
                    $days_since_last_order = $customer['last_order_date'] ? floor((time() - strtotime($customer['last_order_date'])) / (60 * 60 * 24)) : null;
                    
                    // Determine customer type
                    $customer_type_class = '';
                    $customer_type_text = '';
                    if ($customer_value > 500000) {
                        $customer_type_class = 'type-vip';
                        $customer_type_text = 'VIP';
                    } elseif ($days_since_last_order !== null && $days_since_last_order <= 30) {
                        $customer_type_class = 'type-active';
                        $customer_type_text = 'Active';
                    } elseif ($days_since_last_order !== null && $days_since_last_order > 90) {
                        $customer_type_class = 'type-inactive';
                        $customer_type_text = 'Inactive';
                    } elseif ($order_count == 0) {
                        $customer_type_class = 'type-new';
                        $customer_type_text = 'New';
                    }
                    ?>
                    
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="customer-card">
                            <input type="checkbox" class="customer-checkbox" name="selected_customers[]" value="<?php echo $customer['id']; ?>" onchange="updateSelection()">
                            
                            <?php if ($customer_type_text): ?>
                            <span class="customer-type-badge <?php echo $customer_type_class; ?>">
                                <?php echo $customer_type_text; ?>
                            </span>
                            <?php endif; ?>
                            
                            <div class="customer-avatar">
                                <?php echo $initials; ?>
                            </div>
                            
                            <div class="text-center">
                                <h5 class="mb-2"><?php echo htmlspecialchars($customer['name']); ?></h5>
                                <p class="text-muted mb-2">
                                    <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($customer['email'] ?? 'N/A'); ?>
                                </p>
                                <p class="text-muted mb-3">
                                    <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($customer['phone']); ?>
                                </p>
                            </div>
                            
                            <div class="customer-stats">
                                <div class="customer-stat">
                                    <div class="stat-value"><?php echo $order_count; ?></div>
                                    <div class="stat-label-small">Orders</div>
                                </div>
                                
                                <div class="customer-stat">
                                    <div class="stat-value">TZS <?php echo number_format($customer_value, 0); ?></div>
                                    <div class="stat-label-small">Spent</div>
                                </div>
                                
                                <div class="customer-stat">
                                    <div class="stat-value">
                                        <?php echo $order_count > 0 ? round($customer_value / $order_count, 0) : 0; ?>
                                    </div>
                                    <div class="stat-label-small">Avg/Order</div>
                                </div>
                            </div>
                            
                            <div class="customer-info mt-3">
                                <p class="mb-2">
                                    <i class="fas fa-map-marker-alt me-2 text-primary"></i>
                                    <small><?php echo htmlspecialchars($customer['address']); ?></small>
                                </p>
                                <p class="mb-3">
                                    <i class="fas fa-city me-2 text-primary"></i>
                                    <small><?php echo htmlspecialchars($customer['city'] ?? 'N/A'); ?>, <?php echo htmlspecialchars($customer['region'] ?? 'N/A'); ?></small>
                                </p>
                                <p class="mb-1">
                                    <i class="fas fa-calendar me-2 text-primary"></i>
                                    <small>First: <?php echo $first_order; ?></small>
                                </p>
                                <p class="mb-0">
                                    <i class="fas fa-history me-2 text-primary"></i>
                                    <small>Last: <?php echo $last_order; ?></small>
                                </p>
                            </div>
                            
                            <div class="customer-actions">
                                <button class="btn-customer-action btn-view-orders" onclick="viewCustomerOrders(<?php echo $customer['id']; ?>)">
                                    <i class="fas fa-eye"></i> Orders
                                </button>
                                <button class="btn-customer-action btn-send-email" onclick="sendCustomerEmail('<?php echo htmlspecialchars($customer['email']); ?>', '<?php echo htmlspecialchars($customer['name']); ?>')">
                                    <i class="fas fa-envelope"></i> Email
                                </button>
                                <button class="btn-customer-action btn-delete-customer" onclick="confirmDeleteCustomer(<?php echo $customer['id']; ?>)">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="bulk_action" id="bulkActionInput">
                </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="admin-footer">
            <p>&copy; 2023 GrainHub Admin Panel | Customers Management System | <span id="footerDateTime"></span></p>
        </div>
    </div>
    
    <!-- Email Modal -->
    <div class="modal fade" id="emailModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Send Email to Customer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="emailForm">
                        <div class="mb-3">
                            <label for="emailTo" class="form-label">To</label>
                            <input type="text" class="form-control" id="emailTo" readonly>
                        </div>
                        <div class="mb-3">
                            <label for="emailSubject" class="form-label">Subject</label>
                            <input type="text" class="form-control" id="emailSubject" required>
                        </div>
                        <div class="mb-3">
                            <label for="emailMessage" class="form-label">Message</label>
                            <textarea class="form-control" id="emailMessage" rows="5" required></textarea>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-2"></i> Send Email
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Customer Orders Modal -->
    <div class="modal fade" id="customerOrdersModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Customer Orders</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="customerOrdersContent">
                    Loading...
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Email Modal -->
    <div class="modal fade" id="bulkEmailModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Send Bulk Email</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="bulkEmailForm">
                        <div class="mb-3">
                            <label for="bulkEmailSubject" class="form-label">Subject</label>
                            <input type="text" class="form-control" id="bulkEmailSubject" required>
                        </div>
                        <div class="mb-3">
                            <label for="bulkEmailMessage" class="form-label">Message</label>
                            <textarea class="form-control" id="bulkEmailMessage" rows="5" required></textarea>
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="sendToAll">
                                <label class="form-check-label" for="sendToAll">
                                    Send to all <?php echo count($customers); ?> customers
                                </label>
                            </div>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-2"></i> Send Bulk Email
                            </button>
                        </div>
                    </form>
                </div>
            </div>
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
                        <div class="list-group-item text-center py-4 text-muted">
                            <i class="fas fa-bell-slash fa-2x mb-3"></i>
                            <p>No new notifications</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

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
        
        // Update current date and time in footer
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
            
            const footerDateTimeElement = document.getElementById('footerDateTime');
            if (footerDateTimeElement) {
                footerDateTimeElement.textContent = dateTimeString;
            }
        }
        
        // Update immediately and every minute
        updateDateTime();
        setInterval(updateDateTime, 60000);
        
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
        
        // Existing customers.php functionality
        // Send email to customer
        function sendCustomerEmail(email, name) {
            document.getElementById('emailTo').value = name + ' <' + email + '>';
            const modal = new bootstrap.Modal(document.getElementById('emailModal'));
            modal.show();
        }
        
        // Send bulk email
        function sendBulkEmail() {
            const modal = new bootstrap.Modal(document.getElementById('bulkEmailModal'));
            modal.show();
        }
        
        // Export customers
        function exportCustomers() {
            const params = new URLSearchParams(window.location.search);
            alert('Customers would be exported as CSV. In production, use: window.location.href = "export_customers.php?" + params.toString()');
        }
        
        // View customer orders
        function viewCustomerOrders(customerId) {
            document.getElementById('customerOrdersContent').innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading customer orders...</p>
                </div>
            `;
            
            const modal = new bootstrap.Modal(document.getElementById('customerOrdersModal'));
            modal.show();
            
            // Simulate loading
            setTimeout(() => {
                document.getElementById('customerOrdersContent').innerHTML = `
                    <h5>Orders for Customer #${customerId}</h5>
                    <p>Customer's order history with details would appear here.</p>
                    <p>This would be loaded via AJAX in a production system.</p>
                `;
            }, 1000);
        }
        
        // Confirm delete
        function confirmDeleteCustomer(customerId) {
            if (confirm('Are you sure you want to delete this customer? All their orders will also be deleted. This action cannot be undone.')) {
                window.location.href = 'customers.php?delete=' + customerId;
            }
        }
        
        // Email form submission
        document.getElementById('emailForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const to = document.getElementById('emailTo').value;
            const subject = document.getElementById('emailSubject').value;
            const message = document.getElementById('emailMessage').value;
            
            alert(`Email would be sent to ${to}\nSubject: ${subject}\nMessage: ${message}`);
            
            const modal = bootstrap.Modal.getInstance(document.getElementById('emailModal'));
            modal.hide();
            this.reset();
        });
        
        // Bulk email form submission
        document.getElementById('bulkEmailForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const subject = document.getElementById('bulkEmailSubject').value;
            const message = document.getElementById('bulkEmailMessage').value;
            const sendToAll = document.getElementById('sendToAll').checked;
            
            alert(`Bulk email would be sent ${sendToAll ? 'to all customers' : 'to selected customers'}\nSubject: ${subject}\nMessage: ${message}`);
            
            const modal = bootstrap.Modal.getInstance(document.getElementById('bulkEmailModal'));
            modal.hide();
            this.reset();
        });
        
        // Bulk actions
        let selectedCustomers = new Set();
        
        function updateSelection() {
            const checkboxes = document.querySelectorAll('.customer-checkbox:checked');
            selectedCustomers = new Set(Array.from(checkboxes).map(cb => cb.value));
            
            const bulkActionsBar = document.getElementById('bulkActionsBar');
            const selectedCount = document.getElementById('selectedCount');
            
            selectedCount.textContent = selectedCustomers.size;
            
            if (selectedCustomers.size > 0) {
                bulkActionsBar.classList.add('show');
            } else {
                bulkActionsBar.classList.remove('show');
            }
        }
        
        function showBulkActions() {
            const checkboxes = document.querySelectorAll('.customer-checkbox');
            checkboxes.forEach(cb => {
                cb.style.display = cb.style.display === 'none' ? 'block' : 'none';
                if (cb.style.display === 'block') {
                    cb.checked = false;
                }
            });
            updateSelection();
        }
        
        function clearSelection() {
            const checkboxes = document.querySelectorAll('.customer-checkbox');
            checkboxes.forEach(cb => cb.checked = false);
            updateSelection();
        }
        
        function applyBulkAction() {
            const action = document.getElementById('bulkActionSelect').value;
            if (!action) {
                alert('Please select an action.');
                return;
            }
            
            if (selectedCustomers.size === 0) {
                alert('Please select at least one customer.');
                return;
            }
            
            if (action === 'delete') {
                if (!confirm(`Are you sure you want to delete ${selectedCustomers.size} customer(s)? This action cannot be undone.`)) {
                    return;
                }
            }
            
            // Add selected customers to form
            const form = document.getElementById('bulkActionForm');
            const checkboxes = document.querySelectorAll('.customer-checkbox');
            checkboxes.forEach(cb => {
                if (!selectedCustomers.has(cb.value)) {
                    cb.remove();
                }
            });
            
            document.getElementById('bulkActionInput').value = action;
            form.submit();
        }
        
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Export customers function
        function exportCustomers() {
            const params = new URLSearchParams(window.location.search);
            window.location.href = 'export_customers.php?' + params.toString();
        }

        // Export selected customers
        function exportSelectedCustomers() {
            const selectedIds = Array.from(selectedCustomers).join(',');
            if (selectedIds.length === 0) {
                alert('Please select customers to export.');
                return;
            }
            
            window.location.href = 'export_selected.php?type=customers&ids=' + selectedIds;
        }
    </script>
</body>
</html>
