<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
requireAdmin();

$db   = getDB();
$user = currentUser();

function logAdmin(string $action, string $tt, string $tid, string $det = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $action, $tt, $tid, $det, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}
function H(float $n, string $c = 'HTG'): string { return $c . ' ' . number_format($n, 2, '.', ','); }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

$flash = '';

// ── POST ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $did    = trim($_POST['deposit_id'] ?? '');
    $note   = trim($_POST['admin_note'] ?? '');

    if ($action === 'approve' && $did) {
        try {
            $db->beginTransaction();
            $dr = $db->prepare("SELECT * FROM deposit_requests WHERE id=? AND status='PENDING'");
            $dr->execute([$did]); $dr = $dr->fetch();
            if ($dr) {
                $db->prepare("UPDATE deposit_requests SET status='APPROVED', admin_note=?, processed_by=?, processed_at=NOW() WHERE id=?")
                   ->execute([$note, $user['id'], $did]);

                // Jwenn user_id vandè a (wallets se pa user_id, pa seller_id)
                $sRow = $db->prepare("SELECT user_id FROM sellers WHERE id=?");
                $sRow->execute([$dr['seller_id']]); $sRow = $sRow->fetch();
                $sellerUserId = $sRow['user_id'] ?? null;

                if ($sellerUserId) {
                    $db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(), $sellerUserId]);
                    $col = $dr['currency'] === 'USD' ? 'balance_usd' : 'balance_htg';
                    $db->prepare("UPDATE wallets SET $col = $col + ? WHERE user_id=?")
                       ->execute([$dr['amount'], $sellerUserId]);

                    $db->prepare("INSERT INTO wallet_transactions (id,user_id,type,amount,currency,net_amount,description,reference_id,status) VALUES (?,?,?,?,?,?,?,?,?)")
                       ->execute([uuid(), $sellerUserId, 'CREDIT', $dr['amount'], $dr['currency'], $dr['amount'],
                                  'Depo apwouve pa admin', $did, 'COMPLETED']);
                }

                sendNotification('DEPOSIT_APPROVED', '✅ Depo Apwouve!',
                    "Demann depo " . number_format($dr['amount'], 2) . " {$dr['currency']} ou apwouve! Lajan an ajoute nan pòtfèy ou.",
                    $dr['seller_id']);

                $db->commit();
                logAdmin('DEPOSIT_APPROVE', 'deposit', $did, "Montan: " . H((float)$dr['amount'], $dr['currency']));
                $flash = "✅ Depo apwouve — balans vandè a ajou, vandè notifye!";
            }
        } catch (\Exception $e) {
            try { $db->rollBack(); } catch (\Exception $e2) {}
            $flash = "Erè: " . $e->getMessage();
        }
    }

    if ($action === 'reject' && $did) {
        $db->prepare("UPDATE deposit_requests SET status='REJECTED', admin_note=?, processed_by=?, processed_at=NOW() WHERE id=?")
           ->execute([$note ?: 'Rejte pa admin', $user['id'], $did]);
        $dr = $db->prepare("SELECT seller_id, amount, currency FROM deposit_requests WHERE id=?");
        $dr->execute([$did]); $dr = $dr->fetch();
        if ($dr) {
            sendNotification('DEPOSIT_REJECTED', '❌ Depo Rejte',
                "Demann depo " . number_format($dr['amount'], 2) . " {$dr['currency']} rejte. Rezon: $note",
                $dr['seller_id']);
        }
        logAdmin('DEPOSIT_REJECT', 'deposit', $did, "Rezon: $note");
        $flash = "Depo rejte.";
    }

    header("Location: deposits.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Filtre ──────────────────────────────────────────────────────
$statusFilter = $_GET['status'] ?? '';
$page    = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;

$where  = ['1=1'];
$params = [];
if ($statusFilter) { $where[] = "d.status = ?"; $params[] = $statusFilter; }
$whereSQL = implode(' AND ', $where);

// Statistik
$stats = [];
try {
    $stats = $db->query("SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status='PENDING' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status='APPROVED' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN status='REJECTED' THEN 1 ELSE 0 END) AS rejected,
        SUM(CASE WHEN status='PENDING' THEN amount ELSE 0 END) AS pending_amount,
        SUM(CASE WHEN status='APPROVED' THEN amount ELSE 0 END) AS approved_amount
    FROM deposit_requests")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) { $stats = []; }

// Total pou paginasyon
$total = 0;
try {
    $cs = $db->prepare("SELECT COUNT(*) FROM deposit_requests d WHERE $whereSQL");
    $cs->execute($params); $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Demann depo yo
$deposits = [];
try {
    $st = $db->prepare("
        SELECT d.*,
               s.store_name,
               CONCAT(COALESCE(u.prenom,''),' ',u.name) AS seller_name,
               u.email AS seller_email, u.telephone AS seller_tel
        FROM deposit_requests d
        JOIN sellers s ON s.id = d.seller_id
        JOIN users u ON u.id = s.user_id
        WHERE $whereSQL
        ORDER BY d.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $st->execute($params);
    $deposits = $st->fetchAll();
} catch (\Exception $e) {}

$statusColor = ['PENDING'=>'#ffd166','APPROVED'=>'#06d6a0','REJECTED'=>'#ef476f'];
$methodLabel = ['MONCASH_API'=>'📱 MonCash (API)','NATCASH_API'=>'🟠 NatCash (API)','MONCASH'=>'📱 MonCash','NATCASH'=>'🟠 NatCash','BANK'=>'🏦 Bank','CASH'=>'💵 Espès'];
$apiMethods  = ['MONCASH_API','NATCASH_API'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Depo Vandè — Admin HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--pur:#7b2d8b;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--tx4:#b0b2cc;--r:14px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh}
.wrap{max-width:1300px;margin:0 auto;padding:24px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.4rem;font-weight:800}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--rs);font-size:.83rem;font-weight:700;color:var(--tx2);text-decoration:none;transition:all .15s}
.back-btn:hover{border-color:var(--blue);color:var(--blue)}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:24px}
.stat-card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px;text-align:center;box-shadow:var(--shadow-sm)}
.stat-num{font-size:1.5rem;font-weight:900}
.stat-lbl{font-size:.72rem;color:var(--tx3);margin-top:3px;font-weight:600}
.toolbar{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:14px 16px;margin-bottom:20px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.tb-inp{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:7px 12px;font-size:.83rem;font-family:'Nunito',sans-serif;outline:none}
.tb-inp:focus{border-color:var(--blue)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-size:.82rem;font-weight:700;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:all .15s}
.btn-blue{background:var(--blue);color:#fff} .btn-blue:hover{opacity:.9}
.btn-green{background:var(--green);color:#1a1c2e} .btn-green:hover{opacity:.9}
.btn-red{background:var(--red);color:#fff} .btn-red:hover{opacity:.9}
.btn-gray{background:var(--s2);border:1px solid var(--b2);color:var(--tx2)} .btn-gray:hover{border-color:var(--blue);color:var(--blue)}
.btn-sm{padding:5px 11px;font-size:.74rem}
.table-wrap{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-sm)}
table{width:100%;border-collapse:collapse}
th{background:var(--s3);padding:10px 14px;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--tx3);text-align:left;border-bottom:1px solid var(--b1)}
td{padding:11px 14px;font-size:.83rem;border-bottom:1px solid var(--b1);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--s2)}
.badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:50px;font-size:.7rem;font-weight:800;white-space:nowrap}
.flash-bar{padding:12px 20px;border-radius:var(--rs);margin-bottom:20px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:var(--s1);border-radius:var(--r);padding:24px;width:100%;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,.25);position:relative}
.modal-title{font-size:1.05rem;font-weight:800;margin-bottom:16px}
.modal-close{position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.1rem;cursor:pointer;color:var(--tx3)}
.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:.76rem;font-weight:700;color:var(--tx2);margin-bottom:4px}
.form-group textarea{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:9px 12px;font-size:.85rem;font-family:'Nunito',sans-serif;outline:none;resize:vertical}
.form-group textarea:focus{border-color:var(--blue)}
.empty-state{text-align:center;padding:48px;color:var(--tx3)}
.pagination{display:flex;gap:6px;justify-content:center;margin-top:20px;flex-wrap:wrap}
.pagination a,.pagination span{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:.82rem;font-weight:700;background:var(--s1);border:1px solid var(--b1);color:var(--tx2);text-decoration:none;transition:all .15s}
.pagination a:hover{border-color:var(--blue);color:var(--blue)}
.pagination .cur{background:var(--blue);color:#fff;border-color:var(--blue)}
.pagination .dis{opacity:.4}
@media(max-width:768px){.table-wrap{overflow-x:auto}}
</style>
</head>
<body>
<div class="wrap">

  <div class="page-header">
    <div style="display:flex;align-items:center;gap:12px">
      <a href="index.php" class="back-btn">← Admin</a>
      <h1 class="page-title">➕ Depo Vandè</h1>
    </div>
  </div>

  <?php if ($flash): ?>
  <div class="flash-bar <?= str_contains($flash,'✅') ? 'flash-ok' : 'flash-er' ?>"><?= esc($flash) ?></div>
  <?php endif; ?>

  <!-- Statistik -->
  <div class="stats-grid">
    <div class="stat-card"><div class="stat-num"><?= $stats['total'] ?? 0 ?></div><div class="stat-lbl">Total Demann</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#ffd166"><?= $stats['pending'] ?? 0 ?></div><div class="stat-lbl">⏳ Attente</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#06d6a0"><?= $stats['approved'] ?? 0 ?></div><div class="stat-lbl">✅ Apwouve</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#ef476f"><?= $stats['rejected'] ?? 0 ?></div><div class="stat-lbl">❌ Rejte</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#ffd166;font-size:1rem"><?= H((float)($stats['pending_amount'] ?? 0)) ?></div><div class="stat-lbl">💳 Montant Attente</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#06d6a0;font-size:1rem"><?= H((float)($stats['approved_amount'] ?? 0)) ?></div><div class="stat-lbl">💰 Total Krede</div></div>
  </div>

  <!-- Filtre -->
  <div class="toolbar">
    <form method="GET" action="deposits.php" style="display:contents">
      <div>
        <label style="font-size:.74rem;font-weight:700;color:var(--tx3);display:block;margin-bottom:3px">Statut</label>
        <select name="status" class="tb-inp" onchange="this.form.submit()">
          <option value="">Tout statut</option>
          <?php foreach (['PENDING','APPROVED','REJECTED'] as $st): ?>
            <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <a href="deposits.php" class="btn btn-gray">✕ Efase</a>
    </form>
  </div>

  <!-- Tablo -->
  <div class="table-wrap">
    <?php if (empty($deposits)): ?>
    <div class="empty-state"><div style="font-size:2.5rem;margin-bottom:12px">➕</div><strong>Pa gen demann depo</strong></div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Vandè</th>
          <th>Mòn</th>
          <th>Metòd / Referans</th>
          <th>Prèv</th>
          <th>Statut</th>
          <th>Dat</th>
          <th>Aksyon</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($deposits as $dr):
          $sc = $statusColor[$dr['status']] ?? '#888';
        ?>
        <tr>
          <td>
            <div style="font-weight:800;color:var(--tx)"><?= esc($dr['store_name']) ?></div>
            <div style="font-size:.76rem;color:var(--tx3)"><?= esc(trim($dr['seller_name'])) ?></div>
            <div style="font-size:.73rem;color:var(--tx4)"><?= esc($dr['seller_email']) ?></div>
          </td>
          <td>
            <strong style="color:var(--green);font-size:.95rem">+<?= H($dr['amount'], $dr['currency']) ?></strong>
          </td>
          <td>
            <div style="font-weight:700;font-size:.82rem"><?= $methodLabel[$dr['payment_method']] ?? esc($dr['payment_method']) ?></div>
            <div style="font-size:.76rem;color:var(--blue);font-weight:700;font-family:monospace"><?= esc(mb_substr($dr['reference'],0,28)) ?></div>
          </td>
          <td>
            <?php if (!empty($dr['screenshot_url'])): ?>
            <a href="<?= rtrim(SITE_URL,'/') . '/uploads/' . esc($dr['screenshot_url']) ?>" target="_blank" class="btn btn-gray btn-sm">👁️ Wè</a>
            <?php else: ?>
            <span style="color:var(--tx3);font-size:.78rem">—</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge" style="background:<?= $sc ?>22;color:<?= $sc ?>">
              <?= $dr['status'] ?>
            </span>
            <?php if ($dr['admin_note']): ?>
              <div style="font-size:.72rem;color:var(--tx3);margin-top:3px"><?= esc(mb_substr($dr['admin_note'],0,40)) ?>…</div>
            <?php endif; ?>
          </td>
          <td style="font-size:.78rem">
            <?= date('d/m/Y', strtotime($dr['created_at'])) ?><br>
            <span style="color:var(--tx3)"><?= date('H:i', strtotime($dr['created_at'])) ?></span>
          </td>
          <td>
            <?php if ($dr['status'] === 'PENDING' && in_array($dr['payment_method'], $apiMethods, true)): ?>
            <span style="font-size:.75rem;color:var(--tx3)">⏳ Ap tann peman API<br>(otomatik)</span>
            <button class="btn btn-gray btn-sm" style="margin-top:5px" onclick="openReject('<?= $dr['id'] ?>','<?= esc($dr['store_name']) ?>')">
              🗑️ Anile (peman pa fèt)
            </button>
            <?php elseif ($dr['status'] === 'PENDING'): ?>
            <div style="display:flex;gap:5px;flex-wrap:wrap">
              <button class="btn btn-green btn-sm" onclick="openApprove('<?= $dr['id'] ?>','<?= esc($dr['store_name']) ?>','<?= H($dr['amount'], $dr['currency']) ?>')">
                ✅ Apwouve
              </button>
              <button class="btn btn-red btn-sm" onclick="openReject('<?= $dr['id'] ?>','<?= esc($dr['store_name']) ?>')">
                ❌ Rejte
              </button>
            </div>
            <?php elseif ($dr['processed_at']): ?>
            <span style="font-size:.75rem;color:var(--tx3)">
              Trete: <?= date('d/m/Y', strtotime($dr['processed_at'])) ?>
            </span>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- Paginasyon -->
  <?php if ($totalPages > 1):
    function pageUrl3(int $p): string { $q = $_GET; $q['page'] = $p; return '?' . http_build_query($q); }
  ?>
  <div class="pagination">
    <?php if ($page > 1): ?><a href="<?= pageUrl3($page-1) ?>">‹</a><?php else: ?><span class="dis">‹</span><?php endif; ?>
    <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
      <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
      <?php else: ?><a href="<?= pageUrl3($i) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?><a href="<?= pageUrl3($page+1) ?>">›</a><?php else: ?><span class="dis">›</span><?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<!-- MODAL: Apwouve -->
<div class="modal-overlay" id="modal-approve">
  <div class="modal">
    <button class="modal-close" onclick="closeModal('modal-approve')">✕</button>
    <div class="modal-title">✅ Apwouve Depo</div>
    <div id="approve-info" style="background:var(--s3);border-radius:10px;padding:14px;margin-bottom:16px;font-size:.85rem"></div>
    <form method="POST" action="deposits.php">
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="deposit_id" id="approve-id">
      <div class="form-group">
        <label>Nòt (opsyonèl)</label>
        <textarea name="admin_note" rows="2" placeholder="Konfirmasyon, referans tranzaksyon..."></textarea>
      </div>
      <p style="font-size:.78rem;color:var(--tx3);margin-bottom:14px">
        ⚠️ Sa pral kredite balans vandè a otomatikman epi notifye l. Asire ou ke ou verifye prèv pèman an ANVAN ou klike apwouve.
      </p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn btn-gray" onclick="closeModal('modal-approve')">Anile</button>
        <button type="submit" class="btn btn-green">✅ Konfime Apwobason</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL: Rejte -->
<div class="modal-overlay" id="modal-reject">
  <div class="modal">
    <button class="modal-close" onclick="closeModal('modal-reject')">✕</button>
    <div class="modal-title">❌ Rejte Depo</div>
    <p id="reject-info" style="font-size:.85rem;color:var(--tx2);margin-bottom:14px"></p>
    <form method="POST" action="deposits.php">
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="deposit_id" id="reject-id">
      <div class="form-group">
        <label>Rezon rejeksyon *</label>
        <textarea name="admin_note" rows="3" placeholder="Esplike poukisa demann nan rejte..." required></textarea>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn btn-gray" onclick="closeModal('modal-reject')">Anile</button>
        <button type="submit" class="btn btn-red">❌ Rejte Demann</button>
      </div>
    </form>
  </div>
</div>

<script>
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function openApprove(id, store, amount) {
    document.getElementById('approve-id').value = id;
    document.getElementById('approve-info').innerHTML =
        `<strong>Boutik:</strong> ${store}<br><strong>Mòn pou kredite:</strong> <span style="color:var(--green);font-weight:800">${amount}</span>`;
    openModal('modal-approve');
}

function openReject(id, store) {
    document.getElementById('reject-id').value = id;
    document.getElementById('reject-info').textContent = `Rejte demann depo boutik: ${store}`;
    openModal('modal-reject');
}

document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});
</script>
</body>
</html>
