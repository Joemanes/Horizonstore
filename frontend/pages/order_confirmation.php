<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/mailer.php';
requireLogin();

$db   = getDB();
$user = currentUser();

$orderId = $_GET['id'] ?? '';
if (!$orderId) {
    header("Location: " . SITE_URL . "/index.php"); exit;
}

// ── Chaje kòmand lan (verifye ke se kliyan ki pase l) ─────────
$order = $db->prepare("
    SELECT o.*,
           u.name      AS client_nom,
           u.prenom    AS client_prenom,
           u.email     AS client_email,
           u.phone     AS client_phone,
           u.telephone AS client_telephone
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND o.user_id = ?
");
$order->execute([$orderId, $user['id']]);
$order = $order->fetch();

if (!$order) {
    header("Location: " . SITE_URL . "/index.php"); exit;
}

// ── Chaje tout atik nan kòmand lan ────────────────────────────
$items = $db->prepare("
    SELECT oi.*,
           p.title,
           p.images,
           oi.size,
           oi.color,
           oi.quantity,
           oi.price,
           s.store_name
    FROM order_items oi
    JOIN products p  ON oi.product_id = p.id
    JOIN sellers  s  ON oi.seller_id  = s.id
    WHERE oi.order_id = ?
    ORDER BY s.store_name
");
$items->execute([$orderId]);
$items = $items->fetchAll();

// ── Chaje adrès livrezon ──────────────────────────────────────
$address = null;
if ($order['address_id']) {
    $addr = $db->prepare("SELECT * FROM addresses WHERE id = ?");
    $addr->execute([$order['address_id']]);
    $address = $addr->fetch();
}

// ── Kalkile total atik ─────────────────────────────────────────
$totalItems   = 0;
$totalQty     = 0;
foreach ($items as $it) {
    $totalItems += $it['price'] * $it['quantity'];
    $totalQty   += $it['quantity'];
}

// ── Non konplè kliyan ─────────────────────────────────────────
$clientFullName = trim(($order['client_prenom'] ?? '') . ' ' . ($order['client_nom'] ?? ''));
$clientPhone    = $order['client_phone'] ?? $order['client_telephone'] ?? null;

$pageTitle = 'Konfirmasyon — ' . ($order['order_number'] ?? substr($orderId, 0, 8));

// ── Voye imel konfirmasyon (yon sèl fwa) ──────────────────────
if (empty($_SESSION['order_conf_sent_' . $orderId])) {
    $clientEmail = $order['client_email'] ?? '';
    $clientName  = trim(($order['client_prenom'] ?? '') . ' ' . ($order['client_nom'] ?? ''));
    if ($clientEmail && $clientName) {
        sendOrderConfirmEmail($clientEmail, $clientName, $order);
        $_SESSION['order_conf_sent_' . $orderId] = true;
    }
}

include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
/* ─── Wrapper ─── */
.oc-wrap {
    max-width: 720px;
    margin: 40px auto;
    padding: 0 16px 60px;
    font-family: inherit;
}

/* ─── Header banner ─── */
.oc-hero {
    background: linear-gradient(135deg, #0a1a2e 0%, #0f2a4a 50%, #1a3a5f 100%);
    border: 1px solid rgba(201,168,76,.25);
    border-radius: 20px;
    padding: 36px 28px;
    text-align: center;
    margin-bottom: 20px;
    position: relative;
    overflow: hidden;
}
.oc-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background: radial-gradient(circle at 30% 50%, rgba(201,168,76,.08) 0%, transparent 60%);
}
.oc-hero-icon {
    font-size: 3rem;
    margin-bottom: 10px;
    display: block;
}
.oc-hero-title {
    color: #fff;
    font-size: 1.5rem;
    font-weight: 900;
    margin: 0 0 6px;
    letter-spacing: -.3px;
}
.oc-hero-sub {
    color: #8a9bb5;
    font-size: .9rem;
    margin: 0 0 20px;
}
.oc-order-num {
    display: inline-block;
    background: rgba(201,168,76,.12);
    border: 1.5px solid rgba(201,168,76,.4);
    border-radius: 12px;
    padding: 10px 28px;
    color: #c9a84c;
    font-size: 1.25rem;
    font-weight: 900;
    letter-spacing: 1.5px;
}
.oc-order-num small {
    display: block;
    font-size: .7rem;
    color: #8a9bb5;
    font-weight: 600;
    letter-spacing: 0;
    margin-bottom: 2px;
}

/* ─── Cards ─── */
.oc-card {
    background: rgba(255,255,255,.04);
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 14px;
    padding: 20px 22px;
    margin-bottom: 14px;
}
.oc-card-title {
    font-size: .73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .8px;
    color: #6b7a8d;
    margin: 0 0 10px;
    display: flex;
    align-items: center;
    gap: 7px;
}
.oc-value {
    color: #e2e8f0;
    font-size: 1rem;
    font-weight: 600;
    margin: 0;
}

/* ─── Two columns contact ─── */
.oc-grid2 {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
@media(max-width: 480px) { .oc-grid2 { grid-template-columns: 1fr; } }

/* ─── Product list ─── */
.oc-prod-list {
    display: flex;
    flex-direction: column;
    gap: 0;
}
.oc-prod-item {
    display: flex;
    gap: 14px;
    padding: 16px 0;
    border-bottom: 1px solid rgba(255,255,255,.06);
}
.oc-prod-item:last-child { border-bottom: none; }

/* Images column */
.oc-prod-imgs {
    display: flex;
    flex-direction: column;
    gap: 4px;
    flex-shrink: 0;
}
.oc-prod-img {
    width: 64px;
    height: 64px;
    object-fit: cover;
    border-radius: 9px;
    border: 1px solid rgba(255,255,255,.1);
    display: block;
    transition: transform .2s;
    cursor: zoom-in;
}
.oc-prod-img:hover { transform: scale(1.08); }
.oc-no-img {
    width: 64px;
    height: 64px;
    background: #0d1929;
    border-radius: 9px;
    border: 1px solid rgba(255,255,255,.08);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #374151;
    font-size: 1.4rem;
}

/* Product details */
.oc-prod-detail { flex: 1; min-width: 0; }
.oc-prod-name {
    color: #f1f5f9;
    font-size: .95rem;
    font-weight: 700;
    margin: 0 0 4px;
    line-height: 1.35;
}
.oc-prod-store {
    font-size: .75rem;
    color: #6b7a8d;
    margin: 0 0 8px;
}
.oc-prod-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-bottom: 8px;
}
.oc-tag {
    border-radius: 20px;
    padding: 3px 10px;
    font-size: .73rem;
    font-weight: 700;
}
.oc-tag-size  { background: rgba(59,130,246,.15);  color: #93c5fd; }
.oc-tag-color { background: rgba(236,72,153,.15);  color: #f9a8d4; }
.oc-tag-qty   { background: rgba(255,255,255,.07); color: #94a3b8; }
.oc-prod-price {
    color: #c9a84c;
    font-size: .95rem;
    font-weight: 800;
}

/* ─── Pricing table ─── */
.oc-price-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    font-size: .9rem;
    color: #94a3b8;
    border-bottom: 1px solid rgba(255,255,255,.06);
}
.oc-price-row:last-child { border-bottom: none; }
.oc-price-row.total-row {
    padding-top: 14px;
    margin-top: 4px;
    border-top: 1px solid rgba(255,255,255,.12);
}
.oc-price-row.total-row span:first-child {
    color: #fff;
    font-size: 1rem;
    font-weight: 800;
}
.oc-price-row.total-row span:last-child {
    color: #c9a84c;
    font-size: 1.25rem;
    font-weight: 900;
}

/* ─── CTA buttons ─── */
.oc-actions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    flex-wrap: wrap;
}
.oc-btn-primary {
    flex: 1;
    background: linear-gradient(135deg, #c9a84c, #a8870e);
    color: #000;
    border: none;
    border-radius: 10px;
    padding: 13px 24px;
    font-weight: 800;
    font-size: .92rem;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    display: inline-block;
}
.oc-btn-primary:hover { opacity: .88; }
.oc-btn-secondary {
    flex: 1;
    background: rgba(255,255,255,.06);
    color: #94a3b8;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 10px;
    padding: 13px 24px;
    font-weight: 700;
    font-size: .92rem;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    display: inline-block;
}
.oc-btn-secondary:hover { background: rgba(255,255,255,.1); color: #fff; }

/* ─── Status badge ─── */
.oc-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(251,191,36,.12);
    border: 1px solid rgba(251,191,36,.3);
    color: #fbbf24;
    border-radius: 8px;
    padding: 4px 12px;
    font-size: .78rem;
    font-weight: 700;
}
</style>

<div class="oc-wrap">

  <!-- ① NIMEWO KÒMAND + KONFIRMASYON -->
  <div class="oc-hero">
    <span class="oc-hero-icon">✅</span>
    <h1 class="oc-hero-title">Kòmann ou Konfime!</h1>
    <p class="oc-hero-sub">Nou resevwa kòmann ou a. Nou pral prepare l pou livrezon.</p>
    <div class="oc-order-num">
      <small>Nimewo Kòmand</small>
      <?= htmlspecialchars($order['order_number'] ?? 'ORD-' . strtoupper(substr($orderId, 0, 8))) ?>
    </div>
    <div style="margin-top:14px">
      <span class="oc-status">⏳ Estatè: An attente konfirmasyon</span>
    </div>
  </div>

  <!-- ② NOM KONPLÈ KLIYAN -->
  <div class="oc-card">
    <p class="oc-card-title"><i class="fa fa-user"></i> Non Konplè Kliyan</p>
    <p class="oc-value" style="font-size:1.1rem">
      <?= htmlspecialchars($clientFullName ?: ($order['client_nom'] ?? 'N/A')) ?>
    </p>
  </div>

  <!-- ③ PWODUI AK TOUT IMAJ + SIZE + COULEUR + QT -->
  <div class="oc-card">
    <p class="oc-card-title"><i class="fa fa-box"></i> Pwodui Kòmande (<?= $totalQty ?> atik)</p>
    <div class="oc-prod-list">
      <?php foreach ($items as $item):
        $imgs = json_decode($item['images'] ?? '[]', true);
        if (!is_array($imgs)) $imgs = [];
        // Si pa JSON, eseye kòm string dirèk
        if (empty($imgs) && !empty($item['images'])) $imgs = [$item['images']];
      ?>
      <div class="oc-prod-item">

        <!-- Tout imaj pwodui a -->
        <div class="oc-prod-imgs">
          <?php if (!empty($imgs)): ?>
            <?php foreach ($imgs as $imgFile): ?>
              <img class="oc-prod-img"
                   src="<?= SITE_URL ?>/uploads/<?= htmlspecialchars($imgFile) ?>"
                   alt="<?= htmlspecialchars($item['title']) ?>"
                   onerror="this.style.display='none'">
            <?php endforeach; ?>
          <?php else: ?>
            <div class="oc-no-img"><i class="fa fa-image"></i></div>
          <?php endif; ?>
        </div>

        <!-- Detay pwodui -->
        <div class="oc-prod-detail">
          <p class="oc-prod-name"><?= htmlspecialchars($item['title']) ?></p>
          <p class="oc-prod-store">🏪 <?= htmlspecialchars($item['store_name']) ?></p>
          <div class="oc-prod-tags">
            <?php if (!empty($item['size'])): ?>
              <span class="oc-tag oc-tag-size">📐 Size: <?= htmlspecialchars($item['size']) ?></span>
            <?php endif; ?>
            <?php if (!empty($item['color'])): ?>
              <span class="oc-tag oc-tag-color">🎨 Koulè: <?= htmlspecialchars($item['color']) ?></span>
            <?php endif; ?>
            <span class="oc-tag oc-tag-qty">🔢 Qté: <?= (int)$item['quantity'] ?></span>
          </div>
          <p class="oc-prod-price">
            <?= formatPrice($item['price'] * $item['quantity']) ?>
            <span style="color:#6b7a8d;font-size:.8rem;font-weight:400">
              (<?= formatPrice($item['price']) ?> × <?= (int)$item['quantity'] ?>)
            </span>
          </p>
        </div>

      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ④⑤ TELEFÒN AK EMAIL -->
  <div class="oc-grid2">
    <div class="oc-card">
      <p class="oc-card-title"><i class="fa fa-phone"></i> Nimewo Telefòn</p>
      <p class="oc-value">
        <?= htmlspecialchars($clientPhone ?? 'Pa bay') ?>
      </p>
    </div>
    <div class="oc-card">
      <p class="oc-card-title"><i class="fa fa-envelope"></i> Adrès Email</p>
      <p class="oc-value" style="font-size:.9rem;word-break:break-all">
        <?= htmlspecialchars($order['client_email'] ?? '') ?>
      </p>
    </div>
  </div>

  <!-- ⑥ ADRÈS LIVREZON -->
  <div class="oc-card">
    <p class="oc-card-title"><i class="fa fa-map-marker-alt"></i> Adrès Livrezon</p>
    <?php if ($address): ?>
      <p class="oc-value" style="line-height:1.7">
        <strong><?= htmlspecialchars($address['full_name']) ?></strong><br>
        <?= htmlspecialchars($address['address']) ?><br>
        <?= htmlspecialchars($address['city']) ?>
        <?php if (!empty($address['department'])): ?>
          , <?= htmlspecialchars($address['department']) ?>
        <?php endif; ?><br>
        <span style="color:#8a9bb5"><?= htmlspecialchars($address['phone']) ?></span>
      </p>
    <?php else: ?>
      <p style="color:#f87171;margin:0;font-size:.9rem">⚠️ Okenn adrès chwazi</p>
    <?php endif; ?>
  </div>

  <!-- ⑦⑧ TOTAL ATIK + TOTAL PRIX + LIVREZON -->
  <div class="oc-card">
    <p class="oc-card-title"><i class="fa fa-receipt"></i> Rezime Pri</p>

    <!-- Liy pou chak pwodui -->
    <?php foreach ($items as $it): ?>
    <div class="oc-price-row">
      <span style="color:#cbd5e1;max-width:60%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
        <?= htmlspecialchars($it['title']) ?>
        <span style="color:#6b7a8d"> ×<?= $it['quantity'] ?></span>
      </span>
      <span style="color:#fff;font-weight:600"><?= formatPrice($it['price'] * $it['quantity']) ?></span>
    </div>
    <?php endforeach; ?>

    <!-- Sou-total -->
    <div class="oc-price-row" style="margin-top:6px;border-top:1px solid rgba(255,255,255,.08);padding-top:10px">
      <span>Total atik (<?= $totalQty ?>)</span>
      <span style="color:#fff;font-weight:600"><?= formatPrice($totalItems) ?></span>
    </div>

    <!-- Frè livrezon -->
    <div class="oc-price-row">
      <span>Frè livrezon</span>
      <span style="color:#fff;font-weight:600"><?= formatPrice((float)($order['shipping_cost'] ?? 0)) ?></span>
    </div>

    <!-- Rediksyon koupon -->
    <?php if (($order['discount'] ?? 0) > 0): ?>
    <div class="oc-price-row" style="color:#4ade80">
      <span>🎟️ Rediksyon koupon</span>
      <span style="color:#4ade80;font-weight:700">-<?= formatPrice((float)$order['discount']) ?></span>
    </div>
    <?php endif; ?>

    <!-- TOTAL FINAL -->
    <div class="oc-price-row total-row">
      <span>TOTAL</span>
      <span><?= formatPrice((float)$order['total']) ?></span>
    </div>
  </div>

  <!-- BOUTON AKSYON -->
  <div class="oc-actions">
    <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" class="oc-btn-secondary">
      <i class="fa fa-list"></i> Wè tout kòmann mwen
    </a>
    <a href="<?= SITE_URL ?>/index.php" class="oc-btn-primary">
      🛍️ Kontinye Achte
    </a>
  </div>

</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>