<?php
/**
 * HorizonStore — Page "Modifye Pwodui"
 * =====================================
 * Paj sa a pèmèt vandè a edite yon pwodui egzistan.
 * Li pre-ranpli tout champ yo epi soumèt nan dashboard.php?action=edit_product
 */

require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$user   = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]); $seller = $seller->fetch();
if (!$seller || $seller['status'] !== 'APPROVED') {
    header("Location: pending.php"); exit;
}
if ($seller['is_blocked']) { header("Location: blocked.php"); exit; }

$productId = $_GET['id'] ?? '';
if (!$productId) {
    setFlash('error', 'ID pwodui manke.');
    header("Location: dashboard.php?tab=products"); exit;
}

$product = $db->prepare("SELECT * FROM products WHERE id=? AND seller_id=?");
$product->execute([$productId, $seller['id']]);
$product = $product->fetch();

if (!$product) {
    setFlash('error', 'Pwodui pa jwenn oswa li pa pou ou.');
    header("Location: dashboard.php?tab=products"); exit;
}

$categories = $db->query("SELECT * FROM categories ORDER BY sort_order ASC")->fetchAll();

$images    = json_decode($product['images']    ?? '[]', true) ?: [];
$variants  = $db->prepare("SELECT * FROM product_variants WHERE product_id=? ORDER BY size,color");
$variants->execute([$productId]); $variants = $variants->fetchAll();

$specs = [];
try {
    $specsStmt = $db->prepare("SELECT * FROM product_specifications WHERE product_id=? ORDER BY sort_order");
    $specsStmt->execute([$productId]); $specs = $specsStmt->fetchAll();
} catch(Exception $e) {}

$pageTitle = "Modifye Pwodui — HorizonStore";
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
:root{--accent:#c9a84c;--radius:14px;--surface:var(--dark-2)}
.ep-wrap{max-width:860px;margin:32px auto;padding:0 16px}
.ep-card{background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);padding:28px;margin-bottom:20px}
.ep-title{font-size:1.1rem;font-weight:700;margin-bottom:18px;color:var(--gold);border-bottom:1px solid var(--border);padding-bottom:10px}
.ep-label{display:block;font-size:.82rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px}
.ep-input{width:100%;padding:10px 12px;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;color:var(--white);font-size:.9rem;outline:none;transition:border-color .2s}
.ep-input:focus{border-color:var(--gold)}
.ep-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.ep-grid3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
.ep-fg{margin-bottom:14px}
.ep-hint{font-size:.75rem;color:var(--gray);margin-top:4px}
.ep-thumb{width:80px;height:80px;object-fit:cover;border-radius:8px;border:1px solid var(--border)}
.ep-img-list{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.ep-img-wrap{position:relative;display:inline-block}
.ep-img-del{position:absolute;top:-6px;right:-6px;background:#e05252;color:#fff;border:none;border-radius:50%;width:20px;height:20px;font-size:12px;cursor:pointer;display:flex;align-items:center;justify-content:center;line-height:1}
.ep-actions{display:flex;gap:12px;justify-content:flex-end;margin-top:24px;flex-wrap:wrap}
textarea.ep-input{min-height:120px;resize:vertical}
</style>

<div class="ep-wrap">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px">
    <div>
      <h1 style="font-size:1.4rem;font-weight:800;margin:0">✏️ Modifye Pwodui</h1>
      <div style="font-size:.8rem;color:var(--gray);margin-top:3px">ID: <?= esc(substr($productId,0,12)) ?>...</div>
    </div>
    <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php?tab=products" class="btn btn-outline btn-sm">← Retounen</a>
  </div>

  <form method="POST" action="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php" enctype="multipart/form-data">
    <input type="hidden" name="_csrf"       value="<?= csrfToken() ?>">
    <input type="hidden" name="action"      value="edit_product">
    <input type="hidden" name="product_id"  value="<?= esc($productId) ?>">
    <input type="hidden" name="existing_images"    id="existing_images_input"    value="<?= esc(json_encode($images)) ?>">
    <input type="hidden" name="existing_positions" id="existing_positions_input" value="<?= esc($product['image_positions'] ?? '[]') ?>">
    <input type="hidden" name="variants_json" id="variants_json" value="<?= esc(json_encode($variants)) ?>">
    <input type="hidden" name="specs_json"    id="specs_json"    value="<?= esc(json_encode(array_map(fn($s)=>['key'=>$s['spec_key'],'value'=>$s['spec_value']],$specs))) ?>">

    <!-- ── Enfòmasyon Debaz ── -->
    <div class="ep-card">
      <div class="ep-title">📝 Enfòmasyon Debaz</div>
      <div class="ep-fg">
        <label class="ep-label">Tit Pwodui *</label>
        <input class="ep-input" type="text" name="title" value="<?= esc($product['title']) ?>" required maxlength="200">
        <div class="ep-hint">Tit la ap tradwi otomatikman nan 4 lang (ht, fr, en, es)</div>
      </div>
      <div class="ep-fg">
        <label class="ep-label">Deskripsyon</label>
        <textarea class="ep-input" name="description"><?= esc($product['description'] ?? '') ?></textarea>
      </div>
      <div class="ep-grid2">
        <div class="ep-fg">
          <label class="ep-label">Kategori *</label>
          <select class="ep-input" name="category_id" required>
            <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['id'] ?>" <?= $cat['id'] == $product['category_id'] ? 'selected' : '' ?>>
              <?= esc($cat['icon'] ?? '') ?> <?= esc(getCategoryName($cat)) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ep-fg">
          <label class="ep-label">Etat Pwodui</label>
          <select class="ep-input" name="condition_label">
            <option value="">— Chwazi —</option>
            <?php foreach(['Nèf','Tankou Nèf','Bon Etat','Okasyon'] as $c): ?>
            <option value="<?= $c ?>" <?= ($product['condition_label']??'')===$c?'selected':'' ?>><?= $c ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="ep-fg">
        <label class="ep-label">Tags (separe pa virgil)</label>
        <input class="ep-input" type="text" name="tags" value="<?= esc($product['tags'] ?? '') ?>" placeholder="ex: elektronik, iphone, telefon">
      </div>
    </div>

    <!-- ── Pri & Stock ── -->
    <div class="ep-card">
      <div class="ep-title">💰 Pri &amp; Stock</div>
      <div class="ep-grid3">
        <div class="ep-fg">
          <label class="ep-label">Pri (HTG) *</label>
          <input class="ep-input" type="number" name="price" value="<?= $product['price'] ?>" min="0" step="0.01" required>
        </div>
        <div class="ep-fg">
          <label class="ep-label">Pri Orijinal (baze)</label>
          <input class="ep-input" type="number" name="compare_price" value="<?= $product['compare_price'] ?? '' ?>" min="0" step="0.01">
          <div class="ep-hint">Si mete, afiche kòm pri baze ki bare</div>
        </div>
        <div class="ep-fg">
          <label class="ep-label">Stock *</label>
          <input class="ep-input" type="number" name="stock" value="<?= $product['stock'] ?>" min="0" required>
        </div>
      </div>
      <div class="ep-grid2">
        <div class="ep-fg">
          <label class="ep-label">
            <input type="checkbox" name="is_flash_sale" value="1" <?= $product['is_flash_sale'] ? 'checked' : '' ?>>
            ⚡ Flash Sale
          </label>
        </div>
        <div class="ep-fg">
          <label class="ep-label">Dat Fen Flash Sale</label>
          <input class="ep-input" type="datetime-local" name="flash_sale_end" value="<?= $product['flash_sale_end'] ? date('Y-m-d\TH:i', strtotime($product['flash_sale_end'])) : '' ?>">
        </div>
      </div>
    </div>

    <!-- ── Foto Egzistan ── -->
    <div class="ep-card">
      <div class="ep-title">🖼️ Foto Pwodui</div>

      <?php if (!empty($images)): ?>
      <div style="margin-bottom:14px">
        <div style="font-size:.82rem;color:var(--gray-lt);margin-bottom:8px;font-weight:600">Foto aktyèl yo (klike ❌ pou retire):</div>
        <div class="ep-img-list" id="img-existing-list">
          <?php foreach ($images as $idx => $imgUrl): ?>
          <div class="ep-img-wrap" id="img-wrap-<?= $idx ?>">
            <img class="ep-thumb" src="<?= esc($imgUrl) ?>" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2280%22 height=%2280%22><rect fill=%22%23333%22 width=%2280%22 height=%2280%22/><text fill=%22%23666%22 font-size=%2224%22 x=%2240%22 y=%2248%22 text-anchor=%22middle%22>?</text></svg>'">
            <button type="button" class="ep-img-del" onclick="removeExistingImg(<?= $idx ?>, <?= esc(json_encode($imgUrl)) ?>)">×</button>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="ep-fg">
        <label class="ep-label">Ajoute Nouvo Foto (opsyonèl)</label>
        <input class="ep-input" type="file" name="product_images[]" multiple accept="image/*" style="padding:6px">
        <div class="ep-hint">JPG, PNG, WEBP — maks 5MB chak. Foto yo ap ajoute sou foto egzistan yo.</div>
      </div>
      <input type="hidden" name="image_mode" value="upload">
    </div>

    <!-- ── Bouton Aksyon ── -->
    <div class="ep-actions">
      <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php?tab=products" class="btn btn-outline">Anile</a>
      <button type="submit" class="btn btn-primary">💾 Sove Chanjman</button>
    </div>
  </form>
</div>

<script>
let existingImages = <?= json_encode($images) ?>;
let existingPositions = <?= json_encode(json_decode($product['image_positions'] ?? '[]', true) ?: []) ?>;

function removeExistingImg(idx, url) {
  const wrap = document.getElementById('img-wrap-' + idx);
  if (wrap) wrap.remove();
  existingImages = existingImages.filter(u => u !== url);
  existingPositions = existingPositions.filter((_, i) => i !== idx);
  document.getElementById('existing_images_input').value = JSON.stringify(existingImages);
  document.getElementById('existing_positions_input').value = JSON.stringify(existingPositions);
}
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>
