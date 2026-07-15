<?php
// =============================================
// HorizonStore — OAuth Handler v2
// Sipòte: Google + Facebook
// =============================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$provider = strtolower(trim($_GET['provider'] ?? ''));

if (!in_array($provider, ['google', 'facebook'])) {
    setFlash('error', 'Founisè OAuth pa valid.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

// =============================================
// KONFIGIRASYON
// =============================================
$REDIRECT_BASE = SITE_URL . '/backend/api/oauth.php';

$config = [
    'google' => [
        'client_id'     => defined('GOOGLE_CLIENT_ID')     ? GOOGLE_CLIENT_ID     : '',
        'client_secret' => defined('GOOGLE_CLIENT_SECRET') ? GOOGLE_CLIENT_SECRET : '',
        'redirect_uri'  => $REDIRECT_BASE . '?provider=google',
        'auth_url'      => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url'     => 'https://oauth2.googleapis.com/token',
        'userinfo_url'  => 'https://www.googleapis.com/oauth2/v2/userinfo',
        'scope'         => 'openid email profile',
    ],
    'facebook' => [
        'client_id'     => defined('FB_APP_ID')     ? FB_APP_ID     : '',
        'client_secret' => defined('FB_APP_SECRET') ? FB_APP_SECRET : '',
        'redirect_uri'  => $REDIRECT_BASE . '?provider=facebook',
        'auth_url'      => 'https://www.facebook.com/v19.0/dialog/oauth',
        'token_url'     => 'https://graph.facebook.com/v19.0/oauth/access_token',
        'userinfo_url'  => 'https://graph.facebook.com/me?fields=id,name,email',
        'scope'         => 'email,public_profile',
    ],
];

$cfg = $config[$provider];

// Tcheke si credentials konfigire
if (empty($cfg['client_id']) || empty($cfg['client_secret'])) {
    setFlash('error', 'Koneksyon ' . ucfirst($provider) . ' pa konfigire. Itilize imel olye a.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

// =============================================
// ETAP 1 — Pa gen code: redirijè itilizatè
// =============================================
if (!isset($_GET['code'])) {
    if (!empty($_GET['redirect'])) {
        $_SESSION['oauth_redirect'] = $_GET['redirect'];
    }

    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state']    = $state;
    $_SESSION['oauth_provider'] = $provider;

    $params = [
        'client_id'     => $cfg['client_id'],
        'redirect_uri'  => $cfg['redirect_uri'],
        'response_type' => 'code',
        'scope'         => $cfg['scope'],
        'state'         => $state,
    ];

    if ($provider === 'google') {
        $params['access_type'] = 'online';
        $params['prompt']      = 'select_account';
    }

    header("Location: " . $cfg['auth_url'] . '?' . http_build_query($params));
    exit;
}

// =============================================
// ETAP 2 — Code resevwa: jwenn token
// =============================================
if (isset($_GET['error'])) {
    setFlash('error', 'Ou kansele koneksyon an.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

$receivedState = $_GET['state'] ?? '';
$savedState    = $_SESSION['oauth_state'] ?? '';

if (empty($receivedState) || !hash_equals($savedState, $receivedState)) {
    setFlash('error', 'Erè sekirite. Eseye ankò.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}
unset($_SESSION['oauth_state']);

$tokenData = _httpPost($cfg['token_url'], [
    'code'          => $_GET['code'],
    'client_id'     => $cfg['client_id'],
    'client_secret' => $cfg['client_secret'],
    'redirect_uri'  => $cfg['redirect_uri'],
    'grant_type'    => 'authorization_code',
]);

if (empty($tokenData['access_token'])) {
    error_log("OAuth token error ($provider): " . json_encode($tokenData));
    setFlash('error', 'Koneksyon ' . ucfirst($provider) . ' echwe. Eseye ankò.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

// =============================================
// ETAP 3 — Jwenn enfòmasyon itilizatè
// =============================================
if ($provider === 'facebook') {
    $userInfo = _httpGet($cfg['userinfo_url'] . '&access_token=' . urlencode($tokenData['access_token']));
} else {
    $userInfo = _httpGet($cfg['userinfo_url'], [
        'Authorization: Bearer ' . $tokenData['access_token'],
    ]);
}

if (empty($userInfo)) {
    setFlash('error', 'Pa kapab jwenn enfòmasyon kont ou. Eseye ankò.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

// =============================================
// ETAP 4 — Konekte oswa kreye kont
// =============================================
$oauthEmail = trim($userInfo['email'] ?? '');
$oauthName  = trim($userInfo['name']  ?? '');
$oauthId    = trim($userInfo['id']    ?? ($userInfo['sub'] ?? ''));

if (empty($oauthEmail)) {
    setFlash('error', 'Pa kapab jwenn imel ou. Eseye avèk yon lòt metòd.');
    header("Location: " . SITE_URL . "/backend/auth/login.php");
    exit;
}

$db = getDB();

$stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
$stmt->execute([$oauthEmail]);
$existingUser = $stmt->fetch();

if ($existingUser) {
    if (!empty($existingUser['is_banned'])) {
        setFlash('error', 'Kont ou bane.');
        header("Location: " . SITE_URL . "/backend/auth/login.php");
        exit;
    }
    if (in_array($existingUser['oauth_provider'], ['local', null, ''])) {
        $db->prepare("UPDATE users SET oauth_provider=?, oauth_id=?, email_verified=1 WHERE id=?")
           ->execute([$provider, $oauthId, $existingUser['id']]);
    }
    $_SESSION['user_id']   = $existingUser['id'];
    $_SESSION['user_role'] = $existingUser['role'];
    $welcomeName = explode(' ', $existingUser['name'])[0];
} else {
    $nameParts = explode(' ', $oauthName, 2);
    $firstName = $nameParts[0] ?? $oauthName;
    $lastName  = $nameParts[1] ?? '';
    $newUserId = function_exists('uuid') ? uuid() : bin2hex(random_bytes(8));

    $db->prepare("
        INSERT INTO users (id, email, name, prenom, role, oauth_provider, oauth_id, email_verified, password)
        VALUES (?, ?, ?, ?, 'CUSTOMER', ?, ?, 1, NULL)
    ")->execute([$newUserId, $oauthEmail, $lastName ?: $firstName, $firstName, $provider, $oauthId]);

    $_SESSION['user_id']   = $newUserId;
    $_SESSION['user_role'] = 'CUSTOMER';
    $welcomeName = $firstName;
}

// ── Redirijè ─────────────────────────────────
setFlash('success', 'Byenveni, ' . htmlspecialchars($welcomeName) . '! 👋');

$redirect = $_SESSION['oauth_redirect'] ?? '';
unset($_SESSION['oauth_redirect'], $_SESSION['oauth_provider']);

$role = $_SESSION['user_role'];
if (in_array($role, ['ADMIN', 'SUBADMIN'])) {
    header("Location: " . SITE_URL . "/admin/");
} elseif ($role === 'SELLER') {
    header("Location: " . SITE_URL . "/seller/frontend/pages/dashboard.php");
} elseif (!empty($redirect)) {
    header("Location: " . SITE_URL . urldecode($redirect));
} else {
    header("Location: " . SITE_URL . "/");
}
exit;

// =============================================
// FONKSYON ITILITÈ
// =============================================
function _httpPost(string $url, array $data): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($data),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    $error  = curl_error($ch);
    curl_close($ch);
    if ($error) { error_log("OAuth POST cURL: $error"); return []; }
    return json_decode($result, true) ?? [];
}

function _httpGet(string $url, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $result = curl_exec($ch);
    $error  = curl_error($ch);
    curl_close($ch);
    if ($error) { error_log("OAuth GET cURL: $error"); return []; }
    return json_decode($result, true) ?? [];
}