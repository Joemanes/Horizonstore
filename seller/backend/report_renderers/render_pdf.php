<?php
/**
 * Render Rapò Vandè — PDF
 * Itilize done ki nan $data (soti nan export_report.php)
 */

// Chaje TCPDF si li disponib nan backend/libs/tcpdf (pou jenere yon vrè fichye .pdf
// olye de yon paj HTML ak yon bouton "Enprime / Sove kòm PDF")
if (!class_exists('TCPDF')) {
    $tcpdfAutoload = __DIR__ . '/../../../backend/libs/tcpdf/tcpdf.php';
    if (is_file($tcpdfAutoload)) require_once $tcpdfAutoload;
}
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$fmtN = fn($n) => number_format((float)$n, 0, ',', ' ');
$fmt2 = fn($n) => number_format((float)$n, 2, ',', ' ');

$L = $data['labels'] ?? hs_report_labels($data['lang'] ?? 'ht');
$statusLabels = [
    'PENDING'=>$L['status_PENDING'],'PROCESSING'=>$L['status_PROCESSING'],'SHIPPED'=>$L['status_SHIPPED'],
    'DELIVERED'=>$L['status_DELIVERED'],'CANCELLED'=>$L['status_CANCELLED'],'RETURNED'=>$L['status_RETURNED'],
];

/* ════════════════════════════════════════════════════════════
   TCPDF — si li disponib sou sèvè a
   ════════════════════════════════════════════════════════════ */
if (class_exists('TCPDF')) {
    $pdf = new TCPDF('P','mm','A4',true,'UTF-8',false);
    $pdf->SetCreator('HorizonStore');
    $pdf->SetTitle($data['periode_titre'] . ' — ' . $data['store_name']);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    $pdf->setFooterFont(['dejavusans','',7]);
    $pdf->SetMargins(14,14,14);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->AddPage();

    // ── En-tête / branding ──
    if (!empty($data['logo_path'])) {
        try { $pdf->Image($data['logo_path'], 14, 12, 20, 20, '', '', '', true, 300); } catch (\Throwable $e) {}
    }
    $logoOffset = !empty($data['logo_path']) ? 38 : 14;
    $pdf->SetXY($logoOffset, 12);
    $pdf->SetFont('dejavusans','B',15);
    $pdf->SetTextColor(20,30,50);
    $pdf->Cell(0,7, $data['store_name'], 0, 1, 'L');
    $pdf->SetX($logoOffset);
    $pdf->SetFont('dejavusans','',8.5);
    $pdf->SetTextColor(100,110,130);
    $meta = trim(implode('  ·  ', array_filter([$data['store_city'], $data['store_phone'], $data['store_email']])));
    $pdf->Cell(0,5, $meta ?: ' ', 0, 1, 'L');
    $pdf->Ln(3);

    $pdf->SetFillColor(15,23,42);
    $pdf->SetTextColor(255,255,255);
    $pdf->SetFont('dejavusans','B',13);
    $pdf->Cell(0,9, '  ' . $data['periode_titre'], 0, 1, 'L', true);
    $pdf->SetFont('dejavusans','',8.5);
    $pdf->SetFillColor(30,41,59);
    $pdf->Cell(0,6, '  ' . $L['lbl_period'] . ': ' . $data['periode_label'] . '   ·   ' . $L['lbl_generated_on'] . ': ' . $data['genere_le'], 0, 1, 'L', true);
    $pdf->Ln(4);

    // Banyè seksyon nimewote — pou bay rapò a yon estrikti klè ak vizib
    $hsSectionNum = 0;
    $hsSectionBanner = function($title) use ($pdf, &$hsSectionNum) {
        $hsSectionNum++;
        $pdf->SetFillColor(15,23,42);
        $pdf->Rect(14, $pdf->GetY(), 4, 8, 'F');
        $pdf->SetFillColor(241,245,249);
        $pdf->Rect(18, $pdf->GetY(), 178, 8, 'F');
        $pdf->SetXY(22, $pdf->GetY()+1);
        $pdf->SetFont('dejavusans','B',10.5); $pdf->SetTextColor(15,23,42);
        $pdf->Cell(170,6.5, $hsSectionNum . '. ' . mb_strtoupper($title), 0, 1, 'L');
        $pdf->Ln(2);
    };

    // ── 1. Rezime egzekitif ──
    $hsSectionBanner($L['sec_summary']);
    $r = $data['resume'];
    $cards = [
        [mb_strtoupper($L['kpi_active_products']), $fmtN($r['nb_actifs']), [37,99,235]],
        [mb_strtoupper($L['kpi_stock_value']).' (HTG)', $fmtN($r['valeur_stock']).' HTG', [22,163,74]],
        [mb_strtoupper($L['kpi_stockouts']), $fmtN($r['ruptures']), [220,38,38]],
        [mb_strtoupper($L['kpi_low_stock']), $fmtN($r['stock_bas']), [217,119,6]],
        [mb_strtoupper($L['kpi_sold_value']).' (HTG)', $fmtN($r['valeur_vendue']).' HTG', [22,163,74]],
        [mb_strtoupper($L['kpi_delivered_orders']), $fmtN($r['nb_commandes']), [37,99,235]],
    ];
    $cw = 60.6; $ch = 20; $x0 = $pdf->GetX(); $y0 = $pdf->GetY();
    foreach ($cards as $i => $c) {
        $col = $i % 3; $row = intdiv($i,3);
        $pdf->SetXY($x0 + $col*($cw+2), $y0 + $row*($ch+3));
        $pdf->SetFillColor(245,247,250);
        $pdf->Rect($pdf->GetX(), $pdf->GetY(), $cw, $ch, 'F');
        $pdf->SetDrawColor($c[2][0],$c[2][1],$c[2][2]);
        $pdf->Rect($pdf->GetX(), $pdf->GetY(), 1.2, $ch, 'F');
        $pdf->SetXY($pdf->GetX()+3, $pdf->GetY()+3);
        $pdf->SetFont('dejavusans','',7); $pdf->SetTextColor(100,110,130);
        $pdf->Cell($cw-5,4,$c[0],0,2);
        $pdf->SetX($x0 + $col*($cw+2)+3);
        $pdf->SetFont('dejavusans','B',11); $pdf->SetTextColor($c[2][0],$c[2][1],$c[2][2]);
        $pdf->Cell($cw-5,7,$c[1],0,2);
    }
    $pdf->SetXY($x0, $y0 + 2*($ch+3) + 2);
    $pdf->SetFont('dejavusans','',8); $pdf->SetTextColor(100,110,130);
    $pdf->Cell(0,6, "{$L['lbl_units_sold']}: {$r['unites_vendues']}   ·   {$L['lbl_orders_processing']}: {$r['commandes_en_cours']}   ·   {$L['lbl_orders_cancelled']}: {$r['commandes_anile']}", 0, 1);
    $pdf->Ln(3);

    // ── 2. Analiz pa kategori ──
    $hsSectionBanner($L['sec_categories']);
    $pdf->SetFont('dejavusans','B',7.5);
    $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
    $w = [50,20,22,32,22,34];
    foreach ([$L['th_category'],$L['th_products'],$L['th_stock'],$L['th_stock_value'],$L['th_sold'],$L['th_revenue_period']] as $i=>$h) $pdf->Cell($w[$i],7,$h,1,0,'C',true);
    $pdf->Ln();
    $pdf->SetFont('dejavusans','',7.5);
    foreach ($data['categories'] as $i => $c) {
        $bg = $i%2===0 ? [255,255,255] : [246,248,251];
        $pdf->SetFillColor(...$bg); $pdf->SetTextColor(30,41,59);
        $pdf->Cell($w[0],6.5, $c['cat_icon'].' '.mb_strimwidth($c['cat_name'],0,26,'…'),1,0,'L',true);
        $pdf->Cell($w[1],6.5, $c['nb_produits'],1,0,'C',true);
        $pdf->Cell($w[2],6.5, $fmtN($c['stock_total']),1,0,'C',true);
        $pdf->Cell($w[3],6.5, $fmtN($c['valeur_stock']),1,0,'C',true);
        $pdf->Cell($w[4],6.5, $c['unites_vendues'],1,0,'C',true);
        $pdf->Cell($w[5],6.5, $fmtN($c['valeur_vendue']),1,0,'C',true);
        $pdf->Ln();
    }
    $pdf->Ln(3);

    // ── 3. Top ventes ──
    if (!empty($data['top_ventes'])) {
        $hsSectionBanner($L['sec_top_sales']);
        $pdf->SetFont('dejavusans','B',7.5);
        $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
        $w2 = [70,40,25,45];
        foreach ([$L['th_product'],$L['th_category'],$L['th_qty_sold'],$L['th_revenue']] as $i=>$h) $pdf->Cell($w2[$i],7,$h,1,0,'C',true);
        $pdf->Ln();
        $pdf->SetFont('dejavusans','',7.5);
        foreach ($data['top_ventes'] as $i=>$t) {
            $bg = $i%2===0 ? [255,255,255] : [246,248,251];
            $pdf->SetFillColor(...$bg); $pdf->SetTextColor(30,41,59);
            $pdf->Cell($w2[0],6.5, mb_strimwidth($t['title'],0,40,'…'),1,0,'L',true);
            $pdf->Cell($w2[1],6.5, mb_strimwidth($t['category'],0,22,'…'),1,0,'C',true);
            $pdf->Cell($w2[2],6.5, $t['qte_vendue'],1,0,'C',true);
            $pdf->Cell($w2[3],6.5, $fmtN($t['revenu']),1,0,'C',true);
            $pdf->Ln();
        }
        $pdf->Ln(3);
    }

    // ── 4. Alèt estòk ──
    $hsSectionBanner($L['sec_alerts']);
    if (empty($data['alertes'])) {
        $pdf->SetFont('dejavusans','',8.5); $pdf->SetTextColor(22,163,74);
        $pdf->Cell(0,6,$L['empty_no_alerts'],0,1);
    } else {
        $pdf->SetFont('dejavusans','B',7.5);
        $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
        $w3 = [70,35,20,20,30];
        foreach ([$L['th_product'],$L['th_category'],$L['th_stock'],$L['th_threshold'],$L['th_alert_status']] as $i=>$h) $pdf->Cell($w3[$i],7,$h,1,0,'C',true);
        $pdf->Ln();
        $pdf->SetFont('dejavusans','',7.5);
        foreach ($data['alertes'] as $i=>$a) {
            $bg = $i%2===0 ? [255,255,255] : [246,248,251];
            $pdf->SetFillColor(...$bg); $pdf->SetTextColor(30,41,59);
            $pdf->Cell($w3[0],6.5, mb_strimwidth($a['title'],0,40,'…'),1,0,'L',true);
            $pdf->Cell($w3[1],6.5, mb_strimwidth($a['category'],0,20,'…'),1,0,'C',true);
            $pdf->Cell($w3[2],6.5, $a['stock'],1,0,'C',true);
            $pdf->Cell($w3[3],6.5, $a['seuil'],1,0,'C',true);
            if ((int)$a['stock'] === 0) { $pdf->SetTextColor(220,38,38); $lbl=$L['lbl_stockout']; }
            else { $pdf->SetTextColor(217,119,6); $lbl=$L['lbl_low_stock']; }
            $pdf->Cell($w3[4],6.5, $lbl,1,0,'C',true);
            $pdf->SetTextColor(30,41,59);
            $pdf->Ln();
        }
    }
    $pdf->Ln(3);

    // ── 5. Istorik kòmann ──
    $pdf->AddPage();
    $hsSectionBanner($L['sec_history']);
    if (empty($data['mouvements'])) {
        $pdf->SetFont('dejavusans','',8.5); $pdf->SetTextColor(100,110,130);
        $pdf->Cell(0,6,$L['empty_no_orders'],0,1);
    } else {
        $pdf->SetFont('dejavusans','B',7.5);
        $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
        $w4 = [26,60,16,24,26,20];
        foreach ([$L['th_date'],$L['th_product'],$L['th_qty'],$L['th_price'],$L['th_total'],$L['th_order_status']] as $i=>$h) $pdf->Cell($w4[$i],7,$h,1,0,'C',true);
        $pdf->Ln();
        $pdf->SetFont('dejavusans','',7);
        foreach ($data['mouvements'] as $i=>$m) {
            if ($pdf->GetY() > 275) { $pdf->AddPage(); }
            $bg = $i%2===0 ? [255,255,255] : [246,248,251];
            $pdf->SetFillColor(...$bg); $pdf->SetTextColor(30,41,59);
            $pdf->Cell($w4[0],6, date('d/m/y H:i', strtotime($m['created_at'])),1,0,'C',true);
            $pdf->Cell($w4[1],6, mb_strimwidth($m['produit'] ?? '—',0,34,'…'),1,0,'L',true);
            $pdf->Cell($w4[2],6, $m['quantity'],1,0,'C',true);
            $pdf->Cell($w4[3],6, $fmtN($m['price']),1,0,'C',true);
            $pdf->Cell($w4[4],6, $fmtN($m['total_ligne']),1,0,'C',true);
            $pdf->Cell($w4[5],6, $statusLabels[$m['status']] ?? $m['status'],1,0,'C',true);
            $pdf->Ln();
        }
        if ($data['total_mouvements'] > count($data['mouvements'])) {
            $pdf->SetFont('dejavusans','I',7); $pdf->SetTextColor(100,110,130);
            $pdf->Cell(0,6, sprintf($L['note_partial_orders'], count($data['mouvements']), $data['total_mouvements']), 0, 1);
        }
    }
    $pdf->Ln(4);

    // ── 6. Sentèz finansye ──
    $hsSectionBanner($L['sec_finance']);
    $f = $data['finance'];
    $rows = [
        [$L['fin_current_stock_value'], $fmtN($f['valeur_stock']).' HTG'],
        [$L['fin_period_revenue'], $fmtN($f['valeur_vendue']).' HTG'],
        [sprintf($L['fin_commission_estimated'], $f['commission_rate']), '- '.$fmtN($f['commission_estime']).' HTG'],
        [$L['fin_net_revenue_estimated'], $fmtN($f['revenu_net_estime']).' HTG'],
    ];
    $pdf->SetFont('dejavusans','',9);
    foreach ($rows as $i=>$rr) {
        $bold = $i === count($rows)-1;
        $pdf->SetFillColor($bold?237:248, $bold?247:249, $bold?237:250);
        $pdf->SetFont('dejavusans', $bold?'B':'', 9);
        $pdf->SetTextColor(30,41,59);
        $pdf->Cell(120,8,'  '.$rr[0],1,0,'L',true);
        $pdf->SetTextColor($bold?22:60,$bold?163:70,$bold?74:90);
        $pdf->Cell(60,8,$rr[1].'  ',1,1,'R',true);
    }

    $pdf->Ln(6);

    // ── Siyati elektwonik (si genyen — sitou pou rapò Admin) ──
    if (!empty($data['signature']['image_path']) && is_file($data['signature']['image_path'])) {
        $sigY = $pdf->GetY();
        try { $pdf->Image($data['signature']['image_path'], 14, $sigY, 55, 20, 'PNG', '', '', true, 300); } catch (\Throwable $e) {}
        $pdf->SetDrawColor(180,185,195);
        $pdf->Line(14, $sigY+21, 70, $sigY+21);
        $pdf->SetXY(14, $sigY+22);
        $pdf->SetFont('dejavusans','B',9); $pdf->SetTextColor(30,41,59);
        $pdf->Cell(0,5, $data['signature']['signer_name'] ?? '', 0, 1);
        $pdf->SetX(14);
        $pdf->SetFont('dejavusans','',7.5); $pdf->SetTextColor(100,110,130);
        $pdf->Cell(0,5, 'Signé électroniquement le ' . ($data['signature']['signed_at'] ?? date('d/m/Y H:i')), 0, 1);
        $pdf->Ln(6);
    }

    $pdf->SetFont('dejavusans','I',7); $pdf->SetTextColor(150,155,170);
    $pdf->Cell(0,5, sprintf($L['footer_generated'], date('Y'), $data['store_name']), 0, 1, 'C');

    $pdf->Output($baseFilename . '.pdf', 'D');
    exit;
}

/* ════════════════════════════════════════════════════════════
   Fallback HTML → PDF (enprime nan navigatè a)
   ════════════════════════════════════════════════════════════ */
header('Content-Type: text/html; charset=utf-8');

function hs_report_kpi_card($label, $value, $color) {
    return "<div class='kpi'><div class='kpi-bar' style='background:$color'></div><div class='kpi-label'>$label</div><div class='kpi-val' style='color:$color'>$value</div></div>";
}

$r = $data['resume']; $f = $data['finance'];
$logoImg = $data['logo_path'] ? (strpos((string)$_SERVER['HTTP_HOST'] ?? '','')===false ? '' : '') : '';
// Rebuild a public URL for the logo (HTML <img> needs a URL, not a filesystem path)
$logoPublicUrl = $seller['store_logo'] ?? '';

?><!DOCTYPE html>
<html lang="<?= esc($data['lang'] ?? 'ht') ?>">
<head>
<meta charset="UTF-8">
<title><?= esc($data['periode_titre']) ?> — <?= esc($data['store_name']) ?></title>
<style>
  @media print { @page { margin: 12mm; } .no-print{display:none} body{-webkit-print-color-adjust:exact;print-color-adjust:exact} }
  * { box-sizing:border-box; }
  body{font-family:'Segoe UI',Arial,sans-serif;background:#eef1f6;color:#1e293b;margin:0;padding:24px}
  .sheet{max-width:960px;margin:0 auto;background:#fff;border-radius:10px;box-shadow:0 4px 24px rgba(0,0,0,.08);padding:36px}
  .brand{display:flex;align-items:center;gap:16px;margin-bottom:18px}
  .brand img{width:56px;height:56px;border-radius:10px;object-fit:cover;border:1px solid #e2e8f0}
  .brand h1{font-size:1.3rem;margin:0;color:#0f172a}
  .brand .meta{font-size:.8rem;color:#64748b;margin-top:2px}
  .banner{background:linear-gradient(135deg,#0f172a,#1e293b);color:#fff;border-radius:10px;padding:16px 20px;margin-bottom:22px}
  .banner h2{margin:0;font-size:1.1rem}
  .banner .sub{font-size:.82rem;color:#cbd5e1;margin-top:4px}
  h3{font-size:.85rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#0f172a;background:#f1f5f9;border-left:4px solid #0f172a;padding:8px 10px;margin:26px 0 14px;counter-increment:hs-sec}
  h3:before{content:counter(hs-sec) ". "}
  body{counter-reset:hs-sec}
  .kpi-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:6px}
  .kpi{background:#f8fafc;border-radius:8px;padding:12px 14px;position:relative;overflow:hidden}
  .kpi-bar{position:absolute;left:0;top:0;bottom:0;width:4px}
  .kpi-label{font-size:.68rem;color:#64748b;text-transform:uppercase;letter-spacing:.03em;margin-bottom:4px}
  .kpi-val{font-size:1.15rem;font-weight:800}
  table{width:100%;border-collapse:collapse;font-size:.8rem}
  th{background:#0f172a;color:#fff;padding:8px 10px;text-align:center;font-size:.72rem;text-transform:uppercase}
  td{padding:7px 10px;border-bottom:1px solid #f1f5f9;text-align:center}
  td:first-child, th:first-child{text-align:left}
  tr:nth-child(even) td{background:#f8fafc}
  .badge{padding:2px 8px;border-radius:20px;font-size:.7rem;font-weight:700}
  .badge-rupture{background:#fee2e2;color:#dc2626}
  .badge-low{background:#fef3c7;color:#d97706}
  .fin-table td{text-align:left;font-weight:600}
  .fin-table td:last-child{text-align:right;font-family:monospace}
  .fin-total td{background:#ecfdf5!important;color:#16a34a;font-weight:800}
  .print-btn{background:#0f172a;color:#fff;border:none;padding:10px 22px;border-radius:8px;font-weight:700;cursor:pointer;font-size:.9rem;display:block;margin:0 auto 20px}
  .footer{text-align:center;color:#94a3b8;font-size:.72rem;margin-top:30px}
  .empty{text-align:center;color:#94a3b8;padding:18px;font-size:.85rem}
</style>
</head>
<body>
<button class="print-btn no-print" onclick="window.print()"><?= esc($L['ui_print_btn']) ?></button>
<div class="sheet">

  <div class="brand">
    <?php if ($logoPublicUrl): ?><img src="<?= esc($logoPublicUrl) ?>" alt="logo"><?php endif; ?>
    <div>
      <h1><?= esc($data['store_name']) ?></h1>
      <div class="meta"><?= esc(trim(implode('  ·  ', array_filter([$data['store_city'],$data['store_phone'],$data['store_email']])))) ?></div>
    </div>
  </div>

  <div class="banner">
    <h2><?= esc($data['periode_titre']) ?></h2>
    <div class="sub"><?= esc($L['lbl_period']) ?>: <?= esc($data['periode_label']) ?> &nbsp;·&nbsp; <?= esc($L['lbl_generated_on']) ?>: <?= esc($data['genere_le']) ?></div>
  </div>

  <h3><?= esc($L['sec_summary']) ?></h3>
  <div class="kpi-grid">
    <?= hs_report_kpi_card(esc($L['kpi_active_products']), $fmtN($r['nb_actifs']), '#2563eb') ?>
    <?= hs_report_kpi_card(esc($L['kpi_stock_value']), $fmtN($r['valeur_stock']).' HTG', '#16a34a') ?>
    <?= hs_report_kpi_card(esc($L['kpi_stockouts']), $fmtN($r['ruptures']), '#dc2626') ?>
    <?= hs_report_kpi_card(esc($L['kpi_low_stock']), $fmtN($r['stock_bas']), '#d97706') ?>
    <?= hs_report_kpi_card(esc($L['kpi_sold_value']), $fmtN($r['valeur_vendue']).' HTG', '#16a34a') ?>
    <?= hs_report_kpi_card(esc($L['kpi_delivered_orders']), $fmtN($r['nb_commandes']), '#2563eb') ?>
  </div>
  <p style="font-size:.78rem;color:#64748b;margin-top:10px">
    <?= esc($L['lbl_units_sold']) ?>: <b><?= $fmtN($r['unites_vendues']) ?></b> &nbsp;·&nbsp;
    <?= esc($L['lbl_orders_processing']) ?>: <b><?= $fmtN($r['commandes_en_cours']) ?></b> &nbsp;·&nbsp;
    <?= esc($L['lbl_orders_cancelled']) ?>: <b><?= $fmtN($r['commandes_anile']) ?></b>
  </p>

  <h3><?= esc($L['sec_categories']) ?></h3>
  <table>
    <thead><tr><th><?= esc($L['th_category']) ?></th><th><?= esc($L['th_products']) ?></th><th><?= esc($L['th_stock']) ?></th><th><?= esc($L['th_stock_value']) ?></th><th><?= esc($L['th_sold']) ?></th><th><?= esc($L['th_revenue_period']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($data['categories'] as $c): ?>
      <tr>
        <td><?= esc($c['cat_icon']) ?> <?= esc($c['cat_name']) ?></td>
        <td><?= $fmtN($c['nb_produits']) ?></td>
        <td><?= $fmtN($c['stock_total']) ?></td>
        <td><?= $fmtN($c['valeur_stock']) ?></td>
        <td><?= $fmtN($c['unites_vendues']) ?></td>
        <td><?= $fmtN($c['valeur_vendue']) ?></td>
      </tr>
    <?php endforeach; if (empty($data['categories'])): ?>
      <tr><td colspan="6" class="empty"><?= esc($L['empty_no_products']) ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <h3><?= esc($L['sec_top_sales']) ?></h3>
  <?php if (empty($data['top_ventes'])): ?>
    <div class="empty"><?= esc($L['empty_no_sales']) ?></div>
  <?php else: ?>
  <table>
    <thead><tr><th><?= esc($L['th_product']) ?></th><th><?= esc($L['th_category']) ?></th><th><?= esc($L['th_qty_sold']) ?></th><th><?= esc($L['th_revenue']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($data['top_ventes'] as $t): ?>
      <tr>
        <td><?= esc($t['title'] ?? '—') ?></td>
        <td><?= esc($t['category']) ?></td>
        <td><?= $fmtN($t['qte_vendue']) ?></td>
        <td><?= $fmtN($t['revenu']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3><?= esc($L['sec_alerts']) ?></h3>
  <?php if (empty($data['alertes'])): ?>
    <div class="empty" style="color:#16a34a"><?= esc($L['empty_no_alerts']) ?></div>
  <?php else: ?>
  <table>
    <thead><tr><th><?= esc($L['th_product']) ?></th><th><?= esc($L['th_category']) ?></th><th><?= esc($L['th_stock']) ?></th><th><?= esc($L['th_threshold']) ?></th><th><?= esc($L['th_alert_status']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($data['alertes'] as $a): $isRupt = (int)$a['stock']===0; ?>
      <tr>
        <td><?= esc($a['title']) ?></td>
        <td><?= esc($a['category']) ?></td>
        <td><?= $fmtN($a['stock']) ?></td>
        <td><?= $fmtN($a['seuil']) ?></td>
        <td><span class="badge <?= $isRupt?'badge-rupture':'badge-low' ?>"><?= $isRupt?esc($L['lbl_stockout']):esc($L['lbl_low_stock']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3><?= esc($L['sec_history']) ?></h3>
  <?php if (empty($data['mouvements'])): ?>
    <div class="empty"><?= esc($L['empty_no_orders']) ?></div>
  <?php else: ?>
  <table>
    <thead><tr><th><?= esc($L['th_date']) ?></th><th><?= esc($L['th_product']) ?></th><th><?= esc($L['th_qty']) ?></th><th><?= esc($L['th_price']) ?></th><th><?= esc($L['th_total']) ?></th><th><?= esc($L['th_order_status']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($data['mouvements'] as $m): ?>
      <tr>
        <td><?= date('d/m/Y H:i', strtotime($m['created_at'])) ?></td>
        <td><?= esc($m['produit'] ?? '—') ?></td>
        <td><?= $fmtN($m['quantity']) ?></td>
        <td><?= $fmtN($m['price']) ?></td>
        <td><?= $fmtN($m['total_ligne']) ?></td>
        <td><?= esc($statusLabels[$m['status']] ?? $m['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($data['total_mouvements'] > count($data['mouvements'])): ?>
    <p style="font-size:.75rem;color:#94a3b8;font-style:italic">
      <?= sprintf(esc($L['note_partial_orders']), count($data['mouvements']), $data['total_mouvements']) ?>
    </p>
  <?php endif; ?>
  <?php endif; ?>

  <h3><?= esc($L['sec_finance']) ?></h3>
  <table class="fin-table">
    <tbody>
      <tr><td><?= esc($L['fin_current_stock_value']) ?></td><td><?= $fmtN($f['valeur_stock']) ?> HTG</td></tr>
      <tr><td><?= esc($L['fin_period_revenue']) ?></td><td><?= $fmtN($f['valeur_vendue']) ?> HTG</td></tr>
      <tr><td><?= sprintf(esc($L['fin_commission_estimated']), $f['commission_rate']) ?></td><td>- <?= $fmtN($f['commission_estime']) ?> HTG</td></tr>
      <tr class="fin-total"><td><?= esc($L['fin_net_revenue_estimated']) ?></td><td><?= $fmtN($f['revenu_net_estime']) ?> HTG</td></tr>
    </tbody>
  </table>

  <div class="footer"><?= sprintf(esc($L['footer_generated']), date('Y'), esc($data['store_name'])) ?></div>
</div>
</body>
</html>
<?php
exit;
