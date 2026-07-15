<?php
/**
 * HorizonStore — Template Excel (.xlsx) pou Pwodui (vètikal, 1 pwodui pa fichye)
 * Telechaje via: /seller/backend/xlsx_template.php[?id=PRODUCT_ID]
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();
require_once __DIR__ . '/helpers/product_template.php';

$db     = getDB();
$seller = currentSeller();
$pid    = trim($_GET['id'] ?? '');

$data = pt_build_template_rows($db, $seller, $pid ?: null);

$filenameBase = $data['is_existing']
    ? 'horizonstore_pwodui_' . substr($data['file_tag'], 0, 8)
    : 'horizonstore_template_pwodui';

// ── Jwenn endèks liy "id" la (pou kache l nan Excel) ─────────────
$idRowIndex = null;
foreach ($data['rows'] as $i => $row) {
    if ($row['type'] === 'id') { $idRowIndex = $i + 3; break; } // +3: liy 1=tit, 2=vid, done kòmanse liy 3
}

// ════════════════════════════════════════════════════════════════
// Tante kreye .xlsx reyèl via Python openpyxl (si disponib)
// ════════════════════════════════════════════════════════════════
$tmpJson = tempnam(sys_get_temp_dir(), 'hs_pt_');
$tmpXlsx = tempnam(sys_get_temp_dir(), 'hs_xlsx_') . '.xlsx';
file_put_contents($tmpJson, json_encode([
    'banner'   => $data['banner'],
    'rows'     => $data['rows'],
    'id_row'   => $idRowIndex,
]));

$py = <<<'PY'
import sys, json
from openpyxl import Workbook
from openpyxl.styles import Font, Alignment, Border, Side

data = json.load(open(sys.argv[1]))
wb = Workbook(); ws = wb.active; ws.title = "Pwodui"

thin = Side(style='thin', color="D9D9D9")
brd  = Border(left=thin, right=thin, top=thin, bottom=thin)

# ── Tit ──
ws.merge_cells("A1:C1")
c = ws['A1']
c.value = data['banner']
c.font = Font(name="Calibri", size=20, color="FFA500")
c.alignment = Alignment(horizontal="center", vertical="center")
ws.row_dimensions[1].height = 36
ws.row_dimensions[2].height = 10  # liy vid pou espasman

row = 3
for item in data['rows']:
    lc = ws.cell(row=row, column=1, value=item['label'])
    vc = ws.cell(row=row, column=2, value=item['value'])
    ws.cell(row=row, column=3, value=None).border = brd
    lc.border = brd
    vc.border = brd
    lc.alignment = Alignment(vertical="center")
    vc.alignment = Alignment(vertical="center")
    if item['type'] == 'computed':
        lc.font = Font(name="Calibri", size=11, italic=True, color="9CA3AF")
        vc.font = Font(name="Calibri", size=11, italic=True, color="9CA3AF")
    else:
        lc.font = Font(name="Calibri", size=11, color="1A1C2E")
        vc.font = Font(name="Calibri", size=11, color="1A1C2E")
    ws.row_dimensions[row].height = 20
    row += 1

ws.column_dimensions['A'].width = 22
ws.column_dimensions['B'].width = 46
ws.column_dimensions['C'].width = 4

if data.get('id_row'):
    ws.row_dimensions[data['id_row']].hidden = True

wb.save(sys.argv[2])
PY;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_py_') . '.py';
file_put_contents($pyFile, $py);
// Eseye `python` anvan, apre `python3` (Windows vs Linux/Mac)
if (function_exists('shell_exec')) {
    foreach (['python', 'python3'] as $pyCmd) {
        $pyVer = @shell_exec($pyCmd . ' --version 2>&1');
        if ($pyVer && stripos($pyVer, 'python') !== false) {
            @shell_exec($pyCmd . ' ' . escapeshellarg($pyFile) . ' ' . escapeshellarg($tmpJson) . ' ' . escapeshellarg($tmpXlsx) . ' 2>&1');
            if (file_exists($tmpXlsx) && filesize($tmpXlsx) > 0) break;
        }
    }
}
if (file_exists($tmpXlsx) && filesize($tmpXlsx) > 0) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.xlsx"');
    header('Cache-Control: max-age=0');
    readfile($tmpXlsx);
    @unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);
    exit;
}

// ── Fallback: CSV byenranje si Python/openpyxl pa disponib sou sèvè a ──
@unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
header('Cache-Control: max-age=0');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
fputcsv($out, [$data['banner'], ''], ',');
fputcsv($out, ['', ''], ',');
foreach ($data['rows'] as $row) {
    fputcsv($out, [$row['label'], $row['value']], ',');
}
fclose($out);
exit;