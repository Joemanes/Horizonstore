<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) session_start();

// Si pa gen sesyon valid -- voye sou login
if (empty($_SESSION['user_id'])) {
    ob_end_clean();
    header("Location: http://localhost:8080/horizonstore/backend/auth/login.php");
    exit;
}

// Sesyon egziste -- redirijye sou dashboard admin
ob_end_clean();
header("Location: http://localhost:8080/horizonstore/admin/frontend/pages/dashboard.php");
exit;