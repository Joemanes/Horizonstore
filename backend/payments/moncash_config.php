<?php
/**
 * moncashPay/config.php
 * Chaje credential MonCash API nan BD otomatikman
 * ──────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';

$creds = getPaymentApiCredentials('MONCASH_API');

$clientId     = $creds['api_key']    ?? '';
$clientSecret = $creds['api_secret'] ?? '';
$isLive       = $creds['is_live']    ?? false;

if (empty($clientId) || empty($clientSecret)) {
    // Fallback si admin pa ankò konfigire
    $clientId     = '';
    $clientSecret = '';
    $isLive       = false;
}