<?php
require_once 'config.php';

// Clean input data
function clean_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Check if admin is logged in
function is_admin_logged_in() {
    return isset($_SESSION['admin_id']) && isset($_SESSION['admin_email']);
}

// Get products with optional filters
function get_products($limit = null, $featured = false, $category = null, $in_stock = true) {
    global $pdo;
    
    $sql = "SELECT * FROM products";
    $params = [];
    
    $conditions = [];
    if ($in_stock) {
        $conditions[] = "stock > 0";
    }
    
    if ($featured) {
        $conditions[] = "featured = 1";
    }
    
    if ($category) {
        $conditions[] = "category = ?";
        $params[] = $category;
    }
    
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    if ($limit) {
        $sql .= " LIMIT " . intval($limit);
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetchAll();
}

// Get admin info
function get_admin($id) {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
    $stmt->execute([$id]);
    
    return $stmt->fetch();
}

// Get product categories with counts
function get_product_categories() {
    global $pdo;
    
    $categories = [
        ['name' => 'Cereals', 'icon' => 'fas fa-seedling', 'count' => 0],
        ['name' => 'Legumes', 'icon' => 'fas fa-leaf', 'count' => 0],
        ['name' => 'Seeds', 'icon' => 'fas fa-seedling', 'count' => 0],
        ['name' => 'Flour', 'icon' => 'fas fa-wheat-awn', 'count' => 0],
        ['name' => 'Animal Feed', 'icon' => 'fas fa-haykal', 'count' => 0],
    ];
    
    // Get actual counts from database
    foreach ($categories as &$category) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE category = ? AND stock > 0");
        $stmt->execute([$category['name']]);
        $result = $stmt->fetch();
        $category['count'] = $result['count'];
    }
    
    return $categories;
}

// Get trending products (FIXED: Corrected parameter binding)
function get_trending_products($limit = 4) {
    global $pdo;
    
    // For now, get featured products as trending
    $sql = "SELECT * FROM products WHERE stock > 0 AND featured = 1 ORDER BY created_at DESC";
    
    // Add LIMIT without parameter binding (bindParam doesn't work well with LIMIT)
    if ($limit) {
        $sql .= " LIMIT " . intval($limit);
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    
    return $stmt->fetchAll();
}

// Calculate cart total
function calculate_cart_total($cart_items) {
    $total = 0;
    foreach ($cart_items as $item) {
        $total += $item['price'] * $item['quantity'];
    }
    return $total;
}

// Format price with currency
function format_price($price) {
    return 'TZS ' . number_format($price, 0);
}

// Get order status color
function get_status_color($status) {
    $colors = [
        'pending' => '#fdcb6e',
        'processing' => '#0984e3',
        'delivered' => '#00b894',
        'cancelled' => '#d63031'
    ];
    
    return $colors[$status] ?? '#636e72';
}

// Get order status badge
function get_status_badge($status) {
    $classes = [
        'pending' => 'badge bg-warning',
        'processing' => 'badge bg-info',
        'delivered' => 'badge bg-success',
        'cancelled' => 'badge bg-danger'
    ];
    
    $class = $classes[$status] ?? 'badge bg-secondary';
    $text = ucfirst($status);
    
    return "<span class='{$class}'>{$text}</span>";
}

// Send notification email
function send_notification_email($to, $subject, $message) {
    // In a real application, implement email sending
    // For now, just log it
    error_log("Email to {$to}: {$subject} - {$message}");
    return true;
}

// Generate order number
function generate_order_number() {
    return 'GH' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

// Validate user input
function validate_input($data, $rules) {
    $errors = [];
    
    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? '';
        
        if (in_array('required', $rule) && empty($value)) {
            $errors[$field] = ucfirst($field) . ' is required';
        }
        
        if (in_array('email', $rule) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $errors[$field] = 'Invalid email format';
        }
        
        if (in_array('numeric', $rule) && !is_numeric($value)) {
            $errors[$field] = ucfirst($field) . ' must be a number';
        }
        
        if (isset($rule['min']) && strlen($value) < $rule['min']) {
            $errors[$field] = ucfirst($field) . ' must be at least ' . $rule['min'] . ' characters';
        }
        
        if (isset($rule['max']) && strlen($value) > $rule['max']) {
            $errors[$field] = ucfirst($field) . ' must not exceed ' . $rule['max'] . ' characters';
        }
    }
    
    return $errors;
}

// Upload image
function upload_image($file, $target_dir = 'uploads/') {
    $target_file = $target_dir . basename($file['name']);
    $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
    
    // Check if image file is actual image
    $check = getimagesize($file['tmp_name']);
    if ($check === false) {
        return ['success' => false, 'error' => 'File is not an image'];
    }
    
    // Check file size (5MB max)
    if ($file['size'] > 5000000) {
        return ['success' => false, 'error' => 'File is too large'];
    }
    
    // Allow certain file formats
    $allowed_formats = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($imageFileType, $allowed_formats)) {
        return ['success' => false, 'error' => 'Only JPG, JPEG, PNG & GIF files are allowed'];
    }
    
    // Generate unique filename
    $filename = uniqid() . '_' . time() . '.' . $imageFileType;
    $target_path = $target_dir . $filename;
    
    // Try to upload file
    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        return ['success' => true, 'filename' => $filename];
    } else {
        return ['success' => false, 'error' => 'Failed to upload image'];
    }
}
?>
