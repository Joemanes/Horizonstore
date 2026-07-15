<?php
/**
 * HorizonStore — Template Excel (.xlsx) pou Enpòtasyon AN MAS (orizontal, plizyè pwodui)
 * Telechaje via: /seller/backend/bulk_xlsx_template.php
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();
require_once __DIR__ . '/helpers/product_template.php';

$headers = pt_bulk_core_headers();
$specs   = pt_bulk_example_specs();
$allHeaders = array_merge($headers, array_keys($specs));

$defs = [];
foreach (pt_core_field_defs() as $f) { $defs[$f['key']] = $f['example']; }

$example1 = []; $example2 = []; $example3 = [];
foreach ($allHeaders as $h) {
    if ($h === 'id') { $example1[] = ''; $example2[] = ''; $example3[] = ''; continue; }
    if (isset($defs[$h])) {
        $example1[] = $defs[$h];
        $example2[] = ($h === 'title') ? 'Kas Sanzfil Bose QC' : (($h === 'price') ? '8000' : (($h === 'stock') ? '5' : $defs[$h]));
        $example3[] = ($h === 'title') ? 'Chaje Solè Anker' : (($h === 'price') ? '3500' : (($h === 'stock') ? '20' : $defs[$h]));
        continue;
    }
    $example1[] = $specs[$h] ?? '';
    $example2[] = ($h === 'couleur') ? 'Blan' : (($h === 'mak') ? 'Bose' : '');
    $example3[] = '';
}

$tmpJson = tempnam(sys_get_temp_dir(), 'hs_bpt_');
$tmpXlsx = tempnam(sys_get_temp_dir(), 'hs_bxlsx_') . '.xlsx';
file_put_contents($tmpJson, json_encode([
    'banner'  => 'Rapport HorizonStore — Enpòtasyon An Mas',
    'headers' => $allHeaders,
    'rows'    => [$example1, $example2, $example3],
]));

$py = <<<'PY'
import sys, json
from openpyxl import Workbook
from openpyxl.styles import Font, Alignment, Border, Side, PatternFill

data = json.load(open(sys.argv[1]))
wb = Workbook(); ws = wb.active; ws.title = "Pwodui"

thin = Side(style='thin', color="D9D9D9")
brd  = Border(left=thin, right=thin, top=thin, bottom=thin)

header_row = 1
for ci, h in enumerate(data['headers'], start=1):
    cell = ws.cell(row=header_row, column=ci, value=h)
    cell.font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    cell.fill = PatternFill(start_color="1A1C2E", end_color="1A1C2E", fill_type="solid")
    cell.alignment = Alignment(horizontal="center", vertical="center")
    cell.border = brd
    ws.column_dimensions[cell.column_letter].width = 18 if h != 'description' else 30
ws.row_dimensions[header_row].height = 22
ws.column_dimensions['A'].width = 10  # id

for ri, row in enumerate(data['rows'], start=header_row+1):
    for ci, val in enumerate(row, start=1):
        cell = ws.cell(row=ri, column=ci, value=val)
        cell.border = brd
        cell.font = Font(name="Calibri", size=11, color="1A1C2E")
        cell.alignment = Alignment(vertical="center")
    ws.row_dimensions[ri].height = 20

ws.freeze_panes = ws.cell(row=header_row+1, column=2).coordinate

wb.save(sys.argv[2])
PY;

$pyFile = tempnam(sys_get_temp_dir(), 'hs_bpy_') . '.py';
file_put_contents($pyFile, $py);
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
    header('Content-Disposition: attachment; filename="horizonstore_template_an_mas.xlsx"');
    header('Cache-Control: max-age=0');
    readfile($tmpXlsx);
    @unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);
    exit;
}

// ── Fallback: CSV si Python/openpyxl pa disponib ──
@unlink($tmpJson); @unlink($tmpXlsx); @unlink($pyFile);
header('Location: ' . SITE_URL . '/seller/backend/bulk_csv_template.php');
exit;
