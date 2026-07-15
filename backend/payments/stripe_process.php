<?php
/**
 * backend/payments/stripe_process.php
 * ─────────────────────────────────────────────────────────────
 * Resevwa appel AJAX JSON soti nan stripe_payment.php.
 * Kreye Charge Stripe, verifye, mete kòmann PAID,
 * krede pòtfèy vandè yo — retounen JSON.
 *
 * POST /backend/payments/stripe_process.php
 * Body: { stripeToken, order_id, _csrf, cardholder }
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../config/payment_methods.php';

header('Content-Type: application/json; charset=utf-8');

function jsonOut(bool $ok, string $val = '', string $field = ''): void {
    echo $ok
        ? json_encode(['success' => true,  'redirect' => $val])
        : json_encode(['success' => false, 'error'    => $val, 'field' => $field]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonOut(false, 'Metòd pa pèmèt.');
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) jsonOut(false, 'Kò demann invalide.');

$stripeToken = trim($body['stripeToken'] ?? '');
$orderId     = trim($body['order_id']    ?? '');
$csrfToken   = trim($body['_csrf']       ?? '');
$cardholder  = trim($body['cardholder']  ?? '');

// ── CSRF ─────────────────────────────────────────────────────
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    jsonOut(false, 'Sesyon ekspire. Tounen nan paj la epi eseye ankò.');
}
if (!isset($_SESSION['user_id'])) {
    jsonOut(false, 'Ou pa konekte.');
}
if (!$stripeToken || !$orderId) {
    jsonOut(false, 'Done pèman manke.');
}

$db   = getDB();
$user = currentUser();

// ── Jwenn kòmann ─────────────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) jsonOut(false, 'Kòmann pa jwenn.');

if ($order['payment_status'] === 'PAID') {
    // Idempotent — deja paye
    jsonOut(true, SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $orderId . '&payment=stripe_success');
}
if (!in_array($order['payment_status'], ['PENDING'])) {
    jsonOut(false, 'Estati kòmann invalid: ' . $order['payment_status']);
}

// ── Credentials Stripe — fallback sou kle tès ───────────────
$creds     = getPaymentApiCredentials('STRIPE');
$secretKey = $creds['api_secret'] ?? '';

// Fallback: kle Stripe nan .env si BD vid
if (empty($secretKey)) {
    $secretKey = defined('STRIPE_SECRET_KEY') ? STRIPE_SECRET_KEY : ($_ENV['STRIPE_SECRET_KEY'] ?? '');
}

// ── Chaje librairie Stripe vendor (ki deja nan pwojè a) ──────
$autoload = __DIR__ . '/../../Stripe-payment-with-PHP-master/Stripe-payment-with-PHP-master/stripe/vendor/autoload.php';
if (!file_exists($autoload)) {
    error_log('[Stripe Process] vendor/autoload.php pa jwenn: ' . $autoload);
    jsonOut(false, 'Librairie Stripe pa disponib. Kontakte admin.');
}
require_once $autoload;

// ── Kalkile montan USD → santim ──────────────────────────────
// Mete ajou RATE_HTG_TO_USD selon taux reyèl jounen an
define('RATE_HTG_TO_USD', 130.0);
$totalHTG    = (float)$order['total'];
$totalUSD    = round($totalHTG / RATE_HTG_TO_USD, 2);
if ($totalUSD < 0.50) $totalUSD = 0.50;
$amountCents = (int) round($totalUSD * 100);

try {
    \Stripe\Stripe::setApiKey($secretKey);

    // ── Kreye / retrouve Customer Stripe ─────────────────────
    $stripeCustomerId = $user['stripe_customer_id'] ?? null;

    if (!$stripeCustomerId) {
        $customer = \Stripe\Customer::create([
            'email'       => $user['email']   ?? '',
            'name'        => $cardholder ?: ($user['name'] ?? ''),
            'description' => 'HorizonStore user_id:' . $user['id'],
            'source'      => $stripeToken,
        ]);
        $stripeCustomerId = $customer->id;

        // Sove stripe_customer_id (si kolòn egziste)
        try {
            $db->prepare("UPDATE users SET stripe_customer_id=? WHERE id=?")
               ->execute([$stripeCustomerId, $user['id']]);
        } catch (\Exception $e) {
            error_log('[Stripe Process] stripe_customer_id kolòn absent: ' . $e->getMessage());
        }
    }

    // ── Kreye Charge ─────────────────────────────────────────
    $charge = \Stripe\Charge::create([
        'amount'      => $amountCents,
        'currency'    => 'usd',
        'customer'    => $stripeCustomerId,
        'description' => 'HorizonStore — Kòmann #' . $order['order_number'],
        'metadata'    => [
            'order_id'     => $order['id'],
            'order_number' => $order['order_number'],
            'user_id'      => $user['id'],
            'total_htg'    => $totalHTG,
        ],
    ]);

    // ── Verifye siksè ────────────────────────────────────────
    if (
        !$charge->paid     ||
        !$charge->captured ||
        $charge->status !== 'succeeded' ||
        !empty($charge->failure_code)
    ) {
        $failMsg = $charge->failure_message ?? 'Pèman refize pa Stripe.';
        error_log('[Stripe Process] Charge failed: ' . $failMsg);
        jsonOut(false, $failMsg);
    }

    $chargeId = $charge->id;

    // ── Mete kòmann PAID ─────────────────────────────────────
    $db->prepare(
        "UPDATE orders
         SET payment_status='PAID', payment_method='STRIPE',
             stripe_charge_id=?, updated_at=NOW()
         WHERE id=?"
    )->execute([$chargeId, $order['id']]);

    // ── Krede pòtfèy chak vandè ──────────────────────────────
    // Menm pattern egzak ak moncash_return.php
    try {
        $itemStmt = $db->prepare(
            "SELECT oi.seller_id, oi.price, oi.quantity,
                    COALESCE(s.commission_rate, 10.00) AS commission_rate
             FROM order_items oi
             JOIN sellers s ON s.id = oi.seller_id
             WHERE oi.order_id = ?"
        );
        $itemStmt->execute([$order['id']]);
        $items = $itemStmt->fetchAll();

        $sellerTotals = [];
        foreach ($items as $item) {
            $sid   = $item['seller_id'];
            $gross = (float)$item['price'] * (int)$item['quantity'];
            $rate  = (float)$item['commission_rate'];
            $fee   = round($gross * $rate / 100, 2);
            $net   = round($gross - $fee, 2);

            if (!isset($sellerTotals[$sid])) {
                $sellerTotals[$sid] = ['gross' => 0, 'fee' => 0, 'net' => 0, 'rate' => $rate];
            }
            $sellerTotals[$sid]['gross'] += $gross;
            $sellerTotals[$sid]['fee']   += $fee;
            $sellerTotals[$sid]['net']   += $net;
        }

        foreach ($sellerTotals as $sellerId => $totals) {
            $uStmt = $db->prepare("SELECT user_id FROM sellers WHERE id=?");
            $uStmt->execute([$sellerId]);
            $sellerRow = $uStmt->fetch();
            if (!$sellerRow) continue;

            $userId = $sellerRow['user_id'];
            $net    = round($totals['net'],   2);
            $fee    = round($totals['fee'],   2);
            $gross  = round($totals['gross'], 2);

            $db->prepare("INSERT IGNORE INTO wallets (id, user_id) VALUES (?, ?)")
               ->execute([uuid(), $userId]);

            $db->prepare("UPDATE wallets SET balance_htg = balance_htg + ? WHERE user_id=?")
               ->execute([$net, $userId]);

            $desc = "Kòmann #{$order['order_number']} — Stripe (Kart) "
                  . "(Brut: {$gross} G | Komisyon HS {$totals['rate']}%: -{$fee} G) | {$chargeId}";

            $db->prepare(
                "INSERT INTO wallet_transactions
                   (id, user_id, type, amount, currency, fee, net_amount, description, status)
                 VALUES (?, ?, 'CREDIT', ?, 'HTG', ?, ?, ?, 'COMPLETED')"
            )->execute([uuid(), $userId, $gross, $fee, $net, $desc]);

            if (function_exists('sendNotification')) {
                sendNotification(
                    'WALLET_CREDIT',
                    '💳 Pèman Stripe resevwa!',
                    "Kòmann #{$order['order_number']} paye pa kart. +"
                        . number_format($net, 2) . " G.",
                    $userId, $sellerId
                );
            }
        }
    } catch (\Exception $e) {
        // Log erè men pa bloke kliyan — pèman deja konfime
        error_log('[Stripe Process] Wallet credit error: ' . $e->getMessage());
    }
    // ── HS komisyon (krede sou wallet platfòm) ──────────────
    // Deja jere pa creditSellersForOrder si ou pase lòt metòd, sinon mete la isi.
    // NB: helper la deja kontwole doub kredi.

    // ── Krede HS komisyon via helper ────────────────────────
    creditHSCommission($db, '', 0, $order['order_number'], 'STRIPE'); // Deja jere nan seller loop anlè

    // ── Notifye kliyan ───────────────────────────────────────
    if (function_exists('sendNotification')) {
        sendNotification(
            'PAYMENT_CONFIRMED',
            '✅ Pèman Stripe konfime!',
            'Pèman kart pou kòmann ' . $order['order_number'] . ' reyisi. Mèsi!',
            $order['user_id'], null, ['order_id' => $order['id']]
        );
    }

    // Efase panye apre peman Stripe konfime
    $_SESSION['cart'] = [];

    jsonOut(true, SITE_URL . '/frontend/pages/order_confirmation.php?id=' . $orderId);

} catch (\Stripe\Exception\CardException $e) {
    $declineCode = $e->getDeclineCode() ?? '';
    $stripeMsg = match($declineCode) {
        'card_declined'         => '❌ Kart ou refize pa bank ou. Eseye yon lòt kart.',
        'insufficient_funds'    => '💸 Solde kart ou ensifizan. Pa gen ase lajan pou peman sa a.',
        'lost_card'             => '🚫 Kart sa a dekare pedi. Kontakte bank ou.',
        'stolen_card'           => '🚫 Kart sa a dekare vole. Kontakte bank ou.',
        'expired_card'          => '📅 Kart ou ekspire. Itilize yon lòt kart.',
        'incorrect_cvc'         => '🔢 Kòd CVC ou enkòrèk. Verifye 3 oswa 4 chif yo dèyè kart ou.',
        'incorrect_number'      => '🔢 Nimewo kart ou enkòrèk. Verifye l epi eseye ankò.',
        'do_not_honor'          => '🚫 Bank ou refize tranzaksyon an. Kontakte bank ou.',
        'processing_error'      => '⚠️ Erè tretman. Eseye ankò oswa itilize yon lòt kart.',
        'card_not_supported'    => '🚫 Tip kart sa a pa sipote. Itilize Visa, MC, oswa Amex.',
        default                 => '❌ Kart ou refize: ' . ($e->getMessage() ?: 'Erè enkoni.')
    };
    jsonOut(false, $stripeMsg);
} catch (\Stripe\Exception\RateLimitException $e) {
    jsonOut(false, 'Twòp demann. Eseye ankò nan kèk segond.');
} catch (\Stripe\Exception\InvalidRequestException $e) {
    error_log('[Stripe Process] InvalidRequest: ' . $e->getMessage());
    jsonOut(false, 'Demann Stripe invalide. Kontakte sipò.');
} catch (\Stripe\Exception\AuthenticationException $e) {
    error_log('[Stripe Process] Auth: ' . $e->getMessage());
    jsonOut(false, 'Konfigirasyon Stripe erè. Kontakte admin.');
} catch (\Stripe\Exception\ApiConnectionException $e) {
    jsonOut(false, 'Stripe pa disponib. Eseye ankò.');
} catch (\Stripe\Exception\ApiErrorException $e) {
    error_log('[Stripe Process] ApiError: ' . $e->getMessage());
    jsonOut(false, 'Erè Stripe: ' . $e->getMessage());
} catch (\Exception $e) {
    error_log('[Stripe Process] General: ' . $e->getMessage());
    jsonOut(false, 'Erè entèn. Kontakte sipò si lajan retire.');
}
