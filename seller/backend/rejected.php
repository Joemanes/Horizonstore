<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Demann Rejte — HorizonStore';
$user = currentUser();
$db   = getDB();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();

if (!$seller || $seller['status'] !== 'REJECTED') {
    header("Location: " . SITE_URL); exit;
}
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="min-height:70vh;display:flex;align-items:center;justify-content:center;padding:32px 16px">
  <div style="max-width:500px;text-align:center">
    <div style="font-size:4rem;margin-bottom:16px">❌</div>
    <h2 style="font-size:1.5rem;font-weight:800;color:var(--danger);margin-bottom:12px">Demann Vandè Rejte</h2>
    <p style="color:var(--gray-lt);margin-bottom:20px">Admin te rejte demann ou pou rezon sa a:</p>
    <div style="background:rgba(224,82,82,.1);border:1px solid #e05252;border-radius:10px;padding:16px;margin-bottom:24px;text-align:left">
      <strong style="color:#e05252">Rezon:</strong>
      <p style="color:var(--gray-lt);margin:8px 0 0"><?= htmlspecialchars($seller['rejection_reason'] ?? 'Enfòmasyon ou bay yo pa t\' kòrèk.') ?></p>
    </div>
    <p style="font-size:.85rem;color:var(--gray);margin-bottom:20px">
      Ou ka soumèt demann yon lòt fwa ak bon enfòmasyon.
    </p>
    <div style="display:flex;gap:12px;justify-content:center">
      <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="btn btn-primary btn-sm"><i class="fas fa-redo"></i> Eseye Ankò</a>
      <a href="<?= SITE_URL ?>/frontend/pages/messages.php" class="btn btn-outline btn-sm"><i class="fas fa-envelope"></i> Kontakte Sipò</a>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
