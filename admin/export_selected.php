<?php
require_once '../config.php';
require_once '../functions.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    header("Location: index.php");
    exit();
}

// Get export type and selected IDs
$export_type = isset($_GET['type']) ? $_GET['type'] : '';
$selected_ids = isset($_GET['ids']) ? explode(',', $_GET['ids']) : [];

if (empty($export_type) || empty($selected_ids)) {
    die('Invalid export request');
}

// Validate IDs are numeric
$valid_ids = array_filter($selected_ids, 'is_numeric');

if (empty($valid_ids)) {
    die('No valid IDs provided');
}

// Create placeholders for SQL query
$placeholders = str_repeat('?,', count($valid_ids) - 1) . '?';

switch ($export_type) {
    case 'products':
        export_selected_products($pdo, $valid_ids, $placeholders);
        break;
    case 'orders':
        export_selected_orders($pdo, $valid_ids, $placeholders);
        break;
    case 'customers':
        export_selected_customers($pdo, $valid_ids, $placeholders);
        break;
    default:
        die('Invalid export type');
}

// Function to export selected products
function export_selected_products($pdo, $ids, $placeholders) {
    $sql = "SELECT * FROM products WHERE id IN ($placeholders) ORDER BY id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);
    $products = $stmt->fetchAll();
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=selected_products_' . date('Y-m-d_H-i') . '.csv');
    
    // Create output stream
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel compatibility
    fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
    
    // CSV headers
    $headers = [
        'ID',
        'Product Name',
        'Description',
        'Category',
        'Price (TZS)',
        'Stock (kg)',
        'Origin',
        'Featured',
        'Status',
        'Created Date',
        'Last Updated'
    ];
    fputcsv($output, $headers);
    
    // Add data rows
    foreach ($products as $product) {
        $row = [
            $product['id'],
            $product['name'],
            $product['description'],
            $product['category'],
            number_format($product['price'], 2),
            number_format($product['stock'], 2),
            $product['origin'],
            $product['featured'] ? 'Yes' : 'No',
            ucfirst($product['status']),
            date('Y-m-d H:i:s', strtotime($product['created_at'])),
            $product['updated_at'] ? date('Y-m-d H:i:s', strtotime($product['updated_at'])) : 'Never'
        ];
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit();
}

// Function to export selected orders
function export_selected_orders($pdo, $ids, $placeholders) {
    $sql = "SELECT o.*, c.name as customer_name, c.email as customer_email, c.phone as customer_phone,
                   c.address as customer_address, c.city as customer_city, c.region as customer_region,
                   COUNT(oi.id) as item_count, SUM(oi.quantity * oi.price) as total_amount
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            LEFT JOIN order_items oi ON o.id = oi.order_id
            WHERE o.id IN ($placeholders)
            GROUP BY o.id
            ORDER BY o.order_date DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);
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
    header('Content-Disposition: attachment; filename=selected_orders_' . date('Y-m-d_H-i') . '.csv');
    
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
}

// Function to export selected customers
function export_selected_customers($pdo, $ids, $placeholders) {
    $sql = "SELECT c.*, 
                   COUNT(o.id) as order_count,
                   SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as total_spent,
                   MAX(o.order_date) as last_order_date,
                   MIN(o.order_date) as first_order_date
            FROM customers c
            LEFT JOIN orders o ON c.id = o.customer_id
            WHERE c.id IN ($placeholders)
            GROUP BY c.id
            ORDER BY c.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);
    $customers = $stmt->fetchAll();
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=selected_customers_' . date('Y-m-d_H-i') . '.csv');
    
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
        } elseif ($order_count == 0) {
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
    
    fclose($output);
    exit();
}
?>