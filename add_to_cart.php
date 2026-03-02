<?php
require_once 'config.php';
require_once 'functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_to_cart'])) {
        $product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity']);
        
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND stock > 0");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
        
        if ($product) {
            if ($quantity > $product['stock']) {
                $quantity = $product['stock'];
            }
            
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            if (isset($_SESSION['cart'][$product_id])) {
                // Add to existing quantity
                $_SESSION['cart'][$product_id]['quantity'] += $quantity;
            } else {
                $_SESSION['cart'][$product_id] = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'price' => $product['price'],
                    'quantity' => $quantity,
                    'image' => $product['image'],
                    'stock' => $product['stock']
                ];
            }
            
            // Calculate cart count
            $cart_count = 0;
            foreach ($_SESSION['cart'] as $item) {
                $cart_count += $item['quantity'];
            }
            
            echo json_encode([
                'success' => true,
                'message' => "{$product['name']} added to cart!",
                'cart_count' => $cart_count
            ]);
            exit();
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Product not available'
            ]);
            exit();
        }
    } else {
        // If add_to_cart is not set, return error
        echo json_encode([
            'success' => false,
            'message' => 'Invalid request. Please try again.'
        ]);
        exit();
    }
} else {
    // If not POST request
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
    exit();
}
?>