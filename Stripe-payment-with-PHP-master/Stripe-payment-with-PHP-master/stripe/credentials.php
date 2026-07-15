<?php
$productionMode = 0; // 1- Production, 0- Test

// Kle yo soti nan .env — PA ekri yo dirèkteman isit
$secretKeyTest = $_ENV['STRIPE_SECRET_KEY'] ?? '';
$publicKeyTest  = $_ENV['STRIPE_PUBLIC_KEY']  ?? '';

// Live (pou pita)
$secretKeyLive = $_ENV['STRIPE_SECRET_KEY_LIVE'] ?? '';
$publicKeyLive = $_ENV['STRIPE_PUBLIC_KEY_LIVE']  ?? '';

if ($productionMode == 0) {
    $stripeSecretKey = $secretKeyTest;
    $stripePublicKey = $publicKeyTest;
} else {
    $stripeSecretKey = $secretKeyLive;
    $stripePublicKey = $publicKeyLive;
}
?>
