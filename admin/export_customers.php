<?php
require_once '../config.php';
require_once '../functions.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    header("Location: index.php");
    exit();
}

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

if ($search_query) {
    $sql .= " AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.address LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($region_filter) {
    $sql .= " AND c.region = ?";
    $params[] = $region_filter;
}

if ($date_filter) {
    $today = date('Y-m-d');
    if ($date_filter === 'today') {
        $sql .= " AND DATE(c.created_at) = ?";
        $params[] = $today;
    } elseif ($date_filter === 'week') {
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $week_start;
    } elseif ($date_filter === 'month') {
        $month_start = date('Y-m-01');
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $month_start;
    } elseif ($date_filter === 'year') {
        $year_start = date('Y-01-01');
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $year_start;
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

// Get order details for each customer
$customer_orders_data = [];
foreach ($customers as $customer) {
    $orders_sql = "SELECT o.id, o.order_number, o.order_date, o.total_amount, o.status 
                   FROM orders o 
                   WHERE o.customer_id = ? 
                   ORDER BY o.order_date DESC 
                   LIMIT 10";
    $orders_stmt = $pdo->prepare($orders_sql);
    $orders_stmt->execute([$customer['id']]);
    $customer_orders_data[$customer['id']] = $orders_stmt->fetchAll();
}

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=customers_' . date('Y-m-d_H-i') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));

// CSV headers - Customer information
$headers = [
    'Customer ID',
    'Name',
    'Email',
    'Phone',
    'Address',
    'City',
    'Region',
    'Total Orders',
    'Total Spent (TZS)',
    'Average Order Value (TZS)',
    'First Order Date',
    'Last Order Date',
    'Days Since Last Order',
    'Customer Type',
    'Registration Date',
    'Last Updated'
];
fputcsv($output, $headers);

// Add customer data rows
foreach ($customers as $customer) {
    $total_spent = $customer['total_spent'] ?? 0;
    $order_count = $customer['order_count'] ?? 0;
    $avg_order_value = $order_count > 0 ? $total_spent / $order_count : 0;
    
    $last_order_date = $customer['last_order_date'] ? strtotime($customer['last_order_date']) : null;
    $days_since_last_order = $last_order_date ? floor((time() - $last_order_date) / (60 * 60 * 24)) : 'Never ordered';
    
    // Determine customer type
    $customer_type = 'Regular';
    if ($total_spent > 500000) {
        $customer_type = 'VIP';
    } elseif ($days_since_last_order !== 'Never ordered' && $days_since_last_order <= 30) {
        $customer_type = 'Active';
    } elseif ($days_since_last_order !== 'Never ordered' && $days_since_last_order > 90) {
        $customer_type = 'Inactive';
    } elseif ($order_count == 0 && strtotime($customer['created_at']) > strtotime('-7 days')) {
        $customer_type = 'New';
    }
    
    $row = [
        $customer['id'],
        $customer['name'],
        $customer['email'],
        $customer['phone'],
        $customer['address'],
        $customer['city'] ?? 'N/A',
        $customer['region'] ?? 'N/A',
        $order_count,
        number_format($total_spent, 2),
        number_format($avg_order_value, 2),
        $customer['first_order_date'] ? date('Y-m-d', strtotime($customer['first_order_date'])) : 'No orders yet',
        $customer['last_order_date'] ? date('Y-m-d', strtotime($customer['last_order_date'])) : 'No orders yet',
        $days_since_last_order,
        $customer_type,
        date('Y-m-d H:i:s', strtotime($customer['created_at'])),
        $customer['updated_at'] ? date('Y-m-d H:i:s', strtotime($customer['updated_at'])) : 'Never'
    ];
    fputcsv($output, $row);
}

// Add separator
fputcsv($output, []);
fputcsv($output, ['RECENT ORDERS BY CUSTOMER']);
fputcsv($output, []);

// Recent orders headers
$order_headers = [
    'Customer ID',
    'Customer Name',
    'Order ID',
    'Order Number',
    'Order Date',
    'Order Amount (TZS)',
    'Order Status'
];
fputcsv($output, $order_headers);

// Add recent orders data
foreach ($customers as $customer) {
    $orders = $customer_orders_data[$customer['id']] ?? [];
    foreach ($orders as $order) {
        $order_row = [
            $customer['id'],
            $customer['name'],
            $order['id'],
            $order['order_number'],
            date('Y-m-d H:i:s', strtotime($order['order_date'])),
            number_format($order['total_amount'], 2),
            ucfirst($order['status'])
        ];
        fputcsv($output, $order_row);
    }
}

fclose($output);
exit();
?>