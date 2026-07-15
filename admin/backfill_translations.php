<?php
// ============================================================
// backfill_translations.php — REPARE PWODUI KI DEJA EGZISTE YO
// ============================================================
// Sa a ranpli (oswa refè, si "force") title_ht/en/fr/es ak
// desc_ht/en/fr/es pou tout pwodui, itilize menm mekanis
// tradiksyon otomatik la itilize lè yon vandè kreye/modifye
// yon pwodui.
//
// SÈLMAN ADMIN ka kouri skript sa a.
// ============================================================

require_once __DIR__ . '/../backend/helpers/functions.php';
requireAdmin();

set_time_limit(0);
ignore_user_abort(true);

$db = getDB();

// ── Sove yon modifikasyon MANYÈL (fòm edisyon pa pwodui) ──
$savedId = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'manual_save') {
    verifyCsrf();
    $pid = trim($_POST['product_id'] ?? '');
    if ($pid !== '') {
        $db->prepare("UPDATE products SET
                title_ht=?, title_en=?, title_fr=?, title_es=?,
                desc_ht=?,  desc_en=?,  desc_fr=?,  desc_es=?
            WHERE id=?")
           ->execute([
                trim($_POST['title_ht'] ?? ''), trim($_POST['title_en'] ?? ''),
                trim($_POST['title_fr'] ?? ''), trim($_POST['title_es'] ?? ''),
                trim($_POST['desc_ht'] ?? ''),  trim($_POST['desc_en'] ?? ''),
                trim($_POST['desc_fr'] ?? ''),  trim($_POST['desc_es'] ?? ''),
                $pid,
            ]);
        $savedId = $pid;
    }
}

$force     = !empty($_GET['force']);
$onlyId    = trim($_GET['id'] ?? '');
$confirmed = !empty($_GET['confirm']);

// ── Rechèch/pajinasyon pou lis edisyon manyèl la ──
$pq       = trim($_GET['pq'] ?? '');
$ppage    = max(1, intval($_GET['ppage'] ?? 1));
$pPerPage = 20;
$pOffset  = ($ppage - 1) * $pPerPage;

// ── Estatistik rapid (pou montre admin la anvan li kouri) ──
$totalProducts = (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn();
$missingTitle  = (int)$db->query("SELECT COUNT(*) FROM products WHERE title_ht IS NULL OR title_ht='' OR title_en IS NULL OR title_en='' OR title_fr IS NULL OR title_fr='' OR title_es IS NULL OR title_es=''")->fetchColumn();
$missingDesc   = (int)$db->query("SELECT COUNT(*) FROM products WHERE TRIM(COALESCE(description,''))<>'' AND (desc_ht IS NULL OR desc_ht='' OR desc_en IS NULL OR desc_en='' OR desc_fr IS NULL OR desc_fr='' OR desc_es IS NULL OR desc_es='')")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<title>Tradiksyon Pwodui — Admin HorizonStore</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body { background:#0b1220; color:#e5e7eb; font-family:'Nunito',Arial,sans-serif; margin:0; padding:32px 20px; }
  .wrap { max-width:720px; margin:0 auto; }
  .card { background:#111c33; border:1px solid #1f2c47; border-radius:14px; padding:28px; margin-bottom:20px; }
  h1 { font-size:1.3rem; margin:0 0 6px; }
  p.sub { color:#93a2ba; margin:0 0 20px; font-size:.9rem; }
  .stat-row { display:flex; gap:14px; flex-wrap:wrap; margin-bottom:24px; }
  .stat { flex:1; min-width:140px; background:#0d1730; border:1px solid #1f2c47; border-radius:10px; padding:14px 16px; }
  .stat b { display:block; font-size:1.6rem; color:#c9a84c; }
  .stat span { font-size:.78rem; color:#93a2ba; }
  .btn { display:inline-flex; align-items:center; gap:8px; padding:12px 20px; border-radius:8px; text-decoration:none; font-weight:700; font-size:.9rem; border:none; cursor:pointer; }
  .btn-primary { background:#c9a84c; color:#0b1220; }
  .btn-danger  { background:#e24b4a; color:#fff; }
  .btn-outline { background:transparent; color:#93a2ba; border:1px solid #1f2c47; }
  .actions { display:flex; gap:12px; flex-wrap:wrap; }
  .warn { background:rgba(226,75,74,.1); border:1px solid rgba(226,75,74,.3); color:#f3a9a8; padding:12px 16px; border-radius:8px; font-size:.85rem; margin-bottom:20px; }
  .log { background:#000; color:#0f0; font-family:monospace; font-size:.82rem; padding:20px; border-radius:10px; max-height:480px; overflow:auto; white-space:pre-wrap; }
  a.back { color:#93a2ba; text-decoration:none; font-size:.85rem; }
  .wrap-wide { max-width:980px; }
  .toast { background:rgba(30,142,62,.12); border:1px solid rgba(30,142,62,.3); color:#8fdb9f; padding:12px 16px; border-radius:8px; font-size:.85rem; margin-bottom:20px; }
  .search-box { display:flex; gap:10px; margin-bottom:18px; }
  .search-box input[type=text] { flex:1; background:#0d1730; border:1px solid #1f2c47; color:#e5e7eb; padding:10px 14px; border-radius:8px; font-size:.88rem; }
  .prod-item { border:1px solid #1f2c47; border-radius:10px; margin-bottom:10px; overflow:hidden; }
  .prod-item summary { padding:14px 18px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; gap:10px; list-style:none; background:#0d1730; }
  .prod-item summary::-webkit-details-marker { display:none; }
  .prod-item summary b { font-weight:700; font-size:.9rem; }
  .prod-item summary span.badge { font-size:.72rem; color:#93a2ba; }
  .edit-form { padding:18px; display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  @media(max-width:640px){ .edit-form{ grid-template-columns:1fr; } }
  .field-group { grid-column:1 / -1; margin-bottom:2px; }
  .field-group h4 { margin:0 0 8px; font-size:.75rem; color:#c9a84c; text-transform:uppercase; letter-spacing:.5px; }
  .field label { display:block; font-size:.72rem; color:#93a2ba; margin-bottom:5px; font-weight:700; }
  .field input, .field textarea { width:100%; background:#0d1730; border:1px solid #1f2c47; color:#e5e7eb; padding:9px 12px; border-radius:7px; font-size:.85rem; font-family:inherit; box-sizing:border-box; }
  .field textarea { min-height:70px; resize:vertical; }
  .edit-form .save-row { grid-column:1 / -1; display:flex; justify-content:flex-end; }
  .pagination { display:flex; gap:8px; margin-top:16px; flex-wrap:wrap; }
  .pagination a { color:#93a2ba; text-decoration:none; padding:6px 12px; border:1px solid #1f2c47; border-radius:6px; font-size:.82rem; }
  .pagination a.active { background:#c9a84c; color:#0b1220; border-color:#c9a84c; font-weight:700; }
</style>
</head>
<body>
<div class="wrap wrap-wide">

<a href="dashboard.php" class="back">← Retounen Admin</a>

<div class="card" style="margin-top:16px">
  <h1>🌐 Tradiksyon Pwodui</h1>
  <p class="sub">Ranpli oswa repare tit ak deskripsyon pwodui yo nan 4 lang (HT / FR / EN / ES) otomatikman.</p>

  <div class="stat-row">
    <div class="stat"><b><?= number_format($totalProducts) ?></b><span>Pwodui total</span></div>
    <div class="stat"><b><?= number_format($missingTitle) ?></b><span>Tit ki manke tradiksyon</span></div>
    <div class="stat"><b><?= number_format($missingDesc) ?></b><span>Deskripsyon ki manke tradiksyon</span></div>
  </div>

  <?php if (!$confirmed): ?>
    <div class="actions">
      <a class="btn btn-primary" href="?confirm=1">✅ Ranpli sa ki manke yo</a>
      <a class="btn btn-danger" href="?confirm=1&force=1" onclick="return confirm('Sa a ap REKAZE tout tradiksyon ki egziste deja (menm sa ki bon yo). Kontinye?')">♻️ Re-tradui TOUT (ekrase)</a>
    </div>
    <p class="sub" style="margin-top:16px">
      « Ranpli sa ki manke yo » se opsyon ki san danje — li pa touche pwodui ki deja gen tout 4 tradiksyon yo.<br>
      « Re-tradui TOUT » itil si w gen ansyen pwodui ak move tradiksyon (egzanp: "Soulier" ki te tradui "Soothing").
    </p>
  <?php else: ?>
    <div class="warn">⏳ Trètman an ap kouri… Pa fèmen paj sa a, li ka pran kèk minit selon konbyen pwodui w genyen.</div>
  <?php endif; ?>
</div>

<?php if ($confirmed): ?>
<div class="card">
<div class="log">
<?php
flush(); if (ob_get_level() > 0) ob_flush();

$sql = "SELECT id, title, title_ht, title_en, title_fr, title_es, description, desc_ht, desc_en, desc_fr, desc_es FROM products";
$args = [];
if ($onlyId !== '') { $sql .= " WHERE id = ?"; $args[] = $onlyId; }
$stmt = $db->prepare($sql);
$stmt->execute($args);
$products = $stmt->fetchAll();

echo "🔎 " . count($products) . " pwodui jwenn.\n\n";
flush(); if (ob_get_level() > 0) ob_flush();

$updated = 0; $skipped = 0;

foreach ($products as $p) {
    $needsTitle = $force || empty($p['title_ht']) || empty($p['title_en']) || empty($p['title_fr']) || empty($p['title_es']);
    $needsDesc  = trim((string)$p['description']) !== '' && ($force || empty($p['desc_ht']) || empty($p['desc_en']) || empty($p['desc_fr']) || empty($p['desc_es']));

    if (!$needsTitle && !$needsDesc) { $skipped++; continue; }

    // Sous lang: si title_fr egziste deja epi idantik ak title, sipoze se fransè;
    // otreman defo se 'ht' (lang prensipal sit la).
    $srcLang = 'ht';
    if (!empty($p['title_fr']) && $p['title_fr'] === $p['title']) $srcLang = 'fr';

    $set = []; $vals = [];

    if ($needsTitle && trim((string)$p['title']) !== '') {
        $t = autoTranslateTitle($p['title'], $srcLang);
        $set[] = "title_ht=?"; $vals[] = $t['ht'];
        $set[] = "title_en=?"; $vals[] = $t['en'];
        $set[] = "title_fr=?"; $vals[] = $t['fr'];
        $set[] = "title_es=?"; $vals[] = $t['es'];
    }

    if ($needsDesc) {
        $d = autoTranslateTitle($p['description'], $srcLang);
        $set[] = "desc_ht=?"; $vals[] = $d['ht'];
        $set[] = "desc_en=?"; $vals[] = $d['en'];
        $set[] = "desc_fr=?"; $vals[] = $d['fr'];
        $set[] = "desc_es=?"; $vals[] = $d['es'];
    }

    if (empty($set)) { $skipped++; continue; }

    $vals[] = $p['id'];
    $db->prepare("UPDATE products SET " . implode(',', $set) . " WHERE id=?")->execute($vals);
    $updated++;

    echo "✅ [" . htmlspecialchars($p['id']) . "] " . htmlspecialchars($p['title']) . " — tradui.\n";
    flush(); if (ob_get_level() > 0) ob_flush();
    usleep(150000); // ti poz pou pa bonbade API gratis la
}

echo "\n🎉 Fini! $updated pwodui mete ajou, $skipped ignore (deja konplè).\n";
?>
</div>
<p style="margin-top:16px"><a class="btn btn-outline" href="backfill_translations.php">← Retounen</a></p>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ── MODIFYE MANYÈLMAN, PWODUI PA PWODUI ── -->
<!-- ══════════════════════════════════════════════════════ -->
<div class="card">
  <h1>✏️ Modifye tradiksyon manyèlman</h1>
  <p class="sub">Si tradiksyon otomatik la pa satisfè w, louvri yon pwodui anba a epi ekri egzakteman sa w vle nan chak lang.</p>

  <?php if ($savedId !== ''): ?>
    <div class="toast">✅ Tradiksyon pwodui a anrejistre.</div>
  <?php endif; ?>

  <form method="GET" class="search-box">
    <input type="text" name="pq" placeholder="Chèche yon pwodui pa non..." value="<?= htmlspecialchars($pq) ?>">
    <button type="submit" class="btn btn-outline">🔍 Chèche</button>
  </form>

  <?php
  $pWhere = ''; $pArgs = [];
  if ($pq !== '') {
      $pWhere = "WHERE title LIKE ? OR title_ht LIKE ? OR title_fr LIKE ? OR title_en LIKE ? OR title_es LIKE ?";
      $needle = "%$pq%";
      $pArgs  = array_fill(0, 5, $needle);
  }
  $pTotal = (int)(function() use ($db, $pWhere, $pArgs) {
      $s = $db->prepare("SELECT COUNT(*) FROM products $pWhere");
      $s->execute($pArgs);
      return $s->fetchColumn();
  })();
  $pTotalPages = max(1, (int)ceil($pTotal / $pPerPage));

  $listStmt = $db->prepare("
      SELECT id, title, title_ht, title_en, title_fr, title_es, description, desc_ht, desc_en, desc_fr, desc_es
      FROM products $pWhere
      ORDER BY created_at DESC
      LIMIT $pPerPage OFFSET $pOffset
  ");
  $listStmt->execute($pArgs);
  $editList = $listStmt->fetchAll();

  $csrf = csrfToken();
  foreach ($editList as $pr):
      $justSaved = ($savedId === $pr['id']);
  ?>
  <details class="prod-item" <?= $justSaved ? 'open' : '' ?>>
    <summary>
      <b><?= htmlspecialchars($pr['title']) ?></b>
      <span class="badge">ID: <?= htmlspecialchars($pr['id']) ?></span>
    </summary>
    <form method="POST" class="edit-form">
      <input type="hidden" name="action" value="manual_save">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="product_id" value="<?= htmlspecialchars($pr['id']) ?>">

      <div class="field-group"><h4>🏷️ Tit pwodui a</h4></div>
      <div class="field"><label>Kreyòl (HT)</label><input type="text" name="title_ht" value="<?= htmlspecialchars($pr['title_ht'] ?? '') ?>"></div>
      <div class="field"><label>Français (FR)</label><input type="text" name="title_fr" value="<?= htmlspecialchars($pr['title_fr'] ?? '') ?>"></div>
      <div class="field"><label>English (EN)</label><input type="text" name="title_en" value="<?= htmlspecialchars($pr['title_en'] ?? '') ?>"></div>
      <div class="field"><label>Español (ES)</label><input type="text" name="title_es" value="<?= htmlspecialchars($pr['title_es'] ?? '') ?>"></div>

      <div class="field-group"><h4>📄 Deskripsyon</h4></div>
      <div class="field"><label>Kreyòl (HT)</label><textarea name="desc_ht"><?= htmlspecialchars($pr['desc_ht'] ?? '') ?></textarea></div>
      <div class="field"><label>Français (FR)</label><textarea name="desc_fr"><?= htmlspecialchars($pr['desc_fr'] ?? '') ?></textarea></div>
      <div class="field"><label>English (EN)</label><textarea name="desc_en"><?= htmlspecialchars($pr['desc_en'] ?? '') ?></textarea></div>
      <div class="field"><label>Español (ES)</label><textarea name="desc_es"><?= htmlspecialchars($pr['desc_es'] ?? '') ?></textarea></div>

      <div class="save-row">
        <button type="submit" class="btn btn-primary">💾 Anrejistre pwodui sa a</button>
      </div>
    </form>
  </details>
  <?php endforeach; ?>

  <?php if (empty($editList)): ?>
    <p class="sub">Pa gen pwodui ki matche rechèch la.</p>
  <?php endif; ?>

  <?php if ($pTotalPages > 1): ?>
  <div class="pagination">
    <?php for ($i = 1; $i <= $pTotalPages; $i++): ?>
      <a href="?pq=<?= urlencode($pq) ?>&ppage=<?= $i ?>#" class="<?= $i === $ppage ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

</div>
</body>
</html>
