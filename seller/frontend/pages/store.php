<?php
// seller/store.php — Paj piblik pòfil boutik vandè
// Mete nan: horizonstore/seller/store.php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../config/payment_methods.php';

$slug = $_GET['id'] ?? $_GET['store'] ?? '';
if (!$slug) { header("Location: " . SITE_URL); exit; }

$db = getDB();

// Sipòte rechèch pa ID UUID oswa pa slug (non magazen converti)
$stmt = $db->prepare("
    SELECT s.*, u.name AS owner_name, u.created_at AS member_since
    FROM sellers s
    JOIN users u ON u.id = s.user_id
    WHERE (s.id = ? OR LOWER(REPLACE(s.store_name, ' ', '-')) = LOWER(?))
      AND s.doc_status = 'APPROVED'
      AND (s.is_blocked IS NULL OR s.is_blocked = 0)
    LIMIT 1
");
$stmt->execute([$slug, $slug]);
$s = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$s) {
    http_response_code(404);
    $pageTitle = 'Boutik pa jwenn — HorizonStore';
    include __DIR__ . '/../../../frontend/components/header.php';
    ?>
    <div style="min-height:60vh;display:flex;align-items:center;justify-content:center;padding:40px 16px">
      <div style="text-align:center;max-width:420px">
        <div style="font-size:4rem;margin-bottom:16px">🏚️</div>
        <h2 style="font-family:var(--font-h);color:var(--gold);margin-bottom:10px">Boutik pa disponib</h2>
        <p style="color:var(--gray-lt);margin-bottom:24px">Boutik sa a pa egziste oswa li pako apwouve.</p>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php" style="display:inline-flex;align-items:center;gap:7px;background:var(--gold);color:#000;font-weight:700;padding:11px 22px;border-radius:10px;text-decoration:none">
          <i class="fas fa-store"></i> Wè tout pwodui
        </a>
      </div>
    </div>
    <?php
    include __DIR__ . '/../../../frontend/components/footer.php';
    exit;
}

// Pwodui vandè
$prods = $db->prepare("
    SELECT id, name, price, image, views
    FROM products
    WHERE seller_id = ?
      AND (is_active IS NULL OR is_active = 1)
      AND (admin_blocked IS NULL OR admin_blocked = 0)
    ORDER BY created_at DESC
    LIMIT 24
");
$prods->execute([$s['id']]);
$prods = $prods->fetchAll(PDO::FETCH_ASSOC);

// Total pwodui
$totalProds = $db->prepare("SELECT COUNT(*) FROM products WHERE seller_id=? AND (is_active IS NULL OR is_active=1)");
$totalProds->execute([$s['id']]);
$totalProds = (int)$totalProds->fetchColumn();

// Dekode delivery_methods JSON
$deliveryMethods = [];
if (!empty($s['delivery_methods'])) {
    $deliveryMethods = json_decode($s['delivery_methods'], true) ?? [];
}

$DELIVERY_LABELS = [
    'vandè'     => ['ico' => 'fas fa-store',          'lbl' => 'Pa vandè menm'],
    'retrait'   => ['ico' => 'fas fa-map-marker-alt', 'lbl' => 'Retrait sou plas'],
    'sos'       => ['ico' => 'fas fa-bicycle',        'lbl' => 'SOS Coursier'],
    'national'  => ['ico' => 'fas fa-truck',          'lbl' => 'Livrezon nasyonal'],
    'moto'      => ['ico' => 'fas fa-motorcycle',     'lbl' => 'Moto lokal'],
];
$RETURN_LABELS = [
    'no_return'    => ['ico' => 'fas fa-times-circle', 'col' => '#e05252', 'lbl' => 'Pa gen retou'],
    '24h'          => ['ico' => 'fas fa-clock',         'col' => '#f59e0b', 'lbl' => '24è apre livrezon'],
    '3days'        => ['ico' => 'fas fa-calendar',      'col' => '#4caf7d', 'lbl' => '3 jou apre livrezon'],
    '7days'        => ['ico' => 'fas fa-calendar-check','col' => '#4caf7d', 'lbl' => '7 jou apre livrezon'],
    'exchange_only'=> ['ico' => 'fas fa-exchange-alt',  'col' => '#c9a84c', 'lbl' => 'Echanj sèlman'],
];
$CAT_LABELS = [
    'rad'=>'👗 Rad ak Akseswa','elektwonik'=>'📱 Elektwonik','manje'=>'🍽️ Manje ak Bwason',
    'beaute'=>'💄 Bote ak Swen','kay'=>'🏠 Kay ak Dekorasyon','jwet'=>'🧸 Jwèt ak Anfan',
    'espò'=>'⚽ Espò ak Aktivite','sante'=>'💊 Sante','oto'=>'🚗 Oto ak Pièces',
    'lib'=>'📚 Liv ak Edikasyon','brico'=>'🔧 Brikola','lot'=>'📦 Lòt',
];

// Detèmine nimewo retou
$returnInfo = $RETURN_LABELS[$s['return_policy_code'] ?? ''] ?? null;
// Konpatibilite ak ansyen champ return_policy (TEXT)
if (!$returnInfo && !empty($s['return_policy'])) {
    $returnInfo = ['ico' => 'fas fa-undo', 'col' => '#c9a84c', 'lbl' => htmlspecialchars($s['return_policy'])];
}

$pageTitle = htmlspecialchars($s['store_name']) . ' — HorizonStore';
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
/* ══════════════════════════════════════
   SELLER STORE PAGE — Dark/Gold theme
   Aliye ak HorizonStore style.css
══════════════════════════════════════ */

/* ── Banner hero ── */
.ss-hero{position:relative;background:var(--dark-2);border-bottom:1px solid var(--border)}
.ss-banner{width:100%;height:220px;object-fit:cover;display:block;opacity:.65}
.ss-banner-ph{width:100%;height:220px;background:linear-gradient(135deg,var(--dark-2),var(--dark-3));display:flex;align-items:center;justify-content:center;font-size:4rem;color:rgba(201,168,76,.08)}

/* ── Avatar + Info ── */
.ss-hero-body{max-width:1100px;margin:0 auto;padding:0 20px}
.ss-avatar-row{display:flex;align-items:flex-end;gap:18px;margin-top:-44px;padding-bottom:18px;flex-wrap:wrap}
.ss-avatar{width:88px;height:88px;border-radius:16px;border:3px solid var(--gold);object-fit:cover;background:var(--dark-3);display:flex;align-items:center;justify-content:center;font-size:2.2rem;flex-shrink:0;overflow:hidden;box-shadow:0 4px 24px rgba(201,168,76,.25)}
.ss-avatar img{width:100%;height:100%;object-fit:cover}
.ss-info{flex:1;min-width:180px;padding-bottom:4px}
.ss-store-name{font-family:var(--font-h);font-size:1.45rem;font-weight:700;color:var(--white);display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.ss-verified{display:inline-flex;align-items:center;gap:4px;background:rgba(76,175,125,.15);color:#4caf7d;border:1px solid rgba(76,175,125,.3);border-radius:20px;padding:2px 9px;font-size:.68rem;font-weight:800;font-family:var(--font-b)}
.ss-cat{font-size:.82rem;color:var(--gold);margin-top:3px;font-weight:600}
.ss-desc{font-size:.85rem;color:var(--gray-lt);margin-top:6px;line-height:1.65;max-width:520px}
.ss-stats{display:flex;gap:20px;margin-top:8px}
.ss-stat{text-align:center}
.ss-stat-num{font-size:1.1rem;font-weight:800;color:var(--white)}
.ss-stat-lbl{font-size:.7rem;color:var(--gray);font-weight:600;text-transform:uppercase;letter-spacing:.4px}

/* ── Layout ── */
.ss-wrap{max-width:1100px;margin:0 auto;padding:24px 20px 60px}
.ss-layout{display:grid;grid-template-columns:260px 1fr;gap:20px}
@media(max-width:700px){.ss-layout{grid-template-columns:1fr}}

/* ── Sidebar cards ── */
.ss-card{background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);margin-bottom:14px;overflow:hidden}
.ss-card-head{padding:11px 15px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:7px;font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:var(--gold)}
.ss-card-body{padding:13px 15px}

.ss-row{display:flex;align-items:flex-start;gap:9px;font-size:.82rem;color:var(--gray-lt);padding:6px 0;border-bottom:1px solid rgba(201,168,76,.06)}
.ss-row:last-child{border-bottom:none}
.ss-row i{width:16px;text-align:center;flex-shrink:0;margin-top:2px;color:var(--gold)}
.ss-row a{color:var(--gold-lt);text-decoration:none}
.ss-row a:hover{color:var(--gold);text-decoration:underline}
.ss-row strong{color:var(--white)}

/* Pills livrezon */
.ss-pills{display:flex;flex-wrap:wrap;gap:6px}
.ss-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;font-size:.73rem;font-weight:700;background:rgba(201,168,76,.1);color:var(--gold-lt);border:1px solid rgba(201,168,76,.2)}

/* CTA boutons */
.ss-cta{display:flex;flex-direction:column;gap:8px}
.ss-cta-btn{width:100%;padding:10px 14px;border-radius:10px;font-size:.83rem;font-weight:700;cursor:pointer;border:none;font-family:var(--font-b);display:flex;align-items:center;justify-content:center;gap:7px;text-decoration:none;transition:var(--t)}
.ss-cta-wa{background:#25d366;color:#fff}.ss-cta-wa:hover{background:#22c55e;color:#fff}
.ss-cta-fb{background:#1877f2;color:#fff}.ss-cta-fb:hover{background:#1565c0;color:#fff}
.ss-cta-ig{background:linear-gradient(135deg,#f9ce34,#ee2a7b,#6228d7);color:#fff}

/* ── Produi grid ── */
.ss-section-title{font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:var(--gray);margin-bottom:14px;display:flex;align-items:center;justify-content:space-between}
.ss-prod-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:12px}

.ss-prod-card{background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;transition:var(--t);text-decoration:none;display:block}
.ss-prod-card:hover{transform:translateY(-3px);box-shadow:var(--shadow-gold);border-color:rgba(201,168,76,.4)}
.ss-prod-img{width:100%;height:145px;object-fit:cover;background:var(--dark-3);display:block}
.ss-prod-img-ph{width:100%;height:145px;background:var(--dark-3);display:flex;align-items:center;justify-content:center;font-size:2.5rem;color:rgba(201,168,76,.12)}
.ss-prod-info{padding:9px 10px}
.ss-prod-name{font-size:.82rem;font-weight:600;color:var(--white);margin-bottom:4px;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ss-prod-price{font-size:.92rem;font-weight:800;color:var(--gold)}

/* Empty state */
.ss-empty{text-align:center;padding:50px 20px}
.ss-empty i{font-size:3rem;color:rgba(201,168,76,.15);display:block;margin-bottom:12px}
.ss-empty p{color:var(--gray);font-size:.88rem}
</style>

<!-- ══ BANNER HERO ══ -->
<div class="ss-hero">
  <?php if (!empty($s['store_banner'])): ?>
    <img src="<?= htmlspecialchars($s['store_banner']) ?>" class="ss-banner" alt="banner <?= htmlspecialchars($s['store_name']) ?>">
  <?php else: ?>
    <div class="ss-banner-ph">🏪</div>
  <?php endif; ?>

  <div class="ss-hero-body">
    <div class="ss-avatar-row">
      <!-- Logo -->
      <div class="ss-avatar">
        <?php if (!empty($s['store_logo'])): ?>
          <img src="<?= htmlspecialchars($s['store_logo']) ?>" alt="logo">
        <?php else: ?>
          🏪
        <?php endif; ?>
      </div>

      <!-- Info -->
      <div class="ss-info">
        <div class="ss-store-name">
          <?= htmlspecialchars($s['store_name']) ?>
          <span class="ss-verified"><i class="fas fa-check-circle"></i> Vandè Verifye</span>
        </div>
        <?php if (!empty($s['product_category']) && isset($CAT_LABELS[$s['product_category']])): ?>
          <div class="ss-cat"><?= $CAT_LABELS[$s['product_category']] ?></div>
        <?php endif; ?>
        <?php if (!empty($s['description'])): ?>
          <div class="ss-desc"><?= nl2br(htmlspecialchars(mb_strimwidth($s['description'], 0, 180, '...'))) ?></div>
        <?php endif; ?>
        <div class="ss-stats">
          <div class="ss-stat">
            <div class="ss-stat-num"><?= $totalProds ?></div>
            <div class="ss-stat-lbl">Pwodui</div>
          </div>
          <?php if (!empty($s['address_city'])): ?>
          <div class="ss-stat">
            <div class="ss-stat-num" style="font-size:.9rem"><?= htmlspecialchars($s['address_city']) ?></div>
            <div class="ss-stat-lbl">Lokasyon</div>
          </div>
          <?php endif; ?>
          <?php if (!empty($s['member_since'])): ?>
          <div class="ss-stat">
            <div class="ss-stat-num" style="font-size:.9rem"><?= date('M Y', strtotime($s['member_since'])) ?></div>
            <div class="ss-stat-lbl">Manm depi</div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ══ CONTENU PRINCIPAL ══ -->
<div class="ss-wrap">
  <div class="ss-layout">

    <!-- ══ SIDEBAR ══ -->
    <div class="ss-sidebar">

      <!-- Kontakt -->
      <div class="ss-card">
        <div class="ss-card-head"><i class="fas fa-phone-alt"></i> Kontakt</div>
        <div class="ss-card-body">
          <?php
          // WhatsApp — preferans: phone_whatsapp, sinon contact_phone
          $wa = $s['phone_whatsapp'] ?? $s['contact_phone'] ?? '';
          if ($wa): ?>
          <div class="ss-row">
            <i class="fab fa-whatsapp" style="color:#25d366"></i>
            <a href="https://wa.me/<?= preg_replace('/\D/', '', $wa) ?>?text=<?= urlencode('Bonjou! Mwen wè boutik ' . $s['store_name'] . ' sou HorizonStore 👋') ?>" target="_blank" rel="noopener">
              <?= htmlspecialchars($wa) ?>
            </a>
          </div>
          <?php endif; ?>

          <?php if (!empty($s['address_city'])): ?>
          <div class="ss-row">
            <i class="fas fa-map-marker-alt" style="color:#e05252"></i>
            <span><strong><?= htmlspecialchars($s['address_city']) ?></strong><?= !empty($s['address_area']) ? ', ' . htmlspecialchars($s['address_area']) : '' ?></span>
          </div>
          <?php endif; ?>

          <?php if (!empty($s['work_hours'])): ?>
          <div class="ss-row">
            <i class="fas fa-clock" style="color:var(--gold)"></i>
            <span><?= htmlspecialchars($s['work_hours']) ?></span>
          </div>
          <?php endif; ?>

          <?php if (!empty($s['contact_email'])): ?>
          <div class="ss-row">
            <i class="fas fa-envelope"></i>
            <a href="mailto:<?= htmlspecialchars($s['contact_email']) ?>"><?= htmlspecialchars($s['contact_email']) ?></a>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Pèman Aksepte -->
      <?php if (!empty($s['phone_natcash']) || !empty($s['phone_moncash']) || !empty($s['seller_pay_natcash']) || !empty($s['seller_pay_moncash'])): ?>
      <div class="ss-card">
        <div class="ss-card-head"><i class="fas fa-mobile-alt"></i> Pèman Aksepte</div>
        <div class="ss-card-body">
          <?php $natNum = $s['phone_natcash'] ?: ($s['seller_pay_natcash'] ?? ''); ?>
          <?php if ($natNum): ?>
          <div class="ss-row"><i class="fas fa-mobile-alt"></i> <span>NatCash: <strong><?= htmlspecialchars($natNum) ?></strong></span></div>
          <?php endif; ?>
          <?php $monNum = $s['phone_moncash'] ?: ($s['seller_pay_moncash'] ?? ''); ?>
          <?php if ($monNum): ?>
          <div class="ss-row"><i class="fas fa-mobile-alt" style="color:#e05252"></i> <span>MonCash: <strong><?= htmlspecialchars($monNum) ?></strong></span></div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Livrezon -->
      <?php if (!empty($deliveryMethods) || $returnInfo): ?>
      <div class="ss-card">
        <div class="ss-card-head"><i class="fas fa-truck"></i> Livrezon & Retou</div>
        <div class="ss-card-body">
          <?php if (!empty($deliveryMethods)): ?>
          <div style="margin-bottom:10px">
            <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.4px;color:var(--gray);margin-bottom:6px">Metòd livrezon</div>
            <div class="ss-pills">
              <?php foreach ($deliveryMethods as $m):
                $dl = $DELIVERY_LABELS[$m] ?? null; if (!$dl) continue; ?>
              <span class="ss-pill"><i class="<?= $dl['ico'] ?>"></i> <?= $dl['lbl'] ?></span>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>

          <?php if (!empty($s['delivery_zones'])): ?>
          <div class="ss-row" style="margin-top:4px">
            <i class="fas fa-map"></i>
            <span style="font-size:.78rem"><?= htmlspecialchars($s['delivery_zones']) ?></span>
          </div>
          <?php endif; ?>

          <?php if ($returnInfo): ?>
          <div style="margin-top:8px;padding-top:8px;border-top:1px solid rgba(201,168,76,.1)">
            <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.4px;color:var(--gray);margin-bottom:4px">Politik Retou</div>
            <div style="font-size:.82rem;font-weight:700;color:<?= $returnInfo['col'] ?>">
              <i class="<?= $returnInfo['ico'] ?>"></i> <?= $returnInfo['lbl'] ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Boutons kontakt / rezo sosyal -->
      <div class="ss-cta">
        <?php $waNum = $s['phone_whatsapp'] ?: ($s['contact_phone'] ?? ''); ?>
        <?php if ($waNum): ?>
        <a href="https://wa.me/<?= preg_replace('/\D/', '', $waNum) ?>?text=<?= urlencode('Bonjou! Mwen enterese achte sou boutik ' . $s['store_name'] . ' 🛒') ?>"
           target="_blank" rel="noopener" class="ss-cta-btn ss-cta-wa">
          <i class="fab fa-whatsapp"></i> Kontakte via WhatsApp
        </a>
        <?php endif; ?>
        <?php if (!empty($s['social_facebook'])): ?>
        <a href="<?= htmlspecialchars($s['social_facebook']) ?>" target="_blank" rel="noopener" class="ss-cta-btn ss-cta-fb">
          <i class="fab fa-facebook"></i> Paj Facebook
        </a>
        <?php endif; ?>
        <?php if (!empty($s['social_instagram'])): ?>
        <a href="<?= htmlspecialchars($s['social_instagram']) ?>" target="_blank" rel="noopener" class="ss-cta-btn ss-cta-ig">
          <i class="fab fa-instagram"></i> Instagram
        </a>
        <?php endif; ?>
      </div>

    </div><!-- /sidebar -->

    <!-- ══ MAIN: Pwodui ══ -->
    <div>
      <div class="ss-section-title">
        <span><i class="fas fa-box-open" style="color:var(--gold);margin-right:6px"></i> Pwodui disponib</span>
        <span style="font-size:.78rem;font-weight:600;text-transform:none;letter-spacing:0"><?= $totalProds ?> atik</span>
      </div>

      <?php if (!empty($prods)): ?>
      <div class="ss-prod-grid">
        <?php foreach ($prods as $p): ?>
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= urlencode($p['id']) ?>" class="ss-prod-card">
          <?php if (!empty($p['image'])): ?>
            <img src="<?= htmlspecialchars($p['image']) ?>" class="ss-prod-img"
                 alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy"
                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
            <div class="ss-prod-img-ph" style="display:none">📦</div>
          <?php else: ?>
            <div class="ss-prod-img-ph">📦</div>
          <?php endif; ?>
          <div class="ss-prod-info">
            <div class="ss-prod-name"><?= htmlspecialchars($p['name']) ?></div>
            <div class="ss-prod-price">HTG <?= number_format((float)$p['price'], 0, '.', ',') ?></div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if ($totalProds > 24): ?>
      <div style="text-align:center;margin-top:20px">
        <a href="<?= SITE_URL ?>/frontend/pages/products.php?seller=<?= urlencode($s['id']) ?>"
           style="display:inline-flex;align-items:center;gap:7px;border:1.5px solid var(--border-lt);color:var(--gold);padding:10px 22px;border-radius:10px;font-weight:700;font-size:.85rem;transition:var(--t)"
           onmouseover="this.style.background='rgba(201,168,76,.08)'"
           onmouseout="this.style.background=''">
          <i class="fas fa-th"></i> Wè tout <?= $totalProds ?> pwodui
        </a>
      </div>
      <?php endif; ?>

      <?php else: ?>
      <div class="ss-empty">
        <i class="fas fa-box-open"></i>
        <p style="font-weight:700;color:var(--gray-lt);margin-bottom:6px">Pa gen pwodui pou kounye a</p>
        <p>Vandè sa a pako ajoute pwodui. Tcheke pita!</p>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /layout -->
</div>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>