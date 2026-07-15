<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
header('Content-Type: application/json');
header('Cache-Control: public, max-age=60');

$q    = trim($_GET['q'] ?? '');
$lang = $_GET['lang'] ?? 'ht';

if (strlen($q) < 2) { echo json_encode(['results'=>[]]); exit; }

$needle = '%' . $q . '%';
$db     = getDB();

// Kategori ki matche tèm nan nan NENPÒT lang (pèmèt rechèch miltileng)
$matchingCatIds = getMatchingCategoryIds($db, $q);

// Pwodui
if (!empty($matchingCatIds)) {
    $catPlaceholders = implode(',', array_fill(0, count($matchingCatIds), '?'));
    $pStmt = $db->prepare("
        SELECT id, title, title_ht, title_en, title_fr, title_es, price, images,
               COALESCE(avg_rating, rating, 0) AS avg_rating
        FROM products
        WHERE is_active=1 AND admin_blocked=0
          AND (title LIKE ? OR title_ht LIKE ? OR title_en LIKE ? OR title_fr LIKE ? OR title_es LIKE ?
               OR category_id IN ($catPlaceholders))
        ORDER BY COALESCE(sales_count,0) DESC
        LIMIT 6
    ");
    $pStmt->execute(array_merge([$needle,$needle,$needle,$needle,$needle], $matchingCatIds));
} else {
    $pStmt = $db->prepare("
        SELECT id, title, title_ht, title_en, title_fr, title_es, price, images,
               COALESCE(avg_rating, rating, 0) AS avg_rating
        FROM products
        WHERE is_active=1 AND admin_blocked=0
          AND (title LIKE ? OR title_ht LIKE ? OR title_en LIKE ? OR title_fr LIKE ? OR title_es LIKE ?)
        ORDER BY COALESCE(sales_count,0) DESC
        LIMIT 6
    ");
    $pStmt->execute([$needle,$needle,$needle,$needle,$needle]);
}
$products = $pStmt->fetchAll();

// Kategori
$cStmt = $db->prepare("
    SELECT id, name, name_ht, name_en, name_fr, icon, slug
    FROM categories
    WHERE name LIKE ? OR name_ht LIKE ? OR name_en LIKE ?
    LIMIT 3
");
$cStmt->execute([$needle,$needle,$needle]);
$cats = $cStmt->fetchAll();

// Vandè
$sStmt = $db->prepare("
    SELECT id, store_name, store_logo
    FROM sellers
    WHERE status='APPROVED' AND store_name LIKE ?
    LIMIT 2
");
$sStmt->execute([$needle]);
$sellers = $sStmt->fetchAll();

// Bati rezilta
$results = [];

foreach ($cats as $c) {
    $cname = match($lang){
        'en'  => $c['name_en']  ?: $c['name'],
        'fr'  => $c['name']     ?: $c['name_ht'],
        'es'  => $c['name']     ?: $c['name_ht'],
        default => $c['name_ht'] ?: $c['name'],
    };
    $results[] = [
        'type'  => 'category',
        'label' => $cname,
        'icon'  => $c['icon'] ?? '📦',
        'url'   => SITE_URL . '/frontend/pages/products.php?category=' . $c['id'],
    ];
}

foreach ($products as $p) {
    $title = match($lang){
        'en'  => $p['title_en'] ?: $p['title'],
        'fr'  => $p['title_fr'] ?: $p['title'],
        'es'  => $p['title_es'] ?: $p['title'],
        default => $p['title_ht'] ?: $p['title'],
    };
    $imgs  = json_decode($p['images']??'[]',true);
    $thumb = !empty($imgs[0]) ? (str_starts_with($imgs[0],'http')?$imgs[0]:SITE_URL.'/uploads/'.$imgs[0]) : '';
    $results[] = [
        'type'   => 'product',
        'label'  => $title,
        'price'  => formatPrice($p['price']),
        'rating' => round($p['avg_rating'],1),
        'thumb'  => $thumb,
        'url'    => SITE_URL . '/frontend/pages/product.php?id=' . $p['id'],
    ];
}

foreach ($sellers as $s) {
    $logo = $s['store_logo'] ? (str_starts_with($s['store_logo'],'http')?$s['store_logo']:SITE_URL.'/uploads/'.$s['store_logo']) : '';
    $results[] = [
        'type'  => 'seller',
        'label' => $s['store_name'],
        'thumb' => $logo,
        'url'   => SITE_URL . '/seller/frontend/pages/store.php?id=' . $s['id'],
    ];
}

echo json_encode(['results' => $results, 'query' => $q]);