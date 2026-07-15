<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';

// ── Soumèt Review ───────────────────────────────────────────
$reviewFlash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    $rid   = trim($_GET['id'] ?? trim($_POST['product_id'] ?? ''));
    if (!isLoggedIn()) {
        $reviewFlash = 'error:' . t('login_required');
    } else {
        $cu    = currentUser();
        $uid   = $cu['id'];
        $rat   = intval($_POST['rating'] ?? 0);
        $comm  = trim($_POST['comment'] ?? '');
        $db2   = getDB();

        if ($rat < 1 || $rat > 5) {
            $reviewFlash = 'error:' . 'Chwazi yon nòt ant 1 ak 5.';
        } else {
            // Verifye kliyan an achte pwodui sa
            $bought = $db2->prepare("
                SELECT oi.id FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE o.user_id=? AND oi.product_id=? AND o.status='DELIVERED'
                LIMIT 1
            ");
            $bought->execute([$uid, $rid]);
            $boughtRow = $bought->fetch();

            // Verifye si deja kite yon review
            $already = $db2->prepare("SELECT id FROM reviews WHERE user_id=? AND product_id=?");
            $already->execute([$uid, $rid]);

            if (!$boughtRow) {
                $reviewFlash = 'error:Ou dwe achte epi resevwa pwodui sa pou kite yon evalyasyon.';
            } elseif ($already->fetch()) {
                $reviewFlash = 'error:Ou deja kite yon evalyasyon pou pwodui sa.';
            } else {
                try {
                    $reviewId = uuid();
                    $db2->prepare("INSERT INTO reviews (id, user_id, product_id, order_id, rating, comment, status, verified)
                                   VALUES (?, ?, ?, ?, ?, ?, 'PENDING', 1)")
                        ->execute([$reviewId, $uid, $rid, $boughtRow['id'], $rat, $comm]);
                    awardLoyaltyPoints($uid, 1, '⭐ Evalyasyon pwodwi', 'review_' . $reviewId);
                    $reviewFlash = 'ok:Evalyasyon ou soumèt! Lap afiche aprè verifikasyon admin.';
                } catch (\Exception $e) {
                    $reviewFlash = 'error:Erè — eseye ankò.';
                }
            }
        }
    }
    header("Location: product.php?id=" . urlencode($_GET['id'] ?? '') . "&rfsh=1#reviews");
    exit;
}

$id = trim($_GET['id'] ?? '');
if (!$id) { header('Location: ' . SITE_URL . '/index.php'); exit; }

$db = getDB();
$stmt = $db->prepare("
    SELECT p.*, c.name AS cat_name, c.name_ht AS cat_name_ht, c.name_en AS cat_name_en, c.name_fr AS cat_name_fr, c.name_es AS cat_name_es, c.icon AS cat_icon,
           s.store_name, s.store_logo, s.id AS sid,
           u.name AS seller_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN sellers s ON s.id = p.seller_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE p.id = ? AND p.is_active = 1 AND p.admin_blocked = 0
");
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) { header('Location: ' . SITE_URL . '/index.php'); exit; }

$db->prepare("UPDATE products SET views = views + 1 WHERE id = ?")->execute([$id]);

$pageTitle = htmlspecialchars(getProductTitle($p)) . ' — HorizonStore';
$imgs = json_decode($p['images'] ?? '[]', true);

// ── Variants ──
// Chak liy = 1 kombinèzon: (color, size, color_image, price, stock)
$allVariants   = [];   // tout liy brut — pase nan JS kòm JSON
$variantColors = [];   // koulè inik pou afiche bouton
$variantSizes  = [];   // size inik pou afiche bouton (yo filtre pa JS selon koulè chwazi)

try {
    $vStmt = $db->prepare("SELECT * FROM product_variants WHERE product_id = ? ORDER BY id");
    $vStmt->execute([$id]);
    foreach ($vStmt->fetchAll() as $v) {
        $vColor = trim($v['color'] ?? '');
        $vSize  = trim($v['size']  ?? '');

        // Kolekte tout varyant brut
        $allVariants[] = [
            'color'       => $vColor,
            'size'        => $vSize,
            'color_image' => trim($v['color_image'] ?? ''),
            'price'       => floatval($v['price'] ?? 0),
            'stock'       => intval($v['stock'] ?? 0),
        ];

        // Koulè inik (pou bouton)
        if ($vColor !== '' && !in_array($vColor, array_column($variantColors, 'value'))) {
            $variantColors[] = [
                'value'       => $vColor,
                'label'       => $vColor,
                'hex'         => '', // ap ranpli apre
                'color_image' => trim($v['color_image'] ?? ''),
            ];
        }

        // Size inik (pou bouton — yo tout afiche, JS filtre yo)
        if ($vSize !== '' && !in_array($vSize, array_column($variantSizes, 'value'))) {
            $variantSizes[] = ['value' => $vSize];
        }
    }
} catch (Exception $e) { /* tablo pa egziste encore */ }

// ── Map non koulè → kòd hex (menm ak JS nan dashboard) ──
$colorHexMap = [
    'Nwa'=>'#111111','Blan'=>'#f5f5f0','Wouj'=>'#e05252','Ble'=>'#4a90d9',
    'Vèt'=>'#4caf7d','Lò'=>'#c9a84c','Woz'=>'#e8799c','Gri'=>'#6b7280',
    'Mawon'=>'#7c4f2a','Jòn'=>'#e8c730','Violèt'=>'#7c3aed','Oraj'=>'#e07020',
    'Bèj'=>'#d4b896','Marin'=>'#1e3a5f','Tirkwaz'=>'#0ea5e9','Ajan'=>'#94a3b8',
    'Inox'=>'#cbd5e1','Transparann'=>'rgba(200,200,200,.3)',
    'Chenn'=>'#b45309','Nwa Mat'=>'#1a1a1a','Krem'=>'#f0e6d3',
    'Wouj Fonse'=>'#991b1b','Ble Klè'=>'#bfdbfe','Vèt Klè'=>'#bbf7d0',
    // Aliases angle/fransè
    'Black'=>'#111111','White'=>'#f5f5f0','Red'=>'#e05252','Blue'=>'#4a90d9',
    'Green'=>'#4caf7d','Gold'=>'#c9a84c','Pink'=>'#e8799c','Grey'=>'#6b7280',
    'Gray'=>'#6b7280','Brown'=>'#7c4f2a','Yellow'=>'#e8c730','Purple'=>'#7c3aed',
    'Orange'=>'#e07020','Beige'=>'#d4b896','Navy'=>'#1e3a5f','Silver'=>'#94a3b8',
    'Noir'=>'#111111','Blanc'=>'#f5f5f0','Rouge'=>'#e05252','Bleu'=>'#4a90d9',
    'Vert'=>'#4caf7d','Rose'=>'#e8799c','Gris'=>'#6b7280','Marron'=>'#7c4f2a',
    'Jaune'=>'#e8c730','Violet'=>'#7c3aed',
];

// Enrichi $variantColors avèk hex kalkile
foreach ($variantColors as &$vc) {
    $colorName   = $vc['value'] ?? '';
    $vc['hex']   = $colorHexMap[$colorName] ?? '#888888';
    $vc['label'] = $colorName;
}
unset($vc);

$inWishlist = false;
$isSeller   = false;
if (isLoggedIn()) {
    $wchk = $db->prepare("SELECT id FROM wishlist WHERE user_id=? AND product_id=?");
    $wchk->execute([currentUser()['id'], $id]);
    $inWishlist = (bool)$wchk->fetch();
    $isSeller   = currentUser()['role'] === 'SELLER';
}

$revStmt = $db->prepare("
    SELECT r.*, u.name AS reviewer_name FROM reviews r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.product_id = ? AND r.status = 'APPROVED' ORDER BY r.created_at DESC LIMIT 20
");
$revStmt->execute([$id]);
$reviews = $revStmt->fetchAll();

// ── Spésifikasyon Teknik ──
$productSpecs = [];
try {
    $spStmt = $db->prepare("SELECT spec_key, spec_value FROM product_specifications WHERE product_id = ? ORDER BY sort_order ASC");
    $spStmt->execute([$id]);
    $productSpecs = $spStmt->fetchAll();
} catch (Exception $e) { /* tablo pa kreye ankò */ }

$similar = $db->prepare("
    SELECT id, title, title_ht, title_en, title_fr, title_es, price, images, rating FROM products
    WHERE category_id = ? AND id != ? AND is_active = 1 AND admin_blocked = 0 AND stock > 0
    ORDER BY RAND() LIMIT 4
");
$similar->execute([$p['category_id'], $id]);
$similarProducts = $similar->fetchAll();

$lang = currentLang();
function lbl($ht,$fr,$en,$es) { global $lang; return match($lang){'fr'=>$fr,'en'=>$en,'es'=>$es,default=>$ht}; }

include __DIR__ . '/../../frontend/components/header.php';
?>

<div style="max-width:1160px;margin:36px auto;padding:0 20px">

  <!-- Breadcrumb -->
  <div style="font-size:.78rem;color:var(--gray);margin-bottom:24px;display:flex;align-items:center;gap:6px;flex-wrap:wrap">
    <a href="<?=SITE_URL?>" style="color:var(--gray);text-decoration:none"><?php echo lbl('Dakèy','Accueil','Home','Inicio') ?></a>
    <span>›</span><a href="<?=SITE_URL?>/products.php" style="color:var(--gray);text-decoration:none"><?php echo lbl('Pwodui','Produits','Products','Productos') ?></a>
    <?php if($p['cat_name']): ?><span>›</span><a href="<?=SITE_URL?>/products.php?category=<?=$p['category_id']?>" style="color:var(--gray);text-decoration:none"><?php $__lang='lang_'.($_SESSION['lang']??'ht'); $__cname=$p['cat_name_'.($_SESSION['lang']??'ht')] ?: $p['cat_name']; echo htmlspecialchars($p['cat_icon'].' '.$__cname); ?></a><?php endif; ?>
    <span>›</span><span style="color:var(--gray-lt)"><?=htmlspecialchars(mb_strimwidth(getProductTitle($p),0,48,'...'))?></span>
  </div>

  <!-- ═══ GRID 2 KOLONN ═══ -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:48px;align-items:start;margin-bottom:56px">

    <!-- GALRI -->
    <div>
      <div id="main-img-wrap" style="position:relative;background:var(--dark-2);border:1.5px solid var(--border);border-radius:18px;overflow:hidden;margin-bottom:12px;cursor:zoom-in;aspect-ratio:1/1" onmousemove="zoomMove(event,this)" onmouseleave="zoomReset(this)" onclick="openLightbox()">
        <?php if($imgs): ?>
          <img id="main-img" src="<?=htmlspecialchars($imgs[0])?>" style="width:100%;height:100%;object-fit:contain;display:block;padding:16px;transition:opacity .14s,transform .3s ease" alt="<?=htmlspecialchars(getProductTitle($p))?>">
        <?php else: ?>
          <div style="width:100%;aspect-ratio:1;display:flex;align-items:center;justify-content:center;font-size:6rem">🖼️</div>
        <?php endif; ?>
        <?php if(count($imgs)>1): ?>
          <div id="img-counter" style="position:absolute;bottom:14px;right:14px;background:rgba(0,0,0,.6);color:var(--white);font-size:.72rem;font-weight:600;padding:4px 10px;border-radius:20px">1 / <?=count($imgs)?></div>
          <button onclick="event.stopPropagation();prevImg()" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:36px;height:36px;border-radius:50%;background:rgba(0,0,0,.55);border:1px solid rgba(255,255,255,.15);color:var(--white);cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;z-index:2">‹</button>
          <button onclick="event.stopPropagation();nextImg()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);width:36px;height:36px;border-radius:50%;background:rgba(0,0,0,.55);border:1px solid rgba(255,255,255,.15);color:var(--white);cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;z-index:2">›</button>
        <?php endif; ?>
      </div>
      <?php if(count($imgs)>1): ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php foreach($imgs as $i=>$img): ?>
        <div onclick="selectImg(<?=$i?>)" class="thumb-wrap" data-idx="<?=$i?>" style="width:72px;height:72px;border-radius:10px;overflow:hidden;cursor:pointer;border:2px solid <?=$i===0?'var(--gold)':'var(--border)'?>;transition:all .2s;background:var(--dark-2)">
          <img src="<?=htmlspecialchars($img)?>" style="width:100%;height:100%;object-fit:cover">
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- INFO PWODUI -->
    <div>
      <?php if($p['cat_name']): ?>
      <div style="display:inline-flex;align-items:center;gap:6px;background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.25);padding:4px 12px;border-radius:20px;font-size:.72rem;color:var(--gold);font-weight:600;text-transform:uppercase;margin-bottom:12px">
        <?php $__lang='lang_'.($_SESSION['lang']??'ht'); $__cname=$p['cat_name_'.($_SESSION['lang']??'ht')] ?: $p['cat_name']; echo htmlspecialchars($p['cat_icon'].' '.$__cname); ?>
      </div>
      <?php endif; ?>

      <h1 style="font-family:var(--font-h);font-size:1.6rem;font-weight:800;color:var(--white);line-height:1.25;margin-bottom:14px"><?=htmlspecialchars(getProductTitle($p))?></h1>

      <?php if($p['num_reviews']>0): ?>
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px">
        <div style="display:flex;gap:2px"><?php for($s=1;$s<=5;$s++): ?><span style="color:<?=$s<=round($p['rating'])?'var(--gold)':'rgba(201,168,76,.2)'?>;font-size:1rem">★</span><?php endfor; ?></div>
        <span style="font-size:.84rem;color:var(--gold);font-weight:700"><?=number_format($p['rating'],1)?></span>
        <span style="font-size:.82rem;color:var(--gray)">(<?=$p['num_reviews']?> <?php echo lbl('evalyasyon','avis','reviews','reseñas') ?>)</span>
        <?php if($p['views']>0): ?><span style="margin-left:auto;font-size:.75rem;color:var(--gray)">👁 <?=number_format($p['views'])?></span><?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Pri -->
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:18px 20px;margin-bottom:20px">
        <div style="display:flex;align-items:baseline;gap:12px;flex-wrap:wrap">
          <span class="variant-price" data-htg="<?= floatval($p['price']) ?>" style="font-size:2.1rem;font-weight:800;color:#1d6de5;font-family:var(--font-h)">HTG <?=number_format($p['price'],2)?></span>
          <?php if($p['compare_price']>$p['price']): ?>
          <span style="font-size:1rem;color:var(--gray);text-decoration:line-through">HTG <?=number_format($p['compare_price'],2)?></span>
          <span style="background:rgba(228,74,74,.15);color:var(--danger);font-size:.8rem;font-weight:700;padding:4px 10px;border-radius:20px">-<?=round((1-$p['price']/$p['compare_price'])*100)?>%</span>
          <?php endif; ?>
        </div>
        <?php if($p['compare_price']>$p['price']): ?>
        <div style="font-size:.78rem;color:var(--success);margin-top:6px;font-weight:600">💰 <?php echo lbl('Ou ekonomize','Vous économisez','You save','Ahorras') ?> HTG <?=number_format($p['compare_price']-$p['price'],2)?></div>
        <?php endif; ?>
      </div>

      <!-- Stock -->
      <div class="variant-stock" style="display:flex;align-items:center;gap:8px;margin-bottom:18px">
        <?php if($p['stock']>10): ?>
          <span style="width:8px;height:8px;border-radius:50%;background:var(--success);display:inline-block"></span>
          <span style="color:var(--success);font-size:.87rem;font-weight:600"><?php echo lbl('An stock','En stock','In stock','En stock') ?> — <?=$p['stock']?> <?php echo lbl('inite','unités','units','unidades') ?></span>
        <?php elseif($p['stock']>0): ?>
          <span style="width:8px;height:8px;border-radius:50%;background:#e09520;display:inline-block"></span>
          <span style="color:#e09520;font-size:.87rem;font-weight:600">⚠️ <?php echo lbl('Sèlman','Plus que','Only','Solo') ?> <?=$p['stock']?> <?php echo lbl('rete!','restants!','left!','disponibles!') ?></span>
        <?php else: ?>
          <span style="width:8px;height:8px;border-radius:50%;background:var(--danger);display:inline-block"></span>
          <span style="color:var(--danger);font-size:.87rem;font-weight:600">❌ <?php echo lbl('Epize','Rupture de stock','Out of stock','Agotado') ?></span>
        <?php endif; ?>
      </div>

      <?php if($p['stock']>0): ?>

      <!-- ═══ KOULÈ SELECTOR ═══ -->
      <?php $allColors = $variantColors; // Sèlman variants vandè antre manyèlman ?>
      <?php if(!empty($allColors)): ?>
      <div style="margin-bottom:22px">
        <div style="font-size:.8rem;color:var(--gray);margin-bottom:10px;font-weight:600;text-transform:uppercase;letter-spacing:.06em">
          🎨 <?php echo lbl('Koulè','Couleur','Color','Color') ?>:
          <span id="selected-color-label" style="color:var(--gold);font-weight:700;margin-left:4px;text-transform:none;font-size:.88rem"></span>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap" id="color-selector">
          <?php foreach($allColors as $c):
            $hex   = $c['hex'] ?? $c['hex_color'] ?? '#888';
            $label = $c['label'] ?? $c['value'] ?? '';
            // Kalkile si koulè a klè pou ka mete tèks nwa
            $isDark = true; // defaut tèks blan
          ?>
          <button type="button"
            onclick="selectColor(this,'<?=htmlspecialchars($label,ENT_QUOTES)?>')"
            data-color="<?=htmlspecialchars($label,ENT_QUOTES)?>"
            data-hex="<?=htmlspecialchars($hex,ENT_QUOTES)?>"
            data-img="<?=htmlspecialchars($c['color_image'] ?? '',ENT_QUOTES)?>"
            title="<?=htmlspecialchars($label,ENT_QUOTES)?>"
            style="display:inline-flex;align-items:center;gap:7px;padding:7px 13px 7px 8px;border-radius:30px;background:var(--dark-3);border:2px solid var(--border-lt);cursor:pointer;transition:all .2s;font-family:var(--font-b);font-size:.82rem;font-weight:700;color:var(--gray-lt);white-space:nowrap;flex-shrink:0"
            onmouseover="if(!this.classList.contains('sel-color')){this.style.borderColor='var(--gold)';this.style.color='var(--gold)'}"
            onmouseout="if(!this.classList.contains('sel-color')){this.style.borderColor='var(--border-lt)';this.style.color='var(--gray-lt)'}">
            <!-- Swatch wonn -->
            <span style="width:20px;height:20px;border-radius:50%;background:<?=$hex?>;display:inline-block;flex-shrink:0;border:2px solid rgba(255,255,255,.18);box-shadow:0 1px 4px rgba(0,0,0,.4)"></span>
            <?=htmlspecialchars($label)?>
          </button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- ═══ SIZE SELECTOR ═══ -->
      <?php if(!empty($variantSizes)): ?>
      <div style="margin-bottom:22px" id="size-wrap">
        <div style="font-size:.8rem;color:var(--gray);margin-bottom:10px;font-weight:600;text-transform:uppercase;letter-spacing:.06em">
          📐 <?php echo lbl('Tay','Taille','Size','Talla') ?>:
          <span id="selected-size-label" style="color:var(--gold);font-weight:700;margin-left:4px;text-transform:none;font-size:.88rem"></span>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center" id="size-selector">
          <?php foreach($variantSizes as $sv):
            $szVal = $sv['value'];
          ?>
          <button type="button" onclick="selectSize(this,'<?=htmlspecialchars($szVal,ENT_QUOTES)?>')"
            data-size="<?=htmlspecialchars($szVal,ENT_QUOTES)?>"
            style="min-width:52px;height:44px;padding:0 16px;border-radius:10px;background:var(--dark-3);border:2px solid var(--border-lt);color:var(--white);font-size:.9rem;font-weight:700;cursor:pointer;transition:all .2s;font-family:var(--font-b);letter-spacing:.03em"
            onmouseover="if(!this.classList.contains('sel-size')&&!this.disabled){this.style.background='rgba(201,168,76,.08)';this.style.borderColor='var(--gold)';this.style.color='var(--gold)'}"
            onmouseout="if(!this.classList.contains('sel-size')&&!this.disabled){this.style.background='var(--dark-3)';this.style.borderColor='var(--border-lt)';this.style.color='var(--white)'}">
            <?=htmlspecialchars($szVal)?>
          </button>
          <?php endforeach; ?>
        </div>
        <div style="margin-top:8px;font-size:.72rem;color:var(--gray)">
          <a href="#" onclick="return false" style="color:var(--gray);text-decoration:underline dotted">
            📏 <?php echo lbl('Gid Tay','Guide des tailles','Size Guide','Guía de tallas') ?>
          </a>
        </div>
      </div>
      <?php endif; ?>

      <!-- ═══ QTE + BOUTON ═══ -->
      <div style="display:flex;gap:10px;align-items:stretch;margin-bottom:12px">
        <div style="display:flex;align-items:center;border:1.5px solid var(--border-lt);border-radius:10px;overflow:hidden;flex-shrink:0">
          <button onclick="changeQty(-1)" style="width:40px;height:48px;background:var(--dark-3);color:var(--white);border:none;cursor:pointer;font-size:1.2rem">−</button>
          <input type="number" id="qty" value="1" min="1" max="<?=$p['stock']?>" style="width:52px;height:48px;text-align:center;background:var(--dark-2);color:var(--white);border:none;font-size:1.05rem;font-weight:700;outline:none">
          <button onclick="changeQty(1)" style="width:40px;height:48px;background:var(--dark-3);color:var(--white);border:none;cursor:pointer;font-size:1.2rem">+</button>
        </div>
        <button onclick="addToCart()" id="add-btn" class="btn btn-primary" style="flex:1;padding:14px;font-size:.95rem;border-radius:10px;justify-content:center">
          🛒 <?php echo lbl('Ajoute nan Panye','Ajouter au Panier','Add to Cart','Añadir al Carrito') ?>
        </button>
      </div>



      <?php endif; ?>

      <!-- Wishlist -->
      <button onclick="toggleWish()" id="wish-btn" style="width:100%;padding:12px;background:transparent;border:1.5px solid <?=$inWishlist?'var(--danger)':'var(--border-lt)'?>;color:<?=$inWishlist?'var(--danger)':'var(--gray-lt)'?>;border-radius:10px;cursor:pointer;font-size:.88rem;margin-bottom:22px;transition:all .2s;font-family:var(--font-b);display:flex;align-items:center;justify-content:center;gap:8px">
        <?=$inWishlist?'❤️':'🤍'?> <?php echo $inWishlist ? lbl('Nan Wishlist ou','Dans votre Wishlist','In your Wishlist','En tu Wishlist') : lbl('Ajoute nan Wishlist','Ajouter à la Wishlist','Add to Wishlist','Añadir a Wishlist') ?>
      </button>

      <!-- Vandè -->
      <?php if($p['store_name']): ?>
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:14px 18px;display:flex;align-items:center;gap:14px;margin-bottom:16px">
        <?php if($p['store_logo']): ?>
          <img src="<?=htmlspecialchars($p['store_logo'])?>" style="width:46px;height:46px;border-radius:50%;object-fit:cover" alt="">
        <?php else: ?>
          <div style="width:46px;height:46px;border-radius:50%;background:rgba(201,168,76,.12);display:flex;align-items:center;justify-content:center;font-size:1.4rem">🏪</div>
        <?php endif; ?>
        <div>
          <div style="font-size:.72rem;color:var(--gray);margin-bottom:2px"><?php echo lbl('Vandè','Vendu par','Sold by','Vendido por') ?></div>
          <div style="font-weight:700;color:var(--white)"><?=htmlspecialchars($p['store_name'])?></div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Pills -->
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:6px;background:var(--dark-2);border:1px solid var(--border);padding:6px 12px;border-radius:20px;font-size:.73rem;color:var(--gray-lt)">🚚 <?php echo lbl('Livrezon Ayiti','Livraison Haïti','Haiti Delivery','Entrega Haití') ?></div>
        <div style="display:flex;align-items:center;gap:6px;background:var(--dark-2);border:1px solid var(--border);padding:6px 12px;border-radius:20px;font-size:.73rem;color:var(--gray-lt)">🔒 <?php echo lbl('Pèman Sekirize','Paiement Sécurisé','Secure Payment','Pago Seguro') ?></div>
        <div style="display:flex;align-items:center;gap:6px;background:var(--dark-2);border:1px solid var(--border);padding:6px 12px;border-radius:20px;font-size:.73rem;color:var(--gray-lt)">↩️ <?php echo lbl('Retou Fasil','Retour Facile','Easy Returns','Devolución Fácil') ?></div>
      </div>
    </div>
  </div><!-- /grid -->

  <!-- Deskripsyon -->
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:28px;margin-bottom:36px">
    <h2 style="font-family:var(--font-h);font-size:1.25rem;margin-bottom:16px;color:var(--white)">📋 <?php echo lbl('Deskripsyon','Description','Description','Descripción') ?></h2>
    <div style="color:var(--gray-lt);line-height:1.85;font-size:.92rem;white-space:pre-line"><?=htmlspecialchars(getProductDescription($p))?></div>
  </div>

  <!-- Spésifikasyon Teknik -->
  <?php if (!empty($productSpecs)): ?>
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:28px;margin-bottom:36px">
    <h2 style="font-family:var(--font-h);font-size:1.25rem;margin-bottom:20px;color:var(--white)">🔧 <?php echo lbl('Spésifikasyon','Spécifications','Specifications','Especificaciones') ?></h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px">
      <?php foreach($productSpecs as $sp): ?>
      <div style="display:flex;justify-content:space-between;align-items:center;background:var(--dark-3);border:1px solid var(--border);border-radius:10px;padding:10px 16px;gap:12px">
        <span style="font-size:.78rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.05em;flex-shrink:0"><?=htmlspecialchars($sp['spec_key'])?></span>
        <span style="font-size:.9rem;font-weight:600;color:var(--white);text-align:right"><?=htmlspecialchars($sp['spec_value'])?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Reviews -->
  <div id="reviews" style="margin-bottom:56px">
    <h2 style="font-family:var(--font-h);font-size:1.25rem;margin-bottom:20px;color:var(--white)">⭐ <?php echo lbl('Evalyasyon','Avis','Reviews','Reseñas') ?> <span style="font-size:.85rem;color:var(--gray)">(<?=count($reviews)?>)</span></h2>

    <?php
    // Flash aprè soumisyon review
    $rfsh = $_GET['rfsh'] ?? '';
    if ($rfsh) {
        $storedFlash = $_SESSION['review_flash'] ?? '';
        unset($_SESSION['review_flash']);
        if (!$storedFlash) $storedFlash = $_COOKIE['review_flash'] ?? '';
        setcookie('review_flash','',time()-3600,'/');
    }
    // Jwenn flash ki ka soti nan cookie (nou sèvi cookie kòm redirect flash)
    $rfCookie = $_COOKIE['review_flash'] ?? '';
    if ($rfCookie) {
        $reviewFlash = $rfCookie;
        setcookie('review_flash','',time()-3600,'/');
    }
    if ($reviewFlash):
        [$rft, $rfm] = explode(':', $reviewFlash, 2) + ['ok',''];
        $rfBg = $rft==='ok' ? 'rgba(76,175,125,.12)' : 'rgba(224,82,82,.12)';
        $rfBd = $rft==='ok' ? 'var(--success)' : 'var(--danger)';
        $rfCl = $rft==='ok' ? '#a8f0ca' : '#f5a0a0';
    ?>
    <div style="background:<?=$rfBg?>;border:1px solid <?=$rfBd?>;border-radius:12px;padding:12px 18px;margin-bottom:18px;color:<?=$rfCl?>;font-size:.88rem;font-weight:600">
      <?= htmlspecialchars($rfm) ?>
    </div>
    <?php endif; ?>

    <?php if(empty($reviews)): ?>
    <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:32px;text-align:center;color:var(--gray)"><?php echo lbl('Pa gen evalyasyon ankò.','Aucun avis pour l\'instant.','No reviews yet.','Sin reseñas aún.') ?></div>
    <?php else: ?>
    <div style="display:flex;flex-direction:column;gap:12px">
      <?php foreach($reviews as $r): ?>
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:18px">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">
          <div style="width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,var(--gold),var(--gold-dk));display:flex;align-items:center;justify-content:center;font-size:.9rem;font-weight:700;color:var(--dark)"><?=strtoupper(mb_substr($r['reviewer_name']??'U',0,1))?></div>
          <div style="flex:1">
            <div style="font-weight:600;font-size:.88rem;color:var(--white)"><?=htmlspecialchars($r['reviewer_name']??'Itilizatè')?></div>
            <div style="font-size:.73rem;color:var(--gray)"><?=date('d/m/Y',strtotime($r['created_at']))?></div>
          </div>
          <div style="display:flex;gap:2px"><?php for($s=1;$s<=5;$s++): ?><span style="color:<?=$s<=$r['rating']?'var(--gold)':'rgba(201,168,76,.2)'?>;font-size:.85rem">★</span><?php endfor; ?></div>
        </div>
        <?php if($r['comment']): ?><div style="color:var(--gray-lt);font-size:.88rem;line-height:1.65"><?=htmlspecialchars($r['comment'])?></div><?php endif; ?>
        <?php if(!empty($r['verified'])): ?><div style="margin-top:8px;font-size:.72rem;color:var(--success)">✔ <?php echo lbl('Acha verifye','Achat vérifié','Verified purchase','Compra verificada') ?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Fòm soumèt review -->
    <?php
    $canReview = false;
    $alreadyReviewed = false;
    if (isLoggedIn() && !$isSeller) {
        $cu2 = currentUser();
        $chk = $db->prepare("SELECT oi.id FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.user_id=? AND oi.product_id=? AND o.status='DELIVERED' LIMIT 1");
        $chk->execute([$cu2['id'], $p['id']]); $canReview = (bool)$chk->fetch();
        $chk2 = $db->prepare("SELECT id FROM reviews WHERE user_id=? AND product_id=?");
        $chk2->execute([$cu2['id'], $p['id']]); $alreadyReviewed = (bool)$chk2->fetch();
    }
    ?>
    <div style="margin-top:28px">
      <?php if (!isLoggedIn()): ?>
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;text-align:center">
        <p style="color:var(--gray);font-size:.88rem;margin-bottom:12px"><?php echo lbl('Konekte pou kite yon evalyasyon.','Connectez-vous pour laisser un avis.','Login to leave a review.','Inicia sesión para dejar una reseña.') ?></p>
        <a href="<?=SITE_URL?>/login.php?redirect=<?=urlencode('product.php?id='.$p['id'].'#reviews')?>" class="btn btn-outline" style="font-size:.82rem"><?php echo lbl('Konekte','Se connecter','Login','Iniciar sesión') ?></a>
      </div>
      <?php elseif ($alreadyReviewed): ?>
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;text-align:center;color:var(--gold);font-size:.88rem">
        ✅ <?php echo lbl('Ou deja kite yon evalyasyon pou pwodui sa.','Vous avez déjà laissé un avis.','You already reviewed this product.','Ya dejaste una reseña.') ?>
      </div>
      <?php elseif (!$canReview): ?>
      <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;text-align:center;color:var(--gray);font-size:.85rem">
        🛒 <?php echo lbl('Achte epi resevwa pwodui sa pou kite yon evalyasyon.','Achetez ce produit pour laisser un avis.','Buy and receive this product to leave a review.','Compra y recibe este producto para reseñar.') ?>
      </div>
      <?php else: ?>
      <div style="background:var(--dark-2);border:1px solid var(--border-lt);border-radius:16px;padding:24px">
        <h3 style="font-size:1rem;font-weight:700;color:var(--white);margin-bottom:18px">✍️ <?php echo lbl('Kite yon Evalyasyon','Laisser un Avis','Leave a Review','Dejar Reseña') ?></h3>
        <form method="POST" action="product.php?id=<?=htmlspecialchars($p['id'])?>">
          <input type="hidden" name="action" value="submit_review">
          <input type="hidden" name="product_id" value="<?=htmlspecialchars($p['id'])?>">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <!-- Nòt Etwal -->
          <div style="margin-bottom:16px">
            <label style="display:block;font-size:.82rem;color:var(--gray-lt);margin-bottom:8px;font-weight:600"><?php echo lbl('Nòt ou *','Votre note *','Your rating *','Tu calificación *') ?></label>
            <div id="star-selector" style="display:flex;gap:6px">
              <?php for($s=1;$s<=5;$s++): ?>
              <button type="button" class="star-btn" data-val="<?=$s?>"
                      onclick="setRating(<?=$s?>)"
                      style="background:none;border:none;font-size:1.8rem;cursor:pointer;color:rgba(201,168,76,.25);transition:color .15s;padding:0;line-height:1">★</button>
              <?php endfor; ?>
            </div>
            <input type="hidden" name="rating" id="rating-input" required>
          </div>
          <!-- Kòmantè -->
          <div style="margin-bottom:16px">
            <label style="display:block;font-size:.82rem;color:var(--gray-lt);margin-bottom:6px;font-weight:600"><?php echo lbl('Kòmantè ou','Votre commentaire','Your comment','Tu comentario') ?></label>
            <textarea name="comment" rows="3"
                      placeholder="<?php echo lbl('Pale de eksperyans ou ak pwodui sa...','Parlez de votre expérience...','Tell us about your experience...','Cuéntanos tu experiencia...') ?>"
                      style="width:100%;background:var(--dark-3);border:1px solid var(--border);color:var(--white);border-radius:10px;padding:12px 14px;font-size:.88rem;font-family:var(--font-b);resize:vertical;outline:none;transition:border-color .2s"
                      onfocus="this.style.borderColor='var(--gold)'"
                      onblur="this.style.borderColor='var(--border)'"></textarea>
          </div>
          <button type="submit" class="btn btn-primary" id="review-submit-btn" disabled style="opacity:.5">
            ⭐ <?php echo lbl('Soumèt Evalyasyon','Envoyer l\'avis','Submit Review','Enviar Reseña') ?>
          </button>
        </form>
      </div>
      <?php endif; ?>
    </div>

  </div>

  <!-- Pwodui similè -->
  <?php if($similarProducts): ?>
  <div style="margin-bottom:48px">
    <h2 style="font-family:var(--font-h);font-size:1.25rem;margin-bottom:20px;color:var(--white)">🔍 <?php echo lbl('Pwodui ki sanble','Produits similaires','Similar Products','Productos similares') ?></h2>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px">
      <?php foreach($similarProducts as $sp): $spImg=(json_decode($sp['images']??'[]',true))[0]??''; ?>
      <a href="<?=SITE_URL?>/product.php?id=<?=$sp['id']?>" style="text-decoration:none;background:var(--dark-2);border:1px solid var(--border);border-radius:14px;overflow:hidden;transition:all .2s;display:block" onmouseover="this.style.borderColor='var(--border-lt)';this.style.transform='translateY(-4px)'" onmouseout="this.style.borderColor='var(--border)';this.style.transform='translateY(0)'">
        <?php if($spImg): ?>
          <div style="overflow:hidden;height:150px"><img src="<?=htmlspecialchars($spImg)?>" style="width:100%;height:150px;object-fit:cover"></div>
        <?php else: ?>
          <div style="height:150px;display:flex;align-items:center;justify-content:center;font-size:2rem">🖼️</div>
        <?php endif; ?>
        <div style="padding:12px">
          <div style="font-size:.82rem;color:var(--white);font-weight:500;margin-bottom:6px;line-height:1.35"><?=htmlspecialchars(mb_strimwidth(getProductTitle($sp),0,50,'...'))?></div>
          <div style="color:var(--gold);font-weight:700;font-size:.9rem">HTG <?=number_format($sp['price'],2)?></div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- Toast -->
<div id="toast" style="position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--dark-2);border:1.5px solid var(--gold);color:var(--white);padding:13px 24px;border-radius:40px;font-size:.88rem;display:none;z-index:9999;opacity:0;transition:opacity .25s,transform .25s;box-shadow:0 8px 32px rgba(0,0,0,.4);max-width:340px;text-align:center;font-weight:500"></div>

<script>
const PRODUCT_ID = '<?=addslashes($id)?>';
const SITE_URL   = '<?=addslashes(rtrim(SITE_URL,'/'))?>'; // sèten pa gen slash nan fen
let wishActive   = <?=$inWishlist?'true':'false'?>;
let currentImgIdx = 0;
const imgs = <?=json_encode($imgs)?>;

// ── Tout variants kòm map (chak liy = kombinèzon koulè+size) ──
const ALL_VARIANTS = <?=json_encode($allVariants)?>;
const BASE_PRICE   = <?=floatval($p['price'])?>;

let selectedSize  = '';
let selectedColor = '';

// ── Jwenn variant ki kòrèspond ak seleksyon aktyèl ──
function findVariant(color, size) {
    return ALL_VARIANTS.find(v => v.color === color && v.size === size) || null;
}

// ── Size ki disponib pou yon koulè ──
function sizesForColor(color) {
    return ALL_VARIANTS
        .filter(v => v.color === color && v.stock > 0)
        .map(v => v.size)
        .filter(Boolean);
}

// ── Mete ajou afichaj pri + stock selon varyant chwazi ──
function updatePriceStock(variant) {
    const priceEl = document.querySelector('.variant-price');
    const stockEl = document.querySelector('.variant-stock');
    if (!variant) return;
    if (priceEl && variant.price > 0) {
        // Mete ajou data-htg pou konvèti lajan travay
        priceEl.dataset.htg = variant.price;
        // Konvèti selon devise aktyèl si disponib
        if (window.HS_CURRENCY) {
            priceEl.textContent = window.HS_CURRENCY.fmt(variant.price, window.HS_CURRENCY.getCurrent());
        } else {
            priceEl.textContent = 'HTG ' + variant.price.toLocaleString('fr-HT', {minimumFractionDigits:2, maximumFractionDigits:2});
        }
    }
    if (stockEl) {
        if (variant.stock > 10) {
            stockEl.innerHTML = '<span style="color:var(--success)">✅ En stock — ' + variant.stock + ' inite</span>';
        } else if (variant.stock > 0) {
            stockEl.innerHTML = '<span style="color:#e09520">⚠️ Sèlman ' + variant.stock + ' rete!</span>';
        } else {
            stockEl.innerHTML = '<span style="color:var(--danger)">❌ Epize</span>';
        }
        const qtyInput = document.getElementById('qty');
        if (qtyInput) qtyInput.max = variant.stock;
    }
}

function selectSize(btn, val) {
    selectedSize = val;
    document.querySelectorAll('#size-selector button').forEach(b => {
        b.classList.remove('sel-size');
        b.style.background    = 'var(--dark-3)';
        b.style.borderColor   = 'var(--border-lt)';
        b.style.color         = 'var(--white)';
    });
    btn.classList.add('sel-size');
    btn.style.background  = 'rgba(201,168,76,.15)';
    btn.style.borderColor = 'var(--gold)';
    btn.style.color       = 'var(--gold)';
    const lbl = document.getElementById('selected-size-label');
    if (lbl) lbl.textContent = val;

    // Mete ajou pri/stock pou kombinèzon sa a
    if (selectedColor) updatePriceStock(findVariant(selectedColor, val));
}

function selectColor(btn, val) {
    selectedColor = val;
    selectedSize  = ''; // reset size lè koulè chanje

    document.querySelectorAll('#color-selector button').forEach(b => {
        b.classList.remove('sel-color');
        b.style.borderColor = 'var(--border-lt)';
        b.style.background  = 'var(--dark-3)';
        b.style.color       = 'var(--gray-lt)';
        b.style.boxShadow   = 'none';
    });
    btn.classList.add('sel-color');
    btn.style.borderColor = 'var(--gold)';
    btn.style.background  = 'rgba(201,168,76,.12)';
    btn.style.color       = 'var(--gold)';
    btn.style.boxShadow   = '0 0 0 2px rgba(201,168,76,.25)';

    const hex = btn.dataset.hex || '';
    const lbl = document.getElementById('selected-color-label');
    if (lbl) lbl.innerHTML = val + (hex ? ' <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:'+hex+';border:1px solid rgba(255,255,255,.25);vertical-align:middle;margin-left:4px"></span>' : '');

    // ── Chanje imaj prensipal pou koulè sa a ──
    const colorImg = btn.dataset.img || '';
    if (colorImg) {
        const mi = document.getElementById('main-img');
        if (mi) {
            mi.style.opacity = '0';
            setTimeout(() => { mi.src = colorImg; mi.style.opacity = '1'; }, 140);
        }
        document.querySelectorAll('.thumb-wrap').forEach(t => t.style.borderColor = 'var(--border)');
    }

    // ── Filtre size: montre sèlman size ki disponib pou koulè sa a ──
    const available = sizesForColor(val);
    const sizeBtns  = document.querySelectorAll('#size-selector button');
    const sizeWrap  = document.getElementById('size-wrap');

    if (sizeBtns.length > 0) {
        let anyVisible = false;
        sizeBtns.forEach(b => {
            const sz = b.dataset.size;
            if (available.includes(sz)) {
                b.style.display  = '';
                b.disabled       = false;
                b.style.opacity  = '1';
                anyVisible       = true;
            } else {
                // Montre kòm gri/dezaktive (size pa disponib pou koulè sa a)
                b.style.display  = '';
                b.disabled       = true;
                b.style.opacity  = '0.3';
                b.style.cursor   = 'not-allowed';
                b.classList.remove('sel-size');
                b.style.background  = 'var(--dark-3)';
                b.style.borderColor = 'var(--border-lt)';
                b.style.color       = 'var(--white)';
            }
        });
        if (sizeWrap) sizeWrap.style.display = anyVisible ? '' : 'none';
    }

    // Reset label size
    const szLbl = document.getElementById('selected-size-label');
    if (szLbl) szLbl.textContent = '';
}

// ── Galri ──
function selectImg(idx) {
    currentImgIdx = idx;
    const mi = document.getElementById('main-img');
    if (mi) { mi.style.opacity='0'; setTimeout(()=>{mi.src=imgs[idx];mi.style.opacity='1';},140); }
    document.querySelectorAll('.thumb-wrap').forEach((t,i) => t.style.borderColor = i===idx?'var(--gold)':'var(--border)');
    const c = document.getElementById('img-counter'); if(c) c.textContent=(idx+1)+' / '+imgs.length;
}
function nextImg(){ selectImg((currentImgIdx+1)%imgs.length); }
function prevImg(){ selectImg((currentImgIdx-1+imgs.length)%imgs.length); }
function zoomMove(e,el){ const img=el.querySelector('#main-img');if(!img)return;const r=el.getBoundingClientRect();img.style.transformOrigin=((e.clientX-r.left)/r.width*100)+'% '+((e.clientY-r.top)/r.height*100)+'%';img.style.transform='scale(1.65)'; }
function zoomReset(el){ const img=el.querySelector('#main-img');if(img)img.style.transform='scale(1)'; }

// ── Qty ──
function changeQty(d){ const inp=document.getElementById('qty');let v=parseInt(inp.value)+d;if(v<1)v=1;if(v>parseInt(inp.max))v=parseInt(inp.max);inp.value=v; }

// ── Toast ──
function showToast(msg,ok=true){
    const t=document.getElementById('toast');t.textContent=msg;
    t.style.borderColor=ok?'var(--gold)':'var(--danger)';t.style.display='block';
    requestAnimationFrame(()=>{t.style.opacity='1';t.style.transform='translateX(-50%) translateY(0)';});
    setTimeout(()=>{t.style.opacity='0';t.style.transform='translateX(-50%) translateY(20px)';setTimeout(()=>t.style.display='none',300);},2800);
}

// ── Cart ──
function addToCart(){
    const hasSizes  = document.getElementById('size-selector');
    const hasColors = document.getElementById('color-selector');
    if (hasSizes && !selectedSize)  { showToast('<?php echo lbl("Chwazi tay anvan!","Choisissez une taille!","Choose a size first!","¡Elige una talla!") ?>', false); return; }
    if (hasColors && !selectedColor) { showToast('<?php echo lbl("Chwazi koulè anvan!","Choisissez une couleur!","Choose a color first!","¡Elige un color!") ?>', false); return; }

    const qty = document.getElementById('qty').value;
    const btn = document.getElementById('add-btn');
    btn.disabled = true; btn.innerHTML = '⏳ ...';

    const body = 'action=add&product_id='+encodeURIComponent(PRODUCT_ID)
               + '&qty='+encodeURIComponent(qty)
               + '&size='+encodeURIComponent(selectedSize)
               + '&color='+encodeURIComponent(selectedColor);

    fetch(SITE_URL+'/backend/api/cart.php', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: body
    })
    .then(r => { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
    .then(d => {
        if (d.success) {
            showToast('✅ ' + (d.message || '<?php echo lbl("Ajoute!","Ajouté!","Added!","¡Añadido!")?>'));
            const badge = document.querySelector('.nav-badge');
            if (d.cart_count > 0) {
                if (badge) badge.textContent = d.cart_count;
                else { const cb = document.querySelector('.nav-icon-btn[href*="cart"]'); if(cb){const nb=document.createElement('span');nb.className='nav-badge';nb.textContent=d.cart_count;cb.appendChild(nb);} }
            }
        } else {
            showToast('❌ ' + (d.message || 'Erè'), false);
        }
        btn.disabled = false;
        btn.innerHTML = '🛒 <?php echo lbl("Ajoute nan Panye","Ajouter au Panier","Add to Cart","Añadir al Carrito")?>';
    })
    .catch(err => {
        showToast('❌ <?php echo lbl("Erè rezo — eseye ankò","Erreur réseau — réessayez","Network error — retry","Error de red — reintenta") ?>', false);
        btn.disabled = false;
        btn.innerHTML = '🛒 <?php echo lbl("Ajoute nan Panye","Ajouter au Panier","Add to Cart","Añadir al Carrito")?>';
        console.error('Cart error:', err);
    });
}

// ── Wishlist ──
function toggleWish(){
    fetch(SITE_URL+'/backend/api/wishlist.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'product_id='+encodeURIComponent(PRODUCT_ID)})
    .then(r=>r.json()).then(d=>{
        if(d.success){wishActive=d.added;const btn=document.getElementById('wish-btn');
            btn.innerHTML=wishActive?'❤️ <?php echo lbl("Nan Wishlist ou","Dans votre Wishlist","In your Wishlist","En tu Wishlist")?>':'🤍 <?php echo lbl("Ajoute nan Wishlist","Ajouter à la Wishlist","Add to Wishlist","Añadir a Wishlist")?>';
            btn.style.borderColor=wishActive?'var(--danger)':'var(--border-lt)';btn.style.color=wishActive?'var(--danger)':'var(--gray-lt)';showToast(wishActive?'❤️':'🤍');
        }
    }).catch(()=>showToast('❌ <?php echo lbl("Konekte pou ajoute","Connectez-vous","Please login","Inicia sesión") ?>',false));
}

document.addEventListener('keydown',e=>{if(e.key==='ArrowRight')nextImg();if(e.key==='ArrowLeft')prevImg();});

// ── Review star selector ──
function setRating(val){
    document.getElementById('rating-input').value = val;
    document.querySelectorAll('.star-btn').forEach((btn,i)=>{
        btn.style.color = i < val ? 'var(--gold)' : 'rgba(201,168,76,.25)';
    });
    const sb = document.getElementById('review-submit-btn');
    if(sb){ sb.disabled=false; sb.style.opacity='1'; }
}
// Hover preview
document.querySelectorAll('.star-btn').forEach((btn,i)=>{
    btn.addEventListener('mouseenter',()=>{
        document.querySelectorAll('.star-btn').forEach((b,j)=>{ b.style.color=j<=i?'var(--gold-lt)':'rgba(201,168,76,.25)'; });
    });
    btn.addEventListener('mouseleave',()=>{
        const cur = parseInt(document.getElementById('rating-input')?.value||'0');
        document.querySelectorAll('.star-btn').forEach((b,j)=>{ b.style.color=j<cur?'var(--gold)':'rgba(201,168,76,.25)'; });
    });
});
</script>


<!-- ══ LIGHTBOX ══════════════════════════════════════════════ -->
<div id="lb-overlay" onclick="closeLightbox()" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.92);align-items:center;justify-content:center;flex-direction:column">
  <button onclick="closeLightbox()" style="position:absolute;top:16px;right:20px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#fff;width:42px;height:42px;border-radius:50%;font-size:1.3rem;cursor:pointer;z-index:2;display:flex;align-items:center;justify-content:center">x</button>
  <button id="lb-prev" onclick="event.stopPropagation();lbNav(-1)" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#fff;width:44px;height:44px;border-radius:50%;font-size:1.4rem;cursor:pointer;display:flex;align-items:center;justify-content:center">&lsaquo;</button>
  <button id="lb-next" onclick="event.stopPropagation();lbNav(1)"  style="position:absolute;right:16px;top:50%;transform:translateY(-50%);background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#fff;width:44px;height:44px;border-radius:50%;font-size:1.4rem;cursor:pointer;display:flex;align-items:center;justify-content:center">&rsaquo;</button>
  <img id="lb-img" src="" onclick="event.stopPropagation()" style="max-width:90vw;max-height:82vh;object-fit:contain;border-radius:10px;box-shadow:0 8px 48px rgba(0,0,0,.6);transition:opacity .18s">
  <div id="lb-counter" style="margin-top:14px;color:rgba(255,255,255,.6);font-size:.82rem;font-weight:600;letter-spacing:.04em"></div>
  <div id="lb-thumbs" style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;justify-content:center;max-width:90vw"></div>
</div>
<script>
(function(){
  var lbImgs = [];
  var lbIdx  = 0;

  window.openLightbox = function(startIdx) {
    var mi = document.getElementById("main-img");
    if (!mi) return;
    var thumbs = document.querySelectorAll(".thumb-wrap img");
    lbImgs = [];
    if (thumbs.length) {
      thumbs.forEach(function(t){ lbImgs.push(t.src); });
    } else {
      lbImgs = [mi.src];
    }
    lbIdx = (startIdx !== undefined) ? startIdx : (window._currentImgIdx || 0);
    lbRender();
    var ov = document.getElementById("lb-overlay");
    ov.style.display = "flex";
    document.body.style.overflow = "hidden";
  };

  window.closeLightbox = function() {
    document.getElementById("lb-overlay").style.display = "none";
    document.body.style.overflow = "";
  };

  window.lbNav = function(dir) {
    lbIdx = (lbIdx + dir + lbImgs.length) % lbImgs.length;
    lbRender();
  };

  function lbRender() {
    var img = document.getElementById("lb-img");
    var counter = document.getElementById("lb-counter");
    var thumbsEl = document.getElementById("lb-thumbs");
    var prev = document.getElementById("lb-prev");
    var next = document.getElementById("lb-next");
    img.style.opacity = "0";
    setTimeout(function(){ img.src = lbImgs[lbIdx]; img.style.opacity = "1"; }, 80);
    if (lbImgs.length > 1) {
      counter.textContent = (lbIdx + 1) + " / " + lbImgs.length;
      prev.style.display = next.style.display = "flex";
      thumbsEl.innerHTML = "";
      lbImgs.forEach(function(src, i) {
        var t = document.createElement("img");
        t.src = src;
        t.style.cssText = "width:52px;height:52px;object-fit:cover;border-radius:7px;cursor:pointer;transition:all .15s;border:2px solid " + (i===lbIdx ? "#c9a84c" : "rgba(255,255,255,.25)") + ";opacity:" + (i===lbIdx ? "1" : ".55");
        t.onclick = function(e){ e.stopPropagation(); lbIdx=i; lbRender(); };
        thumbsEl.appendChild(t);
      });
    } else {
      counter.textContent = "";
      prev.style.display = next.style.display = "none";
      thumbsEl.innerHTML = "";
    }
  }

  document.addEventListener("keydown", function(e) {
    var ov = document.getElementById("lb-overlay");
    if (!ov || ov.style.display === "none") return;
    if (e.key === "ArrowRight") lbNav(1);
    else if (e.key === "ArrowLeft") lbNav(-1);
    else if (e.key === "Escape") window.closeLightbox();
  });
})();
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
<script>
// Sove pwodui wè dènyèman
(function(){
  const pid  = '<?= $p['id'] ?>';
  let rv = JSON.parse(localStorage.getItem('hs_rv')||'[]');
  rv = rv.filter(x=>x!==pid);
  rv.unshift(pid);
  rv = rv.slice(0,24);
  localStorage.setItem('hs_rv', JSON.stringify(rv));

  // Konpare bouton
  document.querySelectorAll('.btn-compare').forEach(btn=>{
    const pid2 = btn.dataset.pid;
    const stored = JSON.parse(localStorage.getItem('hs_compare')||'[]');
    if(stored.includes(pid2)) btn.textContent='✓ Nan konpare';
    btn.addEventListener('click',()=>window.toggleCompare&&window.toggleCompare(pid2,btn));
  });
})();
</script>
</body></html>