<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/seo.php'; // pou makeSlug()
require_once __DIR__ . '/../../backend/helpers/product_template.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();

$result = null; // ['ok'=>bool, 'errors'=>[...]] oswa ['ok'=>true,'updated'=>bool,'title'=>..,'specs'=>n]

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ka espesyal: fichye a te pi gwo pase 'post_max_size' — PHP vide $_POST
    // ak $_FILES nèt san okenn kòd erè, kidonk verifyCsrf() ta echwe san rezon klè.
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $postMax = ini_get('post_max_size');
        $result = ['ok' => false, 'errors' => ["Fichye a twò gwo pou sèvè a resevwa l (limit total sèvè a: $postMax). Redwi gwosè fichye a oswa mande administratè sèvè a ogmante 'post_max_size' nan php.ini."]];
    } else {
    verifyCsrf();

    if (empty($_FILES['prod_file']) || ($_FILES['prod_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errCode = $_FILES['prod_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $result = ['ok' => false, 'errors' => [pt_upload_error_message($errCode)]];
    } else {
    $tmpPath = $_FILES['prod_file']['tmp_name'];
    $origName = $_FILES['prod_file']['name'] ?? '';
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $readError = null;
    $rows = ($ext === 'xlsx')
        ? pt_read_xlsx_rows($tmpPath, $readError)
        : pt_read_csv_rows($tmpPath);

    if ($readError) {
        $result = ['ok' => false, 'errors' => [$readError]];
    } elseif (!$rows) {
        $result = ['ok' => false, 'errors' => ['Nou pa rive li fichye a. Verifye se yon fichye CSV oswa Excel valid.']];
    } else {
        // ── Klasifye chak liy: id / chan core / spec fleksib / kalkile (inyore) ──
        $productId = '';
        $fields = [];
        $specs  = [];
        foreach ($rows as $r) {
            $label = trim((string)($r[0] ?? ''));
            $value = trim((string)($r[1] ?? ''));
            if ($label === '') continue;

            $type = pt_classify($label);
            if ($type === 'computed') continue;
            if ($type === 'id') { $productId = $value; continue; }
            if ($value === '') continue;

            if ($type === 'core') {
                $fields[mb_strtolower($label)] = $value;
            } else {
                $specs[] = ['key' => $label, 'value' => $value];
            }
        }

        $title   = trim($fields['title'] ?? '');
        $price   = isset($fields['price']) ? floatval(str_replace([',', ' '], '', $fields['price'])) : 0;
        $stock   = isset($fields['stock']) ? intval($fields['stock']) : 0;
        $catId   = trim($fields['category_id'] ?? '');
        $desc    = $fields['description'] ?? '';
        $compare = (isset($fields['compare_price']) && $fields['compare_price'] !== '') ? floatval($fields['compare_price']) : null;
        $isFlash = (!empty($fields['is_flash_sale']) && in_array(mb_strtolower(trim($fields['is_flash_sale'])), ['1', 'wi', 'yes'], true)) ? 1 : 0;

        // Auto-tradiksyon tit + deskripsyon nan 4 lang (menm mekanis ak dashboard.php)
        $srcLang = $_SESSION['lang'] ?? 'ht';
        $titleTr = $title !== '' ? autoTranslateTitle($title, $srcLang) : ['ht'=>'','en'=>'','fr'=>'','es'=>''];
        $descTr  = $desc  !== '' ? autoTranslateTitle($desc, $srcLang)  : ['ht'=>'','en'=>'','fr'=>'','es'=>''];

        $errors = [];
        if ($title === '')  $errors[] = "Chan 'title' obligatwa — li vid nan fichye a.";
        if ($price <= 0)    $errors[] = "Chan 'price' dwe yon nimewo pozitif (egz: 25000). Valè jwenn: " . ($fields['price'] ?? '(vid)');
        if ($stock < 0)     $errors[] = "Chan 'stock' pa ka negatif.";
        if ($catId === '') {
            $errors[] = "Chan 'category_id' obligatwa. "
                      . "Itilize yon ID nan lis kategori yo ki parèt anba paj la (egz: kat-elektwonik-001).";
        } elseif (!$errors) {
            // Verifye category_id sa a reyèlman egziste nan BD a
            $catChk = $db->prepare("SELECT id FROM categories WHERE id = ? AND is_active = 1");
            $catChk->execute([$catId]);
            if (!$catChk->fetch()) {
                $errors[] = "category_id '$catId' pa jwenn nan lis kategori aktif yo. "
                          . "Verifye lis ki anba paj la epi kopye ID a egzakteman jan li ekri a.";
            }
        }

        $isUpdate = false;
        if (!$errors && $productId !== '') {
            $chk = $db->prepare("SELECT id FROM products WHERE id = ? AND seller_id = ?");
            $chk->execute([$productId, $seller['id']]);
            if ($chk->fetch()) {
                $isUpdate = true;
            } else {
                $errors[] = "ID pwodui '$productId' pa apatyen a kont ou — telechaje template a ankò pou jwenn bon fichye a.";
            }
        }

        if ($errors) {
            $result = ['ok' => false, 'errors' => $errors];
        } else {
            try {
                if ($isUpdate) {
                    $pid = $productId;
                    $db->prepare("UPDATE products SET title=?,title_ht=?,title_en=?,title_fr=?,title_es=?,description=?,desc_ht=?,desc_en=?,desc_fr=?,desc_es=?,price=?,compare_price=?,stock=?,category_id=?,is_flash_sale=?,updated_at=NOW() WHERE id=? AND seller_id=?")
                       ->execute([$title,$titleTr['ht'],$titleTr['en'],$titleTr['fr'],$titleTr['es'], $desc,$descTr['ht'],$descTr['en'],$descTr['fr'],$descTr['es'], $price, $compare, $stock, $catId, $isFlash, $pid, $seller['id']]);
                } else {
                    $pid  = uuid();
                    $slug = makeSlug($title) . '-' . substr($pid, 0, 6);
                    $db->prepare("INSERT INTO products (id,seller_id,title,title_ht,title_en,title_fr,title_es,description,desc_ht,desc_en,desc_fr,desc_es,price,compare_price,stock,category_id,slug,is_flash_sale,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)")
                       ->execute([$pid, $seller['id'], $title,$titleTr['ht'],$titleTr['en'],$titleTr['fr'],$titleTr['es'], $desc,$descTr['ht'],$descTr['en'],$descTr['fr'],$descTr['es'], $price, $compare, $stock, $catId, $slug, $isFlash]);
                }

                // ── Ranplase spésifikasyon yo nèt (couleur, mak, capacite, elatriye) ──
                try {
                    $db->prepare("DELETE FROM product_specifications WHERE product_id=?")->execute([$pid]);
                    $sort = 0;
                    foreach ($specs as $sp) {
                        $db->prepare("INSERT INTO product_specifications (id,product_id,spec_key,spec_value,sort_order) VALUES (?,?,?,?,?)")
                           ->execute([uuid(), $pid, $sp['key'], $sp['value'], $sort++]);
                    }
                } catch (Exception $e) { /* tablo pa kreye ankò — itilize migration.sql */ }

                $result = ['ok' => true, 'updated' => $isUpdate, 'title' => $title, 'specs' => count($specs), 'pid' => $pid];
            } catch (Exception $e) {
                $result = ['ok' => false, 'errors' => ['Erè baz done: ' . $e->getMessage()]];
            }
        }
    }
    } // fèmen else (fichye byen telechaje)
    } // fèmen else (pa gen depasman post_max_size)
}

$cats = $db->query("SELECT id,name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$myProducts = $db->prepare("SELECT id,title FROM products WHERE seller_id=? ORDER BY title ASC");
$myProducts->execute([$seller['id']]);
$myProducts = $myProducts->fetchAll();

$pageTitle = 'Enpòte / Modifye Pwodui — HorizonStore';
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.imp-wrap{max-width:800px;margin:32px auto;padding:0 16px}
.imp-card{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:28px;margin-bottom:20px}
.drop-zone{border:2px dashed rgba(201,168,76,.4);border-radius:12px;padding:40px;text-align:center;cursor:pointer;transition:all .2s;position:relative}
.drop-zone:hover,.drop-zone.over{border-color:var(--gold);background:rgba(201,168,76,.05)}
.drop-zone input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.tmpl-table{width:100%;border-collapse:collapse;font-size:.8rem}
.tmpl-table th,.tmpl-table td{padding:8px 10px;border:1px solid var(--border);text-align:left}
.tmpl-table thead th{background:rgba(201,168,76,.1);color:var(--gold)}
.req-badge{background:rgba(224,82,82,.2);color:#e05252;border-radius:4px;padding:1px 6px;font-size:.7rem}
.opt-badge{background:rgba(76,175,77,.15);color:#4caf7d;border-radius:4px;padding:1px 6px;font-size:.7rem}
.spec-badge{background:rgba(67,97,238,.15);color:#7c93ff;border-radius:4px;padding:1px 6px;font-size:.7rem}
.prefill-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.prefill-row select{flex:1;min-width:200px;padding:9px 12px;border-radius:9px;border:1px solid var(--border);background:var(--dark-1,#15172a);color:inherit;font-size:.85rem;font-family:inherit}
</style>

<div class="imp-wrap">
  <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php" style="color:var(--gray);font-size:.83rem;display:inline-flex;align-items:center;gap:5px;margin-bottom:16px">
    <i class="fas fa-arrow-left"></i> Dashboard
  </a>

  <h2 style="font-size:1.3rem;font-weight:800;margin-bottom:10px">
    <i class="fas fa-file-csv" style="color:var(--gold)"></i> Enpòte / Modifye yon Pwodui
  </h2>

  <div style="display:flex;gap:8px;margin-bottom:20px">
    <a href="<?= SITE_URL ?>/seller/frontend/pages/import_products.php" style="padding:8px 16px;border-radius:9px;font-size:.82rem;font-weight:700;text-decoration:none;border:1px solid rgba(201,168,76,.4);background:rgba(201,168,76,.12);color:var(--gold)">1 sèl pwodui</a>
    <a href="<?= SITE_URL ?>/seller/frontend/pages/import_products_bulk.php" style="padding:8px 16px;border-radius:9px;font-size:.82rem;font-weight:700;text-decoration:none;border:1px solid var(--border);color:var(--gray-lt)">An mas (3–50 pwodui)</a>
  </div>

  <?php if ($result): ?>
    <?php if ($result['ok']): ?>
    <div class="alert alert-success" style="margin-bottom:20px">
      ✅ Pwodui "<?= htmlspecialchars($result['title']) ?>" <?= $result['updated'] ? 'modifye' : 'kreye' ?> avèk siksè
      <?php if ($result['specs'] > 0): ?> • <?= $result['specs'] ?> spésifikasyon (koulè, mak, elatriye) sove<?php endif; ?>
    </div>
    <?php else: ?>
    <div class="alert alert-danger" style="margin-bottom:20px">
      ⚠️ Pa t kapab trete fichye a:
      <ul style="margin:6px 0 0 18px">
        <?php foreach ($result['errors'] as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- FÒMILÈ UPLOAD -->
  <div class="imp-card">
    <h3 style="font-size:.95rem;font-weight:700;margin-bottom:16px"><i class="fas fa-upload" style="color:var(--gold)"></i> Telechaje Fichye Pwodui</h3>
    <p style="font-size:.8rem;color:var(--gray-lt);margin-bottom:14px">Chak fichye reprezante <strong>yon sèl pwodui</strong>. Si fichye a soti nan yon ekspòtasyon pwodui ki egziste, pwodui sa a ap modifye; si se yon nouvo fichye vid, yon nouvo pwodui ap kreye.</p>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <div class="drop-zone" id="dropZone">
        <input type="file" name="prod_file" accept=".csv,.xlsx,.txt" onchange="showFile(this)">
        <i class="fas fa-file-csv" style="font-size:2.5rem;color:var(--gold);margin-bottom:12px;display:block"></i>
        <div id="dzText">Klike oswa glise fichye CSV/Excel ou isit</div>
        <div style="font-size:.78rem;color:var(--gray-lt);margin-top:6px">Format: CSV (vigil ,) oswa Excel .xlsx</div>
      </div>
      <button type="submit" class="btn btn-primary" style="margin-top:16px;width:100%">
        <i class="fas fa-upload"></i> Enpòte Pwodui
      </button>
    </form>
  </div>

  <!-- TEMPLATE -->
  <div class="imp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px">
      <h3 style="font-size:.95rem;font-weight:700"><i class="fas fa-table" style="color:var(--gold)"></i> Telechaje Template Vid</h3>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="<?= SITE_URL ?>/seller/backend/xlsx_template.php"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:1px solid rgba(6,214,160,.4);background:rgba(6,214,160,.08);color:#06D6A0;font-size:11px;font-weight:700;text-decoration:none;font-family:'Nunito',sans-serif;transition:.2s"
           onmouseover="this.style.background='rgba(6,214,160,.18)'" onmouseout="this.style.background='rgba(6,214,160,.08)'">
          <i class="fas fa-file-excel"></i> Excel (.xlsx)
        </a>
        <a href="<?= SITE_URL ?>/seller/backend/csv_template.php"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:1px solid rgba(255,183,3,.4);background:rgba(255,183,3,.08);color:#FFB703;font-size:11px;font-weight:700;text-decoration:none;font-family:'Nunito',sans-serif;transition:.2s"
           onmouseover="this.style.background='rgba(255,183,3,.18)'" onmouseout="this.style.background='rgba(255,183,3,.08)'">
          <i class="fas fa-file-csv"></i> CSV (.csv)
        </a>
        <a href="<?= SITE_URL ?>/seller/backend/pdf_template.php" target="_blank"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:1px solid rgba(239,71,111,.4);background:rgba(239,71,111,.08);color:#EF476F;font-size:11px;font-weight:700;text-decoration:none;font-family:'Nunito',sans-serif;transition:.2s"
           onmouseover="this.style.background='rgba(239,71,111,.18)'" onmouseout="this.style.background='rgba(239,71,111,.08)'">
          <i class="fas fa-file-pdf"></i> Gid PDF
        </a>
      </div>
    </div>

    <?php if ($myProducts): ?>
    <div style="margin-bottom:18px;padding:14px;border:1px solid var(--border);border-radius:10px;background:rgba(255,255,255,.02)">
      <div style="font-size:.82rem;font-weight:700;margin-bottom:8px">📥 Oswa telechaje fòm yon pwodui ki egziste pou modifye l:</div>
      <div class="prefill-row">
        <select id="prefillSelect">
          <option value="">-- Chwazi yon pwodui --</option>
          <?php foreach ($myProducts as $p): ?>
          <option value="<?= htmlspecialchars($p['id']) ?>"><?= htmlspecialchars($p['title']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-outline btn-sm" onclick="downloadPrefill('xlsx')"><i class="fas fa-file-excel"></i> Excel</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="downloadPrefill('csv')"><i class="fas fa-file-csv"></i> CSV</button>
      </div>
    </div>
    <?php endif; ?>

    <table class="tmpl-table">
      <thead><tr><th>Etikèt (kolòn A)</th><th>Egzanp</th><th>Nòt</th></tr></thead>
      <tbody>
        <?php foreach (pt_core_field_defs() as $f): ?>
        <tr>
          <td style="font-family:monospace;color:var(--gold)"><?= htmlspecialchars($f['key']) ?></td>
          <td style="color:var(--gray-lt)"><?= htmlspecialchars($f['example']) ?></td>
          <td><span class="<?= $f['required'] ? 'req' : 'opt' ?>-badge"><?= $f['required'] ? 'Obligatwa' : 'Opsyonèl' ?></span></td>
        </tr>
        <?php endforeach; ?>
        <tr>
          <td style="font-family:monospace;color:#7c93ff">couleur, mak, capacite...</td>
          <td style="color:var(--gray-lt)">Nenpòt valè</td>
          <td><span class="spec-badge">Spec Fleksib</span></td>
        </tr>
      </tbody>
    </table>
    <p style="font-size:.78rem;color:var(--gray-lt);margin-top:10px">
      💡 <strong>Spec fleksib:</strong> ajoute nenpòt lòt etikèt nan kolòn A (koulè, mak, capacite, materyèl...) ak valè li nan kolòn B — yo ap sove kòm spésifikasyon pwodui a. Liy <code>reduction</code> ak <code>montant</code> se enfòmasyon kalkile sèlman, yo pa enpòte. Liy <code>id</code> (kache nan Excel) pèmèt sistèm nan konnen si l dwe modifye yon pwodui oswa kreye yon nouvo — pa efase l si w ap modifye.
    </p>

    <div style="margin-top:16px">
      <div style="font-size:.82rem;font-weight:700;color:var(--gray-lt);margin-bottom:8px">ID Kategori disponib:</div>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($cats as $c): ?>
        <code style="background:rgba(255,255,255,.07);padding:3px 8px;border-radius:6px;font-size:.75rem"><?= $c['id'] ?> — <?= htmlspecialchars($c['name']) ?></code>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
function showFile(inp){
  const f = inp.files[0];
  if(f) document.getElementById('dzText').innerHTML = '<strong style="color:var(--gold)">'+f.name+'</strong> ('+Math.round(f.size/1024)+'KB)';
}
const dz = document.getElementById('dropZone');
['dragover','dragenter'].forEach(ev=>dz.addEventListener(ev,e=>{e.preventDefault();dz.classList.add('over')}));
['dragleave','drop'].forEach(ev=>dz.addEventListener(ev,e=>{e.preventDefault();dz.classList.remove('over')}));

function downloadPrefill(fmt){
  const id = document.getElementById('prefillSelect').value;
  if(!id){ alert('⚠️ Tanpri chwazi yon pwodui dabò.'); return; }
  const base = fmt === 'xlsx' ? '<?= SITE_URL ?>/seller/backend/xlsx_template.php' : '<?= SITE_URL ?>/seller/backend/csv_template.php';
  window.location.href = base + '?id=' + encodeURIComponent(id);
}
</script>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>