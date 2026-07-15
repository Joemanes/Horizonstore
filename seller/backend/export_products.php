<?php
/**
 * HorizonStore — Ekspo Pwodui (PDF / Word / Excel)
 * seller/backend/export_products.php
 *
 * Paramèt GET:
 *   format   = pdf | docx | xlsx
 *   scope    = all | category | selected
 *   cat_id   = ID kategori (si scope=category)
 *   ids      = id1,id2,id3 (si scope=selected)
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

$format = $_GET['format'] ?? 'pdf';
$scope  = $_GET['scope']  ?? 'all';
$catId  = trim($_GET['cat_id'] ?? '');
$rawIds = trim($_GET['ids'] ?? '');

// ── Rekipere pwodui selon filtre ────────────────────────────────
$sql = "
    SELECT p.id, p.title, p.price, p.stock,
           COALESCE(c.name,'—') AS category,
           p.is_active
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.seller_id = ?
";
$params = [$sid];

if ($scope === 'category' && $catId) {
    $sql    .= " AND p.category_id = ?";
    $params[] = $catId;
} elseif ($scope === 'selected' && $rawIds) {
    $ids = array_filter(array_map('trim', explode(',', $rawIds)));
    if ($ids) {
        $ph    = implode(',', array_fill(0, count($ids), '?'));
        $sql  .= " AND p.id IN ($ph)";
        $params = array_merge($params, $ids);
    }
}

$sql .= " ORDER BY p.title ASC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($products)) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<p style="font-family:sans-serif;padding:20px;color:red">⚠️ Okenn pwodui jwenn pou seleksyon sa a.</p>';
    exit;
}

// ── Prepare done ────────────────────────────────────────────────
$storeName = htmlspecialchars($seller['store_name'] ?? 'Boutik');
$date      = date('d/m/Y H:i');
$cols      = ['Tit Pwodui', 'Kategori', 'Pri (HTG)', 'Stock', 'Estati'];

function prodRows(array $products): array {
    $rows = [];
    foreach ($products as $p) {
        $rows[] = [
            $p['title'],
            $p['category'],
            number_format((float)$p['price'], 0, '.', ' '),
            $p['stock'] == 0 ? 'Ilimite' : (int)$p['stock'],
            $p['is_active'] ? 'Aktif' : 'Inaktif',
        ];
    }
    return $rows;
}
$rows = prodRows($products);

// ════════════════════════════════════════════════════════════════
// PDF — via HTML pou enprime (fallback si pa gen TCPDF)
// ════════════════════════════════════════════════════════════════
if ($format === 'pdf') {

    if (class_exists('TCPDF')) {
        // TCPDF path
        $pdf = new TCPDF('L','mm','A4',true,'UTF-8',false);
        $pdf->SetCreator('HorizonStore');
        $pdf->SetTitle("Rapò Pwodui — $storeName");
        $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
        $pdf->AddPage(); $pdf->SetMargins(12,12,12);

        $pdf->SetFont('dejavusans','B',14);
        $pdf->SetTextColor(255,183,3);
        $pdf->Cell(0,8,"HorizonStore — Rapò Pwodui",0,1,'C');
        $pdf->SetFont('dejavusans','',9);
        $pdf->SetTextColor(176,179,198);
        $pdf->Cell(0,5,"$storeName  ·  Ekspo: $date  ·  ".count($products)." pwodui",0,1,'C');
        $pdf->Ln(4);

        // Header
        $pdf->SetFont('dejavusans','B',8.5);
        $pdf->SetFillColor(42,45,74); $pdf->SetTextColor(255,255,255);
        $widths = [90,45,30,22,22];
        foreach ([$cols, $widths] as $_) {}
        foreach ($cols as $i=>$c) $pdf->Cell($widths[$i],7,$c,1,0,'C',true);
        $pdf->Ln();

        $pdf->SetFont('dejavusans','',8);
        foreach ($rows as $ri=>$r) {
            $bg = $ri%2===0?[26,28,46]:[30,32,53];
            $pdf->SetFillColor(...$bg);
            $pdf->SetTextColor(176,179,198);
            foreach ($r as $i=>$v) {
                $align = $i===0?'L':'C';
                $pdf->Cell($widths[$i],6,$v,1,0,$align,true);
            }
            $pdf->Ln();
        }
        $pdf->Output("horizonstore_produi_$date.pdf",'D');
        exit;
    }

    // Fallback HTML (enprime → PDF)
    header('Content-Type: text/html; charset=utf-8');
    $rows_html = '';
    foreach ($rows as $ri => $r) {
        $bg = $ri%2===0?'#1a1c2e':'#1e2035';
        $status_color = $r[4]==='Aktif'?'#06D6A0':'#EF476F';
        $rows_html .= "<tr style='background:$bg'>";
        $rows_html .= "<td style='text-align:left'>".htmlspecialchars($r[0])."</td>";
        $rows_html .= "<td>".htmlspecialchars($r[1])."</td>";
        $rows_html .= "<td>".htmlspecialchars($r[2])."</td>";
        $rows_html .= "<td>".htmlspecialchars($r[3])."</td>";
        $rows_html .= "<td style='color:$status_color;font-weight:700'>".htmlspecialchars($r[4])."</td>";
        $rows_html .= "</tr>";
    }
    $col_headers = implode('', array_map(fn($c)=>"<th>$c</th>", $cols));
    echo <<<HTML
<!DOCTYPE html><html lang="ht"><head><meta charset="UTF-8">
<title>Rapò Pwodui — $storeName</title>
<style>
  @media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact}.no-print{display:none}}
  body{font-family:Arial,sans-serif;background:#1a1c2e;color:#b0b3c6;margin:0;padding:20px}
  h1{color:#FFB703;text-align:center;font-size:18px;margin-bottom:4px}
  .meta{text-align:center;font-size:10px;color:#b0b3c6;margin-bottom:18px}
  table{width:100%;border-collapse:collapse}
  th{background:#2a2d4a;color:#fff;padding:7px 10px;font-size:9px;border:1px solid #2a2d4a;text-align:center}
  td{padding:5px 10px;font-size:9px;border:1px solid #2a2d4a;color:#b0b3c6;text-align:center}
  .btn{background:#FFB703;color:#1a1c2e;border:none;padding:9px 22px;border-radius:8px;font-weight:700;cursor:pointer;font-size:13px;display:block;margin:0 auto 18px}
</style></head><body>
<button class="btn no-print" onclick="window.print()">🖨️ Enprime / Sove PDF</button>
<h1>HorizonStore — Rapò Pwodui</h1>
<p class="meta">$storeName &nbsp;·&nbsp; Ekspo: $date &nbsp;·&nbsp; {count($products)} pwodui</p>
<table><thead><tr>$col_headers</tr></thead><tbody>$rows_html</tbody></table>
</body></html>
HTML;
    exit;
}

// ════════════════════════════════════════════════════════════════
// EXCEL (.xlsx) — openpyxl via Python (si disponib) sinon CSV
// ════════════════════════════════════════════════════════════════
if ($format === 'xlsx') {
    $filename = "horizonstore_produi_" . date('Ymd_Hi') . ".xlsx";

    // Tante kreye xlsx via Python openpyxl
    $tmpJson = tempnam(sys_get_temp_dir(), 'hs_prod_');
    $tmpXlsx = tempnam(sys_get_temp_dir(), 'hs_xlsx_') . '.xlsx';
    file_put_contents($tmpJson, json_encode([
        'store' => $storeName,
        'date'  => $date,
        'cols'  => $cols,
        'rows'  => $rows,
        'count' => count($products),
    ]));

    $py = <<<'PY'
import sys, json
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side

data = json.load(open(sys.argv[1]))
wb = Workbook(); ws = wb.active; ws.title = "Pwodui"

thin = Side(style='thin', color="2A2D4A")
brd  = Border(left=thin,right=thin,top=thin,bottom=thin)

def cell(r,c,v,bold=False,fg="1A1C2E",tc="B0B3C6",sz=9,al="center"):
    cl = ws.cell(row=r,column=c,value=v)
    cl.font = Font(name="Arial",bold=bold,size=sz,color=tc)
    cl.fill = PatternFill("solid",fgColor=fg)
    cl.alignment = Alignment(horizontal=al,vertical="center",wrap_text=True)
    cl.border = brd
    return cl

# Title row
ws.merge_cells("A1:E1")
cell(1,1,f"HorizonStore — Rapò Pwodui",bold=True,fg="1A1C2E",tc="FFB703",sz=13,al="center")
ws.row_dimensions[1].height = 28

# Meta row
ws.merge_cells("A2:E2")
cell(2,1,f"{data['store']}  ·  {data['date']}  ·  {data['count']} pwodui",fg="191B2E",tc="B0B3C6",sz=8,al="center")
ws.row_dimensions[2].height = 16

# Header row
for ci, col in enumerate(data['cols'], 1):
    cell(3,ci,col,bold=True,fg="2A2D4A",tc="FFFFFF",sz=9)
ws.row_dimensions[3].height = 20

# Data rows
for ri, row in enumerate(data['rows'], 4):
    bg = "1E2035" if ri%2==0 else "1A1C2E"
    for ci, val in enumerate(row, 1):
        al = "left" if ci==1 else "center"
        tc = "06D6A0" if (ci==5 and str(val)=="Aktif") else ("EF476F" if (ci==5 and str(val)=="Inaktif") else "B0B3C6")
        cell(ri, ci, str(val), fg=bg, tc=tc, al=al)
    ws.row_dimensions[ri].height = 16

# Widths
for ci, w in zip("ABCDE",[42,22,14,10,12]):
    ws.column_dimensions[ci].width = w
ws.freeze_panes = "A4"

wb.save(sys.argv[2])
PY;
    $pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
    file_put_contents($pyFile, $py);
    $ret = shell_exec("python \"$pyFile\" \"$tmpJson\" \"$tmpXlsx\" 2>&1");

    if (file_exists($tmpXlsx) && filesize($tmpXlsx) > 0) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Cache-Control: max-age=0');
        readfile($tmpXlsx);
        unlink($tmpJson); unlink($tmpXlsx); unlink($pyFile);
        exit;
    }

    // Fallback CSV byenranje
    unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);
    $filename = str_replace('.xlsx','.csv',$filename);
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    $out = fopen('php://output','w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, $cols, ',');
    foreach ($rows as $r) fputcsv($out, $r, ',');
    fclose($out);
    exit;
}

// ════════════════════════════════════════════════════════════════
// WORD (.docx) — python-docx sinon HTML
// ════════════════════════════════════════════════════════════════
if ($format === 'docx') {
    $filename = "horizonstore_produi_" . date('Ymd_Hi') . ".docx";
    $tmpJson  = tempnam(sys_get_temp_dir(), 'hs_prod_');
    $tmpDocx  = tempnam(sys_get_temp_dir(), 'hs_docx_') . '.docx';
    file_put_contents($tmpJson, json_encode([
        'store' => $storeName, 'date' => $date,
        'cols'  => $cols,      'rows' => $rows, 'count' => count($products),
    ]));

    $py = <<<'PY'
import sys, json
from docx import Document
from docx.shared import Pt, RGBColor, Cm
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement

def hex2rgb(h):
    h=h.lstrip('#')
    return RGBColor(int(h[0:2],16),int(h[2:4],16),int(h[4:6],16))

def bg(cell, hexc):
    tc=cell._tc; p=tc.get_or_add_tcPr()
    s=OxmlElement('w:shd')
    s.set(qn('w:val'),'clear'); s.set(qn('w:color'),'auto')
    s.set(qn('w:fill'),hexc.lstrip('#')); p.append(s)

def border(cell, c="2A2D4A"):
    tc=cell._tc; p=tc.get_or_add_tcPr()
    b=OxmlElement('w:tcBorders')
    for side in ('top','left','bottom','right'):
        el=OxmlElement(f'w:{side}')
        el.set(qn('w:val'),'single'); el.set(qn('w:sz'),'4'); el.set(qn('w:color'),c)
        b.append(el)
    p.append(b)

data=json.load(open(sys.argv[1]))
doc=Document()
for s in doc.sections:
    s.top_margin=Cm(1.5); s.bottom_margin=Cm(1.5)
    s.left_margin=Cm(1.5); s.right_margin=Cm(1.5)

h=doc.add_heading('',0); h.alignment=WD_ALIGN_PARAGRAPH.CENTER
r=h.add_run('HorizonStore — Rapò Pwodui')
r.font.color.rgb=hex2rgb('FFB703'); r.font.size=Pt(16); r.font.bold=True

m=doc.add_paragraph(); m.alignment=WD_ALIGN_PARAGRAPH.CENTER
mr=m.add_run(f"{data['store']}  ·  {data['date']}  ·  {data['count']} pwodui")
mr.font.color.rgb=hex2rgb('B0B3C6'); mr.font.size=Pt(8.5)

doc.add_paragraph()
all_rows=[data['cols']]+data['rows']
col_w=[Cm(7.5),Cm(3.5),Cm(2.8),Cm(2.2),Cm(2.2)]
tbl=doc.add_table(rows=len(all_rows),cols=5)
tbl.alignment=WD_TABLE_ALIGNMENT.CENTER
for ri,row in enumerate(all_rows):
    for ci,val in enumerate(row):
        cell=tbl.rows[ri].cells[ci]
        cell.width=col_w[ci]
        p=cell.paragraphs[0]
        p.alignment=WD_ALIGN_PARAGRAPH.LEFT if ci==0 else WD_ALIGN_PARAGRAPH.CENTER
        run=p.add_run(str(val))
        run.font.size=Pt(8.5)
        border(cell)
        if ri==0:
            run.font.bold=True; run.font.color.rgb=hex2rgb('FFFFFF')
            bg(cell,'2A2D4A')
        else:
            b='1E2035' if ri%2==0 else '1A1C2E'
            bg(cell,b)
            if ci==4:
                c='06D6A0' if val=='Aktif' else 'EF476F'
                run.font.color.rgb=hex2rgb(c); run.font.bold=True
            else:
                run.font.color.rgb=hex2rgb('B0B3C6' if ci>0 else 'FFB703')
                if ci==0: run.font.bold=True

doc.save(sys.argv[2])
PY;
    $pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
    file_put_contents($pyFile, $py);
    shell_exec("python \"$pyFile\" \"$tmpJson\" \"$tmpDocx\" 2>&1");

    if (file_exists($tmpDocx) && filesize($tmpDocx) > 0) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        readfile($tmpDocx);
        unlink($tmpJson); unlink($tmpDocx); unlink($pyFile);
        exit;
    }
    @unlink($tmpJson); @unlink($tmpDocx); @unlink($pyFile);
    header('Content-Type: text/html; charset=utf-8');
    echo '<p style="color:red;font-family:sans-serif;padding:20px">⚠️ Erè: python-docx pa disponib sou sèvè a. Itilize PDF oswa Excel.</p>';
    exit;
}