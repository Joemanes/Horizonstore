<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = t('terms_page_title') . ' — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
.terms-page {
    max-width: 860px;
    margin: 48px auto;
    padding: 0 24px 64px;
    color: #c0c0d0;
    line-height: 1.8;
}
.terms-page h2 {
    font-size: 1.1rem;
    font-weight: 800;
    color: #c9a84c;
    margin: 36px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #2a2a3a;
}
.terms-page p { margin: 0 0 14px; color: #a0a0b8; }
.terms-page ul { margin: 0 0 14px 20px; color: #a0a0b8; }
.terms-page ul li { margin-bottom: 8px; }
.terms-page a { color: #c9a84c; text-decoration: none; font-weight: 600; }
.terms-page a:hover { text-decoration: underline; }
.terms-page .last-updated { font-size: .82rem; color: #666; margin-bottom: 40px; }
.terms-header {
    background: linear-gradient(135deg, #1e1030, #2d1a50);
    padding: 48px 24px;
    text-align: center;
}
.terms-header h1 { font-size: 2rem; font-weight: 900; color: #fff; font-family: Georgia, serif; margin: 0; }
.terms-header p  { color: #a0a0b8; margin: 8px 0 0; }
</style>

<div class="terms-header">
    <h1>📋 <?= t('terms_page_title') ?></h1>
    <p><?= t('terms_subtitle') ?></p>
</div>

<div class="terms-page">
    <p class="last-updated"><?= t('terms_last_updated') ?>: <?= date('d F Y') ?></p>

    <h2>1. <?= t('terms_h1') ?></h2>
    <p><?= t('terms_h1_text') ?></p>

    <h2>2. <?= t('terms_h2') ?></h2>
    <p><?= t('terms_h2_text') ?></p>
    <ul>
        <li><?= t('terms_h2_li1') ?></li>
        <li><?= t('terms_h2_li2') ?></li>
        <li><?= t('terms_h2_li3') ?></li>
        <li><?= t('terms_h2_li4') ?></li>
    </ul>

    <h2>3. <?= t('terms_h3') ?></h2>
    <p><?= t('terms_h3_text') ?></p>
    <ul>
        <li><?= t('terms_h3_li1') ?></li>
        <li><?= t('terms_h3_li2') ?></li>
        <li><?= t('terms_h3_li3') ?></li>
        <li><?= t('terms_h3_li4') ?></li>
    </ul>

    <h2>4. <?= t('terms_h4') ?></h2>
    <ul>
        <li><?= t('terms_h4_li1') ?></li>
        <li><?= t('terms_h4_li2') ?></li>
        <li><?= t('terms_h4_li3') ?></li>
        <li><?= t('terms_h4_li4') ?></li>
    </ul>

    <h2>5. <?= t('terms_h5') ?></h2>
    <ul>
        <li><?= sprintf(t('terms_h5_li1'), defined('SELLER_REGISTRATION_FEE') ? number_format(SELLER_REGISTRATION_FEE) : '500') ?></li>
        <li><?= sprintf(t('terms_h5_li2'), defined('COMMISSION_RATE') ? COMMISSION_RATE : '3') ?></li>
        <li><?= t('terms_h5_li3') ?></li>
        <li><?= t('terms_h5_li4') ?></li>
        <li><?= t('terms_h5_li5') ?></li>
    </ul>

    <h2>6. <?= t('terms_h6') ?></h2>
    <p><?= t('terms_h6_text') ?></p>
    <ul>
        <li><?= t('terms_h6_li1') ?></li>
        <li><?= t('terms_h6_li2') ?></li>
        <li><?= t('terms_h6_li3') ?></li>
        <li><?= t('terms_h6_li4') ?></li>
        <li><?= t('terms_h6_li5') ?></li>
    </ul>

    <h2>7. <?= t('terms_h7') ?></h2>
    <p>
        <?= t('terms_h7_text') ?>
        <a href="mailto:horizonstorehs@gmail.com">horizonstorehs@gmail.com</a>
    </p>

    <h2>8. <?= t('terms_h8') ?></h2>
    <p>
        <?= t('terms_h8_text') ?>
        <a href="<?= SITE_URL ?>/frontend/pages/privacy.php"><?= t('terms_h8_link') ?></a><?= t('terms_h8_suffix') ?>
    </p>

    <h2>9. <?= t('terms_h9') ?></h2>
    <p><?= t('terms_h9_text') ?></p>

    <h2>10. <?= t('terms_h10') ?></h2>
    <p><?= t('terms_h10_text') ?></p>

    <h2>11. <?= t('terms_h11') ?></h2>
    <p><?= t('terms_h11_text') ?></p>
    <ul>
        <li>📧 <?= t('terms_email_label') ?>: <a href="mailto:horizonstorehs@gmail.com">horizonstorehs@gmail.com</a></li>
        <li>🌐 <?= t('terms_site_label') ?>: <a href="<?= SITE_URL ?>"><?= SITE_URL ?></a></li>
    </ul>

    <div style="margin-top:48px;padding:20px;background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:10px;text-align:center">
        <p style="margin:0;color:#c9a84c;font-weight:700">
            <?= t('terms_cta') ?> <a href="<?= SITE_URL ?>/frontend/pages/contact.php"><?= t('terms_cta_link') ?></a>
        </p>
    </div>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>