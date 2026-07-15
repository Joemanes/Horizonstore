<?php
/**
 * ══════════════════════════════════════════════════════════════
 *  HorizonStore — Konfigirasyon Metòd Pèman
 *  Done yo chaje nan BD (tablo: payment_settings)
 *  Admin ka chanje yo nan: admin/index.php?panel=payment_settings
 * ══════════════════════════════════════════════════════════════
 */

// ── Chaje tout metòd aktif nan BD ────────────────────────────
function getActiveCheckoutMethods(): array {
    try {
        $db   = getDB();
        $rows = $db->query("SELECT * FROM payment_settings WHERE is_active=1 ORDER BY COALESCE(sort_order,99)")
                   ->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[$r['id']] = [
                'label'               => $r['label'],
                'description'         => $r['description'] ?? '',
                'phone'               => $r['phone'] ?? '',
                'icon'                => $r['icon'] ?? '💳',
                'type'                => $r['type'] ?? 'manual',
                'currency'            => $r['currency'] ?? 'HTG',
                'requires_screenshot' => (bool)($r['requires_screenshot'] ?? false),
                'api_mode'            => $r['api_mode'] ?? 'sandbox',
                'active'              => true,
            ];
        }

        // Si tablo a vid, itilize fallback
        return !empty($out) ? $out : _fallbackMethods();

    } catch (Exception $e) {
        // Fallback si BD pa disponib
        error_log('[PaymentMethods] Erreur BD: ' . $e->getMessage());
        return _fallbackMethods();
    }
}

// ── Jwenn yon sèl metòd ──────────────────────────────────────
function getPaymentMethod(string $id): ?array {
    try {
        $db  = getDB();
        $row = $db->prepare("SELECT * FROM payment_settings WHERE id=?");
        $row->execute([$id]);
        $r = $row->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        return $r;
    } catch (Exception $e) {
        return null;
    }
}

// ── Verifye si metòd la egziste epi aktif ───────────────────
function isValidCheckoutMethod(string $method): bool {
    $m = getPaymentMethod($method);
    return $m && (bool)$m['is_active'];
}

// ── Verifye si metòd bezwen screenshot ──────────────────────
function methodRequiresScreenshot(string $method): bool {
    $m = getPaymentMethod($method);
    return $m && (bool)$m['requires_screenshot'];
}

// ── Verifye si metòd se API (otomatik) ──────────────────────
function isApiPaymentMethod(string $method): bool {
    $m = getPaymentMethod($method);
    return $m && $m['type'] === 'api';
}

// ── Jwenn credential API pou yon metòd ──────────────────────
function getPaymentApiCredentials(string $method): array {
    $m = getPaymentMethod($method);

    $apiKey    = $m['api_key']    ?? '';
    $apiSecret = $m['api_secret'] ?? '';
    $apiMode   = $m['api_mode']   ?? 'sandbox';

    // ✅ FIX: Si kle nan BD yo vid, fè fallback sou konstant .env yo
    if ($method === 'STRIPE') {
        if (empty($apiKey))    $apiKey    = defined('STRIPE_PUBLIC_KEY') ? STRIPE_PUBLIC_KEY : '';
        if (empty($apiSecret)) $apiSecret = defined('STRIPE_SECRET_KEY') ? STRIPE_SECRET_KEY : '';
    }
    if ($method === 'MONCASH_API') {
        if (empty($apiKey))    $apiKey    = defined('MONCASH_CLIENT_ID')     ? MONCASH_CLIENT_ID     : '';
        if (empty($apiSecret)) $apiSecret = defined('MONCASH_CLIENT_SECRET') ? MONCASH_CLIENT_SECRET : '';
    }

    return [
        'api_key'    => $apiKey,
        'api_secret' => $apiSecret,
        'api_mode'   => $apiMode,
        'is_live'    => $apiMode === 'live',
    ];
}

// ── Seller payment types ─────────────────────────────────────
define('SELLER_PAYMENT_TYPES', [
    'MONCASH'    => ['label' => '📱 MonCash',     'icon' => '📱', 'currency' => 'HTG', 'active' => true],
    'NATCASH'    => ['label' => '🟠 NatCash',     'icon' => '🟠', 'currency' => 'HTG', 'active' => true],
    'BANK_HAITI' => ['label' => '🏦 Bank Ayiti',  'icon' => '🏦', 'currency' => 'HTG', 'active' => true],
    'MASTERCARD' => ['label' => '💳 MasterCard',  'icon' => '💳', 'currency' => 'USD', 'active' => true],
    'WISE'       => ['label' => '🌍 Wise',         'icon' => '🌍', 'currency' => 'USD', 'active' => true],
    'UNICARTE'   => ['label' => '💳 UniCarte',    'icon' => '💳', 'currency' => 'USD', 'active' => true],
    'BUH'        => ['label' => '🏦 BUH',          'icon' => '🏦', 'currency' => 'USD', 'active' => true],
    'OTHER'      => ['label' => '💰 Lòt',          'icon' => '💰', 'currency' => 'USD', 'active' => true],
    // 'active'=>false: pa parèt nan dropdown "Ajoute Metòd Peman" (li kreye otomatikman
    // pa stripe_connect_return.php apre onboarding — pa yon antre manyèl).
    'STRIPE_CONNECT' => ['label' => '💳 Kat Bancaire (Stripe)', 'icon' => '💳', 'currency' => 'USD', 'active' => false],
]);

function getActiveSellerPaymentTypes(): array {
    return array_keys(array_filter(SELLER_PAYMENT_TYPES, fn($t) => $t['active']));
}
function getSellerPaymentIcon(string $type): string {
    return SELLER_PAYMENT_TYPES[$type]['icon'] ?? '💰';
}
function getSellerPaymentLabel(string $type): string {
    return SELLER_PAYMENT_TYPES[$type]['label'] ?? $type;
}

// ── Fallback si BD pa disponib oswa vid ──────────────────────
function _fallbackMethods(): array {
    return [
        'MONCASH' => [
            'label'               => '📱 MonCash',
            'description'         => 'Voye screenshot konfirmasyon',
            'phone'               => '',
            'icon'                => '📱',
            'type'                => 'manual',
            'currency'            => 'HTG',
            'requires_screenshot' => true,
            'active'              => true,
        ],
        'NATCASH' => [
            'label'               => '🟠 NatCash',
            'description'         => 'Voye screenshot konfirmasyon',
            'phone'               => '',
            'icon'                => '🟠',
            'type'                => 'manual',
            'currency'            => 'HTG',
            'requires_screenshot' => true,
            'active'              => true,
        ],
        'LAJAN_KAY' => [
            'label'               => '💵 Lajan Kach',
            'description'         => 'Pèman alò livrezon',
            'phone'               => '',
            'icon'                => '💵',
            'type'                => 'manual',
            'currency'            => 'HTG',
            'requires_screenshot' => false,
            'active'              => true,
        ],
    ];
}