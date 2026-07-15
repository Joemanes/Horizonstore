<?php
/**
 * Render Rapò Vandè — Excel (.xlsx) via openpyxl
 * Plizyè fèy: Rezime, Kategori, Top Vant, Alèt Estòk, Istorik Kòmann, Finans
 */

$filename = $baseFilename . '.xlsx';
$tmpJson  = tempnam(sys_get_temp_dir(), 'hs_rpt_');
$tmpXlsx  = tempnam(sys_get_temp_dir(), 'hs_xlsx_') . '.xlsx';

$statusLabels = [
    'PENDING'=>'An atant','PROCESSING'=>'An tretman','SHIPPED'=>'Ekspedye',
    'DELIVERED'=>'Livre','CANCELLED'=>'Anile','RETURNED'=>'Retounen',
];
foreach ($data['mouvements'] as &$m) {
    $m['status_label'] = $statusLabels[$m['status']] ?? $m['status'];
    $m['date_fmt'] = date('d/m/Y H:i', strtotime($m['created_at']));
}
unset($m);
foreach ($data['alertes'] as &$a) { $a['is_rupture'] = ((int)$a['stock'] === 0); }
unset($a);

file_put_contents($tmpJson, json_encode($data, JSON_UNESCAPED_UNICODE));

$py = <<<'PY'
import sys, json
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter
from openpyxl.drawing.image import Image as XLImage

data = json.load(open(sys.argv[1]))
wb = Workbook()

thin = Side(style='thin', color="D9DEE8")
brd  = Border(left=thin, right=thin, top=thin, bottom=thin)
NAVY  = "0F172A"; WHITE = "FFFFFF"; GOLD = "C9A84C"
GREEN = "16A34A"; RED = "DC2626"; ORANGE = "D97706"; GRAY = "64748B"

def style_cell(cell, bold=False, size=10, color="1E293B", fill=None, align="center", border=True):
    cell.font = Font(name="Calibri", bold=bold, size=size, color=color)
    cell.alignment = Alignment(horizontal=align, vertical="center", wrap_text=True)
    if fill: cell.fill = PatternFill("solid", fgColor=fill)
    if border: cell.border = brd
    return cell

def title_block(ws, title, subtitle):
    ws.merge_cells("A1:F1")
    c = ws.cell(row=1, column=1, value=title)
    style_cell(c, bold=True, size=14, color=WHITE, fill=NAVY, align="left")
    ws.row_dimensions[1].height = 26
    ws.merge_cells("A2:F2")
    c2 = ws.cell(row=2, column=1, value=subtitle)
    style_cell(c2, size=9, color="E2E8F0", fill="1E293B", align="left")
    ws.row_dimensions[2].height = 18

def header_row(ws, row, headers, widths_cols):
    for ci, h in enumerate(headers, 1):
        c = ws.cell(row=row, column=ci, value=h)
        style_cell(c, bold=True, size=9.5, color=WHITE, fill=NAVY)
    for ci, w in enumerate(widths_cols, 1):
        ws.column_dimensions[get_column_letter(ci)].width = w
    ws.row_dimensions[row].height = 20

subtitle = f"{data['periode_label']}  ·  Jenere le {data['genere_le']}  ·  {data['store_name']}"

# ══════════════ FEY 1: REZIME ══════════════
ws = wb.active; ws.title = "Rezime"
title_block(ws, f"HorizonStore — {data['periode_titre']}", subtitle)

if data.get('logo_path'):
    try:
        img = XLImage(data['logo_path'])
        img.width = 60; img.height = 60
        ws.add_image(img, "H1")
    except Exception:
        pass

r = data['resume']
kpis = [
    ("Pwodui Aktif", r['nb_actifs'], "2563EB"),
    ("Valè Estòk (HTG)", r['valeur_stock'], GREEN),
    ("Rupti Estòk", r['ruptures'], RED),
    ("Stock Ba", r['stock_bas'], ORANGE),
    ("Valè Vandi Peryòd (HTG)", r['valeur_vendue'], GREEN),
    ("Kòmand Livre", r['nb_commandes'], "2563EB"),
    ("Atik Vandi", r['unites_vendues'], "2563EB"),
    ("Kòmand An Tretman", r['commandes_en_cours'], ORANGE),
    ("Kòmand Anile", r['commandes_anile'], RED),
]
row0 = 4
for i, (lbl, val, color) in enumerate(kpis):
    row = row0 + (i // 3) * 3
    col = 1 + (i % 3) * 2
    ws.merge_cells(start_row=row, start_column=col, end_row=row, end_column=col+1)
    c = ws.cell(row=row, column=col, value=lbl)
    style_cell(c, size=8.5, color=GRAY, fill="F5F7FA", align="left")
    ws.merge_cells(start_row=row+1, start_column=col, end_row=row+1, end_column=col+1)
    v = ws.cell(row=row+1, column=col, value=val)
    style_cell(v, bold=True, size=13, color=color, fill="F5F7FA", align="left")
    ws.row_dimensions[row].height = 16
    ws.row_dimensions[row+1].height = 22
for ci in range(1,7):
    ws.column_dimensions[get_column_letter(ci)].width = 20

# ══════════════ FEY 2: KATEGORI ══════════════
ws2 = wb.create_sheet("Analiz pa Kategori")
title_block(ws2, "Analiz pa Kategori", subtitle)
headers = ["Kategori","Pwodui","Stock","Valè Stock (HTG)","Vandi (Peryòd)","Revni Peryòd (HTG)"]
header_row(ws2, 4, headers, [28,12,12,18,16,18])
row = 5
for c in data['categories']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    vals = [f"{c['cat_icon']} {c['cat_name']}", c['nb_produits'], c['stock_total'], c['valeur_stock'], c['unites_vendues'], c['valeur_vendue']]
    for ci, v in enumerate(vals, 1):
        cell = ws2.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==1 else "center")
    row += 1
if not data['categories']:
    ws2.cell(row=5, column=1, value="Pa gen pwodui aktif.")

# ══════════════ FEY 3: TOP VANT ══════════════
ws3 = wb.create_sheet("Top Vant")
title_block(ws3, "Top Vant nan Peryòd la", subtitle)
header_row(ws3, 4, ["Pwodui","Kategori","Qte Vandi","Revni (HTG)"], [40,22,14,18])
row = 5
for t in data['top_ventes']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    vals = [t.get('title') or '—', t.get('category') or '—', t['qte_vendue'], t['revenu']]
    for ci, v in enumerate(vals, 1):
        cell = ws3.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==1 else "center")
    row += 1
if not data['top_ventes']:
    ws3.cell(row=5, column=1, value="Pa gen okenn vant livre nan peryòd sa a.")

# ══════════════ FEY 4: ALÈT ESTÒK ══════════════
ws4 = wb.create_sheet("Alèt Estòk")
title_block(ws4, "Pwodui an Alèt (Stock Ba / Rupti)", subtitle)
header_row(ws4, 4, ["Pwodui","Kategori","Stock","Seuil","Eta"], [38,22,10,10,14])
row = 5
for a in data['alertes']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    lbl = "RUPTI" if a['is_rupture'] else "STOCK BA"
    col = RED if a['is_rupture'] else ORANGE
    vals = [a['title'], a['category'], a['stock'], a['seuil']]
    for ci, v in enumerate(vals, 1):
        cell = ws4.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==1 else "center")
    ecell = ws4.cell(row=row, column=5, value=lbl)
    style_cell(ecell, bold=True, color=col, fill=bg)
    row += 1
if not data['alertes']:
    ws4.cell(row=5, column=1, value="✓ Okenn pwodui an alèt — estòk ou an bon eta.")

# ══════════════ FEY 5: ISTORIK KÒMANN ══════════════
ws5 = wb.create_sheet("Istorik Kòmann")
title_block(ws5, "Istorik Kòmann nan Peryòd la", subtitle)
header_row(ws5, 4, ["Dat","Pwodui","Qte","Pri (HTG)","Total (HTG)","Estati"], [18,34,8,14,14,14])
row = 5
for m in data['mouvements']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    vals = [m['date_fmt'], m.get('produit') or '—', m['quantity'], m['price'], m['total_ligne'], m['status_label']]
    for ci, v in enumerate(vals, 1):
        cell = ws5.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==2 else "center")
    row += 1
if not data['mouvements']:
    ws5.cell(row=5, column=1, value="Pa gen okenn kòmann nan peryòd sa a.")
elif data['total_mouvements'] > len(data['mouvements']):
    note = ws5.cell(row=row+1, column=1, value=f"Nòt: {len(data['mouvements'])} sou {data['total_mouvements']} kòmann total afiche.")
    style_cell(note, size=8, color=GRAY, align="left", border=False)

# ══════════════ FEY 6: SENTÈZ FINANSYE ══════════════
ws6 = wb.create_sheet("Sentèz Finansye")
title_block(ws6, "Sentèz Finansye", subtitle)
f = data['finance']
frows = [
    ("Valè total estòk aktyèl", f['valeur_stock'], False),
    ("Chif afè peryòd la (vant livre)", f['valeur_vendue'], False),
    (f"Komisyon HorizonStore estime ({f['commission_rate']}%)", -f['commission_estime'], False),
    ("Revni net estime pou vandè a", f['revenu_net_estime'], True),
]
row = 4
for lbl, val, bold in frows:
    fill = "ECFDF5" if bold else "F8F9FA"
    color = GREEN if bold else "1E293B"
    ws6.merge_cells(start_row=row, start_column=1, end_row=row, end_column=3)
    c1 = ws6.cell(row=row, column=1, value=lbl)
    style_cell(c1, bold=bold, color=color, fill=fill, align="left")
    c2 = ws6.cell(row=row, column=4, value=round(val,2))
    c2.number_format = '#,##0.00 "HTG"'
    style_cell(c2, bold=bold, color=color, fill=fill, align="right")
    ws6.row_dimensions[row].height = 20
    row += 1
for ci, w in zip(range(1,5), [22,10,10,20]):
    ws6.column_dimensions[get_column_letter(ci)].width = w

for sheet in wb.worksheets:
    sheet.freeze_panes = "A5"

wb.save(sys.argv[2])
PY;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
$ret = shell_exec("python3 \"$pyFile\" \"$tmpJson\" \"$tmpXlsx\" 2>&1");
if (!file_exists($tmpXlsx) || filesize($tmpXlsx) === 0) {
    $ret = shell_exec("python \"$pyFile\" \"$tmpJson\" \"$tmpXlsx\" 2>&1");
}

if (file_exists($tmpXlsx) && filesize($tmpXlsx) > 0) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Cache-Control: max-age=0');
    readfile($tmpXlsx);
    @unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);
    exit;
}

@unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);

// ── Fallback CSV byen ranje si openpyxl pa disponib ──
$filenameCsv = str_replace('.xlsx', '.csv', $filename);
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$filenameCsv\"");
$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
fputcsv($out, [$data['store_name'], $data['periode_titre'], $data['periode_label']]);
fputcsv($out, []);
fputcsv($out, ['REZIME EGZEKITIF']);
fputcsv($out, ['Pwodui Aktif','Valè Estòk','Rupti','Stock Ba','Valè Vandi','Kòmand Livre']);
$r = $data['resume'];
fputcsv($out, [$r['nb_actifs'],$r['valeur_stock'],$r['ruptures'],$r['stock_bas'],$r['valeur_vendue'],$r['nb_commandes']]);
fputcsv($out, []);
fputcsv($out, ['ANALIZ PA KATEGORI']);
fputcsv($out, ['Kategori','Pwodui','Stock','Valè Stock','Vandi','Revni']);
foreach ($data['categories'] as $c) {
    fputcsv($out, [$c['cat_name'],$c['nb_produits'],$c['stock_total'],$c['valeur_stock'],$c['unites_vendues'],$c['valeur_vendue']]);
}
fputcsv($out, []);
fputcsv($out, ['ISTORIK KÒMANN']);
fputcsv($out, ['Dat','Pwodui','Qte','Pri','Total','Estati']);
foreach ($data['mouvements'] as $m) {
    fputcsv($out, [$m['date_fmt'],$m['produit'],$m['quantity'],$m['price'],$m['total_ligne'],$m['status_label']]);
}
fclose($out);
exit;
