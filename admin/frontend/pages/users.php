<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();
$db   = getDB();
$user = currentUser();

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
    $uid    = $_POST['user_id'] ?? '';

    if ($action === 'create_user') {
        $email  = trim($_POST['email'] ?? '');
        $name   = trim($_POST['name'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['telephone'] ?? '');
        $role   = $_POST['role'] ?? 'CUSTOMER';
        $pwd    = $_POST['password'] ?? '';
        $roles  = ['CUSTOMER','SELLER','ADMIN'];
        if (!in_array($role, $roles)) $role = 'CUSTOMER';
        if (!$email || !$name || strlen($pwd) < 8) {
            $flash = ['t'=>'e','m'=>'⚠️ Remplissez tous les champs (mot de passe min 8 car.)'];
        } else {
            // Vérifier unicité
            $check = $db->prepare("SELECT id FROM users WHERE email=?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $flash = ['t'=>'e','m'=>'⚠️ Cet email existe déjà'];
            } else {
                $newId = uuid();
                $db->prepare("INSERT INTO users (id,email,password,name,prenom,telephone,role,email_verified,created_by) VALUES (?,?,?,?,?,?,?,1,?)")
                   ->execute([$newId, $email, password_hash($pwd, PASSWORD_DEFAULT), $name, $prenom, $tel, $role, $user['id']]);
                sendNotification('WELCOME','🎉 Byenveni sou HorizonStore',
                    "Kont ou kreye pa admin. Email: $email", $newId);
                logAdmin('CREATE_USER','user',$newId,"Email: $email Role: $role");
                $flash = ['t'=>'s','m'=>"✅ Utilisateur $prenom $name créé — notifié"];
            }
        }
    }

    if ($action === 'update_role') {
        $newRole = $_POST['new_role'] ?? '';
        $allowed = ['CUSTOMER','SELLER'];
        if (in_array($newRole, $allowed)) {
            $db->prepare("UPDATE users SET role=? WHERE id=? AND role != 'ADMIN'")->execute([$newRole, $uid]);
            logAdmin('UPDATE_ROLE','user',$uid,"Nouveau rôle: $newRole");
            $flash = ['t'=>'s','m'=>"✅ Rôle mis à jour: $newRole"];
        }
    }

    if ($action === 'verify_email') {
        $db->prepare("UPDATE users SET email_verified=1, verify_code=NULL WHERE id=?")->execute([$uid]);
        sendNotification('EMAIL_VERIFIED','✅ Email verifye','Kont ou verifye pa admin.', $uid);
        logAdmin('VERIFY_EMAIL','user',$uid);
        $flash = ['t'=>'s','m'=>'✅ Email marqué comme vérifié'];
    }

    header("Location: users.php?flash=".urlencode(json_encode($flash)));
    exit;
}

$fd = null;
if (!empty($_GET['flash'])) $fd = json_decode(urldecode($_GET['flash']), true);

// Recherche
$search = trim($_GET['s'] ?? '');
$role   = $_GET['r'] ?? '';
$status = $_GET['st'] ?? '';
$sort   = $_GET['sort'] ?? 'recent';

$sql    = "SELECT * FROM users WHERE role != 'ADMIN'";
$params = [];
if ($search) {
    $sql .= " AND (name LIKE ? OR email LIKE ? OR telephone LIKE ? OR prenom LIKE ?)";
    $p = "%$search%"; $params = [$p,$p,$p,$p];
}
if ($role)   { $sql .= " AND role=?";      $params[] = $role;   }
if ($status === 'banned')   { $sql .= " AND is_banned=1"; }
if ($status === 'active')   { $sql .= " AND is_banned=0"; }
if ($status === 'unverified') { $sql .= " AND email_verified=0"; }

$orderMap = ['recent'=>'created_at DESC','name'=>'name ASC','role'=>'role ASC'];
$sql .= " ORDER BY " . ($orderMap[$sort] ?? 'created_at DESC') . " LIMIT 150";

$users = [];
try { $st=$db->prepare($sql); $st->execute($params); $users=$st->fetchAll(); } catch(\Exception $e){}

// Counts
$counts = ['total'=>0,'banned'=>0,'unverified'=>0,'sellers'=>0,'customers'=>0];
try {
    $counts['total']      = (int)$db->query("SELECT COUNT(*) FROM users WHERE role != 'ADMIN'")->fetchColumn();
    $counts['banned']     = (int)$db->query("SELECT COUNT(*) FROM users WHERE is_banned=1")->fetchColumn();
    $counts['unverified'] = (int)$db->query("SELECT COUNT(*) FROM users WHERE email_verified=0 AND role != 'ADMIN'")->fetchColumn();
    $counts['sellers']    = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='SELLER'")->fetchColumn();
    $counts['customers']  = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='CUSTOMER'")->fetchColumn();
} catch(\Exception $e){}

function esc(string $s):string{return htmlspecialchars($s,ENT_QUOTES);}
$adminInitials = strtoupper(substr($user['prenom']??'A',0,1).substr($user['name']??'D',0,1));
$bgColors = ['#3b82f6','#10b981','#f59e0b','#8b5cf6','#ef4444','#f97316'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Utilisateurs — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--bg:#060b14;--s1:#0c1525;--s2:#111e33;--b1:#1c2e4a;--b2:#243550;--blue:#3b82f6;--blue2:#60a5fa;--green:#10b981;--red:#ef4444;--red2:#f87171;--gold:#f59e0b;--gold2:#fbbf24;--pur:#8b5cf6;--tx:#e2e8f0;--tx2:#94a3b8;--tx3:#475569;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;}
::-webkit-scrollbar{width:4px;height:4px;}::-webkit-scrollbar-thumb{background:var(--b2);border-radius:99px;}
.topbar{background:rgba(12,21,37,.97);border-bottom:1px solid var(--b1);padding:0 22px;height:56px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;backdrop-filter:blur(20px);}
.tb-brand{font-family:'Syne',sans-serif;font-size:16px;font-weight:800;color:#fff;}
.tb-brand span{color:var(--blue2);}
.tb-r{display:flex;align-items:center;gap:7px;}
.tb-btn{display:inline-flex;align-items:center;gap:5px;background:var(--s2);border:1px solid var(--b2);color:var(--tx2);padding:5px 10px;border-radius:7px;font-size:11px;font-weight:500;text-decoration:none;transition:all .15s;font-family:'Plus Jakarta Sans',sans-serif;}
.tb-btn:hover{border-color:var(--blue);color:var(--blue2);}
.content{max-width:1200px;margin:0 auto;padding:22px 20px;}
.ph{margin-bottom:20px;display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:10px;}
.pt{font-family:'Syne',sans-serif;font-size:20px;font-weight:800;color:#fff;}
.ps{font-size:12.5px;color:var(--tx2);margin-top:3px;}
/* Stats */
.sg{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:18px;}
@media(max-width:700px){.sg{grid-template-columns:repeat(2,1fr);}}
.stat{background:var(--s1);border:1px solid var(--b1);border-radius:11px;padding:13px 14px;transition:transform .2s;}
.stat:hover{transform:translateY(-2px);}
.sv{font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff;}
.sl{font-size:10.5px;color:var(--tx3);margin-top:2px;}
/* Filters */
.filters{display:flex;gap:7px;flex-wrap:wrap;margin-bottom:14px;}
.si{background:var(--s2);border:1px solid var(--b2);color:var(--tx);font-family:'Plus Jakarta Sans',sans-serif;font-size:12px;padding:7px 10px;border-radius:7px;outline:none;transition:border-color .15s;}
.si:focus{border-color:var(--blue);}select.si{cursor:pointer;}
/* Table */
.tw{background:var(--s1);border:1px solid var(--b1);border-radius:13px;overflow:hidden;}
.tw-s{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:700px;}
th{font-size:9px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1px;padding:9px 12px;background:rgba(255,255,255,.012);border-bottom:1px solid var(--b1);text-align:left;white-space:nowrap;}
td{padding:9px 12px;font-size:12px;color:var(--tx2);border-bottom:1px solid rgba(26,40,64,.4);vertical-align:middle;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(59,130,246,.017);}
.b{display:inline-flex;align-items:center;padding:2px 7px;border-radius:99px;font-size:9px;font-weight:700;font-family:'DM Mono',monospace;white-space:nowrap;}
.ba{background:rgba(16,185,129,.12);color:#34d399;border:1px solid rgba(16,185,129,.2);}
.bb{background:rgba(239,68,68,.12);color:#f87171;border:1px solid rgba(239,68,68,.2);}
.bs{background:rgba(59,130,246,.12);color:#60a5fa;border:1px solid rgba(59,130,246,.2);}
.bw{background:rgba(245,158,11,.12);color:#fbbf24;border:1px solid rgba(245,158,11,.2);}
.btn{display:inline-flex;align-items:center;gap:4px;padding:4px 9px;border-radius:6px;font-size:10.5px;font-weight:600;cursor:pointer;border:none;transition:all .15s;font-family:'Plus Jakarta Sans',sans-serif;white-space:nowrap;}
.btn-p{background:var(--blue);color:#fff;}.btn-p:hover{background:#2563eb;}
.btn-s{background:var(--green);color:#fff;}.btn-s:hover{background:#059669;}
.btn-d{background:var(--red);color:#fff;}.btn-d:hover{background:#dc2626;}
.btn-w{background:var(--gold);color:#000;font-weight:700;}.btn-w:hover{background:#d97706;}
.btn-g{background:none;border:1px solid var(--b2);color:var(--tx2);}.btn-g:hover{border-color:var(--blue);color:var(--blue2);}
.btn-del{background:rgba(239,68,68,.07);border:1px solid rgba(239,68,68,.22);color:var(--red2);}.btn-del:hover{background:var(--red);color:#fff;}
.bgrp{display:flex;gap:3px;flex-wrap:wrap;}
.uc{display:flex;align-items:center;gap:8px;}
.un{font-weight:600;color:var(--tx);font-size:12px;}
.us2{font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace;}
/* Modal */
.ov{position:fixed;inset:0;background:rgba(6,11,20,.92);backdrop-filter:blur(10px);z-index:200;display:none;align-items:center;justify-content:center;padding:15px;}
.ov.open{display:flex;animation:fb .18s;}
@keyframes fb{from{opacity:0;}to{opacity:1;}}
.modal{background:var(--s2);border:1px solid var(--b2);border-radius:15px;width:100%;max-width:520px;max-height:92vh;overflow-y:auto;box-shadow:0 28px 70px rgba(0,0,0,.7);animation:mu .2s ease;}
@keyframes mu{from{transform:translateY(18px);opacity:0;}to{transform:translateY(0);opacity:1;}}
.mh{padding:14px 17px 11px;border-bottom:1px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.mt2{font-family:'Syne',sans-serif;font-size:14px;font-weight:700;color:#fff;}
.mc{background:rgba(255,255,255,.05);border:1px solid var(--b2);color:var(--tx3);font-size:14px;cursor:pointer;width:25px;height:25px;border-radius:6px;display:flex;align-items:center;justify-content:center;transition:all .15s;}
.mc:hover{color:#fff;background:rgba(239,68,68,.15);}
.mb{padding:14px 17px;}
.mf{padding:11px 17px;border-top:1px solid var(--b1);display:flex;gap:7px;justify-content:flex-end;}
.fg{margin-bottom:11px;}
.fl{display:block;font-size:9.5px;font-weight:700;color:var(--tx2);margin-bottom:3px;text-transform:uppercase;letter-spacing:.8px;}
.fi,.fse{width:100%;background:var(--s1);border:1px solid var(--b2);color:var(--tx);font-family:'Plus Jakarta Sans',sans-serif;font-size:12.5px;padding:8px 11px;border-radius:7px;outline:none;transition:border-color .15s;}
.fi:focus,.fse:focus{border-color:var(--blue);}select.fse{cursor:pointer;}
.two{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.al{padding:8px 11px;border-radius:7px;font-size:12px;margin-bottom:9px;display:flex;align-items:center;gap:6px;}
.al-i{background:rgba(59,130,246,.1);border:1px solid rgba(59,130,246,.2);color:#60a5fa;}
.al-w{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.2);color:#fbbf24;}
.ig{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.il{font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;margin-bottom:1px;font-weight:600;}
.iv{font-size:12.5px;color:var(--tx);font-weight:500;}
.es{text-align:center;padding:28px 16px;color:var(--tx3);}
.es .eico{font-size:26px;margin-bottom:5px;opacity:.5;}
.es p{font-size:12px;}
#toast{position:fixed;bottom:18px;right:18px;background:var(--s2);border:1px solid var(--b2);border-radius:10px;padding:11px 15px;display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--tx);box-shadow:0 10px 36px rgba(0,0,0,.5);z-index:999;opacity:0;transform:translateY(10px) scale(.97);transition:all .3s cubic-bezier(.34,1.56,.64,1);pointer-events:none;min-width:190px;}
#toast.show{opacity:1;transform:translateY(0) scale(1);}
</style>
</head>
<body>

<header class="topbar">
  <a href="index.php" style="text-decoration:none"><div class="tb-brand">Horizon<span>Store</span> <span style="color:var(--tx3);font-size:12px;font-weight:400">/ Utilisateurs</span></div></a>
  <div class="tb-r">
    <a href="password_resets.php" class="tb-btn">🔑 Mots de passe</a>
    <button class="tb-btn" style="cursor:pointer" onclick="om('m-create')">+ Créer utilisateur</button>
    <a href="index.php" class="tb-btn">← Dashboard</a>
  </div>
</header>

<div class="content">
  <?php if($fd): ?>
  <div class="al <?= $fd['t']==='s'?'al-i':'al-i' ?>" style="margin-bottom:14px;<?= $fd['t']==='s'?'background:rgba(16,185,129,.1);border-color:rgba(16,185,129,.2);color:#34d399':'background:rgba(239,68,68,.1);border-color:rgba(239,68,68,.2);color:#f87171' ?>">
    <?= esc($fd['m']) ?>
  </div>
  <?php endif; ?>

  <div class="ph">
    <div>
      <div class="pt">👥 Gestion des utilisateurs</div>
      <div class="ps"><?= $counts['total'] ?> utilisateurs · <?= $counts['banned'] ?> bannis · <?= $counts['unverified'] ?> non vérifiés</div>
    </div>
    <button class="btn btn-p" onclick="om('m-create')" style="padding:9px 16px;font-size:13px">+ Créer un utilisateur</button>
  </div>

  <!-- Stats -->
  <div class="sg">
    <div class="stat"><div class="sv"><?= $counts['total'] ?></div><div class="sl">Total</div></div>
    <div class="stat"><div class="sv" style="color:var(--blue2)"><?= $counts['customers'] ?></div><div class="sl">Clients</div></div>
    <div class="stat"><div class="sv" style="color:var(--gold2)"><?= $counts['sellers'] ?></div><div class="sl">Vendeurs</div></div>
    <div class="stat"><div class="sv" style="color:var(--red2)"><?= $counts['banned'] ?></div><div class="sl">Bannis</div></div>
    <div class="stat"><div class="sv" style="color:var(--tx3)"><?= $counts['unverified'] ?></div><div class="sl">Non vérifiés</div></div>
  </div>

  <!-- Filters -->
  <form method="GET" class="filters">
    <input class="si" type="text" name="s" placeholder="🔍 Nom, email, téléphone..." value="<?= esc($search) ?>" style="flex:1;min-width:180px">
    <select class="si" name="r" onchange="this.form.submit()">
      <option value="">Tous rôles</option>
      <option value="CUSTOMER" <?= $role==='CUSTOMER'?'selected':'' ?>>CUSTOMER</option>
      <option value="SELLER"   <?= $role==='SELLER'  ?'selected':'' ?>>SELLER</option>
    </select>
    <select class="si" name="st" onchange="this.form.submit()">
      <option value="">Tous statuts</option>
      <option value="active"     <?= $status==='active'    ?'selected':'' ?>>Actifs</option>
      <option value="banned"     <?= $status==='banned'    ?'selected':'' ?>>Bannis</option>
      <option value="unverified" <?= $status==='unverified'?'selected':'' ?>>Non vérifiés</option>
    </select>
    <select class="si" name="sort" onchange="this.form.submit()">
      <option value="recent" <?= $sort==='recent'?'selected':'' ?>>Plus récents</option>
      <option value="name"   <?= $sort==='name'  ?'selected':'' ?>>Par nom</option>
      <option value="role"   <?= $sort==='role'  ?'selected':'' ?>>Par rôle</option>
    </select>
    <button type="submit" class="btn btn-p" style="padding:7px 13px;font-size:12px">Filtrer</button>
    <a href="users.php" class="btn btn-g" style="padding:7px 13px;font-size:12px">Reset</a>
  </form>

  <!-- Table -->
  <div class="tw"><div class="tw-s">
    <table>
      <thead>
        <tr>
          <th>Utilisateur</th>
          <th>Email</th>
          <th>Téléphone</th>
          <th>Rôle</th>
          <th>Email vérifié</th>
          <th>Statut</th>
          <th>Inscrit le</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach($users as $u):
        $fn  = trim(($u['prenom']??'').' '.($u['name']??''));
        $bn  = $u['is_banned'];
        $ev  = $u['email_verified'];
        $bg  = $bgColors[abs(crc32($u['id']))%count($bgColors)];
        $init= strtoupper(substr($u['prenom']??'?',0,1).substr($u['name']??'?',0,1));
      ?>
      <tr>
        <td>
          <div class="uc">
            <div style="width:30px;height:30px;border-radius:50%;background:<?= $bg ?>;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0"><?= $init ?></div>
            <div>
              <div class="un"><?= esc($fn) ?></div>
              <div class="us2">#<?= substr($u['id'],0,8) ?></div>
            </div>
          </div>
        </td>
        <td style="font-size:11px"><?= esc($u['email']) ?></td>
        <td style="font-family:'DM Mono',monospace;font-size:10.5px"><?= esc($u['telephone']??'—') ?></td>
        <td>
          <span class="b <?= $u['role']==='SELLER'?'bs':($u['role']==='ADMIN'?'bb':'ba') ?>">
            <?= esc($u['role']) ?>
          </span>
        </td>
        <td>
          <?php if($ev): ?>
          <span class="b ba">✅ Vérifié</span>
          <?php else: ?>
          <span style="display:flex;align-items:center;gap:4px">
            <span class="b" style="background:rgba(107,114,128,.1);color:#9ca3af;border:1px solid rgba(107,114,128,.18)">Non vérifié</span>
            <button class="btn btn-p" style="padding:2px 6px;font-size:9px" onclick="sf({action:'verify_email',user_id:'<?= $u['id'] ?>'})" title="Forcer vérification">✅</button>
          </span>
          <?php endif; ?>
        </td>
        <td>
          <span class="b <?= $bn?'bb':'ba' ?>"><?= $bn?'Banni':'Actif' ?></span>
        </td>
        <td style="font-size:10px;font-family:'DM Mono',monospace"><?= date('d M Y',strtotime($u['created_at'])) ?></td>
        <td>
          <div class="bgrp">
            <button class="btn btn-g" onclick='oUD(<?= htmlspecialchars(json_encode($u), ENT_QUOTES) ?>')>👁</button>
            <?php if(!$bn): ?>
            <button class="btn btn-d" onclick="oBan('<?= $u['id'] ?>','<?= esc(addslashes($fn)) ?>')">🚫</button>
            <?php else: ?>
            <button class="btn btn-s" onclick="sf({action:'unban_user',user_id:'<?= $u['id'] ?>'})">✅</button>
            <?php endif; ?>
            <button class="btn btn-w" onclick="oReset('<?= $u['id'] ?>','<?= esc(addslashes($fn)) ?>')">🔑</button>
            <?php if($u['role']!=='ADMIN'): ?>
            <button class="btn btn-del" onclick="oDel('<?= $u['id'] ?>','<?= esc(addslashes($fn)) ?>')">🗑️</button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if(empty($users)): ?>
      <tr><td colspan="8"><div class="es"><div class="eico">👥</div><p>Aucun utilisateur trouvé</p></div></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div></div>
</div>

<!-- ─── MODALS ─── -->

<!-- Créer utilisateur -->
<div class="ov" id="m-create" onclick="if(event.target===this)cm('m-create')">
  <div class="modal" onclick="event.stopPropagation()">
    <div class="mh"><div class="mt2">+ Créer un utilisateur</div><button class="mc" onclick="cm('m-create')">×</button></div>
    <form method="POST">
      <input type="hidden" name="action" value="create_user">
      <div class="mb">
        <div class="al al-i">📧 L'utilisateur sera notifié avec ses identifiants.</div>
        <div class="two">
          <div class="fg"><label class="fl">Prénom</label><input class="fi" name="prenom" type="text" placeholder="Prénom" required></div>
          <div class="fg"><label class="fl">Nom</label><input class="fi" name="name" type="text" placeholder="Nom" required></div>
        </div>
        <div class="fg"><label class="fl">Email</label><input class="fi" name="email" type="email" placeholder="email@exemple.com" required></div>
        <div class="fg"><label class="fl">Téléphone</label><input class="fi" name="telephone" type="text" placeholder="+509 XXXX-XXXX"></div>
        <div class="fg"><label class="fl">Rôle</label>
          <select class="fse" name="role">
            <option value="CUSTOMER">CUSTOMER</option>
            <option value="SELLER">SELLER</option>
          </select>
        </div>
        <div class="fg"><label class="fl">Mot de passe temporaire</label><input class="fi" name="password" type="password" placeholder="Minimum 8 caractères..." required minlength="8"></div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-create')">Annuler</button>
        <button type="submit" class="btn btn-p">✅ Créer l'utilisateur</button>
      </div>
    </form>
  </div>
</div>

<!-- Profil utilisateur -->
<div class="ov" id="m-ud" onclick="if(event.target===this)cm('m-ud')">
  <div class="modal" onclick="event.stopPropagation()">
    <div class="mh"><div class="mt2">👤 Profil utilisateur</div><button class="mc" onclick="cm('m-ud')">×</button></div>
    <div class="mb">
      <div class="ig" id="ud-g"></div>
      <div id="ud-actions" style="margin-top:13px;display:flex;gap:6px;flex-wrap:wrap"></div>
    </div>
    <div class="mf"><button class="btn btn-g" onclick="cm('m-ud')">Fermer</button></div>
  </div>
</div>

<!-- Ban utilisateur -->
<div class="ov" id="m-ban" onclick="if(event.target===this)cm('m-ban')">
  <div class="modal" onclick="event.stopPropagation()">
    <div class="mh"><div class="mt2">🚫 Bloquer l'utilisateur</div><button class="mc" onclick="cm('m-ban')">×</button></div>
    <form method="POST" id="ban-form">
      <input type="hidden" name="action" value="ban_user">
      <input type="hidden" name="user_id" id="ban-uid">
      <div class="mb">
        <div class="al al-w">⚠️ L'utilisateur sera suspendu et notifié.</div>
        <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Utilisateur: <strong id="ban-name"></strong></p>
        <div class="fg"><label class="fl">Raison du ban</label>
          <input class="fi" name="reason" type="text" placeholder="Ex: Fraude, violation..." required>
        </div>
      </div>
      <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-ban')">Annuler</button><button type="submit" class="btn btn-d">🚫 Confirmer</button></div>
    </form>
  </div>
</div>

<!-- Reset MDP -->
<div class="ov" id="m-reset" onclick="if(event.target===this)cm('m-reset')">
  <div class="modal" onclick="event.stopPropagation()">
    <div class="mh"><div class="mt2">🔑 Réinitialiser le mot de passe</div><button class="mc" onclick="cm('m-reset')">×</button></div>
    <form method="POST">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="user_id" id="reset-uid">
      <div class="mb">
        <div class="al al-i">🔔 L'utilisateur sera notifié sur la plateforme.</div>
        <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Utilisateur: <strong id="reset-name"></strong></p>
        <div class="fg"><label class="fl">Nouveau mot de passe</label>
          <input class="fi" name="new_password" type="password" placeholder="Minimum 8 caractères..." required minlength="8">
        </div>
        <div class="fg"><label class="fl">Confirmer</label>
          <input class="fi" id="reset-conf" type="password" placeholder="Répéter..." required minlength="8">
        </div>
      </div>
      <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-reset')">Annuler</button><button type="submit" class="btn btn-p" onclick="return chkP()">🔑 Mettre à jour</button></div>
    </form>
  </div>
</div>

<!-- Delete -->
<div class="ov" id="m-del" onclick="if(event.target===this)cm('m-del')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:380px">
    <div class="mh"><div class="mt2">🗑️ Supprimer l'utilisateur</div><button class="mc" onclick="cm('m-del')">×</button></div>
    <form method="POST">
      <input type="hidden" name="action" value="delete_user">
      <input type="hidden" name="user_id" id="del-uid">
      <div class="mb" style="text-align:center;padding:20px">
        <div style="font-size:34px;margin-bottom:9px">🗑️</div>
        <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Supprimer <span id="del-name"></span>?</div>
        <div style="font-size:12px;color:var(--tx2);margin-bottom:10px">Toutes les données seront perdues définitivement.</div>
        <div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:6px;padding:7px;font-size:11.5px;color:var(--red2)">⚠️ Action <strong>irréversible</strong></div>
      </div>
      <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-del')">Annuler</button><button type="submit" class="btn btn-d">🗑️ Supprimer</button></div>
    </form>
  </div>
</div>

<div id="toast"><span id="tico">✅</span><span id="tmsg">Message</span></div>

<script>
function om(id){const el=document.getElementById(id);if(el)el.classList.add('open');}
function cm(id){const el=document.getElementById(id);if(el)el.classList.remove('open');}
function sf(data){
  const f=document.createElement('form');f.method='POST';
  Object.entries(data).forEach(([k,v])=>{const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i);});
  document.body.appendChild(f);f.submit();
}

function oBan(uid,name){document.getElementById('ban-uid').value=uid;document.getElementById('ban-name').textContent=name;om('m-ban');}
function oReset(uid,name){document.getElementById('reset-uid').value=uid;document.getElementById('reset-name').textContent=name;om('m-reset');}
function oDel(uid,name){document.getElementById('del-uid').value=uid;document.getElementById('del-name').textContent=name;om('m-del');}
function chkP(){
  const p1=document.querySelector('#m-reset [name=new_password]').value;
  const p2=document.getElementById('reset-conf').value;
  if(p1!==p2){toast('⚠️ Mots de passe différents','e');return false;}return true;
}

function oUD(u) {
  const K={email:'Email',telephone:'Téléphone',pays:'Pays',vil:'Ville',created_at:'Inscrit le',email_verified:'Email vérifié',total_items_purchased:'Articles achetés'};
  const initials=((u.prenom||'?').charAt(0)+(u.name||'?').charAt(0)).toUpperCase();
  const bgPalette=['#3b82f6','#10b981','#f59e0b','#8b5cf6','#ef4444','#f97316'];
  const bg=bgPalette[Math.abs((u.id||'').split('').reduce((a,c)=>a+c.charCodeAt(0),0))%bgPalette.length];
  const avatarHtml=u.profile_pic
    ?`<img src="${u.profile_pic}" style="width:60px;height:60px;border-radius:50%;object-fit:cover;border:2px solid var(--b2)">`
    :`<div style="width:60px;height:60px;border-radius:50%;background:${bg};display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;color:#fff;flex-shrink:0">${initials}</div>`;
  const fullName=((u.prenom||'')+' '+(u.name||'')).trim()||'—';
  let infos='';
  ['email','telephone','pays','vil','created_at','email_verified','total_items_purchased'].forEach(k=>{
    let v=u[k]??'—';
    if(k==='email_verified')v=v?'<span class="b ba">✅ Vérifié</span>':'<span style="color:var(--tx3)">Non vérifié</span>';
    if(k==='created_at'&&v!=='—')v=new Date(v).toLocaleDateString('fr-FR');
    if(!v||v==='—'||v==='0')v='<span style="color:var(--tx3)">—</span>';
    infos+=`<div><div class="il">${K[k]||k}</div><div class="iv">${v}</div></div>`;
  });
  document.getElementById('ud-g').innerHTML=`
    <div style="grid-column:1/-1;display:flex;align-items:center;gap:14px;padding-bottom:12px;border-bottom:1px solid var(--b1);margin-bottom:8px">
      ${avatarHtml}
      <div>
        <div style="font-size:15px;font-weight:700;color:#fff">${fullName}</div>
        <div style="font-size:10px;color:var(--tx3);font-family:'DM Mono',monospace;margin-top:2px">#${(u.id||'').substring(0,8)}</div>
        <div style="margin-top:6px;display:flex;gap:5px;flex-wrap:wrap">
          <span class="b ${u.role==='SELLER'?'bs':u.role==='ADMIN'?'bb':'ba'}">${u.role||'—'}</span>
          <span class="b ${u.is_banned?'bb':'ba'}">${u.is_banned?'Banni':'Actif'}</span>
        </div>
      </div>
    </div>
    ${infos}
  `;
  document.getElementById('ud-actions').innerHTML=`
    <button class="btn btn-w" onclick="cm('m-ud');oReset('${u.id}','${(u.prenom||'')+' '+(u.name||'')}')">🔑 Reset MDP</button>
    ${!u.is_banned ? `<button class="btn btn-d" onclick="cm('m-ud');oBan('${u.id}','${(u.prenom||'')+' '+(u.name||'')}')">🚫 Bannir</button>` : `<button class="btn btn-s" onclick="cm('m-ud');sf({action:'unban_user',user_id:'${u.id}'})">✅ Débloquer</button>`}
    ${!u.email_verified ? `<button class="btn btn-p" onclick="cm('m-ud');sf({action:'verify_email',user_id:'${u.id}'})">✅ Vérifier email</button>` : ''}
  `;
  om('m-ud');
}

let tT;
function toast(msg,type='s'){
  const TI={s:'✅',e:'🚫',w:'⚠️'};
  document.getElementById('tico').textContent=TI[type]||'✅';
  document.getElementById('tmsg').textContent=msg;
  const el=document.getElementById('toast');
  el.classList.add('show');clearTimeout(tT);
  tT=setTimeout(()=>el.classList.remove('show'),4500);
}
<?php if($fd): ?>
document.addEventListener('DOMContentLoaded',()=>toast(<?= json_encode($fd['m']) ?>,<?= json_encode($fd['t']) ?>));
<?php endif; ?>
</script>
</body>
</html>