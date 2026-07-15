<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../backend/helpers/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Pa konekte', 'redirect' => SITE_URL . '/backend/auth/login.php']);
    exit;
}

$pid = trim($_POST['product_id'] ?? '');
if (empty($pid)) {
    echo json_encode(['success' => false, 'message' => 'Pwodui invalide']);
    exit;
}

$db  = getDB();
$uid = currentUser()['id'];

$chk = $db->prepare("SELECT id FROM wishlist WHERE user_id = ? AND product_id = ?");
$chk->execute([$uid, $pid]);

if ($chk->fetch()) {
    $db->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?")
       ->execute([$uid, $pid]);
    $countStmt = $db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    $countStmt->execute([$uid]);
    echo json_encode(['success' => true, 'added' => false, 'wishlist_count' => (int)$countStmt->fetchColumn()]);
} else {
    $db->prepare("INSERT IGNORE INTO wishlist (user_id, product_id, created_at) VALUES (?, ?, NOW())")
       ->execute([$uid, $pid]);
    $countStmt = $db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    $countStmt->execute([$uid]);
    echo json_encode(['success' => true, 'added' => true, 'wishlist_count' => (int)$countStmt->fetchColumn()]);
}