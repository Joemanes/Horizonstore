<?php
/**
 * backend/payments/moncash_deposit_pay.php
 * ─────────────────────────────────────────────────────────────
 * Inisye yon DEPO VANDÈ (pa yon kòmann kliyan) via MonCash API.
 *
 * Flux:
 *   seller/frontend/pages/dashboard.php (tab=wallet)
 *     → isit (?deposit_id=XXX)
 *     → Pòtal MonCash (vandè peye ak telefòn li)
 *     → backend/payments/moncash_return.php (kredite pòtfèy otomatikman)
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
require_once __DIR__ . '/../../moncashPay/MoncashManager.php';
requireSeller();

$depositId = trim($_GET['deposit_id'] ?? '');
$walletUrl = SITE_URL . '/seller/frontend/pages/dashboard.php?tab=wallet';

if (!$depositId) { header('Location: ' . $walletUrl); exit; }

$seller = currentSeller();
if (!$seller) { header('Location: ' . $walletUrl); exit; }

$db  = getDB();
$dep = $db->prepare("SELECT * FROM deposit_requests WHERE id=? AND seller_id=?");
$dep->execute([$depositId, $seller['id']]);
$dep = $dep->fetch();

if (!$dep || $dep['status'] !== 'PENDING' || $dep['payment_method'] !== 'MONCASH_API') {
    setFlash('error', 'Demann depo envalid oswa li deja trete.');
    header('Location: ' . $walletUrl); exit;
}

// Jwenn credential nan BD — fallback sou kle tès si BD vid (menm konvansyon ak checkout)
$creds = getPaymentApiCredentials('MONCASH_API');
if (empty($creds['api_key'])) {
    $creds['api_key']    = $_ENV['MONCASH_SANDBOX_CLIENT_ID'] ?? '';
    $creds['api_secret'] = $_ENV['MONCASH_SANDBOX_CLIENT_SECRET'] ?? '';
    $creds['is_live']    = false;
}

$mc               = new MoncashPayment;
$mc->clientId     = $creds['api_key'];
$mc->clientSecret = $creds['api_secret'];
$mc->isLive       = $creds['is_live'];
// Prefiks "DEP-" pèmèt moncash_return.php distenge yon depo vandè ak yon kòmann kliyan
$mc->orderId      = 'DEP-' . preg_replace('/[^a-zA-Z0-9-]/', '', $depositId);
$mc->amount       = (int) round((float)$dep['amount']);

$token = $mc->generateToken();
if (!$token) {
    error_log('[MonCash Depo] generateToken ECHWE pou deposit=' . $depositId);
    setFlash('error', 'MonCash: Erè otantifikasyon. Kontakte admin.');
    header('Location: ' . $walletUrl); exit;
}

$redirectUrl = $mc->postPayment();
if (!$redirectUrl) {
    error_log('[MonCash Depo] postPayment ECHWE pou deposit=' . $depositId . ' amount=' . $mc->amount);
    setFlash('error', 'MonCash: Peman pa ka kreye kounye a. Eseye ankò.');
    header('Location: ' . $walletUrl); exit;
}

header('Location: ' . $redirectUrl);
exit;
