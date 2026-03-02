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
    
} catch (Exception $e) {
    $total_products = $total_customers = $todays_orders = 0;
}

// Handle report generation
$report_type = $_GET['report'] ?? 'sales';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$category_filter = $_GET['category'] ?? 'all';

// Get report data based on type
$report_data = [];
$chart_data = [];
$summary = ['total_orders' => 0, 'total_revenue' => 0, 'avg_order_value' => 0, 'unique_customers' => 0];

try {
    switch ($report_type) {
        case 'sales':
            // Sales report
            $stmt = $pdo->prepare("
                SELECT DATE(o.order_date) as date, 
                       COUNT(*) as order_count,
                       SUM(o.total_amount) as total_revenue,
                       AVG(o.total_amount) as avg_order_value
                FROM orders o
                WHERE o.status = 'delivered'
                AND DATE(o.order_date) BETWEEN ? AND ?
                GROUP BY DATE(o.order_date)
                ORDER BY date
            ");
            $stmt->execute([$start_date, $end_date]);
            $report_data = $stmt->fetchAll();
            
            // Chart data for sales
            $chart_labels = [];
            $chart_revenue = [];
            $chart_orders = [];
            
            foreach ($report_data as $row) {
                $chart_labels[] = date('M d', strtotime($row['date']));
                $chart_revenue[] = $row['total_revenue'] ?? 0;
                $chart_orders[] = $row['order_count'];
            }
            
            $chart_data = [
                'labels' => $chart_labels,
                'datasets' => [
                    [
                        'label' => 'Revenue (TZS)',
                        'data' => $chart_revenue,
                        'borderColor' => '#ff3366',
                        'backgroundColor' => 'rgba(255, 51, 102, 0.1)',
                        'fill' => true,
                        'tension' => 0.4,
                        'yAxisID' => 'y'
                    ],
                    [
                        'label' => 'Orders',
                        'data' => $chart_orders,
                        'borderColor' => '#0984e3',
                        'backgroundColor' => 'rgba(9, 132, 227, 0.1)',
                        'fill' => true,
                        'tension' => 0.4,
                        'yAxisID' => 'y1'
                    ]
                ]
            ];
            break;
            
        case 'products':
            // Product performance report
            $sql = "
                SELECT p.id, p.name, p.category, p.price, p.image,
                       COALESCE(SUM(oi.quantity), 0) as total_quantity,
                       COALESCE(SUM(oi.quantity * p.price), 0) as total_revenue,
                       COALESCE(COUNT(DISTINCT oi.order_id), 0) as order_count
                FROM products p
                LEFT JOIN order_items oi ON p.id = oi.product_id
                LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered'
                WHERE 1=1
            ";
            
            if ($category_filter != 'all') {
                $sql .= " AND p.category = ?";
                $params = [$category_filter];
            } else {
                $params = [];
            }
            
            $sql .= " GROUP BY p.id ORDER BY total_revenue DESC LIMIT 20";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $report_data = $stmt->fetchAll();
            
            // Chart data for products
            $chart_labels = [];
            $chart_sales = [];
            $chart_revenue = [];
            
            foreach (array_slice($report_data, 0, 10) as $row) {
                $chart_labels[] = substr($row['name'], 0, 15) . '...';
                $chart_sales[] = $row['total_quantity'];
                $chart_revenue[] = $row['total_revenue'];
            }
            
            $chart_data = [
                'labels' => $chart_labels,
                'datasets' => [
                    [
                        'label' => 'Quantity Sold',
                        'data' => $chart_sales,
                        'backgroundColor' => 'rgba(255, 51, 102, 0.7)',
                        'borderColor' => '#ff3366',
                        'borderWidth' => 1
                    ],
                    [
                        'label' => 'Revenue (TZS)',
                        'data' => $chart_revenue,
                        'backgroundColor' => 'rgba(9, 132, 227, 0.7)',
                        'borderColor' => '#0984e3',
                        'borderWidth' => 1,
                        'type' => 'line',
                        'yAxisID' => 'y1'
                    ]
                ]
            ];
            break;
            
        case 'customers':
            // Customer report
            $stmt = $pdo->prepare("
                SELECT c.id, c.name, c.email, c.phone, c.created_at,
                       COALESCE(COUNT(o.id), 0) as total_orders,
                       COALESCE(SUM(o.total_amount), 0) as total_spent,
                       MAX(o.order_date) as last_order_date
                FROM customers c
                LEFT JOIN orders o ON c.id = o.customer_id
                WHERE (o.order_date IS NULL OR DATE(o.order_date) BETWEEN ? AND ?)
                GROUP BY c.id
                ORDER BY total_spent DESC, total_orders DESC
                LIMIT 20
            ");
            $stmt->execute([$start_date, $end_date]);
            $report_data = $stmt->fetchAll();
            
            // Chart data for customers
            $chart_labels = [];
            $chart_spending = [];
            
            foreach (array_slice($report_data, 0, 10) as $row) {
                $chart_labels[] = substr($row['name'], 0, 10) . '...';
                $chart_spending[] = $row['total_spent'] ?? 0;
            }
            
            $chart_data = [
                'labels' => $chart_labels,
                'datasets' => [
                    'label' => 'Total Spending (TZS)',
                    'data' => $chart_spending,
                    'backgroundColor' => [
                        '#ff3366', '#0984e3', '#00b894', '#fdcb6e', 
                        '#6c5ce7', '#a29bfe', '#fd79a8', '#e17055',
                        '#00cec9', '#636e72'
                    ]
                ]
            ];
            break;
            
        case 'inventory':
            // Inventory report
            $sql = "
                SELECT p.id, p.name, p.category, p.price, p.stock, p.image,
                       COALESCE(SUM(oi.quantity), 0) as sold_quantity,
                       COALESCE(SUM(oi.quantity * p.price), 0) as sold_revenue,
                       (p.stock * p.price) as stock_value
                FROM products p
                LEFT JOIN order_items oi ON p.id = oi.product_id
                LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered'
                WHERE 1=1
            ";
            
            if ($category_filter != 'all') {
                $sql .= " AND p.category = ?";
                $params = [$category_filter];
            } else {
                $params = [];
            }
            
            $sql .= " GROUP BY p.id ORDER BY stock ASC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $report_data = $stmt->fetchAll();
            
            // Chart data for inventory
            $low_stock = 0;
            $out_of_stock = 0;
            $in_stock = 0;
            
            foreach ($report_data as $row) {
                if ($row['stock'] == 0) {
                    $out_of_stock++;
                } elseif ($row['stock'] < 50) {
                    $low_stock++;
                } else {
                    $in_stock++;
                }
            }
            
            $chart_data = [
                'labels' => ['Out of Stock', 'Low Stock', 'In Stock'],
                'datasets' => [
                    'data' => [$out_of_stock, $low_stock, $in_stock],
                    'backgroundColor' => ['#d63031', '#fdcb6e', '#00b894']
                ]
            ];
            break;
    }
    
    // Get summary statistics
    $summary_sql = "
        SELECT 
            COALESCE(COUNT(DISTINCT o.id), 0) as total_orders,
            COALESCE(SUM(o.total_amount), 0) as total_revenue,
            COALESCE(AVG(o.total_amount), 0) as avg_order_value,
            COALESCE(COUNT(DISTINCT o.customer_id), 0) as unique_customers
        FROM orders o
        WHERE o.status = 'delivered'
        AND DATE(o.order_date) BETWEEN ? AND ?
    ";
    
    $stmt = $pdo->prepare($summary_sql);
    $stmt->execute([$start_date, $end_date]);
    $summary = $stmt->fetch();
    
} catch (Exception $e) {
    error_log("Reports error: " . $e->getMessage());
    $report_data = [];
    $chart_data = [];
    $summary = ['total_orders' => 0, 'total_revenue' => 0, 'avg_order_value' => 0, 'unique_customers' => 0];
}

// Get categories for filter
try {
    $stmt = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category");
    $categories = $stmt->fetchAll();
} catch (Exception $e) {
    $categories = [];
}

// Handle search
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = clean_input($_GET['search']);
    header("Location: products.php?search=" . urlencode($search_term));
    exit();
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
    <title>Reports & Analytics | GrainHub Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        /* Reusing the same CSS from dashboard.php */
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
        
        /* Sidebar - Same as dashboard */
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
        
        /* Topbar - Same as dashboard */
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
        
        /* ... All topbar styles same as dashboard.php ... */
        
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
        
        /* Report Controls */
        .report-controls {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        .controls-row {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        
        .control-group {
            flex: 1;
            min-width: 200px;
        }
        
        .report-type-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        
        .report-type-btn {
            padding: 12px 24px;
            border: 2px solid var(--light-gray);
            background: white;
            border-radius: 10px;
            font-weight: 600;
            color: var(--gray);
            transition: all 0.3s;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .report-type-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .report-type-btn.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }
        
        /* Summary Cards - Same as dashboard stats cards */
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .summary-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
            transition: all 0.3s;
            border-left: 4px solid var(--primary);
            position: relative;
            overflow: hidden;
        }
        
        .summary-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(255, 51, 102, 0.1);
        }
        
        .summary-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 1.5rem;
            background: rgba(255, 51, 102, 0.1);
            color: var(--primary);
        }
        
        .summary-info h3 {
            font-size: 2rem;
            font-weight: 800;
            margin: 0;
            color: var(--dark);
            line-height: 1;
        }
        
        .summary-info p {
            color: var(--gray);
            margin: 5px 0 0 0;
            font-size: 0.9rem;
        }
        
        /* Chart Container */
        .chart-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .chart-header h4 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .chart-wrapper {
            position: relative;
            height: 400px;
            width: 100%;
        }
        
        /* Report Table */
        .report-table-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .table-header h4 {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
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
        
        /* Responsive - Same as dashboard */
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
            
            /* ... Rest of responsive sidebar styles same as dashboard ... */
            
            #mainContent {
                margin-left: 0 !important;
            }
            
            .controls-row {
                flex-direction: column;
            }
            
            .control-group {
                width: 100%;
            }
            
            .chart-wrapper {
                height: 300px;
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
            
            .report-controls {
                padding: 20px;
            }
            
            .report-type-buttons {
                flex-direction: column;
            }
            
            .report-type-btn {
                width: 100%;
                justify-content: center;
            }
            
            .summary-cards {
                grid-template-columns: 1fr;
            }
            
            .chart-container, .report-table-section {
                padding: 20px;
            }
        }
        
        @media (max-width: 576px) {
            .admin-footer {
                padding: 15px;
                font-size: 0.8rem;
            }
            
            .chart-wrapper {
                height: 250px;
            }
            
            .summary-card {
                padding: 20px;
            }
            
            .summary-info h3 {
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
                <li class="menu-item active">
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
                <h4 class="page-title">Reports & Analytics</h4>
            </div>
            <div class="topbar-right">
                <form method="GET" action="" class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search reports..." 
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
                        <h3>Reports & Analytics 📊</h3>
                        <p class="mb-0">Generate detailed reports and analyze your store performance from <?php echo date('M d, Y', strtotime($start_date)); ?> to <?php echo date('M d, Y', strtotime($end_date)); ?></p>
                    </div>
                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                        <span id="currentDateTime" class="fw-bold"></span>
                    </div>
                </div>
            </div>

            <!-- Report Controls -->
            <div class="report-controls mb-4">
                <div class="report-type-buttons">
                    <button class="report-type-btn <?php echo $report_type == 'sales' ? 'active' : ''; ?>" 
                            onclick="changeReportType('sales')">
                        <i class="fas fa-chart-line"></i>
                        Sales Report
                    </button>
                    <button class="report-type-btn <?php echo $report_type == 'products' ? 'active' : ''; ?>" 
                            onclick="changeReportType('products')">
                        <i class="fas fa-box"></i>
                        Product Report
                    </button>
                    <button class="report-type-btn <?php echo $report_type == 'customers' ? 'active' : ''; ?>" 
                            onclick="changeReportType('customers')">
                        <i class="fas fa-users"></i>
                        Customer Report
                    </button>
                    <button class="report-type-btn <?php echo $report_type == 'inventory' ? 'active' : ''; ?>" 
                            onclick="changeReportType('inventory')">
                        <i class="fas fa-warehouse"></i>
                        Inventory Report
                    </button>
                </div>
                
                <form method="GET" id="reportForm">
                    <input type="hidden" name="report" id="reportType" value="<?php echo $report_type; ?>">
                    
                    <div class="controls-row">
                        <div class="control-group">
                            <label>Date Range</label>
                            <div class="row g-2">
                                <div class="col">
                                    <input type="date" class="form-control" name="start_date" 
                                           value="<?php echo $start_date; ?>">
                                </div>
                                <div class="col">
                                    <input type="date" class="form-control" name="end_date" 
                                           value="<?php echo $end_date; ?>">
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($report_type == 'products' || $report_type == 'inventory'): ?>
                        <div class="control-group">
                            <label>Category</label>
                            <select class="form-select" name="category">
                                <option value="all" <?php echo $category_filter == 'all' ? 'selected' : ''; ?>>All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['category']); ?>" 
                                        <?php echo $category_filter == $cat['category'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['category']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <div class="control-group d-flex gap-2">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-sync-alt me-2"></i>
                                Generate Report
                            </button>
                            <button type="button" class="btn btn-success px-4" onclick="exportReport()">
                                <i class="fas fa-download me-2"></i>
                                Export PDF
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Summary Cards -->
            <div class="summary-cards">
                <div class="summary-card">
                    <div class="summary-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="summary-info">
                        <h3><?php echo number_format($summary['total_orders']); ?></h3>
                        <p>Total Orders</p>
                    </div>
                </div>
                
                <div class="summary-card">
                    <div class="summary-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="summary-info">
                        <h3>TZS <?php echo number_format($summary['total_revenue'] ?? 0, 0); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
                
                <div class="summary-card">
                    <div class="summary-icon">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <div class="summary-info">
                        <h3>TZS <?php echo number_format($summary['avg_order_value'] ?? 0, 0); ?></h3>
                        <p>Average Order Value</p>
                    </div>
                </div>
                
                <div class="summary-card">
                    <div class="summary-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="summary-info">
                        <h3><?php echo number_format($summary['unique_customers']); ?></h3>
                        <p>Unique Customers</p>
                    </div>
                </div>
            </div>

            <!-- Chart Section -->
            <?php if (!empty($chart_data) && !empty($report_data)): ?>
            <div class="chart-container">
                <div class="chart-header">
                    <h4>
                        <i class="fas fa-chart-<?php echo $report_type == 'inventory' ? 'pie' : 'line'; ?>"></i>
                        <?php echo ucfirst($report_type); ?> Analytics
                    </h4>
                </div>
                <div class="chart-wrapper">
                    <canvas id="reportChart"></canvas>
                </div>
            </div>
            <?php endif; ?>

            <!-- Report Table -->
            <div class="report-table-section">
                <div class="table-header">
                    <h4>
                        <i class="fas fa-table"></i>
                        <?php echo ucfirst($report_type); ?> Details
                        <small class="text-muted ms-2">(Showing <?php echo count($report_data); ?> records)</small>
                    </h4>
                    <div class="table-actions">
                        <button class="btn btn-sm btn-outline-primary" onclick="printReport()">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <?php if ($report_type == 'sales'): ?>
                                <th>Date</th>
                                <th>Orders</th>
                                <th>Revenue</th>
                                <th>Avg. Order Value</th>
                                <?php elseif ($report_type == 'products'): ?>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Quantity Sold</th>
                                <th>Revenue</th>
                                <th>Orders</th>
                                <?php elseif ($report_type == 'customers'): ?>
                                <th>Customer</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Orders</th>
                                <th>Total Spent</th>
                                <th>Last Order</th>
                                <?php elseif ($report_type == 'inventory'): ?>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Stock</th>
                                <th>Stock Value</th>
                                <th>Sold Quantity</th>
                                <th>Sold Revenue</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($report_data)): ?>
                            <tr>
                                <td colspan="<?php echo $report_type == 'sales' ? 4 : ($report_type == 'customers' ? 6 : 7); ?>" class="text-center py-5 text-muted">
                                    <i class="fas fa-chart-bar fa-3x mb-3"></i>
                                    <h5>No data available for the selected period</h5>
                                    <p class="mb-0">Try adjusting your filters or select a different date range</p>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($report_data as $row): ?>
                                <tr>
                                    <?php if ($report_type == 'sales'): ?>
                                    <td><strong><?php echo date('M d, Y', strtotime($row['date'])); ?></strong></td>
                                    <td><?php echo number_format($row['order_count']); ?></td>
                                    <td class="fw-bold text-primary">TZS <?php echo number_format($row['total_revenue'] ?? 0, 0); ?></td>
                                    <td>TZS <?php echo number_format($row['avg_order_value'] ?? 0, 0); ?></td>
                                    
                                    <?php elseif ($report_type == 'products'): ?>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if (!empty($row['image']) && file_exists('../uploads/' . $row['image'])): ?>
                                            <img src="../uploads/<?php echo $row['image']; ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" width="40" height="40" class="rounded">
                                            <?php else: ?>
                                            <div class="rounded bg-light d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                <i class="fas fa-box text-muted"></i>
                                            </div>
                                            <?php endif; ?>
                                            <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-info"><?php echo htmlspecialchars($row['category']); ?></span></td>
                                    <td>TZS <?php echo number_format($row['price'], 0); ?></td>
                                    <td><?php echo number_format($row['total_quantity'] ?? 0); ?> kg</td>
                                    <td class="fw-bold text-primary">TZS <?php echo number_format($row['total_revenue'] ?? 0, 0); ?></td>
                                    <td><?php echo number_format($row['order_count'] ?? 0); ?></td>
                                    
                                    <?php elseif ($report_type == 'customers'): ?>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                                        <br>
                                        <small class="text-muted">Joined: <?php echo date('M d, Y', strtotime($row['created_at'])); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                    <td><?php echo htmlspecialchars($row['phone'] ?? 'N/A'); ?></td>
                                    <td><?php echo number_format($row['total_orders'] ?? 0); ?></td>
                                    <td class="fw-bold text-primary">TZS <?php echo number_format($row['total_spent'] ?? 0, 0); ?></td>
                                    <td><?php echo $row['last_order_date'] ? date('M d, Y', strtotime($row['last_order_date'])) : 'No orders'; ?></td>
                                    
                                    <?php elseif ($report_type == 'inventory'): ?>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if (!empty($row['image']) && file_exists('../uploads/' . $row['image'])): ?>
                                            <img src="../uploads/<?php echo $row['image']; ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" width="40" height="40" class="rounded">
                                            <?php else: ?>
                                            <div class="rounded bg-light d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                <i class="fas fa-box text-muted"></i>
                                            </div>
                                            <?php endif; ?>
                                            <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-info"><?php echo htmlspecialchars($row['category']); ?></span></td>
                                    <td>TZS <?php echo number_format($row['price'], 0); ?></td>
                                    <td>
                                        <?php
                                        $stock_class = $row['stock'] == 0 ? 'badge bg-danger' : ($row['stock'] < 50 ? 'badge bg-warning' : 'badge bg-success');
                                        ?>
                                        <span class="<?php echo $stock_class; ?>">
                                            <?php echo number_format($row['stock']); ?> kg
                                        </span>
                                    </td>
                                    <td>TZS <?php echo number_format($row['stock_value'] ?? 0, 0); ?></td>
                                    <td><?php echo number_format($row['sold_quantity'] ?? 0); ?> kg</td>
                                    <td>TZS <?php echo number_format($row['sold_revenue'] ?? 0, 0); ?></td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if (!empty($report_data)): ?>
                <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
                    <div>
                        <p class="text-muted mb-0">Report generated on <?php echo date('F d, Y h:i A'); ?></p>
                    </div>
                    <div>
                        <button class="btn btn-outline-primary btn-sm" onclick="downloadCSV()">
                            <i class="fas fa-file-csv me-1"></i> Download CSV
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="admin-footer">
            <p>&copy; 2023 GrainHub Admin Panel | Version 2.1.0 | <span id="footerDateTime"></span></p>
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
        
        // Report type switching
        function changeReportType(type) {
            document.getElementById('reportType').value = type;
            document.getElementById('reportForm').submit();
        }
        
        // Export report as PDF
        function exportReport() {
            const reportType = document.getElementById('reportType').value;
            const startDate = document.querySelector('[name="start_date"]').value;
            const endDate = document.querySelector('[name="end_date"]').value;
            const category = document.querySelector('[name="category"]') ? document.querySelector('[name="category"]').value : 'all';
            
            // Show loading
            const btn = event.target;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Exporting...';
            btn.disabled = true;
            
            // Simulate PDF generation (in real app, this would be an AJAX call)
            setTimeout(() => {
                alert('PDF report generated successfully! In a real application, this would download a PDF file.');
                btn.innerHTML = originalText;
                btn.disabled = false;
                
                // In a real implementation:
                // window.open(`export_pdf.php?report=${reportType}&start_date=${startDate}&end_date=${endDate}&category=${category}`, '_blank');
            }, 1500);
        }
        
        // Download CSV
        function downloadCSV() {
            const reportType = '<?php echo $report_type; ?>';
            const startDate = '<?php echo $start_date; ?>';
            const endDate = '<?php echo $end_date; ?>';
            const category = '<?php echo $category_filter; ?>';
            
            // Show loading
            const btn = event.target;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Preparing CSV...';
            btn.disabled = true;
            
            setTimeout(() => {
                // In a real implementation, this would be an AJAX call
                // window.location.href = `export_csv.php?report=${reportType}&start_date=${startDate}&end_date=${endDate}&category=${category}`;
                
                alert('CSV file prepared! In a real application, this would download a CSV file.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }, 1000);
        }
        
        // Print report
        function printReport() {
            window.print();
        }
        
        // Initialize chart
        <?php if (!empty($chart_data) && !empty($report_data)): ?>
        const ctx = document.getElementById('reportChart').getContext('2d');
        
        const chartConfig = {
            type: '<?php echo $report_type == "inventory" ? "pie" : "line"; ?>',
            data: <?php echo json_encode($chart_data); ?>,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: {
                                family: 'Poppins',
                                size: 12
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(45, 52, 54, 0.9)',
                        titleFont: {
                            family: 'Poppins',
                            size: 13
                        },
                        bodyFont: {
                            family: 'Poppins',
                            size: 12
                        },
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                if (context.parsed.y !== null) {
                                    if (label.includes('TZS') || label.includes('Revenue') || label.includes('Spent')) {
                                        label += 'TZS ' + context.parsed.y.toLocaleString();
                                    } else {
                                        label += context.parsed.y.toLocaleString();
                                    }
                                }
                                return label;
                            }
                        }
                    }
                },
                scales: {
                    <?php if ($report_type == 'sales'): ?>
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Revenue (TZS)',
                            font: {
                                family: 'Poppins',
                                size: 13,
                                weight: 'bold'
                            }
                        },
                        ticks: {
                            callback: function(value) {
                                return 'TZS ' + value.toLocaleString();
                            },
                            font: {
                                family: 'Poppins'
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Number of Orders',
                            font: {
                                family: 'Poppins',
                                size: 13,
                                weight: 'bold'
                            }
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                        ticks: {
                            font: {
                                family: 'Poppins'
                            }
                        }
                    },
                    x: {
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            font: {
                                family: 'Poppins'
                            }
                        }
                    }
                    <?php elseif ($report_type == 'products'): ?>
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Quantity Sold (kg)',
                            font: {
                                family: 'Poppins',
                                size: 13,
                                weight: 'bold'
                            }
                        },
                        ticks: {
                            font: {
                                family: 'Poppins'
                            }
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Revenue (TZS)',
                            font: {
                                family: 'Poppins',
                                size: 13,
                                weight: 'bold'
                            }
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                        ticks: {
                            callback: function(value) {
                                return 'TZS ' + value.toLocaleString();
                            },
                            font: {
                                family: 'Poppins'
                            }
                        }
                    }
                    <?php endif; ?>
                }
            }
        };
        
        const reportChart = new Chart(ctx, chartConfig);
        
        // Add animation to chart
        reportChart.data.datasets.forEach((dataset, i) => {
            dataset.pointBackgroundColor = dataset.borderColor;
            dataset.pointBorderColor = '#fff';
            dataset.pointBorderWidth = 2;
            dataset.pointRadius = 5;
            dataset.pointHoverRadius = 7;
        });
        
        reportChart.update();
        <?php endif; ?>
        
        // Responsive adjustments on window resize
        function handleResize() {
            const isDesktop = window.innerWidth > 992;
            
            if (isDesktop) {
                // On desktop, ensure sidebar is visible
                sidebar.classList.remove('active');
            } else {
                // On mobile, hide sidebar by default
                if (!sidebar.classList.contains('collapsed')) {
                    sidebar.classList.remove('collapsed');
                }
            }
            
            // Update chart on resize
            <?php if (!empty($chart_data) && !empty($report_data)): ?>
            if (typeof reportChart !== 'undefined') {
                reportChart.resize();
            }
            <?php endif; ?>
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
            
            // Ctrl/Cmd + P to print
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                printReport();
            }
            
            // Ctrl/Cmd + E to export
            if ((e.ctrlKey || e.metaKey) && e.key === 'e') {
                e.preventDefault();
                exportReport();
            }
            
            // Numbers 1-4 to switch report types
            if (e.key >= '1' && e.key <= '4' && !e.ctrlKey && !e.metaKey) {
                e.preventDefault();
                const reportTypes = ['sales', 'products', 'customers', 'inventory'];
                const index = parseInt(e.key) - 1;
                if (index < reportTypes.length) {
                    changeReportType(reportTypes[index]);
                }
            }
        });
        
        // Search form submission
        const searchForm = document.querySelector('.search-box form');
        if (searchForm) {
            const searchInput = searchForm.querySelector('input[name="search"]');
            searchForm.addEventListener('submit', function(e) {
                if (!searchInput.value.trim()) {
                    e.preventDefault();
                }
            });
        }
        
        // Date validation
        const startDateInput = document.querySelector('[name="start_date"]');
        const endDateInput = document.querySelector('[name="end_date"]');
        
        if (startDateInput && endDateInput) {
            endDateInput.addEventListener('change', function() {
                if (startDateInput.value && this.value < startDateInput.value) {
                    alert('End date cannot be earlier than start date!');
                    this.value = startDateInput.value;
                }
            });
            
            startDateInput.addEventListener('change', function() {
                if (endDateInput.value && this.value > endDateInput.value) {
                    alert('Start date cannot be later than end date!');
                    this.value = endDateInput.value;
                }
            });
        }
        
        // Add loading state to generate button
        const generateBtn = document.querySelector('#reportForm button[type="submit"]');
        if (generateBtn) {
            generateBtn.addEventListener('click', function() {
                this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Generating...';
                this.disabled = true;
            });
        }
        
        // Auto-refresh report every 10 minutes if on page for long
        let refreshTimer;
        function setupAutoRefresh() {
            clearTimeout(refreshTimer);
            refreshTimer = setTimeout(() => {
                if (document.visibilityState === 'visible') {
                    // Only refresh if user is actively viewing the page
                    document.getElementById('reportForm').submit();
                }
            }, 600000); // 10 minutes
        }
        
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') {
                setupAutoRefresh();
            }
        });
        
        setupAutoRefresh();
    </script>
</body>
</html>

