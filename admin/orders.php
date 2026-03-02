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
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$search_query = isset($_GET['search']) ? clean_input($_GET['search']) : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : '';
$payment_filter = isset($_GET['payment']) ? $_GET['payment'] : '';

// Build query with filters
$sql = "SELECT o.*, c.name as customer_name, c.email as customer_email, c.phone as customer_phone,
               COUNT(oi.id) as item_count, SUM(oi.quantity * oi.price) as total_amount
        FROM orders o
        LEFT JOIN customers c ON o.customer_id = c.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        WHERE 1=1";
        
$params = [];
$count_params = [];

if ($status_filter) {
    $sql .= " AND o.status = ?";
    $params[] = $status_filter;
    $count_params[] = $status_filter;
}

if ($search_query) {
    $sql .= " AND (o.order_number LIKE ? OR c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $count_params = array_merge($count_params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($date_filter) {
    $today = date('Y-m-d');
    if ($date_filter === 'today') {
        $sql .= " AND DATE(o.order_date) = ?";
        $params[] = $today;
        $count_params[] = $today;
    } elseif ($date_filter === 'week') {
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $sql .= " AND DATE(o.order_date) >= ?";
        $params[] = $week_start;
        $count_params[] = $week_start;
    } elseif ($date_filter === 'month') {
        $month_start = date('Y-m-01');
        $sql .= " AND DATE(o.order_date) >= ?";
        $params[] = $month_start;
        $count_params[] = $month_start;
    } elseif ($date_filter === 'yesterday') {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $sql .= " AND DATE(o.order_date) = ?";
        $params[] = $yesterday;
        $count_params[] = $yesterday;
    }
}

if ($payment_filter) {
    $sql .= " AND o.payment_method = ?";
    $params[] = $payment_filter;
    $count_params[] = $payment_filter;
}

$sql .= " GROUP BY o.id ORDER BY o.order_date DESC";

// Get orders
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Get statistics
$stats_sql = "SELECT 
    COUNT(*) as total_orders,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
    SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_orders,
    SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
    SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as total_revenue,
    AVG(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as avg_order_value
    FROM orders";
    
$stmt = $pdo->query($stats_sql);
$stats = $stmt->fetch();

// Function to update order status
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['status'];
    
    if ($order_id > 0 && in_array($new_status, ['pending', 'processing', 'delivered', 'cancelled'])) {
        $stmt = $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$new_status, $order_id])) {
            $_SESSION['success'] = "Order status updated successfully!";
            header("Location: orders.php");
            exit();
        }
    }
}

// Function to update delivery info
if (isset($_POST['update_delivery'])) {
    $order_id = intval($_POST['order_id']);
    $delivery_date = $_POST['delivery_date'];
    $tracking_number = $_POST['tracking_number'];
    
    $stmt = $pdo->prepare("UPDATE orders SET delivery_date = ?, tracking_number = ?, updated_at = NOW() WHERE id = ?");
    if ($stmt->execute([$delivery_date, $tracking_number, $order_id])) {
        $_SESSION['success'] = "Delivery information updated successfully!";
        header("Location: orders.php");
        exit();
    }
}

// Function to add order note
if (isset($_POST['add_note'])) {
    $order_id = intval($_POST['order_id']);
    $admin_note = clean_input($_POST['admin_note']);
    
    // Get existing notes
    $stmt = $pdo->prepare("SELECT admin_notes FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    
    $existing_notes = $order['admin_notes'] ? json_decode($order['admin_notes'], true) : [];
    $new_note = [
        'note' => $admin_note,
        'admin' => $_SESSION['admin_name'] ?? 'Admin',
        'date' => date('Y-m-d H:i:s')
    ];
    $existing_notes[] = $new_note;
    
    $stmt = $pdo->prepare("UPDATE orders SET admin_notes = ?, updated_at = NOW() WHERE id = ?");
    if ($stmt->execute([json_encode($existing_notes), $order_id])) {
        $_SESSION['success'] = "Note added successfully!";
        header("Location: orders.php");
        exit();
    }
}

// Function to delete order
if (isset($_GET['delete'])) {
    $order_id = intval($_GET['delete']);
    
    $pdo->beginTransaction();
    
    try {
        // Delete order items
        $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
        $stmt->execute([$order_id]);
        
        // Delete order
        $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
        
        $pdo->commit();
        $_SESSION['success'] = "Order deleted successfully!";
        header("Location: orders.php");
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Failed to delete order: " . $e->getMessage();
        header("Location: orders.php");
        exit();
    }
}

// Bulk actions
if (isset($_POST['bulk_action']) && isset($_POST['selected_orders'])) {
    $selected_orders = $_POST['selected_orders'];
    $action = $_POST['bulk_action'];
    
    if (!empty($selected_orders)) {
        $placeholders = str_repeat('?,', count($selected_orders) - 1) . '?';
        
        switch ($action) {
            case 'mark_processing':
                $stmt = $pdo->prepare("UPDATE orders SET status = 'processing', updated_at = NOW() WHERE id IN ($placeholders)");
                break;
            case 'mark_delivered':
                $stmt = $pdo->prepare("UPDATE orders SET status = 'delivered', updated_at = NOW() WHERE id IN ($placeholders)");
                break;
            case 'mark_cancelled':
                $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled', updated_at = NOW() WHERE id IN ($placeholders)");
                break;
            case 'delete':
                $pdo->beginTransaction();
                try {
                    // Delete order items first
                    $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id IN ($placeholders)");
                    $stmt->execute($selected_orders);
                    
                    // Delete orders
                    $stmt = $pdo->prepare("DELETE FROM orders WHERE id IN ($placeholders)");
                    $stmt->execute($selected_orders);
                    
                    $pdo->commit();
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $_SESSION['error'] = "Failed to delete orders: " . $e->getMessage();
                    header("Location: orders.php");
                    exit();
                }
                break;
        }
        
        if ($action !== 'delete') {
            if ($stmt->execute($selected_orders)) {
                $_SESSION['success'] = "Bulk action completed successfully!";
                header("Location: orders.php");
                exit();
            }
        } else {
            $_SESSION['success'] = "Orders deleted successfully!";
            header("Location: orders.php");
            exit();
        }
    }
}

// Handle search from topbar
if (isset($_GET['search_top']) && !empty($_GET['search_top'])) {
    $search_term = clean_input($_GET['search_top']);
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
    <title>Manage Orders | GrainHub Admin</title>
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
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        /* Orders Container */
        .orders-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        /* Order Card */
        .order-card {
            border: 1px solid var(--light-gray);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s;
            position: relative;
        }
        
        .order-card:hover {
            border-color: var(--primary);
            box-shadow: 0 8px 25px rgba(255,51,102,0.1);
        }
        
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light-gray);
        }
        
        .status-badge {
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending {
            background: rgba(253, 203, 110, 0.2);
            color: #e17055;
            border: 1px solid rgba(253, 203, 110, 0.3);
        }
        
        .status-processing {
            background: rgba(9, 132, 227, 0.2);
            color: var(--info);
            border: 1px solid rgba(9, 132, 227, 0.3);
        }
        
        .status-delivered {
            background: rgba(0, 184, 148, 0.2);
            color: var(--success);
            border: 1px solid rgba(0, 184, 148, 0.3);
        }
        
        .status-cancelled {
            background: rgba(214, 48, 49, 0.2);
            color: var(--danger);
            border: 1px solid rgba(214, 48, 49, 0.3);
        }
        
        /* Order Items */
        .order-items {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 15px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid var(--light-gray);
        }
        
        .order-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: rgba(255,51,102,0.03);
            border-radius: 12px;
            transition: all 0.3s;
        }
        
        .order-item:hover {
            background: rgba(255,51,102,0.08);
        }
        
        .product-image {
            width: 70px;
            height: 70px;
            border-radius: 10px;
            overflow: hidden;
            flex-shrink: 0;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-info {
            flex: 1;
        }
        
        .product-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .product-price {
            color: var(--primary);
            font-weight: 700;
        }
        
        /* Receipt Image */
        .receipt-preview {
            max-width: 200px;
            border-radius: 10px;
            cursor: pointer;
            transition: transform 0.3s;
        }
        
        .receipt-preview:hover {
            transform: scale(1.05);
        }
        
        /* Order Actions */
        .order-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .btn-status {
            padding: 8px 15px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-pending {
            background: rgba(253, 203, 110, 0.1);
            color: #e17055;
        }
        
        .btn-pending:hover {
            background: #e17055;
            color: white;
        }
        
        .btn-processing {
            background: rgba(9, 132, 227, 0.1);
            color: var(--info);
        }
        
        .btn-processing:hover {
            background: var(--info);
            color: white;
        }
        
        .btn-delivered {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .btn-delivered:hover {
            background: var(--success);
            color: white;
        }
        
        .btn-cancelled {
            background: rgba(214, 48, 49, 0.1);
            color: var(--danger);
        }
        
        .btn-cancelled:hover {
            background: var(--danger);
            color: white;
        }
        
        /* Admin Notes */
        .admin-notes {
            background: rgba(9, 132, 227, 0.05);
            border-left: 4px solid var(--info);
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
        }
        
        .note-item {
            padding: 10px;
            background: white;
            border-radius: 6px;
            margin-bottom: 10px;
            border-left: 3px solid var(--info);
        }
        
        .note-header {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: var(--gray);
            margin-bottom: 5px;
        }
        
        /* Checkbox for bulk actions */
        .order-checkbox {
            position: absolute;
            top: 15px;
            left: 15px;
            width: 20px;
            height: 20px;
            cursor: pointer;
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
            
            .order-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .order-items {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .bulk-actions-bar {
                flex-direction: column;
                gap: 10px;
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
                    </a>
                </li>
                <li class="menu-item active">
                    <a href="orders.php">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Orders</span>
                        <span class="menu-badge"><?php echo $stats['total_orders'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="customers.php">
                        <i class="fas fa-users"></i>
                        <span>Customers</span>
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
                <h4 class="page-title"><i class="fas fa-shopping-cart me-2 text-primary"></i>Manage Orders</h4>
            </div>
            <div class="topbar-right">
                <form method="GET" action="" class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search_top" placeholder="Search orders, customers, products..." 
                           value="<?php echo htmlspecialchars($search_query ?? ''); ?>">
                </form>
                <div class="notifications" id="notificationsBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge"><?php echo $stats['pending_orders'] ?? 0; ?></span>
                </div>
                <div class="admin-user">
                    <span><?php echo htmlspecialchars($admin['first_name']); ?></span>
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin['first_name'] . ' ' . $admin['last_name']); ?>&background=ff3366&color=fff" alt="Admin">
                </div>
            </div>
        </nav>

        <!-- Content Area -->
        <div class="content-area">
            <!-- Statistics Cards -->
            <div class="stats-section">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(255,71,87,0.1);">
                        <i class="fas fa-shopping-cart" style="color: var(--secondary);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_orders'] ?? 0; ?></h3>
                        <p>Total Orders</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(253,203,110,0.1);">
                        <i class="fas fa-clock" style="color: #e17055;"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['pending_orders'] ?? 0; ?></h3>
                        <p>Pending Orders</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(9,132,227,0.1);">
                        <i class="fas fa-cogs" style="color: var(--info);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['processing_orders'] ?? 0; ?></h3>
                        <p>Processing</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(0,184,148,0.1);">
                        <i class="fas fa-check-circle" style="color: var(--success);"></i>
                    </div>
                    <div class="stat-info">
                        <h3>TZS <?php echo number_format($stats['total_revenue'] ?? 0, 0); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
            </div>
            
            <!-- Alerts -->
            <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <!-- Filters Section -->
            <div class="filters-section">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">Order Status</label>
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="processing" <?php echo $status_filter == 'processing' ? 'selected' : ''; ?>>Processing</option>
                            <option value="delivered" <?php echo $status_filter == 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                            <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Date Filter</label>
                        <select name="date" class="form-select" onchange="this.form.submit()">
                            <option value="">All Time</option>
                            <option value="today" <?php echo $date_filter == 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="yesterday" <?php echo $date_filter == 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                            <option value="week" <?php echo $date_filter == 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $date_filter == 'month' ? 'selected' : ''; ?>>This Month</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Payment Method</label>
                        <select name="payment" class="form-select" onchange="this.form.submit()">
                            <option value="">All Methods</option>
                            <option value="cash" <?php echo $payment_filter == 'cash' ? 'selected' : ''; ?>>Cash</option>
                            <option value="card" <?php echo $payment_filter == 'card' ? 'selected' : ''; ?>>Card</option>
                            <option value="bank_transfer" <?php echo $payment_filter == 'bank_transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                            <option value="mobile_money" <?php echo $payment_filter == 'mobile_money' ? 'selected' : ''; ?>>Mobile Money</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label">Search Orders</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" placeholder="Search by order number, customer name, email or phone..." value="<?php echo htmlspecialchars($search_query); ?>">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <a href="orders.php" class="btn btn-outline-secondary w-100">Clear Filters</a>
                    </div>
                </form>
            </div>
            
            <!-- Bulk Actions Bar -->
            <div class="bulk-actions-bar" id="bulkActionsBar">
                <div>
                    <i class="fas fa-check-circle text-primary me-2"></i>
                    <span id="selectedCount">0</span> orders selected
                </div>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" id="bulkActionSelect" style="width: auto;">
                        <option value="">Bulk Actions</option>
                        <option value="mark_processing">Mark as Processing</option>
                        <option value="mark_delivered">Mark as Delivered</option>
                        <option value="mark_cancelled">Mark as Cancelled</option>
                        <option value="delete">Delete Selected</option>
                    </select>
                    <button class="btn btn-sm btn-primary" onclick="applyBulkAction()">Apply</button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="clearSelection()">Clear</button>
                </div>
            </div>
            
            <!-- Orders Container -->
            <div class="orders-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4><i class="fas fa-list-alt me-2 text-primary"></i>Order List (<?php echo count($orders); ?> orders)</h4>
                    
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" onclick="printOrders()">
                            <i class="fas fa-print me-2"></i>Print
                        </button>
                        <button class="btn btn-outline-success" onclick="exportOrders()">
                            <i class="fas fa-file-export me-2"></i>Export
                        </button>
                        <button class="btn btn-outline-warning" onclick="showBulkActions()">
                            <i class="fas fa-tasks me-2"></i>Bulk Actions
                        </button>
                    </div>
                </div>
                
                <?php if (empty($orders)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-shopping-cart fa-4x text-muted mb-3"></i>
                    <h4>No Orders Found</h4>
                    <p class="text-muted">No orders match your search criteria.</p>
                </div>
                <?php else: ?>
                <form id="bulkActionForm" method="POST">
                    <?php foreach ($orders as $order): ?>
                    <?php
                    // Get order items with product images
                    $items_sql = "SELECT oi.*, p.name as product_name, p.image as product_image 
                                 FROM order_items oi 
                                 LEFT JOIN products p ON oi.product_id = p.id 
                                 WHERE oi.order_id = ?";
                    $items_stmt = $pdo->prepare($items_sql);
                    $items_stmt->execute([$order['id']]);
                    $order_items = $items_stmt->fetchAll();
                    
                    // Get admin notes
                    $admin_notes = $order['admin_notes'] ? json_decode($order['admin_notes'], true) : [];
                    ?>
                    
                    <div class="order-card">
                        <input type="checkbox" class="order-checkbox" name="selected_orders[]" value="<?php echo $order['id']; ?>" onchange="updateSelection()">
                        
                        <div class="order-header">
                            <div>
                                <h5 class="mb-2">
                                    <strong>Order #<?php echo $order['order_number']; ?></strong>
                                    <span class="status-badge status-<?php echo $order['status']; ?> ms-2">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </h5>
                                <div class="text-muted">
                                    <i class="fas fa-calendar me-1"></i> <?php echo date('M d, Y H:i', strtotime($order['order_date'])); ?>
                                    <i class="fas fa-user ms-3 me-1"></i> <?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?>
                                    <i class="fas fa-phone ms-3 me-1"></i> <?php echo htmlspecialchars($order['customer_phone'] ?? 'N/A'); ?>
                                </div>
                            </div>
                            
                            <div class="d-flex align-items-center gap-3">
                                <div class="text-end">
                                    <h4 class="text-primary mb-1">TZS <?php echo number_format($order['total_amount'] ?? 0, 0); ?></h4>
                                    <small class="text-muted"><?php echo $order['item_count'] ?? 0; ?> items</small>
                                </div>
                                
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-cog"></i> Actions
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><h6 class="dropdown-header">Change Status</h6></li>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                            <?php foreach (['pending', 'processing', 'delivered', 'cancelled'] as $status): ?>
                                                <?php if ($status != $order['status']): ?>
                                                <li>
                                                    <button type="submit" name="update_status" value="1" class="dropdown-item" onclick="this.form.status.value='<?php echo $status; ?>'">
                                                        <i class="fas fa-<?php echo $status == 'pending' ? 'clock' : ($status == 'processing' ? 'cogs' : ($status == 'delivered' ? 'check-circle' : 'times-circle')); ?> me-2"></i>
                                                        Mark as <?php echo ucfirst($status); ?>
                                                    </button>
                                                </li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <input type="hidden" name="status">
                                        </form>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="#" onclick="showDeliveryModal(<?php echo $order['id']; ?>)">
                                            <i class="fas fa-truck me-2"></i>Update Delivery
                                        </a></li>
                                        <li><a class="dropdown-item" href="#" onclick="showNoteModal(<?php echo $order['id']; ?>)">
                                            <i class="fas fa-sticky-note me-2"></i>Add Note
                                        </a></li>
                                        <li><a class="dropdown-item text-danger" onclick="confirmDelete(<?php echo $order['id']; ?>)">
                                            <i class="fas fa-trash me-2"></i>Delete Order
                                        </a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Customer Info -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <h6><i class="fas fa-user me-2"></i>Customer Information</h6>
                                <div class="ps-4">
                                    <p class="mb-1"><strong>Name:</strong> <?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></p>
                                    <p class="mb-1"><strong>Email:</strong> <?php echo htmlspecialchars($order['customer_email'] ?? 'N/A'); ?></p>
                                    <p class="mb-1"><strong>Phone:</strong> <?php echo htmlspecialchars($order['customer_phone'] ?? 'N/A'); ?></p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h6><i class="fas fa-receipt me-2"></i>Order Information</h6>
                                <div class="ps-4">
                                    <p class="mb-1"><strong>Payment:</strong> <?php echo ucfirst(str_replace('_', ' ', $order['payment_method'] ?? 'bank_transfer')); ?></p>
                                    <p class="mb-1"><strong>Subtotal:</strong> TZS <?php echo number_format($order['subtotal'] ?? 0, 0); ?></p>
                                    <p class="mb-1"><strong>Delivery:</strong> TZS <?php echo number_format($order['delivery_fee'] ?? 0, 0); ?></p>
                                    <?php if ($order['tracking_number']): ?>
                                    <p class="mb-1"><strong>Tracking:</strong> <?php echo htmlspecialchars($order['tracking_number']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($order['delivery_date']): ?>
                                    <p class="mb-1"><strong>Delivery Date:</strong> <?php echo date('M d, Y', strtotime($order['delivery_date'])); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Quick Actions -->
                        <div class="mb-3">
                            <h6><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                            <div class="order-actions">
                                <?php foreach (['pending', 'processing', 'delivered', 'cancelled'] as $status): ?>
                                    <?php if ($status != $order['status']): ?>
                                    <form method="POST" action="" style="display: inline;">
                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo $status; ?>">
                                        <button type="submit" name="update_status" value="1" class="btn-status btn-<?php echo $status; ?>">
                                            <i class="fas fa-<?php echo $status == 'pending' ? 'clock' : ($status == 'processing' ? 'cogs' : ($status == 'delivered' ? 'check-circle' : 'times-circle')); ?>"></i>
                                            Mark as <?php echo ucfirst($status); ?>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Order Items -->
                        <div class="order-items">
                            <?php foreach ($order_items as $item): ?>
                            <div class="order-item">
                                <div class="product-image">
                                    <?php if ($item['product_image'] && file_exists('../uploads/' . $item['product_image'])): ?>
                                    <img src="../uploads/<?php echo $item['product_image']; ?>" alt="<?php echo htmlspecialchars($item['product_name']); ?>">
                                    <?php else: ?>
                                    <img src="https://images.unsplash.com/photo-1592924357228-91a4daadcfea?ixlib=rb-4.0.3&auto=format&fit=crop&w=300&q=80" alt="Product Image">
                                    <?php endif; ?>
                                </div>
                                <div class="product-info">
                                    <div class="product-name"><?php echo htmlspecialchars($item['product_name']); ?></div>
                                    <div class="product-price">
                                        <?php echo number_format($item['quantity'], 0); ?> kg × TZS <?php echo number_format($item['price'], 0); ?>
                                    </div>
                                    <div class="mt-2 text-end">
                                        <strong>TZS <?php echo number_format($item['quantity'] * $item['price'], 0); ?></strong>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Admin Notes -->
                        <?php if (!empty($admin_notes)): ?>
                        <div class="admin-notes">
                            <h6><i class="fas fa-sticky-note me-2"></i>Admin Notes</h6>
                            <?php foreach ($admin_notes as $note): ?>
                            <div class="note-item">
                                <div class="note-header">
                                    <span><?php echo htmlspecialchars($note['admin']); ?></span>
                                    <span><?php echo date('M d, H:i', strtotime($note['date'])); ?></span>
                                </div>
                                <p class="mb-0"><?php echo htmlspecialchars($note['note']); ?></p>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Receipt Preview -->
                        <?php if (!empty($order['receipt_file']) && file_exists('../uploads/receipts/' . $order['receipt_file'])): ?>
                        <div class="mt-3">
                            <h6><i class="fas fa-file-invoice me-2"></i>Payment Receipt</h6>
                            <img src="../uploads/receipts/<?php echo $order['receipt_file']; ?>" 
                                 class="receipt-preview" 
                                 onclick="viewReceipt('<?php echo $order['receipt_file']; ?>')"
                                 title="Click to view full size">
                        </div>
                        <?php endif; ?>
                        
                        <!-- Customer Notes -->
                        <?php if (!empty($order['notes'])): ?>
                        <div class="mt-3 p-3 bg-light rounded">
                            <h6><i class="fas fa-comment me-2"></i>Customer Notes</h6>
                            <p class="mb-0"><?php echo htmlspecialchars($order['notes']); ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <input type="hidden" name="bulk_action" id="bulkActionInput">
                </form>
                <?php endif; ?>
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
                        $recent_orders_sql = "SELECT o.*, c.name as customer_name FROM orders o LEFT JOIN customers c ON o.customer_id = c.id ORDER BY o.order_date DESC LIMIT 5";
                        $recent_orders_stmt = $pdo->query($recent_orders_sql);
                        $recent_orders = $recent_orders_stmt->fetchAll();
                        ?>
                        <?php foreach ($recent_orders as $order): ?>
                        <a href="orders.php?search=#<?php echo $order['order_number']; ?>" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">New Order #<?php echo $order['order_number']; ?></h6>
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
    
    <!-- Receipt Modal -->
    <div class="modal fade" id="receiptModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Payment Receipt</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="receiptImage" src="" alt="Receipt" class="img-fluid">
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delivery Modal -->
    <div class="modal fade" id="deliveryModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Delivery Information</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="order_id" id="deliveryOrderId">
                        <div class="mb-3">
                            <label for="delivery_date" class="form-label">Delivery Date</label>
                            <input type="date" class="form-control" id="delivery_date" name="delivery_date" required>
                        </div>
                        <div class="mb-3">
                            <label for="tracking_number" class="form-label">Tracking Number</label>
                            <input type="text" class="form-control" id="tracking_number" name="tracking_number" placeholder="Enter tracking number">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_delivery" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Note Modal -->
    <div class="modal fade" id="noteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Admin Note</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="order_id" id="noteOrderId">
                        <div class="mb-3">
                            <label for="admin_note" class="form-label">Note</label>
                            <textarea class="form-control" id="admin_note" name="admin_note" rows="4" required placeholder="Enter your note here..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_note" class="btn btn-primary">Add Note</button>
                    </div>
                </form>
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
            
            // Update footer date time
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
        
        // View receipt
        function viewReceipt(filename) {
            document.getElementById('receiptImage').src = '../uploads/receipts/' + filename;
            const modal = new bootstrap.Modal(document.getElementById('receiptModal'));
            modal.show();
        }
        
        // Show delivery modal
        function showDeliveryModal(orderId) {
            document.getElementById('deliveryOrderId').value = orderId;
            // Set today's date as default
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('delivery_date').value = today;
            document.getElementById('delivery_date').min = today;
            
            const modal = new bootstrap.Modal(document.getElementById('deliveryModal'));
            modal.show();
        }
        
        // Show note modal
        function showNoteModal(orderId) {
            document.getElementById('noteOrderId').value = orderId;
            const modal = new bootstrap.Modal(document.getElementById('noteModal'));
            modal.show();
        }
        
        // Confirm delete
        function confirmDelete(orderId) {
            if (confirm('Are you sure you want to delete this order? This action cannot be undone.')) {
                window.location.href = 'orders.php?delete=' + orderId;
            }
        }
        
        // Bulk actions
        let selectedOrders = new Set();
        
        function updateSelection() {
            const checkboxes = document.querySelectorAll('.order-checkbox:checked');
            selectedOrders = new Set(Array.from(checkboxes).map(cb => cb.value));
            
            const bulkActionsBar = document.getElementById('bulkActionsBar');
            const selectedCount = document.getElementById('selectedCount');
            
            selectedCount.textContent = selectedOrders.size;
            
            if (selectedOrders.size > 0) {
                bulkActionsBar.classList.add('show');
            } else {
                bulkActionsBar.classList.remove('show');
            }
        }
        
        function showBulkActions() {
            const checkboxes = document.querySelectorAll('.order-checkbox');
            checkboxes.forEach(cb => {
                cb.style.display = cb.style.display === 'none' ? 'block' : 'none';
                if (cb.style.display === 'block') {
                    cb.checked = false;
                }
            });
            updateSelection();
        }
        
        function clearSelection() {
            const checkboxes = document.querySelectorAll('.order-checkbox');
            checkboxes.forEach(cb => cb.checked = false);
            updateSelection();
        }
        
        function applyBulkAction() {
            const action = document.getElementById('bulkActionSelect').value;
            if (!action) {
                alert('Please select an action.');
                return;
            }
            
            if (selectedOrders.size === 0) {
                alert('Please select at least one order.');
                return;
            }
            
            if (action === 'delete') {
                if (!confirm(`Are you sure you want to delete ${selectedOrders.size} order(s)? This action cannot be undone.`)) {
                    return;
                }
            }
            
            // Add selected orders to form
            const form = document.getElementById('bulkActionForm');
            const checkboxes = document.querySelectorAll('.order-checkbox');
            checkboxes.forEach(cb => {
                if (!selectedOrders.has(cb.value)) {
                    cb.remove();
                }
            });
            
            document.getElementById('bulkActionInput').value = action;
            form.submit();
        }
        
        // Print orders
        function printOrders() {
            window.print();
        }
        
        // Export orders
        function exportOrders() {
            const params = new URLSearchParams(window.location.search);
            alert('Orders would be exported as CSV. In production, use: window.location.href = "export_orders.php?" + params.toString()');
        }
        
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            // Ctrl+F to focus search
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
            }
            
            // Esc to close modals
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(modal => {
                    bootstrap.Modal.getInstance(modal).hide();
                });
            }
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
        
        // Search functionality
        const searchForm = document.querySelector('.search-box form');
        if (searchForm) {
            const searchInput = searchForm.querySelector('input[name="search_top"]');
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
    </script>
</body>
</html>