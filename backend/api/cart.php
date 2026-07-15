<?php
// Anpeche PHP warnings kontamine JSON output
error_reporting(0);
ini_set('display_errors', '0');
ob_start();
require_once __DIR__ . '/../../backend/helpers/functions.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Si pa konekte: retounen JSON (pa redirect HTML)
if (!isLoggedIn()) {
    echo json_encode([
        'success'  => false,
        'message'  => 'Konekte dabò pou ajoute nan panye',
        'redirect' => SITE_URL . '/backend/auth/login.php?redirect=' . urlencode($_SERVER['HTTP_REFERER'] ?? '/'),
    ]);
    exit;
}

try {
    $action = $_POST['action'] ?? '';
    $pid    = trim($_POST['product_id'] ?? '');

    // ── ADD ──────────────────────────────────────────────────────
    if ($action === 'add' && $pid) {
        $qty   = max(1, intval($_POST['qty'] ?? 1));
        $size  = trim($_POST['size']  ?? '');
        $color = trim($_POST['color'] ?? '');

        addToCart($pid, $qty, $size, $color);

        // Mesaj konfirmasyon ak detay variyan
        $parts = [];
        if ($size)  $parts[] = "Tay: $size";
        if ($color) $parts[] = "Koule: $color";
        $variantMsg = $parts ? ' (' . implode(', ', $parts) . ')' : '';

        echo json_encode([
            'success'    => true,
            'message'    => 'Ajoute nan panye!' . $variantMsg,
            'cart_count' => getCartCount(),
            'variant'    => ['size' => $size, 'color' => $color],
        ]);
        exit;
    }

    // ── REMOVE ───────────────────────────────────────────────────
    $cartKeyPost = trim($_POST['cart_key'] ?? '');
    if ($action === 'remove' && ($pid || $cartKeyPost)) {
        $size    = trim($_POST['size']   ?? '');
        $color   = trim($_POST['color']  ?? '');
        $cartKey = $cartKeyPost;

        if (!$cartKey) {
            $cartKey = cartItemKey($pid, $size, $color);
        }

        if (isset($_SESSION['cart'][$cartKey])) {
            unset($_SESSION['cart'][$cartKey]);
        } else {
            // Backwards compat: retire tout variyan pou pwodui sa
            foreach (array_keys($_SESSION['cart'] ?? []) as $k) {
                if (str_starts_with($k, $pid . '_')) unset($_SESSION['cart'][$k]);
            }
        }

        echo json_encode(['success' => true, 'cart_count' => getCartCount()]);
        exit;
    }

    // ── UPDATE QTÈ ───────────────────────────────────────────────
    if ($action === 'update' && ($pid || $cartKeyPost)) {
        $qty     = intval($_POST['qty']  ?? 1);
        $size    = trim($_POST['size']   ?? '');
        $color   = trim($_POST['color']  ?? '');
        $cartKey = $cartKeyPost ?: trim($_POST['cart_key'] ?? '');

        if (!$cartKey) {
            $cartKey = cartItemKey($pid, $size, $color);
        }

        if ($qty <= 0) {
            unset($_SESSION['cart'][$cartKey]);
        } elseif (isset($_SESSION['cart'][$cartKey])) {
            $_SESSION['cart'][$cartKey]['qty'] = $qty;
        }

        echo json_encode(['success' => true, 'cart_count' => getCartCount()]);
        exit;
    }

    // ── COUPON ───────────────────────────────────────────────────
    if ($action === 'coupon' && isset($_POST['code'])) {
        $code = trim($_POST['code']);
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM coupons WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1");
        $stmt->execute([$code]);
        $coupon = $stmt->fetch();
        if ($coupon) {
            $_SESSION['coupon'] = $coupon;
            echo json_encode([
                'success' => true,
                'message' => '✅ Koupon aplike! -' . $coupon['discount_value'] . ($coupon['type'] === 'percent' ? '%' : ' HTG'),
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => '❌ Koupon pa valid oswa ekspire.']);
        }
        exit;
    }

    // ── GET CART (AJAX refresh) ───────────────────────────────────
    if ($action === 'get') {
        $items = [];
        foreach (getCart() as $key => $item) {
            $items[] = [
                'cart_key' => $key,
                'id'       => $item['id'],
                'title'    => $item['title'],
                'price'    => $item['price'],
                'image'    => $item['image'] ?? '',
                'qty'      => $item['qty'],
                'size'     => $item['size']  ?? '',
                'color'    => $item['color'] ?? '',
                'subtotal' => $item['price'] * $item['qty'],
            ];
        }
        echo json_encode([
            'success'    => true,
            'items'      => $items,
            'cart_count' => getCartCount(),
            'cart_total' => getCartTotal(),
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Aksyon pa rekonèt']);

} catch (Exception $e) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Erè sèvè: ' . $e->getMessage()]);
}