<?php require_once __DIR__ . '/../../config/payment_methods.php'; ?>
<footer>

  <div class="container">
    <div class="footer-grid">

      <div class="footer-brand">
        <h3><span style="color:var(--gold)">H</span>orizonStore</h3>
        <p><?= t('footer_tagline') ?></p>
        <div class="social-links" id="footer-socials">
          <?php if(defined('FACEBOOK_URL') && FACEBOOK_URL): ?>
          <a href="<?= htmlspecialchars(FACEBOOK_URL) ?>" class="social-link" target="_blank" rel="noopener" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
          <?php else: ?>
          <a href="#" class="social-link" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
          <?php endif; ?>
          <?php if(defined('INSTAGRAM_URL') && INSTAGRAM_URL): ?>
          <a href="<?= htmlspecialchars(INSTAGRAM_URL) ?>" class="social-link" target="_blank" rel="noopener" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
          <?php else: ?>
          <a href="#" class="social-link" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
          <?php endif; ?>
          <?php if(defined('WHATSAPP_URL') && WHATSAPP_URL): ?>
          <a href="<?= htmlspecialchars(WHATSAPP_URL) ?>" class="social-link" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
          <?php else: ?>
          <a href="#" class="social-link" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
          <?php endif; ?>
          <?php if(defined('TIKTOK_URL') && TIKTOK_URL): ?>
          <a href="<?= htmlspecialchars(TIKTOK_URL) ?>" class="social-link" target="_blank" rel="noopener" aria-label="TikTok"><i class="fab fa-tiktok"></i></a>
          <?php else: ?>
          <a href="#" class="social-link" aria-label="TikTok"><i class="fab fa-tiktok"></i></a>
          <?php endif; ?>
        </div>
      </div>

      <div class="footer-col">
        <h4><?= t('footer_shop') ?></h4>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php"><?= t('footer_all_products') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?flash=1"><?= t('footer_flash_sale') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?sort=new"><?= t('footer_new_arrivals') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?sort=top"><?= t('footer_top_sellers') ?></a>
      </div>

      <div class="footer-col">
        <h4><?= t('footer_account') ?></h4>
        <a href="<?= SITE_URL ?>/backend/auth/login.php"><?= t('footer_login') ?></a>
        <a href="<?= SITE_URL ?>/backend/auth/register.php"><?= t('footer_register') ?></a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php"><?= t('footer_become_seller') ?></a>
        <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php"><?= t('footer_my_orders') ?></a>
      </div>

      <div class="footer-col">
        <h4><?= t('footer_help') ?></h4>
        <a href="<?= SITE_URL ?>/frontend/pages/contact.php"><?= t('footer_contact') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/terms.php"><?= t('terms_page_title') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/about.php"><?= t('footer_about') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/faq.php"><?= t('footer_faq') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/addresses.php"><?= t('footer_my_addresses') ?></a>
      </div>

      <div class="footer-col footer-col-contact">
        <h4><?= t('footer_contact_title') ?></h4>
        <a href="mailto:<?= htmlspecialchars(SUPPORT_EMAIL) ?>" class="footer-contact-item">
          <i class="fas fa-envelope"></i>
          <span><?= htmlspecialchars(SUPPORT_EMAIL) ?></span>
        </a>
        <a href="tel:<?= htmlspecialchars(SUPPORT_PHONE) ?>" class="footer-contact-item">
          <i class="fas fa-phone-alt"></i>
          <span><?= htmlspecialchars(SUPPORT_PHONE_DISPLAY) ?></span>
        </a>
        <?php if(defined('WHATSAPP_URL') && WHATSAPP_URL): ?>
        <a href="<?= htmlspecialchars(WHATSAPP_URL) ?>" class="footer-contact-item" target="_blank" rel="noopener">
          <i class="fab fa-whatsapp"></i>
          <span><?= t('footer_call_us') ?></span>
        </a>
        <?php endif; ?>
        <a href="<?= htmlspecialchars(TIKTOK_URL) ?>" class="footer-contact-item" target="_blank" rel="noopener">
          <i class="fab fa-tiktok"></i>
          <span><?= htmlspecialchars(SUPPORT_TIKTOK_HANDLE) ?></span>
        </a>
      </div>

    </div>

    <?php
      $__activeMethods   = getActiveCheckoutMethods();
      $__activeIds       = array_keys($__activeMethods);
      $__hasMoncash      = in_array('MONCASH', $__activeIds) || in_array('MONCASH_API', $__activeIds);
      $__hasNatcash      = in_array('NATCASH', $__activeIds);
      $__hasCards        = in_array('STRIPE', $__activeIds);
      $__otherManual     = array_diff($__activeIds, ['MONCASH','MONCASH_API','NATCASH','STRIPE']);
    ?>
    <?php if ($__hasMoncash || $__hasNatcash || $__hasCards || !empty($__otherManual)): ?>
    <div class="footer-payment">
      <span class="footer-payment-label"><?= t('footer_payment_title') ?></span>
      <div class="footer-payment-icons">

        <?php if ($__hasMoncash): ?>
        <span class="pay-badge pay-badge-logo pay-badge-moncash" title="MonCash">
          <img src="<?= SITE_URL ?>/uploads/payments/moncash.png" alt="MonCash">
        </span>
        <?php endif; ?>

        <?php if ($__hasNatcash): ?>
        <span class="pay-badge pay-badge-logo pay-badge-natcash" title="NatCash">
          <img src="<?= SITE_URL ?>/uploads/payments/natcash.png" alt="NatCash">
        </span>
        <?php endif; ?>

        <?php if ($__hasCards): ?>
        <span class="footer-payment-cards-block">
          <img src="<?= SITE_URL ?>/uploads/payments/cards.png" alt="Visa, Mastercard, Maestro, Stripe">
        </span>
        <?php endif; ?>

        <?php foreach ($__otherManual as $__mid): ?>
        <span class="pay-badge pay-badge-manual" title="<?= htmlspecialchars($__activeMethods[$__mid]['label']) ?>">
          <?= $__activeMethods[$__mid]['icon'] ?? '💳' ?>
        </span>
        <?php endforeach; ?>

      </div>
    </div>
    <?php endif; ?>

    <div class="footer-bottom">
      <span>© <?= date('Y') ?> HorizonStore. <?= t('footer_copyright') ?></span>
      <span class="footer-slogan-text"><?= t('footer_slogan') ?></span>
      <button type="button" class="footer-totop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <?= t('footer_back_to_top') ?> <i class="fas fa-chevron-up"></i>
      </button>
    </div>
  </div>
</footer>

<script src="<?= SITE_URL ?>/assets/js/main.js?v=<?= filemtime(__DIR__ . '/../../assets/js/main.js') ?>"></script>
<script>
function submitNL(e){
  e.preventDefault();
  const email=document.getElementById("nlEmail").value;
  const msg=document.getElementById("nlMsg");
  fetch("/backend/api/newsletter.php",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"email="+encodeURIComponent(email)})
    .then(r=>r.json()).then(d=>{
      msg.style.display="block";
      msg.style.color=d.ok?"#4caf7d":"#e05252";
      msg.textContent=d.msg;
      if(d.ok) document.getElementById("nlEmail").value="";
    }).catch(()=>{});
}
</script>
<script>
if('serviceWorker' in navigator){
  navigator.serviceWorker.register('<?= SITE_URL ?>/assets/js/pwa-sw.js')
    .then(()=>console.log('HorizonStore SW ready'))
    .catch(e=>console.warn('SW:',e));
}
</script>
</body></html>
