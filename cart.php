<?php
require_once 'config.php';
require_once 'functions.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle cart updates
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_cart'])) {
        foreach ($_POST['quantity'] as $product_id => $quantity) {
            $quantity = intval($quantity);
            if ($quantity <= 0) {
                unset($_SESSION['cart'][$product_id]);
            } else {
                // Check stock and status
                $stmt = $pdo->prepare("SELECT stock, status FROM products WHERE id = ?");
                $stmt->execute([$product_id]);
                $product = $stmt->fetch();
                
                if ($product && $product['status'] == 'active' && $quantity <= $product['stock']) {
                    $_SESSION['cart'][$product_id]['quantity'] = $quantity;
                } elseif ($product['status'] != 'active') {
                    unset($_SESSION['cart'][$product_id]);
                    $_SESSION['error'] = "Product {$product_id} is no longer available and has been removed from your cart.";
                }
            }
        }
        $_SESSION['success'] = "Cart updated successfully!";
        header("Location: cart.php");
        exit();
    }
    
    if (isset($_POST['remove_item'])) {
        $product_id = intval($_POST['product_id']);
        if (isset($_SESSION['cart'][$product_id])) {
            unset($_SESSION['cart'][$product_id]);
            $_SESSION['success'] = "Item removed from cart!";
        }
        header("Location: cart.php");
        exit();
    }
    
    if (isset($_POST['clear_cart'])) {
        $_SESSION['cart'] = [];
        $_SESSION['success'] = "Cart cleared successfully!";
        header("Location: cart.php");
        exit();
    }
}

// Calculate cart totals
$cart_count = 0;
$subtotal = 0;
foreach ($_SESSION['cart'] as $item) {
    $cart_count += $item['quantity'];
    $subtotal += $item['price'] * $item['quantity'];
}
$delivery_fee = ($subtotal >= 50000) ? 0 : 5000;
$total = $subtotal + $delivery_fee;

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
    <title>My Shopping Cart | GrainHub</title>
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
        
        .cart-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }
        
        .cart-item {
            display: flex;
            align-items: center;
            padding: 20px;
            border-bottom: 1px solid #f0f0f0;
            transition: all 0.3s;
        }
        
        .cart-item:hover {
            background: rgba(255,51,102,0.02);
        }
        
        .cart-item-image {
            width: 100px;
            height: 100px;
            border-radius: 12px;
            overflow: hidden;
            margin-right: 20px;
            flex-shrink: 0;
        }
        
        .cart-item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        
        .cart-item:hover .cart-item-image img {
            transform: scale(1.05);
        }
        
        .cart-item-details {
            flex: 1;
        }
        
        .cart-item-title {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 1.1rem;
        }
        
        .cart-item-price {
            color: var(--primary);
            font-weight: 800;
            font-size: 1.3rem;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .quantity-control .btn {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            font-weight: bold;
        }
        
        .quantity-control input {
            width: 80px;
            text-align: center;
            font-weight: 600;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .cart-summary {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.08);
            position: sticky;
            top: 20px;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
            font-size: 1rem;
        }
        
        .summary-total {
            font-weight: 800;
            font-size: 1.4rem;
            color: var(--primary);
            border-bottom: none;
            border-top: 2px solid #f0f0f0;
            margin-top: 15px;
            padding-top: 15px;
        }
        
        .empty-cart {
            text-align: center;
            padding: 60px 20px;
        }
        
        .empty-cart i {
            font-size: 5rem;
            color: #e0e0e0;
            margin-bottom: 25px;
        }
        
        .empty-cart h3 {
            color: var(--dark);
            margin-bottom: 15px;
        }
        
        .empty-cart p {
            color: var(--gray);
            font-size: 1.1rem;
            margin-bottom: 30px;
        }
        
        .checkout-section {
            margin-top: 30px;
        }
        
        .form-control, .form-select {
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 20px;
            border: 2px solid #e0e0e0;
            font-size: 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255,51,102,0.1);
        }
        
        .bank-info {
            background: linear-gradient(135deg, rgba(255,51,102,0.05), rgba(255,71,87,0.03));
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            border-left: 4px solid var(--primary);
        }
        
        .bank-info h5 {
            color: var(--primary);
            margin-bottom: 15px;
            font-weight: 700;
        }
        
        .bank-detail {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
        }
        
        .bank-detail i {
            width: 20px;
            color: var(--primary);
            margin-right: 10px;
        }
        
        .page-title {
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 4px solid var(--primary);
            font-weight: 800;
            color: var(--dark);
        }
        
        .btn-checkout {
            background: linear-gradient(45deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 16px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            width: 100%;
            transition: all 0.3s;
            margin-top: 20px;
        }
        
        .btn-checkout:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255,51,102,0.3);
        }
        
        .cart-actions {
            display: flex;
            gap: 15px;
            margin-top: 25px;
        }
        
        .stock-info {
            font-size: 0.9rem;
            color: var(--gray);
            margin-top: 5px;
        }
        
        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
        }
        
        @media (max-width: 768px) {
            .cart-item {
                flex-direction: column;
                text-align: center;
                padding: 25px;
            }
            
            .cart-item-image {
                margin-right: 0;
                margin-bottom: 20px;
                width: 150px;
                height: 150px;
            }
            
            .quantity-control {
                justify-content: center;
            }
            
            .cart-actions {
                flex-direction: column;
            }
            
            .cart-actions .btn {
                width: 100%;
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
            .cart-item {
                flex-direction: column;
                text-align: center;
                padding: 25px;
            }
            
            .cart-item-image {
                margin-right: 0;
                margin-bottom: 20px;
                width: 150px;
                height: 150px;
            }
            
            .quantity-control {
                justify-content: center;
            }
            
            .cart-actions {
                flex-direction: column;
            }
            
            .cart-actions .btn {
                width: 100%;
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
                <a href="cart.php" class="nav-link active">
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
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container">
            <h1 class="page-title mb-4">
                <i class="fas fa-shopping-cart me-3"></i>Shopping Cart
                <?php if ($cart_count > 0): ?>
                <span class="text-muted" style="font-size: 1.5rem;">(<?php echo $cart_count; ?> item<?php echo $cart_count > 1 ? 's' : ''; ?>)</span>
                <?php endif; ?>
            </h1>
            
            <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px;">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius: 12px;">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-lg-8">
                    <div class="cart-container">
                        <?php if (empty($_SESSION['cart'])): ?>
                        <div class="empty-cart">
                            <i class="fas fa-shopping-cart"></i>
                            <h3>Your cart is empty</h3>
                            <p>Add some delicious grains to get started with your order</p>
                            <a href="products.php" class="btn btn-primary btn-lg px-5">
                                <i class="fas fa-shopping-bag me-2"></i> Browse Products
                            </a>
                        </div>
                        <?php else: ?>
                        <form method="POST" action="">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h4 class="mb-0">Cart Items (<?php echo count($_SESSION['cart']); ?>)</h4>
                                <button type="submit" name="clear_cart" class="btn btn-outline-danger" onclick="return confirm('Are you sure you want to clear your cart?')">
                                    <i class="fas fa-trash me-2"></i> Clear Cart
                                </button>
                            </div>
                            
                            <?php foreach ($_SESSION['cart'] as $product_id => $item): ?>
                            <div class="cart-item">
                                <div class="cart-item-image">
                                    <?php if ($item['image'] && file_exists('uploads/' . $item['image'])): ?>
                                    <img src="uploads/<?php echo $item['image']; ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                                    <?php else: ?>
                                    <img src="https://images.unsplash.com/photo-1592924357228-91a4daadcfea?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" alt="<?php echo htmlspecialchars($item['name']); ?>">
                                    <?php endif; ?>
                                </div>
                                
                                <div class="cart-item-details">
                                    <h5 class="cart-item-title"><?php echo htmlspecialchars($item['name']); ?></h5>
                                    <p class="text-muted mb-2">TZS <?php echo number_format($item['price'], 0); ?>/kg</p>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="quantity-control">
                                            <button type="button" class="btn btn-outline-secondary minus-qty">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                            <input type="number" 
                                                   name="quantity[<?php echo $product_id; ?>]" 
                                                   class="form-control" 
                                                   value="<?php echo $item['quantity']; ?>" 
                                                   min="1" 
                                                   max="<?php echo $item['stock']; ?>">
                                            <button type="button" class="btn btn-outline-secondary plus-qty">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                            <span class="ms-3 text-muted">kg</span>
                                        </div>
                                        
                                        <div class="cart-item-price">
                                            TZS <?php echo number_format($item['price'] * $item['quantity'], 0); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="stock-info">
                                        <i class="fas fa-box"></i> 
                                        <?php echo number_format($item['stock']); ?> kg available
                                    </div>
                                </div>
                                
                                <div class="ms-4">
                                    <button type="submit" name="remove_item" class="btn btn-outline-danger"
                                            onclick="return confirm('Remove this item from cart?')">
                                        <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <div class="cart-actions">
                                <a href="products.php" class="btn btn-outline-primary btn-lg">
                                    <i class="fas fa-arrow-left me-2"></i> Continue Shopping
                                </a>
                                <button type="submit" name="update_cart" class="btn btn-primary btn-lg">
                                    <i class="fas fa-sync-alt me-2"></i> Update Cart
                                </button>
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Checkout Form -->
                    <?php if (!empty($_SESSION['cart'])): ?>
                    <div class="cart-container checkout-section">
                        <h4 class="mb-4"><i class="fas fa-clipboard-check me-2"></i> Complete Your Order</h4>
                        
                        <!-- Payment Information -->
                        <div class="bank-info">
                            <h5><i class="fas fa-university me-2"></i> Payment Information</h5>
                            <div class="bank-detail">
                                <i class="fas fa-bank"></i>
                                <div><strong>Bank:</strong> CRDB BANK</div>
                            </div>
                            <div class="bank-detail">
                                <i class="fas fa-hashtag"></i>
                                <div><strong>Account Number:</strong> 015234788890</div>
                            </div>
                            <div class="bank-detail">
                                <i class="fas fa-user-tie"></i>
                                <div><strong>Account Name:</strong> GRAINHUB LTD</div>
                            </div>
                            <div class="bank-detail">
                                <i class="fas fa-info-circle"></i>
                                <div><small class="text-muted">After payment, upload your receipt in the form below</small></div>
                            </div>
                        </div>
                        
                        <!-- Customer Information Form -->
                        <form method="POST" action="checkout.php" enctype="multipart/form-data" id="checkoutForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Full Name *</label>
                                        <input type="text" name="full_name" class="form-control" required
                                               placeholder="Enter your full name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Phone Number *</label>
                                        <input type="tel" name="phone" class="form-control" required
                                               placeholder="Enter your phone number">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" name="email" class="form-control"
                                       placeholder="Enter your email (optional)">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Delivery Address *</label>
                                <textarea name="address" class="form-control" rows="3" required
                                          placeholder="Enter your complete delivery address"></textarea>
                            </div>
                            
                            <div class="row">
                               
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Region *</label>
                                        <select name="region" class="form-select" required>
                                            <option value="">Select Region</option>
                                            <option value="Dar es Salaam">Dar es Salaam</option>
                                            <option value="Arusha">Arusha</option>
                                            <option value="Mwanza">Mwanza</option>
                                            <option value="Mbeya">Mbeya</option>
                                            <option value="Morogoro">Morogoro</option>
                                            <option value="Tanga">Tanga</option>
                                            <option value="Dodoma">Dodoma</option>
                                            <option value="Moshi">Moshi</option>
                                            <option value="Iringa">Iringa</option>
                                            <option value="Tabora">Tabora</option>
                                            <option value="Kigoma">Kigoma</option>
                                            <option value="Singida">Singida</option>
                                        </select>
                                    </div>
                                </div>
                                 <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Ward *</label>
                                        <input type="text" name="city" class="form-control" required
                                               placeholder="Enter your city or town">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Payment Receipt *</label>
                                <div class="input-group">
                                    <input type="file" name="receipt" class="form-control" 
                                           accept="image/*,.pdf" required id="receiptFile">
                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('receiptFile').click()">
                                        <i class="fas fa-upload"></i>
                                    </button>
                                </div>
                                <small class="text-muted">Upload screenshot or photo of your payment receipt (JPG, PNG)</small>
                                <div id="receiptPreview" class="mt-2" style="display: none;">
                                    <img id="previewImage" src="#" alt="Receipt Preview" style="max-width: 200px; border-radius: 8px;">
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Order Notes (Optional)</label>
                                <textarea name="notes" class="form-control" rows="2" 
                                          placeholder="Special delivery instructions, preferences, or other notes..."></textarea>
                            </div>
                            
                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="termsCheck" required>
                                <label class="form-check-label" for="termsCheck">
                                    I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms & Conditions</a>
                                </label>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" name="checkout" class="btn-checkout">
                                    <i class="fas fa-check-circle me-2"></i> Complete Order
                                </button>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Order Summary -->
                <?php if (!empty($_SESSION['cart'])): ?>
                <div class="col-lg-4">
                    <div class="cart-summary">
                        <h4 class="mb-4"><i class="fas fa-receipt me-2"></i> Order Summary</h4>
                        
                        <div class="summary-row">
                            <span>Subtotal (<?php echo $cart_count; ?> item<?php echo $cart_count > 1 ? 's' : ''; ?>):</span>
                            <span>TZS <?php echo number_format($subtotal, 0); ?></span>
                        </div>
                        
                        <div class="summary-row">
                            <span>Delivery Fee:</span>
                            <span><?php echo $delivery_fee == 0 ? 'FREE' : 'TZS ' . number_format($delivery_fee, 0); ?></span>
                        </div>
                        
                        <?php if ($subtotal < 50000): ?>
                        <div class="summary-row text-muted">
                            <span>Free delivery on orders above TZS 50,000</span>
                            <span>TZS <?php echo number_format(50000 - $subtotal, 0); ?> more</span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="summary-row summary-total">
                            <span>Total Amount:</span>
                            <span>TZS <?php echo number_format($total, 0); ?></span>
                        </div>
                        
                        <div class="mt-4">
                            <div class="alert alert-info" style="border-radius: 10px;">
                                <i class="fas fa-info-circle me-2"></i>
                                <small>Delivery within 2-3 business days. We'll contact you to confirm your order.</small>
                            </div>
                        </div>
                        
                        <div class="text-center mt-4">
                            <small class="text-muted">
                                <i class="fas fa-lock me-1"></i> Secure checkout • 
                                <i class="fas fa-shield-alt me-1 ms-2"></i> Protected payment
                            </small>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Terms & Conditions Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Terms & Conditions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Order Confirmation</h6>
                    <p>All orders are subject to confirmation after payment verification.</p>
                    
                    <h6>2. Delivery</h6>
                    <p>Delivery within 2-3 business days in major cities. Rural areas may take longer.</p>
                    
                    <h6>3. Payment</h6>
                    <p>Payment must be made in full before order processing. Upload your payment receipt.</p>
                    
                    <h6>4. Returns</h6>
                    <p>Returns accepted within 48 hours of delivery for quality issues only.</p>
                    
                    <h6>5. Contact</h6>
                    <p>For any queries, contact us at support@grainhub.co.tz or call +255 789 456 123.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">I Understand</button>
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
        document.querySelectorAll('.minus-qty').forEach(btn => {
            btn.addEventListener('click', function() {
                const input = this.nextElementSibling;
                let value = parseInt(input.value) - 1;
                if (value < 1) value = 1;
                input.value = value;
            });
        });
        
        document.querySelectorAll('.plus-qty').forEach(btn => {
            btn.addEventListener('click', function() {
                const input = this.previousElementSibling;
                const max = parseInt(input.max);
                let value = parseInt(input.value) + 1;
                if (value > max) value = max;
                input.value = value;
            });
        });
        
        // Receipt file preview
        const receiptFile = document.getElementById('receiptFile');
        const receiptPreview = document.getElementById('receiptPreview');
        const previewImage = document.getElementById('previewImage');
        
        if (receiptFile) {
            receiptFile.addEventListener('change', function() {
                const file = this.files[0];
                if (file && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewImage.src = e.target.result;
                        receiptPreview.style.display = 'block';
                    }
                    reader.readAsDataURL(file);
                } else {
                    receiptPreview.style.display = 'none';
                }
            });
        }
        
        // Form validation
        const checkoutForm = document.getElementById('checkoutForm');
        if (checkoutForm) {
            checkoutForm.addEventListener('submit', function(e) {
                const required = this.querySelectorAll('[required]');
                let valid = true;
                
                required.forEach(field => {
                    if (!field.value.trim()) {
                        valid = false;
                        field.classList.add('is-invalid');
                    } else {
                        field.classList.remove('is-invalid');
                    }
                });
                
                // Check terms checkbox
                const termsCheck = document.getElementById('termsCheck');
                if (!termsCheck.checked) {
                    valid = false;
                    termsCheck.classList.add('is-invalid');
                    showNotification('Please agree to the Terms & Conditions', 'warning');
                } else {
                    termsCheck.classList.remove('is-invalid');
                }
                
                if (!valid) {
                    e.preventDefault();
                    showNotification('Please fill in all required fields correctly', 'danger');
                }
            });
        }
        
        // Show notification function
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `alert alert-${type} notification-toast`;
            notification.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : 
                                      type === 'warning' ? 'exclamation-triangle' : 
                                      'exclamation-circle'} me-2"></i>
                    <span>${message}</span>
                    <button type="button" class="btn-close ms-auto" onclick="this.parentElement.parentElement.remove()"></button>
                </div>
            `;
            
            document.getElementById('notificationContainer').appendChild(notification);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 5000);
        }
        
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert:not(.notification-toast)');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>