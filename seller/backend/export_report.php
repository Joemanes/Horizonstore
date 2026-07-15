<?php
/**
 * HorizonStore — Rapò Pwofesyonèl Vandè (Estòk + Vant)
 * seller/backend/export_report.php
 *
 * Jenere yon rapò detaye — Rezime Ekzekitif, Analiz pa Kategori,
 * Top Vant, Alèt Estòk, Istorik Kòmann ak Sentèz Finansye —
 * ak non biznis vandè a ak logo li, telechajab an PDF, Word oswa Excel.
 *
 * Paramèt GET:
 *   periode = daily | weekly | monthly | quarterly | semiannual | annual | custom
 *   format  = pdf | docx | xlsx
 *   rlang   = ht | fr | en | es    (lang rapò a — pa itilize 'lang', li rezève)
 *   date    = YYYY-MM-DD           (si periode=daily)
 *   week    = YYYY-Www             (si periode=weekly, ex: 2026-W27)
 *   month   = YYYY-MM              (si periode=monthly)
 *   year    = YYYY, quarter = 1-4  (si periode=quarterly)
 *   year    = YYYY, half = 1-2     (si periode=semiannual)
 *   year    = YYYY                 (si periode=annual)
 *   start=YYYY-MM-DD & end=YYYY-MM-DD (si periode=custom)
 */

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/report_i18n.php';
requireSeller();

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

$periode = $_GET['periode'] ?? 'monthly';
$format  = $_GET['format']  ?? 'pdf';
// NB: pou rapò a, itilize 'rlang' (pa 'lang') — 'lang' rezève pou switch lang jeneral
// sit la (gade functions.php), ki t ap kraze/reset chwa lang rapò a chak fwa.
$lang    = $_GET['rlang']   ?? $_GET['lang'] ?? 'ht';
$L       = hs_report_labels($lang);

/* ══════════════════════════════════════════════════════════════
   1) DETÈMINE ENTÈVAL DAT LA + YON LIBÈLE LIZIB
   ══════════════════════════════════════════════════════════════ */
$moisLabels = $L['months'];

$today = new DateTime('now');
$rangeStart = null; $rangeEnd = null; $periodeLabel = ''; $periodeNonKout = '';

switch ($periode) {
    case 'daily':
        $d = $_GET['date'] ?? $today->format('Y-m-d');
        $rangeStart = DateTime::createFromFormat('Y-m-d', $d) ?: new DateTime('today');
        $rangeStart->setTime(0,0,0);
        $rangeEnd = (clone $rangeStart)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y');
        $periodeNonKout = $L['period_daily'];
        break;

    case 'weekly':
        $wk = $_GET['week'] ?? $today->format('o-\WW');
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
        $m = $_GET['month'] ?? $today->format('Y-m');
        $parts = explode('-', $m);
        $y = (int)($parts[0] ?? $today->format('Y'));
        $mo = (int)($parts[1] ?? $today->format('m'));
        $rangeStart = (new DateTime())->setDate($y,$mo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_monthly'], $moisLabels[$mo] ?? '', $y);
        break;

    case 'quarterly':
        $y = (int)($_GET['year'] ?? $today->format('Y'));
        $q = max(1, min(4, (int)($_GET['quarter'] ?? ceil((int)$today->format('n')/3))));
        $startMo = (($q-1)*3)+1;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+2 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_quarterly'], $q, $y);
        break;

    case 'semiannual':
        $y = (int)($_GET['year'] ?? $today->format('Y'));
        $h = (int)($_GET['half'] ?? ($today->format('n') <= 6 ? 1 : 2));
        $startMo = $h === 1 ? 1 : 7;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+5 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_semiannual'], ($h===1 ? $L['period_semiannual_h1'] : $L['period_semiannual_h2']), $y);
        break;

    case 'annual':
        $y = (int)($_GET['year'] ?? $today->format('Y'));
        $rangeStart = (new DateTime())->setDate($y,1,1)->setTime(0,0,0);
        $rangeEnd   = (new DateTime())->setDate($y,12,31)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_annual'], $y);
        break;

    case 'custom':
    default:
        $s = $_GET['start'] ?? $today->format('Y-m-01');
        $e = $_GET['end']   ?? $today->format('Y-m-d');
        $rangeStart = (DateTime::createFromFormat('Y-m-d', $s) ?: new DateTime('first day of this month'))->setTime(0,0,0);
        $rangeEnd   = (DateTime::createFromFormat('Y-m-d', $e) ?: new DateTime('today'))->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = $L['period_custom'];
        break;
}
$sqlStart = $rangeStart->format('Y-m-d H:i:s');
$sqlEnd   = $rangeEnd->format('Y-m-d H:i:s');

/* ══════════════════════════════════════════════════════════════
   2) IDANTITE BIZNIS VANDÈ A (pou branding rapò a)
   ══════════════════════════════════════════════════════════════ */
$storeName  = $seller['store_name'] ?? 'Vandè HorizonStore';
$storeCity  = trim(($seller['address_city'] ?? '') . (($seller['address_area'] ?? '') ? ', '.$seller['address_area'] : ''));
$storePhone = $seller['contact_phone'] ?? $seller['phone'] ?? '';
$storeEmail = $seller['contact_email'] ?? '';
$storeNif   = $seller['nif_number'] ?? '';

$logoLocalPath = null;
$logoUrl       = $seller['store_logo'] ?? null;
if (!empty($logoUrl)) {
    $candidate = str_replace(UPLOAD_URL, UPLOAD_PATH, $logoUrl);
    if (is_file($candidate)) $logoLocalPath = $candidate;
}

/* ══════════════════════════════════════════════════════════════
   3) REZIME EKZEKITIF
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT COUNT(*) AS nb_actifs,
           COALESCE(SUM(stock*price),0) AS valeur_stock,
           SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS ruptures,
           SUM(CASE WHEN stock > 0 AND stock <= COALESCE(low_stock_alert,5) THEN 1 ELSE 0 END) AS stock_bas
    FROM products
    WHERE seller_id = ? AND is_active = 1 AND admin_blocked = 0
");
$q->execute([$sid]);
$resume = $q->fetch(PDO::FETCH_ASSOC) ?: ['nb_actifs'=>0,'valeur_stock'=>0,'ruptures'=>0,'stock_bas'=>0];

$q = $db->prepare("
    SELECT COALESCE(SUM(oi.price*oi.quantity),0) AS valeur_vendue,
           COALESCE(SUM(oi.quantity),0)           AS unites_vendues,
           COUNT(DISTINCT o.id)                    AS nb_commandes
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE oi.seller_id = ? AND o.status = 'DELIVERED'
      AND o.created_at BETWEEN ? AND ?
");
$q->execute([$sid, $sqlStart, $sqlEnd]);
$ventes = $q->fetch(PDO::FETCH_ASSOC) ?: ['valeur_vendue'=>0,'unites_vendues'=>0,'nb_commandes'=>0];

$q = $db->prepare("SELECT COUNT(*) FROM products WHERE seller_id=? AND is_active=1 AND admin_blocked=0");
$q->execute([$sid]);
$q2 = $db->prepare("
    SELECT COUNT(DISTINCT o.id) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE oi.seller_id=? AND o.status IN ('PENDING','PROCESSING','SHIPPED') AND o.created_at BETWEEN ? AND ?
");
$q2->execute([$sid, $sqlStart, $sqlEnd]);
$commandesEnCours = (int)$q2->fetchColumn();

$q3 = $db->prepare("
    SELECT COUNT(DISTINCT o.id) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE oi.seller_id=? AND o.status='CANCELLED' AND o.created_at BETWEEN ? AND ?
");
$q3->execute([$sid, $sqlStart, $sqlEnd]);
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
    WHERE p.seller_id = ? AND p.is_active = 1 AND p.admin_blocked = 0
    GROUP BY cat_id, cat_name, cat_icon
    ORDER BY valeur_stock DESC
");
$q->execute([$sid]);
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
    WHERE oi.seller_id = ? AND o.status = 'DELIVERED' AND o.created_at BETWEEN ? AND ?
    GROUP BY cat_id
");
$q->execute([$sid, $sqlStart, $sqlEnd]);
$ventesParCat = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $ventesParCat[$r['cat_id']] = $r; }

foreach ($categories as &$c) {
    $v = $ventesParCat[$c['cat_id']] ?? ['unites_vendues'=>0,'valeur_vendue'=>0];
    $c['unites_vendues'] = (int)$v['unites_vendues'];
    $c['valeur_vendue']  = (float)$v['valeur_vendue'];
}
unset($c);

/* ══════════════════════════════════════════════════════════════
   5) TOP VANT (peryòd la)
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT p.title, COALESCE(cc.name,'—') AS category,
           SUM(oi.quantity) AS qte_vendue, SUM(oi.price*oi.quantity) AS revenu
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN categories cc ON cc.id = p.category_id
    WHERE oi.seller_id = ? AND o.status = 'DELIVERED' AND o.created_at BETWEEN ? AND ?
    GROUP BY oi.product_id, p.title, cc.name
    ORDER BY qte_vendue DESC
    LIMIT 10
");
$q->execute([$sid, $sqlStart, $sqlEnd]);
$topVentes = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($topVentes as &$t) {
    $t['qte_vendue'] = (int)$t['qte_vendue'];
    $t['revenu']     = (float)$t['revenu'];
}
unset($t);

/* ══════════════════════════════════════════════════════════════
   6) PWODUI AN ALÈT (ruptures + stock bas)
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT p.title, COALESCE(c.name,'—') AS category, p.stock,
           COALESCE(p.low_stock_alert,5) AS seuil, p.price
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.seller_id = ? AND p.is_active = 1 AND p.admin_blocked = 0
      AND p.stock <= COALESCE(p.low_stock_alert,5)
    ORDER BY p.stock ASC
    LIMIT 50
");
$q->execute([$sid]);
$alertes = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($alertes as &$a) {
    $a['stock'] = (int)$a['stock'];
    $a['seuil'] = (int)$a['seuil'];
    $a['price'] = (float)$a['price'];
}
unset($a);

/* ══════════════════════════════════════════════════════════════
   7) ISTORIK KÒMANN (peryòd la) — limite pou rapò a rete lizib
   ══════════════════════════════════════════════════════════════ */
$q = $db->prepare("
    SELECT o.created_at, o.order_number, p.title AS produit, oi.quantity, oi.price,
           (oi.price*oi.quantity) AS total_ligne, o.status
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN products p ON p.id = oi.product_id
    WHERE oi.seller_id = ? AND o.created_at BETWEEN ? AND ? AND o.status <> 'CANCELLED'
    ORDER BY o.created_at DESC
    LIMIT 300
");
$q->execute([$sid, $sqlStart, $sqlEnd]);
$mouvements = $q->fetchAll(PDO::FETCH_ASSOC);
foreach ($mouvements as &$m) {
    $m['quantity']    = (int)$m['quantity'];
    $m['price']       = (float)$m['price'];
    $m['total_ligne'] = (float)$m['total_ligne'];
}
unset($m);

$q = $db->prepare("
    SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE oi.seller_id=? AND o.created_at BETWEEN ? AND ? AND o.status <> 'CANCELLED'
");
$q->execute([$sid, $sqlStart, $sqlEnd]);
$totalMouvements = (int)$q->fetchColumn();

/* ══════════════════════════════════════════════════════════════
   8) SENTÈZ FINANSYÈ
   ══════════════════════════════════════════════════════════════ */
$commissionRate = (float)($seller['commission_rate'] ?? COMMISSION_RATE ?? 10);
$commissionEstime = round(((float)$ventes['valeur_vendue']) * ($commissionRate/100), 2);
$revenuNetEstime  = round(((float)$ventes['valeur_vendue']) - $commissionEstime, 2);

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
        'commission_rate'   => $commissionRate,
        'commission_estime' => $commissionEstime,
        'revenu_net_estime' => $revenuNetEstime,
    ],
];

$baseFilename = 'rapport_' . preg_replace('/[^a-z0-9]+/i','_', $storeName) . '_' . $rangeStart->format('Ymd') . '_' . $rangeEnd->format('Ymd');

require __DIR__ . '/report_renderers/render_' . (in_array($format,['pdf','docx','xlsx']) ? $format : 'pdf') . '.php';