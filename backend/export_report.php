<?php
/**
 * HorizonStore — Rapò Pwofesyonèl Admin (Estòk + Vant)
 * admin/backend/export_report.php
 *
 * Menm jenerasyon rapò ak sistèm vandè a, men pou Admin:
 *   - seller_id  = '' oswa 'all'  → rapò GLOBAL pou tout platfòm nan
 *   - seller_id  = <id>           → rapò pou YON sèl vandè (menm kontni ak seller/reports)
 *
 * Paramèt GET:
 *   seller_id = '' | 'all' | <id vandè>
 *   periode   = daily | weekly | monthly | quarterly | semiannual | annual | custom
 *   format    = pdf | docx | xlsx
 *   rlang     = ht | fr | en | es
 *   (dat: menm paramèt ak seller/backend/export_report.php)
 */

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/report_i18n.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
}

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$db = getDB();

/* ══════════════════════════════════════════════════════════════
   0) VANDÈ ESPESIFIK OSWA TOUT PLATFÒM NAN?
   ══════════════════════════════════════════════════════════════ */
$sellerIdParam = trim((string)($_REQUEST['seller_id'] ?? ''));
$isPlatform    = ($sellerIdParam === '' || $sellerIdParam === 'all');

$seller = null;
if (!$isPlatform) {
    $q = $db->prepare("SELECT * FROM sellers WHERE id = ?");
    $q->execute([$sellerIdParam]);
    $seller = $q->fetch(PDO::FETCH_ASSOC);
    if (!$seller) { $isPlatform = true; } // si vandè a pa jwenn, tonbe sou rapò global la
}
$sid = $isPlatform ? null : (int)$seller['id'];
if ($isPlatform) $seller = ['store_logo' => '']; // itilize pa render_pdf.php kòm fallback

$periode = $_REQUEST['periode'] ?? 'monthly';
$format  = $_REQUEST['format']  ?? 'pdf';
$lang    = $_REQUEST['rlang']   ?? $_REQUEST['lang'] ?? 'ht';
$L       = hs_report_labels($lang);

/* ══════════════════════════════════════════════════════════════
   1) DETÈMINE ENTÈVAL DAT LA + YON LIBÈLE LIZIB
   ══════════════════════════════════════════════════════════════ */
$moisLabels = $L['months'];

$today = new DateTime('now');
$rangeStart = null; $rangeEnd = null; $periodeLabel = ''; $periodeNonKout = '';

switch ($periode) {
    case 'daily':
        $d = $_REQUEST['date'] ?? $today->format('Y-m-d');
        $rangeStart = DateTime::createFromFormat('Y-m-d', $d) ?: new DateTime('today');
        $rangeStart->setTime(0,0,0);
        $rangeEnd = (clone $rangeStart)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y');
        $periodeNonKout = $L['period_daily'];
        break;

    case 'weekly':
        $wk = $_REQUEST['week'] ?? $today->format('o-\WW');
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', $wk, $mch)) {
            $wy = (int)$mch[1];
            $ww = max(1, min(53, (int)$mch[2]));
        } else {
            $wy = (int)$today->format('o');
            $ww = (int)$today->format('W');
        }
        $rangeStart = (new DateTime())->setISODate($wy, $ww, 1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+6 days')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_weekly'], $ww, $wy);
        break;

    case 'monthly':
        $m = $_REQUEST['month'] ?? $today->format('Y-m');
        $parts = explode('-', $m);
        $y = (int)($parts[0] ?? $today->format('Y'));
        $mo = (int)($parts[1] ?? $today->format('m'));
        $rangeStart = (new DateTime())->setDate($y,$mo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_monthly'], $moisLabels[$mo] ?? '', $y);
        break;

    case 'quarterly':
        $y = (int)($_REQUEST['year'] ?? $today->format('Y'));
        $q = max(1, min(4, (int)($_REQUEST['quarter'] ?? ceil((int)$today->format('n')/3))));
        $startMo = (($q-1)*3)+1;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+2 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_quarterly'], $q, $y);
        break;

    case 'semiannual':
        $y = (int)($_REQUEST['year'] ?? $today->format('Y'));
        $h = (int)($_REQUEST['half'] ?? ($today->format('n') <= 6 ? 1 : 2));
        $startMo = $h === 1 ? 1 : 7;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+5 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_semiannual'], ($h===1 ? $L['period_semiannual_h1'] : $L['period_semiannual_h2']), $y);
        break;

    case 'annual':
        $y = (int)($_REQUEST['year'] ?? $today->format('Y'));
        $rangeStart = (new DateTime())->setDate($y,1,1)->setTime(0,0,0);
        $rangeEnd   = (new DateTime())->setDate($y,12,31)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_annual'], $y);
        break;

    case 'custom':
    default:
        $s = $_REQUEST['start'] ?? $today->format('Y-m-01');
        $e = $_REQUEST['end']   ?? $today->format('Y-m-d');
        $rangeStart = (DateTime::createFromFormat('Y-m-d', $s) ?: new DateTime('first day of this month'))->setTime(0,0,0);
        $rangeEnd   = (DateTime::createFromFormat('Y-m-d', $e) ?: new DateTime('today'))->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = $L['period_custom'];
        break;
}
$sqlStart = $rangeStart->format('Y-m-d H:i:s');
$sqlEnd   = $rangeEnd->format('Y-m-d H:i:s');

/* ══════════════════════════════════════════════════════════════
   2) IDANTITE (biznis vandè a, OSWA HorizonStore pou rapò global)
   ══════════════════════════════════════════════════════════════ */
if ($isPlatform) {
    $storeName  = 'HorizonStore — Rapò Platfòm Global';
    $storeCity  = 'Ayiti';
    $storePhone = '';
    $storeEmail = '';
    $storeNif   = '';
    $logoLocalPath = null;
    $siteLogoCandidate = __DIR__ . '/../../assets/images/hs_logo.png';
    if (is_file($siteLogoCandidate)) $logoLocalPath = $siteLogoCandidate;
} else {
    $storeName  = $seller['store_name'] ?? 'Vandè HorizonStore';
    $storeCity  = trim(($seller['address_city'] ?? '') . (($seller['address_area'] ?? '') ? ', '.$seller['address_area'] : ''));
    $storePhone = $seller['contact_phone'] ?? $seller['phone'] ?? '';
    $storeEmail = $seller['contact_email'] ?? '';
    $storeNif   = $seller['nif_number'] ?? '';
    $logoLocalPath = null;
    $logoUrl = $seller['store_logo'] ?? null;
    if (!empty($logoUrl)) {
        $candidate = str_replace(UPLOAD_URL, UPLOAD_PATH, $logoUrl);
        if (is_file($candidate)) $logoLocalPath = $candidate;
    }
}

/* Fragman SQL pou filtre pa vandè (vid si rapò global) */
$fSellerProd = $isPlatform ? "" : " AND p.seller_id = ? ";
$fSellerProdFlat = $isPlatform ? "" : " AND seller_id = ? ";
$fSellerOi   = $isPlatform ? "" : " AND oi.seller_id = ? ";
$pSeller     = $isPlatform ? [] : [$sid];

/* ══════════════════════════════════════════════════════════════
   2bis) SIYATI ELEKTWONIK ADMIN (siyen ak souri sou pad la)
   ══════════════════════════════════════════════════════════════ */
$signatureImagePath = null;
$signatureDataUri = $_POST['signature_data'] ?? '';
if ($signatureDataUri && preg_match('/^data:image\/png;base64,(.+)$/', $signatureDataUri, $sm)) {
    $binary = base64_decode($sm[1]);
    if ($binary !== false && strlen($binary) > 0) {
        $tmpSig = tempnam(sys_get_temp_dir(), 'hs_sig_') . '.png';
        file_put_contents($tmpSig, $binary);
        $signatureImagePath = $tmpSig;
        register_shutdown_function(function() use ($tmpSig) {
            if (is_file($tmpSig)) @unlink($tmpSig);
        });
    }
}
$adminUser       = currentUser();
$adminSignerName = trim(($adminUser['prenom'] ?? '') . ' ' . ($adminUser['name'] ?? ''));
if ($adminSignerName === '') $adminSignerName = 'Admin HorizonStore';

/* ══════════════════════════════════════════════════════════════
   3) REZIME EKZEKITIF
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT COUNT(*) AS nb_actifs,
           COALESCE(SUM(stock*price),0) AS valeur_stock,
           SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS ruptures,
           SUM(CASE WHEN stock > 0 AND stock <= COALESCE(low_stock_alert,5) THEN 1 ELSE 0 END) AS stock_bas
    FROM products
    WHERE is_active = 1 AND admin_blocked = 0 {$fSellerProdFlat}
");
$q->execute($pSeller);
$resume = $q->fetch(PDO::FETCH_ASSOC) ?: ['nb_actifs'=>0,'valeur_stock'=>0,'ruptures'=>0,'stock_bas'=>0];

// Pou rapò global la, kalkile komisyon an ak pwòp to chak vandè; pou yon sèl vandè, itilize to pa li a.
$q = $db->prepare("
    SELECT COALESCE(SUM(oi.price*oi.quantity),0) AS valeur_vendue,
           COALESCE(SUM(oi.quantity),0)           AS unites_vendues,
           COUNT(DISTINCT o.id)                    AS nb_commandes,
           COALESCE(SUM(oi.price*oi.quantity * COALESCE(s.commission_rate, ?)/100),0) AS commission_totale
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN sellers s ON s.id = oi.seller_id
    WHERE o.status = 'DELIVERED' AND o.created_at BETWEEN ? AND ? {$fSellerOi}
");
$q->execute(array_merge([COMMISSION_RATE, $sqlStart, $sqlEnd], $pSeller));
$ventes = $q->fetch(PDO::FETCH_ASSOC) ?: ['valeur_vendue'=>0,'unites_vendues'=>0,'nb_commandes'=>0,'commission_totale'=>0];

$q2 = $db->prepare("
    SELECT COUNT(DISTINCT o.id) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.status IN ('PENDING','PROCESSING','SHIPPED') AND o.created_at BETWEEN ? AND ? {$fSellerOi}
");
$q2->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$commandesEnCours = (int)$q2->fetchColumn();

$q3 = $db->prepare("
    SELECT COUNT(DISTINCT o.id) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.status='CANCELLED' AND o.created_at BETWEEN ? AND ? {$fSellerOi}
");
$q3->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$commandesAnile = (int)$q3->fetchColumn();

/* ══════════════════════════════════════════════════════════════
   4) ANALIZ PA KATEGORI (estòk aktyèl + vant nan peryòd la)
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT COALESCE(c.id,0) AS cat_id, COALESCE(c.name,'San Kategori') AS cat_name,
           COALESCE(c.icon,'📦') AS cat_icon,
           COUNT(p.id) AS nb_produits,
           COALESCE(SUM(p.stock),0) AS stock_total,
           COALESCE(SUM(p.stock*p.price),0) AS valeur_stock
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1 AND p.admin_blocked = 0 {$fSellerProd}
    GROUP BY cat_id, cat_name, cat_icon
    ORDER BY valeur_stock DESC
");
$q->execute($pSeller);
$categories = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($categories as &$c) {
    $c['nb_produits']  = (int)$c['nb_produits'];
    $c['stock_total']  = (int)$c['stock_total'];
    $c['valeur_stock'] = (float)$c['valeur_stock'];
}
unset($c);

$q = $db->prepare("
    SELECT COALESCE(c.id,0) AS cat_id,
           COALESCE(SUM(oi.quantity),0) AS unites_vendues,
           COALESCE(SUM(oi.price*oi.quantity),0) AS valeur_vendue
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE o.status = 'DELIVERED' AND o.created_at BETWEEN ? AND ? {$fSellerOi}
    GROUP BY cat_id
");
$q->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$ventesParCat = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $ventesParCat[$r['cat_id']] = $r; }

foreach ($categories as &$c) {
    $v = $ventesParCat[$c['cat_id']] ?? ['unites_vendues'=>0,'valeur_vendue'=>0];
    $c['unites_vendues'] = (int)$v['unites_vendues'];
    $c['valeur_vendue']  = (float)$v['valeur_vendue'];
}
unset($c);

/* ══════════════════════════════════════════════════════════════
   5) TOP VANT (peryòd la) — nan mòd global, non boutik la mete nan tit la
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT p.title, COALESCE(cc.name,'—') AS category, s.store_name,
           SUM(oi.quantity) AS qte_vendue, SUM(oi.price*oi.quantity) AS revenu
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN categories cc ON cc.id = p.category_id
    LEFT JOIN sellers s ON s.id = oi.seller_id
    WHERE o.status = 'DELIVERED' AND o.created_at BETWEEN ? AND ? {$fSellerOi}
    GROUP BY oi.product_id, p.title, cc.name, s.store_name
    ORDER BY qte_vendue DESC
    LIMIT 10
");
$q->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$topVentes = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($topVentes as &$t) {
    $t['qte_vendue'] = (int)$t['qte_vendue'];
    $t['revenu']     = (float)$t['revenu'];
    if ($isPlatform && !empty($t['store_name'])) {
        $t['title'] = ($t['title'] ?? '—') . ' — ' . $t['store_name'];
    }
    unset($t['store_name']);
}
unset($t);

/* ══════════════════════════════════════════════════════════════
   6) PWODUI AN ALÈT (ruptures + stock bas)
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT p.title, COALESCE(c.name,'—') AS category, p.stock,
           COALESCE(p.low_stock_alert,5) AS seuil, p.price, s.store_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN sellers s ON s.id = p.seller_id
    WHERE p.is_active = 1 AND p.admin_blocked = 0
      AND p.stock <= COALESCE(p.low_stock_alert,5) {$fSellerProd}
    ORDER BY p.stock ASC
    LIMIT 50
");
$q->execute($pSeller);
$alertes = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($alertes as &$a) {
    $a['stock'] = (int)$a['stock'];
    $a['seuil'] = (int)$a['seuil'];
    $a['price'] = (float)$a['price'];
    if ($isPlatform && !empty($a['store_name'])) {
        $a['title'] = ($a['title'] ?? '—') . ' — ' . $a['store_name'];
    }
    unset($a['store_name']);
}
unset($a);

/* ══════════════════════════════════════════════════════════════
   7) ISTORIK KÒMANN (peryòd la) — limite pou rapò a rete lizib
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT o.created_at, o.order_number, p.title AS produit, oi.quantity, oi.price,
           (oi.price*oi.quantity) AS total_ligne, o.status, s.store_name
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN sellers s ON s.id = oi.seller_id
    WHERE o.created_at BETWEEN ? AND ? AND o.status <> 'CANCELLED' {$fSellerOi}
    ORDER BY o.created_at DESC
    LIMIT 300
");
$q->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$mouvements = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($mouvements as &$m) {
    $m['quantity']    = (int)$m['quantity'];
    $m['price']       = (float)$m['price'];
    $m['total_ligne'] = (float)$m['total_ligne'];
    if ($isPlatform && !empty($m['store_name'])) {
        $m['produit'] = ($m['produit'] ?? '—') . ' — ' . $m['store_name'];
    }
    unset($m['store_name']);
}
unset($m);

$q = $db->prepare("
    SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at BETWEEN ? AND ? AND o.status <> 'CANCELLED' {$fSellerOi}
");
$q->execute(array_merge([$sqlStart, $sqlEnd], $pSeller));
$totalMouvements = (int)$q->fetchColumn();

/* ══════════════════════════════════════════════════════════════
   8) SENTÈZ FINANSYÈ
   ══════════════════════════════════════════════════════════════ */
if ($isPlatform) {
    $commissionRate   = null; // pa gen yon sèl to — chak vandè gen pwòp li
    $commissionEstime = round((float)$ventes['commission_totale'], 2);
} else {
    $commissionRate   = (float)($seller['commission_rate'] ?? COMMISSION_RATE ?? 10);
    $commissionEstime = round(((float)$ventes['valeur_vendue']) * ($commissionRate/100), 2);
}
$revenuNetEstime = round(((float)$ventes['valeur_vendue']) - $commissionEstime, 2);

/* ══════════════════════════════════════════════════════════════
   9) EMBALE TOUT DONE YO POU JENERATÈ FÒMA A
   ══════════════════════════════════════════════════════════════ */
$data = [
    'lang'             => $lang,
    'labels'           => $L,
    'store_name'       => $storeName,
    'store_city'       => $storeCity,
    'store_phone'      => $storePhone,
    'store_email'      => $storeEmail,
    'store_nif'        => $storeNif,
    'logo_path'        => $logoLocalPath,
    'periode_label'    => $periodeLabel,
    'periode_titre'    => $periodeNonKout,
    'genere_le'        => (new DateTime())->format('d/m/Y \\à H:i'),
    'resume' => [
        'nb_actifs'      => (int)$resume['nb_actifs'],
        'valeur_stock'   => (float)$resume['valeur_stock'],
        'ruptures'       => (int)$resume['ruptures'],
        'stock_bas'      => (int)$resume['stock_bas'],
        'valeur_vendue'  => (float)$ventes['valeur_vendue'],
        'unites_vendues' => (int)$ventes['unites_vendues'],
        'nb_commandes'   => (int)$ventes['nb_commandes'],
        'commandes_en_cours' => $commandesEnCours,
        'commandes_anile'    => $commandesAnile,
    ],
    'categories'   => $categories,
    'top_ventes'   => $topVentes,
    'alertes'      => $alertes,
    'mouvements'   => $mouvements,
    'total_mouvements' => $totalMouvements,
    'finance' => [
        'valeur_stock'      => (float)$resume['valeur_stock'],
        'valeur_vendue'     => (float)$ventes['valeur_vendue'],
        'commission_rate'   => $commissionRate ?? COMMISSION_RATE,
        'commission_estime' => $commissionEstime,
        'revenu_net_estime' => $revenuNetEstime,
    ],
    'signature' => $signatureImagePath ? [
        'image_path'  => $signatureImagePath,
        'signer_name' => $adminSignerName,
        'signed_at'   => (new DateTime())->format('d/m/Y \\à H:i'),
    ] : null,
];

$baseFilename = ($isPlatform ? 'rapport_platforme_horizonstore' : 'rapport_' . preg_replace('/[^a-z0-9]+/i','_', $storeName))
    . '_' . $rangeStart->format('Ymd') . '_' . $rangeEnd->format('Ymd');

require __DIR__ . '/../../seller/backend/report_renderers/render_' . (in_array($format,['pdf','docx','xlsx']) ? $format : 'pdf') . '.php';