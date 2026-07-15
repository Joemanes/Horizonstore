<?php
// =============================================
// HorizonStore — Sitemap XML Otomatik
// URL: http://localhost/horizonstore/sitemap.php
// =============================================
require_once __DIR__ . '/config/database.php';
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');

$db = getDB();
$base = SITE_URL;

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

// Paj statik
$staticPages = [
    ['loc' => $base . '/index.php',                                  'priority' => '1.0', 'freq' => 'daily'],
    ['loc' => $base . '/frontend/pages/products.php',                'priority' => '0.9', 'freq' => 'hourly'],
    ['loc' => $base . '/frontend/pages/about.php',                   'priority' => '0.7', 'freq' => 'monthly'],
    ['loc' => $base . '/frontend/pages/faq.php',                     'priority' => '0.6', 'freq' => 'monthly'],
    ['loc' => $base . '/frontend/pages/contact.php',                 'priority' => '0.6', 'freq' => 'monthly'],
    ['loc' => $base . '/frontend/pages/products.php?flash=1',        'priority' => '0.8', 'freq' => 'daily'],
    ['loc' => $base . '/frontend/pages/products.php?sort=new',       'priority' => '0.7', 'freq' => 'daily'],
    ['loc' => $base . '/frontend/pages/products.php?sort=top',       'priority' => '0.7', 'freq' => 'weekly'],
    ['loc' => $base . '/frontend/pages/terms.php',                   'priority' => '0.4', 'freq' => 'yearly'],
    ['loc' => $base . '/frontend/pages/privacy.php',                 'priority' => '0.4', 'freq' => 'yearly'],
    ['loc' => $base . '/seller/frontend/pages/application.php',      'priority' => '0.6', 'freq' => 'monthly'],
];

foreach ($staticPages as $p) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($p['loc']) . "</loc>\n";
    echo "    <lastmod>" . date('Y-m-d') . "</lastmod>\n";
    echo "    <changefreq>{$p['freq']}</changefreq>\n";
    echo "    <priority>{$p['priority']}</priority>\n";
    echo "  </url>\n";
}

// Kategori
try {
    $cats = $db->query("SELECT id, slug, name, updated_at FROM categories WHERE is_active=1 ORDER BY sort_order")->fetchAll();
    foreach ($cats as $c) {
        echo "  <url>\n";
        echo "    <loc>" . htmlspecialchars($base . '/frontend/pages/products.php?category=' . $c['id']) . "</loc>\n";
        echo "    <lastmod>" . date('Y-m-d', strtotime($c['updated_at'] ?? 'now')) . "</lastmod>\n";
        echo "    <changefreq>daily</changefreq>\n";
        echo "    <priority>0.8</priority>\n";
        echo "  </url>\n";
    }
} catch(Exception $e){}

// Pwodui (sèlman aktif, pa bloke)
try {
    $prods = $db->query("SELECT id, title, images, updated_at FROM products WHERE is_active=1 AND admin_blocked=0 ORDER BY updated_at DESC LIMIT 5000")->fetchAll();
    foreach ($prods as $p) {
        $loc  = htmlspecialchars($base . '/frontend/pages/product.php?id=' . $p['id']);
        $imgs = json_decode($p['images'] ?? '[]', true);
        $img  = !empty($imgs[0]) ? (str_starts_with($imgs[0],'http') ? $imgs[0] : $base.'/uploads/'.$imgs[0]) : '';
        echo "  <url>\n";
        echo "    <loc>{$loc}</loc>\n";
        echo "    <lastmod>" . date('Y-m-d', strtotime($p['updated_at'] ?? 'now')) . "</lastmod>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.7</priority>\n";
        if ($img) {
            echo "    <image:image>\n";
            echo "      <image:loc>" . htmlspecialchars($img) . "</image:loc>\n";
            echo "      <image:title>" . htmlspecialchars(substr($p['title'],0,100)) . "</image:title>\n";
            echo "    </image:image>\n";
        }
        echo "  </url>\n";
    }
} catch(Exception $e){}

// Boutik vandè
try {
    $sellers = $db->query("SELECT id, store_name, updated_at FROM sellers WHERE status='APPROVED' LIMIT 500")->fetchAll();
    foreach ($sellers as $s) {
        echo "  <url>\n";
        echo "    <loc>" . htmlspecialchars($base . '/seller/frontend/pages/store.php?id=' . $s['id']) . "</loc>\n";
        echo "    <lastmod>" . date('Y-m-d', strtotime($s['updated_at'] ?? 'now')) . "</lastmod>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.6</priority>\n";
        echo "  </url>\n";
    }
} catch(Exception $e){}

echo '</urlset>';
