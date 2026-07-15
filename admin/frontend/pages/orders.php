<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
requireAdmin();

$db   = getDB();
$user = currentUser();
$adminName     = trim(($user['prenom'] ?? '') . ' ' . ($user['name'] ?? ''));
$adminInitials = strtoupper(substr($user['prenom'] ?? 'A', 0, 1) . substr($user['name'] ?? 'D', 0, 1));

function logAdmin(string $action, string $targetType, string $targetId, string $details = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $action, $targetType, $targetId, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}
function H(float $n): string { return 'HTG ' . number_format($n, 0, '.', ','); }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
function ts($dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60) return "il y a {$d}s";
    if ($d < 3600) return "il y a " . round($d/60) . "min";
    if ($d < 86400) return "il y a " . round($d/3600) . "h";
    return date('d/m/Y', strtotime($dt));
}

$flash = '';

// ── Trètman POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $oid    = $_POST['order_id'] ?? '';
        $status = $_POST['status']   ?? '';
        $valid  = ['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'];
        if ($oid && in_array($status, $valid)) {
            $db->prepare("UPDATE orders SET status=?, updated_at=NOW() WHERE id=?")->execute([$status, $oid]);
            // Notifye kliyan
            $ord = $db->prepare("SELECT user_id, order_number, total FROM orders WHERE id=?");
            $ord->execute([$oid]); $ord = $ord->fetch();
            if ($ord) {
                $icons = ['PROCESSING'=>'⚙️','SHIPPED'=>'🚚','DELIVERED'=>'✅','CANCELLED'=>'❌'];
                $msgs  = ['PROCESSING'=>'An tren de trete','SHIPPED'=>'Voye — alawout!','DELIVERED'=>'Livre — jwi acha ou!','CANCELLED'=>'Anile'];
                $ico = $icons[$status] ?? '📦';
                $msg = $msgs[$status] ?? $status;
                sendNotification('ORDER_STATUS', "$ico Kòmand #{$ord['order_number']}", $msg, $ord['user_id']);
                if ($status === 'DELIVERED') {
                    awardLoyaltyPoints($ord['user_id'], (int)round($ord['total']),
                        '🛒 Acha: Kòmand #' . $ord['order_number'], 'order_' . $oid);
                }
            }
            logAdmin('ORDER_STATUS', 'order', $oid, "Nouvo statut: $status");
            $flash = "✅ Statut mete ajou → $status";
        }
    }

    if ($action === 'update_payment') {
        $oid = $_POST['order_id'] ?? '';
        $ps  = $_POST['payment_status'] ?? '';
        $valid = ['PENDING','PAID','FAILED','REFUNDED'];
        if ($oid && in_array($ps, $valid)) {
            $db->prepare("UPDATE orders SET payment_status=?, updated_at=NOW() WHERE id=?")->execute([$ps, $oid]);
            if ($ps === 'PAID') {
                $db->prepare("UPDATE orders SET status='PROCESSING' WHERE id=? AND status='PENDING'")->execute([$oid]);
                // ── Krede pòtfèy vandè yo + HS komisyon ─────────────────
                $ordRow = $db->prepare("SELECT * FROM orders WHERE id=?");
                $ordRow->execute([$oid]); $ordRow = $ordRow->fetch();
                if ($ordRow) creditSellersForOrder($db, $ordRow, 'MANUAL');
            }
            logAdmin('ORDER_PAYMENT', 'order', $oid, "Pèman: $ps");
            $flash = "✅ Pèman mete ajou → $ps";
        }
    }

    if ($action === 'add_tracking') {
        $oid = $_POST['order_id']        ?? '';
        $trk = trim($_POST['tracking']   ?? '');
        if ($oid && $trk) {
            $db->prepare("UPDATE orders SET tracking_number=?, status='SHIPPED', updated_at=NOW() WHERE id=?")->execute([$trk, $oid]);
            $ord = $db->prepare("SELECT user_id, order_number FROM orders WHERE id=?");
            $ord->execute([$oid]); $ord = $ord->fetch();
            if ($ord) sendNotification('ORDER_STATUS', "🚚 Kòmand voye!", "Nimewo swivi: $trk", $ord['user_id']);
            logAdmin('ORDER_TRACKING', 'order', $oid, "Swivi: $trk");
            $flash = "✅ Nimewo swivi ajoute";
        }
    }

    if ($action === 'cancel_order') {
        $oid    = $_POST['order_id'] ?? '';
        $reason = trim($_POST['reason'] ?? 'Anile pa admin');
        if ($oid) {
            $db->prepare("UPDATE orders SET status='CANCELLED', updated_at=NOW() WHERE id=?")->execute([$oid]);
            $ord = $db->prepare("SELECT user_id, order_number FROM orders WHERE id=?");
            $ord->execute([$oid]); $ord = $ord->fetch();
            if ($ord) sendNotification('ORDER_STATUS', "❌ Kòmand anile", "Rezon: $reason", $ord['user_id']);
            logAdmin('ORDER_CANCEL', 'order', $oid, "Rezon: $reason");
            $flash = "Kòmand anile.";
        }
    }

    header("Location: orders.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Filtre ────────────────────────────────────────────────────
$statusFilter  = $_GET['status']  ?? '';
$payFilter     = $_GET['pay']     ?? '';
$searchQ       = trim($_GET['q']  ?? '');
$dateFrom      = $_GET['from']    ?? '';
$dateTo        = $_GET['to']      ?? '';
$page          = max(1, intval($_GET['page'] ?? 1));
$perPage       = 25;
$offset        = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];

if ($statusFilter) { $where[] = "o.status = ?";         $params[] = $statusFilter; }
if ($payFilter)    { $where[] = "o.payment_status = ?"; $params[] = $payFilter; }
if ($searchQ) {
    $n = "%$searchQ%";
    $where[]  = "(o.id LIKE ? OR o.order_number LIKE ? OR u.name LIKE ? OR u.prenom LIKE ? OR u.email LIKE ?)";
    $params   = array_merge($params, [$n, $n, $n, $n, $n]);
}
if ($dateFrom) { $where[] = "DATE(o.created_at) >= ?"; $params[] = $dateFrom; }
if ($dateTo)   { $where[] = "DATE(o.created_at) <= ?"; $params[] = $dateTo; }

$whereSQL = implode(' AND ', $where);

// Statistik
$stats = [];
try {
    $stats = $db->query("SELECT
        COUNT(*) AS total,
        SUM(total) AS revenue,
        SUM(CASE WHEN status='PENDING' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status='PROCESSING' THEN 1 ELSE 0 END) AS processing,
        SUM(CASE WHEN status='SHIPPED' THEN 1 ELSE 0 END) AS shipped,
        SUM(CASE WHEN status='DELIVERED' THEN 1 ELSE 0 END) AS delivered,
        SUM(CASE WHEN status='CANCELLED' THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN payment_status='PENDING' THEN 1 ELSE 0 END) AS pay_pending,
        SUM(CASE WHEN payment_status='PAID' THEN 1 ELSE 0 END) AS pay_paid
    FROM orders")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) { $stats = []; }

// Konte total pou paginasyon
$total = 0;
try {
    $cs = $db->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $whereSQL");
    $cs->execute($params); $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}

$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Kòmand yo
$orders = [];
try {
    $st = $db->prepare("
        SELECT o.*,
               CONCAT(COALESCE(u.prenom,''),' ',u.name) AS client_name,
               u.email AS client_email, u.telephone AS client_tel,
               a.city AS addr_city, a.department AS addr_dept,
               COALESCE(o.order_number, SUBSTR(o.id,1,8)) AS ref,
               du.fullname AS delivered_by_name
        FROM orders o
        JOIN users u ON u.id = o.user_id
        LEFT JOIN addresses a ON a.id = o.address_id
        LEFT JOIN users du ON du.id = o.delivered_by
        WHERE $whereSQL
        ORDER BY o.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $st->execute($params);
    $orders = $st->fetchAll();
} catch (\Exception $e) {}

$statusColor = [
    'PENDING'    => '#ffd166',
    'PROCESSING' => '#4cc9f0',
    'SHIPPED'    => '#7b2d8b',
    'DELIVERED'  => '#06d6a0',
    'CANCELLED'  => '#ef476f',
];
$payColor = [
    'PENDING'  => '#ffd166',
    'PAID'     => '#06d6a0',
    'FAILED'   => '#ef476f',
    'REFUNDED' => '#4cc9f0',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jesyon Kòmand — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#ffffff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;
--sidebar:#2c1654;--sidebar2:#3d2070;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--pur:#7b2d8b;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--tx4:#b0b2cc;
--r:14px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh}
.wrap{max-width:1400px;margin:0 auto;padding:24px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.4rem;font-weight:800;color:var(--tx)}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--rs);font-size:.83rem;font-weight:700;color:var(--tx2);text-decoration:none;transition:all .15s}
.back-btn:hover{border-color:var(--blue);color:var(--blue)}

.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:24px}
.stat-card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px;text-align:center;box-shadow:var(--shadow-sm)}
.stat-num{font-size:1.6rem;font-weight:900;color:var(--tx)}
.stat-lbl{font-size:.75rem;color:var(--tx3);margin-top:3px;font-weight:600}

.toolbar{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px;margin-bottom:20px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.toolbar label{font-size:.75rem;font-weight:700;color:var(--tx3);display:block;margin-bottom:4px}
.tb-inp{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:7px 12px;font-size:.83rem;font-family:'Nunito',sans-serif;outline:none;transition:border-color .2s}
.tb-inp:focus{border-color:var(--blue)}
.tb-inp::placeholder{color:var(--tx4)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-size:.82rem;font-weight:700;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:all .15s}
.btn-blue{background:var(--blue);color:#fff} .btn-blue:hover{opacity:.9}
.btn-green{background:var(--green);color:#1a1c2e} .btn-green:hover{opacity:.9}
.btn-red{background:var(--red);color:#fff} .btn-red:hover{opacity:.9}
.btn-gray{background:var(--s2);border:1px solid var(--b2);color:var(--tx2)} .btn-gray:hover{border-color:var(--blue);color:var(--blue)}
.btn-sm{padding:5px 10px;font-size:.75rem}

.table-wrap{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-sm)}
table{width:100%;border-collapse:collapse}
th{background:var(--s3);padding:10px 14px;font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--tx3);text-align:left;border-bottom:1px solid var(--b1)}
td{padding:10px 14px;font-size:.83rem;color:var(--tx);border-bottom:1px solid var(--b1);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--s2)}

.badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:50px;font-size:.7rem;font-weight:800;white-space:nowrap}
.order-ref{font-family:'JetBrains Mono',monospace;font-size:.8rem;font-weight:700;color:var(--blue)}
.client-name{font-weight:700;color:var(--tx)}
.client-email{font-size:.75rem;color:var(--tx3)}

.pagination{display:flex;gap:6px;justify-content:center;margin-top:20px;flex-wrap:wrap}
.pagination a,.pagination span{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:.82rem;font-weight:700;background:var(--s1);border:1px solid var(--b1);color:var(--tx2);text-decoration:none;transition:all .15s}
.pagination a:hover{border-color:var(--blue);color:var(--blue)}
.pagination .cur{background:var(--blue);color:#fff;border-color:var(--blue)}
.pagination .dis{opacity:.4}

.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:var(--s1);border-radius:var(--r);padding:24px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.25);position:relative}
.modal-title{font-size:1.1rem;font-weight:800;margin-bottom:18px;color:var(--tx)}
.modal-close{position:absolute;top:16px;right:16px;background:none;border:none;font-size:1.2rem;cursor:pointer;color:var(--tx3)}
.form-group{margin-bottom:14px}
.form-group label{display:block;font-size:.78rem;font-weight:700;color:var(--tx2);margin-bottom:5px}
.form-group select,.form-group input,.form-group textarea{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:9px 12px;font-size:.85rem;font-family:'Nunito',sans-serif;outline:none}
.form-group select:focus,.form-group input:focus,.form-group textarea:focus{border-color:var(--blue)}

.flash-bar{padding:12px 20px;border-radius:var(--rs);margin-bottom:20px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}

.order-items-table{width:100%;border-collapse:collapse;margin-top:10px}
.order-items-table th{background:var(--s3);padding:8px 12px;font-size:.72rem;font-weight:800;color:var(--tx3);text-transform:uppercase}
.order-items-table td{padding:8px 12px;font-size:.82rem;border-bottom:1px solid var(--b1)}
.item-img{width:40px;height:40px;object-fit:cover;border-radius:6px;border:1px solid var(--b1)}
.empty-state{text-align:center;padding:48px 20px;color:var(--tx3)}
.empty-state .ico{font-size:2.5rem;margin-bottom:12px}

@media(max-width:768px){.toolbar{flex-direction:column}.stats-grid{grid-template-columns:repeat(2,1fr)}.table-wrap{overflow-x:auto}}
</style>
</head>
<body>
<div class="wrap">

  <!-- Header -->
  <div class="page-header">
    <div style="display:flex;align-items:center;gap:12px">
      <a href="index.php" class="back-btn">← Admin</a>
      <h1 class="page-title">📦 Jesyon Kòmand</h1>
    </div>
    <div style="display:flex;gap:8px;align-items:center">
      <span style="font-size:.82rem;color:var(--tx3)">
        📅 <?= date('d/m/Y H:i') ?>
      </span>
    </div>
  </div>

  <?php if ($flash): ?>
  <div class="flash-bar <?= str_contains($flash,'✅') ? 'flash-ok' : 'flash-er' ?>"><?= esc($flash) ?></div>
  <?php endif; ?>

  <!-- Statistik -->
  <div class="stats-grid">
    <?php
    $sc = [
      ['num' => $stats['total'] ?? 0,      'lbl' => 'Total Kòmand',   'color' => 'var(--tx)'],
      ['num' => number_format($stats['revenue'] ?? 0), 'lbl' => 'Revni Total HTG', 'color' => '#06d6a0'],
      ['num' => $stats['pending'] ?? 0,    'lbl' => '⏳ Attente',      'color' => '#ffd166'],
      ['num' => $stats['processing'] ?? 0, 'lbl' => '⚙️ Trete',        'color' => '#4cc9f0'],
      ['num' => $stats['shipped'] ?? 0,    'lbl' => '🚚 Voye',         'color' => '#7b2d8b'],
      ['num' => $stats['delivered'] ?? 0,  'lbl' => '✅ Livre',        'color' => '#06d6a0'],
      ['num' => $stats['cancelled'] ?? 0,  'lbl' => '❌ Anile',        'color' => '#ef476f'],
      ['num' => $stats['pay_pending'] ?? 0,'lbl' => '💳 Pèman Attente','color' => '#ffd166'],
    ];
    foreach ($sc as $s): ?>
    <div class="stat-card">
      <div class="stat-num" style="color:<?= $s['color'] ?>"><?= $s['num'] ?></div>
      <div class="stat-lbl"><?= $s['lbl'] ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Toolbar filtre -->
  <div class="toolbar">
    <form method="GET" action="orders.php" style="display:contents">
      <div>
        <label>🔍 Rechèch</label>
        <input type="text" name="q" class="tb-inp" placeholder="ID, ref, non kliyan, imel..." value="<?= esc($searchQ) ?>" style="width:240px">
      </div>
      <div>
        <label>Statut kòmand</label>
        <select name="status" class="tb-inp">
          <option value="">Tout statut</option>
          <?php foreach (['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'] as $st): ?>
            <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Pèman</label>
        <select name="pay" class="tb-inp">
          <option value="">Tout pèman</option>
          <?php foreach (['PENDING','PAID','FAILED','REFUNDED'] as $ps): ?>
            <option value="<?= $ps ?>" <?= $payFilter === $ps ? 'selected' : '' ?>><?= $ps ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>De</label>
        <input type="date" name="from" class="tb-inp" value="<?= esc($dateFrom) ?>">
      </div>
      <div>
        <label>Jiska</label>
        <input type="date" name="to" class="tb-inp" value="<?= esc($dateTo) ?>">
      </div>
      <button type="submit" class="btn btn-blue">🔍 Filtre</button>
      <a href="orders.php" class="btn btn-gray">✕ Efase</a>
    </form>
  </div>

  <!-- Tablo kòmand -->
  <div class="table-wrap">
    <?php if (empty($orders)): ?>
    <div class="empty-state">
      <div class="ico">📦</div>
      <strong>Pa gen kòmand</strong><br>
      <span>Modifye filtre a pou wè plis</span>
    </div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Referans</th>
          <th>Kliyan</th>
          <th>Dat</th>
          <th>Total</th>
          <th>Statut</th>
          <th>Pèman</th>
          <th>Livrezon</th>
          <th>Aksyon</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o):
          $sColor  = $statusColor[$o['status']] ?? '#888';
          $pColor  = $payColor[$o['payment_status']] ?? '#888';
        ?>
        <tr>
          <td>
            <div class="order-ref">#<?= esc($o['ref']) ?></div>
            <div style="font-size:.7rem;color:var(--tx4)"><?= substr($o['id'],0,8) ?>…</div>
          </td>
          <td>
            <div class="client-name"><?= esc(trim($o['client_name'])) ?></div>
            <div class="client-email"><?= esc($o['client_email']) ?></div>
            <?php if ($o['client_tel']): ?>
              <div class="client-email"><?= esc($o['client_tel']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <div style="font-size:.8rem"><?= date('d/m/Y', strtotime($o['created_at'])) ?></div>
            <div style="font-size:.72rem;color:var(--tx3)"><?= ts($o['created_at']) ?></div>
          </td>
          <td>
            <strong style="color:var(--green)"><?= H($o['total']) ?></strong>
            <?php if ($o['shipping_cost'] > 0): ?>
              <div style="font-size:.72rem;color:var(--tx3)">+ <?= H($o['shipping_cost']) ?> livrezon</div>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge" style="background:<?= $sColor ?>22;color:<?= $sColor ?>">
              <?= $o['status'] ?>
            </span>
          </td>
          <td>
            <span class="badge" style="background:<?= $pColor ?>22;color:<?= $pColor ?>">
              <?= $o['payment_status'] ?>
            </span>
            <div style="font-size:.72rem;color:var(--tx3)"><?= esc($o['payment_method'] ?? '') ?></div>
          </td>
          <td>
            <?php if ($o['addr_city']): ?>
              <div style="font-size:.78rem"><?= esc($o['addr_city']) ?></div>
            <?php endif; ?>
            <?php if ($o['tracking_number']): ?>
              <div style="font-size:.72rem;color:var(--blue);font-weight:700"><?= esc($o['tracking_number']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:5px;flex-wrap:wrap">
              <button class="btn btn-gray btn-sm" onclick="openDetail('<?= $o['id'] ?>','<?= esc($o['ref']) ?>')">
                👁 Detay
              </button>
              <button class="btn btn-blue btn-sm" onclick="openEdit('<?= $o['id'] ?>','<?= $o['status'] ?>','<?= $o['payment_status'] ?>')">
                ✏️ Edite
              </button>
              <?php if (!$o['tracking_number'] && $o['status'] !== 'CANCELLED'): ?>
              <button class="btn btn-gray btn-sm" onclick="openTracking('<?= $o['id'] ?>')">
                🚚 Swivi
              </button>
              <?php endif; ?>
              <?php if ($o['payment_screenshot']): ?>
              <a href="<?= SITE_URL ?>/uploads/payments/<?= esc($o['payment_screenshot']) ?>" target="_blank" class="btn btn-gray btn-sm">
                🖼 Capture
              </a>
              <?php endif; ?>
              <?php if ($o['status'] === 'DELIVERED'): ?>
              <button class="btn-del-photo btn-sm"
                onclick="openDeliveryPhoto(
                  '<?= $o['id'] ?>',
                  '<?= esc($o['ref']) ?>',
                  '<?= esc($o['delivery_photo'] ?? '') ?>',
                  '<?= $o['delivered_at'] ? date('d/m/Y H:i', strtotime($o['delivered_at'])) : '' ?>',
                  '<?= esc($o['delivered_by_name'] ?? '') ?>'
                )">
                📷 Foto Livrezon
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- Paginasyon -->
  <?php if ($totalPages > 1):
    function pageUrl2(int $p): string { $q = $_GET; $q['page'] = $p; return '?' . http_build_query($q); }
  ?>
  <div class="pagination">
    <?php if ($page > 1): ?><a href="<?= pageUrl2($page-1) ?>">‹</a><?php else: ?><span class="dis">‹</span><?php endif; ?>
    <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
      <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
      <?php else: ?><a href="<?= pageUrl2($i) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?><a href="<?= pageUrl2($page+1) ?>">›</a><?php else: ?><span class="dis">›</span><?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<!-- MODAL: Detay kòmand -->
<div class="modal-overlay" id="modal-detail">
  <div class="modal">
    <button class="modal-close" onclick="closeModal('modal-detail')">✕</button>
    <div class="modal-title" id="detail-title">Detay Kòmand</div>
    <div id="detail-body" style="color:var(--tx3);font-size:.85rem">Chajman…</div>
  </div>
</div>

<!-- MODAL: Edite statut -->
<div class="modal-overlay" id="modal-edit">
  <div class="modal" style="max-width:440px">
    <button class="modal-close" onclick="closeModal('modal-edit')">✕</button>
    <div class="modal-title">✏️ Chanje Statut</div>
    <form method="POST" action="orders.php">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="order_id" id="edit-order-id">
      <div class="form-group">
        <label>Statut Kòmand</label>
        <select name="action" id="edit-status-action" onchange="handleActionChange(this.value)">
          <option value="update_status">Chanje Statut Kòmand</option>
          <option value="update_payment">Chanje Statut Pèman</option>
          <option value="cancel_order">Anile Kòmand</option>
        </select>
      </div>
      <div class="form-group" id="status-field">
        <label>Nouvo Statut</label>
        <select name="status" id="edit-status-val">
          <?php foreach (['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'] as $st): ?>
            <option value="<?= $st ?>"><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" id="pay-field" style="display:none">
        <label>Statut Pèman</label>
        <select name="payment_status">
          <?php foreach (['PENDING','PAID','FAILED','REFUNDED'] as $ps): ?>
            <option value="<?= $ps ?>"><?= $ps ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" id="reason-field" style="display:none">
        <label>Rezon anilasyon</label>
        <textarea name="reason" rows="2" placeholder="Rezon..."></textarea>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn btn-gray" onclick="closeModal('modal-edit')">Anile</button>
        <button type="submit" class="btn btn-blue">💾 Sove</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL: Foto Livrezon (admin view) -->
<div class="modal-overlay" id="modal-delivery-photo">
  <div class="modal" style="max-width:560px">
    <button class="modal-close" onclick="closeModal('modal-delivery-photo')">✕</button>
    <div class="modal-title" id="delivery-photo-title">📷 Foto Prèv Livrezon</div>
    <div id="delivery-photo-body" style="text-align:center">
      <p style="color:var(--tx3);font-size:.85rem">Chajman…</p>
    </div>
  </div>
</div>

<style>
.btn-del-photo{background:rgba(6,214,160,.18);color:#06d6a0;border:none;border-radius:6px;
  padding:4px 10px;font-size:.75rem;font-weight:700;cursor:pointer;display:inline-flex;
  align-items:center;gap:4px;transition:opacity .15s;}
.btn-del-photo:hover{opacity:.8}
.dp-photo{width:100%;max-height:340px;object-fit:cover;border-radius:10px;margin-bottom:14px}
.dp-meta{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-bottom:12px}
.dp-meta span{background:rgba(255,255,255,.07);border-radius:20px;padding:4px 12px;font-size:.8rem;color:var(--tx3)}
</style>

<script>
function openDeliveryPhoto(orderId, ref, photoPath, deliveredAt, deliveredBy) {
  document.getElementById('delivery-photo-title').textContent = '📷 Livrezon — #' + ref;
  const body = document.getElementById('delivery-photo-body');
  if (!photoPath) {
    body.innerHTML = '<div style="padding:30px;color:var(--tx3);font-size:.85rem">📷 Pa gen foto livrezon anrejistre pou kòmand sa.</div>';
  } else {
    const siteUrl = '<?= SITE_URL ?>';
    const src = siteUrl + '/uploads/' + photoPath;
    body.innerHTML = `
      <img class="dp-photo" src="${src}" alt="Foto livrezon" onerror="this.style.display='none'">
      <div class="dp-meta">
        ${deliveredAt ? `<span>📅 ${deliveredAt}</span>` : ''}
        ${deliveredBy ? `<span>👤 ${deliveredBy}</span>` : ''}
        <span style="color:#06d6a0;font-weight:700">✅ Livre</span>
      </div>
      <a href="${src}" target="_blank"
         style="color:var(--green);font-size:.82rem;text-decoration:none">
        🔍 Wè foto an plen grandè →
      </a>`;
  }
  openModal('modal-delivery-photo');
}
</script>
  <div class="modal" style="max-width:400px">
    <button class="modal-close" onclick="closeModal('modal-tracking')">✕</button>
    <div class="modal-title">🚚 Ajoute Nimewo Swivi</div>
    <form method="POST" action="orders.php">
      <input type="hidden" name="action" value="add_tracking">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="order_id" id="track-order-id">
      <div class="form-group">
        <label>Nimewo Swivi</label>
        <input type="text" name="tracking" placeholder="Ex: HS-2024-001234" required>
      </div>
      <p style="font-size:.78rem;color:var(--tx3);margin-bottom:12px">
        💡 Sa pral chanje statut a "SHIPPED" epi notifye kliyan an otomatikman.
      </p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn btn-gray" onclick="closeModal('modal-tracking')">Anile</button>
        <button type="submit" class="btn btn-green">🚚 Voye</button>
      </div>
    </form>
  </div>
</div>

<script>
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function openEdit(id, status, payStatus) {
    document.getElementById('edit-order-id').value = id;
    document.getElementById('edit-status-val').value = status;
    openModal('modal-edit');
}

function openTracking(id) {
    document.getElementById('track-order-id').value = id;
    openModal('modal-tracking');
}

function handleActionChange(val) {
    document.getElementById('status-field').style.display = val === 'update_status' ? '' : 'none';
    document.getElementById('pay-field').style.display = val === 'update_payment' ? '' : 'none';
    document.getElementById('reason-field').style.display = val === 'cancel_order' ? '' : 'none';
}

function openDetail(id, ref) {
    document.getElementById('detail-title').textContent = 'Kòmand #' + ref;
    document.getElementById('detail-body').innerHTML = '<p style="text-align:center;padding:20px">⏳ Chajman…</p>';
    openModal('modal-detail');

    fetch('<?= SITE_URL ?>/admin/index.php?action=get_order_items&order_id=' + id)
        .then(r => r.json()).then(items => {
            if (!items.length) {
                document.getElementById('detail-body').innerHTML = '<p style="text-align:center;color:var(--tx3)">Pa gen atik jwenn pou kòmand sa.</p>';
                return;
            }
            let html = `<table class="order-items-table"><thead><tr><th>Imaj</th><th>Pwodui</th><th>Boutik</th><th>Qte</th><th>Pri</th></tr></thead><tbody>`;
            items.forEach(it => {
                const img = it.images_full && it.images_full[0]
                    ? `<img src="${it.images_full[0]}" class="item-img" onerror="this.style.display='none'">`
                    : '<span style="font-size:1.4rem">📦</span>';
                const variant = [it.size, it.color].filter(Boolean).join(' / ');
                html += `<tr>
                    <td>${img}</td>
                    <td><strong>${it.title}</strong>${variant ? '<br><span style="font-size:.72rem;color:var(--tx3)">'+variant+'</span>' : ''}</td>
                    <td style="font-size:.78rem">${it.store_name}</td>
                    <td style="font-weight:800">${it.quantity}</td>
                    <td style="color:var(--green);font-weight:800">HTG ${Number(it.price).toLocaleString()}</td>
                </tr>`;
            });
            html += '</tbody></table>';
            document.getElementById('detail-body').innerHTML = html;
        }).catch(() => {
            document.getElementById('detail-body').innerHTML = '<p style="color:var(--red)">Erè chajman.</p>';
        });
}

// Fèmen modal klike deyò
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', function(e) { if (e.target === this) this.classList.remove('open'); });
});
</script>
</body>
</html>