<?php
require_once 'config.php';
require_once 'functions.php';

// Initialize variables
$tracking_number = '';
$order = null;
$order_items = [];
$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['track_order'])) {
        $tracking_number = clean_input($_POST['tracking_number']);
        
        if (empty($tracking_number)) {
            $error = "Please enter your tracking number.";
        } else {
            // Get order by order_number (tracking number)
            $stmt = $pdo->prepare("
                SELECT o.*, 
                       c.name, c.phone, c.email, c.address, c.city, c.region
                FROM orders o
                LEFT JOIN customers c ON o.customer_id = c.id
                WHERE o.order_number = ?
            ");
            
            $stmt->execute([$tracking_number]);
            $order = $stmt->fetch();
            
            if ($order) {
                // Get order items
                $stmt = $pdo->prepare("
                    SELECT oi.*, p.name, p.image, p.category, p.price as unit_price
                    FROM order_items oi
                    JOIN products p ON oi.product_id = p.id
                    WHERE oi.order_id = ?
                ");
                $stmt->execute([$order['id']]);
                $order_items = $stmt->fetchAll();
                
                $success = "Order found!";
            } else {
                $error = "Order not found. Please check your tracking number.";
            }
        }
    }
}

// If there's customer_id in session, get their recent orders
$customer_orders = [];
if (isset($_SESSION['customer_id'])) {
    $stmt = $pdo->prepare("
        SELECT id, order_number, total_amount, status, created_at 
        FROM orders 
        WHERE customer_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$_SESSION['customer_id']]);
    $customer_orders = $stmt->fetchAll();
}

// Get cart count for sidebar
$cart_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'];
    }
}

// Get order count for logged-in customers
$order_count = 0;
if (isset($_SESSION['customer_id'])) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE customer_id = ? AND status != 'cancelled'");
    $stmt->execute([$_SESSION['customer_id']]);
    $order_count = $stmt->fetch()['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Your Order | GrainHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="sidebar.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #ff3366;
            --primary-dark: #e02957;
            --secondary: #ff4757;
            --dark: #2d3436;
            --light: #f8f9fa;
            --gray: #636e72;
            --info: #0984e3;
            --success: #00b894;
            --warning: #fdcb6e;
            --danger: #d63031;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        
        .tracking-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .tracking-form {
            background: linear-gradient(135deg, rgba(255,51,102,0.05), rgba(255,71,87,0.03));
            border-radius: 15px;
            padding: 30px;
            border: 2px dashed rgba(255,51,102,0.2);
        }
        
        .page-title {
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 4px solid var(--primary);
            font-weight: 800;
            color: var(--dark);
            font-size: 2.2rem;
        }
        
        .title-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-right: 15px;
        }
        
        .form-control-lg {
            border-radius: 12px;
            padding: 18px 20px;
            font-size: 1.1rem;
            border: 2px solid #e0e0e0;
            transition: all 0.3s;
        }
        
        .form-control-lg:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(255,51,102,0.1);
        }
        
        .btn-track {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s;
        }
        
        .btn-track:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 25px rgba(255,51,102,0.3);
        }
        
        .order-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            margin-bottom: 25px;
            border-left: 5px solid var(--primary);
            transition: all 0.3s;
        }
        
        .order-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 35px rgba(255,51,102,0.15);
        }
        
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .order-id {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--dark);
        }
        
        .tracking-number {
            background: rgba(9, 132, 227, 0.1);
            color: var(--info);
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .order-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .meta-item {
            display: flex;
            flex-direction: column;
        }
        
        .meta-label {
            font-size: 0.85rem;
            color: var(--gray);
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .meta-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--dark);
        }
        
        .status-badge {
            padding: 8px 20px;
            border-radius: 25px;
            font-weight: 700;
            font-size: 0.9rem;
            display: inline-block;
        }
        
        .status-pending {
            background: rgba(253, 203, 110, 0.2);
            color: #e17055;
        }
        
        .status-processing {
            background: rgba(9, 132, 227, 0.2);
            color: var(--info);
        }
        
        .status-shipped {
            background: rgba(155, 89, 182, 0.2);
            color: #8e44ad;
        }
        
        .status-delivered {
            background: rgba(0, 184, 148, 0.2);
            color: var(--success);
        }
        
        .status-cancelled {
            background: rgba(214, 48, 49, 0.2);
            color: var(--danger);
        }
        
        .status-completed {
            background: rgba(46, 204, 113, 0.2);
            color: #27ae60;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        
        .items-table th {
            background: rgba(255,51,102,0.05);
            padding: 15px;
            text-align: left;
            font-weight: 700;
            color: var(--dark);
            border-bottom: 2px solid rgba(255,51,102,0.1);
        }
        
        .items-table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }
        
        .product-image-cell {
            width: 80px;
        }
        
        .product-image-cell img {
            width: 70px;
            height: 70px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #f0f0f0;
        }
        
        .timeline-container {
            position: relative;
            padding: 30px 0;
        }
        
        .timeline {
            position: relative;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            width: 4px;
            background: #e0e0e0;
            top: 0;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
        }
        
        .timeline-item {
            padding: 20px 40px;
            position: relative;
            width: 50%;
            box-sizing: border-box;
            margin-bottom: 30px;
        }
        
        .timeline-item:nth-child(odd) {
            left: 0;
        }
        
        .timeline-item:nth-child(even) {
            left: 50%;
        }
        
        .timeline-item::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            background: white;
            border: 4px solid var(--primary);
            border-radius: 50%;
            top: 25px;
            right: -10px;
            z-index: 1;
        }
        
        .timeline-item:nth-child(even)::after {
            left: -10px;
        }
        
        .timeline-content {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
            position: relative;
        }
        
        .timeline-date {
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 10px;
            font-size: 0.9rem;
        }
        
        .timeline-title {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        .timeline-description {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .recent-orders {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            margin-top: 40px;
        }
        
        .recent-order-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            border-bottom: 1px solid #f0f0f0;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .recent-order-item:hover {
            background: rgba(255,51,102,0.05);
            transform: translateX(5px);
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        
        .empty-state i {
            font-size: 5rem;
            color: #e0e0e0;
            margin-bottom: 25px;
        }
        
        .alert-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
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
            .timeline::before {
                left: 31px;
            }
            
            .timeline-item {
                width: 100%;
                padding-left: 70px;
                padding-right: 25px;
            }
            
            .timeline-item:nth-child(even) {
                left: 0;
            }
            
            .timeline-item::after {
                left: 21px !important;
            }
            
            .tracking-container {
                padding: 20px;
            }
            
            .order-header {
                flex-direction: column;
                gap: 15px;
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
            
            <div class="nav-item">
                <a href="track_order.php" class="nav-link active">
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
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container py-5">
            <!-- Page Header -->
            <div class="d-flex align-items-center mb-5">
                <div class="title-icon">
                    <i class="fas fa-truck"></i>
                </div>
                <div>
                    <h1 class="page-title mb-1">Track Your Order</h1>
                    <p class="text-muted">Enter your order number to check order status and delivery details</p>
                </div>
            </div>
            
            <!-- Alerts -->
            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius: 12px;">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if ($success && $order): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px;">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <!-- Tracking Form -->
            <div class="tracking-container mb-5">
                <div class="row align-items-center">
                    <div class="col-lg-8">
                        <div class="tracking-form">
                            <h4 class="mb-4"><i class="fas fa-search me-2"></i>Find Your Order</h4>
                            <form method="POST" action="">
                                <div class="input-group mb-3">
                                    <input type="text" name="tracking_number" 
                                           class="form-control form-control-lg" 
                                           placeholder="Enter your order number (e.g., ORD20231215001)" 
                                           value="<?php echo htmlspecialchars($tracking_number); ?>"
                                           required>
                                    <button type="submit" name="track_order" class="btn btn-track">
                                        <i class="fas fa-search me-2"></i> Track Order
                                    </button>
                                </div>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    You can find your order number in your order confirmation email or receipt.
                                </small>
                            </form>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="text-center">
                            <i class="fas fa-shipping-fast fa-5x text-primary mb-3"></i>
                            <h5>Real-time Tracking</h5>
                            <p class="text-muted">Track your order from processing to delivery</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if ($order): ?>
            <!-- Order Details -->
            <div class="tracking-container">
                <div class="order-card">
                    <div class="order-header">
                        <div>
                            <h3 class="order-id">Order #<?php echo $order['id']; ?></h3>
                            <div class="mt-2">
                                <span class="tracking-number">
                                    <i class="fas fa-hashtag me-2"></i>
                                    Order Number: <?php echo $order['order_number']; ?>
                                </span>
                            </div>
                        </div>
                        <div>
                            <?php
                            $status_class = 'status-pending';
                            switch (strtolower($order['status'])) {
                                case 'processing':
                                    $status_class = 'status-processing';
                                    break;
                                case 'shipped':
                                    $status_class = 'status-shipped';
                                    break;
                                case 'delivered':
                                    $status_class = 'status-delivered';
                                    break;
                                case 'cancelled':
                                    $status_class = 'status-cancelled';
                                    break;
                                case 'completed':
                                    $status_class = 'status-completed';
                                    break;
                            }
                            ?>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo ucfirst($order['status']); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="order-meta">
                        <div class="meta-item">
                            <span class="meta-label">Order Date</span>
                            <span class="meta-value"><?php echo date('F j, Y, g:i A', strtotime($order['order_date'])); ?></span>
                        </div>
                        <div class="meta-item">
                            <span class="meta-label">Total Amount</span>
                            <span class="meta-value">TZS <?php echo number_format($order['total_amount'], 0); ?></span>
                        </div>
                        <div class="meta-item">
                            <span class="meta-label">Payment Method</span>
                            <span class="meta-value">Bank Transfer</span>
                        </div>
                        <div class="meta-item">
                            <span class="meta-label">Delivery Type</span>
                            <span class="meta-value"><?php echo $order['delivery_type'] ?? 'Standard Delivery'; ?></span>
                        </div>
                    </div>
                    
                    <!-- Order Items -->
                    <h5 class="mb-4"><i class="fas fa-boxes me-2"></i>Order Items</h5>
                    <div class="table-responsive">
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Unit Price</th>
                                    <th>Quantity</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($order_items as $item): ?>
                                <tr>
                                    <td class="product-image-cell">
                                        <div class="d-flex align-items-center">
                                            <?php if ($item['image'] && file_exists('uploads/' . $item['image'])): ?>
                                            <img src="uploads/<?php echo htmlspecialchars($item['image']); ?>" 
                                                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                                                 class="me-3">
                                            <?php else: ?>
                                            <div class="bg-light rounded d-flex align-items-center justify-content-center me-3" 
                                                 style="width: 70px; height: 70px;">
                                                <i class="fas fa-image text-muted"></i>
                                            </div>
                                            <?php endif; ?>
                                            <div>
                                                <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                                <div class="text-muted small"><?php echo htmlspecialchars($item['category']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>TZS <?php echo number_format($item['unit_price'], 0); ?></td>
                                    <td><?php echo number_format($item['quantity']); ?> kg</td>
                                    <td><strong>TZS <?php echo number_format($item['price'] * $item['quantity'], 0); ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end"><strong>Subtotal:</strong></td>
                                    <td><strong>TZS <?php echo number_format($order['total_amount'] - ($order['delivery_fee'] ?? 0), 0); ?></strong></td>
                                </tr>
                                <?php if (isset($order['delivery_fee']) && $order['delivery_fee'] > 0): ?>
                                <tr>
                                    <td colspan="3" class="text-end"><strong>Delivery Fee:</strong></td>
                                    <td><strong>TZS <?php echo number_format($order['delivery_fee'], 0); ?></strong></td>
                                </tr>
                                <?php endif; ?>
                                <tr>
                                    <td colspan="3" class="text-end" style="font-size: 1.2rem;"><strong>Total:</strong></td>
                                    <td style="font-size: 1.2rem;"><strong class="text-primary">TZS <?php echo number_format($order['total_amount'], 0); ?></strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    
                    <!-- Order Timeline -->
                    <h5 class="mb-4"><i class="fas fa-history me-2"></i>Order Timeline</h5>
                    <div class="timeline-container">
                        <div class="timeline">
                            <?php
                            // Define timeline events based on order status
                            $timeline_events = [
                                [
                                    'date' => date('F j, Y, g:i A', strtotime($order['order_date'])),
                                    'title' => 'Order Placed',
                                    'description' => 'Your order has been received and is being processed.',
                                    'icon' => 'fas fa-shopping-cart',
                                    'active' => true
                                ]
                            ];
                            
                            // Add processing event if order is beyond pending
                            if (in_array(strtolower($order['status']), ['processing', 'shipped', 'delivered', 'completed'])) {
                                $timeline_events[] = [
                                    'date' => date('F j, Y, g:i A', strtotime($order['order_date'] . ' +1 hour')),
                                    'title' => 'Processing',
                                    'description' => 'Your order is being prepared for shipment.',
                                    'icon' => 'fas fa-cog',
                                    'active' => true
                                ];
                            }
                            
                            // Add shipped event if order is shipped or beyond
                            if (in_array(strtolower($order['status']), ['shipped', 'delivered', 'completed'])) {
                                $timeline_events[] = [
                                    'date' => isset($order['shipped_at']) ? 
                                             date('F j, Y, g:i A', strtotime($order['shipped_at'])) :
                                             date('F j, Y, g:i A', strtotime($order['order_date'] . ' +1 day')),
                                    'title' => 'Shipped',
                                    'description' => 'Your order has been shipped and is on its way.',
                                    'icon' => 'fas fa-shipping-fast',
                                    'active' => true
                                ];
                            }
                            
                            // Add delivered/completed event
                            if (in_array(strtolower($order['status']), ['delivered', 'completed'])) {
                                $timeline_events[] = [
                                    'date' => isset($order['delivered_at']) ? 
                                             date('F j, Y, g:i A', strtotime($order['delivered_at'])) :
                                             date('F j, Y, g:i A', strtotime($order['order_date'] . ' +2 days')),
                                    'title' => ucfirst($order['status']),
                                    'description' => $order['status'] == 'delivered' ? 
                                        'Your order has been delivered successfully.' : 
                                        'Your order has been completed.',
                                    'icon' => 'fas fa-check-circle',
                                    'active' => true
                                ];
                            }
                            
                            // Add cancelled event if order is cancelled
                            if (strtolower($order['status']) == 'cancelled') {
                                $timeline_events[] = [
                                    'date' => date('F j, Y, g:i A', strtotime($order['updated_at'])),
                                    'title' => 'Cancelled',
                                    'description' => 'Your order has been cancelled.',
                                    'icon' => 'fas fa-times-circle',
                                    'active' => true
                                ];
                            }
                            
                            foreach ($timeline_events as $index => $event):
                            ?>
                            <div class="timeline-item <?php echo $index % 2 == 0 ? 'left' : 'right'; ?>">
                                <div class="timeline-content">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="timeline-icon me-3" style="color: <?php echo $event['active'] ? 'var(--primary)' : 'var(--gray)'; ?>;">
                                            <i class="<?php echo $event['icon']; ?> fa-lg"></i>
                                        </div>
                                        <div>
                                            <div class="timeline-date"><?php echo $event['date']; ?></div>
                                            <h6 class="timeline-title mb-1"><?php echo $event['title']; ?></h6>
                                            <p class="timeline-description mb-0"><?php echo $event['description']; ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Customer Information -->
                    <div class="row mt-5">
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <h6 class="card-title mb-3"><i class="fas fa-user me-2"></i>Customer Information</h6>
                                    <div class="mb-2">
                                        <small class="text-muted">Name:</small>
                                        <div><?php echo htmlspecialchars($order['name']); ?></div>
                                    </div>
                                    <div class="mb-2">
                                        <small class="text-muted">Phone:</small>
                                        <div><?php echo htmlspecialchars($order['phone']); ?></div>
                                    </div>
                                    <?php if (!empty($order['email'])): ?>
                                    <div class="mb-2">
                                        <small class="text-muted">Email:</small>
                                        <div><?php echo htmlspecialchars($order['email']); ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <h6 class="card-title mb-3"><i class="fas fa-truck me-2"></i>Delivery Information</h6>
                                    <div class="mb-2">
                                        <small class="text-muted">Address:</small>
                                        <div><?php echo htmlspecialchars($order['address']); ?></div>
                                    </div>
                                    <div class="mb-2">
                                        <small class="text-muted">City/Town:</small>
                                        <div><?php echo htmlspecialchars($order['city']); ?></div>
                                    </div>
                                    <div class="mb-2">
                                        <small class="text-muted">Region:</small>
                                        <div><?php echo htmlspecialchars($order['region']); ?></div>
                                    </div>
                                    <?php if (!empty($order['delivery_notes'])): ?>
                                    <div class="mb-2">
                                        <small class="text-muted">Delivery Notes:</small>
                                        <div><?php echo htmlspecialchars($order['delivery_notes']); ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Help Section -->
                    <div class="mt-5 p-4 rounded" style="background: rgba(255,51,102,0.05);">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h5><i class="fas fa-question-circle me-2"></i>Need Help?</h5>
                                <p class="mb-0">If you have any questions about your order, please contact our customer support.</p>
                            </div>
                            <div class="col-md-4 text-end">
                                <a href="mailto:support@grainhub.co.tz" class="btn btn-outline-primary">
                                    <i class="fas fa-envelope me-2"></i> Contact Support
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Recent Orders (Logged-in Customers Only) -->
            <?php if (!empty($customer_orders) && !$order): ?>
            <div class="recent-orders">
                <h4 class="mb-4"><i class="fas fa-history me-2"></i>Your Recent Orders</h4>
                <p class="text-muted mb-4">Click on an order to track its status</p>
                
                <div class="list-group">
                    <?php foreach ($customer_orders as $customer_order): ?>
                    <div class="recent-order-item" onclick="trackOrder('<?php echo $customer_order['order_number']; ?>')">
                        <div>
                            <h6 class="mb-1">Order #<?php echo $customer_order['id']; ?></h6>
                            <div class="text-muted small">
                                <i class="far fa-calendar me-1"></i>
                                <?php echo date('F j, Y', strtotime($customer_order['created_at'])); ?>
                                <i class="fas fa-hashtag ms-3 me-1"></i>
                                <?php echo $customer_order['order_number']; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="mb-1">
                                <strong>TZS <?php echo number_format($customer_order['total_amount'], 0); ?></strong>
                            </div>
                            <?php
                            $status_class = 'status-pending';
                            switch (strtolower($customer_order['status'])) {
                                case 'processing': $status_class = 'status-processing'; break;
                                case 'shipped': $status_class = 'status-shipped'; break;
                                case 'delivered': $status_class = 'status-delivered'; break;
                                case 'cancelled': $status_class = 'status-cancelled'; break;
                                case 'completed': $status_class = 'status-completed'; break;
                            }
                            ?>
                            <span class="status-badge <?php echo $status_class; ?>" style="font-size: 0.75rem;">
                                <?php echo ucfirst($customer_order['status']); ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="text-center mt-4">
                    <a href="my_orders.php" class="btn btn-outline-primary">
                        <i class="fas fa-list me-2"></i> View All Orders
                    </a>
                </div>
            </div>
            <?php elseif (isset($_SESSION['customer_id']) && !$order): ?>
            <div class="recent-orders">
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <h4>No Recent Orders</h4>
                    <p class="text-muted">You haven't placed any orders yet.</p>
                    <a href="products.php" class="btn btn-primary">
                        <i class="fas fa-shopping-bag me-2"></i> Start Shopping
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Order Status Legend -->
            <div class="tracking-container mt-4">
                <h5 class="mb-3"><i class="fas fa-info-circle me-2"></i>Order Status Guide</h5>
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-pending me-3" style="min-width: 100px;">Pending</span>
                            <small class="text-muted">Order received, awaiting processing</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-processing me-3" style="min-width: 100px;">Processing</span>
                            <small class="text-muted">Order being prepared for shipment</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-shipped me-3" style="min-width: 100px;">Shipped</span>
                            <small class="text-muted">Order is on its way</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-delivered me-3" style="min-width: 100px;">Delivered</span>
                            <small class="text-muted">Order successfully delivered</small>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-completed me-3" style="min-width: 100px;">Completed</span>
                            <small class="text-muted">Order completed successfully</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="d-flex align-items-center">
                            <span class="status-badge status-cancelled me-3" style="min-width: 100px;">Cancelled</span>
                            <small class="text-muted">Order has been cancelled</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Container -->
    <div id="alertContainer"></div>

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
        
        // Auto-focus on tracking input
        const trackingInput = document.querySelector('input[name="tracking_number"]');
        if (trackingInput && !trackingInput.value) {
            trackingInput.focus();
        }
        
        // Check if tracking number is in URL parameter
        const urlParams = new URLSearchParams(window.location.search);
        const trackingParam = urlParams.get('tracking_number');
        if (trackingParam) {
            if (trackingInput) {
                trackingInput.value = trackingParam;
                // Auto-submit the form
                const form = trackingInput.closest('form');
                if (form) {
                    form.submit();
                }
            }
        }
        
        // Function to track order from recent orders
        function trackOrder(orderNumber) {
            if (trackingInput) {
                trackingInput.value = orderNumber;
                const form = trackingInput.closest('form');
                if (form) {
                    form.submit();
                }
            }
        }
        
        // Print order button
        const printOrderBtn = document.createElement('button');
        printOrderBtn.className = 'btn btn-outline-secondary';
        printOrderBtn.innerHTML = '<i class="fas fa-print me-2"></i> Print Order Details';
        printOrderBtn.onclick = function() {
            window.print();
        };
        
        // Add print button to order header if order exists
        const orderHeader = document.querySelector('.order-header');
        if (orderHeader) {
            orderHeader.appendChild(printOrderBtn);
        }
        
        // Show notification function
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `alert alert-${type} alert-dismissible fade show`;
            notification.style.position = 'fixed';
            notification.style.top = '20px';
            notification.style.right = '20px';
            notification.style.zIndex = '9999';
            notification.style.minWidth = '300px';
            notification.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            document.body.appendChild(notification);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 5000);
        }
        
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Order status timeline animation
        document.addEventListener('DOMContentLoaded', function() {
            const timelineItems = document.querySelectorAll('.timeline-item');
            timelineItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    item.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 200);
            });
        });
        
        // Keyboard shortcut for tracking (Ctrl/Cmd + T)
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 't') {
                e.preventDefault();
                if (trackingInput) {
                    trackingInput.focus();
                }
            }
        });
    </script>
</body>
</html>