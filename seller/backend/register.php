<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
$pageTitle = t('become_seller') . ' - HorizonStore';

// ✅ RESTRIKSYON: Admin pa ka vin vandè
if (isLoggedIn()) {
    $__u = currentUser();
    if ($__u['role'] === 'ADMIN') {
        setFlash('error', '⛔ Kont admin pa pèmèt pou enskri kòm vandè.');
        header("Location: " . SITE_URL . "/admin/frontend/pages/dashboard.php"); exit;
    }
}

// ── Frè enskripsyon: 250 HTG ak patant, 475 HTG san patant ──
define('FEE_WITH_PATENT',    250);
define('FEE_WITHOUT_PATENT', 475);

$DOC_TYPES = [
    'LICENCE'        => [
        'label'       => '🪪 Lisans',
        'desc'        => 'Foto devan (recto) sèlman',
        'front_label' => 'Foto Lisans',
        'front_hint'  => 'Paj ki gen foto ou ak non ou',
    ],
    'CARTE_IDENTITE' => [
        'label'       => '🪪 Kat Idantite Nasyonal (CIN)',
        'desc'        => 'Foto devan (recto) sèlman',
        'front_label' => 'Foto Kat Idantite',
        'front_hint'  => 'Paj ki gen foto ou ak nimewo idantite',
    ],
    'PASSEPORT'      => [
        'label'       => '📘 Passepo',
        'desc'        => 'Premye paj sèlman (paj foto)',
        'front_label' => 'Premye Paj Passepo',
        'front_hint'  => 'Premye paj sèlman — paj ki gen foto ou',
    ],
];

$CATEGORIES = [
    'rad'          => '👗 Rad & Modo',
    'elektwonik'   => '📱 Elektwonik & Teknoloji',
    'manje'        => '🍽️ Manje & Bwason',
    'sante'        => '💊 Sante & Byennèt',
    'beaute'       => '💄 Bote & Swen',
    'kay'          => '🏠 Kay & Dekorasyon',
    'auto'         => '🚗 Otomobil & Pyès',
    'sport'        => '⚽ Espò & Lwazisman',
    'jwet'         => '🎮 Jwèt & Divertisiman',
    'liv'          => '📚 Liv & Edikasyon',
    'agrikilti'    => '🌱 Agrikilti & Jaden',
    'bijou'        => '💍 Bijou & Akseswa',
    'materyo'      => '🔨 Materyèl & Konstriksyon',
    'animaux'      => '🐾 Bèt & Akseswa',
    'lòt'          => '📦 Lòt Kategori',
];

$DELIVERY_ZONES = [
    'port_au_prince' => '🏙️ Pòtoprens',
    'petion_ville'   => '🌆 Petyonvil',
    'delmas'         => '🏘️ Delmas',
    'tabarre'        => '🏘️ Tabare',
    'croix_des_bossales' => '🏪 Kwadèbosal',
    'cite_soleil'    => '🏘️ Site Solèy',
    'carrefour'      => '🏘️ Kafou',
    'gressier'       => '🏖️ Grésye',
    'leogane'        => '🏙️ Léogân',
    'arcahaie'       => '🏙️ Ak‑Ayiti',
    'jacmel'         => '🏖️ Jakmèl',
    'les_cayes'      => '🏙️ Okay',
    'cap_haitien'    => '🏙️ Okap',
    'gonaives'       => '🏙️ Gonayiv',
    'national'       => '🌍 Livrezon Nasyonal (tout peyi)',
];

/* ── Helpers upload ───────────────────────────────── */
if (!function_exists('uploadDocFile')):
function uploadDocFile(string $field): ?string {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $file = $_FILES[$field];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','pdf','webp','heic'])) return null;
    if ($file['size'] > 8 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'documents/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fn = 'doc_' . uniqid() . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], $dir . $fn) ? UPLOAD_URL . 'documents/' . $fn : null;
}
endif;

if (!function_exists('uploadFeeScreenshot')):
function uploadFeeScreenshot(): ?string {
    if (!isset($_FILES['fee_screenshot']) || $_FILES['fee_screenshot']['error'] !== UPLOAD_ERR_OK) return null;
    $file = $_FILES['fee_screenshot'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','heic'])) return null;
    if ($file['size'] > 8 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'payments/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fn = 'fee_' . uniqid() . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], $dir . $fn) ? UPLOAD_URL . 'payments/' . $fn : null;
}
endif;

if (!function_exists('uploadBusinessVideo')):
function uploadBusinessVideo(): ?string {
    if (!isset($_FILES['business_video']) || $_FILES['business_video']['error'] !== UPLOAD_ERR_OK) return null;
    $file = $_FILES['business_video'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp4','mov','webm','avi'])) return null;
    if ($file['size'] > 100 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'sellers/videos/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fn = 'biz_' . uniqid() . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], $dir . $fn) ? UPLOAD_URL . 'sellers/videos/' . $fn : null;
}
endif;

if (!function_exists('uploadSellerImage')):
function uploadSellerImage(string $field, string $subfolder): ?string {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $file = $_FILES[$field];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','heic'])) return null;
    if ($file['size'] > 5 * 1024 * 1024) return null;
    $dir = UPLOAD_PATH . 'sellers/' . $subfolder . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fn = 'img_' . uniqid() . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], $dir . $fn) ? UPLOAD_URL . 'sellers/' . $subfolder . '/' . $fn : null;
}
endif;

/* ── Traitement POST ──────────────────────────────── */
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $db = getDB();

    /* ── Si moun pa konekte, kreye kont otomatikman ── */
    if (!isLoggedIn()) {
        $guestName     = trim($_POST['guest_name']     ?? '');
        $guestEmail    = trim($_POST['guest_email']    ?? '');
        $guestPassword = trim($_POST['guest_password'] ?? '');

        if (empty($guestName))                        $errors[] = 'Non konplè obligatwa.';
        if (empty($guestEmail) || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL))
                                                       $errors[] = 'Imèl valid obligatwa.';
        if (strlen($guestPassword) < 6)               $errors[] = 'Modpas dwe gen omwen 6 karaktè.';

        if (empty($errors)) {
            $chk = $db->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$guestEmail]);
            if ($chk->fetch()) {
                $errors[] = 'Imèl sa a deja itilize. <a href="' . SITE_URL . '/backend/auth/login.php" style="color:#1d4ed8;text-decoration:underline">Konekte</a> oswa itilize yon lòt imèl.';
            } else {
                $newUid   = uuid();
                $hashedPw = password_hash($guestPassword, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO users (id, name, email, password, role, created_at)
                              VALUES (?, ?, ?, ?, 'SELLER', NOW())")
                   ->execute([$newUid, $guestName, $guestEmail, $hashedPw]);
                $_SESSION['user_id'] = $newUid;
            }
        }
    }

    if (isLoggedIn()) {
        $user = currentUser();
        if ($user['role'] === 'ADMIN') {
            setFlash('error', '⛔ Kont admin pa ka enskri kòm vandè.');
            header("Location: " . SITE_URL . "/admin/frontend/pages/dashboard.php"); exit;
        }
    }

    if (empty($errors)) {
        $user = currentUser();

        $storeName       = trim($_POST['store_name']     ?? '');
        $description     = trim($_POST['description']    ?? '');
        $contactEmail    = trim($_POST['contact_email']  ?? $user['email']);
        $contactPhone    = trim($_POST['contact_phone']  ?? '');
        $category        = trim($_POST['store_category'] ?? '');
        $returnPolicy    = trim($_POST['return_policy']  ?? '');
        $businessHours   = trim($_POST['business_hours'] ?? '');
        $deliveryZones   = isset($_POST['delivery_zones']) ? (array)$_POST['delivery_zones'] : [];
        $deliveryMethods = isset($_POST['delivery_methods']) ? (array)$_POST['delivery_methods'] : [];
        $hasPatent       = ($_POST['has_patent'] ?? 'no') === 'yes';
        $patentNumber    = trim($_POST['patent_number']  ?? '');
        $docType         = $_POST['doc_type']             ?? '';
        $transactionId   = trim($_POST['transaction_id'] ?? '');
        $registrationFee = $hasPatent ? FEE_WITH_PATENT : FEE_WITHOUT_PATENT;

        if (empty($storeName))   $errors[] = 'Non magazen obligatwa.';
        if (empty($category))    $errors[] = 'Kategori biznis obligatwa.';
        if (empty($transactionId)) $errors[] = 'Nimewo tranzaksyon NatCash/MonCash obligatwa.';

        $videoMissing = empty($_FILES['business_video']['name'])
                     || $_FILES['business_video']['error'] === UPLOAD_ERR_NO_FILE
                     || $_FILES['business_video']['size'] === 0;
        if ($videoMissing) {
            $errors[] = 'Video prezantasyon biznis obligatwa.';
        }

        $docFrontUrl = $feeScreenshotUrl = $businessVideoUrl = '';
        $logoUrl = $bannerUrl = $selfieUrl = '';

        if (empty($errors)) {
            // Upload logo (opsyonèl)
            if (!empty($_FILES['store_logo']['name'])) {
                $url = uploadSellerImage('store_logo', 'logos');
                if ($url) $logoUrl = $url;
            }
            // Upload banner (opsyonèl)
            if (!empty($_FILES['store_banner']['name'])) {
                $url = uploadSellerImage('store_banner', 'banners');
                if ($url) $bannerUrl = $url;
            }
            // Upload doc idantite (opsyonèl)
            if (!empty($_FILES['doc_front']['name'])) {
                $url = uploadDocFile('doc_front');
                if (!$url) $errors[] = 'Erè upload foto dokiman. Verifye: JPG/PNG/PDF, maks 8 Mo.';
                else $docFrontUrl = $url;
            }
            // Upload selfie (opsyonèl)
            if (!empty($_FILES['doc_selfie']['name'])) {
                $url = uploadDocFile('doc_selfie');
                if ($url) $selfieUrl = $url;
            }
            // Screenshot pèman (obligatwa)
            if (empty($_FILES['fee_screenshot']['name'])) {
                $errors[] = 'Screenshot konfirmasyon pèman obligatwa.';
            } else {
                $url = uploadFeeScreenshot();
                $url ? $feeScreenshotUrl = $url : $errors[] = 'Erè upload screenshot pèman.';
            }
            // Video (obligatwa)
            $url = uploadBusinessVideo();
            if (!$url) $errors[] = 'Erè upload video. Verifye fòma (MP4/WEBM/MOV) ak gwosè (maks 100 Mo).';
            else $businessVideoUrl = $url;
        }

        if (empty($errors)) {
            $exists = $db->prepare("SELECT id FROM sellers WHERE user_id=?");
            $exists->execute([$user['id']]);
            if ($exists->fetch()) { header("Location: " . SITE_URL . "/seller/frontend/pages/dashboard.php"); exit; }

            $sid = uuid();

            // Sove enfòmasyon siplemantè nan JSON pou champs ki pa egziste nan tablo a
            $extraData = json_encode([
                'store_logo'       => $logoUrl,
                'store_banner'     => $bannerUrl,
                'selfie_url'       => $selfieUrl,
                'category'         => $category,
                'contact_phone'    => $contactPhone,
                'delivery_zones'   => $deliveryZones,
                'delivery_methods' => $deliveryMethods,
                'business_hours'   => $businessHours,
                'has_patent'       => $hasPatent,
                'patent_number'    => $patentNumber,
                'registration_fee' => $registrationFee,
            ]);

            $db->prepare("INSERT INTO sellers
                (id, user_id, store_name, description, contact_email, doc_status,
                 registration_fee_paid, registration_fee_amount, has_patent,
                 registration_fee_screenshot, transaction_id, business_video, return_policy)
                VALUES (?,?,?,?,?,'PENDING', 0, ?, ?, ?, ?, ?, ?)")
               ->execute([$sid, $user['id'], $storeName, $description, $contactEmail,
                          $registrationFee, $hasPatent ? 1 : 0,
                          $feeScreenshotUrl, $transactionId, $businessVideoUrl, $returnPolicy]);

            if (!empty($docType) && array_key_exists($docType, $DOC_TYPES)) {
                $db->prepare("INSERT INTO seller_documents (id, seller_id, doc_type, doc_front, doc_back) VALUES (?,?,?,?,?)")
                   ->execute([uuid(), $sid, $docType, $docFrontUrl, null]);
            }

            $db->prepare("UPDATE users SET role='SELLER' WHERE id=?")->execute([$user['id']]);
            $_SESSION['seller_pending_until'] = time() + rand(300, 600);
            $_SESSION['seller_pending_id']    = $sid;
            header("Location: " . SITE_URL . "/seller/pending.php"); exit;
        }
    }
}

$selectedDocType = $_POST['doc_type'] ?? '';
$hasPatentPost   = ($_POST['has_patent'] ?? 'no') === 'yes';
$isGuest = !isLoggedIn();
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
/* ════════════════════════════════════════════════════
   SELLER REGISTER — 5-Etap Pwofesyonèl
   ════════════════════════════════════════════════════ */

.sr-page{background:linear-gradient(160deg,#0f172a 0%,#1e3a5f 100%);min-height:100vh;padding:32px 16px 60px;display:flex;align-items:flex-start;justify-content:center}
.sr-inner{width:100%;max-width:580px}

/* Brand */
.sr-brand{text-align:center;margin-bottom:24px;position:relative}
.sr-brand-logo{font-size:1.5rem;font-weight:800;color:#fff;letter-spacing:-.5px}
.sr-brand-logo span{color:#f59e0b}
.sr-brand-sub{color:rgba(255,255,255,.5);font-size:.82rem;margin-top:3px}
.sr-support-btn{position:absolute;top:0;right:0;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:20px;padding:6px 14px;color:rgba(255,255,255,.8);font-size:.75rem;font-weight:700;cursor:pointer;font-family:inherit;display:flex;align-items:center;gap:6px;transition:all .2s}
.sr-support-btn:hover{background:rgba(255,255,255,.18);color:#fff}

/* Stepper */
.sr-stepper{display:flex;align-items:center;margin-bottom:20px;padding:0 4px}
.sr-step{display:flex;flex-direction:column;align-items:center;flex:1;position:relative}
.sr-step:not(:last-child)::after{content:'';position:absolute;top:14px;left:50%;width:100%;height:2px;background:#1e3a6e;z-index:0}
.sr-step.done::after{background:#1d4ed8}
.sr-step-circle{width:28px;height:28px;border-radius:50%;border:2px solid #1e3a6e;background:#0f172a;color:rgba(255,255,255,.3);font-size:.75rem;font-weight:800;display:flex;align-items:center;justify-content:center;position:relative;z-index:1;transition:all .3s}
.sr-step.active .sr-step-circle{border-color:#1d4ed8;background:#1d4ed8;color:#fff;box-shadow:0 0 0 4px rgba(29,78,216,.25)}
.sr-step.done .sr-step-circle{border-color:#16a34a;background:#16a34a;color:#fff}
.sr-step-label{font-size:.6rem;color:rgba(255,255,255,.35);margin-top:5px;text-align:center;font-weight:600;letter-spacing:.3px;white-space:nowrap}
.sr-step.active .sr-step-label{color:rgba(255,255,255,.8)}
.sr-step.done .sr-step-label{color:#4ade80}

/* Card */
.sr-card{background:#fff;border-radius:16px;overflow:hidden}
.sr-card-head{padding:18px 22px 14px;border-bottom:1px solid #f1f5f9}
.sr-card-title{font-size:1rem;font-weight:800;color:#0f172a;display:flex;align-items:center;gap:8px}
.sr-card-sub{font-size:.8rem;color:#64748b;margin-top:3px}
.sr-card-body{padding:18px 22px}
.sr-card-foot{padding:12px 22px 18px;display:flex;gap:10px;border-top:1px solid #f1f5f9}

/* Progress */
.sr-progress{height:3px;background:#e2e8f0}
.sr-progress-fill{height:3px;background:linear-gradient(90deg,#1d4ed8,#3b82f6);transition:width .4s ease}

/* Form */
.sr-label{display:block;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#475569;margin-bottom:5px}
.sr-input{width:100%;padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:.9rem;color:#0f172a;background:#fff;outline:none;transition:border-color .2s;font-family:inherit;box-sizing:border-box}
.sr-input:focus{border-color:#1d4ed8;box-shadow:0 0 0 3px rgba(29,78,216,.1)}
.sr-input.ok{border-color:#16a34a}
.sr-fg{margin-bottom:13px}
.sr-textarea{resize:none;height:70px}
.sr-row2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.sr-row3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px}

/* Section divider */
.sr-section-hd{font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.7px;color:#94a3b8;margin:16px 0 10px;display:flex;align-items:center;gap:8px}
.sr-section-hd::after{content:'';flex:1;height:1px;background:#f1f5f9}

/* Guest zone */
.sr-guest-zone{background:#f8fafc;border:1.5px dashed #cbd5e1;border-radius:12px;padding:14px 16px;margin-bottom:14px}
.sr-guest-zone-title{font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#475569;margin-bottom:10px;display:flex;align-items:center;gap:6px}
.sr-divider{display:flex;align-items:center;gap:10px;margin:12px 0;font-size:.75rem;color:#94a3b8}
.sr-divider::before,.sr-divider::after{content:'';flex:1;height:1px;background:#e2e8f0}
.sr-login-link{text-align:center;font-size:.8rem;color:#64748b;margin-top:8px}
.sr-login-link a{color:#1d4ed8;font-weight:700;text-decoration:none}
.sr-login-link a:hover{text-decoration:underline}

/* Buttons */
.sr-btn{padding:11px 20px;border-radius:10px;font-size:.88rem;font-weight:700;cursor:pointer;border:none;font-family:inherit;display:inline-flex;align-items:center;gap:7px;transition:all .2s}
.sr-btn-primary{background:#1d4ed8;color:#fff;flex:1;justify-content:center}
.sr-btn-primary:hover{background:#1e40af}
.sr-btn-ghost{background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;padding:11px 16px}
.sr-btn-ghost:hover{background:#f1f5f9;color:#0f172a}
.sr-btn-success{background:#16a34a;color:#fff;flex:1;justify-content:center}
.sr-btn-success:hover{background:#15803d}

/* Errors */
.sr-err{background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:10px 13px;font-size:.82rem;color:#991b1b;margin-top:8px;display:none}
.sr-err.show{display:flex;align-items:flex-start;gap:7px}
.sr-global-err{background:#fee2e2;border-left:4px solid #dc2626;border-radius:8px;padding:12px 14px;margin-bottom:14px}
.sr-global-err ul{margin:4px 0 0 16px;padding:0}
.sr-global-err li{font-size:.83rem;color:#991b1b}

/* Upload box */
.sr-upload{border:2px dashed #cbd5e1;border-radius:10px;padding:20px 16px;text-align:center;cursor:pointer;transition:all .2s;background:#f8fafc}
.sr-upload:hover,.sr-upload.ok{border-color:#1d4ed8;background:#eff6ff}
.sr-upload.ok{border-style:solid}
.sr-upload input{display:none}
.sr-upload-sm{border:2px dashed #cbd5e1;border-radius:10px;padding:12px;text-align:center;cursor:pointer;transition:all .2s;background:#f8fafc}
.sr-upload-sm:hover,.sr-upload-sm.ok{border-color:#1d4ed8;background:#eff6ff}
.sr-upload-sm.ok{border-style:solid}
.sr-upload-sm input{display:none}

/* Image preview pair */
.sr-img-pair{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:13px}

/* Doc card */
.sr-doc-card{border:1.5px solid #e2e8f0;border-radius:10px;padding:11px 14px;cursor:pointer;transition:all .2s;display:flex;align-items:center;gap:12px;margin-bottom:8px}
.sr-doc-card:hover{border-color:#93c5fd;background:#f0f9ff}
.sr-doc-card.sel{border-color:#1d4ed8;background:#eff6ff;box-shadow:0 0 0 3px rgba(29,78,216,.08)}
.sr-doc-card input[type=radio]{accent-color:#1d4ed8;width:16px;height:16px;flex-shrink:0}
.sr-doc-card-title{font-size:.88rem;font-weight:700;color:#0f172a}
.sr-doc-card-sub{font-size:.75rem;color:#64748b;margin-top:1px}

/* Step panels */
.sr-step-panel{display:none}
#sp1{display:block}

/* Video camera */
.sv-cam-view video{height:100%!important;width:100%;object-fit:cover;display:none}
.sv-cam-view video.active{display:block}
.sv-box{border-radius:12px;overflow:hidden;background:#0f172a;border:2px solid #1e3a6e}
.sv-tabs{display:flex;background:#0a1628;border-bottom:1px solid #1e3a6e}
.sv-tab{flex:1;padding:10px 8px;font-size:.78rem;font-weight:700;color:rgba(255,255,255,.4);cursor:pointer;border:none;background:none;font-family:inherit;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:5px;border-bottom:2px solid transparent;margin-bottom:-1px}
.sv-tab:hover{color:rgba(255,255,255,.7)}
.sv-tab.active{color:#60a5fa;border-bottom-color:#3b82f6;background:rgba(59,130,246,.06)}
.sv-panel{display:none;padding:14px}
.sv-panel.active{display:block}
.sv-cam-view{width:100%;aspect-ratio:16/9;background:#060d1a;border-radius:8px;overflow:hidden;position:relative;margin-bottom:10px}
.sv-cam-view video{width:100%;height:100%;object-fit:cover;display:none}
.sv-cam-ph{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;color:rgba(255,255,255,.2);gap:8px}
.sv-cam-ph i{font-size:2.2rem}
.sv-cam-ph span{font-size:.75rem}
.sv-ctrls{display:flex;gap:7px}
.sv-cbtn{flex:1;padding:9px 10px;border-radius:8px;font-size:.78rem;font-weight:700;display:flex;align-items:center;justify-content:center;gap:6px;cursor:pointer;border:none;font-family:inherit;transition:all .2s}
.sv-cbtn:disabled{opacity:.3;cursor:not-allowed}
.sv-cbtn-blu{background:#1d4ed8;color:#fff}.sv-cbtn-blu:not(:disabled):hover{background:#1e40af}
.sv-cbtn-red{background:#dc2626;color:#fff}.sv-cbtn-red:not(:disabled):hover{background:#b91c1c}
.sv-cbtn-grn{background:#16a34a;color:#fff}.sv-cbtn-grn:not(:disabled):hover{background:#15803d}
.sv-timer{display:none;align-items:center;gap:5px;margin-top:7px;font-size:.78rem;font-weight:700;color:#f87171}
.sv-timer.on{display:flex}
.sv-rdot{width:7px;height:7px;border-radius:50%;background:#ef4444;animation:svBlink 1s infinite}
@keyframes svBlink{0%,100%{opacity:1}50%{opacity:0}}
.sv-result{display:none;margin-top:10px;background:rgba(22,163,74,.12);border:1px solid rgba(74,222,128,.3);border-radius:8px;padding:12px}
.sv-result video{width:100%;border-radius:6px}
.sv-result-hd{display:flex;align-items:center;gap:7px;font-size:.82rem;font-weight:700;color:#4ade80;margin-bottom:8px}
.sv-up-box{border:2px dashed rgba(148,163,184,.3);border-radius:8px;padding:22px 16px;text-align:center;cursor:pointer;transition:all .2s;background:rgba(255,255,255,.03)}
.sv-up-box:hover,.sv-up-box.ok{border-color:#3b82f6;background:rgba(59,130,246,.08)}
.sv-up-box input{display:none}
.sv-up-box-title{font-size:.85rem;font-weight:700;color:rgba(255,255,255,.7)}
.sv-up-box-sub{font-size:.72rem;color:rgba(255,255,255,.35);margin-top:4px}

/* Delivery zone checkboxes */
.sr-zone-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px}
.sr-zone-item{display:flex;align-items:center;gap:7px;padding:7px 10px;border:1.5px solid #e2e8f0;border-radius:8px;cursor:pointer;font-size:.8rem;color:#475569;transition:all .15s}
.sr-zone-item:hover{border-color:#93c5fd;background:#f0f9ff}
.sr-zone-item input{accent-color:#1d4ed8;width:14px;height:14px;flex-shrink:0}
.sr-zone-item.checked{border-color:#1d4ed8;background:#eff6ff;color:#1e40af;font-weight:600}

/* Category select */
.sr-select{width:100%;padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:.9rem;color:#0f172a;background:#fff;outline:none;transition:border-color .2s;font-family:inherit;cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2364748b' d='M6 8L1 3h10z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
.sr-select:focus{border-color:#1d4ed8;box-shadow:0 0 0 3px rgba(29,78,216,.1)}
.sr-select.ok{border-color:#16a34a}

/* Patent toggle */
.sr-patent-toggle{display:flex;gap:8px;margin-bottom:12px}
.sr-patent-btn{flex:1;padding:11px 12px;border:2px solid #e2e8f0;border-radius:10px;background:#fff;cursor:pointer;font-family:inherit;transition:all .2s;text-align:center}
.sr-patent-btn:hover{border-color:#93c5fd;background:#f0f9ff}
.sr-patent-btn.sel-yes{border-color:#16a34a;background:#f0fdf4;color:#166534}
.sr-patent-btn.sel-no{border-color:#f59e0b;background:#fffbeb;color:#92400e}
.sr-patent-btn .pb-title{font-size:.88rem;font-weight:800;display:block;margin-bottom:2px}
.sr-patent-btn .pb-fee{font-size:1.1rem;font-weight:900;display:block}
.sr-patent-btn .pb-sub{font-size:.7rem;color:#94a3b8;display:block;margin-top:2px}
.sr-patent-btn.sel-yes .pb-sub{color:#16a34a}
.sr-patent-btn.sel-no .pb-sub{color:#f59e0b}

/* Fee badge */
.sr-fee-badge{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:9px;font-size:.85rem;font-weight:800}
.sr-fee-badge-green{background:#f0fdf4;border:1.5px solid #bbf7d0;color:#166534}
.sr-fee-badge-amber{background:#fffbeb;border:1.5px solid #fde68a;color:#92400e}

/* Pay method */
.sr-pay-btn{width:100%;display:flex;align-items:center;gap:12px;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:10px;background:#fff;cursor:pointer;font-family:inherit;transition:all .2s;margin-bottom:8px;text-align:left}
.sr-pay-btn:hover{border-color:#93c5fd;background:#f0f9ff}
.sr-pay-btn.sel{border-color:#1d4ed8;background:#eff6ff;box-shadow:0 0 0 3px rgba(29,78,216,.08)}
.sr-pay-icon{width:36px;height:36px;border-radius:9px;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;transition:.2s}
.sr-pay-btn.sel .sr-pay-icon{background:#1d4ed8}
.sr-pay-radio{width:18px;height:18px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0;display:flex;align-items:center;justify-content:center;transition:.2s;margin-left:auto}
.sr-pay-btn.sel .sr-pay-radio{border-color:#1d4ed8;background:#1d4ed8}
.sr-pay-btn.sel .sr-pay-radio::after{content:'';width:6px;height:6px;border-radius:50%;background:#fff;display:block}
.sr-pay-reveal{display:none;border:1.5px solid #1d4ed8;border-radius:10px;overflow:hidden;margin-bottom:12px}
.sr-pay-reveal.on{display:block;animation:srSlide .2s ease}
@keyframes srSlide{from{opacity:0;transform:translateY(-5px)}to{opacity:1;transform:translateY(0)}}
.sr-pay-num-bar{background:#eff6ff;padding:13px 16px;border-bottom:1px solid #bfdbfe;display:flex;align-items:center;justify-content:space-between;gap:10px}
.sr-pay-num-lbl{font-size:.68rem;text-transform:uppercase;letter-spacing:.8px;color:#1e40af;font-weight:800;margin-bottom:4px}
.sr-pay-num-val{font-size:1.5rem;font-weight:800;letter-spacing:3px;color:#0f172a;font-family:monospace}
.sr-copy-btn{background:#fff;border:1.5px solid #bfdbfe;border-radius:7px;padding:7px 13px;font-size:.76rem;cursor:pointer;color:#1d4ed8;display:flex;align-items:center;gap:5px;font-weight:700;white-space:nowrap;transition:.15s;font-family:inherit}
.sr-copy-btn:hover{background:#1d4ed8;color:#fff;border-color:#1d4ed8}
.sr-pay-fields{padding:14px 16px;display:flex;flex-direction:column;gap:12px}

/* Fee summary box */
.sr-fee-summary{background:linear-gradient(135deg,#eff6ff,#f0fdf4);border:1.5px solid #bfdbfe;border-radius:12px;padding:14px 16px;margin-bottom:14px}
.sr-fee-row{display:flex;justify-content:space-between;align-items:center;font-size:.85rem;margin-bottom:6px}
.sr-fee-row:last-child{margin-bottom:0;padding-top:8px;border-top:1.5px dashed #cbd5e1;font-weight:800;font-size:.95rem}

/* Support modal */
.sr-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:9999;display:none;align-items:flex-start;justify-content:center;padding:20px;overflow-y:auto}
.sr-modal-bg.open{display:flex}
.sr-modal{background:#fff;border-radius:18px;width:100%;max-width:580px;margin:auto;overflow:hidden;animation:srModalIn .25s ease}
@keyframes srModalIn{from{opacity:0;transform:scale(.95) translateY(-10px)}to{opacity:1;transform:scale(1) translateY(0)}}
.sr-modal-head{background:linear-gradient(135deg,#0f172a,#1e3a5f);padding:22px 24px;display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.sr-modal-head-title{font-size:1.05rem;font-weight:800;color:#fff}
.sr-modal-head-sub{font-size:.78rem;color:rgba(255,255,255,.5);margin-top:2px}
.sr-modal-close{background:rgba(255,255,255,.1);border:none;border-radius:8px;width:30px;height:30px;cursor:pointer;color:rgba(255,255,255,.7);font-size:.9rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:.15s}
.sr-modal-close:hover{background:rgba(255,255,255,.2);color:#fff}
.sr-modal-body{padding:22px 24px}
.sr-req-item{display:flex;gap:12px;padding:12px 0;border-bottom:1px solid #f1f5f9}
.sr-req-item:last-child{border-bottom:none}
.sr-req-icon{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;margin-top:1px}
.sr-req-title{font-size:.88rem;font-weight:700;color:#0f172a;margin-bottom:3px}
.sr-req-desc{font-size:.78rem;color:#64748b;line-height:1.5}
.sr-req-badge{display:inline-block;font-size:.62rem;font-weight:800;padding:1px 7px;border-radius:20px;margin-left:6px;vertical-align:middle}
.sr-badge-req{background:#fee2e2;color:#dc2626;border:1px solid #fca5a5}
.sr-badge-opt{background:#f0fdf4;color:#16a34a;border:1px solid #bbf7d0}
.sr-modal-note{background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:12px 14px;font-size:.8rem;color:#92400e;margin-top:16px;display:flex;gap:8px;align-items:flex-start}

/* Patent reveal zone */
.sr-patent-zone{display:none;animation:srSlide .2s ease}
.sr-patent-zone.on{display:block}

/* Info tip */
.sr-tip{background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;padding:9px 12px;font-size:.78rem;color:#0369a1;display:flex;gap:7px;align-items:flex-start;margin-bottom:12px}
</style>

<!-- ══ MODAL SUPPORT ══ -->
<div class="sr-modal-bg" id="sr-support-modal" onclick="if(event.target===this)srCloseSupport()">
  <div class="sr-modal">
    <div class="sr-modal-head">
      <div>
        <div class="sr-modal-head-title">📋 Règleman ak Egzijans Vandè</div>
        <div class="sr-modal-head-sub">Li sa anvan ou kòmanse enskripsyon an</div>
      </div>
      <button class="sr-modal-close" onclick="srCloseSupport()"><i class="fas fa-times"></i></button>
    </div>
    <div class="sr-modal-body">
      <div style="font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#94a3b8;margin-bottom:10px">Sa ou bezwen pou vin vandè:</div>

      <div class="sr-req-item">
        <div class="sr-req-icon" style="background:#eff6ff"><i class="fas fa-store" style="color:#1d4ed8"></i></div>
        <div>
          <div class="sr-req-title">Enfòmasyon Boutik <span class="sr-req-badge sr-badge-req">Obligatwa</span></div>
          <div class="sr-req-desc">Non boutik, kategori, zòn livrezon, ak metòd livrezon ou ofri.</div>
        </div>
      </div>

      <div class="sr-req-item">
        <div class="sr-req-icon" style="background:#f0fdf4"><i class="fas fa-video" style="color:#16a34a"></i></div>
        <div>
          <div class="sr-req-title">Video Prezantasyon Biznis <span class="sr-req-badge sr-badge-req">Obligatwa</span></div>
          <div class="sr-req-desc">Yon video kout (maks <strong>3 minit</strong>) kote ou prezante biznis ou. Prive — admin sèlman wè li.</div>
        </div>
      </div>

      <div class="sr-req-item">
        <div class="sr-req-icon" style="background:#fef9c3"><i class="fas fa-id-card" style="color:#ca8a04"></i></div>
        <div>
          <div class="sr-req-title">Dokiman Idantite <span class="sr-req-badge sr-badge-opt">Opsyonèl</span></div>
          <div class="sr-req-desc">Lisans, CIN, oswa Passepo. Yon sèl foto devan sufize. Ou ka ajoute yon selfie pou verifikasyon pi vit.</div>
        </div>
      </div>

      <div class="sr-req-item">
        <div class="sr-req-icon" style="background:#fff7ed"><i class="fas fa-mobile-alt" style="color:#ea580c"></i></div>
        <div>
          <div class="sr-req-title">Frè Enskripsyon <span class="sr-req-badge sr-badge-req">Obligatwa</span></div>
          <div class="sr-req-desc">
            <strong style="color:#16a34a">HTG <?= FEE_WITH_PATENT ?></strong> si ou gen <strong>Patant Biznis</strong> valid.<br>
            <strong style="color:#f59e0b">HTG <?= FEE_WITHOUT_PATENT ?></strong> si ou <strong>pa gen patant</strong>.<br>
            Voye via NatCash oswa MonCash. Frè sa se youn fwa sèlman.
          </div>
        </div>
      </div>

      <div class="sr-req-item" style="border-bottom:none;padding-bottom:0">
        <div class="sr-req-icon" style="background:#fdf2f8"><i class="fas fa-user" style="color:#a21caf"></i></div>
        <div>
          <div class="sr-req-title">Kont Itilizatè <span class="sr-req-badge sr-badge-opt">Otomatik</span></div>
          <div class="sr-req-desc">Si ou pa gen kont sou HorizonStore, fòm nan ap kreye youn otomatikman pou ou.</div>
        </div>
      </div>

      <div class="sr-modal-note">
        <i class="fas fa-clock" style="margin-top:1px;flex-shrink:0"></i>
        <div><strong>Tan apwobasyon:</strong> 5–10 minit apre soumisyon. Komisyon: <strong><?= COMMISSION_RATE ?>%</strong> sèlman sou chak retrait.</div>
      </div>

      <button onclick="srCloseSupport()" class="sr-btn sr-btn-primary" style="width:100%;margin-top:18px;justify-content:center">
        <i class="fas fa-check"></i> Konprann — Kòmanse Enskripsyon
      </button>
    </div>
  </div>
</div>

<div class="sr-page">
<div class="sr-inner">

  <!-- Brand -->
  <div class="sr-brand">
    <div class="sr-brand-logo">Horizon<span>Shop</span></div>
    <div class="sr-brand-sub">Enskripsyon Vandè — 5 etap rapid</div>
    <button class="sr-support-btn" onclick="srOpenSupport()">
      <i class="fas fa-question-circle"></i> Sa mwen bezwen?
    </button>
  </div>

  <!-- Stepper bar (5 etap) -->
  <div class="sr-stepper" id="sr-stepper">
    <div class="sr-step active" id="st1"><div class="sr-step-circle">1</div><div class="sr-step-label">Boutik</div></div>
    <div class="sr-step" id="st2"><div class="sr-step-circle">2</div><div class="sr-step-label">Lojistik</div></div>
    <div class="sr-step" id="st3"><div class="sr-step-circle">3</div><div class="sr-step-label">Video</div></div>
    <div class="sr-step" id="st4"><div class="sr-step-circle">4</div><div class="sr-step-label">Idantite</div></div>
    <div class="sr-step" id="st5"><div class="sr-step-circle">5</div><div class="sr-step-label">Pèman</div></div>
  </div>

  <!-- Card -->
  <div class="sr-card">
    <div class="sr-progress"><div class="sr-progress-fill" id="sr-prog" style="width:20%"></div></div>

    <?php if (!empty($errors)): ?>
    <div class="sr-global-err" style="margin:16px 22px 0">
      <div style="font-weight:800;color:#dc2626;font-size:.85rem;margin-bottom:4px"><i class="fas fa-exclamation-triangle"></i> Korije erè sa yo:</div>
      <ul><?php foreach($errors as $e): ?><li><?= $e ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="sellerForm" onsubmit="return srSubmit()">

      <!-- ══════ ETAP 1: BOUTIK ══════ -->
      <div class="sr-step-panel" id="sp1">
        <div class="sr-card-head">
          <div class="sr-card-title"><i class="fas fa-store" style="color:#1d4ed8"></i> Idantite Boutik</div>
          <div class="sr-card-sub">Non, kategori, ak kont ou</div>
        </div>
        <div class="sr-card-body">

          <?php if ($isGuest): ?>
          <div class="sr-guest-zone">
            <div class="sr-guest-zone-title"><i class="fas fa-user-plus" style="color:#1d4ed8"></i> Kreye kont ou gratis</div>
            <div class="sr-row2">
              <div class="sr-fg" style="margin:0">
                <label class="sr-label">Non konplè <span style="color:#dc2626">*</span></label>
                <input type="text" name="guest_name" class="sr-input" id="f-gname"
                       placeholder="Jan Diksyonè"
                       value="<?= htmlspecialchars($_POST['guest_name']??'') ?>"
                       oninput="srValidInput(this)">
              </div>
              <div class="sr-fg" style="margin:0">
                <label class="sr-label">Imèl <span style="color:#dc2626">*</span></label>
                <input type="email" name="guest_email" class="sr-input" id="f-gemail"
                       placeholder="ou@email.com"
                       value="<?= htmlspecialchars($_POST['guest_email']??'') ?>"
                       oninput="srValidInput(this)">
              </div>
            </div>
            <div class="sr-fg" style="margin-top:10px;margin-bottom:0">
              <label class="sr-label">Modpas (min. 6 karaktè) <span style="color:#dc2626">*</span></label>
              <div style="position:relative">
                <input type="password" name="guest_password" class="sr-input" id="f-gpwd"
                       placeholder="Chwazi yon modpas solid"
                       oninput="srCheckPwd(this)">
                <button type="button" onclick="srTogglePwd()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;font-size:.85rem"><i class="fas fa-eye" id="pwd-eye"></i></button>
              </div>
              <div id="pwd-strength" style="display:none;margin-top:5px;font-size:.72rem;font-weight:700"></div>
            </div>
            <div class="sr-err" id="err-guest"><i class="fas fa-times-circle"></i> <span id="err-guest-txt">Ranpli tout champ kont yo.</span></div>
            <div class="sr-divider">oswa</div>
            <div class="sr-login-link">Ou gen kont deja? <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=<?= urlencode('/seller/register.php') ?>">Konekte</a></div>
          </div>
          <?php else: ?>
          <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:.82rem;color:#166534;display:flex;align-items:center;gap:8px">
            <i class="fas fa-check-circle"></i>
            Konekte kòm <strong><?= htmlspecialchars(currentUser()['name'] ?? currentUser()['email']) ?></strong>
          </div>
          <?php endif; ?>

          <div class="sr-fg">
            <label class="sr-label">Non magazen <span style="color:#dc2626">*</span></label>
            <input type="text" name="store_name" class="sr-input" id="f-store" required
                   placeholder="Ex: Boutik Elegans Mode"
                   value="<?= htmlspecialchars($_POST['store_name']??'') ?>"
                   oninput="srValidInput(this)">
            <div class="sr-err" id="err-store"><i class="fas fa-times-circle"></i> Non magazen obligatwa.</div>
          </div>

          <div class="sr-fg">
            <label class="sr-label">Kategori pwodui prensipal <span style="color:#dc2626">*</span></label>
            <select name="store_category" class="sr-select" id="f-category" onchange="this.classList.toggle('ok',this.value!='')">
              <option value="">— Chwazi yon kategori —</option>
              <?php foreach ($CATEGORIES as $k => $v): ?>
              <option value="<?= $k ?>" <?= ($_POST['store_category']??'')===$k?'selected':'' ?>><?= $v ?></option>
              <?php endforeach; ?>
            </select>
            <div class="sr-err" id="err-cat"><i class="fas fa-times-circle"></i> Chwazi yon kategori.</div>
          </div>

          <div class="sr-fg">
            <label class="sr-label">Deskripsyon <span style="color:#94a3b8;font-weight:400;text-transform:none">(opsyonèl)</span></label>
            <textarea name="description" class="sr-input sr-textarea" placeholder="Kisa ou vann? Ki kalite pwodui?"><?= htmlspecialchars($_POST['description']??'') ?></textarea>
          </div>

          <div class="sr-section-hd"><i class="fas fa-image" style="color:#94a3b8"></i> Imaj Boutik <span style="color:#94a3b8;font-weight:400;text-transform:none;font-size:.7rem">(opsyonèl)</span></div>

          <div class="sr-img-pair">
            <div>
              <label class="sr-label" style="margin-bottom:6px">Logo Boutik</label>
              <div class="sr-upload-sm" id="box-logo" onclick="document.getElementById('file-logo').click()">
                <input type="file" id="file-logo" name="store_logo" accept="image/jpeg,image/png,image/webp,image/heic" onchange="srPreviewImg(this,'prev-logo','box-logo','logo')">
                <i class="fas fa-store" style="font-size:1.4rem;color:#94a3b8;display:block;margin-bottom:5px"></i>
                <div style="font-size:.75rem;font-weight:700;color:#64748b">Logo / Profil</div>
                <div style="font-size:.68rem;color:#94a3b8;margin-top:2px">JPG PNG Maks 5Mo</div>
              </div>
              <div id="prev-logo" style="display:none;margin-top:6px;text-align:center"></div>
            </div>
            <div>
              <label class="sr-label" style="margin-bottom:6px">Banyè Magazen</label>
              <div class="sr-upload-sm" id="box-banner" onclick="document.getElementById('file-banner').click()">
                <input type="file" id="file-banner" name="store_banner" accept="image/jpeg,image/png,image/webp,image/heic" onchange="srPreviewImg(this,'prev-banner','box-banner','banner')">
                <i class="fas fa-image" style="font-size:1.4rem;color:#94a3b8;display:block;margin-bottom:5px"></i>
                <div style="font-size:.75rem;font-weight:700;color:#64748b">Cover / Banyè</div>
                <div style="font-size:.68rem;color:#94a3b8;margin-top:2px">JPG PNG Maks 5Mo</div>
              </div>
              <div id="prev-banner" style="display:none;margin-top:6px;text-align:center"></div>
            </div>
          </div>

          <div class="sr-row2">
            <div class="sr-fg" style="margin-bottom:0">
              <label class="sr-label">Imèl kontak</label>
              <input type="email" name="contact_email" class="sr-input"
                     value="<?= htmlspecialchars($_POST['contact_email'] ?? (isLoggedIn() ? currentUser()['email'] : ($_POST['guest_email']??''))) ?>">
            </div>
            <div class="sr-fg" style="margin-bottom:0">
              <label class="sr-label">Telefòn kontak</label>
              <input type="tel" name="contact_phone" class="sr-input"
                     placeholder="Ex: 509-3456-7890"
                     value="<?= htmlspecialchars($_POST['contact_phone']??'') ?>">
            </div>
          </div>
        </div>
        <div class="sr-card-foot">
          <button type="button" class="sr-btn sr-btn-primary" onclick="srNext(1)">
            Kontinye <i class="fas fa-arrow-right"></i>
          </button>
        </div>
      </div>

      <!-- ══════ ETAP 2: LOJISTIK ══════ -->
      <div class="sr-step-panel" id="sp2">
        <div class="sr-card-head">
          <div class="sr-card-title"><i class="fas fa-truck" style="color:#1d4ed8"></i> Lojistik & Livrezon</div>
          <div class="sr-card-sub">Zòn livrezon, metòd, ak orè boutik ou</div>
        </div>
        <div class="sr-card-body">

          <div class="sr-section-hd"><i class="fas fa-map-marker-alt" style="color:#94a3b8"></i> Zòn Livrezon</div>
          <div class="sr-tip"><i class="fas fa-info-circle" style="flex-shrink:0;margin-top:1px"></i> Chwazi tout zòn kote ou ka livre. Ou ka chanje sa pita nan dashboard ou.</div>
          <div class="sr-zone-grid" id="zone-grid">
            <?php foreach ($DELIVERY_ZONES as $zk => $zv):
              $selectedZones = $_POST['delivery_zones'] ?? [];
              $isChecked = in_array($zk, (array)$selectedZones);
            ?>
            <label class="sr-zone-item <?= $isChecked?'checked':'' ?>" id="zone_<?= $zk ?>">
              <input type="checkbox" name="delivery_zones[]" value="<?= $zk ?>" <?= $isChecked?'checked':'' ?>
                     onchange="document.getElementById('zone_<?= $zk ?>').classList.toggle('checked',this.checked)">
              <span><?= $zv ?></span>
            </label>
            <?php endforeach; ?>
          </div>

          <div class="sr-section-hd" style="margin-top:18px"><i class="fas fa-shipping-fast" style="color:#94a3b8"></i> Metòd Livrezon</div>
          <div style="display:flex;flex-direction:column;gap:7px;margin-bottom:14px">
            <?php
              $delivMethods = [
                'livrezon_pa_vande' => '🏠 Livrezon pa vandè (mwen menm)',
                'retrait_magazen'   => '🏪 Retrait nan magazen',
                'sos_coursier'      => '🛵 SOS Coursier',
                'moto_ekspre'       => '🏍️ Moto Ekspre',
                'livrezon_nasyonal' => '📦 Livrezon Nasyonal (transpò)',
              ];
              $selMethods = $_POST['delivery_methods'] ?? [];
            ?>
            <?php foreach ($delivMethods as $mk => $mv): $isM = in_array($mk,(array)$selMethods); ?>
            <label class="sr-zone-item <?= $isM?'checked':'' ?>" id="meth_<?= $mk ?>" style="padding:9px 12px">
              <input type="checkbox" name="delivery_methods[]" value="<?= $mk ?>" <?= $isM?'checked':'' ?>
                     onchange="document.getElementById('meth_<?= $mk ?>').classList.toggle('checked',this.checked)">
              <span><?= $mv ?></span>
            </label>
            <?php endforeach; ?>
          </div>

          <div class="sr-fg">
            <label class="sr-label"><i class="fas fa-undo" style="color:#94a3b8"></i> Politik Retou / Renmèt Lajan <span style="color:#94a3b8;font-weight:400;text-transform:none">(opsyonèl)</span></label>
            <textarea name="return_policy" class="sr-input sr-textarea"
                      placeholder="Ex: Retou posib nan 7 jou si pwodui a gen defo..."><?= htmlspecialchars($_POST['return_policy']??'') ?></textarea>
          </div>

          <div class="sr-fg" style="margin-bottom:0">
            <label class="sr-label"><i class="fas fa-clock" style="color:#94a3b8"></i> Orè Travay / Orè Magazen <span style="color:#94a3b8;font-weight:400;text-transform:none">(opsyonèl)</span></label>
            <input type="text" name="business_hours" class="sr-input"
                   placeholder="Ex: Lendi-Vandredi 8h-18h, Samdi 9h-13h"
                   value="<?= htmlspecialchars($_POST['business_hours']??'') ?>">
          </div>
        </div>
        <div class="sr-card-foot">
          <button type="button" class="sr-btn sr-btn-ghost" onclick="srBack(2)"><i class="fas fa-arrow-left"></i> Retou</button>
          <button type="button" class="sr-btn sr-btn-primary" onclick="srNext(2)">Kontinye <i class="fas fa-arrow-right"></i></button>
        </div>
      </div>

      <!-- ══════ ETAP 3: VIDEO ══════ -->
      <div class="sr-step-panel" id="sp3">
        <div class="sr-card-head">
          <div class="sr-card-title"><i class="fas fa-video" style="color:#1d4ed8"></i> Video Prezantasyon
            <span style="background:#fee2e2;color:#dc2626;font-size:.62rem;font-weight:800;padding:2px 7px;border-radius:20px;border:1px solid #fca5a5">Obligatwa</span>
          </div>
          <div class="sr-card-sub">Anrejistre oswa telechaje yon video kout (maks 3 minit)</div>
        </div>
        <div class="sr-card-body" style="padding:14px 16px">
          <div class="sv-box">
            <div class="sv-tabs">
              <button type="button" class="sv-tab active" id="svt-cam" onclick="svSwTab('cam')">
                <i class="fas fa-video"></i> Kamera
              </button>
              <button type="button" class="sv-tab" id="svt-up" onclick="svSwTab('up')">
                <i class="fas fa-upload"></i> Telechaje
              </button>
            </div>
            <div class="sv-panel active" id="svp-cam">
              <div class="sv-cam-view">
                <div class="sv-cam-ph" id="svCamPh"><i class="fas fa-video-slash"></i><span>Kamera pa aktive</span></div>
                <video id="svCamLive" autoplay muted playsinline></video>
              </div>
              <div class="sv-timer" id="svTimer"><div class="sv-rdot"></div><span id="svTimerTxt">0:00</span><span style="font-size:.68rem;color:rgba(255,255,255,.3);font-weight:400"> / 3:00</span></div>
              <div class="sv-ctrls">
                <button type="button" class="sv-cbtn sv-cbtn-blu" id="svBtnAct" onclick="svActivateCam()"><i class="fas fa-video"></i> Aktive</button>
                <button type="button" class="sv-cbtn sv-cbtn-red" id="svBtnRec" onclick="svStartRec()" disabled><i class="fas fa-circle"></i> Kòmanse</button>
                <button type="button" class="sv-cbtn sv-cbtn-grn" id="svBtnStp" onclick="svStopRec()" disabled><i class="fas fa-stop"></i> Kanpe</button>
              </div>
              <div class="sv-result" id="svResult">
                <div class="sv-result-hd"><i class="fas fa-check-circle"></i> Video anrejistre!</div>
                <video id="svRecPrev" controls></video>
                <button type="button" onclick="svResetRec()" style="margin-top:8px;background:none;border:1px solid rgba(255,255,255,.2);border-radius:6px;padding:4px 12px;font-size:.75rem;cursor:pointer;color:rgba(255,255,255,.5);font-family:inherit"><i class="fas fa-redo"></i> Rekòmanse</button>
              </div>
              <input type="file" name="business_video" id="svVidBlob" accept="video/*" style="display:none">
            </div>
            <div class="sv-panel" id="svp-up">
              <div class="sv-up-box" id="svUpBox" onclick="document.getElementById('svFileVid').click()">
                <input type="file" name="business_video" id="svFileVid"
                       accept="video/mp4,video/quicktime,video/webm,video/avi"
                       onchange="svPreviewVid(this)">
                <i class="fas fa-cloud-upload-alt" style="font-size:2rem;color:rgba(255,255,255,.25);display:block;margin-bottom:8px"></i>
                <div class="sv-up-box-title">Klike pou chwazi video</div>
                <div class="sv-up-box-sub">MP4 · MOV · WEBM · Maks 100 Mo</div>
              </div>
              <div id="svPrevVid" style="display:none;margin-top:10px"></div>
            </div>
          </div>
          <div class="sr-err" id="err-video" style="margin-top:10px"><i class="fas fa-times-circle"></i> Video obligatwa — anrejistre oswa telechaje.</div>
        </div>
        <div class="sr-card-foot">
          <button type="button" class="sr-btn sr-btn-ghost" onclick="srBack(3)"><i class="fas fa-arrow-left"></i> Retou</button>
          <button type="button" class="sr-btn sr-btn-primary" onclick="srNext(3)">Kontinye <i class="fas fa-arrow-right"></i></button>
        </div>
      </div>

      <!-- ══════ ETAP 4: IDANTITE + PATANT ══════ -->
      <div class="sr-step-panel" id="sp4">
        <div class="sr-card-head">
          <div class="sr-card-title"><i class="fas fa-id-card" style="color:#1d4ed8"></i> Idantite & Patant Biznis</div>
          <div class="sr-card-sub">Dokiman idantite opsyonèl — patant afekte frè enskripsyon</div>
        </div>
        <div class="sr-card-body">

          <!-- Dokiman Idantite -->
          <div class="sr-section-hd"><i class="fas fa-id-card" style="color:#94a3b8"></i> Dokiman Idantite <span style="color:#94a3b8;font-weight:400;text-transform:none;font-size:.7rem">(opsyonèl)</span></div>

          <?php foreach ($DOC_TYPES as $code => $info): ?>
          <label class="sr-doc-card <?= $selectedDocType===$code?'sel':'' ?>" id="scard_<?= $code ?>">
            <input type="radio" name="doc_type" value="<?= $code ?>"
                   <?= $selectedDocType===$code?'checked':'' ?>
                   onchange="srShowDoc('<?= $code ?>')">
            <div>
              <div class="sr-doc-card-title"><?= $info['label'] ?></div>
              <div class="sr-doc-card-sub"><?= $info['desc'] ?></div>
            </div>
          </label>
          <?php endforeach; ?>

          <div id="srDocZone" style="<?= empty($selectedDocType)?'display:none':'' ?>;margin-top:4px">
            <?php foreach ($DOC_TYPES as $code => $info): ?>
            <div id="srFields_<?= $code ?>" style="<?= $selectedDocType!==$code?'display:none':'' ?>">
              <label class="sr-label" style="margin-top:4px">
                <i class="fas fa-image" style="color:#1d4ed8"></i> <?= $info['front_label'] ?>
                <span style="color:#94a3b8;font-weight:400;text-transform:none;font-size:.72rem"> — opsyonèl</span>
              </label>
              <div style="font-size:.75rem;color:#94a3b8;margin-bottom:6px"><?= $info['front_hint'] ?></div>
              <div class="sr-upload" id="srbox_<?= $code ?>" onclick="document.getElementById('srfile_<?= $code ?>').click()">
                <input type="file" name="doc_front" accept="image/jpeg,image/png,image/webp,image/heic,application/pdf"
                       id="srfile_<?= $code ?>" onchange="srPreviewDoc(this,'srprev_<?= $code ?>','srbox_<?= $code ?>')">
                <i class="fas fa-camera" style="font-size:1.6rem;color:#94a3b8;display:block;margin-bottom:6px"></i>
                <div style="font-weight:700;font-size:.85rem;color:#475569">Klike pou ajoute foto devan</div>
                <div style="font-size:.72rem;color:#94a3b8;margin-top:3px">JPG · PNG · PDF · Maks 8 Mo</div>
              </div>
              <div id="srprev_<?= $code ?>" style="display:none;margin-top:8px;text-align:center"></div>
            </div>
            <?php endforeach; ?>
          </div>

          <!-- Selfie Anti-Fraude -->
          <div id="srSelfieZone" style="<?= empty($selectedDocType)?'display:none':'' ?>;margin-top:12px">
            <label class="sr-label">
              <i class="fas fa-camera-retro" style="color:#1d4ed8"></i> Selfie ak Dokiman (Anti-Fraude)
              <span style="color:#94a3b8;font-weight:400;text-transform:none;font-size:.72rem"> — opsyonèl</span>
            </label>
            <div style="font-size:.75rem;color:#94a3b8;margin-bottom:6px">Foto ou ap kenbe dokiman idantite ou — akselere verifikasyon</div>
            <div class="sr-upload" id="srbox-selfie" onclick="document.getElementById('srfile-selfie').click()">
              <input type="file" name="doc_selfie" id="srfile-selfie"
                     accept="image/jpeg,image/png,image/webp,image/heic"
                     onchange="srPreviewDoc(this,'srprev-selfie','srbox-selfie')">
              <i class="fas fa-user-circle" style="font-size:1.6rem;color:#94a3b8;display:block;margin-bottom:6px"></i>
              <div style="font-weight:700;font-size:.85rem;color:#475569">Selfie + Dokiman</div>
              <div style="font-size:.72rem;color:#94a3b8;margin-top:3px">JPG · PNG · Maks 8 Mo</div>
            </div>
            <div id="srprev-selfie" style="display:none;margin-top:8px;text-align:center"></div>
          </div>

          <div id="srDocPrompt" style="<?= !empty($selectedDocType)?'display:none':'' ?>;background:#f8fafc;border-radius:9px;padding:16px;text-align:center;color:#94a3b8;font-size:.82rem;margin-top:4px">
            <i class="fas fa-hand-point-up" style="display:block;font-size:1.2rem;margin-bottom:6px"></i>
            Chwazi yon tip dokiman anwo a (oswa sote etap sa)
          </div>

          <!-- ── PATANT BIZNIS ── -->
          <div class="sr-section-hd" style="margin-top:18px"><i class="fas fa-file-invoice" style="color:#94a3b8"></i> Patant / NIF Biznis</div>

          <div class="sr-tip">
            <i class="fas fa-info-circle" style="flex-shrink:0;margin-top:1px"></i>
            <div>Si ou gen <strong>Patant Biznis</strong> oswa <strong>NIF (Nimewo Idantifikasyon Fiskal)</strong>, ou peye sèlman <strong style="color:#16a34a">HTG <?= FEE_WITH_PATENT ?></strong> olye de <strong style="color:#f59e0b">HTG <?= FEE_WITHOUT_PATENT ?></strong>.</div>
          </div>

          <input type="hidden" name="has_patent" id="f-has-patent" value="<?= $hasPatentPost?'yes':'no' ?>">

          <div class="sr-patent-toggle">
            <button type="button" class="sr-patent-btn <?= $hasPatentPost?'sel-yes':'' ?>" id="pb-yes" onclick="srSetPatent(true)">
              <span class="pb-title">✅ Wi, mwen genyen</span>
              <span class="pb-fee">HTG <?= FEE_WITH_PATENT ?></span>
              <span class="pb-sub">Frè redui — patant valid</span>
            </button>
            <button type="button" class="sr-patent-btn <?= !$hasPatentPost?'sel-no':'' ?>" id="pb-no" onclick="srSetPatent(false)">
              <span class="pb-title">❌ Non, pa genyen</span>
              <span class="pb-fee">HTG <?= FEE_WITHOUT_PATENT ?></span>
              <span class="pb-sub">Frè estanda</span>
            </button>
          </div>

          <div class="sr-patent-zone <?= $hasPatentPost?'on':'' ?>" id="patent-zone">
            <div class="sr-fg" style="margin-bottom:0">
              <label class="sr-label">Nimewo Patant / NIF <span style="color:#dc2626">*</span></label>
              <input type="text" name="patent_number" class="sr-input"
                     placeholder="Ex: NIF-12345678 oswa Patant No. 00123"
                     style="font-family:monospace;letter-spacing:1px"
                     value="<?= htmlspecialchars($_POST['patent_number']??'') ?>"
                     oninput="this.classList.toggle('ok',this.value.trim().length>3)">
              <div style="font-size:.72rem;color:#94a3b8;margin-top:4px"><i class="fas fa-info-circle"></i> Admin ap verifye patant ou a. Si li pa valid, frè a ap chanje a HTG <?= FEE_WITHOUT_PATENT ?>.</div>
            </div>
          </div>

        </div>
        <div class="sr-card-foot">
          <button type="button" class="sr-btn sr-btn-ghost" onclick="srBack(4)"><i class="fas fa-arrow-left"></i> Retou</button>
          <button type="button" class="sr-btn sr-btn-primary" onclick="srNext(4)">Kontinye <i class="fas fa-arrow-right"></i></button>
        </div>
      </div>

      <!-- ══════ ETAP 5: PÈMAN ══════ -->
      <div class="sr-step-panel" id="sp5">
        <div class="sr-card-head">
          <div class="sr-card-title"><i class="fas fa-credit-card" style="color:#1d4ed8"></i> Frè Enskripsyon</div>
          <div class="sr-card-sub">Dènye etap — voye pèman an</div>
        </div>
        <div class="sr-card-body">

          <!-- Rezime frè -->
          <div class="sr-fee-summary" id="fee-summary">
            <div class="sr-fee-row">
              <span style="color:#64748b">Estati Patant</span>
              <span id="fs-patent-status" style="font-weight:700">—</span>
            </div>
            <div class="sr-fee-row">
              <span style="color:#64748b">Frè base</span>
              <span style="color:#64748b">HTG <?= FEE_WITHOUT_PATENT ?></span>
            </div>
            <div class="sr-fee-row" id="fs-discount-row" style="display:none">
              <span style="color:#16a34a">Rediksyon patant</span>
              <span style="color:#16a34a;font-weight:700">- HTG <?= FEE_WITHOUT_PATENT - FEE_WITH_PATENT ?></span>
            </div>
            <div class="sr-fee-row">
              <span>💳 Total pou peye</span>
              <span id="fs-total" style="color:#1d4ed8;font-size:1.1rem">HTG —</span>
            </div>
          </div>

          <button type="button" class="sr-pay-btn" id="srpb-natcash" onclick="srSelPay('natcash')">
            <div class="sr-pay-icon" id="srpi-natcash">📱</div>
            <div><div style="font-weight:700;font-size:.88rem;color:#0f172a">NatCash</div><div style="font-size:.75rem;color:#64748b;margin-top:1px">Natcom — transfè mobil</div></div>
            <div class="sr-pay-radio" id="srpr-natcash"></div>
          </button>
          <button type="button" class="sr-pay-btn" id="srpb-moncash" onclick="srSelPay('moncash')">
            <div class="sr-pay-icon" id="srpi-moncash">📲</div>
            <div><div style="font-weight:700;font-size:.88rem;color:#0f172a">MonCash</div><div style="font-size:.75rem;color:#64748b;margin-top:1px">Digicel — transfè mobil</div></div>
            <div class="sr-pay-radio" id="srpr-moncash"></div>
          </button>

          <div class="sr-pay-reveal" id="sr-pay-reveal">
            <div class="sr-pay-num-bar">
              <div>
                <div class="sr-pay-num-lbl" id="sr-pay-lbl">NatCash</div>
                <div class="sr-pay-num-val" id="sr-pay-num">55295371</div>
              </div>
              <button type="button" class="sr-copy-btn" id="sr-copy-btn" onclick="srCopyNum()">
                <i class="fas fa-copy"></i> <span id="sr-copy-lbl">Kopye</span>
              </button>
            </div>
            <div class="sr-pay-fields">
              <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:9px 12px;font-size:.8rem;color:#92400e" id="pay-amount-hint">
                <i class="fas fa-info-circle"></i> Voye <strong id="pay-amount-str">HTG —</strong> bay nimewo anlè a, epi ranpli anba.
              </div>
              <div>
                <label class="sr-label">Nimewo Tranzaksyon <span style="color:#dc2626">*</span></label>
                <input type="text" name="transaction_id" class="sr-input" id="sr-txn"
                       placeholder="Ex: TXN123456789"
                       style="font-family:monospace;letter-spacing:1px"
                       value="<?= htmlspecialchars($_POST['transaction_id'] ?? '') ?>"
                       oninput="this.classList.toggle('ok',this.value.trim().length>3)">
                <div class="sr-err" id="err-txn"><i class="fas fa-times-circle"></i> Nimewo tranzaksyon obligatwa.</div>
              </div>
              <div>
                <label class="sr-label">Screenshot Konfirmasyon <span style="color:#dc2626">*</span></label>
                <div class="sr-upload" id="srbox-fee" onclick="document.getElementById('srfile-fee').click()">
                  <input type="file" name="fee_screenshot" id="srfile-fee"
                         accept="image/jpeg,image/png,image/webp,image/heic"
                         onchange="srPreviewDoc(this,'srprev-fee','srbox-fee')">
                  <i class="fas fa-receipt" style="font-size:1.6rem;color:#94a3b8;display:block;margin-bottom:6px"></i>
                  <div style="font-weight:700;font-size:.85rem;color:#475569">Klike pou ajoute screenshot</div>
                  <div style="font-size:.72rem;color:#94a3b8;margin-top:3px">JPG · PNG · Maks 8 Mo</div>
                </div>
                <div id="srprev-fee" style="display:none;margin-top:8px;text-align:center"></div>
                <div class="sr-err" id="err-fee"><i class="fas fa-times-circle"></i> Screenshot konfirmasyon obligatwa.</div>
              </div>
            </div>
          </div>

          <div class="sr-err" id="err-pay"><i class="fas fa-times-circle"></i> Chwazi yon metòd pèman.</div>

          <div style="margin-top:14px">
            <label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;font-size:.82rem;color:#475569">
              <input type="checkbox" id="sr-terms" style="width:15px;height:15px;margin-top:2px;flex-shrink:0;accent-color:#1d4ed8">
              <span>Mwen konfime enfòmasyon yo <strong>reyèl</strong> epi mwen aksepte kondisyon HorizonStore.</span>
            </label>
            <div class="sr-err" id="err-terms"><i class="fas fa-times-circle"></i> Ou dwe aksepte kondisyon yo.</div>
          </div>
        </div>
        <div class="sr-card-foot">
          <button type="button" class="sr-btn sr-btn-ghost" onclick="srBack(5)"><i class="fas fa-arrow-left"></i> Retou</button>
          <button type="submit" class="sr-btn sr-btn-success" id="sr-submit-btn">
            <i class="fas fa-paper-plane"></i> Voye Demand
          </button>
        </div>
      </div>

    </form>
  </div><!-- .sr-card -->
</div><!-- .sr-inner -->
</div><!-- .sr-page -->

<script>
/* ══════════════════════════════════════════
   CONSTANTS
══════════════════════════════════════════ */
var FEE_WITH_PATENT    = <?= FEE_WITH_PATENT ?>;
var FEE_WITHOUT_PATENT = <?= FEE_WITHOUT_PATENT ?>;
var _hasPatent = <?= $hasPatentPost ? 'true' : 'false' ?>;
var _curStep  = 1;
var STEPS     = 5;
var _activeTab = 'cam';
var _payMethod = null;
var _PAY_NUM   = {natcash:'55295371', moncash:'55295371'};
var _PAY_LBL   = {natcash:'NatCash — Natcom', moncash:'MonCash — Digicel'};
var _isGuest   = <?= $isGuest ? 'true' : 'false' ?>;

/* ── Support Modal ── */
function srOpenSupport(){ document.getElementById('sr-support-modal').classList.add('open'); document.body.style.overflow='hidden'; }
function srCloseSupport(){ document.getElementById('sr-support-modal').classList.remove('open'); document.body.style.overflow=''; }
document.addEventListener('keydown',function(e){ if(e.key==='Escape') srCloseSupport(); });

/* ── Stepper ── */
function srGoStep(n) {
    for (var i = 1; i <= STEPS; i++) {
        document.getElementById('sp' + i).style.display = (i === n) ? 'block' : 'none';
        var st = document.getElementById('st' + i);
        st.classList.remove('active','done');
        if (i < n) st.classList.add('done');
        else if (i === n) st.classList.add('active');
        var circ = st.querySelector('.sr-step-circle');
        circ.innerHTML = (i < n) ? '<i class="fas fa-check" style="font-size:.65rem"></i>' : i;
    }
    _curStep = n;
    document.getElementById('sr-prog').style.width = (n / STEPS * 100) + '%';
    if (n === 5) srUpdateFeeSummary();
    window.scrollTo({top: 0, behavior: 'smooth'});
}

function srNext(from) {
    if (from === 1) {
        if (_isGuest) {
            var name=document.getElementById('f-gname'), email=document.getElementById('f-gemail'), pwd=document.getElementById('f-gpwd');
            var errTxt=document.getElementById('err-guest-txt');
            if (!name.value.trim()) { errTxt.textContent='Non konplè obligatwa.'; srShowErr('err-guest'); name.focus(); return; }
            if (!email.value.trim() || !email.value.includes('@')) { errTxt.textContent='Imèl valid obligatwa.'; srShowErr('err-guest'); email.focus(); return; }
            if (pwd.value.length < 6) { errTxt.textContent='Modpas dwe gen omwen 6 karaktè.'; srShowErr('err-guest'); pwd.focus(); return; }
            srHideErr('err-guest');
        }
        var store = document.getElementById('f-store');
        if (!store.value.trim()) { srShowErr('err-store'); store.focus(); return; }
        var cat = document.getElementById('f-category');
        if (!cat.value) { srShowErr('err-cat'); cat.focus(); return; }
        srHideErr('err-store'); srHideErr('err-cat');
        srGoStep(2);
    } else if (from === 2) {
        srGoStep(3);
    } else if (from === 3) {
        if (!svVideoReady()) { srShowErr('err-video'); return; }
        srHideErr('err-video');
        srGoStep(4);
    } else if (from === 4) {
        srGoStep(5);
    }
}

function srBack(from) {
    if (from > 1) { if (from === 4) svStopCam(); srGoStep(from - 1); }
}

function srShowErr(id) {
    var el = document.getElementById(id);
    if (el) { el.classList.add('show'); setTimeout(function(){ el.classList.remove('show'); }, 4500); }
}
function srHideErr(id) { var el = document.getElementById(id); if (el) el.classList.remove('show'); }
function srValidInput(inp) { inp.classList.toggle('ok', inp.value.trim().length > 0); }

function srCheckPwd(inp) {
    var v=inp.value, el=document.getElementById('pwd-strength');
    if (!v) { el.style.display='none'; return; }
    el.style.display='block';
    var score=0;
    if (v.length>=6) score++; if (v.length>=10) score++;
    if (/[A-Z]/.test(v)) score++; if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    var lvls=[{t:'Twò kout',c:'#dc2626'},{t:'Fèb',c:'#ea580c'},{t:'Mwayen',c:'#ca8a04'},{t:'Bon',c:'#16a34a'},{t:'Ekselan',c:'#15803d'}];
    var l=lvls[Math.min(score,lvls.length-1)];
    el.textContent='● Fòs modpas: '+l.t; el.style.color=l.c;
    inp.classList.toggle('ok',score>=2);
}
function srTogglePwd() {
    var inp=document.getElementById('f-gpwd'), eye=document.getElementById('pwd-eye');
    if (inp.type==='password') { inp.type='text'; eye.className='fas fa-eye-slash'; }
    else { inp.type='password'; eye.className='fas fa-eye'; }
}

/* ── Patent ── */
function srSetPatent(hasIt) {
    _hasPatent = hasIt;
    document.getElementById('f-has-patent').value = hasIt ? 'yes' : 'no';
    document.getElementById('pb-yes').className = 'sr-patent-btn' + (hasIt ? ' sel-yes' : '');
    document.getElementById('pb-no').className  = 'sr-patent-btn' + (!hasIt ? ' sel-no' : '');
    var zone = document.getElementById('patent-zone');
    zone.classList.toggle('on', hasIt);
    if (_payMethod) srUpdatePayReveal();
    srUpdateFeeSummary();
}

function srUpdateFeeSummary() {
    var fee = _hasPatent ? FEE_WITH_PATENT : FEE_WITHOUT_PATENT;
    var patEl  = document.getElementById('fs-patent-status');
    var discEl = document.getElementById('fs-discount-row');
    var totEl  = document.getElementById('fs-total');
    var amtEl  = document.getElementById('pay-amount-str');
    var amtHint= document.getElementById('pay-amount-hint');
    if (_hasPatent) {
        patEl.innerHTML = '<span style="color:#16a34a">✅ Gen Patant Biznis</span>';
        discEl.style.display = 'flex';
        totEl.innerHTML = '<span style="color:#16a34a">HTG ' + FEE_WITH_PATENT + '</span>';
    } else {
        patEl.innerHTML = '<span style="color:#f59e0b">❌ Pa gen Patant</span>';
        discEl.style.display = 'none';
        totEl.innerHTML = '<span style="color:#1d4ed8">HTG ' + FEE_WITHOUT_PATENT + '</span>';
    }
    if (amtEl) amtEl.textContent = 'HTG ' + fee;
}

/* ── Docs ── */
function srShowDoc(code) {
    document.querySelectorAll('[id^="srFields_"]').forEach(function(el){ el.style.display='none'; });
    document.querySelectorAll('.sr-doc-card').forEach(function(c){ c.classList.remove('sel'); });
    var f=document.getElementById('srFields_'+code); if(f) f.style.display='block';
    var c=document.getElementById('scard_'+code); if(c) c.classList.add('sel');
    document.getElementById('srDocZone').style.display='block';
    document.getElementById('srDocPrompt').style.display='none';
    document.getElementById('srSelfieZone').style.display='block';
}

function srPreviewDoc(input, prevId, boxId) {
    var file=input.files[0]; if (!file) return;
    document.getElementById(boxId).classList.add('ok');
    var prev=document.getElementById(prevId); prev.style.display='block';
    if (file.type==='application/pdf') {
        prev.innerHTML='<div style="background:#fef2f2;border-radius:7px;padding:10px 12px;display:flex;align-items:center;gap:8px"><i class="fas fa-file-pdf" style="font-size:1.5rem;color:#dc2626"></i><div><div style="font-weight:700;font-size:.82rem">'+file.name+'</div><div style="font-size:.72rem;color:#16a34a;margin-top:2px">✓ PDF chwazi</div></div></div>';
        return;
    }
    var r=new FileReader();
    r.onload=function(e){ prev.innerHTML='<div style="position:relative;display:inline-block"><img src="'+e.target.result+'" style="max-height:120px;border-radius:7px;border:2px solid #1d4ed8;max-width:100%"><button type="button" onclick="srClearDoc(\''+input.id+'\',\''+prevId+'\',\''+boxId+'\')" style="position:absolute;top:-7px;right:-7px;background:#dc2626;color:#fff;border:none;border-radius:50%;width:20px;height:20px;cursor:pointer;font-size:.7rem">✕</button></div>'; };
    r.readAsDataURL(file);
}
function srClearDoc(iid,pid,bid){ document.getElementById(iid).value=''; document.getElementById(pid).style.display='none'; document.getElementById(bid).classList.remove('ok'); }

/* ── Image preview (logo/banner) ── */
function srPreviewImg(input, prevId, boxId, type) {
    var file=input.files[0]; if (!file) return;
    document.getElementById(boxId).classList.add('ok');
    var prev=document.getElementById(prevId); prev.style.display='block';
    var r=new FileReader();
    r.onload=function(e){
        var shape = (type==='logo') ? 'border-radius:50%;width:70px;height:70px;object-fit:cover' : 'width:100%;max-height:70px;object-fit:cover;border-radius:7px';
        prev.innerHTML='<div style="position:relative;display:inline-block;width:'+(type==='logo'?'auto':'100%')+'"><img src="'+e.target.result+'" style="'+shape+';border:2px solid #1d4ed8"><button type="button" onclick="srClearImg(\''+input.id+'\',\''+prevId+'\',\''+boxId+'\')" style="position:absolute;top:-6px;right:-6px;background:#dc2626;color:#fff;border:none;border-radius:50%;width:18px;height:18px;cursor:pointer;font-size:.65rem">✕</button></div>';
    };
    r.readAsDataURL(file);
}
function srClearImg(iid,pid,bid){ document.getElementById(iid).value=''; document.getElementById(pid).style.display='none'; document.getElementById(bid).classList.remove('ok'); }

/* ── Pay ── */
function srSelPay(m) {
    _payMethod = m;
    ['natcash','moncash'].forEach(function(k){
        var btn=document.getElementById('srpb-'+k), icon=document.getElementById('srpi-'+k), act=(k===m);
        btn.classList.toggle('sel',act);
        icon.style.background = act ? '#1d4ed8' : '';
    });
    srUpdatePayReveal();
    srHideErr('err-pay');
}
function srUpdatePayReveal() {
    if (!_payMethod) return;
    document.getElementById('sr-pay-lbl').textContent = _PAY_LBL[_payMethod];
    document.getElementById('sr-pay-num').textContent = _PAY_NUM[_payMethod];
    var fee = _hasPatent ? FEE_WITH_PATENT : FEE_WITHOUT_PATENT;
    var amtEl = document.getElementById('pay-amount-str');
    if (amtEl) amtEl.textContent = 'HTG ' + fee;
    document.getElementById('sr-pay-reveal').classList.add('on');
    document.getElementById('sr-copy-lbl').textContent='Kopye';
}
function srCopyNum() {
    if (!_payMethod) return;
    navigator.clipboard && navigator.clipboard.writeText(_PAY_NUM[_payMethod]).then(function(){
        var l=document.getElementById('sr-copy-lbl'), b=document.getElementById('sr-copy-btn');
        l.textContent='✓ Kopye!'; b.style.background='#16a34a'; b.style.borderColor='#16a34a'; b.style.color='#fff';
        setTimeout(function(){ l.textContent='Kopye'; b.style.background=''; b.style.borderColor=''; b.style.color=''; },1800);
    });
}

/* ── Submit ── */
function srSubmit() {
    var ok=true;
    if (!_payMethod) { srShowErr('err-pay'); ok=false; }
    var txn=document.getElementById('sr-txn');
    if (!txn||txn.value.trim().length<3) { srShowErr('err-txn'); if(txn) txn.focus(); ok=false; }
    var fee=document.getElementById('srfile-fee');
    if (!fee||!fee.files.length) { srShowErr('err-fee'); ok=false; }
    var terms=document.getElementById('sr-terms');
    if (!terms||!terms.checked) { srShowErr('err-terms'); ok=false; }
    if (!ok) return false;
    if (_activeTab==='cam') document.getElementById('svFileVid').disabled=true;
    else document.getElementById('svVidBlob').disabled=true;
    var btn=document.getElementById('sr-submit-btn');
    btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> Kap voye...';
    return true;
}

/* ── Video tabs ── */
function svSwTab(t) {
    _activeTab=t;
    ['cam','up'].forEach(function(k){
        document.getElementById('svt-'+k).classList.toggle('active',k===t);
        document.getElementById('svp-'+k).classList.toggle('active',k===t);
    });
    if (t!=='cam') svStopCam();
    srHideErr('err-video');
}
function svVideoReady() {
    if (_activeTab==='cam') { var b=document.getElementById('svVidBlob'); return b.files&&b.files.length>0; }
    else { var f=document.getElementById('svFileVid'); return f.files&&f.files.length>0; }
}
function svPreviewVid(input) {
    var file=input.files[0]; if(!file) return;
    document.getElementById('svUpBox').classList.add('ok');
    var prev=document.getElementById('svPrevVid'); prev.style.display='block';
    var url=URL.createObjectURL(file);
    prev.innerHTML='<video src="'+url+'" controls style="width:100%;border-radius:7px;background:#000"></video>'
        +'<button type="button" onclick="svClearVid()" style="margin-top:6px;background:none;border:1px solid rgba(255,255,255,.15);border-radius:6px;padding:4px 10px;font-size:.72rem;cursor:pointer;color:rgba(255,255,255,.4);font-family:inherit">✕ Retire</button>';
    srHideErr('err-video');
}
function svClearVid(){ document.getElementById('svFileVid').value=''; document.getElementById('svPrevVid').style.display='none'; document.getElementById('svPrevVid').innerHTML=''; document.getElementById('svUpBox').classList.remove('ok'); }

var _svStream=null,_svRec=null,_svChunks=[],_svTimer=null,_svSecs=0;
function svActivateCam(){
    if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){alert('Navigatè ou pa sipòte kamera.');return;}
    navigator.mediaDevices.getUserMedia({video:true,audio:true})
        .then(function(stream){ _svStream=stream; var v=document.getElementById('svCamLive'); v.srcObject=stream; v.style.display='block'; document.getElementById('svCamPh').style.display='none'; document.getElementById('svBtnAct').disabled=true; document.getElementById('svBtnRec').disabled=false; })
        .catch(function(err){alert('Pa ka aksede kamera:\n'+err.message);});
}
function svStartRec(){
    if(!_svStream)return; _svChunks=[];_svSecs=0;
    var opts={};
    if(MediaRecorder.isTypeSupported('video/webm;codecs=vp9'))opts.mimeType='video/webm;codecs=vp9';
    else if(MediaRecorder.isTypeSupported('video/webm'))opts.mimeType='video/webm';
    _svRec=new MediaRecorder(_svStream,opts);
    _svRec.ondataavailable=function(e){if(e.data.size>0)_svChunks.push(e.data);};
    _svRec.onstop=svFinishRec; _svRec.start(1000);
    document.getElementById('svBtnRec').disabled=true; document.getElementById('svBtnStp').disabled=false;
    document.getElementById('svTimer').classList.add('on');
    _svTimer=setInterval(function(){ _svSecs++; var m=Math.floor(_svSecs/60),s=_svSecs%60; document.getElementById('svTimerTxt').textContent=m+':'+(s<10?'0':'')+s; if(_svSecs>=180)svStopRec(); },1000);
}
function svStopRec(){ if(_svRec&&_svRec.state!=='inactive')_svRec.stop(); clearInterval(_svTimer); document.getElementById('svBtnStp').disabled=true; document.getElementById('svTimer').classList.remove('on'); }
function svFinishRec(){
    var mime=(_svChunks[0]&&_svChunks[0].type)?_svChunks[0].type:'video/webm';
    var ext=mime.includes('mp4')?'mp4':'webm';
    var blob=new Blob(_svChunks,{type:mime});
    var file=new File([blob],'business_video.'+ext,{type:mime});
    var dt=new DataTransfer(); dt.items.add(file);
    document.getElementById('svVidBlob').files=dt.files;
    var url=URL.createObjectURL(blob);
    document.getElementById('svResult').style.display='block';
    document.getElementById('svRecPrev').src=url;
    document.getElementById('svCamLive').style.display='none';
    srHideErr('err-video');
}
function svResetRec(){
    document.getElementById('svResult').style.display='none'; document.getElementById('svVidBlob').value=''; _svChunks=[];
    if(_svStream){document.getElementById('svCamLive').style.display='block';document.getElementById('svBtnRec').disabled=false;}
    else{document.getElementById('svCamPh').style.display='flex';document.getElementById('svBtnAct').disabled=false;document.getElementById('svBtnRec').disabled=true;}
}
function svStopCam(){ if(_svStream){_svStream.getTracks().forEach(function(t){t.stop();});_svStream=null;} if(_svRec&&_svRec.state!=='inactive')_svRec.stop(); clearInterval(_svTimer); }
window.addEventListener('beforeunload',svStopCam);

/* ── Init ── */
document.addEventListener('DOMContentLoaded', function() {
    srSetPatent(_hasPatent);
    srUpdateFeeSummary();
<?php if (!empty($errors)): ?>
    (function(){
        var stMap={'Non magazen':1,'kategori':1,'Non konplè':1,'Imèl':1,'Modpas':1,'Video':3,'dokiman':4,'tranzaksyon':5,'screenshot':5,'pèman':5};
        var goTo=5;
        var errs=<?= json_encode($errors) ?>;
        errs.forEach(function(e){
            Object.keys(stMap).forEach(function(k){ if(e.toLowerCase().indexOf(k.toLowerCase())>=0) goTo=Math.min(goTo,stMap[k]); });
        });
        srGoStep(goTo);
    })();
<?php else: ?>
    srGoStep(1);
<?php endif; ?>
});
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>