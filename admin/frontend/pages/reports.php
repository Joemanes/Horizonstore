<?php
/**
 * HorizonStore — Rapò Pwofesyonèl Admin
 * admin/frontend/pages/reports.php
 */
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$db = getDB();

// Apèsi rapid pou tout platfòm nan (defo, anvan yo chwazi yon vandè)
$apercuGlobal = $db->query("
    SELECT COUNT(*) AS nb_actifs, COALESCE(SUM(stock*price),0) AS valeur_stock,
           SUM(CASE WHEN stock=0 THEN 1 ELSE 0 END) AS ruptures,
           SUM(CASE WHEN stock>0 AND stock<=COALESCE(low_stock_alert,5) THEN 1 ELSE 0 END) AS stock_bas
    FROM products WHERE is_active=1 AND admin_blocked=0
")->fetch(PDO::FETCH_ASSOC) ?: ['nb_actifs'=>0,'valeur_stock'=>0,'ruptures'=>0,'stock_bas'=>0];

// Lis tout vandè apwouve pou popil la
$sellers = $db->query("
    SELECT id, store_name FROM sellers WHERE status='APPROVED' ORDER BY store_name
")->fetchAll(PDO::FETCH_ASSOC);

$currentYear  = (int)date('Y');
$currentMonth = date('Y-m');
$currentQ     = (int)ceil((int)date('n')/3);
$currentHalf  = (int)date('n') <= 6 ? 1 : 2;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rapports — Admin HorizonStore</title>
<link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/style.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
body{background:var(--dark-1,#0f172a);color:var(--white,#f1f5f9);font-family:var(--font-b,'Inter',sans-serif);padding:0;margin:0}
.page-wrap{max-width:920px;margin:0 auto;padding:32px 20px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.5rem;font-weight:800;display:flex;align-items:center;gap:10px}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:rgba(255,255,255,.07);border:1px solid var(--border,#1e293b);border-radius:8px;color:var(--gray-lt,#94a3b8);font-size:.84rem;text-decoration:none;transition:all .2s}
.back-btn:hover{border-color:var(--gold,#c9a84c);color:var(--gold,#c9a84c)}

.rpt-hero{background:linear-gradient(135deg,#0b1523,#1a2433);border:1px solid var(--border,#334155);border-radius:16px;padding:24px;margin-bottom:22px}
.rpt-hero h2{font-size:1.25rem;font-weight:800;display:flex;align-items:center;gap:8px;margin-bottom:6px}
.rpt-hero p{font-size:.85rem;color:var(--gray-lt,#94a3b8)}
.rpt-apercu{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-top:16px}
.rpt-apercu-card{background:rgba(255,255,255,.04);border:1px solid var(--border,#334155);border-radius:10px;padding:12px 14px}
.rpt-apercu-lbl{font-size:.68rem;color:var(--gray-lt,#94a3b8);text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px}
.rpt-apercu-val{font-size:1.15rem;font-weight:800;color:var(--gold,#c9a84c)}

.rpt-card{background:var(--dark-2,#1e293b);border:1px solid var(--border,#334155);border-radius:14px;padding:24px;margin-bottom:20px}
.rpt-title{font-size:1.05rem;font-weight:800;color:var(--gold,#c9a84c);margin-bottom:6px;display:flex;align-items:center;gap:8px}
.rpt-subtitle{font-size:.82rem;color:var(--gray-lt,#94a3b8);margin-bottom:20px}
.step-lbl{font-size:.8rem;font-weight:700;color:var(--gray-lt,#94a3b8);text-transform:uppercase;letter-spacing:1px;margin-bottom:10px}

.scope-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px}
@media(max-width:600px){.scope-grid{grid-template-columns:1fr}}
.scope-card{background:#232640;border:2px solid var(--border,#334155);border-radius:12px;padding:14px 16px;cursor:pointer;transition:.2s;text-align:center}
.scope-card:hover{border-color:rgba(201,168,76,.4);background:rgba(201,168,76,.05)}
.scope-card.active{border-color:#c9a84c;background:rgba(201,168,76,.08)}
.scope-card input{position:absolute;opacity:0;width:0;height:0}
.scope-icon{font-size:1.3rem;margin-bottom:4px}
.scope-label{font-size:.86rem;font-weight:700}
.scope-desc{font-size:.72rem;color:var(--gray-lt,#94a3b8);margin-top:2px}

.seller-picker{display:none;margin-bottom:20px}
.seller-picker.show{display:block}

.period-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:20px}
.period-card{background:#232640;border:2px solid var(--border,#334155);border-radius:12px;padding:16px;cursor:pointer;transition:.2s;position:relative;text-align:center}
.period-card:hover{border-color:rgba(201,168,76,.4);background:rgba(201,168,76,.05)}
.period-card.active{border-color:#c9a84c;background:rgba(201,168,76,.08)}
.period-card input{position:absolute;opacity:0;width:0;height:0}
.period-icon{font-size:1.4rem;margin-bottom:6px}
.period-label{font-size:.86rem;font-weight:700}
.period-desc{font-size:.72rem;color:var(--gray-lt,#94a3b8)}

.sub-fields{display:none;background:#232640;border:1px solid var(--border,#334155);border-radius:10px;padding:16px;margin-bottom:20px;flex-wrap:wrap;gap:14px}
.sub-fields.show{display:flex}
.field-group{display:flex;flex-direction:column;gap:6px;min-width:130px}
.field-group label{font-size:.72rem;color:var(--gray-lt,#94a3b8);text-transform:uppercase;letter-spacing:.04em}
.field-group select, .field-group input{padding:9px 12px;border-radius:8px;border:1px solid var(--border,#334155);background:var(--dark-1,#0f172a);color:var(--white,#f1f5f9);font-size:.86rem;font-family:inherit}

.fmt-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px}
.fmt-btn{flex:1;min-width:150px;display:flex;align-items:center;justify-content:center;gap:8px;padding:13px 16px;border-radius:10px;border:1.5px solid;font-size:.9rem;font-weight:700;cursor:pointer;font-family:inherit;transition:.2s;text-decoration:none}
.fmt-pdf{border-color:rgba(239,71,111,.5);background:rgba(239,71,111,.07);color:#EF476F}
.fmt-pdf:hover{background:rgba(239,71,111,.18)}
.fmt-docx{border-color:rgba(67,97,238,.5);background:rgba(67,97,238,.07);color:#4361ee}
.fmt-docx:hover{background:rgba(67,97,238,.18)}
.fmt-xlsx{border-color:rgba(6,214,160,.5);background:rgba(6,214,160,.07);color:#06D6A0}
.fmt-xlsx:hover{background:rgba(6,214,160,.18)}
.rpt-info{font-size:.76rem;color:var(--gray-lt,#94a3b8);background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:10px 14px;margin-top:16px}
select.wide{width:100%;padding:10px 12px;border-radius:8px;border:1px solid var(--border,#334155);background:var(--dark-1,#0f172a);color:var(--white,#f1f5f9);font-size:.92rem;font-family:inherit}
</style>
</head>
<body>
<div class="page-wrap">

  <div class="page-header">
    <div class="page-title">📑 Rapports</div>
    <a href="dashboard.php" class="back-btn"><i class="fas fa-arrow-left"></i> Retour Dashboard</a>
  </div>

  <div class="rpt-hero">
    <h2>📑 Rapport Professionnel — <span id="scopeTitle">Plateforme Globale</span></h2>
    <p>Générez un rapport détaillé (stock, ventes, commissions) pour toute la plateforme ou pour un vendeur précis — téléchargeable en PDF, Word ou Excel.</p>
    <div class="rpt-apercu">
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl">Produits Actifs</div><div class="rpt-apercu-val"><?= number_format($apercuGlobal['nb_actifs']) ?></div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl">Valeur Stock</div><div class="rpt-apercu-val"><?= number_format($apercuGlobal['valeur_stock'],0,',',' ') ?> HTG</div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl">Ruptures</div><div class="rpt-apercu-val" style="color:#EF476F"><?= number_format($apercuGlobal['ruptures']) ?></div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl">Stock Bas</div><div class="rpt-apercu-val" style="color:#F59E0B"><?= number_format($apercuGlobal['stock_bas']) ?></div></div>
    </div>
  </div>

  <div class="rpt-card">
    <div class="rpt-title">🎯 Choisir la Portée du Rapport</div>
    <div class="rpt-subtitle">Un rapport global couvre tous les vendeurs, ou choisissez un vendeur précis.</div>

    <div class="scope-grid">
      <label class="scope-card active" data-s="all" onclick="setScope('all')">
        <input type="radio" name="scope" value="all" checked>
        <div class="scope-icon">🌍</div>
        <div class="scope-label">Toute la Plateforme</div>
        <div class="scope-desc">Tous les vendeurs combinés</div>
      </label>
      <label class="scope-card" data-s="seller" onclick="setScope('seller')">
        <input type="radio" name="scope" value="seller">
        <div class="scope-icon">🏪</div>
        <div class="scope-label">Un Vendeur Précis</div>
        <div class="scope-desc">Choisir dans la liste</div>
      </label>
    </div>

    <div class="seller-picker" id="sellerPicker">
      <div class="field-group" style="min-width:100%">
        <label>Vendeur</label>
        <select class="wide" id="f-seller" onchange="updateScopeTitle()">
          <?php foreach ($sellers as $s): ?>
          <option value="<?= (int)$s['id'] ?>"><?= esc($s['store_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <div class="rpt-card">
    <div class="rpt-title">🗓️ Choisir la Période</div>
    <div class="rpt-subtitle">Sélectionnez le type de période, précisez la date/mois/année si nécessaire, puis téléchargez.</div>

    <div class="step-lbl">1 · Type de Période</div>
    <div class="period-grid">
      <label class="period-card active" data-p="daily" onclick="setPeriode('daily')">
        <input type="radio" name="periode" value="daily" checked>
        <div class="period-icon">📅</div>
        <div class="period-label">Journalier</div>
        <div class="period-desc">Un jour précis</div>
      </label>
      <label class="period-card" data-p="weekly" onclick="setPeriode('weekly')">
        <input type="radio" name="periode" value="weekly">
        <div class="period-icon">📆</div>
        <div class="period-label">Hebdomadaire</div>
        <div class="period-desc">Une semaine</div>
      </label>
      <label class="period-card" data-p="monthly" onclick="setPeriode('monthly')">
        <input type="radio" name="periode" value="monthly">
        <div class="period-icon">🗓️</div>
        <div class="period-label">Mensuel</div>
        <div class="period-desc">Un mois</div>
      </label>
      <label class="period-card" data-p="quarterly" onclick="setPeriode('quarterly')">
        <input type="radio" name="periode" value="quarterly">
        <div class="period-icon">📊</div>
        <div class="period-label">Trimestriel</div>
        <div class="period-desc">3 mois</div>
      </label>
      <label class="period-card" data-p="semiannual" onclick="setPeriode('semiannual')">
        <input type="radio" name="periode" value="semiannual">
        <div class="period-icon">📈</div>
        <div class="period-label">Semestriel</div>
        <div class="period-desc">6 mois</div>
      </label>
      <label class="period-card" data-p="annual" onclick="setPeriode('annual')">
        <input type="radio" name="periode" value="annual">
        <div class="period-icon">🏆</div>
        <div class="period-label">Annuel</div>
        <div class="period-desc">Année complète</div>
      </label>
      <label class="period-card" data-p="custom" onclick="setPeriode('custom')">
        <input type="radio" name="periode" value="custom">
        <div class="period-icon">🎯</div>
        <div class="period-label">Personnalisé</div>
        <div class="period-desc">Dates au choix</div>
      </label>
    </div>

    <!-- Daily -->
    <div class="sub-fields show" id="fields-daily">
      <div class="field-group">
        <label>Date</label>
        <input type="date" id="f-date" value="<?= date('Y-m-d') ?>">
      </div>
    </div>

    <!-- Weekly -->
    <div class="sub-fields" id="fields-weekly">
      <div class="field-group">
        <label>Semaine</label>
        <input type="week" id="f-week" value="<?= date('o-\WW') ?>">
      </div>
    </div>

    <!-- Monthly -->
    <div class="sub-fields" id="fields-monthly">
      <div class="field-group">
        <label>Mois</label>
        <input type="month" id="f-month" value="<?= esc($currentMonth) ?>">
      </div>
    </div>

    <!-- Quarterly -->
    <div class="sub-fields" id="fields-quarterly">
      <div class="field-group">
        <label>Année</label>
        <input type="number" id="f-year-q" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
      <div class="field-group">
        <label>Trimestre</label>
        <select id="f-quarter">
          <option value="1" <?= $currentQ==1?'selected':'' ?>>T1 (Jan-Mar)</option>
          <option value="2" <?= $currentQ==2?'selected':'' ?>>T2 (Avr-Jun)</option>
          <option value="3" <?= $currentQ==3?'selected':'' ?>>T3 (Jul-Sep)</option>
          <option value="4" <?= $currentQ==4?'selected':'' ?>>T4 (Oct-Déc)</option>
        </select>
      </div>
    </div>

    <!-- Semiannual -->
    <div class="sub-fields" id="fields-semiannual">
      <div class="field-group">
        <label>Année</label>
        <input type="number" id="f-year-h" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
      <div class="field-group">
        <label>Semestre</label>
        <select id="f-half">
          <option value="1" <?= $currentHalf==1?'selected':'' ?>>1er Semestre</option>
          <option value="2" <?= $currentHalf==2?'selected':'' ?>>2e Semestre</option>
        </select>
      </div>
    </div>

    <!-- Annual -->
    <div class="sub-fields" id="fields-annual">
      <div class="field-group">
        <label>Année</label>
        <input type="number" id="f-year-a" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
    </div>

    <!-- Custom -->
    <div class="sub-fields" id="fields-custom">
      <div class="field-group">
        <label>Date de début</label>
        <input type="date" id="f-start" value="<?= date('Y-m-01') ?>">
      </div>
      <div class="field-group">
        <label>Date de fin</label>
        <input type="date" id="f-end" value="<?= date('Y-m-d') ?>">
      </div>
    </div>

    <div class="step-lbl">2 · Format de Téléchargement</div>
    <div class="fmt-btns">
      <button class="fmt-btn fmt-pdf" onclick="doReport('pdf')">
        <i class="fas fa-file-pdf"></i> PDF
      </button>
      <button class="fmt-btn fmt-docx" onclick="doReport('docx')">
        <i class="fas fa-file-word"></i> Word (.docx)
      </button>
      <button class="fmt-btn fmt-xlsx" onclick="doReport('xlsx')">
        <i class="fas fa-file-excel"></i> Excel (.xlsx)
      </button>
    </div>

    <div class="step-lbl">3 · Langue du Rapport</div>
    <div class="field-group">
      <select id="f-lang" class="wide">
        <option value="ht">🇭🇹 Kreyòl Ayisyen</option>
        <option value="fr" selected>🇫🇷 Français</option>
        <option value="en">🇺🇸 English</option>
        <option value="es">🇪🇸 Español</option>
      </select>
    </div>

    <div class="rpt-info">
      ℹ️ Le rapport inclut : résumé de stock, analyse par catégorie, meilleures ventes, alertes de stock bas/épuisé, historique des commandes de la période, et un résumé financier (commissions incluses).
    </div>
  </div>

  <div class="rpt-card">
    <div class="rpt-title">✍️ Signature Électronique</div>
    <div class="rpt-subtitle">Signez dans l'espace ci-dessous avant de télécharger — la signature apparaîtra sur le document final comme preuve de validation par un Admin.</div>
    <div style="background:#fff;border-radius:10px;padding:6px;display:inline-block">
      <canvas id="sigPad" width="500" height="160" style="border:2px dashed #94a3b8;border-radius:8px;touch-action:none;cursor:crosshair;display:block;max-width:100%"></canvas>
    </div>
    <div style="margin-top:10px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
      <button type="button" class="back-btn" onclick="clearSig()"><i class="fas fa-eraser"></i> Effacer la signature</button>
      <span id="sigStatus" style="font-size:.8rem;color:var(--gray-lt,#94a3b8)">Aucune signature pour le moment</span>
    </div>
  </div>

</div>

<iframe name="reportDownloadFrame" id="reportDownloadFrame" style="display:none"></iframe>
<form id="reportForm" method="POST" action="<?= SITE_URL ?>/admin/backend/export_report.php" target="reportDownloadFrame" style="display:none"></form>

<script>
var currentScope   = 'all';
var currentPeriode = 'daily';
var SELLER_NAMES = {};
<?php foreach ($sellers as $s): ?>
SELLER_NAMES[<?= (int)$s['id'] ?>] = <?= json_encode($s['store_name']) ?>;
<?php endforeach; ?>

function setScope(s) {
  currentScope = s;
  document.querySelectorAll('.scope-card').forEach(function(c){ c.classList.remove('active'); });
  document.querySelector('.scope-card[data-s="'+s+'"]').classList.add('active');
  document.getElementById('sellerPicker').classList.toggle('show', s === 'seller');
  updateScopeTitle();
}

function updateScopeTitle() {
  var el = document.getElementById('scopeTitle');
  if (currentScope === 'all') { el.textContent = 'Plateforme Globale'; return; }
  var sel = document.getElementById('f-seller');
  el.textContent = sel.options.length ? sel.options[sel.selectedIndex].text : 'Vendeur';
}

function setPeriode(p) {
  currentPeriode = p;
  document.querySelectorAll('.period-card').forEach(function(c){ c.classList.remove('active'); });
  document.querySelector('.period-card[data-p="'+p+'"]').classList.add('active');
  document.querySelectorAll('.sub-fields').forEach(function(f){ f.classList.remove('show'); });
  document.getElementById('fields-'+p).classList.add('show');
}

function doReport(fmt) {
  if (!window.hasSignature || !window.hasSignature()) {
    alert('⚠️ Veuillez signer dans l\'espace de signature avant de télécharger le rapport.');
    return;
  }
  var lang = document.getElementById('f-lang').value;
  var sellerId = (currentScope === 'seller') ? document.getElementById('f-seller').value : '';

  var params = {
    format: fmt,
    periode: currentPeriode,
    rlang: lang,
    seller_id: sellerId,
    signature_data: window.getSignatureData(),
    _csrf: <?= json_encode(csrfToken()) ?>
  };

  if (currentPeriode === 'daily') {
    params.date = document.getElementById('f-date').value;
  } else if (currentPeriode === 'weekly') {
    params.week = document.getElementById('f-week').value;
  } else if (currentPeriode === 'monthly') {
    params.month = document.getElementById('f-month').value;
  } else if (currentPeriode === 'quarterly') {
    params.year = document.getElementById('f-year-q').value;
    params.quarter = document.getElementById('f-quarter').value;
  } else if (currentPeriode === 'semiannual') {
    params.year = document.getElementById('f-year-h').value;
    params.half = document.getElementById('f-half').value;
  } else if (currentPeriode === 'annual') {
    params.year = document.getElementById('f-year-a').value;
  } else if (currentPeriode === 'custom') {
    var s = document.getElementById('f-start').value, e = document.getElementById('f-end').value;
    if (!s || !e) { alert('⚠️ Veuillez choisir les deux dates.'); return; }
    if (s > e) { alert('⚠️ La date de début doit précéder la date de fin.'); return; }
    params.start = s; params.end = e;
  }

  var form = document.getElementById('reportForm');
  form.innerHTML = '';
  Object.keys(params).forEach(function(k){
    var inp = document.createElement('input');
    inp.type = 'hidden'; inp.name = k; inp.value = params[k];
    form.appendChild(inp);
  });
  form.submit();
}

// ── Pad Siyati Elektwonik (canvas) ──
(function(){
  var canvas = document.getElementById('sigPad');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
  ctx.strokeStyle = '#0f172a'; ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round';

  var drawing = false, hasSig = false, last = null;
  var statusEl = document.getElementById('sigStatus');

  function getPos(e) {
    var rect = canvas.getBoundingClientRect();
    var scaleX = canvas.width / rect.width, scaleY = canvas.height / rect.height;
    var cx = (e.touches ? e.touches[0].clientX : e.clientX);
    var cy = (e.touches ? e.touches[0].clientY : e.clientY);
    return { x: (cx - rect.left) * scaleX, y: (cy - rect.top) * scaleY };
  }
  function start(e) { e.preventDefault(); drawing = true; last = getPos(e); }
  function move(e) {
    if (!drawing) return;
    e.preventDefault();
    var p = getPos(e);
    ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
    last = p; hasSig = true;
    if (statusEl) { statusEl.textContent = 'Signature enregistrée ✓'; statusEl.style.color = '#16a34a'; }
  }
  function end() { drawing = false; }

  canvas.addEventListener('mousedown', start);
  canvas.addEventListener('mousemove', move);
  window.addEventListener('mouseup', end);
  canvas.addEventListener('touchstart', start, {passive:false});
  canvas.addEventListener('touchmove', move, {passive:false});
  canvas.addEventListener('touchend', end);

  window.clearSig = function() {
    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
    hasSig = false;
    if (statusEl) { statusEl.textContent = 'Aucune signature pour le moment'; statusEl.style.color = ''; }
  };
  window.hasSignature = function() { return hasSig; };
  window.getSignatureData = function() { return hasSig ? canvas.toDataURL('image/png') : ''; };
})();

updateScopeTitle();
</script>
</body>
</html>
