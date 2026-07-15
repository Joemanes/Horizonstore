<?php
/**
 * backend/payments/natcash_pay.php
 * ─────────────────────────────────────────────────────────────
 * Inisye pèman NatCash via cURL (san Guzzle/Composer).
 *
 * Flux:
 *   checkout.php → backend/payments/natcash_pay.php?order_id=XXX
 *                → Pòtal NatCash (kliyan peye)
 *                → backend/payments/natcash_return.php?orderNumber=XX&code=1&signature=YY
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
requireLogin();

// ── Chaje src NatCash dirèkteman (san Composer) ──────────────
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
use Mds\Natcash\PaymentRequest;
use Mds\Natcash\Exception\NatcashException;

// ── Valide order_id ──────────────────────────────────────────
$orderId = trim($_GET['order_id'] ?? '');
if (!$orderId) {
    header('Location: ' . SITE_URL . '/frontend/pages/cart.php');
    exit;
}

$db   = getDB();
$user = currentUser();

$orderStmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");
$orderStmt->execute([$orderId, $user['id']]);
$order = $orderStmt->fetch();

if (!$order || !in_array($order['payment_status'], ['PENDING', 'PENDING_NC', 'PAID'])) {
    setFlash('error', 'Kòmann invalide oswa deja paye.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// ── Jwenn credentials nan BD ─────────────────────────────────
$creds = getPaymentApiCredentials('NATCASH_API');

if (empty($creds['api_key']) || empty($creds['api_secret'])) {
    setFlash('error', 'NatCash pa konfigire. Kontakte admin.');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php');
    exit;
}

// ── Dekode api_key (JSON oswa pipe-separated) ────────────────
// Format JSON: {"partnerCode":"","functionCode":"","username":"","privateKey":""}
// Format pipe: "PARTNER_CODE|FUNCTION_CODE|USERNAME|PRIVATE_KEY"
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

if (!$partnerCode || !$username || !$password || !$privateKey || !$functionCode) {
    setFlash('error', 'Konfigirasyon NatCash inkonplè. Kontakte admin.');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php');
    exit;
}

try {
    // ── Si Guzzle disponib: itilize SDK nòmalman ─────────────
    if (class_exists('GuzzleHttp\Client')) {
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
        $payment = PaymentRequest::fromArray([
            'orderNumber' => $order['order_number'],
            'amount'      => (float) round($order['total'], 2),
        ]);
        $natcash     = new Natcash($config, $isDebug);
        $response    = $natcash->makePayment($payment);
        $redirectUrl = $response->getRedirect();

    } else {
        // ── Fallback: cURL dirèk san Guzzle ──────────────────
        $redirectUrl = _natcashMakePaymentCurl(
            $partnerCode, $functionCode, $username, $password,
            $privateKey, $callbackUrl,
            $order['order_number'], (float) round($order['total'], 2),
            $isDebug
        );
    }

    if (!$redirectUrl) {
        throw new \RuntimeException('URL pòtal NatCash vid.');
    }

    // Mete estati kòmann
    $db->prepare(
        "UPDATE orders SET payment_method='NATCASH_API', updated_at=NOW() WHERE id=?"
    )->execute([$orderId]);

    header('Location: ' . $redirectUrl);
    exit;

} catch (NatcashException $e) {
    error_log('[NatCash Pay] SDK error: ' . $e->getMessage());
    setFlash('error', 'Erè NatCash: ' . $e->getMessage());
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php');
    exit;
} catch (\Exception $e) {
    error_log('[NatCash Pay] Error: ' . $e->getMessage());
    setFlash('error', 'NatCash pa disponib kounye a. Eseye ankò.');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php');
    exit;
}

// ════════════════════════════════════════════════════════════
//  cURL fallback — rele API NatCash dirèkteman san Guzzle
// ════════════════════════════════════════════════════════════
function _natcashMakePaymentCurl(
    string $partnerCode, string $functionCode,
    string $username,    string $password,
    string $privateKey,  string $callbackUrl,
    string $orderNumber, float  $amount,
    bool   $isDebug
): string {
    $baseUrl  = $isDebug
        ? 'https://testmerchantpay.natcom.com.ht/api/online-payment/'
        : 'https://merchantpay.natcom.com.ht/api/online-payment/';
    $endpoint = $baseUrl . 'credential';

    $requestId = _natcashUuid();
    $timestamp = (int) round(microtime(true) * 1000);
    $accessKey = hash('sha256', $privateKey . $requestId);

    $sigParams = $accessKey . $partnerCode . $username . $password
               . $timestamp . $requestId . $orderNumber . $amount;
    $signature = hash_hmac('sha256', $sigParams, $privateKey);

    $payload = [
        'partnerCode'    => $partnerCode,
        'username'       => $username,
        'password'       => $password,
        'callbackUrl'    => $callbackUrl,
        'enableFee'      => true,
        'language'       => 'ht',
        'orderNumber'    => $orderNumber,
        'amount'         => $amount,
        'timestamp'      => $timestamp,
        'requestId'      => $requestId,
        'skipPhoneInput' => false,
        'signature'      => $signature,
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => !$isDebug,
    ]);

    $body    = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) throw new \RuntimeException('cURL NatCash error: ' . $curlErr);

    $data = json_decode($body, true);
    if (!isset($data['data']['url'])) {
        throw new \RuntimeException('NatCash API: ' . ($data['message'] ?? $body));
    }

    return $data['data']['url'];
}

function _natcashUuid(): string {
    $d    = random_bytes(16);
    $d[6] = chr(ord($d[6]) & 0x0F | 0x40);
    $d[8] = chr(ord($d[8]) & 0x3F | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}
