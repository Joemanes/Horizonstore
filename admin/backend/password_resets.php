<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireAdmin();
$db   = getDB();
$user = currentUser();

// ─── Log ──────────────────────────────────────
function logAdmin(string $action, string $tt, string $tid, string $details = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $action, $tt, $tid, $details, $_SERVER['REMOTE_ADDR']??'']);
    } catch(\Exception $e){}
}

$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Reset direct (définir nouveau mot de passe)
    if ($action === 'set_password') {
        $uid  = $_POST['user_id']  ?? '';
        $pwd  = $_POST['new_password'] ?? '';
        $conf = $_POST['confirm_password'] ?? '';
        if (strlen($pwd) < 8) {
            $flash = ['t'=>'e','m'=>'⚠️ Minimum 8 caractères requis'];
        } elseif ($pwd !== $conf) {
            $flash = ['t'=>'e','m'=>'⚠️ Les mots de passe ne correspondent pas'];
        } else {
            $hash = password_hash($pwd, PASSWORD_DEFAULT);
            $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $uid]);
            sendNotification('PASSWORD_RESET','🔑 Modpas ou chanje',
                'Admin renitialize modpas ou a. Konekte ak nouvo modpas ou kounye a.', $uid);
            logAdmin('RESET_PASSWORD','user',$uid,'Modpas renitialize pa admin');
            $flash = ['t'=>'s','m'=>'✅ Mot de passe réinitialisé — utilisateur notifié'];
        }
    }

    // Générer code temporaire 6 chiffres
    if ($action === 'gen_temp_code') {
        $uid   = $_POST['user_id'] ?? '';
        $code  = str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
        // Stocker dans verify_code (réutiliser colonne existante)
        $db->prepare("UPDATE users SET verify_code=?, verify_code_expires=? WHERE id=?")
           ->execute([$code, $expiry, $uid]);
        sendNotification('PASSWORD_RESET','🔑 Kòd Tanporè',
            "Kòd tanporè ou: $code. Valid 24h. Pa pataje l ak pèsòn.", $uid);
        logAdmin('TEMP_CODE_GENERATED','user',$uid,"Code: $code");
        $flash = ['t'=>'s','m'=>"✅ Code temporaire généré: $code — notifié"];
        // Stocker dans session pour afficher
        $_SESSION['last_temp_code'] = $code;
        $_SESSION['last_temp_uid']  = $uid;
    }

    // Forcer reset (lien token)
    if ($action === 'send_reset_link') {
        $uid   = $_POST['user_id'] ?? '';
        $stmt  = $db->prepare("SELECT name, email, prenom FROM users WHERE id=?");
        $stmt->execute([$uid]); $u = $stmt->fetch();
        if ($u) {
            $token  = bin2hex(random_bytes(32));
            $expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
            $db->prepare("UPDATE users SET verify_code=?, verify_code_expires=? WHERE id=?")
               ->execute([$token, $expiry, $uid]);
            $name = trim(($u['prenom']??'').' '.($u['name']??''));
            sendNotification('PASSWORD_RESET','🔑 Renitialize Modpas',
                "Klike sou lyen an pou renitialize modpas ou. Lyen valid 24h.", $uid);
            logAdmin('RESET_LINK_SENT','user',$uid,"Email: {$u['email']}");
            $flash = ['t'=>'s','m'=>"✅ Notification envoyée à $name ({$u['email']})"];
        }
    }

    header("Location: password_resets.php?flash=".urlencode(json_encode($flash)));
    exit;
}

// Flash
$fd = null;
if (!empty($_GET['flash'])) $fd = json_decode(urldecode($_GET['flash']), true);
if (!$fd && !empty($_SESSION['flash_pr'])) { $fd = $_SESSION['flash_pr']; unset($_SESSION['flash_pr']); }

// Récupérer tous les utilisateurs pour le formulaire
$users = [];
try {
    $users = $db->query("SELECT id, name, prenom, email, telephone FROM users WHERE role != 'ADMIN' ORDER BY name ASC")->fetchAll();
} catch(\Exception $e){}

// Dernier code généré (si en session)
$lastCode = $_SESSION['last_temp_code'] ?? null;
$lastUid  = $_SESSION['last_temp_uid']  ?? null;
unset($_SESSION['last_temp_code'], $_SESSION['last_temp_uid']);

$adminInitials = strtoupper(substr($user['prenom']??'A',0,1).substr($user['name']??'D',0,1));
$adminName = trim(($user['prenom']??'').(' '.($user['name']??'')));

function esc(string $s):string{return htmlspecialchars($s,ENT_QUOTES);}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mots de passe — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--bg:#060b14;--s1:#0c1525;--s2:#111e33;--b1:#1c2e4a;--b2:#243550;--blue:#3b82f6;--blue2:#60a5fa;--green:#10b981;--green2:#34d399;--red:#ef4444;--red2:#f87171;--gold:#f59e0b;--gold2:#fbbf24;--pur:#8b5cf6;--tx:#e2e8f0;--tx2:#94a3b8;--tx3:#475569;--sw:268px;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;}
::-webkit-scrollbar{width:4px;}::-webkit-scrollbar-thumb{background:var(--b2);border-radius:99px;}
.wrap{max-width:860px;margin:0 auto;padding:30px 20px;}
.back{display:inline-flex;align-items:center;gap:7px;color:var(--tx2);text-decoration:none;font-size:13px;margin-bottom:18px;transition:color .15s;}
.back:hover{color:var(--blue2);}
.page-header{margin-bottom:24px;}
.page-title{font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff;}
.page-sub{font-size:13px;color:var(--tx2);margin-top:4px;}
.card{background:var(--s1);border:1px solid var(--b1);border-radius:13px;overflow:hidden;margin-bottom:18px;}
.card-header{padding:14px 18px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:9px;}
.ch-ico{font-size:18px;}
.ch-title{font-family:'Syne',sans-serif;font-size:14px;font-weight:700;color:#fff;}
.card-body{padding:18px;}
.fg{margin-bottom:13px;}
.fl{display:block;font-size:10px;font-weight:700;color:var(--tx2);margin-bottom:4px;text-transform:uppercase;letter-spacing:.8px;}
.fi,.fse,.fta{width:100%;background:var(--s2);border:1px solid var(--b2);color:var(--tx);font-family:'Plus Jakarta Sans',sans-serif;font-size:13px;padding:9px 12px;border-radius:8px;outline:none;transition:border-color .15s;}
.fi:focus,.fse:focus,.fta:focus{border-color:var(--blue);}
.fse{cursor:pointer;}.fta{resize:vertical;min-height:70px;}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
@media(max-width:600px){.row{grid-template-columns:1fr;}}
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;border:none;transition:all .15s;font-family:'Plus Jakarta Sans',sans-serif;}
.btn-p{background:var(--blue);color:#fff;}.btn-p:hover{background:#2563eb;}
.btn-s{background:var(--green);color:#fff;}.btn-s:hover{background:#059669;}
.btn-w{background:var(--gold);color:#000;font-weight:700;}.btn-w:hover{background:#d97706;}
.btn-g{background:none;border:1px solid var(--b2);color:var(--tx2);}.btn-g:hover{border-color:var(--blue);color:var(--blue2);}
.al{padding:10px 13px;border-radius:8px;font-size:13px;margin-bottom:12px;display:flex;align-items:flex-start;gap:8px;line-height:1.5;}
.al-s{background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.2);color:#34d399;}
.al-e{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.2);color:#f87171;}
.al-i{background:rgba(59,130,246,.1);border:1px solid rgba(59,130,246,.2);color:#60a5fa;}
.al-w{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.2);color:#fbbf24;}
.code-display{text-align:center;padding:20px;background:var(--s2);border:2px solid var(--blue);border-radius:12px;margin-bottom:14px;}
.code-val{font-family:'DM Mono',monospace;font-size:36px;font-weight:700;color:var(--blue2);letter-spacing:10px;}
.code-sub{font-size:12px;color:var(--tx3);margin-top:6px;}
.users-list{display:flex;flex-direction:column;gap:6px;max-height:320px;overflow-y:auto;}
.u-row{display:flex;align-items:center;gap:10px;padding:9px 12px;background:var(--s2);border:1px solid var(--b2);border-radius:9px;cursor:pointer;transition:border-color .15s;}
.u-row:hover{border-color:var(--blue);}
.u-row.selected{border-color:var(--blue);background:rgba(59,130,246,.08);}
.u-av{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0;}
.u-name{font-size:13px;font-weight:600;color:#fff;}
.u-email{font-size:10.5px;color:var(--tx3);font-family:'DM Mono',monospace;}
#toast{position:fixed;bottom:18px;right:18px;background:var(--s2);border:1px solid var(--b2);border-radius:10px;padding:11px 15px;display:flex;align-items:center;gap:8px;font-size:13px;color:var(--tx);box-shadow:0 10px 36px rgba(0,0,0,.5);z-index:999;opacity:0;transform:translateY(10px) scale(.97);transition:all .3s cubic-bezier(.34,1.56,.64,1);pointer-events:none;min-width:200px;}
#toast.show{opacity:1;transform:translateY(0) scale(1);}
</style>
</head>
<body>
<div class="wrap">
  <a href="index.php?panel=users" class="back">← Retour au panneau admin</a>

  <div class="page-header">
    <div class="page-title">🔑 Gestion des mots de passe</div>
    <div class="page-sub">Réinitialisez les mots de passe oubliés des utilisateurs — notification plateforme automatique</div>
  </div>

  <?php if($fd): ?>
  <div class="al <?= $fd['t']==='s'?'al-s':($fd['t']==='e'?'al-e':'al-i') ?>"><?= htmlspecialchars($fd['m']) ?></div>
  <?php endif; ?>

  <?php if($lastCode): ?>
  <div class="card">
    <div class="card-header"><span class="ch-ico">🔢</span><div class="ch-title">Code temporaire généré</div></div>
    <div class="card-body">
      <div class="code-display">
        <div class="code-val"><?= htmlspecialchars(substr($lastCode,0,3).'-'.substr($lastCode,3,3)) ?></div>
        <div class="code-sub">⏰ Valide 24 heures · Communiquez ce code par téléphone uniquement</div>
      </div>
      <div class="al al-w">⚠️ Ne partagez ce code que via un canal sécurisé (appel téléphonique). L'utilisateur a été notifié.</div>
    </div>
  </div>
  <?php endif; ?>

  <div class="row">

    <!-- ─── Définir nouveau mot de passe ─── -->
    <div class="card">
      <div class="card-header"><span class="ch-ico">🔐</span><div class="ch-title">Définir nouveau mot de passe</div></div>
      <div class="card-body">
        <div class="al al-i">🔔 L'utilisateur recevra une notification sur la plateforme.</div>
        <form method="POST">
          <input type="hidden" name="action" value="set_password">
          <div class="fg">
            <label class="fl">Utilisateur</label>
            <select class="fse" name="user_id" required>
              <option value="">— Choisir un utilisateur —</option>
              <?php foreach($users as $u):
                $fn = trim(($u['prenom']??'').' '.($u['name']??''));
              ?>
              <option value="<?= esc($u['id']) ?>"><?= esc($fn) ?> (<?= esc($u['email']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label class="fl">Nouveau mot de passe</label>
            <input class="fi" type="password" name="new_password" placeholder="Minimum 8 caractères..." required minlength="8">
          </div>
          <div class="fg">
            <label class="fl">Confirmer le mot de passe</label>
            <input class="fi" type="password" name="confirm_password" id="conf" placeholder="Répéter..." required minlength="8">
          </div>
          <button type="submit" class="btn btn-p" onclick="return chkPwd()">🔐 Définir le mot de passe</button>
        </form>
      </div>
    </div>

    <!-- ─── Code temporaire ─── -->
    <div class="card">
      <div class="card-header"><span class="ch-ico">🔢</span><div class="ch-title">Code temporaire 6 chiffres</div></div>
      <div class="card-body">
        <div class="al al-w">⏰ Code valide 24h. Communiquer par téléphone uniquement.</div>
        <form method="POST">
          <input type="hidden" name="action" value="gen_temp_code">
          <div class="fg">
            <label class="fl">Utilisateur</label>
            <select class="fse" name="user_id" required>
              <option value="">— Choisir un utilisateur —</option>
              <?php foreach($users as $u):
                $fn = trim(($u['prenom']??'').' '.($u['name']??''));
              ?>
              <option value="<?= esc($u['id']) ?>"><?= esc($fn) ?> (<?= esc($u['email']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="al al-i" style="margin-bottom:13px">
            💡 Un code aléatoire à 6 chiffres sera généré et envoyé comme notification à l'utilisateur. Vous devrez le communiquer verbalement.
          </div>
          <button type="submit" class="btn btn-w">🔢 Générer le code</button>
        </form>
      </div>
    </div>

    <!-- ─── Envoyer notification reset ─── -->
    <div class="card">
      <div class="card-header"><span class="ch-ico">🔔</span><div class="ch-title">Notifier l'utilisateur</div></div>
      <div class="card-body">
        <div class="al al-i">📲 L'utilisateur recevra une notification pour réinitialiser son mot de passe depuis l'application.</div>
        <form method="POST">
          <input type="hidden" name="action" value="send_reset_link">
          <div class="fg">
            <label class="fl">Utilisateur</label>
            <select class="fse" name="user_id" required>
              <option value="">— Choisir un utilisateur —</option>
              <?php foreach($users as $u):
                $fn = trim(($u['prenom']??'').' '.($u['name']??''));
              ?>
              <option value="<?= esc($u['id']) ?>"><?= esc($fn) ?> (<?= esc($u['email']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-s">🔔 Envoyer notification</button>
        </form>
      </div>
    </div>

    <!-- ─── Infos système ─── -->
    <div class="card">
      <div class="card-header"><span class="ch-ico">ℹ️</span><div class="ch-title">Règles sécurité</div></div>
      <div class="card-body">
        <?php
        $rules = [
          ['✅', 'Minimum 8 caractères requis'],
          ['✅', 'Hash bcrypt (PASSWORD_DEFAULT)'],
          ['✅', 'Notification plateforme auto'],
          ['✅', 'Log admin enregistré'],
          ['✅', 'Code temporaire valide 24h'],
          ['✅', 'Historique dans admin_logs'],
        ];
        foreach($rules as $r): ?>
        <div style="display:flex;align-items:center;gap:9px;padding:8px 0;border-bottom:1px solid rgba(26,40,64,.4)">
          <span style="font-size:15px"><?= $r[0] ?></span>
          <span style="font-size:12.5px;color:var(--tx2)"><?= $r[1] ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div><!-- /row -->
</div>

<div id="toast"><span id="tico">✅</span><span id="tmsg">Message</span></div>

<script>
function chkPwd() {
  const p1 = document.querySelector('[name=new_password]').value;
  const p2 = document.getElementById('conf').value;
  if (p1 !== p2) { toast('⚠️ Les mots de passe ne correspondent pas', 'e'); return false; }
  return true;
}
let tT;
function toast(msg, type='s') {
  const TI = {s:'✅',e:'🚫',w:'⚠️'};
  document.getElementById('tico').textContent = TI[type]||'✅';
  document.getElementById('tmsg').textContent = msg;
  const el = document.getElementById('toast');
  el.classList.add('show'); clearTimeout(tT);
  tT = setTimeout(() => el.classList.remove('show'), 4500);
}
<?php if($fd): ?>
document.addEventListener('DOMContentLoaded', () => toast(<?= json_encode($fd['m']) ?>, <?= json_encode($fd['t']) ?>));
<?php endif; ?>
</script>
</body>
</html>