<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = t('login_title') . ' — HorizonStore';
if (isLoggedIn()) { header("Location: " . SITE_URL); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // ── Rate Limiting (5 tantativ / 15 min pa IP) ──
    $rlKey = 'login_' . clientIp();
    $rl    = rateLimit($rlKey, 5, 900);
    if (!$rl['allowed']) {
        $mins  = ceil($rl['retry_after'] / 60);
        $error = "⛔ Twòp tantativ. Eseye ankò nan $mins minit.";
    } else {
        $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND (oauth_provider='local' OR oauth_provider IS NULL)");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user && $user['is_banned']) {
        $error = 'Kont ou bane. Rezon: ' . htmlspecialchars($user['ban_reason'] ?? 'Vyolasyon regleman.');
    } elseif ($user && password_verify($password, $user['password'])) {
        rateLimitReset($rlKey); // Reyinisyalize konte apre login siksè
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['user_role'] = $user['role'];

        setFlash('success', 'Byenveni, ' . htmlspecialchars($user['name']) . '!');
        $redirect = $_GET['redirect'] ?? '';
        if (strtolower(trim($user['email'])) === 'joemaneshoriz@gmail.com') {
            header("Location: " . SITE_URL . "/admin/frontend/pages/dashboard.php"); exit;
        }
        if (in_array($user['role'], ['ADMIN','SUBADMIN'])) {
            header("Location: " . SITE_URL . "/admin/frontend/pages/dashboard.php"); exit;
        } elseif ($user['role'] === 'SELLER') {
            header("Location: " . SITE_URL . "/seller/frontend/pages/dashboard.php"); exit;
        } else {
            header("Location: " . SITE_URL . ($redirect ? urldecode($redirect) : '/')); exit;
        }
    } else {
        $error = 'Imel oswa modpas pa korekt.';
    }
    } // fin else rate limit
}
include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
.login-page {
    min-height: 90vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
    position: relative;
    background: #0f172a;
    box-sizing: border-box;
    width: 100%;
    overflow-x: hidden;
}
@media(max-width: 520px) {
    .login-page {
        align-items: flex-start;
        padding: 16px 12px 32px;
    }
    .login-card {
        width: 100%;
        max-width: 100%;
        border-radius: 14px;
    }
    .login-header,
    .login-body,
    .login-footer {
        padding-left: 20px;
        padding-right: 20px;
    }
}
.login-page::before {
    content: '';
    position: absolute;
    inset: 0;
    background: rgba(10, 18, 40, 0.15);
    z-index: 0;
}
.login-page > * {
    position: relative;
    z-index: 1;
}

/* ── Kat Konekte a: gradyan lò, tankou modèl referans lan ── */
.login-card {
    background: linear-gradient(160deg, #e2c471 0%, #c9a84c 45%, #9c7a2e 100%);
    border-radius: 22px;
    width: 100%;
    max-width: 460px;
    box-shadow: 0 20px 55px rgba(0,0,0,.35);
    overflow: hidden;
    position: relative;
    animation: fadeUp .3s ease;
}
@keyframes fadeUp {
    from { opacity:0; transform:translateY(20px); }
    to   { opacity:1; transform:translateY(0); }
}
.login-close {
    position: absolute;
    top: 16px; right: 18px;
    width: 30px; height: 30px;
    display: flex; align-items: center; justify-content: center;
    background: rgba(255,255,255,.22);
    border: none; border-radius: 50%;
    font-size: 1rem; color: #fff;
    cursor: pointer; line-height: 1;
    text-decoration: none;
    transition: background .2s;
}
.login-close:hover { background: rgba(255,255,255,.4); }
.login-header {
    padding: 34px 32px 18px;
    text-align: center;
}
.login-header h1 {
    font-size: 1.55rem;
    font-weight: 800;
    color: #fff;
    margin-bottom: 4px;
    font-family: Georgia, serif;
    letter-spacing: .5px;
    text-transform: uppercase;
    text-shadow: 0 2px 8px rgba(0,0,0,.15);
}
.login-header .subtitle {
    font-size: .82rem;
    color: rgba(255,255,255,.92);
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}
.login-benefits {
    display: flex;
    border-top: 1px solid rgba(255,255,255,.2);
    border-bottom: 1px solid rgba(255,255,255,.2);
    background: rgba(0,0,0,.07);
}
.benefit-item {
    flex: 1;
    padding: 14px 8px;
    text-align: center;
    border-right: 1px solid rgba(255,255,255,.15);
    font-size: .72rem;
    color: rgba(255,255,255,.92);
    line-height: 1.4;
}
.benefit-item:last-child { border-right: none; }
.benefit-icon {
    font-size: 1.3rem;
    margin-bottom: 4px;
    display: block;
}
.benefit-item strong {
    display: block;
    font-size: .78rem;
    color: #fff;
    font-weight: 700;
    margin-bottom: 2px;
}
.login-body { padding: 26px 32px 28px; }
.login-error {
    background: rgba(255,255,255,.92);
    border: 1px solid #fca5a5;
    border-radius: 10px;
    padding: 10px 14px;
    color: #b91c1c;
    font-size: .84rem;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.login-field { margin-bottom: 16px; position: relative; }
.login-field label {
    display: block;
    font-size: .72rem;
    font-weight: 700;
    color: rgba(255,255,255,.85);
    letter-spacing: .5px;
    text-transform: uppercase;
    margin-bottom: 6px;
}
.login-field-icon {
    position: absolute;
    left: 16px;
    top: 39px;
    color: #9c7a2e;
    font-size: .95rem;
    pointer-events: none;
}
.login-input {
    width: 100%;
    padding: 14px 16px 14px 42px;
    border: none;
    border-radius: 30px;
    font-size: .93rem;
    color: #1a1a1a;
    background: #fff;
    outline: none;
    transition: box-shadow .2s;
    box-sizing: border-box;
    box-shadow: 0 2px 6px rgba(0,0,0,.08);
}
.login-input:focus { box-shadow: 0 0 0 3px rgba(255,255,255,.55); }
.pw-wrap { position: relative; }
.pw-wrap .login-input { padding-right: 44px; }
.pw-toggle {
    position: absolute; right: 16px; top: 50%;
    transform: translateY(-50%);
    background: none; border: none;
    color: #9c7a2e; cursor: pointer; font-size: .95rem;
}
.login-row-between {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: -6px;
    margin-bottom: 18px;
    flex-wrap: wrap;
    gap: 8px;
}
.remember-me {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: .78rem;
    color: rgba(255,255,255,.9);
    cursor: pointer;
    user-select: none;
}
.remember-me input { accent-color: #12203a; }
.btn-continue {
    width: 100%;
    padding: 14px;
    background: #12203a;
    color: #fff;
    border: none;
    border-radius: 30px;
    font-size: .95rem;
    font-weight: 800;
    cursor: pointer;
    letter-spacing: .6px;
    text-transform: uppercase;
    transition: background .2s, transform .15s;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: 0 8px 22px rgba(0,0,0,.25);
}
.btn-continue:hover { background: #1a2f52; transform: translateY(-1px); }
.login-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
    color: rgba(255,255,255,.75);
    font-size: .8rem;
}
.login-divider::before,
.login-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: rgba(255,255,255,.25);
}
.oauth-btn {
    width: 100%;
    padding: 12px 16px;
    border: none;
    border-radius: 30px;
    background: #fff;
    font-size: .88rem;
    font-weight: 600;
    color: #1a1a1a;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-bottom: 10px;
    text-decoration: none;
    box-shadow: 0 2px 6px rgba(0,0,0,.12);
    transition: transform .15s, box-shadow .2s;
}
.oauth-btn:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,.18); }
.oauth-btn.facebook { color: #1877f2; }
.login-country {
    margin-top: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: .82rem;
    color: rgba(255,255,255,.85);
    cursor: pointer;
    padding: 8px;
    border-radius: 6px;
    transition: background .15s;
    width: fit-content;
    margin-left: auto;
    margin-right: auto;
}
.login-country:hover { background: rgba(255,255,255,.1); }
.login-footer {
    padding: 16px 32px 24px;
    border-top: 1px solid rgba(255,255,255,.2);
    text-align: center;
    font-size: .76rem;
    color: rgba(255,255,255,.85);
    line-height: 1.7;
}
.login-footer a { color: #fff; text-decoration: underline; font-weight: 700; }
.forgot-link {
    font-size: .78rem;
    color: rgba(255,255,255,.9);
    text-decoration: none;
    font-weight: 600;
}
.forgot-link:hover { text-decoration: underline; }
</style>

<?php
// Itilize menm imaj "Pub" (baner) ki afiche sou paj akèy la kòm background
// paj Konekte a, olye de yon koulè fonse fiks oswa yon fichye separe.
try {
    $db2 = getDB();
    $loginBanners = $db2->query("
        SELECT image_url FROM banners
        WHERE is_active = 1 AND media_type = 'image'
        ORDER BY position ASC, created_at DESC
        LIMIT 5
    ")->fetchAll(\PDO::FETCH_COLUMN);
} catch (\Exception $e) {
    $loginBanners = [];
}
if (!empty($loginBanners)) {
    $bgUrl = htmlspecialchars($loginBanners[array_rand($loginBanners)]);
    echo '<style>.login-page { background-image: url("' . $bgUrl . '") !important; background-size: cover !important; background-position: center !important; }</style>';
}
?>
<div class="login-page">
<div class="login-card">

    <a href="<?= SITE_URL ?>/" class="login-close" title="<?= t('close') ?>">✕</a>

    <div class="login-header">
        <h1><?= t('login_title') ?></h1>
        <div class="subtitle">
            <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
            <?= t('login_subtitle') ?> HorizonStore
        </div>
    </div>

    <div class="login-benefits">
        <div class="benefit-item">
            <span class="benefit-icon">🎁</span>
            <strong><?= t('login_benefit_gift') ?></strong>
            
        </div>
        <div class="benefit-item">
            <span class="benefit-icon">🚚</span>
            <strong><?= t('shipping') ?></strong>
               <?= t('login_benefit_condition') ?>
        </div>
        <div class="benefit-item">
            <span class="benefit-icon">↩️</span>
            <strong><?= t('login_benefit_return') ?></strong>
            <?= t('login_benefit_condition') ?>
        </div>
    </div>

    <div class="login-body">

        <?php if ($error): ?>
        <div class="login-error">
            <i class="fas fa-exclamation-circle"></i>
            <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" id="loginForm">
            <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">

            <div class="login-field">
                <label><?= t('login_identifier_label') ?></label>
                <span class="login-field-icon">👤</span>
                <input type="text" name="email" class="login-input" required
                       placeholder="<?= t('login_identifier_placeholder') ?>"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       autofocus>
            </div>

            <div class="login-field">
                <label><?= t('password') ?></label>
                <span class="login-field-icon">🔒</span>
                <div class="pw-wrap">
                    <input type="password" name="password" id="pwField" class="login-input" required placeholder="........">
                    <button type="button" class="pw-toggle"
                        onclick="const f=document.getElementById('pwField');f.type=f.type==='password'?'text':'password';this.innerHTML=f.type==='password'?'👁':'🙈'">
                        👁
                    </button>
                </div>
            </div>

            <div class="login-row-between">
                <label class="remember-me">
                    <input type="checkbox" name="remember" value="1"> <?= t('remember_me') ?>
                </label>
                <a href="<?= SITE_URL ?>/backend/auth/forgot_password.php" class="forgot-link"><?= t('forgot_password') ?></a>
            </div>

            <button type="submit" class="btn-continue">
                <i class="fas fa-arrow-right"></i> <?= t('login') ?>
            </button>
        </form>

        <div class="login-divider"><?= t('or') ?></div>

        <a href="<?= SITE_URL ?>/backend/api/oauth.php?provider=google" class="oauth-btn">
            <svg width="18" height="18" viewBox="0 0 24 24">
                <path fill="#EA4335" d="M5.26 9.77A7.03 7.03 0 0 1 12 4.97c1.7 0 3.22.6 4.43 1.6l3.3-3.3A11.96 11.96 0 0 0 12 1 12 12 0 0 0 1.02 8.5l4.24 3.27z"/>
                <path fill="#FBBC04" d="M16.29 18.36A7 7 0 0 1 12 19.03c-2.93 0-5.44-1.78-6.62-4.36l-4.24 3.27A12 12 0 0 0 12 23c3.26 0 6.17-1.19 8.4-3.12l-4.11-1.52z"/>
                <path fill="#4285F4" d="M22.98 12.27c0-.76-.07-1.5-.18-2.22H12v4.2h6.18c-.27 1.37-1.08 2.5-2.27 3.3l4.11 3.17c2.39-2.22 3.96-5.47 3.96-8.45z"/>
                <path fill="#34A853" d="M5.38 14.67A6.94 6.94 0 0 1 4.97 12c0-.93.17-1.82.41-2.67L1.02 8.5A11.98 11.98 0 0 0 0 12c0 1.94.45 3.75 1.02 5.5l4.36-2.83z"/>
            </svg>
            <?= t('continue_with_google') ?>
        </a>

        <a href="<?= SITE_URL ?>/backend/api/oauth.php?provider=facebook" class="oauth-btn facebook">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="#1877f2">
                <path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/>
            </svg>
            <?= t('continue_with_facebook') ?>
        </a>

        <div class="login-country">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
            </svg>
            <?= t('country_haiti') ?>
            <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path d="M6 9l6 6 6-6"/>
            </svg>
        </div>

    </div>

    <div class="login-footer">
        <?= t('login_agree_prefix') ?>
        <a href="<?= SITE_URL ?>/terms.php"><?= t('terms_page_title') ?></a>
        <?= t('and_word') ?>
        <a href="<?= SITE_URL ?>/frontend/pages/privacy.php"><?= t('terms_h8_link') ?></a>.
        <br>
        <?= t('no_account') ?> <a href="<?= SITE_URL ?>/backend/auth/register.php"><?= t('register_free') ?></a>
        <br>
        🚚 <?= t('login_agent_prompt') ?> <a href="<?= SITE_URL ?>/agent/index.php"><?= t('login_agent_link') ?></a>
    </div>

</div>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>