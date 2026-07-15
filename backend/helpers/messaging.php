<?php
/**
 * backend/helpers/messaging.php — Sèvis Mesaj HorizonStore
 * ==========================================================
 * WhatsApp  → Meta Cloud API (gratis, ofisyèl)
 * SMS       → Twilio (trial gratis)
 *
 * SETUP WHATSAPP (yon fwa):
 * 1. Ale sou https://developers.facebook.com → Kreye App → "Business"
 * 2. Ajoute produi "WhatsApp"
 * 3. Nan "WhatsApp > API Setup" → copye Phone Number ID ak Access Token
 * 4. Mete yo nan .env: WA_TOKEN=... ak WA_PHONE_ID=...
 * 5. Verifye nimewo telefòn HorizonStore a (oswa itilize Test Number gratis la)
 *
 * SETUP SMS / TWILIO (yon fwa):
 * 1. Kreye kont sou https://www.twilio.com
 * 2. Copye Account SID, Auth Token, ak nimewo Twilio ou a
 * 3. Mete yo nan .env: TWILIO_SID=... TWILIO_TOKEN=... TWILIO_FROM=+1xxx
 * ==========================================================
 */

if (!defined('SITE_URL')) {
    require_once __DIR__ . '/../../config/database.php';
}

// ── Nòmaliz nimewo telefòn → E.164 (+50912345678) ─────────
function normalizePhone(string $phone): string {
    $clean = preg_replace('/[^0-9+]/', '', $phone);
    // Si pa kòmanse ak +, asime Ayiti (+509)
    if ($clean !== '' && $clean[0] !== '+') {
        // Si li kòmanse ak 509 (8+ chif), ajoute +
        if (str_starts_with($clean, '509') && strlen($clean) >= 11) {
            $clean = '+' . $clean;
        } else {
            // Nimewo Ayiti 8 chif (3xxx xxxx oswa 4xxx xxxx...)
            $clean = '+509' . ltrim($clean, '0');
        }
    }
    return $clean;
}

// ── 1. WHATSAPP — Meta Cloud API ────────────────────────────
/**
 * Voye yon mesaj WhatsApp via Meta Cloud API
 * @param string $phone  Nimewo destinatè (nenpòt fòmat, nòmalize otomatikman)
 * @param string $message  Tèks mesaj la (max 4096 karaktè)
 * @return array ['sent'=>bool, 'error'=>string|null, 'raw'=>array]
 */
function sendWhatsApp(string $phone, string $message): array {
    $token   = defined('WA_TOKEN')    ? WA_TOKEN    : '';
    $phoneId = defined('WA_PHONE_ID') ? WA_PHONE_ID : '';

    if (!$token || !$phoneId) {
        return ['sent' => false, 'error' => 'WhatsApp API pa konfigire (WA_TOKEN / WA_PHONE_ID manke nan .env)', 'raw' => []];
    }

    $to = normalizePhone($phone);
    if (strlen($to) < 8) {
        return ['sent' => false, 'error' => 'Nimewo telefòn pa valid: ' . $phone, 'raw' => []];
    }

    // Retire siy + pou Meta API (li vle format entènasyonal san +)
    $toClean = ltrim($to, '+');

    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $toClean,
        'type'              => 'text',
        'text'              => ['preview_url' => false, 'body' => $message],
    ]);

    $url = "https://graph.facebook.com/v19.0/{$phoneId}/messages";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $result = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        error_log("[WA] cURL error: $curlErr");
        return ['sent' => false, 'error' => 'Koneksyon API echwe: ' . $curlErr, 'raw' => []];
    }

    $data = json_decode($result, true) ?? [];

    if ($httpCode === 200 && !empty($data['messages'][0]['id'])) {
        return ['sent' => true, 'error' => null, 'raw' => $data];
    }

    $errMsg = $data['error']['message'] ?? "HTTP $httpCode — Repons: $result";
    error_log("[WA] Echec voye nan $toClean: $errMsg");
    return ['sent' => false, 'error' => $errMsg, 'raw' => $data];
}

// ── 2. SMS — Twilio ─────────────────────────────────────────
/**
 * Voye yon SMS via Twilio
 * @param string $phone   Nimewo destinatè
 * @param string $message Tèks SMS (max 160 karaktè pou evite plizyè pati)
 * @return array ['sent'=>bool, 'error'=>string|null, 'raw'=>array]
 */
function sendSMS(string $phone, string $message): array {
    $sid   = defined('TWILIO_SID')   ? TWILIO_SID   : '';
    $token = defined('TWILIO_TOKEN') ? TWILIO_TOKEN : '';
    $from  = defined('TWILIO_FROM')  ? TWILIO_FROM  : '';

    if (!$sid || !$token || !$from) {
        return ['sent' => false, 'error' => 'SMS API pa konfigire (TWILIO_* manke nan .env)', 'raw' => []];
    }

    $to = normalizePhone($phone);
    if (strlen($to) < 8) {
        return ['sent' => false, 'error' => 'Nimewo telefòn pa valid: ' . $phone, 'raw' => []];
    }

    $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_USERPWD        => "{$sid}:{$token}",
        CURLOPT_POSTFIELDS     => http_build_query([
            'From' => $from,
            'To'   => $to,
            'Body' => $message,
        ]),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $result  = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        error_log("[SMS] cURL error: $curlErr");
        return ['sent' => false, 'error' => 'Koneksyon Twilio echwe: ' . $curlErr, 'raw' => []];
    }

    $data = json_decode($result, true) ?? [];

    if (in_array($httpCode, [200, 201]) && !empty($data['sid'])) {
        return ['sent' => true, 'error' => null, 'raw' => $data];
    }

    $errMsg = $data['message'] ?? "HTTP $httpCode";
    error_log("[SMS] Echec voye nan $to: $errMsg");
    return ['sent' => false, 'error' => $errMsg, 'raw' => $data];
}

// ── 3. BATCH — voye pa tout kanal disponib ────────────────
/**
 * Eseye voye via tout kanal disponib (WA, SMS)
 * Retounen yon rezime: ki kanal ki reyisi / ki kanal ki rate
 *
 * @param string $phone
 * @param string $message
 * @return array ['channels' => ['whatsapp'=>bool, 'sms'=>bool], 'errors' => string[]]
 */
function sendAllChannels(string $phone, string $message): array {
    $results = ['channels' => [], 'errors' => []];

    if (!$phone) return $results;

    // WhatsApp
    $wa = sendWhatsApp($phone, $message);
    $results['channels']['whatsapp'] = $wa['sent'];
    if (!$wa['sent'] && $wa['error']) {
        $results['errors']['whatsapp'] = $wa['error'];
    }

    // SMS
    $sms = sendSMS($phone, $message);
    $results['channels']['sms'] = $sms['sent'];
    if (!$sms['sent'] && $sms['error']) {
        $results['errors']['sms'] = $sms['error'];
    }

    return $results;
}

// ── 4. Fòmate mesaj sipò pou WA/SMS ────────────────────────
/**
 * Bati tèks mesaj sipò ki natirèl pou WhatsApp/SMS
 */
function formatSupportReply(string $adminReply, string $subject, string $userName): string {
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'HorizonStore';
    // SMS limite ak 160 karaktè — WhatsApp ka plis long
    return "Bonjou {$userName},\n\n"
         . "Repons {$siteName} sou « {$subject} »:\n\n"
         . $adminReply . "\n\n"
         . "— Ekip Sipò {$siteName}";
}