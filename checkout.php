<?php
require_once 'config.php';
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['checkout'])) {
    // Start debug logging
    error_log("=========== CHECKOUT PROCESS STARTED ===========");
    error_log("POST data received");
    error_log("Session cart: " . print_r($_SESSION['cart'] ?? [], true));
    
    // Validate inputs
    $errors = [];
    $full_name = clean_input($_POST['full_name'] ?? '');
    $phone = clean_input($_POST['phone'] ?? '');
    $email = clean_input($_POST['email'] ?? '');
    $address = clean_input($_POST['address'] ?? '');
    $city = clean_input($_POST['city'] ?? '');
    $region = clean_input($_POST['region'] ?? '');
    $notes = clean_input($_POST['notes'] ?? '');
    
    error_log("Customer Info: $full_name, $phone, $email");
    
    // Basic validation
    if (empty($full_name)) $errors[] = "Full name is required";
    if (empty($phone)) $errors[] = "Phone number is required";
    if (empty($address)) $errors[] = "Delivery address is required";
    if (empty($city)) $errors[] = "City/Town is required";
    if (empty($region)) $errors[] = "Region is required";
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    if (strlen($phone) < 10) {
        $errors[] = "Phone number must be at least 10 digits";
    }
    
    // Combine address
    $full_address = $address . ", " . $city . ", " . $region . ", Tanzania";
    
    // Handle file upload - WITH DEBUGGING
    $receipt_file = null;
    error_log("Checking for uploaded file...");
    
    if (isset($_FILES['receipt'])) {
        error_log("File received:");
        error_log("  Name: " . ($_FILES['receipt']['name'] ?? 'N/A'));
        error_log("  Size: " . ($_FILES['receipt']['size'] ?? 0));
        error_log("  Error: " . ($_FILES['receipt']['error'] ?? 'N/A'));
        error_log("  Type: " . ($_FILES['receipt']['type'] ?? 'N/A'));
        error_log("  Tmp Name: " . ($_FILES['receipt']['tmp_name'] ?? 'N/A'));
        
        $upload_errors = [
            0 => 'There is no error, the file uploaded with success',
            1 => 'The uploaded file exceeds the upload_max_filesize directive in php.ini',
            2 => 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form',
            3 => 'The uploaded file was only partially uploaded',
            4 => 'No file was uploaded',
            6 => 'Missing a temporary folder',
            7 => 'Failed to write file to disk.',
            8 => 'A PHP extension stopped the file upload.'
        ];
        
        $error_code = $_FILES['receipt']['error'] ?? 4;
        
        if ($error_code == UPLOAD_ERR_OK) {
            error_log("File upload OK, attempting to process...");
            
            // Check if uploads directory exists
            $receipts_dir = 'uploads/receipts/';
            if (!is_dir($receipts_dir)) {
                error_log("Creating receipts directory: $receipts_dir");
                if (!mkdir($receipts_dir, 0755, true)) {
                    $errors[] = "Could not create upload directory";
                    error_log("Failed to create directory: $receipts_dir");
                } else {
                    error_log("Directory created successfully: $receipts_dir");
                }
            }
            
            // Check directory permissions
            if (is_dir($receipts_dir) && !is_writable($receipts_dir)) {
                error_log("Directory not writable: $receipts_dir");
                $errors[] = "Upload directory is not writable";
            }
            
            if (empty($errors)) {
                $upload_result = upload_image($_FILES['receipt'], $receipts_dir);
                if ($upload_result['success']) {
                    $receipt_file = $upload_result['filename'];
                    error_log("File uploaded successfully: $receipt_file");
                } else {
                    $errors[] = $upload_result['error'];
                    error_log("Upload error from function: " . $upload_result['error']);
                }
            }
        } else {
            $error_msg = $upload_errors[$error_code] ?? "Unknown error ($error_code)";
            $errors[] = "File upload error: $error_msg";
            error_log("File upload failed: $error_msg");
        }
    } else {
        $errors[] = "Payment receipt is required";
        error_log("No file uploaded (receipt field not in FILES array)");
    }
    
    // Validate cart
    if (empty($_SESSION['cart'])) {
        $errors[] = "Your cart is empty";
        error_log("Cart is empty!");
    } else {
        error_log("Cart items: " . count($_SESSION['cart']));
        // Check stock availability
        foreach ($_SESSION['cart'] as $product_id => $item) {
            $stmt = $pdo->prepare("SELECT stock, name FROM products WHERE id = ?");
            $stmt->execute([$product_id]);
            $product = $stmt->fetch();
            
            if (!$product) {
                $errors[] = "Product '{$item['name']}' is no longer available";
                error_log("Product not found: ID $product_id");
            } elseif ($product['stock'] < $item['quantity']) {
                $errors[] = "Only {$product['stock']} kg of '{$product['name']}' available";
                error_log("Insufficient stock for product: {$product['name']}");
            }
        }
    }
    
    error_log("Validation errors: " . print_r($errors, true));
    
    if (empty($errors)) {
        try {
            error_log("Starting database transaction...");
            $pdo->beginTransaction();
            
            // Calculate total
            $subtotal = 0;
            foreach ($_SESSION['cart'] as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }
            $delivery_fee = ($subtotal >= 50000) ? 0 : 5000;
            $total_amount = $subtotal + $delivery_fee;
            
            error_log("Calculated: Subtotal=$subtotal, Delivery=$delivery_fee, Total=$total_amount");
            
            // Create customer record
            $stmt = $pdo->prepare("INSERT INTO customers (name, email, phone, address, city, region, created_at) 
                                  VALUES (?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$full_name, $email, $phone, $full_address, $city, $region]);
            $customer_id = $pdo->lastInsertId();
            error_log("Customer created: ID $customer_id");
            
            // Create order record
            $order_number = 'GH' . date('Ymd') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("INSERT INTO orders (customer_id, order_number, total_amount, subtotal, 
                                  delivery_fee, status, payment_method, receipt_file, notes, order_date) 
                                  VALUES (?, ?, ?, ?, ?, 'pending', 'bank_transfer', ?, ?, NOW())");
            $stmt->execute([$customer_id, $order_number, $total_amount, $subtotal, $delivery_fee, $receipt_file, $notes]);
            $order_id = $pdo->lastInsertId();
            error_log("Order created: ID $order_id, Number $order_number");
            
            // Add order items and update stock
            $order_items_details = [];
            foreach ($_SESSION['cart'] as $product_id => $item) {
                // Insert order item
                $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) 
                                      VALUES (?, ?, ?, ?)");
                $stmt->execute([$order_id, $product_id, $item['quantity'], $item['price']]);
                
                // Update product stock
                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $product_id]);
                
                // Collect item details for email/success page
                $order_items_details[] = [
                    'name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item['quantity'] * $item['price']
                ];
                
                error_log("Added order item: {$item['name']} x {$item['quantity']}");
            }
            
            $pdo->commit();
            error_log("Database transaction committed successfully");
            
            // Prepare success data
            $_SESSION['order_success'] = [
                'order_number' => $order_number,
                'customer_name' => $full_name,
                'customer_phone' => $phone,
                'customer_email' => $email,
                'delivery_address' => $full_address,
                'total_amount' => $total_amount,
                'items' => $order_items_details,
                'order_date' => date('Y-m-d H:i:s'),
                'delivery_fee' => $delivery_fee,
                'subtotal' => $subtotal
            ];
            
            // Clear cart
            $_SESSION['cart'] = [];
            
            error_log("Redirecting to order_success.php");
            
            // Redirect to success page
            header("Location: order_success.php");
            exit();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error_message = "Order failed: " . $e->getMessage();
            error_log("ORDER FAILED: " . $error_message);
            error_log("Exception trace: " . $e->getTraceAsString());
            
            $_SESSION['error'] = $error_message;
            header("Location: cart.php");
            exit();
        }
    } else {
        $error_message = implode("<br>", $errors);
        error_log("Validation failed: $error_message");
        $_SESSION['error'] = $error_message;
        header("Location: cart.php");
        exit();
    }
} else {
    error_log("Invalid checkout request - Not POST or checkout not set");
    error_log("Request method: " . $_SERVER['REQUEST_METHOD']);
    error_log("POST data: " . print_r($_POST, true));
    header("Location: cart.php");
    exit();
}