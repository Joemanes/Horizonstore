<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$db   = getDB();
$lang = $_SESSION['lang'] ?? 'ht';

// Chaje ID yo soti URL (maks 3)
$ids = array_filter(array_slice(explode(',', $_GET['ids'] ?? ''), 0, 3));
if (count($ids) < 2) {
    setFlash('err','Chwazi omwen 2 pwodui pou konpare.');
    header('Location: ' . SITE_URL . '/frontend/pages/products.php'); exit;
}

// Chaje pwodui yo
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $db->prepare("SELECT p.*, c.name AS cat_name, s.store_name,
    COALESCE(p.avg_rating,p.rating,0) AS avg_rating,
    COALESCE(p.num_reviews,0) AS num_reviews
    FROM products p
    LEFT JOIN categories c ON c.id=p.category_id
    LEFT JOIN sellers s ON s.id=p.seller_id
    WHERE p.id IN ($placeholders) AND p.is_active=1");
$stmt->execute($ids);
$products = $stmt->fetchAll();

if (count($products) < 2) {
    header('Location: ' . SITE_URL . '/frontend/pages/products.php'); exit;
}

// Atribi pou konpare
$titleKey = match($lang){'en'=>'title_en','fr'=>'title_fr','es'=>'title_es',default=>'title_ht'};

$pageTitle = 'Konpare Pwodui — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.cmp-wrap{max-width:1100px;margin:32px auto;padding:0 16px}
.cmp-table{width:100%;border-collapse:collapse;table-layout:fixed}
.cmp-table th,.cmp-table td{padding:14px 16px;border:1px solid var(--border);vertical-align:middle}
.cmp-table thead th{background:var(--dark-2);text-align:center}
.cmp-table tbody tr:nth-child(even){background:rgba(255,255,255,.02)}
.cmp-table .row-lbl{background:rgba(201,168,76,.06);font-weight:700;font-size:.82rem;color:var(--gray-lt);width:130px;text-align:left}
.cmp-img{width:120px;height:120px;object-fit:cover;border-radius:10px;margin-bottom:8px}
.cmp-name{font-weight:700;font-size:.9rem;line-height:1.4}
.cmp-price{font-size:1.3rem;font-weight:900;color:var(--gold)}
.cmp-stars{color:#c9a84c;font-size:.85rem}
.best-val{background:rgba(76,175,77,.08)!important;border-left:3px solid #4caf7d}
.worst-val{background:rgba(224,82,82,.05)!important}
.cmp-remove{font-size:.72rem;color:#e05252;cursor:pointer;text-decoration:none;display:block;margin-top:6px}
</style>

<div class="cmp-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px">
    <h2 style="font-size:1.3rem;font-weight:800">
      <i class="fas fa-balance-scale" style="color:var(--gold)"></i> Konpare Pwodui
    </h2>
    <a href="javascript:history.back()" class="btn btn-outline btn-sm">
      <i class="fas fa-arrow-left"></i> Retounen
    </a>
  </div>

  <div style="overflow-x:auto">
    <table class="cmp-table">
      <!-- HEADER: imaj + non -->
      <thead>
        <tr>
          <th class="row-lbl"></th>
          <?php foreach($products as $p):
            $imgs  = json_decode($p['images']??'[]',true);
            $thumb = !empty($imgs[0]) ? (str_starts_with($imgs[0],'http')?$imgs[0]:SITE_URL.'/uploads/'.$imgs[0]) : SITE_URL.'/assets/img/no-img.png';
          ?>
          <th style="text-align:center;padding:16px">
            <img src="<?= htmlspecialchars($thumb) ?>" class="cmp-img" alt="">
            <div class="cmp-name"><?= htmlspecialchars($p[$titleKey] ?: $p['title']) ?></div>
            <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" class="btn btn-outline btn-sm" style="margin-top:8px">Wè Pwodui</a>
          </th>
          <?php endforeach; ?>
        </tr>
      </thead>

      <tbody>
        <!-- Pri -->
        <?php
          $prices = array_column($products,'price');
          $minPrice = min($prices); $maxPrice = max($prices);
        ?>
        <tr>
          <td class="row-lbl">💰 Pri</td>
          <?php foreach($products as $p): ?>
          <td class="<?= $p['price']==$minPrice?'best-val':($p['price']==$maxPrice&&count(array_unique($prices))>1?'worst-val':'') ?>" style="text-align:center">
            <div class="cmp-price"><?= formatPrice($p['price']) ?></div>
            <?php if($p['compare_price']??0): ?>
            <div style="text-decoration:line-through;color:var(--gray);font-size:.8rem"><?= formatPrice($p['compare_price']) ?></div>
            <?php endif; ?>
          </td>
          <?php endforeach; ?>
        </tr>

        <!-- Evalyasyon -->
        <?php $ratings = array_column($products,'avg_rating'); $maxR=max($ratings); ?>
        <tr>
          <td class="row-lbl">⭐ Nòt</td>
          <?php foreach($products as $p): ?>
          <td class="<?= $p['avg_rating']==$maxR&&$maxR>0?'best-val':'' ?>" style="text-align:center">
            <?php if($p['avg_rating']>0): ?>
            <div class="cmp-stars">
              <?php for($i=1;$i<=5;$i++) echo $i<=$p['avg_rating']?'★':'☆'; ?>
            </div>
            <div style="font-size:.8rem;color:var(--gray-lt)"><?= number_format($p['avg_rating'],1) ?>/5 (<?= $p['num_reviews'] ?> revizyon)</div>
            <?php else: ?>
            <span style="color:var(--gray);font-size:.8rem">Pa gen evalyasyon</span>
            <?php endif; ?>
          </td>
          <?php endforeach; ?>
        </tr>

        <!-- Disponibilite -->
        <tr>
          <td class="row-lbl">📦 Stock</td>
          <?php foreach($products as $p): ?>
          <td style="text-align:center">
            <?php if(($p['stock']??0)>10): ?>
            <span style="color:#4caf7d;font-weight:700">✅ Disponib</span>
            <?php elseif(($p['stock']??0)>0): ?>
            <span style="color:#c9a84c;font-weight:700">⚠️ Sèlman <?= $p['stock'] ?> rete</span>
            <?php else: ?>
            <span style="color:#e05252;font-weight:700">❌ Epize</span>
            <?php endif; ?>
          </td>
          <?php endforeach; ?>
        </tr>

        <!-- Vandè -->
        <tr>
          <td class="row-lbl">🏪 Boutik</td>
          <?php foreach($products as $p): ?>
          <td style="text-align:center;font-size:.85rem">
            <a href="<?= SITE_URL ?>/seller/frontend/pages/store.php?id=<?= $p['seller_id'] ?>" style="color:var(--gold)"><?= htmlspecialchars($p['store_name']??'—') ?></a>
          </td>
          <?php endforeach; ?>
        </tr>

        <!-- Kategori -->
        <tr>
          <td class="row-lbl">🏷️ Kategori</td>
          <?php foreach($products as $p): ?>
          <td style="text-align:center;font-size:.85rem;color:var(--gray-lt)"><?= htmlspecialchars($p['cat_name']??'—') ?></td>
          <?php endforeach; ?>
        </tr>

        <!-- Flash Sale -->
        <tr>
          <td class="row-lbl">⚡ Flash Sale</td>
          <?php foreach($products as $p): ?>
          <td style="text-align:center">
            <?= ($p['is_flash_sale']??0) ? '<span style="color:#ff6b35;font-weight:700">⚡ Wi</span>' : '<span style="color:var(--gray)">Non</span>' ?>
          </td>
          <?php endforeach; ?>
        </tr>

        <!-- Bouton Ajoute panier -->
        <tr>
          <td class="row-lbl"></td>
          <?php foreach($products as $p): ?>
          <td style="text-align:center">
            <button class="btn btn-primary btn-sm" onclick="addToCart('<?= $p['id'] ?>')">
              <i class="fas fa-cart-plus"></i> Ajoute Panier
            </button>
          </td>
          <?php endforeach; ?>
        </tr>
      </tbody>
    </table>
  </div>

  <div style="text-align:center;margin-top:20px">
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-outline btn-sm">
      <i class="fas fa-plus"></i> Ajoute Yon Lòt Pwodui
    </a>
  </div>
</div>

<script>
// Stoke lis konpare nan localStorage
function addToCart(id) {
    fetch('<?= SITE_URL ?>/backend/api/cart.php', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'action=add&product_id='+id+'&quantity=1'
    }).then(r=>r.json()).then(d=>{
        if(d.ok) { location.href='<?= SITE_URL ?>/frontend/pages/cart.php'; }
        else alert(d.msg||'Erè');
    });
}

// Boton "Konpare" sou paj pwodui - sèvi ak sa nan products.php
window.toggleCompare = function(pid, btn) {
    let stored = JSON.parse(localStorage.getItem('hs_compare')||'[]');
    if (stored.includes(pid)) {
        stored = stored.filter(x=>x!==pid);
        btn && (btn.textContent = '⚖ Konpare');
    } else {
        if (stored.length >= 3) { alert('Ou ka konpare maks 3 pwodui.'); return; }
        stored.push(pid);
        btn && (btn.textContent = '✓ Ajoute');
    }
    localStorage.setItem('hs_compare', JSON.stringify(stored));
    updateCompareBar();
};

function updateCompareBar() {
    const stored = JSON.parse(localStorage.getItem('hs_compare')||'[]');
    let bar = document.getElementById('compareBar');
    if (!stored.length) { if(bar) bar.remove(); return; }
    if (!bar) {
        bar = document.createElement('div');
        bar.id = 'compareBar';
        bar.style.cssText = 'position:fixed;bottom:0;left:0;right:0;background:#1a2433;border-top:2px solid var(--gold);padding:12px 20px;display:flex;align-items:center;gap:14px;z-index:9998;flex-wrap:wrap';
        document.body.appendChild(bar);
    }
    bar.innerHTML = `
        <span style="font-weight:700;color:var(--gold)">⚖ Konpare (${stored.length}/3)</span>
        <button onclick="doCompare()" class="btn btn-primary btn-sm">Konpare Kounye a</button>
        <button onclick="localStorage.removeItem('hs_compare');document.getElementById('compareBar').remove()" style="background:none;border:none;color:var(--gray);cursor:pointer">Efase</button>
    `;
}
function doCompare() {
    const ids = JSON.parse(localStorage.getItem('hs_compare')||'[]');
    if (ids.length < 2) { alert('Chwazi omwen 2 pwodui.'); return; }
    location.href = '<?= SITE_URL ?>/frontend/pages/compare.php?ids=' + ids.join(',');
}
document.addEventListener('DOMContentLoaded', updateCompareBar);
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
