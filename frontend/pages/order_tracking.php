<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();

$db   = getDB();
$user = currentUser();
$oid  = trim($_GET['id'] ?? '');

if (!$oid) { header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit; }

$stmt = $db->prepare("
    SELECT o.*,
           COALESCE(o.ship_full_name,  a.full_name)      AS full_name,
           COALESCE(o.ship_phone,      a.phone)          AS phone,
           COALESCE(o.ship_address,    a.address)        AS address,
           COALESCE(o.ship_city,       a.city)           AS city,
           COALESCE(o.ship_department, a.department)     AS department,
           COALESCE(o.ship_quarter,    a.quarter)        AS quarter,
           COALESCE(o.ship_notes,      a.notes)          AS address_notes,
           COALESCE(o.ship_whatsapp,   a.phone_whatsapp) AS phone_whatsapp
    FROM orders o
    LEFT JOIN addresses a ON o.address_id = a.id
    WHERE o.id = ? AND o.user_id = ?
");
$stmt->execute([$oid, $user['id']]);
$order = $stmt->fetch();

if (!$order) { header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit; }

// Chaje items
$items = $db->prepare("
    SELECT oi.*, p.title, p.images, s.store_name
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    JOIN sellers  s ON oi.seller_id  = s.id
    WHERE oi.order_id = ?
");
$items->execute([$oid]);
$items = $items->fetchAll();

// Estatif tranzisyon
$statusFlow = ['PENDING','PROCESSING','SHIPPED','DELIVERED'];
$statusLabels = [
    'PENDING'    => ['Kreyòl'=>'Kòmann resevwa','icon'=>'fa-clock','color'=>'#c9a84c'],
    'PROCESSING' => ['Kreyòl'=>'Ap prepare','icon'=>'fa-box-open','color'=>'#4285f4'],
    'SHIPPED'    => ['Kreyòl'=>'Ekspedye','icon'=>'fa-truck','color'=>'#9c27b0'],
    'DELIVERED'  => ['Kreyòl'=>'Livré ✓','icon'=>'fa-check-circle','color'=>'#4caf7d'],
    'CANCELLED'  => ['Kreyòl'=>'Anile','icon'=>'fa-times-circle','color'=>'#e05252'],
];

$currentStatus = $order['status'];
$currentIdx    = array_search($currentStatus, $statusFlow);

$pageTitle = 'Suivi Kòmann — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.track-wrap{max-width:860px;margin:32px auto;padding:0 16px}
.track-hero{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:24px;margin-bottom:24px}
.track-num{font-size:1.3rem;font-weight:900;color:var(--gold)}
.track-date{font-size:.82rem;color:var(--gray);margin-top:4px}

/* Timeline */
.timeline{position:relative;margin:32px 0;padding:0 8px}
.timeline-steps{display:flex;justify-content:space-between;align-items:flex-start;position:relative}
.timeline-steps::before{content:'';position:absolute;top:26px;left:0;right:0;height:3px;background:var(--border);z-index:0}
.tl-step{flex:1;text-align:center;position:relative;z-index:1}
.tl-circle{width:52px;height:52px;border-radius:50%;border:3px solid var(--border);display:flex;align-items:center;justify-content:center;margin:0 auto 8px;font-size:1.1rem;background:var(--dark-1);transition:all .3s;position:relative}
.tl-circle.done{background:var(--gold);border-color:var(--gold);color:#1a1a1a}
.tl-circle.active{border-color:var(--gold);color:var(--gold);box-shadow:0 0 0 4px rgba(201,168,76,.2);animation:pulse-track 2s infinite}
.tl-circle.cancelled{background:#e05252;border-color:#e05252;color:#fff}
@keyframes pulse-track{0%,100%{box-shadow:0 0 0 4px rgba(201,168,76,.2)}50%{box-shadow:0 0 0 8px rgba(201,168,76,.08)}}
.tl-label{font-size:.78rem;font-weight:700;color:var(--gray-lt);margin-top:4px;line-height:1.3}
.tl-label.done,.tl-label.active{color:#f0f0f0}
.tl-connector{position:absolute;top:26px;left:50%;right:-50%;height:3px;background:var(--border);z-index:-1;transform:translateY(-50%)}
.tl-connector.done{background:var(--gold)}

/* Progress bar pou SHIPPED */
.shipping-bar{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:16px 20px;margin-bottom:16px}
.shipping-bar .prog-track{height:6px;background:var(--border);border-radius:3px;overflow:hidden;margin:10px 0}
.shipping-bar .prog-fill{height:100%;background:linear-gradient(90deg,var(--gold),#f0d080);border-radius:3px;transition:width 1s}

.track-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;margin-bottom:16px}
.track-card h3{font-size:.95rem;font-weight:700;margin-bottom:14px;display:flex;align-items:center;gap:8px}
.order-item-mini{display:flex;gap:12px;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.05)}
.order-item-mini:last-child{border:none}
.order-item-mini img{width:48px;height:48px;object-fit:cover;border-radius:8px;flex-shrink:0}
.addr-row{display:flex;gap:6px;margin-bottom:6px;font-size:.85rem}
.addr-icon{color:var(--gold);width:18px;flex-shrink:0;margin-top:2px}
.status-badge{display:inline-block;padding:5px 14px;border-radius:20px;font-size:.78rem;font-weight:700;text-transform:uppercase}
.whatsapp-btn{display:inline-flex;align-items:center;gap:6px;background:#25D366;color:#fff;padding:8px 16px;border-radius:8px;font-size:.85rem;font-weight:700;text-decoration:none;transition:opacity .2s}
.whatsapp-btn:hover{opacity:.85}
</style>

<div class="track-wrap">
  <!-- Header -->
  <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" style="color:var(--gray);font-size:.85rem;display:inline-flex;align-items:center;gap:6px;margin-bottom:16px">
    <i class="fas fa-arrow-left"></i> Retounen
  </a>

  <div class="track-hero">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
      <div>
        <div class="track-num">
          <?= htmlspecialchars($order['order_number'] ?? '#'.strtoupper(substr($order['id'],0,8))) ?>
        </div>
        <div class="track-date">
          <i class="fas fa-calendar-alt"></i>
          Kòmande: <?= date('d/m/Y à H:i', strtotime($order['created_at'])) ?>
        </div>
        <?php if ($order['tracking_number']): ?>
        <div style="margin-top:6px;font-size:.82rem;color:var(--gray-lt)">
          <i class="fas fa-barcode" style="color:var(--gold)"></i>
          Tracking: <strong style="color:var(--gold)"><?= htmlspecialchars($order['tracking_number']) ?></strong>
        </div>
        <?php endif; ?>
      </div>
      <div style="text-align:right">
        <div style="font-size:1.4rem;font-weight:900;color:var(--gold)"><?= formatPrice($order['total']) ?></div>
        <div style="font-size:.78rem;color:var(--gray)">
          <?= $order['payment_method'] ?> •
          <span style="color:<?= $order['payment_status']==='PAID'?'#4caf7d':'#c9a84c'?>">
            <?= $order['payment_status'] ?>
          </span>
        </div>
      </div>
    </div>
  </div>

  <!-- TIMELINE -->
  <div class="track-card">
    <h3><i class="fas fa-route" style="color:var(--gold)"></i> Estatif Kòmann</h3>

    <?php if ($currentStatus === 'CANCELLED'): ?>
    <div style="text-align:center;padding:24px;background:rgba(224,82,82,.08);border-radius:10px;border:1px solid rgba(224,82,82,.2)">
      <i class="fas fa-times-circle" style="font-size:2.5rem;color:#e05252;margin-bottom:12px;display:block"></i>
      <div style="font-size:1rem;font-weight:700;color:#e05252">Kòmann Anile</div>
      <?php if ($order['cancellation_reason']): ?>
      <div style="font-size:.83rem;color:var(--gray-lt);margin-top:6px"><?= htmlspecialchars($order['cancellation_reason']) ?></div>
      <?php endif; ?>
    </div>
    <?php else: ?>

    <div class="timeline">
      <div class="timeline-steps">
        <?php foreach ($statusFlow as $i => $s):
          $si = $statusLabels[$s];
          $isDone   = ($currentIdx !== false) && $i < $currentIdx;
          $isActive = ($currentIdx !== false) && $i === $currentIdx;
          $cls = $isDone ? 'done' : ($isActive ? 'active' : '');
        ?>
        <div class="tl-step">
          <div class="tl-circle <?= $cls ?>">
            <i class="fas <?= $si['icon'] ?>"></i>
          </div>
          <div class="tl-label <?= $cls ?>"><?= $si['Kreyòl'] ?></div>
          <?php
          $dates = [
            'PENDING'    => $order['created_at'],
            'PROCESSING' => $order['processing_at'] ?? null,
            'SHIPPED'    => $order['shipped_at'] ?? null,
            'DELIVERED'  => $order['delivered_at'] ?? null,
          ];
          if (($isDone || $isActive) && !empty($dates[$s])): ?>
          <div style="font-size:.68rem;color:var(--gray);margin-top:3px"><?= date('d/m H:i', strtotime($dates[$s])) ?></div>
          <?php endif; ?>
        </div>
        <?php if ($i < count($statusFlow)-1): ?>
        <div style="flex:none;width:0" class="tl-connector <?= $isDone?'done':'' ?>"></div>
        <?php endif; endforeach; ?>
      </div>
    </div>

    <!-- Message selon statut -->
    <?php
    $statusMsgs = [
      'PENDING'    => ['🕐 Kòmann ou resevwa!', "Vandè a pral revize l' pou tou kout.", '#c9a84c'],
      'PROCESSING' => ['📦 Vandè ap prepare!', "Pwodui ou ap anpake. Ou pral resevwa notifikasyon lè l' ekspedye.", '#4285f4'],
      'SHIPPED'    => ['🚚 Nan wout!', "Kòmann ou ekspedye. Estimasyon livrezon: ".($order['delivery_days'] ?? '2-5')." jou travay.", '#9c27b0'],
      'DELIVERED'  => ['✅ Livré!', "Kòmann ou livré sèksè. Mèsi pou konfyans ou!", '#4caf7d'],
    ];
    if (isset($statusMsgs[$currentStatus])):
      $msg = $statusMsgs[$currentStatus];
    ?>
    <div style="background:<?= $msg[2] ?>1a;border:1px solid <?= $msg[2] ?>33;border-radius:10px;padding:14px 16px;margin-top:16px;display:flex;gap:12px">
      <div style="flex:1">
        <div style="font-weight:700;font-size:.95rem;color:<?= $msg[2] ?>"><?= $msg[0] ?></div>
        <div style="font-size:.82rem;color:var(--gray-lt);margin-top:4px"><?= $msg[1] ?></div>
      </div>
    </div>
    <?php endif; endif; ?>
  </div>

  <!-- ITEMS -->
  <div class="track-card">
    <h3><i class="fas fa-shopping-bag" style="color:var(--gold)"></i> Atik nan Kòmann (<?= count($items) ?>)</h3>
    <?php foreach ($items as $it):
      $imgs = json_decode($it['images']??'[]',true);
      if (!is_array($imgs)) $imgs=[];
      $imgSrc = !empty($imgs[0]) ? (str_starts_with($imgs[0],'http')?$imgs[0]:SITE_URL.'/uploads/'.$imgs[0]) : SITE_URL.'/assets/img/no-img.png';
    ?>
    <div class="order-item-mini">
      <img src="<?= htmlspecialchars($imgSrc) ?>" alt="">
      <div style="flex:1">
        <div style="font-size:.88rem;font-weight:600"><?= htmlspecialchars($it['title']) ?></div>
        <div style="font-size:.76rem;color:var(--gray)"><?= htmlspecialchars($it['store_name']) ?></div>
        <div style="display:flex;gap:6px;margin-top:4px;flex-wrap:wrap">
          <?php if (!empty($it['size'])): ?>
          <span style="background:rgba(59,130,246,.15);color:#93c5fd;border-radius:20px;padding:2px 8px;font-size:.7rem">📐 <?= htmlspecialchars($it['size']) ?></span>
          <?php endif; ?>
          <?php if (!empty($it['color'])): ?>
          <span style="background:rgba(236,72,153,.15);color:#f9a8d4;border-radius:20px;padding:2px 8px;font-size:.7rem">🎨 <?= htmlspecialchars($it['color']) ?></span>
          <?php endif; ?>
          <span style="background:rgba(255,255,255,.07);color:#94a3b8;border-radius:20px;padding:2px 8px;font-size:.7rem">×<?= $it['quantity'] ?></span>
        </div>
      </div>
      <div style="font-size:.9rem;font-weight:700;color:var(--gold);align-self:center;white-space:nowrap">
        <?= formatPrice($it['price'] * $it['quantity']) ?>
      </div>
    </div>
    <?php endforeach; ?>

    <div style="border-top:1px solid var(--border);padding-top:14px;margin-top:4px">
      <div style="display:flex;justify-content:space-between;font-size:.85rem;color:var(--gray-lt);margin-bottom:6px">
        <span>Sous-total</span><span><?= formatPrice($order['subtotal'] ?? $order['total']) ?></span>
      </div>
      <?php if (!empty($order['shipping_cost']) && $order['shipping_cost']>0): ?>
      <div style="display:flex;justify-content:space-between;font-size:.85rem;color:var(--gray-lt);margin-bottom:6px">
        <span>Livrezon</span><span><?= formatPrice($order['shipping_cost']) ?></span>
      </div>
      <?php endif; ?>
      <?php if (!empty($order['discount']) && $order['discount']>0): ?>
      <div style="display:flex;justify-content:space-between;font-size:.85rem;color:#4caf7d;margin-bottom:6px">
        <span>Rabè</span><span>-<?= formatPrice($order['discount']) ?></span>
      </div>
      <?php endif; ?>
      <div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:800;color:var(--gold);margin-top:8px">
        <span>Total</span><span><?= formatPrice($order['total']) ?></span>
      </div>
    </div>
  </div>

  <!-- ADRES LIVREZON -->
  <?php if ($order['full_name']): ?>
  <div class="track-card">
    <h3><i class="fas fa-map-marker-alt" style="color:var(--gold)"></i> Adrès Livrezon</h3>
    <div class="addr-row">
      <i class="fas fa-user addr-icon"></i>
      <span><?= htmlspecialchars($order['full_name']) ?></span>
    </div>
    <div class="addr-row">
      <i class="fas fa-map addr-icon"></i>
      <span><?= htmlspecialchars(implode(', ', array_filter([$order['address'], $order['quarter'], $order['city'], $order['department']]))) ?></span>
    </div>
    <?php if ($order['phone']): ?>
    <div class="addr-row">
      <i class="fas fa-phone addr-icon"></i>
      <a href="tel:<?= htmlspecialchars($order['phone']) ?>" style="color:inherit"><?= htmlspecialchars($order['phone']) ?></a>
    </div>
    <?php endif; ?>
    <?php if ($order['address_notes']): ?>
    <div class="addr-row">
      <i class="fas fa-info-circle addr-icon"></i>
      <span style="color:var(--gray-lt);font-size:.83rem"><?= htmlspecialchars($order['address_notes']) ?></span>
    </div>
    <?php endif; ?>
    <?php if ($order['phone_whatsapp']): ?>
    <div style="margin-top:14px">
      <a href="https://wa.me/<?= preg_replace('/\D/','',$order['phone_whatsapp']) ?>?text=Bonjou%2C+m+vle+vérifier+kòmann+<?= urlencode($order['order_number'] ?? $oid) ?>" 
         target="_blank" class="whatsapp-btn">
        <i class="fab fa-whatsapp"></i> Kontakte sou WhatsApp
      </a>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- PHOTO LIVREZON -->
  <?php if (!empty($order['delivery_photo']) && $order['status']==='DELIVERED'): ?>
  <div class="track-card">
    <h3><i class="fas fa-camera" style="color:var(--gold)"></i> Foto Livrezon</h3>
    <img src="<?= SITE_URL ?>/uploads/deliveries/<?= htmlspecialchars($order['delivery_photo']) ?>"
         alt="Foto livrezon" style="width:100%;max-width:400px;border-radius:10px;border:1px solid var(--border)">
    <?php if ($order['delivered_at']): ?>
    <div style="margin-top:8px;font-size:.8rem;color:var(--gray)">
      <i class="fas fa-clock"></i> Livré: <?= date('d/m/Y à H:i', strtotime($order['delivered_at'])) ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- DISPUTE -->
  <?php if ($order['status']==='DELIVERED' && ($order['dispute_status']??'NONE')==='NONE'): ?>
  <div style="text-align:center;margin-top:8px;padding-bottom:32px">
    <form method="POST" action="<?= SITE_URL ?>/customer/frontend/pages/orders.php">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
      <button type="submit" name="open_dispute" class="btn btn-outline btn-sm"
              onclick="return confirm('Ouvri yon dispute pou kòmann sa a?')" style="border-color:#e05252;color:#e05252">
        <i class="fas fa-flag"></i> Signale yon Pwoblèm
      </button>
    </form>
  </div>
  <?php elseif (($order['dispute_status']??'')===  'OPEN'): ?>
  <div style="text-align:center;padding:14px;color:#c9a84c;font-size:.85rem">
    <i class="fas fa-clock"></i> Dispute ouvè — Admin pral kontakte ou
  </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
