<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    if ($action === 'login') {
        $code = trim($_POST['agent_code'] ?? '');
        $pass = trim($_POST['password'] ?? '');

        $rl = rateLimit('agent_login_' . clientIp(), 8, 900);
        if (!$rl['allowed']) {
            setFlash('error', '⚠️ Twòp tantativ. Eseye ankò nan kèk minit.');
            header("Location: " . SITE_URL . "/agent/index.php"); exit;
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM delivery_agents WHERE agent_code=?");
        $stmt->execute([$code]);
        $agent = $stmt->fetch();

        if (!$agent || !password_verify($pass, $agent['password'] ?? '')) {
            setFlash('error', '⚠️ Kòd ajan oswa modpas la pa kòrèk.');
            header("Location: " . SITE_URL . "/agent/index.php"); exit;
        }
        if ($agent['status'] !== 'APPROVED') {
            setFlash('error', '⏳ Kont ou poko apwouve pa Admin, oswa li sispann.');
            header("Location: " . SITE_URL . "/agent/index.php"); exit;
        }
        if (!$agent['is_active']) {
            setFlash('error', '⏸ Kont ou sispann. Kontakte boutik ou.');
            header("Location: " . SITE_URL . "/agent/index.php"); exit;
        }

        rateLimitReset('agent_login_' . clientIp());
        $_SESSION['agent_id'] = $agent['id'];
        $db->prepare("UPDATE delivery_agents SET last_login_at=NOW() WHERE id=?")->execute([$agent['id']]);

        if ($agent['must_change_password']) {
            header("Location: " . SITE_URL . "/agent/frontend/pages/change_password.php"); exit;
        }
        header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php"); exit;
    }

    if ($action === 'change_password') {
        requireAgent();
        $agent = currentAgent();
        $newPass = trim($_POST['new_password'] ?? '');
        $confirm = trim($_POST['confirm_password'] ?? '');
        if (strlen($newPass) < 8) {
            setFlash('error', '⚠️ Modpas la dwe gen omwen 8 karaktè.');
            header("Location: " . SITE_URL . "/agent/frontend/pages/change_password.php"); exit;
        }
        if ($newPass !== $confirm) {
            setFlash('error', '⚠️ Modpas yo pa menm.');
            header("Location: " . SITE_URL . "/agent/frontend/pages/change_password.php"); exit;
        }
        $db = getDB();
        $db->prepare("UPDATE delivery_agents SET password=?, must_change_password=0 WHERE id=?")
           ->execute([password_hash($newPass, PASSWORD_DEFAULT), $agent['id']]);
        setFlash('success', '✅ Modpas ou chanje avèk siksè!');
        header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php"); exit;
    }
}

header("Location: " . SITE_URL . "/agent/index.php");
