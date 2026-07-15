<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Kòmann Mwen — HorizonStore';

$db   = getDB();
$user = currentUser();

// Detay yon kòmann
$viewOrder = null;
if (!empty($_GET['id'])) {
    $s = $db->prepare("SELECT o.*,
                        COALESCE(o.ship_full_name,  a.full_name)  AS full_name,
                        COALESCE(o.ship_phone,      a.phone)      AS phone,
                        COALESCE(o.ship_address,    a.address)    AS address,
                        COALESCE(o.ship_city,       a.city)       AS city,
                        COALESCE(o.ship_department, a.department) AS department
                        FROM orders o LEFT JOIN addresses a ON o.address_id=a.id
                        WHERE o.id=? AND o.user_id=?");
    $s->execute([$_GET['id'], $user['id']]);
    $viewOrder = $s->fetch();
    if ($viewOrder) {
        $items = $db->prepare("SELECT oi.*,p.title,p.images,s.store_name
                                FROM order_items oi
                                JOIN products p ON oi.product_id=p.id
                                JOIN sellers s ON oi.seller_id=s.id
                                WHERE oi.order_id=?");
        $items->execute([$viewOrder['id']]);
        $viewOrder['items'] = $items->fetchAll();
    }
}

// Anile kòmann (sèlman nan 30 premye minit, sèlman PENDING)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    verifyCsrf();
    $oid = $_POST['order_id'] ?? '';
    $stmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");
    $stmt->execute([$oid, $user['id']]);
    $ord = $stmt->fetch();
    if ($ord) {
        $minutesElapsed = (time() - strtotime($ord['created_at'])) / 60;
        if ($ord['status'] !== 'PENDING') {
            setFlash('error', '❌ Ou pa ka anile kòmann sa a — li deja ap trete.');
        } elseif ($minutesElapsed > 30) {
            setFlash('error', '⏰ Tan pou anile kòmann sa a fin pase (30 minit). Kontakte sipò si ou gen pwoblèm.');
        } else {
            $db->prepare("UPDATE orders SET status='CANCELLED', cancelled_at=NOW(), cancel_reason='Kliyan anile' WHERE id=? AND user_id=?")
               ->execute([$oid, $user['id']]);
            // Renmèt stock pou chak pwodui
            $items = $db->prepare("SELECT product_id, quantity FROM order_items WHERE order_id=?");
            $items->execute([$oid]);
            foreach ($items->fetchAll() as $it) {
                $db->prepare("UPDATE products SET stock = stock + ? WHERE id=?")->execute([$it['quantity'], $it['product_id']]);
            }
            setFlash('success', '✅ Kòmann anile ak siksè.');
        }
    } else {
        setFlash('error', '❌ Kòmann pa jwenn.');
    }
    header("Location: " . SITE_URL . "/customer/frontend/pages/orders.php?id=$oid"); exit;
}

// Dispute
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['open_dispute'])) {
    verifyCsrf();
    $oid = $_POST['order_id'] ?? '';
    $db->prepare("UPDATE orders SET dispute_status='OPEN' WHERE id=? AND user_id=?")->execute([$oid, $user['id']]);
    setFlash('info', '⚠️ Dispute ouvè. Admin pral kontakte ou.');
    header("Location: " . SITE_URL . "/customer/frontend/pages/orders.php?id=$oid"); exit;
}

// Lis kòmann yo
$status  = $_GET['status'] ?? '';
$sql     = "SELECT * FROM orders WHERE user_id=?";
$params  = [$user['id']];
if ($status) { $sql .= " AND status=?"; $params[] = $status; }
$sql .= " ORDER BY created_at DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$statusColors = [
    'PENDING'    => '#c9a84c',
    'PROCESSING' => '#4285f4',
    'SHIPPED'    => '#9c27b0',
    'DELIVERED'  => '#4caf7d',
    'CANCELLED'  => '#e05252',
];

include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.orders-wrap{max-width:1000px;margin:32px auto;padding:0 16px}
.order-card{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:20px;margin-bottom:16px;transition:border-color .2s}
.order-card:hover{border-color:var(--gold)}
.order-status{display:inline-block;padding:3px 12px;border-radius:20px;font-size:.75rem;font-weight:700;text-transform:uppercase}
.order-item-row{display:flex;gap:12px;padding:10px 0;border-bottom:1px solid var(--border)}
.order-item-row:last-child{border:none}
.order-item-row img{width:52px;height:52px;object-fit:cover;border-radius:6px}
.filter-tabs{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap}
.filter-tab{padding:6px 16px;border-radius:20px;font-size:.82rem;font-weight:600;border:1.5px solid var(--border);color:var(--gray-lt);text-decoration:none;transition:all .2s}
.filter-tab:hover,.filter-tab.active{border-color:var(--gold);color:var(--gold)}
</style>

<div class="orders-wrap">
  <h2 style="font-size:1.4rem;font-weight:800;margin-bottom:20px">
    <i class="fas fa-box" style="color:var(--gold)"></i> Kòmann Mwen
  </h2>

  <?php if ($viewOrder): ?>
  <!-- ── DETAY KÒMANN ── -->
  <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" style="color:var(--gray);font-size:.85rem;display:inline-block;margin-bottom:16px">
    ← Retounen nan lis
  </a>
  <div class="order-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px">
      <div>
        <div style="font-weight:700;font-size:1rem">Kòmann <?= htmlspecialchars($viewOrder['order_number'] ?? '#'.strtoupper(substr($viewOrder['id'],0,8))) ?></div>
        <div style="font-size:.8rem;color:var(--gray)"><?= date('d/m/Y H:i', strtotime($viewOrder['created_at'])) ?></div>
      </div>
      <span class="order-status" style="background:<?= $statusColors[$viewOrder['status']] ?>22;color:<?= $statusColors[$viewOrder['status']] ?>">
        <?= $viewOrder['status'] ?>
      </span>
    </div>

    <?php foreach ($viewOrder['items'] as $it):
      $imgs = json_decode($it['images'] ?? '[]', true);
      if (!is_array($imgs)) $imgs = [];
      if (empty($imgs) && !empty($it['images'])) $imgs = [$it['images']];
      $rawImg = $imgs[0] ?? '';
      $img = $rawImg ? (str_starts_with($rawImg,'http') ? $rawImg : SITE_URL.'/uploads/'.$rawImg) : ''; ?>
    <div class="order-item-row">
      <img src="<?= $img ?: SITE_URL.'/assets/img/no-img.png' ?>" alt="">
      <div style="flex:1">
        <div style="font-weight:600;font-size:.88rem"><?= htmlspecialchars($it['title']) ?></div>
        <div style="font-size:.78rem;color:var(--gray);margin-bottom:4px"><?= htmlspecialchars($it['store_name']) ?></div>
        <div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:4px">
          <?php if(!empty($it['size'])): ?><span style="background:rgba(59,130,246,.15);color:#93c5fd;border-radius:20px;padding:2px 8px;font-size:.7rem;font-weight:700">📐 <?= htmlspecialchars($it['size']) ?></span><?php endif; ?>
          <?php if(!empty($it['color'])): ?><span style="background:rgba(236,72,153,.15);color:#f9a8d4;border-radius:20px;padding:2px 8px;font-size:.7rem;font-weight:700">🎨 <?= htmlspecialchars($it['color']) ?></span><?php endif; ?>
          <span style="background:rgba(255,255,255,.07);color:#94a3b8;border-radius:20px;padding:2px 8px;font-size:.7rem;font-weight:700">×<?= $it['quantity'] ?></span>
        </div>
        <div style="font-size:.85rem;color:var(--gold)"><?= formatPrice($it['price'] * $it['quantity']) ?></div>
      </div>
      <span class="order-status" style="background:<?= $statusColors[$it['status']] ?>22;color:<?= $statusColors[$it['status']] ?>;align-self:center">
        <?= $it['status'] ?>
      </span>
    </div>
    <?php endforeach; ?>

    <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);display:grid;grid-template-columns:1fr 1fr;gap:16px">
      <div>
        <div style="font-size:.8rem;color:var(--gray);margin-bottom:4px">Adrès livrezon</div>
        <div style="font-size:.88rem"><?= htmlspecialchars($viewOrder['full_name'] ?? '—') ?></div>
        <div style="font-size:.82rem;color:var(--gray)"><?= htmlspecialchars($viewOrder['address'] ?? '') ?>, <?= htmlspecialchars($viewOrder['city'] ?? '') ?></div>
        <div style="font-size:.82rem;color:var(--gray)"><?= htmlspecialchars($viewOrder['department'] ?? '') ?></div>
      </div>
      <div>
        <div style="font-size:.8rem;color:var(--gray);margin-bottom:4px">Pèman</div>
        <div style="font-size:.88rem"><?= htmlspecialchars($viewOrder['payment_method']) ?></div>
        <div style="font-size:.82rem;color:<?= $viewOrder['payment_status']==='PAID'?'#4caf7d':'#c9a84c' ?>"><?= $viewOrder['payment_status'] ?></div>
      </div>
    </div>

    <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
      <div>
        <div style="font-size:.8rem;color:var(--gray)">Total</div>
        <div style="font-size:1.15rem;font-weight:800;color:var(--gold)"><?= formatPrice($viewOrder['total']) ?></div>
      </div>
      <?php
        $minutesSince = (time() - strtotime($viewOrder['created_at'])) / 60;
        $canCancel = $viewOrder['status'] === 'PENDING' && $minutesSince <= 30;
        $minsLeft  = max(0, (int)(30 - $minutesSince));
      ?>
      <?php if ($canCancel): ?>
      <form method="POST" onsubmit="return confirm('Ou sèten ou vle anile kòmann sa a?')">
        <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
        <input type="hidden" name="order_id" value="<?= $viewOrder['id'] ?>">
        <button type="submit" name="cancel_order" class="btn btn-outline btn-sm"
                style="border-color:#e05252;color:#e05252">
          <i class="fas fa-times-circle"></i> Anile Kòmann
          <span style="font-size:.72rem;opacity:.8">(<?= $minsLeft ?> min rete)</span>
        </button>
      </form>
      <?php elseif ($viewOrder['status'] === 'PENDING' && $minutesSince > 30): ?>
      <span style="color:#888;font-size:.8rem"><i class="fas fa-lock"></i> Tan anilasyon fin pase</span>
      <?php endif; ?>
      <?php if ($viewOrder['status']==='DELIVERED' && $viewOrder['dispute_status']==='NONE'): ?>
      <form method="POST">
        <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
        <input type="hidden" name="order_id" value="<?= $viewOrder['id'] ?>">
        <button type="submit" name="open_dispute" class="btn btn-outline btn-sm"
                onclick="return confirm('Ouvri yon dispute pou kòmann sa a?')">
          <i class="fas fa-flag"></i> Signale Pwoblèm
        </button>
      </form>
      <?php elseif ($viewOrder['dispute_status']==='OPEN'): ?>
      <span style="color:#c9a84c;font-size:.85rem"><i class="fas fa-clock"></i> Dispute an atant</span>
      <?php endif; ?>
    </div>
  </div>

  <?php else: ?>
  <!-- ── LIS KÒMANN ── -->
  <div class="filter-tabs">
    <?php
    $tabs = [''=> 'Tout', 'PENDING'=>'Annatant', 'PROCESSING'=>'Ap trete',
             'SHIPPED'=>'Ekspedye', 'DELIVERED'=>'Livre', 'CANCELLED'=>'Anile'];
    foreach ($tabs as $val => $label): ?>
    <a href="?status=<?= $val ?>" class="filter-tab <?= $status===$val?'active':'' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($orders)): ?>
  <div style="text-align:center;padding:60px 20px;color:var(--gray)">
    <i class="fas fa-box-open" style="font-size:3rem;margin-bottom:12px;display:block;color:var(--border)"></i>
    <div style="font-size:1rem;margin-bottom:16px">Ou pa gen kòmann <?= $status ? 'nan kategori sa a' : 'ankò' ?></div>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary btn-sm">Kòmanse Achte</a>
  </div>
  <?php else: ?>
  <?php foreach ($orders as $ord): ?>
  <div class="order-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div>
        <div style="font-weight:700">Kòmann <?= htmlspecialchars($ord['order_number'] ?? '#'.strtoupper(substr($ord['id'],0,8))) ?></div>
        <div style="font-size:.8rem;color:var(--gray)"><?= date('d/m/Y H:i', strtotime($ord['created_at'])) ?></div>
      </div>
      <div style="display:flex;align-items:center;gap:12px">
        <span class="order-status" style="background:<?= $statusColors[$ord['status']] ?>22;color:<?= $statusColors[$ord['status']] ?>">
          <?= $ord['status'] ?>
        </span>
        <div style="font-weight:700;color:var(--gold)"><?= formatPrice($ord['total']) ?></div>
        <a href="?id=<?= $ord['id'] ?>" class="btn btn-outline btn-sm">Detay →</a>
        <a href="<?= SITE_URL ?>/frontend/pages/order_tracking.php?id=<?= $ord['id'] ?>" class="btn btn-outline btn-sm" style="border-color:#9c27b0;color:#9c27b0"><i class="fas fa-truck"></i> Suivi</a>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>