<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();

header('Content-Type: application/json');
$user   = currentUser();
$db     = getDB();
$action = trim($_POST['action'] ?? $_GET['action'] ?? '');

// Siprime yon sèl notifikasyon
if ($action === 'delete') {
    $id = trim($_POST['id'] ?? '');
    if (!$id) { echo json_encode(['success'=>false,'message'=>'ID manke']); exit; }
    $db->prepare("DELETE FROM notifications WHERE id=? AND user_id=?")
       ->execute([$id, $user['id']]);
    echo json_encode(['success'=>true]);
    exit;
}

// Siprime tout notifikasyon
if ($action === 'delete_all') {
    $db->prepare("DELETE FROM notifications WHERE user_id=?")
       ->execute([$user['id']]);
    echo json_encode(['success'=>true]);
    exit;
}

// Mak yon sèl kòm li
if ($action === 'mark_read') {
    $id = trim($_POST['id'] ?? '');
    if (!$id) { echo json_encode(['success'=>false,'message'=>'ID manke']); exit; }
    $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")
       ->execute([$id, $user['id']]);
    echo json_encode(['success'=>true]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Aksyon pa rekonèt']);