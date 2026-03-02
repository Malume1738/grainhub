<?php
require_once 'config.php';
require_once 'functions.php';

// Get filter parameters
$search_query = isset($_GET['search']) ? clean_input($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? clean_input($_GET['category']) : '';
$in_stock = isset($_GET['in_stock']) ? true : false;
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 12;

// Calculate offset for pagination
$offset = ($page - 1) * $limit;

// Build SQL query - Only show active products
$sql = "SELECT * FROM products WHERE status = 'active'"; // Added status filter
$count_sql = "SELECT COUNT(*) as count FROM products WHERE status = 'active'"; // Added status filter
$params = [];
$count_params = [];

// Apply search filter
if (!empty($search_query)) {
    $sql .= " AND (name LIKE ? OR description LIKE ? OR category LIKE ?)";
    $count_sql .= " AND (name LIKE ? OR description LIKE ? OR category LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
    $count_params = array_merge($count_params, [$search_param, $search_param, $search_param]);
}

// Apply category filter
if (!empty($category_filter)) {
    $sql .= " AND category = ?";
    $count_sql .= " AND category = ?";
    $params[] = $category_filter;
    $count_params[] = $category_filter;
}

// Apply stock filter
if ($in_stock) {
    $sql .= " AND stock > 0";
    $count_sql .= " AND stock > 0";
}

// Apply sorting
switch ($sort) {
    case 'price_low':
        $sql .= " ORDER BY price ASC";
        break;
    case 'price_high':
        $sql .= " ORDER BY price DESC";
        break;
    case 'name_asc':
        $sql .= " ORDER BY name ASC";
        break;
    default: // 'newest'
        $sql .= " ORDER BY created_at DESC";
        break;
}

// Add pagination
$sql .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Get products
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get total count
$stmt = $pdo->prepare($count_sql);
$stmt->execute($count_params);
$total_products = $stmt->fetch()['count'];

// Calculate total pages
$total_pages = ceil($total_products / $limit);

// Get categories for filter (only active products)
$categories = get_product_categories();

// Get order count for logged-in users
$order_count = 0;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ? AND status != 'cancelled'");
    $stmt->execute([$_SESSION['user_id']]);
    $order_count = $stmt->fetch()['count'];
}

// Build pagination URL helper
function buildPaginationUrl($page) {
    $params = $_GET;
    $params['page'] = $page;
    return 'products.php?' . http_build_query($params);
}

$cart_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products | GrainHub - Fresh Grains Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="sidebar.css">
    
    <style>
             :root {
            --primary: #ff3366;
            --primary-dark: #e02957;
            --secondary: #ff4757;
            --dark: #2d3436;
            --light: #f8f9fa;
            --gray: #636e72;
        }
        
        .products-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            height: 100%;
            margin-bottom: 25px;
            border: 2px solid rgba(0,0,0,0.03);
        }
        
        .product-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 35px rgba(255,51,102,0.15);
            border-color: rgba(255,51,102,0.1);
        }
        
        .product-image {
            height: 220px;
            overflow: hidden;
            position: relative;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.6s ease;
        }
        
        .product-card:hover .product-image img {
            transform: scale(1.1);
        }
        
        .product-badge {
            position: absolute;
            top: 15px;
            left: 15px;
            background: var(--primary);
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            z-index: 1;
        }
        
        .product-info {
            padding: 25px;
        }
        
        .product-title {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 1.2rem;
            line-height: 1.4;
            height: 55px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        
        .product-price {
            color: var(--primary);
            font-weight: 800;
            font-size: 1.4rem;
            margin-bottom: 15px;
        }
        
        .product-meta {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 15px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        
        .product-meta span {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .product-meta i {
            width: 16px;
            color: var(--primary);
        }
        
        .btn-add-cart {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 1rem;
        }
        
        .btn-add-cart:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(255,51,102,0.3);
        }
        
        .btn-add-cart:disabled {
            background: var(--gray);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .filters-sidebar {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            position: sticky;
            top: 20px;
        }
        
        .search-box {
            margin-bottom: 30px;
        }
        
        .search-box input {
            border-radius: 12px;
            padding: 14px 20px;
            border: 2px solid #e0e0e0;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .search-box input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255,51,102,0.1);
        }
        
        .page-title {
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 4px solid var(--primary);
            font-weight: 800;
            color: var(--dark);
        }
        
        .filter-group {
            margin-bottom: 25px;
        }
        
        .filter-group h6 {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .form-check {
            margin-bottom: 10px;
        }
        
        .form-check-input:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }
        
        .form-check-label {
            cursor: pointer;
            padding-left: 5px;
            color: var(--gray);
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .quantity-control .btn {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            font-weight: bold;
        }
        
        .quantity-control input {
            width: 80px;
            text-align: center;
            font-weight: 600;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
        }
        
        .results-header {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .pagination .page-link {
            border-radius: 10px;
            margin: 0 5px;
            border: none;
            color: var(--dark);
            font-weight: 500;
        }
        
        .pagination .page-item.active .page-link {
            background: var(--primary);
            border-color: var(--primary);
        }
        
        .pagination .page-item:not(.active) .page-link:hover {
            background: rgba(255,51,102,0.1);
            color: var(--primary);
        }
        
        .view-options {
            display: flex;
            gap: 10px;
        }
        
        .view-btn {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            background: white;
            color: var(--gray);
            transition: all 0.3s;
        }
        
        .view-btn:hover,
        .view-btn.active {
            border-color: var(--primary);
            background: rgba(255,51,102,0.1);
            color: var(--primary);
        }
        
        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
        }
        
        @media (max-width: 768px) {
            .product-image {
                height: 180px;
            }
            
            .product-title {
                height: auto;
                -webkit-line-clamp: 2;
            }
            
            .filters-sidebar {
                position: static;
                margin-bottom: 20px;
            }
        }
        
        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .nav-item {
            position: relative;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.3s;
            border-radius: 10px;
            margin: 2px 0;
        }
        
        .nav-link:hover {
            background: rgba(255, 51, 102, 0.1);
            color: var(--primary);
            transform: translateX(5px);
        }
        
        .nav-link.active {
            background: rgba(255, 51, 102, 0.15);
            color: var(--primary);
            font-weight: 600;
            border-left: 4px solid var(--primary);
        }
        
        .nav-link i {
            width: 25px;
            font-size: 1.2rem;
            text-align: center;
        }
        
        .cart-badge {
            background: var(--primary);
            color: white;
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 50px;
            margin-left: auto;
        }
        
        .order-badge {
            background: var(--info);
            color: white;
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 50px;
            margin-left: auto;
        }
        
        @media (max-width: 768px) {
            .product-image {
                height: 180px;
            }
            
            .product-title {
                height: auto;
                -webkit-line-clamp: 2;
            }
            
            .filters-sidebar {
                position: static;
                margin-bottom: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle -->
    <button class="sidebar-toggle" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="index.php" class="brand-logo">
                <i class="fas fa-wheat-alt"></i>
                <span>Grain<span class="brand-highlight">Hub</span></span>
            </a>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-item">
                <a href="index.php" class="nav-link">
                    <i class="fas fa-home"></i>
                    <span>Home</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="products.php" class="nav-link active">
                    <i class="fas fa-shopping-bag"></i>
                    <span>All Products</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="cart.php" class="nav-link">
                    <i class="fas fa-shopping-cart"></i>
                    <span>My Cart</span>
                    <span class="cart-badge"><?php echo $cart_count; ?></span>
                </a>
            </div>
            
            <!-- New Order Tracking Link -->
            <div class="nav-item">
                <a href="track_order.php" class="nav-link">
                    <i class="fas fa-truck"></i>
                    <span>Track Order</span>
                    <?php if ($order_count > 0): ?>
                    <span class="order-badge"><?php echo $order_count; ?></span>
                    <?php endif; ?>
                </a>
            </div>
            
             <div class="nav-item">
                <a href="contacts.php" class="nav-link">
                    <i class="fas fa-envelope"></i>
                    <span>Contacts support</span>
                </a>
            </div>

            
            <div class="nav-item">
                <a href="products.php?category=Seeds" class="nav-link">
                    <i class="fas fa-seedling"></i>
                    <span>Seeds</span>
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container">
            <h1 class="page-title mb-4">
                <i class="fas fa-shopping-bag me-3"></i>All Products
                <?php if ($category_filter): ?>
                <span class="text-muted" style="font-size: 1.5rem;">/ <?php echo htmlspecialchars($category_filter); ?></span>
                <?php endif; ?>
            </h1>
            
            <!-- Search Section -->
            <div class="search-box">
                <form action="products.php" method="GET" class="row g-2">
                    <div class="col-md-8">
                        <div class="input-group">
                            <span class="input-group-text" style="background: white; border-right: none; border-radius: 12px 0 0 12px;">
                                <i class="fas fa-search text-muted"></i>
                            </span>
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search products by name, description, or category..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>"
                                   style="border-left: none; border-radius: 0 12px 12px 0;">
                            <input type="hidden" name="category" value="<?php echo htmlspecialchars($category_filter); ?>">
                            <input type="hidden" name="in_stock" value="<?php echo $in_stock ? '1' : ''; ?>">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100 py-3">
                            <i class="fas fa-search me-2"></i> Search
                        </button>
                    </div>
                    <div class="col-md-2">
                        <a href="products.php" class="btn btn-outline-secondary w-100 py-3">
                            <i class="fas fa-sync-alt me-2"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
            
            <div class="row">
                <!-- Filters Sidebar -->
                <div class="col-lg-3">
                    <div class="filters-sidebar">
                        <h5 class="mb-4"><i class="fas fa-filter me-2"></i> Filters</h5>
                        
                        <!-- Category Filter -->
                        <div class="filter-group">
                            <h6><i class="fas fa-tags me-2"></i> Category</h6>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="category" id="cat_all" 
                                       value="" <?php echo !$category_filter ? 'checked' : ''; ?> onchange="applyFilters()">
                                <label class="form-check-label" for="cat_all">
                                    <strong>All Categories</strong>
                                </label>
                            </div>
                            <?php foreach ($categories as $category): ?>
                                <?php if ($category['count'] > 0): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="category" 
                                           id="cat_<?php echo strtolower(str_replace(' ', '_', $category['name'])); ?>"
                                           value="<?php echo $category['name']; ?>"
                                           <?php echo $category_filter == $category['name'] ? 'checked' : ''; ?> 
                                           onchange="applyFilters()">
                                    <label class="form-check-label" for="cat_<?php echo strtolower(str_replace(' ', '_', $category['name'])); ?>">
                                        <?php echo $category['name']; ?>
                                        <span class="badge bg-light text-dark ms-2"><?php echo $category['count']; ?></span>
                                    </label>
                                </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Stock Filter -->
                        <div class="filter-group">
                            <h6><i class="fas fa-box me-2"></i> Availability</h6>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="in_stock" 
                                       name="in_stock" value="1" role="switch"
                                       <?php echo $in_stock ? 'checked' : ''; ?> onchange="applyFilters()">
                                <label class="form-check-label" for="in_stock">
                                    In Stock Only
                                </label>
                            </div>
                        </div>
                        
                        <!-- Sort Options -->
                        <div class="filter-group">
                            <h6><i class="fas fa-sort me-2"></i> Sort By</h6>
                            <select class="form-select" id="sortSelect" onchange="applySort()">
                                <option value="newest" <?php echo $sort == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                                <option value="price_low" <?php echo $sort == 'price_low' ? 'selected' : ''; ?>>Price: Low to High</option>
                                <option value="price_high" <?php echo $sort == 'price_high' ? 'selected' : ''; ?>>Price: High to Low</option>
                                <option value="name_asc" <?php echo $sort == 'name_asc' ? 'selected' : ''; ?>>Name: A to Z</option>
                            </select>
                        </div>
                        
                        <!-- Price Range Filter -->
                        <div class="filter-group">
                            <h6><i class="fas fa-money-bill-wave me-2"></i> Price Range</h6>
                            <div class="d-flex justify-content-between mb-2">
                                <span>TZS 0</span>
                                <span>TZS 50,000+</span>
                            </div>
                            <input type="range" class="form-range" min="0" max="50000" step="1000" 
                                   onchange="updatePriceRange(this.value)">
                            <div class="text-center mt-2">
                                <small class="text-muted" id="priceRangeText">All Prices</small>
                            </div>
                        </div>
                        
                        <!-- Clear Filters Button -->
                        <?php if ($search_query || $category_filter || $in_stock): ?>
                        <div class="d-grid mt-4">
                            <a href="products.php" class="btn btn-outline-primary">
                                <i class="fas fa-times-circle me-2"></i> Clear All Filters
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Products Grid -->
                <div class="col-lg-9">
                    <!-- Results Header -->
                    <div class="results-header">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h5 class="mb-0">
                                    <strong><?php echo $total_products; ?></strong> Products Found
                                    <?php if ($category_filter): ?>
                                    in <span class="text-primary"><?php echo htmlspecialchars($category_filter); ?></span>
                                    <?php endif; ?>
                                </h5>
                                <?php if ($search_query): ?>
                                <p class="text-muted mb-0">Search results for: "<?php echo htmlspecialchars($search_query); ?>"</p>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="d-flex justify-content-end align-items-center gap-3">
                                    <span class="text-muted">Show:</span>
                                    <div class="btn-group">
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['limit' => 12])); ?>" 
                                           class="btn btn-sm btn-outline-primary <?php echo $limit == 12 ? 'active' : ''; ?>">12</a>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['limit' => 24])); ?>" 
                                           class="btn btn-sm btn-outline-primary <?php echo $limit == 24 ? 'active' : ''; ?>">24</a>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['limit' => 36])); ?>" 
                                           class="btn btn-sm btn-outline-primary <?php echo $limit == 36 ? 'active' : ''; ?>">36</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Products Container -->
                    <div class="products-container">
                        <div class="row g-4">
                            <?php if (empty($products)): ?>
                            <div class="col-12 text-center py-5">
                                <i class="fas fa-box-open fa-4x text-muted mb-4"></i>
                                <h3 class="mb-3">No Products Found</h3>
                                <p class="text-muted mb-4">Try adjusting your search or filters to find what you're looking for.</p>
                                <a href="products.php" class="btn btn-primary btn-lg px-4">
                                    <i class="fas fa-sync-alt me-2"></i> Reset Filters
                                </a>
                            </div>
                            <?php else: ?>
                                <?php foreach ($products as $product): ?>
                                <div class="col-xl-3 col-lg-4 col-md-6">
                                    <form method="POST" action="add_to_cart.php" class="product-form">
                                        <div class="product-card">
                                            <?php if ($product['stock'] > 0): ?>
                                            <span class="product-badge">In Stock</span>
                                            <?php else: ?>
                                            <span class="product-badge" style="background: var(--gray);">Out of Stock</span>
                                            <?php endif; ?>
                                            
                                            <?php if ($product['featured']): ?>
                                            <span class="product-badge" style="background: #ff9500; top: 45px;">Featured</span>
                                            <?php endif; ?>
                                            
                                            <div class="product-image">
                                                <?php if ($product['image'] && file_exists('uploads/' . $product['image'])): ?>
                                                <img src="uploads/<?php echo $product['image']; ?>" 
                                                     alt="<?php echo htmlspecialchars($product['name']); ?>">
                                                <?php else: ?>
                                                <img src="https://images.unsplash.com/photo-1592924357228-91a4daadcfea?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" 
                                                     alt="<?php echo htmlspecialchars($product['name']); ?>">
                                                <?php endif; ?>
                                            </div>
                                            
                                            <div class="product-info">
                                                <h3 class="product-title"><?php echo htmlspecialchars($product['name']); ?></h3>
                                                
                                                <?php if (!empty($product['description'])): ?>
                                                <p class="text-muted mb-2 small" style="height: 40px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;">
                                                    <?php echo htmlspecialchars(substr($product['description'], 0, 80)); ?>...
                                                </p>
                                                <?php endif; ?>
                                                
                                                <div class="product-meta">
                                                    <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($product['origin']); ?></span>
                                                    <span><i class="fas fa-box"></i> <?php echo number_format($product['stock']); ?> kg available</span>
                                                    <span><i class="fas fa-tag"></i> <?php echo htmlspecialchars($product['category']); ?></span>
                                                </div>
                                                
                                                <div class="product-price">TZS <?php echo number_format($product['price'], 0); ?>/kg</div>
                                                
                                                <?php if ($product['stock'] > 0): ?>
                                                <div class="quantity-control">
                                                    <button type="button" class="btn btn-outline-secondary minus-btn">
                                                        <i class="fas fa-minus"></i>
                                                    </button>
                                                    <input type="number" name="quantity" 
                                                           class="form-control text-center" 
                                                           value="1" min="1" max="<?php echo $product['stock']; ?>">
                                                    <button type="button" class="btn btn-outline-secondary plus-btn">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                                
                                                <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                <button type="submit" name="add_to_cart" class="btn-add-cart">
                                                    <i class="fas fa-cart-plus me-2"></i> Add to Cart
                                                </button>
                                                <?php else: ?>
                                                <button type="button" class="btn btn-secondary btn-add-cart" disabled>
                                                    <i class="fas fa-times me-2"></i> Out of Stock
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <nav class="mt-5">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?php echo buildPaginationUrl($page - 1); ?>">
                                        <i class="fas fa-chevron-left"></i> Previous
                                    </a>
                                </li>
                                <?php endif; ?>
                                
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <?php if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?php echo buildPaginationUrl($i); ?>"><?php echo $i; ?></a>
                                    </li>
                                    <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?php echo buildPaginationUrl($page + 1); ?>">
                                        Next <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Notification Toast Container -->
    <div id="notificationContainer"></div>

  
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Sidebar Toggle
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const mainContent = document.getElementById('mainContent');
    
    sidebarToggle.addEventListener('click', () => {
        sidebar.classList.toggle('active');
        mainContent.classList.toggle('sidebar-open');
    });
    
    // Quantity controls
    document.querySelectorAll('.minus-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const input = this.nextElementSibling;
            let value = parseInt(input.value) - 1;
            if (value < 1) value = 1;
            input.value = value;
        });
    });
    
    document.querySelectorAll('.plus-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const input = this.previousElementSibling;
            const max = parseInt(input.max);
            let value = parseInt(input.value) + 1;
            if (value > max) value = max;
            input.value = value;
        });
    });
    
    // Apply filters
    function applyFilters() {
        const category = document.querySelector('input[name="category"]:checked')?.value;
        const in_stock = document.getElementById('in_stock')?.checked ? 1 : 0;
        const search = '<?php echo $search_query; ?>';
        
        let url = 'products.php?';
        if (category) url += 'category=' + encodeURIComponent(category) + '&';
        if (in_stock) url += 'in_stock=1&';
        if (search) url += 'search=' + encodeURIComponent(search) + '&';
        
        window.location.href = url.slice(0, -1);
    }
    
    // Apply sort
    function applySort() {
        const sort = document.getElementById('sortSelect').value;
        const params = new URLSearchParams(window.location.search);
        params.set('sort', sort);
        window.location.href = 'products.php?' + params.toString();
    }
    
    // Price range filter
    function updatePriceRange(value) {
        document.getElementById('priceRangeText').textContent = 
            value > 0 ? 'Up to TZS ' + parseInt(value).toLocaleString() : 'All Prices';
    }
    
    // Product form submission
    document.querySelectorAll('.product-form').forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            
            // Disable button and show loading
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
            
            try {
                const formData = new FormData(this);
                // Add the missing 'add_to_cart' field
                formData.append('add_to_cart', '1');
                
                const response = await fetch('add_to_cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showNotification(result.message, 'success');
                    // Update cart badge
                    document.querySelectorAll('.cart-badge').forEach(badge => {
                        badge.textContent = result.cart_count;
                        badge.classList.add('pulse');
                        setTimeout(() => {
                            badge.classList.remove('pulse');
                        }, 1000);
                    });
                } else {
                    showNotification(result.message, 'danger');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('Network error. Please try again.', 'danger');
            } finally {
                // Re-enable button after a short delay
                setTimeout(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }, 1000);
            }
        });
    });
    
    // Show notification function
    function showNotification(message, type) {
        const notification = document.createElement('div');
        notification.className = `alert alert-${type} notification-toast`;
        notification.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                <span>${message}</span>
                <button type="button" class="btn-close ms-auto" onclick="this.parentElement.parentElement.remove()"></button>
            </div>
        `;
        
        document.getElementById('notificationContainer').appendChild(notification);
        
        // Auto remove after 3 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 3000);
    }
    
    // Initialize price range display
    const priceRangeInput = document.querySelector('input[type="range"]');
    if (priceRangeInput) {
        updatePriceRange(priceRangeInput.value);
        priceRangeInput.addEventListener('input', function() {
            updatePriceRange(this.value);
        });
    }

    </script>
</body>
</html>