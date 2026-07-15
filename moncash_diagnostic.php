<?php
/**
 * moncash_diagnostic.php — Tès koneksyon MonCash
 * Mete fichye sa a nan: C:\xampp\htdocs\horizonstore\
 * Epi ale: localhost:8080/horizonstore/moncash_diagnostic.php
 * 
 * EFASE oswa RETIRE li apre debogaj!
 */

// Chaje konfigirasyon HorizonStore
$baseDir = __DIR__;
require_once $baseDir . '/config/database.php';
require_once $baseDir . '/backend/helpers/functions.php';
require_once $baseDir . '/config/payment_methods.php';
require_once $baseDir . '/moncashPay/MoncashManager.php';

$results = [];

// ── Tès 1: Verifye OpenSSL ───────────────────────────────────
$results['openssl'] = [
    'label'  => 'OpenSSL aktif?',
    'status' => extension_loaded('openssl') ? 'ok' : 'error',
    'value'  => extension_loaded('openssl') ? 'Wi ✅' : 'NON ❌ — Korije php.ini (retire ; anvan extension=openssl)',
];

// ── Tès 2: Verifye cURL ──────────────────────────────────────
$results['curl'] = [
    'label'  => 'cURL aktif?',
    'status' => extension_loaded('curl') ? 'ok' : 'error',
    'value'  => extension_loaded('curl') ? 'Wi ✅' : 'NON ❌ — Korije php.ini (aktive extension=curl)',
];

// ── Tès 3: Jwenn kredentyèl nan BD ───────────────────────────
$creds = null;
try {
    $creds = getPaymentApiCredentials('MONCASH_API');
    $results['creds_db'] = [
        'label'  => 'Kredentyèl MonCash nan BD',
        'status' => !empty($creds['api_key']) ? 'ok' : 'warning',
        'value'  => !empty($creds['api_key'])
            ? 'Jwenn ✅ (clientId: ' . substr($creds['api_key'], 0, 8) . '...)'
            : 'Vid ⚠️ — ap itilize kle fallback',
    ];
} catch (Exception $e) {
    $results['creds_db'] = [
        'label'  => 'Kredentyèl MonCash nan BD',
        'status' => 'warning',
        'value'  => 'Erè BD: ' . $e->getMessage(),
    ];
}

// Itilize fallback si vid
if (empty($creds['api_key'])) {
    $creds = [
        'api_key'    => $_ENV['MONCASH_SANDBOX_CLIENT_ID'] ?? '',
        'api_secret' => $_ENV['MONCASH_SANDBOX_CLIENT_SECRET'] ?? '',
        'is_live'    => false,
    ];
}

$isLive = (bool)($creds['is_live'] ?? false);
$results['mode'] = [
    'label'  => 'Mòd operasyon',
    'status' => 'info',
    'value'  => $isLive ? '🟢 PWODUKSYON (Reyèl)' : '🟡 SANDBOX (Tès)',
];

// ── Tès 4: Koneksyon rezò (ping sandbox) ─────────────────────
$host = $isLive ? 'moncashbutton.digicelgroup.com' : 'sandbox.moncashbutton.digicelgroup.com';
$pingCurl = curl_init();
curl_setopt_array($pingCurl, [
    CURLOPT_URL            => 'https://' . $host . '/',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_NOBODY         => true,
]);
curl_exec($pingCurl);
$pingCode = curl_getinfo($pingCurl, CURLINFO_HTTP_CODE);
$pingErr  = curl_error($pingCurl);
curl_close($pingCurl);

$results['network'] = [
    'label'  => 'Koneksyon rezò → ' . $host,
    'status' => $pingErr ? 'error' : ($pingCode > 0 ? 'ok' : 'error'),
    'value'  => $pingErr
        ? '❌ Bloke: ' . $pingErr
        : ($pingCode > 0
            ? '✅ Aksesib (HTTP ' . $pingCode . ')'
            : '❌ Pa reponn'),
];

// ── Tès 5: generateToken ─────────────────────────────────────
$mc               = new MoncashPayment;
$mc->clientId     = $creds['api_key'];
$mc->clientSecret = $creds['api_secret'];
$mc->isLive       = $isLive;
$mc->amount       = 100;
$mc->orderId      = 'TEST' . time();

// Kaptire error_log output
$tokenRaw = null;
$tokenLog = [];

// Test generateToken avec output brut
$base     = $isLive ? 'https://moncashbutton.digicelgroup.com' : 'https://sandbox.moncashbutton.digicelgroup.com';
$tokenUrl = $base . '/Api/oauth/token?scope=read,write&grant_type=client_credentials';

$tc = curl_init();
curl_setopt_array($tc, [
    CURLOPT_URL            => $tokenUrl,
    CURLOPT_USERPWD        => $creds['api_key'] . ':' . $creds['api_secret'],
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_CONNECTTIMEOUT => 8,
]);
$tokenRaw  = curl_exec($tc);
$tokenHttp = curl_getinfo($tc, CURLINFO_HTTP_CODE);
$tokenErr  = curl_error($tc);
curl_close($tc);

$tokenData = json_decode($tokenRaw, true);
$token     = $tokenData['access_token'] ?? null;

$results['token'] = [
    'label'  => 'generateToken() — Jwenn access_token',
    'status' => $token ? 'ok' : 'error',
    'value'  => $tokenErr
        ? '❌ cURL error: ' . $tokenErr
        : ($token
            ? '✅ Token jwenn (HTTP ' . $tokenHttp . '): ' . substr($token, 0, 20) . '...'
            : '❌ HTTP ' . $tokenHttp . ' — Repons: ' . htmlspecialchars($tokenRaw)),
];

// ── Tès 6: postPayment (sèlman si token ok) ──────────────────
if ($token) {
    $payload = json_encode(['amount' => 100, 'orderId' => 'TEST' . time()]);
    $pc = curl_init();
    curl_setopt_array($pc, [
        CURLOPT_URL            => $base . '/Api/v1/CreatePayment',
        CURLOPT_POST           => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $payRaw  = curl_exec($pc);
    $payHttp = curl_getinfo($pc, CURLINFO_HTTP_CODE);
    $payErr  = curl_error($pc);
    curl_close($pc);

    $payData   = json_decode($payRaw, true);
    $payToken  = $payData['payment_token']['token'] ?? null;

    $results['payment'] = [
        'label'  => 'postPayment() — Kreye peman tès (100 HTG)',
        'status' => $payToken ? 'ok' : 'error',
        'value'  => $payErr
            ? '❌ cURL error: ' . $payErr
            : ($payToken
                ? '✅ Peman kreye! Redirect URL prèt. MonCash ap travay nòmalman.'
                : '❌ HTTP ' . $payHttp . ' — Repons: ' . htmlspecialchars($payRaw)),
    ];

    if ($payToken) {
        $results['redirect'] = [
            'label'  => 'URL redireksyon MonCash',
            'status' => 'ok',
            'value'  => $base . '/Moncash-middleware/Payment/Redirect?token=' . $payToken,
        ];
    }
} else {
    $results['payment'] = [
        'label'  => 'postPayment() — Skip (token echwe)',
        'status' => 'warning',
        'value'  => '⚠️ Pa tès — token pa disponib',
    ];
}

// ── Afiche rezilta ───────────────────────────────────────────
$colors = ['ok' => '#166534', 'error' => '#991b1b', 'warning' => '#92400e', 'info' => '#1e40af'];
$bgs    = ['ok' => '#f0fdf4', 'error' => '#fef2f2', 'warning' => '#fffbeb', 'info' => '#eff6ff'];
$borders = ['ok' => '#bbf7d0', 'error' => '#fecaca', 'warning' => '#fde68a', 'info' => '#bfdbfe'];

?><!DOCTYPE html>
<html lang="ht">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>MonCash Diagnostic — HorizonStore</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: #e2e8f0; padding: 24px; }
    h1 { font-size: 1.4rem; margin-bottom: 6px; color: #f8fafc; }
    .sub { font-size: .8rem; color: #64748b; margin-bottom: 24px; }
    .card { border-radius: 12px; padding: 14px 18px; margin-bottom: 10px; border: 1px solid; }
    .label { font-size: .78rem; font-weight: 600; opacity: .75; margin-bottom: 4px; }
    .value { font-size: .88rem; font-family: monospace; word-break: break-all; }
    .warn-box { background:#451a03;border:1px solid #b45309;border-radius:10px;padding:14px 18px;margin-top:20px;font-size:.82rem;color:#fde68a; }
  </style>
</head>
<body>
  <h1>🔍 MonCash Diagnostic</h1>
  <p class="sub">Tès otomatik tout etap koneksyon MonCash — <?= date('Y-m-d H:i:s') ?></p>

  <?php foreach ($results as $result): ?>
  <div class="card" style="background:<?= $bgs[$result['status']] ?>;border-color:<?= $borders[$result['status']] ?>">
    <div class="label" style="color:<?= $colors[$result['status']] ?>"><?= htmlspecialchars($result['label']) ?></div>
    <div class="value" style="color:<?= $colors[$result['status']] ?>"><?= htmlspecialchars($result['value']) ?></div>
  </div>
  <?php endforeach; ?>

  <div class="warn-box">
    ⚠️ <strong>Sekirite:</strong> Efase fichye <code>moncash_diagnostic.php</code> apre ou fin deboge.
    Li montre enfòmasyon sansib sou sèvè ou.
  </div>
</body>
</html>
