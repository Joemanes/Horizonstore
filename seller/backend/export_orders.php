<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];
$period = intval($_GET['period'] ?? 30);
$format = $_GET['format'] ?? 'csv';
$since  = date('Y-m-d', strtotime("-{$period} days"));

$stmt = $db->prepare("
    SELECT o.order_number, o.created_at, o.status, o.total, o.payment_method, o.payment_status,
           COALESCE(o.ship_full_name,  a.full_name)  AS full_name,
           COALESCE(o.ship_city,       a.city)       AS city,
           COALESCE(o.ship_department, a.department) AS department,
           COALESCE(o.ship_phone,      a.phone)      AS phone,
           GROUP_CONCAT(CONCAT(p.title,' x',oi.quantity) SEPARATOR ' | ') AS items_summary
    FROM order_items oi
    JOIN orders   o ON o.id = oi.order_id
    JOIN products p ON p.id = oi.product_id
    LEFT JOIN addresses a ON a.id = o.address_id
    WHERE oi.seller_id = ? AND o.created_at >= ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$sid, $since]);
$rows = $stmt->fetchAll();

if ($format === 'csv') {
    $filename = 'horizonstore_kòmand_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM pou Excel
    fputcsv($out, ['Nimewo Kòmand','Dat','Estatif','Total (HTG)','Pèman','Estatif Pèman','Non Kliyan','Vil','Depatman','Telefòn','Atik'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['order_number'] ?? '—',
            date('d/m/Y H:i', strtotime($r['created_at'])),
            $r['status'],
            number_format($r['total'], 2),
            $r['payment_method'],
            $r['payment_status'],
            $r['full_name'] ?? '—',
            $r['city'] ?? '—',
            $r['department'] ?? '—',
            $r['phone'] ?? '—',
            $r['items_summary'],
        ], ';');
    }
    fclose($out);
    exit;
}
// Plis fòma nan fiti (PDF, Excel)
die('Format pa sipòte');
