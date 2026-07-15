<?php
/**
 * Render Relve Bank (Retrè/Depo) — Excel (.xlsx) via openpyxl
 */

require_once __DIR__ . '/../../../backend/helpers/python_runner.php';
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$L = $data['labels'] ?? hs_report_labels($data['lang'] ?? 'ht');
$filename = $baseFilename . '.xlsx';
$tmpJson  = tempnam(sys_get_temp_dir(), 'hs_fin_');
$tmpXlsx  = tempnam(sys_get_temp_dir(), 'hs_finxlsx_') . '.xlsx';

$sigImgPath = null;
if (!empty($data['signature']['seller_sig_png'])) {
    $sigImgPath = tempnam(sys_get_temp_dir(), 'hs_sig_') . '.png';
    file_put_contents($sigImgPath, base64_decode($data['signature']['seller_sig_png']));
    $data['signature']['seller_sig_path'] = $sigImgPath;
}

file_put_contents($tmpJson, json_encode($data, JSON_UNESCAPED_UNICODE));

$py = <<<'PYEOF'
import sys, json, os
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter
from openpyxl.drawing.image import Image as XLImage

data = json.load(open(sys.argv[1], encoding='utf-8'))
L = data['labels']
wb = Workbook()

GREEN = "16A34A"; RED = "DC2626"; ORANGE = "D97706"; BLUE = "2563EB"
DARK = "0F172A"; GRAY = "64748B"
thin = Side(style="thin", color="E2E8F0")
BORDER = Border(left=thin, right=thin, top=thin, bottom=thin)

def style_cell(cell, bold=False, color=None, fill=None, align="center", size=10, border=True):
    cell.font = Font(bold=bold, color=color or "1E293B", size=size)
    cell.alignment = Alignment(horizontal=align, vertical="center")
    if fill: cell.fill = PatternFill("solid", fgColor=fill)
    if border: cell.border = BORDER

def title_block(ws, title, subtitle, cols='A1:H1'):
    ws.merge_cells(cols); c = ws['A1']; c.value = title
    c.font = Font(bold=True, size=14, color="FFFFFF"); c.fill = PatternFill("solid", fgColor=DARK)
    c.alignment = Alignment(horizontal="left", vertical="center")
    ws.row_dimensions[1].height = 26
    r2 = cols.split(':')[1].replace('1','2')
    ws.merge_cells(f"A2:{r2}"); c2 = ws['A2']; c2.value = subtitle
    c2.font = Font(size=9, color="E2E8F0"); c2.fill = PatternFill("solid", fgColor="1E293B")
    c2.alignment = Alignment(horizontal="left", vertical="center")
    ws.row_dimensions[2].height = 18

def header_row(ws, row, headers, widths):
    for i, h in enumerate(headers, 1):
        cell = ws.cell(row=row, column=i, value=h)
        style_cell(cell, bold=True, color="FFFFFF", fill=DARK, size=9)
        ws.column_dimensions[get_column_letter(i)].width = widths[i-1]

subtitle = f"{data['periode_label']}  ·  {L['lbl_generated_on']} {data['genere_le']}  ·  {data['store_name']}"

# ══════════════ FEY 1: REZIME ══════════════
ws = wb.active; ws.title = L['fin_summary_title']
title_block(ws, f"HorizonStore — {L['stmt_page_title']}", subtitle, 'A1:D1')

r = 4
c1 = ws.cell(row=r, column=1, value=f"{L['stmt_account_holder']}:"); style_cell(c1, bold=True, align="left", border=False)
c2 = ws.cell(row=r, column=2, value=data['seller_name']); style_cell(c2, align="left", border=False)
r += 1
c1 = ws.cell(row=r, column=1, value=f"{L['stmt_business_name']}:"); style_cell(c1, bold=True, align="left", border=False)
c2 = ws.cell(row=r, column=2, value=data['store_name']); style_cell(c2, align="left", border=False)
r += 1
c1 = ws.cell(row=r, column=1, value=f"{L['stmt_account_number']}:"); style_cell(c1, bold=True, align="left", border=False)
c2 = ws.cell(row=r, column=2, value=data['account_number']); style_cell(c2, align="left", border=False)
r += 1
c1 = ws.cell(row=r, column=1, value=f"{L['stmt_email']}:"); style_cell(c1, bold=True, align="left", border=False)
c2 = ws.cell(row=r, column=2, value=data.get('seller_email') or '—'); style_cell(c2, align="left", border=False)
r += 2

c1 = ws.cell(row=r, column=1, value=L['stmt_opening_balance'].upper()); style_cell(c1, color=BLUE, align="left", fill="F0F9FF", size=8)
c2 = ws.cell(row=r, column=2, value=L['stmt_closing_balance'].upper()); style_cell(c2, color=GREEN, align="left", fill="F0FDF4", size=8)
r += 1
c1 = ws.cell(row=r, column=1, value=data['opening_balance']); style_cell(c1, bold=True, align="left", fill="F0F9FF", size=13); c1.number_format = '#,##0 "HTG"'
c2 = ws.cell(row=r, column=2, value=data['closing_balance']); style_cell(c2, bold=True, align="left", fill="F0FDF4", size=13); c2.number_format = '#,##0 "HTG"'
r += 2

tt = data['totals']
kpis = [
    (L['fin_total_deposits'], tt['total_deposit'], GREEN),
    (L['fin_total_withdrawals'], tt['total_withdrawal'], RED),
    (L['fin_total_fees'], tt['total_fee'], ORANGE),
    (L['fin_txn_count'], tt['count'], BLUE),
]
for lbl, val, color in kpis:
    c1 = ws.cell(row=r, column=1, value=lbl); style_cell(c1, bold=True, align="left", fill="F6F8FB", size=9)
    c2 = ws.cell(row=r, column=2, value=val); style_cell(c2, bold=True, color=color, align="left", fill="F6F8FB", size=11)
    r += 1
ws.column_dimensions['A'].width = 28
ws.column_dimensions['B'].width = 22

# ══════════════ FEY 2: TRANZAKSYON ══════════════
ws2 = wb.create_sheet(L['th_txn_description'])
title_block(ws2, data['report_title'], subtitle, 'A1:E1')
headers = [L['th_txn_date'],L['th_txn_description'],L['th_txn_debit'],L['th_txn_credit'],L['th_txn_balance']]
header_row(ws2, 4, headers, [16,40,16,16,16])

# Liy balans douvèti
c1 = ws2.cell(row=5, column=1, value=data['opening_row_date']); style_cell(c1, color=BLUE, fill="F0F9FF")
c2 = ws2.cell(row=5, column=2, value=L['stmt_opening_row']); style_cell(c2, color=BLUE, align="left", fill="F0F9FF")
c3 = ws2.cell(row=5, column=3, value="—"); style_cell(c3, fill="F0F9FF")
c4 = ws2.cell(row=5, column=4, value="—"); style_cell(c4, fill="F0F9FF")
c5 = ws2.cell(row=5, column=5, value=data['opening_balance']); style_cell(c5, bold=True, color=BLUE, fill="F0F9FF")

row = 6
for t in data['transactions']:
    bg = "FFFFFF" if row % 2 else "F6F8FB"
    c1 = ws2.cell(row=row, column=1, value=t['date_fmt']); style_cell(c1, fill=bg)
    c2 = ws2.cell(row=row, column=2, value=t['description']); style_cell(c2, align="left", fill=bg)
    c3 = ws2.cell(row=row, column=3, value=t['amount'] if t['type']=='WITHDRAWAL' else "—"); style_cell(c3, color=RED if t['type']=='WITHDRAWAL' else None, fill=bg)
    c4 = ws2.cell(row=row, column=4, value=t['amount'] if t['type']=='DEPOSIT' else "—"); style_cell(c4, color=GREEN if t['type']=='DEPOSIT' else None, fill=bg)
    c5 = ws2.cell(row=row, column=5, value=t['balance_after']); style_cell(c5, bold=True, fill=bg)
    row += 1
if not data['transactions']:
    ws2.cell(row=row, column=1, value=L['empty_no_transactions'])

# ══════════════ FEY 3: SIYATI ELEKTWONIK ══════════════
ws3 = wb.create_sheet(L['sig_section_title'])
title_block(ws3, L['sig_section_title'], subtitle, 'A1:E1')
sig = data['signature']

disclaimer_text = data.get('category_disclaimer') or sig.get('disclaimer')
if disclaimer_text:
    cd = ws3.cell(row=4, column=1, value=disclaimer_text); style_cell(cd, align="left", fill="F6F8FB", size=7.5, color=GRAY)
    ws3.merge_cells('A4:E4')
    ws3.row_dimensions[4].height = 30

rows_hs = [
    (L['sig_hs_party'], ""),
    (L['sig_hs_role'], ""),
]
r = 6
for lbl, val in rows_hs:
    c1 = ws3.cell(row=r, column=1, value=lbl); style_cell(c1, align="left", fill="F0F9FF", bold=(r==6), color=BLUE if r==6 else "1E293B")
    if val:
        c2 = ws3.cell(row=r, column=2, value=val); style_cell(c2, align="left", fill="F0F9FF", bold=True, color=BLUE)
    r += 1

r = 6
c1 = ws3.cell(row=r, column=4, value=L['sig_seller_party']); style_cell(c1, align="left", fill="F0FDF4", bold=True, color=GREEN)
r += 1
c1 = ws3.cell(row=r, column=4, value=f"{L['sig_name_label']}: {sig['seller_name']}"); style_cell(c1, align="left", fill="F0FDF4")
r += 1
sig_path = sig.get('seller_sig_path')
if sig_path and os.path.isfile(sig_path):
    try:
        img = XLImage(sig_path)
        img.width = 130; img.height = 55
        ws3.add_image(img, f"D{r}")
    except Exception:
        c1 = ws3.cell(row=r, column=4, value=L['sig_no_drawn']); style_cell(c1, align="left", fill="F0FDF4", size=7)
    r += 3
else:
    c1 = ws3.cell(row=r, column=4, value=L['sig_no_drawn']); style_cell(c1, align="left", fill="F0FDF4", size=7)
    r += 1

ws3.column_dimensions['A'].width = 26
ws3.column_dimensions['B'].width = 22
ws3.column_dimensions['C'].width = 3
ws3.column_dimensions['D'].width = 30
ws3.column_dimensions['E'].width = 22

wb.save(sys.argv[2])
print("OK")
PYEOF;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
$pyResult = hs_run_python($pyFile, [$tmpJson, $tmpXlsx]);
$ret = $pyResult['output'];

@unlink($pyFile);
@unlink($tmpJson);
if ($sigImgPath) @unlink($sigImgPath);

if (file_exists($tmpXlsx) && filesize($tmpXlsx) > 0) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmpXlsx));
    readfile($tmpXlsx);
    @unlink($tmpXlsx);
    exit;
}

// ══════════════ CSV FALLBACK ══════════════
$csvFilename = $baseFilename . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $csvFilename . '"');
$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
fputcsv($out, [$data['report_title']]);
fputcsv($out, [$L['lbl_period'], $data['periode_label']]);
fputcsv($out, [$L['stmt_opening_balance'], $data['opening_balance']]);
fputcsv($out, [$L['stmt_closing_balance'], $data['closing_balance']]);
fputcsv($out, []);
fputcsv($out, [$L['th_txn_date'],$L['th_txn_description'],$L['th_txn_debit'],$L['th_txn_credit'],$L['th_txn_balance']]);
fputcsv($out, [$data['opening_row_date'], $L['stmt_opening_row'], '', '', $data['opening_balance']]);
foreach ($data['transactions'] as $t) {
    fputcsv($out, [
        $t['date_fmt'],
        $t['description'],
        $t['type']==='WITHDRAWAL' ? $t['amount'] : '',
        $t['type']==='DEPOSIT' ? $t['amount'] : '',
        $t['balance_after'],
    ]);
}
fputcsv($out, []);
fputcsv($out, [$L['sig_section_title']]);
fputcsv($out, [$L['sig_hs_party']]);
fputcsv($out, [$L['sig_seller_party'], $data['signature']['seller_name']]);
fclose($out);
exit;
