<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';

// ── Si sesyon ekspire pandan yon apèl AJAX, reponn ak JSON ──
// (san sa a, requireLogin() ta redirije sou paj login.php an HTML,
// e fetch(...).json() ta kraze ak "Unexpected token '<'")
if (!isLoggedIn()) {
    if (!empty($_GET['ajax'])) {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['error' => 'Sesyon ou ekspire. Tanpri rekonekte.', 'session_expired' => true]);
        exit;
    }
    requireLogin();
}
$pageTitle = 'Kòmann — Seller Dashboard';

$db   = getDB();
$user = currentUser();

// ── Jwenn seller_id ──────────────────────────────────────────
$sellerRow = $db->prepare("SELECT id FROM sellers WHERE user_id = ?");
$sellerRow->execute([$user['id']]);
$seller = $sellerRow->fetch();
if (!$seller) {
    if (!empty($_GET['ajax'])) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['error' => 'Kont vandè pa jwenn.']);
        exit;
    }
    header("Location: " . SITE_URL . "/seller/frontend/pages/application.php"); exit;
}
$seller_id = $seller['id'];

// ── Ajan livrezon apwouve pou seller sa a (pou asiyasyon) ──────
$deliveryAgentsList = $db->prepare("SELECT id, first_name, last_name, agent_code FROM delivery_agents WHERE seller_id=? AND status='APPROVED' AND is_active=1 ORDER BY first_name");
$deliveryAgentsList->execute([$seller_id]);
$deliveryAgentsList = $deliveryAgentsList->fetchAll();

$orderDeliveryMap = [];
$odRows = $db->prepare("SELECT order_id, agent_id, status FROM order_deliveries WHERE seller_id=?");
$odRows->execute([$seller_id]);
foreach ($odRows->fetchAll() as $r) { $orderDeliveryMap[$r['order_id']] = $r; }

// ════════════════════════════════════════════════════════════
//  AJAX
// ════════════════════════════════════════════════════════════
if (!empty($_GET['ajax'])) {
    header('Content-Type: application/json');

    // ── Pwodui yon kòmann ──────────────────────────────────
    if ($_GET['ajax'] === 'items' && !empty($_GET['order_id'])) {
        $oid = $_GET['order_id'];
        $s = $db->prepare("
            SELECT oi.id AS item_id, oi.quantity, oi.price, oi.status, oi.size, oi.color,
                   p.id AS product_id, p.title, p.images,
                   TRIM(CONCAT(COALESCE(u.prenom,''),' ',COALESCE(u.name,''))) AS client_name,
                   u.email     AS client_email,
                   u.telephone AS client_phone,
                   COALESCE(o.ship_address, a.address)       AS address,
                   COALESCE(o.ship_city, a.city)             AS city,
                   COALESCE(o.ship_department, a.department) AS department,
                   o.id AS order_id, o.order_number, o.total,
                   o.payment_method, o.payment_status,
                   o.created_at AS order_date
            FROM order_items oi
            JOIN products  p ON p.id = oi.product_id
            JOIN orders    o ON o.id = oi.order_id
            JOIN users     u ON u.id = o.user_id
            LEFT JOIN addresses a ON a.id = o.address_id
            WHERE oi.order_id = ? AND oi.seller_id = ?
        ");
        $s->execute([$oid, $seller_id]);
        echo json_encode(['items' => $s->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    // ── Mesaj ──────────────────────────────────────────────
    if ($_GET['ajax'] === 'messages' && !empty($_GET['order_id'])) {
        $oid = $_GET['order_id'];
        $db->prepare("UPDATE order_messages SET is_read=1 WHERE order_id=? AND sender_type='admin'")->execute([$oid]);
        $s = $db->prepare("
            SELECT m.message, m.sender_type, m.created_at,
                   COALESCE(TRIM(CONCAT(COALESCE(u.prenom,''),' ',COALESCE(u.name,''))),'Admin') AS sender_name
            FROM order_messages m
            LEFT JOIN users u ON u.id = m.sender_id
            WHERE m.order_id = ? ORDER BY m.created_at ASC
        ");
        $s->execute([$oid]);
        echo json_encode(['messages' => $s->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    // ── Voye mesaj ─────────────────────────────────────────
    if ($_GET['ajax'] === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $oid = $_POST['order_id'] ?? '';
        $msg = trim($_POST['message'] ?? '');
        $chk = $db->prepare("SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1");
        $chk->execute([$oid, $seller_id]);
        if (!$chk->fetch() || !$msg) { echo json_encode(['error'=>'Pa otorize']); exit; }
        $db->prepare("INSERT INTO order_messages (order_id,sender_id,sender_type,message,created_at,is_read) VALUES (?,?,'seller',?,NOW(),0)")
           ->execute([$oid, $user['id'], $msg]);
        echo json_encode(['success'=>true]);
        exit;
    }

    // ── Chanje statut ──────────────────────────────────────
    if ($_GET['ajax'] === 'status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $oid    = $_POST['order_id'] ?? '';
        $status = $_POST['status']   ?? '';
        $ok     = ['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'];
        $chk    = $db->prepare("SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1");
        $chk->execute([$oid, $seller_id]);
        if (!$chk->fetch() || !in_array($status, $ok)) { echo json_encode(['error'=>'Invalid']); exit; }
        $db->prepare("UPDATE orders SET status=? WHERE id=?")->execute([$status, $oid]);
        if ($status === 'DELIVERED') {
            $ordInfo = $db->prepare("SELECT user_id, total, order_number FROM orders WHERE id=?");
            $ordInfo->execute([$oid]);
            if ($oi = $ordInfo->fetch()) {
                awardLoyaltyPoints($oi['user_id'], (int)round($oi['total']),
                    '🛒 Acha: Kòmand #' . $oi['order_number'], 'order_' . $oid);
            }
        }
        echo json_encode(['success'=>true]);
        exit;
    }

    // ── Konfime livrezon ak foto ────────────────────────────
    if ($_GET['ajax'] === 'confirm_delivery' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $oid       = $_POST['order_id'] ?? '';
        $photoData = $_POST['photo']    ?? ''; // base64 data URL
        $chk       = $db->prepare("SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1");
        $chk->execute([$oid, $seller_id]);
        if (!$chk->fetch()) { echo json_encode(['error'=>'Pa otorize']); exit; }

        // Sove foto nan dòske
        $photoPath = null;
        if ($photoData && preg_match('/^data:image\/(\w+);base64,/', $photoData, $type)) {
            $imgData  = base64_decode(substr($photoData, strpos($photoData, ',') + 1));
            $ext      = strtolower($type[1]);
            if (!in_array($ext, ['jpg','jpeg','png','webp'])) $ext = 'jpg';
            $dir      = __DIR__ . '/../uploads/deliveries/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $filename = 'del_' . $oid . '_' . time() . '.' . $ext;
            file_put_contents($dir . $filename, $imgData);
            $photoPath = 'deliveries/' . $filename;
        }

        // Mete statut DELIVERED + foto
        $db->prepare("UPDATE orders SET status='DELIVERED', delivery_photo=?, delivered_at=NOW(), delivered_by=? WHERE id=?")
           ->execute([$photoPath, $user['id'], $oid]);

        // Notifye kliyan
        $ord = $db->prepare("SELECT user_id, order_number, total FROM orders WHERE id=?");
        $ord->execute([$oid]); $ordRow = $ord->fetch();
        if ($ordRow) {
            sendNotification('ORDER_STATUS', '✅ Kòmand Livre!',
                "Kòmand #{$ordRow['order_number']} livre avèk siksè.", $ordRow['user_id']);
            awardLoyaltyPoints($ordRow['user_id'], (int)round($ordRow['total']),
                '🛒 Acha: Kòmand #' . $ordRow['order_number'], 'order_' . $oid);
        }

        // Notifye admin tou
        $adminUsers = $db->query("SELECT id FROM users WHERE role='admin' LIMIT 5")->fetchAll();
        $ordNum = $ordRow['order_number'] ?? $oid;
        foreach ($adminUsers as $adm) {
            sendNotification('ORDER_STATUS', '📦 Livrezon Konfime',
                "Vandè a konfime livrezon #$ordNum ak foto prèv.", null, null);
        }

        echo json_encode(['success' => true, 'photo' => $photoPath]);
        exit;
    }

    // ── Jwenn istwa livrezon ────────────────────────────────
    if ($_GET['ajax'] === 'delivery_history' && !empty($_GET['order_id'])) {
        $oid = $_GET['order_id'];
        $chk = $db->prepare("SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1");
        $chk->execute([$oid, $seller_id]);
        if (!$chk->fetch()) { echo json_encode(['error'=>'Pa otorize']); exit; }
        $s = $db->prepare("SELECT delivery_photo, delivered_at, delivered_by,
                                  TRIM(CONCAT(COALESCE(u.prenom,''),' ',COALESCE(u.name,''))) AS delivered_by_name
                           FROM orders o
                           LEFT JOIN users u ON u.id = o.delivered_by
                           WHERE o.id=?");
        $s->execute([$oid]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['delivery' => $row]);
        exit;
    }

    echo json_encode(['error'=>'Aksyon enkoni']); exit;
}

// ════════════════════════════════════════════════════════════
//  REKIPERE KÒMANN + THUMBNAIL PREMYE PWODUI
// ════════════════════════════════════════════════════════════
$filterStatus = $_GET['status'] ?? '';
$allowed      = ['','PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'];
if (!in_array($filterStatus, $allowed)) $filterStatus = '';

// Rekipere kòmann + imaj premye pwodui + non pwodui pou ti prevyou
$sql = "
    SELECT o.id, o.order_number, o.status, o.total,
           o.payment_method, o.payment_status, o.created_at,
           TRIM(CONCAT(COALESCE(u.prenom,''),' ',COALESCE(u.name,''))) AS client_name, u.email AS client_email,
           COUNT(DISTINCT oi.id)  AS nb_produits,
           SUM(CASE WHEN om.is_read=0 AND om.sender_type='admin' THEN 1 ELSE 0 END) AS unread,
           MIN(p.images)     AS first_images,
           MIN(p.title)      AS first_title,
           SUM(oi.quantity)  AS total_qty
    FROM order_items oi
    JOIN orders  o  ON o.id  = oi.order_id
    JOIN users   u  ON u.id  = o.user_id
    JOIN products p ON p.id  = oi.product_id
    LEFT JOIN order_messages om ON om.order_id = o.id
    WHERE oi.seller_id = ?
";
$params = [$seller_id];
if ($filterStatus) { $sql .= " AND o.status = ?"; $params[] = $filterStatus; }
$sql .= " GROUP BY o.id ORDER BY o.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Pou chak kòmann rekipere tout thumbnails pwodui yo (maks 4)
$orderThumbs = [];
foreach ($orders as $o) {
    $ts = $db->prepare("
        SELECT p.images, p.title, oi.quantity, oi.price, oi.size, oi.color
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = ? AND oi.seller_id = ?
        ORDER BY oi.id ASC LIMIT 4
    ");
    $ts->execute([$o['id'], $seller_id]);
    $orderThumbs[$o['id']] = $ts->fetchAll();
}

$statusColors = [
    'PENDING'    => '#c9a84c', 'PROCESSING' => '#4285f4',
    'SHIPPED'    => '#9c27b0', 'DELIVERED'  => '#4caf7d', 'CANCELLED' => '#e05252',
];
$statusLabels = [
    'PENDING'=>'Annatant','PROCESSING'=>'Ap trete',
    'SHIPPED'=>'Ekspedye','DELIVERED'=>'Livre','CANCELLED'=>'Anile',
];

// Helper pou jwenn 1e imaj
function firstImg(string $imagesJson): string {
    $arr = json_decode($imagesJson ?: '[]', true);
    if (!is_array($arr)) $arr = [];
    return $arr[0] ?? '';
}

include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
/* ══════════════════════════════════════════════
   SELLER ORDERS — ENHANCED
   ══════════════════════════════════════════════ */
.sel-wrap{max-width:1200px;margin:32px auto;padding:0 16px}
.sel-header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px}
.sel-title{font-size:1.35rem;font-weight:800;display:flex;align-items:center;gap:8px}
.filter-tabs{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap}
.filter-tab{padding:6px 16px;border-radius:20px;font-size:.82rem;font-weight:600;border:1.5px solid var(--border);color:var(--gray);text-decoration:none;transition:all .2s}
.filter-tab:hover,.filter-tab.active{border-color:var(--gold);color:var(--gold)}

/* ── Kart kòmann ── */
.orders-grid{display:flex;flex-direction:column;gap:12px}
.order-card{
  background:var(--dark-2);border:1px solid var(--border);
  border-radius:14px;overflow:hidden;transition:border-color .2s;
}
.order-card:hover{border-color:var(--border-lt)}
.order-card.expanded .oc-body{display:block}

/* Tèt kart */
.oc-head{
  display:grid;
  grid-template-columns: auto 1fr auto auto auto;
  align-items:center;gap:16px;
  padding:14px 18px;cursor:pointer;
}
@media(max-width:700px){
  .oc-head{grid-template-columns:1fr 1fr;gap:10px}
  .oc-ref{grid-column:1/-1}
}

/* Thumbs prevyou */
.thumbs-row{display:flex;gap:4px;align-items:center}
.thumb{
  width:42px;height:42px;object-fit:cover;
  border-radius:7px;border:1.5px solid var(--border);
  flex-shrink:0;background:rgba(0,0,0,.3);
}
.thumb-more{
  width:42px;height:42px;border-radius:7px;
  background:rgba(255,255,255,.06);border:1.5px solid var(--border);
  display:flex;align-items:center;justify-content:center;
  font-size:.72rem;font-weight:700;color:var(--gray);flex-shrink:0;
}

/* Status badge */
.s-badge{
  display:inline-flex;align-items:center;gap:5px;
  border-radius:20px;padding:4px 12px;
  font-size:.75rem;font-weight:700;white-space:nowrap;
}

/* Corps kart (detail) */
.oc-body{display:none;padding:0 18px 18px}
.oc-divider{height:1px;background:var(--border);margin-bottom:16px}

/* Infos client */
.client-grid{
  display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));
  gap:10px;background:rgba(0,0,0,.2);border-radius:10px;padding:14px;margin-bottom:18px;
}
.ci-label{font-size:.7rem;color:var(--gray);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px}
.ci-val{font-size:.84rem;font-weight:600}

/* Liste pwodui */
.prd-list{}
.prd-row{
  display:flex;align-items:center;gap:13px;
  padding:11px 0;border-bottom:1px solid rgba(255,255,255,.05);
}
.prd-row:last-child{border:none}
.prd-img{
  width:60px;height:60px;object-fit:cover;
  border-radius:9px;flex-shrink:0;
  border:1px solid var(--border);background:rgba(0,0,0,.3);
}
.prd-name{font-weight:700;font-size:.9rem;margin-bottom:4px}
.tag{display:inline-block;border-radius:20px;padding:2px 8px;font-size:.7rem;font-weight:700}
.prd-price-col{margin-left:auto;text-align:right;flex-shrink:0}
.prd-subtotal{font-weight:800;color:var(--gold);font-size:.92rem}
.prd-unit{font-size:.74rem;color:var(--gray);margin-top:3px}

/* Total footer */
.order-total-row{
  display:flex;justify-content:space-between;align-items:center;
  padding:12px 0 0;margin-top:4px;border-top:1px solid var(--border);
}

/* Actions bar */
.actions-bar{
  display:flex;align-items:center;gap:8px;flex-wrap:wrap;
  padding:12px 18px;border-top:1px solid var(--border);
  background:rgba(0,0,0,.1);
}
.status-sel{
  background:var(--dark-2);color:var(--text);border:1px solid var(--border);
  border-radius:8px;padding:6px 10px;font-size:.8rem;cursor:pointer;
}
.btn-action{
  border:none;border-radius:8px;padding:6px 13px;
  font-size:.8rem;font-weight:600;cursor:pointer;
  display:flex;align-items:center;gap:5px;transition:opacity .15s;
}
.btn-action:hover{opacity:.8}
.btn-items{background:rgba(59,130,246,.2);color:#93c5fd}
.btn-chat{background:rgba(201,168,76,.18);color:var(--gold);position:relative}
.unread-dot{
  position:absolute;top:-4px;right:-4px;
  width:9px;height:9px;background:#e05252;
  border-radius:50%;border:1.5px solid var(--dark-2);
}
.expand-arrow{
  margin-left:auto;color:var(--gray);font-size:.85rem;
  transition:transform .2s;
}
.order-card.expanded .expand-arrow{transform:rotate(180deg)}

/* Empty state */
.empty-state{text-align:center;padding:60px 20px;color:var(--gray)}
.empty-icon{font-size:2.8rem;margin-bottom:12px;display:block}

/* ── Modals ── */
.m-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:900;align-items:center;justify-content:center;padding:16px}
.m-overlay.open{display:flex}
.m-box{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;width:100%;max-width:640px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden}
.m-head{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid var(--border)}
.m-title{font-size:1rem;font-weight:700}
.m-body{flex:1;overflow-y:auto;padding:20px}
.m-close{background:none;border:none;color:var(--gray);font-size:1.2rem;cursor:pointer;padding:4px;line-height:1}
.m-close:hover{color:var(--text)}
.loader-txt{text-align:center;padding:28px;color:var(--gray);font-size:.88rem}

/* Chat */
.chat-scroll{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto;margin-bottom:14px;padding-right:4px}
.bubble{max-width:80%;padding:9px 14px;border-radius:12px;font-size:.83rem;line-height:1.5}
.b-seller{background:rgba(66,133,244,.22);color:#bfdbfe;align-self:flex-end;border-bottom-right-radius:3px}
.b-admin{background:rgba(255,255,255,.06);color:var(--gray-lt);align-self:flex-start;border-bottom-left-radius:3px}
.b-who{font-size:.7rem;font-weight:700;opacity:.6;margin-bottom:3px}
.b-time{font-size:.68rem;opacity:.45;margin-top:4px}
.chat-footer{border-top:1px solid var(--border);padding-top:14px;display:flex;gap:8px}
.chat-input{flex:1;background:rgba(0,0,0,.3);border:1px solid var(--border);border-radius:8px;color:var(--text);padding:9px 12px;font-size:.84rem;resize:none;font-family:inherit}
.chat-input:focus{outline:none;border-color:var(--gold)}
.btn-send{background:var(--gold);color:#1a1400;border:none;border-radius:8px;padding:9px 16px;font-weight:700;font-size:.84rem;cursor:pointer;white-space:nowrap}
.btn-send:hover{opacity:.85}
.btn-send:disabled{opacity:.5;cursor:default}

/* Light mode */
body.theme-light .order-card{background:#fff;border-color:#e2e8f0}
body.theme-light .oc-head:hover{background:#f8fafc}
body.theme-light .client-grid{background:#f1f5f9}
body.theme-light .actions-bar{background:#f8fafc}
body.theme-light .m-box{background:#fff}

/* ── Bouton Livrezon + Kamera ── */
.btn-deliver{background:rgba(76,175,125,.22);color:#4caf7d;position:relative}
.btn-history{background:rgba(156,39,176,.18);color:#ce93d8}
.btn-camera-lg{
  display:flex;align-items:center;justify-content:center;gap:8px;
  width:100%;padding:14px;border:2px dashed rgba(76,175,125,.5);
  border-radius:14px;background:rgba(76,175,125,.07);
  color:#4caf7d;font-size:.95rem;font-weight:700;cursor:pointer;
  transition:all .2s;margin-bottom:12px;
}
.btn-camera-lg:hover{background:rgba(76,175,125,.15);border-color:#4caf7d}

/* Preview foto */
.photo-preview-wrap{position:relative;margin-bottom:12px;border-radius:12px;overflow:hidden;display:none}
.photo-preview-wrap img{width:100%;max-height:280px;object-fit:cover;display:block}
.photo-retake{position:absolute;top:8px;right:8px;background:rgba(0,0,0,.65);
  color:#fff;border:none;border-radius:8px;padding:6px 12px;font-size:.78rem;cursor:pointer}

/* Vidéo kamera */
.cam-video-wrap{border-radius:12px;overflow:hidden;margin-bottom:12px;display:none;position:relative}
.cam-video-wrap video{width:100%;max-height:280px;object-fit:cover;display:block}
.cam-snap-btn{
  position:absolute;bottom:12px;left:50%;transform:translateX(-50%);
  background:#4caf7d;border:none;border-radius:50%;width:52px;height:52px;
  display:flex;align-items:center;justify-content:center;cursor:pointer;
  font-size:1.4rem;box-shadow:0 4px 16px rgba(0,0,0,.4);transition:transform .1s;
}
.cam-snap-btn:active{transform:translateX(-50%) scale(.92)}

/* Confirm btn */
.btn-confirm-delivery{
  width:100%;padding:13px;background:#4caf7d;color:#fff;
  border:none;border-radius:10px;font-weight:800;font-size:.95rem;
  cursor:pointer;transition:opacity .2s;display:none;
}
.btn-confirm-delivery:hover{opacity:.88}
.btn-confirm-delivery:disabled{opacity:.5;cursor:default}

/* Istwa livrezon */
.del-history-wrap{text-align:center;padding:8px 0}
.del-photo-full{width:100%;max-height:320px;object-fit:cover;border-radius:10px;margin-bottom:14px}
.del-meta{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;font-size:.82rem;color:var(--gray)}
.del-meta span{background:rgba(255,255,255,.06);border-radius:20px;padding:4px 12px}

</style>

<div class="sel-wrap">
  <div class="sel-header">
    <div class="sel-title">
      <i class="fas fa-boxes" style="color:var(--gold)"></i> Kòmann Kliyan Yo
    </div>
    <span style="background:rgba(201,168,76,.15);color:var(--gold);border-radius:20px;padding:4px 14px;font-size:.82rem;font-weight:700">
      <?= count($orders) ?> kòmann
    </span>
  </div>

  <!-- Filtre -->
  <div class="filter-tabs">
    <?php
    $tabs = [''=> 'Tout','PENDING'=>'Annatant','PROCESSING'=>'Ap trete',
             'SHIPPED'=>'Ekspedye','DELIVERED'=>'Livre','CANCELLED'=>'Anile'];
    foreach ($tabs as $v => $l): ?>
    <a href="?status=<?= $v ?>" class="filter-tab <?= $filterStatus===$v?'active':'' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($orders)): ?>
  <div class="empty-state">
    <span class="empty-icon">📭</span>
    Ou pa gen kòmann <?= $filterStatus ? 'nan kategori sa a' : 'ankò' ?>.
  </div>
  <?php else: ?>

  <div class="orders-grid">
  <?php foreach ($orders as $o):
    $color  = $statusColors[$o['status']] ?? '#888';
    $label  = $statusLabels[$o['status']] ?? $o['status'];
    $thumbs = $orderThumbs[$o['id']] ?? [];
    $ref    = htmlspecialchars($o['order_number'] ?? '#'.strtoupper(substr($o['id'],0,8)));
  ?>
  <div class="order-card" id="card-<?= $o['id'] ?>">

    <!-- ── Tèt kart (klikab pou ouvri) ── -->
    <div class="oc-head" onclick="toggleCard('<?= $o['id'] ?>')">

      <!-- Thumbs imaj pwodui -->
      <div class="thumbs-row">
        <?php
        $shown = 0;
        foreach ($thumbs as $t):
          if ($shown >= 3) break;
          $img = firstImg($t['images'] ?? '[]');
          $src = $img ? (str_starts_with($img,'http') ? $img : SITE_URL.'/uploads/'.$img) : SITE_URL.'/assets/img/no-img.png';
        ?>
        <img class="thumb" src="<?= htmlspecialchars($src) ?>" alt=""
             onerror="this.src='<?= SITE_URL ?>/assets/img/no-img.png'">
        <?php $shown++; endforeach; ?>
        <?php if (count($thumbs) > 3): ?>
        <div class="thumb-more">+<?= count($thumbs)-3 ?></div>
        <?php endif; ?>
      </div>

      <!-- Referans + kliyan -->
      <div class="oc-ref">
        <div style="font-weight:800;font-size:.92rem;color:var(--gold)"><?= $ref ?></div>
        <div style="font-size:.82rem;color:var(--text);margin-top:1px"><?= htmlspecialchars($o['client_name']) ?></div>
        <div style="font-size:.74rem;color:var(--gray)"><?= htmlspecialchars($o['client_email']) ?></div>
      </div>

      <!-- Détay rapide -->
      <div style="text-align:center">
        <div style="font-size:.72rem;color:var(--gray);margin-bottom:3px">
          <?= (int)$o['nb_produits'] ?> pwodui · <?= (int)$o['total_qty'] ?> atik
        </div>
        <div style="font-weight:800;color:var(--gold)"><?= formatPrice($o['total']) ?></div>
      </div>

      <!-- Status badge -->
      <div>
        <span class="s-badge" style="background:<?= $color ?>22;color:<?= $color ?>">
          <?= $label ?>
        </span>
        <div style="font-size:.72rem;color:var(--gray);margin-top:5px;text-align:center">
          <?= date('d/m/Y', strtotime($o['created_at'])) ?>
        </div>
      </div>

      <!-- Flèch ekspansyon -->
      <div class="expand-arrow"><i class="fas fa-chevron-down"></i></div>
    </div>

    <!-- ── Kò kart (détay) — cache pa default ── -->
    <div class="oc-body" id="body-<?= $o['id'] ?>">
      <div class="oc-divider"></div>

      <!-- ① Infos kliyan + adrès -->
      <div class="client-info-placeholder" data-order="<?= $o['id'] ?>">
        <!-- Chaje via JS lè ouvri -->
        <div class="loader-txt" style="padding:16px">
          <i class="fas fa-spinner fa-spin"></i> Chajman détay…
        </div>
      </div>

      <!-- ② Liste pwodui ak imaj -->
      <div class="prd-list-placeholder" data-order="<?= $o['id'] ?>"></div>

      <!-- ③ Total -->
      <div class="order-total-row">
        <span style="font-size:.85rem;color:var(--gray)">
          Pèman: <strong style="color:var(--text)"><?= htmlspecialchars($o['payment_method']) ?></strong>
          &nbsp;·&nbsp;
          <span style="color:<?= $o['payment_status']==='PAID'?'#4caf7d':'#c9a84c' ?>"><?= $o['payment_status'] ?></span>
        </span>
        <span style="font-size:1.1rem;font-weight:800;color:var(--gold)"><?= formatPrice($o['total']) ?></span>
      </div>
    </div>

    <!-- ── Barre aksyon ── -->
    <div class="actions-bar">
      <label style="font-size:.78rem;color:var(--gray);margin-right:2px">Statut:</label>
      <select class="status-sel" onchange="changeStatus('<?= $o['id'] ?>', this)">
        <?php foreach ($statusLabels as $sv => $sl): ?>
        <option value="<?= $sv ?>" <?= $o['status']===$sv?'selected':'' ?>><?= $sl ?></option>
        <?php endforeach; ?>
      </select>

      <button class="btn-action btn-chat"
              onclick="openChat('<?= $o['id'] ?>', '<?= $ref ?>')">
        💬 Admin<?php if ((int)$o['unread'] > 0): ?><span class="unread-dot"></span><?php endif; ?>
      </button>

      <?php if (!in_array($o['status'], ['DELIVERED','CANCELLED'])): ?>
      <button class="btn-action btn-deliver"
              onclick="openDeliveryModal('<?= $o['id'] ?>', '<?= $ref ?>')">
        📷 Konfime Livrezon
      </button>
      <?php endif; ?>

      <?php if ($o['status'] === 'DELIVERED'): ?>
      <button class="btn-action btn-history"
              onclick="openHistoryModal('<?= $o['id'] ?>', '<?= $ref ?>')">
        🗂️ Istwa Livrezon
      </button>
      <?php endif; ?>

      <?php if (!in_array($o['status'], ['DELIVERED','CANCELLED']) && $deliveryAgentsList): ?>
        <?php $curAssign = $orderDeliveryMap[$o['id']] ?? null; ?>
        <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" style="display:inline-flex;gap:6px;align-items:center">
          <input type="hidden" name="action" value="assign_agent">
          <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
          <select name="agent_id" class="status-sel" style="max-width:170px" required>
            <option value="">🧑‍✈️ Asiyen Ajan...</option>
            <?php foreach ($deliveryAgentsList as $ag): ?>
            <option value="<?= $ag['id'] ?>" <?= ($curAssign && $curAssign['agent_id']===$ag['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($ag['first_name'].' '.$ag['last_name'].' ('.$ag['agent_code'].')') ?>
            </option>
            <?php endforeach; ?>
          </select>
          <button class="btn-action" type="submit">📌 Asiyen</button>
        </form>
        <?php if ($curAssign): ?>
          <span style="font-size:.72rem;color:var(--gray)">
            Statut Livrezon: <strong><?= htmlspecialchars($curAssign['status']) ?></strong>
          </span>
        <?php endif; ?>
      <?php endif; ?>

      <div style="margin-left:auto;font-size:.76rem;color:var(--gray)">
        <i class="fas fa-clock"></i>
        <?= date('d/m/Y H:i', strtotime($o['created_at'])) ?>
      </div>
    </div>

  </div>
  <?php endforeach; ?>
  </div>

  <?php endif; ?>
</div>

<!-- ════ MODAL CHAT ADMIN ════════════════════════════════════ -->
<div class="m-overlay" id="mo-chat">
  <div class="m-box">
    <div class="m-head">
      <div class="m-title" id="chat-title">💬 Kontakte Admin</div>
      <button class="m-close" onclick="closeModal('mo-chat')">✕</button>
    </div>
    <div class="m-body" style="display:flex;flex-direction:column">
      <div class="chat-scroll" id="chat-scroll"><div class="loader-txt">Chajman…</div></div>
      <div class="chat-footer">
        <textarea class="chat-input" id="chat-input" rows="2"
          placeholder="Ekri mesaj ou bay admin… (Ctrl+Enter pou voye)"></textarea>
        <button class="btn-send" id="btn-send" onclick="sendMsg()">➤ Voye</button>
      </div>
    </div>
  </div>
</div>

<!-- ════ MODAL KONFIME LIVREZON (KAMERA) ════════════════════ -->
<div class="m-overlay" id="mo-deliver">
  <div class="m-box">
    <div class="m-head">
      <div class="m-title" id="deliver-title">📷 Konfime Livrezon</div>
      <button class="m-close" onclick="closeDeliveryModal()">✕</button>
    </div>
    <div class="m-body">
      <p style="font-size:.85rem;color:var(--gray);margin-bottom:16px">
        Pran yon foto kòmand lan nan men moun ki resevwa l la pou konfime livrezon an.
      </p>

      <!-- Bouton ouvri kamera -->
      <div id="cam-btn-wrap">
        <button class="btn-camera-lg" onclick="startCamera()">
          <span style="font-size:1.4rem">📷</span>
          Louvri Kamera
        </button>
        <div style="text-align:center;color:var(--gray);font-size:.8rem;margin-bottom:12px">— oswa —</div>
        <label class="btn-camera-lg" style="cursor:pointer">
          <span style="font-size:1.3rem">🖼️</span>
          Chwazi yon Foto nan Galri
          <input type="file" accept="image/*" id="file-input" style="display:none" onchange="onFileSelect(this)">
        </label>
      </div>

      <!-- Vidéo en direct -->
      <div class="cam-video-wrap" id="cam-video-wrap">
        <video id="cam-video" autoplay playsinline muted></video>
        <button class="cam-snap-btn" onclick="snapPhoto()" title="Pran foto">📸</button>
      </div>

      <!-- Prevyou foto -->
      <div class="photo-preview-wrap" id="photo-preview-wrap">
        <img id="photo-preview-img" src="" alt="Prevyou foto">
        <button class="photo-retake" onclick="retakePhoto()">🔄 Repran</button>
      </div>

      <!-- Bouton konfime final -->
      <button class="btn-confirm-delivery" id="btn-confirm-delivery" onclick="submitDelivery()">
        ✅ Konfime Livrezon Lan
      </button>

      <canvas id="cam-canvas" style="display:none"></canvas>
    </div>
  </div>
</div>

<!-- ════ MODAL ISTWA LIVREZON ════════════════════════════════ -->
<div class="m-overlay" id="mo-history">
  <div class="m-box">
    <div class="m-head">
      <div class="m-title" id="history-title">🗂️ Istwa Livrezon</div>
      <button class="m-close" onclick="closeModal('mo-history')">✕</button>
    </div>
    <div class="m-body">
      <div id="history-body"><div class="loader-txt"><i class="fas fa-spinner fa-spin"></i> Chajman…</div></div>
    </div>
  </div>
</div>

<script>
const BASE    = '<?= SITE_URL ?>/seller/orders.php';
const NOIMG   = '<?= SITE_URL ?>/assets/img/no-img.png';
const SITEURL = '<?= SITE_URL ?>';
let activeOrder  = null;
const loadedCards = {}; // mémo: order_id → true si déjà chajé

function esc(s){ return String(s??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function fmtDate(d){ if(!d) return ''; const dt=new Date(d.replace(' ','T')); return dt.toLocaleDateString('fr-FR')+' '+dt.toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}); }
function fmtPrice(n){ return 'HTG ' + parseFloat(n).toLocaleString('fr-FR',{minimumFractionDigits:2}); }
function openModal(id){ document.getElementById(id).classList.add('open'); }
function closeModal(id){ document.getElementById(id).classList.remove('open'); }

document.querySelectorAll('.m-overlay').forEach(el =>
  el.addEventListener('click', e => { if(e.target===el) el.classList.remove('open'); })
);

// ── Toggle kart (ouvri/fèmen) ────────────────────────────────
async function toggleCard(orderId) {
  const card = document.getElementById('card-' + orderId);
  const body = document.getElementById('body-' + orderId);
  const isOpen = card.classList.contains('expanded');

  if (isOpen) {
    card.classList.remove('expanded');
    body.style.display = 'none';
    return;
  }

  card.classList.add('expanded');
  body.style.display = 'block';

  // Chaje kontni si pa encore chajé
  if (!loadedCards[orderId]) {
    await loadCardDetails(orderId);
    loadedCards[orderId] = true;
  }
}

// ── Chaje détay kòmann nan kart ──────────────────────────────
async function loadCardDetails(orderId) {
  const infoPlaceholder = document.querySelector(`.client-info-placeholder[data-order="${orderId}"]`);
  const prdPlaceholder  = document.querySelector(`.prd-list-placeholder[data-order="${orderId}"]`);

  try {
    const r    = await fetch(BASE + '?ajax=items&order_id=' + orderId);
    const data = await r.json();

    if (data.session_expired) {
      infoPlaceholder.innerHTML = `<p style="color:#e05252;padding:8px 0">⏳ Sesyon ou ekspire. <a href="${SITEURL}/backend/auth/login.php" style="color:var(--gold);text-decoration:underline">Rekonekte</a> epi eseye ankò.</p>`;
      return;
    }
    const items = data.items || [];

    if (!items.length) {
      infoPlaceholder.innerHTML = '<p style="color:var(--gray);font-size:.85rem;padding:8px 0">Pa gen atik jwenn.</p>';
      return;
    }

    const f = items[0];

    // ── Infos kliyan ──
    const addrParts = [f.address, f.city, f.department].filter(Boolean);
    infoPlaceholder.innerHTML = `
      <div class="client-grid">
        <div>
          <div class="ci-label">👤 Kliyan</div>
          <div class="ci-val">${esc(f.client_name)}</div>
        </div>
        <div>
          <div class="ci-label">✉️ Imèl</div>
          <div class="ci-val" style="font-size:.78rem;word-break:break-all">${esc(f.client_email)}</div>
        </div>
        <div>
          <div class="ci-label">📞 Telefòn</div>
          <div class="ci-val">${esc(f.client_phone || '—')}</div>
        </div>
        <div>
          <div class="ci-label">📍 Adrès</div>
          <div class="ci-val" style="font-size:.8rem">${esc(addrParts.join(', ') || '—')}</div>
        </div>
        <div>
          <div class="ci-label">💳 Pèman</div>
          <div class="ci-val">${esc(f.payment_method || '—')}</div>
        </div>
        <div>
          <div class="ci-label">📅 Dat</div>
          <div class="ci-val">${fmtDate(f.order_date)}</div>
        </div>
      </div>`;

    // ── Liste pwodui ak imaj ──
    const sColors = {PENDING:'#c9a84c',PROCESSING:'#4285f4',SHIPPED:'#9c27b0',DELIVERED:'#4caf7d',CANCELLED:'#e05252'};

    let prdHtml = '<div class="prd-list">';
    items.forEach(it => {
      let imgs = [];
      try { imgs = JSON.parse(it.images || '[]'); if (!Array.isArray(imgs)) imgs = []; } catch(e){}
      if (!imgs.length && it.images) imgs = [it.images];

      const raw = imgs[0] || '';
      const src = raw
        ? (raw.startsWith('http') ? raw : SITEURL + '/uploads/' + raw)
        : NOIMG;

      const subtotal = (parseFloat(it.price) * parseInt(it.quantity)).toFixed(2);
      const sc = sColors[it.status] || '#888';

      prdHtml += `
        <div class="prd-row">
          <img class="prd-img" src="${esc(src)}" alt="${esc(it.title)}"
               onerror="this.src='${NOIMG}'" loading="lazy">
          <div style="flex:1;min-width:0">
            <div class="prd-name">${esc(it.title)}</div>
            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px">
              ${it.size  ? `<span class="tag" style="background:rgba(59,130,246,.15);color:#93c5fd">📐 ${esc(it.size)}</span>` : ''}
              ${it.color ? `<span class="tag" style="background:rgba(236,72,153,.15);color:#f9a8d4">🎨 ${esc(it.color)}</span>` : ''}
              <span class="tag" style="background:rgba(255,255,255,.07);color:#94a3b8">×${parseInt(it.quantity)}</span>
              <span style="background:${sc}22;color:${sc};border-radius:20px;padding:2px 8px;font-size:.7rem;font-weight:700">${esc(it.status)}</span>
            </div>
          </div>
          <div class="prd-price-col">
            <div class="prd-subtotal">${fmtPrice(subtotal)}</div>
            <div class="prd-unit">${fmtPrice(it.price)} × ${parseInt(it.quantity)}</div>
          </div>
        </div>`;
    });
    prdHtml += '</div>';
    prdPlaceholder.innerHTML = prdHtml;

  } catch(err) {
    infoPlaceholder.innerHTML = `<p style="color:#e05252;padding:8px 0">Erè chajman: ${esc(err.message)}</p>`;
  }
}

// ── Chat Admin ───────────────────────────────────────────────
async function openChat(orderId, ref) {
  activeOrder = orderId;
  document.getElementById('chat-title').textContent = '💬 Admin — ' + ref;
  document.getElementById('chat-input').value = '';
  document.getElementById('chat-scroll').innerHTML = '<div class="loader-txt">Chajman…</div>';
  openModal('mo-chat');
  await loadMsgs();
}

async function loadMsgs() {
  if (!activeOrder) return;
  const r    = await fetch(BASE + '?ajax=messages&order_id=' + activeOrder);
  const data = await r.json();
  const msgs = data.messages || [];
  const wrap = document.getElementById('chat-scroll');

  if (!msgs.length) {
    wrap.innerHTML = '<div class="empty-state" style="padding:20px"><span class="empty-icon">💬</span>Kòmanse konvèsasyon ak admin an.</div>';
    return;
  }

  wrap.innerHTML = msgs.map(m => {
    const isSel = m.sender_type === 'seller';
    return `<div style="display:flex;flex-direction:column;align-items:${isSel?'flex-end':'flex-start'}">
      <div class="b-who">${esc(m.sender_name)}</div>
      <div class="bubble ${isSel?'b-seller':'b-admin'}">
        ${esc(m.message)}
        <div class="b-time">${fmtDate(m.created_at)}</div>
      </div>
    </div>`;
  }).join('');
  wrap.scrollTop = wrap.scrollHeight;
}

async function sendMsg() {
  const input = document.getElementById('chat-input');
  const btn   = document.getElementById('btn-send');
  const msg   = input.value.trim();
  if (!msg || !activeOrder) return;
  btn.disabled = true; btn.textContent = '…';
  const fd = new FormData();
  fd.append('order_id', activeOrder);
  fd.append('message',  msg);
  const r    = await fetch(BASE + '?ajax=send', {method:'POST', body:fd});
  const data = await r.json();
  if (data.success) { input.value = ''; await loadMsgs(); }
  else alert('Erè: ' + (data.error || 'Mesaj pa voye.'));
  btn.disabled = false; btn.textContent = '➤ Voye';
}

document.getElementById('chat-input').addEventListener('keydown', e => {
  if (e.ctrlKey && e.key === 'Enter') sendMsg();
});

// ── Chanje statut ────────────────────────────────────────────
async function changeStatus(orderId, sel) {
  const fd = new FormData();
  fd.append('order_id', orderId);
  fd.append('status',   sel.value);
  const r    = await fetch(BASE + '?ajax=status', {method:'POST', body:fd});
  const data = await r.json();
  if (!data.success) { alert('Erè statut'); location.reload(); }
  else {
    // Update badge nan kart la san rechaje paj
    const sColors = {PENDING:'#c9a84c',PROCESSING:'#4285f4',SHIPPED:'#9c27b0',DELIVERED:'#4caf7d',CANCELLED:'#e05252'};
    const sLabels = {PENDING:'Annatant',PROCESSING:'Ap trete',SHIPPED:'Ekspedye',DELIVERED:'Livre',CANCELLED:'Anile'};
    const card  = document.getElementById('card-' + orderId);
    const badge = card.querySelector('.s-badge');
    if (badge) {
      const c = sColors[sel.value] || '#888';
      badge.style.background = c + '22';
      badge.style.color      = c;
      badge.textContent      = sLabels[sel.value] || sel.value;
    }
    // Si statut SHIPPED → montre bouton livrezon, kache istwa
    const actBar = card.querySelector('.actions-bar');
    if (actBar) {
      const oldDeliver = actBar.querySelector('.btn-deliver');
      const oldHistory = actBar.querySelector('.btn-history');
      if (oldDeliver) oldDeliver.remove();
      if (oldHistory) oldHistory.remove();
      if (sel.value === 'SHIPPED' || (sel.value !== 'DELIVERED' && sel.value !== 'CANCELLED')) {
        const btn = document.createElement('button');
        btn.className = 'btn-action btn-deliver';
        btn.innerHTML = '📷 Konfime Livrezon';
        btn.onclick = () => openDeliveryModal(orderId, orderId);
        actBar.insertBefore(btn, actBar.querySelector('div[style*="margin-left:auto"]'));
      }
    }
  }
}

// ══════════════════════════════════════════════════════════
//  DELIVERY CONFIRMATION — CAMERA
// ══════════════════════════════════════════════════════════
let deliveryOrderId = null;
let camStream       = null;
let capturedPhoto   = null; // base64 data URL

function openDeliveryModal(orderId, ref) {
  deliveryOrderId = orderId;
  document.getElementById('deliver-title').textContent = '📷 Livrezon — ' + ref;
  capturedPhoto = null;
  resetCameraUI();
  openModal('mo-deliver');
}

function closeDeliveryModal() {
  stopCamera();
  closeModal('mo-deliver');
}

function resetCameraUI() {
  document.getElementById('cam-btn-wrap').style.display    = 'block';
  document.getElementById('cam-video-wrap').style.display  = 'none';
  document.getElementById('photo-preview-wrap').style.display = 'none';
  document.getElementById('btn-confirm-delivery').style.display = 'none';
  document.getElementById('photo-preview-img').src = '';
  document.getElementById('file-input').value = '';
}

async function startCamera() {
  try {
    camStream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'environment', width:{ideal:1280}, height:{ideal:720} },
      audio: false
    });
    const vid = document.getElementById('cam-video');
    vid.srcObject = camStream;
    document.getElementById('cam-btn-wrap').style.display    = 'none';
    document.getElementById('cam-video-wrap').style.display  = 'block';
  } catch(e) {
    alert('Pa kapab louvri kamera: ' + e.message + '\nEseye chwazi yon foto nan galri.');
  }
}

function stopCamera() {
  if (camStream) { camStream.getTracks().forEach(t => t.stop()); camStream = null; }
}

function snapPhoto() {
  const vid    = document.getElementById('cam-video');
  const canvas = document.getElementById('cam-canvas');
  canvas.width  = vid.videoWidth  || 1280;
  canvas.height = vid.videoHeight || 720;
  canvas.getContext('2d').drawImage(vid, 0, 0);
  capturedPhoto = canvas.toDataURL('image/jpeg', 0.85);
  stopCamera();
  showPreview(capturedPhoto);
}

function onFileSelect(input) {
  const file = input.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = e => {
    capturedPhoto = e.target.result;
    showPreview(capturedPhoto);
  };
  reader.readAsDataURL(file);
}

function showPreview(src) {
  document.getElementById('cam-btn-wrap').style.display    = 'none';
  document.getElementById('cam-video-wrap').style.display  = 'none';
  document.getElementById('photo-preview-img').src         = src;
  document.getElementById('photo-preview-wrap').style.display = 'block';
  document.getElementById('btn-confirm-delivery').style.display = 'block';
}

function retakePhoto() {
  capturedPhoto = null;
  stopCamera();
  resetCameraUI();
}

async function submitDelivery() {
  if (!capturedPhoto || !deliveryOrderId) return;
  const btn = document.getElementById('btn-confirm-delivery');
  btn.disabled = true;
  btn.textContent = '⏳ Ap voye…';
  try {
    const fd = new FormData();
    fd.append('order_id', deliveryOrderId);
    fd.append('photo',    capturedPhoto);
    const r    = await fetch(BASE + '?ajax=confirm_delivery', {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) {
      closeDeliveryModal();
      // Mete ajou badge + bouton nan kart
      const card = document.getElementById('card-' + deliveryOrderId);
      if (card) {
        const badge = card.querySelector('.s-badge');
        if (badge) { badge.style.background='#4caf7d22'; badge.style.color='#4caf7d'; badge.textContent='Livre'; }
        const actBar = card.querySelector('.actions-bar');
        if (actBar) {
          const oldDeliver = actBar.querySelector('.btn-deliver');
          if (oldDeliver) oldDeliver.remove();
          const sel = actBar.querySelector('.status-sel');
          if (sel) sel.value = 'DELIVERED';
          // Ajoute bouton istwa
          const histBtn = document.createElement('button');
          histBtn.className = 'btn-action btn-history';
          histBtn.innerHTML = '🗂️ Istwa Livrezon';
          histBtn.onclick   = () => openHistoryModal(deliveryOrderId, '');
          actBar.insertBefore(histBtn, actBar.querySelector('div[style*="margin-left:auto"]'));
        }
      }
      // Notifye nan UI
      const toast = document.createElement('div');
      toast.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#4caf7d;color:#fff;border-radius:10px;padding:12px 24px;font-weight:700;z-index:9999;box-shadow:0 4px 20px rgba(0,0,0,.4)';
      toast.textContent = '✅ Livrezon konfime avèk foto!';
      document.body.appendChild(toast);
      setTimeout(() => toast.remove(), 3500);
    } else {
      alert('Erè: ' + (data.error || 'Pa kapab konfime.'));
      btn.disabled = false; btn.textContent = '✅ Konfime Livrezon Lan';
    }
  } catch(e) {
    alert('Erè rezo: ' + e.message);
    btn.disabled = false; btn.textContent = '✅ Konfime Livrezon Lan';
  }
}

// ══════════════════════════════════════════════════════════
//  ISTWA LIVREZON (modal pou voir foto + info)
// ══════════════════════════════════════════════════════════
async function openHistoryModal(orderId, ref) {
  document.getElementById('history-title').textContent = '🗂️ Istwa — ' + (ref || orderId);
  document.getElementById('history-body').innerHTML = '<div class="loader-txt"><i class="fas fa-spinner fa-spin"></i> Chajman…</div>';
  openModal('mo-history');
  try {
    const r    = await fetch(BASE + '?ajax=delivery_history&order_id=' + orderId);
    const data = await r.json();
    const d    = data.delivery;
    const wrap = document.getElementById('history-body');
    if (!d || !d.delivered_at) {
      wrap.innerHTML = '<div class="empty-state"><span class="empty-icon">📭</span>Pa gen istwa livrezon ankò.</div>';
      return;
    }
    const photoSrc = d.delivery_photo
      ? SITEURL + '/uploads/' + esc(d.delivery_photo)
      : null;
    wrap.innerHTML = `
      <div class="del-history-wrap">
        ${photoSrc
          ? `<img class="del-photo-full" src="${esc(photoSrc)}" alt="Foto livrezon"
                  onerror="this.style.display='none'">`
          : `<div style="background:rgba(255,255,255,.05);border-radius:10px;padding:40px;margin-bottom:14px;color:var(--gray);font-size:.85rem">📷 Pa gen foto anrejistre</div>`
        }
        <div class="del-meta">
          <span>📅 ${d.delivered_at ? fmtDate(d.delivered_at) : '—'}</span>
          ${d.delivered_by_name ? `<span>👤 ${esc(d.delivered_by_name)}</span>` : ''}
          <span style="color:#4caf7d;font-weight:700">✅ Livre</span>
        </div>
        ${photoSrc ? `<a href="${esc(photoSrc)}" target="_blank"
          style="display:inline-block;margin-top:14px;color:var(--gold);font-size:.83rem;text-decoration:none">
          🔍 Wè foto an plen grandè</a>` : ''}
      </div>`;
  } catch(e) {
    document.getElementById('history-body').innerHTML =
      `<p style="color:#e05252;padding:8px 0">Erè chajman: ${esc(e.message)}</p>`;
  }
}
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>