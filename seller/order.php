<?php
/**
 * seller/order.php — Pwen AJAX pou aksyon kòmann vandè
 *
 * ?ajax=confirm_delivery  POST: order_id + photo (base64 dataURL)
 *   → Sove foto livrezon, mete ajou statia kòmann → DELIVERED
 */

ini_set('display_errors', 0);
error_reporting(0);

// Toujou reponn JSON
header('Content-Type: application/json; charset=UTF-8');

// Bloke aksè dirèk (pa AJAX)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Metòd pa otorize.']);
    exit;
}

// ── Boot ──────────────────────────────────────────────────────────────────
$configPath = __DIR__ . '/../config/database.php';
if (!file_exists($configPath)) {
    echo json_encode(['success' => false, 'error' => 'Konfigirasyon sèvè manke.']);
    exit;
}
require_once $configPath;
require_once __DIR__ . '/../backend/helpers/functions.php';

// ── Otantifikasyon ────────────────────────────────────────────────────────
$user   = currentUser();
$seller = currentSeller();
if (!$user || !$seller) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Sesyon ou ekspire. Konekte ankò.']);
    exit;
}

// ── Route ─────────────────────────────────────────────────────────────────
$ajax = $_GET['ajax'] ?? '';

switch ($ajax) {
    case 'confirm_delivery':
        hsConfirmDelivery($seller);
        break;
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Aksyon enkoni.']);
}
exit;

// ══════════════════════════════════════════════════════════════════════════
//  CONFIRM DELIVERY — Sove foto + mete ajou statia
// ══════════════════════════════════════════════════════════════════════════
function hsConfirmDelivery(array $seller): void {

    $db      = getDB();
    $orderId = trim($_POST['order_id'] ?? '');
    $photo   = trim($_POST['photo']    ?? '');   // base64 data URL

    // ── Validasyon de baz ─────────────────────────────────────────────────
    if ($orderId === '') {
        echo json_encode(['success' => false, 'error' => 'order_id manke.']); return;
    }
    if ($photo === '') {
        echo json_encode(['success' => false, 'error' => 'Foto a manke. Pran yon foto anvan.']); return;
    }

    // ── Verifye kòmann nan ka mache ak vandè a ────────────────────────────
    // Yon vandè ka sèlman konfime livrezon yon kòmann ki gen omwen yon
    // order_item ki rele l kòm seller_id pa l.
    $chk = $db->prepare(
        "SELECT oi.id FROM order_items oi
         JOIN orders o ON o.id = oi.order_id
         WHERE oi.order_id = ?
           AND oi.seller_id = ?
           AND oi.status NOT IN ('DELIVERED','CANCELLED')
         LIMIT 1"
    );
    $chk->execute([$orderId, $seller['id']]);
    $item = $chk->fetch();

    if (!$item) {
        // Petèt deja livre — verifye
        $already = $db->prepare(
            "SELECT o.status FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             WHERE o.id = ? AND oi.seller_id = ? LIMIT 1"
        );
        $already->execute([$orderId, $seller['id']]);
        $row = $already->fetch();
        if ($row && $row['status'] === 'DELIVERED') {
            echo json_encode(['success' => false,
                'error' => 'Kòmann sa a deja make kòm DELIVERED.']); return;
        }
        echo json_encode(['success' => false,
            'error' => 'Kòmann sa a pa jwenn oswa ou pa gen dwa konfime l.']); return;
    }

    // ── Dekode ak sove foto a ─────────────────────────────────────────────
    // Foto a rive kòm "data:image/jpeg;base64,/9j/4AA..."
    if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/i', $photo, $m)) {
        echo json_encode(['success' => false,
            'error' => 'Foto a nan yon fòma ki pa valid (JPEG/PNG sèlman).']); return;
    }
    $ext  = strtolower($m[1] === 'jpg' ? 'jpeg' : $m[1]);
    $data = base64_decode($m[2], true);
    if ($data === false || strlen($data) < 100) {
        echo json_encode(['success' => false, 'error' => 'Foto a pa ka dekode.']); return;
    }
    if (strlen($data) > 8 * 1024 * 1024) { // 8 MB max
        echo json_encode(['success' => false,
            'error' => 'Foto a twò gwo (maksimòm 8 MB). Eseye ak yon foto pi piti.']); return;
    }

    // Sove nan uploads/delivery/
    $delivDir = defined('UPLOAD_PATH') ? UPLOAD_PATH . 'delivery/' : __DIR__ . '/../uploads/delivery/';
    if (!is_dir($delivDir)) {
        mkdir($delivDir, 0755, true);
    }
    $filename = 'deliv_' . date('Ymd_His') . '_' . substr($seller['id'], 0, 8) . '.' . $ext;
    $fullPath = $delivDir . $filename;
    if (file_put_contents($fullPath, $data) === false) {
        echo json_encode(['success' => false,
            'error' => 'Pa kapab sove foto a sou sèvè a. Kontakte admin.']); return;
    }

    // Chemen relatif pou estoke nan BD (relativman a /uploads/)
    $dbPhotoPath = 'delivery/' . $filename;

    // ── Mete ajou BD ──────────────────────────────────────────────────────
    try {
        $db->beginTransaction();

        // 1. Mete ajou orders: status + foto + delivered_at + delivered_by
        $db->prepare(
            "UPDATE orders
             SET status          = 'DELIVERED',
                 delivery_photo  = ?,
                 delivered_at    = NOW(),
                 delivered_by    = ?,
                 updated_at      = NOW()
             WHERE id = ?"
        )->execute([$dbPhotoPath, $seller['id'], $orderId]);

        // 2. Mete ajou order_items pou vandè sa a sèlman
        $db->prepare(
            "UPDATE order_items
             SET status = 'DELIVERED'
             WHERE order_id = ?
               AND seller_id = ?
               AND status NOT IN ('CANCELLED','RETURNED')"
        )->execute([$orderId, $seller['id']]);

        // 3. Voye notifikasyon bay kliyan (si fonksyon nan disponib)
        if (function_exists('createNotification')) {
            // Jwenn user_id kliyan an
            $uRow = $db->prepare("SELECT user_id, order_number FROM orders WHERE id = ?");
            $uRow->execute([$orderId]);
            $oInfo = $uRow->fetch();
            if ($oInfo) {
                $ref = $oInfo['order_number'] ?? substr($orderId, 0, 8);
                createNotification(
                    $oInfo['user_id'],
                    null,
                    'ORDER_DELIVERED',
                    '📦 Kòmann ou livré!',
                    "Kòmann #{$ref} konfime livré avèk foto pa vandè a.",
                    json_encode(['order_id' => $orderId])
                );
            }
        }

        $db->commit();

    } catch (\Exception $e) {
        $db->rollBack();
        // Efase foto yo sove a si BD echwe
        @unlink($fullPath);
        echo json_encode(['success' => false,
            'error' => 'Erè baz done: ' . $e->getMessage()]); return;
    }

    // ── Reponn siksè ─────────────────────────────────────────────────────
    echo json_encode([
        'success'    => true,
        'photo_path' => $dbPhotoPath,
        'message'    => 'Livrezon konfime avèk foto!',
    ]);
}