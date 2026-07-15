<?php

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/cache/cache.php';
requireAdmin();
cache_clear();
$_SESSION['flash'] = ['type'=>'success','msg'=>'✅ Cache efase — paj yo ap rechaje pou tout moun'];
header('Location: ' . SITE_URL . '/admin/frontend/pages/dashboard.php');
exit;