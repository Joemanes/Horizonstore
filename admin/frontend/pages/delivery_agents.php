<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
requireAdmin();
$db   = getDB();
$user = currentUser();

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $agentId = $_POST['agent_id'] ?? '';

    if ($action === 'approve') {
        $a = $db->prepare("SELECT * FROM delivery_agents WHERE id=?");
        $a->execute([$agentId]);
        $a = $a->fetch();
        if ($a) {
            $code = generateAgentCode();
            $pass = generateAgentPassword($a['last_name'], $a['first_name']);
            $db->prepare("UPDATE delivery_agents SET status='APPROVED', agent_code=?, password=?, must_change_password=1, approved_by=?, approved_at=NOW(), rejection_reason=NULL WHERE id=?")
               ->execute([$code, password_hash($pass, PASSWORD_DEFAULT), $user['id'], $agentId]);

            // 1) Notifikasyon sou platfòm nan (vandè a wè l nan dashboard li)
            $notifBody = "Ajan {$a['first_name']} {$a['last_name']} apwouve.\nKòd Ajan: {$code}\nModpas: {$pass}\n(Ajan an dwe chanje modpas la lè li konekte premye fwa.)";
            sendNotification('agent_approved', 'Ajan Livrezon Apwouve', $notifBody, null, $a['seller_id'], ['agent_id' => $agentId, 'agent_code' => $code]);

            // 2) Imèl imedya bay vandè a ak kòd + modpas la
            $sendStatus = '';
            $seller = $db->prepare("SELECT s.store_name, u.email, u.name FROM sellers s JOIN users u ON u.id = s.user_id WHERE s.id=?");
            $seller->execute([$a['seller_id']]);
            $seller = $seller->fetch();
            if ($seller && !empty($seller['email'])) {
                $sent = sendAgentCredentialsEmail($seller['email'], $seller['store_name'] ?: $seller['name'], "{$a['first_name']} {$a['last_name']}", $code, $pass, false);
                $sendStatus = $sent ? ' 📧 Imèl voye bay vandè a.' : ' ⚠️ Imèl pa t kapab voye (verifye konfigirasyon SMTP).';
            } else {
                $sendStatus = ' ⚠️ Pa jwenn imèl vandè a — voye kòd la manyèlman.';
            }

            $flash = ['t'=>'s','m'=>"✅ Ajan apwouve! Kòd: {$code} — Modpas: {$pass} (montre sa a bay vandè a kounye a, li pap parèt ankò).{$sendStatus}"];
        }
    }

    if ($action === 'reject') {
        $reason = trim($_POST['reason'] ?? 'Pa presize');
        $a = $db->prepare("SELECT seller_id, first_name, last_name FROM delivery_agents WHERE id=?");
        $a->execute([$agentId]); $a = $a->fetch();
        $db->prepare("UPDATE delivery_agents SET status='REJECTED', rejection_reason=? WHERE id=?")->execute([$reason, $agentId]);
        if ($a) sendNotification('agent_rejected', 'Ajan Livrezon Rejte', "Demann ajan {$a['first_name']} {$a['last_name']} rejte: {$reason}", null, $a['seller_id'], ['agent_id' => $agentId]);
        $flash = ['t'=>'w','m'=>'🚫 Ajan rejte.'];
    }

    if ($action === 'suspend') {
        $active = (int)($_POST['active'] ?? 0);
        $db->prepare("UPDATE delivery_agents SET is_active=? WHERE id=?")->execute([$active, $agentId]);
        $flash = ['t'=>'s','m'=> $active ? '✅ Ajan reyaktive!' : '⏸ Ajan sispann!'];
    }

    if ($action === 'reset_pass') {
        $a = $db->prepare("SELECT last_name, first_name, seller_id, agent_code FROM delivery_agents WHERE id=?");
        $a->execute([$agentId]); $a = $a->fetch();
        if ($a) {
            $pass = generateAgentPassword($a['last_name'], $a['first_name']);
            $db->prepare("UPDATE delivery_agents SET password=?, must_change_password=1 WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT), $agentId]);

            // Notifikasyon sou platfòm nan
            sendNotification('agent_pass_reset', 'Nouvo Modpas Ajan', "Nouvo modpas pou ajan {$a['first_name']} {$a['last_name']} ({$a['agent_code']}): {$pass}", null, $a['seller_id'], ['agent_id' => $agentId]);

            // Imèl bay vandè a
            $sendStatus = '';
            $seller = $db->prepare("SELECT s.store_name, u.email, u.name FROM sellers s JOIN users u ON u.id = s.user_id WHERE s.id=?");
            $seller->execute([$a['seller_id']]);
            $seller = $seller->fetch();
            if ($seller && !empty($seller['email'])) {
                $sent = sendAgentCredentialsEmail($seller['email'], $seller['store_name'] ?: $seller['name'], "{$a['first_name']} {$a['last_name']}", $a['agent_code'], $pass, true);
                $sendStatus = $sent ? ' 📧 Imèl voye bay vandè a.' : ' ⚠️ Imèl pa t kapab voye (verifye konfigirasyon SMTP).';
            } else {
                $sendStatus = ' ⚠️ Pa jwenn imèl vandè a — voye kòd la manyèlman.';
            }
            $flash = ['t'=>'s','m'=>"🔑 Nouvo modpas: {$pass}{$sendStatus}"];
        }
    }
}

$agents = $db->query("SELECT da.*, s.store_name FROM delivery_agents da LEFT JOIN sellers s ON s.id=da.seller_id ORDER BY (da.status='PENDING') DESC, da.created_at DESC")->fetchAll();

function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
$STATUS = [
    'PENDING'   => ['⏳ Ap tann', '#fb8500'],
    'APPROVED'  => ['✅ Apwouve', '#06d6a0'],
    'REJECTED'  => ['🚫 Rejte', '#ef476f'],
    'SUSPENDED' => ['⏸ Sispann', '#8385a8'],
];
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Ajan Livrezon — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@700;800;900&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--b1:#e4e6f0;--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffb703;--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--r:14px;--shadow:0 4px 20px rgba(67,97,238,.1);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh}
.wrap{max-width:980px;margin:0 auto;padding:32px 20px 60px}
.pg-title{font-family:'Barlow',sans-serif;font-size:24px;font-weight:900;display:flex;align-items:center;gap:10px;margin-bottom:4px}
.pg-sub{font-size:12px;color:var(--tx3);margin-bottom:24px}
.back{display:inline-flex;gap:6px;font-size:12.5px;color:var(--tx3);text-decoration:none;margin-bottom:14px}
.card{background:var(--s1);border:1.5px solid var(--b1);border-radius:16px;padding:16px 18px;box-shadow:var(--shadow);margin-bottom:14px}
.card.pending{border-color:var(--gold)}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
.name{font-size:15px;font-weight:800}
.meta{font-size:11.5px;color:var(--tx3);margin-top:3px;line-height:1.6}
.badge{font-size:11px;font-weight:800;padding:4px 11px;border-radius:20px;color:#fff;white-space:nowrap}
.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.btn{padding:7px 15px;border-radius:9px;font-weight:700;font-size:12px;border:none;cursor:pointer;font-family:'Nunito',sans-serif}
.btn-s{background:var(--green);color:#fff}
.btn-d{background:var(--red);color:#fff}
.btn-g{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx2)}
.docimg{width:70px;height:70px;object-fit:cover;border-radius:10px;border:1.5px solid var(--b1);margin-top:8px}
.empty{text-align:center;padding:60px 20px;color:var(--tx3)}
.flash{padding:13px 16px;border-radius:12px;margin-bottom:18px;font-weight:700;font-size:13px}
.flash.s{background:#e6faf3;color:#06a877}
.flash.w{background:#fff4e0;color:#b06a00}
.code{font-family:'JetBrains Mono',monospace;background:#0f172a;color:#4cc9f0;padding:6px 10px;border-radius:8px;font-size:12px;display:inline-block;margin-top:8px}
</style>
</head>
<body>
<div class="wrap">
  <a class="back" href="dashboard.php">← Retounen nan Dashboard</a>
  <div class="pg-title">🚚 Ajan Livrezon (Agent Livraison_HS)</div>
  <div class="pg-sub">Revize epi apwouve ajan livrezon vandè yo kreye.</div>

  <?php if ($flash): ?>
    <div class="flash <?= $flash['t'] ?>"><?= esc($flash['m']) ?></div>
  <?php endif; ?>

  <?php if (!$agents): ?>
    <div class="empty">🚚 Pa gen okenn ajan livrezon pou kounye a.</div>
  <?php endif; ?>

  <?php foreach ($agents as $a):
    $st = $STATUS[$a['status']] ?? ['?','#888']; ?>
    <div class="card <?= $a['status']==='PENDING'?'pending':'' ?>">
      <div class="top">
        <div>
          <div class="name"><?= esc($a['first_name'].' '.$a['last_name']) ?></div>
          <div class="meta">
            🏪 <?= esc($a['store_name'] ?? '—') ?><br>
            📞 <?= esc($a['phone']) ?><?= $a['whatsapp'] ? ' · WA: '.esc($a['whatsapp']) : '' ?><br>
            <?php if ($a['vehicle_plate']): ?>🚗 <?= esc($a['vehicle_type'] ?: 'Machin') ?> — Plak: <?= esc($a['vehicle_plate']) ?><br><?php endif; ?>
            🗓️ Mande: <?= date('d/m/Y H:i', strtotime($a['created_at'])) ?>
          </div>
          <?php if ($a['id_card_photo']): ?><img class="docimg" src="<?= esc($a['id_card_photo']) ?>" alt="ID"><?php endif; ?>
          <?php if ($a['status']==='APPROVED' && $a['agent_code']): ?>
            <div class="code">Kòd Ajan: <?= esc($a['agent_code']) ?></div>
          <?php endif; ?>
          <?php if ($a['status']==='REJECTED' && $a['rejection_reason']): ?>
            <div class="meta" style="color:var(--red)">Rezon rejè: <?= esc($a['rejection_reason']) ?></div>
          <?php endif; ?>
        </div>
        <span class="badge" style="background:<?= $st[1] ?>"><?= $st[0] ?></span>
      </div>

      <div class="actions">
        <?php if ($a['status']==='PENDING'): ?>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="approve">
            <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
            <button class="btn btn-s" type="submit">✅ Apwouve</button>
          </form>
          <button class="btn btn-d" type="button" onclick="rej('<?= esc($a['id']) ?>')">🚫 Rejte</button>
        <?php endif; ?>
        <?php if ($a['status']==='APPROVED'): ?>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="suspend">
            <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
            <input type="hidden" name="active" value="<?= $a['is_active'] ? 0 : 1 ?>">
            <button class="btn btn-g" type="submit"><?= $a['is_active'] ? '⏸ Sispann' : '▶️ Reyaktive' ?></button>
          </form>
          <form method="POST" style="display:inline" onsubmit="return confirm('Jenere yon nouvo modpas pou ajan sa a?')">
            <input type="hidden" name="action" value="reset_pass">
            <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
            <button class="btn btn-g" type="submit">🔑 Reset Modpas</button>
          </form>
        <?php endif; ?>
      </div>

      <form method="POST" id="rej-<?= esc($a['id']) ?>" style="display:none">
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
        <input type="hidden" name="reason" id="reason-<?= esc($a['id']) ?>">
      </form>
    </div>
  <?php endforeach; ?>
</div>
<script>
function rej(id){
  const reason = prompt('Rezon rejè a?');
  if (reason === null) return;
  document.getElementById('reason-'+id).value = reason;
  document.getElementById('rej-'+id).submit();
}
</script>
</body>
</html>
