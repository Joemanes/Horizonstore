<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';

// Sove lang anvan nou efase sesyon an
$savedLang = $_SESSION['lang'] ?? 'ht';

// Efase tout done sesyon
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $p["path"], $p["domain"], $p["secure"], $p["httponly"]
    );
}
session_destroy();

// Redémarrer sesyon pou remete lang lan
session_start();
$_SESSION['lang'] = $savedLang;
session_write_close();

// Redirijye sou login.php
header("Location: " . SITE_URL . "/backend/auth/login.php");
exit;