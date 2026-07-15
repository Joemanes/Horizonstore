<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/mailer.php';

$pageTitle = t('contact_page_title');
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name    = trim($_POST['name']    ?? '');
    $email   = strtolower(trim($_POST['email'] ?? ''));
    $phone   = trim($_POST['phone']   ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $userId  = isLoggedIn() ? currentUser()['id'] : null;

    if (!$name || !$email || !$subject || !$message) {
        $error = t('contact_err_required');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = t('contact_err_email');
    } elseif ($phone && !preg_match('/^\+?[0-9\s\-]{7,20}$/', $phone)) {
        $error = t('contact_err_phone');
    } else {
        try {
            $db = getDB();
            $ticketId = uuid();
            $db->prepare("INSERT INTO support_tickets
                (id, name, email, phone, user_id, subject, message, status, is_read, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'OPEN', 0, NOW())")
               ->execute([$ticketId, $name, $email, $phone ?: null, $userId, $subject, $message]);

            // Notifye admin pa imel
            sendSupportNotifAdmin($name, $email, $subject, $message, $phone, $ticketId);

            $success = t('contact_success');
        } catch (Exception $e) {
            error_log('[Contact] Erè: ' . $e->getMessage());
            $error = t('contact_err_system');
        }
    }
}

include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.contact-page{max-width:700px;margin:48px auto;padding:0 16px 60px}
.contact-card{background:var(--dark-2,#1e2533);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:16px;padding:36px 40px}
.contact-card h1{font-size:1.5rem;margin-bottom:6px;color:var(--white,#f5f5f0)}
.contact-card p.sub{color:var(--gray,#8a9ab0);font-size:.9rem;margin-bottom:28px}
.form-group{margin-bottom:18px}
.form-group label{display:block;font-size:.85rem;font-weight:600;color:var(--gray-lt,#d1d9e3);margin-bottom:6px}
.form-group input,.form-group select,.form-group textarea{
  width:100%;background:var(--dark-3,#151c2b);border:1px solid var(--border,rgba(255,255,255,.1));
  border-radius:8px;padding:10px 14px;color:var(--white,#f5f5f0);font-size:.88rem;
  font-family:inherit;box-sizing:border-box;transition:border-color .2s}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:var(--gold,#c9a84c)}
.form-group textarea{resize:vertical;min-height:130px}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.form-hint{font-size:.72rem;color:var(--gray,#8a9ab0);margin-top:4px}
.btn-send{width:100%;padding:13px;background:var(--gold,#c9a84c);color:#111;border:none;border-radius:8px;font-size:.95rem;font-weight:700;cursor:pointer;transition:opacity .2s}
.btn-send:hover{opacity:.88}
.alert-success{background:rgba(76,175,125,.15);border:1px solid #4caf7d;color:#4caf7d;border-radius:10px;padding:14px 18px;margin-bottom:20px;font-size:.9rem;display:flex;align-items:flex-start;gap:10px}
.alert-error{background:rgba(224,82,82,.15);border:1px solid #e05252;color:#ff8080;border-radius:10px;padding:14px 18px;margin-bottom:20px;font-size:.9rem}
.contact-info{margin-top:28px;display:flex;gap:20px;flex-wrap:wrap}
.info-item{display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--gray,#8a9ab0)}
.info-item i{color:var(--gold,#c9a84c)}
.channel-note{background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:.82rem;color:#c9a84c;display:flex;align-items:flex-start;gap:8px}
.direct-contact{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:28px}
.direct-contact a{background:var(--dark-3,#151c2b);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:10px;padding:14px 12px;display:flex;flex-direction:column;align-items:center;gap:6px;text-align:center;transition:.2s}
.direct-contact a:hover{border-color:var(--gold,#c9a84c);transform:translateY(-2px)}
.direct-contact i{font-size:1.2rem;color:var(--gold,#c9a84c)}
.direct-contact span{font-size:.78rem;color:var(--gray-lt,#d1d9e3);word-break:break-word}
@media(max-width:580px){
  .contact-card{padding:24px 18px}
  .form-row{grid-template-columns:1fr}
  .direct-contact{grid-template-columns:1fr}
}
</style>

<div class="contact-page">
  <div class="contact-card">
    <h1>📬 <?= t('contact_heading') ?></h1>
    <p class="sub"><?= t('contact_subheading') ?></p>

    <?php if($success): ?>
    <div class="alert-success">
      <span style="font-size:1.3rem">✅</span>
      <div>
        <strong><?= t('contact_success_title') ?></strong><br>
        <?= htmlspecialchars($success) ?><br>
        <span style="font-size:.82rem;opacity:.8"><?= t('contact_check_email') ?></span>
      </div>
    </div>
    <?php endif; ?>

    <?php if($error): ?>
    <div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="direct-contact">
      <a href="mailto:<?= htmlspecialchars(SUPPORT_EMAIL) ?>">
        <i class="fas fa-envelope"></i>
        <span><?= htmlspecialchars(SUPPORT_EMAIL) ?></span>
      </a>
      <a href="tel:<?= htmlspecialchars(SUPPORT_PHONE) ?>">
        <i class="fas fa-phone-alt"></i>
        <span><?= htmlspecialchars(SUPPORT_PHONE_DISPLAY) ?></span>
      </a>
      <a href="<?= htmlspecialchars(TIKTOK_URL) ?>" target="_blank" rel="noopener">
        <i class="fab fa-tiktok"></i>
        <span><?= htmlspecialchars(SUPPORT_TIKTOK_HANDLE) ?></span>
      </a>
    </div>

    <?php if(!$success): ?>
    <div class="channel-note">
      <span>💡</span>
      <span><?= t('contact_channel_note_pre') ?> <strong>WhatsApp</strong> <?= t('contact_channel_note_or') ?> <strong>SMS</strong>.</span>
    </div>

    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">

      <div class="form-row">
        <div class="form-group">
          <label><?= t('contact_name_lbl') ?> <span style="color:var(--gold,#c9a84c)">*</span></label>
          <input type="text" name="name"
            value="<?= htmlspecialchars(currentUser()['name'] ?? ($_POST['name'] ?? '')) ?>"
            placeholder="Marie Jean" required autocomplete="name">
        </div>
        <div class="form-group">
          <label><?= t('contact_email_lbl') ?> <span style="color:var(--gold,#c9a84c)">*</span></label>
          <input type="email" name="email"
            value="<?= htmlspecialchars(currentUser()['email'] ?? ($_POST['email'] ?? '')) ?>"
            placeholder="ou@email.com" required autocomplete="email">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label><?= t('contact_phone_lbl') ?> <span style="color:var(--gray,#8a9ab0);font-weight:400">(<?= t('contact_optional') ?>)</span></label>
          <input type="tel" name="phone"
            value="<?= htmlspecialchars($_POST['phone'] ?? (currentUser()['telephone'] ?? '')) ?>"
            placeholder="+509 3xxx xxxx" autocomplete="tel">
          <div class="form-hint">📱 <?= t('contact_phone_hint') ?></div>
        </div>
        <div class="form-group">
          <label><?= t('contact_subject_lbl') ?> <span style="color:var(--gold,#c9a84c)">*</span></label>
          <select name="subject" required>
            <option value="">— <?= t('contact_subject_placeholder') ?> —</option>
            <option value="Kòmand" <?= ($_POST['subject']??'')==='Kòmand'?'selected':'' ?>>📦 <?= t('contact_subj_order') ?></option>
            <option value="Peman"  <?= ($_POST['subject']??'')==='Peman' ?'selected':'' ?>>💳 <?= t('contact_subj_payment') ?></option>
            <option value="Kont"   <?= ($_POST['subject']??'')==='Kont'  ?'selected':'' ?>>👤 <?= t('contact_subj_account') ?></option>
            <option value="Vandè"  <?= ($_POST['subject']??'')==='Vandè' ?'selected':'' ?>>🏪 <?= t('contact_subj_seller') ?></option>
            <option value="Livrezon" <?= ($_POST['subject']??'')==='Livrezon'?'selected':'' ?>>🚚 <?= t('contact_subj_delivery') ?></option>
            <option value="Ranbousman" <?= ($_POST['subject']??'')==='Ranbousman'?'selected':'' ?>>💰 <?= t('contact_subj_refund') ?></option>
            <option value="Lòt"   <?= ($_POST['subject']??'')==='Lòt'  ?'selected':'' ?>>💬 <?= t('contact_subj_other') ?></option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label><?= t('contact_message_lbl') ?> <span style="color:var(--gold,#c9a84c)">*</span></label>
        <textarea name="message"
          placeholder="<?= t('contact_message_placeholder') ?>"
          required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="btn-send">
        <i class="fas fa-paper-plane"></i> <?= t('contact_send_btn') ?>
      </button>
    </form>
    <?php endif; ?>

    <div class="contact-info">
      <div class="info-item"><i class="fas fa-clock"></i> <?= t('contact_info_response_time') ?></div>
      <div class="info-item"><i class="fas fa-shield-alt"></i> <?= t('contact_info_protected') ?></div>
      <div class="info-item"><i class="fab fa-whatsapp"></i> <?= t('contact_info_whatsapp') ?></div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>