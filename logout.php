<?php
require_once __DIR__ . '/backend/helpers/functions.php';

// Efase tout done sesyon
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $p["path"], $p["domain"], $p["secure"], $p["httponly"]
    );
}
session_destroy();

// Redirijye sou login.php — pa sou paj dakèy
header("Location: " . SITE_URL . "/backend/auth/login.php");
exit;