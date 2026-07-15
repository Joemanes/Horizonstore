<?php
// Bridge: redirects short URL to actual page
require_once __DIR__ . '/../backend/helpers/functions.php';
$id = isset($_GET['id']) ? '?id=' . urlencode($_GET['id']) : '';
header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php' . $id);
exit;
