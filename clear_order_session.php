<?php
require_once 'config.php';
session_start();

if (isset($_SESSION['order_success'])) {
    unset($_SESSION['order_success']);
}

echo json_encode(['success' => true]);
?>