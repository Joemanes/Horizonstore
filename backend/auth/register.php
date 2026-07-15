<?php
session_start();
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/mailer.php';
$pdo = getDB();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$error   = '';
$success = '';

// ─── Handle AJAX / POST submissions ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Step 4 – final submit
    if ($action === 'register') {
        $nom       = trim($_POST['nom']       ?? '');
        $prenom    = trim($_POST['prenom']    ?? '');
        $dob       = trim($_POST['dob']       ?? '');
        $sexe      = trim($_POST['sexe']      ?? '');
        $phone     = trim($_POST['phone']     ?? '');
        $pays      = trim($_POST['pays']      ?? '');
        $email     = strtolower(trim($_POST['email'] ?? ''));
        $password  = $_POST['password']       ?? '';
        $password2 = $_POST['password2']      ?? '';
        $code_sent = $_SESSION['verify_code'] ?? '';
        $code_user = trim($_POST['code']      ?? '');
        $refCode   = trim($_POST['ref']       ?? '');

        // Validation
        if (!$nom || !$prenom || !$dob || !$sexe || !$phone || !$email || !$password) {
            echo json_encode(['status' => 'error', 'message' => 'Ranpli tout chan obligatwa yo.']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Imel la pa valid.']);
            exit;
        }
        if (strlen($password) < 8) {
            echo json_encode(['status' => 'error', 'message' => 'Modpas dwe gen omwen 8 karaktè.']);
            exit;
        }
        if ($password !== $password2) {
            echo json_encode(['status' => 'error', 'message' => 'Modpas yo pa menm.']);
            exit;
        }
        if (!$code_sent || $code_user !== $code_sent) {
            echo json_encode(['status' => 'error', 'message' => 'Kòd verifikasyon an pa kòrèk.']);
            exit;
        }

        // Check duplicate email
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'Imel sa a deja itilize.']);
            exit;
        }

        // Rezoud referans lan (si moun nan vini ak yon lyen referans)
        $referrerId = null;
        if ($refCode !== '') {
            $refStmt = $pdo->prepare('SELECT id, name FROM users WHERE referral_code = ? LIMIT 1');
            $refStmt->execute([$refCode]);
            $refRow = $refStmt->fetch();
            if ($refRow) $referrerId = $refRow['id'];
        }

        // Jenere yon kòd referans pou nouvo itilizatè a
        do {
            $newReferralCode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $chkRef = $pdo->prepare('SELECT id FROM users WHERE referral_code = ? LIMIT 1');
            $chkRef->execute([$newReferralCode]);
        } while ($chkRef->fetch());

        // Insert
        $hash   = password_hash($password, PASSWORD_BCRYPT);
        $userId = uuid();
        $stmt = $pdo->prepare(
            'INSERT INTO users (id, name, prenom, date_naissance, sexe, telephone, pays, email, password, referral_code, referred_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$userId, $nom, $prenom, $dob, $sexe, $phone, $pays, $email, $hash, $newReferralCode, $referrerId]);

        // Bay moun ki envite a 10 pwen fidèlite (10 pwen x 10 moun = 100 pwen)
        if ($referrerId) {
            require_once __DIR__ . '/../helpers/functions.php';
            awardLoyaltyPoints(
                $referrerId, 10,
                '👥 Referans: ' . $prenom . ' ' . $nom . ' rejwenn HorizonStore',
                'refjoin_' . $userId
            );
        }


        // Auto-login
        $_SESSION['user_id']   = $userId;
        $_SESSION['user_role'] = 'CUSTOMER';
        $_SESSION['user_name'] = $prenom . ' ' . $nom;
        unset($_SESSION['verify_code']);

        echo json_encode(['status' => 'success', 'redirect' => SITE_URL . '/index.php']);
        exit;
    }

    // Send verification code (email or SMS)
    if ($action === 'send_code') {
        $method = $_POST['method'] ?? 'email';
        $email  = strtolower(trim($_POST['email'] ?? ''));
        $phone  = trim($_POST['phone'] ?? '');
        $code   = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['verify_code'] = $code;

        if ($method === 'email') {
            // ── PHPMailer (already required via composer in your project) ──
            // Replace with your SMTP config
            $sent = sendVerificationEmail($email, $code);
        } else {
            // ── SMS via Digicel/Natcom API or Twilio ──
            $sent = sendVerificationSMS($phone, $code);
        }

        echo json_encode(['status' => $sent ? 'ok' : 'error']);
        exit;
    }
}

// ─── Helper stubs (replace with your real implementations) ─────────────────
function sendVerificationEmail(string $email, string $code): bool
{
    $name = explode('@', $email)[0];
    return sendOtpEmail($email, $name, $code);
}

function sendVerificationSMS(string $phone, string $code): bool
{
    // TODO: call your SMS gateway API here
    return true; // remove after wiring up SMS
}
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kreye Kont – HorizonStore</title>
<link rel="stylesheet" href="/assets/css/style.css">
<style>
/* ── Register page overrides ── */
.hs-register-page {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1rem;
    background: var(--bg-dark, #0f0f0f);
    position: relative;
    overflow: hidden;
}
.hs-register-page::before {
    content: '';
    position: absolute;
    inset: -20px;
    background-size: cover;
    background-position: center;
    filter: saturate(1.05) brightness(.8);
    animation: hs-reg-kenburns 22s ease-in-out infinite alternate;
    z-index: 0;
}
.hs-register-page::after {
    content: '';
    position: absolute;
    inset: 0;
    background:
        radial-gradient(ellipse at center, rgba(10,14,24,.35) 0%, rgba(8,11,20,.78) 100%),
        linear-gradient(180deg, rgba(9,13,22,.55) 0%, rgba(9,13,22,.85) 100%);
    z-index: 1;
}
@keyframes hs-reg-kenburns {
    0%   { transform: scale(1) translate(0, 0); }
    100% { transform: scale(1.12) translate(-1%, -1%); }
}
@media (prefers-reduced-motion: reduce) {
    .hs-register-page::before { animation: none; }
}
.hs-register-card {
    width: 100%;
    max-width: 480px;
    background: linear-gradient(160deg, #e2c471 0%, #c9a84c 45%, #9c7a2e 100%);
    border: none;
    border-radius: 22px;
    padding: 2.2rem 2rem;
    position: relative;
    z-index: 2;
    box-shadow: 0 24px 60px rgba(0,0,0,.45);
    animation: hs-card-in .55s ease-out;
}
@keyframes hs-card-in {
    from { opacity: 0; transform: translateY(14px) scale(.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
.hs-register-close {
    position: absolute;
    top: 16px; right: 16px;
    width: 30px; height: 30px;
    display: flex; align-items: center; justify-content: center;
    background: rgba(255,255,255,.22);
    border: none; border-radius: 50%;
    font-size: 1rem; color: #fff;
    cursor: pointer; line-height: 1;
    text-decoration: none;
    transition: background .2s;
}
.hs-register-close:hover { background: rgba(255,255,255,.4); }
.hs-register-header {
    text-align: center;
    margin-bottom: 1.5rem;
}
.hs-register-header .logo {
    font-size: 1.5rem;
    font-weight: 800;
    color: #fff;
    letter-spacing: 1px;
    margin-bottom: 4px;
    text-transform: uppercase;
    text-shadow: 0 2px 8px rgba(0,0,0,.15);
}
.hs-register-header p {
    font-size: 14px;
    color: rgba(255,255,255,.9);
}

/* ── Steps (no visible indicators) ── */
.hs-step { display: none; }
.hs-step.active { display: block; }

.hs-step-title {
    font-size: 18px;
    font-weight: 700;
    color: #fff;
    margin-bottom: 4px;
}
.hs-step-sub {
    font-size: 13px;
    color: rgba(255,255,255,.85);
    margin-bottom: 1.5rem;
}

/* ── Form fields ── */
.hs-field-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 14px;
}
.hs-field-row.single { grid-template-columns: 1fr; }
.hs-field-group { display: flex; flex-direction: column; gap: 5px; }

.hs-field-group label {
    font-size: 12px;
    font-weight: 700;
    color: rgba(255,255,255,.85);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.hs-field-group input,
.hs-field-group select {
    height: 46px;
    padding: 0 16px;
    border: none;
    border-radius: 30px;
    font-size: 14px;
    color: #1a1a1a;
    background: #fff;
    outline: none;
    transition: box-shadow 0.2s;
    width: 100%;
    box-sizing: border-box;
    box-shadow: 0 2px 6px rgba(0,0,0,.08);
}
.hs-field-group input:focus,
.hs-field-group select:focus {
    box-shadow: 0 0 0 3px rgba(255,255,255,.55);
}
.hs-field-group input::placeholder { color: #999; }

/* Phone row */
.hs-phone-row { display: flex; gap: 8px; }
.hs-phone-row select { width: 130px; flex-shrink: 0; }
.hs-phone-row input  { flex: 1; }

/* Password toggle */
.hs-pw-wrap { position: relative; }
.hs-pw-wrap input { padding-right: 44px; }
.hs-pw-toggle {
    position: absolute;
    right: 16px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    cursor: pointer;
    color: #9c7a2e;
    font-size: 18px;
    padding: 0;
    line-height: 1;
}

/* Password strength */
.hs-pw-strength { height: 4px; border-radius: 2px; margin-top: 6px; background: rgba(255,255,255,.25); overflow: hidden; }
.hs-pw-bar      { height: 100%; width: 0%; border-radius: 2px; transition: width .3s, background .3s; }
.hs-pw-hint     { font-size: 11px; margin-top: 4px; min-height: 14px; color: rgba(255,255,255,.85); }

/* ── Verification ── */
.hs-method-tabs { display: flex; gap: 8px; margin-bottom: 1rem; }
.hs-method-tab {
    flex: 1;
    height: 42px;
    border-radius: 30px;
    border: none;
    background: rgba(255,255,255,.2);
    font-size: 13px;
    color: rgba(255,255,255,.9);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all .2s;
}
.hs-method-tab.active {
    background: #fff;
    color: #12203a;
    font-weight: 700;
}
.hs-method-hint {
    font-size: 13px;
    color: rgba(255,255,255,.85);
    text-align: center;
    margin-bottom: 1.25rem;
}
.hs-method-hint strong { color: #fff; }

.hs-code-inputs { display: flex; gap: 8px; justify-content: center; margin: 0 0 6px; }
.hs-code-inputs input {
    width: 48px;
    height: 56px;
    text-align: center;
    font-size: 22px;
    font-weight: 700;
    letter-spacing: 2px;
    border-radius: 12px;
    border: none;
    background: #fff;
    color: #1a1a1a;
    padding: 0;
    outline: none;
    transition: box-shadow .2s;
    box-sizing: border-box;
    box-shadow: 0 2px 6px rgba(0,0,0,.08);
}
.hs-code-inputs input:focus { box-shadow: 0 0 0 3px rgba(255,255,255,.55); }
.hs-resend {
    text-align: center;
    font-size: 13px;
    color: rgba(255,255,255,.85);
    margin-bottom: 1.25rem;
}
.hs-resend span { color: #fff; font-weight: 700; cursor: pointer; }
.hs-resend span:hover { text-decoration: underline; }

/* ── Actions ── */
.hs-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 1.5rem;
    gap: 10px;
}
.hs-btn-next {
    background: #12203a;
    color: #fff;
    border: none;
    border-radius: 30px;
    height: 46px;
    padding: 0 28px;
    font-size: 14px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .4px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: background .2s, transform .1s;
    margin-left: auto;
    box-shadow: 0 8px 22px rgba(0,0,0,.25);
}
.hs-btn-next:hover   { background: #1a2f52; transform: translateY(-1px); }
.hs-btn-next:active  { transform: scale(0.98); }
.hs-btn-back {
    background: rgba(255,255,255,.18);
    border: none;
    border-radius: 30px;
    height: 46px;
    padding: 0 22px;
    font-size: 14px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .4px;
    color: #fff;
    cursor: pointer;
    transition: background .2s;
}
.hs-btn-back:hover { background: rgba(255,255,255,.3); }

/* ── Alert ── */
.hs-alert {
    padding: 10px 14px;
    border-radius: 10px;
    font-size: 13px;
    margin-bottom: 1rem;
    display: none;
    background: rgba(255,255,255,.92);
}
.hs-alert.error   { color: #b91c1c; }
.hs-alert.success { color: #157a3a; }

/* ── Success screen ── */
.hs-success-screen { text-align: center; padding: 1rem 0; }
.hs-success-screen .hs-check-icon { font-size: 60px; margin-bottom: 1rem; }
.hs-success-screen h3 { font-size: 20px; color: #fff; margin-bottom: 8px; }
.hs-success-screen p  { font-size: 14px; color: rgba(255,255,255,.85); margin-bottom: 1.5rem; }

/* Login link */
.hs-login-link {
    text-align: center;
    font-size: 13px;
    color: rgba(255,255,255,.85);
    margin-top: 1.5rem;
}
.hs-login-link a { color: #fff; font-weight: 700; text-decoration: underline; }
.hs-login-link a:hover { text-decoration: none; }

/* ── Responsive ── */
@media (max-width: 480px) {
    .hs-field-row { grid-template-columns: 1fr; }
    .hs-register-card { padding: 2.4rem 1.2rem 1.5rem; border-radius: 14px; }
    .hs-code-inputs input { width: 40px; height: 48px; font-size: 18px; }
}
</style>
<?php
// Itilize menm imaj "Pub" (baner) ki afiche sou paj akèy la kòm background
// paj Kreye Kont la, olye de yon koulè nwa fiks.
try {
    $regBanners = $pdo->query("
        SELECT image_url FROM banners
        WHERE is_active = 1 AND media_type = 'image'
        ORDER BY position ASC, created_at DESC
        LIMIT 5
    ")->fetchAll(\PDO::FETCH_COLUMN);
} catch (\Exception $e) {
    $regBanners = [];
}
if (!empty($regBanners)) {
    $regBgUrl = htmlspecialchars($regBanners[array_rand($regBanners)]);
    echo '<style>
        .hs-register-page::before {
            background-image: url("' . $regBgUrl . '") !important;
        }
    </style>';
}
?>
</head>
<body>
<?php include __DIR__ . '/../../frontend/components/header.php'; ?>
<div class="hs-register-page">
  <div class="hs-register-card">

    <a href="<?= SITE_URL ?>/" class="hs-register-close" title="<?= t('close') ?>">✕</a>

    <!-- Header -->
    <div class="hs-register-header">
      <div class="logo">HorizonStore</div>
      <p><?= t('reg_tagline') ?></p>
    </div>

    <!-- Alert zone -->
    <div class="hs-alert" id="hsAlert"></div>

    <!-- ══ STEP 1: Idantite ══ -->
    <div class="hs-step active" id="step1">
      <div class="hs-step-title"><?= t('reg_step1_title') ?></div>

      <div class="hs-field-row">
        <div class="hs-field-group">
          <label><?= t('reg_lastname') ?> <span style="color:#ffffff">*</span></label>
          <input type="text" id="reg_nom" placeholder="Brenevil" autocomplete="family-name" />
        </div>
        <div class="hs-field-group">
          <label><?= t('reg_firstname') ?> <span style="color:#ffffff">*</span></label>
          <input type="text" id="reg_prenom" placeholder="Limanes" autocomplete="given-name" />
        </div>
      </div>
      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('reg_dob') ?> <span style="color:#ffffff">*</span></label>
          <input type="date" id="reg_dob" />
        </div>
      </div>

      <div class="hs-actions">
        <button class="hs-btn-next" onclick="goStep(2)"><?= t('reg_next') ?></button>
      </div>
    </div>

    <!-- ══ STEP 2: Pwofil ══ -->
    <div class="hs-step" id="step2">
      <div class="hs-step-title"><?= t('reg_step2_title') ?></div>
      <div class="hs-step-sub"><?= t('reg_step2_sub') ?></div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('reg_gender') ?> <span style="color:#ffffff">*</span></label>
          <select id="reg_sexe">
            <option value=""><?= t('reg_gender_placeholder') ?></option>
            <option value="Gason"><?= t('reg_gender_male') ?></option>
            <option value="Fi"><?= t('reg_gender_female') ?></option>
            <option value="Lòt"><?= t('reg_gender_other') ?></option>
          </select>
        </div>
      </div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('reg_phone') ?> <span style="color:#ffffff">*</span></label>
          <div class="hs-phone-row">
            <select id="reg_dialcode">
              <option value="+509">🇭🇹 +509</option>
              <option value="+1">🇺🇸 +1</option>
              <option value="+33">🇫🇷 +33</option>
              <option value="+1-CA">🇨🇦 +1</option>
            </select>
            <input type="tel" id="reg_phone" placeholder="3xxx xxxx" autocomplete="tel-national" />
          </div>
        </div>
      </div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('reg_country_birth') ?></label>
          <select id="reg_pays">
            <option value=""><?= t('reg_country_placeholder') ?></option>
            <optgroup label="⭐ Popilè">
              <option value="Haïti">Haïti</option>
              <option value="États-Unis">États-Unis</option>
              <option value="République Dominicaine">République Dominicaine</option>
              <option value="France">France</option>
              <option value="Canada">Canada</option>
            </optgroup>
            <optgroup label="🌍 Tout Peyi">
            <option value="Afghanistan">Afghanistan</option>
            <option value="Afrique du Sud">Afrique du Sud</option>
            <option value="Albanie">Albanie</option>
            <option value="Algérie">Algérie</option>
            <option value="Allemagne">Allemagne</option>
            <option value="Andorre">Andorre</option>
            <option value="Angola">Angola</option>
            <option value="Antigua-et-Barbuda">Antigua-et-Barbuda</option>
            <option value="Arabie Saoudite">Arabie Saoudite</option>
            <option value="Argentine">Argentine</option>
            <option value="Arménie">Arménie</option>
            <option value="Australie">Australie</option>
            <option value="Autriche">Autriche</option>
            <option value="Azerbaïdjan">Azerbaïdjan</option>
            <option value="Bahamas">Bahamas</option>
            <option value="Bahreïn">Bahreïn</option>
            <option value="Bangladesh">Bangladesh</option>
            <option value="Barbade">Barbade</option>
            <option value="Belgique">Belgique</option>
            <option value="Belize">Belize</option>
            <option value="Bhoutan">Bhoutan</option>
            <option value="Birmanie">Birmanie</option>
            <option value="Biélorussie">Biélorussie</option>
            <option value="Bolivie">Bolivie</option>
            <option value="Bosnie-Herzégovine">Bosnie-Herzégovine</option>
            <option value="Botswana">Botswana</option>
            <option value="Brunei">Brunei</option>
            <option value="Brésil">Brésil</option>
            <option value="Bulgarie">Bulgarie</option>
            <option value="Burkina Faso">Burkina Faso</option>
            <option value="Burundi">Burundi</option>
            <option value="Bénin">Bénin</option>
            <option value="Cambodge">Cambodge</option>
            <option value="Cameroun">Cameroun</option>
            <option value="Cap-Vert">Cap-Vert</option>
            <option value="Chili">Chili</option>
            <option value="Chine">Chine</option>
            <option value="Chypre">Chypre</option>
            <option value="Colombie">Colombie</option>
            <option value="Comores">Comores</option>
            <option value="Congo-Brazzaville">Congo-Brazzaville</option>
            <option value="Congo-Kinshasa">Congo-Kinshasa</option>
            <option value="Corée du Nord">Corée du Nord</option>
            <option value="Corée du Sud">Corée du Sud</option>
            <option value="Costa Rica">Costa Rica</option>
            <option value="Croatie">Croatie</option>
            <option value="Cuba">Cuba</option>
            <option value="Côte d'Ivoire">Côte d'Ivoire</option>
            <option value="Danemark">Danemark</option>
            <option value="Djibouti">Djibouti</option>
            <option value="Dominique">Dominique</option>
            <option value="Espagne">Espagne</option>
            <option value="Estonie">Estonie</option>
            <option value="Eswatini">Eswatini</option>
            <option value="Fidji">Fidji</option>
            <option value="Finlande">Finlande</option>
            <option value="Gabon">Gabon</option>
            <option value="Gambie">Gambie</option>
            <option value="Ghana">Ghana</option>
            <option value="Grenade">Grenade</option>
            <option value="Grèce">Grèce</option>
            <option value="Guatemala">Guatemala</option>
            <option value="Guinée">Guinée</option>
            <option value="Guinée équatoriale">Guinée équatoriale</option>
            <option value="Guinée-Bissau">Guinée-Bissau</option>
            <option value="Guyana">Guyana</option>
            <option value="Géorgie">Géorgie</option>
            <option value="Honduras">Honduras</option>
            <option value="Hongrie">Hongrie</option>
            <option value="Inde">Inde</option>
            <option value="Indonésie">Indonésie</option>
            <option value="Irak">Irak</option>
            <option value="Iran">Iran</option>
            <option value="Irlande">Irlande</option>
            <option value="Islande">Islande</option>
            <option value="Israël">Israël</option>
            <option value="Italie">Italie</option>
            <option value="Jamaïque">Jamaïque</option>
            <option value="Japon">Japon</option>
            <option value="Jordanie">Jordanie</option>
            <option value="Kazakhstan">Kazakhstan</option>
            <option value="Kenya">Kenya</option>
            <option value="Kirghizistan">Kirghizistan</option>
            <option value="Kiribati">Kiribati</option>
            <option value="Kosovo">Kosovo</option>
            <option value="Koweït">Koweït</option>
            <option value="Laos">Laos</option>
            <option value="Lesotho">Lesotho</option>
            <option value="Lettonie">Lettonie</option>
            <option value="Liban">Liban</option>
            <option value="Liberia">Liberia</option>
            <option value="Libye">Libye</option>
            <option value="Liechtenstein">Liechtenstein</option>
            <option value="Lituanie">Lituanie</option>
            <option value="Luxembourg">Luxembourg</option>
            <option value="Macédoine du Nord">Macédoine du Nord</option>
            <option value="Madagascar">Madagascar</option>
            <option value="Malaisie">Malaisie</option>
            <option value="Malawi">Malawi</option>
            <option value="Maldives">Maldives</option>
            <option value="Mali">Mali</option>
            <option value="Malte">Malte</option>
            <option value="Maroc">Maroc</option>
            <option value="Maurice">Maurice</option>
            <option value="Mauritanie">Mauritanie</option>
            <option value="Mexique">Mexique</option>
            <option value="Micronésie">Micronésie</option>
            <option value="Moldavie">Moldavie</option>
            <option value="Monaco">Monaco</option>
            <option value="Mongolie">Mongolie</option>
            <option value="Monténégro">Monténégro</option>
            <option value="Mozambique">Mozambique</option>
            <option value="Namibie">Namibie</option>
            <option value="Nauru">Nauru</option>
            <option value="Nicaragua">Nicaragua</option>
            <option value="Niger">Niger</option>
            <option value="Nigeria">Nigeria</option>
            <option value="Norvège">Norvège</option>
            <option value="Nouvelle-Zélande">Nouvelle-Zélande</option>
            <option value="Népal">Népal</option>
            <option value="Oman">Oman</option>
            <option value="Ouganda">Ouganda</option>
            <option value="Ouzbékistan">Ouzbékistan</option>
            <option value="Pakistan">Pakistan</option>
            <option value="Palaos">Palaos</option>
            <option value="Palestine">Palestine</option>
            <option value="Panama">Panama</option>
            <option value="Papouasie-Nouvelle-Guinée">Papouasie-Nouvelle-Guinée</option>
            <option value="Paraguay">Paraguay</option>
            <option value="Pays-Bas">Pays-Bas</option>
            <option value="Philippines">Philippines</option>
            <option value="Pologne">Pologne</option>
            <option value="Portugal">Portugal</option>
            <option value="Pérou">Pérou</option>
            <option value="Qatar">Qatar</option>
            <option value="Roumanie">Roumanie</option>
            <option value="Royaume-Uni">Royaume-Uni</option>
            <option value="Russie">Russie</option>
            <option value="Rwanda">Rwanda</option>
            <option value="République Centrafricaine">République Centrafricaine</option>
            <option value="République Tchèque">République Tchèque</option>
            <option value="Saint-Christophe-et-Niévès">Saint-Christophe-et-Niévès</option>
            <option value="Saint-Marin">Saint-Marin</option>
            <option value="Saint-Vincent-et-les-Grenadines">Saint-Vincent-et-les-Grenadines</option>
            <option value="Sainte-Lucie">Sainte-Lucie</option>
            <option value="Salvador">Salvador</option>
            <option value="Samoa">Samoa</option>
            <option value="Serbie">Serbie</option>
            <option value="Seychelles">Seychelles</option>
            <option value="Sierra Leone">Sierra Leone</option>
            <option value="Singapour">Singapour</option>
            <option value="Slovaquie">Slovaquie</option>
            <option value="Slovénie">Slovénie</option>
            <option value="Somalie">Somalie</option>
            <option value="Soudan">Soudan</option>
            <option value="Soudan du Sud">Soudan du Sud</option>
            <option value="Sri Lanka">Sri Lanka</option>
            <option value="Suisse">Suisse</option>
            <option value="Suriname">Suriname</option>
            <option value="Suède">Suède</option>
            <option value="Syrie">Syrie</option>
            <option value="São Tomé-et-Príncipe">São Tomé-et-Príncipe</option>
            <option value="Sénégal">Sénégal</option>
            <option value="Tadjikistan">Tadjikistan</option>
            <option value="Tanzanie">Tanzanie</option>
            <option value="Tchad">Tchad</option>
            <option value="Thaïlande">Thaïlande</option>
            <option value="Timor oriental">Timor oriental</option>
            <option value="Togo">Togo</option>
            <option value="Tonga">Tonga</option>
            <option value="Trinité-et-Tobago">Trinité-et-Tobago</option>
            <option value="Tunisie">Tunisie</option>
            <option value="Turkménistan">Turkménistan</option>
            <option value="Turquie">Turquie</option>
            <option value="Tuvalu">Tuvalu</option>
            <option value="Ukraine">Ukraine</option>
            <option value="Uruguay">Uruguay</option>
            <option value="Vanuatu">Vanuatu</option>
            <option value="Vatican">Vatican</option>
            <option value="Venezuela">Venezuela</option>
            <option value="Vietnam">Vietnam</option>
            <option value="Yémen">Yémen</option>
            <option value="Zambie">Zambie</option>
            <option value="Zimbabwe">Zimbabwe</option>
            <option value="Égypte">Égypte</option>
            <option value="Émirats Arabes Unis">Émirats Arabes Unis</option>
            <option value="Équateur">Équateur</option>
            <option value="Érythrée">Érythrée</option>
            <option value="Éthiopie">Éthiopie</option>
            <option value="Îles Marshall">Îles Marshall</option>
            <option value="Îles Salomon">Îles Salomon</option>
            </optgroup>
            <option value="Lòt"><?= t('reg_country_other') ?></option>
          </select>
        </div>
      </div>

      <div class="hs-actions">
        <button class="hs-btn-back" onclick="goStep(1)"><?= t('reg_back') ?></button>
        <button class="hs-btn-next" onclick="goStep(3)"><?= t('reg_next') ?></button>
      </div>
    </div>

    <!-- ══ STEP 3: Kont ══ -->
    <div class="hs-step" id="step3">
      <div class="hs-step-title"><?= t('reg_step3_title') ?></div>
      <div class="hs-step-sub"><?= t('reg_step3_sub') ?></div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('email') ?> <span style="color:#ffffff">*</span></label>
          <input type="email" id="reg_email" placeholder="ou@gmail.com" autocomplete="email" />
        </div>
      </div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('password') ?> <span style="color:#ffffff">*</span> <?= t('reg_password_hint') ?></label>
          <div class="hs-pw-wrap">
            <input type="password" id="reg_pw" placeholder="••••••••"
                   oninput="updatePwStrength(this.value)" autocomplete="new-password" />
            <button class="hs-pw-toggle" type="button"
                    onclick="togglePw('reg_pw', this)" tabindex="-1">👁</button>
          </div>
          <div class="hs-pw-strength"><div class="hs-pw-bar" id="pwBar"></div></div>
          <div class="hs-pw-hint" id="pwHint"></div>
        </div>
      </div>

      <div class="hs-field-row single">
        <div class="hs-field-group">
          <label><?= t('reg_confirm_password') ?> <span style="color:#ffffff">*</span></label>
          <div class="hs-pw-wrap">
            <input type="password" id="reg_pw2" placeholder="••••••••" autocomplete="new-password" />
            <button class="hs-pw-toggle" type="button"
                    onclick="togglePw('reg_pw2', this)" tabindex="-1">👁</button>
          </div>
        </div>
      </div>

      <div class="hs-actions">
        <button class="hs-btn-back" onclick="goStep(2)"><?= t('reg_back') ?></button>
        <button class="hs-btn-next" onclick="sendVerifCode()"><?= t('reg_next') ?></button>
      </div>
    </div>

    <!-- ══ STEP 4: Verifikasyon ══ -->
    <div class="hs-step" id="step4">
      <div class="hs-step-title"><?= t('reg_step4_title') ?></div>
      <div class="hs-step-sub"><?= t('reg_step4_sub') ?></div>

      <div class="hs-method-tabs">
        <button class="hs-method-tab active" id="tabEmail"
                onclick="selectMethod('email')"><?= t('reg_method_email') ?></button>
        <button class="hs-method-tab" id="tabSms"
                onclick="selectMethod('sms')"><?= t('reg_method_sms') ?></button>
      </div>

      <div class="hs-method-hint" id="methodHint">
        <?= t('reg_method_hint_email') ?> <strong id="emailDisplay"></strong>
      </div>

      <div class="hs-code-inputs" id="codeInputs">
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 0)" onkeydown="ciBack(event, 0)" />
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 1)" onkeydown="ciBack(event, 1)" />
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 2)" onkeydown="ciBack(event, 2)" />
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 3)" onkeydown="ciBack(event, 3)" />
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 4)" onkeydown="ciBack(event, 4)" />
        <input type="text" inputmode="numeric" maxlength="1" class="hs-ci"
               oninput="ciMove(this, 5)" onkeydown="ciBack(event, 5)" />
      </div>

      <div class="hs-resend">
        <?= t('reg_resend_prompt') ?> <span onclick="resendCode()"><?= t('reg_resend_link') ?></span>
      </div>

      <div class="hs-actions">
        <button class="hs-btn-back" onclick="goStep(3)"><?= t('reg_back') ?></button>
        <button class="hs-btn-next" onclick="submitRegistration()"
                style="background:#1e8e3e; color:#fff;"><?= t('reg_confirm_btn') ?></button>
      </div>
    </div>

    <!-- ══ SUCCESS ══ -->
    <div class="hs-step" id="stepDone">
      <div class="hs-success-screen">
        <div class="hs-check-icon">✅</div>
        <h3><?= t('reg_success_title') ?></h3>
        <p><?= t('reg_success_msg') ?></p>
        <a href="<?= SITE_URL ?>/index.php" class="hs-btn-next" style="text-decoration:none; display:inline-flex;">
          <?= t('reg_go_shop') ?>
        </a>
      </div>
    </div>

    <!-- Login link -->
    <div class="hs-login-link">
      <?= t('have_account') ?> <a href="<?= SITE_URL ?>/backend/auth/login.php"><?= t('reg_login_here') ?></a>
    </div>

  </div><!-- /.hs-register-card -->
</div><!-- /.hs-register-page -->

<script>
/* ── State ── */
const REGISTER_ENDPOINT = '<?= SITE_URL ?>/backend/auth/register.php';
let currentStep = 1;
let verifyMethod = 'email';

/* ── Step navigation ── */
function goStep(n) {
    if (n > currentStep && !validateStep(currentStep)) return;
    document.getElementById('step' + currentStep).classList.remove('active');
    currentStep = n;
    const panel = document.getElementById('step' + n) || document.getElementById('stepDone');
    panel.classList.add('active');
    clearAlert();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/* ── Validation ── */
function validateStep(step) {
    clearAlert();
    if (step === 1) {
        if (!v('reg_nom'))    return err('Non (Siyati) obligatwa.');
        if (!v('reg_prenom')) return err('Prenon obligatwa.');
        if (!v('reg_dob'))    return err('Dat Nesans obligatwa.');
        const age = getAge(v('reg_dob'));
        if (age < 13) return err('Ou dwe gen omwen 13 an pou kreye yon kont.');
    }
    if (step === 2) {
        if (!v('reg_sexe'))  return err('Chwazi sèks ou.');
        if (!v('reg_phone')) return err('Nimewo telefòn obligatwa.');
    }
    if (step === 3) {
        const email = v('reg_email');
        const pw    = v('reg_pw');
        const pw2   = v('reg_pw2');
        if (!email)                          return err('Imel obligatwa.');
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return err('Imel la pa valid.');
        if (!pw || pw.length < 8)            return err('Modpas dwe gen omwen 8 karaktè.');
        if (pw !== pw2)                      return err('Modpas yo pa menm.');
    }
    return true;
}

function getAge(dob) {
    const diff = Date.now() - new Date(dob).getTime();
    return Math.floor(diff / (1000 * 60 * 60 * 24 * 365.25));
}

/* ── Send verification code ── */
function sendVerifCode() {
    if (!validateStep(3)) return;
    const email = v('reg_email');
    const phone = v('reg_dialcode') + v('reg_phone');
    fetch(REGISTER_ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'send_code', method: verifyMethod, email, phone })
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'ok') {
            updateMethodHint();
            goStep(4);
        } else {
            err('Erè pandan n ap voye kòd la. Eseye ankò.');
        }
    })
    .catch(() => err('Koneksyon an echwe. Tcheke entènèt ou.'));
}

/* ── Verification method ── */
function selectMethod(m) {
    verifyMethod = m;
    document.getElementById('tabEmail').classList.toggle('active', m === 'email');
    document.getElementById('tabSms').classList.toggle('active', m === 'sms');
    updateMethodHint();
}

function updateMethodHint() {
    const email = v('reg_email');
    const phone = v('reg_phone');
    const hint  = document.getElementById('methodHint');
    if (verifyMethod === 'email') {
        const idx  = email.indexOf('@');
        const mask = idx > 1 ? email[0] + '***' + email.slice(idx) : email;
        hint.innerHTML = 'Nou voye yon kòd nan imel ou: <strong>' + mask + '</strong>';
    } else {
        const last4 = phone.slice(-4);
        hint.innerHTML = 'Nou voye yon SMS nan: <strong>+509 ***' + last4 + '</strong>';
    }
}

/* ── Code input helpers ── */
function ciMove(el, idx) {
    el.value = el.value.replace(/\D/g, '');
    if (el.value && idx < 5) {
        document.querySelectorAll('.hs-ci')[idx + 1].focus();
    }
}
function ciBack(e, idx) {
    if (e.key === 'Backspace' && !e.target.value && idx > 0) {
        document.querySelectorAll('.hs-ci')[idx - 1].focus();
    }
}

function resendCode() {
    const hint = document.getElementById('methodHint');
    const orig = hint.innerHTML;
    hint.innerHTML = '<span style="color:#1e8e3e">✓ Kòd voye ankò!</span>';
    sendVerifCode();
    setTimeout(() => { hint.innerHTML = orig; }, 3000);
}

function getCode() {
    return [...document.querySelectorAll('.hs-ci')].map(i => i.value).join('');
}

/* ── Final submit ── */
function submitRegistration() {
    const code = getCode();
    if (code.length < 6) return err('Tape kòd 6 chif la.');

    const body = new URLSearchParams({
        action:    'register',
        nom:       v('reg_nom'),
        prenom:    v('reg_prenom'),
        dob:       v('reg_dob'),
        sexe:      v('reg_sexe'),
        phone:     v('reg_dialcode') + v('reg_phone'),
        pays:      v('reg_pays'),
        email:     v('reg_email'),
        password:  v('reg_pw'),
        password2: v('reg_pw2'),
        ref:       new URLSearchParams(window.location.search).get('ref') || '',
        code
    });

    fetch(REGISTER_ENDPOINT, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'success') {
            document.getElementById('step4').classList.remove('active');
            document.getElementById('stepDone').classList.add('active');
        } else {
            err(data.message || 'Erè enkoni. Eseye ankò.');
        }
    })
    .catch(() => err('Koneksyon an echwe.'));
}

/* ── Password strength ── */
function updatePwStrength(val) {
    const bar  = document.getElementById('pwBar');
    const hint = document.getElementById('pwHint');
    let score  = 0;
    if (val.length >= 8)         score++;
    if (/[A-Z]/.test(val))       score++;
    if (/[0-9]/.test(val))       score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;
    const colors  = ['#e24b4a','#e24b4a','#f5a623','#c9a84c','#1e8e3e'];
    const labels  = ['','Fèb','Mwayen','Bon 🔥','Solid 💪'];
    bar.style.width      = (score * 25) + '%';
    bar.style.background = colors[score];
    hint.textContent     = labels[score];
    hint.style.color     = colors[score];
}

function togglePw(id, btn) {
    const inp = document.getElementById(id);
    const on  = inp.type === 'password';
    inp.type  = on ? 'text' : 'password';
    btn.textContent = on ? '🙈' : '👁';
}

/* ── Utils ── */
function v(id)  { return (document.getElementById(id)?.value ?? '').trim(); }
function err(m) { showAlert(m, 'error'); return false; }
function showAlert(msg, type) {
    const a  = document.getElementById('hsAlert');
    a.textContent = msg;
    a.className   = 'hs-alert ' + type;
    a.style.display = 'block';
    a.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function clearAlert() {
    const a = document.getElementById('hsAlert');
    a.style.display = 'none';
    a.textContent   = '';
}
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
</body>
</html>