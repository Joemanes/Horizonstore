<?php
/**
 * api/notifications_poll.php — Polling senp pou notifikasyon
 * Kliyan mande chak 30 segonn. Reponn imedyatman toujou.
 */
error_reporting(0);
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/../../backend/helpers/functions.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');

if (!isLoggedIn()) {
    echo json_encode(['auth' => false]);
    exit;
}

$user  = currentUser();
$uid   = $user['id'];
$db    = getDB();
$since = intval($_GET['since'] ?? 0);

try {
    if ($since > 0) {
        $stmt = $db->prepare("
            SELECT id, type, title, body, is_read, data,
                   UNIX_TIMESTAMP(created_at) AS ts
            FROM notifications
            WHERE user_id = ?
              AND UNIX_TIMESTAMP(created_at) > ?
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$uid, $since]);
    } else {
        $stmt = $db->prepare("
            SELECT id, type, title, body, is_read, data,
                   UNIX_TIMESTAMP(created_at) AS ts
            FROM notifications
            WHERE user_id = ?
            ORDER BY created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$uid]);
    }
    $notifs = $stmt->fetchAll();

    // Yon sèl demann pou konte non-li
    $uStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $uStmt->execute([$uid]);
    $unread = (int)$uStmt->fetchColumn();

    $hasNew = ($since > 0 && !empty($notifs));

    echo json_encode([
        'new'    => $hasNew,
        'items'  => array_map(fn($n) => [
            'id'    => $n['id'],
            'type'  => $n['type'],
            'title' => $n['title'],
            'body'  => $n['body'],
            'read'  => (bool)$n['is_read'],
            'data'  => json_decode($n['data'] ?? 'null'),
            'ts'    => (int)$n['ts'],
        ], $notifs),
        'unread' => $unread,
        'ts'     => time(),
    ]);

} catch (\Exception $e) {
    error_log('[Notif Poll] ' . $e->getMessage());
    echo json_encode(['error' => true, 'ts' => time()]);
}