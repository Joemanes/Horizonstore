<?php
// ============================================================
// HorizonStore — Enskripsyon Vandè (PUBLIC — pa bezwen admin)
// ============================================================
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';

$db     = getDB();
$lang   = $_SESSION['lang'] ?? 'ht';
$isLogged = isLoggedIn();
$user     = $isLogged ? currentUser() : null;

// Si deja vandè apwouve → redirect dashboard
if ($isLogged && ($user['role'] ?? '') === 'SELLER') {
    header('Location: ' . SITE_URL . '/seller/frontend/pages/dashboard.php'); exit;
}

// NOTE: SELLER_REGISTRATION_FEE defini nan config/database.php (250 HTG) — sèl sous verite a.
// (Ansyen 'define' 500 la te retire — li te initil, PHP pa janm kite l redefini konstant lan.)

$error   = '';
$success = '';
$step    = $_SESSION['seller_reg_step'] ?? 1;

// Metòd peman aktif ki mande prèv (screenshot) — sa yo ase pou peye frè enskripsyon an
$feeMethods = $db->query("SELECT id, label, icon, phone, description FROM payment_settings WHERE is_active=1 AND type='manual' AND requires_screenshot=1 ORDER BY sort_order")->fetchAll();

// ── POST: Etap 1 — Enfòmasyon Boutik ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'step1') {
        $storeName  = trim($_POST['store_name']  ?? '');
        $storeDesc  = trim($_POST['store_desc']  ?? '');
        $storeType  = trim($_POST['store_type']  ?? '');
        $storePhone = trim($_POST['store_phone'] ?? '');
        $storeCity  = trim($_POST['store_city']  ?? '');
        $storeDept  = trim($_POST['store_dept']  ?? '');
        $regReason  = trim($_POST['reg_reason']  ?? '');

        if (!$storeName || !$storeType || !$storePhone || !$storeCity || !$storeDept) {
            $error = t('app_err_required_fields');
        } elseif (strlen($storeName) < 3) {
            $error = t('app_err_name_min');
        } else {
            // Verifye non boutik pa deja pran
            $chk = $db->prepare("SELECT id FROM sellers WHERE store_name=? AND status != 'REJECTED'");
            $chk->execute([$storeName]);
            if ($chk->fetch()) {
                $error = t('app_err_name_taken');
            } else {
                $_SESSION['seller_reg'] = compact('storeName','storeDesc','storeType','storePhone','storeCity','storeDept','regReason');
                $_SESSION['seller_reg_step'] = 2;
                header('Location: ?step=2'); exit;
            }
        }
    }

    if ($action === 'step2') {
        $nom    = trim($_POST['nom']    ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $email  = trim($_POST['email']  ?? '');
        $phone  = trim($_POST['phone']  ?? '');
        $nif    = trim($_POST['nif']    ?? '');

        if (!$nom || !$email) {
            $error = t('app_err_name_email_required');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('app_err_email_invalid');
        } else {
            $_SESSION['seller_reg']['nom']    = $nom;
            $_SESSION['seller_reg']['prenom'] = $prenom;
            $_SESSION['seller_reg']['email']  = $email;
            $_SESSION['seller_reg']['phone']  = $phone;
            $_SESSION['seller_reg']['nif']    = $nif;
            $_SESSION['seller_reg_step'] = 3;
            header('Location: ?step=3'); exit;
        }
    }

    // ── POST: Etap 3 — Kontinye apre peman otomatik deja konfime ──
    if ($action === 'step3_continue') {
        if (empty($_SESSION['seller_reg']['feePaidAuto'])) {
            header('Location: ?step=3'); exit;
        }
        $_SESSION['seller_reg_step'] = 4;
        header('Location: ?step=4'); exit;
    }

    // ── POST: Etap 3 — Frè Enskripsyon (manyèl) ─────────────────
    if ($action === 'step3_fee') {
        $feeMethod = trim($_POST['fee_method'] ?? '');
        $feeRef    = trim($_POST['fee_reference'] ?? '');

        $validMethodIds = array_column($feeMethods, 'id');
        if (!$feeMethod || !in_array($feeMethod, $validMethodIds, true)) {
            $error = t('app_err_pay_method');
            $step  = 3;
            goto RENDER;
        }
        if (strlen($feeRef) < 3) {
            $error = t('app_err_txn_ref');
            $step  = 3;
            goto RENDER;
        }
        if (empty($_FILES['fee_screenshot']['tmp_name']) || $_FILES['fee_screenshot']['error'] !== UPLOAD_ERR_OK) {
            $error = t('app_err_screenshot');
            $step  = 3;
            goto RENDER;
        }

        $ext  = strtolower(pathinfo($_FILES['fee_screenshot']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','pdf','webp']) || $_FILES['fee_screenshot']['size'] > 5*1024*1024) {
            $error = t('app_err_file_invalid');
            $step  = 3;
            goto RENDER;
        }

        $feeDir = __DIR__ . '/../../../uploads/payments/receipts/';
        if (!is_dir($feeDir)) mkdir($feeDir, 0755, true);
        $feeFname = uuid() . '.' . $ext;
        move_uploaded_file($_FILES['fee_screenshot']['tmp_name'], $feeDir . $feeFname);

        $_SESSION['seller_reg']['feeMethod']     = $feeMethod;
        $_SESSION['seller_reg']['feeReference']  = $feeRef;
        $_SESSION['seller_reg']['feeScreenshot'] = $feeFname;
        $_SESSION['seller_reg_step'] = 4;
        header('Location: ?step=4'); exit;
    }

    if ($action === 'step4_submit') {
        $reg = $_SESSION['seller_reg'] ?? [];
        if (empty($reg['storeName'])) {
            header('Location: ?step=1'); exit;
        }

        // Upload dokiman (opsyonèl)
        $uploadedDocs = [];
        $uploadDir = __DIR__ . '/../../../uploads/seller_docs/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        foreach (['id_card','business_license','profile_photo'] as $field) {
            if (!empty($_FILES[$field]['tmp_name']) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
                $ext  = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $ok   = in_array($ext, ['jpg','jpeg','png','pdf','webp']);
                $size = $_FILES[$field]['size'] <= 5*1024*1024;
                if ($ok && $size) {
                    $fname = uuid() . '.' . $ext;
                    move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDir . $fname);
                    $uploadedDocs[$field] = $fname;
                }
            }
        }

        // Kreye kont itilizatè si pa konekte
        $userId = $user['id'] ?? null;
        if (!$userId) {
            $pwd  = $_POST['password'] ?? '';
            $pwdC = $_POST['password_confirm'] ?? '';
            if (strlen($pwd) < 8 || $pwd !== $pwdC) {
                $error = t('app_err_password');
                $step  = 4;
                goto RENDER;
            }
            // Verifye si imel la deja pran
            $chk = $db->prepare("SELECT id FROM users WHERE email=?");
            $chk->execute([$reg['email']]);
            if ($existing = $chk->fetch()) {
                $userId = $existing['id'];
            } else {
                $userId = uuid();
                $db->prepare("INSERT INTO users (id,name,prenom,email,password,telephone,role,email_verified) VALUES (?,?,?,?,?,?,'USER',1)")
                   ->execute([$userId, $reg['nom'], $reg['prenom'], $reg['email'], password_hash($pwd, PASSWORD_DEFAULT), $reg['phone']]);
            }
        }

        // Kreye demann vandè (PENDING)
        $sellerId = uuid();
        $feePaidAuto = !empty($reg['feePaidAuto']);

        if ($feePaidAuto) {
            // Peman otomatik MonCash — deja verifye ak API a nan moncash_return.php
            $feeTxnRef       = 'MonCash: ' . ($reg['feeReference'] ?? '');
            $regFeePaidFlag  = 1;
            $regFeeScreenshot = null;
        } else {
            $feeMethodLabel = '';
            foreach ($feeMethods as $fm) { if ($fm['id'] === ($reg['feeMethod'] ?? '')) { $feeMethodLabel = $fm['label']; break; } }
            $feeTxnRef        = trim($feeMethodLabel . ' - ' . ($reg['feeReference'] ?? ''), ' -');
            $regFeePaidFlag   = 0; // Konfime pa admin apre l verifye kapti a
            $regFeeScreenshot = $reg['feeScreenshot'] ?? null;
        }

        $db->prepare("INSERT INTO sellers (id,user_id,store_name,description,product_category,phone,city,store_department,registration_reason,nif_number,status,registration_fee_amount,registration_fee_paid,registration_fee_screenshot,transaction_id)
                      VALUES (?,?,?,?,?,?,?,?,?,?,'PENDING',?,?,?,?)")
           ->execute([
               $sellerId, $userId,
               $reg['storeName'], $reg['storeDesc'], $reg['storeType'],
               $reg['storePhone'], $reg['storeCity'], $reg['storeDept'],
               $reg['regReason'], $reg['nif'],
               SELLER_REGISTRATION_FEE,
               $regFeePaidFlag,
               $regFeeScreenshot,
               $feeTxnRef ?: null
           ]);

        // Peman otomatik → krede kont HS Admin la TOUSUIT, 100%, san komisyon ni taks
        if ($feePaidAuto) {
            creditHSRegistrationFee($db, $sellerId, (float) SELLER_REGISTRATION_FEE, $reg['storeName']);
        }

        // Sove dokiman
        foreach ($uploadedDocs as $type => $fname) {
            $docType = match($type){
                'id_card' => 'CARTE_IDENTITE',
                'business_license' => 'LICENCE',
                'profile_photo' => 'PHOTO',
                default => 'OTHER'
            };
            $db->prepare("INSERT INTO seller_documents (id,seller_id,doc_type,doc_front) VALUES (?,?,?,?)")
               ->execute([uuid(), $sellerId, $docType, $fname]);
        }

        // Notifikasyon admin
        try {
            $adminIds = $db->query("SELECT id FROM users WHERE role='ADMIN'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($adminIds as $adminId) {
                $db->prepare("INSERT INTO notifications (id,user_id,title,message,type,action_url) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), $adminId, '🆕 Nouvo Demann Vandè', "Boutik «{$reg['storeName']}» ap tann verifikasyon.", 'info', SITE_URL.'/admin/frontend/pages/dashboard.php?tab=sellers&subtab=pending']);
            }
        } catch(Exception $e){}

        // Si pa te konekte, konekte kounye a
        if (!$isLogged) {
            $_SESSION['user_id'] = $userId;
        }

        // Netwaye session
        unset($_SESSION['seller_reg'], $_SESSION['seller_reg_step']);

        $success = 'submitted';
        goto RENDER;
    }

    if ($action === 'back') {
        $newStep = max(1, (int)($_SESSION['seller_reg_step'] ?? 2) - 1);
        $_SESSION['seller_reg_step'] = $newStep;
        header("Location: ?step=$newStep"); exit;
    }
}

// Sync URL step with session
if (isset($_GET['step'])) {
    $urlStep = (int)$_GET['step'];
    if ($urlStep >= 1 && $urlStep <= 4) {
        $_SESSION['seller_reg_step'] = $urlStep;
        $step = $urlStep;
    }
}

RENDER:
$reg = $_SESSION['seller_reg'] ?? [];
$pageTitle = t('app_page_title');
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
:root{--gold:#c9a84c;--dark-1:#0d1520;--dark-2:#131d2e;--dark-3:#1a2433;--border:rgba(255,255,255,.1)}
.reg-hero{background:linear-gradient(135deg,#0b1523 0%,#1a2433 100%);padding:48px 20px 32px;text-align:center;position:relative;overflow:hidden}
.reg-hero::before{content:'';position:absolute;top:-100px;right:-100px;width:350px;height:350px;background:radial-gradient(circle,rgba(201,168,76,.12),transparent 70%);pointer-events:none}
.reg-hero h1{font-size:clamp(1.6rem,4vw,2.4rem);font-weight:900;background:linear-gradient(135deg,#c9a84c,#f0d080);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;margin-bottom:10px}
.reg-hero p{color:#8a9ab0;max-width:500px;margin:0 auto;font-size:.95rem}
.reg-wrap{max-width:660px;margin:0 auto;padding:32px 16px 48px}

/* Stepper */
.stepper{display:flex;align-items:center;justify-content:center;margin-bottom:32px;gap:0}
.step-item{display:flex;flex-direction:column;align-items:center;position:relative;flex:1;max-width:140px}
.step-circle{width:44px;height:44px;border-radius:50%;border:2px solid var(--border);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.88rem;background:var(--dark-2);transition:all .3s;position:relative;z-index:2}
.step-circle.done{background:var(--gold);border-color:var(--gold);color:#1a1a1a}
.step-circle.active{border-color:var(--gold);color:var(--gold);box-shadow:0 0 0 4px rgba(201,168,76,.2)}
.step-circle.inactive{color:var(--border)}
.step-label{font-size:.7rem;font-weight:600;margin-top:6px;color:var(--border);text-align:center;line-height:1.3}
.step-label.done,.step-label.active{color:#c9a84c}
.step-line{flex:1;height:2px;background:var(--border);margin:0 -2px;position:relative;top:-14px}
.step-line.done{background:var(--gold)}

/* Form card */
.form-card{background:var(--dark-2);border:1px solid var(--border);border-radius:18px;padding:28px 24px;margin-bottom:20px}
.form-card h2{font-size:1.1rem;font-weight:800;margin-bottom:20px;display:flex;align-items:center;gap:10px}
.fg{margin-bottom:16px}
.fg label{display:block;font-size:.78rem;font-weight:700;color:#8a9ab0;text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px}
.fg label .req{color:var(--gold)}
.fg input,.fg select,.fg textarea{width:100%;background:#0d1520;border:1.5px solid var(--border);border-radius:10px;padding:11px 14px;color:#f0f0f0;font-size:.9rem;outline:none;transition:border-color .2s;box-sizing:border-box}
.fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--gold);background:#111b2a}
.fg select option{background:#131d2e}
.fg textarea{resize:vertical;min-height:80px}
.fg-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:520px){.fg-grid{grid-template-columns:1fr}}
.hint{font-size:.75rem;color:#5a6a80;margin-top:4px}

/* Upload zone */
.upload-zone{border:2px dashed rgba(201,168,76,.3);border-radius:12px;padding:20px;text-align:center;cursor:pointer;transition:all .2s;position:relative;overflow:hidden}
.upload-zone:hover,.upload-zone.has-file{border-color:var(--gold);background:rgba(201,168,76,.05)}
.upload-zone input{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.upload-zone .uz-icon{font-size:2rem;margin-bottom:8px;display:block}
.upload-zone .uz-name{font-size:.8rem;color:var(--gold);font-weight:700;display:none}

/* Avantaj cards */
.bene-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:28px}
.bene-card{background:rgba(201,168,76,.07);border:1px solid rgba(201,168,76,.2);border-radius:12px;padding:16px;text-align:center}
.bene-card .icon{font-size:1.6rem;margin-bottom:6px}
.bene-card h4{font-size:.8rem;font-weight:700;margin-bottom:4px}
.bene-card p{font-size:.72rem;color:#8a9ab0}

/* Bouton */
.btn-next{background:linear-gradient(135deg,#c9a84c,#a07830);color:#1a1a1a;border:none;border-radius:10px;padding:13px 28px;font-weight:800;font-size:.95rem;cursor:pointer;width:100%;transition:opacity .2s;margin-top:8px}
.btn-next:hover{opacity:.88}
.btn-back{background:rgba(255,255,255,.06);border:1.5px solid var(--border);color:#8a9ab0;border-radius:10px;padding:12px 24px;font-weight:700;font-size:.9rem;cursor:pointer;transition:all .2s;margin-top:8px}
.btn-back:hover{border-color:var(--gold);color:var(--gold)}

/* Success */
.success-card{background:var(--dark-2);border:1px solid rgba(76,175,77,.3);border-radius:18px;padding:40px 28px;text-align:center}
.success-icon{width:80px;height:80px;border-radius:50%;background:rgba(76,175,77,.15);display:flex;align-items:center;justify-content:center;font-size:2.5rem;margin:0 auto 20px}
.status-track{display:flex;flex-direction:column;gap:12px;margin:24px 0;text-align:left}
.st-item{display:flex;align-items:center;gap:12px;padding:12px;background:rgba(255,255,255,.03);border-radius:10px;border:1px solid rgba(255,255,255,.06)}
.st-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
.st-dot.done{background:#4caf7d}
.st-dot.pending{background:#c9a84c}
.st-dot.wait{background:var(--border)}
</style>

<!-- HERO -->
<div class="reg-hero">
  <?php if ($success !== 'submitted'): ?>
  <h1>🏪 <?= t('app_hero_title') ?></h1>
  <p><?= t('app_hero_desc') ?></p>
  <?php endif; ?>
</div>

<div class="reg-wrap">

<?php if ($success === 'submitted'): ?>
<!-- ════ KONFIRMASYON SOUMISYON ════ -->
<div class="success-card">
  <div class="success-icon">🎉</div>
  <h2 style="font-size:1.4rem;font-weight:900;margin-bottom:8px"><?= t('app_success_title') ?></h2>
  <p style="color:#8a9ab0;margin-bottom:20px"><?= t('app_success_desc') ?></p>

  <div class="status-track">
    <div class="st-item">
      <span class="st-dot done"></span>
      <div><div style="font-weight:700;font-size:.88rem">✅ <?= t('app_status_submitted_title') ?></div><div style="font-size:.75rem;color:#8a9ab0"><?= t('app_status_submitted_desc') ?></div></div>
    </div>
    <div class="st-item">
      <span class="st-dot pending"></span>
      <div><div style="font-weight:700;font-size:.88rem">🔍 <?= t('app_status_review_title') ?></div><div style="font-size:.75rem;color:#8a9ab0"><?= t('app_status_review_desc') ?></div></div>
    </div>
    <div class="st-item">
      <span class="st-dot wait"></span>
      <div><div style="font-weight:700;font-size:.88rem;color:var(--border)">🚀 <?= t('app_status_active_title') ?></div><div style="font-size:.75rem;color:#8a9ab0"><?= t('app_status_active_desc') ?></div></div>
    </div>
  </div>

  <a href="<?= SITE_URL ?>" class="btn-next" style="display:inline-block;text-decoration:none;max-width:260px"><?= t('app_success_btn_home') ?></a>
</div>

<?php else: ?>

<!-- ════ STEPPER ════ -->
<?php
$steps = [t('app_step_store'), t('app_step_profile'), t('app_step_fee'), t('app_step_confirm')];
?>
<div class="stepper">
  <?php foreach($steps as $i=>$lbl):
    $num = $i+1;
    $cls = $step > $num ? 'done' : ($step == $num ? 'active' : 'inactive');
  ?>
  <?php if($i>0): ?>
  <div class="step-line <?= $step > $num ? 'done' : '' ?>"></div>
  <?php endif; ?>
  <div class="step-item">
    <div class="step-circle <?= $cls ?>">
      <?= $step > $num ? '✓' : $num ?>
    </div>
    <div class="step-label <?= $cls ?>"><?= $lbl ?></div>
  </div>
  <?php endforeach; ?>
</div>

<?php if($error): ?>
<div style="background:rgba(224,82,82,.1);border:1px solid rgba(224,82,82,.3);border-radius:10px;padding:12px 16px;margin-bottom:20px;color:#ff8080;font-size:.88rem">
  <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<!-- ════ ETAP 1: ENFÒMASYON BOUTIK ════ -->
<?php if($step == 1): ?>
<div class="bene-grid">
  <?php foreach([['🌍',t('app_bene1_title'),t('app_bene1_desc')],['💳',t('app_bene2_title'),t('app_bene2_desc')],['📊',t('app_bene3_title'),t('app_bene3_desc')],['🚚',t('app_bene4_title'),t('app_bene4_desc')]] as $b): ?>
  <div class="bene-card"><div class="icon"><?= $b[0] ?></div><h4><?= $b[1] ?></h4><p><?= $b[2] ?></p></div>
  <?php endforeach; ?>
</div>

<div class="form-card">
  <h2><span style="background:var(--gold);color:#1a1a1a;border-radius:50%;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0">1</span> <?= t('app_s1_title') ?></h2>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="step1">
    <div class="fg">
      <label><?= t('app_s1_store_name_lbl') ?> <span class="req">*</span></label>
      <input type="text" name="store_name" value="<?= htmlspecialchars($reg['storeName'] ?? '') ?>" placeholder="<?= t('app_s1_store_name_placeholder') ?>" required maxlength="80">
      <div class="hint"><?= t('app_s1_store_name_hint') ?></div>
    </div>
    <div class="fg">
      <label><?= t('app_s1_store_type_lbl') ?> <span class="req">*</span></label>
      <select name="store_type" required>
        <option value="">— <?= t('app_s1_store_type_placeholder') ?> —</option>
        <?php foreach([
          'Elektwonik & Teknoloji'=>t('app_type_electronics'),
          'Rad & Mode'=>t('app_type_clothing'),
          'Manje & Bwason'=>t('app_type_food'),
          'Kay & Dekorasyon'=>t('app_type_home'),
          'Sante & Bote'=>t('app_type_health'),
          'Agrikilti & Alimantasyon'=>t('app_type_agri'),
          'Jwèt & Enfans'=>t('app_type_toys'),
          'Spò & Fòs'=>t('app_type_sports'),
          'Liv & Ediakasyon'=>t('app_type_books'),
          'Machin & Motosiklet'=>t('app_type_vehicles'),
          'Lòt'=>t('app_type_other'),
        ] as $tVal=>$tLbl): ?>
        <option value="<?= $tVal ?>" <?= ($reg['storeType']??'')===$tVal?'selected':'' ?>><?= $tLbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="fg">
      <label><?= t('app_s1_desc_lbl') ?></label>
      <textarea name="store_desc" placeholder="<?= t('app_s1_desc_placeholder') ?>"><?= htmlspecialchars($reg['storeDesc'] ?? '') ?></textarea>
    </div>
    <div class="fg-grid">
      <div class="fg">
        <label><?= t('app_s1_phone_lbl') ?> <span class="req">*</span></label>
        <input type="tel" name="store_phone" value="<?= htmlspecialchars($reg['storePhone'] ?? '') ?>" placeholder="509-XXXX-XXXX" required>
      </div>
      <div class="fg">
        <label><?= t('app_s1_city_lbl') ?> <span class="req">*</span></label>
        <input type="text" name="store_city" value="<?= htmlspecialchars($reg['storeCity'] ?? '') ?>" placeholder="<?= t('app_s1_city_placeholder') ?>" required>
      </div>
    </div>
    <div class="fg">
      <label><?= t('app_s1_dept_lbl') ?> <span class="req">*</span></label>
      <select name="store_dept" required>
        <option value="">— <?= t('app_s1_dept_placeholder') ?> —</option>
        <?php foreach([
          'Lwès'=>t('app_dept_ouest'),
          'Nò'=>t('app_dept_nord'),
          'Nòdès'=>t('app_dept_nordest'),
          'Nò-Lwès'=>t('app_dept_nordouest'),
          'Atibonit'=>t('app_dept_artibonite'),
          'Sant'=>t('app_dept_centre'),
          'Sid'=>t('app_dept_sud'),
          'Sidès'=>t('app_dept_sudest'),
          'Grand-Ans'=>t('app_dept_grandanse'),
          'Nipès'=>t('app_dept_nippes'),
        ] as $dVal=>$dLbl): ?>
        <option value="<?= $dVal ?>" <?= ($reg['storeDept']??'')===$dVal?'selected':'' ?>><?= $dLbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="fg">
      <label><?= t('app_s1_reason_lbl') ?></label>
      <textarea name="reg_reason" placeholder="<?= t('app_s1_reason_placeholder') ?>"><?= htmlspecialchars($reg['regReason'] ?? '') ?></textarea>
    </div>
    <button type="submit" class="btn-next"><?= t('app_s1_btn_next') ?></button>
  </form>
</div>

<!-- ETAP 2: PROFIL PÈSONÈL -->
<?php elseif($step == 2): ?>
<div class="form-card">
  <h2><span style="background:var(--gold);color:#1a1a1a;border-radius:50%;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0">2</span> <?= t('app_s2_title') ?></h2>
  <form method="POST" id="step2Form">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="step2">
    <div class="fg-grid">
      <div class="fg">
        <label><?= t('app_s2_firstname_lbl') ?> <span class="req">*</span></label>
        <input type="text" name="prenom" value="<?= htmlspecialchars($reg['prenom'] ?? $user['prenom'] ?? '') ?>" placeholder="Jean" required>
      </div>
      <div class="fg">
        <label><?= t('app_s2_lastname_lbl') ?> <span class="req">*</span></label>
        <input type="text" name="nom" value="<?= htmlspecialchars($reg['nom'] ?? $user['name'] ?? '') ?>" placeholder="Dupont" required>
      </div>
    </div>
    <div class="fg">
      <label><?= t('app_s2_email_lbl') ?> <span class="req">*</span></label>
      <input type="email" name="email" value="<?= htmlspecialchars($reg['email'] ?? $user['email'] ?? '') ?>" placeholder="ou@email.com" required <?= $isLogged?'readonly':'' ?>>
      <?php if($isLogged): ?><div class="hint">📧 <?= t('app_s2_email_hint') ?></div><?php endif; ?>
    </div>
    <div class="fg">
      <label><?= t('app_s2_phone_lbl') ?></label>
      <input type="tel" name="phone" value="<?= htmlspecialchars($reg['phone'] ?? $user['telephone'] ?? '') ?>" placeholder="509-XXXX-XXXX">
    </div>
    <div class="fg">
      <label><?= t('app_s2_nif_lbl') ?></label>
      <input type="text" name="nif" value="<?= htmlspecialchars($reg['nif'] ?? '') ?>" placeholder="<?= t('app_s2_nif_placeholder') ?>">
      <div class="hint"><?= t('app_s2_nif_hint') ?></div>
    </div>
  </form>
  <div style="display:flex;gap:10px">
    <form method="POST" style="flex:1"><input type="hidden" name="_csrf" value="<?= csrfToken() ?>"><input type="hidden" name="action" value="back"><button type="submit" class="btn-back" style="width:100%">← <?= t('app_btn_back') ?></button></form>
    <button type="submit" form="step2Form" class="btn-next" style="flex:2"><?= t('app_s2_btn_next') ?></button>
  </div>
</div>

<!-- ETAP 3: FRÈ ENSKRIPSYON -->
<?php elseif($step == 3): ?>
<div class="form-card">
  <h2><span style="background:var(--gold);color:#1a1a1a;border-radius:50%;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0">3</span> <?= t('app_s3_title') ?></h2>

  <div style="background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.25);border-radius:12px;padding:16px;margin-bottom:20px;text-align:center">
    <div style="font-size:.75rem;color:#8a9ab0;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px"><?= t('app_s3_fee_label') ?></div>
    <div style="font-size:1.8rem;font-weight:900;color:var(--gold)">HTG <?= number_format(SELLER_REGISTRATION_FEE) ?></div>
    <div style="font-size:.78rem;color:#8a9ab0;margin-top:4px"><?= t('app_s3_fee_note') ?></div>
  </div>

  <?php if(!empty($reg['feePaidAuto'])): ?>
  <!-- Peman otomatik deja konfime — pa mande peye ankò -->
  <div style="background:rgba(74,222,128,.1);border:1px solid rgba(74,222,128,.35);border-radius:12px;padding:18px;margin-bottom:18px;text-align:center">
    <div style="font-size:1.6rem;margin-bottom:6px">✅</div>
    <div style="font-weight:800;color:#4ade80;margin-bottom:4px"><?= t('app_pay_auto_confirmed_title') ?></div>
    <div style="font-size:.83rem;color:#8a9ab0"><?= t('app_pay_auto_confirmed_desc') ?></div>
  </div>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="step3_continue">
    <div style="display:flex;gap:10px">
      <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php?step=2" class="btn-back" style="flex:1;text-align:center;text-decoration:none;display:flex;align-items:center;justify-content:center">← <?= t('app_btn_back') ?></a>
      <button type="submit" class="btn-next" style="flex:2"><?= t('app_s3_btn_next') ?></button>
    </div>
  </form>

  <?php else: ?>

  <!-- OPSYON 1: MonCash Otomatik (rekòmande) -->
  <div style="background:linear-gradient(135deg,rgba(201,168,76,.12),rgba(201,168,76,.03));border:1px solid rgba(201,168,76,.35);border-radius:14px;padding:22px;margin-bottom:18px;text-align:center">
    <div style="font-weight:800;color:var(--gold);margin-bottom:6px"><?= t('app_pay_auto_title') ?></div>
    <div style="font-size:.83rem;color:#b0bec5;margin-bottom:16px;line-height:1.5"><?= t('app_pay_auto_desc') ?></div>
    <form method="POST" action="<?= SITE_URL ?>/backend/payments/moncash_seller_fee_pay.php">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <button type="submit" class="btn-next" style="width:100%;display:flex;align-items:center;justify-content:center;gap:8px">
        <i class="fas fa-bolt"></i> <?= t('app_pay_auto_btn') ?> — HTG <?= number_format(SELLER_REGISTRATION_FEE) ?>
      </button>
    </form>
  </div>

  <?php if(!empty($error)): ?>
  <div style="background:rgba(224,82,82,.1);border:1px solid rgba(224,82,82,.3);border-radius:10px;padding:14px;color:#ff8080;font-size:.88rem;margin-bottom:18px">
    <?= htmlspecialchars($error) ?>
  </div>
  <?php endif; ?>

  <!-- OPSYON 2: Peman manyèl (repli) -->
  <div style="text-align:center;margin-bottom:14px">
    <button type="button" onclick="document.getElementById('manualFeeBlock').style.display='block';this.style.display='none'"
      style="background:none;border:none;color:#8a9ab0;font-size:.8rem;text-decoration:underline;cursor:pointer">
      <?= t('app_pay_manual_toggle') ?>
    </button>
  </div>

  <div id="manualFeeBlock" style="display:none">
  <?php if(empty($feeMethods)): ?>
  <div style="background:rgba(224,82,82,.1);border:1px solid rgba(224,82,82,.3);border-radius:10px;padding:14px;color:#ff8080;font-size:.88rem">
    ⚠️ <?= t('app_s3_no_methods') ?>
  </div>
  <?php else: ?>

  <form method="POST" enctype="multipart/form-data" id="step3Form">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="step3_fee">

    <div class="fg">
      <label><?= t('app_s3_choose_method_lbl') ?> <span class="req">*</span></label>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px">
        <?php foreach($feeMethods as $fm): ?>
        <div class="upload-zone pay-method" id="pm_<?= $fm['id'] ?>" onclick="selectFeeMethod('<?= $fm['id'] ?>')" style="padding:14px 10px">
          <input type="radio" name="fee_method" value="<?= $fm['id'] ?>" id="r_<?= $fm['id'] ?>" style="display:none" <?= ($reg['feeMethod']??'')===$fm['id']?'checked':'' ?>>
          <span class="uz-icon" style="font-size:1.5rem"><?= $fm['icon'] ?? '💳' ?></span>
          <div style="font-size:.8rem;font-weight:700;margin-top:4px"><?= htmlspecialchars($fm['label']) ?></div>
          <?php if(!empty($fm['description'])): ?><div style="font-size:.68rem;color:#8a9ab0;margin-top:2px"><?= htmlspecialchars($fm['description']) ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div id="feeMethodDetails" style="display:none;background:#0d1520;border-radius:10px;padding:14px;margin-bottom:16px;border:1px solid rgba(201,168,76,.2)">
      <div style="font-size:.78rem;color:#8a9ab0;margin-bottom:4px"><?= t('app_s3_send_to') ?> <strong style="color:var(--gold)">HTG <?= number_format(SELLER_REGISTRATION_FEE) ?></strong> <?= t('app_s3_send_to_number') ?>:</div>
      <div id="feeMethodPhone" style="font-size:1.1rem;font-weight:800;color:var(--gold);font-family:'JetBrains Mono',monospace"></div>
    </div>

    <div class="fg">
      <label><?= t('app_s3_ref_lbl') ?> <span class="req">*</span></label>
      <input type="text" name="fee_reference" value="<?= htmlspecialchars($reg['feeReference'] ?? '') ?>" placeholder="Ex: txID:26041649501004" required minlength="3">
      <div class="hint"><?= t('app_s3_ref_hint') ?></div>
    </div>

    <div class="fg">
      <label><?= t('app_s3_screenshot_lbl') ?> <span class="req">*</span></label>
      <div class="upload-zone" id="uz_fee_screenshot" onclick="document.getElementById('f_fee_screenshot').click()">
        <input type="file" name="fee_screenshot" id="f_fee_screenshot" accept=".jpg,.jpeg,.png,.pdf,.webp" style="display:none" onchange="setFile('fee_screenshot',this)" required>
        <span class="uz-icon">🧾</span>
        <div style="font-size:.72rem;color:#8a9ab0;margin-top:4px"><?= t('app_s3_screenshot_hint') ?></div>
        <div class="uz-name" id="uzn_fee_screenshot"></div>
      </div>
    </div>
  </form>
  <?php endif; ?>
  </div>

  <div style="display:flex;gap:10px;margin-top:18px">
    <form method="POST" style="flex:1"><input type="hidden" name="_csrf" value="<?= csrfToken() ?>"><input type="hidden" name="action" value="back"><button type="submit" class="btn-back" style="width:100%">← <?= t('app_btn_back') ?></button></form>
    <button type="submit" form="step3Form" class="btn-next" style="flex:2"><?= t('app_s3_btn_next') ?></button>
  </div>
  <?php endif; ?>
</div>

<!-- ETAP 4: KONFIRMASYON + DOKIMAN -->
<?php elseif($step == 4): ?>
<div class="form-card">
  <h2><span style="background:var(--gold);color:#1a1a1a;border-radius:50%;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0">4</span> <?= t('app_s4_title') ?></h2>

  <!-- Rezime -->
  <div style="background:#0d1520;border-radius:12px;padding:16px;margin-bottom:20px;border:1px solid rgba(201,168,76,.2)">
    <div style="font-size:.75rem;font-weight:700;color:var(--gold);text-transform:uppercase;letter-spacing:.05em;margin-bottom:10px"><?= t('app_s4_summary_title') ?></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:.83rem">
      <div><span style="color:#8a9ab0"><?= t('app_s4_summary_store') ?></span> <strong><?= htmlspecialchars($reg['storeName'] ?? '—') ?></strong></div>
      <div><span style="color:#8a9ab0"><?= t('app_s4_summary_type') ?></span> <?= htmlspecialchars($reg['storeType'] ?? '—') ?></div>
      <div><span style="color:#8a9ab0"><?= t('app_s4_summary_city') ?></span> <?= htmlspecialchars($reg['storeCity'] ?? '—') ?></div>
      <div><span style="color:#8a9ab0"><?= t('app_s4_summary_dept') ?></span> <?= htmlspecialchars($reg['storeDept'] ?? '—') ?></div>
      <div><span style="color:#8a9ab0"><?= t('app_s4_summary_email') ?></span> <?= htmlspecialchars($reg['email'] ?? $user['email'] ?? '—') ?></div>
      <div style="grid-column:1/-1"><span style="color:#8a9ab0"><?= t('app_s4_summary_fee') ?></span>
        <?php if(!empty($reg['feePaidAuto'])): ?>
        <strong style="color:#4ade80">✅ HTG <?= number_format(SELLER_REGISTRATION_FEE) ?> — <?= t('app_pay_auto_btn') ?></strong> <span style="color:#8a9ab0">(<?= t('app_s4_summary_ref') ?> <?= htmlspecialchars($reg['feeReference'] ?? '—') ?>)</span>
        <?php else: ?>
        <strong style="color:var(--gold)">✅ HTG <?= number_format(SELLER_REGISTRATION_FEE) ?> <?= t('app_s4_summary_fee_submitted') ?></strong> <span style="color:#8a9ab0">(<?= t('app_s4_summary_ref') ?> <?= htmlspecialchars($reg['feeReference'] ?? '—') ?>)</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <form method="POST" enctype="multipart/form-data" id="step4Form">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="step4_submit">

    <!-- Modpas si pa konekte -->
    <?php if(!$isLogged): ?>
    <div style="background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:16px;margin-bottom:16px">
      <div style="font-size:.82rem;font-weight:700;color:var(--gold);margin-bottom:12px">🔐 <?= t('app_s4_pwd_title') ?></div>
      <div class="fg-grid">
        <div class="fg" style="margin:0">
          <label><?= t('app_s4_pwd_lbl') ?> <span class="req">*</span></label>
          <input type="password" name="password" placeholder="<?= t('app_s4_pwd_placeholder') ?>" required minlength="8">
        </div>
        <div class="fg" style="margin:0">
          <label><?= t('app_s4_pwd_confirm_lbl') ?> <span class="req">*</span></label>
          <input type="password" name="password_confirm" placeholder="<?= t('app_s4_pwd_confirm_placeholder') ?>" required>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Upload Dokiman -->
    <div style="font-size:.78rem;font-weight:700;color:#8a9ab0;text-transform:uppercase;letter-spacing:.05em;margin-bottom:10px">📎 <?= t('app_s4_docs_title') ?></div>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
      <?php foreach([
        ['id_card','🪪',t('app_doc_id_card')],
        ['business_license','📜',t('app_doc_license')],
        ['profile_photo','🤳',t('app_doc_photo')],
      ] as $doc): ?>
      <div class="upload-zone" id="uz_<?= $doc[0] ?>" onclick="document.getElementById('f_<?= $doc[0] ?>').click()">
        <input type="file" name="<?= $doc[0] ?>" id="f_<?= $doc[0] ?>" accept=".jpg,.jpeg,.png,.pdf,.webp" style="display:none" onchange="setFile('<?= $doc[0] ?>',this)">
        <span class="uz-icon"><?= $doc[0] ?></span>
        <div style="font-size:.72rem;color:#8a9ab0;margin-top:4px"><?= $doc[2] ?></div>
        <div class="uz-name" id="uzn_<?= $doc[0] ?>"></div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- CGU -->
    <div style="background:#0d1520;border-radius:10px;padding:14px;margin-bottom:18px;font-size:.8rem;color:#8a9ab0;border:1px solid rgba(255,255,255,.06)">
      <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer">
        <input type="checkbox" name="terms" required style="margin-top:2px;accent-color:var(--gold);width:16px;height:16px;flex-shrink:0">
        <span><?= t('app_s4_terms_pre') ?> <a href="<?= SITE_URL ?>/frontend/pages/terms.php" target="_blank" style="color:var(--gold)"><?= t('app_s4_terms_link') ?></a> <?= t('app_s4_terms_post') ?></span>
      </label>
    </div>
  </form>

    <div style="display:flex;gap:10px">
      <form method="POST" style="flex:1"><input type="hidden" name="_csrf" value="<?= csrfToken() ?>"><input type="hidden" name="action" value="back"><button type="submit" class="btn-back" style="width:100%">← <?= t('app_btn_back') ?></button></form>
      <button type="submit" form="step4Form" class="btn-next" style="flex:2">🚀 <?= t('app_s4_btn_submit') ?></button>
    </div>
</div>
<?php endif; ?>

<?php endif; /* success */ ?>
</div>

<script>
function setFile(id, inp){
  const f = inp.files[0];
  if(!f) return;
  const uz = document.getElementById('uz_'+id);
  const nm = document.getElementById('uzn_'+id);
  uz.classList.add('has-file');
  nm.style.display = 'block';
  nm.textContent   = f.name.length>20 ? f.name.substr(0,18)+'…' : f.name;
  document.querySelector('#uz_'+id+' .uz-icon').textContent = '✅';
}
// Password strength
const pwdInp = document.querySelector('input[name="password"]');
if(pwdInp){
  const bar = document.createElement('div');
  bar.style.cssText='height:3px;border-radius:2px;margin-top:5px;transition:width .3s,background .3s;width:0';
  pwdInp.parentNode.appendChild(bar);
  pwdInp.addEventListener('input',function(){
    const v=this.value;
    let s=0;
    if(v.length>=8)s++;if(v.length>=12)s++;
    if(/[A-Z]/.test(v))s++;if(/[0-9]/.test(v))s++;if(/[^a-zA-Z0-9]/.test(v))s++;
    const w=[0,20,40,70,90,100][s];
    const c=['#e05252','#e05252','#c9a84c','#4285f4','#4caf7d','#4caf7d'][s];
    bar.style.width=w+'%';bar.style.background=c;
  });
}
// Fee payment method selection (Etap 3)
const FEE_PHONES = <?= json_encode(array_column($feeMethods, 'phone', 'id')) ?>;
const FEE_LABELS = <?= json_encode(array_column($feeMethods, 'label', 'id')) ?>;
function selectFeeMethod(id){
  document.querySelectorAll('.pay-method').forEach(function(el){ el.classList.remove('has-file'); });
  const zone = document.getElementById('pm_'+id);
  if(zone) zone.classList.add('has-file');
  const radio = document.getElementById('r_'+id);
  if(radio) radio.checked = true;
  const details = document.getElementById('feeMethodDetails');
  const phoneEl = document.getElementById('feeMethodPhone');
  if(details && phoneEl){
    phoneEl.textContent = (FEE_PHONES[id] || '—') + ' — ' + (FEE_LABELS[id] || '');
    details.style.display = 'block';
  }
}
document.addEventListener('DOMContentLoaded', function(){
  const checked = document.querySelector('input[name="fee_method"]:checked');
  if(checked) selectFeeMethod(checked.value);
});
</script>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>