<?php
/**
 * Script pou tradui otomatikman pwodui ki deja nan baz done
 * Kouri yon sèl fwa: http://localhost:8080/horizonstore/re_translate_products.php
 * Efase fichye sa a apre ou fin kouri l!
 */
require_once __DIR__ . '/functions.php';

$db = getDB();
// Jwenn pwodui ki pa ankò tradui
$products = $db->query("SELECT id, title FROM products WHERE title_en IS NULL OR title_en = '' LIMIT 50")->fetchAll();

if (empty($products)) {
    echo "<h2>✅ Tout pwodui deja tradui!</h2>";
    exit;
}

echo "<h2>🔄 Ap tradui " . count($products) . " pwodui...</h2><ul>";

foreach ($products as $p) {
    $translations = autoTranslateTitle($p['title'], 'ht');
    $stmt = $db->prepare("UPDATE products SET title_ht=?, title_en=?, title_fr=?, title_es=? WHERE id=?");
    $stmt->execute([
        $translations['ht'],
        $translations['en'],
        $translations['fr'],
        $translations['es'],
        $p['id']
    ]);
    echo "<li><strong>" . htmlspecialchars($p['title']) . "</strong> → EN: " . htmlspecialchars($translations['en'])
       . " | FR: " . htmlspecialchars($translations['fr'])
       . " | ES: " . htmlspecialchars($translations['es']) . "</li>";
    flush();
}

echo "</ul><h3 style='color:green'>✅ Fini! Efase fichye re_translate_products.php la kounye a.</h3>";