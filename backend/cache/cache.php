<?php
/**
 * backend/cache/cache.php — vèsyon korije
 * Cache enkli lang nan kle pou chak lang gen pwòp HTML pa l
 */

define('CACHE_DIR', __DIR__ . '/files/');
define('CACHE_TTL', 300); // 5 minit

// Efase cache an mode devlopman
if (defined('APP_ENV') && APP_ENV === 'development') {
    if (is_dir(CACHE_DIR)) {
        foreach (glob(CACHE_DIR . '*.html') ?: [] as $f) {
            @unlink($f);
        }
    }
}

$GLOBALS['_hs_cache_active'] = false;
$GLOBALS['_hs_cache_key']    = '';

function cache_start(string $key): bool {
    if (defined('APP_ENV') && APP_ENV === 'development') return false;
    if (!empty($_SESSION['user_id'])) return false;
    if (!empty($_SESSION['cart']))    return false;
    if (!empty($_GET['q']))           return false;

    // ✅ Enkli lang — chak lang gen pwòp cache
    $lang = $_SESSION['lang'] ?? 'ht';
    $key  = $key . '_' . $lang;
    $GLOBALS['_hs_cache_key'] = $key;

    if (!is_dir(CACHE_DIR)) @mkdir(CACHE_DIR, 0755, true);

    $file = CACHE_DIR . md5($key) . '.html';

    if (file_exists($file) && (time() - filemtime($file)) < CACHE_TTL) {
        if (!headers_sent()) header('X-Cache: HIT');
        readfile($file);
        exit;
    }

    ob_start();
    $GLOBALS['_hs_cache_active'] = true;
    return true;
}

function cache_end(string $key): void {
    if (empty($GLOBALS['_hs_cache_active'])) return;

    $GLOBALS['_hs_cache_active'] = false;
    $key    = $GLOBALS['_hs_cache_key'] ?: $key;
    $output = ob_get_clean();

    if ($output === false || $output === '') return;

    if (!is_dir(CACHE_DIR)) @mkdir(CACHE_DIR, 0755, true);
    @file_put_contents(CACHE_DIR . md5($key) . '.html', $output);

    if (!headers_sent()) header('X-Cache: MISS');
    echo $output;
}

function cache_clear(string $key = ''): void {
    if (!is_dir(CACHE_DIR)) return;
    if ($key) {
        $f = CACHE_DIR . md5($key) . '.html';
        if (file_exists($f)) unlink($f);
        return;
    }
    foreach (glob(CACHE_DIR . '*.html') ?: [] as $f) unlink($f);
}