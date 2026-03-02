<?php
require_once '../config.php';
require_once '../functions.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    header("Location: index.php");
    exit();
}

// Get filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$search_query = isset($_GET['search']) ? clean_input($_GET['search']) : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : '';
$payment_filter = isset($_GET['payment']) ? $_GET['payment'] : '';

// Build query with filters
$sql = "SELECT o.*, c.name as customer_name, c.email as customer_email, c.phone as customer_phone,
               c.address as customer_address, c.city as customer_city, c.region as customer_region,
               COUNT(oi.id) as item_count, SUM(oi.quantity * oi.price) as total_amount
        FROM orders o
        LEFT JOIN customers c ON o.customer_id = c.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        WHERE 1=1";
        
$params = [];

if ($status_filter) {
    $sql .= " AND o.status = ?";
    $params[] = $status_filter;
}

if ($search_query) {
    $sql .= " AND (o.order_number LIKE ? OR c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($date_filter) {
    $today = date('Y-m-d');
    if ($date_filter === 'today') {
        $sql .= " AND DATE(o.order_date) = ?";
        $params[] = $today;
    } elseif ($date_filter === 'week') {
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $sql .= " AND DATE(o.order_date) >= ?";
        $params[] = $week_start;
    } elseif ($date_filter === 'month') {
        $month_start = date('Y-m-01');
        $sql .= " AND DATE(o.order_date) >= ?";
        $params[] = $month_start;
    } elseif ($date_filter === 'yesterday') {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $sql .= " AND DATE(o.order_date) = ?";
        $params[] = $yesterday;
    }
}

if ($payment_filter) {
    $sql .= " AND o.payment_method = ?";
    $params[] = $payment_filter;
}

$sql .= " GROUP BY o.id ORDER BY o.order_date DESC";

// Get orders
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Get order items for each order
$order_items_data = [];
foreach ($orders as $order) {
    $items_sql = "SELECT oi.*, p.name as product_name 
                  FROM order_items oi 
                  LEFT JOIN products p ON oi.product_id = p.id 
                  WHERE oi.order_id = ?";
    $items_stmt = $pdo->prepare($items_sql);
    $items_stmt->execute([$order['id']]);
    $order_items_data[$order['id']] = $items_stmt->fetchAll();
}

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=orders_' . date('Y-m-d_H-i') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));

// CSV headers - Main order information
$headers = [
    'Order ID',
    'Order Number',
    'Order Date',
    'Customer Name',
    'Customer Email',
    'Customer Phone',
    'Customer Address',
    'Customer City',
    'Customer Region',
    'Payment Method',
    'Subtotal (TZS)',
    'Delivery Fee (TZS)',
    'Total Amount (TZS)',
    'Status',
    'Tracking Number',
    'Delivery Date',
    'Customer Notes',
    'Receipt File',
    'Created Date'
];
fputcsv($output, $headers);

// Add order data rows
foreach ($orders as $order) {
    $row = [
        $order['id'],
        $order['order_number'],
        date('Y-m-d H:i:s', strtotime($order['order_date'])),
        $order['customer_name'] ?? 'Guest',
        $order['customer_email'] ?? 'N/A',
        $order['customer_phone'] ?? 'N/A',
        $order['customer_address'] ?? 'N/A',
        $order['customer_city'] ?? 'N/A',
        $order['customer_region'] ?? 'N/A',
        ucwords(str_replace('_', ' ', $order['payment_method'])),
        number_format($order['subtotal'], 2),
        number_format($order['delivery_fee'], 2),
        number_format($order['total_amount'], 2),
        ucfirst($order['status']),
        $order['tracking_number'] ?? '',
        $order['delivery_date'] ? date('Y-m-d', strtotime($order['delivery_date'])) : '',
        $order['notes'] ?? '',
        $order['receipt_file'] ?? '',
        date('Y-m-d H:i:s', strtotime($order['created_at']))
    ];
    fputcsv($output, $row);
}

// Add separator
fputcsv($output, []);
fputcsv($output, ['ORDER ITEMS DETAILS']);
fputcsv($output, []);

// Order items headers
$item_headers = [
    'Order ID',
    'Product Name',
    'Quantity (kg)',
    'Price per kg (TZS)',
    'Item Total (TZS)'
];
fputcsv($output, $item_headers);

// Add order items data
foreach ($orders as $order) {
    $items = $order_items_data[$order['id']] ?? [];
    foreach ($items as $item) {
        $item_row = [
            $order['id'],
            $item['product_name'],
            number_format($item['quantity'], 2),
            number_format($item['price'], 2),
            number_format($item['quantity'] * $item['price'], 2)
        ];
        fputcsv($output, $item_row);
    }
}

fclose($output);
exit();
?>