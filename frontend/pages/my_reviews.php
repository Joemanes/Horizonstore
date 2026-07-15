<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Review Mwen — HorizonStore';

$db   = getDB();
$user = currentUser();

// DELETE yon review
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verifyCsrf();
    $rid = $_POST['review_id'] ?? '';
    if ($rid) {
        $db->prepare("DELETE FROM reviews WHERE id=? AND user_id=?")->execute([$rid, $user['id']]);
        setFlash('success', '✅ Review efase.');
    }
    header("Location: " . SITE_URL . "/frontend/pages/my_reviews.php"); exit;
}

// Chaje tout review kliyan an
$reviews = $db->prepare("
    SELECT r.*, p.title AS product_title, p.images, p.id AS product_id
    FROM reviews r
    JOIN products p ON r.product_id = p.id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
");
$reviews->execute([$user['id']]);
$reviews = $reviews->fetchAll();

include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.rv-wrap{max-width:900px;margin:32px auto;padding:0 16px}
.rv-card{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:20px;margin-bottom:14px;display:flex;gap:16px;align-items:flex-start}
.rv-thumb{width:72px;height:72px;border-radius:10px;object-fit:cover;flex-shrink:0;border:1px solid var(--border)}
.rv-thumb-ph{width:72px;height:72px;border-radius:10px;background:var(--dark-3);display:flex;align-items:center;justify-content:center;font-size:1.8rem;flex-shrink:0}
.rv-body{flex:1;min-width:0}
.rv-prod{font-size:.85rem;color:var(--gray);margin-bottom:4px}
.rv-prod a{color:var(--gold);text-decoration:none}
.rv-stars{font-size:1rem;letter-spacing:1px;margin-bottom:6px}
.rv-comment{color:var(--gray-lt);font-size:.9rem;line-height:1.5}
.rv-meta{font-size:.75rem;color:var(--gray);margin-top:8px}
.rv-status{display:inline-block;padding:2px 8px;border-radius:4px;font-size:.72rem;font-weight:600;margin-left:8px}
.rv-status.pending{background:rgba(201,168,76,.15);color:var(--gold)}
.rv-status.approved{background:rgba(76,175,125,.15);color:#4caf7d}
.rv-status.rejected{background:rgba(224,82,82,.15);color:#e05252}
.rv-actions{display:flex;gap:8px;margin-top:10px}
.star-on{color:#f5c518}
.star-off{color:#444}
</style>

<div class="rv-wrap">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px">
    <div>
      <h1 style="font-size:1.4rem;font-weight:800;margin:0">⭐ Review Mwen</h1>
      <div style="font-size:.85rem;color:var(--gray);margin-top:4px"><?= count($reviews) ?> review ou te ekri</div>
    </div>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary btn-sm">🛍️ Achte Plis</a>
  </div>

  <?php if (empty($reviews)): ?>
  <div style="text-align:center;padding:60px 20px;color:var(--gray)">
    <i class="fas fa-star" style="font-size:3rem;margin-bottom:14px;display:block;color:var(--border)"></i>
    <div style="font-size:1rem;margin-bottom:16px">Ou poko ekri okenn review.</div>
    <p style="font-size:.88rem;color:var(--gray);margin-bottom:20px">Apre ou fin resevwa yon kòmand, ou ka bay opinion ou sou pwodui a.</p>
    <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" class="btn btn-primary btn-sm">Wè Kòmann Mwen</a>
  </div>
  <?php else: ?>
  <?php foreach ($reviews as $rv):
    $images = json_decode($rv['images'] ?? '[]', true);
    $thumb  = $images[0] ?? null;
    $stars  = (int)($rv['rating'] ?? 0);
    $status = $rv['status'] ?? 'PENDING';
    $statusLabel = ['PENDING'=>'En attente','APPROVED'=>'Apwouve','REJECTED'=>'Rejte'][$status] ?? $status;
    $statusClass = strtolower($status);
  ?>
  <div class="rv-card">
    <?php if ($thumb): ?>
      <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $rv['product_id'] ?>">
        <img class="rv-thumb" src="<?= esc($thumb) ?>" alt="<?= esc($rv['product_title']) ?>" loading="lazy">
      </a>
    <?php else: ?>
      <div class="rv-thumb-ph">📦</div>
    <?php endif; ?>

    <div class="rv-body">
      <div class="rv-prod">
        Pwodui: <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $rv['product_id'] ?>">
          <?= esc($rv['product_title']) ?>
        </a>
      </div>
      <div class="rv-stars">
        <?php for($i=1;$i<=5;$i++): ?>
          <span class="star-<?= $i<=$stars?'on':'off' ?>">★</span>
        <?php endfor; ?>
        <span style="font-size:.8rem;color:var(--gray);margin-left:4px"><?= $stars ?>/5</span>
      </div>
      <?php if (!empty($rv['comment'])): ?>
      <div class="rv-comment">"<?= esc($rv['comment']) ?>"</div>
      <?php endif; ?>
      <div class="rv-meta">
        <?= date('d/m/Y', strtotime($rv['created_at'])) ?>
        <span class="rv-status <?= $statusClass ?>"><?= $statusLabel ?></span>
        <?php if ($status === 'REJECTED' && !empty($rv['reject_reason'])): ?>
          <span style="color:#e05252;font-size:.72rem;margin-left:6px">
            Rezon: <?= esc($rv['reject_reason']) ?>
          </span>
        <?php endif; ?>
      </div>
      <div class="rv-actions">
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $rv['product_id'] ?>" class="btn btn-outline btn-sm" style="font-size:.75rem">Wè Pwodui</a>
        <form method="POST" style="display:inline" onsubmit="return confirm('Ou vle efase review sa a?')">
          <input type="hidden" name="_csrf"      value="<?= csrfToken() ?>">
          <input type="hidden" name="action"     value="delete">
          <input type="hidden" name="review_id"  value="<?= esc($rv['id']) ?>">
          <button type="submit" class="btn btn-sm" style="background:rgba(224,82,82,.1);color:#e05252;border-color:#e0525244;font-size:.75rem">
            🗑️ Efase
          </button>
        </form>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
