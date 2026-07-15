<?php
/**
 * Render Relve Bank (Retrè/Depo) — Word (.docx) via python-docx
 */

require_once __DIR__ . '/../../../backend/helpers/python_runner.php';
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$filename = $baseFilename . '.docx';
$tmpJson  = tempnam(sys_get_temp_dir(), 'hs_fin_');
$tmpDocx  = tempnam(sys_get_temp_dir(), 'hs_findocx_') . '.docx';

// Ekri siyati vandè a (si genyen) nan yon fichye PNG tanporè pou python li
$sigImgPath = null;
if (!empty($data['signature']['seller_sig_png'])) {
    $sigImgPath = tempnam(sys_get_temp_dir(), 'hs_sig_') . '.png';
    file_put_contents($sigImgPath, base64_decode($data['signature']['seller_sig_png']));
    $data['signature']['seller_sig_path'] = $sigImgPath;
}

file_put_contents($tmpJson, json_encode($data, JSON_UNESCAPED_UNICODE));

$py = <<<'PYEOF'
import sys, json, os
from docx import Document
from docx.shared import Pt, RGBColor, Cm
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement

data = json.load(open(sys.argv[1], encoding='utf-8'))
L = data['labels']
doc = Document()

GREEN = RGBColor(0x16,0xA3,0x4A); RED = RGBColor(0xDC,0x26,0x26)
ORANGE = RGBColor(0xD9,0x77,0x06); BLUE = RGBColor(0x25,0x63,0xEB)
DARK = RGBColor(0x0F,0x17,0x2A); GRAY = RGBColor(0x64,0x74,0x8B)

def shade(cell, color_hex):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:fill'), color_hex)
    tcPr.append(shd)

def set_cell(cell, text, size=9, bold=False, color=None, align=WD_ALIGN_PARAGRAPH.CENTER, fill=None):
    cell.text = ''
    p = cell.paragraphs[0]; p.alignment = align
    run = p.add_run(str(text))
    run.font.size = Pt(size); run.font.bold = bold
    if color: run.font.color.rgb = color
    if fill: shade(cell, fill)

def section_title(text):
    p = doc.add_paragraph()
    r = p.add_run(text)
    r.font.size = Pt(13); r.font.bold = True; r.font.color.rgb = DARK

# ── Header banner ──
btbl = doc.add_table(rows=3, cols=1)
set_cell(btbl.rows[0].cells[0], f"HorizonStore — {L['stmt_page_title']}", size=14, bold=True, color=RGBColor(0xFF,0xFF,0xFF), align=WD_ALIGN_PARAGRAPH.LEFT, fill="0F172A")
set_cell(btbl.rows[1].cells[0], data['report_title'], size=11, bold=True, color=RGBColor(0xFF,0xFF,0xFF), align=WD_ALIGN_PARAGRAPH.LEFT, fill="0F172A")
set_cell(btbl.rows[2].cells[0], f"{L['lbl_period']}: {data['periode_label']}   ·   {L['lbl_generated_on']}: {data['genere_le']}", size=8.5, color=RGBColor(0xE2,0xE8,0xF0), align=WD_ALIGN_PARAGRAPH.LEFT, fill="1E293B")
doc.add_paragraph()

# ── Kont ──
atbl = doc.add_table(rows=4, cols=2)
set_cell(atbl.rows[0].cells[0], f"{L['stmt_account_holder']}:", align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5, bold=True)
set_cell(atbl.rows[0].cells[1], data['seller_name'], align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5)
set_cell(atbl.rows[1].cells[0], f"{L['stmt_business_name']}:", align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5, bold=True)
set_cell(atbl.rows[1].cells[1], data['store_name'], align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5)
set_cell(atbl.rows[2].cells[0], f"{L['stmt_account_number']}:", align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5, bold=True)
set_cell(atbl.rows[2].cells[1], data['account_number'], align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5)
set_cell(atbl.rows[3].cells[0], f"{L['stmt_email']}:", align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5, bold=True)
set_cell(atbl.rows[3].cells[1], data.get('seller_email') or '—', align=WD_ALIGN_PARAGRAPH.LEFT, size=8.5)
doc.add_paragraph()

# ── Balans douvèti / femti ──
btbl2 = doc.add_table(rows=2, cols=2)
btbl2.alignment = WD_TABLE_ALIGNMENT.CENTER
set_cell(btbl2.rows[0].cells[0], L['stmt_opening_balance'].upper(), size=7.5, color=BLUE, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF")
set_cell(btbl2.rows[0].cells[1], L['stmt_closing_balance'].upper(), size=7.5, color=GREEN, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0FDF4")
set_cell(btbl2.rows[1].cells[0], f"{data['opening_balance']:,.0f}".replace(',',' ') + " HTG", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF")
set_cell(btbl2.rows[1].cells[1], f"{data['closing_balance']:,.0f}".replace(',',' ') + " HTG", size=13, bold=True, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0FDF4")
doc.add_paragraph()

# ── Rezime ──
section_title(L['fin_summary_title'])
tt = data['totals']
cards = [
    (L['fin_total_deposits'], f"{tt['total_deposit']:,.0f}".replace(',',' ') + " HTG", GREEN),
    (L['fin_total_withdrawals'], f"{tt['total_withdrawal']:,.0f}".replace(',',' ') + " HTG", RED),
    (L['fin_total_fees'], f"{tt['total_fee']:,.0f}".replace(',',' ') + " HTG", ORANGE),
    (L['fin_txn_count'], str(tt['count']), BLUE),
]
ktbl = doc.add_table(rows=2, cols=4)
ktbl.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, (lbl, val, color) in enumerate(cards):
    set_cell(ktbl.rows[0].cells[i], lbl.upper(), size=7, color=GRAY, fill="F6F8FB")
    set_cell(ktbl.rows[1].cells[i], val, size=11, bold=True, color=color, fill="F6F8FB")
doc.add_paragraph()

# ── Tab tranzaksyon (fòma Débi/Kredi/Solde) ──
tx = data['transactions']
headers = [L['th_txn_date'],L['th_txn_description'],L['th_txn_debit'],L['th_txn_credit'],L['th_txn_balance']]
widths = [Cm(2.4), Cm(6.5), Cm(2.8), Cm(2.8), Cm(2.8)]
tbl = doc.add_table(rows=len(tx)+2, cols=len(headers))
tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, h in enumerate(headers):
    tbl.columns[i].width = widths[i]
    set_cell(tbl.rows[0].cells[i], h, bold=True, color=RGBColor(0xFF,0xFF,0xFF), fill="0F172A", size=8)
# Liy balans douvèti
orow = tbl.rows[1]
set_cell(orow.cells[0], data['opening_row_date'], size=7.5, color=BLUE, fill="F0F9FF")
set_cell(orow.cells[1], L['stmt_opening_row'], size=7.5, color=BLUE, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF")
set_cell(orow.cells[2], "—", size=7.5, fill="F0F9FF")
set_cell(orow.cells[3], "—", size=7.5, fill="F0F9FF")
set_cell(orow.cells[4], f"{data['opening_balance']:,.0f}".replace(',',' '), size=7.5, bold=True, color=BLUE, fill="F0F9FF")

if not tx:
    p = doc.add_paragraph(); r_ = p.add_run(L['empty_no_transactions']); r_.font.color.rgb = GRAY; r_.font.italic = True
else:
    for i, t in enumerate(tx, 2):
        bg = "FFFFFF" if i % 2 else "F6F8FB"
        row = tbl.rows[i]
        set_cell(row.cells[0], t['date_fmt'], size=7.5, fill=bg)
        set_cell(row.cells[1], t['description'], size=7.5, align=WD_ALIGN_PARAGRAPH.LEFT, fill=bg)
        set_cell(row.cells[2], f"{t['amount']:,.0f}".replace(',',' ') if t['type']=='WITHDRAWAL' else "—", size=7.5, color=RED, fill=bg)
        set_cell(row.cells[3], f"{t['amount']:,.0f}".replace(',',' ') if t['type']=='DEPOSIT' else "—", size=7.5, color=GREEN, fill=bg)
        set_cell(row.cells[4], f"{t['balance_after']:,.0f}".replace(',',' '), size=7.5, bold=True, fill=bg)
doc.add_paragraph()

# ── Siyati Elektwonik ──
section_title(L['sig_section_title'])

# Mesaj disklamè pèsonalize selon kategori biznis vandè a (avan siyati a)
disclaimer_text = data.get('category_disclaimer') or data['signature'].get('disclaimer')
if disclaimer_text:
    dp = doc.add_paragraph()
    dr = dp.add_run(disclaimer_text)
    dr.font.size = Pt(8); dr.font.italic = True; dr.font.color.rgb = RGBColor(0x47,0x56,0x69)
doc.add_paragraph()

sig = data['signature']
stbl = doc.add_table(rows=3, cols=2)
stbl.alignment = WD_TABLE_ALIGNMENT.CENTER
set_cell(stbl.rows[0].cells[0], L['sig_hs_party'], bold=True, color=BLUE, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF", size=10)
set_cell(stbl.rows[0].cells[1], L['sig_seller_party'], bold=True, color=GREEN, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0FDF4", size=10)
set_cell(stbl.rows[1].cells[0], L['sig_hs_role'], align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF", size=8)
set_cell(stbl.rows[1].cells[1], f"{L['sig_name_label']}: {sig['seller_name']}", align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0FDF4", size=8)

# Selil siyati desine a (imaj si genyen, senon tèks)
sig_cell = stbl.rows[2].cells[1]
sig_cell.text = ''
sp = sig_cell.paragraphs[0]; sp.alignment = WD_ALIGN_PARAGRAPH.LEFT
shade(sig_cell, "F0FDF4")
sig_path = sig.get('seller_sig_path')
if sig_path and os.path.isfile(sig_path):
    run = sp.add_run()
    run.add_picture(sig_path, width=Cm(4.2))
else:
    run = sp.add_run(L['sig_no_drawn'])
    run.font.size = Pt(7); run.font.italic = True; run.font.color.rgb = RGBColor(0x94,0xA3,0xB8)
set_cell(stbl.rows[2].cells[0], "", align=WD_ALIGN_PARAGRAPH.LEFT, fill="F0F9FF", size=8)

doc.save(sys.argv[2])
print("OK")
PYEOF;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
$pyResult = hs_run_python($pyFile, [$tmpJson, $tmpDocx]);
$ret = $pyResult['output'];

@unlink($pyFile);
@unlink($tmpJson);
if ($sigImgPath) @unlink($sigImgPath);

if (!file_exists($tmpDocx) || filesize($tmpDocx) === 0) {
    header('Content-Type: text/html; charset=utf-8');
    echo "<h2 style='color:#dc2626;font-family:sans-serif'>⚠️ Erè: python-docx pa disponib sou sèvè a. Itilize PDF oswa Excel.</h2>";
    echo "<pre style='color:#666;font-size:.8rem'>Detay teknik: " . htmlspecialchars((string)$ret) . "</pre>";
    exit;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmpDocx));
readfile($tmpDocx);
@unlink($tmpDocx);
exit;
