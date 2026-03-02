<?php
require_once 'config.php';
require_once 'functions.php';

// Get featured products (corrected function call)
$featured_products = get_products(8, true, null, true); // true for featured, true for in stock
$cart_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'];
    }
}

// Get order count for logged-in users
$order_count = 0;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ? AND status != 'cancelled'");
    $stmt->execute([$_SESSION['user_id']]);
    $order_count = $stmt->fetch()['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GrainHub | Fresh Grains Direct to You</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Montserrat:wght@800;900&display=swap" rel="stylesheet">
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
        
        body {
            font-family: 'Poppins', sans-serif;
            background: var(--light);
        }
        
        .hero-section {
            padding: 40px 0;
            background: linear-gradient(135deg, rgba(255,51,102,0.08) 0%, rgba(255,71,87,0.04) 100%);
            border-radius: 20px;
            margin-bottom: 40px;
        }
        
        .hero-title {
            font-size: 2.8rem;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 15px;
            line-height: 1.2;
        }
        
        .hero-highlight {
            color: var(--primary);
            background: linear-gradient(45deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .hero-subtitle {
            font-size: 1.2rem;
            color: var(--gray);
            margin-bottom: 25px;
            line-height: 1.6;
        }
        
        .hero-image {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            border: 5px solid white;
        }
        
        .hero-image img {
            width: 100%;
            height: 320px;
            object-fit: cover;
            transition: transform 0.5s;
        }
        
        .hero-image:hover img {
            transform: scale(1.05);
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            border: 2px solid rgba(255,51,102,0.1);
            transition: all 0.3s;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 25px rgba(255,51,102,0.15);
        }
        
        .stat-number {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: var(--gray);
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .section-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 4px solid var(--primary);
            display: inline-block;
        }
        
        .section-subtitle {
            color: var(--gray);
            font-size: 1.1rem;
            margin-bottom: 40px;
            max-width: 600px;
        }
        
        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            height: 100%;
            margin-bottom: 25px;
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .product-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 35px rgba(255,51,102,0.15);
            border-color: rgba(255,51,102,0.2);
        }
        
        .product-image {
            height: 200px;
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
            padding: 5px 15px;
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
            gap: 5px;
        }
        
        .product-meta span {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .product-meta i {
            width: 16px;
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
        
        .btn-view-more {
            background: var(--dark);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 0.9rem;
            margin-top: 10px;
        }
        
        .btn-view-more:hover {
            background: #1a252f;
            transform: translateY(-2px);
            box-shadow: 0 5px 10px rgba(0,0,0,0.2);
        }
        
        .btn-shop-now {
            background: linear-gradient(45deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 15px 35px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        
        .btn-shop-now:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 25px rgba(255,51,102,0.3);
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .quantity-control .btn {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
        }
        
        .quantity-control input {
            width: 70px;
            text-align: center;
            font-weight: 600;
            border: 2px solid #ddd;
            border-radius: 8px;
        }
        
        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
        }
        
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .category-card {
            background: white;
            border-radius: 12px;
            padding: 25px 20px;
            text-align: center;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        
        .category-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(255,51,102,0.15);
            border-color: var(--primary);
        }
        
        .category-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, rgba(255,51,102,0.1), rgba(255,71,87,0.05));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.5rem;
            color: var(--primary);
        }
        
        .category-name {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .category-count {
            color: var(--gray);
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        @media (max-width: 992px) {
            .hero-title {
                font-size: 2.2rem;
            }
            
            .hero-image img {
                height: 280px;
            }
            
            .section-title {
                font-size: 1.7rem;
            }
            
            .product-title {
                height: auto;
                -webkit-line-clamp: 2;
            }
        }
        
        @media (max-width: 768px) {
            .hero-title {
                font-size: 1.8rem;
            }
            
            .hero-subtitle {
                font-size: 1rem;
            }
            
            .product-image {
                height: 180px;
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
        
        .featured-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #ff9500;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            z-index: 1;
        }
        
        .product-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle Button -->
    <button class="sidebar-toggle" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar Navigation -->
    <nav class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="index.php" class="brand-logo">
                <i class="fas fa-wheat-alt"></i>
                <span>Grain<span class="brand-highlight">Hub</span></span>
            </a>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-item">
                <a href="index.php" class="nav-link active">
                    <i class="fas fa-home"></i>
                    <span>Home</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="products.php" class="nav-link">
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

        </div>
        
        <div class="sidebar-footer">
            <div class="text-center">
                <small class="text-muted">Fresh Grains • Direct to You</small><br>
                <small class="text-muted"><i>developed by ZuuhMsomally</i></small>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="margin: 20px;">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Hero Section -->
        <section class="hero-section">
            <div class="container">
                <div class="row align-items-center g-4">
                    <div class="col-lg-6">
                        <h1 class="hero-title">Fresh Tanzanian Grains<br><span class="hero-highlight">Direct to Your Doorstep</span></h1>
                        <p class="hero-subtitle">Premium quality grains sourced directly from local farmers. Fresh, organic, and delivered to you with care. Experience the taste of authentic Tanzanian grains.</p>
                        <div class="d-flex flex-wrap gap-3">
                            <a href="products.php" class="btn btn-shop-now">
                                <i class="fas fa-shopping-basket me-2"></i> Shop Now
                            </a>
                            <a href="#categories" class="btn btn-outline-primary btn-lg">
                                <i class="fas fa-th-large me-2"></i> Browse Categories
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="hero-image">
                            <img src="https://thumbs.dreamstime.com/b/set-groats-grains-buckwheat-lentils-rice-millet-barley-corn-black-white-wooden-background-top-view-copy-space-151194552.jpg?w=768" alt="Fresh Tanzanian Grains">
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Stats Section -->
        <div class="container mb-5">
            <div class="row g-4">
                <?php
                // Get stats for ACTIVE products only
                $product_count = $pdo->query("SELECT COUNT(*) as count FROM products WHERE stock > 0 AND status = 'active'")->fetch()['count'];
                $categories = $pdo->query("SELECT COUNT(DISTINCT category) as count FROM products WHERE stock > 0 AND status = 'active'")->fetch()['count'];
                $stock_total = $pdo->query("SELECT SUM(stock) as total FROM products WHERE stock > 0 AND status = 'active'")->fetch()['total'];
                $total_orders = $pdo->query("SELECT COUNT(*) as count FROM orders WHERE status != 'cancelled'")->fetch()['count'];
                ?>
                <div class="col-md-3 col-6">
                    <div class="stats-card">
                        <div class="stat-number"><?php echo $product_count; ?></div>
                        <div class="stat-label">Active Products</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stats-card">
                        <div class="stat-number"><?php echo $categories; ?></div>
                        <div class="stat-label">Categories</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stats-card">
                        <div class="stat-number"><?php echo number_format($stock_total); ?>+</div>
                        <div class="stat-label">Kg in Stock</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stats-card">
                        <div class="stat-number"><?php echo $total_orders; ?>+</div>
                        <div class="stat-label">Orders Delivered</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Categories Section -->
        <div class="container mb-5" id="categories">
            <h2 class="section-title">Browse Categories</h2>
            <p class="section-subtitle">Discover our wide range of premium grain categories</p>
            
            <div class="categories-grid">
                <?php
                $categories = $pdo->query("SELECT category, COUNT(*) as count FROM products WHERE stock > 0 AND status = 'active' GROUP BY category ORDER BY count DESC")->fetchAll();
                
                $category_icons = [
                    'Cereals' => 'fas fa-seedling',
                    'Legumes' => 'fas fa-leaf',
                    'Seeds' => 'fas fa-seedling',
                    'Flour' => 'fas fa-wheat-awn',
                    'Animal Feed' => 'fas fa-haykal'
                ];
                
                foreach ($categories as $category):
                    $icon = $category_icons[$category['category']] ?? 'fas fa-box';
                ?>
                <a href="products.php?category=<?php echo urlencode($category['category']); ?>" class="text-decoration-none">
                    <div class="category-card">
                        <div class="category-icon">
                            <i class="<?php echo $icon; ?>"></i>
                        </div>
                        <div class="category-name"><?php echo $category['category']; ?></div>
                        <div class="category-count"><?php echo $category['count']; ?> products</div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Featured Products Section -->
        <section class="container mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="section-title">Featured Products</h2>
                    <p class="section-subtitle">Our most popular and high-quality grains</p>
                </div>
                <a href="products.php?featured=1" class="btn btn-outline-primary btn-lg">
                    View All Featured <i class="fas fa-arrow-right ms-2"></i>
                </a>
            </div>
            
            <div class="row g-4">
                <?php if (empty($featured_products)): ?>
                <div class="col-12 text-center py-5">
                    <i class="fas fa-star fa-3x text-muted mb-3"></i>
                    <h4>No Featured Products Available</h4>
                    <p class="text-muted">Check back soon for new featured arrivals</p>
                </div>
                <?php else: ?>
                    <?php foreach ($featured_products as $product): ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="product-card">
                            <!-- Stock Badge -->
                            <?php if ($product['stock'] > 0): ?>
                            <span class="product-badge">In Stock</span>
                            <?php else: ?>
                            <span class="product-badge" style="background: var(--gray);">Out of Stock</span>
                            <?php endif; ?>
                            
                            <!-- Featured Badge -->
                            <?php if ($product['featured']): ?>
                            <span class="featured-badge">Featured</span>
                            <?php endif; ?>
                            
                            <!-- Product Image -->
                            <div class="product-image">
                                <?php if ($product['image'] && file_exists('uploads/' . $product['image'])): ?>
                                <img src="uploads/<?php echo $product['image']; ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                <?php else: ?>
                                <img src="https://images.unsplash.com/photo-1592924357228-91a4daadcfea?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                <?php endif; ?>
                            </div>
                            
                            <!-- Product Info -->
                            <div class="product-info">
                                <h3 class="product-title"><?php echo htmlspecialchars($product['name']); ?></h3>
                                
                                <!-- Short Description -->
                                <?php if (!empty($product['description'])): ?>
                                <p class="text-muted mb-2 small" style="height: 40px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;">
                                    <?php echo htmlspecialchars(substr($product['description'], 0, 80)); ?>...
                                </p>
                                <?php endif; ?>
                                
                                <!-- Product Meta -->
                                <div class="product-meta">
                                    <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($product['origin']); ?></span>
                                    <span><i class="fas fa-box"></i> <?php echo number_format($product['stock']); ?> kg available</span>
                                    <span><i class="fas fa-tag"></i> <?php echo htmlspecialchars($product['category']); ?></span>
                                </div>
                                
                                <!-- Price -->
                                <div class="product-price">TZS <?php echo number_format($product['price'], 0); ?>/kg</div>
                                
                                <!-- Actions -->
                                <div class="product-actions">
                                    <?php if ($product['stock'] > 0): ?>
                                    <form method="POST" action="add_to_cart.php" class="product-form">
                                        <div class="quantity-control">
                                            <button type="button" class="btn btn-outline-secondary minus-btn">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                            <input type="number" name="quantity" class="form-control" value="1" min="1" max="<?php echo $product['stock']; ?>">
                                            <button type="button" class="btn btn-outline-secondary plus-btn">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                        
                                        <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                        <button type="submit" name="add_to_cart" class="btn-add-cart">
                                            <i class="fas fa-cart-plus"></i> Add to Cart
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-add-cart" disabled>
                                        <i class="fas fa-times"></i> Out of Stock
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- View More Button -->
                                    <a href="products.php?search=<?php echo urlencode($product['name']); ?>" class="btn-view-more">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- View All Featured Products Button -->
            <div class="text-center mt-5">
                <a href="products.php?featured=1" class="btn btn-primary btn-lg px-5 py-3">
                    <i class="fas fa-star me-2"></i> View All Featured Products
                </a>
            </div>
        </section>

        <!-- Benefits Section -->
        <div class="container mb-5">
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="stats-card">
                        <div class="category-icon mb-3">
                            <i class="fas fa-shipping-fast"></i>
                        </div>
                        <h5>Fast Delivery</h5>
                        <p class="text-muted mb-0">Delivery within 2-3 days across Tanzania</p>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="stats-card">
                        <div class="category-icon mb-3">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h5>Quality Guaranteed</h5>
                        <p class="text-muted mb-0">100% authentic grains from local farmers</p>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="stats-card">
                        <div class="category-icon mb-3">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h5>Secure Payment</h5>
                        <p class="text-muted mb-0">Bank transfer with receipt verification</p>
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
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 992 && 
                !sidebar.contains(e.target) && 
                !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('active');
                mainContent.classList.remove('sidebar-open');
            }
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
        
        // Product form submission with AJAX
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
        
        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                if (this.getAttribute('href') !== '#') {
                    e.preventDefault();
                    const targetId = this.getAttribute('href');
                    const targetElement = document.querySelector(targetId);
                    if (targetElement) {
                        window.scrollTo({
                            top: targetElement.offsetTop - 80,
                            behavior: 'smooth'
                        });
                    }
                }
            });
        });
    </script>
</body>
</html>