<?php
/**
 * MoncashManager.php — Klas pou entègre MonCash Digicel API
 * Kliyan antre NIMEWO + PIN pa yo — lajan retire nan kont pa yo
 * ──────────────────────────────────────────────────────────────
 */
class MoncashPayment
{
    public string $clientId;
    public string $clientSecret;
    public bool   $isLive   = false;
    public int    $amount   = 0;
    public string $orderId  = '';
    public string $phone    = '';   // Nimewo MonCash kliyan an (ex: 50947619503)
    private string $token   = '';

    /* ── URL selon anviwonman ── */
    private function baseUrl(): string
    {
        return $this->isLive
            ? 'https://moncashbutton.digicelgroup.com'
            : 'https://sandbox.moncashbutton.digicelgroup.com';
    }

    /* ── Curl pou evite repete ── */
    private function curl(string $url, array $headers, ?string $body = null): mixed
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYHOST => false,   // mete true nan pwodiksyon
            CURLOPT_SSL_VERIFYPEER => false,   // mete true nan pwodiksyon
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            error_log('[MonCash] cURL error: ' . $err);
            return null;
        }
        return json_decode($resp, true);
    }

    /* ── 1. Jwenn OAuth token ── */
    public function generateToken(): ?string
    {
        $url = $this->baseUrl()
             . "/Api/oauth/token?scope=read,write&grant_type=client_credentials";

        // Basic Auth via URL
        $authUrl = str_replace(
            '://',
            '://' . urlencode($this->clientId) . ':' . urlencode($this->clientSecret) . '@',
            $url
        );

        $resp = $this->curl($authUrl, ['Content-Type: application/json']);
        $this->token = $resp['access_token'] ?? '';
        return $this->token ?: null;
    }

    /* ── 2. Kreye peman epi retounen URL redireksyon ── */
    public function postPayment(): ?string
    {
        $url  = $this->baseUrl() . '/Api/v1/CreatePayment';
        $payload = [
            'amount'  => $this->amount,
            'orderId' => $this->orderId,
        ];
        // Ajoute nimewo telefon si disponib (pou pre-ranpli paj MonCash la)
        if (!empty($this->phone)) {
            $payload['phone'] = $this->phone;
        }
        $body = json_encode($payload);

        $resp = $this->curl($url, [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->token,
        ], $body);

        $token = $resp['payment_token']['token'] ?? null;
        if (!$token) return null;

        return $this->baseUrl()
             . '/Moncash-middleware/Payment/Redirect?token=' . $token;
    }

    /* ── 3. Verifye epi retounen detay tranzaksyon KONPLET ── */
    public function getDetailsOfTransaction(string $transactionId): ?array
    {
        $url  = $this->baseUrl() . '/Api/v1/RetrieveTransactionPayment';
        $body = json_encode(['transactionId' => $transactionId]);

        $resp = $this->curl($url, [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->token,
        ], $body);

        // Retounen tableau KONPLET (pa jis reference)
        return $resp ?? null;
    }
}