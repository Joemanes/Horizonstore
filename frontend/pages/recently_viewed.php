<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
// Pwodui wè dènyèman — soti localStorage (JS) oswa baz done si konekte
$pageTitle = 'Pwodui Wè Dènyèman';
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="max-width:1100px;margin:32px auto;padding:0 16px">
  <h2 style="font-size:1.3rem;font-weight:800;margin-bottom:24px">
    <i class="fas fa-history" style="color:var(--gold)"></i> Pwodui Ou Wè Dènyèman
  </h2>
  <div id="rvGrid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px"></div>
  <div id="rvEmpty" style="text-align:center;padding:60px 20px;color:var(--gray);display:none">
    <i class="fas fa-eye-slash" style="font-size:3rem;display:block;margin-bottom:14px;color:var(--border)"></i>
    <div>Ou poko wè okenn pwodui</div>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary btn-sm" style="margin-top:16px">Navige Pwodui</a>
  </div>
</div>
<script>
const SITE = '<?= SITE_URL ?>';
const ids  = JSON.parse(localStorage.getItem('hs_rv') || '[]').slice(0,24);
if (!ids.length) { document.getElementById('rvEmpty').style.display='block'; }
else {
  fetch(SITE+'/backend/api/products_by_ids.php?ids='+ids.join(','))
    .then(r=>r.json()).then(data=>{
      const grid = document.getElementById('rvGrid');
      if(!data.products||!data.products.length){document.getElementById('rvEmpty').style.display='block';return;}
      data.products.forEach(p=>{
        const card = document.createElement('a');
        card.href = SITE+'/frontend/pages/product.php?id='+p.id;
        card.style.cssText='text-decoration:none;background:var(--dark-2);border:1px solid var(--border);border-radius:12px;overflow:hidden;display:block;transition:border-color .2s';
        card.onmouseover=()=>card.style.borderColor='var(--gold)';
        card.onmouseout=()=>card.style.borderColor='var(--border)';
        card.innerHTML = `
          <img src="${p.thumb}" onerror="this.src='${SITE}/assets/img/no-img.png'"
               style="width:100%;height:160px;object-fit:cover">
          <div style="padding:12px">
            <div style="font-size:.85rem;font-weight:600;margin-bottom:6px;line-height:1.3">${p.title}</div>
            <div style="font-size:1rem;font-weight:800;color:#c9a84c">${p.price}</div>
            ${p.rating>0?`<div style="color:#c9a84c;font-size:.75rem;margin-top:3px">★ ${p.rating}</div>`:''}
          </div>`;
        grid.appendChild(card);
      });
    }).catch(()=>{ document.getElementById('rvEmpty').style.display='block'; });
}
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
