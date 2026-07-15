<?php
/**
 * HorizonStore — Template CSV pou Pwodui (vètikal, 1 pwodui pa fichye)
 * Telechaje via: /seller/backend/csv_template.php[?id=PRODUCT_ID]
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();
require_once __DIR__ . '/helpers/product_template.php';

$db     = getDB();
$seller = currentSeller();
$pid    = trim($_GET['id'] ?? '');

$data = pt_build_template_rows($db, $seller, $pid ?: null);

$filename = $data['is_existing']
    ? 'horizonstore_pwodui_' . substr($data['file_tag'], 0, 8) . '.csv'
    : 'horizonstore_template_pwodui.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 pou Excel ouvri l kòrèkteman

fputcsv($out, [$data['banner'], ''], ',');
fputcsv($out, ['', ''], ','); // liy vid — espasman

foreach ($data['rows'] as $row) {
    fputcsv($out, [$row['label'], $row['value']], ',');
}

fclose($out);
exit;