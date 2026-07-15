<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireAgent();
$agent = currentAgent();
$db = getDB();

$deliveryId = $_POST['delivery_id'] ?? '';
$redirectBack = SITE_URL . "/agent/frontend/pages/deliver.php?id=" . urlencode($deliveryId);

$d = $db->prepare("SELECT * FROM order_deliveries WHERE id=? AND agent_id=?");
$d->execute([$deliveryId, $agent['id']]);
$d = $d->fetch();

if (!$d) {
    setFlash('error', '⚠️ Livrezon sa a pa disponib pou ou.');
    header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php"); exit;
}

if ($d['status'] === 'DELIVERED') {
    header("Location: $redirectBack"); exit;
}

$plate = trim($_POST['vehicle_plate'] ?? '');
$clientName = trim($_POST['client_name_confirmed'] ?? '');

// Chak foto ka soti swa nan kamera (base64) swa nan yon dosye enpòte
$agentIdPhoto = $_POST['agent_id_card_photo_data'] ?? null;
$agentIdPhotoUrl = $agentIdPhoto ? saveBase64Delivery($agentIdPhoto, 'agentid') : handleDeliveryPhotoUpload('agent_id_card_photo_file');

$productPhoto = $_POST['product_in_hand_photo_data'] ?? null;
$productPhotoUrl = $productPhoto ? saveBase64Delivery($productPhoto, 'product') : handleDeliveryPhotoUpload('product_in_hand_photo_file');

$clientIdPhoto = $_POST['client_id_card_photo_data'] ?? null;
$clientIdPhotoUrl = $clientIdPhoto ? saveBase64Delivery($clientIdPhoto, 'clientid') : handleDeliveryPhotoUpload('client_id_card_photo_file');

$signatureData = $_POST['client_signature_data'] ?? null;

$missing = [];
if (!$plate) $missing[] = 'Plak machin';
if (!$agentIdPhotoUrl) $missing[] = 'Foto kat idantite ajan';
if (!$productPhotoUrl) $missing[] = 'Foto pwodui nan men ajan';
if (!$clientIdPhotoUrl) $missing[] = 'Foto kat idantite kliyan';
if (!$signatureData || !str_starts_with($signatureData, 'data:image/')) $missing[] = 'Siyati kliyan';

if ($missing) {
    setFlash('error', '⚠️ Manke: ' . implode(', ', $missing) . '.');
    header("Location: $redirectBack"); exit;
}

$signatureUrl = saveBase64Delivery($signatureData, 'signature');

$db->beginTransaction();
try {
    $db->prepare("UPDATE order_deliveries SET
        status='DELIVERED', vehicle_plate=?, agent_id_card_photo=?, product_in_hand_photo=?,
        client_id_card_photo=?, client_signature=?, client_name_confirmed=?, delivered_at=NOW()
        WHERE id=?")
       ->execute([$plate, $agentIdPhotoUrl, $productPhotoUrl, $clientIdPhotoUrl, $signatureUrl, $clientName ?: null, $deliveryId]);

    // Mete ajou kòmand ak atik yo pou vandè sa a
    $db->prepare("UPDATE orders SET status='DELIVERED', delivered_at=NOW(), delivered_by=?, delivery_photo=? WHERE id=?")
       ->execute([$agent['id'], $productPhotoUrl, $d['order_id']]);
    $db->prepare("UPDATE order_items SET status='DELIVERED' WHERE order_id=? AND seller_id=?")
       ->execute([$d['order_id'], $d['seller_id']]);

    $db->commit();
} catch (Exception $e) {
    $db->rollBack();
    setFlash('error', '⚠️ Yon erè pase, eseye ankò.');
    header("Location: $redirectBack"); exit;
}

sendNotification('order_delivered', 'Kòmand Livre', 'Yon kòmand livre avèk siksè ak prèv livrezon konplè.', null, $d['seller_id'], ['order_id' => $d['order_id']]);

setFlash('success', '✅ Livrezon konplete avèk siksè! Mèsi.');
header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php");
