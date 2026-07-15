<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/seo.php'; // pou makeSlug()
require_once __DIR__ . '/../../backend/helpers/product_template.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();

$coreKeys = pt_core_keys(); // title, price, compare_price, stock, category_id, description, is_flash_sale
$catRows  = $db->query("SELECT id,name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$validCatIds = array_column($catRows, 'id');

$summary = null; // ['ok'=>bool, 'globalError'=>?, 'results'=>[ ['row'=>n,'ok'=>bool,'title'=>..,'msg'=>..], ... ], 'created'=>n, 'updated'=>n, 'failed'=>n ]

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $postMax = ini_get('post_max_size');
        $summary = ['ok' => false, 'globalError' => "Fichye a twò gwo pou sèvè a resevwa l (limit total sèvè a: $postMax). Redwi gwosè fichye a oswa mande administratè sèvè a ogmante 'post_max_size' nan php.ini.", 'results' => [], 'created' => 0, 'updated' => 0, 'failed' => 0];
    } else {
    verifyCsrf();

    if (empty($_FILES['prod_file']) || ($_FILES['prod_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errCode = $_FILES['prod_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $summary = ['ok' => false, 'globalError' => pt_upload_error_message($errCode), 'results' => [], 'created' => 0, 'updated' => 0, 'failed' => 0];
    } else {
    $tmpPath  = $_FILES['prod_file']['tmp_name'];
    $origName = $_FILES['prod_file']['name'] ?? '';
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $readError = null;
    $table = ($ext === 'xlsx')
        ? pt_read_xlsx_table($tmpPath, $readError)
        : pt_read_csv_table($tmpPath);

    if ($readError) {
        $summary = ['ok' => false, 'globalError' => $readError, 'results' => [], 'created' => 0, 'updated' => 0, 'failed' => 0];
    } elseif (empty($table['headers']) || empty($table['rows'])) {
        $summary = ['ok' => false, 'globalError' => 'Nou pa jwenn okenn liy pwodui nan fichye a. Verifye ou itilize template an mas la, epi ranpli omwen yon liy anba antèt yo.', 'results' => [], 'created' => 0, 'updated' => 0, 'failed' => 0];
    } elseif (count($table['rows']) > 50) {
        $summary = ['ok' => false, 'globalError' => 'Fichye a gen ' . count($table['rows']) . ' liy — limit la se 50 pwodui pa enpòtasyon. Divize fichye a an plizyè moso.', 'results' => [], 'created' => 0, 'updated' => 0, 'failed' => 0];
    } else {
        $headers = $table['headers'];
        $results = [];
        $created = 0; $updated = 0; $failed = 0;
        $rowNum = 1; // liy 1 = antèt nan fichye a

        foreach ($table['rows'] as $r) {
            $rowNum++;

            // Yon liy konplètman vid (ka rive apre normalizasyon) — inyore san erè
            $hasAny = false;
            foreach ($r as $v) { if (trim((string)$v) !== '') { $hasAny = true; break; } }
            if (!$hasAny) continue;

            $productId = trim((string)($r['id'] ?? ''));
            $fields = [];
            $specs  = [];
            foreach ($r as $h => $v) {
                $h = trim($h);
                if ($h === '' || $h === 'id') continue;
                $v = trim((string)$v);
                if (in_array($h, $coreKeys, true)) {
                    $fields[$h] = $v;
                } elseif ($v !== '') {
                    $specs[] = ['key' => $h, 'value' => $v];
                }
            }

            $title   = trim($fields['title'] ?? '');
            $price   = isset($fields['price']) ? floatval(str_replace([',', ' '], '', $fields['price'])) : 0;
            $stock   = isset($fields['stock']) && $fields['stock'] !== '' ? intval($fields['stock']) : 0;
            $catId   = trim($fields['category_id'] ?? '');
            $desc    = $fields['description'] ?? '';
            $compare = (isset($fields['compare_price']) && $fields['compare_price'] !== '') ? floatval($fields['compare_price']) : null;
            $isFlash = (!empty($fields['is_flash_sale']) && in_array(mb_strtolower(trim($fields['is_flash_sale'])), ['1', 'wi', 'yes'], true)) ? 1 : 0;

            $rowErrors = [];
            if ($title === '') $rowErrors[] = "Chan 'title' vid.";
            if ($price <= 0)   $rowErrors[] = "Chan 'price' dwe pozitif.";
            if ($stock < 0)    $rowErrors[] = "Chan 'stock' pa ka negatif.";
            if ($catId === '') {
                $rowErrors[] = "Chan 'category_id' vid.";
            } elseif (!in_array($catId, $validCatIds, true)) {
                $rowErrors[] = "category_id '$catId' pa jwenn nan lis kategori aktif yo.";
            }

            $isUpdate = false;
            if (!$rowErrors && $productId !== '') {
                $chk = $db->prepare("SELECT id FROM products WHERE id = ? AND seller_id = ?");
                $chk->execute([$productId, $seller['id']]);
                if ($chk->fetch()) {
                    $isUpdate = true;
                } else {
                    $rowErrors[] = "ID '$productId' pa apatyen a kont ou.";
                }
            }

            if ($rowErrors) {
                $failed++;
                $results[] = ['row' => $rowNum, 'ok' => false, 'title' => ($title !== '' ? $title : "(liy $rowNum)"), 'msg' => implode(' ', $rowErrors)];
                continue;
            }

            try {
                if ($isUpdate) {
                    $pid = $productId;
                    $db->prepare("UPDATE products SET title=?,description=?,price=?,compare_price=?,stock=?,category_id=?,is_flash_sale=?,updated_at=NOW() WHERE id=? AND seller_id=?")
                       ->execute([$title, $desc, $price, $compare, $stock, $catId, $isFlash, $pid, $seller['id']]);
                    $updated++;
                } else {
                    $pid  = uuid();
                    $slug = makeSlug($title) . '-' . substr($pid, 0, 6);
                    $db->prepare("INSERT INTO products (id,seller_id,title,description,price,compare_price,stock,category_id,slug,is_flash_sale,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,1)")
                       ->execute([$pid, $seller['id'], $title, $desc, $price, $compare, $stock, $catId, $slug, $isFlash]);
                    $created++;
                }

                try {
                    $db->prepare("DELETE FROM product_specifications WHERE product_id=?")->execute([$pid]);
                    $sort = 0;
                    foreach ($specs as $sp) {
                        $db->prepare("INSERT INTO product_specifications (id,product_id,spec_key,spec_value,sort_order) VALUES (?,?,?,?,?)")
                           ->execute([uuid(), $pid, $sp['key'], $sp['value'], $sort++]);
                    }
                } catch (Exception $e) { /* tablo specs pa kreye ankò */ }

                $results[] = ['row' => $rowNum, 'ok' => true, 'title' => $title, 'msg' => $isUpdate ? 'Modifye' : 'Kreye', 'specs' => count($specs)];
            } catch (Exception $e) {
                $failed++;
                $results[] = ['row' => $rowNum, 'ok' => false, 'title' => $title, 'msg' => 'Erè baz done: ' . $e->getMessage()];
            }
        }

        $summary = ['ok' => true, 'globalError' => null, 'results' => $results, 'created' => $created, 'updated' => $updated, 'failed' => $failed];
    }
    } // fèmen else (fichye byen telechaje)
    } // fèmen else (pa gen depasman post_max_size)
}

$pageTitle = 'Enpòte An Mas — HorizonStore';
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.imp-wrap{max-width:900px;margin:32px auto;padding:0 16px}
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
.mode-tabs{display:flex;gap:8px;margin-bottom:20px}
.mode-tabs a{padding:8px 16px;border-radius:9px;font-size:.82rem;font-weight:700;text-decoration:none;border:1px solid var(--border);color:var(--gray-lt)}
.mode-tabs a.active{background:rgba(201,168,76,.12);color:var(--gold);border-color:rgba(201,168,76,.4)}
.res-row{display:flex;align-items:flex-start;gap:8px;padding:8px 10px;border-radius:8px;font-size:.82rem;margin-bottom:4px}
.res-row.ok{background:rgba(76,175,77,.08);color:#4caf7d}
.res-row.err{background:rgba(224,82,82,.08);color:#e05252}
</style>

<div class="imp-wrap">
  <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php" style="color:var(--gray);font-size:.83rem;display:inline-flex;align-items:center;gap:5px;margin-bottom:16px">
    <i class="fas fa-arrow-left"></i> Dashboard
  </a>

  <h2 style="font-size:1.3rem;font-weight:800;margin-bottom:10px">
    <i class="fas fa-layer-group" style="color:var(--gold)"></i> Enpòte Plizyè Pwodui An Mas
  </h2>

  <div class="mode-tabs">
    <a href="<?= SITE_URL ?>/seller/frontend/pages/import_products.php">1 sèl pwodui</a>
    <a href="<?= SITE_URL ?>/seller/frontend/pages/import_products_bulk.php" class="active">An mas (3–50 pwodui)</a>
  </div>

  <?php if ($summary): ?>
    <?php if (!$summary['ok']): ?>
    <div class="alert alert-danger" style="margin-bottom:20px">⚠️ <?= htmlspecialchars($summary['globalError']) ?></div>
    <?php else: ?>
    <div class="imp-card">
      <div style="font-weight:700;margin-bottom:12px">
        ✅ <?= $summary['created'] ?> kreye • ✏️ <?= $summary['updated'] ?> modifye
        <?php if ($summary['failed'] > 0): ?> • ⚠️ <?= $summary['failed'] ?> echwe<?php endif; ?>
      </div>
      <?php foreach ($summary['results'] as $res): ?>
        <div class="res-row <?= $res['ok'] ? 'ok' : 'err' ?>">
          <span><?= $res['ok'] ? '✅' : '❌' ?></span>
          <span><strong>Liy <?= $res['row'] ?></strong> — <?= htmlspecialchars($res['title']) ?>: <?= htmlspecialchars($res['msg']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- FÒMILÈ UPLOAD -->
  <div class="imp-card">
    <h3 style="font-size:.95rem;font-weight:700;margin-bottom:16px"><i class="fas fa-upload" style="color:var(--gold)"></i> Telechaje Fichye Tablo a (3–50 pwodui)</h3>
    <p style="font-size:.8rem;color:var(--gray-lt);margin-bottom:14px">Premye liy fichye a se antèt kolòn yo. Chak lòt liy reprezante <strong>yon pwodui</strong>. Ranpli kolòn <code>id</code> sèlman si w ap modifye yon pwodui ki egziste deja — kite l vid pou yon nouvo pwodui.</p>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <div class="drop-zone" id="dropZone">
        <input type="file" name="prod_file" accept=".csv,.xlsx,.txt" onchange="showFile(this)">
        <i class="fas fa-file-csv" style="font-size:2.5rem;color:var(--gold);margin-bottom:12px;display:block"></i>
        <div id="dzText">Klike oswa glise fichye tablo CSV/Excel ou isit</div>
        <div style="font-size:.78rem;color:var(--gray-lt);margin-top:6px">Format: CSV (vigil ,) oswa Excel .xlsx — max 50 liy pwodui</div>
      </div>
      <button type="submit" class="btn btn-primary" style="margin-top:16px;width:100%">
        <i class="fas fa-upload"></i> Enpòte Tout Pwodui yo
      </button>
    </form>
  </div>

  <!-- TEMPLATE -->
  <div class="imp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px">
      <h3 style="font-size:.95rem;font-weight:700"><i class="fas fa-table" style="color:var(--gold)"></i> Telechaje Template An Mas</h3>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="<?= SITE_URL ?>/seller/backend/bulk_xlsx_template.php"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:1px solid rgba(6,214,160,.4);background:rgba(6,214,160,.08);color:#06D6A0;font-size:11px;font-weight:700;text-decoration:none;font-family:'Nunito',sans-serif">
          <i class="fas fa-file-excel"></i> Excel (.xlsx)
        </a>
        <a href="<?= SITE_URL ?>/seller/backend/bulk_csv_template.php"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:1px solid rgba(255,183,3,.4);background:rgba(255,183,3,.08);color:#FFB703;font-size:11px;font-weight:700;text-decoration:none;font-family:'Nunito',sans-serif">
          <i class="fas fa-file-csv"></i> CSV (.csv)
        </a>
      </div>
    </div>

    <table class="tmpl-table">
      <thead><tr><th>Kolòn</th><th>Egzanp</th><th>Nòt</th></tr></thead>
      <tbody>
        <tr>
          <td style="font-family:monospace;color:var(--gold)">id</td>
          <td style="color:var(--gray-lt)">(vid pou nouvo pwodui)</td>
          <td><span class="opt-badge">Opsyonèl</span></td>
        </tr>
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
      💡 Ajoute nenpòt lòt kolòn nan fichye a (koulè, mak, capacite, materyèl...) — yo ap sove otomatikman kòm spésifikasyon pou chak pwodui. Maksimòm <strong>50 liy pwodui</strong> pa enpòtasyon.
    </p>

    <div style="margin-top:16px">
      <div style="font-size:.82rem;font-weight:700;color:var(--gray-lt);margin-bottom:8px">ID Kategori disponib:</div>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($catRows as $c): ?>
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
</script>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>