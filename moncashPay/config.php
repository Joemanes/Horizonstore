<?php
// ── Chaje konfigirasyon global si pa chaje ──
if (!defined('MONCASH_CLIENT_ID')) {
    require_once __DIR__ . '/../config/database.php';
}

$clientId     = MONCASH_CLIENT_ID     ?: ($_ENV['MONCASH_SANDBOX_CLIENT_ID'] ?? '');
$clientSecret = MONCASH_CLIENT_SECRET ?: ($_ENV['MONCASH_SANDBOX_CLIENT_SECRET'] ?? '');
$isLive       = MONCASH_IS_LIVE;  // true pou pwodiksyon, false pou sandbox

$returnUrlBackHome = '/frontend/pages/order_confirmation.php';
$userID = $_SESSION['user_id'] ?? 1;
