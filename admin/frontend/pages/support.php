<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
$actor = requireAdminOrPerm('manage_support');

$db = getDB();

function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

$flash = '';

// ── POST ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $tid    = trim($_POST['ticket_id'] ?? '');

    if ($action === 'reply_ticket' && $tid) {
        $reply = trim($_POST['admin_reply'] ?? '');
        if ($reply) {
            $ticket = $db->prepare("SELECT * FROM support_tickets WHERE id=?");
            $ticket->execute([$tid]);
            $ticket = $ticket->fetch();
            if ($ticket) {
                $db->prepare("UPDATE support_tickets SET admin_reply=?, replied_at=NOW(), status='CLOSED', is_read=1 WHERE id=?")
                   ->execute([$reply, $tid]);

                $channelsSent = [];

                // 1. Imel
                if (!empty($ticket['email']) && filter_var($ticket['email'], FILTER_VALIDATE_EMAIL)) {
                    $emailOk = sendSupportReplyEmail(
                        $ticket['email'],
                        !empty($ticket['name']) ? $ticket['name'] : 'Kliyan',
                        $reply, $ticket['message'] ?? '', $ticket['subject'] ?? ''
                    );
                    if ($emailOk) $channelsSent[] = 'Imel';
                }

                // 2. Notifikasyon nan-app
                if (!empty($ticket['user_id'])) {
                    sendNotification(
                        'TICKET_REPLY',
                        '✉️ Repons sou ticket ou a',
                        'Nou reponn sou « ' . mb_substr($ticket['subject'] ?? '', 0, 60) . ' »',
                        $ticket['user_id'],
                        null,
                        ['ticket_id' => $tid]
                    );
                    $channelsSent[] = 'Notifikasyon platfòm';
                }

                logAdminAction('REPLY_TICKET', 'support_ticket', $tid, 'Repons voye');
                $sentSummary = !empty($channelsSent) ? implode(' · ', $channelsSent) : '(pa gen kanal konfigire)';
                $flash = "✅ Repons voye — $sentSummary";
            }
        } else {
            $flash = "Erè: Ekri yon repons anvan ou voye.";
        }
    }

    if ($action === 'close_ticket' && $tid) {
        $db->prepare("UPDATE support_tickets SET status='CLOSED', is_read=1 WHERE id=?")->execute([$tid]);
        logAdminAction('CLOSE_TICKET', 'support_ticket', $tid, 'Ticket fèmen san repons');
        $flash = "🔒 Ticket fèmen.";
    }

    if ($action === 'reopen_ticket' && $tid) {
        $db->prepare("UPDATE support_tickets SET status='OPEN' WHERE id=?")->execute([$tid]);
        logAdminAction('REOPEN_TICKET', 'support_ticket', $tid, 'Ticket relouvri');
        $flash = "🔓 Ticket relouvri.";
    }

    if ($action === 'mark_read' && $tid) {
        $db->prepare("UPDATE support_tickets SET is_read=1 WHERE id=?")->execute([$tid]);
        $flash = "✅ Make li.";
    }

    header("Location: support.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Filtre ──────────────────────────────────────────────────────
$statusFilter = $_GET['status'] ?? '';
$search       = trim($_GET['q'] ?? '');
$page    = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;

$where  = ['1=1'];
$params = [];
if ($statusFilter === 'OPEN' || $statusFilter === 'CLOSED') { $where[] = "status = ?"; $params[] = $statusFilter; }
if ($statusFilter === 'unread') { $where[] = "is_read = 0"; }
if ($search !== '') {
    $where[] = "(name LIKE ? OR email LIKE ? OR subject LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
$whereSQL = implode(' AND ', $where);

// Statistik
$stats = ['total'=>0,'open'=>0,'closed'=>0,'unread'=>0];
try {
    $stats = $db->query("SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status='OPEN' THEN 1 ELSE 0 END) AS open,
        SUM(CASE WHEN status='CLOSED' THEN 1 ELSE 0 END) AS closed,
        SUM(CASE WHEN is_read=0 THEN 1 ELSE 0 END) AS unread
    FROM support_tickets")->fetch(PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

// Total pou paginasyon
$total = 0;
try {
    $cs = $db->prepare("SELECT COUNT(*) FROM support_tickets WHERE $whereSQL");
    $cs->execute($params); $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Tikèt yo
$tickets = [];
try {
    $st = $db->prepare("
        SELECT * FROM support_tickets
        WHERE $whereSQL
        ORDER BY is_read ASC, created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $st->execute($params);
    $tickets = $st->fetchAll();
} catch (\Exception $e) {}

$statusColor = ['OPEN'=>'#ffd166','CLOSED'=>'#06d6a0'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sipò Kliyan — Admin HorizonStore</title>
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
.unread-row td{background:rgba(67,97,238,.04)}
.badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:50px;font-size:.7rem;font-weight:800;white-space:nowrap}
.flash-bar{padding:12px 20px;border-radius:var(--rs);margin-bottom:20px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;align-items:center;justify-content:center;padding:20px}
.modal-overlay.open{display:flex}
.modal{background:var(--s1);border-radius:var(--r);padding:24px;width:100%;max-width:560px;max-height:88vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.25);position:relative}
.modal-title{font-size:1.05rem;font-weight:800;margin-bottom:16px}
.modal-close{position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.1rem;cursor:pointer;color:var(--tx3)}
.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:.76rem;font-weight:700;color:var(--tx2);margin-bottom:4px}
.form-group textarea{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:9px 12px;font-size:.85rem;font-family:'Nunito',sans-serif;outline:none;resize:vertical}
.form-group textarea:focus{border-color:var(--blue)}
.msg-box{background:var(--s3);border-radius:10px;padding:14px;margin-bottom:14px;font-size:.85rem;line-height:1.5;white-space:pre-wrap}
.reply-box{background:rgba(6,214,160,.08);border-left:3px solid var(--green);border-radius:0 10px 10px 0;padding:14px;margin-bottom:14px;font-size:.85rem;line-height:1.5;white-space:pre-wrap}
.info-row{display:flex;gap:8px;margin-bottom:6px;align-items:baseline;flex-wrap:wrap}
.info-lbl{font-size:.76rem;color:var(--tx3);font-weight:700;min-width:80px}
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
      <a href="<?= $actor['type'] === 'SUB_ADMIN' ? 'sub_dashboard.php' : 'index.php' ?>" class="back-btn">← <?= $actor['type'] === 'SUB_ADMIN' ? 'Sous Admin' : 'Admin' ?></a>
      <h1 class="page-title">🎧 Sipò Kliyan</h1>
      <?php if ($actor['type'] === 'SUB_ADMIN'): ?>
      <span class="badge" style="background:#7209b722;color:#7209b7">🛡️ <?= esc($actor['name']) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($flash): ?>
  <div class="flash-bar <?= str_contains($flash,'✅')||str_contains($flash,'🔓') ? 'flash-ok' : 'flash-er' ?>"><?= esc($flash) ?></div>
  <?php endif; ?>

  <!-- Statistik -->
  <div class="stats-grid">
    <div class="stat-card"><div class="stat-num"><?= $stats['total'] ?? 0 ?></div><div class="stat-lbl">Total Tikèt</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#ffd166"><?= $stats['open'] ?? 0 ?></div><div class="stat-lbl">⏳ Ouvè</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#06d6a0"><?= $stats['closed'] ?? 0 ?></div><div class="stat-lbl">✅ Fèmen</div></div>
    <div class="stat-card"><div class="stat-num" style="color:#4361ee"><?= $stats['unread'] ?? 0 ?></div><div class="stat-lbl">🔵 Pa li</div></div>
  </div>

  <!-- Filtre -->
  <div class="toolbar">
    <form method="GET" action="support.php" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;flex:1">
      <div>
        <label style="font-size:.74rem;font-weight:700;color:var(--tx3);display:block;margin-bottom:3px">Statut</label>
        <select name="status" class="tb-inp" onchange="this.form.submit()">
          <option value="">Tout statut</option>
          <option value="OPEN"   <?= $statusFilter==='OPEN'   ? 'selected':'' ?>>Ouvè</option>
          <option value="CLOSED" <?= $statusFilter==='CLOSED' ? 'selected':'' ?>>Fèmen</option>
          <option value="unread" <?= $statusFilter==='unread' ? 'selected':'' ?>>Pa li</option>
        </select>
      </div>
      <div style="flex:1;min-width:180px">
        <label style="font-size:.74rem;font-weight:700;color:var(--tx3);display:block;margin-bottom:3px">Chache</label>
        <input type="text" name="q" class="tb-inp" style="width:100%" placeholder="Non, imel, sijè..." value="<?= esc($search) ?>">
      </div>
      <button type="submit" class="btn btn-blue">🔍 Chache</button>
      <a href="support.php" class="btn btn-gray">✕ Efase</a>
    </form>
  </div>

  <!-- Tablo -->
  <div class="table-wrap">
    <?php if (empty($tickets)): ?>
    <div class="empty-state"><div style="font-size:2.5rem;margin-bottom:12px">🎧</div><strong>Pa gen tikèt sipò</strong></div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Kliyan</th>
          <th>Sijè</th>
          <th>Estatè</th>
          <th>Dat</th>
          <th>Aksyon</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tickets as $tk):
          $sc = $statusColor[$tk['status']] ?? '#888';
          $isUnread = empty($tk['is_read']);
        ?>
        <tr class="<?= $isUnread ? 'unread-row' : '' ?>">
          <td>
            <div style="font-weight:800;color:var(--tx)"><?= esc($tk['name'] ?: 'Anonim') ?> <?= $isUnread ? '🔵' : '' ?></div>
            <div style="font-size:.76rem;color:var(--tx3)"><?= esc($tk['email'] ?? '') ?></div>
            <?php if (!empty($tk['phone'])): ?><div style="font-size:.73rem;color:var(--tx4)">📞 <?= esc($tk['phone']) ?></div><?php endif; ?>
          </td>
          <td style="max-width:280px">
            <div style="font-weight:700;font-size:.84rem"><?= esc(mb_substr($tk['subject'] ?? '—', 0, 60)) ?></div>
            <div style="font-size:.76rem;color:var(--tx3)"><?= esc(mb_substr($tk['message'] ?? '', 0, 70)) ?>…</div>
          </td>
          <td>
            <span class="badge" style="background:<?= $sc ?>22;color:<?= $sc ?>"><?= $tk['status'] ?></span>
            <?php if (!empty($tk['admin_reply'])): ?>
              <div style="font-size:.7rem;color:var(--green);margin-top:3px;font-weight:700">✓ Repons voye</div>
            <?php endif; ?>
          </td>
          <td style="font-size:.78rem">
            <?= date('d/m/Y', strtotime($tk['created_at'])) ?><br>
            <span style="color:var(--tx3)"><?= date('H:i', strtotime($tk['created_at'])) ?></span>
          </td>
          <td>
            <button class="btn btn-blue btn-sm"
              data-ticket='<?= esc(json_encode($tk)) ?>'
              onclick="openTicket(this)">
              💬 Wè / Reponn
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- Paginasyon -->
  <?php if ($totalPages > 1):
    function pageUrlSup(int $p): string { $q = $_GET; $q['page'] = $p; return '?' . http_build_query($q); }
  ?>
  <div class="pagination">
    <?php if ($page > 1): ?><a href="<?= pageUrlSup($page-1) ?>">‹</a><?php else: ?><span class="dis">‹</span><?php endif; ?>
    <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
      <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
      <?php else: ?><a href="<?= pageUrlSup($i) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?><a href="<?= pageUrlSup($page+1) ?>">›</a><?php else: ?><span class="dis">›</span><?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<!-- MODAL: Wè / Reponn Tikèt -->
<div class="modal-overlay" id="modal-ticket">
  <div class="modal">
    <button class="modal-close" onclick="closeModal('modal-ticket')">✕</button>
    <div class="modal-title">💬 Tikèt Sipò</div>

    <div class="info-row"><span class="info-lbl">Kliyan</span><span class="info-val" id="tk-name"></span></div>
    <div class="info-row"><span class="info-lbl">Imel</span><span class="info-val" id="tk-email"></span></div>
    <div class="info-row" id="tk-phone-row" style="display:none"><span class="info-lbl">Telefòn</span><span class="info-val" id="tk-phone"></span></div>
    <div class="info-row"><span class="info-lbl">Sijè</span><span class="info-val" id="tk-subject"></span></div>

    <label style="font-size:.76rem;font-weight:700;color:var(--tx2);margin:10px 0 4px;display:block">Mesaj orijinal</label>
    <div class="msg-box" id="tk-message"></div>

    <div id="tk-reply-wrap" style="display:none">
      <label style="font-size:.76rem;font-weight:700;color:var(--tx2);margin-bottom:4px;display:block">✓ Repons ki te voye deja</label>
      <div class="reply-box" id="tk-reply"></div>
    </div>

    <form method="POST" action="support.php" id="form-reply">
      <input type="hidden" name="action" value="reply_ticket">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="ticket_id" id="tk-id">
      <div class="form-group">
        <label>Ekri yon repons (ap voye pa imel + notifikasyon)</label>
        <textarea name="admin_reply" rows="4" placeholder="Ekri repons ou bay kliyan an..." required></textarea>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
        <button type="button" class="btn btn-gray" id="tk-reopen-btn" onclick="quickAction('reopen_ticket')">🔓 Relouvri</button>
        <button type="button" class="btn btn-gray" id="tk-close-btn" onclick="quickAction('close_ticket')">🔒 Fèmen san repons</button>
        <button type="submit" class="btn btn-blue">✉️ Voye Repons</button>
      </div>
    </form>
  </div>
</div>

<!-- Fòm kache pou aksyon rapid (close/reopen) -->
<form method="POST" action="support.php" id="form-quick" style="display:none">
  <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
  <input type="hidden" name="action" id="qa-action">
  <input type="hidden" name="ticket_id" id="qa-id">
</form>

<script>
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function openTicket(btn) {
    const tk = JSON.parse(btn.getAttribute('data-ticket'));
    document.getElementById('tk-id').value = tk.id;
    document.getElementById('tk-name').textContent    = tk.name || 'Anonim';
    document.getElementById('tk-email').textContent   = tk.email || '—';
    document.getElementById('tk-subject').textContent = tk.subject || '—';
    document.getElementById('tk-message').textContent = tk.message || '';

    if (tk.phone) {
        document.getElementById('tk-phone-row').style.display = 'flex';
        document.getElementById('tk-phone').textContent = tk.phone;
    } else {
        document.getElementById('tk-phone-row').style.display = 'none';
    }

    if (tk.admin_reply) {
        document.getElementById('tk-reply-wrap').style.display = 'block';
        document.getElementById('tk-reply').textContent = tk.admin_reply;
    } else {
        document.getElementById('tk-reply-wrap').style.display = 'none';
    }

    document.getElementById('tk-reopen-btn').style.display = (tk.status === 'CLOSED') ? 'inline-flex' : 'none';
    document.getElementById('tk-close-btn').style.display  = (tk.status === 'OPEN')   ? 'inline-flex' : 'none';

    document.getElementById('qa-id').value = tk.id;
    openModal('modal-ticket');
}

function quickAction(action) {
    document.getElementById('qa-action').value = action;
    document.getElementById('form-quick').submit();
}

document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});
</script>
</body>
</html>
