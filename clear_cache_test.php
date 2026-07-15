<?php
// horizonstore/clear_cache_test.php
// Yon ti zouti diyagnostik — sipoze itilize l YON SÈL FWA epi efase l apre.

header('Content-Type: text/plain; charset=utf-8');

echo "=== 1) OPcache Status ===\n";
if (function_exists('opcache_get_status')) {
    $status = opcache_get_status(false);
    echo "OPcache aktive: " . ($status ? 'WI' : 'NON') . "\n";
    if ($status) {
        echo "Memory used: " . round($status['memory_usage']['used_memory']/1024/1024,1) . " MB\n";
        echo "Cached scripts: " . $status['opcache_statistics']['num_cached_scripts'] . "\n";
    }
    $cfg = opcache_get_configuration();
    echo "validate_timestamps: " . ($cfg['directives']['opcache.validate_timestamps'] ? 'WI' : 'NON (SE SA KI KOUPAB si NON)') . "\n";
    echo "file_cache: " . ($cfg['directives']['opcache.file_cache'] ?: '(pa konfigire)') . "\n";
    echo "revalidate_freq: " . $cfg['directives']['opcache.revalidate_freq'] . " segonn\n";
} else {
    echo "OPcache PA enstale/aktive sou sèvè sa a (donk se pa OPcache ki koupab).\n";
}

echo "\n=== 2) Rezoud opcache si li aktive ===\n";
if (function_exists('opcache_reset')) {
    $ok = opcache_reset();
    echo "opcache_reset() rezilta: " . ($ok ? 'REYISI' : 'ECHWE') . "\n";
} else {
    echo "opcache_reset() pa disponib.\n";
}

echo "\n=== 3) Verifye chemen ak kontni lang/ht.php REYÈL k ap chaje ===\n";
$file = __DIR__ . '/lang/ht.php';
echo "Chemen rezoud: " . realpath($file) . "\n";
echo "Dat modifikasyon fichye: " . date('Y-m-d H:i:s', filemtime($file)) . "\n";
$data = include $file;
echo "Valè aktyèl 'rpt_hero_title': " . ($data['rpt_hero_title'] ?? '(KLE PA EGZISTE)') . "\n";

echo "\n=== 4) Konbyen fwa 'lang' parèt nan sistèm fichye (chèche doublon) ===\n";
$found = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isDir() && $f->getFilename() === 'lang') $found[] = $f->getPathname();
}
foreach ($found as $f) echo " - $f\n";
if (count($found) > 1) echo "⚠️  GEN PLIZYÈ DOSYE 'lang' — SA KA SE KOUPAB LA!\n";