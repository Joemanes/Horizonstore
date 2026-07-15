<?php
/**
 * HorizonStore — Template PDF pou Impoze Pwodui
 * Telechaje via: /seller/backend/pdf_template.php
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();

// ── FPDF fallback si TCPDF/FPDF disponib ──
// Sinon nou jere l manuèlman avèk HTML→PDF konvèsyon

// Essai 1: TCPDF
if (class_exists('TCPDF')) {
    $pdf = new TCPDF('P','mm','A4',true,'UTF-8',false);
    $pdf->SetCreator('HorizonStore');
    $pdf->SetTitle('Template Impoze Pwodui');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();
    $pdf->SetMargins(15,15,15);
    // Title
    $pdf->SetFont('dejavusans','B',16);
    $pdf->SetTextColor(255,183,3);
    $pdf->Cell(0,10,'HorizonStore — Template Impoze Pwodui',0,1,'C');
    $pdf->SetFont('dejavusans','',9);
    $pdf->SetTextColor(176,179,198);
    $pdf->Cell(0,6,'Gid Fòma CSV pou impoze pwodui an mas',0,1,'C');
    $pdf->Ln(4);
    
    // Table headers
    $pdf->SetFont('dejavusans','B',8);
    $pdf->SetFillColor(42,45,74); $pdf->SetTextColor(255,255,255);
    $pdf->Cell(45,7,'Kolòn',1,0,'C',true);
    $pdf->Cell(60,7,'Deskripsyon',1,0,'L',true);
    $pdf->Cell(55,7,'Egzanp',1,0,'L',true);
    $pdf->Cell(25,7,'Estati',1,1,'C',true);
    
    $fields = [
        ['title','Non pwodui a','Telefòn Samsung A54','Obligatwa',true],
        ['price','Pri an goud (HTG)','25000','Obligatwa',true],
        ['stock','Kantite (0=ilimite)','10','Obligatwa',true],
        ['category_id','ID kategori','CAT_PHONES','Obligatwa',true],
        ['description','Deskripsyon konplè','Bèl telefòn...','Opsyonèl',false],
        ['title_ht','Tradiksyon Kreyòl','Telefòn Samsung...','Opsyonèl',false],
        ['title_en','Tradiksyon Anglè','Samsung Phone...','Opsyonèl',false],
        ['title_fr','Tradiksyon Fransè','Téléphone Samsung...','Opsyonèl',false],
        ['compare_price','Pri barré (HTG)','30000','Opsyonèl',false],
        ['is_flash_sale','Flash sale (1=wi/0=non)','0','Opsyonèl',false],
    ];
    
    $pdf->SetFont('dejavusans','',7.5);
    foreach ($fields as $i => $f) {
        $bg = $i % 2 === 0 ? [26,28,46] : [30,32,53];
        $pdf->SetFillColor(...$bg);
        $pdf->SetTextColor(255,183,3);
        $pdf->Cell(45,6,$f[0],1,0,'L',true);
        $pdf->SetTextColor(176,179,198);
        $pdf->Cell(60,6,$f[1],1,0,'L',true);
        $pdf->Cell(55,6,$f[2],1,0,'L',true);
        if ($f[4]) {
            $pdf->SetFillColor(58,30,30); $pdf->SetTextColor(239,71,111);
        } else {
            $pdf->SetFillColor(30,58,47); $pdf->SetTextColor(6,214,160);
        }
        $pdf->Cell(25,6,$f[3],1,1,'C',true);
        $pdf->SetFillColor(...$bg);
    }
    
    $pdf->Output('horizonstore_template_pwodui.pdf','D');
    exit;
}

// Fallback: HTML inline konvèti pa navigatè a (print-to-PDF)
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<title>HorizonStore — Template Pwodui</title>
<style>
  @media print { body { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
  body { font-family: Arial, sans-serif; background: #1a1c2e; color: #b0b3c6; margin: 0; padding: 20px; }
  h1 { color: #FFB703; text-align: center; font-size: 20px; margin-bottom: 4px; }
  .sub { text-align: center; color: #b0b3c6; font-size: 11px; margin-bottom: 20px; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
  th { background: #2a2d4a; color: #fff; padding: 7px 8px; font-size: 9px; border: 1px solid #2a2d4a; }
  td { padding: 5px 8px; font-size: 8.5px; border: 1px solid #2a2d4a; }
  tr:nth-child(even) td { background: #1e2035; }
  tr:nth-child(odd) td { background: #1a1c2e; }
  .col-name { color: #FFB703; font-weight: bold; font-family: monospace; }
  .req { background: #3A1E1E; color: #EF476F; font-weight: bold; text-align: center; border-radius: 4px; padding: 2px 6px; font-size: 8px; }
  .opt { background: #1E3A2F; color: #06D6A0; font-weight: bold; text-align: center; border-radius: 4px; padding: 2px 6px; font-size: 8px; }
  h2 { color: #FFB703; font-size: 13px; margin-top: 20px; }
  .rules li { color: #b0b3c6; font-size: 9px; margin-bottom: 4px; }
  .print-btn { background: #FFB703; color: #1a1c2e; border: none; padding: 10px 24px; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 13px; display: block; margin: 0 auto 20px; }
</style>
</head>
<body>
<button class="print-btn" onclick="window.print()">🖨️ Enprime / Sove kòm PDF</button>
<h1>HorizonStore — Template Impoze Pwodui</h1>
<p class="sub">Gid Fòma CSV pou impoze pwodui an mas</p>
<h2>📋 Kolòn Obligatwa ak Opsyonèl</h2>
<table>
<thead><tr><th>Kolòn</th><th>Deskripsyon</th><th>Egzanp</th><th>Estati</th></tr></thead>
<tbody>
<?php
$fields = [
  ['title','Non pwodui a','Telefòn Samsung Galaxy A54','req'],
  ['price','Pri an goud (HTG)','25000','req'],
  ['stock','Kantite disponib (0=ilimite)','10','req'],
  ['category_id','ID kategori pwodui','CAT_PHONES','req'],
  ['description','Deskripsyon konplè','Bèl telefòn ak kamera 64MP','opt'],
  ['title_ht','Tradiksyon Kreyòl','Telefòn Samsung...','opt'],
  ['title_en','Tradiksyon Anglè','Samsung Galaxy A54 Phone','opt'],
  ['title_fr','Tradiksyon Fransè','Téléphone Samsung...','opt'],
  ['compare_price','Pri barré (HTG)','30000','opt'],
  ['is_flash_sale','Flash sale: 1=wi / 0=non','0','opt'],
];
foreach ($fields as $f):
?>
<tr>
  <td class="col-name"><?= $f[0] ?></td>
  <td><?= $f[1] ?></td>
  <td style="color:#b0b3c6"><?= htmlspecialchars($f[2]) ?></td>
  <td><span class="<?= $f[3] ?>"><?= $f[3]==='req'?'Obligatwa':'Opsyonèl' ?></span></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<h2>📄 Egzanp Done (séparateur: vigil ,)</h2>
<table>
<thead><tr><th>title</th><th>price</th><th>stock</th><th>category_id</th><th>compare_price</th><th>is_flash_sale</th></tr></thead>
<tbody>
<tr><td>Telefòn Samsung A54</td><td>25000</td><td>10</td><td>CAT_PHONES</td><td>30000</td><td>0</td></tr>
<tr><td>Laptop HP Pavilion</td><td>85000</td><td>5</td><td>CAT_LAPTOPS</td><td>95000</td><td>0</td></tr>
<tr><td>Kas Sony WH-1000XM5</td><td>12000</td><td>20</td><td>CAT_AUDIO</td><td>15000</td><td>1</td></tr>
</tbody>
</table>
<h2>⚠️ Règleman Enpòtan</h2>
<ul class="rules">
  <li><strong>Séparateur</strong> — Itilize vigil (,) kòm séparateur — PAS point-virgule.</li>
  <li><strong>Kolòn Obligatwa</strong> — title, price, stock, category_id dwe TOUJOU prezan.</li>
  <li><strong>category_id</strong> — Itilize egzakteman ID ki parèt nan lis kategori sou sit la.</li>
  <li><strong>Chif sèlman</strong> — price, stock, compare_price, is_flash_sale: chif pou, pa lèt.</li>
</ul>
</body>
</html>
<?php