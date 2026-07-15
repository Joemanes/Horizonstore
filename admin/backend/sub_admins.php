<?php
ob_start();
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireAdmin();
$db   = getDB();
$user = currentUser();

// ── POST Actions ──
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $prenom = trim($_POST['prenom']   ?? '');
        $name   = trim($_POST['name']     ?? '');
        $email  = trim($_POST['email']    ?? '');
        $pass   = trim($_POST['password'] ?? '');
        $perms  = $_POST['permissions']   ?? [];

        if ($name && $email && strlen($pass) >= 8) {
            $chk = $db->prepare("SELECT id FROM sub_admins WHERE email=?");
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $flash = ['t'=>'e','m'=>'⚠️ Imel sa a deja itilize pou yon Sous Admin.'];
            } else {
                $db->prepare("INSERT INTO sub_admins (id,prenom,name,email,password,permissions,is_active,created_by) VALUES (?,?,?,?,?,?,1,?)")
                   ->execute([uuid(), $prenom, $name, $email, password_hash($pass, PASSWORD_DEFAULT), json_encode($perms), $user['id']]);
                $flash = ['t'=>'s','m'=>'✅ Sous Admin kreye avèk siksè!'];
            }
        } else {
            $flash = ['t'=>'e','m'=>'⚠️ Ranpli tout champ (modpas min. 8 karaktè).'];
        }
    }

    if ($action === 'update_perms') {
        $sid   = $_POST['sa_id']      ?? '';
        $perms = $_POST['permissions'] ?? [];
        $db->prepare("UPDATE sub_admins SET permissions=?, updated_at=NOW() WHERE id=?")->execute([json_encode($perms), $sid]);
        $flash = ['t'=>'s','m'=>'✅ Pèmisyon mete ajou!'];
    }

    if ($action === 'toggle') {
        $sid    = $_POST['sa_id'] ?? '';
        $active = (int)($_POST['active'] ?? 0);
        $db->prepare("UPDATE sub_admins SET is_active=? WHERE id=?")->execute([$active, $sid]);
        $flash = ['t'=>'s','m'=> $active ? '✅ Sous Admin aktive!' : '⏸ Sous Admin dezaktive!'];
    }

    if ($action === 'delete') {
        $sid = $_POST['sa_id'] ?? '';
        $db->prepare("DELETE FROM sub_admins WHERE id=?")->execute([$sid]);
        $flash = ['t'=>'w','m'=>'🗑️ Sous Admin efase!'];
    }

    if ($action === 'reset_pass') {
        $sid  = $_POST['sa_id']       ?? '';
        $pass = $_POST['new_password'] ?? '';
        if (strlen($pass) >= 8) {
            $db->prepare("UPDATE sub_admins SET password=? WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT), $sid]);
            $flash = ['t'=>'s','m'=>'🔑 Modpas chanje avèk siksè!'];
        } else {
            $flash = ['t'=>'e','m'=>'⚠️ Modpas min. 8 karaktè.'];
        }
    }
}

$subAdmins = [];
try { $subAdmins = $db->query("SELECT * FROM sub_admins ORDER BY created_at DESC")->fetchAll(); } catch(Exception $e){}

$ALL_PERMS = [
    'manage_users'       => ['👥','Jere Itilizatè',   'Ban, unban, siprime kont itilizatè',   '#4361ee'],
    'manage_sellers'     => ['🏪','Jere Vandè',        'Apwouve, rejte, bloke boutik vandè',   '#7209b7'],
    'manage_orders'      => ['📦','Jere Kòmand',       'Mete ajou ak swiv estatè kòmand yo',   '#fb8500'],
    'send_notifications' => ['📢','Voye Notifikasyon', 'Broadcast ak mesaj sib itilizatè',     '#06d6a0'],
    'view_fraud'         => ['🛡️','Wè Alèt Fwòd',     'Wè ak revize alèt deteksyon fwòd',     '#ef476f'],
    'view_logs'          => ['📋','Wè Jounal Admin',   'Wè tout aktivite admin nan sistèm',    '#4cc9f0'],
    'view_reports'       => ['📊','Wè Rapò',           'Wè estatistik ak rapò vant yo',        '#118ab2'],
    'manage_delivery'    => ['🚚','Jere Livrezon',     'Swiv ak mete ajou livrezon kòmand yo', '#ff9f1c'],
    'manage_withdrawals' => ['💰','Jere Retrè',        'Apwouve oswa rejte demann retrè vandè','#2ec4b6'],
    'manage_products'    => ['🛒','Jere Pwodui',       'Bloke oswa debloke pwodui vandè yo',   '#e63946'],
    'manage_stock'       => ['📉','Jere Alèt Stock',   'Wè ak notifye pwodui ki prèske fini',  '#f4a261'],
    'manage_coupons'     => ['🎟️','Jere Koupon',       'Kreye, aktive ak efase koupon rabè',   '#d62828'],
];

function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
function ts2($dt):string{ $d=time()-strtotime($dt); if($d<60)return "{$d}s"; if($d<3600)return round($d/60)."min"; if($d<86400)return round($d/3600)."h"; return round($d/86400)."j"; }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Sous Admins — HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@600;700;800;900&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--b1:#e4e6f0;--b2:#d6d9e8;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffb703;--pur:#7209b7;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--tx4:#b0b2cc;--r:14px;
--shadow:0 4px 20px rgba(67,97,238,.1);}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;}
.wrap{max-width:1100px;margin:0 auto;padding:32px 20px 60px;}

/* ── HEADER ── */
.pg-header{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:28px;flex-wrap:wrap;}
.pg-title{font-family:'Barlow',sans-serif;font-size:26px;font-weight:900;color:var(--tx);display:flex;align-items:center;gap:10px;}
.pg-sub{font-size:12px;color:var(--tx3);margin-top:4px;}

/* ── LAYOUT ── */
.layout{display:grid;grid-template-columns:420px 1fr;gap:20px;align-items:start;}
@media(max-width:900px){.layout{grid-template-columns:1fr;}}

/* ── FORM CARD ── */
.form-card{background:var(--s1);border:1.5px solid var(--b1);border-radius:18px;overflow:hidden;box-shadow:var(--shadow);position:sticky;top:20px;}
.form-head{padding:18px 20px 14px;border-bottom:1.5px solid var(--b1);background:linear-gradient(135deg,rgba(67,97,238,.05),rgba(114,9,183,.03));}
.form-title{font-family:'Barlow',sans-serif;font-size:16px;font-weight:800;color:var(--tx);display:flex;align-items:center;gap:8px;}
.form-body{padding:18px 20px;}
.fg{margin-bottom:13px;}
.fl{display:block;font-size:9.5px;font-weight:800;color:var(--tx2);text-transform:uppercase;letter-spacing:1px;margin-bottom:5px;}
.fi{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);font-family:'Nunito',sans-serif;font-size:13px;font-weight:600;padding:9px 12px;border-radius:10px;outline:none;transition:all .2s;}
.fi:focus{border-color:var(--blue);background:var(--s1);box-shadow:0 0 0 3px rgba(67,97,238,.1);}
.fi::placeholder{color:var(--tx4);}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:10px;}

/* ── PERM GRID ── */
.perm-section{margin-bottom:0;}
.perm-label{font-size:9.5px;font-weight:800;color:var(--tx2);text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;display:block;}
.perm-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.perm-item{position:relative;}
.perm-item input[type=checkbox]{position:absolute;opacity:0;width:0;height:0;}
.perm-item label{display:flex;flex-direction:column;gap:3px;padding:11px 12px;border-radius:10px;border:1.5px solid var(--b1);background:var(--s2);cursor:pointer;transition:all .2s;height:100%;}
.perm-item label .pico{font-size:18px;margin-bottom:3px;}
.perm-item label .pname{font-size:12px;font-weight:800;color:var(--tx);line-height:1.2;}
.perm-item label .pdesc{font-size:10px;color:var(--tx3);line-height:1.4;}
.perm-item input:checked + label{border-color:var(--active-color,var(--blue));background:color-mix(in srgb,var(--active-color,var(--blue)) 8%,white);}
.perm-item label:hover{border-color:var(--active-color,var(--blue));transform:translateY(-1px);box-shadow:var(--shadow);}
.perm-check{position:absolute;top:9px;right:9px;width:18px;height:18px;border-radius:50%;background:var(--active-color,var(--blue));display:none;align-items:center;justify-content:center;font-size:10px;color:#fff;font-weight:800;}
.perm-item input:checked ~ label .perm-check{display:flex;}

/* ── BTN ── */
.btn{display:inline-flex;align-items:center;gap:5px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;border:none;transition:all .2s;font-family:'Nunito',sans-serif;white-space:nowrap;}
.btn-p{background:var(--blue);color:#fff;box-shadow:0 4px 14px rgba(67,97,238,.3);}
.btn-p:hover{background:#3451d1;transform:translateY(-1px);}
.btn-s{background:var(--green);color:#fff;}
.btn-d{background:var(--red);color:#fff;}
.btn-g{background:var(--s1);border:1.5px solid var(--b1);color:var(--tx2);}
.btn-g:hover{border-color:var(--blue);color:var(--blue);}
.btn-sm{padding:5px 11px;font-size:11px;}
.btn-xs{padding:3px 9px;font-size:10.5px;}
.bgrp{display:flex;gap:5px;flex-wrap:wrap;}
.btn-full{width:100%;justify-content:center;padding:11px;}

/* ── SA CARDS ── */
.sa-list{display:flex;flex-direction:column;gap:12px;}
.sa-card{background:var(--s1);border:1.5px solid var(--b1);border-radius:16px;overflow:hidden;box-shadow:var(--shadow);transition:all .2s;}
.sa-card:hover{box-shadow:0 8px 28px rgba(67,97,238,.12);transform:translateY(-1px);}
.sa-card.inactive{opacity:.65;}
.sa-top{display:flex;align-items:flex-start;gap:14px;padding:18px 18px 14px;}
.sa-av{width:50px;height:50px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:800;color:#fff;flex-shrink:0;letter-spacing:-1px;}
.sa-info{flex:1;min-width:0;}
.sa-name{font-size:15px;font-weight:800;color:var(--tx);line-height:1.2;}
.sa-email{font-size:11.5px;color:var(--blue);margin-top:2px;}
.sa-meta{font-size:10px;color:var(--tx3);font-family:'JetBrains Mono',monospace;margin-top:3px;}
.sa-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:99px;font-size:10px;font-weight:700;margin-top:4px;}
.sa-badge-on{background:rgba(6,214,160,.12);color:#059669;border:1px solid rgba(6,214,160,.25);}
.sa-badge-off{background:rgba(131,133,168,.1);color:var(--tx3);border:1px solid rgba(131,133,168,.2);}

/* ── PERM TAGS ── */
.perm-tags{display:flex;flex-wrap:wrap;gap:5px;padding:0 18px 14px;}
.ptag{display:inline-flex;align-items:center;gap:3px;padding:4px 10px;border-radius:99px;font-size:10px;font-weight:700;}
.ptag-on{border:1px solid;}
.ptag-off{background:rgba(131,133,168,.07);color:var(--tx4);border:1px solid rgba(131,133,168,.15);}

/* ── ACTIONS ── */
.sa-actions{padding:12px 18px;border-top:1px solid var(--b1);background:var(--s2);display:flex;gap:6px;flex-wrap:wrap;align-items:center;}

/* ── MODAL ── */
.ov{position:fixed;inset:0;background:rgba(26,28,46,.7);backdrop-filter:blur(10px);z-index:200;display:none;align-items:center;justify-content:center;padding:16px;}
.ov.open{display:flex;}
.modal{background:var(--s1);border:1.5px solid var(--b1);border-radius:20px;width:100%;max-width:520px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 60px rgba(26,28,46,.25);}
.mh{padding:15px 18px;border-bottom:1.5px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.mt2{font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;color:var(--tx);}
.mc{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx3);font-size:15px;cursor:pointer;width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.mc:hover{color:var(--red);}
.mb{padding:16px 18px;}
.mf{padding:12px 18px;border-top:1.5px solid var(--b1);display:flex;gap:7px;justify-content:flex-end;}

/* ── ALERT ── */
.al{padding:9px 13px;border-radius:9px;font-size:12.5px;margin-bottom:14px;display:flex;align-items:center;gap:7px;font-weight:600;}
.al-s{background:rgba(6,214,160,.08);border:1px solid rgba(6,214,160,.2);color:#028a5b;}
.al-e{background:rgba(239,71,111,.08);border:1px solid rgba(239,71,111,.2);color:var(--red);}
.al-w{background:rgba(255,183,3,.08);border:1px solid rgba(255,183,3,.2);color:#b07800;}

/* ── EMPTY ── */
.empty{text-align:center;padding:60px 20px;background:var(--s1);border:1.5px dashed var(--b2);border-radius:18px;}
.empty-ico{font-size:44px;margin-bottom:12px;opacity:.35;}
.empty-t{font-size:15px;font-weight:700;color:var(--tx);margin-bottom:6px;}
.empty-s{font-size:12px;color:var(--tx3);}

/* ── TOAST ── */
#toast{position:fixed;bottom:20px;right:20px;background:var(--s1);border:1.5px solid var(--b1);border-radius:14px;padding:11px 16px;display:flex;align-items:center;gap:9px;font-size:13px;font-weight:700;color:var(--tx);box-shadow:0 12px 40px rgba(26,28,46,.15);z-index:999;opacity:0;transform:translateY(12px) scale(.96);transition:all .3s cubic-bezier(.34,1.56,.64,1);pointer-events:none;}
#toast.show{opacity:1;transform:translateY(0) scale(1);}

/* ── BACK BTN ── */
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;background:var(--s1);border:1.5px solid var(--b1);border-radius:9px;color:var(--tx2);font-size:12px;font-weight:700;text-decoration:none;margin-bottom:20px;transition:all .2s;}
.back-btn:hover{border-color:var(--blue);color:var(--blue);}

/* ── STATS BAR ── */
.stats-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px;}
.stat-pill{background:var(--s1);border:1.5px solid var(--b1);border-radius:12px;padding:14px 16px;text-align:center;box-shadow:var(--shadow);}
.stat-v{font-family:'Barlow',sans-serif;font-size:24px;font-weight:900;color:var(--tx);}
.stat-l{font-size:10px;color:var(--tx3);font-weight:700;margin-top:2px;text-transform:uppercase;letter-spacing:.5px;}
</style>
</head>
<body>
<div class="wrap">

  <!-- Back -->
  <a href="http://localhost:8080/horizonstore/admin/frontend/pages/dashboard.php" class="back-btn">← Retounen Admin</a>

  <!-- Flash -->
  <?php if($flash): ?>
  <div class="al al-<?= $flash['t'] === 's' ? 's' : ($flash['t'] === 'e' ? 'e' : 'w') ?>">
    <?= esc($flash['m']) ?>
  </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="pg-header">
    <div>
      <div class="pg-title">🛡️ Jesyon Sous Admins</div>
      <div class="pg-sub"><?= count($subAdmins) ?> Sous Admin enrejistrè · Aksè limite selon dwa ou chwazi</div>
    </div>
    <a href="sub_login.php" target="_blank" class="btn btn-g btn-sm">↗ Pòtal Sous Admin</a>
  </div>

  <!-- Stats -->
  <div class="stats-bar">
    <div class="stat-pill">
      <div class="stat-v"><?= count($subAdmins) ?></div>
      <div class="stat-l">Total</div>
    </div>
    <div class="stat-pill">
      <div class="stat-v" style="color:var(--green)"><?= count(array_filter($subAdmins, fn($s)=>$s['is_active'])) ?></div>
      <div class="stat-l">Aktif</div>
    </div>
    <div class="stat-pill">
      <div class="stat-v" style="color:var(--tx3)"><?= count(array_filter($subAdmins, fn($s)=>!$s['is_active'])) ?></div>
      <div class="stat-l">Dezaktive</div>
    </div>
  </div>

  <div class="layout">

    <!-- ══ FORMULÈ ENSKRIPSYON ══ -->
    <div class="form-card">
      <div class="form-head">
        <div class="form-title">➕ Kreye Nouvo Sous Admin</div>
        <div style="font-size:11px;color:var(--tx3);margin-top:4px">Ranpli enfòmasyon epi chwazi dwa ou vle ba li</div>
      </div>
      <div class="form-body">
        <form method="POST" id="create-form">
          <input type="hidden" name="action" value="create">

          <!-- Enfòmasyon debaz -->
          <div class="row2">
            <div class="fg">
              <label class="fl">Prenon</label>
              <input class="fi" type="text" name="prenom" placeholder="Jean" autocomplete="off">
            </div>
            <div class="fg">
              <label class="fl">Non *</label>
              <input class="fi" type="text" name="name" placeholder="Pierre" required autocomplete="off">
            </div>
          </div>
          <div class="fg">
            <label class="fl">Adrès Imel *</label>
            <input class="fi" type="email" name="email" placeholder="jean@horizonstore.com" required autocomplete="off">
          </div>
          <div class="fg">
            <label class="fl">Modpas * (min. 8 karaktè)</label>
            <div style="position:relative">
              <input class="fi" type="password" id="pass-field" name="password" placeholder="••••••••••" required minlength="8" autocomplete="new-password">
              <button type="button" onclick="togglePass()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--tx3);font-size:16px" id="pass-eye">👁</button>
            </div>
            <!-- Fòs modpas -->
            <div style="height:4px;border-radius:2px;background:var(--b1);margin-top:6px;overflow:hidden">
              <div id="pass-strength-bar" style="height:100%;width:0;border-radius:2px;transition:all .3s;background:var(--red)"></div>
            </div>
            <div id="pass-strength-txt" style="font-size:10px;color:var(--tx3);margin-top:3px"></div>
          </div>

          <!-- ── CHWAZI DWA ── -->
          <div class="fg perm-section" style="margin-top:18px">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
              <span class="perm-label" style="margin-bottom:0">🔐 Chwazi Dwa Sous Admin Lan</span>
              <div style="display:flex;gap:6px">
                <button type="button" class="btn btn-xs btn-g" onclick="selAll(true)">Tout ✓</button>
                <button type="button" class="btn btn-xs btn-g" onclick="selAll(false)">Anyen ✕</button>
              </div>
            </div>
            <div class="perm-grid">
              <?php foreach($ALL_PERMS as $pkey => [$pico, $pname, $pdesc, $pcolor]): ?>
              <div class="perm-item" style="--active-color:<?= $pcolor ?>">
                <input type="checkbox" name="permissions[]" value="<?= $pkey ?>"
                       id="perm-<?= $pkey ?>"
                       onchange="updatePermCheck('<?= $pkey ?>')">
                <label for="perm-<?= $pkey ?>">
                  <span class="pico"><?= $pico ?></span>
                  <span class="pname"><?= $pname ?></span>
                  <span class="pdesc"><?= $pdesc ?></span>
                  <div class="perm-check" id="chk-<?= $pkey ?>">✓</div>
                </label>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Sèlman dwa chwazi -->
          <div id="perm-summary" style="display:none;margin:12px 0;padding:9px 12px;background:rgba(67,97,238,.06);border:1px solid rgba(67,97,238,.15);border-radius:8px;font-size:11.5px;color:var(--blue);font-weight:600"></div>

          <button type="submit" class="btn btn-p btn-full" style="margin-top:6px">
            🛡️ Kreye Sous Admin
          </button>
        </form>
      </div>
    </div>

    <!-- ══ LIS SOUS ADMINS ══ -->
    <div>
      <?php if(empty($subAdmins)): ?>
      <div class="empty">
        <div class="empty-ico">🛡️</div>
        <div class="empty-t">Pa gen Sous Admin toujou</div>
        <div class="empty-s">Ranpli fòm nan bò gòch pou kreye premye Sous Admin ou a.</div>
      </div>
      <?php else: ?>
      <div class="sa-list">
        <?php
        $COLORS = ['#4361ee','#7209b7','#06d6a0','#fb8500','#ef476f','#4cc9f0','#f59e0b','#10b981'];
        foreach($subAdmins as $sa):
          $saPerms  = json_decode($sa['permissions'] ?? '[]', true);
          $init     = strtoupper(substr($sa['prenom']??'S',0,1).substr($sa['name']??'A',0,1));
          $fullName = trim(($sa['prenom']??'').' '.($sa['name']??''));
          $bg       = $COLORS[abs(crc32($sa['id'])) % count($COLORS)];
        ?>
        <div class="sa-card <?= !$sa['is_active'] ? 'inactive' : '' ?>">

          <!-- Top -->
          <div class="sa-top">
            <div class="sa-av" style="background:<?= $bg ?>">
              <?= esc($init) ?>
            </div>
            <div class="sa-info">
              <div class="sa-name"><?= esc($fullName) ?></div>
              <div class="sa-email">📧 <?= esc($sa['email']) ?></div>
              <div class="sa-meta">
                Kreye: <?= date('d/m/Y', strtotime($sa['created_at'])) ?>
                <?= $sa['last_login']
                    ? ' · Dènye koneksyon: '.date('d/m/Y H:i',strtotime($sa['last_login']))
                    : ' · Pako janm konekte' ?>
              </div>
              <div class="sa-badge <?= $sa['is_active'] ? 'sa-badge-on' : 'sa-badge-off' ?>">
                <?= $sa['is_active'] ? '● Aktif' : '⏸ Dezaktive' ?>
              </div>
            </div>
            <!-- Dwa konte -->
            <div style="text-align:right;flex-shrink:0">
              <div style="font-family:'JetBrains Mono',monospace;font-size:22px;font-weight:800;color:<?= $bg ?>">
                <?= count($saPerms) ?>
              </div>
              <div style="font-size:9px;color:var(--tx3);font-weight:700">DWA</div>
            </div>
          </div>

          <!-- Perm tags -->
          <div class="perm-tags">
            <?php foreach($ALL_PERMS as $pk => [$pio, $pn, $pd, $pc]):
              $has = in_array($pk, $saPerms);
            ?>
            <span class="ptag <?= $has ? 'ptag-on' : 'ptag-off' ?>"
                  <?= $has ? "style=\"background:color-mix(in srgb,{$pc} 10%,white);color:{$pc};border-color:color-mix(in srgb,{$pc} 30%,transparent)\"" : '' ?>>
              <?= $pio ?> <?= $pn ?>
            </span>
            <?php endforeach; ?>
          </div>

          <!-- Aksyon -->
          <div class="sa-actions">
            <button class="btn btn-g btn-sm"
              onclick='oEditPerms(<?= json_encode([
                "id"=>$sa['id'],
                "name"=>$fullName,
                "email"=>$sa['email'],
                "perms"=>$saPerms,
                "bg"=>$bg,
                "init"=>$init
              ], JSON_HEX_APOS|JSON_HEX_TAG) ?>)'>
              ✏️ Modifye Dwa
            </button>
            <button class="btn btn-g btn-sm"
              onclick='oResetPass(<?= json_encode(["id"=>$sa['id'],"name"=>$fullName], JSON_HEX_APOS|JSON_HEX_TAG) ?>)'>
              🔑 Chanje Modpas
            </button>
            <?php if($sa['is_active']): ?>
            <button class="btn btn-sm" style="background:rgba(255,183,3,.1);border:1px solid rgba(255,183,3,.25);color:var(--gold)"
              onclick="sf({action:'toggle',sa_id:'<?=$sa['id']?>',active:'0'})">⏸ Dezaktive</button>
            <?php else: ?>
            <button class="btn btn-s btn-sm"
              onclick="sf({action:'toggle',sa_id:'<?=$sa['id']?>',active:'1'})">▶ Aktive</button>
            <?php endif; ?>
            <button class="btn btn-d btn-sm" style="margin-left:auto"
              onclick="oDel('<?= esc($sa['id']) ?>','<?= esc(addslashes($fullName)) ?>')">🗑️</button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /layout -->
</div><!-- /wrap -->

<!-- ══ MODAL: Modifye Dwa ══ -->
<div class="ov" id="m-edit" onclick="if(event.target===this)cm('m-edit')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:520px">
    <div class="mh">
      <div class="mt2">✏️ Modifye Dwa Sous Admin</div>
      <button class="mc" onclick="cm('m-edit')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="update_perms">
      <input type="hidden" name="sa_id" id="edit-id">
      <div class="mb">
        <!-- Info Sous Admin -->
        <div style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--s2);border-radius:10px;margin-bottom:16px">
          <div id="edit-av" style="width:42px;height:42px;border-radius:10px;background:#4361ee;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:800;color:#fff;flex-shrink:0"></div>
          <div>
            <div id="edit-name" style="font-size:14px;font-weight:800;color:var(--tx)"></div>
            <div id="edit-email" style="font-size:11.5px;color:var(--blue)"></div>
          </div>
        </div>
        <!-- Pèmisyon grid -->
        <div style="font-size:9.5px;font-weight:800;color:var(--tx2);text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">🔐 Chwazi Dwa Li</div>
        <div class="perm-grid" style="gap:8px">
          <?php foreach($ALL_PERMS as $pkey => [$pico, $pname, $pdesc, $pcolor]): ?>
          <div class="perm-item" style="--active-color:<?= $pcolor ?>">
            <input type="checkbox" name="permissions[]" value="<?= $pkey ?>"
                   id="eperm-<?= $pkey ?>"
                   onchange="updateEPermCheck('<?= $pkey ?>')">
            <label for="eperm-<?= $pkey ?>">
              <span class="pico"><?= $pico ?></span>
              <span class="pname"><?= $pname ?></span>
              <span class="pdesc"><?= $pdesc ?></span>
              <div class="perm-check" id="echk-<?= $pkey ?>">✓</div>
            </label>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-edit')">Anile</button>
        <button type="submit" class="btn btn-p">💾 Sove Chanjman</button>
      </div>
    </form>
  </div>
</div>

<!-- ══ MODAL: Chanje Modpas ══ -->
<div class="ov" id="m-pass" onclick="if(event.target===this)cm('m-pass')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:400px">
    <div class="mh">
      <div class="mt2">🔑 Chanje Modpas</div>
      <button class="mc" onclick="cm('m-pass')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="reset_pass">
      <input type="hidden" name="sa_id" id="pass-uid">
      <div class="mb">
        <div style="font-size:13px;color:var(--tx);margin-bottom:12px">Sous Admin: <strong id="pass-name"></strong></div>
        <div class="fg">
          <label class="fl">Nouvo Modpas (min. 8 karaktè)</label>
          <input class="fi" type="password" name="new_password" placeholder="Nouvo modpas..." required minlength="8">
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-pass')">Anile</button>
        <button type="submit" class="btn btn-p">🔑 Chanje</button>
      </div>
    </form>
  </div>
</div>

<!-- ══ MODAL: Efase ══ -->
<div class="ov" id="m-del" onclick="if(event.target===this)cm('m-del')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:360px">
    <div class="mh"><div class="mt2">🗑️ Efase Sous Admin</div><button class="mc" onclick="cm('m-del')">×</button></div>
    <form method="POST">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="sa_id" id="del-id">
      <div class="mb" style="text-align:center;padding:20px 16px">
        <div style="font-size:36px;margin-bottom:10px">🗑️</div>
        <div style="font-size:14px;font-weight:700;color:var(--tx);margin-bottom:6px">Efase <span id="del-name"></span>?</div>
        <div style="font-size:12px;color:var(--tx2);margin-bottom:12px">Sous Admin sa a pap ka konekte ankò.</div>
        <div style="background:rgba(239,71,111,.07);border:1px solid rgba(239,71,111,.2);border-radius:8px;padding:9px;font-size:11.5px;color:var(--red)">
          ⚠️ Aksyon <strong>ireversib</strong>
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-del')">Anile</button>
        <button type="submit" class="btn btn-d">🗑️ Wi, Efase</button>
      </div>
    </form>
  </div>
</div>

<div id="toast"><span id="tico"></span><span id="tmsg"></span></div>

<script>
const ALL_PERM_KEYS = <?= json_encode(array_keys($ALL_PERMS)) ?>;

// ── Pèmisyon summary ──
function updatePermCheck(key) {
  const chk = document.getElementById('chk-'+key);
  const inp = document.getElementById('perm-'+key);
  if(chk) chk.style.display = inp?.checked ? 'flex' : 'none';
  updateSummary();
}
function updateEPermCheck(key) {
  const chk = document.getElementById('echk-'+key);
  const inp = document.getElementById('eperm-'+key);
  if(chk) chk.style.display = inp?.checked ? 'flex' : 'none';
}
function updateSummary() {
  const checked = ALL_PERM_KEYS.filter(k => document.getElementById('perm-'+k)?.checked);
  const el = document.getElementById('perm-summary');
  if(!el) return;
  if(!checked.length) { el.style.display='none'; return; }
  const labels = <?= json_encode(array_map(fn($v)=>$v[0].' '.$v[1], $ALL_PERMS)) ?>;
  const keys   = <?= json_encode(array_keys($ALL_PERMS)) ?>;
  const names  = checked.map(k => labels[keys.indexOf(k)]).join(', ');
  el.style.display='block';
  el.textContent = '✅ Dwa chwazi: ' + names;
}
function selAll(v) {
  ALL_PERM_KEYS.forEach(k => {
    const inp = document.getElementById('perm-'+k);
    const chk = document.getElementById('chk-'+k);
    if(inp) inp.checked = v;
    if(chk) chk.style.display = v ? 'flex' : 'none';
  });
  updateSummary();
}

// ── Fòs modpas ──
document.getElementById('pass-field')?.addEventListener('input', function(){
  const v = this.value;
  let score = 0;
  if(v.length >= 8)  score++;
  if(v.length >= 12) score++;
  if(/[A-Z]/.test(v)) score++;
  if(/[0-9]/.test(v)) score++;
  if(/[^A-Za-z0-9]/.test(v)) score++;
  const bar = document.getElementById('pass-strength-bar');
  const txt = document.getElementById('pass-strength-txt');
  const w   = [0,20,40,60,80,100][score];
  const c   = ['','#ef476f','#fb8500','#ffb703','#06d6a0','#4361ee'][score];
  const l   = ['','Trè fèb','Fèb','Mwayen','Bon','Ekselan'][score];
  if(bar){ bar.style.width=w+'%'; bar.style.background=c; }
  if(txt){ txt.textContent=v.length?l:''; txt.style.color=c; }
});

// ── Toggle pass visibility ──
function togglePass(){
  const f = document.getElementById('pass-field');
  const e = document.getElementById('pass-eye');
  if(!f) return;
  f.type = f.type==='password' ? 'text' : 'password';
  e.textContent = f.type==='password' ? '👁' : '🙈';
}

// ── Modals ──
function om(id){ document.getElementById(id)?.classList.add('open'); }
function cm(id){ document.getElementById(id)?.classList.remove('open'); }
document.addEventListener('keydown', e=>{ if(e.key==='Escape') document.querySelectorAll('.ov.open').forEach(el=>el.classList.remove('open')); });

function oEditPerms(sa) {
  document.getElementById('edit-id').value = sa.id;
  document.getElementById('edit-name').textContent  = sa.name;
  document.getElementById('edit-email').textContent = '📧 ' + sa.email;
  const av = document.getElementById('edit-av');
  if(av){ av.textContent=sa.init; av.style.background=sa.bg; }
  ALL_PERM_KEYS.forEach(k => {
    const inp = document.getElementById('eperm-'+k);
    const chk = document.getElementById('echk-'+k);
    const has = sa.perms.includes(k);
    if(inp) inp.checked = has;
    if(chk) chk.style.display = has ? 'flex' : 'none';
  });
  om('m-edit');
}

function oResetPass(sa) {
  document.getElementById('pass-uid').value       = sa.id;
  document.getElementById('pass-name').textContent = sa.name;
  om('m-pass');
}

function oDel(id, name) {
  document.getElementById('del-id').value        = id;
  document.getElementById('del-name').textContent = name;
  om('m-del');
}

// ── Submit helper (toggle/delete) ──
function sf(data) {
  const f = document.createElement('form');
  f.method = 'POST';
  Object.entries(data).forEach(([k,v])=>{
    const i = document.createElement('input');
    i.type='hidden'; i.name=k; i.value=v;
    f.appendChild(i);
  });
  document.body.appendChild(f);
  f.submit();
}

// ── Toast ──
<?php if($flash): ?>
document.addEventListener('DOMContentLoaded', () => {
  const icons = {s:'✅',e:'🚫',w:'⚠️'};
  const type  = <?= json_encode($flash['t']) ?>;
  document.getElementById('tico').textContent = icons[type]||'✅';
  document.getElementById('tmsg').textContent = <?= json_encode($flash['m']) ?>;
  const el = document.getElementById('toast');
  el.classList.add('show');
  setTimeout(()=>el.classList.remove('show'),4500);
});
<?php endif; ?>
</script>
</body>
</html>