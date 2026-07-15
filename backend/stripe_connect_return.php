<?php
/**
 * backend/payments/stripe_connect_return.php
 * ─────────────────────────────────────────────────────────────
 * Stripe redirije vandè a isit la apre li fin ranpli onboarding.
 * Nou VERIFYE (via API) si kont la vrèman ka resevwa transfè
 * (payouts_enabled) anvan nou aktive l — pa fè konfyans link la
 * sèlman, paske vandè a ka kite onboarding a enkonplè.
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
requireLogin();

$db   = getDB();
$user = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();

if (!$seller || empty($seller['stripe_connect_id'])) {
    header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
    exit;
}

$creds     = getPaymentApiCredentials('STRIPE');
$secretKey = $creds['api_secret'] ?? '';

$autoload = __DIR__ . '/../../Stripe-payment-with-PHP-master/Stripe-payment-with-PHP-master/stripe/vendor/autoload.php';

try {
    if (empty($secretKey) || !file_exists($autoload)) {
        throw new \Exception('Stripe pa konfigire.');
    }
    require_once $autoload;
    \Stripe\Stripe::setApiKey($secretKey);

    $account = \Stripe\Account::retrieve($seller['stripe_connect_id']);

    if (!empty($account->payouts_enabled)) {
        $db->prepare("UPDATE sellers SET stripe_connect_status='ACTIVE' WHERE id=?")
           ->execute([$seller['id']]);

        // Kreye antre wallet_payment_methods (yon sèl fwa) pou kont sa parèt
        // nan lis "Voye nan" pou demann retrait
        $existing = $db->prepare("SELECT id FROM wallet_payment_methods WHERE user_id=? AND type='STRIPE_CONNECT' LIMIT 1");
        $existing->execute([$user['id']]);
        $existing = $existing->fetch();

        if ($existing) {
            $db->prepare("UPDATE wallet_payment_methods SET is_active=1, account_number=? WHERE id=?")
               ->execute([$seller['stripe_connect_id'], $existing['id']]);
        } else {
            $db->prepare("INSERT INTO wallet_payment_methods (id,user_id,type,label,account_number,currency) VALUES (?,?,?,?,?,?)")
               ->execute([uuid(), $user['id'], 'STRIPE_CONNECT', 'Kat Bancaire (Stripe)', $seller['stripe_connect_id'], 'USD']);
        }

        setFlash('success', '✅ Kont Stripe ou konekte ak aktif! Ou ka fè retrait dirèkteman sou kat ou kounye a.');
    } else {
        // Onboarding pa fini, oswa Stripe ap revize dosye a toujou
        $db->prepare("UPDATE sellers SET stripe_connect_status='ONBOARDING' WHERE id=?")
           ->execute([$seller['id']]);
        setFlash('error', '⚠️ Konfigirasyon Stripe ou poko fini. Tanpri konplete tout enfòmasyon Stripe mande yo.');
    }

} catch (\Exception $e) {
    error_log('[StripeConnect Return] ' . $e->getMessage());
    setFlash('error', '❌ Pa t kapab verifye kont Stripe ou. Eseye ankò pita.');
}

header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
exit;