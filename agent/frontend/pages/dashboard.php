<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAgent();
$agent = currentAgent();
$db = getDB();

$deliveries = $db->prepare("
    SELECT od.*, o.order_number, o.ship_full_name, o.ship_phone, o.ship_address, o.ship_city, o.ship_department, o.total
    FROM order_deliveries od
    JOIN orders o ON o.id = od.order_id
    WHERE od.agent_id = ?
    ORDER BY FIELD(od.status,'ASSIGNED','IN_TRANSIT','DELIVERED','FAILED'), od.assigned_at DESC
");
$deliveries->execute([$agent['id']]);
$deliveries = $deliveries->fetchAll();

$flash = getFlash();
function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
$STATUS = [
    'ASSIGNED'   => ['📋 Asiyen', '#4361ee'],
    'IN_TRANSIT' => ['🚚 An Wout', '#fb8500'],
    'DELIVERED'  => ['✅ Livre', '#06d6a0'],
    'FAILED'     => ['🚫 Echwe', '#ef476f'],
];
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Livrezon Mwen — Ajan HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:#f0f2f8;color:#1a1c2e;min-height:100vh;padding-bottom:40px}
.top{background:#0f172a;color:#fff;padding:18px 20px;display:flex;justify-content:space-between;align-items:center}
.top-name{font-weight:800;font-size:14px}
.top-code{font-size:11px;color:#8ea3ff;font-family:monospace}
.logout{color:#fca5a5;text-decoration:none;font-size:12px;font-weight:700}
.wrap{max-width:640px;margin:0 auto;padding:20px 16px}
.flash{padding:12px 15px;border-radius:12px;margin-bottom:16px;font-size:13px;font-weight:700}
.flash.success{background:#e6faf3;color:#06a877}
.flash.error{background:#fdeaea;color:#d6293e}
.card{background:#fff;border-radius:16px;padding:16px 18px;margin-bottom:14px;box-shadow:0 4px 16px rgba(0,0,0,.06)}
.card-top{display:flex;justify-content:space-between;align-items:flex-start;gap:10px}
.ord-no{font-weight:800;font-size:14px}
.badge{font-size:10.5px;font-weight:800;padding:4px 10px;border-radius:20px;color:#fff;white-space:nowrap}
.meta{font-size:12.5px;color:#666;margin-top:8px;line-height:1.7}
.btn{display:block;text-align:center;text-decoration:none;padding:11px;border-radius:10px;font-weight:800;font-size:13px;margin-top:12px}
.btn-p{background:#4361ee;color:#fff}
.btn-done{background:#f7f8fc;color:#8385a8}
.empty{text-align:center;padding:60px 20px;color:#999}
</style>
</head>
<body>
<div class="top">
  <div>
    <div class="top-name">👋 <?= esc($agent['first_name'].' '.$agent['last_name']) ?></div>
    <div class="top-code"><?= esc($agent['agent_code']) ?></div>
  </div>
  <a class="logout" href="../../logout.php">Dekonekte →</a>
</div>
<div class="wrap">
  <?php if ($flash): ?><div class="flash <?= esc($flash['type']) ?>"><?= esc($flash['msg']) ?></div><?php endif; ?>

  <?php if (!$deliveries): ?>
    <div class="empty">📭 Ou pa gen okenn livrezon asiyen kounye a.</div>
  <?php endif; ?>

  <?php foreach ($deliveries as $d):
    $st = $STATUS[$d['status']] ?? ['?','#888']; ?>
    <div class="card">
      <div class="card-top">
        <div class="ord-no">📦 #<?= esc($d['order_number'] ?: substr($d['order_id'],0,8)) ?></div>
        <span class="badge" style="background:<?= $st[1] ?>"><?= $st[0] ?></span>
      </div>
      <div class="meta">
        👤 <?= esc($d['ship_full_name'] ?: '—') ?><br>
        📞 <?= esc($d['ship_phone'] ?: '—') ?><br>
        📍 <?= esc($d['ship_address'] ?: '') ?><?= $d['ship_city'] ? ', '.esc($d['ship_city']) : '' ?><?= $d['ship_department'] ? ' ('.esc($d['ship_department']).')' : '' ?><br>
        💰 <?= number_format((float)$d['total'],2) ?> HTG
      </div>
      <?php if (in_array($d['status'], ['ASSIGNED','IN_TRANSIT'])): ?>
        <a class="btn btn-p" href="deliver.php?id=<?= esc($d['id']) ?>">🚚 Konplete Livrezon</a>
      <?php elseif ($d['status']==='DELIVERED'): ?>
        <a class="btn btn-done" href="deliver.php?id=<?= esc($d['id']) ?>">✅ Wè Prèv Livrezon</a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
</body>
</html>
