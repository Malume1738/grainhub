<?php
require_once '../config.php';
require_once '../functions.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    header("Location: index.php");
    exit();
}

// Get report type and date range
$report_type = isset($_GET['type']) ? $_GET['type'] : 'sales';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$group_by = isset($_GET['group_by']) ? $_GET['group_by'] : 'daily';

// Validate dates
if (strtotime($start_date) > strtotime($end_date)) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=report_' . $report_type . '_' . date('Y-m-d_H-i') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));

switch ($report_type) {
    case 'sales':
        export_sales_report($pdo, $output, $start_date, $end_date, $group_by);
        break;
    case 'products':
        export_products_report($pdo, $output, $start_date, $end_date);
        break;
    case 'customers':
        export_customers_report($pdo, $output, $start_date, $end_date);
        break;
    case 'orders':
        export_orders_report($pdo, $output, $start_date, $end_date);
        break;
    default:
        export_sales_report($pdo, $output, $start_date, $end_date, $group_by);
}

fclose($output);
exit();

// Function to export sales report
function export_sales_report($pdo, $output, $start_date, $end_date, $group_by) {
    if ($group_by === 'daily') {
        $sql = "SELECT 
                    DATE(o.order_date) as date,
                    COUNT(DISTINCT o.id) as order_count,
                    COUNT(oi.id) as item_count,
                    SUM(oi.quantity) as total_quantity,
                    SUM(oi.quantity * oi.price) as total_revenue,
                    AVG(oi.quantity * oi.price) as avg_order_value
                FROM orders o
                JOIN order_items oi ON o.id = oi.order_id
                WHERE o.status = 'delivered' 
                AND DATE(o.order_date) BETWEEN ? AND ?
                GROUP BY DATE(o.order_date)
                ORDER BY DATE(o.order_date)";
        
        $params = [$start_date, $end_date];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();
        
        $headers = [
            'Date',
            'Orders',
            'Items Sold',
            'Total Quantity (kg)',
            'Total Revenue (TZS)',
            'Average Order Value (TZS)'
        ];
        fputcsv($output, $headers);
        
        foreach ($data as $row) {
            $csv_row = [
                $row['date'],
                $row['order_count'],
                $row['item_count'],
                number_format($row['total_quantity'], 2),
                number_format($row['total_revenue'], 2),
                number_format($row['avg_order_value'], 2)
            ];
            fputcsv($output, $csv_row);
        }
        
        // Add summary
        fputcsv($output, []);
        fputcsv($output, ['SUMMARY']);
        
        $summary_sql = "SELECT 
                            COUNT(DISTINCT o.id) as total_orders,
                            COUNT(oi.id) as total_items,
                            SUM(oi.quantity) as total_quantity,
                            SUM(oi.quantity * oi.price) as total_revenue,
                            AVG(oi.quantity * oi.price) as overall_avg_order_value
                        FROM orders o
                        JOIN order_items oi ON o.id = oi.order_id
                        WHERE o.status = 'delivered' 
                        AND DATE(o.order_date) BETWEEN ? AND ?";
        
        $stmt = $pdo->prepare($summary_sql);
        $stmt->execute([$start_date, $end_date]);
        $summary = $stmt->fetch();
        
        $summary_headers = ['Metric', 'Value'];
        fputcsv($output, $summary_headers);
        
        $summary_data = [
            ['Total Orders', $summary['total_orders']],
            ['Total Items Sold', $summary['total_items']],
            ['Total Quantity (kg)', number_format($summary['total_quantity'], 2)],
            ['Total Revenue (TZS)', number_format($summary['total_revenue'], 2)],
            ['Average Order Value (TZS)', number_format($summary['overall_avg_order_value'], 2)],
            ['Date Range', $start_date . ' to ' . $end_date]
        ];
        
        foreach ($summary_data as $row) {
            fputcsv($output, $row);
        }
        
    } elseif ($group_by === 'monthly') {
        $sql = "SELECT 
                    DATE_FORMAT(o.order_date, '%Y-%m') as month,
                    COUNT(DISTINCT o.id) as order_count,
                    COUNT(oi.id) as item_count,
                    SUM(oi.quantity) as total_quantity,
                    SUM(oi.quantity * oi.price) as total_revenue,
                    AVG(oi.quantity * oi.price) as avg_order_value
                FROM orders o
                JOIN order_items oi ON o.id = oi.order_id
                WHERE o.status = 'delivered' 
                AND DATE(o.order_date) BETWEEN ? AND ?
                GROUP BY DATE_FORMAT(o.order_date, '%Y-%m')
                ORDER BY DATE_FORMAT(o.order_date, '%Y-%m')";
        
        $params = [$start_date, $end_date];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();
        
        $headers = [
            'Month',
            'Orders',
            'Items Sold',
            'Total Quantity (kg)',
            'Total Revenue (TZS)',
            'Average Order Value (TZS)'
        ];
        fputcsv($output, $headers);
        
        foreach ($data as $row) {
            $csv_row = [
                $row['month'],
                $row['order_count'],
                $row['item_count'],
                number_format($row['total_quantity'], 2),
                number_format($row['total_revenue'], 2),
                number_format($row['avg_order_value'], 2)
            ];
            fputcsv($output, $csv_row);
        }
    }
}

// Function to export products report
function export_products_report($pdo, $output, $start_date, $end_date) {
    $sql = "SELECT 
                p.id,
                p.name,
                p.category,
                p.price,
                COALESCE(SUM(oi.quantity), 0) as total_sold,
                COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue,
                p.stock,
                p.status
            FROM products p
            LEFT JOIN order_items oi ON p.id = oi.product_id
            LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered' 
                AND DATE(o.order_date) BETWEEN ? AND ?
            GROUP BY p.id
            ORDER BY total_revenue DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    $data = $stmt->fetchAll();
    
    $headers = [
        'Product ID',
        'Product Name',
        'Category',
        'Price (TZS/kg)',
        'Quantity Sold (kg)',
        'Revenue Generated (TZS)',
        'Current Stock (kg)',
        'Status',
        'Stock Status'
    ];
    fputcsv($output, $headers);
    
    foreach ($data as $row) {
        $stock_status = 'In Stock';
        if ($row['stock'] == 0) {
            $stock_status = 'Out of Stock';
        } elseif ($row['stock'] <= 50) {
            $stock_status = 'Low Stock';
        }
        
        $csv_row = [
            $row['id'],
            $row['name'],
            $row['category'],
            number_format($row['price'], 2),
            number_format($row['total_sold'], 2),
            number_format($row['total_revenue'], 2),
            number_format($row['stock'], 2),
            ucfirst($row['status']),
            $stock_status
        ];
        fputcsv($output, $csv_row);
    }
}

// Function to export customers report
function export_customers_report($pdo, $output, $start_date, $end_date) {
    $sql = "SELECT 
                c.id,
                c.name,
                c.email,
                c.phone,
                c.region,
                COUNT(o.id) as order_count,
                COALESCE(SUM(o.total_amount), 0) as total_spent,
                MIN(o.order_date) as first_order_date,
                MAX(o.order_date) as last_order_date
            FROM customers c
            LEFT JOIN orders o ON c.id = o.customer_id 
                AND o.status = 'delivered' 
                AND DATE(o.order_date) BETWEEN ? AND ?
            GROUP BY c.id
            ORDER BY total_spent DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    $data = $stmt->fetchAll();
    
    $headers = [
        'Customer ID',
        'Name',
        'Email',
        'Phone',
        'Region',
        'Orders',
        'Total Spent (TZS)',
        'Average Order Value (TZS)',
        'First Order Date',
        'Last Order Date',
        'Customer Type'
    ];
    fputcsv($output, $headers);
    
    foreach ($data as $row) {
        $avg_order_value = $row['order_count'] > 0 ? $row['total_spent'] / $row['order_count'] : 0;
        
        $customer_type = 'Regular';
        if ($row['total_spent'] > 500000) {
            $customer_type = 'VIP';
        } elseif ($row['order_count'] == 0) {
            $customer_type = 'New';
        } elseif ($row['last_order_date']) {
            $days_since_last = floor((time() - strtotime($row['last_order_date'])) / (60 * 60 * 24));
            if ($days_since_last > 90) {
                $customer_type = 'Inactive';
            } elseif ($days_since_last <= 30) {
                $customer_type = 'Active';
            }
        }
        
        $csv_row = [
            $row['id'],
            $row['name'],
            $row['email'],
            $row['phone'],
            $row['region'] ?? 'N/A',
            $row['order_count'],
            number_format($row['total_spent'], 2),
            number_format($avg_order_value, 2),
            $row['first_order_date'] ? date('Y-m-d', strtotime($row['first_order_date'])) : 'No orders',
            $row['last_order_date'] ? date('Y-m-d', strtotime($row['last_order_date'])) : 'No orders',
            $customer_type
        ];
        fputcsv($output, $csv_row);
    }
}

// Function to export orders report
function export_orders_report($pdo, $output, $start_date, $end_date) {
    $sql = "SELECT 
                o.id,
                o.order_number,
                o.order_date,
                c.name as customer_name,
                o.payment_method,
                o.subtotal,
                o.delivery_fee,
                o.total_amount,
                o.status,
                COUNT(oi.id) as item_count,
                SUM(oi.quantity) as total_quantity
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            LEFT JOIN order_items oi ON o.id = oi.order_id
            WHERE DATE(o.order_date) BETWEEN ? AND ?
            GROUP BY o.id
            ORDER BY o.order_date DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    $data = $stmt->fetchAll();
    
    $headers = [
        'Order ID',
        'Order Number',
        'Order Date',
        'Customer Name',
        'Payment Method',
        'Subtotal (TZS)',
        'Delivery Fee (TZS)',
        'Total Amount (TZS)',
        'Status',
        'Item Count',
        'Total Quantity (kg)',
        'Average Item Value (TZS)'
    ];
    fputcsv($output, $headers);
    
    foreach ($data as $row) {
        $avg_item_value = $row['item_count'] > 0 ? $row['total_amount'] / $row['item_count'] : 0;
        
        $csv_row = [
            $row['id'],
            $row['order_number'],
            date('Y-m-d H:i:s', strtotime($row['order_date'])),
            $row['customer_name'] ?? 'Guest',
            ucwords(str_replace('_', ' ', $row['payment_method'])),
            number_format($row['subtotal'], 2),
            number_format($row['delivery_fee'], 2),
            number_format($row['total_amount'], 2),
            ucfirst($row['status']),
            $row['item_count'],
            number_format($row['total_quantity'], 2),
            number_format($avg_item_value, 2)
        ];
        fputcsv($output, $csv_row);
    }
    
    // Add summary by status
    fputcsv($output, []);
    fputcsv($output, ['ORDERS BY STATUS']);
    
    $status_sql = "SELECT 
                    status,
                    COUNT(*) as order_count,
                    SUM(total_amount) as total_amount
                FROM orders
                WHERE DATE(order_date) BETWEEN ? AND ?
                GROUP BY status";
    
    $stmt = $pdo->prepare($status_sql);
    $stmt->execute([$start_date, $end_date]);
    $status_data = $stmt->fetchAll();
    
    $status_headers = ['Status', 'Order Count', 'Total Amount (TZS)'];
    fputcsv($output, $status_headers);
    
    foreach ($status_data as $row) {
        $status_row = [
            ucfirst($row['status']),
            $row['order_count'],
            number_format($row['total_amount'], 2)
        ];
        fputcsv($output, $status_row);
    }
}
?>