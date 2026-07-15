<?php
// =============================================
// HorizonStore — Configuration
// =============================================

// ── Chaje .env ──
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
        putenv(trim($key) . '=' . trim($value));
    }
}

define('SITE_NAME', 'HorizonStore');

// ── SITE_URL — Chaje nan .env si disponib ──
if (!defined('SITE_URL')) {
    define('SITE_URL', $_ENV['SITE_URL'] ?? 'http://localhost:8080/horizonstore');
}

define('DB_HOST',                 $_ENV['DB_HOST']   ?? 'localhost');
define('DB_NAME',                 $_ENV['DB_NAME']   ?? 'horizonstore');
define('DB_USER',                 $_ENV['DB_USER']   ?? 'root');
define('DB_PASS',                 $_ENV['DB_PASS']   ?? '');
define('UPLOAD_PATH',             __DIR__ . '/../uploads/');
define('UPLOAD_URL',              SITE_URL . '/uploads/');
define('APP_ENV',                 $_ENV['APP_ENV']   ?? 'development');
define('ADMIN_EMAIL',             $_ENV['ADMIN_EMAIL'] ?? '');
define('COMMISSION_RATE',         3);
define('COMMISSION_MIN_ITEMS',    30);
define('SELLER_REGISTRATION_FEE', 500);

// ── Google OAuth ──
define('GOOGLE_CLIENT_ID',     $_ENV['GOOGLE_CLIENT_ID']     ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');

// ── Facebook OAuth ──
define('FB_APP_ID',     $_ENV['FB_APP_ID']     ?? '');
define('FB_APP_SECRET', $_ENV['FB_APP_SECRET'] ?? '');

// ── Stripe ──
define('STRIPE_SECRET_KEY', $_ENV['STRIPE_SECRET_KEY'] ?? '');
define('STRIPE_PUBLIC_KEY', $_ENV['STRIPE_PUBLIC_KEY'] ?? '');

// ── WhatsApp (Meta Cloud API) ──
// Setup: https://developers.facebook.com/docs/whatsapp/cloud-api/get-started
define('WA_TOKEN',    $_ENV['WA_TOKEN']    ?? '');  // Permanent access token
define('WA_PHONE_ID', $_ENV['WA_PHONE_ID'] ?? '');  // Phone Number ID (pa nimewo a, men ID a)

// ── SMS (Twilio) ──
// Setup: https://www.twilio.com/ — Trial gratis disponib
define('TWILIO_SID',   $_ENV['TWILIO_SID']   ?? '');
define('TWILIO_TOKEN', $_ENV['TWILIO_TOKEN'] ?? '');
define('TWILIO_FROM',  $_ENV['TWILIO_FROM']  ?? ''); // Twilio phone number (+1xxx...)

// ── Rezo Sosyal ──
define('FACEBOOK_URL',  $_ENV['FACEBOOK_URL']  ?? '');
define('INSTAGRAM_URL', $_ENV['INSTAGRAM_URL'] ?? '');
define('WHATSAPP_URL',  $_ENV['WHATSAPP_URL']  ?? '');
define('TIKTOK_URL',    $_ENV['TIKTOK_URL']    ?? 'https://tiktok.com/@joemans00756347');

// ── Enfòmasyon Kontak Ofisyèl ──
define('SUPPORT_EMAIL',         $_ENV['SUPPORT_EMAIL']         ?? 'Horizonstorehs@gmail.com');
define('SUPPORT_PHONE',         $_ENV['SUPPORT_PHONE']         ?? '+50955295371');
define('SUPPORT_PHONE_DISPLAY', $_ENV['SUPPORT_PHONE_DISPLAY'] ?? '+509 5529 5371');
define('SUPPORT_TIKTOK_HANDLE', $_ENV['SUPPORT_TIKTOK_HANDLE'] ?? '@HorizonStore');

// ── MonCash API ──
// Chanje MONCASH_IS_LIVE a true pou pwodiksyon
define('MONCASH_CLIENT_ID',     $_ENV['MONCASH_CLIENT_ID']     ?? '');
define('MONCASH_CLIENT_SECRET', $_ENV['MONCASH_CLIENT_SECRET'] ?? '');
define('MONCASH_IS_LIVE',       filter_var($_ENV['MONCASH_IS_LIVE'] ?? 'false', FILTER_VALIDATE_BOOLEAN));

// =============================================
// Koneksyon Baz Done
// =============================================
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            die("<div style='font-family:sans-serif;padding:40px;background:#1a1a1a;color:#c9a84c;text-align:center'>
                <h2>Koneksyon baz done echwe</h2>
                <p style='color:#aaa'>Asire XAMPP MySQL ap mache epi ou kreye baz done <strong>horizonstore</strong></p>
                <code style='color:#888'>" . htmlspecialchars($e->getMessage()) . "</code>
            </div>");
        }
    }
    return $pdo;
}

// =============================================
// CSRF Protection
// =============================================
function csrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die("<div style='font-family:sans-serif;padding:40px;text-align:center;color:red'>
            <h2>Sesyon ekspire</h2>
            <p>Retounen en arriere epi eseye anko.</p>
            <a href='javascript:history.back()'>Retounen</a>
        </div>");
    }
}
