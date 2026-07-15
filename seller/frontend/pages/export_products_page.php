<?php
/**
 * HorizonStore — Paj Ekspo Pwodui
 * seller/frontend/pages/export_products.php
 */
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

// Rekipere kategori vandè a sèlman
$cats = $db->prepare("
    SELECT DISTINCT c.id, c.name
    FROM categories c
    JOIN products p ON p.category_id = c.id
    WHERE p.seller_id = ? AND p.is_active = 1
    ORDER BY c.name
");
$cats->execute([$sid]);
$cats = $cats->fetchAll();

// Rekipere tout pwodui (pou seksyon "chwazi manyèlman")
$prods = $db->prepare("
    SELECT p.id, p.title, p.price, p.stock,
           COALESCE(c.name,'—') AS category
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.seller_id = ? AND p.is_active = 1
    ORDER BY c.name, p.title
");
$prods->execute([$sid]);
$prods = $prods->fetchAll();

$pageTitle = 'Ekspo Pwodui — HorizonStore';
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.exp-wrap{max-width:860px;margin:32px auto;padding:0 16px}
.exp-card{background:var(--s2,#1e2035);border:1px solid var(--b2,rgba(255,255,255,.08));border-radius:14px;padding:24px;margin-bottom:20px}
.exp-title{font-size:1.05rem;font-weight:800;color:var(--gold,#FFB703);margin-bottom:18px;display:flex;align-items:center;gap:8px}
.scope-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px}
.scope-card{background:var(--s3,#232640);border:2px solid var(--b2,rgba(255,255,255,.08));border-radius:12px;padding:16px 18px;cursor:pointer;transition:.2s;position:relative}
.scope-card:hover{border-color:rgba(255,183,3,.4);background:rgba(255,183,3,.05)}
.scope-card.active{border-color:#FFB703;background:rgba(255,183,3,.08)}
.scope-card input[type=radio]{position:absolute;opacity:0;width:0;height:0}
.scope-icon{font-size:1.5rem;margin-bottom:6px}
.scope-label{font-size:.88rem;font-weight:700;color:var(--tx,#fff);margin-bottom:2px}
.scope-desc{font-size:.75rem;color:var(--tx3,#b0b3c6)}
.fmt-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.fmt-btn{flex:1;min-width:130px;display:flex;align-items:center;justify-content:center;gap:7px;padding:11px 16px;border-radius:10px;border:1.5px solid;font-size:.88rem;font-weight:700;cursor:pointer;font-family:inherit;transition:.2s;text-decoration:none}
.fmt-xlsx{border-color:rgba(6,214,160,.5);background:rgba(6,214,160,.07);color:#06D6A0}
.fmt-xlsx:hover{background:rgba(6,214,160,.18)}
.fmt-pdf{border-color:rgba(239,71,111,.5);background:rgba(239,71,111,.07);color:#EF476F}
.fmt-pdf:hover{background:rgba(239,71,111,.18)}
.fmt-docx{border-color:rgba(67,97,238,.5);background:rgba(67,97,238,.07);color:#4361ee}
.fmt-docx:hover{background:rgba(67,97,238,.18)}
.section-hidden{display:none}
.prod-list{max-height:280px;overflow-y:auto;border:1px solid var(--b2,rgba(255,255,255,.08));border-radius:10px;background:var(--s3,#232640)}
.prod-item{display:flex;align-items:center;gap:10px;padding:9px 14px;border-bottom:1px solid rgba(255,255,255,.05);cursor:pointer;transition:.15s}
.prod-item:hover{background:rgba(255,183,3,.05)}
.prod-item:last-child{border-bottom:none}
.prod-item input{accent-color:#FFB703;width:15px;height:15px;cursor:pointer}
.prod-name{font-size:.82rem;color:var(--tx,#fff);font-weight:600;flex:1}
.prod-cat{font-size:.72rem;color:var(--tx3,#b0b3c6)}
.prod-price{font-size:.8rem;color:#FFB703;font-weight:700;font-family:monospace}
.cat-select{width:100%;padding:10px 14px;border-radius:10px;border:1px solid var(--b2,rgba(255,255,255,.1));background:var(--s3,#232640);color:var(--tx,#fff);font-size:.88rem;font-family:inherit}
.sel-count{font-size:.78rem;color:var(--tx3,#b0b3c6);margin-top:8px}
.search-inp{width:100%;padding:8px 12px;border-radius:8px;border:1px solid var(--b2,rgba(255,255,255,.1));background:var(--s3,#232640);color:var(--tx,#fff);font-size:.82rem;font-family:inherit;margin-bottom:8px;box-sizing:border-box}
.chk-all-row{display:flex;align-items:center;gap:8px;padding:8px 14px;border-bottom:1px solid rgba(255,183,3,.2)}
.chk-all-row label{font-size:.79rem;color:#FFB703;font-weight:700;cursor:pointer}
</style>

<div class="exp-wrap">
  <div class="exp-card">
    <div class="exp-title">📦 Ekspo Katalòg Pwodui</div>
    <p style="font-size:.83rem;color:var(--tx3);margin-bottom:18px">
      Chwazi ki pwodui ou vle ekspo epi fòma dokiman an.
    </p>

    <!-- ── STEP 1: Scope ── -->
    <div style="font-size:.8rem;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">
      1 · Ki pwodui ou vle ekspo?
    </div>
    <div class="scope-grid">

      <label class="scope-card active" onclick="setScope('all')">
        <input type="radio" name="scope" value="all" checked>
        <div class="scope-icon">🌐</div>
        <div class="scope-label">Tout Pwodui</div>
        <div class="scope-desc">Ekspo tout <?= count($prods) ?> pwodui yo</div>
      </label>

      <label class="scope-card" onclick="setScope('category')">
        <input type="radio" name="scope" value="category">
        <div class="scope-icon">📂</div>
        <div class="scope-label">Pa Kategori</div>
        <div class="scope-desc">Chwazi yon kategori espesifik</div>
      </label>

      <label class="scope-card" onclick="setScope('selected')">
        <input type="radio" name="scope" value="selected">
        <div class="scope-icon">☑️</div>
        <div class="scope-label">Chwazi Manyèlman</div>
        <div class="scope-desc">Koche pwodui ou vle yon pa yon</div>
      </label>

      <label class="scope-card" onclick="setScope('single')">
        <input type="radio" name="scope" value="single">
        <div class="scope-icon">🔍</div>
        <div class="scope-label">Yon Sèl Pwodui</div>
        <div class="scope-desc">Rapò detaye pou 1 pwodui</div>
      </label>
    </div>

    <!-- ── Section: Kategori ── -->
    <div id="sec-category" class="section-hidden" style="margin-bottom:16px">
      <div style="font-size:.8rem;font-weight:700;color:var(--tx3);margin-bottom:8px">Chwazi kategori:</div>
      <select id="cat-select" class="cat-select">
        <option value="">-- Chwazi yon kategori --</option>
        <?php foreach($cats as $c): ?>
        <option value="<?= esc($c['id']) ?>"><?= esc($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- ── Section: Séleksyon manyèl ── -->
    <div id="sec-selected" class="section-hidden" style="margin-bottom:16px">
      <div style="font-size:.8rem;font-weight:700;color:var(--tx3);margin-bottom:8px">Koche pwodui ou vle:</div>
      <input type="text" class="search-inp" id="prod-search" placeholder="🔍 Chèche pwodui..." oninput="filterProds(this.value)">
      <div class="prod-list" id="prod-list">
        <div class="chk-all-row">
          <input type="checkbox" id="chk-all" onchange="toggleAll(this)">
          <label for="chk-all">Chwazi Tout / Deseleksyone Tout</label>
          <span id="sel-count" class="sel-count" style="margin-left:auto">0 chwazi</span>
        </div>
        <?php foreach($prods as $p): ?>
        <div class="prod-item" data-name="<?= strtolower(esc($p['title'])) ?>">
          <input type="checkbox" class="prod-chk" value="<?= esc($p['id']) ?>" onchange="updateCount()">
          <div style="flex:1">
            <div class="prod-name"><?= esc($p['title']) ?></div>
            <div class="prod-cat"><?= esc($p['category']) ?></div>
          </div>
          <div class="prod-price"><?= number_format((float)$p['price'],0,'.',' ') ?> HTG</div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ── Section: Sèl pwodui ── -->
    <div id="sec-single" class="section-hidden" style="margin-bottom:16px">
      <div style="font-size:.8rem;font-weight:700;color:var(--tx3);margin-bottom:8px">Chwazi yon pwodui:</div>
      <select id="single-select" class="cat-select">
        <option value="">-- Chwazi yon pwodui --</option>
        <?php foreach($prods as $p): ?>
        <option value="<?= esc($p['id']) ?>"><?= esc($p['title']) ?> — <?= esc($p['category']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- ── STEP 2: Format ── -->
    <div style="font-size:.8rem;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1px;margin:18px 0 12px">
      2 · Chwazi fòma ekspo:
    </div>
    <div class="fmt-btns">
      <button class="fmt-btn fmt-xlsx" onclick="doExport('xlsx')">
        <i class="fas fa-file-excel"></i> Excel (.xlsx)
      </button>
      <button class="fmt-btn fmt-pdf" onclick="doExport('pdf')">
        <i class="fas fa-file-pdf"></i> PDF
      </button>
      <button class="fmt-btn fmt-docx" onclick="doExport('docx')">
        <i class="fas fa-file-word"></i> Word (.docx)
      </button>
    </div>
  </div>
</div>

<script>
var currentScope = 'all';

function setScope(s) {
  currentScope = s;
  document.querySelectorAll('.scope-card').forEach(c => c.classList.remove('active'));
  event.currentTarget.classList.add('active');
  document.getElementById('sec-category').style.display = s==='category' ? '' : 'none';
  document.getElementById('sec-selected').style.display = s==='selected' ? '' : 'none';
  document.getElementById('sec-single').style.display   = s==='single'   ? '' : 'none';
}

function doExport(fmt) {
  var url = '<?= SITE_URL ?>/seller/backend/export_products.php?format=' + fmt;
  var scope = currentScope;

  if (scope === 'category') {
    var cat = document.getElementById('cat-select').value;
    if (!cat) { alert('⚠️ Tanpri chwazi yon kategori dabò.'); return; }
    url += '&scope=category&cat_id=' + encodeURIComponent(cat);

  } else if (scope === 'selected') {
    var ids = Array.from(document.querySelectorAll('.prod-chk:checked')).map(c => c.value);
    if (!ids.length) { alert('⚠️ Tanpri koche omwen yon pwodui.'); return; }
    url += '&scope=selected&ids=' + encodeURIComponent(ids.join(','));

  } else if (scope === 'single') {
    var pid = document.getElementById('single-select').value;
    if (!pid) { alert('⚠️ Tanpri chwazi yon pwodui.'); return; }
    url += '&scope=selected&ids=' + encodeURIComponent(pid);

  } else {
    url += '&scope=all';
  }

  window.location.href = url;
}

function updateCount() {
  var n = document.querySelectorAll('.prod-chk:checked').length;
  document.getElementById('sel-count').textContent = n + ' chwazi';
}

function toggleAll(chk) {
  document.querySelectorAll('.prod-chk').forEach(c => { c.checked = chk.checked; });
  updateCount();
}

function filterProds(q) {
  q = q.toLowerCase().trim();
  document.querySelectorAll('#prod-list .prod-item').forEach(el => {
    el.style.display = (!q || el.dataset.name.includes(q)) ? '' : 'none';
  });
}
</script>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>