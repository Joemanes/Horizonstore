<?php
/**
 * backend/payments/moncash_seller_fee_pay.php
 * ──────────────────────────────────────────────────────────
 * Kreye yon peman MonCash OTOMATIK pou frè enskripsyon vandè
 * (SELLER_REGISTRATION_FEE, defini nan config/database.php).
 *
 * Lajan an ale DIRÈKTEMAN sou kont HS Admin (100%) — pa gen
 * komisyon ni frè anplis ki retire, egzakteman menm valè a.
 *
 * Aplikasyon vandè a poko egziste nan BD (li kreye nan Etap 4),
 * donk nou swiv peman an ak yon "regToken" tanporè ki viv nan
 * sesyon an, olye yon sellerId.
 * ──────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
require_once __DIR__ . '/../../moncashPay/MoncashManager.php';

verifyCsrf();

$backToStep3 = SITE_URL . '/seller/frontend/pages/application.php?step=3';

$reg = $_SESSION['seller_reg'] ?? [];
if (empty($reg['storeName'])) {
    header('Location: ' . SITE_URL . '/seller/frontend/pages/application.php?step=1');
    exit;
}

// Jenere (oswa reyitilize) yon token inik pou swiv peman sa a
$regToken = $reg['regToken'] ?? uuid();
$_SESSION['seller_reg']['regToken'] = $regToken;

// Jwenn credential MonCash nan BD — fallback sou kle sandbox si vid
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
// Referans sanitize — MonCash aksepte sèlman alphanumeric/tiret
$mc->orderId      = 'SELLERFEE-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $regToken);
$mc->amount       = (int) round(SELLER_REGISTRATION_FEE);

$token = $mc->generateToken();
if (!$token) {
    error_log('[MonCash SellerFee] generateToken ECHWE — clientId=' . substr($creds['api_key'], 0, 8)
        . '... isLive=' . ($creds['is_live'] ? 'true' : 'false'));
    setFlash('error', t('app_err_moncash_auth'));
    header('Location: ' . $backToStep3);
    exit;
}

$redirectUrl = $mc->postPayment();
if (!$redirectUrl) {
    error_log('[MonCash SellerFee] postPayment ECHWE — amount=' . $mc->amount . ' orderId=' . $mc->orderId);
    setFlash('error', t('app_err_moncash_create'));
    header('Location: ' . $backToStep3);
    exit;
}

header('Location: ' . $redirectUrl);
exit;
