<?php
require_once 'config.php';
require_once 'functions.php';

// Check if we have success data
if (!isset($_SESSION['order_success'])) {
    header("Location: cart.php");
    exit();
}

$order_data = $_SESSION['order_success'];
$cart_count = 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation | GrainHub</title>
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
        
        .success-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            max-width: 800px;
            margin: 40px auto;
        }
        
        .success-icon {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            font-size: 3rem;
            color: white;
            animation: bounce 1s ease infinite alternate;
        }
        
        @keyframes bounce {
            0% { transform: translateY(0); }
            100% { transform: translateY(-10px); }
        }
        
        .order-details {
            background: rgba(255,51,102,0.05);
            border-radius: 15px;
            padding: 25px;
            margin: 30px 0;
        }
        
        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
        }
        
        .detail-row:last-child {
            border-bottom: none;
        }
        
        .order-items {
            margin: 25px 0;
        }
        
        .order-item {
            display: flex;
            justify-content: space-between;
            padding: 15px;
            background: white;
            border-radius: 10px;
            margin-bottom: 10px;
            border: 1px solid #f0f0f0;
        }
        
        .whatsapp-btn {
            background: #25D366;
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin: 20px 0;
            transition: all 0.3s;
        }
        
        .whatsapp-btn:hover {
            background: #128C7E;
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(37, 211, 102, 0.3);
        }
        
        .btn-print {
            background: var(--dark);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s;
        }
        
        .btn-print:hover {
            background: #1a252f;
            transform: translateY(-2px);
        }
        
        @media print {
            .no-print {
                display: none !important;
            }
            
            .success-container {
                box-shadow: none;
                margin: 0;
                padding: 20px;
            }
            
            .whatsapp-btn, .btn-print {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle -->
    <button class="sidebar-toggle no-print" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <nav class="sidebar no-print" id="sidebar">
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
                <a href="track_order.php" class="nav-link">
                    <i class="fas fa-truck"></i>
                    <span>Track Order</span>
                   
                   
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
            <div class="success-container">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                
                <h1 class="text-center mb-3">Order Confirmed!</h1>
                <p class="text-center text-muted mb-4">
                    Thank you for your order. We've received your payment and will process your order shortly.
                </p>
                
                <div class="text-center mb-4">
                    <h2 class="text-primary">Order #<?php echo $order_data['order_number']; ?></h2>
                    <p class="text-muted"><?php echo date('F d, Y - h:i A', strtotime($order_data['order_date'])); ?></p>
                </div>
                
                <!-- Customer Details -->
                <div class="order-details">
                    <h4><i class="fas fa-user me-2"></i> Customer Details</h4>
                    <div class="detail-row">
                        <span>Name:</span>
                        <strong><?php echo htmlspecialchars($order_data['customer_name']); ?></strong>
                    </div>
                    <div class="detail-row">
                        <span>Phone:</span>
                        <strong><?php echo htmlspecialchars($order_data['customer_phone']); ?></strong>
                    </div>
                    <?php if (!empty($order_data['customer_email'])): ?>
                    <div class="detail-row">
                        <span>Email:</span>
                        <strong><?php echo htmlspecialchars($order_data['customer_email']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <span>Delivery Address:</span>
                        <strong><?php echo htmlspecialchars($order_data['delivery_address']); ?></strong>
                    </div>
                </div>
                
                <!-- Order Items -->
                <div class="order-items">
                    <h4><i class="fas fa-box me-2"></i> Order Items</h4>
                    <?php foreach ($order_data['items'] as $item): ?>
                    <div class="order-item">
                        <div>
                            <strong><?php echo htmlspecialchars($item['name']); ?></strong><br>
                            <small><?php echo $item['quantity']; ?> kg × TZS <?php echo number_format($item['price']); ?>/kg</small>
                        </div>
                        <div class="text-end">
                            <strong>TZS <?php echo number_format($item['total']); ?></strong>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Order Summary -->
                <div class="order-details">
                    <h4><i class="fas fa-receipt me-2"></i> Order Summary</h4>
                    <div class="detail-row">
                        <span>Subtotal:</span>
                        <strong>TZS <?php echo number_format($order_data['subtotal']); ?></strong>
                    </div>
                    <div class="detail-row">
                        <span>Delivery Fee:</span>
                        <strong><?php echo $order_data['delivery_fee'] == 0 ? 'FREE' : 'TZS ' . number_format($order_data['delivery_fee']); ?></strong>
                    </div>
                    <div class="detail-row summary-total">
                        <span>Total Amount:</span>
                        <strong class="text-primary">TZS <?php echo number_format($order_data['total_amount']); ?></strong>
                    </div>
                </div>
                
                <!-- Next Steps -->
                <div class="alert alert-info mt-4">
                    <h5><i class="fas fa-info-circle me-2"></i> What's Next?</h5>
                    <ol class="mb-0">
                        <li>We will verify your payment receipt within 24 hours</li>
                        <li>You will receive a confirmation call from our team</li>
                        <li>Your order will be delivered within 2-3 business days</li>
                        <li>Keep your order number for reference: <strong><?php echo $order_data['order_number']; ?></strong></li>
                    </ol>
                </div>
                
                <!-- Action Buttons -->
                <div class="text-center mt-5 no-print">
                    <button onclick="window.print()" class="btn-print">
                        <i class="fas fa-print me-2"></i> Print Receipt
                    </button>
                    
                    <a href="https://wa.me/255760953366?text=Hello%20GrainHub%2C%20I%20just%20placed%20an%20order%20%23<?php echo $order_data['order_number']; ?>%20and%20would%20like%20to%20confirm%20the%20details." 
                       target="_blank" class="whatsapp-btn">
                        <i class="fab fa-whatsapp me-2"></i> Contact Support on WhatsApp
                    </a>
                    
                    <a href="products.php" class="btn btn-primary btn-lg mt-3">
                        <i class="fas fa-shopping-bag me-2"></i> Continue Shopping
                    </a>
                </div>
            </div>
        </div>
    </div>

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
        
        // Auto-remove success data after 5 minutes
        setTimeout(() => {
            fetch('clear_order_session.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        console.log('Order session cleared');
                    }
                });
        }, 5 * 60 * 1000); // 5 minutes
    </script>
</body>
</html>
<?php
// Clear the success data after displaying
unset($_SESSION['order_success']);
?>