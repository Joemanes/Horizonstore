<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = t('faq_page_title');
$lang = $_SESSION['lang'] ?? 'ht';
include __DIR__ . '/../../frontend/components/header.php';

$faqs = [
  ['cat'=>t('faq_cat_payment'),'q'=>t('faq_q1'),'a'=>t('faq_a1')],
  ['cat'=>t('faq_cat_payment'),'q'=>t('faq_q2'),'a'=>t('faq_a2')],
  ['cat'=>t('faq_cat_delivery'),'q'=>t('faq_q3'),'a'=>t('faq_a3')],
  ['cat'=>t('faq_cat_delivery'),'q'=>t('faq_q4'),'a'=>t('faq_a4')],
  ['cat'=>t('faq_cat_returns'),'q'=>t('faq_q5'),'a'=>t('faq_a5')],
  ['cat'=>t('faq_cat_account'),'q'=>t('faq_q6'),'a'=>t('faq_a6')],
  ['cat'=>t('faq_cat_account'),'q'=>t('faq_q7'),'a'=>t('faq_a7')],
  ['cat'=>t('faq_cat_seller'),'q'=>t('faq_q8'),'a'=>t('faq_a8')],
  ['cat'=>t('faq_cat_seller'),'q'=>t('faq_q9'),'a'=>t('faq_a9')],
  ['cat'=>t('faq_cat_security'),'q'=>t('faq_q10'),'a'=>t('faq_a10')],
];

$cats = array_unique(array_column($faqs,'cat'));
$activeTab = $_GET['cat'] ?? $cats[0];
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.faq-wrap{max-width:800px;margin:40px auto;padding:0 16px}
.faq-hero{text-align:center;margin-bottom:40px}
.faq-hero h1{font-size:2rem;font-weight:900;margin-bottom:10px}
.faq-hero p{color:var(--gray-lt)}
.faq-cats{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:28px;justify-content:center}
.faq-cat-btn{padding:7px 18px;border-radius:20px;font-size:.82rem;font-weight:700;border:1.5px solid var(--border);color:var(--gray-lt);cursor:pointer;background:transparent;transition:all .2s}
.faq-cat-btn:hover,.faq-cat-btn.active{border-color:var(--gold);color:var(--gold);background:rgba(201,168,76,.08)}
.faq-item{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;margin-bottom:10px;overflow:hidden;transition:border-color .2s}
.faq-item:hover{border-color:rgba(201,168,76,.4)}
.faq-q{display:flex;justify-content:space-between;align-items:center;padding:18px 20px;cursor:pointer;font-weight:600;font-size:.92rem;gap:12px}
.faq-q .chev{color:var(--gold);font-size:.85rem;transition:transform .25s;flex-shrink:0}
.faq-a{max-height:0;overflow:hidden;transition:max-height .3s ease,padding .2s}
.faq-a.open{max-height:200px;padding:0 20px 18px}
.faq-a p{color:var(--gray-lt);font-size:.87rem;line-height:1.7;margin:0}
.faq-search{width:100%;background:var(--dark-2);border:1.5px solid var(--border);border-radius:10px;padding:11px 16px;color:var(--white);font-size:.9rem;outline:none;transition:border-color .2s;margin-bottom:24px}
.faq-search:focus{border-color:var(--gold)}
.contact-band{text-align:center;background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:32px;margin-top:36px}
</style>

<div class="faq-wrap">
  <div class="faq-hero">
    <h2 style="font-size:1.8rem;font-weight:900"><i class="fas fa-question-circle" style="color:var(--gold)"></i> <?= t('faq_heading') ?></h2>
    <p><?= t('faq_subheading') ?></p>
  </div>

  <input type="search" class="faq-search" id="faqSearch" placeholder="🔍 <?= t('faq_search_placeholder') ?>" onkeyup="filterFAQ(this.value)">

  <div class="faq-cats" id="faqCats">
    <button class="faq-cat-btn active" onclick="filterCat('all',this)"><?= t('faq_all') ?></button>
    <?php foreach ($cats as $c): ?>
    <button class="faq-cat-btn" onclick="filterCat('<?= htmlspecialchars($c) ?>',this)"><?= htmlspecialchars($c) ?></button>
    <?php endforeach; ?>
  </div>

  <div id="faqList">
    <?php foreach ($faqs as $i => $f): ?>
    <div class="faq-item" data-cat="<?= htmlspecialchars($f['cat']) ?>" data-q="<?= strtolower(htmlspecialchars($f['q'].' '.$f['a'])) ?>">
      <div class="faq-q" onclick="toggleFaq(<?= $i ?>)">
        <span><?= htmlspecialchars($f['q']) ?></span>
        <i class="fas fa-chevron-down chev" id="chev<?= $i ?>"></i>
      </div>
      <div class="faq-a" id="faq<?= $i ?>">
        <p><?= htmlspecialchars($f['a']) ?></p>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="contact-band">
    <div style="font-size:1.1rem;font-weight:700;margin-bottom:8px"><?= t('faq_not_found_title') ?></div>
    <p style="color:var(--gray-lt);font-size:.88rem;margin-bottom:20px"><?= t('faq_not_found_desc') ?></p>
    <a href="<?= SITE_URL ?>/frontend/pages/contact.php" class="btn btn-primary">
      <i class="fas fa-envelope"></i> <?= t('faq_contact_us') ?>
    </a>
  </div>
</div>

<script>
function toggleFaq(i){
  const a = document.getElementById('faq'+i);
  const c = document.getElementById('chev'+i);
  const open = a.classList.toggle('open');
  c.style.transform = open ? 'rotate(180deg)' : '';
}
function filterCat(cat, btn){
  document.querySelectorAll('.faq-cat-btn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('.faq-item').forEach(item=>{
    item.style.display = (cat==='all' || item.dataset.cat===cat) ? '' : 'none';
  });
}
function filterFAQ(q){
  q = q.toLowerCase();
  document.querySelectorAll('.faq-item').forEach(item=>{
    item.style.display = item.dataset.q.includes(q) ? '' : 'none';
  });
}
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
