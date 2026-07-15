<?php
// Bridge: redirects short URL to actual page
require_once __DIR__ . '/../backend/helpers/functions.php';
$tab = isset($_GET['tab']) ? '?tab=' . urlencode($_GET['tab']) : '';
header('Location: ' . SITE_URL . '/customer/frontend/pages/dashboard.php' . $tab);
exit;
