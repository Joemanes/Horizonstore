<?php
/**
 * backend/payments/natcash_return.php
 * ─────────────────────────────────────────────────────────────
 * NatCash rele URL sa apre kliyan/vandè peye sou pòtal la.
 * Mete kòm Callback URL nan konfigirasyon NatCash:
 *   https://tonsite.com/backend/payments/natcash_return.php
 *
 * Paramèt GET: ?orderNumber=ORD:XXXX&code=1&signature=XXXXXX
 * code = 1  → Pèman reyisi
 * code = -1 → Pèman echwe
 *
 * Si orderNumber kòmanse ak "DEP-" → se yon DEPO VANDÈ (pòtfèy),
 * pa yon kòmann kliyan — pòtfèy vandè a kredite otomatikman.
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../config/payment_methods.php';

// ── Chaje src NatCash dirèkteman ─────────────────────────────
$srcBase = __DIR__ . '/../../php_natcash/php_natcash/src';
require_once $srcBase . '/Core/Constants.php';
require_once $srcBase . '/Core/ResponseStatus.php';
require_once $srcBase . '/Core/Core.php';
require_once $srcBase . '/Exception/NatcashException.php';
require_once $srcBase . '/Config.php';
require_once $srcBase . '/PaymentRequest.php';
require_once $srcBase . '/PaymentResponse.php';
require_once $srcBase . '/TransactionDetails.php';
require_once $srcBase . '/Natcash.php';

use Mds\Natcash\Config;
use Mds\Natcash\Natcash;
use Mds\Natcash\Exception\NatcashException;

// ── Resevwa paramèt NatCash ──────────────────────────────────
$orderNumber = trim($_GET['orderNumber'] ?? '');
$code        = (int)($_GET['code']       ?? 0);
$signature   = trim($_GET['signature']   ?? '');

if (!$orderNumber || !$signature) {
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

$db = getDB();
$sellerWalletUrl = SITE_URL . '/seller/frontend/pages/dashboard.php?tab=wallet';
$isDeposit = str_starts_with($orderNumber, 'DEP-');

// ── Jwenn KÒMANN oswa DEPO nan BD ─────────────────────────────
$order = null; $dep = null;
if ($isDeposit) {
    $depositId = substr($orderNumber, 4);
    $depStmt = $db->prepare("SELECT * FROM deposit_requests WHERE id=?");
    $depStmt->execute([$depositId]);
    $dep = $depStmt->fetch();

    if (!$dep) {
        error_log('[NatCash Depo] Demann ' . $depositId . ' pa jwenn.');
        setFlash('error', 'Demann depo pa jwenn.');
        header('Location: ' . $sellerWalletUrl); exit;
    }
    if ($dep['status'] === 'APPROVED') {
        setFlash('info', 'Depo sa deja konfime.');
        header('Location: ' . $sellerWalletUrl); exit;
    }
} else {
    $orderStmt = $db->prepare("SELECT * FROM orders WHERE order_number=?");
    $orderStmt->execute([$orderNumber]);
    $order = $orderStmt->fetch();

    if (!$order) {
        error_log('[NatCash Return] Kòmann ' . $orderNumber . ' pa jwenn.');
        setFlash('error', 'Kòmann #' . htmlspecialchars($orderNumber) . ' pa jwenn.');
        header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
        exit;
    }
    if ($order['payment_status'] === 'PAID') {
        header('Location: ' . SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $order['id']);
        exit;
    }
}

// ── Jwenn credentials ────────────────────────────────────────
$creds = getPaymentApiCredentials('NATCASH_API');

$apiKeyData = json_decode($creds['api_key'], true);
if (is_array($apiKeyData)) {
    $partnerCode  = $apiKeyData['partnerCode']  ?? '';
    $functionCode = $apiKeyData['functionCode'] ?? '';
    $username     = $apiKeyData['username']     ?? '';
    $privateKey   = $apiKeyData['privateKey']   ?? '';
} else {
    $parts        = explode('|', $creds['api_key']);
    $partnerCode  = trim($parts[0] ?? '');
    $functionCode = trim($parts[1] ?? '');
    $username     = trim($parts[2] ?? '');
    $privateKey   = trim($parts[3] ?? '');
}

$password    = $creds['api_secret'];
$callbackUrl = SITE_URL . '/backend/payments/natcash_return.php';
$isDebug     = !$creds['is_live'];

// ── Verifye siyati HMAC-SHA256 ───────────────────────────────
$expectedSig = hash_hmac('sha256', $orderNumber . $code, $privateKey);
$isValidSig  = hash_equals($expectedSig, $signature);

// Si SDK Guzzle disponib, itilize verifikasyon officielle
if (class_exists('GuzzleHttp\Client')) {
    try {
        $config = Config::fromArray([
            'privateKey'   => $privateKey,
            'partnerCode'  => $partnerCode,
            'functionCode' => $functionCode,
            'username'     => $username,
            'password'     => $password,
            'callbackUrl'  => $callbackUrl,
            'enableFee'    => true,
            'language'     => 'ht',
        ]);
        $natcash    = new Natcash($config, $isDebug);
        $isValidSig = $natcash->verifyPayloadSignature($orderNumber, $code, $signature);
    } catch (\Exception $e) {
        error_log('[NatCash Return] SDK verify error: ' . $e->getMessage());
        // Itilize HMAC manyèl ki deja kalkile
    }
}

if (!$isValidSig) {
    error_log('[NatCash Return] Siyati invalide pou ' . $orderNumber);
    if ($isDeposit) {
        $db->prepare("UPDATE deposit_requests SET status='REJECTED', admin_note='Siyati pèman envalid', processed_at=NOW() WHERE id=?")
           ->execute([$dep['id']]);
        setFlash('error', '⚠️ Siyati pèman invalide. Eseye ankò oswa kontakte sipò.');
        header('Location: ' . $sellerWalletUrl); exit;
    }
    $db->prepare("UPDATE orders SET payment_status='FAILED', updated_at=NOW() WHERE id=?")
       ->execute([$order['id']]);
    setFlash('error', '⚠️ Siyati pèman invalide. Kontakte sipò.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// ── Trete selon kòd repons ───────────────────────────────────
if ($code !== 1) {
    $msg = $code === -1 ? 'Pèman refize pa NatCash.' : 'Estati pèman enkoni (' . $code . ').';
    if ($isDeposit) {
        $db->prepare("UPDATE deposit_requests SET status='REJECTED', admin_note=?, processed_at=NOW() WHERE id=?")
           ->execute([$msg, $dep['id']]);
        setFlash('error', '❌ ' . $msg . ' Eseye ankò.');
        header('Location: ' . $sellerWalletUrl); exit;
    }
    $db->prepare("UPDATE orders SET payment_status='FAILED', updated_at=NOW() WHERE id=?")
       ->execute([$order['id']]);
    setFlash('error', '❌ ' . $msg . ' Eseye ankò oswa chwazi lòt metòd.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// ── Pèman reyisi ──────────────────────────────────────────────

// ── CAS 1: Depo vandè — kredite pòtfèy otomatikman ────────────
if ($isDeposit) {
    $db->prepare(
        "UPDATE deposit_requests SET status='APPROVED', reference=?, admin_note='Otomatikman apwouve via NatCash API', processed_at=NOW() WHERE id=?"
    )->execute(['NC-' . $orderNumber, $dep['id']]);

    $sRow = $db->prepare("SELECT user_id FROM sellers WHERE id=?");
    $sRow->execute([$dep['seller_id']]); $sRow = $sRow->fetch();
    $sellerUserId = $sRow['user_id'] ?? null;

    if ($sellerUserId) {
        $db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(), $sellerUserId]);
        $col = $dep['currency'] === 'USD' ? 'balance_usd' : 'balance_htg';
        $db->prepare("UPDATE wallets SET $col = $col + ? WHERE user_id=?")
           ->execute([$dep['amount'], $sellerUserId]);
        $db->prepare(
            "INSERT INTO wallet_transactions (id,user_id,type,amount,currency,net_amount,description,reference_id,status) VALUES (?,?,?,?,?,?,?,?,?)"
        )->execute([uuid(), $sellerUserId, 'CREDIT', $dep['amount'], $dep['currency'], $dep['amount'],
                     'Depo NatCash konfime otomatikman', $dep['id'], 'COMPLETED']);
    }

    if (function_exists('sendNotification')) {
        sendNotification(
            'DEPOSIT_APPROVED', '✅ Depo Konfime!',
            'Demann depo ' . number_format($dep['amount'], 2) . ' ' . $dep['currency'] . ' ou konfime otomatikman via NatCash! Lajan an ajoute nan pòtfèy ou.',
            $dep['seller_id']
        );
    }

    setFlash('success', '✅ Depo ' . number_format($dep['amount'], 2) . ' ' . $dep['currency'] . ' konfime! Balans ou ajou.');
    header('Location: ' . $sellerWalletUrl);
    exit;
}

// ── CAS 2: Kòmann kliyan — flux orijinal san chanjman ─────────
$db->prepare(
    "UPDATE orders SET payment_status='PAID', payment_method='NATCASH_API', updated_at=NOW() WHERE id=?"
)->execute([$order['id']]);

// ── Krede pòtfèy chak vandè + HS komisyon ───────────────────
creditSellersForOrder($db, $order, 'NATCASH');

// ── Notifye kliyan ───────────────────────────────────────────
if (function_exists('sendNotification')) {
    sendNotification(
        'PAYMENT_CONFIRMED',
        '✅ Pèman NatCash konfime!',
        'Pèman NatCash pou kòmann ' . $order['order_number'] . ' resevwa. Mèsi!',
        $order['user_id'], null, ['order_id' => $order['id']]
    );
}

// Efase panye apre peman NatCash konfime
$_SESSION['cart'] = [];

setFlash('success', '✅ Pèman NatCash konfime! Kòmann ' . $order['order_number'] . ' aktif.');
header('Location: ' . SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $order['id']);
exit;
