<?php
// admin/admin_profile.php — Jere Profil Admin & Sous Admin
session_start();
require_once __DIR__ . '/../../../backend/helpers/functions.php';

$db = getDB();

// ── Detèmine ki tip itilizatè ki konekte ──────────────────────────────────────
$isSuperAdmin = false;
$isSubAdmin   = false;
$profileData  = null;
$profileType  = '';

if (!empty($_SESSION['user_id'])) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'ADMIN' LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $profileData = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($profileData) { $isSuperAdmin = true; $profileType = 'admin'; }
}

if (!$isSuperAdmin && !empty($_SESSION['sub_admin_id'])) {
    $stmt = $db->prepare("SELECT * FROM sub_admins WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$_SESSION['sub_admin_id']]);
    $profileData = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($profileData) { $isSubAdmin = true; $profileType = 'sub_admin'; }
}

if (!$isSuperAdmin && !$isSubAdmin) {
    header('Location: index.php'); exit;
}

$errors   = [];
$success  = '';

// ── TRAITEMENT POST ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── 1. Chanje enfòmasyon jeneral ─────────────────────────────────────────
    if ($action === 'update_info') {
        $prenom = trim($_POST['prenom'] ?? '');
        $name   = trim($_POST['name']   ?? '');
        $email  = trim($_POST['email']  ?? '');

        if (!$prenom || !$name)  $errors[] = "Prenom ak non obligatwa.";
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Imel invalide.";

        // Verifye si imel pa deja pran pa yon lòt
        if (empty($errors)) {
            if ($isSuperAdmin) {
                $chk = $db->prepare("SELECT id FROM users WHERE email=? AND id!=?");
                $chk->execute([$email, $profileData['id']]);
            } else {
                $chk = $db->prepare("SELECT id FROM sub_admins WHERE email=? AND id!=?");
                $chk->execute([$email, $profileData['id']]);
            }
            if ($chk->fetch()) $errors[] = "Imel sa deja itilize.";
        }

        if (empty($errors)) {
            if ($isSuperAdmin) {
                $db->prepare("UPDATE users SET prenom=?, name=?, email=?, updated_at=NOW() WHERE id=?")
                   ->execute([$prenom, $name, $email, $profileData['id']]);
            } else {
                $db->prepare("UPDATE sub_admins SET prenom=?, name=?, email=?, updated_at=NOW() WHERE id=?")
                   ->execute([$prenom, $name, $email, $profileData['id']]);
                $_SESSION['sub_admin_name'] = trim($prenom . ' ' . $name);
                $_SESSION['sub_admin_email'] = $email;
            }
            // Rechaje done
            if ($isSuperAdmin) {
                $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
                $stmt->execute([$profileData['id']]);
            } else {
                $stmt = $db->prepare("SELECT * FROM sub_admins WHERE id=?");
                $stmt->execute([$profileData['id']]);
            }
            $profileData = $stmt->fetch(PDO::FETCH_ASSOC);
            $success = "Enfòmasyon mete ajou avèk siksè! ✅";
        }
    }

    // ── 2. Chanje modpas ─────────────────────────────────────────────────────
    if ($action === 'change_password') {
        $current  = $_POST['current_password']  ?? '';
        $new      = $_POST['new_password']       ?? '';
        $confirm  = $_POST['confirm_password']   ?? '';

        if (!$current || !$new || !$confirm) $errors[] = "Ranpli tout champ modpas.";
        if (strlen($new) < 8)                $errors[] = "Modpas nouvo a dwe gen omwen 8 karaktè.";
        if ($new !== $confirm)               $errors[] = "Modpas nouvo yo pa menm.";

        if (empty($errors)) {
            if (!password_verify($current, $profileData['password'])) {
                $errors[] = "Modpas aktyèl la pa kòrèk.";
            }
        }

        if (empty($errors)) {
            $hashed = password_hash($new, PASSWORD_DEFAULT);
            if ($isSuperAdmin) {
                $db->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?")
                   ->execute([$hashed, $profileData['id']]);
            } else {
                $db->prepare("UPDATE sub_admins SET password=?, updated_at=NOW() WHERE id=?")
                   ->execute([$hashed, $profileData['id']]);
            }
            $success = "Modpas chanje avèk siksè! 🔐";
        }
    }

    // ── 3. Upload foto profil ─────────────────────────────────────────────────
    if ($action === 'upload_photo') {
        if (empty($_FILES['photo']['name'])) {
            $errors[] = "Chwazi yon foto anvan ou soumèt.";
        } else {
            $file    = $_FILES['photo'];
            $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
            $maxSize = 3 * 1024 * 1024; // 3MB

            if (!in_array($file['type'], $allowed))   $errors[] = "Sèlman JPEG, PNG, WEBP oswa GIF.";
            if ($file['size'] > $maxSize)              $errors[] = "Foto a twò gwo (max 3MB).";
            if ($file['error'] !== UPLOAD_ERR_OK)      $errors[] = "Erè uploading foto.";

            if (empty($errors)) {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'avatar_' . uniqid() . '.' . strtolower($ext);
                $uploadDir = __DIR__ . '/../uploads/avatars/';

                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $dest = $uploadDir . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $avatarUrl = SITE_URL . '/uploads/avatars/' . $filename;

                    // Efase ansyen foto si li se yon avatar uploade
                    $oldAvatar = $profileData['avatar'] ?? ($profileData['photo'] ?? '');
                    if ($oldAvatar && strpos($oldAvatar, '/uploads/avatars/') !== false) {
                        $oldPath = __DIR__ . '/../uploads/avatars/' . basename($oldAvatar);
                        if (file_exists($oldPath)) @unlink($oldPath);
                    }

                    if ($isSuperAdmin) {
                        $db->prepare("UPDATE users SET avatar=?, updated_at=NOW() WHERE id=?")
                           ->execute([$avatarUrl, $profileData['id']]);
                    } else {
                        $db->prepare("UPDATE sub_admins SET photo=?, updated_at=NOW() WHERE id=?")
                           ->execute([$avatarUrl, $profileData['id']]);
                    }

                    // Rechaje
                    if ($isSuperAdmin) {
                        $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
                    } else {
                        $stmt = $db->prepare("SELECT * FROM sub_admins WHERE id=?");
                    }
                    $stmt->execute([$profileData['id']]);
                    $profileData = $stmt->fetch(PDO::FETCH_ASSOC);
                    $success = "Foto profil mete ajou! 📸";
                } else {
                    $errors[] = "Echèk nan upload foto. Verifye pèmisyon dosye.";
                }
            }
        }
    }

    // ── 4. Retire foto ───────────────────────────────────────────────────────
    if ($action === 'remove_photo') {
        $oldAvatar = $profileData['avatar'] ?? ($profileData['photo'] ?? '');
        if ($oldAvatar && strpos($oldAvatar, '/uploads/avatars/') !== false) {
            $oldPath = __DIR__ . '/../uploads/avatars/' . basename($oldAvatar);
            if (file_exists($oldPath)) @unlink($oldPath);
        }
        if ($isSuperAdmin) {
            $db->prepare("UPDATE users SET avatar=NULL, updated_at=NOW() WHERE id=?")->execute([$profileData['id']]);
            $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
        } else {
            $db->prepare("UPDATE sub_admins SET photo=NULL, updated_at=NOW() WHERE id=?")->execute([$profileData['id']]);
            $stmt = $db->prepare("SELECT * FROM sub_admins WHERE id=?");
        }
        $stmt->execute([$profileData['id']]);
        $profileData = $stmt->fetch(PDO::FETCH_ASSOC);
        $success = "Foto retire. ✅";
    }

    // ── 5. Upload logo site (Super Admin sèlman) ─────────────────────────────
    if ($action === 'upload_logo' && $isSuperAdmin) {
        if (empty($_FILES['logo']['name'])) {
            $errors[] = "Chwazi yon imaj pou logo a.";
        } else {
            $file    = $_FILES['logo'];
            $allowed = ['image/jpeg','image/png','image/webp','image/gif','image/svg+xml'];
            $maxSize = 2 * 1024 * 1024; // 2MB

            if (!in_array($file['type'], $allowed))  $errors[] = "Sèlman JPEG, PNG, WEBP, GIF oswa SVG.";
            if ($file['size'] > $maxSize)             $errors[] = "Logo a twò gwo (max 2MB).";
            if ($file['error'] !== UPLOAD_ERR_OK)     $errors[] = "Erè uploading logo.";

            if (empty($errors)) {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $logoPath = __DIR__ . '/../../../images/hs_logo.' . strtolower($ext);
                // Backup ansyen logo
                $oldLogo  = __DIR__ . '/../../../images/hs_logo.png';
                if (file_exists($oldLogo)) @rename($oldLogo, $oldLogo . '.bak');
                if (move_uploaded_file($file['tmp_name'], $logoPath)) {
                    // Si se pa .png, efase .png.bak epi kreye yon kopi .png
                    if (strtolower($ext) !== 'png') {
                        @copy($logoPath, $oldLogo);
                    } else {
                        @unlink($oldLogo . '.bak');
                    }
                    $success = "Logo mete ajou avèk siksè! 🖼️ Refresh paj la pou wè chanjman an.";
                } else {
                    // Restore backup
                    if (file_exists($oldLogo . '.bak')) @rename($oldLogo . '.bak', $oldLogo);
                    $errors[] = "Echèk upload logo. Verifye pèmisyon dosye images/.";
                }
            }
        }
    }

    // ── 6. Retire logo (restore default) ────────────────────────────────────
    if ($action === 'remove_logo' && $isSuperAdmin) {
        $logoDir = __DIR__ . '/../../../images/';
        foreach (['hs_logo.png','hs_logo.jpg','hs_logo.jpeg','hs_logo.webp','hs_logo.svg','hs_logo.gif'] as $f) {
            if (file_exists($logoDir . $f)) @unlink($logoDir . $f);
        }
        $success = "Logo retire. Tèks HorizonStore ap afiche nan plas li. ✅";
    }
}

// ── Valè pou afichaj ─────────────────────────────────────────────────────────
$fullName    = trim(($profileData['prenom'] ?? '') . ' ' . ($profileData['name'] ?? ''));
$initials    = strtoupper(substr($profileData['prenom'] ?? 'A', 0, 1) . substr($profileData['name'] ?? 'D', 0, 1));
$avatarUrl   = $isSuperAdmin ? ($profileData['avatar'] ?? '') : ($profileData['photo'] ?? '');
$roleLabel   = $isSuperAdmin ? '👑 Super Administrateur' : '🛡️ Sous Administrateur';
$backUrl     = $isSuperAdmin ? 'index.php' : 'sub_dashboard.php';

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Profil — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;600;700;800;900&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0d1117;--s1:#161b27;--s2:#1c2333;--b1:rgba(255,255,255,.08);--b2:rgba(255,255,255,.12);
  --tx:#e6edf3;--tx2:#8b949e;--tx3:#6e7681;
  --blue:#4361ee;--gold:#c9a84c;--green:#06d6a0;--red:#ef476f;--purple:#7209b7;
  --radius:14px;--shadow:0 8px 32px rgba(0,0,0,.4);
}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;padding:32px 16px}
body::before{content:'';position:fixed;inset:0;background:radial-gradient(ellipse 800px 600px at 15% 20%,rgba(67,97,238,.08),transparent 60%),radial-gradient(ellipse 600px 500px at 85% 85%,rgba(114,9,183,.06),transparent 60%);pointer-events:none;z-index:0}
.wrap{max-width:900px;margin:0 auto;position:relative;z-index:1}

/* Topbar */
.topbar{display:flex;align-items:center;gap:14px;margin-bottom:32px}
.back-btn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;background:var(--s2);border:1px solid var(--b1);border-radius:10px;color:var(--tx2);font-size:13px;font-weight:700;text-decoration:none;transition:all .2s}
.back-btn:hover{background:var(--s1);color:var(--tx);border-color:var(--b2)}
.pg-title{font-family:'Barlow',sans-serif;font-size:22px;font-weight:900;color:var(--tx)}
.role-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 14px;border-radius:99px;font-size:11px;font-weight:800;letter-spacing:.5px}
.role-badge.super{background:rgba(201,168,76,.12);border:1px solid rgba(201,168,76,.25);color:var(--gold)}
.role-badge.sub{background:rgba(67,97,238,.12);border:1px solid rgba(67,97,238,.25);color:#4cc9f0}

/* Grid layout */
.grid{display:grid;grid-template-columns:280px 1fr;gap:24px}
@media(max-width:720px){.grid{grid-template-columns:1fr}}

/* Card */
.card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--radius);padding:28px;box-shadow:var(--shadow)}
.card-title{font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;color:var(--tx);margin-bottom:20px;display:flex;align-items:center;gap:8px;padding-bottom:14px;border-bottom:1px solid var(--b1)}

/* Avatar card */
.avatar-wrap{display:flex;flex-direction:column;align-items:center;gap:0}
.avatar-ring{position:relative;width:120px;height:120px;margin-bottom:16px}
.avatar-img{width:120px;height:120px;border-radius:50%;object-fit:cover;border:3px solid var(--blue);box-shadow:0 0 0 4px rgba(67,97,238,.2)}
.avatar-fallback{width:120px;height:120px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-family:'Barlow',sans-serif;font-size:36px;font-weight:900;color:#fff;border:3px solid var(--blue);box-shadow:0 0 0 4px rgba(67,97,238,.2);letter-spacing:1px}
.avatar-name{font-family:'Barlow',sans-serif;font-size:18px;font-weight:800;color:var(--tx);text-align:center}
.avatar-email{font-size:12px;color:var(--tx2);text-align:center;margin-top:4px;margin-bottom:16px;word-break:break-word}
.avatar-edit-label{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;background:var(--blue);color:#fff;border-radius:10px;font-size:12.5px;font-weight:800;cursor:pointer;transition:all .2s;width:100%;justify-content:center}
.avatar-edit-label:hover{background:#3251d3;transform:translateY(-1px)}
#photo-input{display:none}
.btn-remove{display:inline-flex;align-items:center;justify-content:center;gap:7px;width:100%;padding:9px 18px;background:rgba(239,71,111,.08);border:1px solid rgba(239,71,111,.2);color:var(--red);border-radius:10px;font-size:12.5px;font-weight:800;cursor:pointer;margin-top:8px;transition:all .2s;font-family:'Nunito',sans-serif}
.btn-remove:hover{background:rgba(239,71,111,.15)}
.avatar-hint{font-size:10.5px;color:var(--tx3);text-align:center;margin-top:10px;line-height:1.5}

/* Tabs */
.tabs{display:flex;gap:6px;margin-bottom:20px}
.tab{padding:8px 18px;border-radius:9px;font-size:12.5px;font-weight:800;cursor:pointer;border:1px solid transparent;transition:all .2s;background:transparent;color:var(--tx2);font-family:'Nunito',sans-serif}
.tab.active{background:var(--blue);color:#fff;border-color:var(--blue)}
.tab:hover:not(.active){background:var(--s2);color:var(--tx)}
.tab-content{display:none}
.tab-content.active{display:block}

/* Form */
.fg{margin-bottom:18px}
.fl{display:block;font-size:10.5px;font-weight:800;color:var(--tx2);text-transform:uppercase;letter-spacing:1.2px;margin-bottom:6px}
.fi{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);font-family:'Nunito',sans-serif;font-size:13.5px;font-weight:600;padding:10px 14px;border-radius:10px;outline:none;transition:all .2s}
.fi:focus{border-color:var(--blue);background:rgba(67,97,238,.05);box-shadow:0 0 0 3px rgba(67,97,238,.12)}
.fi::placeholder{color:var(--tx3)}
.fi[readonly]{opacity:.55;cursor:not-allowed}

.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:500px){.row2{grid-template-columns:1fr}}

/* Btn */
.btn-save{display:inline-flex;align-items:center;gap:8px;padding:11px 28px;background:linear-gradient(135deg,var(--blue),#3a0ca3);color:#fff;border:none;border-radius:11px;font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;cursor:pointer;transition:all .2s;box-shadow:0 6px 20px rgba(67,97,238,.3)}
.btn-save:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(67,97,238,.4)}

/* Alerts */
.alert{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:10px;font-size:13px;font-weight:700;margin-bottom:20px}
.alert-success{background:rgba(6,214,160,.1);border:1px solid rgba(6,214,160,.25);color:var(--green)}
.alert-error{background:rgba(239,71,111,.1);border:1px solid rgba(239,71,111,.25);color:var(--red)}

/* Password strength */
.pw-strength{height:4px;border-radius:99px;margin-top:6px;transition:all .3s;background:var(--b1)}
.pw-label{font-size:10px;color:var(--tx3);margin-top:4px;font-weight:700}

/* Info card bottom */
.info-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--b1);font-size:12.5px}
.info-row:last-child{border:none}
.info-row span:first-child{color:var(--tx2);font-weight:700}
.info-row span:last-child{color:var(--tx);font-weight:600}

/* Preview overlay */
#preview-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;align-items:center;justify-content:center;flex-direction:column;gap:16px}
#preview-overlay.show{display:flex}
#preview-img{max-width:320px;max-height:320px;border-radius:50%;border:4px solid var(--blue);object-fit:cover}
.preview-actions{display:flex;gap:12px}
.btn-confirm{padding:11px 28px;background:var(--green);color:#000;border:none;border-radius:10px;font-weight:800;font-size:14px;cursor:pointer;font-family:'Barlow',sans-serif}
.btn-cancel-prev{padding:11px 28px;background:rgba(255,255,255,.1);color:#fff;border:1px solid rgba(255,255,255,.2);border-radius:10px;font-weight:800;font-size:14px;cursor:pointer;font-family:'Barlow',sans-serif}
</style>
</head>
<body>

<!-- Preview overlay pou foto -->
<div id="preview-overlay">
  <img id="preview-img" src="" alt="Preview">
  <div style="color:#fff;font-size:14px;font-weight:700">Konfime chanjman foto?</div>
  <div class="preview-actions">
    <button class="btn-confirm" onclick="confirmUpload()">✅ Konfime</button>
    <button class="btn-cancel-prev" onclick="cancelPreview()">✖ Anile</button>
  </div>
</div>

<div class="wrap">

  <!-- Topbar -->
  <div class="topbar">
    <a href="<?= esc($backUrl) ?>" class="back-btn">← Retounen</a>
    <div class="pg-title">Mon Profil</div>
    <span class="role-badge <?= $isSuperAdmin ? 'super' : 'sub' ?>"><?= $roleLabel ?></span>
  </div>

  <!-- Alerts -->
  <?php if ($success): ?>
  <div class="alert alert-success">✅ <?= esc($success) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <div><?php foreach($errors as $e) echo '• ' . esc($e) . '<br>'; ?></div>
  </div>
  <?php endif; ?>

  <div class="grid">

    <!-- ── KOLÒNN GÒCH: Foto & Info ─────────────────────────────────────── -->
    <div>
      <div class="card">
        <div class="avatar-wrap">

          <!-- Foto profil -->
          <div class="avatar-ring">
            <?php if ($avatarUrl): ?>
            <img src="<?= esc($avatarUrl) ?>" alt="Avatar" class="avatar-img" id="current-avatar"
                 onerror="this.style.display='none';document.getElementById('av-fallback').style.display='flex'">
            <div class="avatar-fallback" id="av-fallback" style="display:none"><?= esc($initials) ?></div>
            <?php else: ?>
            <div class="avatar-fallback" id="av-fallback"><?= esc($initials) ?></div>
            <?php endif; ?>
          </div>

          <div class="avatar-name"><?= esc($fullName ?: 'Administrateur') ?></div>
          <div class="avatar-email"><?= esc($profileData['email'] ?? '') ?></div>

          <!-- Upload foto -->
          <form id="photo-form" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload_photo">
            <input type="file" name="photo" id="photo-input" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewPhoto(this)">
            <label for="photo-input" class="avatar-edit-label">📸 Chanje foto profil</label>
          </form>

          <?php if ($avatarUrl): ?>
          <form method="POST" style="width:100%">
            <input type="hidden" name="action" value="remove_photo">
            <button type="submit" class="btn-remove" onclick="return confirm('Retire foto profil?')">🗑️ Retire foto</button>
          </form>
          <?php endif; ?>

          <div class="avatar-hint">JPEG, PNG, WEBP — max 3MB<br>Foto kare rekòmande (400×400 piks)</div>
        </div>
      </div>

      <!-- Info koneksyon -->
      <div class="card" style="margin-top:20px">
        <div class="card-title">📋 Enfòmasyon Kont</div>
        <div class="info-row">
          <span>Wòl</span>
          <span><?= $isSuperAdmin ? '👑 Super Admin' : '🛡️ Sous Admin' ?></span>
        </div>
        <div class="info-row">
          <span>Kont kreye</span>
          <span><?= date('d M Y', strtotime($profileData['created_at'] ?? 'now')) ?></span>
        </div>
        <?php if (!$isSuperAdmin && !empty($profileData['last_login'])): ?>
        <div class="info-row">
          <span>Dènyè koneksyon</span>
          <span><?= date('d M Y H:i', strtotime($profileData['last_login'])) ?></span>
        </div>
        <?php endif; ?>
        <?php if (!$isSuperAdmin && !empty($profileData['permissions'])): ?>
        <div class="info-row" style="flex-direction:column;align-items:flex-start;gap:8px">
          <span>Pèmisyon</span>
          <div style="display:flex;flex-wrap:wrap;gap:5px;margin-top:4px">
            <?php
            $perms = json_decode($profileData['permissions'], true) ?? [];
            if (empty($perms)) { echo '<span style="font-size:11px;color:var(--tx3)">Okenn pèmisyon espesyal</span>'; }
            else foreach($perms as $p): ?>
            <span style="background:rgba(67,97,238,.15);border:1px solid rgba(67,97,238,.25);color:#4cc9f0;padding:3px 10px;border-radius:99px;font-size:10.5px;font-weight:800"><?= esc($p) ?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($isSuperAdmin): ?>
      <!-- Logo site -->
      <?php
        // Detekte logo aktyèl la
        $logoExts = ['png','jpg','jpeg','webp','svg','gif'];
        $currentLogo = '';
        foreach ($logoExts as $ext) {
            $p = __DIR__ . '/../../../images/hs_logo.' . $ext;
            if (file_exists($p)) { $currentLogo = SITE_URL . '/images/hs_logo.' . $ext . '?v=' . filemtime($p); break; }
        }
      ?>
      <div class="card" style="margin-top:20px">
        <div class="card-title">🖼️ Logo Sit Wèb</div>

        <!-- Preview logo aktyèl -->
        <div style="background:var(--s2);border:1px solid var(--b1);border-radius:10px;padding:16px;text-align:center;margin-bottom:16px">
          <?php if ($currentLogo): ?>
          <img src="<?= esc($currentLogo) ?>" alt="Logo aktyèl" id="logo-preview-img"
               style="max-height:60px;max-width:100%;object-fit:contain;margin:0 auto"
               onerror="this.style.display='none';document.getElementById('logo-no-img').style.display='block'">
          <div id="logo-no-img" style="display:none;color:var(--tx3);font-size:12px">Imaj pa chaje</div>
          <?php else: ?>
          <div id="logo-no-img" style="color:var(--tx3);font-size:12px;padding:8px 0">Pa gen logo imaj — tèks ap afiche</div>
          <?php endif; ?>
          <div style="font-size:10px;color:var(--tx3);margin-top:8px">Logo aktyèl</div>
        </div>

        <!-- Upload nouvo logo -->
        <form id="logo-form" method="POST" enctype="multipart/form-data">
          <input type="hidden" name="action" value="upload_logo">
          <input type="file" name="logo" id="logo-input" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml"
                 style="display:none" onchange="previewLogo(this)">
          <label for="logo-input" class="avatar-edit-label" style="background:rgba(201,168,76,.15);color:#c9a84c;border:1px solid rgba(201,168,76,.3);margin-bottom:8px">
            📁 Chwazi nouvo logo
          </label>
          <div id="logo-preview-wrap" style="display:none;margin:10px 0;text-align:center">
            <img id="logo-new-preview" src="" style="max-height:60px;max-width:100%;object-fit:contain;border-radius:8px;border:1px solid var(--b2)">
            <div style="font-size:10px;color:var(--tx3);margin-top:6px">Aperçu nouvo logo</div>
          </div>
          <button type="submit" id="logo-submit-btn" style="display:none" class="avatar-edit-label">
            ✅ Konfime chanjman
          </button>
        </form>

        <?php if ($currentLogo): ?>
        <form method="POST" style="margin-top:4px">
          <input type="hidden" name="action" value="remove_logo">
          <button type="submit" class="btn-remove" onclick="return confirm('Retire logo a? Tèks ap pran plas li.')">
            🗑️ Retire logo
          </button>
        </form>
        <?php endif; ?>

        <div class="avatar-hint" style="margin-top:10px">PNG, WEBP, SVG rekòmande — max 2MB<br>Dimansyon ideal: 200×60 piks (rektangilè)</div>
      </div>
      <?php endif; ?>

    </div>

    <!-- ── KOLÒNN DWAT: Fòm ────────────────────────────────────────────── -->
    <div class="card">

      <!-- Tabs -->
      <div class="tabs">
        <button class="tab active" onclick="showTab('info',this)">👤 Enfòmasyon</button>
        <button class="tab" onclick="showTab('password',this)">🔐 Modpas</button>
      </div>

      <!-- Tab: Enfòmasyon jeneral -->
      <div class="tab-content active" id="tab-info">
        <div class="card-title" style="margin-top:0">✏️ Modifye Enfòmasyon Ou</div>
        <form method="POST">
          <input type="hidden" name="action" value="update_info">
          <div class="row2">
            <div class="fg">
              <label class="fl">Prenom</label>
              <input class="fi" type="text" name="prenom" value="<?= esc($profileData['prenom'] ?? '') ?>" placeholder="Prenom ou" required>
            </div>
            <div class="fg">
              <label class="fl">Non (Siyati)</label>
              <input class="fi" type="text" name="name" value="<?= esc($profileData['name'] ?? '') ?>" placeholder="Non fanmi ou" required>
            </div>
          </div>
          <div class="fg">
            <label class="fl">Adrès Imel</label>
            <input class="fi" type="email" name="email" value="<?= esc($profileData['email'] ?? '') ?>" placeholder="imel@example.com" required>
          </div>
          <?php if ($isSuperAdmin): ?>
          <div class="row2">
            <div class="fg">
              <label class="fl">Wòl</label>
              <input class="fi" readonly value="Super Administrateur">
            </div>
            <div class="fg">
              <label class="fl">Estati</label>
              <input class="fi" readonly value="✅ Aktif">
            </div>
          </div>
          <?php endif; ?>
          <button type="submit" class="btn-save">💾 Sove Chanjman</button>
        </form>
      </div>

      <!-- Tab: Chanje modpas -->
      <div class="tab-content" id="tab-password">
        <div class="card-title" style="margin-top:0">🔐 Chanje Modpas</div>
        <form method="POST">
          <input type="hidden" name="action" value="change_password">
          <div class="fg">
            <label class="fl">Modpas Aktyèl</label>
            <input class="fi" type="password" name="current_password" placeholder="Antre modpas aktyèl ou" required>
          </div>
          <div class="fg">
            <label class="fl">Modpas Nouvo</label>
            <input class="fi" type="password" name="new_password" id="new_pw" placeholder="Min. 8 karaktè" required oninput="checkStrength(this.value)">
            <div class="pw-strength" id="pw-bar"></div>
            <div class="pw-label" id="pw-label"></div>
          </div>
          <div class="fg">
            <label class="fl">Konfime Modpas Nouvo</label>
            <input class="fi" type="password" name="confirm_password" id="confirm_pw" placeholder="Repete modpas nouvo a" required oninput="checkMatch()">
            <div class="pw-label" id="match-label"></div>
          </div>
          <div style="background:var(--s2);border:1px solid var(--b1);border-radius:10px;padding:14px;margin-bottom:18px">
            <div style="font-size:11px;font-weight:800;color:var(--tx2);margin-bottom:8px">KONSÈY POU MODPAS FÒ:</div>
            <div style="font-size:11px;color:var(--tx3);line-height:1.8">
              ✔ Omwen 8 karaktè<br>
              ✔ Lèt majiskil ak miniskil (A-Z, a-z)<br>
              ✔ Chif (0-9)<br>
              ✔ Karaktè espesyal (!@#$%...)
            </div>
          </div>
          <button type="submit" class="btn-save">🔐 Chanje Modpas</button>
        </form>
      </div>

    </div><!-- .card -->
  </div><!-- .grid -->
</div><!-- .wrap -->

<script>
// ── Tabs ─────────────────────────────────────────────────────────────────────
function showTab(id, btn) {
  document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  document.getElementById('tab-' + id).classList.add('active');
  btn.classList.add('active');
}

// ── Preview foto anvan upload ─────────────────────────────────────────────────
let pendingFile = null;
function previewPhoto(input) {
  if (!input.files || !input.files[0]) return;
  pendingFile = input.files[0];
  const reader = new FileReader();
  reader.onload = e => {
    document.getElementById('preview-img').src = e.target.result;
    document.getElementById('preview-overlay').classList.add('show');
  };
  reader.readAsDataURL(pendingFile);
}

// ── Preview logo anvan upload ─────────────────────────────────────────────────
function previewLogo(input) {
  if (!input.files || !input.files[0]) return;
  const reader = new FileReader();
  reader.onload = e => {
    document.getElementById('logo-new-preview').src = e.target.result;
    document.getElementById('logo-preview-wrap').style.display = 'block';
    document.getElementById('logo-submit-btn').style.display = 'flex';
  };
  reader.readAsDataURL(input.files[0]);
}

function confirmUpload() {
  document.getElementById('preview-overlay').classList.remove('show');
  document.getElementById('photo-form').submit();
}

function cancelPreview() {
  document.getElementById('preview-overlay').classList.remove('show');
  document.getElementById('photo-input').value = '';
  pendingFile = null;
}

// ── Fòs modpas ───────────────────────────────────────────────────────────────
function checkStrength(val) {
  let score = 0;
  if (val.length >= 8)  score++;
  if (/[A-Z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;

  const bar   = document.getElementById('pw-bar');
  const label = document.getElementById('pw-label');
  const colors = ['#ef476f','#ef476f','#ffd166','#06d6a0','#06d6a0'];
  const labels = ['','Fèb 😬','Mwayèn ⚠️','Bon 👍','Fò 🔒'];
  const widths = ['0%','25%','50%','75%','100%'];

  bar.style.background   = colors[score];
  bar.style.width        = widths[score];
  bar.style.height       = '4px';
  bar.style.borderRadius = '99px';
  label.textContent      = labels[score];
  label.style.color      = colors[score];
}

function checkMatch() {
  const pw  = document.getElementById('new_pw').value;
  const cfm = document.getElementById('confirm_pw').value;
  const lbl = document.getElementById('match-label');
  if (!cfm) { lbl.textContent = ''; return; }
  if (pw === cfm) { lbl.textContent = '✅ Modpas yo matche'; lbl.style.color = '#06d6a0'; }
  else            { lbl.textContent = '❌ Pa menm'; lbl.style.color = '#ef476f'; }
}

// ── Si gen erè modpas, ouvri tab modpas ──────────────────────────────────────
<?php if (!empty($errors) && ($_POST['action'] ?? '') === 'change_password'): ?>
document.addEventListener('DOMContentLoaded', () => {
  showTab('password', document.querySelectorAll('.tab')[1]);
});
<?php endif; ?>
</script>
</body>
</html>