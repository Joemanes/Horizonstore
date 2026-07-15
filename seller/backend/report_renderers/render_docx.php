<?php
/**
 * Render Rapò Vandè — Word (.docx) via python-docx
 */

require_once __DIR__ . '/../../../backend/helpers/python_runner.php';
require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

$filename = $baseFilename . '.docx';
$tmpJson  = tempnam(sys_get_temp_dir(), 'hs_rpt_');
$tmpDocx  = tempnam(sys_get_temp_dir(), 'hs_docx_') . '.docx';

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
from docx import Document
from docx.shared import Pt, RGBColor, Cm, Emu
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement

NAVY   = RGBColor(0x0F,0x17,0x2A)
GOLD   = RGBColor(0xC9,0xA8,0x4C)
GREEN  = RGBColor(0x16,0xA3,0x4A)
RED    = RGBColor(0xDC,0x26,0x26)
ORANGE = RGBColor(0xD9,0x77,0x06)
GRAY   = RGBColor(0x64,0x74,0x8B)
DARK   = RGBColor(0x1E,0x29,0x3B)

def shade(cell, hexc):
    tcPr = cell._tc.get_or_add_tcPr()
    el = OxmlElement('w:shd')
    el.set(qn('w:val'), 'clear'); el.set(qn('w:color'), 'auto'); el.set(qn('w:fill'), hexc)
    tcPr.append(el)

def borders(cell, c="D9DEE8"):
    tcPr = cell._tc.get_or_add_tcPr()
    b = OxmlElement('w:tcBorders')
    for side in ('top','left','bottom','right'):
        el = OxmlElement(f'w:{side}')
        el.set(qn('w:val'),'single'); el.set(qn('w:sz'),'4'); el.set(qn('w:color'), c)
        b.append(el)
    tcPr.append(b)

def set_cell(cell, text, bold=False, size=8.5, color=DARK, align=WD_ALIGN_PARAGRAPH.CENTER, fill=None):
    cell.text = ''
    p = cell.paragraphs[0]; p.alignment = align
    run = p.add_run(str(text))
    run.font.size = Pt(size); run.font.bold = bold; run.font.color.rgb = color
    run.font.name = 'Calibri'
    borders(cell)
    if fill: shade(cell, fill)

def header_row(table, row_idx, headers, widths):
    for ci, h in enumerate(headers):
        c = table.rows[row_idx].cells[ci]
        c.width = widths[ci]
        set_cell(c, h, bold=True, size=8, color=RGBColor(0xFF,0xFF,0xFF), fill="0F172A")

def data_table(doc, headers, widths, rows_fn, n_rows):
    tbl = doc.add_table(rows=n_rows+1, cols=len(headers))
    tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    header_row(tbl, 0, headers, widths)
    return tbl

data = json.load(open(sys.argv[1], encoding='utf-8'))
L = data['labels']
doc = Document()
for s in doc.sections:
    s.top_margin = Cm(1.4); s.bottom_margin = Cm(1.4)
    s.left_margin = Cm(1.5); s.right_margin = Cm(1.5)

# ── Antèt / branding ──
if data.get('logo_path'):
    try:
        htbl = doc.add_table(rows=1, cols=2)
        htbl.autofit = True
        c0, c1 = htbl.rows[0].cells
        c0.width = Cm(2.3)
        p = c0.paragraphs[0]
        run = p.add_run()
        run.add_picture(data['logo_path'], width=Cm(2.0))
        p2 = c1.paragraphs[0]
        r1 = p2.add_run(data['store_name']); r1.font.bold = True; r1.font.size = Pt(16); r1.font.color.rgb = NAVY
        p3 = c1.add_paragraph()
        meta = '  ·  '.join([x for x in [data.get('store_city'), data.get('store_phone'), data.get('store_email')] if x])
        r2 = p3.add_run(meta); r2.font.size = Pt(8.5); r2.font.color.rgb = GRAY
    except Exception:
        h = doc.add_heading('', 0)
        r = h.add_run(data['store_name']); r.font.color.rgb = NAVY; r.font.size = Pt(16); r.font.bold = True
else:
    h = doc.add_heading('', 0)
    r = h.add_run(data['store_name']); r.font.color.rgb = NAVY; r.font.size = Pt(16); r.font.bold = True
    meta = '  ·  '.join([x for x in [data.get('store_city'), data.get('store_phone'), data.get('store_email')] if x])
    if meta:
        p3 = doc.add_paragraph(); r2 = p3.add_run(meta); r2.font.size = Pt(8.5); r2.font.color.rgb = GRAY

doc.add_paragraph()

# ── Bandeau peryòd ──
btbl = doc.add_table(rows=2, cols=1)
c = btbl.rows[0].cells[0]; set_cell(c, data['periode_titre'], bold=True, size=13, color=RGBColor(0xFF,0xFF,0xFF), align=WD_ALIGN_PARAGRAPH.LEFT, fill="0F172A")
c2 = btbl.rows[1].cells[0]; set_cell(c2, f"{L['lbl_period']}: {data['periode_label']}   ·   {L['lbl_generated_on']}: {data['genere_le']}", size=8.5, color=RGBColor(0xE2,0xE8,0xF0), align=WD_ALIGN_PARAGRAPH.LEFT, fill="1E293B")
doc.add_paragraph()

_section_counter = {'n': 0}
def section_title(text):
    _section_counter['n'] += 1
    stbl_ = doc.add_table(rows=1, cols=1)
    cell = stbl_.rows[0].cells[0]
    set_cell(cell, f"{_section_counter['n']}. {text.upper()}", bold=True, size=10.5, color=NAVY, align=WD_ALIGN_PARAGRAPH.LEFT, fill="F1F5F9")
    borders(cell, "0F172A")
    doc.add_paragraph()

# ── 1. Rezime egzekitif ──
section_title(L['sec_summary'])
r = data['resume']
cards = [
    (L['kpi_active_products'].upper(), f"{r['nb_actifs']:,}".replace(',',' '), RGBColor(0x25,0x63,0xEB)),
    (L['kpi_stock_value'].upper() + " (HTG)", f"{r['valeur_stock']:,.0f}".replace(',',' '), GREEN),
    (L['kpi_stockouts'].upper(), f"{r['ruptures']:,}".replace(',',' '), RED),
    (L['kpi_low_stock'].upper(), f"{r['stock_bas']:,}".replace(',',' '), ORANGE),
    (L['kpi_sold_value'].upper() + " (HTG)", f"{r['valeur_vendue']:,.0f}".replace(',',' '), GREEN),
    (L['kpi_delivered_orders'].upper(), f"{r['nb_commandes']:,}".replace(',',' '), RGBColor(0x25,0x63,0xEB)),
]
ctbl = doc.add_table(rows=2, cols=3)
ctbl.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, (lbl, val, color) in enumerate(cards):
    row, col = divmod(i, 3)
    cell = ctbl.rows[row].cells[col]
    cell.text = ''
    p1 = cell.paragraphs[0]; p1.alignment = WD_ALIGN_PARAGRAPH.LEFT
    run1 = p1.add_run(lbl); run1.font.size = Pt(7); run1.font.color.rgb = GRAY
    p2 = cell.add_paragraph(); p2.alignment = WD_ALIGN_PARAGRAPH.LEFT
    run2 = p2.add_run(val); run2.font.size = Pt(13); run2.font.bold = True; run2.font.color.rgb = color
    shade(cell, "F5F7FA"); borders(cell)

doc.add_paragraph()
p = doc.add_paragraph()
run = p.add_run(f"{L['lbl_units_sold']}: {r['unites_vendues']}   ·   {L['lbl_orders_processing']}: {r['commandes_en_cours']}   ·   {L['lbl_orders_cancelled']}: {r['commandes_anile']}")
run.font.size = Pt(8.5); run.font.color.rgb = GRAY
doc.add_paragraph()

# ── 2. Analiz pa kategori ──
section_title(L['sec_categories'])
headers = [L['th_category'],L['th_products'],L['th_stock'],L['th_stock_value'],L['th_sold'],L['th_revenue_period']]
widths = [Cm(4.2), Cm(2.0), Cm(2.0), Cm(3.2), Cm(2.0), Cm(3.2)]
cats = data['categories']
tbl = data_table(doc, headers, widths, None, len(cats))
for i, c in enumerate(cats, 1):
    bg = "FFFFFF" if i % 2 else "F6F8FB"
    row = tbl.rows[i]
    row.cells[0].width = widths[0]
    set_cell(row.cells[0], f"{c['cat_icon']} {c['cat_name']}", align=WD_ALIGN_PARAGRAPH.LEFT, fill=bg)
    set_cell(row.cells[1], c['nb_produits'], fill=bg)
    set_cell(row.cells[2], f"{c['stock_total']:,.0f}".replace(',',' '), fill=bg)
    set_cell(row.cells[3], f"{c['valeur_stock']:,.0f}".replace(',',' '), fill=bg)
    set_cell(row.cells[4], c['unites_vendues'], fill=bg)
    set_cell(row.cells[5], f"{c['valeur_vendue']:,.0f}".replace(',',' '), fill=bg)
if not cats:
    doc.add_paragraph(L['empty_no_products'])
doc.add_paragraph()

# ── 3. Top vant ──
section_title(L['sec_top_sales'])
tv = data['top_ventes']
if not tv:
    p = doc.add_paragraph(); r_ = p.add_run(L['empty_no_sales']); r_.font.color.rgb = GRAY; r_.font.italic = True
else:
    headers2 = [L['th_product'],L['th_category'],L['th_qty_sold'],L['th_revenue']]
    widths2 = [Cm(6.0), Cm(3.5), Cm(2.5), Cm(3.5)]
    tbl2 = data_table(doc, headers2, widths2, None, len(tv))
    for i, t in enumerate(tv, 1):
        bg = "FFFFFF" if i % 2 else "F6F8FB"
        row = tbl2.rows[i]
        set_cell(row.cells[0], t.get('title') or '—', align=WD_ALIGN_PARAGRAPH.LEFT, fill=bg)
        set_cell(row.cells[1], t.get('category') or '—', fill=bg)
        set_cell(row.cells[2], t['qte_vendue'], fill=bg)
        set_cell(row.cells[3], f"{t['revenu']:,.0f}".replace(',',' '), fill=bg)
doc.add_paragraph()

# ── 4. Alèt estòk ──
section_title(L['sec_alerts'])
al = data['alertes']
if not al:
    p = doc.add_paragraph(); r_ = p.add_run(L['empty_no_alerts']); r_.font.color.rgb = GREEN; r_.font.bold = True
else:
    headers3 = [L['th_product'],L['th_category'],L['th_stock'],L['th_threshold'],L['th_alert_status']]
    widths3 = [Cm(6.2), Cm(3.4), Cm(1.8), Cm(1.8), Cm(2.3)]
    tbl3 = data_table(doc, headers3, widths3, None, len(al))
    for i, a in enumerate(al, 1):
        bg = "FFFFFF" if i % 2 else "F6F8FB"
        row = tbl3.rows[i]
        set_cell(row.cells[0], a['title'], align=WD_ALIGN_PARAGRAPH.LEFT, fill=bg)
        set_cell(row.cells[1], a['category'], fill=bg)
        set_cell(row.cells[2], a['stock'], fill=bg)
        set_cell(row.cells[3], a['seuil'], fill=bg)
        lbl = L['lbl_stockout'] if a['is_rupture'] else L['lbl_low_stock']
        col = RED if a['is_rupture'] else ORANGE
        set_cell(row.cells[4], lbl, bold=True, color=col, fill=bg)
doc.add_paragraph()

# ── 5. Istorik kòmann ──
doc.add_page_break()
section_title(L['sec_history'])
mv = data['mouvements']
if not mv:
    p = doc.add_paragraph(); r_ = p.add_run(L['empty_no_orders']); r_.font.color.rgb = GRAY; r_.font.italic = True
else:
    headers4 = [L['th_date'],L['th_product'],L['th_qty'],L['th_price'],L['th_total'],L['th_order_status']]
    widths4 = [Cm(2.6), Cm(5.2), Cm(1.4), Cm(2.2), Cm(2.4), Cm(2.0)]
    tbl4 = data_table(doc, headers4, widths4, None, len(mv))
    for i, m in enumerate(mv, 1):
        bg = "FFFFFF" if i % 2 else "F6F8FB"
        row = tbl4.rows[i]
        set_cell(row.cells[0], m['date_fmt'], fill=bg)
        set_cell(row.cells[1], m.get('produit') or '—', align=WD_ALIGN_PARAGRAPH.LEFT, fill=bg)
        set_cell(row.cells[2], m['quantity'], fill=bg)
        set_cell(row.cells[3], f"{m['price']:,.0f}".replace(',',' '), fill=bg)
        set_cell(row.cells[4], f"{m['total_ligne']:,.0f}".replace(',',' '), fill=bg)
        set_cell(row.cells[5], m['status_label'], fill=bg)
    if data['total_mouvements'] > len(mv):
        p = doc.add_paragraph()
        r_ = p.add_run(L['note_partial_orders'] % (len(mv), data['total_mouvements']))
        r_.font.size = Pt(7.5); r_.font.italic = True; r_.font.color.rgb = GRAY
doc.add_paragraph()

# ── 6. Sentèz finansye ──
section_title(L['sec_finance'])
f = data['finance']
frows = [
    (L['fin_current_stock_value'], f"{f['valeur_stock']:,.0f}".replace(',',' ') + " HTG", False),
    (L['fin_period_revenue'], f"{f['valeur_vendue']:,.0f}".replace(',',' ') + " HTG", False),
    (L['fin_commission_estimated'] % f['commission_rate'], "- " + f"{f['commission_estime']:,.0f}".replace(',',' ') + " HTG", False),
    (L['fin_net_revenue_estimated'], f"{f['revenu_net_estime']:,.0f}".replace(',',' ') + " HTG", True),
]
ftbl = doc.add_table(rows=len(frows), cols=2)
ftbl.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, (lbl, val, bold) in enumerate(frows):
    row = ftbl.rows[i]
    row.cells[0].width = Cm(10.0); row.cells[1].width = Cm(4.0)
    fill = "ECFDF5" if bold else "F8F9FA"
    color = GREEN if bold else DARK
    set_cell(row.cells[0], lbl, bold=bold, color=color, align=WD_ALIGN_PARAGRAPH.LEFT, fill=fill)
    set_cell(row.cells[1], val, bold=bold, color=color, align=WD_ALIGN_PARAGRAPH.RIGHT, fill=fill)

doc.add_paragraph()

# ── Siyati elektwonik (si genyen) ──
sig = data.get('signature')
if sig and sig.get('image_path'):
    p = doc.add_paragraph()
    try:
        r_ = p.add_run()
        r_.add_picture(sig['image_path'], width=Cm(4.5))
    except Exception:
        pass
    p2 = doc.add_paragraph()
    r2 = p2.add_run(sig.get('signer_name', ''))
    r2.font.bold = True; r2.font.size = Pt(9); r2.font.color.rgb = DARK
    p3 = doc.add_paragraph()
    r3 = p3.add_run('Signé électroniquement le ' + str(sig.get('signed_at', '')))
    r3.font.size = Pt(7.5); r3.font.italic = True; r3.font.color.rgb = GRAY
    doc.add_paragraph()

p = doc.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.CENTER
r_ = p.add_run(L['footer_generated'] % (__import__('datetime').datetime.now().year, data['store_name']))
r_.font.size = Pt(7); r_.font.color.rgb = GRAY; r_.font.italic = True

doc.save(sys.argv[2])
PY;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
$pyResult = hs_run_python($pyFile, [$tmpJson, $tmpDocx]);
$ret = $pyResult['output'];

if (file_exists($tmpDocx) && filesize($tmpDocx) > 0) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Cache-Control: max-age=0');
    readfile($tmpDocx);
    @unlink($tmpJson); @unlink($tmpDocx); @unlink($pyFile);
    exit;
}

@unlink($tmpJson); @unlink($tmpDocx); @unlink($pyFile);
header('Content-Type: text/html; charset=utf-8');
echo '<p style="color:red;font-family:sans-serif;padding:20px">⚠️ Erè: python-docx pa disponib sou sèvè a. Itilize PDF oswa Excel. Detay teknik: ' . htmlspecialchars((string)$ret) . '</p>';
exit;
