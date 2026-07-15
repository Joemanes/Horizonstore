<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); die('{}'); }

$email = trim($_POST['email'] ?? '');
$name  = trim($_POST['name']  ?? '');
$lang  = $_SESSION['lang'] ?? 'ht';

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok'=>false,'msg'=>'Imèl pa valid.']); exit;
}

$db = getDB();
try {
    $exists = $db->prepare("SELECT id FROM newsletter_subscribers WHERE email=?");
    $exists->execute([$email]);
    if ($exists->fetch()) {
        echo json_encode(['ok'=>false,'msg'=>'Imèl sa deja enregistre.']); exit;
    }
    $db->prepare("INSERT INTO newsletter_subscribers (id,email,name,lang) VALUES (?,?,?,?)")
       ->execute([uuid(), $email, $name, $lang]);
    echo json_encode(['ok'=>true,'msg'=>'✅ Mèsi! Ou pral resevwa nouvel HorizonStore.']);
} catch(Exception $e){
    echo json_encode(['ok'=>false,'msg'=>'Erè sèvè — eseye ankò.']);
}
