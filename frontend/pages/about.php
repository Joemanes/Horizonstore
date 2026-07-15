<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = t('about_page_title');
$lang = $_SESSION['lang'] ?? 'ht';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.about-hero{background:linear-gradient(135deg,#0b1523 0%,#1a2433 60%,#0f1d2e 100%);padding:80px 20px;text-align:center;position:relative;overflow:hidden}
.about-hero::before{content:'';position:absolute;top:-60px;right:-60px;width:300px;height:300px;background:radial-gradient(circle,rgba(201,168,76,.12),transparent 70%);pointer-events:none}
.about-hero h1{font-size:clamp(1.8rem,4vw,3rem);font-weight:900;margin-bottom:16px;background:linear-gradient(135deg,#c9a84c,#f0d080,#a07830);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.about-hero p{max-width:640px;margin:0 auto;font-size:1.05rem;color:#b0bec5;line-height:1.7}
.about-section{max-width:1100px;margin:0 auto;padding:60px 20px}
.about-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:24px;margin:40px 0}
.about-card{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:28px 24px;text-align:center;transition:border-color .25s,transform .25s}
.about-card:hover{border-color:var(--gold);transform:translateY(-4px)}
.about-card .icon{width:60px;height:60px;border-radius:50%;background:linear-gradient(135deg,rgba(201,168,76,.2),rgba(201,168,76,.05));display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:1.6rem}
.about-card h3{font-size:1rem;font-weight:700;margin-bottom:8px;color:#f0f0f0}
.about-card p{font-size:.85rem;color:var(--gray-lt);line-height:1.6}
.stat-band{background:linear-gradient(135deg,rgba(201,168,76,.08),rgba(201,168,76,.03));border:1px solid rgba(201,168,76,.15);border-radius:16px;padding:40px 20px;margin:40px 0;text-align:center}
.stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:24px;max-width:700px;margin:0 auto}
.stat-item .num{font-size:2.2rem;font-weight:900;color:var(--gold);font-family:var(--font-h);display:block;counter-reset:num}
.stat-item .lbl{font-size:.82rem;color:var(--gray-lt);margin-top:4px}
.team-section{margin:50px 0}
.values-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin:28px 0}
.value-item{display:flex;gap:14px;align-items:flex-start;background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:20px}
.value-item .vi{font-size:1.4rem;flex-shrink:0;margin-top:2px}
.value-item h4{font-size:.9rem;font-weight:700;margin-bottom:4px}
.value-item p{font-size:.82rem;color:var(--gray-lt);line-height:1.5}
.mission-block{background:var(--dark-2);border:1px solid var(--border);border-left:4px solid var(--gold);border-radius:12px;padding:28px 24px;margin:32px 0}
.mission-block h2{font-size:1.2rem;font-weight:800;margin-bottom:10px}
.mission-block p{color:var(--gray-lt);line-height:1.7}
.cta-band{text-align:center;background:linear-gradient(135deg,rgba(201,168,76,.1),rgba(201,168,76,.03));border:1px solid rgba(201,168,76,.2);border-radius:16px;padding:48px 24px;margin-top:48px}
.cta-band h2{font-size:1.6rem;font-weight:800;margin-bottom:10px}
.cta-band p{color:var(--gray-lt);margin-bottom:24px}
.about-section h2.section-title{font-size:1.4rem;font-weight:800;position:relative;padding-bottom:12px;margin-bottom:0}
.about-section h2.section-title::after{content:'';position:absolute;left:0;bottom:0;width:48px;height:3px;background:var(--gold);border-radius:2px}

/* ── Bòdi anime (animated glowing border) ── */
@property --hs-angle {
  syntax: '<angle>';
  initial-value: 0deg;
  inherits: false;
}
@keyframes hs-border-spin {
  to { --hs-angle: 360deg; }
}
.about-card,
.mission-block,
.cta-band {
  position: relative;
  border: 1.5px solid transparent;
  background:
    linear-gradient(var(--dark-2), var(--dark-2)) padding-box,
    conic-gradient(from var(--hs-angle), transparent 0%, var(--gold) 12%, transparent 28%, transparent 100%) border-box;
  animation: hs-border-spin 4.5s linear infinite;
}
.mission-block { border-left: 1.5px solid transparent; } /* retire aksan goch orijinal la, bòdi anime a ranplase l */
.about-card:hover { transform: translateY(-4px); animation-duration: 1.8s; }
.cta-band { background: linear-gradient(rgba(201,168,76,.06),rgba(201,168,76,.02)) padding-box,
    conic-gradient(from var(--hs-angle), transparent 0%, var(--gold) 12%, transparent 28%, transparent 100%) border-box; }
@media (prefers-reduced-motion: reduce) {
  .about-card, .mission-block, .cta-band { animation: none; border-color: var(--border); }
}
</style>

<!-- HERO -->
<div class="about-hero">
  <h1>🌐 HorizonStore</h1>
  <p><?= t('about_hero_desc') ?></p>
</div>

<div class="about-section">

  <!-- MISSION -->
  <div class="mission-block">
    <h2>🎯 <?= t('about_mission_title') ?></h2>
    <p><?= t('about_mission_desc') ?></p>
  </div>

  <!-- STATS -->
  <div class="stat-band">
    <div class="stat-grid">
      <div class="stat-item">
        <span class="num" id="cnt-sellers">0</span>
        <div class="lbl"><?= t('about_stat_sellers') ?></div>
      </div>
      <div class="stat-item">
        <span class="num" id="cnt-products">0</span>
        <div class="lbl"><?= t('about_stat_products') ?></div>
      </div>
      <div class="stat-item">
        <span class="num" id="cnt-orders">0</span>
        <div class="lbl"><?= t('about_stat_orders') ?></div>
      </div>
      <div class="stat-item">
        <span class="num" id="cnt-zones">10</span>
        <div class="lbl"><?= t('about_stat_zones') ?></div>
      </div>
    </div>
  </div>

  <!-- POUKISA CHWAZI NOU -->
  <h2 class="section-title" style="margin-bottom:32px"><?= t('about_why_title') ?></h2>
  <div class="about-grid">
    <div class="about-card">
      <div class="icon">🔒</div>
      <h3><?= t('about_f1_title') ?></h3>
      <p><?= t('about_f1_desc') ?></p>
    </div>
    <div class="about-card">
      <div class="icon">🚀</div>
      <h3><?= t('about_f2_title') ?></h3>
      <p><?= t('about_f2_desc') ?></p>
    </div>
    <div class="about-card">
      <div class="icon">🌍</div>
      <h3><?= t('about_f3_title') ?></h3>
      <p><?= t('about_f3_desc') ?></p>
    </div>
    <div class="about-card">
      <div class="icon">🏪</div>
      <h3><?= t('about_f4_title') ?></h3>
      <p><?= t('about_f4_desc') ?></p>
    </div>
    <div class="about-card">
      <div class="icon">💬</div>
      <h3><?= t('about_f5_title') ?></h3>
      <p><?= t('about_f5_desc') ?></p>
    </div>
    <div class="about-card">
      <div class="icon">📱</div>
      <h3><?= t('about_f6_title') ?></h3>
      <p><?= t('about_f6_desc') ?></p>
    </div>
  </div>

  <!-- VALÈ -->
  <h2 class="section-title" style="margin:50px 0 32px"><?= t('about_values_title') ?></h2>
  <div class="values-list">
    <div class="value-item">
      <span class="vi">🤝</span>
      <div>
        <h4><?= t('about_v1_title') ?></h4>
        <p><?= t('about_v1_desc') ?></p>
      </div>
    </div>
    <div class="value-item">
      <span class="vi">⚡</span>
      <div>
        <h4><?= t('about_v2_title') ?></h4>
        <p><?= t('about_v2_desc') ?></p>
      </div>
    </div>
    <div class="value-item">
      <span class="vi">🌱</span>
      <div>
        <h4><?= t('about_v3_title') ?></h4>
        <p><?= t('about_v3_desc') ?></p>
      </div>
    </div>
    <div class="value-item">
      <span class="vi">🛡️</span>
      <div>
        <h4><?= t('about_v4_title') ?></h4>
        <p><?= t('about_v4_desc') ?></p>
      </div>
    </div>
  </div>

  <!-- CTA -->
  <div class="cta-band">
    <h2>✨ <?= t('about_cta_title') ?></h2>
    <p><?= t('about_cta_desc') ?></p>
    <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
      <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary">
        <i class="fas fa-shopping-bag"></i> <?= t('about_cta_browse') ?>
      </a>
      <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="btn btn-outline">
        <i class="fas fa-store"></i> <?= t('about_cta_become_seller') ?>
      </a>
    </div>
  </div>
</div>

<script>
// Animate counters with DB fetch
fetch('<?= SITE_URL ?>/backend/api/stats_public.php')
  .then(r=>r.json())
  .then(d=>{
    animCount('cnt-sellers',  d.sellers  || 12);
    animCount('cnt-products', d.products || 340);
    animCount('cnt-orders',   d.orders   || 850);
  }).catch(()=>{
    animCount('cnt-sellers',12);
    animCount('cnt-products',340);
    animCount('cnt-orders',850);
  });

function animCount(id, target){
  const el = document.getElementById(id);
  if(!el) return;
  let start=0, inc=Math.ceil(target/60);
  const t = setInterval(()=>{
    start = Math.min(start+inc, target);
    el.textContent = start.toLocaleString();
    if(start>=target) clearInterval(t);
  }, 25);
}
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
