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
$category_filter = isset($_GET['category']) ? clean_input($_GET['category']) : '';
$stock_filter = isset($_GET['stock']) ? clean_input($_GET['stock']) : '';

// Build query with filters
$sql = "SELECT * FROM products WHERE 1=1";
$params = [];

if (!empty($search_query)) {
    $sql .= " AND (name LIKE ? OR description LIKE ? OR category LIKE ? OR origin LIKE ?)";
    $search_param = "%{$search_query}%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($category_filter)) {
    $sql .= " AND category = ?";
    $params[] = $category_filter;
}

if (!empty($stock_filter)) {
    if ($stock_filter === 'in_stock') {
        $sql .= " AND stock > 0";
    } elseif ($stock_filter === 'out_of_stock') {
        $sql .= " AND stock = 0";
    } elseif ($stock_filter === 'low_stock') {
        $sql .= " AND stock > 0 AND stock <= 50";
    }
}

$sql .= " ORDER BY created_at DESC";

// Get products
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=products_' . date('Y-m-d_H-i') . '.csv');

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
?>