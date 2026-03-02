<?php
// includes/ajax_handler.php
require_once 'config.php';
require_once 'functions.php';

header('Content-Type: application/json');

// Angalia ikiwa ni request ya AJAX
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit();
}

// Angalia ikiwa admin ameingia (kwa requests za admin)
if (isset($_GET['admin']) && !is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Kusindikaja requests
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'get_product':
        $id = intval($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        
        if ($product) {
            echo json_encode([
                'success' => true,
                'product' => $product
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'error' => 'Product not found'
            ]);
        }
        break;
        
    case 'update_order_status':
        if (!is_admin_logged_in()) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            break;
        }
        
        $order_id = intval($_POST['order_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        
        if (in_array($status, ['pending', 'processing', 'delivered', 'cancelled'])) {
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            if ($stmt->execute([$status, $order_id])) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Update failed']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid status']);
        }
        break;
        
    case 'delete_product':
        if (!is_admin_logged_in()) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            break;
        }
        
        $id = intval($_POST['id'] ?? 0);
        
        // Futa picha kwanza
        $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        
        if ($product && $product['image'] && file_exists('../admin/uploads/' . $product['image'])) {
            unlink('../admin/uploads/' . $product['image']);
        }
        
        // Futa bidhaa
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        if ($stmt->execute([$id])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Delete failed']);
        }
        break;
        
    case 'upload_image':
        if (!is_admin_logged_in()) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            break;
        }
        
        if (isset($_FILES['image'])) {
            $file = $_FILES['image'];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            
            if (in_array($file['type'], $allowed_types) && $file['size'] <= 5242880) {
                $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $file_name = uniqid() . '_' . time() . '.' . $file_extension;
                $upload_path = '../admin/uploads/' . $file_name;
                
                if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                    echo json_encode([
                        'success' => true,
                        'filename' => $file_name,
                        'url' => '../admin/uploads/' . $file_name
                    ]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Upload failed']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid file']);
            }
        }
        break;
        
    default:
        echo json_encode(['error' => 'Invalid action']);
        break;
}
?>