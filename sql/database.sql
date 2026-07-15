<?php
// =============================================
// HorizonStore — Configuration
// =============================================

define('SITE_NAME', 'HorizonStore');

// ── SITE_URL — CHANJE SA SI PORT OU DIFERAN ──
if (!defined('SITE_URL')) {
    define('SITE_URL', 'http://localhost:8080/horizonstore');
}

define('DB_HOST',                 'localhost');
define('DB_NAME',                 'horizonstore');
define('DB_USER',                 'root');
define('DB_PASS',                 '');
define('UPLOAD_PATH',             __DIR__ . '/../uploads/');
define('UPLOAD_URL',              SITE_URL . '/uploads/');
define('APP_ENV',                 'development');
define('ADMIN_EMAIL',             'joemaneshoriz@gmail.com');
define('COMMISSION_RATE',         3);
define('COMMISSION_MIN_ITEMS',    30);
define('SELLER_REGISTRATION_FEE', 250);

// ── Google OAuth ──
define('GOOGLE_CLIENT_ID',     $_ENV['GOOGLE_CLIENT_ID']     ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');

// ── Facebook OAuth ──
define('FB_APP_ID',     $_ENV['FB_APP_ID']     ?? '');
define('FB_APP_SECRET', $_ENV['FB_APP_SECRET'] ?? '');

// =============================================
// Koneksyon Baz Done
// =============================================
function getDB(): PDO {
    static $pdo = null;

    // ── Fonksyon pou kreye yon koneksyon fre ──────────────────────────────
    $connect = function(): PDO {
        try {
            $db = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    // Pèmèt PDO rekonekte si koneksyon mouri (MySQL 8+)
                    PDO::ATTR_PERSISTENT         => false,
                ]
            );
            // Ranje timeout MySQL a pou evite dekoneksyon rapid
            $db->exec("SET SESSION wait_timeout=28800, interactive_timeout=28800");
            return $db;
        } catch (PDOException $e) {
            die("<div style='font-family:sans-serif;padding:40px;background:#1a1a1a;color:#c9a84c;text-align:center'>
                <h2>Koneksyon baz done echwe</h2>
                <p style='color:#aaa'>Asire XAMPP MySQL ap mache epi ou kreye baz done <strong>horizonstore</strong></p>
                <code style='color:#888'>" . htmlspecialchars($e->getMessage()) . "</code>
            </div>");
        }
    };

    // ── Si pa gen koneksyon, kreye youn ──────────────────────────────────
    if ($pdo === null) {
        $pdo = $connect();
        return $pdo;
    }

    // ── Verifye si koneksyon an toujou vivan (MySQL server gone away) ────
    try {
        $pdo->query("SELECT 1");
    } catch (PDOException $e) {
        // Erè 2006 = MySQL server has gone away
        // Erè 2013 = Lost connection to MySQL server
        $code = $e->errorInfo[1] ?? 0;
        if (in_array($code, [2006, 2013, 2055])) {
            // Rekonekte silansyèzman
            $pdo = $connect();
        } else {
            // Lòt kalite erè — leave it propagate
            throw $e;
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