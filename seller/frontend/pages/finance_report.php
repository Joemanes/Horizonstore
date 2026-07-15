<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireLogin();

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$db   = getDB();
$user = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();
if (!$seller) { header("Location: " . SITE_URL . "/seller/frontend/pages/application.php"); exit; }

$pageTitle = 'Relve Bank — ' . htmlspecialchars($seller['store_name']);

$currentYear  = (int)date('Y');
$currentMonth = date('Y-m');
$currentQ     = (int)ceil((int)date('n')/3);
$currentHalf  = (int)date('n') <= 6 ? 1 : 2;
$currentWeek  = date('o-\WW');

include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
  .fr-wrap{max-width:880px;margin:0 auto;padding:24px 16px 60px}
  .fr-card{background:var(--card-bg,#161a2e);border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:26px;margin-bottom:20px}
  .fr-title{font-size:1.3rem;font-weight:800;margin-bottom:4px}
  .fr-sub{color:#94a3b8;font-size:.9rem;margin-bottom:22px}
  .fr-step{font-size:.78rem;font-weight:700;letter-spacing:.04em;color:#FFB703;text-transform:uppercase;margin:20px 0 10px}
  .fr-step:first-child{margin-top:0}
  .fr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
  .fr-field label{font-size:.78rem;color:#94a3b8;display:block;margin-bottom:5px}
  .fr-field select, .fr-field input{width:100%;padding:10px 12px;border-radius:8px;border:1px solid rgba(255,255,255,.14);background:#1e2340;color:#e2e8f0;font-size:.9rem}
  .fr-radio-group{display:flex;gap:10px;flex-wrap:wrap}
  .fr-radio-opt{flex:1;min-width:130px;border:1px solid rgba(255,255,255,.14);border-radius:10px;padding:12px;cursor:pointer;text-align:center;transition:.15s}
  .fr-radio-opt.active{border-color:#FFB703;background:rgba(255,183,3,.1)}
  .fr-radio-opt input{display:none}
  .fr-radio-opt .ico{font-size:1.3rem;margin-bottom:4px}
  .fr-radio-opt .lbl{font-size:.82rem;font-weight:600}
  .sig-canvas-wrap{border:2px dashed rgba(255,255,255,.18);border-radius:10px;background:#fff;overflow:hidden;position:relative}
  #sigCanvas{width:100%;height:150px;display:block;touch-action:none;cursor:crosshair}
  .sig-placeholder{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);color:#94a3b8;font-size:.85rem;pointer-events:none}
  .sig-actions{display:flex;justify-content:space-between;align-items:center;margin-top:8px}
  .sig-clear{background:none;border:none;color:#f87171;font-size:.8rem;cursor:pointer;font-weight:600}
  .fr-check{display:flex;align-items:flex-start;gap:8px;font-size:.82rem;color:#cbd5e1;margin-top:14px}
  .fr-check input{margin-top:3px}
  .fr-fmt-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
  .fr-fmt-btn{flex:1;min-width:140px;padding:14px;border-radius:10px;border:none;font-weight:700;font-size:.9rem;cursor:pointer;color:#fff;display:flex;align-items:center;justify-content:center;gap:8px}
  .fr-fmt-btn:disabled{opacity:.4;cursor:not-allowed}
  .fr-fmt-btn.pdf{background:#dc2626}
  .fr-fmt-btn.docx{background:#2563eb}
  .fr-fmt-btn.xlsx{background:#16a34a}
  .fr-back{color:#94a3b8;font-size:.85rem;text-decoration:none;display:inline-flex;align-items:center;gap:6px;margin-bottom:16px}
  .fr-preview-btn{width:100%;margin-top:22px;padding:12px;border-radius:10px;border:1px solid rgba(255,183,3,.5);background:rgba(255,183,3,.08);color:#FFB703;font-weight:700;font-size:.9rem;cursor:pointer}
  .fr-preview-btn:hover{background:rgba(255,183,3,.16)}
  .fr-modal-overlay{position:fixed;inset:0;background:rgba(2,6,23,.72);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px}
  .fr-modal-box{background:#161a2e;border-radius:16px;border:1px solid rgba(255,255,255,.1);width:100%;max-width:900px;max-height:92vh;display:flex;flex-direction:column;overflow:hidden}
  .fr-modal-head{display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid rgba(255,255,255,.08);font-weight:700}
  .fr-modal-close{background:none;border:none;color:#94a3b8;font-size:1.1rem;cursor:pointer;line-height:1}
  .fr-modal-body{flex:1;overflow:auto;background:#0b0e1c;min-height:300px;display:flex}
  #fr-preview-iframe{width:100%;min-height:520px;border:none;background:#fff}
  .fr-preview-loading{margin:auto;color:#94a3b8;font-size:.9rem;padding:40px}
  .fr-modal-foot{padding:12px 18px;border-top:1px solid rgba(255,255,255,.08);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
  .fr-modal-note{font-size:.75rem;color:#94a3b8;max-width:280px}
  .fr-modal-actions{display:flex;gap:8px;flex-wrap:wrap}
  .fr-modal-actions .fr-fmt-btn{flex:none;min-width:0;padding:9px 14px;font-size:.82rem}
</style>

<div class="fr-wrap">
  <a href="<?= SITE_URL ?>/seller/frontend/pages/wallet.php" class="fr-back">← Retounen nan Pòtfèy</a>

  <div class="fr-card">
    <div class="fr-title">🏦 Relve Bank — Retrè / Depo</div>
    <div class="fr-sub">Jenere yon deklarasyon finansye ofisyèl pou mouvman kont ou, ak siyati elektwonik ki sètifye dokiman an.</div>

    <div class="fr-step">1 · Tip Tranzaksyon</div>
    <div class="fr-radio-group">
      <label class="fr-radio-opt active" data-v="both">
        <input type="radio" name="mvttype" value="both" checked>
        <div class="ico">🔁</div><div class="lbl">Retrè + Depo</div>
      </label>
      <label class="fr-radio-opt" data-v="withdrawal">
        <input type="radio" name="mvttype" value="withdrawal">
        <div class="ico">📤</div><div class="lbl">Sèlman Retrè</div>
      </label>
      <label class="fr-radio-opt" data-v="deposit">
        <input type="radio" name="mvttype" value="deposit">
        <div class="ico">📥</div><div class="lbl">Sèlman Depo</div>
      </label>
    </div>

    <div class="fr-step">2 · Peryòd</div>
    <div class="fr-grid">
      <div class="fr-field">
        <label>Tip Peryòd</label>
        <select id="fr-periode" onchange="frToggleFields()">
          <option value="monthly" selected>Mansyèl</option>
          <option value="daily">Jounalye</option>
          <option value="weekly">Ebdomadè</option>
          <option value="quarterly">Trimès</option>
          <option value="semiannual">Semès</option>
          <option value="annual">Anyèl</option>
          <option value="custom">Pèsonalize</option>
        </select>
      </div>
      <div class="fr-field" id="fr-fields-monthly">
        <label>Mwa</label>
        <input type="month" id="fr-month" value="<?= esc($currentMonth) ?>">
      </div>
      <div class="fr-field" id="fr-fields-daily" style="display:none">
        <label>Dat</label>
        <input type="date" id="fr-date" value="<?= date('Y-m-d') ?>">
      </div>
      <div class="fr-field" id="fr-fields-weekly" style="display:none">
        <label>Semèn</label>
        <input type="week" id="fr-week" value="<?= esc($currentWeek) ?>">
      </div>
      <div class="fr-field" id="fr-fields-quarterly" style="display:none">
        <label>Ane / Trimès</label>
        <div style="display:flex;gap:6px">
          <input type="number" id="fr-year-q" value="<?= $currentYear ?>" min="2020" max="2100">
          <select id="fr-quarter">
            <option value="1" <?= $currentQ==1?'selected':'' ?>>T1</option>
            <option value="2" <?= $currentQ==2?'selected':'' ?>>T2</option>
            <option value="3" <?= $currentQ==3?'selected':'' ?>>T3</option>
            <option value="4" <?= $currentQ==4?'selected':'' ?>>T4</option>
          </select>
        </div>
      </div>
      <div class="fr-field" id="fr-fields-semiannual" style="display:none">
        <label>Ane / Semès</label>
        <div style="display:flex;gap:6px">
          <input type="number" id="fr-year-h" value="<?= $currentYear ?>" min="2020" max="2100">
          <select id="fr-half">
            <option value="1" <?= $currentHalf==1?'selected':'' ?>>1ye</option>
            <option value="2" <?= $currentHalf==2?'selected':'' ?>>2yèm</option>
          </select>
        </div>
      </div>
      <div class="fr-field" id="fr-fields-annual" style="display:none">
        <label>Ane</label>
        <input type="number" id="fr-year-a" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
      <div class="fr-field" id="fr-fields-custom" style="display:none;grid-column:1/-1">
        <label>Dat Kòmansman / Fen</label>
        <div style="display:flex;gap:6px">
          <input type="date" id="fr-start" value="<?= date('Y-m-01') ?>">
          <input type="date" id="fr-end" value="<?= date('Y-m-d') ?>">
        </div>
      </div>
      <div class="fr-field">
        <label>Lang Dokiman an</label>
        <select id="fr-lang">
          <option value="ht" selected>🇭🇹 Kreyòl</option>
          <option value="fr">🇫🇷 Français</option>
          <option value="en">🇺🇸 English</option>
          <option value="es">🇪🇸 Español</option>
        </select>
      </div>
    </div>

    <div class="fr-step">3 · Siyen Dokiman an</div>
    <div class="sig-canvas-wrap">
      <canvas id="sigCanvas"></canvas>
      <div class="sig-placeholder" id="sigPlaceholder">✍️ Siyen isit la ak sourit oswa dwèt ou</div>
    </div>
    <div class="sig-actions">
      <span style="font-size:.75rem;color:#94a3b8">Siyati sa a ap parèt sou dokiman an, akote yon kòd verifikasyon HorizonStore.</span>
      <button type="button" class="sig-clear" onclick="frClearSig()">🗑️ Efase</button>
    </div>
    <label class="fr-check">
      <input type="checkbox" id="fr-certify">
      Mwen, <?= esc(trim(($user['prenom'] ?? '') . ' ' . ($user['name'] ?? '')) ?: $seller['store_name']) ?>, sètifye enfòmasyon nan dokiman sa a egzat e mwen siyen li elektwonikman.
    </label>

    <button type="button" class="fr-preview-btn" id="btn-preview" onclick="frPreview()">👁️ Apèsi dokiman an</button>

    <div class="fr-fmt-btns">
      <button type="button" class="fr-fmt-btn pdf" id="btn-pdf" onclick="frDownload('pdf')"><i class="fas fa-file-pdf"></i> PDF</button>
      <button type="button" class="fr-fmt-btn docx" id="btn-docx" onclick="frDownload('docx')"><i class="fas fa-file-word"></i> Word (.docx)</button>
      <button type="button" class="fr-fmt-btn xlsx" id="btn-xlsx" onclick="frDownload('xlsx')"><i class="fas fa-file-excel"></i> Excel (.xlsx)</button>
    </div>
  </div>
</div>

<!-- ── Modal Apèsi ── -->
<div id="fr-preview-modal" class="fr-modal-overlay" style="display:none">
  <div class="fr-modal-box">
    <div class="fr-modal-head">
      <span>👁️ Apèsi Relve Bank</span>
      <button type="button" class="fr-modal-close" onclick="frClosePreview()">✕</button>
    </div>
    <div class="fr-modal-body">
      <div id="fr-preview-loading" class="fr-preview-loading">⏳ Ap chaje apèsi a...</div>
      <iframe id="fr-preview-iframe" style="display:none" title="Apèsi Relve Bank"></iframe>
    </div>
    <div class="fr-modal-foot">
      <span class="fr-modal-note">Verifye enfòmasyon yo anvan w telechaje. Sa a se yon apèsi, pa dokiman final la.</span>
      <div class="fr-modal-actions">
        <button type="button" class="fr-fmt-btn pdf" onclick="frDownload('pdf')"><i class="fas fa-file-pdf"></i> PDF</button>
        <button type="button" class="fr-fmt-btn docx" onclick="frDownload('docx')"><i class="fas fa-file-word"></i> Word</button>
        <button type="button" class="fr-fmt-btn xlsx" onclick="frDownload('xlsx')"><i class="fas fa-file-excel"></i> Excel</button>
      </div>
    </div>
  </div>
</div>

<form id="frForm" method="POST" action="<?= SITE_URL ?>/seller/backend/export_finance_report.php" target="_blank" style="display:none">
  <input type="hidden" name="format" id="in-format">
  <input type="hidden" name="periode" id="in-periode">
  <input type="hidden" name="mvttype" id="in-mvttype">
  <input type="hidden" name="lang" id="in-lang">
  <input type="hidden" name="date" id="in-date">
  <input type="hidden" name="week" id="in-week">
  <input type="hidden" name="month" id="in-month">
  <input type="hidden" name="year" id="in-year">
  <input type="hidden" name="quarter" id="in-quarter">
  <input type="hidden" name="half" id="in-half">
  <input type="hidden" name="start" id="in-start">
  <input type="hidden" name="end" id="in-end">
  <input type="hidden" name="signature_png" id="in-signature">
</form>

<!-- Fòm kache separe ki poste (via iframe) bay endpoint APÈSI a, pou nou pa louvri yon lonlèt tab pou sa -->
<form id="frPreviewForm" method="POST" action="<?= SITE_URL ?>/seller/backend/preview_finance_report.php" target="fr-preview-iframe" style="display:none">
  <input type="hidden" name="periode" id="pv-periode">
  <input type="hidden" name="mvttype" id="pv-mvttype">
  <input type="hidden" name="lang" id="pv-lang">
  <input type="hidden" name="date" id="pv-date">
  <input type="hidden" name="week" id="pv-week">
  <input type="hidden" name="month" id="pv-month">
  <input type="hidden" name="year" id="pv-year">
  <input type="hidden" name="quarter" id="pv-quarter">
  <input type="hidden" name="half" id="pv-half">
  <input type="hidden" name="start" id="pv-start">
  <input type="hidden" name="end" id="pv-end">
  <input type="hidden" name="signature_png" id="pv-signature">
</form>

<script>
// ── Radio-style tip tranzaksyon ──
document.querySelectorAll('.fr-radio-opt').forEach(function(opt){
  opt.addEventListener('click', function(){
    document.querySelectorAll('.fr-radio-opt').forEach(function(o){ o.classList.remove('active'); });
    opt.classList.add('active');
    opt.querySelector('input').checked = true;
  });
});

function frToggleFields() {
  var p = document.getElementById('fr-periode').value;
  ['daily','weekly','monthly','quarterly','semiannual','annual','custom'].forEach(function(k){
    var el = document.getElementById('fr-fields-'+k);
    if (el) el.style.display = (k===p) ? '' : 'none';
  });
}

// ── Siyati Canvas ──
var canvas = document.getElementById('sigCanvas');
var ctx = canvas.getContext('2d');
var drawing = false, hasDrawn = false;
var placeholder = document.getElementById('sigPlaceholder');

function resizeCanvas() {
  var ratio = window.devicePixelRatio || 1;
  var rect = canvas.getBoundingClientRect();
  canvas.width = rect.width * ratio;
  canvas.height = rect.height * ratio;
  ctx.scale(ratio, ratio);
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, rect.width, rect.height);
  ctx.strokeStyle = '#0f172a';
  ctx.lineWidth = 2.2;
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
}
resizeCanvas();
window.addEventListener('resize', function(){
  var data = hasDrawn ? canvas.toDataURL() : null;
  resizeCanvas();
  if (data) { var img = new Image(); img.onload = function(){ ctx.drawImage(img,0,0,canvas.width,canvas.height); }; img.src = data; }
});

function getPos(e) {
  var rect = canvas.getBoundingClientRect();
  var x = (e.touches ? e.touches[0].clientX : e.clientX) - rect.left;
  var y = (e.touches ? e.touches[0].clientY : e.clientY) - rect.top;
  return {x:x, y:y};
}
function startDraw(e) {
  drawing = true; hasDrawn = true;
  placeholder.style.display = 'none';
  var p = getPos(e);
  ctx.beginPath(); ctx.moveTo(p.x, p.y);
  e.preventDefault();
}
function moveDraw(e) {
  if (!drawing) return;
  var p = getPos(e);
  ctx.lineTo(p.x, p.y); ctx.stroke();
  e.preventDefault();
}
function endDraw(e) { drawing = false; }

canvas.addEventListener('mousedown', startDraw);
canvas.addEventListener('mousemove', moveDraw);
canvas.addEventListener('mouseup', endDraw);
canvas.addEventListener('mouseleave', endDraw);
canvas.addEventListener('touchstart', startDraw, {passive:false});
canvas.addEventListener('touchmove', moveDraw, {passive:false});
canvas.addEventListener('touchend', endDraw);

function frClearSig() {
  var rect = canvas.getBoundingClientRect();
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, rect.width, rect.height);
  hasDrawn = false;
  placeholder.style.display = '';
}

// ── Ranmase valè fòm nan yon objè, pataje ant apèsi ak telechajman ──
function frCollectFields() {
  var p = document.getElementById('fr-periode').value;
  var mvttype = document.querySelector('input[name="mvttype"]:checked').value;
  var lang = document.getElementById('fr-lang').value;
  var fields = {
    periode: p,
    mvttype: mvttype,
    lang: lang,
    date: document.getElementById('fr-date') ? document.getElementById('fr-date').value : '',
    week: document.getElementById('fr-week') ? document.getElementById('fr-week').value : '',
    month: document.getElementById('fr-month') ? document.getElementById('fr-month').value : '',
    start: document.getElementById('fr-start') ? document.getElementById('fr-start').value : '',
    end: document.getElementById('fr-end') ? document.getElementById('fr-end').value : '',
    year: '', quarter: '', half: '',
    signature_png: hasDrawn ? canvas.toDataURL('image/png') : ''
  };
  if (p === 'quarterly') {
    fields.year = document.getElementById('fr-year-q').value;
    fields.quarter = document.getElementById('fr-quarter').value;
  } else if (p === 'semiannual') {
    fields.year = document.getElementById('fr-year-h').value;
    fields.half = document.getElementById('fr-half').value;
  } else if (p === 'annual') {
    fields.year = document.getElementById('fr-year-a').value;
  }
  return fields;
}

// ── Telechajman (fichye final) ──
function frDownload(fmt) {
  if (!document.getElementById('fr-certify').checked) {
    alert('Tanpri konfime sètifikasyon an anba siyati a anvan w telechaje dokiman an.');
    return;
  }
  var f = frCollectFields();
  document.getElementById('in-format').value = fmt;
  document.getElementById('in-periode').value = f.periode;
  document.getElementById('in-mvttype').value = f.mvttype;
  document.getElementById('in-lang').value = f.lang;
  document.getElementById('in-date').value = f.date;
  document.getElementById('in-week').value = f.week;
  document.getElementById('in-month').value = f.month;
  document.getElementById('in-start').value = f.start;
  document.getElementById('in-end').value = f.end;
  document.getElementById('in-year').value = f.year;
  document.getElementById('in-quarter').value = f.quarter;
  document.getElementById('in-half').value = f.half;
  document.getElementById('in-signature').value = f.signature_png;

  document.getElementById('frForm').submit();
}

// ── Apèsi (avan telechajman) ──
function frPreview() {
  if (!document.getElementById('fr-certify').checked) {
    alert('Tanpri konfime sètifikasyon an anba siyati a anvan w gade apèsi a.');
    return;
  }
  var f = frCollectFields();
  document.getElementById('pv-periode').value = f.periode;
  document.getElementById('pv-mvttype').value = f.mvttype;
  document.getElementById('pv-lang').value = f.lang;
  document.getElementById('pv-date').value = f.date;
  document.getElementById('pv-week').value = f.week;
  document.getElementById('pv-month').value = f.month;
  document.getElementById('pv-start').value = f.start;
  document.getElementById('pv-end').value = f.end;
  document.getElementById('pv-year').value = f.year;
  document.getElementById('pv-quarter').value = f.quarter;
  document.getElementById('pv-half').value = f.half;
  document.getElementById('pv-signature').value = f.signature_png;

  var modal = document.getElementById('fr-preview-modal');
  var iframe = document.getElementById('fr-preview-iframe');
  var loading = document.getElementById('fr-preview-loading');

  loading.style.display = '';
  iframe.style.display = 'none';
  modal.style.display = 'flex';

  iframe.onload = function () {
    loading.style.display = 'none';
    iframe.style.display = '';
  };

  document.getElementById('frPreviewForm').submit();
}

function frClosePreview() {
  document.getElementById('fr-preview-modal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>
