<?php
/**
 * HorizonStore — Template CSV pou Enpòtasyon AN MAS (orizontal, plizyè pwodui pa fichye)
 * Telechaje via: /seller/backend/bulk_csv_template.php
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();
require_once __DIR__ . '/helpers/product_template.php';

$headers = pt_bulk_core_headers();
$specs   = pt_bulk_example_specs();
$allHeaders = array_merge($headers, array_keys($specs));

$defs = [];
foreach (pt_core_field_defs() as $f) { $defs[$f['key']] = $f['example']; }

// 3 liy egzanp pou montre fòma a
$example1 = [];
$example2 = [];
$example3 = [];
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

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="horizonstore_template_an_mas.csv"');
header('Cache-Control: max-age=0');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
fputcsv($out, $allHeaders, ',');
fputcsv($out, $example1, ',');
fputcsv($out, $example2, ',');
fputcsv($out, $example3, ',');
fclose($out);
exit;
