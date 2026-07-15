<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
requireAdmin();

$db   = getDB();
$user = currentUser();

function logAdmin(string $act, string $tt, string $tid, string $det = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $act, $tt, $tid, $det, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}
function H(float $n): string { return 'HTG ' . number_format($n, 0, '.', ','); }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

$flash = '';

// ── POST ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // Chanje to komisyon yon vandè
    if ($action === 'update_rate') {
        $sid  = $_POST['seller_id'] ?? '';
        $rate = floatval($_POST['rate'] ?? 10);
        $rate = max(0, min(50, $rate));
        if ($sid) {
            $db->prepare("UPDATE sellers SET commission_rate=? WHERE id=?")->execute([$rate, $sid]);
            logAdmin('UPDATE_COMMISSION_RATE', 'seller', $sid, "Nouvo to: $rate%");
            $flash = "✅ To komisyon mete ajou → $rate%";
        }
    }


    header("Location: commissions.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Onglets ────────────────────────────────────────────────────
$tab  = $_GET['tab'] ?? 'overview';  
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 25;

// ── Statistik global ──────────────────────────────────────────
$gstats = [];
try {
    $gstats = $db->query("SELECT
        SUM(c.amount)                                               AS total_comm,
        SUM(CASE WHEN c.status='PENDING' THEN c.amount ELSE 0 END) AS pending_comm,
        SUM(CASE WHEN c.status='PAID'    THEN c.amount ELSE 0 END) AS paid_comm,
        COUNT(DISTINCT c.seller_id)                                 AS sellers_w_comm,
        COUNT(*)                                                    AS total_lines
    FROM commissions c")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

try {
    $cp_stats = $db->query("SELECT
        SUM(CASE WHEN status='PENDING'  THEN commission_amount ELSE 0 END) AS cp_pending,
        SUM(CASE WHEN status='PAID'     THEN commission_amount ELSE 0 END) AS cp_paid,
        SUM(CASE WHEN status='INVOICED' THEN commission_amount ELSE 0 END) AS cp_invoiced,
        COUNT(CASE WHEN status='PENDING' THEN 1 END) AS cp_pending_count
    FROM commission_payments")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) { $cp_stats = []; }

// ── Taux pa vandè ─────────────────────────────────────────────
$sellers = [];
if ($tab === 'sellers') {
    try {
        $offset2 = ($page - 1) * $perPage;
        $sellers = $db->prepare("
            SELECT s.id, s.store_name, s.commission_rate, s.status,
                   CONCAT(COALESCE(u.prenom,''),' ',u.name) AS sname,
                   u.email,
                   COALESCE(w.balance_htg,0) AS balance,
                   COUNT(DISTINCT p.id) AS product_count
            FROM sellers s
            JOIN users u ON u.id = s.user_id
            LEFT JOIN wallets w ON w.user_id = s.user_id
            LEFT JOIN products p ON p.seller_id = s.id AND p.is_active=1
            WHERE s.status='APPROVED'
            GROUP BY s.id
            ORDER BY s.store_name
            LIMIT $perPage OFFSET $offset2
        ");
        $sellers->execute();
        $sellers = $sellers->fetchAll();
    } catch (\Exception $e) {}
}

$statusColor = ['PENDING'=>'#ffd166','INVOICED'=>'#4cc9f0','PAID'=>'#06d6a0'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Komisyon Admin HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--pur:#7b2d8b;--cyan:#4cc9f0;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--tx4:#b0b2cc;--r:14px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh}
.wrap{max-width:1400px;margin:0 auto;padding:24px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.4rem;font-weight:800}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--rs);font-size:.83rem;font-weight:700;color:var(--tx2);text-decoration:none;transition:all .15s}
.back-btn:hover{border-color:var(--blue);color:var(--blue)}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:24px}
.stat-card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px;text-align:center;box-shadow:var(--shadow-sm)}
.stat-num{font-size:1.4rem;font-weight:900}
.stat-lbl{font-size:.72rem;color:var(--tx3);margin-top:3px;font-weight:600}
.tabs{display:flex;gap:0;background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);overflow:hidden;margin-bottom:20px;box-shadow:var(--shadow-sm)}
.tab-btn{flex:1;padding:12px 8px;font-size:.83rem;font-weight:700;font-family:'Nunito',sans-serif;background:none;border:none;color:var(--tx3);cursor:pointer;transition:all .15s;text-decoration:none;text-align:center;display:block}
.tab-btn:hover{background:var(--s3);color:var(--blue)}
.tab-btn.active{background:var(--blue);color:#fff}
.toolbar{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:14px 16px;margin-bottom:16px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.tb-inp{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:7px 12px;font-size:.83rem;font-family:'Nunito',sans-serif;outline:none}
.tb-inp:focus{border-color:var(--blue)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-size:.82rem;font-weight:700;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:all .15s}
.btn-blue{background:var(--blue);color:#fff} .btn-blue:hover{opacity:.9}
.btn-green{background:var(--green);color:#1a1c2e} .btn-green:hover{opacity:.9}
.btn-red{background:var(--red);color:#fff} .btn-red:hover{opacity:.9}
.btn-gray{background:var(--s2);border:1px solid var(--b2);color:var(--tx2)} .btn-gray:hover{border-color:var(--blue);color:var(--blue)}
.btn-gold{background:var(--gold);color:#1a1c2e} .btn-gold:hover{opacity:.9}
.btn-sm{padding:5px 10px;font-size:.74rem}
.table-wrap{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-sm)}
table{width:100%;border-collapse:collapse}
th{background:var(--s3);padding:10px 14px;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--tx3);text-align:left;border-bottom:1px solid var(--b1)}
td{padding:10px 14px;font-size:.83rem;border-bottom:1px solid var(--b1);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--s2)}
.badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:50px;font-size:.7rem;font-weight:800;white-space:nowrap}
.flash-bar{padding:12px 20px;border-radius:var(--rs);margin-bottom:20px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:var(--s1);border-radius:var(--r);padding:24px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,.25);position:relative}
.modal-title{font-size:1.05rem;font-weight:800;margin-bottom:16px}
.modal-close{position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.1rem;cursor:pointer;color:var(--tx3)}
.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:.76rem;font-weight:700;color:var(--tx2);margin-bottom:4px}
.form-group input,.form-group select,.form-group textarea{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:9px 12px;font-size:.85rem;font-family:'Nunito',sans-serif;outline:none}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--blue)}
.empty-state{text-align:center;padding:48px;color:var(--tx3)}
.pagination{display:flex;gap:6px;justify-content:center;margin-top:20px;flex-wrap:wrap}
.pagination a,.pagination span{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:.82rem;font-weight:700;background:var(--s1);border:1px solid var(--b1);color:var(--tx2);text-decoration:none;transition:all .15s}
.pagination a:hover{border-color:var(--blue);color:var(--blue)}
.pagination .cur{background:var(--blue);color:#fff;border-color:var(--blue)}
.pagination .dis{opacity:.4}
.overview-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:0}
@media(max-width:900px){.overview-grid{grid-template-columns:1fr}}
@media(max-width:768px){.table-wrap{overflow-x:auto}}
</style>
</head>
<body>
<div class="wrap">

  <div class="page-header">
    <div style="display:flex;align-items:center;gap:12px">
      <a href="index.php" class="back-btn">← Admin</a>
      <h1 class="page-title">📊 Jesyon Komisyon</h1>
    </div>
  </div>

  <?php if ($flash): ?>
  <div class="flash-bar <?= str_contains($flash,'✅') ? 'flash-ok' : 'flash-er' ?>"><?= esc($flash) ?></div>
  <?php endif; ?>

  <!-- Statistik global -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-num" style="color:var(--gold);font-size:1.1rem"><?= H($gstats['total_comm'] ?? 0) ?></div>
      <div class="stat-lbl">Total Komisyon Jenewe</div>
    </div>
    <div class="stat-card">
      <div class="stat-num" style="color:#ffd166;font-size:1.1rem"><?= H($cp_stats['cp_pending'] ?? 0) ?></div>
      <div class="stat-lbl">⏳ Attente Pèman</div>
    </div>
    <div class="stat-card">
      <div class="stat-num" style="color:var(--green);font-size:1.1rem"><?= H($cp_stats['cp_paid'] ?? 0) ?></div>
      <div class="stat-lbl">✅ Total Peye</div>
    </div>
    <div class="stat-card">
      <div class="stat-num" style="color:#ffd166"><?= $cp_stats['cp_pending_count'] ?? 0 ?></div>
      <div class="stat-lbl">Vandè Attente Pèman</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= $gstats['sellers_w_comm'] ?? 0 ?></div>
      <div class="stat-lbl">Vandè ak Komisyon</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= $gstats['total_lines'] ?? 0 ?></div>
      <div class="stat-lbl">Liy Komisyon Total</div>
    </div>
  </div>

  <!-- Onglets -->
  <div class="tabs">
    <a href="?tab=overview" class="tab-btn <?= $tab === 'overview' ? 'active' : '' ?>">📋 Apèsi</a>
    <a href="?tab=sellers"  class="tab-btn <?= $tab === 'sellers'  ? 'active' : '' ?>">🏪 To pa Vandè</a>
  </div>

  <?php if ($tab === 'overview'): ?>
  <!-- APÈSI: dènye pèman ansanm ak ki pou trete -->
  <div class="overview-grid">

    <div>
      <h3 style="font-size:.9rem;font-weight:800;color:var(--tx2);margin-bottom:12px">⏳ Komisyon an Attente</h3>
      <div class="table-wrap">
        <?php
        $pend_list = [];
        try {
          $pend_list = $db->query("
            SELECT cp.*, s.store_name, s.commission_rate,
                   CONCAT(COALESCE(u.prenom,''),' ',u.name) AS sname
            FROM commission_payments cp
            JOIN sellers s ON s.id=cp.seller_id
            JOIN users u   ON u.id=s.user_id
            WHERE cp.status='PENDING'
            ORDER BY cp.month DESC LIMIT 15
          ")->fetchAll();
        } catch (\Exception $e) {}
        ?>
        <?php if (empty($pend_list)): ?>
          <div class="empty-state"><div style="font-size:2rem">✅</div><strong>Pa gen attente</strong></div>
        <?php else: ?>
        <table>
          <thead><tr><th>Vandè</th><th>Mwa</th><th>Vant</th><th>Komisyon</th></tr></thead>
          <tbody>
          <?php foreach ($pend_list as $cp): ?>
          <tr>
            <td>
              <div style="font-weight:800"><?= esc($cp['store_name']) ?></div>
              <div style="font-size:.75rem;color:var(--tx3)"><?= esc(trim($cp['sname'])) ?></div>
            </td>
            <td><span style="font-weight:700"><?= esc($cp['month']) ?></span></td>
            <td><?= H($cp['total_sales']) ?></td>
            <td><strong style="color:var(--gold)"><?= H($cp['commission_amount']) ?></strong></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <h3 style="font-size:.9rem;font-weight:800;color:var(--tx2);margin-bottom:12px">✅ Dènye Pèman Fèt</h3>
      <div class="table-wrap">
        <?php
        $paid_list = [];
        try {
          $paid_list = $db->query("
            SELECT cp.*, s.store_name
            FROM commission_payments cp
            JOIN sellers s ON s.id=cp.seller_id
            WHERE cp.status='PAID'
            ORDER BY cp.paid_date DESC LIMIT 15
          ")->fetchAll();
        } catch (\Exception $e) {}
        ?>
        <?php if (empty($paid_list)): ?>
          <div class="empty-state"><div style="font-size:2rem">📭</div><strong>Pa gen pèman fèt ankò</strong></div>
        <?php else: ?>
        <table>
          <thead><tr><th>Vandè</th><th>Mwa</th><th>Komisyon Peye</th><th>Dat Pèman</th></tr></thead>
          <tbody>
          <?php foreach ($paid_list as $cp): ?>
          <tr>
            <td style="font-weight:700"><?= esc($cp['store_name']) ?></td>
            <td><?= esc($cp['month']) ?></td>
            <td><strong style="color:var(--green)"><?= H($cp['commission_amount']) ?></strong></td>
            <td style="font-size:.78rem"><?= $cp['paid_date'] ? date('d/m/Y', strtotime($cp['paid_date'])) : '—' ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <?php elseif ($tab === 'sellers'): ?>
  <!-- TO PA VANDÈ -->
  <div class="table-wrap">
    <?php if (empty($sellers)): ?>
    <div class="empty-state"><div style="font-size:2.5rem;margin-bottom:12px">🏪</div><strong>Pa gen vandè apwouve</strong></div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Boutik</th>
          <th>Imel</th>
          <th>Pwodui Aktif</th>
          <th>To Komisyon</th>
          <th>Balans Pòtfèy</th>
          <th>Aksyon</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sellers as $s): ?>
        <tr>
          <td>
            <div style="font-weight:800"><?= esc($s['store_name']) ?></div>
            <div style="font-size:.75rem;color:var(--tx3)"><?= esc(trim($s['sname'])) ?></div>
          </td>
          <td style="font-size:.8rem;color:var(--tx3)"><?= esc($s['email']) ?></td>
          <td style="text-align:center;font-weight:700"><?= $s['product_count'] ?></td>
          <td>
            <span style="font-size:1.1rem;font-weight:900;color:var(--blue)"><?= $s['commission_rate'] ?>%</span>
          </td>
          <td><strong style="color:var(--green)"><?= H($s['balance']) ?></strong></td>
          <td>
            <button class="btn btn-blue btn-sm" onclick="openRate('<?= $s['id'] ?>','<?= esc($s['store_name']) ?>',<?= $s['commission_rate'] ?>)">
              ✏️ Modifye To
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<!-- MODAL: Chanje to komisyon -->
<div class="modal-overlay" id="modal-rate">
  <div class="modal">
    <button class="modal-close" onclick="closeModal('modal-rate')">✕</button>
    <div class="modal-title">✏️ Modifye To Komisyon</div>
    <p id="rate-store" style="font-size:.85rem;color:var(--tx2);margin-bottom:14px;font-weight:700"></p>
    <form method="POST" action="commissions.php">
      <input type="hidden" name="action" value="update_rate">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="seller_id" id="rate-seller-id">
      <div class="form-group">
        <label>To Komisyon (0 - 50%)</label>
        <input type="number" name="rate" id="rate-value" min="0" max="50" step="0.5" required>
      </div>
      <p style="font-size:.78rem;color:var(--tx3);margin-bottom:14px">
        To defo: 10%. Sa pral afekte tout kòmand FUTUR — pa retroaktif.
      </p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn btn-gray" onclick="closeModal('modal-rate')">Anile</button>
        <button type="submit" class="btn btn-blue">💾 Sove</button>
      </div>
    </form>
  </div>
</div>

<script>
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function openRate(id, store, rate) {
    document.getElementById('rate-seller-id').value = id;
    document.getElementById('rate-store').textContent = '🏪 ' + store;
    document.getElementById('rate-value').value = rate;
    openModal('modal-rate');
}

document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});
</script>
</body>
</html>