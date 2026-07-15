<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
http_response_code(404);
$pageTitle = t('err_404_title');
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="text-align:center;padding:80px 20px;max-width:500px;margin:0 auto">
  <div style="font-size:6rem;margin-bottom:16px">🔍</div>
  <h1 style="font-size:2rem;font-weight:900;color:var(--gold);margin-bottom:12px">404</h1>
  <h2 style="font-size:1.2rem;font-weight:700;margin-bottom:12px"><?= t('err_404_heading') ?></h2>
  <p style="color:var(--gray-lt);margin-bottom:28px"><?= t('err_404_desc') ?></p>
  <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
    <a href="<?= SITE_URL ?>" class="btn btn-primary"><i class="fas fa-home"></i> <?= t('err_home') ?></a>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-outline"><i class="fas fa-shopping-bag"></i> <?= t('err_products') ?></a>
  </div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
