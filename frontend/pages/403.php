<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
http_response_code(403);
$pageTitle = t('err_403_title');
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="text-align:center;padding:80px 20px;max-width:500px;margin:0 auto">
  <div style="font-size:6rem;margin-bottom:16px">🚫</div>
  <h1 style="font-size:2rem;font-weight:900;color:#e05252;margin-bottom:12px">403</h1>
  <h2 style="font-size:1.2rem;font-weight:700;margin-bottom:12px"><?= t('err_403_heading') ?></h2>
  <p style="color:var(--gray-lt);margin-bottom:28px"><?= t('err_403_desc') ?></p>
  <a href="<?= SITE_URL ?>" class="btn btn-primary"><i class="fas fa-home"></i> <?= t('err_back_home') ?></a>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
