<?php
/**
 * HorizonStore — Paj Rapò Pwofesyonèl Vandè
 * seller/frontend/pages/reports.php
 */
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

// Apèsi rapid pou montre bay vandè a anvan li telechaje
$q = $db->prepare("
    SELECT COUNT(*) AS nb_actifs, COALESCE(SUM(stock*price),0) AS valeur_stock,
           SUM(CASE WHEN stock=0 THEN 1 ELSE 0 END) AS ruptures,
           SUM(CASE WHEN stock>0 AND stock<=COALESCE(low_stock_alert,5) THEN 1 ELSE 0 END) AS stock_bas
    FROM products WHERE seller_id=? AND is_active=1 AND admin_blocked=0
");
$q->execute([$sid]);
$apercu = $q->fetch(PDO::FETCH_ASSOC) ?: ['nb_actifs'=>0,'valeur_stock'=>0,'ruptures'=>0,'stock_bas'=>0];

$currentYear  = (int)date('Y');
$currentMonth = date('Y-m');
$currentQ     = (int)ceil((int)date('n')/3);
$currentHalf  = (int)date('n') <= 6 ? 1 : 2;

$pageTitle = t('rpt_page_title');
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.rpt-wrap{max-width:920px;margin:32px auto;padding:0 16px}
.rpt-hero{background:linear-gradient(135deg,#0b1523,#1a2433);border:1px solid var(--border);border-radius:16px;padding:24px;margin-bottom:22px}
.rpt-hero h2{font-size:1.25rem;font-weight:800;display:flex;align-items:center;gap:8px;margin-bottom:6px}
.rpt-hero p{font-size:.85rem;color:var(--gray-lt)}
.rpt-apercu{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-top:16px}
.rpt-apercu-card{background:rgba(255,255,255,.04);border:1px solid var(--border);border-radius:10px;padding:12px 14px}
.rpt-apercu-lbl{font-size:.68rem;color:var(--gray-lt);text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px}
.rpt-apercu-val{font-size:1.15rem;font-weight:800;color:var(--gold)}
.rpt-card{background:var(--s2,#1e2035);border:1px solid var(--b2,rgba(255,255,255,.08));border-radius:14px;padding:24px;margin-bottom:20px}
.rpt-title{font-size:1.05rem;font-weight:800;color:var(--gold,#FFB703);margin-bottom:6px;display:flex;align-items:center;gap:8px}
.rpt-subtitle{font-size:.82rem;color:var(--gray-lt);margin-bottom:20px}
.step-lbl{font-size:.8rem;font-weight:700;color:var(--gray-lt);text-transform:uppercase;letter-spacing:1px;margin-bottom:10px}
.period-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:20px}
.period-card{background:var(--s3,#232640);border:2px solid var(--b2,rgba(255,255,255,.08));border-radius:12px;padding:16px 16px;cursor:pointer;transition:.2s;position:relative;text-align:center}
.period-card:hover{border-color:rgba(255,183,3,.4);background:rgba(255,183,3,.05)}
.period-card.active{border-color:#FFB703;background:rgba(255,183,3,.08)}
.period-card input{position:absolute;opacity:0;width:0;height:0}
.period-icon{font-size:1.4rem;margin-bottom:6px}
.period-label{font-size:.86rem;font-weight:700;color:var(--tx,#fff);margin-bottom:2px}
.period-desc{font-size:.72rem;color:var(--tx3,#b0b3c6)}
.sub-fields{display:none;background:var(--s3,#232640);border:1px solid var(--b2,rgba(255,255,255,.08));border-radius:10px;padding:16px;margin-bottom:20px;flex-wrap:wrap;gap:14px}
.sub-fields.show{display:flex}
.field-group{display:flex;flex-direction:column;gap:6px;min-width:130px}
.field-group label{font-size:.72rem;color:var(--tx3,#b0b3c6);text-transform:uppercase;letter-spacing:.04em}
.field-group select, .field-group input{padding:9px 12px;border-radius:8px;border:1px solid var(--b2,rgba(255,255,255,.1));background:var(--s2,#1e2035);color:var(--tx,#fff);font-size:.86rem;font-family:inherit}
.fmt-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px}
.fmt-btn{flex:1;min-width:150px;display:flex;align-items:center;justify-content:center;gap:8px;padding:13px 16px;border-radius:10px;border:1.5px solid;font-size:.9rem;font-weight:700;cursor:pointer;font-family:inherit;transition:.2s;text-decoration:none}
.fmt-pdf{border-color:rgba(239,71,111,.5);background:rgba(239,71,111,.07);color:#EF476F}
.fmt-pdf:hover{background:rgba(239,71,111,.18)}
.fmt-docx{border-color:rgba(67,97,238,.5);background:rgba(67,97,238,.07);color:#4361ee}
.fmt-docx:hover{background:rgba(67,97,238,.18)}
.fmt-xlsx{border-color:rgba(6,214,160,.5);background:rgba(6,214,160,.07);color:#06D6A0}
.fmt-xlsx:hover{background:rgba(6,214,160,.18)}
.rpt-info{font-size:.76rem;color:var(--gray-lt);background:rgba(255,183,3,.06);border:1px solid rgba(255,183,3,.2);border-radius:10px;padding:10px 14px;margin-top:16px}
</style>

<div class="rpt-wrap">

  <div class="rpt-hero">
    <h2>📑 <?= t('rpt_hero_title') ?> — <?= esc($seller['store_name']) ?></h2>
    <p><?= t('rpt_hero_desc') ?></p>
    <div class="rpt-apercu">
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl"><?= t('rpt_kpi_active') ?></div><div class="rpt-apercu-val"><?= number_format($apercu['nb_actifs']) ?></div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl"><?= t('rpt_kpi_stock_value') ?></div><div class="rpt-apercu-val"><?= number_format($apercu['valeur_stock'],0,',',' ') ?> HTG</div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl"><?= t('rpt_kpi_stockouts') ?></div><div class="rpt-apercu-val" style="color:#EF476F"><?= number_format($apercu['ruptures']) ?></div></div>
      <div class="rpt-apercu-card"><div class="rpt-apercu-lbl"><?= t('rpt_kpi_low_stock') ?></div><div class="rpt-apercu-val" style="color:#F59E0B"><?= number_format($apercu['stock_bas']) ?></div></div>
    </div>
  </div>

  <div class="rpt-card">
    <div class="rpt-title">🗓️ <?= t('rpt_choose_title') ?></div>
    <div class="rpt-subtitle"><?= t('rpt_choose_subtitle') ?></div>

    <div class="step-lbl"><?= t('rpt_step1') ?></div>
    <div class="period-grid">
      <label class="period-card active" data-p="daily" onclick="setPeriode('daily')">
        <input type="radio" name="periode" value="daily" checked>
        <div class="period-icon">📅</div>
        <div class="period-label"><?= t('rpt_period_daily') ?></div>
        <div class="period-desc"><?= t('rpt_period_daily_desc') ?></div>
      </label>
      <label class="period-card" data-p="weekly" onclick="setPeriode('weekly')">
        <input type="radio" name="periode" value="weekly">
        <div class="period-icon">📆</div>
        <div class="period-label"><?= t('rpt_period_weekly') ?></div>
        <div class="period-desc"><?= t('rpt_period_weekly_desc') ?></div>
      </label>
      <label class="period-card" data-p="monthly" onclick="setPeriode('monthly')">
        <input type="radio" name="periode" value="monthly">
        <div class="period-icon">🗓️</div>
        <div class="period-label"><?= t('rpt_period_monthly') ?></div>
        <div class="period-desc"><?= t('rpt_period_monthly_desc') ?></div>
      </label>
      <label class="period-card" data-p="quarterly" onclick="setPeriode('quarterly')">
        <input type="radio" name="periode" value="quarterly">
        <div class="period-icon">📊</div>
        <div class="period-label"><?= t('rpt_period_quarterly') ?></div>
        <div class="period-desc"><?= t('rpt_period_quarterly_desc') ?></div>
      </label>
      <label class="period-card" data-p="semiannual" onclick="setPeriode('semiannual')">
        <input type="radio" name="periode" value="semiannual">
        <div class="period-icon">📈</div>
        <div class="period-label"><?= t('rpt_period_semiannual') ?></div>
        <div class="period-desc"><?= t('rpt_period_semiannual_desc') ?></div>
      </label>
      <label class="period-card" data-p="annual" onclick="setPeriode('annual')">
        <input type="radio" name="periode" value="annual">
        <div class="period-icon">🏆</div>
        <div class="period-label"><?= t('rpt_period_annual') ?></div>
        <div class="period-desc"><?= t('rpt_period_annual_desc') ?></div>
      </label>
      <label class="period-card" data-p="custom" onclick="setPeriode('custom')">
        <input type="radio" name="periode" value="custom">
        <div class="period-icon">🎯</div>
        <div class="period-label"><?= t('rpt_period_custom') ?></div>
        <div class="period-desc"><?= t('rpt_period_custom_desc') ?></div>
      </label>
    </div>

    <!-- Daily -->
    <div class="sub-fields show" id="fields-daily">
      <div class="field-group">
        <label><?= t('rpt_lbl_date') ?></label>
        <input type="date" id="f-date" value="<?= date('Y-m-d') ?>">
      </div>
    </div>

    <!-- Weekly -->
    <div class="sub-fields" id="fields-weekly">
      <div class="field-group">
        <label><?= t('rpt_lbl_week') ?></label>
        <input type="week" id="f-week" value="<?= date('o-\WW') ?>">
      </div>
    </div>

    <!-- Monthly -->
    <div class="sub-fields" id="fields-monthly">
      <div class="field-group">
        <label><?= t('rpt_lbl_month') ?></label>
        <input type="month" id="f-month" value="<?= esc($currentMonth) ?>">
      </div>
    </div>

    <!-- Quarterly -->
    <div class="sub-fields" id="fields-quarterly">
      <div class="field-group">
        <label><?= t('rpt_lbl_year') ?></label>
        <input type="number" id="f-year-q" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
      <div class="field-group">
        <label><?= t('rpt_lbl_quarter') ?></label>
        <select id="f-quarter">
          <option value="1" <?= $currentQ==1?'selected':'' ?>><?= t('rpt_q1') ?></option>
          <option value="2" <?= $currentQ==2?'selected':'' ?>><?= t('rpt_q2') ?></option>
          <option value="3" <?= $currentQ==3?'selected':'' ?>><?= t('rpt_q3') ?></option>
          <option value="4" <?= $currentQ==4?'selected':'' ?>><?= t('rpt_q4') ?></option>
        </select>
      </div>
    </div>

    <!-- Semiannual -->
    <div class="sub-fields" id="fields-semiannual">
      <div class="field-group">
        <label><?= t('rpt_lbl_year') ?></label>
        <input type="number" id="f-year-h" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
      <div class="field-group">
        <label><?= t('rpt_lbl_half') ?></label>
        <select id="f-half">
          <option value="1" <?= $currentHalf==1?'selected':'' ?>><?= t('rpt_half1') ?></option>
          <option value="2" <?= $currentHalf==2?'selected':'' ?>><?= t('rpt_half2') ?></option>
        </select>
      </div>
    </div>

    <!-- Annual -->
    <div class="sub-fields" id="fields-annual">
      <div class="field-group">
        <label><?= t('rpt_lbl_year') ?></label>
        <input type="number" id="f-year-a" value="<?= $currentYear ?>" min="2020" max="2100">
      </div>
    </div>

    <!-- Custom -->
    <div class="sub-fields" id="fields-custom">
      <div class="field-group">
        <label><?= t('rpt_lbl_start_date') ?></label>
        <input type="date" id="f-start" value="<?= date('Y-m-01') ?>">
      </div>
      <div class="field-group">
        <label><?= t('rpt_lbl_end_date') ?></label>
        <input type="date" id="f-end" value="<?= date('Y-m-d') ?>">
      </div>
    </div>

    <div class="step-lbl"><?= t('rpt_step2') ?></div>
    <div class="fmt-btns">
      <button class="fmt-btn fmt-pdf" onclick="doReport('pdf')">
        <i class="fas fa-file-pdf"></i> PDF
      </button>
      <button class="fmt-btn fmt-docx" onclick="doReport('docx')">
        <i class="fas fa-file-word"></i> <?= t('rpt_fmt_docx') ?>
      </button>
      <button class="fmt-btn fmt-xlsx" onclick="doReport('xlsx')">
        <i class="fas fa-file-excel"></i> <?= t('rpt_fmt_xlsx') ?>
      </button>
    </div>

    <div class="step-lbl"><?= t('rpt_step3') ?></div>
    <div class="field-group">
      <select id="f-lang" style="width:100%;padding:10px 12px;border-radius:8px;border:1px solid var(--b2,rgba(255,255,255,.1));background:var(--s2,#1e2035);color:var(--tx,#fff);font-size:.95rem;font-family:inherit">
        <option value="ht" <?= currentLang()==='ht'?'selected':'' ?>>🇭🇹 Kreyòl Ayisyen</option>
        <option value="fr" <?= currentLang()==='fr'?'selected':'' ?>>🇫🇷 Français</option>
        <option value="en" <?= currentLang()==='en'?'selected':'' ?>>🇺🇸 English</option>
        <option value="es" <?= currentLang()==='es'?'selected':'' ?>>🇪🇸 Español</option>
      </select>
    </div>

    <div class="rpt-info">
      <?= t('rpt_info') ?>
    </div>
  </div>
</div>

<script>
var currentPeriode = 'daily';
var HS_RPT_MSG = {
  choose_dates: <?= json_encode(t('rpt_alert_dates')) ?>,
  date_order: <?= json_encode(t('rpt_alert_date_order')) ?>
};

function setPeriode(p) {
  currentPeriode = p;
  document.querySelectorAll('.period-card').forEach(function(c){ c.classList.remove('active'); });
  document.querySelector('.period-card[data-p="'+p+'"]').classList.add('active');
  document.querySelectorAll('.sub-fields').forEach(function(f){ f.classList.remove('show'); });
  document.getElementById('fields-'+p).classList.add('show');
}

function doReport(fmt) {
  var lang = document.getElementById('f-lang').value;
  var url = '<?= SITE_URL ?>/seller/backend/export_report.php?format=' + fmt + '&periode=' + currentPeriode + '&rlang=' + lang;

  if (currentPeriode === 'daily') {
    url += '&date=' + encodeURIComponent(document.getElementById('f-date').value);
  } else if (currentPeriode === 'weekly') {
    url += '&week=' + encodeURIComponent(document.getElementById('f-week').value);
  } else if (currentPeriode === 'monthly') {
    url += '&month=' + encodeURIComponent(document.getElementById('f-month').value);
  } else if (currentPeriode === 'quarterly') {
    url += '&year=' + document.getElementById('f-year-q').value + '&quarter=' + document.getElementById('f-quarter').value;
  } else if (currentPeriode === 'semiannual') {
    url += '&year=' + document.getElementById('f-year-h').value + '&half=' + document.getElementById('f-half').value;
  } else if (currentPeriode === 'annual') {
    url += '&year=' + document.getElementById('f-year-a').value;
  } else if (currentPeriode === 'custom') {
    var s = document.getElementById('f-start').value, e = document.getElementById('f-end').value;
    if (!s || !e) { alert(HS_RPT_MSG.choose_dates); return; }
    if (s > e) { alert(HS_RPT_MSG.date_order); return; }
    url += '&start=' + encodeURIComponent(s) + '&end=' + encodeURIComponent(e);
  }

  window.location.href = url;
}
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>