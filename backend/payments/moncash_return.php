<?php
/**
 * moncashPay/return.php
 * ──────────────────────────────────────────────────────────
 * MonCash redirijman isit apre peman kliyan an.
 *
 * Mete URL sa nan "Alert URL" tableau bò MonCash ou a:
 *   https://tonsite.com/moncashPay/return.php
 *
 * Sa fichye sa fè otomatikman:
 *  1. Verifye peman ak MonCash API
 *  2. Mete kòmann PAID nan BD
 *  3. Krede pòtfèy chak vandè (mwens komisyon HS)
 *  4. Voye notifikasyon bay kliyan + vandè
 * ──────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../moncashPay/MoncashManager.php';
// Chaje credentials depi BD (pa hardcoded)
$_mcCreds    = getPaymentApiCredentials('MONCASH_API');
$clientId     = $_mcCreds['api_key']    ?: ($_ENV['MONCASH_SANDBOX_CLIENT_ID'] ?? '');
$clientSecret = $_mcCreds['api_secret'] ?: ($_ENV['MONCASH_SANDBOX_CLIENT_SECRET'] ?? '');
$isLive       = $_mcCreds['is_live']    ?? false;

// ── 1. Verifye transactionId ──────────────────────────────
$transactionId = trim($_GET['transactionId'] ?? '');

if (!$transactionId) {
    setFlash('error', 'Referans peman manke.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

$db = getDB();

// ── 2. Verifye ak API MonCash ─────────────────────────────
$mc               = new MoncashPayment;
$mc->clientId     = $clientId;
$mc->clientSecret = $clientSecret;
$mc->isLive       = $isLive;

$token = $mc->generateToken();
if (!$token) {
    setFlash('error', 'Erè koneksyon MonCash. Kontakte admin.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

$details = $mc->getDetailsOfTransaction($transactionId);

if (!$details || !is_array($details)) {
    setFlash('error', 'Pa kapab verifye peman an. Kontakte sipò.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

$orderNumber = $details['payment']['reference'] ?? null;
$paidAmount  = (float)($details['payment']['amount'] ?? 0);

if (!$orderNumber) {
    setFlash('error', 'Referans kòmann pa jwenn.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// ── 3a. SI SE YON FRÈ ENSKRIPSYON VANDÈ (pa yon kòmann ni yon depo) ────
$applicationUrl = SITE_URL . '/seller/frontend/pages/application.php';
if (str_starts_with($orderNumber, 'SELLERFEE-')) {
    $regToken = substr($orderNumber, 10);

    // Sekirite: token lan dwe koresponn ak sa ki nan sesyon kliyan an
    if (empty($_SESSION['seller_reg']) || ($_SESSION['seller_reg']['regToken'] ?? null) !== $regToken) {
        setFlash('error', t('app_err_moncash_mismatch'));
        header('Location: ' . $applicationUrl . '?step=3');
        exit;
    }

    if ($paidAmount > 0 && $paidAmount < (float) SELLER_REGISTRATION_FEE) {
        error_log("[MonCash SellerFee] Montan pa koresponn — peye={$paidAmount}, atann=" . SELLER_REGISTRATION_FEE);
    }

    // Make peman an konfime, san komisyon, san taks — 100% pou pwochen kredi HS
    $_SESSION['seller_reg']['feeMethod']     = 'MONCASH_AUTO';
    $_SESSION['seller_reg']['feeReference']  = $transactionId;
    $_SESSION['seller_reg']['feePaidAuto']   = true;
    $_SESSION['seller_reg']['feeAmountPaid'] = $paidAmount ?: (float) SELLER_REGISTRATION_FEE;
    $_SESSION['seller_reg_step'] = 4;

    setFlash('success', t('app_pay_auto_confirmed_desc'));
    header('Location: ' . $applicationUrl . '?step=4');
    exit;
}

// ── 3b. SI SE YON DEPO VANDÈ (pa yon kòmann kliyan) ────────

$sellerWalletUrl = SITE_URL . '/seller/frontend/pages/dashboard.php?tab=wallet';
if (str_starts_with($orderNumber, 'DEP-')) {
    $depositId = substr($orderNumber, 4);
    $depStmt = $db->prepare("SELECT * FROM deposit_requests WHERE id=?");
    $depStmt->execute([$depositId]);
    $dep = $depStmt->fetch();

    if (!$dep) {
        error_log('[MonCash Depo] Demann ' . $depositId . ' pa jwenn.');
        setFlash('error', 'Demann depo pa jwenn.');
        header('Location: ' . $sellerWalletUrl); exit;
    }
    if ($dep['status'] === 'APPROVED') {
        setFlash('info', 'Depo sa deja konfime.');
        header('Location: ' . $sellerWalletUrl); exit;
    }

    $db->prepare(
        "UPDATE deposit_requests SET status='APPROVED', reference=?, admin_note='Otomatikman apwouve via MonCash API', processed_at=NOW() WHERE id=?"
    )->execute([$transactionId, $dep['id']]);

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
                     'Depo MonCash konfime otomatikman', $dep['id'], 'COMPLETED']);
    }

    if (function_exists('sendNotification')) {
        sendNotification(
            'DEPOSIT_APPROVED', '✅ Depo Konfime!',
            'Demann depo ' . number_format($dep['amount'], 2) . ' ' . $dep['currency'] . ' ou konfime otomatikman via MonCash! Lajan an ajoute nan pòtfèy ou.',
            $dep['seller_id']
        );
    }

    setFlash('success', '✅ Depo ' . number_format($dep['amount'], 2) . ' ' . $dep['currency'] . ' konfime! Balans ou ajou.');
    header('Location: ' . $sellerWalletUrl);
    exit;
}

// ── 3. Jwenn kòmann nan BD ────────────────────────────────
// Essaye dirèkteman ak referans la
$orderStmt = $db->prepare("SELECT * FROM orders WHERE order_number=?");
$orderStmt->execute([$orderNumber]);
$order = $orderStmt->fetch();

// Si pa jwenn: essaye ak 'ORD:' prefix reatore (referans sanitize te retire ':')
if (!$order) {
    $restoredNumber = preg_replace('/^ORD/', 'ORD:', $orderNumber);
    $orderStmt->execute([$restoredNumber]);
    $order = $orderStmt->fetch();
    if ($order) $orderNumber = $restoredNumber;
}

if (!$order) {
    setFlash('error', 'Kòmann #' . htmlspecialchars($orderNumber) . ' pa jwenn.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// Si deja PAID, pa fè doub kredi
if ($order['payment_status'] === 'PAID') {
    setFlash('info', 'Kòmann ' . $order['order_number'] . ' deja paye.');
    header('Location: ' . SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $order['id']);
    exit;
}

// ── 4. Mete kòmann PAID ───────────────────────────────────
$db->prepare(
    "UPDATE orders
     SET payment_status='PAID',
         payment_method='MONCASH_API',
         moncash_transaction_id=?,
         updated_at=NOW()
     WHERE id=?"
)->execute([$transactionId, $order['id']]);

// ── Krede pòtfèy chak vandè + HS komisyon ─────────────────
creditSellersForOrder($db, $order, 'MONCASH');

// ── 6. Notifye kliyan ────────────────────────────────────
if (function_exists('sendNotification')) {
    sendNotification(
        'PAYMENT_CONFIRMED',
        '✅ Peman konfime!',
        'Peman MonCash pou kòmann ' . $order['order_number'] . ' resevwa. Mèsi!',
        $order['user_id'],
        null,
        ['order_id' => $order['id']]
    );
}

// Efase panye apre peman MonCash konfime
$_SESSION['cart'] = [];

setFlash('success', '✅ Peman MonCash konfime! Kòmann ' . $order['order_number'] . ' aktif.');
header('Location: ' . SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $order['id']);
exit;