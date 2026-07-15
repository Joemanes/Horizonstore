<?php
/**
 * Render Rapò Vandè — Excel (.xlsx) via openpyxl
 * Plizyè fèy: Rezime, Kategori, Top Vant, Alèt Estòk, Istorik Kòmann, Finans
 */

require_once __DIR__ . '/../../../backend/helpers/python_runner.php';
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$filename = $baseFilename . '.xlsx';
$tmpJson  = tempnam(sys_get_temp_dir(), 'hs_rpt_');
$tmpXlsx  = tempnam(sys_get_temp_dir(), 'hs_xlsx_') . '.xlsx';

$L = $data['labels'] ?? hs_report_labels($data['lang'] ?? 'ht');
$statusLabels = [
    'PENDING'=>$L['status_PENDING'],'PROCESSING'=>$L['status_PROCESSING'],'SHIPPED'=>$L['status_SHIPPED'],
    'DELIVERED'=>$L['status_DELIVERED'],'CANCELLED'=>$L['status_CANCELLED'],'RETURNED'=>$L['status_RETURNED'],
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

data = json.load(open(sys.argv[1], encoding='utf-8'))
L = data['labels']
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

subtitle = f"{data['periode_label']}  ·  {L['lbl_generated_on']} {data['genere_le']}  ·  {data['store_name']}"

# ══════════════ FEY 1: REZIME ══════════════
ws = wb.active; ws.title = L['sheet_summary']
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
    (L['kpi_active_products'], r['nb_actifs'], "2563EB"),
    (L['kpi_stock_value'] + " (HTG)", r['valeur_stock'], GREEN),
    (L['kpi_stockouts'], r['ruptures'], RED),
    (L['kpi_low_stock'], r['stock_bas'], ORANGE),
    (L['kpi_sold_value'] + " (HTG)", r['valeur_vendue'], GREEN),
    (L['kpi_delivered_orders'], r['nb_commandes'], "2563EB"),
    (L['lbl_units_sold'], r['unites_vendues'], "2563EB"),
    (L['lbl_orders_processing'], r['commandes_en_cours'], ORANGE),
    (L['lbl_orders_cancelled'], r['commandes_anile'], RED),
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
ws2 = wb.create_sheet(L['sheet_categories'])
title_block(ws2, L['sec_categories'], subtitle)
headers = [L['th_category'],L['th_products'],L['th_stock'],L['th_stock_value'],L['th_sold'],L['th_revenue_period']]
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
    ws2.cell(row=5, column=1, value=L['empty_no_products'])

# ══════════════ FEY 3: TOP VANT ══════════════
ws3 = wb.create_sheet(L['sheet_top_sales'])
title_block(ws3, L['sec_top_sales'], subtitle)
header_row(ws3, 4, [L['th_product'],L['th_category'],L['th_qty_sold'],L['th_revenue']], [40,22,14,18])
row = 5
for t in data['top_ventes']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    vals = [t.get('title') or '—', t.get('category') or '—', t['qte_vendue'], t['revenu']]
    for ci, v in enumerate(vals, 1):
        cell = ws3.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==1 else "center")
    row += 1
if not data['top_ventes']:
    ws3.cell(row=5, column=1, value=L['empty_no_sales'])

# ══════════════ FEY 4: ALÈT ESTÒK ══════════════
ws4 = wb.create_sheet(L['sheet_alerts'])
title_block(ws4, L['sec_alerts'], subtitle)
header_row(ws4, 4, [L['th_product'],L['th_category'],L['th_stock'],L['th_threshold'],L['th_alert_status']], [38,22,10,10,14])
row = 5
for a in data['alertes']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    lbl = L['lbl_stockout'] if a['is_rupture'] else L['lbl_low_stock']
    col = RED if a['is_rupture'] else ORANGE
    vals = [a['title'], a['category'], a['stock'], a['seuil']]
    for ci, v in enumerate(vals, 1):
        cell = ws4.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==1 else "center")
    ecell = ws4.cell(row=row, column=5, value=lbl)
    style_cell(ecell, bold=True, color=col, fill=bg)
    row += 1
if not data['alertes']:
    ws4.cell(row=5, column=1, value=L['empty_no_alerts'])

# ══════════════ FEY 5: ISTORIK KÒMANN ══════════════
ws5 = wb.create_sheet(L['sheet_history'])
title_block(ws5, L['sec_history'], subtitle)
header_row(ws5, 4, [L['th_date'],L['th_product'],L['th_qty'],L['th_price'],L['th_total'],L['th_order_status']], [18,34,8,14,14,14])
row = 5
for m in data['mouvements']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    vals = [m['date_fmt'], m.get('produit') or '—', m['quantity'], m['price'], m['total_ligne'], m['status_label']]
    for ci, v in enumerate(vals, 1):
        cell = ws5.cell(row=row, column=ci, value=v)
        style_cell(cell, fill=bg, align="left" if ci==2 else "center")
    row += 1
if not data['mouvements']:
    ws5.cell(row=5, column=1, value=L['empty_no_orders'])
elif data['total_mouvements'] > len(data['mouvements']):
    note = ws5.cell(row=row+1, column=1, value=L['note_partial_orders'] % (len(data['mouvements']), data['total_mouvements']))
    style_cell(note, size=8, color=GRAY, align="left", border=False)

# ══════════════ FEY 6: SENTÈZ FINANSYE ══════════════
ws6 = wb.create_sheet(L['sheet_finance'])
title_block(ws6, L['sec_finance'], subtitle)
f = data['finance']
frows = [
    (L['fin_current_stock_value'], f['valeur_stock'], False),
    (L['fin_period_revenue'], f['valeur_vendue'], False),
    (L['fin_commission_estimated'] % f['commission_rate'], -f['commission_estime'], False),
    (L['fin_net_revenue_estimated'], f['revenu_net_estime'], True),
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

# ── Siyati elektwonik (si genyen) ──
sig = data.get('signature')
if sig and sig.get('image_path'):
    row += 2
    try:
        simg = XLImage(sig['image_path'])
        simg.width = 160; simg.height = 58
        ws6.add_image(simg, f'A{row}')
    except Exception:
        pass
    row += 4
    c1 = ws6.cell(row=row, column=1, value=sig.get('signer_name',''))
    style_cell(c1, bold=True, align="left", border=False)
    row += 1
    c2 = ws6.cell(row=row, column=1, value='Signé électroniquement le ' + str(sig.get('signed_at','')))
    style_cell(c2, size=8, color=GRAY, align="left", border=False)

for sheet in wb.worksheets:
    sheet.freeze_panes = "A5"

wb.save(sys.argv[2])
PY;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
$pyResult = hs_run_python($pyFile, [$tmpJson, $tmpXlsx]);
$ret = $pyResult['output'];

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
fputcsv($out, [$L['sec_summary']]);
fputcsv($out, [$L['kpi_active_products'],$L['kpi_stock_value'],$L['kpi_stockouts'],$L['kpi_low_stock'],$L['kpi_sold_value'],$L['kpi_delivered_orders']]);
$r = $data['resume'];
fputcsv($out, [$r['nb_actifs'],$r['valeur_stock'],$r['ruptures'],$r['stock_bas'],$r['valeur_vendue'],$r['nb_commandes']]);
fputcsv($out, []);
fputcsv($out, [$L['sec_categories']]);
fputcsv($out, [$L['th_category'],$L['th_products'],$L['th_stock'],$L['th_stock_value'],$L['th_sold'],$L['th_revenue_period']]);
foreach ($data['categories'] as $c) {
    fputcsv($out, [$c['cat_name'],$c['nb_produits'],$c['stock_total'],$c['valeur_stock'],$c['unites_vendues'],$c['valeur_vendue']]);
}
fputcsv($out, []);
fputcsv($out, [$L['sec_history']]);
fputcsv($out, [$L['th_date'],$L['th_product'],$L['th_qty'],$L['th_price'],$L['th_total'],$L['th_order_status']]);
foreach ($data['mouvements'] as $m) {
    fputcsv($out, [$m['date_fmt'],$m['produit'],$m['quantity'],$m['price'],$m['total_ligne'],$m['status_label']]);
}
fclose($out);
exit;
