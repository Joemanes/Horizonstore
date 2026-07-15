<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$db   = getDB();
$lang = $_SESSION['lang'] ?? 'ht';

// ── Paramèt rechèch ──────────────────────────────────────────
$q        = trim($_GET['q'] ?? '');
$category = intval($_GET['cat'] ?? 0);
$sort     = $_GET['sort'] ?? '';
$minPrice = floatval($_GET['min'] ?? 0);
$maxPrice = floatval($_GET['max'] ?? 0);
$flash    = !empty($_GET['flash']);
$seller   = trim($_GET['seller'] ?? '');
$page     = max(1, intval($_GET['page'] ?? 1));
$perPage  = 24;
$offset   = ($page - 1) * $perPage;

function lbl($ht, $fr, $en, $es): string {
    global $lang;
    return match($lang) { 'fr' => $fr, 'en' => $en, 'es' => $es, default => $ht };
}

function pageUrl(int $p): string {
    $q2 = $_GET; $q2['page'] = $p;
    return '?' . http_build_query($q2);
}

// ── Kategori ─────────────────────────────────────────────────
$categories = [];
try {
    $categories = $db->query("SELECT id, name, name_ht, name_en, name_fr, name_es, icon FROM categories ORDER BY sort_order, name")->fetchAll();
} catch (Exception $e) {}

// ── Fourchèt pri (pou slider) ─────────────────────────────────
$priceRange = ['min' => 0, 'max' => 100000];
try {
    $pr = $db->query("SELECT MIN(price) AS mn, MAX(price) AS mx FROM products WHERE is_active=1 AND admin_blocked=0")->fetch();
    if ($pr) { $priceRange['min'] = (float)$pr['mn']; $priceRange['max'] = (float)$pr['mx']; }
} catch (Exception $e) {}
if ($maxPrice == 0) $maxPrice = $priceRange['max'];

// ── Bati kèt SQL ──────────────────────────────────────────────
$where  = ["p.is_active = 1", "p.admin_blocked = 0", "p.stock > 0"];
$params = [];

if ($q !== '') {
    $needle   = "%$q%";
    $where[]  = "(p.title LIKE ? OR p.title_ht LIKE ? OR p.title_en LIKE ? OR p.title_fr LIKE ? OR p.description LIKE ? OR s.store_name LIKE ?)";
    $params   = array_merge($params, [$needle, $needle, $needle, $needle, $needle, $needle]);
}
if ($category > 0) {
    $where[]  = "p.category_id = ?";
    $params[] = $category;
}
if ($flash) {
    $where[] = "p.is_flash_sale = 1";
    $where[] = "(p.flash_sale_end IS NULL OR p.flash_sale_end > NOW())";
}
if ($minPrice > 0) {
    $where[]  = "p.price >= ?";
    $params[] = $minPrice;
}
if ($maxPrice > 0 && $maxPrice < $priceRange['max']) {
    $where[]  = "p.price <= ?";
    $params[] = $maxPrice;
}
if ($seller !== '') {
    $where[]  = "s.store_name LIKE ?";
    $params[] = "%$seller%";
}

$whereSQL = implode(' AND ', $where);
$orderSQL = match($sort) {
    'new'        => "p.created_at DESC",
    'price_asc'  => "p.price ASC",
    'price_desc' => "p.price DESC",
    'rating'     => "COALESCE(p.avg_rating, p.rating, 0) DESC",
    'top'        => "COALESCE(p.num_sales, p.sales_count, 0) DESC",
    default      => ($q !== '' ? "MATCH_RELEVANCE DESC, p.created_at DESC" : "p.created_at DESC"),
};

// Konte total
$total = 0;
try {
    $cStmt = $db->prepare("SELECT COUNT(*) FROM products p LEFT JOIN sellers s ON s.id = p.seller_id WHERE $whereSQL");
    $cStmt->execute($params);
    $total = (int)$cStmt->fetchColumn();
} catch (Exception $e) {}

$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Chaje pwodui
$products = [];
try {
    $stmt = $db->prepare("
        SELECT p.*, s.store_name, s.id AS sid,
               c.icon AS cat_icon,
               COALESCE(p.title_ht, p.title) AS t_ht,
               COALESCE(p.title_en, p.title) AS t_en,
               COALESCE(p.title_fr, p.title) AS t_fr,
               COALESCE(p.title_es, p.title) AS t_es
        FROM products p
        LEFT JOIN sellers s ON s.id = p.seller_id
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE $whereSQL
        ORDER BY $orderSQL
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (Exception $e) {}

// Rechèch suggestion (otokompletman) via AJAX
if (isset($_GET['suggest'])) {
    header('Content-Type: application/json');
    $s   = trim($_GET['suggest'] ?? '');
    $out = [];
    if (strlen($s) >= 2) {
        try {
            $st = $db->prepare("SELECT title, id FROM products WHERE is_active=1 AND admin_blocked=0 AND stock>0 AND (title LIKE ? OR title_en LIKE ?) LIMIT 8");
            $st->execute(["%$s%", "%$s%"]);
            $out = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}
    }
    echo json_encode($out);
    exit;
}

$pageTitle = $q !== ''
    ? lbl("Rezilta: «$q»", "Résultats: «$q»", "Results: «$q»", "Resultados: «$q»")
    : lbl('Rechèch Pwodui — HorizonStore', 'Recherche — HorizonStore', 'Search — HorizonStore', 'Búsqueda — HorizonStore');

include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.search-hero{background:linear-gradient(135deg,var(--dark-2),var(--dark-3));border-bottom:1px solid var(--border);padding:32px 20px 28px}
.search-hero-inner{max-width:720px;margin:0 auto;text-align:center}
.search-hero h1{font-size:1.6rem;margin-bottom:18px;color:var(--white)}
.search-hero h1 span{color:var(--gold)}
.search-big-wrap{display:flex;gap:0;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.4);border:1.5px solid var(--border-lt)}
.search-big-input{flex:1;padding:14px 20px;font-size:1rem;background:var(--dark-2);border:none;color:var(--white);outline:none}
.search-big-input::placeholder{color:var(--gray)}
.search-big-btn{background:var(--gold);border:none;color:var(--dark);padding:0 28px;font-size:1rem;font-weight:700;cursor:pointer;transition:all .15s}
.search-big-btn:hover{background:var(--gold-lt)}
.search-suggest{position:absolute;top:100%;left:0;right:0;background:var(--dark-2);border:1px solid var(--border-lt);border-radius:0 0 10px 10px;z-index:999;display:none;box-shadow:0 8px 24px rgba(0,0,0,.5)}
.suggest-item{display:flex;align-items:center;gap:10px;padding:10px 16px;cursor:pointer;font-size:.88rem;color:var(--gray-lt);transition:background .1s}
.suggest-item:hover{background:rgba(201,168,76,.08);color:var(--gold)}
.suggest-item i{color:var(--gold);font-size:.8rem}

.search-layout{max-width:1400px;margin:0 auto;padding:24px 16px 60px;display:grid;grid-template-columns:260px 1fr;gap:24px;align-items:start}
@media(max-width:768px){.search-layout{grid-template-columns:1fr}.search-sidebar{display:none}.search-sidebar.open{display:block!important}}

.search-sidebar{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;position:sticky;top:80px}
.filter-title{font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray);margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid var(--border)}
.filter-section{margin-bottom:22px}
.cat-filter-list{list-style:none;padding:0;margin:0;max-height:280px;overflow-y:auto}
.cat-filter-list::-webkit-scrollbar{width:3px}
.cat-filter-list::-webkit-scrollbar-thumb{background:var(--border-lt);border-radius:2px}
.cat-filter-link{display:flex;align-items:center;gap:8px;padding:7px 10px;border-radius:8px;font-size:.85rem;color:var(--gray-lt);text-decoration:none;transition:all .15s;justify-content:space-between}
.cat-filter-link:hover,.cat-filter-link.active{background:rgba(201,168,76,.1);color:var(--gold)}
.cat-filter-link .cat-icon{font-size:1rem}
.cat-filter-link .cat-name{flex:1}

.price-slider-wrap{padding:4px 0}
.price-inputs{display:flex;gap:8px;margin-top:10px}
.price-inputs input{flex:1;background:var(--dark-3);border:1px solid var(--border);color:var(--white);border-radius:6px;padding:6px 10px;font-size:.82rem;outline:none;width:100%}
.price-inputs input:focus{border-color:var(--gold)}

.filter-check{display:flex;align-items:center;gap:10px;padding:6px 0;cursor:pointer;font-size:.85rem;color:var(--gray-lt)}
.filter-check input{accent-color:var(--gold);width:15px;height:15px;cursor:pointer}
.filter-check:hover{color:var(--white)}

.search-main{}
.search-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px;flex-wrap:wrap}
.search-info{font-size:.88rem;color:var(--gray)}
.search-info strong{color:var(--gold)}
.sort-sel{background:var(--dark-2);border:1px solid var(--border);color:var(--white);border-radius:8px;padding:7px 12px;font-size:.83rem;outline:none;cursor:pointer}
.sort-sel:focus{border-color:var(--gold)}

.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px}
@media(max-width:480px){.product-grid{grid-template-columns:repeat(2,1fr);gap:10px}}
.prod-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;overflow:hidden;transition:all .22s;display:flex;flex-direction:column}
.prod-card:hover{border-color:var(--gold);transform:translateY(-3px);box-shadow:0 8px 28px rgba(0,0,0,.4)}
.prod-img-wrap{position:relative;aspect-ratio:1;overflow:hidden;background:var(--dark-3)}
.prod-img-wrap img{width:100%;height:100%;object-fit:cover;transition:transform .3s}
.prod-card:hover .prod-img-wrap img{transform:scale(1.05)}
.flash-badge{position:absolute;top:8px;left:8px;background:#ff4500;color:#fff;font-size:.65rem;font-weight:700;padding:3px 8px;border-radius:50px}
.wishlist-btn-overlay{position:absolute;top:8px;right:8px;background:rgba(0,0,0,.5);border:none;color:#fff;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:.8rem;transition:all .2s}
.wishlist-btn-overlay:hover{background:var(--danger);color:#fff}
.prod-info{padding:12px;flex:1;display:flex;flex-direction:column;gap:4px}
.prod-store{font-size:.72rem;color:var(--gold);font-weight:600;text-transform:uppercase;letter-spacing:.03em}
.prod-title{font-size:.85rem;font-weight:500;color:var(--white);line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;flex:1}
.prod-rating{display:flex;align-items:center;gap:4px;font-size:.78rem;color:#f0c040}
.prod-price{font-size:.95rem;font-weight:700;color:var(--gold)}
.prod-compare{font-size:.8rem;color:var(--gray);text-decoration:line-through}

.no-results{text-align:center;padding:60px 20px}
.no-results i{font-size:3rem;color:var(--gray);margin-bottom:16px;display:block}
.no-results h3{font-family:var(--font-h);margin-bottom:8px;color:var(--white)}
.no-results p{color:var(--gray);margin-bottom:20px}

.pagination{display:flex;gap:6px;justify-content:center;margin-top:32px;flex-wrap:wrap}
.pagination a,.pagination span{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:8px;font-size:.85rem;font-weight:600;background:var(--dark-2);border:1px solid var(--border);color:var(--gray-lt);transition:all .15s}
.pagination a:hover{border-color:var(--gold);color:var(--gold)}
.pagination .current{background:var(--gold);color:var(--dark)!important;border-color:var(--gold)}
.pagination .disabled{opacity:.4;cursor:default}

.mobile-filter-btn{display:none;gap:8px;align-items:center;background:var(--dark-2);border:1px solid var(--border);color:var(--white);padding:9px 16px;border-radius:8px;font-size:.83rem;cursor:pointer;font-weight:600;margin-bottom:16px}
@media(max-width:768px){.mobile-filter-btn{display:flex}}
</style>

<!-- Hero rechèch -->
<div class="search-hero">
  <div class="search-hero-inner">
    <h1><?= lbl('Rechèch <span>Pwodui</span>','Recherche <span>Produits</span>','Search <span>Products</span>','Búsqueda <span>Productos</span>') ?></h1>
    <div style="position:relative">
      <form method="GET" action="<?= SITE_URL ?>/frontend/pages/search.php" id="search-form">
        <div class="search-big-wrap">
          <input type="text" name="q" id="search-big-input" class="search-big-input"
                 value="<?= htmlspecialchars($q) ?>"
                 placeholder="<?= lbl('Chèche pwodui, magazen...','Rechercher produits, boutiques...','Search products, stores...','Buscar productos...') ?>"
                 autocomplete="off">
          <button type="submit" class="search-big-btn"><i class="fas fa-search"></i></button>
        </div>
        <!-- Suggestions dropdown -->
        <div class="search-suggest" id="search-suggest"></div>
      </form>
    </div>
    <?php if ($q !== ''): ?>
    <p style="margin-top:14px;font-size:.88rem;color:var(--gray-lt)">
      <?= lbl("$total rezilta jwenn pou","$total résultats pour","$total results for","$total resultados para") ?>
      <strong style="color:var(--gold)"><?= htmlspecialchars($q) ?></strong>
    </p>
    <?php endif; ?>
  </div>
</div>

<div class="search-layout">

  <!-- Sidebar filtre -->
  <aside class="search-sidebar" id="filter-sidebar">
    <form method="GET" action="<?= SITE_URL ?>/frontend/pages/search.php" id="filter-form">
      <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">

      <!-- Kategori -->
      <div class="filter-section">
        <div class="filter-title"><?= lbl('Kategori','Catégories','Categories','Categorías') ?></div>
        <ul class="cat-filter-list">
          <li>
            <a href="?<?= http_build_query(array_merge($_GET, ['cat' => 0, 'page' => 1])) ?>"
               class="cat-filter-link <?= $category === 0 ? 'active' : '' ?>">
              <span class="cat-icon">🛍️</span>
              <span class="cat-name"><?= lbl('Tout Kategori','Toutes','All','Todas') ?></span>
            </a>
          </li>
          <?php foreach ($categories as $cat):
            $catName = htmlspecialchars($cat['name_'.$lang] ?? $cat['name']);
            $isActive = $category === (int)$cat['id'];
          ?>
          <li>
            <a href="?<?= http_build_query(array_merge($_GET, ['cat' => $cat['id'], 'page' => 1])) ?>"
               class="cat-filter-link <?= $isActive ? 'active' : '' ?>">
              <span class="cat-icon"><?= $cat['icon'] ?></span>
              <span class="cat-name"><?= $catName ?></span>
            </a>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <!-- Fourchèt Pri -->
      <div class="filter-section">
        <div class="filter-title"><?= lbl('Fourchèt Pri','Fourchette Prix','Price Range','Rango Precio') ?></div>
        <div class="price-slider-wrap">
          <input type="range" name="max_slider" id="price-range"
                 min="<?= $priceRange['min'] ?>" max="<?= $priceRange['max'] ?>"
                 value="<?= $maxPrice ?>"
                 style="width:100%;accent-color:var(--gold)"
                 oninput="document.getElementById('max-price-input').value=this.value;document.getElementById('price-display').textContent=Number(this.value).toLocaleString()">
          <div style="font-size:.78rem;color:var(--gray);margin-top:6px">
            <?= lbl('Max: HTG','Max: HTG','Max: HTG','Máx: HTG') ?> <strong style="color:var(--gold)" id="price-display"><?= number_format($maxPrice) ?></strong>
          </div>
        </div>
        <div class="price-inputs">
          <input type="number" name="min" id="min-price-input" placeholder="Min" value="<?= $minPrice > 0 ? $minPrice : '' ?>" min="0">
          <input type="number" name="max" id="max-price-input" placeholder="Max" value="<?= $maxPrice < $priceRange['max'] ? $maxPrice : '' ?>" min="0">
        </div>
      </div>

      <!-- Opsyon espesyal -->
      <div class="filter-section">
        <div class="filter-title"><?= lbl('Opsyon','Options','Options','Opciones') ?></div>
        <label class="filter-check">
          <input type="checkbox" name="flash" value="1" <?= $flash ? 'checked' : '' ?> onchange="this.form.submit()">
          ⚡ Flash Sale
        </label>
      </div>

      <!-- Boutik -->
      <div class="filter-section">
        <div class="filter-title"><?= lbl('Magazen','Boutique','Store','Tienda') ?></div>
        <input type="text" name="seller" placeholder="<?= lbl('Non magazen...','Nom boutique...','Store name...','Nombre tienda...') ?>"
               value="<?= htmlspecialchars($seller) ?>"
               style="width:100%;background:var(--dark-3);border:1px solid var(--border);color:var(--white);border-radius:8px;padding:8px 12px;font-size:.83rem;outline:none">
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">
        <i class="fas fa-filter"></i>
        <?= lbl('Aplike Filtre','Appliquer','Apply','Aplicar') ?>
      </button>

      <?php if ($q !== '' || $category > 0 || $flash || $minPrice > 0 || $seller !== ''): ?>
      <a href="<?= SITE_URL ?>/frontend/pages/search.php<?= $q !== '' ? '?q='.urlencode($q) : '' ?>"
         style="display:block;text-align:center;margin-top:10px;font-size:.82rem;color:var(--gray)">
        <i class="fas fa-times"></i> <?= lbl('Efase filtre','Effacer','Clear filters','Limpiar') ?>
      </a>
      <?php endif; ?>
    </form>
  </aside>

  <!-- Kontni prensipal -->
  <main class="search-main">

    <!-- Bouton filtre mobil -->
    <button class="mobile-filter-btn" onclick="document.getElementById('filter-sidebar').classList.toggle('open')">
      <i class="fas fa-sliders-h"></i>
      <?= lbl('Filtre','Filtrer','Filter','Filtrar') ?>
    </button>

    <!-- Toolbar -->
    <div class="search-toolbar">
      <div class="search-info">
        <?php if ($q !== ''): ?>
          <?= lbl("Rezilta pou","Résultats pour","Results for","Resultados para") ?>
          <strong>«<?= htmlspecialchars($q) ?>»</strong> —
        <?php endif; ?>
        <strong><?= number_format($total) ?></strong>
        <?= lbl('pwodui jwenn','produits','products','productos') ?>
        <?php if ($category > 0):
          $catFound = array_filter($categories, fn($c) => (int)$c['id'] === $category);
          if ($catFound):
            $cf = array_values($catFound)[0];
        ?>
          · <?= htmlspecialchars($cf['name_'.$lang] ?? $cf['name']) ?>
        <?php endif; endif; ?>
      </div>

      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <!-- Trie -->
        <select class="sort-sel" onchange="window.location='?<?= http_build_query(array_merge($_GET, ['sort' => ''])) ?>'.replace('sort=','sort=')+this.value">
          <?php $sorts = [
            '' => lbl('Defaut','Défaut','Default','Defecto'),
            'new' => lbl('Nouvo Arive','Nouveautés','New Arrivals','Nuevos'),
            'price_asc' => lbl('Pri: Ba→Wo','Prix: Bas→Haut','Price: Low→High','Precio: Menor'),
            'price_desc' => lbl('Pri: Wo→Ba','Prix: Haut→Bas','Price: High→Low','Precio: Mayor'),
            'rating' => lbl('Meyè Nòt','Meilleures notes','Top Rated','Mejor Rating'),
            'top' => lbl('Pi Vann','Plus vendus','Best Sellers','Más Vendidos'),
          ];
          foreach ($sorts as $val => $lbl): ?>
            <option value="<?= $val ?>" <?= $sort === $val ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <!-- Pwodui grid -->
    <?php if (empty($products)): ?>
    <div class="no-results">
      <i class="fas fa-search"></i>
      <h3><?= lbl('Pa gen rezilta','Aucun résultat','No results found','Sin resultados') ?></h3>
      <p>
        <?php if ($q !== ''): ?>
          <?= lbl("Pa gen pwodui pou «$q». Eseye yon lòt mo.",
                  "Aucun produit pour «$q». Essayez un autre mot.",
                  "No products for «$q». Try different keywords.",
                  "Sin productos para «$q». Prueba otras palabras.") ?>
        <?php else: ?>
          <?= lbl('Eseye chèche yon pwodui.','Essayez une recherche.','Try searching for a product.','Intenta buscar un producto.') ?>
        <?php endif; ?>
      </p>
      <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-outline">
        <i class="fas fa-th-large"></i>
        <?= lbl('Wè tout pwodui','Voir tous les produits','Browse all products','Ver todos') ?>
      </a>
    </div>
    <?php else: ?>
    <div class="product-grid">
      <?php foreach ($products as $pr):
        $imgs   = json_decode($pr['images'] ?? '[]', true);
        $imgSrc = !empty($imgs[0])
          ? (str_starts_with($imgs[0], 'http') ? htmlspecialchars($imgs[0]) : SITE_URL.'/uploads/'.htmlspecialchars($imgs[0]))
          : SITE_URL.'/img/module_table_top.png';
        $titleKey = 't_'.$lang;
        $title    = htmlspecialchars($pr[$titleKey] ?? $pr['title'] ?? '');
        $detailUrl = SITE_URL.'/product.php?id='.$pr['id'];
        $rating   = round(floatval($pr['avg_rating'] ?? $pr['rating'] ?? 0));
        $numRev   = intval($pr['num_reviews'] ?? $pr['reviews_count'] ?? 0);
        $stars    = str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
      ?>
      <div class="prod-card">
        <a href="<?= $detailUrl ?>" style="text-decoration:none;color:inherit;display:block">
          <div class="prod-img-wrap">
            <img src="<?= $imgSrc ?>" alt="<?= $title ?>" loading="lazy">
            <?php if (!empty($pr['is_flash_sale'])): ?>
              <span class="flash-badge">⚡ Flash</span>
            <?php endif; ?>
            <button class="wishlist-btn-overlay"
                    onclick="event.preventDefault();event.stopPropagation();toggleWishlist('<?= $pr['id'] ?>',this)"
                    title="Favorite">
              <i class="fas fa-heart"></i>
            </button>
          </div>
          <div class="prod-info">
            <?php if (!empty($pr['store_name'])): ?>
              <span class="prod-store"><?= htmlspecialchars($pr['store_name']) ?></span>
            <?php endif; ?>
            <span class="prod-title"><?= $title ?></span>
            <div class="prod-rating">
              <span><?= $stars ?></span>
              <?php if ($numRev > 0): ?>
                <span style="color:var(--gray);font-size:.68rem">(<?= $numRev ?>)</span>
              <?php endif; ?>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:auto;padding-top:4px">
              <span class="prod-price">HTG <?= number_format($pr['price'], 2) ?></span>
              <?php if (!empty($pr['compare_price']) && $pr['compare_price'] > $pr['price']): ?>
                <span class="prod-compare">HTG <?= number_format($pr['compare_price'], 2) ?></span>
              <?php endif; ?>
            </div>
          </div>
        </a>
        <div style="padding:0 12px 12px">
          <form method="POST" action="<?= SITE_URL ?>/backend/api/cart.php" data-cart>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="product_id" value="<?= $pr['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
            <button type="submit" class="btn btn-primary" style="width:100%;padding:8px;font-size:.78rem">
              <i class="fas fa-cart-plus"></i>
              <?= lbl('Ajoute','Ajouter','Add to Cart','Añadir') ?>
            </button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Paginasyon -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <?php if ($page > 1): ?>
        <a href="<?= pageUrl($page - 1) ?>">‹</a>
      <?php else: ?>
        <span class="disabled">‹</span>
      <?php endif; ?>
      <?php
        $start = max(1, $page - 2);
        $end   = min($totalPages, $page + 2);
        if ($start > 1) { echo '<a href="'.pageUrl(1).'">1</a>'; if ($start > 2) echo '<span>…</span>'; }
        for ($i = $start; $i <= $end; $i++):
      ?>
        <?php if ($i === $page): ?>
          <span class="current"><?= $i ?></span>
        <?php else: ?>
          <a href="<?= pageUrl($i) ?>"><?= $i ?></a>
        <?php endif; ?>
      <?php endfor;
        if ($end < $totalPages) { if ($end < $totalPages - 1) echo '<span>…</span>'; echo '<a href="'.pageUrl($totalPages).'">'.$totalPages.'</a>'; }
      ?>
      <?php if ($page < $totalPages): ?>
        <a href="<?= pageUrl($page + 1) ?>">›</a>
      <?php else: ?>
        <span class="disabled">›</span>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>

  </main>
</div>

<script>
// Otokompletman rechèch
(function(){
  const inp = document.getElementById('search-big-input');
  const box = document.getElementById('search-suggest');
  if (!inp || !box) return;
  let timer;
  inp.addEventListener('input', function(){
    clearTimeout(timer);
    const val = this.value.trim();
    if (val.length < 2) { box.style.display='none'; return; }
    timer = setTimeout(() => {
      fetch('<?= SITE_URL ?>/frontend/pages/search.php?suggest=1&suggest=' + encodeURIComponent(val))
        .then(r => r.json()).then(items => {
          if (!items.length) { box.style.display='none'; return; }
          box.innerHTML = items.map(it =>
            `<div class="suggest-item" onclick="inp.value='${it.title.replace(/'/g,"\\'")}';document.getElementById('search-form').submit()">
              <i class="fas fa-search"></i>${it.title}
            </div>`
          ).join('');
          box.style.display = 'block';
        }).catch(() => { box.style.display='none'; });
    }, 280);
  });
  document.addEventListener('click', e => { if (!box.contains(e.target) && e.target !== inp) box.style.display='none'; });
})();
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>