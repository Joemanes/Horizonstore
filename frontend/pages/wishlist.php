<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = t('wl_page_title');
if (!isLoggedIn()) { setFlash('info',t('wl_login_required')); header('Location:'.SITE_URL.'/backend/auth/login.php'); exit; }
$db  = getDB();
$uid = currentUser()['id'];
$stmt = $db->prepare("SELECT p.id,p.title,p.price,p.images,p.stock,p.is_active,p.admin_blocked,s.store_name FROM wishlist w JOIN products p ON p.id=w.product_id LEFT JOIN sellers s ON s.id=p.seller_id WHERE w.user_id=? ORDER BY w.created_at DESC");
$stmt->execute([$uid]);
$items = $stmt->fetchAll();
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="max-width:1100px;margin:40px auto;padding:0 20px">
  <h1 style="font-family:var(--font-h);font-size:1.6rem;margin-bottom:24px">
    ❤️ <?= t('wl_heading') ?> <span style="font-size:.95rem;color:var(--gray);font-weight:400">(<?= count($items) ?> <?= t('wl_products_count') ?>)</span>
  </h1>

  <?php if (empty($items)): ?>
  <div style="text-align:center;padding:80px 20px;border:1px dashed var(--border);border-radius:var(--radius)">
    <div style="font-size:4rem;margin-bottom:16px">💔</div>
    <h2 style="font-family:var(--font-h);margin-bottom:10px;color:var(--white)"><?= t('wl_empty_title') ?></h2>
    <p style="color:var(--gray);margin-bottom:24px"><?= t('wl_empty_desc') ?></p>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary"><?= t('wl_explore_btn') ?></a>
  </div>

  <?php else: ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:18px">
    <?php foreach ($items as $p):
      $imgs  = json_decode($p['images'] ?? '[]', true);
      $img   = $imgs[0] ?? '';
      $avail = $p['is_active'] && !$p['admin_blocked'] && $p['stock'] > 0;
    ?>
    <div id="wish-<?= $p['id'] ?>" style="background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;transition:var(--t)"
         onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--border)'">
      <div style="position:relative">
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>">
          <?php if ($img): ?>
            <img src="<?= htmlspecialchars($img) ?>" style="width:100%;height:175px;object-fit:cover;display:block" alt="">
          <?php else: ?>
            <div style="width:100%;height:175px;background:var(--dark-3);display:flex;align-items:center;justify-content:center;font-size:2.5rem">🖼️</div>
          <?php endif; ?>
        </a>
        <?php if (!$avail): ?>
        <div style="position:absolute;top:8px;left:8px;background:rgba(0,0,0,.75);color:var(--danger);font-size:.72rem;font-weight:700;padding:3px 8px;border-radius:4px"><?= t('wl_out_of_stock') ?></div>
        <?php endif; ?>
        <button onclick="removeWish('<?= $p['id'] ?>')" title="<?= t('wl_remove_title') ?>"
                style="position:absolute;top:8px;right:8px;background:rgba(0,0,0,.65);border:none;color:#e44;width:30px;height:30px;border-radius:50%;cursor:pointer;font-size:.85rem;display:flex;align-items:center;justify-content:center">❤️</button>
      </div>
      <div style="padding:12px">
        <?php if ($p['store_name']): ?>
        <div style="font-size:.75rem;color:var(--gray);margin-bottom:4px"><?= htmlspecialchars($p['store_name']) ?></div>
        <?php endif; ?>
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" style="font-size:.88rem;font-weight:600;color:var(--white);text-decoration:none;display:block;margin-bottom:8px;line-height:1.3">
          <?= htmlspecialchars($p['title']) ?>
        </a>
        <div style="font-size:1rem;font-weight:700;color:var(--gold);margin-bottom:12px">HTG <?= number_format($p['price'],2) ?></div>
        <?php if ($avail): ?>
        <button onclick="addToCart('<?= $p['id'] ?>',this)" class="btn btn-primary btn-full" style="font-size:.82rem;padding:8px">
          🛒 <?= t('wl_add_to_cart') ?>
        </button>
        <?php else: ?>
        <button disabled class="btn btn-full" style="font-size:.82rem;padding:8px;opacity:.4;cursor:not-allowed"><?= t('wl_not_available') ?></button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
var HS_WL_MSG = { addToCart: <?= json_encode(t('wl_add_to_cart')) ?>, added: <?= json_encode(t('wl_added')) ?> };
function removeWish(pid){fetch('<?= SITE_URL ?>/backend/api/wishlist.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'product_id='+pid}).then(r=>r.json()).then(d=>{if(d.success){const el=document.getElementById('wish-'+pid);if(el){el.style.opacity='0';el.style.transform='scale(.9)';el.style.transition='all .2s';setTimeout(()=>el.remove(),200);}}});}
function addToCart(pid,btn){btn.disabled=true;btn.textContent='⏳...';fetch('<?= SITE_URL ?>/backend/api/cart.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'action=add&product_id='+pid+'&qty=1'}).then(r=>r.json()).then(d=>{if(d.success){btn.textContent='✅ '+HS_WL_MSG.added;setTimeout(()=>{btn.disabled=false;btn.textContent='🛒 '+HS_WL_MSG.addToCart;},2000);}else{btn.disabled=false;btn.textContent='🛒 '+HS_WL_MSG.addToCart;}});}
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>