<?php
/**
 * HorizonStore — Paj Verifikasyon Konfigirasyon
 * ==============================================
 * Ale sou /setup_check.php pou wè si tout bagay konfigire kòrèkteman.
 * EFASE oswa PWOTEJE fichye sa a apre ou fin konfigire!
 */

// Entèdi aksè si pa nan localhost oswa si ENV=production
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line),'#') || !str_contains($line,'=')) continue;
        [$k,$v] = explode('=',$line,2);
        $_ENV[trim($k)] = trim($v);
    }
}
$isLocal = in_array($host, ['localhost','127.0.0.1','::1']) || str_contains($host, 'localhost');
if (!$isLocal && ($_ENV['APP_ENV'] ?? 'development') === 'production') {
    http_response_code(403); die('Aksè entèdi nan pwodiksyon.');
}

function chk($label, $ok, $note='') {
    $icon = $ok ? '✅' : '❌';
    $color = $ok ? '#4caf7d' : '#e05252';
    echo "<tr><td style='padding:10px 14px'>$icon <strong>$label</strong></td><td style='padding:10px 14px;color:$color'>".($ok?'OK':'ECHWE')."</td><td style='padding:10px 14px;color:#aaa;font-size:13px'>$note</td></tr>";
}
function val($label, $v, $secret=false) {
    $display = $secret ? (strlen($v)>4 ? substr($v,0,4).'****' : ($v?'Mete':'<span style="color:#e05252">Vid</span>')) : ($v ?: '<span style="color:#e05252">Vid</span>');
    echo "<tr><td style='padding:10px 14px'><strong>$label</strong></td><td colspan='2' style='padding:10px 14px;font-family:monospace;color:#c9a84c'>$display</td></tr>";
}
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>HorizonStore — Verifikasyon Konfigirasyon</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{background:#0d1520;color:#e2e8f0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;padding:32px 16px}
h1{font-size:1.5rem;font-weight:800;color:#c9a84c;margin-bottom:4px}
.wrap{max-width:760px;margin:0 auto}
.section{background:#131e2d;border:1px solid #1e2f45;border-radius:12px;overflow:hidden;margin-bottom:20px}
.section-title{background:#0a1625;padding:12px 20px;font-weight:700;font-size:.95rem;color:#94a3b8;border-bottom:1px solid #1e2f45}
table{width:100%;border-collapse:collapse}
tr{border-bottom:1px solid #1a2a3a}
tr:last-child{border:none}
.ok{color:#4caf7d;font-weight:600}
.warn{color:#f59e0b;font-weight:600}
.err{color:#e05252;font-weight:600}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700}
.bdg-ok{background:rgba(76,175,125,.15);color:#4caf7d}
.bdg-warn{background:rgba(245,158,11,.15);color:#f59e0b}
.bdg-err{background:rgba(224,82,82,.15);color:#e05252}
</style>
</head>
<body>
<div class="wrap">
  <h1>🔧 HorizonStore — Verifikasyon Konfigirasyon</h1>
  <p style="color:#64748b;margin-bottom:24px;font-size:.85rem">⚠️ Efase fichye <code>setup_check.php</code> apre ou fin konfigire sit la!</p>

  <!-- PHP -->
  <div class="section">
    <div class="section-title">🐘 PHP &amp; Sèvè</div>
    <table>
    <?php
    chk('PHP >= 8.1', PHP_VERSION_ID >= 80100, 'Vèsyon: '.PHP_VERSION);
    chk('PDO MySQL', extension_loaded('pdo_mysql'), 'Obligatwa pou baz done');
    chk('cURL', extension_loaded('curl'), 'Obligatwa pou WA, SMS, Stripe');
    chk('mbstring', extension_loaded('mbstring'), 'Pou tèks Unicode');
    chk('GD / Imagick', extension_loaded('gd') || extension_loaded('imagick'), 'Pou resize foto');
    chk('OpenSSL', extension_loaded('openssl'), 'Pou HTTPS ak sesyon');
    chk('Dossier uploads/ ekri', is_writable(__DIR__.'/uploads'), 'Obligatwa pou foto pwodui');
    ?>
    </table>
  </div>

  <!-- BD -->
  <div class="section">
    <div class="section-title">🗄️ Baz Done</div>
    <table>
    <?php
    $dbOk = false;
    try {
        require_once __DIR__.'/config/database.php';
        $pdo = getDB();
        $dbOk = true;
        chk('Koneksyon MySQL', true, DB_HOST.' / '.DB_NAME);
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $needed = ['users','sellers','products','orders','order_items','reviews','coupons','newsletter_subscribers','admin_logs'];
        foreach ($needed as $t) {
            chk("Table: $t", in_array($t, $tables));
        }
    } catch (Exception $e) {
        chk('Koneksyon MySQL', false, htmlspecialchars($e->getMessage()));
    }
    ?>
    </table>
  </div>

  <!-- ENV Variables -->
  <div class="section">
    <div class="section-title">🔑 Variab Anviwonnman (.env)</div>
    <table>
    <?php
    val('SITE_URL',    $_ENV['SITE_URL']    ?? '');
    val('ADMIN_EMAIL', $_ENV['ADMIN_EMAIL'] ?? '');
    chk('DB_PASS defini', isset($_ENV['DB_PASS']));
    chk('GOOGLE_CLIENT_ID', !empty($_ENV['GOOGLE_CLIENT_ID']), 'Pou koneksyon Google');
    chk('FB_APP_ID', !empty($_ENV['FB_APP_ID']), 'Pou koneksyon Facebook');

    $stripeKey = $_ENV['STRIPE_SECRET_KEY'] ?? '';
    $stripeOk  = !empty($stripeKey);
    $stripeLive = str_starts_with($stripeKey, 'sk_live_');
    chk('STRIPE_SECRET_KEY', $stripeOk, $stripeLive ? '✅ Kle LIVE aktif' : '⚠️ Toujou kle TEST — pa pou pwodiksyon!');

    chk('WA_TOKEN (WhatsApp)', !empty($_ENV['WA_TOKEN']), 'Pou notifikasyon WhatsApp');
    chk('WA_PHONE_ID', !empty($_ENV['WA_PHONE_ID']), 'Phone Number ID Meta');
    chk('TWILIO_SID (SMS)', !empty($_ENV['TWILIO_SID']), 'Pou notifikasyon SMS');
    chk('TWILIO_TOKEN', !empty($_ENV['TWILIO_TOKEN']));
    chk('TWILIO_FROM', !empty($_ENV['TWILIO_FROM']));
    chk('MONCASH_CLIENT_ID', !empty($_ENV['MONCASH_CLIENT_ID']), 'Pou pèman MonCash');
    $mcLive = filter_var($_ENV['MONCASH_IS_LIVE']??'false', FILTER_VALIDATE_BOOLEAN);
    chk('MONCASH_IS_LIVE', true, $mcLive ? '✅ Mode LIVE aktif' : '⚠️ Mode SANDBOX — pa pou pwodiksyon!');
    chk('FACEBOOK_URL (rezo sosyal)', !empty($_ENV['FACEBOOK_URL']), 'Lyen paj Facebook ou');
    ?>
    </table>
  </div>

  <!-- SMTP -->
  <div class="section">
    <div class="section-title">📧 SMTP (Imel)</div>
    <table>
    <?php
    if ($dbOk && defined('SMTP_HOST')) {
        val('SMTP_HOST', SMTP_HOST ?? '');
        val('SMTP_USER', SMTP_USER ?? '');
        chk('SMTP_PASS defini', !empty(SMTP_PASS));
    } else {
        echo "<tr><td colspan='3' style='padding:12px;color:#64748b'>Chaje config/mail.php pou wè SMTP info</td></tr>";
    }
    ?>
    </table>
  </div>

  <!-- Fichye enpòtan -->
  <div class="section">
    <div class="section-title">📁 Fichye &amp; Dossye Enpòtan</div>
    <table>
    <?php
    $files = [
        '.env'                                     => 'Konfigirasyon sekrè',
        'assets/img/icon-192.png'                  => 'Ikòn PWA 192px',
        'assets/img/icon-512.png'                  => 'Ikòn PWA 512px',
        'manifest.json'                            => 'Manifest PWA',
        'frontend/pages/my_reviews.php'            => 'Paj review kliyan',
        'seller/frontend/pages/edit_product.php'   => 'Paj edit pwodui vandè',
    ];
    foreach ($files as $f => $lbl) {
        chk($lbl, file_exists(__DIR__.'/'.$f), $f);
    }
    ?>
    </table>
  </div>

  <div style="margin-top:20px;padding:16px;background:#0a1625;border-radius:10px;border:1px solid #1e2f45;font-size:.82rem;color:#64748b">
    ⚠️ <strong>Sekirite:</strong> Efase oswa rname fichye <code>setup_check.php</code> sa a anvan ou lanse sit la ann piblik.<br>
    Ou ka fè sa ak: <code>rm /path/to/horizonstore/setup_check.php</code>
  </div>
</div>
</body>
</html>
