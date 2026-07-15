<?php
/**
 * includes/mailer.php — Sèvis Imel Santral HorizonStore
 * ======================================================
 * Fonksyon disponib:
 *   sendOtpEmail($email, $name, $otp)          — OTP verifikasyon
 *   sendWelcomeEmail($email, $name)             — Byenveni nouvo itilizatè
 *   sendOrderConfirmEmail($email, $name, $order) — Konfirmasyon kòmand
 *   sendPasswordResetEmail($email, $name, $token) — Reset modpas
 *   sendSellerApprovedEmail($email, $name)      — Vandè apwouve
 *   sendWithdrawalEmail($email, $name, $amount) — Retrait apwouve
 *   sendAgentCredentialsEmail($email, $sellerName, $agentName, $code, $pass) — Kòd/Modpas Ajan Livrezon
 */

require_once __DIR__ . '/../../assets/vendor/phpmailer/src/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Chaje konfigirasyon mail si pa chaje
if (!defined('SMTP_HOST')) {
    require_once __DIR__ . '/../../config/mail.php';
}
if (!defined('SITE_URL')) {
    require_once __DIR__ . '/../../config/database.php';
}

/**
 * Kreye yon instance PHPMailer konfigire
 */
function createMailer(): PHPMailer {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host        = SMTP_HOST;
    $mail->SMTPAuth    = SMTP_AUTH;
    $mail->Username    = SMTP_USER;
    $mail->Password    = SMTP_PASS;
    $mail->SMTPSecure  = SMTP_SECURE === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port        = SMTP_PORT;
    $mail->SMTPDebug   = MAIL_DEBUG;
    $mail->Debugoutput = 'error_log';
    $mail->CharSet     = MAIL_CHARSET;
    $mail->Timeout     = MAIL_TIMEOUT;
    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->isHTML(true);
    return $mail;
}

/**
 * Template HTML debaz pou tout imel
 */
function mailTemplate(string $title, string $body, string $footer = ''): string {
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'HorizonStore';
    $siteUrl  = defined('SITE_URL')  ? SITE_URL  : '#';
    $year     = date('Y');
    return "
<!DOCTYPE html>
<html lang='ht'>
<head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'></head>
<body style='margin:0;padding:0;background:#0e0e12;font-family:Arial,sans-serif'>
<table width='100%' cellpadding='0' cellspacing='0' style='background:#0e0e12;padding:32px 16px'>
  <tr><td align='center'>
    <table width='560' cellpadding='0' cellspacing='0' style='background:#1a1a24;border-radius:16px;overflow:hidden;border:1px solid #2a2a3a;max-width:560px;width:100%'>
      <!-- Header -->
      <tr>
        <td style='background:linear-gradient(135deg,#1e1030,#2d1a50);padding:28px 32px;text-align:center'>
          <div style='font-size:1.5rem;font-weight:900;color:#fff;letter-spacing:1px'>
            <span style='color:#c9a84c'>H</span>orizon<span style='color:#c9a84c'>S</span>tore
          </div>
        </td>
      </tr>
      <!-- Body -->
      <tr>
        <td style='padding:32px 32px 24px'>
          <h2 style='margin:0 0 16px;font-size:1.2rem;color:#fff;font-weight:700'>$title</h2>
          $body
        </td>
      </tr>
      <!-- Footer -->
      <tr>
        <td style='padding:16px 32px 28px;border-top:1px solid #2a2a3a;text-align:center'>
          " . ($footer ?: "<p style='color:#666;font-size:.75rem;margin:0'>Imel otomatik — pa reponn. | <a href='$siteUrl' style='color:#c9a84c'>$siteName</a> &copy; $year</p>") . "
        </td>
      </tr>
    </table>
  </td></tr>
</table>
</body>
</html>";
}

// ── 1. OTP Verifikasyon ────────────────────────────────────────
function sendOtpEmail(string $email, string $name, string $otp): bool {
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Bonjou <strong style='color:#fff'>$name</strong>,<br>
            Kòd verifikasyon ou a pou <strong>HorizonStore</strong> se:
        </p>
        <div style='text-align:center;margin:24px 0'>
            <div style='display:inline-block;background:linear-gradient(135deg,rgba(201,168,76,.15),rgba(201,168,76,.05));border:2px solid #c9a84c;border-radius:14px;padding:18px 36px'>
                <span style='font-size:2.4rem;font-weight:900;letter-spacing:10px;color:#c9a84c;font-family:monospace'>$otp</span>
            </div>
        </div>
        <p style='color:#888;font-size:.82rem;text-align:center;margin:0 0 20px'>
            ⏱ Kòd sa <strong style='color:#ffd166'>ekspire nan 10 minit</strong>.<br>
            Si se pa ou ki mande sa, inyore imel sa.
        </p>
        <div style='background:rgba(239,71,111,.08);border:1px solid rgba(239,71,111,.3);border-radius:8px;padding:10px 14px;margin-top:16px'>
            <p style='color:#f5a0a0;font-size:.78rem;margin:0'>
                🔒 Pa pataje kòd sa ak pèsonn. HorizonStore pa janm mande kòd ou yo.
            </p>
        </div>";
    return sendMail($email, $name, "🔐 Kòd Verifikasyon HorizonStore: $otp",
        mailTemplate("Verifikasyon Kont Ou", $body));
}

// ── 2. Byenveni ───────────────────────────────────────────────
function sendWelcomeEmail(string $email, string $name): bool {
    $siteUrl = defined('SITE_URL') ? SITE_URL : '#';
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 16px'>
            Bonjou <strong style='color:#fff'>$name</strong>! 🎉
        </p>
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Byenveni nan <strong style='color:#c9a84c'>HorizonStore</strong> — platfòm achte ak vann #1 Ayiti!<br>
            Kont ou an aktif. Ou ka kòmanse achte oswa ouvri boutik ou imedyatman.
        </p>
        <div style='display:flex;gap:12px;flex-wrap:wrap;margin:24px 0'>
            <a href='$siteUrl/products.php' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;font-size:.88rem'>🛍️ Kòmanse Achte</a>
            <a href='$siteUrl/seller/register.php' style='display:inline-block;background:transparent;color:#c9a84c;border:1px solid #c9a84c;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;font-size:.88rem'>🏪 Ouvri Boutik</a>
        </div>";
    return sendMail($email, $name, "🎉 Byenveni sou HorizonStore, $name!",
        mailTemplate("Byenveni sou HorizonStore!", $body));
}

// ── 3. Konfirmasyon Kòmand ────────────────────────────────────
function sendOrderConfirmEmail(string $email, string $name, array $order): bool {
    $siteUrl = defined('SITE_URL') ? SITE_URL : '#';
    $ref     = htmlspecialchars($order['order_number'] ?? substr($order['id'] ?? '', 0, 8));
    $total   = 'HTG ' . number_format($order['total'] ?? 0, 0, '.', ',');
    $status  = $order['status'] ?? 'PROCESSING';
    $ordUrl  = "$siteUrl/customer/orders.php?id=" . ($order['id'] ?? '');
    $body = "
        <p style='color:#c0c0d0;margin:0 0 20px'>
            Bonjou <strong style='color:#fff'>$name</strong>,<br>
            Kòmand ou <strong style='color:#c9a84c'>#$ref</strong> resevwa ak siksè! ✅
        </p>
        <table width='100%' style='background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;border-collapse:collapse;margin-bottom:20px'>
            <tr><td style='padding:12px 16px;color:#888;font-size:.82rem'>Nimewo Kòmand</td><td style='padding:12px 16px;color:#c9a84c;font-weight:700;font-family:monospace'>#$ref</td></tr>
            <tr style='border-top:1px solid rgba(201,168,76,.1)'><td style='padding:12px 16px;color:#888;font-size:.82rem'>Montan Total</td><td style='padding:12px 16px;color:#06d6a0;font-weight:700'>$total</td></tr>
            <tr style='border-top:1px solid rgba(201,168,76,.1)'><td style='padding:12px 16px;color:#888;font-size:.82rem'>Statut</td><td style='padding:12px 16px;color:#fff;font-weight:600'>$status</td></tr>
        </table>
        <a href='$ordUrl' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;font-size:.88rem'>📦 Swivi Kòmand Ou</a>";
    return sendMail($email, $name, "📦 Kòmand #$ref Konfime — HorizonStore",
        mailTemplate("Kòmand #$ref Konfime ✅", $body));
}

// ── 4. Reset Modpas ───────────────────────────────────────────
function sendPasswordResetEmail(string $email, string $name, string $token): bool {
    $siteUrl   = defined('SITE_URL') ? SITE_URL : '#';
    $resetUrl  = "$siteUrl/reset_password.php?token=" . urlencode($token);
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Bonjou <strong style='color:#fff'>$name</strong>,<br>
            Ou (oswa yon lòt moun) mande pou reyinisyalize modpas kont HorizonStore ou a.
        </p>
        <div style='text-align:center;margin:24px 0'>
            <a href='$resetUrl' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:800;font-size:.95rem'>🔑 Reyinisyalize Modpas</a>
        </div>
        <p style='color:#888;font-size:.8rem;text-align:center'>
            ⏱ Lyen sa <strong style='color:#ffd166'>ekspire nan 1 èdtan</strong>.<br>
            Si se pa ou ki mande sa, inyore imel sa — kont ou an an sekirite.
        </p>
        <p style='color:#666;font-size:.75rem;margin:16px 0 0;word-break:break-all'>
            Lyen: <a href='$resetUrl' style='color:#4cc9f0'>$resetUrl</a>
        </p>";
    return sendMail($email, $name, "🔑 Reyinisyalize Modpas HorizonStore",
        mailTemplate("Reyinisyalize Modpas", $body));
}

// ── 5. Vandè Apwouve ──────────────────────────────────────────
function sendSellerApprovedEmail(string $email, string $name, string $storeName): bool {
    $siteUrl = defined('SITE_URL') ? SITE_URL : '#';
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 16px'>
            Bonjou <strong style='color:#fff'>$name</strong>! 🎊
        </p>
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Felisitasyon! Demann ou pou ouvri boutik <strong style='color:#c9a84c'>$storeName</strong> sou HorizonStore apwouve!<br>
            Ou ka kòmanse ajoute pwodui epi vann imedyatman.
        </p>
        <a href='$siteUrl/seller/dashboard.php' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:700;font-size:.88rem'>🏪 Ale nan Dashboard Vandè</a>";
    return sendMail($email, $name, "🎊 Boutik $storeName Apwouve — HorizonStore",
        mailTemplate("Boutik Ou Apwouve! 🎊", $body));
}

// ── 6. Retrait Apwouve ────────────────────────────────────────
function sendWithdrawalEmail(string $email, string $name, float $amount, float $net): bool {
    $fmtAmount = 'HTG ' . number_format($amount, 0, '.', ',');
    $fmtNet    = 'HTG ' . number_format($net,    0, '.', ',');
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Bonjou <strong style='color:#fff'>$name</strong>,<br>
            Demann retrait ou <strong style='color:#c9a84c'>$fmtAmount</strong> apwouve!
        </p>
        <table width='100%' style='background:rgba(6,214,160,.06);border:1px solid rgba(6,214,160,.2);border-radius:10px;border-collapse:collapse;margin-bottom:20px'>
            <tr><td style='padding:12px 16px;color:#888;font-size:.82rem'>Montan Mande</td><td style='padding:12px 16px;color:#c9a84c;font-weight:700'>$fmtAmount</td></tr>
            <tr style='border-top:1px solid rgba(6,214,160,.1)'><td style='padding:12px 16px;color:#888;font-size:.82rem'>Frè (3%)</td><td style='padding:12px 16px;color:#ef476f;font-weight:700'>- HTG " . number_format($amount - $net, 0) . "</td></tr>
            <tr style='border-top:1px solid rgba(6,214,160,.1)'><td style='padding:12px 16px;color:#888;font-size:.82rem'>Ou Resevwa</td><td style='padding:12px 16px;color:#06d6a0;font-weight:800;font-size:1rem'>$fmtNet</td></tr>
        </table>
        <p style='color:#888;font-size:.82rem'>Pèman an ap fèt nan 24-48 èdtan nan metòd ou chwazi a.</p>";
    return sendMail($email, $name, "💰 Retrait $fmtNet Apwouve — HorizonStore",
        mailTemplate("Retrait Apwouve 💰", $body));
}

// ── 7. Notifikasyon Admin — Nouvo Ticket Sipò ─────────────
function sendSupportNotifAdmin(string $userName, string $userEmail, string $subject,
                               string $message, string $phone = '', string $ticketId = ''): bool {
    $adminEmail = defined('ADMIN_EMAIL') && ADMIN_EMAIL ? ADMIN_EMAIL : SMTP_USER;
    $siteUrl    = defined('SITE_URL') ? SITE_URL : '#';
    $dashUrl    = $siteUrl . '/admin/frontend/pages/dashboard.php?panel=support';
    $safeMsg    = nl2br(htmlspecialchars($message));
    $safeName   = htmlspecialchars($userName);
    $safeEmail  = htmlspecialchars($userEmail);
    $safePhone  = htmlspecialchars($phone);
    $safeSubj   = htmlspecialchars($subject);
    $phoneRow   = $phone
        ? "<tr style='border-top:1px solid rgba(201,168,76,.1)'>
             <td style='padding:10px 16px;color:#888;font-size:.82rem'>📱 Telefòn</td>
             <td style='padding:10px 16px;color:#fff;font-weight:600;font-family:monospace'>$safePhone</td>
           </tr>"
        : '';
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 16px'>
            ⚠️ Yon nouvo mesaj sipò resevwa sou <strong style='color:#c9a84c'>HorizonStore</strong>.
        </p>
        <table width='100%' style='background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;border-collapse:collapse;margin-bottom:20px'>
            <tr>
              <td style='padding:10px 16px;color:#888;font-size:.82rem'>👤 Non</td>
              <td style='padding:10px 16px;color:#fff;font-weight:600'>$safeName</td>
            </tr>
            <tr style='border-top:1px solid rgba(201,168,76,.1)'>
              <td style='padding:10px 16px;color:#888;font-size:.82rem'>✉️ Imel</td>
              <td style='padding:10px 16px;color:#4cc9f0;font-family:monospace'>$safeEmail</td>
            </tr>
            $phoneRow
            <tr style='border-top:1px solid rgba(201,168,76,.1)'>
              <td style='padding:10px 16px;color:#888;font-size:.82rem'>📋 Sijè</td>
              <td style='padding:10px 16px;color:#c9a84c;font-weight:700'>$safeSubj</td>
            </tr>
        </table>
        <div style='background:#111827;border:1px solid #2a2a3a;border-radius:10px;padding:18px 20px;margin-bottom:24px'>
            <p style='color:#888;font-size:.75rem;margin:0 0 8px;text-transform:uppercase;letter-spacing:1px'>Mesaj itilizatè a</p>
            <p style='color:#e0e0f0;line-height:1.8;margin:0;font-size:.9rem'>$safeMsg</p>
        </div>
        <div style='text-align:center'>
            <a href='$dashUrl' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:13px 28px;border-radius:9px;text-decoration:none;font-weight:800;font-size:.9rem'>📬 Reponn nan Admin Dashboard</a>
        </div>";
    return sendMail($adminEmail, 'Admin HorizonStore',
        "📬 Nouvo Mesaj Sipò: $subject — $userName",
        mailTemplate("Nouvo Mesaj Sipò Resevwa", $body));
}

// ── 8. Reyèl — Reyèl Repons Admin → Itilizatè ─────────────
function sendSupportReplyEmail(string $userEmail, string $userName,
                               string $adminReply, string $originalMsg, string $subject): bool {
    $siteUrl  = defined('SITE_URL') ? SITE_URL : '#';
    $safeName = htmlspecialchars($userName);
    $safeReply = nl2br(htmlspecialchars($adminReply));
    $safeOrig  = nl2br(htmlspecialchars($originalMsg));
    $safeSubj  = htmlspecialchars($subject);
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 16px'>
            Bonjou <strong style='color:#fff'>$safeName</strong>,<br>
            Ekip sipò <strong style='color:#c9a84c'>HorizonStore</strong> reponn mesaj ou a konsènan <em>$safeSubj</em>.
        </p>
        <!-- Repons admin -->
        <div style='background:rgba(201,168,76,.08);border-left:4px solid #c9a84c;border-radius:0 10px 10px 0;padding:18px 20px;margin-bottom:20px'>
            <p style='color:#888;font-size:.75rem;margin:0 0 10px;text-transform:uppercase;letter-spacing:1px'>✉️ Repons Ekip Sipò</p>
            <p style='color:#f0f0f8;line-height:1.8;margin:0;font-size:.9rem'>$safeReply</p>
        </div>
        <!-- Mesaj orijinal -->
        <details style='margin-bottom:24px'>
            <summary style='color:#888;font-size:.8rem;cursor:pointer;margin-bottom:8px'>📄 Wè mesaj orijinal ou an</summary>
            <div style='background:#111827;border:1px solid #2a2a3a;border-radius:8px;padding:14px 16px;margin-top:8px'>
                <p style='color:#aaa;line-height:1.7;margin:0;font-size:.85rem'>$safeOrig</p>
            </div>
        </details>
        <p style='color:#888;font-size:.82rem;line-height:1.6;margin-bottom:20px'>
            Si ou gen lòt kesyon, ou ka voye yon nouvo mesaj sou paj sipò nou an.
        </p>
        <div style='text-align:center'>
            <a href='$siteUrl/frontend/pages/contact.php' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:12px 26px;border-radius:9px;text-decoration:none;font-weight:800;font-size:.88rem'>📬 Kontakte Sipò Ankò</a>
        </div>";
    return sendMail($userEmail, $userName,
        "✅ Repons HorizonStore: $subject",
        mailTemplate("Repons sou Mesaj Sipò Ou", $body,
            "<p style='color:#666;font-size:.75rem;margin:0'>
                Si ou pa mande sipò sa, inyore imel sa. |
                <a href='$siteUrl' style='color:#c9a84c'>HorizonStore</a> &copy; " . date('Y') . "
             </p>"));
}

// ── 9. Kòd + Modpas Ajan Livrezon → Vandè ────────────────────
function sendAgentCredentialsEmail(string $email, string $sellerName, string $agentName, string $code, string $password, bool $isReset = false): bool {
    $siteUrl  = defined('SITE_URL') ? SITE_URL : '#';
    $safeSeller = htmlspecialchars($sellerName);
    $safeAgent  = htmlspecialchars($agentName);
    $safeCode   = htmlspecialchars($code);
    $safePass   = htmlspecialchars($password);
    $intro = $isReset
        ? "Modpas ajan livrezon <strong style='color:#c9a84c'>$safeAgent</strong> ou a reyinisyalize."
        : "Ajan livrezon <strong style='color:#c9a84c'>$safeAgent</strong> ou soumèt la apwouve! 🎉";
    $body = "
        <p style='color:#c0c0d0;line-height:1.7;margin:0 0 20px'>
            Bonjou <strong style='color:#fff'>$safeSeller</strong>,<br>
            $intro
        </p>
        <table width='100%' style='background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;border-collapse:collapse;margin-bottom:20px'>
            <tr><td style='padding:12px 16px;color:#888;font-size:.82rem'>Kòd Ajan</td><td style='padding:12px 16px;color:#c9a84c;font-weight:800;font-family:monospace;font-size:1.05rem'>$safeCode</td></tr>
            <tr style='border-top:1px solid rgba(201,168,76,.1)'><td style='padding:12px 16px;color:#888;font-size:.82rem'>Modpas</td><td style='padding:12px 16px;color:#fff;font-weight:800;font-family:monospace;font-size:1.05rem'>$safePass</td></tr>
        </table>
        <p style='color:#888;font-size:.82rem;line-height:1.6;margin-bottom:8px'>
            Bay ajan an enfòmasyon sa yo pou li konekte sou pòtay ajan livrezon an:
        </p>
        <div style='text-align:center;margin:16px 0'>
            <a href='$siteUrl/agent/index.php' style='display:inline-block;background:#c9a84c;color:#1a1a24;padding:12px 26px;border-radius:9px;text-decoration:none;font-weight:800;font-size:.88rem'>🚚 Pòtay Ajan Livrezon</a>
        </div>
        <p style='color:#888;font-size:.78rem;text-align:center'>
            ⚠️ Ajan an ap oblije chanje modpas la lè li konekte premye fwa.
        </p>";
    return sendMail($email, $sellerName,
        $isReset ? "🔑 Nouvo Modpas Ajan Livrezon — HorizonStore" : "✅ Ajan Livrezon Apwouve — Kòd & Modpas",
        mailTemplate($isReset ? "Nouvo Modpas Ajan" : "Ajan Livrezon Apwouve ✅", $body));
}

// ── Fonksyon santral voye imel ──────────────────────────────
function sendMail(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
    try {
        $mail = createMailer();
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<p>'], "\n", $htmlBody));
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('[HorizonStore Mailer] Erè: ' . $e->getMessage() . ' | To: ' . $toEmail);
        return false;
    }
}