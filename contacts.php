<?php
require_once 'config.php';
require_once 'functions.php';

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
    <title>Contact & Support | GrainHub</title>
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
        
        .contact-hero {
            padding: 60px 0 40px;
            background: linear-gradient(135deg, rgba(255,51,102,0.1) 0%, rgba(255,71,87,0.05) 100%);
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
        
        .section-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 4px solid var(--primary);
            display: inline-block;
        }
        
        .contact-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            border: 1px solid rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .contact-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(255,51,102,0.15);
            border-color: rgba(255,51,102,0.2);
        }
        
        .contact-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, rgba(255,51,102,0.1), rgba(255,71,87,0.05));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 1.8rem;
            color: var(--primary);
        }
        
        .contact-title {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 1.3rem;
            text-align: center;
        }
        
        .contact-detail {
            color: var(--gray);
            text-align: center;
            line-height: 1.6;
            margin-bottom: 15px;
        }
        
        .contact-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .contact-link:hover {
            color: var(--primary-dark);
            transform: translateX(5px);
        }
        
        .location-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .location-header {
            padding: 25px 30px;
            background: linear-gradient(45deg, var(--primary), var(--secondary));
            color: white;
        }
        
        .location-title {
            font-weight: 700;
            font-size: 1.4rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .location-body {
            padding: 30px;
        }
        
        .location-detail {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }
        
        .location-detail:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .location-icon {
            color: var(--primary);
            font-size: 1.2rem;
            min-width: 24px;
            margin-top: 3px;
        }
        
        .location-text h5 {
            color: var(--dark);
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .location-text p {
            color: var(--gray);
            margin: 0;
            line-height: 1.6;
        }
        
        .map-container {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            height: 400px;
            margin-bottom: 30px;
        }
        
        .map-placeholder {
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, #f8f9fa, #e9ecef);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--gray);
        }
        
        .map-placeholder i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: var(--primary);
        }
        
        .business-hours {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
        }
        
        .hours-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .hours-table tr {
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }
        
        .hours-table tr:last-child {
            border-bottom: none;
        }
        
        .hours-table td {
            padding: 12px 0;
            color: var(--gray);
        }
        
        .hours-table td:first-child {
            font-weight: 600;
            color: var(--dark);
        }
        
        .highlight-day {
            color: var(--primary) !important;
            font-weight: 700 !important;
        }
        
        .support-form {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
        }
        
        .form-control, .form-select {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 12px 15px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 0.25rem rgba(255, 51, 102, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(45deg, var(--primary), var(--secondary));
            border: none;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255,51,102,0.3);
        }
        
        .whatsapp-badge {
            background: #25D366;
            color: white;
            padding: 5px 15px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-left: 10px;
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
        
        @media (max-width: 992px) {
            .hero-title {
                font-size: 2.2rem;
            }
            
            .section-title {
                font-size: 1.7rem;
            }
            
            .contact-card {
                margin-bottom: 20px;
            }
        }
        
        @media (max-width: 768px) {
            .hero-title {
                font-size: 1.8rem;
            }
            
            .hero-subtitle {
                font-size: 1rem;
            }
            
            .contact-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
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
                    <?php if ($order_count > 0): ?>
                    <span class="order-badge"><?php echo $order_count; ?></span>
                    <?php endif; ?>
                </a>
            </div>
            
            <!-- New Contact Link - Active -->
            <div class="nav-item">
                <a href="contact.php" class="nav-link active">
                    <i class="fas fa-phone-alt"></i>
                    <span>Contact support</span>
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
        <section class="contact-hero">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-lg-8">
                        <h1 class="hero-title">Contact & <span class="hero-highlight">Support</span></h1>
                        <p class="hero-subtitle">Get in touch with us for any inquiries, orders, or support. We're here to help you with the freshest grains delivered to your doorstep.</p>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        <a href="tel:0760953366" class="btn btn-primary btn-lg">
                            <i class="fas fa-phone me-2"></i> Call Now
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Contact Cards -->
        <div class="container mb-5">
            <h2 class="section-title">Get in Touch</h2>
            <p class="text-muted mb-4">Multiple ways to reach us</p>
            
            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="contact-card">
                        <div class="contact-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <h3 class="contact-title">Phone Support</h3>
                        <p class="contact-detail">Call us directly for immediate assistance with orders or inquiries</p>
                        <div class="text-center">
                            <?php
                            $phone_numbers = [
                                '0760953366',
                                '0786169688', 
                                '0618170209'
                            ];
                            foreach ($phone_numbers as $phone): ?>
                            <div class="mb-2">
                                <a href="tel:<?php echo $phone; ?>" class="contact-link">
                                    <i class="fas fa-phone"></i> <?php echo $phone; ?>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6">
                    <div class="contact-card">
                        <div class="contact-icon">
                            <i class="fab fa-whatsapp"></i>
                        </div>
                        <h3 class="contact-title">WhatsApp Business</h3>
                        <p class="contact-detail">Chat with us on WhatsApp for quick responses and order placement</p>
                        <div class="text-center">
                            <a href="https://wa.me/255618170209" target="_blank" class="contact-link">
                                <i class="fab fa-whatsapp"></i> +255 618 170 209
                                <span class="whatsapp-badge">Live Chat</span>
                            </a>
                            <p class="small text-muted mt-2">Click to open WhatsApp and start chatting</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6">
                    <div class="contact-card">
                        <div class="contact-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <h3 class="contact-title">Email Us</h3>
                        <p class="contact-detail">Send us an email for detailed inquiries or business proposals</p>
                        <div class="text-center">
                            <a href="mailto:support@grainhub.co.tz" class="contact-link">
                                <i class="fas fa-envelope"></i> support@grainhub.co.tz
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Location & Map Section -->
        <div class="container mb-5">
            <div class="row">
                <div class="col-lg-6">
                    <div class="location-card">
                        <div class="location-header">
                            <h2 class="location-title">
                                <i class="fas fa-map-marker-alt"></i> Our Location
                            </h2>
                        </div>
                        <div class="location-body">
                            <div class="location-detail">
                                <div class="location-icon">
                                    <i class="fas fa-map-pin"></i>
                                </div>
                                <div class="location-text">
                                    <h5>Physical Address</h5>
                                    <p>Wakulima Plaza, House No. 234, Room No. 280<br>
                                    Kisutu Street, Kariakoo<br>
                                    Dar es Salaam, Tanzania</p>
                                </div>
                            </div>
                            
                            <div class="location-detail">
                                <div class="location-icon">
                                    <i class="fas fa-directions"></i>
                                </div>
                                <div class="location-text">
                                    <h5>Directions</h5>
                                    <p>Located in Kariakoo business district, near the central market. Easily accessible from all parts of Dar es Salaam.</p>
                                </div>
                            </div>
                            
                            <div class="location-detail">
                                <div class="location-icon">
                                    <i class="fas fa-landmark"></i>
                                </div>
                                <div class="location-text">
                                    <h5>Landmarks</h5>
                                    <p>Opposite Kariakoo Market main entrance<br>
                                    Next to Wakulima Wholesale Market<br>
                                    5-minute walk from Kariakoo Bus Terminal</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-6">
                    <div class="map-container">
                        <!-- Simple Map Placeholder with embedded Google Maps -->
                        <iframe 
                            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3962.231833206886!2d39.27944227464098!3d-6.820281967317694!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x185c4ed25e3a8f2f%3A0x4b14c7d4a4e0e7a9!2sKariakoo%2C%20Dar%20es%20Salaam%2C%20Tanzania!5e0!3m2!1sen!2s!4v169876543210!5m2!1sen!2s" 
                            width="100%" 
                            height="100%" 
                            style="border:0;" 
                            allowfullscreen="" 
                            loading="lazy" 
                            referrerpolicy="no-referrer-when-downgrade">
                        </iframe>
                    </div>
                    
                    <div class="business-hours">
                        <h4 class="mb-4"><i class="fas fa-clock me-2"></i> Business Hours</h4>
                        <table class="hours-table">
                            <tr>
                                <td>Monday - Friday</td>
                                <td class="text-end">8:00 AM - 8:00 PM</td>
                            </tr>
                            <tr>
                                <td>Saturday</td>
                                <td class="text-end">9:00 AM - 6:00 PM</td>
                            </tr>
                            <tr>
                                <td class="highlight-day">Sunday</td>
                                <td class="text-end highlight-day">10:00 AM - 4:00 PM</td>
                            </tr>
                        </table>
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
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 992 && 
                !sidebar.contains(e.target) && 
                !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('active');
                mainContent.classList.remove('sidebar-open');
            }
        });
        
        // Support Form Submission
        document.getElementById('supportForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            
            // Show loading state
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
            
            // Simulate form submission (in real implementation, this would be an AJAX call)
            setTimeout(() => {
                // Show success message
                const alertDiv = document.createElement('div');
                alertDiv.className = 'alert alert-success alert-dismissible fade show';
                alertDiv.innerHTML = `
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Thank you!</strong> Your message has been sent successfully. We'll contact you within 24 hours.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                
                // Insert before the form
                this.parentNode.insertBefore(alertDiv, this);
                
                // Reset form
                this.reset();
                
                // Reset button
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-paper-plane me-2"></i> Send Message';
                
                // Scroll to alert
                alertDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                // Auto remove alert after 5 seconds
                setTimeout(() => {
                    if (alertDiv.parentNode) {
                        alertDiv.remove();
                    }
                }, 5000);
                
            }, 1500);
        });
        
        // Click to call functionality
        document.querySelectorAll('a[href^="tel:"]').forEach(link => {
            link.addEventListener('click', function(e) {
                const phoneNumber = this.href.replace('tel:', '');
                if (confirm(`Call ${phoneNumber}?`)) {
                    // Allow default behavior (call)
                } else {
                    e.preventDefault();
                }
            });
        });
        
        // WhatsApp click tracking
        document.querySelector('a[href^="https://wa.me/"]').addEventListener('click', function() {
            // In a real implementation, you might want to track this event
            console.log('WhatsApp contact initiated');
        });
        
        // Smooth scroll for page navigation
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