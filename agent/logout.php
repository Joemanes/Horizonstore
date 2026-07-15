<?php
require_once __DIR__ . '/../backend/helpers/functions.php';
unset($_SESSION['agent_id']);
header("Location: " . SITE_URL . "/agent/index.php");
