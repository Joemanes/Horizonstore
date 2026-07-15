<?php
/**
 * forgot-password.php — Demann reyinisyalizasyon modpas
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/mailer.php';

if (isLoggedIn()) { header("Location: " . SITE_URL); exit; }

$db      = getDB();
$step    = $_GET['step'] ?? 'request'; // request | reset
$success = '';
$error   = '';

// ── ETAP 1: Soumèt imel ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_reset') {
    verifyCsrf();
    $rl = rateLimit('forgot_' . clientIp(), 3, 600);
    if (!$rl['allowed']) {
        $error = "⛔ Twòp tantativ. Eseye ankò nan " . ceil($rl['retry_after']/60) . " minit.";
    } else {
        $email = trim($_POST['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Imel pa valid.';
        } else {
            $chkUser = $db->prepare("SELECT id, name, prenom, email, oauth_provider FROM users WHERE email=?");
            $chkUser->execute([$email]); $chkUser = $chkUser->fetch();

            if ($chkUser && !in_array($chkUser['oauth_provider'], ['local', null, ''])) {
                $provider = ucfirst($chkUser['oauth_provider']);
                $error = "Kont sa konekte via <strong>$provider</strong>. Itilize bouton <strong>\"Kontinye avek $provider\"</strong> sou paj koneksyon an — ou pa bezwen modpas.";
            } else {
                $success = "Si imel sa nan sistèm nou, ou pral resevwa yon lyen. Verifye spam tou.";
                if ($chkUser) {
                    $token   = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', time() + 3600);
                    $db->prepare("UPDATE users SET verify_code=?, verify_code_expires=? WHERE id=?")
                       ->execute([$token, $expires, $chkUser['id']]);
                    sendPasswordResetEmail($chkUser['email'], $chkUser['prenom'] ?: $chkUser['name'], $token);
                }
            }
        }
    }
}

// ── ETAP 2: Reyinisyalize modpas ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'do_reset') {
    verifyCsrf();
    $token = trim($_POST['token'] ?? '');
    $pass  = $_POST['new_password']     ?? '';
    $conf  = $_POST['confirm_password'] ?? '';

    if (strlen($pass) < 6) {
        $error = 'Modpas dwe gen omwen 6 karaktè.';
        $step  = 'reset';
    } elseif ($pass !== $conf) {
        $error = 'Konfirmasyon pa matche.';
        $step  = 'reset';
    } else {
        $user = $db->prepare("SELECT id FROM users WHERE verify_code=? AND verify_code_expires > NOW()");
        $user->execute([$token]); $user = $user->fetch();
        if (!$user) {
            $error = 'Lyen sa ekspire oswa pa valid. <a href="forgot-password.php" style="color:var(--gold)">Mande nouvo lyen</a>.';
            $step  = 'reset';
        } else {
            $db->prepare("UPDATE users SET password=?, verify_code=NULL, verify_code_expires=NULL WHERE id=?")
               ->execute([password_hash($pass, PASSWORD_DEFAULT), $user['id']]);
            rateLimitReset('forgot_' . clientIp());
            $success = '✅ Modpas chanje! <a href="login.php" style="color:var(--gold)">Konekte kounye a</a>.';
        }
    }
}

// GET reset step with token
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
if ($token && $step !== 'reset') {
    // Verifye token valid
    $chk = $db->prepare("SELECT id FROM users WHERE verify_code=? AND verify_code_expires > NOW()");
    $chk->execute([$token]); $chk = $chk->fetch();
    if ($chk) {
        $step = 'reset';
    } else {
        $error = 'Lyen sa ekspire oswa deja itilize.';
    }
}

$pageTitle = 'Reyinisyalize Modpas — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="min-height:80vh;display:flex;align-items:center;justify-content:center;background:var(--dark);padding:24px">
<div class="form-card" style="max-width:420px;width:100%">

  <div style="text-align:center;margin-bottom:24px">
    <div style="font-size:2rem;margin-bottom:8px"><?= $step==='reset' ? '🔑' : '📧' ?></div>
    <div style="font-family:var(--font-h);font-size:1.4rem;font-weight:800;margin-bottom:6px;color:var(--white)">
      <?= $step==='reset' ? 'Nouvo Modpas' : 'Bliye Modpas?' ?>
    </div>
    <p style="color:var(--gray);font-size:.84rem">
      <?= $step==='reset' ? 'Antre nouvo modpas ou a.' : 'Antre imel ou pou resevwa yon lyen reyinisyalizasyon.' ?>
    </p>
  </div>

  <?php if ($error): ?>
  <div class="flash-msg flash-error" style="margin-bottom:16px"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
  <div class="flash-msg" style="background:rgba(6,214,160,.12);border:1px solid var(--success);color:#a8f0ca;padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:.85rem">
    <?= $success ?>
  </div>
  <?php endif; ?>

  <?php if (!$success): ?>
  <?php if ($step === 'reset'): ?>
  <!-- Nouvo modpas -->
  <form method="POST">
    <input type="hidden" name="action" value="do_reset">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
    <div class="form-group" style="margin-bottom:14px">
      <label style="display:block;font-size:.8rem;font-weight:700;color:var(--gray-lt);margin-bottom:6px">Nouvo Modpas *</label>
      <input type="password" name="new_password" class="form-control" required minlength="6" placeholder="Omwen 6 karaktè" autocomplete="new-password">
    </div>
    <div class="form-group" style="margin-bottom:18px">
      <label style="display:block;font-size:.8rem;font-weight:700;color:var(--gray-lt);margin-bottom:6px">Konfime Modpas *</label>
      <input type="password" name="confirm_password" class="form-control" required autocomplete="new-password">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px">
      🔑 Chanje Modpas
    </button>
  </form>
  <?php else: ?>
  <!-- Demann imel -->
  <form method="POST">
    <input type="hidden" name="action" value="request_reset">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <div class="form-group" style="margin-bottom:18px">
      <label style="display:block;font-size:.8rem;font-weight:700;color:var(--gray-lt);margin-bottom:6px">Imel Kont Ou *</label>
      <input type="email" name="email" class="form-control" required placeholder="ou@example.com" autocomplete="email">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px">
      📧 Voye Lyen Reyinisyalizasyon
    </button>
  </form>
  <?php endif; ?>
  <?php endif; ?>

  <p style="text-align:center;margin-top:18px;font-size:.82rem;color:var(--gray)">
    Sonje modpas ou? <a href="<?= SITE_URL ?>/backend/auth/login.php" style="color:var(--gold);font-weight:700">Konekte</a>
  </p>
</div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>