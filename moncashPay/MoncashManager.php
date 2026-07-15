<?php
/**
 * MoncashManager.php — Korije
 * Kòreksyon: CURLOPT_TIMEOUT, JSON valid, gestion erè, retounen tableau konplè
 */

class MoncashPayment {
    public string $clientId     = '';
    public string $clientSecret = '';
    public bool   $isLive       = false;
    public int    $amount       = 0;
    public string $orderId      = '';
    public string $phone        = '';
    private string $token       = '';

    // ── Limite timeout ────────────────────────────────────────────
    private const TIMEOUT_SEC = 15;   // Abandonnen apre 15s (pa 120s)
    private const CONNECT_SEC = 8;    // Koneksyon timeout

    // ─────────────────────────────────────────────────────────────
    public function generateToken(): ?string {
        $base = $this->isLive
            ? 'https://moncashbutton.digicelgroup.com'
            : 'https://sandbox.moncashbutton.digicelgroup.com';

        $url = "$base/Api/oauth/token?scope=read,write&grant_type=client_credentials";

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_USERPWD        => $this->clientId . ':' . $this->clientSecret,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SEC,   // FIX: pa boucle san fen
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SEC,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $raw      = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($curl);
        curl_close($curl);

        // FIX: verifye erè eksplisiteman
        if ($curlErr) {
            error_log('[MonCash] generateToken cURL error: ' . $curlErr);
            return null;
        }
        if ($httpCode !== 200) {
            error_log('[MonCash] generateToken HTTP ' . $httpCode . ' — ' . $raw);
            return null;
        }

        $resp = json_decode($raw, true);
        if (empty($resp['access_token'])) {
            error_log('[MonCash] generateToken: access_token manke. Response: ' . $raw);
            return null;
        }

        $this->token = $resp['access_token'];
        return $this->token;
    }

    // ─────────────────────────────────────────────────────────────
    public function postPayment(): ?string {
        $base = $this->isLive
            ? 'https://moncashbutton.digicelgroup.com'
            : 'https://sandbox.moncashbutton.digicelgroup.com';

        // FIX: json_encode evite JSON invalide (orderId se yon string)
        $payload = [
            'amount'  => $this->amount,
            'orderId' => $this->orderId,
        ];
        if (!empty($this->phone)) {
            $payload['phone'] = $this->phone;
        }

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $base . '/Api/v1/CreatePayment',
            CURLOPT_POST           => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->token,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SEC,   // FIX
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SEC,
        ]);

        $raw      = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($curl);
        curl_close($curl);

        if ($curlErr) {
            error_log('[MonCash] postPayment cURL error: ' . $curlErr);
            return null;
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            error_log('[MonCash] postPayment HTTP ' . $httpCode . ' — ' . $raw);
            return null;
        }

        $resp  = json_decode($raw, true);
        $token = $resp['payment_token']['token'] ?? null;
        if (!$token) {
            error_log('[MonCash] postPayment: token manke. Response: ' . $raw);
            return null;
        }

        return $base . '/Moncash-middleware/Payment/Redirect?token=' . $token;
    }

    // ─────────────────────────────────────────────────────────────
    // FIX: retounen tableau KONPLÈ (pa jis reference string)
    public function getDetailsOfTransaction(string $transactionId): ?array {
        $base = $this->isLive
            ? 'https://moncashbutton.digicelgroup.com'
            : 'https://sandbox.moncashbutton.digicelgroup.com';

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $base . '/Api/v1/RetrieveTransactionPayment',
            CURLOPT_POST           => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->token,
            ],
            CURLOPT_POSTFIELDS     => json_encode(['transactionId' => $transactionId]),
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SEC,   // FIX
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SEC,
        ]);

        $raw     = curl_exec($curl);
        $curlErr = curl_error($curl);
        curl_close($curl);

        if ($curlErr) {
            error_log('[MonCash] getDetailsOfTransaction cURL error: ' . $curlErr);
            return null;
        }

        $resp = json_decode($raw, true);
        if (!is_array($resp)) {
            error_log('[MonCash] getDetailsOfTransaction: JSON pa valid. Raw: ' . $raw);
            return null;
        }

        // FIX: retounen tableau KONPLÈ — retire var_dump()
        return $resp;
    }
}
