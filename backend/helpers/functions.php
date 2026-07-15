<?php
// =============================================
// HorizonShop - Fonctions principales
// =============================================
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../config/database.php';

// Kache erè PHP pou vizitè — jounen pwodiksyon
if (!defined('APP_ENV') || APP_ENV !== 'development') {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// ---- Langue / Language ----
function getLang(): array {
    $lang = $_SESSION['lang'] ?? 'ht';
    $allowed = ['ht', 'en', 'fr', 'es'];
    if (!in_array($lang, $allowed)) $lang = 'ht';
    $file = __DIR__ . '/../../lang/' . $lang . '.php';
    if (!file_exists($file)) $file = __DIR__ . '/../../lang/ht.php';
    // Evite cache PHP require — chaje kontni dirèkteman
    $data = include $file;
    return is_array($data) ? $data : [];
}

function t(string $key): string {
    static $translations = [];
    static $lastLang = null;
    $curLang = $_SESSION['lang'] ?? 'ht';
    // Rechaje si lang chanje
    if ($lastLang !== $curLang || empty($translations)) {
        $translations = getLang();
        $lastLang = $curLang;
    }
    return $translations[$key] ?? $key;
}

function setLang(string $lang): void {
    $allowed = ['ht', 'en', 'fr', 'es'];
    if (in_array($lang, $allowed)) {
        $_SESSION['lang'] = $lang;
        // Fòse session sove avan redirekasyon
        session_write_close();
        session_start();
    }
}

if (!isset($_SESSION['lang'])) {
    $_SESSION['lang'] = 'ht';
}

if (isset($_GET['lang'])) {
    setLang($_GET['lang']);
    // Retire TOUT paramèt GET men konsève lòt yo
    $params = $_GET;
    unset($params['lang']);
    $redirect = strtok($_SERVER['REQUEST_URI'], '?');
    if (!empty($params)) {
        $redirect .= '?' . http_build_query($params);
    }
    header("Location: $redirect");
    exit;
}

// =============================================
// DEVISE — Currency
// =============================================

/**
 * Retounen devise aktyèl la ('HTG' oswa 'USD')
 */
function currentCurrency(): string {
    return $_SESSION['currency'] ?? 'HTG';
}

/**
 * Defini devise seleksyone a epi stoke nan sesyon
 */
function setCurrency(string $currency): void {
    $allowed = ['HTG', 'USD'];
    if (in_array($currency, $allowed)) {
        $_SESSION['currency'] = $currency;
    }
}

/**
 * Kalkile taux echanj HTG → USD
 * Ou ka chanje valè sa a selon taux reyèl la
 */
function getExchangeRate(string $from = 'HTG', string $to = 'USD'): float {
    // Taux: 1 HTG = 0.0077 USD (~ 130 HTG pou 1 USD)
    // CHANJE sa si ou vle yon lòt taux
    $rates = [
        'HTG_USD' => 0.0077,
        'USD_HTG' => 130.0,
        'HTG_HTG' => 1.0,
        'USD_USD' => 1.0,
    ];
    return $rates[$from . '_' . $to] ?? 1.0;
}

/**
 * Konvèti yon pri HTG → devise aktyèl la epi formате l
 * Sèvi ak fonksyon sa toupatou pou afiche pri
 *
 * Egzanp:
 *   formatPrice(1300.00)  → "HTG 1,300.00"  si devise = HTG
 *   formatPrice(1300.00)  → "$ 10.01"        si devise = USD
 */
function formatPrice(float $priceHtg, ?string $currency = null): string {
    if ($currency === null) {
        $currency = currentCurrency();
    }

    $symbols = [
        'HTG' => 'HTG',
        'USD' => '$',
    ];

    $rate     = getExchangeRate('HTG', $currency);
    $converted = $priceHtg * $rate;
    $symbol    = $symbols[$currency] ?? $currency;

    // USD: 2 desimal; HTG: 2 desimal
    return $symbol . ' ' . number_format($converted, 2, '.', ',');
}

/**
 * Afiche etikèt devise aktyèl la (pou bouton seleksyon)
 * Retounen "🇭🇹 HTG" oswa "🇺🇸 USD"
 */
function currencyLabel(): string {
    return currentCurrency() === 'USD' ? '🇺🇸 USD' : '🇭🇹 HTG';
}

// ---- Jere chanjman devise via GET (?currency=USD) ----
if (isset($_GET['currency'])) {
    setCurrency(strtoupper($_GET['currency']));
    // Retire paramèt currency a epi redireksyone
    $params = $_GET;
    unset($params['currency']);
    $redirect = strtok($_SERVER['REQUEST_URI'], '?');
    if (!empty($params)) $redirect .= '?' . http_build_query($params);
    header("Location: $redirect");
    exit;
}

// ---- Auth ----
function isLoggedIn(): bool {
    if (!isset($_SESSION['user_id'])) return false;
    // Verifye kache — pa fè DB query a chak fwa
    return !empty($_SESSION['user_id']);
}

function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    static $user = null;
    if ($user === null) {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        // Si itilizatè pa nan BD ankò (sesyon ransi), netwaye sesyon
        if ($user === null) {
            session_destroy();
            session_start();
        }
    }
    return $user;
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header("Location: " . SITE_URL . "/backend/auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    $user = currentUser();
    if (!$user || $user['role'] !== 'ADMIN') {
        header("Location: " . SITE_URL);
        exit;
    }
}

function requireSeller(): void {
    requireLogin();
    $user = currentUser();
    if ($user['role'] === 'ADMIN') return;
    if ($user['role'] === 'SELLER') return;
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM sellers WHERE user_id=? LIMIT 1");
        $stmt->execute([$user['id']]);
        if ($stmt->fetch()) return;
    } catch (\Exception $e) {}
    header("Location: " . SITE_URL . "/seller/frontend/pages/application.php");
    exit;
}

// Bloke vandè pou yo pa ka achte / fè kòmand
function requireNotSeller(): void {
    if (!isLoggedIn()) return;
    $user = currentUser();
    if (!$user) return;
    if ($user['role'] === 'SELLER') {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'seller_restricted', 'message' => 'Kont vandè pa ka fè kòmand.']);
            exit;
        }
        setFlash('error', '⛔ Kont vandè pa ka fè kòmand oswa achte. Itilize yon kont kliyan separe.');
        header("Location: " . SITE_URL . "/seller/frontend/pages/dashboard.php");
        exit;
    }
}

// =============================================
// CART — Variyan (size, color) kenbe nan sesyon
// =============================================

function cartItemKey(string $productId, string $size = '', string $color = ''): string {
    $s = strtolower(trim($size));
    $c = strtolower(trim($color));
    return $productId . '_' . $s . '_' . $c;
}

function getCartCount(): int {
    if (!isset($_SESSION['cart'])) return 0;
    return array_sum(array_column($_SESSION['cart'], 'qty'));
}

function addToCart(string $productId, int $qty = 1, string $size = '', string $color = ''): void {
    if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

    $key = cartItemKey($productId, $size, $color);

    if (isset($_SESSION['cart'][$key])) {
        $_SESSION['cart'][$key]['qty'] += $qty;
    } else {
        $db   = getDB();
        $stmt = $db->prepare("SELECT id, title, price, images FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if ($product) {
            $images = json_decode($product['images'] ?? '[]', true);
            $_SESSION['cart'][$key] = [
                'id'       => $productId,
                'cart_key' => $key,
                'title'    => $product['title'],
                'price'    => $product['price'],
                'image'    => $images[0] ?? '',
                'qty'      => $qty,
                'size'     => trim($size),
                'color'    => trim($color),
            ];
        }
    }
}

function getCart(): array {
    return $_SESSION['cart'] ?? [];
}

function getCartTotal(): float {
    $total = 0;
    foreach (getCart() as $item) {
        $total += $item['price'] * $item['qty'];
    }
    return $total;
}

// ---- Upload Image ----
function handleImageUpload(string $fieldName): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) return null;
    $file    = $_FILES[$fieldName];
    $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowed)) return null;
    if ($file['size'] > 5 * 1024 * 1024) return null;
    $filename = uniqid('img_') . '.' . $ext;
    $dest     = UPLOAD_PATH . $filename;
    if (!is_dir(UPLOAD_PATH)) mkdir(UPLOAD_PATH, 0777, true);
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return UPLOAD_URL . $filename;
    }
    return null;
}

function handleMultipleImageUpload(string $fieldName): array {
    $urls = [];
    if (!isset($_FILES[$fieldName])) return $urls;
    $files = $_FILES[$fieldName];
    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
        $ext     = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowed)) continue;
        if ($files['size'][$i] > 5 * 1024 * 1024) continue;
        $filename = uniqid('img_') . '.' . $ext;
        $dest     = UPLOAD_PATH . $filename;
        if (!is_dir(UPLOAD_PATH)) mkdir(UPLOAD_PATH, 0777, true);
        if (move_uploaded_file($files['tmp_name'][$i], $dest)) {
            $urls[] = UPLOAD_URL . $filename;
        }
    }
    return $urls;
}

// Sove yon imaj ki soti nan yon base64 data-URI (foto/kamera oswa siyati) nan uploads/delivery/
function saveBase64Delivery(?string $dataUri, string $prefix = 'deliv'): ?string {
    if (!$dataUri || !str_starts_with($dataUri, 'data:image/')) return null;
    if (!preg_match('/^data:image\/(png|jpe?g|webp);base64,(.+)$/', $dataUri, $m)) return null;
    $ext  = $m[1] === 'jpg' ? 'jpg' : $m[1];
    $data = base64_decode($m[2]);
    if ($data === false || strlen($data) > 8 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'delivery/';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (file_put_contents($dir . $filename, $data) !== false) {
        return UPLOAD_URL . 'delivery/' . $filename;
    }
    return null;
}

// Sove yon foto ki enpòte (upload klasik) nan uploads/delivery/
function handleDeliveryPhotoUpload(string $fieldName): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) return null;
    $file = $_FILES[$fieldName];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) return null;
    if ($file['size'] > 8 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'delivery/';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $filename = 'deliv_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return UPLOAD_URL . 'delivery/' . $filename;
    }
    return null;
}

// ---- UUID ----
function uuid(): string {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

// ---- Loyalty / Referans ----

/**
 * Bay yon itilizatè pwen fidèlite, e anpeche menm bonis lan ajoute 2 fwa
 * si yon reference_id (deja itilize) pase ankò.
 */
function awardLoyaltyPoints(string $userId, int $points, string $description, ?string $referenceId = null): bool {
    $db = getDB();

    if ($referenceId !== null) {
        $chk = $db->prepare("SELECT id FROM loyalty_points WHERE user_id = ? AND reference_id = ? LIMIT 1");
        $chk->execute([$userId, $referenceId]);
        if ($chk->fetch()) return false; // deja bay pwen sa a
    }

    $stmt = $db->prepare(
        "INSERT INTO loyalty_points (id, user_id, type, points, description, reference_id)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    return $stmt->execute([
        uuid(), $userId, $points >= 0 ? 'EARN' : 'REDEEM', $points, $description, $referenceId
    ]);
}

/**
 * Retounen kòd referans itilizatè a. Si li pa genyen (ansyen kont kreye
 * anvan sistèm referans lan), jenere youn epi sove l nan baz done a.
 */
function ensureReferralCode(string $uid): string {
    $db = getDB();

    $stmt = $db->prepare("SELECT referral_code FROM users WHERE id = ?");
    $stmt->execute([$uid]);
    $code = $stmt->fetchColumn();

    if (!empty($code)) {
        return $code;
    }

    do {
        $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $chk = $db->prepare("SELECT id FROM users WHERE referral_code = ? LIMIT 1");
        $chk->execute([$code]);
    } while ($chk->fetch());

    $db->prepare("UPDATE users SET referral_code = ? WHERE id = ?")
       ->execute([$code, $uid]);

    return $code;
}

/**
 * Konte konbyen moun ki rejwenn ak kòd referans itilizatè sa a.
 */
function countReferrals(string $uid): int {
    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ?");
    $stmt->execute([$uid]);
    return (int)$stmt->fetchColumn();
}

// ---- Flash messages ----
function setFlash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ---- Image helpers ----
function getProductImages(array $product): array {
    $images = json_decode($product['images'] ?? '[]', true);
    return is_array($images) ? $images : [];
}

function firstImage(array $product, string $fallback = ''): string {
    $imgs = getProductImages($product);
    return $imgs[0] ?? $fallback;
}

// ---- Current language ----
function currentLang(): string {
    return $_SESSION['lang'] ?? 'ht';
}

// ---- Notifications ----
function sendNotification(string $type, string $title, string $body, ?string $userId = null, ?string $sellerId = null, ?array $data = null): void {
    try {
        $db = getDB();
        $db->prepare("INSERT INTO notifications (id, user_id, seller_id, type, title, body, data) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $userId, $sellerId, $type, $title, $body, $data ? json_encode($data) : null]);
    } catch (\Exception $e) {}
}

function getUnreadNotifications(?string $userId): array {
    if (empty($userId)) return [];
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id=? AND is_read=0 ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (\Exception $e) { return []; }
}

function getAllNotifications(string $userId): array {
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (\Exception $e) { return []; }
}

function markNotificationsRead(string $userId): void {
    try {
        getDB()->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$userId]);
    } catch (\Exception $e) {}
}

function notifyOrderToSellers(string $orderId, array $cart): void {
    $db          = getDB();
    $sellerItems = [];
    foreach ($cart as $item) {
        $stmt = $db->prepare("SELECT p.seller_id, s.user_id, s.store_name FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $stmt->execute([$item['id']]);
        $row = $stmt->fetch();
        if (!$row) continue;
        $sid = $row['seller_id'];
        if (!isset($sellerItems[$sid])) {
            $sellerItems[$sid] = ['user_id' => $row['user_id'], 'store_name' => $row['store_name'], 'items' => []];
        }
        $sellerItems[$sid]['items'][] = $item;
    }
    foreach ($sellerItems as $sid => $info) {
        sendNotification(
            'ORDER_NEW',
            "📦 Nouvo Kòmann #" . substr($orderId, 0, 8),
            "Ou resevwa " . count($info['items']) . " pwodui. Tcheke dashboard ou!",
            $info['user_id'], $sid, ['order_id' => $orderId]
        );
    }
}

function checkAndIssueCoupon(string $userId, int $newItemsCount): void {
    try {
        $db = getDB();
        $db->prepare("UPDATE users SET total_items_purchased = total_items_purchased + ? WHERE id=?")->execute([$newItemsCount, $userId]);
        $stmt = $db->prepare("SELECT total_items_purchased, coupon_earned FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $u = $stmt->fetch();
        if ($u && $u['total_items_purchased'] >= 20 && !$u['coupon_earned']) {
            $code    = 'HSK' . strtoupper(substr(md5($userId . time()), 0, 8));
            $expires = date('Y-m-d H:i:s', strtotime('+90 days'));
            $db->prepare("INSERT INTO user_coupons (id,user_id,code,discount_percent,min_items,max_items,expires_at) VALUES (?,?,?,10,3,10,?)")
               ->execute([uuid(), $userId, $code, $expires]);
            $db->prepare("UPDATE users SET coupon_earned=1 WHERE id=?")->execute([$userId]);
            sendNotification('COUPON_EARNED', '🎉 Ou Merite Yon Koupon!', "Koupon: {$code} (-10%). Valid 90 jou.", $userId, null, ['coupon_code' => $code]);
        }
    } catch (\Exception $e) {}
}

function applyCoupon(string $code, string $userId, float $total, int $itemCount): array {
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM user_coupons WHERE code=? AND user_id=? AND is_used=0 AND expires_at > NOW()");
        $stmt->execute([$code, $userId]);
        $coupon = $stmt->fetch();
        if ($coupon) {
            if ($itemCount < $coupon['min_items']) return ['valid' => false, 'msg' => "Bezwen omwen {$coupon['min_items']} pwodui."];
            if ($itemCount > $coupon['max_items']) return ['valid' => false, 'msg' => "Maksimòm {$coupon['max_items']} pwodui."];
            return ['valid' => true, 'discount' => round($total * ($coupon['discount_percent'] / 100), 2), 'percent' => $coupon['discount_percent'], 'type' => 'personal', 'id' => $coupon['id']];
        }
        $stmt = $db->prepare("SELECT * FROM coupons WHERE code=? AND valid_from<=NOW() AND valid_until>=NOW()");
        $stmt->execute([$code]);
        $coupon = $stmt->fetch();
        if (!$coupon) return ['valid' => false, 'msg' => 'Koupon pa valid oswa ekspire.'];
        return ['valid' => true, 'discount' => round($total * ($coupon['discount_percent'] / 100), 2), 'percent' => $coupon['discount_percent'], 'type' => 'global', 'id' => $coupon['id']];
    } catch (\Exception $e) { return ['valid' => false, 'msg' => 'Erè sistèm.']; }
}

function useCoupon(string $code, string $userId): void {
    try {
        getDB()->prepare("UPDATE user_coupons SET is_used=1, used_at=NOW() WHERE code=? AND user_id=?")->execute([$code, $userId]);
        getDB()->prepare("UPDATE coupons SET used_count=used_count+1 WHERE code=?")->execute([$code]);
    } catch (\Exception $e) {}
}

// ---- Category name based on current lang ----
function getCategoryName(array $cat): string {
    $lang = $_SESSION['lang'] ?? 'ht';
    $col  = 'name_' . $lang;
    if (!empty($cat[$col])) return $cat[$col];
    if (!empty($cat['name'])) return $cat['name'];
    if (!empty($cat['name_ht'])) return $cat['name_ht'];
    return '';
}

// ---- Product title based on current lang ----
function getProductTitle(array $product): string {
    $lang = $_SESSION['lang'] ?? 'ht';
    $col  = 'title_' . $lang;
    if (!empty($product[$col])) return $product[$col];
    if (!empty($product['title'])) return $product['title'];
    foreach (['ht', 'fr', 'en', 'es'] as $fb) {
        if (!empty($product['title_' . $fb])) return $product['title_' . $fb];
    }
    return '';
}

// ---- Product description based on current lang ----
function getProductDescription(array $product): string {
    $lang = $_SESSION['lang'] ?? 'ht';
    $col  = 'desc_' . $lang;
    if (!empty($product[$col])) return $product[$col];
    if (!empty($product['description'])) return $product['description'];
    foreach (['ht', 'fr', 'en', 'es'] as $fb) {
        if (!empty($product['desc_' . $fb])) return $product['desc_' . $fb];
    }
    return '';
}

// ---- Jwenn ID kategori ki matche yon tèm rechèch, nan NENPÒT lang ----
// Sa pèmèt yon rechèch tankou "soulye" (kreyòl) jwenn pwodui menm si tit/deskripsyon
// pwodui a ekri an fransè ("Soulier"), paske li matche non kategori a nan tout lang.
function getMatchingCategoryIds($db, string $search): array {
    if (trim($search) === '') return [];
    $needle = '%' . $search . '%';
    try {
        $stmt = $db->prepare("
            SELECT id FROM categories
            WHERE name LIKE ? OR name_ht LIKE ? OR name_en LIKE ? OR name_fr LIKE ? OR name_es LIKE ?
               OR ? LIKE CONCAT('%', name, '%') OR ? LIKE CONCAT('%', name_ht, '%')
               OR ? LIKE CONCAT('%', name_en, '%') OR ? LIKE CONCAT('%', name_fr, '%') OR ? LIKE CONCAT('%', name_es, '%')
        ");
        $stmt->execute([$needle, $needle, $needle, $needle, $needle, $search, $search, $search, $search, $search]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    } catch (\Exception $e) {
        return [];
    }
}



function translateText(string $text, string $from, string $to): string {
    if (empty(trim($text)) || $from === $to) return $text;
    try {
        $url = 'https://api.mymemory.translated.net/get?q='
             . urlencode($text)
             . '&langpair=' . urlencode($from . '|' . $to);
        $ctx  = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true]]);
        $json = @file_get_contents($url, false, $ctx);
        if ($json) {
            $data = json_decode($json, true);
            if (!empty($data['responseData']['translatedText'])
                && $data['responseStatus'] == 200) {
                return $data['responseData']['translatedText'];
            }
        }
    } catch (\Exception $e) {}
    return $text;
}

function autoTranslateTitle(string $title, string $sourceLang = 'fr'): array {
    $targets = ['ht', 'en', 'fr', 'es'];
    $result  = [];
    foreach ($targets as $lang) {
        $result[$lang] = ($lang === $sourceLang)
            ? $title
            : translateText($title, $sourceLang, $lang);
        if ($lang !== end($targets)) usleep(200000);
    }
    return $result;
}

// ============================================================
// DETEKSYON FWÒD — HorizonStore
// ============================================================

function calculateFraudScore(string $userId, float $orderTotal, string $addressId = ''): array {
    $db    = getDB();
    $flags = [];
    $score = 0;

    try {
        $st = $db->prepare("
            SELECT COUNT(*) FROM orders
            WHERE user_id = ? AND payment_status = 'FAILED'
            AND created_at >= NOW() - INTERVAL 24 HOUR
        ");
        $st->execute([$userId]);
        $failedCount = (int)$st->fetchColumn();
        if ($failedCount >= 3) {
            $score += 35;
            $flags[] = "FAILED_PAYMENTS:{$failedCount} pèman echwe nan 24h";
        }

        $st = $db->prepare("
            SELECT COUNT(*) FROM orders
            WHERE user_id = ? AND created_at >= NOW() - INTERVAL 30 MINUTE
        ");
        $st->execute([$userId]);
        $rapidCount = (int)$st->fetchColumn();
        if ($rapidCount >= 3) {
            $score += 25;
            $flags[] = "RAPID_ORDERS:{$rapidCount} kòmand nan 30 minit";
        }

        if ($orderTotal >= 25000) {
            $st = $db->prepare("SELECT created_at FROM users WHERE id = ?");
            $st->execute([$userId]);
            $user = $st->fetch();
            if ($user) {
                $acctAgeDays = (time() - strtotime($user['created_at'])) / 86400;
                if ($acctAgeDays < 7) {
                    $score += 30;
                    $flags[] = "HIGH_VALUE_NEW_ACCT:HTG " . number_format($orderTotal) . " — kont " . round($acctAgeDays, 1) . " jou";
                }
            }
        }

        $st = $db->prepare("
            SELECT COUNT(*) FROM orders
            WHERE user_id = ? AND status = 'CANCELLED'
        ");
        $st->execute([$userId]);
        $cancelCount = (int)$st->fetchColumn();
        if ($cancelCount >= 5) {
            $score += 20;
            $flags[] = "EXCESSIVE_CANCELS:{$cancelCount} kòmand anile";
        }

        if ($addressId) {
            $st = $db->prepare("
                SELECT COUNT(*) FROM orders
                WHERE user_id = ? AND address_id = ?
                AND created_at >= NOW() - INTERVAL 10 MINUTE
            ");
            $st->execute([$userId, $addressId]);
            $dupCount = (int)$st->fetchColumn();
            if ($dupCount >= 1) {
                $score += 20;
                $flags[] = "DUPLICATE_ORDER: menm adrès nan 10 minit";
            }
        }

    } catch (\Exception $e) {}

    $severity = 'LOW';
    if ($score >= 70) $severity = 'HIGH';
    elseif ($score >= 40) $severity = 'MEDIUM';

    return ['score' => min($score, 100), 'flags' => $flags, 'severity' => $severity];
}

function recordFraudAlert(string $userId, string $orderId, array $fraudResult): void {
    if ($fraudResult['score'] < 40 || empty($fraudResult['flags'])) return;
    $db = getDB();
    foreach ($fraudResult['flags'] as $flag) {
        [$type] = explode(':', $flag);
        $sevMap = ['FAILED_PAYMENTS' => 'HIGH', 'HIGH_VALUE_NEW_ACCT' => 'HIGH', 'RAPID_ORDERS' => 'MEDIUM', 'EXCESSIVE_CANCELS' => 'LOW', 'DUPLICATE_ORDER' => 'MEDIUM'];
        try {
            $db->prepare("INSERT INTO fraud_alerts (id, alert_type, severity, user_id, order_id, details) VALUES (?,?,?,?,?,?)")
               ->execute([uuid(), $type, $sevMap[$type] ?? 'MEDIUM', $userId, $orderId, $flag]);
        } catch (\Exception $e) {}
    }
}

function rateLimit(string $key, int $maxTries = 5, int $window = 900): array {
    $sk = 'rl_' . md5($key);
    $now = time();

    if (!isset($_SESSION[$sk])) {
        $_SESSION[$sk] = ['count' => 0, 'first' => $now, 'locked_until' => 0];
    }

    $data = &$_SESSION[$sk];

    if ($data['locked_until'] > 0 && $now >= $data['locked_until']) {
        $data = ['count' => 0, 'first' => $now, 'locked_until' => 0];
    }

    if ($data['locked_until'] > $now) {
        return [
            'allowed'     => false,
            'remaining'   => 0,
            'retry_after' => $data['locked_until'] - $now,
        ];
    }

    if (($now - $data['first']) > $window) {
        $data = ['count' => 0, 'first' => $now, 'locked_until' => 0];
    }

    $data['count']++;

    if ($data['count'] >= $maxTries) {
        $lockMins = min(60, 5 * ceil($data['count'] / $maxTries));
        $data['locked_until'] = $now + ($lockMins * 60);
        return [
            'allowed'     => false,
            'remaining'   => 0,
            'retry_after' => $lockMins * 60,
        ];
    }

    return [
        'allowed'   => true,
        'remaining' => $maxTries - $data['count'],
        'retry_after' => 0,
    ];
}

function rateLimitReset(string $key): void {
    $sk = 'rl_' . md5($key);
    unset($_SESSION[$sk]);
}

function clientIp(): string {
    $headers = ['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','REMOTE_ADDR'];
    foreach ($headers as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// ---- currentSeller ----
// =============================================
// AGENT LIVRAISON_HS — Ajan Livrezon
// =============================================

function isAgentLoggedIn(): bool {
    return !empty($_SESSION['agent_id']);
}

function currentAgent(): ?array {
    if (!isAgentLoggedIn()) return null;
    static $agent = null;
    if ($agent === null) {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM delivery_agents WHERE id = ? LIMIT 1");
        $stmt->execute([$_SESSION['agent_id']]);
        $agent = $stmt->fetch() ?: null;
        if (!$agent || $agent['status'] !== 'APPROVED' || !$agent['is_active']) {
            unset($_SESSION['agent_id']);
            $agent = null;
        }
    }
    return $agent;
}

function requireAgent(): void {
    if (!currentAgent()) {
        header("Location: " . SITE_URL . "/agent/index.php");
        exit;
    }
}

// Kòd ajan otomatik: HS-XXXXXX (inik)
function generateAgentCode(): string {
    $db = getDB();
    do {
        $code = 'HS-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $chk = $db->prepare("SELECT id FROM delivery_agents WHERE agent_code=?");
        $chk->execute([$code]);
    } while ($chk->fetch());
    return $code;
}

// Modpas default: 1 lèt nan Nom + 1 lèt nan Prenon + 4 chif (egzanp: Dorvil Gregory -> DG4821)
function generateAgentPassword(string $lastName, string $firstName): string {
    $nomLetter    = strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $lastName), 0, 1)) ?: 'H';
    $prenomLetter = strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $firstName), 0, 1)) ?: 'S';
    $digits = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    return $nomLetter . $prenomLetter . $digits;
}

function currentSeller(): ?array {
    static $seller = null;
    if ($seller !== null) return $seller;
    $user = currentUser();
    if (!$user) return null;
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM sellers WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user['id']]);
        $seller = $stmt->fetch() ?: null;
    } catch (\Exception $e) {
        $seller = null;
    }
    return $seller;
}

// ---- Tradiksyon notifikasyon ----
function translateNotif(string $text, string $lang): string {
    if ($lang === 'ht' || empty($text)) return $text;
    $map = [
        'Estatè kòmann ou:'        => ['en' => 'Order status:',            'fr' => 'Statut commande:',                    'es' => 'Estado pedido:'],
        'Livre'                     => ['en' => 'Delivered',                'fr' => 'Livré',                               'es' => 'Entregado'],
        'An Atant'                  => ['en' => 'Pending',                  'fr' => 'En attente',                          'es' => 'Pendiente'],
        'Ap Prepare'                => ['en' => 'Preparing',                'fr' => 'En préparation',                      'es' => 'Preparando'],
        'An Wout'                   => ['en' => 'On the way',               'fr' => 'En route',                            'es' => 'En camino'],
        'Anile'                     => ['en' => 'Cancelled',                'fr' => 'Annulé',                              'es' => 'Cancelado'],
        'Retounen'                  => ['en' => 'Returned',                 'fr' => 'Retourné',                            'es' => 'Devuelto'],
        'Kòmann #'                  => ['en' => 'Order #',                  'fr' => 'Commande #',                          'es' => 'Pedido #'],
        'Kòmann'                    => ['en' => 'Order',                    'fr' => 'Commande',                            'es' => 'Pedido'],
        'Ou Merite Yon Koupon!'     => ['en' => 'You earned a coupon!',     'fr' => 'Vous avez gagné un coupon!',          'es' => '¡Ganaste un cupón!'],
        'Valid 90 jou'              => ['en' => 'Valid 90 days',            'fr' => 'Valide 90 jours',                     'es' => 'Válido 90 días'],
        'Kont ou bloke'             => ['en' => 'Account suspended',        'fr' => 'Compte suspendu',                     'es' => 'Cuenta suspendida'],
        'Kont ou aktif ankò'        => ['en' => 'Account reactivated',      'fr' => 'Compte réactivé',                     'es' => 'Cuenta reactivada'],
        'Ou ka itilize HorizonStore ankò' => ['en' => 'You can use HorizonStore again', 'fr' => 'Vous pouvez utiliser HorizonStore à nouveau', 'es' => 'Puedes usar HorizonStore de nuevo'],
        'Boutik ou apwouve!'        => ['en' => 'Store approved!',          'fr' => 'Boutique approuvée!',                 'es' => '¡Tienda aprobada!'],
        'Boutik ou bloke'           => ['en' => 'Store suspended',          'fr' => 'Boutique suspendue',                  'es' => 'Tienda suspendida'],
        'Boutik ou debloke'         => ['en' => 'Store reactivated',        'fr' => 'Boutique réactivée',                  'es' => 'Tienda reactivada'],
        'Kòmanse vann kounye a!'    => ['en' => 'Start selling now!',       'fr' => 'Commencez à vendre maintenant!',      'es' => '¡Empieza a vender ahora!'],
        'Retrait Apwouve'           => ['en' => 'Withdrawal Approved',      'fr' => 'Retrait Approuvé',                    'es' => 'Retiro Aprobado'],
        'Retrait Rejte'             => ['en' => 'Withdrawal Rejected',      'fr' => 'Retrait Rejeté',                      'es' => 'Retiro Rechazado'],
        'Retrait ou apwouve.'       => ['en' => 'Your withdrawal is approved.', 'fr' => 'Votre retrait est approuvé.',     'es' => 'Tu retiro fue aprobado.'],
        'Retrait ou rejte:'         => ['en' => 'Withdrawal rejected:',     'fr' => 'Retrait rejeté:',                     'es' => 'Retiro rechazado:'],
        'Kredi Pòtfèy'              => ['en' => 'Wallet Credit',            'fr' => 'Crédit Portefeuille',                 'es' => 'Crédito Billetera'],
        'Admin ajoute'              => ['en' => 'Admin added',              'fr' => "L'admin a ajouté",                    'es' => 'El admin añadió'],
        'nan pòtfèy ou'             => ['en' => 'to your wallet',           'fr' => 'à votre portefeuille',                'es' => 'a tu billetera'],
        'Modpas ou chanje'          => ['en' => 'Password changed',         'fr' => 'Mot de passe modifié',                'es' => 'Contraseña cambiada'],
        'Admin renitialize modpas ou.' => ['en' => 'Admin reset your password.', 'fr' => "L'admin a réinitialisé votre mot de passe.", 'es' => 'El admin restableció tu contraseña.'],
        'Konekte ak nouvo modpas la.' => ['en' => 'Log in with your new password.', 'fr' => 'Connectez-vous avec le nouveau mot de passe.', 'es' => 'Inicia sesión con tu nueva contraseña.'],
        'Rezon:'                    => ['en' => 'Reason:',                  'fr' => 'Raison:',                             'es' => 'Razón:'],
        'Demann repouss'            => ['en' => 'Application rejected',     'fr' => 'Demande rejetée',                     'es' => 'Solicitud rechazada'],
        'aktif'                     => ['en' => 'active',                   'fr' => 'actif',                               'es' => 'activo'],
        'Peman Konfime'             => ['en' => 'Payment Confirmed',        'fr' => 'Paiement Confirmé',                   'es' => 'Pago Confirmado'],
        'mwen ap jere sa'           => ['en' => 'I am handling this',       'fr' => 'je gère ça',                          'es' => 'lo estoy gestionando'],
    ];
    foreach ($map as $ht => $translations) {
        if (isset($translations[$lang]) && strpos($text, $ht) !== false) {
            $text = str_replace($ht, $translations[$lang], $text);
        }
    }
    return $text;
}

// ══════════════════════════════════════════════════════════════
//  Aparans / Tèm Koulè (site_appearance) — itilize nan
//  seller/frontend/pages/dashboard.php ak admin/frontend/pages/dashboard.php
// ══════════════════════════════════════════════════════════════

/**
 * Jwenn koulè tèm aktyèl yo (brand_dark, brand_light).
 * Si tablo a poko egziste oswa BD pa reponn, voye default ki
 * idantik ak ansyen koulè kòd la te genyen anvan (#0f172a / #2563eb).
 */
function getThemeColors(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $defaults = ['brand_dark' => '#1a4d80', 'brand_light' => '#2770c8', 'brand_bg_image' => null, 'brand_overlay_opacity' => 55];

    try {
        $db  = getDB();
        $row = $db->query("SELECT brand_dark, brand_light, brand_bg_image, brand_overlay_opacity FROM site_appearance WHERE id=1")->fetch();
        if ($row && !empty($row['brand_dark']) && !empty($row['brand_light'])) {
            $cache = [
                'brand_dark'            => $row['brand_dark'],
                'brand_light'           => $row['brand_light'],
                'brand_bg_image'        => $row['brand_bg_image'] ?? null,
                'brand_overlay_opacity' => $row['brand_overlay_opacity'] ?? 55,
            ];
            return $cache;
        }
    } catch (\Exception $e) {
        // Tablo poko egziste, oswa kolòn imaj/opasite poko ajoute —
        // kouri sql/migration_appearance.sql (ak migrasyon imaj la si nesesè).
        // Anatandan, nou senpman itilize default yo pi ba a.
    }

    $cache = $defaults;
    return $cache;
}

/**
 * Valide yon hex koulè (#rrggbb). Si li pa valid, voye fallback.
 */
function _hsValidHex(?string $hex, string $fallback): string {
    if ($hex && preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) return $hex;
    return $fallback;
}

/**
 * Voye yon bloc <style> ki defini varyab CSS --hs-brand-dark /
 * --hs-brand-light / --hs-brand-grad / --hs-sidebar-bg. Mete sa nan
 * <head> nenpòt paj (seller oswa admin) pou paj la swiv koulè (oswa
 * foto background) ki chwazi nan admin/frontend/pages/appearance.php.
 */
function themeStyleTag(): string {
    $c       = getThemeColors();
    $dark    = _hsValidHex($c['brand_dark']  ?? null, '#1a4d80');
    $light   = _hsValidHex($c['brand_light'] ?? null, '#2770c8');
    $bgImage = $c['brand_bg_image'] ?? null;
    $opPct   = (int)($c['brand_overlay_opacity'] ?? 55);
    $opPct   = max(0, min(100, $opPct));
    $opacity = $opPct / 100;

    if ($bgImage) {
        // Foto background: yon vwal (overlay) fonse trese sou li pou tèks
        // blan yo rete lizib, opasite vwal la reglabel nan Aparans.
        $safeUrl     = str_replace(["'", '"'], '', $bgImage);
        $sidebarBg   = "linear-gradient(rgba(0,0,0,{$opacity}),rgba(0,0,0,{$opacity})),url('{$safeUrl}') center/cover no-repeat";
    } else {
        $sidebarBg = "linear-gradient(180deg,{$light},{$dark})";
    }

    return "<style>:root{--hs-brand-dark:{$dark};--hs-brand-light:{$light};"
         . "--hs-brand-grad:linear-gradient(135deg,{$dark},{$light});"
         . "--hs-sidebar-bg:{$sidebarBg};}</style>";
}