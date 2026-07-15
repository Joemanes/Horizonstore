<?php
// ============================================================
// CHEMEN: horizonstore/products.php  (RANPLASE)
// ============================================================
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/cache/cache.php';

// Cache paj la 5 minit pou vizitè ki pa konekte
$_cacheKey = 'products_' . ($_SESSION['lang'] ?? 'ht')
           . '_cat' . intval($_GET['category'] ?? 0)
           . '_sort' . preg_replace('/[^a-z_]/', '', $_GET['sort'] ?? '')
           . '_p'   . intval($_GET['page'] ?? 1)
           . '_fl'  . (!empty($_GET['flash']) ? '1' : '0');
cache_start($_cacheKey);

$db = getDB();
$lang = $_SESSION['lang'] ?? 'ht';

// ── Paramèt filtre/rechèch ──
$search   = trim($_GET['q'] ?? $_GET['search'] ?? '');
$category = intval($_GET['category'] ?? 0);
$flash    = !empty($_GET['flash']);
$sort     = $_GET['sort'] ?? '';
$page     = max(1, intval($_GET['page'] ?? 1));
$perPage  = 24;
$offset   = ($page - 1) * $perPage;

// ── Kategori pou filtre ──
$categories = [];
try {
    $categories = $db->query("SELECT id, name, name_ht, name_en, name_fr, name_es, icon FROM categories ORDER BY name ASC")->fetchAll();
} catch (Exception $e) {}

// ── Bati kèt SQL ──
$where  = ["p.is_active = 1", "p.admin_blocked = 0", "p.stock > 0"];
$params = [];

if ($search !== '') {
    $searchClauses = ["p.title LIKE ?", "p.title_ht LIKE ?", "p.title_en LIKE ?", "p.title_fr LIKE ?", "p.title_es LIKE ?",
                       "p.description LIKE ?", "p.desc_ht LIKE ?", "p.desc_en LIKE ?", "p.desc_fr LIKE ?", "p.desc_es LIKE ?"];
    $needle = "%$search%";
    $params = array_merge($params, array_fill(0, 10, $needle));

    // Rechèch miltileng: si tèm nan matche non yon kategori (nan nenpòt lang),
    // enkli tou tout pwodui nan kategori sa a — konsa "soulye" (ht) jwenn
    // pwodui ki gen tit "Soulier" (fr) menm si mo yo diferan nèt.
    $matchingCatIds = getMatchingCategoryIds($db, $search);
    if (!empty($matchingCatIds)) {
        $placeholders    = implode(',', array_fill(0, count($matchingCatIds), '?'));
        $searchClauses[] = "p.category_id IN ($placeholders)";
        $params          = array_merge($params, $matchingCatIds);
    }

    $where[] = '(' . implode(' OR ', $searchClauses) . ')';
}
if ($category > 0) {
    $where[]  = "p.category_id = ?";
    $params[] = $category;
}
if ($flash) {
    $where[]  = "p.is_flash_sale = 1";
    $where[]  = "(p.flash_sale_end IS NULL OR p.flash_sale_end > NOW())";
}

$whereSQL = implode(' AND ', $where);

// Lòd
$orderSQL = match($sort) {
    'new'        => "p.created_at DESC",
    'price_asc'  => "p.price ASC",
    'price_desc' => "p.price DESC",
    'rating'     => "COALESCE(p.avg_rating, p.rating, 0) DESC",
    'top'        => "COALESCE(p.sales_count, 0) DESC",
    default      => "p.created_at DESC",
};

// Konte total
$total = 0;
try {
    $cStmt = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereSQL");
    $cStmt->execute($params);
    $total = (int)$cStmt->fetchColumn();
} catch (Exception $e) {}

$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);

// Chaje pwodui
$products = [];
try {
    $stmt = $db->prepare("
        SELECT p.id, p.title, p.title_ht, p.title_en, p.title_fr, p.title_es, p.price, p.compare_price, p.images, p.is_flash_sale, COALESCE(p.avg_rating, p.rating, 0) AS avg_rating, COALESCE(p.num_reviews, p.reviews_count, 0) AS num_reviews, COALESCE(p.reviews_count, p.num_reviews, 0) AS reviews_count, p.seller_id, p.category_id, COALESCE(p.sales_count, 0) AS sales_count, s.store_name, c.name AS cat_name, c.icon AS cat_icon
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

// ── Tit paj ──
if ($search !== '') {
    $pageTitle = match($lang) {
        'fr' => "Résultats pour « $search » — HorizonStore",
        'en' => "Results for \"$search\" — HorizonStore",
        'es' => "Resultados de \"$search\" — HorizonStore",
        default => "Rezilta pou « $search » — HorizonStore",
    };
} elseif ($flash) {
    $pageTitle = "⚡ Flash Sale — HorizonStore";
} else {
    $pageTitle = match($lang) {
        'fr' => "Tous les Produits — HorizonStore",
        'en' => "All Products — HorizonStore",
        'es' => "Todos los Productos — HorizonStore",
        default => "Tout Pwodui — HorizonStore",
    };
}

function lbl($ht, $fr, $en, $es) {
    global $lang;
    return match($lang) { 'fr' => $fr, 'en' => $en, 'es' => $es, default => $ht };
}

// ── Bati URL pou paginasyon ──
function pageUrl(int $p): string {
    $q = $_GET;
    $q['page'] = $p;
    return '?' . http_build_query($q);
}
?>
<?php require_once __DIR__ . '/../../frontend/components/header.php'; ?>

<style>
/* ── Page layout ── */
.shop-wrapper {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px 16px 60px;
    display: grid;
    grid-template-columns: 240px 1fr;
    gap: 24px;
    align-items: start;
}
@media(max-width:768px) {
    .shop-wrapper { grid-template-columns: 1fr; }
    .shop-sidebar { display: none; }
    .shop-sidebar.open { display: block; }
}

/* ── Sidebar ── */
.shop-sidebar {
    background: var(--dark-2);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    position: sticky;
    top: 80px;
}
.sidebar-title {
    font-size: .8rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .08em;
    color: var(--gray);
    margin-bottom: 12px;
}
.cat-list { list-style: none; padding: 0; margin: 0; }
.cat-list a {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    border-radius: 8px;
    color: var(--text);
    text-decoration: none;
    font-size: .88rem;
    transition: background .15s;
}
.cat-list a:hover, .cat-list a.active {
    background: var(--primary);
    color: #fff;
}

/* ── Main area ── */
.shop-main {}
.shop-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}
.shop-count {
    font-size: .88rem;
    color: var(--gray);
}
.sort-select {
    background: var(--dark-2);
    border: 1px solid var(--border);
    color: var(--text);
    padding: 7px 14px;
    border-radius: 8px;
    font-size: .85rem;
    cursor: pointer;
}

/* ── Product grid ── */
.products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 16px;
}
@media(max-width:480px) {
    .products-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
}

.prod-card {
    background: var(--dark-2);
    border: 1px solid var(--border);
    border-radius: 12px;
    overflow: hidden;
    transition: transform .2s, border-color .2s;
    display: flex;
    flex-direction: column;
    text-decoration: none;
    color: var(--text);
    cursor: pointer;
}
.prod-card:hover {
    transform: translateY(-4px);
    border-color: var(--border-lt);
}
.wishlist-btn-overlay {
    position: absolute;
    top: 8px; right: 8px;
    background: rgba(0,0,0,.5);
    border: none;
    color: rgba(255,255,255,.7);
    width: 34px; height: 34px;
    border-radius: 50%;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    font-size: .85rem;
    transition: all .2s;
    backdrop-filter: blur(4px);
    z-index: 2;
}
.wishlist-btn-overlay:hover,
.wishlist-btn-overlay.active {
    background: rgba(220,50,50,.85);
    color: #fff;
}
.prod-img-wrap {
    position: relative;
    aspect-ratio: 1;
    background: var(--dark-3, #111);
    overflow: hidden;
}
.prod-img-wrap img {
    width: 100%; height: 100%;
    object-fit: cover;
    transition: transform .3s;
}
.prod-card:hover .prod-img-wrap img { transform: scale(1.05); }
.flash-badge {
    position: absolute;
    top: 8px; left: 8px;
    background: #ff4d00;
    color: #fff;
    font-size: .68rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 20px;
}
.prod-info { padding: 12px; flex: 1; display: flex; flex-direction: column; gap: 4px; }
.prod-store { font-size: .7rem; color: var(--gray); }
.prod-title {
    font-size: .85rem;
    font-weight: 600;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.35;
}
.prod-price { font-size: .95rem; font-weight: 700; color: #1d6de5; margin-top: auto; padding-top: 6px; }
.prod-compare {
    font-size: .75rem;
    color: var(--gray);
    text-decoration: line-through;
}
.prod-rating { font-size: .72rem; color: #f5c518; }

/* ── No results ── */
.no-results {
    text-align: center;
    padding: 80px 20px;
    color: var(--gray);
    grid-column: 1/-1;
}
.no-results .icon { font-size: 3rem; margin-bottom: 12px; }

/* ── Pagination ── */
.pagination {
    display: flex;
    justify-content: center;
    gap: 6px;
    margin-top: 36px;
    flex-wrap: wrap;
}
.pagination a, .pagination span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    height: 38px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--border);
    color: var(--text);
    text-decoration: none;
    font-size: .88rem;
    background: var(--dark-2);
    transition: background .15s;
}
.pagination a:hover { background: var(--border); }
.pagination .current { background: var(--primary); border-color: var(--primary); color: #fff; font-weight: 700; }
.pagination .disabled { opacity: .4; pointer-events: none; }

/* Mobile filter toggle */
.filter-toggle {
    display: none;
    align-items: center;
    gap: 6px;
    background: var(--dark-2);
    border: 1px solid var(--border);
    color: var(--text);
    padding: 8px 14px;
    border-radius: 8px;
    font-size: .85rem;
    cursor: pointer;
}
@media(max-width:768px) { .filter-toggle { display: flex; } }
</style>

<!-- Breadcrumb -->
<div style="max-width:1400px;margin:0 auto;padding:12px 16px 0;font-size:.82rem;color:var(--gray)">
    <a href="<?= SITE_URL ?>" style="color:var(--gray);text-decoration:none"><?= lbl('Dakèy','Accueil','Home','Inicio') ?></a>
    <span> › </span>
    <span style="color:var(--text)"><?= lbl('Boutik','Boutique','Shop','Tienda') ?></span>
    <?php if ($search): ?>
        <span> › </span>
        <span style="color:var(--text)">"<?= htmlspecialchars($search) ?>"</span>
    <?php elseif ($flash): ?>
        <span> › </span>
        <span style="color:#ff4d00">⚡ Flash Sale</span>
    <?php elseif ($category > 0):
        $activeCat = array_filter($categories, fn($c) => $c['id'] == $category);
        $activeCat = reset($activeCat);
        if ($activeCat): ?>
            <span> › </span>
            <span style="color:var(--text)"><?= htmlspecialchars($activeCat['icon'] . ' ' . ($activeCat['name_' . $lang] ?: $activeCat['name'])) ?></span>
        <?php endif;
    endif; ?>
</div>

<div class="shop-wrapper">
    <!-- ── Sidebar ── -->
    <aside class="shop-sidebar" id="shopSidebar">
        <p class="sidebar-title"><?= lbl('Kategori','Catégories','Categories','Categorías') ?></p>
        <ul class="cat-list">
            <li>
                <a href="<?= SITE_URL ?>/frontend/pages/products.php<?= $flash ? '?flash=1' : '' ?>"
                   class="<?= ($category === 0 && !$flash) ? 'active' : '' ?>">
                    🛍️ <?= lbl('Tout','Tout','All','Todo') ?>
                    <span style="margin-left:auto;font-size:.75rem;color:var(--gray)"><?= $total ?></span>
                </a>
            </li>
            <?php foreach ($categories as $cat):
                $catName = $cat['name_' . $lang] ?: $cat['name'];
                $catUrl  = SITE_URL . '/frontend/pages/products.php?category=' . $cat['id'] . ($flash ? '&flash=1' : '') . ($search !== '' ? '&q=' . urlencode($search) : '');
            ?>
            <li>
                <a href="<?= $catUrl ?>" class="<?= ($category === $cat['id']) ? 'active' : '' ?>">
                    <?= htmlspecialchars($cat['icon'] . ' ' . $catName) ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>

        <hr style="border:none;border-top:1px solid var(--border);margin:16px 0">
        <p class="sidebar-title">Promo</p>
        <ul class="cat-list">
            <li>
                <a href="<?= SITE_URL ?>/frontend/pages/products.php?flash=1" class="<?= $flash ? 'active' : '' ?>" style="color:#ff6b35;font-weight:700">
                    ⚡ Flash Sale
                </a>
            </li>
        </ul>
    </aside>

    <!-- ── Main ── -->
    <main class="shop-main">
        <!-- Toolbar -->
        <div class="shop-toolbar">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <button class="filter-toggle" onclick="document.getElementById('shopSidebar').classList.toggle('open')">
                    ☰ <?= lbl('Filtre','Filtres','Filters','Filtros') ?>
                </button>
                <span class="shop-count">
                    <?php if ($search !== ''): ?>
                        <?= lbl("Rezilta pou","Résultats pour","Results for","Resultados de") ?>
                        "<strong><?= htmlspecialchars($search) ?></strong>" —
                    <?php endif; ?>
                    <strong><?= number_format($total) ?></strong>
                    <?= lbl('pwodui','produits','products','productos') ?>
                </span>
            </div>
            <form method="GET" action="<?= SITE_URL ?>/frontend/pages/products.php" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <?php if ($category): ?><input type="hidden" name="category" value="<?= $category ?>"><?php endif; ?>
                <?php if ($flash): ?><input type="hidden" name="flash" value="1"><?php endif; ?>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>"
                       placeholder="<?= lbl('Rechèch...','Rechercher...','Search...','Buscar...') ?>"
                       style="background:var(--dark-2);border:1px solid var(--border);color:var(--text);padding:7px 14px;border-radius:8px;font-size:.85rem;width:180px">
                <select name="sort" class="sort-select" onchange="this.form.submit()">
                    <option value="" <?= $sort==='' ? 'selected' : '' ?>><?= lbl('Pa defo','Par défaut','Default','Por defecto') ?></option>
                    <option value="new"        <?= $sort==='new' ? 'selected' : '' ?>><?= lbl('Nouvo','Nouveaux','New Arrivals','Nuevos') ?></option>
                    <option value="price_asc"  <?= $sort==='price_asc' ? 'selected' : '' ?>><?= lbl('Pri: Ba → Wo','Prix: Bas → Haut','Price: Low → High','Precio: Bajo → Alto') ?></option>
                    <option value="price_desc" <?= $sort==='price_desc' ? 'selected' : '' ?>><?= lbl('Pri: Wo → Ba','Prix: Haut → Bas','Price: High → Low','Precio: Alto → Bajo') ?></option>
                    <option value="rating"     <?= $sort==='rating' ? 'selected' : '' ?>><?= lbl('Pi bon evalyasyon','Mieux notés','Best Rated','Mejor valorado') ?></option>
                    <option value="top"        <?= $sort==='top' ? 'selected' : '' ?>><?= lbl('Pi vann','Meilleures ventes','Best Sellers','Más vendidos') ?></option>
                </select>
                <button type="submit" style="background:var(--primary);color:#fff;border:none;padding:7px 16px;border-radius:8px;cursor:pointer;font-size:.85rem">
                    <?= lbl('Chèche','Rechercher','Search','Buscar') ?>
                </button>
            </form>
        </div>

        <!-- Product grid -->
        <div class="products-grid">
            <?php if (empty($products)): ?>
                <div class="no-results">
                    <div class="icon">🔍</div>
                    <p style="font-size:1.1rem;font-weight:600"><?= lbl('Pa gen pwodui','Aucun produit trouvé','No products found','No se encontraron productos') ?></p>
                    <p style="margin-top:8px"><?= lbl('Eseye yon lòt rechèch','Essayez une autre recherche','Try a different search','Prueba con otra búsqueda') ?></p>
                    <a href="<?= SITE_URL ?>/frontend/pages/products.php" style="display:inline-block;margin-top:16px;background:var(--primary);color:#fff;padding:10px 24px;border-radius:8px;text-decoration:none">
                        <?= lbl('Wè tout pwodui','Voir tous les produits','See all products','Ver todos los productos') ?>
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($products as $pr):
                    $imgs      = json_decode($pr['images'] ?? '[]', true);
                    $imgSrc    = !empty($imgs[0])
                        ? (strpos($imgs[0], 'http') === 0 ? htmlspecialchars($imgs[0]) : SITE_URL . '/uploads/' . htmlspecialchars($imgs[0]))
                        : (SITE_URL . '/assets/no-image.png');
                    $titleKey  = 'title_' . $lang;
                    $title     = htmlspecialchars($pr[$titleKey] ?? $pr['title']);
                    $detailUrl = SITE_URL . '/frontend/pages/product.php?id=' . $pr['id'];
                ?>
                <div class="prod-card">
                    <a href="<?= $detailUrl ?>" style="text-decoration:none;color:inherit;display:block">
                    <div class="prod-img-wrap">
                        <img src="<?= $imgSrc ?>" alt="<?= $title ?>" loading="lazy">
                        <?php if ($pr['is_flash_sale']): ?>
                            <span class="flash-badge">⚡ Flash</span>
                        <?php endif; ?>
                        <!-- Bouton Wishlist -->
                        <button class="wishlist-btn-overlay" onclick="event.preventDefault();event.stopPropagation();toggleWishlist('<?= $pr['id'] ?>',this)" title="Favorite">
                            <i class="fas fa-heart"></i>
                        </button>
                    </div>
                    <div class="prod-info">
                        <?php if (!empty($pr['store_name'])): ?>
                        <span class="prod-store"><?= htmlspecialchars($pr['store_name']) ?></span>
                        <?php endif; ?>
                        <span class="prod-title"><?= $title ?></span>

                        <!-- Stars -->
                        <?php
                        $rating = round(floatval($pr['avg_rating'] ?? $pr['rating'] ?? 0));
                        $reviews = intval($pr['num_reviews'] ?? $pr['reviews_count'] ?? 0);
                        $stars = str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
                        ?>
                        <div class="prod-rating">
                            <span><?= $stars ?></span>
                            <?php if ($reviews > 0): ?>
                            <span style="color:var(--gray);font-size:.68rem">(<?= $reviews ?>)</span>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:auto;padding-top:4px">
                            <span class="prod-price" data-htg="<?= $pr['price'] ?>">HTG <?= number_format($pr['price'], 2) ?></span>
                            <?php if (!empty($pr['compare_price']) && $pr['compare_price'] > $pr['price']): ?>
                                <span class="prod-compare" data-htg="<?= $pr['compare_price'] ?>">HTG <?= number_format($pr['compare_price'], 2) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    </a>
                    <!-- Bouton Ajoute au Panier -->
                    <div style="padding:0 12px 12px">
                        <form method="POST" action="<?= SITE_URL ?>/backend/api/cart.php" data-cart>
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="product_id" value="<?= $pr['id'] ?>">
                            <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
                            <button type="submit" class="btn btn-primary" style="width:100%;padding:8px;font-size:.78rem">
                                <i class="fas fa-cart-plus"></i>
                                <?= lbl('Ajoute', 'Ajouter', 'Add to Cart', 'Añadir') ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Pagination -->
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
            if ($start > 1) { echo '<a href="' . pageUrl(1) . '">1</a>'; if ($start > 2) echo '<span>…</span>'; }
            for ($i = $start; $i <= $end; $i++): ?>
                <?php if ($i === $page): ?>
                    <span class="current"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= pageUrl($i) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor;
            if ($end < $totalPages) { if ($end < $totalPages - 1) echo '<span>…</span>'; echo '<a href="' . pageUrl($totalPages) . '">' . $totalPages . '</a>'; }
            ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= pageUrl($page + 1) ?>">›</a>
            <?php else: ?>
                <span class="disabled">›</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
</div>

<script>
window._csrf = '<?= csrfToken() ?>';
</script>
<?php
require_once __DIR__ . '/../../frontend/components/footer.php';
if (isset($_cacheKey)) cache_end($_cacheKey);
?>