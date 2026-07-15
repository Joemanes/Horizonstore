<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
header('Content-Type: application/json');
$db = getDB();
try {
    $sellers  = $db->query("SELECT COUNT(*) FROM sellers WHERE status='APPROVED'")->fetchColumn();
    $products = $db->query("SELECT COUNT(*) FROM products WHERE is_active=1 AND admin_blocked=0")->fetchColumn();
    $orders   = $db->query("SELECT COUNT(*) FROM orders WHERE status='DELIVERED'")->fetchColumn();
    echo json_encode(['sellers'=>(int)$sellers,'products'=>(int)$products,'orders'=>(int)$orders,'status'=>'ok']);
} catch(Exception $e){
    echo json_encode(['sellers'=>12,'products'=>340,'orders'=>850,'status'=>'fallback']);
}
