<?php
/**
 * admin/payment_settings.php
 * Panel konfigirasyon metòd pèman yo
 * Aksè: admin/index.php?panel=payment_settings  OU  dirèkteman admin/payment_settings.php
 */
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();
$db = getDB();

$msg = '';
$err = '';

// ── Tretman fòm ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = $_POST['action'] ?? '';

    // Toggle aktif/inaktif
    if ($action === 'toggle') {
        $id  = trim($_POST['method_id'] ?? '');
        $val = intval($_POST['is_active'] ?? 0);
        $db->prepare("UPDATE payment_settings SET is_active=?, updated_at=NOW() WHERE id=?")
           ->execute([$val, $id]);
        $msg = 'Estati ' . htmlspecialchars($id) . ' mete ajou.';
    }

    // Sove konfigirasyon yon metòd
    elseif ($action === 'save') {
        $id          = trim($_POST['method_id']   ?? '');
        $phone       = trim($_POST['phone']        ?? '');
        $description = trim($_POST['description']  ?? '');
        $api_key     = trim($_POST['api_key']      ?? '');
        $api_secret  = trim($_POST['api_secret']   ?? '');
        $api_mode    = $_POST['api_mode'] === 'live' ? 'live' : 'sandbox';
        $is_active   = intval($_POST['is_active']  ?? 0);
        $sort_order  = intval($_POST['sort_order'] ?? 0);

        $db->prepare("
            UPDATE payment_settings SET
                phone=?, description=?, api_key=?, api_secret=?,
                api_mode=?, is_active=?, sort_order=?, updated_at=NOW()
            WHERE id=?
        ")->execute([$phone, $description, $api_key, $api_secret,
                     $api_mode, $is_active, $sort_order, $id]);

        $msg = '✅ ' . htmlspecialchars($id) . ' konfigire ak siksè.';
    }
}

// ── Chaje tout metòd yo ──────────────────────────────────────
$methods = $db->query("SELECT * FROM payment_settings ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

// ── Koulè badge pou chak metòd ───────────────────────────────
$colors = [
    'MONCASH_API' => '#0096d6', 'MONCASH' => '#0096d6',
    'NATCASH'     => '#f97316', 'LAJAN_KAY' => '#10b981',
    'VIREMENT'    => '#6366f1',
    'STRIPE'      => '#635bff',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Konfigirasyon Pèman — HorizonStore Admin</title>
<link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body { background: var(--dark); color: var(--text); font-family: var(--font-b); }
.pm-wrap { max-width: 900px; margin: 32px auto; padding: 0 16px 60px; }
.pm-header { margin-bottom: 28px; }
.pm-header h1 { font-size: 1.4rem; font-weight: 800; display: flex; align-items: center; gap: 10px; }
.pm-header p  { font-size: .85rem; color: var(--gray); margin-top: 5px; }

/* Card metòd */
.pm-card {
    background: var(--dark-2);
    border: 1px solid var(--border);
    border-radius: 12px;
    margin-bottom: 14px;
    overflow: hidden;
    transition: border-color .2s;
}
.pm-card.active-card { border-color: rgba(201,168,76,.35); }

.pm-card-head {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 20px;
    cursor: pointer;
    user-select: none;
}
.pm-icon {
    width: 40px; height: 40px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.3rem;
    flex-shrink: 0;
}
.pm-info { flex: 1; }
.pm-info strong { font-size: .95rem; font-weight: 700; color: var(--text); }
.pm-info span   { display: block; font-size: .76rem; color: var(--gray); margin-top: 2px; }
.pm-badge {
    font-size: .65rem; font-weight: 700; padding: 3px 9px;
    border-radius: 20px; flex-shrink: 0;
}
.pm-badge.api   { background: rgba(99,91,255,.15); color: #a78bfa; }
.pm-badge.manual{ background: rgba(16,185,129,.12); color: #4caf7d; }
.pm-toggle-arrow { color: var(--gray); font-size: .8rem; transition: transform .2s; }
.pm-toggle-arrow.open { transform: rotate(180deg); }

/* Toggle switch */
.pm-switch { display: flex; align-items: center; gap: 8px; }
.switch {
    position: relative; width: 42px; height: 24px; flex-shrink: 0;
}
.switch input { opacity: 0; width: 0; height: 0; }
.slider {
    position: absolute; cursor: pointer; inset: 0;
    background: var(--dark-3); border-radius: 24px;
    transition: .2s; border: 1px solid var(--border);
}
.slider:before {
    content: ''; position: absolute;
    width: 16px; height: 16px; border-radius: 50%;
    left: 3px; top: 3px;
    background: var(--gray); transition: .2s;
}
input:checked + .slider { background: #10b981; border-color: #10b981; }
input:checked + .slider:before { transform: translateX(18px); background: #fff; }

/* Form konfigirasyon */
.pm-form {
    display: none;
    padding: 0 20px 20px;
    border-top: 1px solid var(--border);
}
.pm-form.open { display: block; }
.pm-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 16px; }
@media(max-width:600px) { .pm-form-grid { grid-template-columns: 1fr; } }
.pm-field { display: flex; flex-direction: column; gap: 5px; }
.pm-field label {
    font-size: .72rem; font-weight: 700; color: var(--gray);
    text-transform: uppercase; letter-spacing: .05em;
}
.pm-input {
    padding: 10px 13px;
    background: var(--dark-3);
    border: 1.5px solid var(--border);
    color: var(--text);
    border-radius: 8px;
    font-size: .85rem;
    outline: none;
    transition: border-color .18s;
    font-family: var(--font-b);
    width: 100%;
    box-sizing: border-box;
}
.pm-input:focus { border-color: var(--gold); }
.pm-input.secret { font-family: monospace; letter-spacing: .05em; }

.pm-mode-row { display: flex; gap: 10px; margin-top: 4px; }
.mode-btn {
    flex: 1; padding: 9px; border-radius: 8px;
    border: 1.5px solid var(--border);
    background: transparent; color: var(--gray);
    font-size: .80rem; font-weight: 600; cursor: pointer;
    transition: all .18s; font-family: var(--font-b);
}
.mode-btn.sandbox.active { border-color: #f59e0b; color: #f59e0b; background: rgba(245,158,11,.08); }
.mode-btn.live.active    { border-color: #10b981; color: #10b981; background: rgba(16,185,129,.08); }

.pm-save-btn {
    margin-top: 16px;
    padding: 10px 24px;
    background: var(--gold);
    color: var(--dark);
    border: none;
    border-radius: 8px;
    font-weight: 700;
    font-size: .88rem;
    cursor: pointer;
    transition: all .18s;
    font-family: var(--font-b);
}
.pm-save-btn:hover { background: var(--gold-lt); }

.pm-hint {
    font-size: .74rem; color: var(--gray);
    padding: 8px 11px;
    background: rgba(255,255,255,.03);
    border-radius: 6px;
    border-left: 3px solid var(--border-lt);
    margin-top: 6px;
}
.pm-hint a { color: var(--gold); }

/* Flash msg */
.pm-flash {
    padding: 12px 16px; border-radius: 9px;
    font-size: .85rem; margin-bottom: 18px;
    background: rgba(16,185,129,.1);
    border: 1px solid rgba(16,185,129,.25);
    color: #4caf7d;
}
</style>
</head>
<body>
<div class="pm-wrap">

  <div class="pm-header">
    <h1><i class="fas fa-credit-card" style="color:var(--gold)"></i> Konfigirasyon Metòd Pèman</h1>
    <p>Aktive, dezaktive, epi konfigire chak metòd pèman. Done yo sove nan BD — pa bezwen touche kòd.</p>
  </div>

  <?php if ($msg): ?>
  <div class="pm-flash"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <?php foreach ($methods as $m):
    $color   = $colors[$m['id']] ?? '#888';
    $isApi   = $m['type'] === 'api';
    $isActive= (bool)$m['is_active'];
  ?>
  <div class="pm-card <?= $isActive ? 'active-card' : '' ?>" id="card-<?= $m['id'] ?>">

    <!-- Tèt card -->
    <div class="pm-card-head" onclick="toggleForm('<?= $m['id'] ?>')">
      <div class="pm-icon" style="background:<?= $color ?>22;color:<?= $color ?>">
        <?= $m['icon'] ?>
      </div>
      <div class="pm-info">
        <strong><?= htmlspecialchars($m['label']) ?></strong>
        <span><?= $isApi ? 'API Otomatik' : 'Manyèl (screenshot)' ?> · <?= $m['currency'] ?></span>
      </div>
      <span class="pm-badge <?= $isApi ? 'api' : 'manual' ?>">
        <?= $isApi ? 'API' : 'MANYÈL' ?>
      </span>

      <!-- Toggle aktif/inaktif -->
      <form method="POST" onclick="event.stopPropagation()" style="margin:0">
        <input type="hidden" name="_csrf"      value="<?= csrfToken() ?>">
        <input type="hidden" name="action"     value="toggle">
        <input type="hidden" name="method_id"  value="<?= $m['id'] ?>">
        <div class="pm-switch">
          <label class="switch">
            <input type="checkbox" name="is_active" value="1"
                   <?= $isActive ? 'checked' : '' ?>
                   onchange="this.form.submit()">
            <span class="slider"></span>
          </label>
          <span style="font-size:.75rem;color:var(--gray)"><?= $isActive ? 'Aktif' : 'Inaktif' ?></span>
        </div>
      </form>

      <i class="fas fa-chevron-down pm-toggle-arrow" id="arrow-<?= $m['id'] ?>"></i>
    </div>

    <!-- Fòm konfigirasyon -->
    <form class="pm-form" id="form-<?= $m['id'] ?>" method="POST">
      <input type="hidden" name="_csrf"     value="<?= csrfToken() ?>">
      <input type="hidden" name="action"    value="save">
      <input type="hidden" name="method_id" value="<?= $m['id'] ?>">

      <?php if ($isApi): ?>
      <!-- ── SEKSYON API ── -->
      <div style="margin-top:16px;margin-bottom:8px;font-size:.80rem;font-weight:700;color:var(--text);text-transform:uppercase;letter-spacing:.06em">
        🔑 Credential API
      </div>
      <div class="pm-form-grid">
        <div class="pm-field" style="grid-column:1/-1">
          <label>Client ID / API Key</label>
          <input class="pm-input secret" type="text" name="api_key"
                 value="<?= htmlspecialchars($m['api_key'] ?? '') ?>"
                 placeholder="Client ID ou a...">
        </div>
        <div class="pm-field" style="grid-column:1/-1">
          <label>Client Secret / API Secret</label>
          <input class="pm-input secret" type="password" name="api_secret"
                 value="<?= htmlspecialchars($m['api_secret'] ?? '') ?>"
                 placeholder="Client Secret ou a..." autocomplete="off">
          <small style="color:var(--gray);font-size:.70rem">🔒 Kripte nan BD, pa parèt nan kòd</small>
        </div>
      </div>

      <!-- Mod sandbox / live -->
      <div class="pm-field" style="margin-top:14px">
        <label>Anviwonman</label>
        <input type="hidden" name="api_mode" id="apiMode-<?= $m['id'] ?>" value="<?= $m['api_mode'] ?? 'sandbox' ?>">
        <div class="pm-mode-row">
          <button type="button" class="mode-btn sandbox <?= ($m['api_mode']??'sandbox')==='sandbox' ? 'active' : '' ?>"
                  onclick="setMode('<?= $m['id'] ?>', 'sandbox')">
            🧪 Sandbox (Tès)
          </button>
          <button type="button" class="mode-btn live <?= ($m['api_mode']??'sandbox')==='live' ? 'active' : '' ?>"
                  onclick="setMode('<?= $m['id'] ?>', 'live')">
            🚀 Live (Production)
          </button>
        </div>
      </div>

      <?php if ($m['id'] === 'MONCASH_API'): ?>
      <div class="pm-hint" style="margin-top:12px">
        📌 <strong>MonCash:</strong> Jwenn credential ou yo nan
        <a href="https://moncashbutton.digicelgroup.com/Moncash-business/Login.jsp" target="_blank">
          Moncash Business Portal
        </a>.<br>
        Mete URL Alèt la: <code style="color:var(--gold)"><?= SITE_URL ?>/moncashPay/return.php</code>
      </div>

      <?php elseif ($m['id'] === 'STRIPE'): ?>
      <div class="pm-hint" style="margin-top:12px">
        📌 <strong>Stripe:</strong> Jwenn kle yo nan
        <a href="https://dashboard.stripe.com/apikeys" target="_blank">Stripe Dashboard → API Keys</a>.
        Itilize <em>pk_test_</em> / <em>sk_test_</em> pou sandbox.
      </div>
      <?php endif; ?>

      <?php else: ?>
      <!-- ── SEKSYON MANYÈL ── -->
      <div class="pm-form-grid" style="margin-top:16px">
        <div class="pm-field">
          <label>Nimewo Telefòn / Kont</label>
          <input class="pm-input" type="text" name="phone"
                 value="<?= htmlspecialchars($m['phone'] ?? '') ?>"
                 placeholder="+509 xxxx-xxxx">
        </div>
        <div class="pm-field">
          <label>Deskripsyon (vizib pou kliyan)</label>
          <input class="pm-input" type="text" name="description"
                 value="<?= htmlspecialchars($m['description'] ?? '') ?>"
                 placeholder="Voye nan: +509 ...">
        </div>
      </div>
      <?php endif; ?>

      <!-- Odre afichaj -->
      <div class="pm-field" style="max-width:120px;margin-top:14px">
        <label>Odre Afichaj</label>
        <input class="pm-input" type="number" name="sort_order"
               value="<?= intval($m['sort_order']) ?>" min="0" max="99">
      </div>

      <!-- Aktif checkbox -->
      <div style="display:flex;align-items:center;gap:8px;margin-top:14px">
        <input type="checkbox" name="is_active" value="1" id="sa-<?= $m['id'] ?>"
               <?= $isActive ? 'checked' : '' ?> style="accent-color:var(--gold);width:15px;height:15px">
        <label for="sa-<?= $m['id'] ?>" style="font-size:.82rem;color:var(--gray-lt);cursor:pointer">
          Metòd aktif (vizib nan checkout)
        </label>
      </div>

      <button type="submit" class="pm-save-btn">
        <i class="fas fa-save"></i> Sove Konfigirasyon
      </button>
    </form>
  </div>
  <?php endforeach; ?>

</div>

<script>
function toggleForm(id) {
    var form  = document.getElementById('form-' + id);
    var arrow = document.getElementById('arrow-' + id);
    var isOpen = form.classList.contains('open');
    // Femen tout lòt yo
    document.querySelectorAll('.pm-form').forEach(function(f) { f.classList.remove('open'); });
    document.querySelectorAll('.pm-toggle-arrow').forEach(function(a) { a.classList.remove('open'); });
    if (!isOpen) {
        form.classList.add('open');
        arrow.classList.add('open');
    }
}
function setMode(id, mode) {
    document.getElementById('apiMode-' + id).value = mode;
    var btns = document.querySelectorAll('#form-' + id + ' .mode-btn');
    btns.forEach(function(b) { b.classList.remove('active'); });
    var target = document.querySelector('#form-' + id + ' .mode-btn.' + mode);
    if (target) target.classList.add('active');
}
</script>
</body>
</html>