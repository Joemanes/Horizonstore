<?php

require_once __DIR__ . '/backend/helpers/functions.php';
require_once __DIR__ . '/backend/cache/cache.php';

$_cacheKey = 'index_' . ($_SESSION['lang'] ?? 'ht');
cache_start($_cacheKey);

$pageTitle = 'HorizonStore — Boutik Anliy Ayiti';
$db = getDB();

$banners = [];
try {
    $banners = $db->query("SELECT id, title, image_url, link_url, media_type FROM banners WHERE is_active=1 ORDER BY position ASC, created_at DESC LIMIT 5")->fetchAll();
} catch(Exception $e) {}

$flashProducts = [];
try {
    $stmt = $db->query("SELECT p.id,p.title,p.title_ht,p.title_en,p.title_fr,p.title_es,p.price,p.compare_price,p.images,p.is_flash_sale,p.flash_sale_end,s.store_name FROM products p LEFT JOIN sellers s ON p.seller_id=s.id WHERE p.is_active=1 AND p.admin_blocked=0 AND p.stock>0 AND p.is_flash_sale=1 AND (p.flash_sale_end IS NULL OR p.flash_sale_end>NOW()) ORDER BY p.created_at DESC LIMIT 8");
    $flashProducts = $stmt->fetchAll();
} catch(Exception $e) {}

$newProducts = [];
try {
    $stmt = $db->query("SELECT p.id,p.title,p.title_ht,p.title_en,p.title_fr,p.title_es,p.price,p.compare_price,p.images,s.store_name FROM products p LEFT JOIN sellers s ON p.seller_id=s.id WHERE p.is_active=1 AND p.admin_blocked=0 AND p.stock>0 ORDER BY p.created_at DESC LIMIT 12");
    $newProducts = $stmt->fetchAll();
} catch(Exception $e) {}

$ctaProducts = [];
try {
    $stmt = $db->query("SELECT p.id,p.title,p.price,p.images FROM products p WHERE p.is_active=1 AND p.admin_blocked=0 AND p.stock>0 ORDER BY p.created_at DESC LIMIT 6");
    $ctaProducts = $stmt->fetchAll();
} catch(Exception $e) {}

$categories = [];
try {
    $categories = $db->query("SELECT id,name,name_ht,name_en,name_fr,name_es,icon,image_url FROM categories WHERE parent_id IS NULL ORDER BY sort_order LIMIT 8")->fetchAll();
} catch(Exception $e) {}

include __DIR__ . '/frontend/components/header.php';
?>

<style>
.hero-overlay{position:absolute;inset:0;z-index:5;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:40px 20px;background:linear-gradient(to bottom, rgba(10,15,30,.45) 0%, rgba(10,15,40,.6) 50%, rgba(10,15,30,.5) 100%);pointer-events:none}
.hero-overlay h1{font-size:2.9rem;font-weight:900;color:#fff;margin-bottom:14px;line-height:1.2;text-shadow:0 3px 18px rgba(0,0,0,.7),0 1px 4px rgba(0,0,0,.9)}
.hero-overlay h1 span{color:var(--gold);text-shadow:0 2px 12px rgba(201,168,76,.5)}
.hero-overlay p{color:rgba(255,255,255,.95);font-size:1.1rem;margin-bottom:36px;text-shadow:0 2px 8px rgba(0,0,0,.8);font-weight:500}
.hero-btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;pointer-events:all}
.hs-slide img,.hs-slide video{width:100%;height:100vh;object-fit:cover;display:block;filter:brightness(0.92)}
@media(max-width:768px){.hs-slide img,.hs-slide video{height:100vh;filter:brightness(0.88)}.hero-overlay h1{font-size:1.9rem}.hero-overlay p{font-size:.92rem;margin-bottom:22px}}
.section-title{font-size:1.35rem;font-weight:800;margin-bottom:20px;display:flex;align-items:center;gap:10px}
.section-title::after{content:'';flex:1;height:2px;background:linear-gradient(to right,var(--border),transparent)}
.cat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:14px;margin-bottom:48px}
.cta-product-grid{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;margin:28px auto 0;max-width:900px}
@media(max-width:768px){.cta-product-grid{grid-template-columns:repeat(3,1fr)}}
@media(max-width:480px){.cta-product-grid{grid-template-columns:repeat(2,1fr)}}
.cta-product-card{background:rgba(255,255,255,.07);border:1px solid rgba(201,168,76,.2);border-radius:12px;overflow:hidden;transition:all .2s;text-decoration:none;display:block}
.cta-product-card:hover{border-color:var(--gold);transform:translateY(-4px);background:rgba(201,168,76,.08)}
.cta-product-card img{width:100%;aspect-ratio:1;object-fit:cover;display:block}
.cta-product-card-placeholder{width:100%;aspect-ratio:1;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;font-size:2rem}
.cta-product-info{padding:8px;text-align:center}
.cta-product-name{font-size:.72rem;color:rgba(255,255,255,.8);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:3px}
.cta-product-price{font-size:.78rem;font-weight:700;color:var(--gold)}
.cat-card{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:0;text-align:center;text-decoration:none;transition:all .2s;cursor:pointer;overflow:hidden;display:flex;flex-direction:column}
.cat-card:hover{border-color:var(--gold);transform:translateY(-3px);background:rgba(201,168,76,.06)}
.cat-card:hover .cat-img-wrap::after{opacity:1}
.cat-icon{font-size:2rem;margin-bottom:8px;display:block}
.cat-img-wrap{width:100%;aspect-ratio:4/3;overflow:hidden;position:relative;background:rgba(255,255,255,.05)}
.cat-img-wrap::after{content:'';position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,rgba(0,0,0,.45));opacity:.7;transition:opacity .2s}
.cat-img-wrap img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s ease}
.cat-card:hover .cat-img-wrap img{transform:scale(1.07)}
.cat-img-fallback{width:100%;aspect-ratio:4/3;display:flex;align-items:center;justify-content:center;font-size:2.2rem;background:rgba(201,168,76,.08)}
.cat-name{font-size:.82rem;font-weight:600;color:var(--gray-lt);padding:10px 8px}
.flash-banner{background:linear-gradient(135deg,#1a0a00,#3d1200);border:1px solid #ff6b35;border-radius:16px;padding:20px 24px;margin-bottom:48px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}
.flash-timer{display:flex;gap:10px;align-items:center}
.timer-box{background:rgba(255,107,53,.15);border:1px solid rgba(255,107,53,.4);border-radius:8px;padding:8px 12px;text-align:center;min-width:52px}
.timer-num{font-size:1.4rem;font-weight:800;color:#ff6b35;display:block;font-family:monospace}
.timer-lbl{font-size:.65rem;color:rgba(255,255,255,.6);text-transform:uppercase}
.banners-fullwidth{width:100%;margin:0;padding:0;position:relative}
.admin-banner-bar{background:rgba(201,168,76,.08);border-bottom:1px dashed rgba(201,168,76,.3);padding:6px 20px;display:flex;align-items:center;gap:8px}
.admin-banner-bar a{display:inline-flex;align-items:center;gap:6px;color:var(--gold);font-size:.8rem;text-decoration:none;font-weight:600}
.hs-slider{position:relative;width:100% !important;height:calc(100vh - 136px)!important;min-height:500px;overflow:hidden;background:linear-gradient(135deg,#0f172a 0%,#1e3a5f 60%,#0f172a 100%);display:block}
.hs-track{display:flex;transition:transform .55s cubic-bezier(.4,0,.2,1);will-change:transform;width:100%;height:100%}
.hs-slide{min-width:100%;width:100%;height:100%;position:relative;text-decoration:none;display:block;flex-shrink:0}
.hs-slide img,.hs-slide video{width:100% !important;max-width:100% !important;height:100% !important;object-fit:cover !important;display:block !important;margin:0 !important;padding:0 !important}
@media(max-width:768px){.hs-slider{height:calc(100vh - 105px)!important;min-height:300px}.hs-slide img,.hs-slide video{height:100% !important}}
.hs-slide-title{position:absolute;bottom:0;left:0;right:0;padding:20px 28px;background:linear-gradient(to top,rgba(0,0,0,.75),transparent);color:#fff;font-weight:700;font-size:1.1rem;pointer-events:none}
.hs-btn{position:absolute;top:50%;transform:translateY(-50%);z-index:10;background:rgba(0,0,0,.45);border:none;color:#fff;font-size:1.4rem;width:44px;height:44px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background .2s;backdrop-filter:blur(4px)}
.hs-btn:hover{background:rgba(201,168,76,.75)}
.hs-prev{left:14px}.hs-next{right:14px}
.hs-dots{position:absolute;bottom:12px;left:50%;transform:translateX(-50%);display:flex;gap:7px;z-index:10}
.hs-dot{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.45);border:none;cursor:pointer;padding:0;transition:all .25s}
.hs-dot.active{background:#fff;width:22px;border-radius:4px}
</style>

<?php
  $user = currentUser();
  $isAdmin = $user && $user['role'] === 'ADMIN';
  $count = count($banners);
?>

<div class="banners-fullwidth">
  <?php if ($isAdmin): ?>
  <div class="admin-banner-bar">
    <span style="color:var(--gold);font-size:.8rem">🖼️</span>
    <a href="<?= SITE_URL ?>/admin/frontend/pages/banners.php">
      <i class="fas fa-cog"></i>
      <?= $count > 0 ? 'Jere foto piblisite (' . $count . ')' : '+ Ajoute foto piblisite' ?>
    </a>
  </div>
  <?php endif; ?>
  <div class="hs-slider" id="hsBannerSlider" style="<?= $count === 0 ? 'min-height:520px;' : '' ?>">
    <div class="hs-track" id="hsTrack">
    <?php foreach($banners as $b):
      $isVideo = ($b['media_type'] ?? 'image') === 'video';
    ?>
      <?php if ($b['link_url'] && !$isVideo): ?>
      <a href="<?= htmlspecialchars($b['link_url']) ?>" class="hs-slide">
      <?php else: ?>
      <div class="hs-slide">
      <?php endif; ?>
        <?php if ($isVideo): ?>
        <video autoplay muted loop playsinline preload="auto">
          <source src="<?= htmlspecialchars($b['image_url']) ?>" type="video/mp4">
        </video>
        <?php else: ?>
        <img src="<?= htmlspecialchars($b['image_url']) ?>" alt="<?= htmlspecialchars($b['title'] ?? 'Piblisite') ?>" loading="lazy">
        <?php endif; ?>
        <?php if ($b['title']): ?>
        <div class="hs-slide-title"><?= htmlspecialchars($b['title']) ?></div>
        <?php endif; ?>
      <?= ($b['link_url'] && !$isVideo) ? '</a>' : '</div>' ?>
    <?php endforeach; ?>
    </div>
    <?php if ($count > 1): ?>
    <button class="hs-btn hs-prev" id="hsPrev">&#8249;</button>
    <button class="hs-btn hs-next" id="hsNext">&#8250;</button>
    <div class="hs-dots" id="hsDots">
      <?php for($i=0;$i<$count;$i++): ?>
      <button class="hs-dot <?= $i===0?'active':'' ?>" data-i="<?= $i ?>"></button>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
    <div class="hero-overlay">
        <h1><?= str_replace('#1', '<span>#1</span>', htmlspecialchars(t('home_hero_title'))) ?> 🇭🇹</h1>
        <p><?= htmlspecialchars(t('home_hero_subtitle')) ?></p>
        <div class="hero-btns">
            <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary btn-lg">
                <i class="fas fa-store"></i> <?= htmlspecialchars(t('explore_products')) ?>
            </a>
            <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="btn btn-lg" style="background:rgba(255,255,255,.12);color:#fff;border:1.5px solid rgba(255,255,255,.35)">
                <i class="fas fa-store-alt"></i> <?= htmlspecialchars(t('home_become_seller_free')) ?>
            </a>
        </div>
        <div style="position:absolute;bottom:32px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;pointer-events:all;cursor:pointer;animation:bounceDown 1.8s infinite" onclick="document.getElementById('mainContent').scrollIntoView({behavior:'smooth'})">
            <span style="font-size:.72rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.7)"><?= htmlspecialchars(t('discover')) ?></span>
            <i class="fas fa-chevron-down" style="color:var(--gold);font-size:1.1rem"></i>
        </div>
    </div>
  </div>
</div>
<style>
@keyframes bounceDown{0%,100%{transform:translateX(-50%) translateY(0)}50%{transform:translateX(-50%) translateY(7px)}}
</style>

<div id="mainContent" class="container" style="max-width:1300px;margin:0 auto;padding:40px 20px;margin-top:0">

    <?php if (!empty($categories)): ?>
    <div class="section-title">🗂️ <?= htmlspecialchars(t('categories')) ?></div>
    <div class="cat-grid">
        <?php foreach($categories as $cat): 
            $catImg = !empty($cat['image_url']) ? htmlspecialchars($cat['image_url']) : '';
        ?>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?category=<?= $cat['id'] ?>" class="cat-card">
            <?php if($catImg): ?>
            <div class="cat-img-wrap">
                <img src="<?= $catImg ?>" alt="<?= htmlspecialchars(getCategoryName($cat)) ?>" loading="lazy">
            </div>
            <?php else: ?>
            <div class="cat-img-fallback"><?= htmlspecialchars($cat['icon'] ?? '📦') ?></div>
            <?php endif; ?>
            <div class="cat-name"><?= htmlspecialchars(getCategoryName($cat)) ?></div>
        </a>
        <?php endforeach; ?>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="cat-card">
            <div class="cat-img-fallback">🔍</div>
            <div class="cat-name"><?= htmlspecialchars(t('view_all')) ?></div>
        </a>
    </div>
    <?php endif; ?>

    <?php if (!empty($flashProducts)): ?>
    <div class="flash-banner">
        <div>
            <div style="font-size:1.3rem;font-weight:800;color:#ff6b35"><?= htmlspecialchars(t('flash_sale')) ?></div>
            <div style="font-size:.85rem;color:rgba(255,255,255,.7);margin-top:4px"><?= htmlspecialchars(t('home_flash_subtitle')) ?></div>
        </div>
        <div class="flash-timer">
            <div class="timer-box"><span class="timer-num" id="fh">00</span><span class="timer-lbl"><?= htmlspecialchars(t('hours_short')) ?></span></div>
            <div style="color:#ff6b35;font-weight:800;font-size:1.2rem">:</div>
            <div class="timer-box"><span class="timer-num" id="fm">00</span><span class="timer-lbl"><?= htmlspecialchars(t('min_short')) ?></span></div>
            <div style="color:#ff6b35;font-weight:800;font-size:1.2rem">:</div>
            <div class="timer-box"><span class="timer-num" id="fs">00</span><span class="timer-lbl"><?= htmlspecialchars(t('sec_short')) ?></span></div>
        </div>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?flash=1" class="btn" style="background:#ff6b35;color:#fff;border:none"><?= htmlspecialchars(t('view_all')) ?> ⚡</a>
    </div>
    <div class="section-title"><?= htmlspecialchars(t('flash_sale')) ?></div>
    <div class="product-grid" style="margin-bottom:48px">
        <?php foreach($flashProducts as $p):
            $imgs = json_decode($p['images']??'[]',true);
            $raw  = $imgs[0] ?? '';
            $img  = !empty($raw) ? (strpos($raw,'http')===0 ? $raw : SITE_URL.'/uploads/'.$raw) : '';
            $disc = '';
            $pTitle = getProductTitle($p);
            if (!empty($p['compare_price']) && $p['compare_price'] > $p['price']) {
                $pct  = round((1-$p['price']/$p['compare_price'])*100);
                $disc = "<span class='product-badge' style='background:#ff6b35'>-{$pct}%</span>";
            }
        ?>
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" class="product-card" style="text-decoration:none">
            <?= $disc ?>
            <div class="product-card-img-wrap">
                <?php if($img): ?>
                <img src="<?= htmlspecialchars($img) ?>" class="product-card-img" loading="lazy" alt="<?= htmlspecialchars($pTitle) ?>">
                <?php else: ?>
                <div class="product-card-img-placeholder">🖼️</div>
                <?php endif; ?>
            </div>
            <div class="product-card-body">
                <div class="product-title"><?= htmlspecialchars($pTitle) ?></div>
                <div style="display:flex;align-items:baseline;gap:6px">
                    <span class="product-price" data-htg="<?= $p['price'] ?>" style="color:#1d6de5">HTG <?= number_format($p['price'],2) ?></span>
                    <?php if(!empty($p['compare_price']) && $p['compare_price'] > $p['price']): ?>
                    <span class="product-compare">HTG <?= number_format($p['compare_price'],2) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($newProducts)): ?>
    <div class="section-title"><?= htmlspecialchars(t('new_arrivals')) ?></div>
    <div class="product-grid">
        <?php foreach($newProducts as $p):
            $imgs = json_decode($p['images']??'[]',true);
            $raw  = $imgs[0] ?? '';
            $img  = !empty($raw) ? (strpos($raw,'http')===0 ? $raw : SITE_URL.'/uploads/'.$raw) : '';
            $pTitle = getProductTitle($p);
        ?>
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" class="product-card" style="text-decoration:none">
            <div class="product-card-img-wrap">
                <?php if($img): ?>
                <img src="<?= htmlspecialchars($img) ?>" class="product-card-img" loading="lazy" alt="<?= htmlspecialchars($pTitle) ?>">
                <?php else: ?>
                <div class="product-card-img-placeholder">🖼️</div>
                <?php endif; ?>
            </div>
            <div class="product-card-body">
                <div class="product-title"><?= htmlspecialchars($pTitle) ?></div>
                <span class="product-price" data-htg="<?= $p['price'] ?>" style="color:#1d6de5">HTG <?= number_format($p['price'],2) ?></span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div style="text-align:center;padding:80px 20px;background:var(--dark-2);border-radius:16px">
        <div style="font-size:4rem;margin-bottom:16px">🛍️</div>
        <h2 style="margin-bottom:10px"><?= htmlspecialchars(t('home_no_products_title')) ?></h2>
        <p style="color:var(--gray);margin-bottom:24px"><?= htmlspecialchars(t('home_no_products_desc')) ?></p>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="btn btn-primary">
            <i class="fas fa-store"></i> <?= htmlspecialchars(t('home_become_first_seller_btn')) ?>
        </a>
    </div>
    <?php endif; ?>

</div>

<div id="ctaSection" style="position:relative;padding:80px 20px;text-align:center;margin-top:0;overflow:hidden;min-height:420px;display:flex;align-items:center;justify-content:center">
    <!-- Background: menm imaj banner yo -->
    <div id="ctaBgSlider" style="position:absolute;inset:0;z-index:0">
        <?php foreach($banners as $i => $b): ?>
        <div class="cta-bg-slide" style="position:absolute;inset:0;opacity:<?= $i===0?1:0 ?>;transition:opacity 1s ease">
            <?php if(($b['media_type']??'image')==='video'): ?>
            <video autoplay muted loop playsinline style="width:100%;height:100%;object-fit:cover">
                <source src="<?= htmlspecialchars($b['image_url']) ?>" type="video/mp4">
            </video>
            <?php else: ?>
            <img src="<?= htmlspecialchars($b['image_url']) ?>" style="width:100%;height:100%;object-fit:cover;display:block" alt="">
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <!-- Overlay fonsé pou tèks lisib -->
        <div style="position:absolute;inset:0;background:linear-gradient(135deg,rgba(20,8,0,.82),rgba(45,15,0,.88))"></div>
    </div>
    <!-- Konteni -->
    <div style="position:relative;z-index:2;max-width:700px;margin:0 auto">
        <div style="font-size:2.5rem;margin-bottom:12px">🏪</div>
        <h2 style="font-size:1.8rem;font-weight:800;color:#fff;margin-bottom:10px"><?= htmlspecialchars(t('home_cta_title')) ?></h2>
        <p style="color:rgba(255,255,255,.85);margin-bottom:28px;max-width:500px;margin-left:auto;margin-right:auto">
            <?= htmlspecialchars(t('home_cta_desc')) ?>
        </p>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="btn btn-primary btn-lg">
            <i class="fas fa-rocket"></i> <?= htmlspecialchars(t('home_cta_btn')) ?>
        </a>
        <?php if (!empty($ctaProducts)): ?>
        <div class="cta-product-grid">
            <?php foreach($ctaProducts as $p):
                $imgs = json_decode($p['images']??'[]',true);
                $raw  = $imgs[0] ?? '';
                $img  = !empty($raw) ? (strpos($raw,'http')===0 ? $raw : SITE_URL.'/uploads/'.$raw) : '';
                $pTitle = getProductTitle($p);
            ?>
            <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" class="cta-product-card">
                <?php if($img): ?>
                <img src="<?= htmlspecialchars($img) ?>" loading="lazy" alt="<?= htmlspecialchars($pTitle) ?>">
                <?php else: ?>
                <div class="cta-product-card-placeholder">🛍️</div>
                <?php endif; ?>
                <div class="cta-product-info">
                    <div class="cta-product-name"><?= htmlspecialchars($pTitle) ?></div>
                    <div class="cta-product-price">HTG <?= number_format($p['price'],0) ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<script>
// Sinkronize background slider CTA a ak hero slider la
(function(){
    var slides = document.querySelectorAll('.cta-bg-slide');
    if (slides.length <= 1) return;
    var cur = 0;
    setInterval(function(){
        slides[cur].style.opacity = '0';
        cur = (cur + 1) % slides.length;
        slides[cur].style.opacity = '1';
    }, 5000);
})();
</script>

<script>
(function(){
  var slider = document.getElementById('hsBannerSlider');
  if (!slider) return;
  var track  = document.getElementById('hsTrack');
  var dots   = document.querySelectorAll('.hs-dot');
  var prev   = document.getElementById('hsPrev');
  var next   = document.getElementById('hsNext');
  var total  = dots.length || 1;
  var cur    = 0, timer;

  // Mezire wotè reyèl navbar a epi ajiste slider a
  function fixSliderHeight() {
    var navbar = document.querySelector('.navbar');
    var topbar = document.querySelector('.topbar');
    var navH = (navbar ? navbar.offsetHeight : 0) + (topbar ? topbar.offsetHeight : 0);
    var h = Math.max(window.innerHeight - navH, 300);
    slider.style.height = h + 'px';
  }
  fixSliderHeight();
  window.addEventListener('resize', fixSliderHeight);

  function goTo(n) {
    cur = (n + total) % total;
    track.style.transform = 'translateX(-' + (cur * 100) + '%)';
    dots.forEach(function(d,i){ d.classList.toggle('active', i===cur); });
    track.querySelectorAll('.hs-slide').forEach(function(s,i){
      var v = s.querySelector('video');
      if (v) { if(i===cur){ v.play(); } else { v.pause(); } }
    });
  }
  function startAuto() { timer = setInterval(function(){ goTo(cur+1); }, 5000); }
  function stopAuto()  { clearInterval(timer); }
  if (prev) prev.addEventListener('click', function(){ stopAuto(); goTo(cur-1); startAuto(); });
  if (next) next.addEventListener('click', function(){ stopAuto(); goTo(cur+1); startAuto(); });
  dots.forEach(function(d){ d.addEventListener('click', function(){ stopAuto(); goTo(+this.dataset.i); startAuto(); }); });
  var tx=0;
  slider.addEventListener('touchstart', function(e){ tx=e.touches[0].clientX; },{passive:true});
  slider.addEventListener('touchend',   function(e){
    var dx = e.changedTouches[0].clientX - tx;
    if (Math.abs(dx)>40){ stopAuto(); goTo(dx<0?cur+1:cur-1); startAuto(); }
  },{passive:true});
  if (total > 1) startAuto();
})();

window._csrf = '<?= csrfToken() ?>';
function updateTimer(){
    var now=new Date(), midnight=new Date();
    midnight.setHours(24,0,0,0);
    var diff=Math.floor((midnight-now)/1000);
    var h=Math.floor(diff/3600), m=Math.floor((diff%3600)/60), s=diff%60;
    var fh=document.getElementById('fh'),fm=document.getElementById('fm'),fs=document.getElementById('fs');
    if(fh) fh.textContent=String(h).padStart(2,'0');
    if(fm) fm.textContent=String(m).padStart(2,'0');
    if(fs) fs.textContent=String(s).padStart(2,'0');
}
updateTimer();
setInterval(updateTimer,1000);
</script>

<?php
include __DIR__ . '/frontend/components/footer.php';
if (isset($_cacheKey)) cache_end($_cacheKey);
?>