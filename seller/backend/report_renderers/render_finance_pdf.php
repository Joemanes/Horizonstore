<?php
/**
 * Render Relve Bank (Retrè/Depo) — PDF
 */

if (!class_exists('TCPDF')) {
    $tcpdfAutoload = __DIR__ . '/../../../backend/libs/tcpdf/tcpdf.php';
    if (is_file($tcpdfAutoload)) require_once $tcpdfAutoload;
}
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$L = $data['labels'] ?? hs_report_labels($data['lang'] ?? 'ht');
$fmtN = fn($n) => number_format((float)$n, 0, ',', ' ');
$filename = $baseFilename . '.pdf';

// Ekri siyati vandè a (si genyen) nan yon fichye tanporè pou TCPDF/HTML ka montre l
$sigImgPath = null;
if (!empty($data['signature']['seller_sig_png'])) {
    $sigImgPath = tempnam(sys_get_temp_dir(), 'hs_sig_') . '.png';
    file_put_contents($sigImgPath, base64_decode($data['signature']['seller_sig_png']));
}

if (class_exists('TCPDF')) {
    // ══════════════════════════════════════════════════════════
    // VÈSYON TCPDF — vrè fichye PDF
    // ══════════════════════════════════════════════════════════
    class HSStatementPDF extends TCPDF {
        public $storeName = '';
        public $pageTitle = '';
        public $pageSubtitle = '';
        public function Header() {
            $this->SetFillColor(15,23,42);
            $this->Rect(0,0,$this->getPageWidth(),24,'F');
            $this->SetY(4);
            $this->SetFont('dejavusans','B',13);
            $this->SetTextColor(255,255,255);
            $this->Cell(0,7,$this->pageTitle,0,1,'L');
            $this->SetFont('dejavusans','',8);
            $this->SetTextColor(203,213,225);
            $this->Cell(0,5,$this->pageSubtitle,0,1,'L');
        }
        public function Footer() {
            $this->SetY(-12);
            $this->SetFont('dejavusans','',7);
            $this->SetTextColor(140,148,168);
            $this->Cell(0,8,'Page '.$this->getAliasNumPage().'/'.$this->getAliasNbPages(),0,0,'C');
        }
    }

    $pdf = new HSStatementPDF('P','mm','A4',true,'UTF-8',false);
    $pdf->storeName = $data['store_name'];
    $pdf->pageTitle    = $data['report_title'];
    $pdf->pageSubtitle = $L['stmt_page_title'];
    $pdf->SetCreator('HorizonStore');
    $pdf->SetAuthor('HorizonStore');
    $pdf->SetTitle($filename);
    $pdf->setPrintHeader(true);
    $pdf->setPrintFooter(true);
    $pdf->SetMargins(12,28,12);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->AddPage();

    // ── Bwat kont / peryòd ──
    $pdf->SetFillColor(246,248,251); $pdf->SetDrawColor(226,232,240);
    $boxY = $pdf->GetY();
    $pdf->Rect(12, $boxY, 186, 34, 'DF');
    $pdf->SetXY(16, $boxY+3);
    $pdf->SetFont('dejavusans','B',9); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(90,5,$L['stmt_account_holder'].': '.$data['seller_name'],0,2);
    $pdf->SetX(16);
    $pdf->Cell(90,5,$L['stmt_business_name'].': '.$data['store_name'],0,2);
    $pdf->SetX(16);
    $pdf->SetFont('dejavusans','',8); $pdf->SetTextColor(71,85,105);
    $pdf->Cell(90,5,$L['stmt_account_number'].': '.$data['account_number'],0,2);
    $pdf->SetX(16);
    $pdf->Cell(90,5,$L['stmt_email'].': '.$data['seller_email'],0,2);

    $pdf->SetXY(110, $boxY+3);
    $pdf->SetFont('dejavusans','B',9); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(84,5,$L['lbl_period'].': '.$data['periode_label'],0,2,'R');
    $pdf->SetX(110);
    $pdf->SetFont('dejavusans','',8); $pdf->SetTextColor(71,85,105);
    $pdf->Cell(84,5,$L['lbl_generated_on'].': '.$data['genere_le'],0,2,'R');
    $pdf->SetX(110);
    $pdf->Cell(84,5,'',0,2,'R');
    $pdf->SetXY(12, $boxY+36);

    // ── Balans (bwat konsolide) ──
    $cw = 91;
    $pdf->SetFillColor(240,253,244); $pdf->SetDrawColor(187,247,208);
    $pdf->Rect(12, $pdf->GetY(), $cw, 18, 'DF');
    $pdf->SetXY(16, $pdf->GetY()+2);
    $pdf->SetFont('dejavusans','',7.5); $pdf->SetTextColor(21,128,61);
    $pdf->Cell($cw-8,5,mb_strtoupper($L['th_txn_balance']),0,2);
    $pdf->SetX(16);
    $pdf->SetFont('dejavusans','B',12); $pdf->SetTextColor(15,23,42);
    $pdf->Cell($cw-8,6,$fmtN($data['closing_balance']).' HTG',0,2);
    $pdf->Ln(6);

    // ── Rezime ──
    $tt = $data['totals'];
    $pdf->SetFont('dejavusans','B',10); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(0,6,$L['fin_summary_title'],0,1);
    $pdf->SetFont('dejavusans','',8.5);
    $pdf->Cell(46,5,$L['fin_total_deposits'].': ',0,0); $pdf->SetTextColor(22,163,74); $pdf->Cell(0,5,$fmtN($tt['total_deposit']).' HTG',0,1); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(46,5,$L['fin_total_withdrawals'].': ',0,0); $pdf->SetTextColor(220,38,38); $pdf->Cell(0,5,$fmtN($tt['total_withdrawal']).' HTG',0,1); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(46,5,$L['fin_total_fees'].': ',0,0); $pdf->SetTextColor(217,119,6); $pdf->Cell(0,5,$fmtN($tt['total_fee']).' HTG',0,1); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(46,5,$L['fin_txn_count'].': ',0,0); $pdf->Cell(0,5,$fmtN($tt['count']),0,1);
    $pdf->Ln(3);

    // ── Tab tranzaksyon (fòma Débi/Kredi/Solde, tankou yon vrè relve bank) ──
    $pdf->SetFont('dejavusans','B',7.5);
    $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
    $w = [24,68,30,30,32];
    foreach ([$L['th_txn_date'],$L['th_txn_description'],$L['th_txn_debit'],$L['th_txn_credit'],$L['th_txn_balance']] as $i=>$h) $pdf->Cell($w[$i],7,$h,1,0,'C',true);
    $pdf->Ln();

    if (empty($data['transactions'])) {
        $pdf->SetFont('dejavusans','',8.5); $pdf->SetTextColor(100,110,130);
        $pdf->Cell(0,6,$L['empty_no_transactions'],0,1);
    } else {
        $pdf->SetFont('dejavusans','',7);
        foreach ($data['transactions'] as $i => $t) {
            $bg = $i % 2 ? [246,248,251] : [255,255,255];
            $pdf->SetFillColor($bg[0],$bg[1],$bg[2]); $pdf->SetTextColor(30,41,59);
            $pdf->Cell($w[0],6,$t['date_fmt'],1,0,'C',true);
            $pdf->Cell($w[1],6,mb_substr((string)$t['description'],0,42),1,0,'L',true);
            $pdf->SetTextColor(220,38,38);
            $pdf->Cell($w[2],6,$t['type']==='WITHDRAWAL' ? $fmtN($t['amount']) : '—',1,0,'C',true);
            $pdf->SetTextColor(22,163,74);
            $pdf->Cell($w[3],6,$t['type']==='DEPOSIT' ? $fmtN($t['amount']) : '—',1,0,'C',true);
            $pdf->SetTextColor(30,41,59);
            $pdf->SetFont('dejavusans','B',7);
            $pdf->Cell($w[4],6,$fmtN($t['balance_after']),1,0,'C',true);
            $pdf->SetFont('dejavusans','',7);
            $pdf->Ln();
        }
    }
    $pdf->Ln(6);

    // ── Siyati elektwonik ──
    $pdf->SetFont('dejavusans','B',11); $pdf->SetTextColor(15,23,42);
    $pdf->Cell(0,7,$L['sig_section_title'],0,1);
    $pdf->SetFont('dejavusans','',7.5); $pdf->SetTextColor(100,110,130);

    if (!empty($data['category_disclaimer'])) {
        $pdf->SetFont('dejavusans','I',7.5); $pdf->SetTextColor(71,85,105);
        $pdf->MultiCell(0,5,$data['category_disclaimer'],0,'L');
    }
    $pdf->Ln(2);

    $sigY = $pdf->GetY();
    $logoW = 70; $sigW = 110; $boxH = 38;

    // Si pa gen ase plas anba paj la pou tout bwat siyati a + footer, kòmanse yon nouvo paj
    // olye pou TCPDF koupe seksyon an nan mitan li (tèks sou yon paj, bwat sou yon lòt).
    $neededHeight = $boxH + 24;
    if ($sigY + $neededHeight > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
        $pdf->AddPage();
        $sigY = $pdf->GetY();
    }

    // ── Bwat Logo (HorizonStore) — kad an pwentiye ──
    $pdf->SetLineStyle(['width'=>0.3,'dash'=>'1,1','color'=>[203,213,225]]);
    $pdf->Rect(12, $sigY, $logoW, $boxH, 'D');
    $hsLogoPath = __DIR__ . '/../../../assets/images/hs_logo.png';
    if (is_file($hsLogoPath)) {
        $logoSize = 20;
        try { $pdf->Image($hsLogoPath, 12+($logoW/2)-($logoSize/2), $sigY+6, $logoSize, $logoSize, '', '', '', true, 300); } catch (\Throwable $e) {}
    } else {
        $pdf->SetLineStyle(['width'=>0.2,'dash'=>0,'color'=>[0,0,0]]);
        $pdf->SetFillColor(15,23,42); $pdf->SetTextColor(255,255,255);
        $pdf->RoundedRect(12+($logoW/2)-9, $sigY+7, 18, 18, 2, '1111', 'F');
        $pdf->SetFont('dejavusans','B',11);
        $pdf->SetXY(12, $sigY+11);
        $pdf->Cell($logoW,10,'HS',0,0,'C');
    }
    $pdf->SetFont('dejavusans','B',9); $pdf->SetTextColor(15,23,42);
    $pdf->SetXY(12, $sigY+27);
    $pdf->Cell($logoW,5,$L['sig_hs_party'],0,0,'C');

    // ── Bwat Siyati elektwonik (vandè) ──
    $x2 = 12 + $logoW + 6;
    $pdf->SetFillColor(240,253,244); $pdf->SetDrawColor(187,247,208);
    $pdf->Rect($x2, $sigY, $sigW, $boxH, 'DF');
    $pdf->SetXY($x2+4, $sigY+3);
    $pdf->SetFont('dejavusans','B',9); $pdf->SetTextColor(21,128,61);
    $pdf->Cell($sigW-8,5,$L['sig_section_title'],0,2);

    if ($sigImgPath && is_file($sigImgPath)) {
        try {
            $pdf->Image($sigImgPath, $x2+4, $sigY+9, 40, 13, 'PNG');
        } catch (\Throwable $e) {
            $pdf->SetXY($x2+4, $sigY+11);
            $pdf->SetFont('dejavusans','I',6.5); $pdf->SetTextColor(148,163,184);
            $pdf->Cell($sigW-8,4,$L['sig_no_drawn'],0,2);
        }
    } else {
        $pdf->SetXY($x2+4, $sigY+11);
        $pdf->SetFont('dejavusans','I',6.5); $pdf->SetTextColor(148,163,184);
        $pdf->Cell($sigW-8,4,$L['sig_no_drawn'],0,2);
    }

    // Liy siyati + non vandè anba li
    $pdf->SetDrawColor(148,163,184);
    $pdf->Line($x2+4, $sigY+24, $x2+$sigW-4, $sigY+24);
    $pdf->SetXY($x2+4, $sigY+25);
    $pdf->SetFont('dejavusans','B',8); $pdf->SetTextColor(15,23,42);
    $pdf->Cell($sigW-8,4,$data['signature']['seller_name'],0,2);

    if ($sigImgPath && is_file($sigImgPath)) @unlink($sigImgPath);


    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $pdf->Output($filename, 'S');
    exit;
}

// ══════════════════════════════════════════════════════════
// FALLBACK — HTML print-friendly (si TCPDF pa disponib)
// ══════════════════════════════════════════════════════════
header('Content-Type: text/html; charset=utf-8');
$tt = $data['totals'];
$sigDataUri = $sigImgPath ? ('data:image/png;base64,' . $data['signature']['seller_sig_png']) : null;
$hsLogoFile = __DIR__ . '/../../../assets/images/hs_logo.png';
$hsLogoDataUri = is_file($hsLogoFile) ? ('data:image/png;base64,' . base64_encode(file_get_contents($hsLogoFile))) : null;
?>
<!DOCTYPE html>
<html lang="<?= esc($data['lang'] ?? 'ht') ?>">
<head>
<meta charset="UTF-8">
<title><?= esc($data['report_title']) ?></title>
<style>
  body{font-family:Arial,Helvetica,sans-serif;color:#1e293b;margin:0;padding:0 24px 40px}
  .banner{background:#0f172a;color:#fff;padding:18px 20px;margin:0 -24px 20px}
  .banner h2{margin:0 0 4px;font-size:1.3rem}
  .banner .sub{font-size:.82rem;color:#cbd5e1}
  .acct-grid{display:flex;gap:20px;flex-wrap:wrap;margin-bottom:16px;font-size:.85rem}
  .acct-grid div{flex:1;min-width:220px}
  .bal-grid{display:flex;gap:12px;margin-bottom:18px}
  .bal-box{flex:0 0 300px;border-radius:10px;padding:12px 16px}
  .bal-single{background:#f0fdf4;border:1px solid #bbf7d0}
  .bal-box .lbl{font-size:.7rem;text-transform:uppercase;color:#64748b}
  .bal-box .val{font-size:1.3rem;font-weight:800;color:#0f172a;margin-top:2px}
  h3{font-size:1.05rem;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;margin-top:28px}
  table{width:100%;border-collapse:collapse;font-size:.78rem;margin-top:8px}
  th{background:#0f172a;color:#fff;padding:6px 6px;text-align:center}
  td{padding:5px 6px;border-bottom:1px solid #e2e8f0;text-align:center}
  td.left{text-align:left}
  tr:nth-child(even) td{background:#f6f8fb}
  .empty{padding:14px;color:#64748b;font-style:italic}
  .final-grid{display:flex;gap:16px;margin-top:14px}
  .logo-box{flex:0 0 38%;border:1px dashed #cbd5e1;border-radius:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:20px;min-height:110px}
  .logo-icon{width:48px;height:48px;border-radius:8px;background:#0f172a;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:1.05rem;margin-bottom:8px}
  .logo-name{font-weight:700;color:#0f172a;font-size:.9rem}
  .sige-box{flex:1;border-radius:10px;padding:14px 16px;font-size:.8rem;background:#f0fdf4;border:1px solid #bbf7d0}
  .sige-box .party{font-weight:800;font-size:.95rem;margin-bottom:8px;color:#15803d}
  .sig-line{border-bottom:1px solid #94a3b8;min-height:36px;display:flex;align-items:flex-end;margin-bottom:6px}
  .sig-line img{max-height:34px}
  .sig-name{font-weight:700;color:#0f172a}
  .sig-code{font-weight:700;font-family:monospace;font-size:.85rem;margin:6px 0 2px}
  .print-btn{background:#FFB703;border:none;padding:10px 18px;border-radius:8px;font-weight:700;cursor:pointer;margin-bottom:16px}
  @media print { .no-print{display:none} }
</style>
</head>
<body>
  <button class="print-btn no-print" onclick="window.print()"><?= esc($L['ui_print_btn']) ?></button>
  <div class="banner">
    <h2><?= esc($data['report_title']) ?></h2>
    <div><?= esc($L['stmt_page_title']) ?></div>
    <div class="sub"><?= esc($L['lbl_period']) ?>: <?= esc($data['periode_label']) ?> &nbsp;·&nbsp; <?= esc($L['lbl_generated_on']) ?>: <?= esc($data['genere_le']) ?></div>
  </div>

  <div class="acct-grid">
    <div>
      <b><?= esc($L['stmt_account_holder']) ?>:</b> <?= esc($data['seller_name']) ?><br>
      <b><?= esc($L['stmt_business_name']) ?>:</b> <?= esc($data['store_name']) ?><br>
      <b><?= esc($L['stmt_account_number']) ?>:</b> <?= esc($data['account_number']) ?><br>
      <b><?= esc($L['stmt_email']) ?>:</b> <?= esc($data['seller_email']) ?>
    </div>
  </div>

  <div class="bal-grid">
    <div class="bal-box bal-single"><div class="lbl"><?= esc(mb_strtoupper($L['th_txn_balance'])) ?></div><div class="val"><?= $fmtN($data['closing_balance']) ?> HTG</div></div>
  </div>

  <h3><?= esc($L['fin_summary_title']) ?></h3>
  <p style="font-size:.85rem">
    <?= esc($L['fin_total_deposits']) ?>: <b style="color:#16a34a"><?= $fmtN($tt['total_deposit']) ?> HTG</b> &nbsp;·&nbsp;
    <?= esc($L['fin_total_withdrawals']) ?>: <b style="color:#dc2626"><?= $fmtN($tt['total_withdrawal']) ?> HTG</b> &nbsp;·&nbsp;
    <?= esc($L['fin_total_fees']) ?>: <b style="color:#d97706"><?= $fmtN($tt['total_fee']) ?> HTG</b> &nbsp;·&nbsp;
    <?= esc($L['fin_txn_count']) ?>: <b><?= $fmtN($tt['count']) ?></b>
  </p>

  <?php if (empty($data['transactions'])): ?>
    <table>
      <thead><tr><th><?= esc($L['th_txn_date']) ?></th><th><?= esc($L['th_txn_description']) ?></th><th><?= esc($L['th_txn_debit']) ?></th><th><?= esc($L['th_txn_credit']) ?></th><th><?= esc($L['th_txn_balance']) ?></th></tr></thead>
      <tbody></tbody>
    </table>
    <div class="empty"><?= esc($L['empty_no_transactions']) ?></div>
  <?php else: ?>
  <table>
    <thead><tr><th><?= esc($L['th_txn_date']) ?></th><th><?= esc($L['th_txn_description']) ?></th><th><?= esc($L['th_txn_debit']) ?></th><th><?= esc($L['th_txn_credit']) ?></th><th><?= esc($L['th_txn_balance']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($data['transactions'] as $t): ?>
      <tr>
        <td><?= esc($t['date_fmt']) ?></td>
        <td class="left"><?= esc($t['description']) ?></td>
        <td style="color:#dc2626"><?= $t['type']==='WITHDRAWAL' ? $fmtN($t['amount']) : '—' ?></td>
        <td style="color:#16a34a"><?= $t['type']==='DEPOSIT' ? $fmtN($t['amount']) : '—' ?></td>
        <td><b><?= $fmtN($t['balance_after']) ?></b></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3><?= esc($L['sig_section_title']) ?></h3>
  <?php if (!empty($data['category_disclaimer'])): ?>
    <p style="font-size:.76rem;color:#475569;font-style:italic"><?= esc($data['category_disclaimer']) ?></p>
  <?php endif; ?>
  <div class="final-grid">
    <div class="logo-box">
      <?php if ($hsLogoDataUri): ?>
        <img src="<?= $hsLogoDataUri ?>" alt="HorizonStore" style="width:48px;height:48px;object-fit:contain;margin-bottom:8px">
      <?php else: ?>
        <div class="logo-icon">HS</div>
      <?php endif; ?>
      <div class="logo-name"><?= esc($L['sig_hs_party']) ?></div>
    </div>
    <div class="sige-box">
      <div class="party"><?= esc($L['sig_section_title']) ?></div>
      <div class="sig-line">
        <?php if ($sigDataUri): ?>
          <img src="<?= $sigDataUri ?>" alt="signature">
        <?php endif; ?>
      </div>
      <?php if (!$sigDataUri): ?>
        <div style="font-size:.72rem;color:#94a3b8;font-style:italic;margin-bottom:6px"><?= esc($L['sig_no_drawn']) ?></div>
      <?php endif; ?>
      <div class="sig-name"><?= esc($data['signature']['seller_name']) ?></div>
    </div>
  </div>
</body>
</html>
<?php
if ($sigImgPath && is_file($sigImgPath)) @unlink($sigImgPath);
