<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = 'Kontakte Sipò — HorizonStore';
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name    = trim($_POST['name']    ?? '');
    $email   = trim($_POST['email']   ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!$name || !$email || !$subject || !$message) {
        $error = 'Tanpri ranpli tout chan yo.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Imel lan pa valid.';
    } else {
        try {
            $db = getDB();
            $db->prepare("INSERT INTO support_tickets (name, email, subject, message, created_at) VALUES (?, ?, ?, ?, NOW())")
               ->execute([$name, $email, $subject, $message]);
        } catch (Exception $e) { /* tablo a ka pa la */ }
        $success = 'Mesaj ou an voye! N ap reponn ou nan 24h.';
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
.form-group input,.form-group select,.form-group textarea{width:100%;background:var(--dark-3,#151c2b);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;padding:10px 14px;color:var(--white,#f5f5f0);font-size:.88rem;font-family:inherit;box-sizing:border-box;transition:border-color .2s}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:var(--gold,#c9a84c)}
.form-group textarea{resize:vertical;min-height:130px}
.btn-send{width:100%;padding:12px;background:var(--gold,#c9a84c);color:#111;border:none;border-radius:8px;font-size:.95rem;font-weight:700;cursor:pointer;transition:opacity .2s}
.btn-send:hover{opacity:.88}
.alert-success{background:rgba(76,175,125,.15);border:1px solid #4caf7d;color:#4caf7d;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:.9rem}
.alert-error{background:rgba(224,82,82,.15);border:1px solid #e05252;color:#ff8080;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:.9rem}
.contact-info{margin-top:30px;display:flex;gap:20px;flex-wrap:wrap}
.info-item{display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--gray,#8a9ab0)}
.info-item i{color:var(--gold,#c9a84c)}
</style>
<div class="contact-page">
  <div class="contact-card">
    <h1>📬 Kontakte Sipò</h1>
    <p class="sub">Ou gen yon kesyon oswa yon pwoblèm? N ap reponn ou vit.</p>
    <?php if($success): ?><div class="alert-success">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if($error): ?><div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <div class="form-group">
        <label>Non konplè</label>
        <input type="text" name="name" value="<?= htmlspecialchars(currentUser()['name'] ?? ($_POST['name'] ?? '')) ?>" placeholder="Pa egzanp: Marie Jean" required>
      </div>
      <div class="form-group">
        <label>Adrès imel</label>
        <input type="email" name="email" value="<?= htmlspecialchars(currentUser()['email'] ?? ($_POST['email'] ?? '')) ?>" placeholder="ou@email.com" required>
      </div>
      <div class="form-group">
        <label>Sijè</label>
        <select name="subject" required>
          <option value="">— Chwazi sijè —</option>
          <option value="Kòmann">Pwoblèm ak yon kòmann</option>
          <option value="Peman">Pwoblèm peman</option>
          <option value="Kont">Pwoblèm ak kont mwen</option>
          <option value="Vandè">Kesyon vandè</option>
          <option value="Lòt">Lòt</option>
        </select>
      </div>
      <div class="form-group">
        <label>Mesaj ou</label>
        <textarea name="message" placeholder="Dekri pwoblèm ou a oswa kesyon w lan..." required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
      </div>
      <button type="submit" class="btn-send"><i class="fas fa-paper-plane"></i> Voye mesaj</button>
    </form>
    <div class="contact-info">
      <div class="info-item"><i class="fas fa-clock"></i> Reponn nan 24h (Lendi–Vandredi)</div>
      <div class="info-item"><i class="fas fa-shield-alt"></i> Enfòmasyon ou pwoteje</div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
