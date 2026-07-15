<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireSeller();
$db     = getDB();
$user   = currentUser();
$seller = currentSeller();

if (!$seller) { header("Location: " . SITE_URL . "/seller/frontend/pages/application.php"); exit; }
$sellerId = $seller['id'];
$redirect = SITE_URL . '/seller/frontend/pages/delivery.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Zòn Livrezon ──────────────────────────────────────────
    if ($action === 'zone_add') {
        $name = trim($_POST['name'] ?? '');
        $dept = trim($_POST['department'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $fee  = (float)($_POST['delivery_fee'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        if ($name !== '') {
            $db->prepare("INSERT INTO seller_delivery_zones (id,seller_id,name,department,city,notes,delivery_fee,is_active) VALUES (?,?,?,?,?,?,?,1)")
               ->execute([uuid(), $sellerId, $name, $dept ?: null, $city ?: null, $notes ?: null, $fee]);
            setFlash('success', '✅ Zòn livrezon ajoute avèk siksè!');
        } else {
            setFlash('error', '⚠️ Non zòn nan obligatwa.');
        }
        header("Location: $redirect#zones"); exit;
    }

    if ($action === 'zone_toggle') {
        $id = $_POST['zone_id'] ?? '';
        $active = (int)($_POST['active'] ?? 0);
        $db->prepare("UPDATE seller_delivery_zones SET is_active=? WHERE id=? AND seller_id=?")->execute([$active, $id, $sellerId]);
        setFlash('success', $active ? '✅ Zòn aktive!' : '⏸ Zòn dezaktive!');
        header("Location: $redirect#zones"); exit;
    }

    if ($action === 'zone_delete') {
        $id = $_POST['zone_id'] ?? '';
        $db->prepare("DELETE FROM seller_delivery_zones WHERE id=? AND seller_id=?")->execute([$id, $sellerId]);
        setFlash('success', '🗑️ Zòn efase!');
        header("Location: $redirect#zones"); exit;
    }

    // ── Ajan Livrezon (Agent Livraison_HS) ───────────────────────
    if ($action === 'agent_create') {
        $prenom = trim($_POST['first_name'] ?? '');
        $nom    = trim($_POST['last_name']  ?? '');
        $phone  = trim($_POST['phone'] ?? '');
        $wa     = trim($_POST['whatsapp'] ?? '');
        $vtype  = trim($_POST['vehicle_type'] ?? '');
        $plate  = trim($_POST['vehicle_plate'] ?? '');
        $zones  = $_POST['zone_ids'] ?? [];

        if ($prenom === '' || $nom === '' || $phone === '') {
            setFlash('error', '⚠️ Ranpli non, prenon, ak telefòn ajan an.');
            header("Location: $redirect#agents"); exit;
        }

        $idCardPhoto = handleImageUpload('id_card_photo');

        $db->prepare("INSERT INTO delivery_agents
            (id, seller_id, first_name, last_name, phone, whatsapp, vehicle_type, vehicle_plate, id_card_photo, zone_ids, status)
            VALUES (?,?,?,?,?,?,?,?,?,?, 'PENDING')")
           ->execute([uuid(), $sellerId, $prenom, $nom, $phone, $wa ?: null, $vtype ?: null, $plate ?: null, $idCardPhoto, json_encode(array_values($zones))]);

        setFlash('success', '✅ Demann ajan livrezon voye bay Admin pou apwobasyon!');
        header("Location: $redirect#agents"); exit;
    }

    if ($action === 'agent_toggle') {
        $id = $_POST['agent_id'] ?? '';
        $active = (int)($_POST['active'] ?? 0);
        $db->prepare("UPDATE delivery_agents SET is_active=? WHERE id=? AND seller_id=?")->execute([$active, $id, $sellerId]);
        setFlash('success', $active ? '✅ Ajan aktive!' : '⏸ Ajan sispann!');
        header("Location: $redirect#agents"); exit;
    }

    if ($action === 'agent_delete') {
        $id = $_POST['agent_id'] ?? '';
        $db->prepare("DELETE FROM delivery_agents WHERE id=? AND seller_id=?")->execute([$id, $sellerId]);
        setFlash('success', '🗑️ Ajan efase!');
        header("Location: $redirect#agents"); exit;
    }

    // ── Asiyen yon Ajan sou yon Kòmand ───────────────────────────
    if ($action === 'assign_agent') {
        $orderId = $_POST['order_id'] ?? '';
        $agentId = $_POST['agent_id'] ?? '';
        $zoneId  = $_POST['zone_id'] ?? null;

        $agentChk = $db->prepare("SELECT id FROM delivery_agents WHERE id=? AND seller_id=? AND status='APPROVED' AND is_active=1");
        $agentChk->execute([$agentId, $sellerId]);
        if (!$agentChk->fetch()) {
            setFlash('error', '⚠️ Ajan sa a pa disponib.');
            header("Location: " . SITE_URL . "/seller/order.php?id=$orderId"); exit;
        }

        $exists = $db->prepare("SELECT id FROM order_deliveries WHERE order_id=? AND seller_id=?");
        $exists->execute([$orderId, $sellerId]);
        $row = $exists->fetch();

        if ($row) {
            $db->prepare("UPDATE order_deliveries SET agent_id=?, zone_id=?, status='ASSIGNED', assigned_at=NOW() WHERE id=?")
               ->execute([$agentId, $zoneId ?: null, $row['id']]);
        } else {
            $db->prepare("INSERT INTO order_deliveries (id,order_id,seller_id,agent_id,zone_id,status,assigned_at) VALUES (?,?,?,?,?,'ASSIGNED',NOW())")
               ->execute([uuid(), $orderId, $sellerId, $agentId, $zoneId ?: null]);
        }

        sendNotification('delivery_assigned', 'Nouvo Livrezon Asiyen', 'Yon nouvo livrezon asiyen pou ou.', null, $sellerId, ['order_id' => $orderId]);
        setFlash('success', '✅ Ajan asiyen pou livrezon sa a!');
        header("Location: " . SITE_URL . "/seller/order.php?id=$orderId"); exit;
    }
}

header("Location: $redirect");
