<?php
/**
 * moncashPay/pay.php — Rele apre kòmann kreye
 * Redirijman kliyan a MonCash API
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
require_once __DIR__ . '/../../moncashPay/MoncashManager.php';
requireLogin();

$orderId = trim($_GET['order_id'] ?? '');
if (!$orderId) { header('Location: ' . SITE_URL . '/frontend/pages/cart.php'); exit; }

$db    = getDB();
$order = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");
$order->execute([$orderId, currentUser()['id']]);
$order = $order->fetch();

if (!$order || !in_array($order['payment_status'], ['PENDING', 'PENDING_MC'])) {
    setFlash('error', 'Kòmann invalide oswa deja paye.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit;
}

// Jwenn credential nan BD — fallback sou kle tès si BD vid
$creds = getPaymentApiCredentials('MONCASH_API');

// Fallback: itilize kle tès si BD pa gen credentials configure
if (empty($creds['api_key'])) {
    $creds['api_key']    = $_ENV['MONCASH_SANDBOX_CLIENT_ID'] ?? '';
    $creds['api_secret'] = $_ENV['MONCASH_SANDBOX_CLIENT_SECRET'] ?? '';
    $creds['is_live']    = false;
}

$mc               = new MoncashPayment;
$mc->clientId     = $creds['api_key'];
$mc->clientSecret = $creds['api_secret'];
$mc->isLive       = $creds['is_live'];
// Sanitize orderId: MonCash API aksepte sèlman alphanumeric (pa de ":", espas, etc.)
$mc->orderId      = preg_replace('/[^a-zA-Z0-9_-]/', '', $order['order_number']);
$mc->amount       = (int) round($order['total']);
// Pase nimewo MonCash kliyan an (soti nan BD oswa sesyon)
$mc->phone        = $order['moncash_phone']
                 ?? $_SESSION['moncash_phone']
                 ?? '';
unset($_SESSION['moncash_phone']);

$token = $mc->generateToken();
if (!$token) {
    error_log('[MonCash] generateToken ECHWE pou order=' . $orderId
        . ' clientId=' . substr($creds['api_key'], 0, 8) . '...'
        . ' isLive=' . ($creds['is_live'] ? 'true' : 'false'));
    setFlash('error', 'MonCash: Erè otantifikasyon. Verifye kredentyèl Admin → Pèman oswa log PHP.');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php?retry_order=' . $orderId); exit;
}

$redirectUrl = $mc->postPayment();
if (!$redirectUrl) {
    error_log('[MonCash] postPayment ECHWE pou order=' . $orderId
        . ' amount=' . $mc->amount . ' orderId=' . $mc->orderId);
    setFlash('error', 'MonCash: Peman pa ka kreye. Verifye log: xampp/php/logs/php_error_log');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php?retry_order=' . $orderId); exit;
}

// Sove payment_method sèlman (pa chanje payment_status)
try {
    $db->prepare("UPDATE orders SET payment_method='MONCASH_API' WHERE id=?")
       ->execute([$orderId]);
} catch (Exception $e) {
    error_log('[MonCash] DB update error: ' . $e->getMessage());
}

header('Location: ' . $redirectUrl);
exit;