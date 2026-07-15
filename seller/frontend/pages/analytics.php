<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

// Peryòd
$period = $_GET['period'] ?? '30';
$days   = in_array($period, ['7','30','90','365']) ? (int)$period : 30;
$since  = date('Y-m-d', strtotime("-{$days} days"));

// Revni total
$revStmt = $db->prepare("SELECT COALESCE(SUM(oi.price * oi.quantity),0) AS rev, COUNT(DISTINCT o.id) AS cnt, SUM(oi.quantity) AS units FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=? AND o.status='DELIVERED' AND o.created_at >= ?");
$revStmt->execute([$sid, $since]);
$rev = $revStmt->fetch();

// Kòmand total (tout statut)
$ordStmt = $db->prepare("SELECT COUNT(DISTINCT o.id) AS total, SUM(CASE WHEN o.status='DELIVERED' THEN 1 ELSE 0 END) AS delivered, SUM(CASE WHEN o.status='CANCELLED' THEN 1 ELSE 0 END) AS cancelled FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=? AND o.created_at >= ?");
$ordStmt->execute([$sid, $since]);
$ords = $ordStmt->fetch();

// Vye peryòd pou konparezon
$prevSince = date('Y-m-d', strtotime("-" . ($days*2) . " days"));
$prevRevStmt = $db->prepare("SELECT COALESCE(SUM(oi.price * oi.quantity),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=? AND o.status='DELIVERED' AND o.created_at BETWEEN ? AND ?");
$prevRevStmt->execute([$sid, $prevSince, $since]);
$prevRev = (float)$prevRevStmt->fetchColumn();
$curRev  = (float)$rev['rev'];
$revDiff = $prevRev > 0 ? round((($curRev - $prevRev) / $prevRev) * 100, 1) : 0;

// Vizit pwodui
$viewStmt = $db->prepare("SELECT COALESCE(SUM(views),0) FROM products WHERE seller_id=?");
$viewStmt->execute([$sid]);
$totalViews = (int)$viewStmt->fetchColumn();

// Pwodui ki pi vann
$topProds = $db->prepare("SELECT p.id, p.title, p.images, SUM(oi.quantity) AS sold, SUM(oi.price*oi.quantity) AS revenue, COALESCE(p.avg_rating,p.rating,0) AS rating FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=? AND o.status='DELIVERED' AND o.created_at >= ? GROUP BY p.id ORDER BY sold DESC LIMIT 8");
$topProds->execute([$sid, $since]);
$topProds = $topProds->fetchAll();

// Grafik — vant pa jou (7 dènye jou)
$chartData = [];
for ($i = min($days,30)-1; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-{$i} days"));
    $cs  = $db->prepare("SELECT COALESCE(SUM(oi.price*oi.quantity),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=? AND o.status='DELIVERED' AND DATE(o.created_at)=?");
    $cs->execute([$sid, $day]);
    $chartData[] = ['date' => date('d/m', strtotime($day)), 'rev' => (float)$cs->fetchColumn()];
}

// Depatman pi aktif
$deptStmt = $db->prepare("SELECT a.department, COUNT(*) AS cnt, SUM(o.total) AS rev FROM orders o JOIN addresses a ON o.address_id=a.id JOIN order_items oi ON oi.order_id=o.id WHERE oi.seller_id=? AND o.status='DELIVERED' AND o.created_at >= ? GROUP BY a.department ORDER BY cnt DESC LIMIT 5");
$deptStmt->execute([$sid, $since]);
$depts = $deptStmt->fetchAll();

// Taux de conversion
$totalVisitorsEst = $totalViews ?: 1;
$convRate = $totalVisitorsEst > 0 ? round(($ords['delivered']/max($totalVisitorsEst,1))*100, 2) : 0;

// Nòt mwayèn
$ratingStmt = $db->prepare("SELECT COALESCE(AVG(r.rating),0) AS avg, COUNT(*) AS cnt FROM reviews r JOIN products p ON p.id=r.product_id WHERE p.seller_id=? AND r.status='APPROVED'");
$ratingStmt->execute([$sid]);
$rating = $ratingStmt->fetch();

$pageTitle = t('an_page_title');
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.an-wrap{max-width:1200px;margin:28px auto;padding:0 16px}
.an-hero{background:linear-gradient(135deg,#0b1523,#1a2433);border:1px solid var(--border);border-radius:16px;padding:24px;margin-bottom:24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px}
.an-hero h2{font-size:1.3rem;font-weight:800}
.period-tabs{display:flex;gap:6px}
.period-tab{padding:6px 14px;border-radius:20px;font-size:.8rem;font-weight:700;border:1.5px solid var(--border);color:var(--gray-lt);text-decoration:none;transition:all .2s}
.period-tab:hover,.period-tab.active{border-color:var(--gold);color:var(--gold);background:rgba(201,168,76,.07)}
.kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:24px}
.kpi-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;position:relative;overflow:hidden}
.kpi-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
.kpi-card.gold::before{background:var(--gold)}
.kpi-card.blue::before{background:#4285f4}
.kpi-card.purple::before{background:#9c27b0}
.kpi-card.green::before{background:#4caf7d}
.kpi-label{font-size:.75rem;color:var(--gray-lt);text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px}
.kpi-value{font-size:1.7rem;font-weight:900;color:#f0f0f0;line-height:1;margin-bottom:6px}
.kpi-delta{font-size:.75rem;font-weight:700}
.kpi-delta.up{color:#4caf7d}
.kpi-delta.down{color:#e05252}
.kpi-delta.flat{color:var(--gray)}
.chart-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:22px;margin-bottom:20px}
.chart-card h3{font-size:.95rem;font-weight:700;margin-bottom:18px;display:flex;align-items:center;gap:8px}
.bar-chart{display:flex;align-items:flex-end;gap:4px;height:160px;border-bottom:1px solid var(--border);padding-bottom:8px;overflow-x:auto}
.bar-col{flex:1;min-width:24px;display:flex;flex-direction:column;align-items:center;gap:4px;height:100%}
.bar-fill{width:100%;background:linear-gradient(180deg,var(--gold),rgba(201,168,76,.4));border-radius:4px 4px 0 0;transition:height .6s;min-height:2px;cursor:pointer;position:relative}
.bar-fill:hover::after{content:attr(data-val);position:absolute;top:-28px;left:50%;transform:translateX(-50%);background:var(--dark-1);color:var(--gold);font-size:.65rem;font-weight:700;padding:3px 7px;border-radius:6px;white-space:nowrap}
.bar-lbl{font-size:.6rem;color:var(--gray);white-space:nowrap}
.top-table{width:100%;border-collapse:collapse}
.top-table th{text-align:left;font-size:.75rem;color:var(--gray-lt);text-transform:uppercase;padding:0 10px 10px;border-bottom:1px solid var(--border)}
.top-table td{padding:12px 10px;border-bottom:1px solid rgba(255,255,255,.04);font-size:.85rem;vertical-align:middle}
.top-table tr:last-child td{border:none}
.top-table img{width:40px;height:40px;object-fit:cover;border-radius:7px}
.rank-badge{width:26px;height:26px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;color:#1a1a1a}
.an-two-col{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px}
@media(max-width:700px){.an-two-col{grid-template-columns:1fr}}
.dept-bar{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.dept-bar .lbl{min-width:100px;font-size:.83rem;color:var(--gray-lt)}
.dept-bar .track{flex:1;height:8px;background:var(--border);border-radius:4px;overflow:hidden}
.dept-bar .fill{height:100%;background:var(--gold);border-radius:4px;transition:width .8s}
.dept-bar .cnt{font-size:.78rem;color:var(--gray);min-width:40px;text-align:right}
</style>

<div class="an-wrap">
  <!-- HERO -->
  <div class="an-hero">
    <div>
      <h2><i class="fas fa-chart-line" style="color:var(--gold)"></i> <?= t('an_hero_title') ?></h2>
      <div style="font-size:.82rem;color:var(--gray-lt);margin-top:4px"><?= htmlspecialchars($seller['store_name']) ?></div>
    </div>
    <div class="period-tabs">
      <?php foreach (['7'=>t('an_period_7d'),'30'=>t('an_period_30d'),'90'=>t('an_period_3m'),'365'=>t('an_period_1y')] as $v=>$l): ?>
      <a href="?period=<?= $v ?>" class="period-tab <?= $period==$v?'active':'' ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- KPI CARDS -->
  <div class="kpi-grid">
    <div class="kpi-card gold">
      <div class="kpi-label">💰 <?= t('an_kpi_revenue') ?></div>
      <div class="kpi-value"><?= formatPrice($curRev) ?></div>
      <div class="kpi-delta <?= $revDiff>0?'up':($revDiff<0?'down':'flat') ?>">
        <?= $revDiff>0?'▲':'▼' ?> <?= abs($revDiff) ?>% <?= t('an_vs_prev_period') ?>
      </div>
    </div>
    <div class="kpi-card blue">
      <div class="kpi-label">📦 <?= t('an_kpi_delivered') ?></div>
      <div class="kpi-value"><?= number_format($ords['delivered']) ?></div>
      <div class="kpi-delta flat"><?= $ords['total'] ?> <?= t('an_total') ?> • <?= $ords['cancelled'] ?> <?= t('an_cancelled') ?></div>
    </div>
    <div class="kpi-card purple">
      <div class="kpi-label">📦 <?= t('an_kpi_items_sold') ?></div>
      <div class="kpi-value"><?= number_format($rev['units'] ?? 0) ?></div>
      <div class="kpi-delta flat"><?= t('an_avg_abbr') ?> <?= $ords['delivered']>0?round($rev['units']/$ords['delivered'],1):0 ?> <?= t('an_per_order') ?></div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-label">👁️ <?= t('an_kpi_views') ?></div>
      <div class="kpi-value"><?= number_format($totalViews) ?></div>
      <div class="kpi-delta flat"><?= t('an_conv_abbr') ?> <?= $convRate ?>%</div>
    </div>
    <div class="kpi-card gold">
      <div class="kpi-label">⭐ <?= t('an_kpi_avg_rating') ?></div>
      <div class="kpi-value"><?= number_format($rating['avg'],1) ?></div>
      <div class="kpi-delta flat"><?= $rating['cnt'] ?> <?= t('an_reviews_word') ?></div>
    </div>
  </div>

  <!-- GRAFIK VANT -->
  <div class="chart-card">
    <h3><i class="fas fa-chart-bar" style="color:var(--gold)"></i> <?= t('an_chart_title') ?> (<?= min($days,30) ?> <?= t('an_last_days') ?>)</h3>
    <?php
    $maxRev = max(array_column($chartData,'rev') ?: [1]);
    if ($maxRev == 0) $maxRev = 1;
    ?>
    <div class="bar-chart">
      <?php foreach ($chartData as $cd): ?>
      <div class="bar-col">
        <div class="bar-fill" 
             style="height:<?= round(($cd['rev']/$maxRev)*140) ?>px"
             data-val="<?= formatPrice($cd['rev']) ?>"></div>
        <span class="bar-lbl"><?= $cd['date'] ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="an-two-col">
    <!-- TOP PWODUI -->
    <div class="chart-card" style="margin-bottom:0">
      <h3><i class="fas fa-trophy" style="color:var(--gold)"></i> <?= t('an_top_products_title') ?></h3>
      <?php if (empty($topProds)): ?>
      <div style="color:var(--gray);text-align:center;padding:24px;font-size:.85rem"><?= t('an_no_sales_period') ?></div>
      <?php else: ?>
      <table class="top-table">
        <thead><tr><th><?= t('an_th_rank') ?></th><th><?= t('an_th_product') ?></th><th><?= t('an_th_sold') ?></th><th><?= t('an_th_revenue') ?></th></tr></thead>
        <tbody>
        <?php foreach ($topProds as $i => $p):
          $imgs  = json_decode($p['images']??'[]',true);
          $thumb = !empty($imgs[0]) ? (str_starts_with($imgs[0],'http')?$imgs[0]:SITE_URL.'/uploads/'.$imgs[0]) : SITE_URL.'/assets/img/no-img.png';
          $rankColors = ['#FFD700','#C0C0C0','#CD7F32'];
          $rankColor  = $rankColors[$i] ?? 'var(--border)';
        ?>
        <tr>
          <td><span class="rank-badge" style="background:<?= $rankColor ?>"><?= $i+1 ?></span></td>
          <td style="display:flex;align-items:center;gap:8px">
            <img src="<?= htmlspecialchars($thumb) ?>" alt="">
            <span style="font-size:.82rem"><?= htmlspecialchars(mb_substr($p['title'],0,30)) ?>...</span>
          </td>
          <td style="font-weight:700;color:var(--gold)"><?= $p['sold'] ?></td>
          <td style="font-size:.82rem;color:var(--gray-lt)"><?= formatPrice($p['revenue']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- DEPATMAN -->
    <div class="chart-card" style="margin-bottom:0">
      <h3><i class="fas fa-map-marker-alt" style="color:var(--gold)"></i> <?= t('an_top_departments_title') ?></h3>
      <?php if (empty($depts)): ?>
      <div style="color:var(--gray);text-align:center;padding:24px;font-size:.85rem"><?= t('an_no_data_period') ?></div>
      <?php else:
        $maxDeptCnt = max(array_column($depts,'cnt') ?: [1]);
      ?>
      <?php foreach ($depts as $d): ?>
      <div class="dept-bar">
        <span class="lbl"><?= htmlspecialchars($d['department'] ?: t('an_other')) ?></span>
        <div class="track"><div class="fill" style="width:<?= round(($d['cnt']/$maxDeptCnt)*100) ?>%"></div></div>
        <span class="cnt"><?= $d['cnt'] ?> <?= t('an_orders_word') ?></span>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- RAPÒ PWOFESYONÈL -->
  <div style="background:linear-gradient(135deg,#0b1523,#1a2433);border:1px solid var(--gold);border-radius:14px;padding:22px;margin-top:20px;display:flex;gap:16px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div>
      <div style="font-weight:800;font-size:1rem;color:var(--gold)">📑 <?= t('an_report_title') ?></div>
      <div style="font-size:.82rem;color:var(--gray-lt);margin-top:4px;max-width:420px">
        <?= t('an_report_desc') ?>
      </div>
    </div>
    <a href="<?= SITE_URL ?>/seller/frontend/pages/reports.php" class="btn btn-primary btn-sm" style="text-decoration:none">
      <i class="fas fa-file-export"></i> <?= t('an_go_to_report') ?>
    </a>
  </div>

  <!-- AKSYON RAPID -->
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;margin-top:14px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div>
      <div style="font-weight:700;font-size:.95rem">📊 <?= t('an_quick_export_title') ?></div>
      <div style="font-size:.8rem;color:var(--gray-lt)"><?= t('an_quick_export_desc') ?></div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a href="<?= SITE_URL ?>/seller/backend/export_orders.php?format=csv&period=<?= $days ?>" class="btn btn-outline btn-sm">
        <i class="fas fa-download"></i> <?= t('an_export_csv') ?>
      </a>
      <a href="<?= SITE_URL ?>/seller/frontend/pages/orders.php" class="btn btn-primary btn-sm">
        <i class="fas fa-box"></i> <?= t('an_view_orders') ?>
      </a>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>