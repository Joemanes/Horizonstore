<?php
// ============================================================
// HorizonStore — Run Migrations v2 + v3
// EFASE fichye sa apre ou fin ekzekite li!
// ============================================================
require_once __DIR__ . '/../../config/database.php';
$db = getDB();

$migrations = [
    'v2' => __DIR__ . '/migration v2.sql',
    'v3' => __DIR__ . '/migration_v3.sql',
];

$results = [];

foreach ($migrations as $version => $file) {
    if (!file_exists($file)) {
        $results[$version] = ['status' => 'skip', 'msg' => "Fichye pa jwenn: $file"];
        continue;
    }

    $sql = file_get_contents($file);
    // Retire kòmantè epi separe statements
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        fn($s) => strlen($s) > 5 && !str_starts_with(ltrim($s), '--')
    );

    $ok = 0; $errors = [];
    foreach ($statements as $stmt) {
        try {
            $db->exec($stmt);
            $ok++;
        } catch (\PDOException $e) {
            // Ignore "duplicate column" / "already exists" - se nòmal
            $msg = $e->getMessage();
            if (
                str_contains($msg, 'Duplicate column') ||
                str_contains($msg, 'already exists') ||
                str_contains($msg, "Can't DROP") ||
                str_contains($msg, 'Multiple primary key') ||
                str_contains($msg, 'Duplicate key name')
            ) {
                $ok++; // Deja egziste — se bon
            } else {
                $errors[] = htmlspecialchars(substr($msg, 0, 120));
            }
        }
    }

    $results[$version] = [
        'status' => empty($errors) ? 'ok' : 'warn',
        'ok'     => $ok,
        'errors' => $errors,
        'total'  => count($statements),
    ];
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>HorizonStore — Run Migrations</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { background: #0f172a; font-family: system-ui, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
.box { background: #1e293b; border-radius: 16px; padding: 36px; max-width: 600px; width: 100%; border: 1px solid rgba(255,255,255,.08); }
h1 { font-size: 1.5rem; font-weight: 800; color: #f8fafc; margin-bottom: 6px; }
.sub { color: #64748b; font-size: .88rem; margin-bottom: 28px; }
.mig { background: #0f172a; border-radius: 12px; padding: 20px; margin-bottom: 16px; border: 1px solid rgba(255,255,255,.06); }
.mig-header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.mig-title { font-size: 1rem; font-weight: 700; color: #e2e8f0; }
.badge { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 50px; font-size: .72rem; font-weight: 700; }
.badge-ok   { background: #dcfce7; color: #166534; }
.badge-warn { background: #fef3c7; color: #92400e; }
.badge-skip { background: #f1f5f9; color: #475569; }
.stat { font-size: .82rem; color: #94a3b8; margin-bottom: 6px; }
.err-list { margin-top: 10px; }
.err-item { background: #fee2e2; color: #991b1b; border-radius: 6px; padding: 7px 10px; font-size: .78rem; margin-bottom: 5px; font-family: monospace; }
.warn-box { background: #fef3c7; border-radius: 10px; padding: 14px 16px; margin-top: 24px; border-left: 4px solid #f59e0b; color: #92400e; font-size: .85rem; line-height: 1.6; }
.warn-box strong { display: block; font-size: .9rem; margin-bottom: 4px; }
.link { display: inline-block; margin-top: 18px; background: #3b82f6; color: #fff; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 700; font-size: .88rem; }
</style>
</head>
<body>
<div class="box">
    <h1>🚀 Migrations HorizonStore</h1>
    <p class="sub">Rezilta egzekisyon v2 + v3</p>

    <?php foreach ($results as $v => $r): ?>
    <div class="mig">
        <div class="mig-header">
            <div class="mig-title">Migration <?= strtoupper($v) ?></div>
            <span class="badge badge-<?= $r['status'] ?>">
                <?= $r['status'] === 'ok' ? '✅ Siksè' : ($r['status'] === 'warn' ? '⚠️ Avètisman' : '⏭️ Pase') ?>
            </span>
        </div>
        <?php if ($r['status'] !== 'skip'): ?>
        <div class="stat">✔ <?= $r['ok'] ?> / <?= $r['total'] ?> statements ekzekite</div>
        <?php if (!empty($r['errors'])): ?>
        <div class="err-list">
            <?php foreach ($r['errors'] as $e): ?>
            <div class="err-item">⚠️ <?= $e ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <div class="stat">ℹ️ <?= $r['msg'] ?></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <div class="warn-box">
        <strong>⚠️ Enpòtan — Efase fichye sa!</strong>
        Apre ou fin verify tout mache, efase <code>run_migrations.php</code> nan servè ou pou sekirite.<br>
        <code>horizonstore/run_migrations.php</code> → DELETE
    </div>

    <a href="<?= defined('SITE_URL') ? SITE_URL : '/' ?>/admin/frontend/pages/dashboard.php" class="link">
        → Ale nan Admin Dashboard
    </a>
</div>
</body>
</html>