<?php
// Sove rechèch nan istorik (AJAX, silansye)
require_once __DIR__ . '/../../backend/helpers/functions.php';
header('Content-Type: application/json');

$q = trim($_POST['q'] ?? $_GET['q'] ?? '');
if (strlen($q) < 2 || strlen($q) > 100) { echo '{}'; exit; }

$db     = getDB();
$userId = isLoggedIn() ? currentUser()['id'] : null;

try {
    // Sove nan istorik
    $db->prepare("INSERT INTO search_history (user_id, query, results) VALUES (?,?,?)")
       ->execute([$userId, $q, intval($_POST['results'] ?? 0)]);
    // Mete popular_searches ajou
    $db->prepare("INSERT INTO popular_searches (query,count) VALUES (?,1) ON DUPLICATE KEY UPDATE count=count+1, last_at=NOW()")
       ->execute([$q]);
    echo json_encode(['ok'=>true]);
} catch(Exception $e){
    echo json_encode(['ok'=>false]);
}
