<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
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
function H(float $n): string { return 'HTG ' . number_format($n, 0, '.', ','); }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

$flash = '';

// ── POST ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $wid    = trim($_POST['withdrawal_id'] ?? '');
    $note   = trim($_POST['admin_note']    ?? '');

    if ($action === 'approve' && $wid) {
        try {
            $db->beginTransaction();
            // Chaje demann nan + tip metòd peman ki gen ladan l
            $wr = $db->prepare("
                SELECT w.*, pm.type AS pm_type, pm.account_number AS pm_account, s.user_id AS seller_user_id
                FROM withdrawal_requests w
                LEFT JOIN wallet_payment_methods pm ON pm.id = w.payment_method_id
                JOIN sellers s ON s.id = w.seller_id
                WHERE w.id=? AND w.status='PENDING'
            ");
            $wr->execute([$wid]); $wr = $wr->fetch();
            if ($wr) {
                $stripeTransferId = null;

                // ── Si se Kat Bancaire (Stripe Connect): f\u00e8 TRANSF\u00c8 R\u00c8L OTOMATIK ──
                // Lòt metòd yo (MonCash/NatCash) rete manyèl — admin voye lajan
                // limenm anvan li klike apwouve, jan li te toujou fèt.
                if (($wr['pm_type'] ?? '') === 'STRIPE_CONNECT') {
                    require_once __DIR__ . '/../../../config/payment_methods.php';
                    $creds    = getPaymentApiCredentials('STRIPE');
                    $autoload = __DIR__ . '/../../../Stripe-payment-with-PHP-master/Stripe-payment-with-PHP-master/stripe/vendor/autoload.php';
                    if (empty($creds['api_secret']) || !file_exists($autoload)) {
                        throw new \Exception('Stripe pa konfigire — pa t kapab fè transfè a.');
                    }
                    require_once $autoload;
                    \Stripe\Stripe::setApiKey($creds['api_secret']);

                    // Menm taux konvèsyon ak checkout/stripe_payment.php
                    define('RATE_HTG_TO_USD_WDL', 130.0);
                    $amountUSD = round(((float)$wr['net_amount']) / RATE_HTG_TO_USD_WDL, 2);
                    if ($amountUSD < 0.50) $amountUSD = 0.50;
                    $cents = (int) round($amountUSD * 100);

                    $transfer = \Stripe\Transfer::create([
                        'amount'      => $cents,
                        'currency'    => 'usd',
                        'destination' => $wr['pm_account'],
                        'description' => 'HorizonStore — Retrait vandè #' . $wid,
                        'metadata'    => ['withdrawal_id' => $wid, 'seller_id' => $wr['seller_id']],
                    ]);
                    $stripeTransferId = $transfer->id;
                }

                // Mete statut a APPROVED
                $db->prepare("UPDATE withdrawal_requests SET status='APPROVED', admin_note=?, stripe_transfer_id=?, processed_at=NOW(), processed_by=? WHERE id=?")
                   ->execute([$note, $stripeTransferId, $user['id'], $wid]);
                // Dedui balans vandè a
                $col = $wr['currency'] === 'USD' ? 'balance_usd' : 'balance_htg';
                $db->prepare("UPDATE wallets SET $col = $col - ? WHERE user_id=?")
                   ->execute([$wr['amount'], $wr['seller_user_id']]);
                // Ajoute tranzaksyon
                $db->prepare("INSERT INTO wallet_transactions (id,user_id,type,amount,currency,net_amount,description,reference_id,status) VALUES (?,?,?,?,?,?,?,?,?)")
                   ->execute([uuid(), $wr['seller_user_id'], 'DEBIT', $wr['amount'], $wr['currency'], $wr['net_amount'],
                              $stripeTransferId ? 'Retrait — Stripe Transfer ' . $stripeTransferId : 'Retrait apwouve pa admin', $wid, 'COMPLETED']);
                // Notifye vandè a
                sendNotification('WITHDRAWAL_APPROVED', '💰 Retrait Apwouve!',
                    "Demann retrait HTG " . number_format($wr['amount']) . " ou apwouve. Ou pral resevwa HTG " . number_format($wr['net_amount']) . " (frè 3% dedui).",
                    $wr['seller_user_id'], $wr['seller_id']);
                // Voye imel
                $uRow = $db->prepare("SELECT email, name, prenom FROM users WHERE id = (SELECT user_id FROM sellers WHERE id=?)");
                $uRow->execute([$wr['seller_id']]); $uRow = $uRow->fetch();
                if ($uRow) sendWithdrawalEmail($uRow['email'], $uRow['prenom'] ?: $uRow['name'], (float)$wr['amount'], (float)$wr['net_amount']);
                // ── Frè 3% sou wallet HS platfòm ────────────────────
                $storeRow = $db->prepare("SELECT store_name FROM sellers WHERE id=?");
                $storeRow->execute([$wr['seller_id']]); $storeRow = $storeRow->fetch();
                creditHSWithdrawalFee($db, (float)$wr['fee'], $wid, $storeRow['store_name'] ?? '');
                $db->commit();
                logAdmin('WITHDRAWAL_APPROVE','withdrawal',$wid, "Mòn: " . H($wr['amount']) . ($stripeTransferId ? " | Stripe:{$stripeTransferId}" : ''));
                $flash = $stripeTransferId
                    ? "✅ Transfè Stripe reyisi ({$stripeTransferId}) — vandè notifye!"
                    : "✅ Retrait apwouve — vandè notifye!";
            }
        } catch (\Exception $e) {
            try { $db->rollBack(); } catch (\Exception $e2) {}
            $flash = "Erè: " . $e->getMessage();
        }
    }

    if ($action === 'reject' && $wid) {
        $db->prepare("UPDATE withdrawal_requests SET status='REJECTED', admin_note=?, processed_at=NOW(), processed_by=? WHERE id=?")
           ->execute([$note ?: 'Rejte pa admin', $user['id'], $wid]);
        // Jwenn seller_id pou notifye
        $wr = $db->prepare("SELECT w.seller_id, w.amount, s.user_id AS seller_user_id FROM withdrawal_requests w JOIN sellers s ON s.id = w.seller_id WHERE w.id=?");
        $wr->execute([$wid]); $wr = $wr->fetch();
        if ($wr) {
            sendNotification('WITHDRAWAL_REJECTED', '❌ Retrait Rejte',
                "Demann retrait HTG " . number_format($wr['amount']) . " rejte. Rezon: $note",
                $wr['seller_user_id'], $wr['seller_id']);
        }
        logAdmin('WITHDRAWAL_REJECT','withdrawal',$wid,"Rezon: $note");
        $flash = "Retrait rejte.";
    }

    header("Location: withdrawals.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Filtre ──────────────────────────────────────────────────────
$statusFilter = $_GET['status'] ?? '';
$page    = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;

$where  = ['1=1'];
$params = [];
if ($statusFilter) { $where[] = "w.status = ?"; $params[] = $statusFilter; }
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
        SUM(CASE WHEN status='APPROVED' THEN net_amount ELSE 0 END) AS paid_amount
    FROM withdrawal_requests")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) { $stats = []; }

// Total pou paginasyon
$total = 0;
try {
    $cs = $db->prepare("SELECT COUNT(*) FROM withdrawal_requests w WHERE $whereSQL");
    $cs->execute($params); $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Demann retrait yo
$withdrawals = [];
try {
    $st = $db->prepare("
        SELECT w.*,
               s.store_name,
               CONCAT(COALESCE(u.prenom,''),' ',u.name) AS seller_name,
               u.email AS seller_email, u.telephone AS seller_tel,
               pm.type AS pm_type, pm.label AS pm_label, pm.account_number AS pm_account,
               CONCAT(COALESCE(adm.prenom,''),' ',adm.name) AS processed_by_name
        FROM withdrawal_requests w
        JOIN sellers s ON s.id = w.seller_id
        JOIN users u ON u.id = s.user_id
        LEFT JOIN wallet_payment_methods pm ON pm.id = w.payment_method_id
        LEFT JOIN users adm ON w.processed_by = adm.id
        WHERE $whereSQL
        ORDER BY w.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $st->execute($params);
    $withdrawals = $st->fetchAll();
} catch (\Exception $e) {}

$statusColor = ['PENDING'=>'#ffd166','APPROVED'=>'#06d6a0','PROCESSING'=>'#4cc9f0','REJECTED'=>'#ef476f','COMPLETED'=>'#06d6a0'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Retrait Vandè — Admin HorizonStore</title>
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
.info-row{display:flex;gap:8px;margin-bottom:8px;align-items:baseline}
.info-lbl{font-size:.76rem;color:var(--tx3);font-weight:700;min-width:120px}
.info-val{font-size:.84rem;color:var(--tx);font-weight:600}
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
      <h1 class="page-title">💰 Retrait Vandè</h1>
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
    <div class="stat-card"><div class="stat-num" style="color:#ffd166;font-size:1rem"><?= H($stats['pending_amount'] ?? 0) ?></div><div class="stat-lbl">💳 Montant Attente</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#06d6a0;font-size:1rem"><?= H($stats['paid_amount'] ?? 0) ?></div><div class="stat-lbl">💰 Total Peye</div></div>
  </div>

  <!-- Filtre -->
  <div class="toolbar">
    <form method="GET" action="withdrawals.php" style="display:contents">
      <div>
        <label style="font-size:.74rem;font-weight:700;color:var(--tx3);display:block;margin-bottom:3px">Statut</label>
        <select name="status" class="tb-inp" onchange="this.form.submit()">
          <option value="">Tout statut</option>
          <?php foreach (['PENDING','APPROVED','REJECTED','COMPLETED'] as $st): ?>
            <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <a href="withdrawals.php" class="btn btn-gray">✕ Efase</a>
    </form>
  </div>

  <!-- Tablo -->
  <div class="table-wrap">
    <?php if (empty($withdrawals)): ?>
    <div class="empty-state"><div style="font-size:2.5rem;margin-bottom:12px">💸</div><strong>Pa gen demann retrait</strong></div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Vandè</th>
          <th>Mòn</th>
          <th>Net (aprè frè)</th>
          <th>Metòd Pèman</th>
          <th>Statut</th>
          <th>Dat</th>
          <th>Trete pa</th>
          <th>Aksyon</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($withdrawals as $wr):
          $sc = $statusColor[$wr['status']] ?? '#888';
        ?>
        <tr>
          <td>
            <div style="font-weight:800;color:var(--tx)"><?= esc($wr['store_name']) ?></div>
            <div style="font-size:.76rem;color:var(--tx3)"><?= esc(trim($wr['seller_name'])) ?></div>
            <div style="font-size:.73rem;color:var(--tx4)"><?= esc($wr['seller_email']) ?></div>
          </td>
          <td>
            <strong style="color:var(--gold);font-size:.95rem"><?= H($wr['amount']) ?></strong>
            <div style="font-size:.72rem;color:var(--tx3)"><?= esc($wr['currency']) ?></div>
          </td>
          <td>
            <strong style="color:var(--green)"><?= H($wr['net_amount']) ?></strong>
            <div style="font-size:.72rem;color:var(--tx3)">Frè: <?= H($wr['fee']) ?></div>
          </td>
          <td>
            <div style="font-weight:700;font-size:.82rem"><?= esc($wr['pm_type'] ?? '—') ?></div>
            <div style="font-size:.76rem;color:var(--tx3)"><?= esc($wr['pm_label'] ?? '') ?></div>
            <div style="font-size:.76rem;color:var(--blue);font-weight:700"><?= esc($wr['pm_account'] ?? '') ?></div>
            <?php if (($wr['pm_type'] ?? '') === 'STRIPE_CONNECT'): ?>
            <span class="badge" style="background:#635bff22;color:#635bff;margin-top:3px;display:inline-block">⚡ Otomatik</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge" style="background:<?= $sc ?>22;color:<?= $sc ?>">
              <?= $wr['status'] ?>
            </span>
            <?php if ($wr['stripe_transfer_id'] ?? null): ?>
              <div style="font-size:.68rem;color:#635bff;margin-top:3px;font-family:monospace"><?= esc($wr['stripe_transfer_id']) ?></div>
            <?php endif; ?>
            <?php if ($wr['admin_note']): ?>
              <div style="font-size:.72rem;color:var(--tx3);margin-top:3px"><?= esc(mb_substr($wr['admin_note'],0,40)) ?>…</div>
            <?php endif; ?>
          </td>
          <td style="font-size:.78rem">
            <?= date('d/m/Y', strtotime($wr['created_at'])) ?><br>
            <span style="color:var(--tx3)"><?= date('H:i', strtotime($wr['created_at'])) ?></span>
          </td>
          <td style="font-size:.78rem">
            <?php $pbName = trim($wr['processed_by_name'] ?? ''); ?>
            <?= $pbName !== '' ? esc($pbName) : '<span style="color:var(--tx4)">—</span>' ?>
          </td>
          <td>
            <?php if ($wr['status'] === 'PENDING'): ?>
            <div style="display:flex;gap:5px;flex-wrap:wrap">
              <button class="btn btn-green btn-sm" onclick="openApprove('<?= $wr['id'] ?>','<?= esc($wr['store_name']) ?>','<?= H($wr['net_amount']) ?>',<?= (($wr['pm_type'] ?? '') === 'STRIPE_CONNECT') ? 'true' : 'false' ?>)">
                ✅ Apwouve
              </button>
              <button class="btn btn-red btn-sm" onclick="openReject('<?= $wr['id'] ?>','<?= esc($wr['store_name']) ?>')">
                ❌ Rejte
              </button>
            </div>
            <?php elseif ($wr['processed_at']): ?>
            <span style="font-size:.75rem;color:var(--tx3)">
              Trete: <?= date('d/m/Y', strtotime($wr['processed_at'])) ?>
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
    <div class="modal-title">✅ Apwouve Retrait</div>
    <div id="approve-info" style="background:var(--s3);border-radius:10px;padding:14px;margin-bottom:16px;font-size:.85rem"></div>
    <form method="POST" action="withdrawals.php">
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="withdrawal_id" id="approve-id">
      <div class="form-group">
        <label>Nòt (opsyonèl)</label>
        <textarea name="admin_note" rows="2" placeholder="Konfirmasyon, referans tranzaksyon..."></textarea>
      </div>
      <p id="approve-warn" style="font-size:.78rem;color:var(--tx3);margin-bottom:14px">
        ⚠️ Sa pral dedui balans vandè a epi notifye l otomatikman. Asire ou ke ou voye lajan an ANVAN ou klike apwouve.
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
    <div class="modal-title">❌ Rejte Retrait</div>
    <p id="reject-info" style="font-size:.85rem;color:var(--tx2);margin-bottom:14px"></p>
    <form method="POST" action="withdrawals.php">
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="withdrawal_id" id="reject-id">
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

function openApprove(id, store, amount, isStripe) {
    document.getElementById('approve-id').value = id;
    document.getElementById('approve-info').innerHTML =
        `<strong>Boutik:</strong> ${store}<br><strong>Mòn net à payer:</strong> <span style="color:var(--green);font-weight:800">${amount}</span>`;
    var warn = document.getElementById('approve-warn');
    warn.innerHTML = isStripe
        ? '⚡ <strong>Otomatik:</strong> klike "Konfime" ap fè yon transfè Stripe RÈL kounye a, dirèkteman sou kont bankè vandè a. Pa gen anyen pou voye manyèlman.'
        : '⚠️ Sa pral dedui balans vandè a epi notifye l otomatikman. Asire ou ke ou voye lajan an ANVAN ou klike apwouve.';
    openModal('modal-approve');
}

function openReject(id, store) {
    document.getElementById('reject-id').value = id;
    document.getElementById('reject-info').textContent = `Rejte demann retrait boutik: ${store}`;
    openModal('modal-reject');
}

document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});
</script>
</body>
</html>