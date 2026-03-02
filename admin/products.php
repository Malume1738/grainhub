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

// Initialize variables
$error = '';
$success = '';
$edit_product = null;
$search_query = '';
$category_filter = '';
$stock_filter = '';

// Handle search and filter
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $search_query = clean_input($_GET['search'] ?? '');
    $category_filter = clean_input($_GET['category'] ?? '');
    $stock_filter = clean_input($_GET['stock'] ?? '');
    $sort_by = clean_input($_GET['sort'] ?? 'newest');
    
    // Edit product
    if (isset($_GET['edit'])) {
        $id = intval($_GET['edit']);
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $edit_product = $stmt->fetch();
    }
    
    // Delete product
    if (isset($_GET['delete'])) {
        $id = intval($_GET['delete']);
        
        // Get product image
        $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        
        if ($product) {
            // Delete image file if exists
            if ($product['image'] && file_exists('../uploads/' . $product['image'])) {
                unlink('../uploads/' . $product['image']);
            }
            
            // Delete product from database
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            if ($stmt->execute([$id])) {
                $_SESSION['success'] = "Product deleted successfully!";
                header("Location: products.php");
                exit();
            } else {
                $error = "Failed to delete product.";
            }
        }
    }
    
    // Toggle featured status
    if (isset($_GET['toggle_featured'])) {
        $id = intval($_GET['toggle_featured']);
        
        $stmt = $pdo->prepare("UPDATE products SET featured = NOT featured, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$id])) {
            $_SESSION['success'] = "Featured status updated!";
            header("Location: products.php");
            exit();
        } else {
            $error = "Failed to update featured status.";
        }
    }
    
    // Toggle status
    if (isset($_GET['toggle_status'])) {
        $id = intval($_GET['toggle_status']);
        
        $stmt = $pdo->prepare("UPDATE products SET status = CASE WHEN status = 'active' THEN 'inactive' ELSE 'active' END, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$id])) {
            $_SESSION['success'] = "Status updated!";
            header("Location: products.php");
            exit();
        } else {
            $error = "Failed to update status.";
        }
    }
    
    // Update stock
    if (isset($_GET['update_stock']) && isset($_GET['stock_amount'])) {
        $id = intval($_GET['update_stock']);
        $stock_amount = intval($_GET['stock_amount']);
        
        $stmt = $pdo->prepare("UPDATE products SET stock = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$stock_amount, $id])) {
            $_SESSION['success'] = "Stock updated successfully!";
            header("Location: products.php");
            exit();
        } else {
            $error = "Failed to update stock.";
        }
    }
}

// Handle form submission for add/edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'] ?? 0;
    $name = clean_input($_POST['name']);
    $description = clean_input($_POST['description']);
    $category = clean_input($_POST['category']);
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    $origin = clean_input($_POST['origin']);
    $featured = isset($_POST['featured']) ? 1 : 0;
    $status = clean_input($_POST['status']) ?? 'active';
    
    // Image handling
    $image = $_POST['existing_image'] ?? '';
    
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $upload_result = upload_image($_FILES['image'], '../uploads/');
        
        if ($upload_result['success']) {
            // Delete old image if exists
            if (!empty($_POST['existing_image']) && file_exists('../uploads/' . $_POST['existing_image'])) {
                unlink('../uploads/' . $_POST['existing_image']);
            }
            $image = $upload_result['filename'];
        } else {
            $error = $upload_result['error'];
        }
    }
    
    // Validation
    if (empty($name)) {
        $error = "Product name is required.";
    } elseif (empty($category)) {
        $error = "Category is required.";
    } elseif ($price <= 0) {
        $error = "Price must be greater than 0.";
    } elseif ($stock < 0) {
        $error = "Stock cannot be negative.";
    }
    
    if (empty($error)) {
        if ($id > 0) {
            // Update existing product
            $stmt = $pdo->prepare("UPDATE products SET name = ?, description = ?, category = ?, price = ?, stock = ?, image = ?, origin = ?, featured = ?, status = ?, updated_at = NOW() WHERE id = ?");
            
            if ($stmt->execute([$name, $description, $category, $price, $stock, $image, $origin, $featured, $status, $id])) {
                $_SESSION['success'] = "Product updated successfully!";
                header("Location: products.php");
                exit();
            } else {
                $error = "Failed to update product.";
            }
        } else {
            // Add new product
            $stmt = $pdo->prepare("INSERT INTO products (name, description, category, price, stock, image, origin, featured, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            if ($stmt->execute([$name, $description, $category, $price, $stock, $image, $origin, $featured, $status])) {
                $_SESSION['success'] = "Product added successfully!";
                header("Location: products.php");
                exit();
            } else {
                $error = "Failed to add product.";
            }
        }
    }
}

// Get statistics for sidebar
$stats_stmt = $pdo->query("SELECT COUNT(*) as total FROM products");
$total_products = $stats_stmt->fetch()['total'] ?? 0;

// Get statistics for dashboard cards
$stats_stmt = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END) as in_stock,
        SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) as out_of_stock,
        SUM(CASE WHEN stock > 0 AND stock <= 50 THEN 1 ELSE 0 END) as low_stock,
        SUM(CASE WHEN featured = 1 THEN 1 ELSE 0 END) as featured
    FROM products
");
$stats = $stats_stmt->fetch();

// Build query for products list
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

// Sorting
switch ($_GET['sort'] ?? 'newest') {
    case 'name_asc':
        $sql .= " ORDER BY name ASC";
        break;
    case 'name_desc':
        $sql .= " ORDER BY name DESC";
        break;
    case 'price_asc':
        $sql .= " ORDER BY price ASC";
        break;
    case 'price_desc':
        $sql .= " ORDER BY price DESC";
        break;
    case 'stock_asc':
        $sql .= " ORDER BY stock ASC";
        break;
    case 'stock_desc':
        $sql .= " ORDER BY stock DESC";
        break;
    case 'featured':
        $sql .= " ORDER BY featured DESC, created_at DESC";
        break;
    default:
        $sql .= " ORDER BY created_at DESC";
}

// Get total count
$count_sql = str_replace("*", "COUNT(*) as total", $sql);
$count_sql = preg_replace('/ORDER BY.*$/', '', $count_sql);
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_filtered_products = $stmt->fetch()['total'];

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;
$total_pages = ceil($total_filtered_products / $limit);

// Add pagination to main query
$sql .= " LIMIT " . intval($limit) . " OFFSET " . intval($offset);

// Get products
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get categories for filter
$stmt = $pdo->query("SELECT DISTINCT category FROM products ORDER BY category");
$categories = $stmt->fetchAll();

// Get recent activities for sidebar
$activities = [];

// Recent product activities
$stmt = $pdo->query("
    SELECT id, name, created_at, updated_at 
    FROM products 
    ORDER BY updated_at DESC 
    LIMIT 3
");
$recent_products = $stmt->fetchAll();

foreach ($recent_products as $product) {
    $activities[] = [
        'type' => 'product',
        'icon' => 'fas fa-shopping-bag',
        'color' => 'var(--secondary)',
        'title' => 'Product ' . ($product['created_at'] == $product['updated_at'] ? 'Added' : 'Updated'),
        'description' => $product['name'],
        'time' => $product['updated_at']
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products | GrainHub Admin</title>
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
        
        /* Alerts */
        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 20px;
            padding: 15px 20px;
        }
        
        .alert-success {
            background: rgba(0, 184, 148, 0.1);
            border-left: 4px solid var(--success);
            color: var(--success);
        }
        
        .alert-danger {
            background: rgba(214, 48, 49, 0.1);
            border-left: 4px solid var(--danger);
            color: var(--danger);
        }
        
        .alert-dismissible .btn-close {
            padding: 1rem 1rem;
        }
        
        /* Product Form */
        .product-form-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        .image-preview-container {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .image-preview {
            width: 200px;
            height: 200px;
            border: 2px dashed var(--light-gray);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin: 0 auto 15px;
            background: #f8f9fa;
            position: relative;
        }
        
        .image-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        
        /* Products Container */
        .products-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }
        
        .product-image-cell {
            width: 60px;
        }
        
        .product-image-cell img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--light-gray);
        }
        
        .stock-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .stock-in {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .stock-low {
            background: rgba(253, 203, 110, 0.1);
            color: #e17055;
        }
        
        .stock-out {
            background: rgba(214, 48, 49, 0.1);
            color: var(--danger);
        }
        
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-active {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .status-inactive {
            background: rgba(214, 48, 49, 0.1);
            color: var(--danger);
        }
        
        .featured-badge {
            background: linear-gradient(135deg, var(--warning), #e17055);
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        
        .btn-action {
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 0.8rem;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-edit {
            background: rgba(9, 132, 227, 0.1);
            color: var(--info);
        }
        
        .btn-edit:hover {
            background: var(--info);
            color: white;
        }
        
        .btn-delete {
            background: rgba(214, 48, 49, 0.1);
            color: var(--danger);
        }
        
        .btn-delete:hover {
            background: var(--danger);
            color: white;
        }
        
        .btn-featured {
            background: rgba(253, 203, 110, 0.1);
            color: #e17055;
        }
        
        .btn-featured:hover {
            background: #e17055;
            color: white;
        }
        
        .btn-stock {
            background: rgba(0, 184, 148, 0.1);
            color: var(--success);
        }
        
        .btn-stock:hover {
            background: var(--success);
            color: white;
        }
        
        .btn-status {
            background: rgba(255, 51, 102, 0.1);
            color: var(--primary);
        }
        
        .btn-status:hover {
            background: var(--primary);
            color: white;
        }
        
        /* Table */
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
        
        /* Pagination */
        .pagination {
            margin-top: 20px;
        }
        
        .page-link {
            border: none;
            color: var(--dark);
            padding: 10px 15px;
            margin: 0 3px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .page-link:hover {
            background: var(--primary);
            color: white;
        }
        
        .page-item.active .page-link {
            background: var(--primary);
            color: white;
        }
        
        .page-item.disabled .page-link {
            color: var(--gray);
        }
        
        /* Modal */
        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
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
            
            .action-buttons {
                flex-direction: column;
            }
            
            .stats-section {
                grid-template-columns: 1fr;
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
            
            .product-form-container,
            .products-container {
                padding: 20px;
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
                <li class="menu-item active">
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
                        <span class="menu-badge">0</span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="customers.php">
                        <i class="fas fa-users"></i>
                        <span>Customers</span>
                        <span class="menu-badge">0</span>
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
                <h4 class="page-title">Product Management</h4>
            </div>
            <div class="topbar-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search products..." 
                           value="<?php echo htmlspecialchars($search_query); ?>">
                </div>
                <div class="notifications" id="notificationsBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge"><?php echo count($activities); ?></span>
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
                        <h3>Product Management <i class="fas fa-shopping-bag ms-2"></i></h3>
                        <p class="mb-0">Add, edit, and manage your agricultural products efficiently.</p>
                    </div>
                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                        <span id="currentDateTime" class="fw-bold"></span>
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
            
            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="stats-section">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(255,71,87,0.1);">
                        <i class="fas fa-shopping-bag" style="color: var(--secondary);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total'] ?? 0; ?></h3>
                        <p>Total Products</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(0,184,148,0.1);">
                        <i class="fas fa-check-circle" style="color: var(--success);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['in_stock'] ?? 0; ?></h3>
                        <p>In Stock</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(253,203,110,0.1);">
                        <i class="fas fa-exclamation-triangle" style="color: #e17055;"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['low_stock'] ?? 0; ?></h3>
                        <p>Low Stock</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(9,132,227,0.1);">
                        <i class="fas fa-star" style="color: var(--info);"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['featured'] ?? 0; ?></h3>
                        <p>Featured</p>
                    </div>
                </div>
            </div>
            
            <!-- Product Form -->
            <div class="product-form-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4><i class="fas fa-<?php echo $edit_product ? 'edit' : 'plus-circle'; ?> me-2 text-primary"></i><?php echo $edit_product ? 'Edit Product' : 'Add New Product'; ?></h4>
                    <?php if ($edit_product): ?>
                    <a href="products.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times me-2"></i> Cancel Edit
                    </a>
                    <?php endif; ?>
                </div>
                
                <form method="POST" enctype="multipart/form-data" id="productForm">
                    <input type="hidden" name="id" value="<?php echo $edit_product['id'] ?? 0; ?>">
                    
                    <?php if ($edit_product && $edit_product['image']): ?>
                    <input type="hidden" name="existing_image" value="<?php echo htmlspecialchars($edit_product['image']); ?>" id="existingImage">
                    <?php endif; ?>
                    
                    <div class="row g-4">
                        <!-- Product Image -->
                        <div class="col-md-4">
                            <div class="image-preview-container">
                                <div class="image-preview" id="imagePreview">
                                    <?php if ($edit_product && $edit_product['image']): ?>
                                    <img src="../uploads/<?php echo htmlspecialchars($edit_product['image']); ?>" 
                                         alt="Product Image" id="previewImage">
                                    <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-2" id="removeImageBtn">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php else: ?>
                                    <i class="fas fa-image fa-3x text-muted"></i>
                                    <?php endif; ?>
                                </div>
                                <label class="btn btn-outline-primary w-100">
                                    <i class="fas fa-upload me-2"></i> Choose Image
                                    <input type="file" class="d-none" id="imageInput" name="image" accept="image/*">
                                </label>
                            </div>
                        </div>
                        
                        <!-- Product Details -->
                        <div class="col-md-8">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="name" class="form-label">Product Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           value="<?php echo htmlspecialchars($edit_product['name'] ?? ''); ?>" 
                                           required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="category" class="form-label">Category *</label>
                                    <select class="form-select" id="category" name="category" required>
                                        <option value="">Select Category</option>
                                        <option value="Cereals" <?php echo ($edit_product['category'] ?? '') == 'Cereals' ? 'selected' : ''; ?>>Cereals</option>
                                        <option value="Legumes" <?php echo ($edit_product['category'] ?? '') == 'Legumes' ? 'selected' : ''; ?>>Legumes</option>
                                        <option value="Seeds" <?php echo ($edit_product['category'] ?? '') == 'Seeds' ? 'selected' : ''; ?>>Seeds</option>
                                        <option value="Flour" <?php echo ($edit_product['category'] ?? '') == 'Flour' ? 'selected' : ''; ?>>Flour</option>
                                        <option value="Animal Feed" <?php echo ($edit_product['category'] ?? '') == 'Animal Feed' ? 'selected' : ''; ?>>Animal Feed</option>
                                    </select>
                                </div>
                                
                                <div class="col-12">
                                    <label for="description" class="form-label">Description *</label>
                                    <textarea class="form-control" id="description" name="description" 
                                              rows="3" required><?php echo htmlspecialchars($edit_product['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="price" class="form-label">Price (TZS/kg) *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">TZS</span>
                                        <input type="number" class="form-control" id="price" name="price" 
                                               value="<?php echo $edit_product['price'] ?? ''; ?>" 
                                               step="0.01" min="0" required>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="stock" class="form-label">Stock (kg) *</label>
                                    <input type="number" class="form-control" id="stock" name="stock" 
                                           value="<?php echo $edit_product['stock'] ?? ''; ?>" 
                                           min="0" required>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="origin" class="form-label">Origin *</label>
                                    <input type="text" class="form-control" id="origin" name="origin" 
                                           value="<?php echo htmlspecialchars($edit_product['origin'] ?? ''); ?>" 
                                           required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="active" <?php echo ($edit_product['status'] ?? 'active') == 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo ($edit_product['status'] ?? '') == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-check mt-4 pt-3">
                                        <input class="form-check-input" type="checkbox" id="featured" name="featured" 
                                               <?php echo ($edit_product['featured'] ?? 0) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="featured">
                                            Mark as Featured Product
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <hr>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-<?php echo $edit_product ? 'save' : 'plus-circle'; ?> me-2"></i>
                                            <?php echo $edit_product ? 'Update Product' : 'Add Product'; ?>
                                        </button>
                                        
                                        <?php if ($edit_product): ?>
                                        <a href="products.php" class="btn btn-outline-secondary">
                                            <i class="fas fa-times me-2"></i> Cancel
                                        </a>
                                        <?php else: ?>
                                        <button type="reset" class="btn btn-outline-secondary">
                                            <i class="fas fa-redo me-2"></i> Reset
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Products List -->
            <div class="products-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4><i class="fas fa-list-alt me-2 text-primary"></i>All Products (<?php echo $total_filtered_products; ?>)</h4>
                    
                     <!--  <div class="d-flex gap-2">
                        <button class="btn btn-outline-primary" onclick="exportProducts()">
                            <i class="fas fa-file-export me-2"></i>Export
                        </button>
                        <button class="btn btn-outline-success" onclick="bulkUpdateStock()">
                            <i class="fas fa-boxes me-2"></i>Bulk Stock Update
                        </button>
                    </div> -->

                </div>
                
                               <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <input type="text" class="form-control" placeholder="Search products..." 
                               value="<?php echo htmlspecialchars($search_query); ?>" 
                               id="searchInput2">
                    </div>
                    <div class="col-md-2">
                        <select class="form-select" id="categoryFilter">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['category']); ?>" 
                                    <?php echo $category_filter == $cat['category'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-select" id="stockFilter">
                            <option value="">All Stock</option>
                            <option value="in_stock" <?php echo $stock_filter == 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                            <option value="low_stock" <?php echo $stock_filter == 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                            <option value="out_of_stock" <?php echo $stock_filter == 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-select" id="sortFilter">
                            <option value="newest" <?php echo ($_GET['sort'] ?? 'newest') == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                            <option value="name_asc" <?php echo ($_GET['sort'] ?? '') == 'name_asc' ? 'selected' : ''; ?>>Name A-Z</option>
                            <option value="name_desc" <?php echo ($_GET['sort'] ?? '') == 'name_desc' ? 'selected' : ''; ?>>Name Z-A</option>
                            <option value="price_asc" <?php echo ($_GET['sort'] ?? '') == 'price_asc' ? 'selected' : ''; ?>>Price Low-High</option>
                            <option value="price_desc" <?php echo ($_GET['sort'] ?? '') == 'price_desc' ? 'selected' : ''; ?>>Price High-Low</option>
                            <option value="stock_asc" <?php echo ($_GET['sort'] ?? '') == 'stock_asc' ? 'selected' : ''; ?>>Stock Low-High</option>
                            <option value="stock_desc" <?php echo ($_GET['sort'] ?? '') == 'stock_desc' ? 'selected' : ''; ?>>Stock High-Low</option>
                            <option value="featured" <?php echo ($_GET['sort'] ?? '') == 'featured' ? 'selected' : ''; ?>>Featured First</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <a href="products.php" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-times me-2"></i> Clear Filters
                        </a>
                    </div>
                </div>
                
                <?php if (empty($products)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-box-open fa-4x text-muted mb-3"></i>
                    <h4>No Products Found</h4>
                    <p class="text-muted">No products match your search criteria.</p>
                    <?php if ($search_query || $category_filter || $stock_filter): ?>
                    <a href="products.php" class="btn btn-primary">
                        <i class="fas fa-times me-2"></i> Clear Filters
                    </a>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Image</th>
                                <th>Product Name</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Stock</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): ?>
                            <tr>
                                <td><strong>#<?php echo $product['id']; ?></strong></td>
                                <td class="product-image-cell">
                                    <?php if ($product['image'] && file_exists('../uploads/' . $product['image'])): ?>
                                    <img src="../uploads/<?php echo htmlspecialchars($product['image']); ?>" 
                                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                                         class="img-thumbnail">
                                    <?php else: ?>
                                    <div class="bg-light rounded d-flex align-items-center justify-content-center" 
                                         style="width: 50px; height: 50px;">
                                        <i class="fas fa-image text-muted"></i>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                    <?php if ($product['featured']): ?>
                                    <br><span class="featured-badge">Featured</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($product['category']); ?></td>
                                <td>
                                    <strong>TZS <?php echo number_format($product['price'], 0); ?></strong>
                                    <br><small class="text-muted">per kg</small>
                                </td>
                                <td>
                                    <?php
                                    $stock_class = 'stock-in';
                                    $stock_text = number_format($product['stock']) . ' kg';
                                    
                                    if ($product['stock'] == 0) {
                                        $stock_class = 'stock-out';
                                        $stock_text = 'Out of Stock';
                                    } elseif ($product['stock'] < 50) {
                                        $stock_class = 'stock-low';
                                        $stock_text = number_format($product['stock']) . ' kg (Low)';
                                    }
                                    ?>
                                    <span class="stock-badge <?php echo $stock_class; ?>">
                                        <?php echo $stock_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    $status_class = $product['status'] == 'active' ? 'status-active' : 'status-inactive';
                                    $status_text = ucfirst($product['status']);
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="products.php?edit=<?php echo $product['id']; ?>" 
                                           class="btn-action btn-edit" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        
                                        <button onclick="toggleFeatured(<?php echo $product['id']; ?>)" 
                                                class="btn-action btn-featured" title="<?php echo $product['featured'] ? 'Remove Featured' : 'Mark Featured'; ?>">
                                            <i class="fas fa-<?php echo $product['featured'] ? 'star' : 'star'; ?>"></i>
                                        </button>
                                        
                                        <button onclick="updateStock(<?php echo $product['id']; ?>)" 
                                                class="btn-action btn-stock" title="Update Stock">
                                            <i class="fas fa-box"></i>
                                        </button>
                                        
                                        <button onclick="toggleStatus(<?php echo $product['id']; ?>)" 
                                                class="btn-action btn-status" title="Toggle Status">
                                            <i class="fas fa-power-off"></i>
                                        </button>
                                        
                                        <button onclick="confirmDelete(<?php echo $product['id']; ?>)" 
                                                class="btn-action btn-delete" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $search_query ? "&search=" . urlencode($search_query) : ''; ?><?php echo $category_filter ? "&category=" . urlencode($category_filter) : ''; ?><?php echo $stock_filter ? "&stock=" . urlencode($stock_filter) : ''; ?>&sort=<?php echo $_GET['sort'] ?? 'newest'; ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?><?php echo $search_query ? "&search=" . urlencode($search_query) : ''; ?><?php echo $category_filter ? "&category=" . urlencode($category_filter) : ''; ?><?php echo $stock_filter ? "&stock=" . urlencode($stock_filter) : ''; ?>&sort=<?php echo $_GET['sort'] ?? 'newest'; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                            <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                            <li class="page-item disabled">
                                <span class="page-link">...</span>
                            </li>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $search_query ? "&search=" . urlencode($search_query) : ''; ?><?php echo $category_filter ? "&category=" . urlencode($category_filter) : ''; ?><?php echo $stock_filter ? "&stock=" . urlencode($stock_filter) : ''; ?>&sort=<?php echo $_GET['sort'] ?? 'newest'; ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            
            <!-- Footer -->
            <footer class="mt-5 py-3 text-center text-muted border-top">
                <p class="mb-0">&copy; 2023 GrainHub Admin Panel | Products Management System | <span id="footerDateTime"></span></p>
            </footer>
        </div>
    </div>
    
    <!-- Update Stock Modal -->
    <div class="modal fade" id="updateStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Stock</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="stockForm">
                        <input type="hidden" id="productIdForStock">
                        <div class="mb-3">
                            <label for="stockAmount" class="form-label">New Stock Amount (kg)</label>
                            <input type="number" class="form-control" id="stockAmount" 
                                   min="0" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="saveStockUpdate()">
                        <i class="fas fa-save me-2"></i> Update Stock
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Stock Update Modal -->
    <div class="modal fade" id="bulkStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Stock Update</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="bulkStockForm">
                        <div class="mb-3">
                            <label for="bulkStockAction" class="form-label">Action</label>
                            <select class="form-select" id="bulkStockAction">
                                <option value="increase">Increase by amount</option>
                                <option value="decrease">Decrease by amount</option>
                                <option value="set">Set to specific amount</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="bulkStockAmount" class="form-label">Amount (kg)</label>
                            <input type="number" class="form-control" id="bulkStockAmount" 
                                   min="0" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="applyBulkStockUpdate()">
                        <i class="fas fa-save me-2"></i> Apply to All
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Notifications Modal -->
    <div class="modal fade" id="notificationsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-bell me-2"></i> Recent Activities</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="list-group">
                        <?php foreach ($activities as $activity): ?>
                        <a href="products.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1"><?php echo $activity['title']; ?></h6>
                                <small><?php echo date('H:i', strtotime($activity['time'])); ?></small>
                            </div>
                            <p class="mb-1"><?php echo $activity['description']; ?></p>
                        </a>
                        <?php endforeach; ?>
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
        
        // Image preview
        const imageInput = document.getElementById('imageInput');
        const imagePreview = document.getElementById('imagePreview');
        const previewImage = document.getElementById('previewImage');
        const removeImageBtn = document.getElementById('removeImageBtn');
        
        if (imageInput) {
            imageInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        if (!previewImage) {
                            const img = document.createElement('img');
                            img.id = 'previewImage';
                            img.src = e.target.result;
                            img.style.maxWidth = '100%';
                            img.style.maxHeight = '100%';
                            img.style.objectFit = 'cover';
                            imagePreview.innerHTML = '';
                            imagePreview.appendChild(img);
                            
                            const removeBtn = document.createElement('button');
                            removeBtn.type = 'button';
                            removeBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 m-2';
                            removeBtn.id = 'removeImageBtn';
                            removeBtn.innerHTML = '<i class="fas fa-times"></i>';
                            imagePreview.appendChild(removeBtn);
                            
                            removeBtn.addEventListener('click', function() {
                                imageInput.value = '';
                                imagePreview.innerHTML = '<i class="fas fa-image fa-3x text-muted"></i>';
                                const existingImage = document.getElementById('existingImage');
                                if (existingImage) {
                                    existingImage.remove();
                                }
                            });
                        } else {
                            previewImage.src = e.target.result;
                        }
                    }
                    
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }
        
        if (removeImageBtn) {
            removeImageBtn.addEventListener('click', function() {
                imageInput.value = '';
                imagePreview.innerHTML = '<i class="fas fa-image fa-3x text-muted"></i>';
                const existingImage = document.getElementById('existingImage');
                if (existingImage) {
                    existingImage.remove();
                }
            });
        }
        
        // Filter functionality
        const searchInput = document.getElementById('searchInput2');
        const categoryFilter = document.getElementById('categoryFilter');
        const stockFilter = document.getElementById('stockFilter');
        const sortFilter = document.getElementById('sortFilter');
        
        function applyFilters() {
            const params = new URLSearchParams();
            
            if (searchInput.value) params.set('search', searchInput.value);
            if (categoryFilter.value) params.set('category', categoryFilter.value);
            if (stockFilter.value) params.set('stock', stockFilter.value);
            if (sortFilter.value) params.set('sort', sortFilter.value);
            
            window.location.href = 'products.php?' + params.toString();
        }
        
        let searchTimeout;
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(applyFilters, 500);
            });
        }
        
        if (categoryFilter) {
            categoryFilter.addEventListener('change', applyFilters);
        }
        
        if (stockFilter) {
            stockFilter.addEventListener('change', applyFilters);
        }
        
        if (sortFilter) {
            sortFilter.addEventListener('change', applyFilters);
        }
        
        // Notifications modal
        const notificationsBtn = document.getElementById('notificationsBtn');
        const notificationsModal = new bootstrap.Modal(document.getElementById('notificationsModal'));
        
        if (notificationsBtn) {
            notificationsBtn.addEventListener('click', () => {
                notificationsModal.show();
            });
        }
        
        // Delete confirmation
        function confirmDelete(productId) {
            if (confirm('Are you sure you want to delete this product? This action cannot be undone.')) {
                window.location.href = 'products.php?delete=' + productId;
            }
        }
        
        // Toggle featured status
        function toggleFeatured(productId) {
            window.location.href = 'products.php?toggle_featured=' + productId;
        }
        
        // Toggle status
        function toggleStatus(productId) {
            window.location.href = 'products.php?toggle_status=' + productId;
        }
        
        // Update stock modal
        const updateStockModal = new bootstrap.Modal(document.getElementById('updateStockModal'));
        
        function updateStock(productId) {
            document.getElementById('productIdForStock').value = productId;
            updateStockModal.show();
        }
        
        function saveStockUpdate() {
            const productId = document.getElementById('productIdForStock').value;
            const stockAmount = document.getElementById('stockAmount').value;
            
            if (!stockAmount || stockAmount < 0) {
                alert('Please enter a valid stock amount.');
                return;
            }
            
            window.location.href = 'products.php?update_stock=' + productId + '&stock_amount=' + stockAmount;
        }
        
        // Bulk stock update modal
        const bulkStockModal = new bootstrap.Modal(document.getElementById('bulkStockModal'));
        
        function bulkUpdateStock() {
            bulkStockModal.show();
        }
        
        function applyBulkStockUpdate() {
            const action = document.getElementById('bulkStockAction').value;
            const amount = document.getElementById('bulkStockAmount').value;
            
            if (!amount || amount < 0) {
                alert('Please enter a valid amount.');
                return;
            }
            
            alert(`Bulk stock update would apply ${action} of ${amount} kg to all products. In production, this would use AJAX.`);
            bulkStockModal.hide();
        }
        
        // Export products
        function exportProducts() {
            const params = new URLSearchParams();
            if (searchInput.value) params.set('search', searchInput.value);
            if (categoryFilter.value) params.set('category', categoryFilter.value);
            if (stockFilter.value) params.set('stock', stockFilter.value);
            
            alert('Products would be exported as CSV. In production, use: window.location.href = "export_products.php?" + params.toString()');
        }
        
        // Form validation
        const productForm = document.getElementById('productForm');
        if (productForm) {
            productForm.addEventListener('submit', function(e) {
                const name = document.getElementById('name').value.trim();
                const price = document.getElementById('price').value;
                const stock = document.getElementById('stock').value;
                
                if (!name) {
                    e.preventDefault();
                    alert('Product name is required.');
                    return;
                }
                
                if (!price || parseFloat(price) <= 0) {
                    e.preventDefault();
                    alert('Price must be greater than 0.');
                    return;
                }
                
                if (!stock || parseInt(stock) < 0) {
                    e.preventDefault();
                    alert('Stock cannot be negative.');
                    return;
                }
            });
        }
        
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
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
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            // Ctrl+F to focus search
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                if (searchInput) searchInput.focus();
            }
            
            // Ctrl+N to add new product
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                window.location.href = 'products.php';
            }
            
            // Esc to close modals
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(modal => {
                    bootstrap.Modal.getInstance(modal).hide();
                });
            }
        });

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
    </script>
</body>
</html>