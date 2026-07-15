<?php
ob_start();
ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
requireAdmin();

$db   = getDB();
$user = currentUser();
$adminName     = trim(($user['prenom'] ?? '') . ' ' . ($user['name'] ?? ''));
$adminInitials = strtoupper(substr($user['prenom'] ?? 'A', 0, 1) . substr($user['name'] ?? 'D', 0, 1));

// ── AJAX: Chaje pwodui yon kòmand (pou modal admin) ──────────────────────────
if (($_GET['action'] ?? '') === 'get_order_items' && !empty($_GET['order_id'])) {
    header('Content-Type: application/json');
    try {
        $items = $db->prepare("
            SELECT oi.quantity, oi.price, oi.status,
                   COALESCE(oi.size,'')  AS size,
                   COALESCE(oi.color,'') AS color,
                   p.title, p.images,
                   s.store_name
            FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            JOIN sellers  s ON oi.seller_id  = s.id
            WHERE oi.order_id = ?
            ORDER BY s.store_name
        ");
        $items->execute([$_GET['order_id']]);
        $rows = $items->fetchAll(PDO::FETCH_ASSOC);
        // Bati URL konplè pou chak imaj
        foreach ($rows as &$row) {
            $imgs = json_decode($row['images'] ?? '[]', true);
            if (!is_array($imgs)) $imgs = [];
            if (empty($imgs) && !empty($row['images'])) $imgs = [$row['images']];
            $fullImgs = [];
            foreach ($imgs as $img) {
                if (!$img) continue;
                $fullImgs[] = str_starts_with($img, 'http') ? $img : rtrim(SITE_URL, '/') . '/uploads/' . $img;
            }
            $row['images_full'] = $fullImgs;
        }
        unset($row);
        echo json_encode($rows);
    } catch(Exception $e) {
        echo json_encode([]);
    }
    exit;
}



// ─── Log admin ────────────────────────────────────────────────
function logAdmin(string $action, string $targetType, string $targetId, string $details = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $action, $targetType, $targetId, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}

// ─── POST ─────────────────────────────────────────────────────
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'ban_user') {
        $uid = $_POST['user_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE users SET is_banned=1, ban_reason=? WHERE id=?")->execute([$reason, $uid]);
        sendNotification('ACCOUNT_BANNED','⛔ Kont ou bloke',"Rezon: $reason",$uid);
        logAdmin('BAN_USER','user',$uid,"Raison: $reason");
        $flash = json_encode(['t'=>'s','m'=>'✅ Utilisateur banni — notifié']);
    }
    if ($action === 'unban_user') {
        $uid = $_POST['user_id'] ?? '';
        $db->prepare("UPDATE users SET is_banned=0, ban_reason=NULL WHERE id=?")->execute([$uid]);
        sendNotification('ACCOUNT_UNBANNED','✅ Kont ou aktif ankò','Ou ka itilize HorizonStore ankò.',$uid);
        logAdmin('UNBAN_USER','user',$uid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Compte débloqué']);
    }
    if ($action === 'reset_password') {
        $uid = $_POST['user_id'] ?? ''; $pwd = $_POST['new_password'] ?? '';
        if (strlen($pwd) >= 8) {
            $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($pwd, PASSWORD_DEFAULT), $uid]);
            sendNotification('PASSWORD_RESET','🔑 Modpas ou chanje','Admin renitialize modpas ou. Konekte ak nouvo modpas la.',$uid);
            logAdmin('RESET_PASSWORD','user',$uid);
            $flash = json_encode(['t'=>'s','m'=>'✅ Mot de passe réinitialisé — utilisateur notifié']);
        } else {
            $flash = json_encode(['t'=>'e','m'=>'⚠️ Minimum 8 caractères']);
        }
    }
    if ($action === 'delete_user') {
        $uid = $_POST['user_id'] ?? '';
        $db->prepare("DELETE FROM users WHERE id=? AND role != 'ADMIN'")->execute([$uid]);
        logAdmin('DELETE_USER','user',$uid);
        $flash = json_encode(['t'=>'e','m'=>'🗑️ Utilisateur supprimé définitivement']);
    }
    if ($action === 'delete_orders') {
        $ids = $_POST['order_ids'] ?? '';
        $idList = array_filter(array_map('trim', explode(',', $ids)));
        $deleted = 0;
        foreach ($idList as $oid) {
            $check = $db->prepare("SELECT status FROM orders WHERE id=?");
            $check->execute([$oid]);
            $ord = $check->fetch();
            if ($ord && in_array($ord['status'], ['DELIVERED','CANCELLED'])) {
                $db->prepare("DELETE FROM order_items WHERE order_id=?")->execute([$oid]);
                $db->prepare("DELETE FROM orders WHERE id=?")->execute([$oid]);
                logAdmin('DELETE_ORDER','order',$oid,"Efase pa admin");
                $deleted++;
            }
        }
        $flash = json_encode(['t'=>'s','m'=>"🗑️ $deleted kòmand efase avèk siksè"]);
    }
    if ($action === 'approve_seller') {
        $sid = $_POST['seller_id'] ?? '';
        $db->prepare("UPDATE sellers SET status='APPROVED', approved_by=?, approved_at=NOW() WHERE id=?")->execute([$user['id'], $sid]);
        $s = $db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?"); $s->execute([$sid]); $s = $s->fetch();
        if ($s) {
            $db->prepare("UPDATE users SET role='SELLER' WHERE id=?")->execute([$s['user_id']]);
            sendNotification('SELLER_APPROVED','🎉 Boutik ou apwouve!',"Boutik « {$s['store_name']} » aktif. Kòmanse vann kounye a!",$s['user_id'],$sid);
        }
        logAdmin('APPROVE_SELLER','seller',$sid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Vendeur approuvé — notifié']);
    }
    if ($action === 'reject_seller') {
        $sid = $_POST['seller_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE sellers SET status='REJECTED', rejection_reason=? WHERE id=?")->execute([$reason, $sid]);
        $s = $db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?"); $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_REJECTED','❌ Demann repouss',"Rezon: $reason",$s['user_id'],$sid);
        logAdmin('REJECT_SELLER','seller',$sid,"Raison: $reason");
        $flash = json_encode(['t'=>'e','m'=>'❌ Vendeur rejeté — notifié']);
    }
    if ($action === 'block_seller') {
        $sid = $_POST['seller_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE sellers SET status='BLOCKED', block_reason=?, blocked_at=NOW() WHERE id=?")->execute([$reason, $sid]);
        $s = $db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?"); $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_BLOCKED','⛔ Boutik ou bloke',"Boutik « {$s['store_name']} » bloke. Rezon: $reason",$s['user_id'],$sid);
        logAdmin('BLOCK_SELLER','seller',$sid,"Raison: $reason");
        $flash = json_encode(['t'=>'e','m'=>'🚫 Vendeur bloqué — notifié']);
    }
    if ($action === 'unblock_seller') {
        $sid = $_POST['seller_id'] ?? '';
        $db->prepare("UPDATE sellers SET status='APPROVED', block_reason=NULL, blocked_at=NULL WHERE id=?")->execute([$sid]);
        $s = $db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?"); $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_UNBLOCKED','✅ Boutik ou debloke',"Boutik « {$s['store_name']} » aktif ankò!",$s['user_id'],$sid);
        logAdmin('UNBLOCK_SELLER','seller',$sid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Vendeur débloqué — notifié']);
    }
    if ($action === 'update_order') {
        $oid = $_POST['order_id'] ?? ''; $status = $_POST['status'] ?? ''; $eta = $_POST['delivery_date'] ?? null;
        $allowed = ['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'];
        if (in_array($status, $allowed)) {
            $db->prepare("UPDATE orders SET status=?, delivery_date=?, updated_at=NOW() WHERE id=?")->execute([$status, $eta ?: null, $oid]);
            $o = $db->prepare("SELECT o.user_id FROM orders o WHERE o.id=?"); $o->execute([$oid]); $o = $o->fetch();
            $sl = ['PROCESSING'=>'📦 Ap prepare','SHIPPED'=>'🚚 An wout','DELIVERED'=>'✅ Livre','CANCELLED'=>'❌ Anile','PENDING'=>'⏳ An atant'];
            if ($o) sendNotification('ORDER_STATUS','📦 Kòmann #'.substr($oid,0,8),'Estatè kòmann ou: '.($sl[$status]??$status),$o['user_id'],null,['order_id'=>$oid]);
            logAdmin('UPDATE_ORDER','order',$oid,"Status: $status");
            $flash = json_encode(['t'=>'s','m'=>'✅ Commande mise à jour — client notifié']);
        }
    }
    if ($action === 'approve_withdrawal') {
        $wid = $_POST['withdrawal_id'] ?? '';
        $db->prepare("UPDATE withdrawal_requests SET status='APPROVED', processed_at=NOW(), processed_by=? WHERE id=?")->execute([$user['id'], $wid]);
        $w = $db->prepare("SELECT wr.*,s.user_id,s.store_name FROM withdrawal_requests wr JOIN sellers s ON wr.seller_id=s.id WHERE wr.id=?");
        $w->execute([$wid]); $w = $w->fetch();
        if ($w) {
            try { $db->prepare("UPDATE wallets SET balance_htg = balance_htg - ? WHERE user_id=?")->execute([$w['net_amount'], $w['user_id']]); } catch(\Exception $e){}
            sendNotification('WITHDRAWAL_APPROVED','✅ Retrait apwouve',"Retrait {$w['net_amount']} {$w['currency']} apwouve!",$w['user_id'],$w['seller_id']);
        }
        logAdmin('APPROVE_WITHDRAWAL','withdrawal',$wid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Retrait approuvé — vendeur notifié']);
    }
    if ($action === 'reject_withdrawal') {
        $wid = $_POST['withdrawal_id'] ?? ''; $note = trim($_POST['admin_note'] ?? '');
        $db->prepare("UPDATE withdrawal_requests SET status='REJECTED', admin_note=?, processed_at=NOW(), processed_by=? WHERE id=?")->execute([$note, $user['id'], $wid]);
        $w = $db->prepare("SELECT wr.*,s.user_id FROM withdrawal_requests wr JOIN sellers s ON wr.seller_id=s.id WHERE wr.id=?");
        $w->execute([$wid]); $w = $w->fetch();
        if ($w) sendNotification('WITHDRAWAL_REJECTED','❌ Retrait refize',"Retrait refize. $note",$w['user_id'],$w['seller_id']);
        logAdmin('REJECT_WITHDRAWAL','withdrawal',$wid,"Note: $note");
        $flash = json_encode(['t'=>'e','m'=>'❌ Retrait rejeté — vendeur notifié']);
    }
    if ($action === 'notify_low_stock') {
        $pid = $_POST['product_id'] ?? '';
        $p2  = $db->prepare("SELECT p.title, p.stock, s.user_id, s.id as sid, s.store_name FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $p2->execute([$pid]); $p2 = $p2->fetch();
        if ($p2) {
            $msg = $p2['stock'] == 0
                ? "Pwodui « {$p2['title']} » nan boutik {$p2['store_name']} pa gen stock ankò. Tanpri reyalize stòk ou."
                : "Pwodui « {$p2['title']} » nan boutik {$p2['store_name']} gen sèlman {$p2['stock']} atik ki rete. Tanpri reyalize stòk ou.";
            $ico = $p2['stock'] == 0 ? '🚨' : '⚠️';
            sendNotification('LOW_STOCK', $ico.' Alèt Stock', $msg, $p2['user_id'], $p2['sid']);
            logAdmin('NOTIFY_LOW_STOCK', 'product', $pid, "Stock: {$p2['stock']}");
            $flash = json_encode(['t'=>'s','m'=>'✅ Vandè notifye pou stock ba']);
        }
    }
    if ($action === 'notify_all_low_stock') {
        $threshold = (int)($_POST['threshold'] ?? 5);
        $rows = $db->query("SELECT p.id, p.title, p.stock, s.user_id, s.id as sid, s.store_name FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.stock <= $threshold AND p.is_active=1 AND p.admin_blocked=0")->fetchAll();
        $count = 0;
        foreach ($rows as $pr) {
            $msg = $pr['stock'] == 0
                ? "Pwodui « {$pr['title']} » nan boutik {$pr['store_name']} pa gen stock ankò. Tanpri reyalize stòk ou."
                : "Pwodui « {$pr['title']} » gen sèlman {$pr['stock']} atik ki rete. Tanpri reyalize stòk ou.";
            $ico = $pr['stock'] == 0 ? '🚨' : '⚠️';
            sendNotification('LOW_STOCK', $ico.' Alèt Stock', $msg, $pr['user_id'], $pr['sid']);
            $count++;
        }
        logAdmin('NOTIFY_ALL_LOW_STOCK', 'system', 'all', "Sèy: $threshold — $count notifikasyon");
        $flash = json_encode(['t'=>'s','m'=>"📢 $count vandè notifye pou stock ba"]);
    }
    if ($action === 'block_product') {
        $pid = $_POST['product_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE products SET admin_blocked=1, admin_block_reason=? WHERE id=?")->execute([$reason, $pid]);
        logAdmin('BLOCK_PRODUCT','product',$pid,"Raison: $reason");
        $flash = json_encode(['t'=>'e','m'=>'🚫 Produit bloqué']);
    }
    if ($action === 'unblock_product') {
        $pid = $_POST['product_id'] ?? '';
        $db->prepare("UPDATE products SET admin_blocked=0, admin_block_reason=NULL WHERE id=?")->execute([$pid]);
        logAdmin('UNBLOCK_PRODUCT','product',$pid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Produit débloqué']);
    }
    if ($action === 'send_notification') {
        $uid = $_POST['target_user_id'] ?? null; $title = trim($_POST['notif_title'] ?? ''); $body = trim($_POST['notif_body'] ?? '');
        if ($title && $body) {
            if ($uid === 'all') {
                $all = $db->query("SELECT id FROM users WHERE is_banned=0")->fetchAll();
                foreach ($all as $u2) sendNotification('ADMIN_BROADCAST',$title,$body,$u2['id']);
                logAdmin('BROADCAST','system','all',$title);
                $flash = json_encode(['t'=>'s','m'=>'📢 Broadcast envoyé à '.count($all).' utilisateurs']);
            } else {
                sendNotification('ADMIN_MSG',$title,$body,$uid ?: null);
                logAdmin('SEND_NOTIF','user',$uid ?? 'all',$title);
                $flash = json_encode(['t'=>'s','m'=>'🔔 Notification envoyée']);
            }
        }
    }
    if ($action === 'mark_notifs_read') {
        markNotificationsRead($user['id']);
        $flash = json_encode(['t'=>'s','m'=>'✅ Notifications marquées lues']);
    }
    // ── Sipò Kliyan ──────────────────────────────────────────
    if ($action === 'reply_ticket') {
        $tid   = $_POST['ticket_id'] ?? '';
        $reply = trim($_POST['admin_reply'] ?? '');
        if ($tid && $reply) {
            $ticket = $db->prepare("SELECT * FROM support_tickets WHERE id=?");
            $ticket->execute([$tid]);
            $ticket = $ticket->fetch();
            if ($ticket) {
                $db->prepare("UPDATE support_tickets SET admin_reply=?, replied_at=NOW(), status='CLOSED', is_read=1 WHERE id=?")
                   ->execute([$reply, $tid]);

                $channelsSent = [];
                $channelsFailed = [];

                // 1. Voye pa imel
                if (filter_var($ticket['email'], FILTER_VALIDATE_EMAIL)) {
                    $emailOk = sendSupportReplyEmail(
                        $ticket['email'],
                        !empty($ticket['name']) ? $ticket['name'] : 'Kliyan',
                        $reply, $ticket['message'], $ticket['subject']
                    );
                    if ($emailOk) $channelsSent[]   = 'Imel';
                    else          $channelsFailed[] = 'Imel';
                }

                // 2. Notifikasyon platfòm (nan-app)
                if (!empty($ticket['user_id'])) {
                    sendNotification(
                        'TICKET_REPLY',
                        '✉️ Repons sou ticket ou a',
                        'Nou reponn sou « ' . mb_substr($ticket['subject'] ?? '', 0, 60) . ' »',
                        $ticket['user_id'],
                        null,
                        ['ticket_id' => $tid]
                    );
                    $channelsSent[] = 'Notifikasyon platfòm ✅';
                }

                $detail = implode(', ', array_merge(
                    array_map(fn($c) => "✅ $c", $channelsSent),
                    array_map(fn($c) => "❌ $c", $channelsFailed)
                ));
                logAdmin('REPLY_TICKET','support_ticket',$tid, $detail);

                $sentSummary = !empty($channelsSent) ? implode(' · ', $channelsSent) : '(pa gen kanal konfigire)';
                $flash = json_encode(['t'=>'s','m'=>'✅ Repons voye — ' . $sentSummary]);
            }
        }
    }
    if ($action === 'close_ticket') {
        $tid = $_POST['ticket_id'] ?? '';
        if ($tid) {
            $db->prepare("UPDATE support_tickets SET status='CLOSED', is_read=1 WHERE id=?")->execute([$tid]);
            logAdmin('CLOSE_TICKET','support_ticket',$tid,'Ticket fèmen san repons');
            $flash = json_encode(['t'=>'w','m'=>'🔒 Ticket fèmen.']);
        }
    }
    if ($action === 'reopen_ticket') {
        $tid = $_POST['ticket_id'] ?? '';
        if ($tid) {
            $db->prepare("UPDATE support_tickets SET status='OPEN' WHERE id=?")->execute([$tid]);
            $flash = json_encode(['t'=>'s','m'=>'🔓 Ticket relouvri.']);
        }
    }
    if ($action === 'mark_ticket_read') {
        $tid = $_POST['ticket_id'] ?? '';
        if ($tid) $db->prepare("UPDATE support_tickets SET is_read=1 WHERE id=?")->execute([$tid]);
        $flash = json_encode(['t'=>'s','m'=>'✅ Ticket make li.']);
    }
    // Redirect anti re-POST
    $p = urlencode($flash);
    // ── Fraud alert actions ──────────────────────────────────
    if ($action === 'fraud_dismiss') {
        $fid = $_POST['alert_id'] ?? '';
        if ($fid) {
            $db->prepare("UPDATE fraud_alerts SET status='DISMISSED', reviewed_by=?, reviewed_at=NOW() WHERE id=?")
               ->execute([$user['id'], $fid]);
            logAdmin('FRAUD_DISMISS','fraud_alert',$fid,'Alèt klase pa admin');
            $flash = json_encode(['t'=>'s','m'=>'✅ Alèt klase!']);
        }
    }
    if ($action === 'fraud_dismiss_user') {
        $uid = $_POST['target_uid'] ?? '';
        if ($uid) {
            $db->prepare("UPDATE fraud_alerts SET status='DISMISSED', reviewed_by=?, reviewed_at=NOW() WHERE user_id=? AND status='OPEN'")
               ->execute([$user['id'], $uid]);
            $db->prepare("UPDATE orders SET fraud_action='CLEARED' WHERE user_id=? AND fraud_action='FLAGGED'")
               ->execute([$uid]);
            logAdmin('FRAUD_CLEAR_USER','user',$uid,'Tout alèt itilizatè klase');
            $flash = json_encode(['t'=>'s','m'=>'✅ Itilizatè klase — alèt yo efase!']);
        }
    }
    if ($action === 'fraud_ban_user') {
        $uid = $_POST['target_uid'] ?? '';
        $reason = trim($_POST['reason'] ?? 'Aktivite sispèk — deteksyon fwòd');
        if ($uid) {
            $db->prepare("UPDATE users SET is_banned=1, ban_reason=? WHERE id=? AND role!='ADMIN'")->execute([$reason, $uid]);
            $db->prepare("UPDATE fraud_alerts SET status='REVIEWED', reviewed_by=?, reviewed_at=NOW() WHERE user_id=?")->execute([$user['id'], $uid]);
            logAdmin('FRAUD_BAN_USER','user',$uid,'Bloke pou fwòd: '.$reason);
            $flash = json_encode(['t'=>'w','m'=>'🚫 Itilizatè bloke pou fwòd!']);
        }
    }
    // ── Approve / Reject review ──────────────────────────────
    if ($action === 'approve_review') {
        $rid = $_POST['review_id'] ?? '';
        if ($rid) {
            $db->prepare("UPDATE reviews SET status='APPROVED', reviewed_by=?, reviewed_at=NOW() WHERE id=?")
               ->execute([$user['id'], $rid]);
            // Recalcule rating pwodui a
            $db->prepare("UPDATE products p SET
                p.rating = (SELECT COALESCE(AVG(r.rating),0) FROM reviews r WHERE r.product_id=p.id AND r.status='APPROVED'),
                p.num_reviews = (SELECT COUNT(*) FROM reviews r WHERE r.product_id=p.id AND r.status='APPROVED')
                WHERE p.id = (SELECT product_id FROM reviews WHERE id=?)")
               ->execute([$rid]);
            logAdmin('APPROVE_REVIEW','review',$rid,'Review aprouve');
            $flash = json_encode(['t'=>'s','m'=>'✅ Review aprouve ak pibliye!']);
        }
    }
    if ($action === 'reject_review') {
        $rid = $_POST['review_id'] ?? '';
        $reason = trim($_POST['reject_reason'] ?? '');
        if ($rid) {
            $db->prepare("UPDATE reviews SET status='REJECTED', reviewed_by=?, reviewed_at=NOW(), reject_reason=? WHERE id=?")
               ->execute([$user['id'], $reason, $rid]);
            // Recalcule rating
            $db->prepare("UPDATE products p SET
                p.rating = (SELECT COALESCE(AVG(r.rating),0) FROM reviews r WHERE r.product_id=p.id AND r.status='APPROVED'),
                p.num_reviews = (SELECT COUNT(*) FROM reviews r WHERE r.product_id=p.id AND r.status='APPROVED')
                WHERE p.id = (SELECT product_id FROM reviews WHERE id=?)")
               ->execute([$rid]);
            logAdmin('REJECT_REVIEW','review',$rid,'Review rejte: '.$reason);
            $flash = json_encode(['t'=>'w','m'=>'🚫 Review rejte!']);
        }
    }
    // ── Jesyon Zòn Livrezon ─────────────────────────────────
    if ($action === 'add_shipping_zone') {
        $dept  = trim($_POST['sz_department'] ?? '');
        $city  = trim($_POST['sz_city']       ?? '');
        $price = (float)($_POST['sz_price']   ?? 0);
        $days  = trim($_POST['sz_days']       ?? '3-5');
        $name  = $dept . ' — ' . $city;
        if ($dept && $city && $price > 0) {
            $db->prepare("INSERT INTO shipping_zones (name, department, city, price, delivery_days, is_active) VALUES (?,?,?,?,?,1)")
               ->execute([$name, $dept, $city, $price, $days]);
            logAdmin('ADD_SHIPPING_ZONE','shipping_zone','new',"$name — HTG $price");
            $flash = json_encode(['t'=>'s','m'=>'✅ Zòn livrezon ajoute!']);
        } else {
            $flash = json_encode(['t'=>'e','m'=>'⚠️ Ranpli tout champ yo.']);
        }
    }
    if ($action === 'edit_shipping_zone') {
        $zid   = $_POST['sz_id']         ?? '';
        $dept  = trim($_POST['sz_department'] ?? '');
        $city  = trim($_POST['sz_city']       ?? '');
        $price = (float)($_POST['sz_price']   ?? 0);
        $days  = trim($_POST['sz_days']       ?? '3-5');
        $name  = $dept . ' — ' . $city;
        if ($zid && $dept && $city && $price > 0) {
            $db->prepare("UPDATE shipping_zones SET name=?, department=?, city=?, price=?, delivery_days=?, updated_at=NOW() WHERE id=?")
               ->execute([$name, $dept, $city, $price, $days, $zid]);
            logAdmin('EDIT_SHIPPING_ZONE','shipping_zone',$zid,"$name — HTG $price");
            $flash = json_encode(['t'=>'s','m'=>'✅ Zòn livrezon modifye!']);
        }
    }
    if ($action === 'toggle_shipping_zone') {
        $zid    = $_POST['sz_id']  ?? '';
        $active = (int)($_POST['sz_active'] ?? 0);
        if ($zid) {
            $db->prepare("UPDATE shipping_zones SET is_active=?, updated_at=NOW() WHERE id=?")->execute([$active, $zid]);
            $flash = json_encode(['t'=>'s','m'=> $active ? '✅ Zòn aktive!' : '⏸ Zòn dezaktive!']);
        }
    }
    if ($action === 'delete_shipping_zone') {
        $zid = $_POST['sz_id'] ?? '';
        if ($zid) {
            $db->prepare("DELETE FROM shipping_zones WHERE id=?")->execute([$zid]);
            logAdmin('DELETE_SHIPPING_ZONE','shipping_zone',$zid,'Zòn efase');
            $flash = json_encode(['t'=>'w','m'=>'🗑️ Zòn livrezon efase!']);
        }
    }
    header("Location: dashboard.php?panel=".($_POST['panel'] ?? 'overview')."&flash=$p");
    exit;
}

// ─── Flash ────────────────────────────────────────────────────
$fd = null;
if (!empty($_GET['flash'])) $fd = json_decode(urldecode($_GET['flash']), true);

// ─── Stats ────────────────────────────────────────────────────
$S = [];
try {
    $S['users']      = (int)$db->query("SELECT COUNT(*) FROM users WHERE role != 'ADMIN'")->fetchColumn();
    $S['sellers']    = (int)$db->query("SELECT COUNT(*) FROM sellers WHERE status='APPROVED'")->fetchColumn();
    $S['products']   = (int)$db->query("SELECT COUNT(*) FROM products WHERE is_active=1 AND admin_blocked=0")->fetchColumn();
    $S['orders']     = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $S['revenue']    = (float)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='PAID'")->fetchColumn();
    $S['pend_sell']  = (int)$db->query("SELECT COUNT(*) FROM sellers WHERE status='PENDING'")->fetchColumn();
    $S['pend_ord']   = (int)$db->query("SELECT COUNT(*) FROM orders WHERE status='PENDING'")->fetchColumn();
    $S['pend_with']  = (int)$db->query("SELECT COUNT(*) FROM withdrawal_requests WHERE status='PENDING'")->fetchColumn();
    $S['banned']     = (int)$db->query("SELECT COUNT(*) FROM users WHERE is_banned=1")->fetchColumn();
    $S['notifs']     = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id='{$user['id']}' AND is_read=0")->fetchColumn();
    $S['unread_msgs'] = (int)$db->query("SELECT COUNT(*) FROM messages WHERE to_user_id='{$user['id']}' AND is_read=0 AND parent_id IS NULL")->fetchColumn();
} catch(\Exception $e){ $S = array_fill_keys(['users','sellers','products','orders','revenue','pend_sell','pend_ord','pend_with','banned','notifs'],0); }
try {
    $S['pend_reviews'] = (int)$db->query("SELECT COUNT(*) FROM reviews WHERE status='PENDING'")->fetchColumn();
} catch(\Exception $e){ $S['pend_reviews'] = 0; }
try {
    $S['fraud_open'] = (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE status='OPEN'")->fetchColumn();
    $S['fraud_high'] = (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE status='OPEN' AND severity='HIGH'")->fetchColumn();
} catch(\Exception $e){ $S['fraud_open'] = 0; $S['fraud_high'] = 0; }
try {
    $S['open_tickets']  = (int)$db->query("SELECT COUNT(*) FROM support_tickets WHERE status='OPEN'")->fetchColumn();
    $S['unread_tickets']= (int)$db->query("SELECT COUNT(*) FROM support_tickets WHERE is_read=0")->fetchColumn();
} catch(\Exception $e){ $S['open_tickets'] = 0; $S['unread_tickets'] = 0; }

$urgent = $S['pend_sell'] + $S['pend_ord'] + $S['pend_with'];
$ap = $_GET['panel'] ?? 'overview';

// ─── Zòn Livrezon ────────────────────────────────────────────
$shippingZones = [];
try {
    $shippingZones = $db->query("SELECT * FROM shipping_zones ORDER BY department, city")->fetchAll();
} catch(\Exception $e){ $shippingZones = []; }

// ─── Grafik done — vant 12 dènye semèn ──────────────────────────
$chartWeeks = []; $chartOrders = []; $chartRevenue = [];
try {
    $rows = $db->query("
        SELECT
            DATE_FORMAT(created_at, '%Y-%u') AS wk,
            DATE_FORMAT(MIN(created_at), '%d/%m') AS label,
            COUNT(*) AS nb_orders,
            COALESCE(SUM(CASE WHEN payment_status='PAID' THEN total ELSE 0 END),0) AS revenue
        FROM orders
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 WEEK)
        GROUP BY wk
        ORDER BY wk ASC
        LIMIT 12
    ")->fetchAll();
    foreach($rows as $r){
        $chartWeeks[]   = $r['label'];
        $chartOrders[]  = (int)$r['nb_orders'];
        $chartRevenue[] = (float)$r['revenue'];
    }
} catch(\Exception $e){}

// ─── Top 5 vandan pa revni ──────────────────────────────────────
$topSellers = [];
try {
    $topSellers = $db->query("
        SELECT s.store_name, COALESCE(SUM(o.total),0) AS rev, COUNT(o.id) AS nb
        FROM orders o
        JOIN order_items oi ON oi.order_id = o.id
        JOIN sellers s ON oi.seller_id = s.id
        WHERE o.payment_status='PAID'
        GROUP BY s.id
        ORDER BY rev DESC
        LIMIT 5
    ")->fetchAll();
} catch(\Exception $e){}

// ─── Top 5 pwodui ki vann plis ─────────────────────────────────
$topProducts = [];
try {
    $topProducts = $db->query("
        SELECT p.title, p.images, p.price,
               COALESCE(SUM(oi.quantity),0) AS qty_sold,
               COALESCE(SUM(oi.quantity * oi.price),0) AS revenue,
               s.store_name
        FROM order_items oi
        JOIN products p ON oi.product_id = p.id
        JOIN sellers s ON p.seller_id = s.id
        JOIN orders o ON oi.order_id = o.id
        WHERE o.payment_status='PAID'
        GROUP BY p.id
        ORDER BY qty_sold DESC
        LIMIT 5
    ")->fetchAll();
} catch(\Exception $e){}

// ─── Data ─────────────────────────────────────────────────────
$users=[]; $sellers=[]; $orders=[]; $products=[]; $withdrawals=[]; $adminNotifs=[]; $logs=[]; $activity=[];
try {
    $us=$_GET['us']??''; $ur=$_GET['ur']??'';
    $sql="SELECT * FROM users WHERE role != 'ADMIN'";$prm=[];
    if($us){$sql.=" AND (name LIKE ? OR email LIKE ? OR telephone LIKE ? OR prenom LIKE ?)";$p="%$us%";$prm=[$p,$p,$p,$p];}
    if($ur){$sql.=" AND role=?";$prm[]=$ur;}
    $sql.=" ORDER BY created_at DESC LIMIT 100";
    $st=$db->prepare($sql);$st->execute($prm);$users=$st->fetchAll();
} catch(\Exception $e){}
try {
    $ss=$_GET['ss']??'';
    $sql="SELECT s.*,u.name,u.email,u.telephone,u.prenom,u.avatar,u.is_banned as owner_banned FROM sellers s JOIN users u ON s.user_id=u.id";
    $prm=[];if($ss){$sql.=" WHERE s.status=?";$prm[]=$ss;}
    $sql.=" ORDER BY s.id DESC LIMIT 100";
    $st=$db->prepare($sql);$st->execute($prm);$sellers=$st->fetchAll();
} catch(\Exception $e){}
try {
    $os=$_GET['os']??'';
    // NÒT: nou pran priyorite sou "snapshot" livrezon ki sove sou
    // kòmand lan (o.ship_*) paske sa pa ka disparèt. Si yon ansyen
    // kòmand pa gen snapshot (kreye anvan fix la), nou tonbe sou
    // tab `addresses` a (a.*) kòm plan B.
    $sql="SELECT o.*,u.name as cn,u.email as ce,u.prenom as cp,
                 COALESCE(o.ship_full_name,  a.full_name)      as addr_full_name,
                 COALESCE(o.ship_id_name,    a.id_full_name)   as addr_id_name,
                 COALESCE(o.ship_phone,      a.phone)          as addr_phone,
                 COALESCE(o.ship_phone_call, a.phone_call)     as addr_phone_call,
                 COALESCE(o.ship_whatsapp,   a.phone_whatsapp) as addr_whatsapp,
                 COALESCE(o.ship_department, a.department)     as addr_dept,
                 COALESCE(o.ship_city,       a.city)           as addr_city,
                 COALESCE(o.ship_street,     a.street)         as addr_street,
                 COALESCE(o.ship_house_no,   a.house_number)   as addr_house_no,
                 COALESCE(o.ship_quarter,    a.quarter)        as addr_quarter,
                 COALESCE(o.ship_address,    a.address)        as addr_raw,
                 COALESCE(o.ship_notes,      a.notes)          as addr_notes
          FROM orders o JOIN users u ON o.user_id=u.id LEFT JOIN addresses a ON o.address_id=a.id";
    $prm=[];if($os){$sql.=" WHERE o.status=?";$prm[]=$os;}
    $sql.=" ORDER BY o.created_at DESC LIMIT 100";
    $st=$db->prepare($sql);$st->execute($prm);$orders=$st->fetchAll();
} catch(\Exception $e){}
try {
    $products=$db->query("SELECT p.*,s.store_name,s.id as seller_id_ref,c.name as cat FROM products p JOIN sellers s ON p.seller_id=s.id LEFT JOIN categories c ON p.category_id=c.id ORDER BY s.store_name, p.created_at DESC LIMIT 200")->fetchAll();
    // Regwoup pa vandè
    $productsBySeller = [];
    foreach ($products as $prod) {
        $sn = $prod['store_name'];
        if (!isset($productsBySeller[$sn])) {
            $productsBySeller[$sn] = ['seller_id'=>$prod['seller_id_ref'], 'products'=>[]];
        }
        $productsBySeller[$sn]['products'][] = $prod;
    }
} catch(\Exception $e){ $productsBySeller = []; }

// ─── Alèt Stock ──────────────────────────────────────────────
$stockThreshold = (int)($_GET['sth'] ?? 5);
$stockAlerts = [];
try {
    $stockAlerts = $db->query("
        SELECT p.id, p.title, p.stock, p.price, p.images, p.is_active, p.admin_blocked,
               s.store_name, s.id as seller_id, s.user_id as seller_user_id,
               c.name as cat
        FROM products p
        JOIN sellers s ON p.seller_id = s.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.stock <= $stockThreshold AND p.is_active = 1 AND p.admin_blocked = 0
        ORDER BY p.stock ASC, p.title ASC
        LIMIT 200
    ")->fetchAll();
} catch(\Exception $e){ $stockAlerts = []; }
$outOfStock   = array_filter($stockAlerts, fn($p) => $p['stock'] == 0);
$lowStock     = array_filter($stockAlerts, fn($p) => $p['stock'] > 0);
$S['out_of_stock'] = count($outOfStock);
$S['low_stock']    = count($lowStock);
try {
    $withdrawals=$db->query("SELECT wr.*,s.store_name,u.name as sn,u.email as se,wpm.type as pt,wpm.account_number as pn,
        CONCAT(COALESCE(adm.prenom,''),' ',adm.name) AS processed_by_name
        FROM withdrawal_requests wr JOIN sellers s ON wr.seller_id=s.id JOIN users u ON s.user_id=u.id
        LEFT JOIN wallet_payment_methods wpm ON wr.payment_method_id=wpm.id
        LEFT JOIN users adm ON wr.processed_by=adm.id
        ORDER BY wr.created_at DESC LIMIT 80")->fetchAll();
} catch(\Exception $e){}
try {
    $st=$db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50");
    $st->execute([$user['id']]);$adminNotifs=$st->fetchAll();
} catch(\Exception $e){ $adminNotifs=[]; }
try {
    $stMsg=$db->prepare("SELECT m.*, u.name AS from_name, u.email AS from_email, u.role AS from_role FROM messages m JOIN users u ON m.from_user_id=u.id WHERE m.to_user_id=? AND m.parent_id IS NULL ORDER BY m.created_at DESC LIMIT 50");
    $stMsg->execute([$user['id']]);$adminMessages=$stMsg->fetchAll();
} catch(\Exception $e){}
try {
    $logs=$db->query("SELECT al.*,u.name as an FROM admin_logs al JOIN users u ON al.admin_id=u.id ORDER BY al.created_at DESC LIMIT 80")->fetchAll();
} catch(\Exception $e){ $logs=[]; }

// ── Alèt Fwòd ──────────────────────────────────────────
try {
    $fraudAlerts = $db->query("
        SELECT fa.*, u.name AS uname, u.email AS uemail, u.telephone AS uphone,
               u.created_at AS ucreated, o.total AS ototal, o.payment_method,
               o.status AS ostatus, o.fraud_score, o.order_number
        FROM fraud_alerts fa
        LEFT JOIN users u ON u.id = fa.user_id
        LEFT JOIN orders o ON o.id = fa.order_id
        WHERE fa.status = 'OPEN'
        ORDER BY FIELD(fa.severity,'HIGH','MEDIUM','LOW'), fa.created_at DESC
        LIMIT 100
    ")->fetchAll();

    $fraudStats = [
        'total'    => (int)$db->query("SELECT COUNT(*) FROM fraud_alerts")->fetchColumn(),
        'high'     => (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE severity='HIGH'")->fetchColumn(),
        'medium'   => (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE severity='MEDIUM'")->fetchColumn(),
        'low'      => (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE severity='LOW'")->fetchColumn(),
        'cleared'  => (int)$db->query("SELECT COUNT(*) FROM fraud_alerts WHERE status='DISMISSED'")->fetchColumn(),
    ];

    $suspectUsers = $db->query("
        SELECT u.id, CONCAT(COALESCE(u.prenom,''),' ',u.name) as uname, u.email, u.telephone,
               COUNT(fa.id) as alert_count,
               SUM(CASE WHEN fa.severity='HIGH' THEN 1 ELSE 0 END) as high_count,
               MAX(fa.created_at) as last_alert
        FROM fraud_alerts fa
        JOIN users u ON u.id = fa.user_id
        WHERE fa.status = 'OPEN'
        GROUP BY u.id
        ORDER BY high_count DESC, alert_count DESC
        LIMIT 10
    ")->fetchAll();
} catch(\Exception $e){ $fraudAlerts=[]; $fraudStats=['total'=>0,'high'=>0,'medium'=>0,'low'=>0,'cleared'=>0]; $suspectUsers=[]; }

// ── Reviews en attente modération ──
try {
    $pendingReviews = $db->query("
        SELECT r.*, u.name AS reviewer_name, u.email AS reviewer_email,
               p.title AS product_title, p.id AS product_id
        FROM reviews r
        LEFT JOIN users u ON u.id = r.user_id
        LEFT JOIN products p ON p.id = r.product_id
        WHERE r.status = 'PENDING'
        ORDER BY r.created_at DESC LIMIT 100
    ")->fetchAll();
} catch(\Exception $e){ $pendingReviews=[]; }

// ── Koupon ──────────────────────────────────────────────
$coupons = []; $couponStats = ['total'=>0,'active'=>0,'used'=>0];
try {
    $coupons = $db->query("SELECT * FROM coupons ORDER BY created_at DESC LIMIT 200")->fetchAll();
    $couponStats['total']  = count($coupons);
    $couponStats['active'] = count(array_filter($coupons, fn($c) => $c['is_active'] && (!$c['valid_until'] || strtotime($c['valid_until']) > time())));
    $couponStats['used']   = (int)$db->query("SELECT COALESCE(SUM(used_count),0) FROM coupons")->fetchColumn();
} catch(\Exception $e){ $coupons=[]; }

// ── Newsletter ──────────────────────────────────────────
$newsletterSubs = []; $nlStats = ['total'=>0,'active'=>0];
try {
    $newsletterSubs = $db->query("SELECT * FROM newsletter_subscribers ORDER BY created_at DESC LIMIT 500")->fetchAll();
    $nlStats['total']  = count($newsletterSubs);
    $nlStats['active'] = count(array_filter($newsletterSubs, fn($s) => $s['is_active']));
} catch(\Exception $e){ $newsletterSubs=[]; }

// ── Coupon POST actions ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['coupon_action'])) {
    verifyCsrf();
    $ca = $_POST['coupon_action'];
    if ($ca === 'add_coupon') {
        $code    = strtoupper(trim($_POST['c_code'] ?? ''));
        $type    = $_POST['c_type'] ?? 'percent';
        $dPct    = !empty($_POST['c_discount_percent']) ? (float)$_POST['c_discount_percent'] : null;
        $dVal    = !empty($_POST['c_discount_value'])   ? (float)$_POST['c_discount_value']   : null;
        $minPur  = (float)($_POST['c_min_purchase'] ?? 0);
        $limit   = !empty($_POST['c_usage_limit']) ? (int)$_POST['c_usage_limit'] : null;
        $validF  = !empty($_POST['c_valid_from'])  ? $_POST['c_valid_from']  : null;
        $validU  = !empty($_POST['c_valid_until']) ? $_POST['c_valid_until'] : null;
        if ($code) {
            try {
                $db->prepare("INSERT INTO coupons (id,code,type,discount_percent,discount_value,min_purchase,valid_from,valid_until,usage_limit,is_active) VALUES (UUID(),?,?,?,?,?,?,?,?,1)")
                   ->execute([$code,$type,$dPct,$dVal,$minPur,$validF,$validU,$limit]);
                setFlash('success',"✅ Koupon $code kreye.");
            } catch(\Exception $e){ setFlash('error','Kòd la deja egziste oswa erè BD.'); }
        }
    } elseif ($ca === 'toggle_coupon') {
        $cid = $_POST['c_id'] ?? '';
        $db->prepare("UPDATE coupons SET is_active = NOT is_active WHERE id=?")->execute([$cid]);
    } elseif ($ca === 'delete_coupon') {
        $cid = $_POST['c_id'] ?? '';
        $db->prepare("DELETE FROM coupons WHERE id=?")->execute([$cid]);
        setFlash('success','Koupon efase.');
    }
    header("Location: ?panel=coupons"); exit;
}

try {
    $a1=$db->query("SELECT 'order' tp,id,status sb,user_id uid,total am,created_at FROM orders ORDER BY created_at DESC LIMIT 6")->fetchAll();
    $a2=$db->query("SELECT 'user' tp,id,role sb,id uid,0 am,created_at FROM users WHERE role!='ADMIN' ORDER BY created_at DESC LIMIT 4")->fetchAll();
    $a3=$db->query("SELECT 'seller' tp,s.id,s.status sb,s.user_id uid,0 am,s.id as created_at FROM sellers s ORDER BY s.id DESC LIMIT 4")->fetchAll();
    // Get names
    $merged=array_merge($a1,$a2,$a3);
    foreach($merged as &$row){
        try{$nm=$db->prepare("SELECT CONCAT(COALESCE(prenom,''),' ',name) FROM users WHERE id=?");$nm->execute([$row['uid']]);$row['actor']=trim($nm->fetchColumn()?:'—');}catch(\Exception $e){$row['actor']='—';}
    }unset($row);
    usort($merged,fn($a,$b)=>strtotime($b['created_at'])-strtotime($a['created_at']));
    $activity=array_slice($merged,0,10);
} catch(\Exception $e){}

// ─── Done rechèch global (JSON pou JS) ────────────────────────
$searchData = [];
try {
    // Itilizatè
    $urows = $db->query("SELECT id,CONCAT(COALESCE(prenom,''),' ',name) as nm,email,role,is_banned FROM users WHERE role!='ADMIN' ORDER BY created_at DESC LIMIT 200")->fetchAll();
    foreach($urows as $u){
        $searchData[] = ['type'=>'user','id'=>$u['id'],'label'=>trim($u['nm']).' — '.$u['email'],'sub'=>$u['role'].($u['is_banned']?' · BANNI':''),'panel'=>'users'];
    }
    // Vandan
    $srows = $db->query("SELECT s.id,s.store_name,s.status,u.email FROM sellers s JOIN users u ON s.user_id=u.id ORDER BY s.id DESC LIMIT 100")->fetchAll();
    foreach($srows as $s){
        $searchData[] = ['type'=>'seller','id'=>$s['id'],'label'=>$s['store_name'].' — '.$s['email'],'sub'=>'Vandè · '.$s['status'],'panel'=>'sellers'];
    }
    // Kòmand
    $orows = $db->query("SELECT o.id,o.total,o.status,o.payment_status,CONCAT(COALESCE(u.prenom,''),' ',u.name) as nm FROM orders o JOIN users u ON o.user_id=u.id ORDER BY o.created_at DESC LIMIT 200")->fetchAll();
    foreach($orows as $o){
        $searchData[] = ['type'=>'order','id'=>$o['id'],'label'=>'Kòmand #'.substr($o['id'],0,8).' — '.trim($o['nm']),'sub'=>$o['status'].' · HTG '.number_format($o['total']),'panel'=>'orders'];
    }
} catch(\Exception $e){}

// ─── Tickets Sipò ────────────────────────────────────────────
$supportTickets = [];
try {
    $stFilter = $_GET['st_filter'] ?? 'all';
    $stSql = "SELECT * FROM support_tickets";
    if ($stFilter === 'open')   $stSql .= " WHERE status='OPEN'";
    if ($stFilter === 'closed') $stSql .= " WHERE status='CLOSED'";
    $stSql .= " ORDER BY is_read ASC, created_at DESC LIMIT 100";
    $supportTickets = $db->query($stSql)->fetchAll();
} catch(\Exception $e){ $supportTickets = []; }

// ─── Helpers ──────────────────────────────────────────────────
function ts($dt):string{$d=time()-strtotime($dt);if($d<60)return"il y a {$d}s";if($d<3600)return"il y a ".round($d/60)."min";if($d<86400)return"il y a ".round($d/3600)."h";return"il y a ".round($d/86400)."j";}
function H(float $n):string{return'HTG '.number_format($n,0,'.',',');}
function esc(string $s):string{return htmlspecialchars($s,ENT_QUOTES);}
function badge(string $status):string{$m=['APPROVED'=>'ba','ACTIVE'=>'ba','DELIVERED'=>'ba','PAID'=>'ba','COMPLETED'=>'ba','PENDING'=>'bp','PROCESSING'=>'bs','SHIPPED'=>'bs','BLOCKED'=>'bb','REJECTED'=>'bb','BANNED'=>'bb','CANCELLED'=>'bb','FAILED'=>'bb','NONE'=>'bg2'];return $m[$status]??'bg2';}
$pcount=function($sid){global $db;try{$s=$db->prepare("SELECT COUNT(*) FROM products WHERE seller_id=? AND is_active=1");$s->execute([$sid]);return(int)$s->fetchColumn();}catch(\Exception $e){return 0;}};
$wbal=function($uid){global $db;try{$s=$db->prepare("SELECT COALESCE(balance_htg,0) FROM wallets WHERE user_id=?");$s->execute([$uid]);return(float)$s->fetchColumn();}catch(\Exception $e){return 0;}};
$pend=array_filter($sellers,fn($s)=>$s['status']==='PENDING');
$appr=array_filter($sellers,fn($s)=>$s['status']==='APPROVED');
$blkd=array_filter($sellers,fn($s)=>$s['status']==='BLOCKED');
$NICE=['APPROVED'=>'ba','PENDING'=>'bp','REJECTED'=>'bb','BLOCKED'=>'bb'];
$nIco=['ORDER_NEW'=>'📦','ORDER_STATUS'=>'📦','SELLER_APPROVED'=>'✅','SELLER_REJECTED'=>'❌','SELLER_BLOCKED'=>'🚫','PASSWORD_RESET'=>'🔑','WITHDRAWAL_APPROVED'=>'💰','WITHDRAWAL_REJECTED'=>'❌','ADMIN_MSG'=>'📢','ADMIN_BROADCAST'=>'📢','ACCOUNT_BANNED'=>'🚫','ACCOUNT_UNBANNED'=>'✅','COUPON_EARNED'=>'🎉','LOW_STOCK'=>'📉'];

// ─── Balans Wallet HS (pou sidebar) ──────────────────────────
try {
    $hsWalletSidebar = getHSWallet($db);
    $hsBalHTG = (float)($hsWalletSidebar['balance_htg'] ?? 0);
    $hsBalUSD = (float)($hsWalletSidebar['balance_usd'] ?? 0);
} catch(\Exception $e) {
    $hsBalHTG = 0;
    $hsBalUSD = 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>HorizonStore — Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Barlow:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<?= themeStyleTag() /* --hs-brand-dark / --hs-brand-light / --hs-brand-grad — chanje nan appearance.php */ ?>
<style>
:root{--bg:#f0f2f8;--s1:#ffffff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;--b3:#c8ccdf;
--sidebar:#2c1654;--sidebar2:#3d2070;--sidebar3:#4e2d8a;--sidebar-txt:rgba(255,255,255,.7);--sidebar-act:#ffffff;
--blue:#4361ee;--blue2:#4cc9f0;--green:#06d6a0;--green2:#2ec4b6;--red:#ef476f;--red2:#ff6b6b;
--gold:#ffd166;--gold2:#ffb703;--pur:#7b2d8b;--ora:#ff9f1c;--pink:#ff6eb4;--indigo:#5e60ce;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--tx4:#b0b2cc;
--sw:255px;--r:16px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);
--shadow-md:0 8px 24px rgba(67,97,238,.12);
--shadow-lg:0 16px 48px rgba(67,97,238,.18);}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;overflow-x:hidden;}
body::before{content:'';position:fixed;inset:0;background:
  radial-gradient(ellipse 800px 500px at 100% 0%,rgba(67,97,238,.06) 0%,transparent 60%),
  radial-gradient(ellipse 600px 400px at 0% 100%,rgba(123,45,139,.05) 0%,transparent 60%);
  pointer-events:none;z-index:0;}
::-webkit-scrollbar{width:5px;height:5px;}
::-webkit-scrollbar-track{background:transparent;}
::-webkit-scrollbar-thumb{background:var(--b2);border-radius:99px;}
.shell{display:flex;min-height:100vh;position:relative;z-index:1;}

/* ─── SIDEBAR ─── */
.sb{width:var(--sw);min-height:100vh;background:var(--hs-sidebar-bg);
  display:flex;flex-direction:column;position:fixed;left:0;top:0;bottom:0;z-index:100;
  box-shadow:4px 0 32px rgba(44,22,84,.35);}
.sb-logo{padding:20px 16px 16px;border-bottom:1px solid rgba(255,255,255,.08);}
.sb-lr{display:flex;align-items:center;gap:10px;}
.sb-ico{width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,#4361ee,#7209b7);
  display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;
  box-shadow:0 4px 16px rgba(67,97,238,.5);}
.sb-br{font-family:'Barlow',sans-serif;font-size:18px;font-weight:800;color:#fff;letter-spacing:-.3px;}
.sb-br span{color:#4cc9f0;}
.sb-sub{font-size:9px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:2.5px;margin-top:1px;font-family:'JetBrains Mono',monospace;}
.sbn{flex:1;padding:10px 0 6px;overflow-y:auto;}
.sec{padding:18px 18px 5px;font-size:9px;font-weight:800;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:2.5px;font-family:'JetBrains Mono',monospace;}
.ni{display:flex;align-items:center;gap:12px;padding:9px 12px;cursor:pointer;border:none;background:none;
  width:calc(100% - 16px);margin:1px 8px;text-align:left;color:rgba(255,255,255,.65);
  font-size:13.5px;font-weight:600;font-family:'Nunito',sans-serif;position:relative;
  transition:all .18s;border-radius:10px;text-decoration:none;}
.ni:hover{color:#fff;background:rgba(255,255,255,.07);}
.ni.active{color:#fff;background:linear-gradient(90deg,rgba(67,97,238,.38),rgba(67,97,238,.1));
  box-shadow:0 2px 12px rgba(67,97,238,.18);}
.ni.active::before{content:'';position:absolute;left:-8px;top:8px;bottom:8px;width:4px;
  background:linear-gradient(180deg,#4361ee,#4cc9f0);border-radius:0 4px 4px 0;}
.ni-i{width:32px;height:32px;min-width:32px;border-radius:9px;display:flex;align-items:center;
  justify-content:center;font-size:15px;background:rgba(255,255,255,.07);transition:background .18s;}
.ni.active .ni-i{background:rgba(67,97,238,.3);}
.ni:hover .ni-i{background:rgba(255,255,255,.1);}
.ni-i--warn{background:rgba(255,183,3,.13)!important;}
.ni-i--danger{background:rgba(239,71,111,.13)!important;}
.ni-i--gold{background:rgba(255,183,3,.13)!important;}
.ni-i--indigo{background:rgba(99,102,241,.13)!important;}
.ni-t{flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1;}
.ni-ext{font-size:9px;background:rgba(255,255,255,.07);color:rgba(255,255,255,.35);
  padding:2px 6px;border-radius:5px;flex-shrink:0;font-family:'JetBrains Mono',monospace;}
.nb{font-size:9px;font-weight:800;padding:2px 7px;border-radius:99px;flex-shrink:0;font-family:'JetBrains Mono',monospace;}
.nb-r{background:rgba(239,71,111,.22);color:#ff6b6b;border:1px solid rgba(239,71,111,.3);}
.nb-g{background:rgba(255,183,3,.18);color:#ffd166;border:1px solid rgba(255,183,3,.25);}
.nb-b{background:rgba(67,97,238,.22);color:#818cf8;border:1px solid rgba(67,97,238,.3);}
.nb-gr{background:rgba(6,214,160,.18);color:#06d6a0;border:1px solid rgba(6,214,160,.25);}
.sb-ft{padding:12px;border-top:1px solid rgba(255,255,255,.08);}
.ac{display:flex;align-items:center;gap:9px;padding:9px 11px;background:rgba(255,255,255,.07);
  border:1px solid rgba(255,255,255,.1);border-radius:11px;margin-bottom:8px;}
.ac-av{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#4361ee,#7209b7);
  display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0;}
.ac-n{font-size:12px;font-weight:700;color:#fff;}
.ac-r{font-size:9px;color:#4cc9f0;font-family:'JetBrains Mono',monospace;text-transform:uppercase;letter-spacing:1px;}
.odot{width:8px;height:8px;border-radius:50%;background:#06d6a0;box-shadow:0 0 8px #06d6a0;flex-shrink:0;}
.btn-out{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:8px;
  background:rgba(239,71,111,.1);border:1px solid rgba(239,71,111,.25);color:#ff6b6b;border-radius:9px;
  cursor:pointer;font-size:12px;font-weight:700;font-family:'Nunito',sans-serif;transition:all .2s;text-decoration:none;}
.btn-out:hover{background:rgba(239,71,111,.25);color:#fff;}

/* ─── MAIN ─── */
.main{flex:1;margin-left:var(--sw);min-height:100vh;display:flex;flex-direction:column;}
.topbar{height:62px;background:rgba(255,255,255,.9);backdrop-filter:blur(20px);
  border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:11px;padding:0 24px;
  position:sticky;top:0;z-index:50;box-shadow:0 2px 16px rgba(67,97,238,.06);}
.tb-l{display:flex;align-items:center;gap:8px;}
.p-ico{font-size:19px;}.p-ttl{font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;color:var(--tx);letter-spacing:-.3px;}
.tb-r{margin-left:auto;display:flex;align-items:center;gap:7px;}
.tb-btn{display:flex;align-items:center;gap:5px;background:var(--s1);border:1.5px solid var(--b1);
  color:var(--tx2);padding:6px 12px;border-radius:9px;cursor:pointer;font-size:11.5px;font-weight:700;
  font-family:'Nunito',sans-serif;transition:all .2s;text-decoration:none;}
.tb-btn:hover{border-color:var(--blue);color:var(--blue);box-shadow:var(--shadow-sm);}
.nbell{position:relative;cursor:pointer;width:36px;height:36px;background:var(--s1);
  border:1.5px solid var(--b1);border-radius:9px;display:flex;align-items:center;justify-content:center;
  font-size:16px;transition:all .2s;}
.nbell:hover{border-color:var(--gold2);box-shadow:0 4px 12px rgba(255,183,3,.15);}
.nc{position:absolute;top:-4px;right:-4px;min-width:16px;height:16px;padding:0 3px;
  background:var(--red);color:#fff;border-radius:99px;font-size:9px;font-weight:800;
  display:flex;align-items:center;justify-content:center;font-family:'JetBrains Mono',monospace;border:2px solid var(--bg);}

/* ─── CONTENT ─── */
.content{padding:20px 24px;flex:1;}
.panel{display:none;}.panel.active{display:block;animation:pi .25s ease;}
@keyframes pi{from{opacity:0;transform:translateY(6px);}to{opacity:1;transform:translateY(0);}}

/* ─── STAT CARDS ─── */
.sg{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:14px;}
.sg2{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:16px;}
.kard{border-radius:var(--r);padding:18px;position:relative;overflow:hidden;transition:all .25s;cursor:default;}
.kard:hover{transform:translateY(-3px);box-shadow:var(--shadow-lg);}
.kb{background:linear-gradient(135deg,#4361ee,#3a0ca3);box-shadow:0 8px 24px rgba(67,97,238,.3);}
.kg{background:linear-gradient(135deg,#06d6a0,#028a5b);box-shadow:0 8px 24px rgba(6,214,160,.3);}
.ko{background:linear-gradient(135deg,#ffd166,#fb8500);box-shadow:0 8px 24px rgba(255,209,102,.3);}
.kr{background:linear-gradient(135deg,#ef476f,#b5179e);box-shadow:0 8px 24px rgba(239,71,111,.3);}
.kp{background:linear-gradient(135deg,#7209b7,#480ca8);box-shadow:0 8px 24px rgba(114,9,183,.3);}
.kor{background:linear-gradient(135deg,#ff9f1c,#e85d04);box-shadow:0 8px 24px rgba(255,159,28,.3);}
.kard::before{content:'';position:absolute;top:-25px;right:-25px;width:90px;height:90px;
  background:rgba(255,255,255,.12);border-radius:50%;}
.kard::after{content:'';position:absolute;bottom:-30px;right:20px;width:60px;height:60px;
  background:rgba(255,255,255,.07);border-radius:50%;}
.kv{font-family:'Barlow',sans-serif;font-size:28px;font-weight:900;color:#fff;line-height:1.1;position:relative;z-index:1;}
.ki{font-size:20px;margin-bottom:7px;position:relative;z-index:1;}
.kl{font-size:11px;color:rgba(255,255,255,.8);margin-top:3px;position:relative;z-index:1;font-weight:600;}
.kd{position:absolute;top:12px;right:12px;font-size:9px;font-family:'JetBrains Mono',monospace;
  padding:2px 7px;border-radius:99px;background:rgba(0,0,0,.18);color:#fff;font-weight:700;}

/* ─── LAYOUT ─── */
.two{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
@media(max-width:1000px){.two,.sg{grid-template-columns:1fr 1fr;}}
@media(max-width:640px){.two,.sg,.sg2{grid-template-columns:1fr;}}
.sh{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;}
.st{font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;color:var(--tx);display:flex;align-items:center;gap:7px;letter-spacing:-.2px;}
.st span{color:var(--tx3);font-weight:500;font-size:11px;font-family:'Nunito',sans-serif;}

/* ─── CARD ─── */
.card{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);overflow:hidden;
  margin-bottom:14px;box-shadow:var(--shadow-sm);}
.cb{padding:16px 18px;}

/* ─── TABLES ─── */
.tw{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);overflow:hidden;
  margin-bottom:14px;box-shadow:var(--shadow-sm);}
.tw-s{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:580px;}
th{font-size:9.5px;font-weight:800;color:var(--tx3);text-transform:uppercase;letter-spacing:1.2px;
  padding:10px 13px;background:var(--s2);border-bottom:1.5px solid var(--b1);text-align:left;white-space:nowrap;}
td{padding:10px 13px;font-size:12.5px;color:var(--tx2);border-bottom:1px solid var(--b1);vertical-align:middle;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(67,97,238,.025);}

/* ─── BADGES ─── */
.b{display:inline-flex;align-items:center;padding:3px 8px;border-radius:99px;font-size:9.5px;font-weight:800;font-family:'JetBrains Mono',monospace;white-space:nowrap;}
.bp{background:rgba(255,183,3,.12);color:#e09000;border:1px solid rgba(255,183,3,.25);}
.ba{background:rgba(6,214,160,.12);color:#059669;border:1px solid rgba(6,214,160,.25);}
.bb{background:rgba(239,71,111,.12);color:#ef476f;border:1px solid rgba(239,71,111,.25);}
.bs{background:rgba(67,97,238,.12);color:#4361ee;border:1px solid rgba(67,97,238,.25);}
.bg2{background:rgba(131,133,168,.1);color:var(--tx3);border:1px solid rgba(131,133,168,.2);}

/* ─── BUTTONS ─── */
.btn{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:var(--rs);
  font-size:12px;font-weight:700;cursor:pointer;border:none;transition:all .2s;
  font-family:'Nunito',sans-serif;white-space:nowrap;}
.btn-p{background:var(--blue);color:#fff;box-shadow:0 4px 12px rgba(67,97,238,.3);}
.btn-p:hover{background:#3451d1;box-shadow:0 6px 18px rgba(67,97,238,.4);transform:translateY(-1px);}
.btn-s{background:var(--green);color:#fff;box-shadow:0 4px 12px rgba(6,214,160,.3);}
.btn-s:hover{background:#04a07a;transform:translateY(-1px);}
.btn-d{background:var(--red);color:#fff;box-shadow:0 4px 12px rgba(239,71,111,.3);}
.btn-d:hover{background:#d63060;transform:translateY(-1px);}
.btn-w{background:linear-gradient(135deg,var(--gold2),#e07a00);color:#fff;font-weight:800;box-shadow:0 4px 12px rgba(255,183,3,.3);}
.btn-w:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(255,183,3,.4);}
.btn-g{background:var(--s1);border:1.5px solid var(--b1);color:var(--tx2);}
.btn-g:hover{border-color:var(--blue);color:var(--blue);}
.btn-del{background:rgba(239,71,111,.08);border:1.5px solid rgba(239,71,111,.25);color:var(--red);}
.btn-del:hover{background:var(--red);color:#fff;border-color:var(--red);}
.btn-sm{padding:4px 10px;font-size:11px;}
.btn-xs{padding:3px 8px;font-size:10.5px;}
.bgrp{display:flex;gap:4px;flex-wrap:wrap;}

/* ─── SEARCH ─── */
.sbr{display:flex;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;}
.si{flex:1;min-width:130px;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);
  font-family:'Nunito',sans-serif;font-size:12.5px;padding:8px 12px;border-radius:var(--rs);
  outline:none;transition:all .2s;font-weight:600;}
.si:focus{border-color:var(--blue);background:var(--s1);box-shadow:0 0 0 3px rgba(67,97,238,.1);}
.si::placeholder{color:var(--tx4);}
select.si{cursor:pointer;}

/* ─── MODALS ─── */
.ov{position:fixed;inset:0;background:rgba(26,28,46,.75);backdrop-filter:blur(12px);z-index:200;
  display:none;align-items:center;justify-content:center;padding:15px;}
.ov.open{display:flex;animation:fb .2s;}
@keyframes fb{from{opacity:0;}to{opacity:1;}}
.modal{background:var(--s1);border:1.5px solid var(--b1);border-radius:20px;width:100%;max-width:520px;
  max-height:92vh;overflow-y:auto;box-shadow:0 32px 80px rgba(26,28,46,.3);animation:mu .22s ease;}
@keyframes mu{from{transform:translateY(20px);opacity:0;}to{transform:translateY(0);opacity:1;}}
.mh{padding:16px 19px 13px;border-bottom:1.5px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.mt2{font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;color:var(--tx);display:flex;align-items:center;gap:8px;}
.mc{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx3);font-size:15px;cursor:pointer;
  width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.mc:hover{color:var(--red);background:rgba(239,71,111,.08);border-color:rgba(239,71,111,.3);}
.mb{padding:16px 19px;}
.mf{padding:12px 19px;border-top:1.5px solid var(--b1);display:flex;gap:8px;justify-content:flex-end;}

/* ─── FORMS ─── */
.fg{margin-bottom:12px;}
.fl{display:block;font-size:10px;font-weight:800;color:var(--tx2);margin-bottom:4px;text-transform:uppercase;letter-spacing:1px;}
.fi,.fta,.fse{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);
  font-family:'Nunito',sans-serif;font-size:13px;padding:8px 11px;border-radius:var(--rs);
  outline:none;transition:all .2s;font-weight:600;}
.fi:focus,.fta:focus,.fse:focus{border-color:var(--blue);background:var(--s1);box-shadow:0 0 0 3px rgba(67,97,238,.1);}
.fta{resize:vertical;min-height:70px;}.fse{cursor:pointer;}

/* ─── ALERTS ─── */
.al{padding:9px 13px;border-radius:var(--rs);font-size:12.5px;margin-bottom:10px;
  display:flex;align-items:center;gap:7px;line-height:1.5;font-weight:600;}
.al-s{background:rgba(6,214,160,.08);border:1.5px solid rgba(6,214,160,.2);color:#028a5b;}
.al-e{background:rgba(239,71,111,.08);border:1.5px solid rgba(239,71,111,.2);color:var(--red);}
.al-i{background:rgba(67,97,238,.08);border:1.5px solid rgba(67,97,238,.2);color:var(--blue);}
.al-w{background:rgba(255,183,3,.08);border:1.5px solid rgba(255,183,3,.2);color:#b07800;}

/* ─── TABS ─── */
.tabs{display:flex;border-bottom:2px solid var(--b1);margin-bottom:14px;overflow-x:auto;gap:2px;}
.tab{padding:8px 15px;background:none;border:none;color:var(--tx3);font-size:12px;font-weight:700;
  cursor:pointer;font-family:'Nunito',sans-serif;border-bottom:3px solid transparent;margin-bottom:-2px;
  white-space:nowrap;transition:all .2s;}
.tab.active{color:var(--blue);border-bottom-color:var(--blue);}
.tab:hover{color:var(--tx);}
.tp{display:none;}.tp.active{display:block;}

/* ─── FEED ─── */
.fi2{display:flex;gap:10px;padding:10px 16px;border-bottom:1px solid var(--b1);transition:background .15s;}
.fi2:hover{background:var(--s2);}
.fi2:last-child{border-bottom:none;}
.fdot{width:8px;height:8px;border-radius:50%;margin-top:5px;flex-shrink:0;}
.fd-b{background:var(--blue);box-shadow:0 0 6px rgba(67,97,238,.5);}
.fd-g{background:var(--green);box-shadow:0 0 6px rgba(6,214,160,.5);}
.fd-r{background:var(--red);box-shadow:0 0 6px rgba(239,71,111,.5);}
.fd-o{background:var(--gold2);box-shadow:0 0 6px rgba(255,183,3,.5);}
.ft{font-size:12.5px;color:var(--tx2);line-height:1.5;font-weight:600;}.ft strong{color:var(--tx);}
.ftm{font-size:9.5px;color:var(--tx3);margin-top:1px;font-family:'JetBrains Mono',monospace;}

/* ─── URGENT ─── */
.ai{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;border-radius:12px;
  margin-bottom:8px;cursor:pointer;transition:all .2s;border:1.5px solid;}
.ai:hover{transform:translateX(3px);box-shadow:var(--shadow-sm);}
.ai-o{background:rgba(255,183,3,.06);border-color:rgba(255,183,3,.2);}
.ai-r{background:rgba(239,71,111,.06);border-color:rgba(239,71,111,.2);}
.ai-b{background:rgba(67,97,238,.06);border-color:rgba(67,97,238,.2);}
.ai-g{background:rgba(6,214,160,.06);border-color:rgba(6,214,160,.2);}
.ai-t{font-size:12.5px;font-weight:700;color:var(--tx);}
.ai-s{font-size:10.5px;color:var(--tx3);margin-top:2px;font-weight:600;}

/* ─── NOTIF DD ─── */
.nd{position:absolute;top:66px;right:20px;width:320px;background:var(--s1);border:1.5px solid var(--b1);
  border-radius:16px;box-shadow:0 16px 50px rgba(26,28,46,.18);z-index:200;display:none;animation:sd .2s ease;}
.nd.open{display:block;}
@keyframes sd{from{opacity:0;transform:translateY(-8px);}to{opacity:1;transform:translateY(0);}}
.ndh{padding:11px 15px;border-bottom:1.5px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.ndt{font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;color:var(--tx);}
.ndi{display:flex;align-items:flex-start;gap:9px;padding:9px 15px;border-bottom:1px solid var(--b1);cursor:pointer;transition:background .15s;}
.ndi:hover{background:var(--s2);}
.ndi.unread{border-left:3px solid var(--blue);}
.ndico{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;}
.ndtxt{font-size:11.5px;color:var(--tx2);line-height:1.4;font-weight:600;}.ndtxt strong{color:var(--tx);}
.ndtm{font-size:9px;color:var(--tx3);font-family:'JetBrains Mono',monospace;margin-top:2px;}
.ndf{padding:9px 15px;text-align:center;border-top:1.5px solid var(--b1);}
.ndf a{font-size:12px;color:var(--blue);text-decoration:none;font-weight:800;}

/* ─── USER ROW ─── */
.uc{display:flex;align-items:center;gap:9px;}
.un{font-weight:700;color:var(--tx);font-size:12.5px;}
.us2{font-size:9.5px;color:var(--tx3);font-family:'JetBrains Mono',monospace;}

/* ─── WCARD ─── */
.wcard{background:var(--s1);border:1.5px solid var(--b1);border-radius:12px;padding:14px 16px;
  margin-bottom:10px;box-shadow:var(--shadow-sm);transition:all .2s;}
.wcard:hover{box-shadow:var(--shadow-md);transform:translateY(-1px);}

/* ─── INFO GRID ─── */
.ig{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-bottom:12px;}
.il{font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;margin-bottom:2px;font-weight:800;}
.iv{font-size:13px;color:var(--tx);font-weight:600;}

/* ─── PLINKS ─── */
.plinks{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-bottom:13px;}
.pl2{display:inline-flex;align-items:center;gap:5px;padding:5px 11px;border-radius:8px;
  background:var(--s2);border:1.5px solid var(--b1);color:var(--tx2);font-size:11px;font-weight:700;
  text-decoration:none;transition:all .2s;}
.pl2:hover{border-color:var(--blue);color:var(--blue);background:rgba(67,97,238,.06);}

/* ─── TOAST ─── */
#toast{position:fixed;bottom:20px;right:20px;background:var(--s1);border:1.5px solid var(--b1);
  border-radius:14px;padding:11px 16px;display:flex;align-items:center;gap:9px;font-size:13px;
  font-weight:700;color:var(--tx);box-shadow:0 12px 40px rgba(26,28,46,.2);z-index:999;
  opacity:0;transform:translateY(12px) scale(.96);transition:all .3s cubic-bezier(.34,1.56,.64,1);
  pointer-events:none;min-width:200px;}
#toast.show{opacity:1;transform:translateY(0) scale(1);}
.es{text-align:center;padding:32px 16px;color:var(--tx3);}
.es .eico{font-size:30px;margin-bottom:8px;opacity:.5;}
.es p{font-size:12.5px;font-weight:600;}

/* ─── MOBILE ─── */
.hbg{display:none;align-items:center;justify-content:center;width:38px;height:38px;border-radius:9px;
  background:var(--s2);border:1.5px solid var(--b1);cursor:pointer;flex-shrink:0;}
.hbg span{display:block;width:16px;height:2px;background:var(--tx);border-radius:2px;position:relative;transition:all .2s;}
.hbg span::before,.hbg span::after{content:'';display:block;width:16px;height:2px;background:var(--tx);border-radius:2px;position:absolute;left:0;transition:all .2s;}
.hbg span::before{top:-5px;}
.hbg span::after{top:5px;}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(26,28,46,.6);z-index:99;backdrop-filter:blur(3px);}
.sb-overlay.open{display:block;}

@media(max-width:900px){
  .sb{transform:translateX(-100%);transition:transform .25s ease;z-index:200;box-shadow:8px 0 40px rgba(26,28,46,.4);}
  .sb.open{transform:translateX(0);}
  .main{margin-left:0;}
  .hbg{display:flex;}
  .topbar{padding:0 16px;gap:8px;}
  .tb-btn{display:none;}
  #gsw{max-width:220px!important;margin:0 10px!important;}
  .sg{grid-template-columns:repeat(2,1fr)!important;}
  .sg2{grid-template-columns:repeat(2,1fr)!important;}
  .content{padding:14px 16px;}
  [style*="grid-template-columns:repeat(3"],
  [style*="grid-template-columns:repeat(4"]{grid-template-columns:repeat(2,1fr)!important;}
}
@media(max-width:540px){
  .sg,.sg2,.two,.ig{grid-template-columns:1fr!important;}
  .kv{font-size:24px;}
  .content{padding:12px;}
  .p-ttl{font-size:13px;max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
  #gsw{max-width:130px!important;margin:0 8px!important;}
  [style*="grid-template-columns"]{grid-template-columns:1fr!important;}
  .nd{width:calc(100vw - 32px)!important;right:16px!important;}
}
</style>
</head>
<body>
<div class="shell">
<div class="sb-overlay" id="sbOverlay" onclick="toggleSidebar()"></div>

<!-- ════════════════ SIDEBAR ════════════════ -->
<nav class="sb">
  <div class="sb-logo">
    <div class="sb-lr">
      <img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore"
           style="height:36px;width:auto;object-fit:contain;flex-shrink:0">
      <div>
        <div class="sb-br">Horizon<span>Store</span></div>
        <div class="sb-sub">Centre de Contrôle</div>
      </div>
    </div>
  </div>
  <div class="sbn">

    <!-- ── VUE D'ENSEMBLE ── -->
    <div class="sec">Vue d'ensemble</div>
    <button class="ni <?= $ap==='overview'?'active':'' ?>" onclick="go('overview','Vue d\'ensemble','📊')">
      <span class="ni-i">📊</span><span class="ni-t">Tableau de bord</span>
    </button>

    <!-- ── GESTION ── -->
    <div class="sec">Gestion</div>
    <button class="ni <?= $ap==='users'?'active':'' ?>" onclick="go('users','Utilisateurs','👥')">
      <span class="ni-i">👥</span><span class="ni-t">Utilisateurs</span>
      <?php if($S['banned']>0):?><span class="nb nb-r"><?=$S['banned']?></span><?php endif;?>
    </button>
    <button class="ni <?= $ap==='sellers'?'active':'' ?>" onclick="go('sellers','Vendeurs','🏪')">
      <span class="ni-i">🏪</span><span class="ni-t">Vendeurs</span>
      <?php if($S['pend_sell']>0):?><span class="nb nb-r"><?=$S['pend_sell']?></span><?php endif;?>
    </button>
    <a href="seller_verify.php" class="ni" style="text-decoration:none">
      <span class="ni-i ni-i--warn">📂</span><span class="ni-t">Dossier Vandè</span>
      <?php if($S['pend_sell']>0):?><span class="nb nb-r"><?=$S['pend_sell']?></span><?php endif;?>
    </a>
    <button class="ni <?= $ap==='products'?'active':'' ?>" onclick="go('products','Produits','🛒')">
      <span class="ni-i">🛒</span><span class="ni-t">Produits</span>
    </button>
    <button class="ni <?= $ap==='gestion'?'active':'' ?>" onclick="go('gestion','Gestion Commande','📦')">
      <span class="ni-i ni-i--warn">📦</span><span class="ni-t">Gestion Kòmand</span>
      <?php if($S['pend_ord']>0):?><span class="nb nb-g"><?=$S['pend_ord']?></span><?php endif;?>
    </button>
    <button class="ni <?= $ap==='stock'?'active':'' ?>" onclick="go('stock','Alèt Stock','📉')">
      <span class="ni-i ni-i--danger">📉</span><span class="ni-t">Alèt Stock</span>
      <?php if(($S['out_of_stock']??0)>0):?><span class="nb nb-r"><?=$S['out_of_stock']?></span><?php endif;?>
    </button>

    <!-- ── FINANSYE ── -->
    <div class="sec">Finansye</div>
    <button class="ni <?= $ap==='withdrawals'?'active':'' ?>" onclick="go('withdrawals','Retraits','💰')">
      <span class="ni-i ni-i--gold">💰</span><span class="ni-t">Retraits</span>
      <?php if($S['pend_with']>0):?><span class="nb nb-g"><?=$S['pend_with']?></span><?php endif;?>
    </button>
    <a class="ni" href="hs_wallet.php" style="text-decoration:none" title="Balans HTG: <?= number_format($hsBalHTG,2) ?> | USD: <?= number_format($hsBalUSD,2) ?>">
      <span class="ni-i" style="background:linear-gradient(135deg,rgba(30,58,95,.6),rgba(37,99,235,.6))">🏦</span>
      <span class="ni-t" style="flex:1">Balance HS</span>
      <span style="font-size:10px;font-weight:800;color:rgba(255,255,255,.5);white-space:nowrap"><?= $hsBalHTG >= 1000 ? number_format($hsBalHTG/1000,1).'k' : number_format($hsBalHTG,0) ?></span>
    </a>
    <a class="ni" href="hs_wallet.php#retrait" style="text-decoration:none">
      <span class="ni-i" style="background:linear-gradient(135deg,rgba(239,71,111,.25),rgba(239,71,111,.1))">💸</span>
      <span class="ni-t">Retrait HS</span>
    </a>
    <button class="ni <?= $ap==='shipping'?'active':'' ?>" onclick="go('shipping','Jesyon Livrezon','🚚')">
      <span class="ni-i">🚚</span><span class="ni-t">Jesyon Livrezon</span>
    </button>
    <a class="ni" href="reports.php">
      <span class="ni-i ni-i--gold">📑</span><span class="ni-t">Rapports</span>
      <span class="ni-ext">↗</span>
    </a>

    <!-- ── KOMINIKASYON ── -->
    <div class="sec">Kominikasyon</div>
    <button class="ni <?= $ap==='notifications'?'active':'' ?>" onclick="go('notifications','Notifications','🔔')">
      <span class="ni-i">🔔</span><span class="ni-t">Notifications</span>
      <?php if($S['notifs']>0):?><span class="nb nb-b"><?=$S['notifs']?></span><?php endif;?>
    </button>

    <!-- ── SEKIRITE ── -->
    <div class="sec">Sekirite</div>
    <button class="ni <?= $ap==='reviews'?'active':'' ?>" onclick="go('reviews','Modération Reviews','⭐')">
      <span class="ni-i ni-i--gold">⭐</span><span class="ni-t">Reviews</span>
      <?php if(($S['pend_reviews']??0)>0):?><span class="nb nb-r"><?=$S['pend_reviews']?></span><?php endif;?>
    </button>
    <button class="ni <?= $ap==='fraud'?'active':'' ?>" onclick="go('fraud','Deteksyon Fwòd','🛡️')">
      <span class="ni-i ni-i--danger">🛡️</span><span class="ni-t">Deteksyon Fwòd</span>
      <?php if(($S['fraud_high']??0)>0):?><span class="nb nb-r"><?=$S['fraud_high']?></span><?php endif;?>
    </button>
    <button class="ni <?= $ap==='support'?'active':'' ?>" onclick="go('support','Sipò Kliyan','📬')">
      <span class="ni-i ni-i--warn">📬</span><span class="ni-t">Sipò Kliyan</span>
      <?php if(($S['unread_tickets']??0)>0):?><span class="nb nb-r"><?=$S['unread_tickets']?></span><?php endif;?>
    </button>

    <!-- ── PARAMÈT ── -->
    <div class="sec">Paramèt</div>
    <a class="ni" href="categories.php">
      <span class="ni-i ni-i--indigo">🗂️</span><span class="ni-t">Jesyon Kategori</span>
      <span class="ni-ext">↗</span>
    </a>
    <a class="ni" href="banners.php">
      <span class="ni-i ni-i--gold">🖼️</span><span class="ni-t">Foto &amp; Videyo</span>
      <span class="ni-ext">↗</span>
    </a>
    <a class="ni" href="../../backfill_translations.php" target="_blank">
      <span class="ni-i ni-i--indigo">🌐</span><span class="ni-t">Tradiksyon Pwodui</span>
      <span class="ni-ext">↗</span>
    </a>
    <a class="ni" href="appearance.php">
      <span class="ni-i ni-i--indigo">🎨</span><span class="ni-t">Aparans &amp; Koulè</span>
      <span class="ni-ext">↗</span>
    </a>
    <a class="ni" href="users.php" target="_blank">
      <span class="ni-i">👤</span><span class="ni-t">Gestion Users</span>
      <span class="ni-ext">↗</span>
    </a>
    <button class="ni <?= $ap==='logs'?'active':'' ?>" onclick="go('logs','Journaux Admin','📋')">
      <span class="ni-i">📋</span><span class="ni-t">Journaux Admin</span>
    </button>
    <a class="ni" href="../../backend/sub_admins.php">
      <span class="ni-i ni-i--danger">🔑</span><span class="ni-t">Sous Admins</span>
      <span class="ni-ext">↗</span>
    </a>
    <a class="ni" href="delivery_agents.php">
      <span class="ni-i ni-i--gold">🚚</span><span class="ni-t">Ajan Livrezon</span>
      <span class="ni-ext">↗</span>
    </a>

  </div>
  <div class="sb-ft">
    <a href="admin_profile.php" style="text-decoration:none;display:block;border-radius:10px;padding:4px;transition:background .2s" onmouseover="this.style.background='rgba(255,255,255,.05)'" onmouseout="this.style.background='transparent'">
    <div class="ac">
      <?php if (!empty($user['avatar'])): ?>
      <img src="<?=esc($user['avatar'])?>" style="width:34px;height:34px;border-radius:50%;object-fit:cover;border:2px solid var(--blue,#4361ee);flex-shrink:0" onerror="this.style.display='none'">
      <?php else: ?>
      <div class="ac-av"><?=esc($adminInitials)?></div>
      <?php endif; ?>
      <div style="flex:1;overflow:hidden">
        <div class="ac-n"><?=esc($adminName?:'Administrateur')?></div>
        <div class="ac-r">Super Admin · Mon Profil ↗</div>
      </div>
      <div class="odot"></div>
    </div>
    </a>
    <button class="btn-out" onclick="om('m-logout')">⏻ Déconnecter</button>
  </div>
</nav>

<!-- ════════════════ MAIN ════════════════ -->
<div class="main">
  <header class="topbar">
    <button class="hbg" onclick="toggleSidebar()" aria-label="Menu"><span></span></button>
    <div class="tb-l">
      <span class="p-ico" id="pico">📊</span>
      <div class="p-ttl" id="ptitle">Vue d'ensemble</div>
    </div>
    <!-- 🔍 RECHÈCH GLOBAL -->
    <div id="gsw" style="position:relative;flex:1;max-width:360px;margin:0 12px">
      <input id="gsi" type="text" placeholder="🔍  Chèche itilizatè, kòmand, vandan..."
        autocomplete="off"
        style="width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);
               padding:7px 14px;border-radius:9px;font-size:12.5px;
               font-family:'Nunito',sans-serif;outline:none;transition:all .2s;font-weight:600"
        oninput="gsearch(this.value)"
        onfocus="this.style.borderColor='var(--blue)';document.getElementById('gsr').style.display='block'"
        onblur="setTimeout(()=>{document.getElementById('gsr').style.display='none'},200);this.style.borderColor='var(--b2)'">
      <div id="gsr" style="display:none;position:absolute;top:calc(100% + 6px);left:0;right:0;
           background:var(--s1);border:1px solid var(--b2);border-radius:10px;
           box-shadow:0 12px 40px rgba(26,28,46,.15);max-height:380px;overflow-y:auto;z-index:9999"></div>
    </div>

    <div class="tb-r">
      <a href="http://localhost:8080/horizonstore/index.php" class="tb-btn" target="_blank">🏠 Boutique</a>
      <a href="http://localhost:8080/horizonstore/seller/frontend/pages/dashboard.php" class="tb-btn" target="_blank">🏪 Vendeurs</a>
      <div class="nbell" onclick="tgND()" id="nbell">🔔
        <?php if($S['notifs']>0):?><div class="nc" id="ncount"><?=min($S['notifs'],99)?></div><?php endif;?>
      </div>
      <div class="tb-btn" style="border-color:rgba(6,214,160,.3);color:#028a5b">⚡ En ligne</div>
    </div>
  </header>

  <!-- NOTIF DROPDOWN -->
  <div class="nd" id="nd">
    <div class="ndh">
      <div class="ndt">🔔 Notifications</div>
      <form method="POST" style="display:inline">
        <input type="hidden" name="action" value="mark_notifs_read">
        <input type="hidden" name="panel" value="<?=esc($ap)?>">
        <button type="submit" class="btn btn-g btn-xs">Tout lire</button>
      </form>
    </div>
    <?php foreach(array_slice($adminNotifs,0,5) as $n):
      $ico=$nIco[$n['type']]??'🔔'; $unr=!$n['is_read']?' unread':''; ?>
    <div class="ndi<?=$unr?>">
      <div class="ndico" style="background:rgba(59,130,246,.12)"><?=$ico?></div>
      <div>
        <div class="ndtxt"><strong><?=esc($n['title'])?></strong><br><?=esc(mb_substr($n['body'],0,55))?>…</div>
        <div class="ndtm"><?=ts($n['created_at'])?></div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php if(empty($adminNotifs)):?><div style="padding:14px;text-align:center;color:var(--tx3);font-size:11.5px">Aucune notification</div><?php endif;?>
    <div class="ndf"><a href="javascript:void(0)" onclick="go('notifications','Notifications','🔔');closeND()">Voir toutes →</a></div>
  </div>

  <div class="content">
  <?php if($fd):?><script>document.addEventListener('DOMContentLoaded',()=>toast(<?=json_encode($fd['m'])?>,<?=json_encode($fd['t'])?>));</script><?php endif;?>

  <!-- ══════ OVERVIEW ══════ -->
  <div class="panel <?=$ap==='overview'?'active':''?>" id="p-overview">
    <div class="plinks">
      <a href="http://localhost:8080/horizonstore/index.php" class="pl2" target="_blank">🏠 Accueil</a>
      <a href="http://localhost:8080/horizonstore/frontend/pages/products.php" class="pl2" target="_blank">🛒 Produits</a>
      <a href="http://localhost:8080/horizonstore/customer/frontend/pages/orders.php" class="pl2" target="_blank">📦 Commandes</a>
      <a href="seller_detail.php" class="pl2" target="_blank">🏪 Détail vendeur</a>
    </div>
    <div class="sg">
      <div class="kard kb"><div class="ki">👥</div><div class="kv"><?=number_format($S['users'])?></div><div class="kl">Utilisateurs</div></div>
      <div class="kard kg"><div class="ki">💰</div><div class="kv" style="font-size:clamp(.85rem,1.5vw,1.1rem)"><?=H($S['revenue'])?></div><div class="kl">Revenus payés (HTG)</div></div>
      <div class="kard ko"><div class="ki">📦</div><div class="kv"><?=number_format($S['orders'])?></div><div class="kl">Commandes total</div></div>
      <div class="kard kr"><div class="ki">⚠️</div><div class="kv"><?=$urgent?></div><div class="kl">Actions urgentes</div><div class="kd">Urgent</div></div>
    </div>
    <div class="sg2">
      <div class="kard kp"><div class="ki">🏪</div><div class="kv"><?=$S['sellers']?></div><div class="kl">Vendeurs actifs</div></div>
      <div class="kard kor"><div class="ki">🛒</div><div class="kv"><?=number_format($S['products'])?></div><div class="kl">Produits actifs</div></div>
      <div class="kard kb" style="background:linear-gradient(135deg,#1e40af,#4361ee)"><div class="ki">💸</div><div class="kv"><?=$S['pend_with']?></div><div class="kl">Retraits en attente</div></div>
    </div>
    <!-- ══ GRAFIK VANT ══ -->
    <div class="sh" style="margin-bottom:0">
      <div class="st">📈 Vant &amp; Revni <span>12 dènye semèn</span></div>
      <div style="display:flex;gap:8px">
        <button class="btn btn-xs btn-w" id="gc-orders" onclick="switchChart('orders')" style="font-size:11px">Kòmand</button>
        <button class="btn btn-xs" id="gc-revenue" onclick="switchChart('revenue')" style="font-size:11px;opacity:.5">Revni HTG</button>
      </div>
    </div>
    <div class="card" style="padding:20px 24px 16px;margin-bottom:24px">
      <canvas id="salesChart" height="70"></canvas>
    </div>

    <!-- ══ TOP VANDAN + TOP PWODUI BAR CHARTS ══ -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px">

      <!-- TOP VANDAN CHART -->
      <div>
        <div class="sh" style="margin-bottom:10px">
          <div class="st">🏆 Top Vandan <span>Pa revni HTG</span></div>
          <button class="btn btn-xs btn-w" onclick="go('sellers','Vendeurs','🏪')" style="font-size:10.5px">Tout voir →</button>
        </div>
        <div class="card" style="padding:18px 20px 14px">
          <?php
            $tsNames = json_encode(array_column($topSellers,'store_name'));
            $tsRevs  = json_encode(array_map('floatval', array_column($topSellers,'rev')));
            $tsNbs   = json_encode(array_map('intval',   array_column($topSellers,'nb')));
          ?>
          <?php if(empty($topSellers)): ?>
          <div class="es"><div class="eico">🏪</div><p>Pa gen done disponib</p></div>
          <?php else: ?>
          <canvas id="chartSellers" height="160"></canvas>
          <?php endif; ?>
        </div>
      </div>

      <!-- TOP PWODUI CHART -->
      <div>
        <div class="sh" style="margin-bottom:10px">
          <div class="st">🛒 Top Pwodui <span>Ki vann plis</span></div>
          <button class="btn btn-xs btn-w" onclick="go('products','Produits','🛒')" style="font-size:10.5px">Tout voir →</button>
        </div>
        <div class="card" style="padding:18px 20px 14px">
          <?php
            $tpNames = json_encode(array_column($topProducts,'title'));
            $tpQtys  = json_encode(array_map('intval',   array_column($topProducts,'qty_sold')));
            $tpRevs2 = json_encode(array_map('floatval', array_column($topProducts,'revenue')));
            $tpShops = json_encode(array_column($topProducts,'store_name'));
          ?>
          <?php if(empty($topProducts)): ?>
          <div class="es"><div class="eico">🛒</div><p>Pa gen done disponib</p></div>
          <?php else: ?>
          <canvas id="chartProducts" height="160"></canvas>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <div class="two">
      <div>
        <div class="sh"><div class="st">⚡ Activité récente <span>En direct</span></div></div>
        <div class="card">
          <?php if(empty($activity)):?><div class="es"><div class="eico">📭</div><p>Aucune activité</p></div><?php endif;?>
          <?php foreach($activity as $a):
            $dot=$a['tp']==='order'?'fd-b':($a['tp']==='seller'?'fd-o':'fd-g');
            $lbl=$a['tp']==='order'?"Commande {$a['sb']}":($a['tp']==='seller'?"Vendeur {$a['sb']}'":"Inscription");
          ?>
          <div class="fi2">
            <div class="fdot <?=$dot?>"></div>
            <div>
              <div class="ft"><strong><?=esc($a['actor'])?></strong> — <?=$lbl?><?php if($a['am']>0):?> · <strong style="color:var(--gold2)"><?=H($a['am'])?></strong><?php endif;?></div>
              <div class="ftm"><?=ts($a['created_at'])?></div>
            </div>
          </div>
          <?php endforeach;?>
        </div>
      </div>
      <div>
        <div class="sh"><div class="st">🎯 Actions urgentes <span><?=$urgent?> en attente</span></div></div>
        <?php if($S['pend_sell']):?>
        <div class="ai ai-o" onclick="go('sellers','Vendeurs','🏪')">
          <div><div class="ai-t"><?=$S['pend_sell']?> vendeur<?=$S['pend_sell']>1?'s':''?> en attente</div><div class="ai-s">Documents à vérifier</div></div>
          <button class="btn btn-w btn-sm">Voir →</button>
        </div>
        <?php endif;?>
        <?php if($S['pend_with']):?>
        <div class="ai ai-g" onclick="go('withdrawals','Retraits','💰')">
          <div><div class="ai-t"><?=$S['pend_with']?> retrait<?=$S['pend_with']>1?'s':''?> en attente</div><div class="ai-s">À traiter</div></div>
          <button class="btn btn-s btn-sm">Voir →</button>
        </div>
        <?php endif;?>
        <?php if($S['pend_ord']):?>
        <div class="ai ai-b" onclick="go('orders','Commandes','📦')">
          <div><div class="ai-t"><?=$S['pend_ord']?> commande<?=$S['pend_ord']>1?'s':''?> PENDING</div><div class="ai-s">À traiter aujourd'hui</div></div>
          <button class="btn btn-p btn-sm">Voir →</button>
        </div>
        <?php endif;?>
        <?php if($S['banned']):?>
        <div class="ai ai-r" onclick="go('users','Utilisateurs','👥')">
          <div><div class="ai-t"><?=$S['banned']?> compte<?=$S['banned']>1?'s':''?> banni<?=$S['banned']>1?'s':''?></div><div class="ai-s">Utilisateurs suspendus</div></div>
          <button class="btn btn-d btn-sm">Voir →</button>
        </div>
        <?php endif;?>
        <?php if(!$urgent&&!$S['banned']):?>
        <div class="al al-s">✅ Aucune action urgente.</div>
        <?php endif;?>
      </div>
    </div>
  </div>

  <!-- ══════ UTILISATEURS ══════ -->
  <div class="panel <?=$ap==='users'?'active':''?>" id="p-users">
    <div class="tabs">
      <button class="tab active" onclick="stab(this,'tu-all')">Tous (<?=count($users)?>)</button>
      <button class="tab" onclick="stab(this,'tu-ban')">Bannis (<?=$S['banned']?>)</button>
    </div>
    <div class="tp active" id="tu-all">
      <form method="GET" class="sbr">
        <input type="hidden" name="panel" value="users">
        <input class="si" type="text" name="us" placeholder="🔍 Nom, email, téléphone..." value="<?=esc($_GET['us']??'')?>">
        <select class="si" name="ur" style="max-width:130px">
          <option value="">Tous rôles</option>
          <option value="CUSTOMER" <?=($_GET['ur']??'')==='CUSTOMER'?'selected':''?>>CUSTOMER</option>
          <option value="SELLER"   <?=($_GET['ur']??'')==='SELLER'  ?'selected':''?>>SELLER</option>
        </select>
        <button type="submit" class="btn btn-p btn-sm">Filtrer</button>
        <button type="button" class="btn btn-p btn-sm" onclick="om('m-broadcast')">📢 Broadcast</button>
      </form>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Utilisateur</th><th>Email</th><th>Téléphone</th><th>Rôle</th><th>Statut</th><th>Inscrit</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($users as $u):
          $init=strtoupper(substr($u['prenom']??'?',0,1).substr($u['name']??'?',0,1));
          $bn=$u['is_banned'];
          $bgc=['#3b82f6','#10b981','#f59e0b','#8b5cf6','#ef4444','#f97316'];
          $bg=$bgc[abs(crc32($u['id']))%count($bgc)];
          $fullname=trim(($u['prenom']??'').' '.($u['name']??''));
        ?>
        <tr data-id="<?=$u['id']?>">
          <td><div class="uc">
            <div style="width:29px;height:29px;border-radius:50%;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0"><?=$init?></div>
            <div><div class="un"><?=esc($fullname)?></div><div class="us2">#<?=substr($u['id'],0,8)?></div></div>
          </div></td>
          <td style="font-size:11px"><?=esc($u['email'])?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?=esc($u['telephone']??'—')?></td>
          <td><span class="b <?=$u['role']==='SELLER'?'bs':'ba'?>"><?=$u['role']?></span></td>
          <td><span class="b <?=$bn?'bb':'ba'?>"><?=$bn?'Banni':'Actif'?></span></td>
          <td style="font-size:10px;font-family:'DM Mono',monospace"><?=date('d M Y',strtotime($u['created_at']))?></td>
          <td><div class="bgrp">
            <button class="btn btn-g btn-sm" data-u='<?= json_encode($u, JSON_HEX_APOS|JSON_HEX_TAG) ?>' onclick='oUD(JSON.parse(this.dataset.u))'>👁</button>
            <?php if(!$bn):?>
            <button class="btn btn-d btn-sm" onclick="oBan('<?=$u['id']?>','<?=esc(addslashes($fullname))?>')">🚫</button>
            <?php else:?>
            <button class="btn btn-s btn-sm" onclick="oUnban('<?=$u['id']?>','<?=esc(addslashes($fullname))?>')">✅</button>
            <?php endif;?>
            <button class="btn btn-w btn-sm" onclick="oReset('<?=$u['id']?>','<?=esc(addslashes($fullname))?>')">🔑</button>
            <?php if($u['role']!=='ADMIN'):?>
            <button class="btn btn-del btn-sm" onclick="oDel('<?=$u['id']?>','<?=esc(addslashes($fullname))?>')">🗑️</button>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($users)):?><tr><td colspan="7"><div class="es"><div class="eico">👥</div><p>Aucun utilisateur</p></div></td></tr><?php endif;?>
        </tbody>
      </table></div></div>
    </div>
    <div class="tp" id="tu-ban">
      <div class="al al-w">⚠️ Comptes suspendus. Vous pouvez débloquer à tout moment.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Utilisateur</th><th>Email</th><th>Raison du ban</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($users as $u): if(!$u['is_banned']) continue;
          $fn=trim(($u['prenom']??'').' '.($u['name']??''));?>
        <tr>
          <td><?=esc($fn)?></td>
          <td style="font-size:11px"><?=esc($u['email'])?></td>
          <td style="font-size:11px;max-width:180px"><?=esc($u['ban_reason']??'—')?></td>
          <td><div class="bgrp">
            <button class="btn btn-s btn-sm" onclick="oUnban('<?=$u['id']?>','<?=esc(addslashes($fn))?>')">✅ Débloquer</button>
            <button class="btn btn-del btn-sm" onclick="oDel('<?=$u['id']?>','<?=esc(addslashes($fn))?>')">🗑️</button>
          </div></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
    </div>
  </div>

  <!-- ══════ VENDEURS ══════ -->
  <div class="panel <?=$ap==='sellers'?'active':''?>" id="p-sellers">
    <div class="tabs">
      <button class="tab active" onclick="stab(this,'ts-all')">Tous (<?=count($sellers)?>)</button>
      <button class="tab" onclick="stab(this,'ts-pend')">En attente (<?=count($pend)?>)</button>
      <button class="tab" onclick="stab(this,'ts-appr')">Approuvés (<?=count($appr)?>)</button>
      <button class="tab" onclick="stab(this,'ts-blkd')">Bloqués (<?=count($blkd)?>)</button>
    </div>
    <div class="tp active" id="ts-all">
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Boutique</th><th>Vendeur</th><th>Email</th><th>Statut</th><th>Produits</th><th>Balance</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($sellers as $s):
          $fn=trim(($s['prenom']??'').' '.($s['name']??''));
          $pc=$pcount($s['id']);$bal=$wbal($s['user_id']);
          $sb=$NICE[$s['status']]??'bg2';?>
        <tr data-id="<?=$s['id']?>">
          <td><strong style="color:var(--tx)"><?=esc($s['store_name'])?></strong></td>
          <td><?=esc($fn)?></td>
          <td style="font-size:11px"><?=esc($s['email'])?></td>
          <td><span class="b <?=$sb?>"><?=$s['status']?></span></td>
          <td><?=$pc?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?=H($bal)?></td>
          <td><div class="bgrp">
            <button class="btn btn-g btn-sm" data-s='<?= json_encode($s, JSON_HEX_APOS|JSON_HEX_TAG) ?>' onclick='oSD(JSON.parse(this.dataset.s))'>👁</button>
            <?php if($s['status']==='PENDING'):?>
            <button class="btn btn-s btn-sm" onclick="oApprove('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">✅</button>
            <button class="btn btn-d btn-sm" onclick="oReject('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">❌</button>
            <?php elseif($s['status']==='APPROVED'):?>
            <button class="btn btn-d btn-sm" onclick="oBlock('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">🚫</button>
            <?php elseif($s['status']==='BLOCKED'):?>
            <button class="btn btn-s btn-sm" onclick="oUnblock('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">✅ Débloquer</button>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($sellers)):?><tr><td colspan="7"><div class="es"><div class="eico">🏪</div><p>Aucun vendeur</p></div></td></tr><?php endif;?>
        </tbody>
      </table></div></div>
    </div>

    <div class="tp" id="ts-pend">
      <?php if(empty($pend)):?><div class="al al-s">✅ Aucune demande en attente.</div><?php endif;?>
      <?php foreach($pend as $s):
        $fn=trim(($s['prenom']??'').' '.($s['name']??''));?>
      <div class="card" style="margin-bottom:11px"><div class="cb">
        <div style="display:flex;align-items:flex-start;gap:12px;flex-wrap:wrap">
          <div style="width:42px;height:42px;border-radius:9px;background:linear-gradient(135deg,#f59e0b,#ef4444);display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700;color:#fff;flex-shrink:0">
            <?=strtoupper(substr($s['store_name'],0,2))?>
          </div>
          <div style="flex:1;min-width:200px">
            <div style="font-size:14px;font-weight:700;color:#fff"><?=esc($s['store_name'])?></div>
            <div style="font-size:11.5px;color:var(--tx3);margin-top:2px"><?=esc($fn)?> · <?=ts($s['created_at'])?></div>
            <div style="font-size:11px;color:var(--tx3)"><?=esc($s['email'])?> <?=$s['telephone']?'· '.esc($s['telephone']):''?></div>
            <div style="margin-top:6px;display:flex;flex-wrap:wrap;gap:4px">
              <span class="b <?=$s['doc_status']==='APPROVED'?'ba':'bp'?>">Doc: <?=$s['doc_status']?></span>
              <span class="b <?=$s['registration_fee_paid']?'ba':'bp'?>">Frais: <?=$s['registration_fee_paid']?'✅ Payé':'⏳ Attente'?></span>
              <?php if($s['business_video']):?><span class="b bs">📹 Vidéo: ✅</span><?php endif;?>
            </div>
          </div>
          <div class="bgrp">
            <button class="btn btn-g btn-sm" data-s='<?= json_encode($s, JSON_HEX_APOS|JSON_HEX_TAG) ?>' onclick='oSD(JSON.parse(this.dataset.s))'>📋 Voir</button>
            <button class="btn btn-s btn-sm" onclick="oApprove('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">✅ Approuver</button>
            <button class="btn btn-d btn-sm" onclick="oReject('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">❌ Rejeter</button>
          </div>
        </div>
        <?php if($s['description']):?>
        <div style="margin-top:8px;padding:8px;background:var(--s1);border-radius:6px;font-size:11.5px;color:var(--tx2)"><?=esc(mb_substr($s['description'],0,200))?>…</div>
        <?php endif;?>
        <?php if($s['rejection_reason']):?><div class="al al-e" style="margin-top:7px;font-size:11px">Dernier rejet: <?=esc($s['rejection_reason'])?></div><?php endif;?>
      </div></div>
      <?php endforeach;?>
    </div>

    <div class="tp" id="ts-appr">
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Boutique</th><th>Vendeur</th><th>Balance</th><th>Commission</th><th>Total vendu</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($appr as $s): $bal=$wbal($s['user_id']);?>
        <tr>
          <td><strong style="color:var(--tx)"><?=esc($s['store_name'])?></strong></td>
          <td><?=esc(trim(($s['prenom']??'').' '.($s['name']??'')))?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px;color:var(--gold2)"><?=H($bal)?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?=$s['commission_rate']?>%</td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?=number_format($s['total_sold']??0)?> ventes</td>
          <td><div class="bgrp">
            <button class="btn btn-g btn-sm" data-s='<?= json_encode($s, JSON_HEX_APOS|JSON_HEX_TAG) ?>' onclick='oSD(JSON.parse(this.dataset.s))'>👁</button>
            <button class="btn btn-d btn-sm" onclick="oBlock('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">🚫 Bloquer</button>
          </div></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
    </div>

    <div class="tp" id="ts-blkd">
      <?php if(empty($blkd)):?><div class="al al-s">✅ Aucun vendeur bloqué.</div><?php endif;?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Boutique</th><th>Vendeur</th><th>Raison</th><th>Bloqué le</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($blkd as $s):?>
        <tr>
          <td><?=esc($s['store_name'])?></td>
          <td><?=esc(trim(($s['prenom']??'').' '.($s['name']??'')))?></td>
          <td style="font-size:11px;max-width:180px"><?=esc($s['block_reason']??'—')?></td>
          <td style="font-size:10px;font-family:'DM Mono',monospace"><?=$s['blocked_at']?date('d M Y',strtotime($s['blocked_at'])):'—'?></td>
          <td><button class="btn btn-s btn-sm" onclick="oUnblock('<?=$s['id']?>','<?=esc(addslashes($s['store_name']))?>')">✅ Débloquer</button></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
    </div>
  </div>

  <!-- ══════ COMMANDES ══════ -->
  <div class="panel <?=$ap==='orders'?'active':''?>" id="p-orders">
    <form method="GET" class="sbr">
      <input type="hidden" name="panel" value="orders">
      <select class="si" name="os" style="max-width:160px" onchange="this.form.submit()">
        <option value="">Tous statuts</option>
        <?php foreach(['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'] as $st):?>
        <option value="<?=$st?>" <?=($_GET['os']??'')===$st?'selected':''?>><?=$st?></option>
        <?php endforeach;?>
      </select>
    </form>
    <div class="tw"><div class="tw-s"><table>
      <thead><tr><th>ID</th><th>Client</th><th>Montant</th><th>Paiement</th><th>Statut</th><th>Livraison</th><th>Date</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach($orders as $o):
        $fn=trim(($o['cp']??'').' '.($o['cn']??''));
        $stb=['PENDING'=>'bp','PROCESSING'=>'bs','SHIPPED'=>'bs','DELIVERED'=>'ba','CANCELLED'=>'bb'];
        $pstb=['PAID'=>'ba','FAILED'=>'bb','PENDING'=>'bp','REFUNDED'=>'bs'];
      ?>
      <tr data-id="<?=$o['id']?>">
        <td><span style="font-family:'DM Mono',monospace;color:var(--blue);font-size:10.5px"><?= htmlspecialchars($o['order_number'] ?? '#'.substr($o['id'],0,8)) ?></span></td>
        <td>
          <div class="uc">
            <div style="width:27px;height:27px;border-radius:50%;background:#3b82f6;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;color:#fff;flex-shrink:0"><?=strtoupper(substr($fn,0,2))?></div>
            <div><div class="un" style="font-size:11.5px"><?=esc($fn)?></div><div class="us2" style="font-size:9px"><?=esc($o['ce']??'')?></div></div>
          </div>
        </td>
        <td><strong style="color:var(--gold2);font-family:'DM Mono',monospace;font-size:11px"><?=H($o['total'])?></strong></td>
        <td><span class="b <?=$pstb[$o['payment_status']]??'bp'?>"><?=$o['payment_status']?></span></td>
        <td><span class="b <?=$stb[$o['status']]??'bp'?>"><?=$o['status']?></span></td>
        <td style="font-size:10px;font-family:'DM Mono',monospace;color:<?=$o['delivery_date']?'var(--green2)':'var(--tx4)'?>"><?=$o['delivery_date']?date('d M Y',strtotime($o['delivery_date'])):'—'?></td>
        <td style="font-size:10px;font-family:'DM Mono',monospace"><?=date('d M Y',strtotime($o['created_at']))?></td>
        <td><div class="bgrp">
          <button class="btn btn-g btn-sm" onclick='oOD(<?= htmlspecialchars(json_encode($o), ENT_QUOTES) ?>')>👁</button>
          <?php if(in_array($o['status'],['PENDING','PROCESSING','SHIPPED'])):?>
          <button class="btn btn-s btn-sm" onclick="oUO('<?=$o['id']?>','<?=$o['status']?>')">✏️</button>
          <?php endif;?>
        </div></td>
      </tr>
      <?php endforeach;?>
      <?php if(empty($orders)):?><tr><td colspan="8"><div class="es"><div class="eico">📦</div><p>Aucune commande</p></div></td></tr><?php endif;?>
      </tbody>
    </table></div></div>
  </div>

  <!-- ══════ GESTION COMMANDE ══════ -->
  <div class="panel <?=$ap==='gestion'?'active':''?>" id="p-gestion">

    <div style="margin-bottom:20px">
      <div style="font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff;margin-bottom:4px">⚙️ Gestion Commande</div>
      <div style="font-size:12px;color:var(--tx3)">Jere tout kòmand yo — suiv, prepare, livre, ak retou</div>
    </div>

    <!-- 4 SEKSYON KAT -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px">

      <!-- 1. Produit Commander -->
      <div style="background:var(--s1);border:1px solid var(--b1);border-radius:14px;overflow:hidden">
        <div style="padding:14px 16px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px;background:rgba(59,130,246,.05)">
          <div style="width:36px;height:36px;border-radius:9px;background:rgba(59,130,246,.18);display:flex;align-items:center;justify-content:center;font-size:17px">🛒</div>
          <div>
            <div style="font-family:'Syne',sans-serif;font-size:13.5px;font-weight:700;color:#fff">Produit Commandé</div>
            <div style="font-size:10px;color:var(--tx3);margin-top:1px">Kòmand ki fèk resevwa — PENDING</div>
          </div>
          <span class="b bp" style="margin-left:auto"><?=count(array_filter($orders,fn($o)=>$o['status']==='PENDING'))?> kòmand</span>
        </div>
        <div style="max-height:280px;overflow-y:auto">
          <?php $pendOrders=array_filter($orders,fn($o)=>$o['status']==='PENDING');?>
          <?php if(empty($pendOrders)):?>
          <div style="padding:20px;text-align:center;color:var(--tx3);font-size:12px">✅ Okenn kòmand PENDING</div>
          <?php else: foreach($pendOrders as $o):
            $fn=trim(($o['cp']??'').' '.($o['cn']??''));?>
          <div style="padding:10px 14px;border-bottom:1px solid rgba(26,40,64,.4);display:flex;align-items:center;gap:10px">
            <div style="flex:1;min-width:0">
              <div style="font-size:11.5px;font-weight:700;color:var(--blue);font-family:'DM Mono',monospace"><?=esc($o['order_number']??'#'.substr($o['id'],0,8))?></div>
              <div style="font-size:11px;color:var(--tx2);margin-top:1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=esc($fn)?></div>
              <div style="font-size:10px;color:var(--gold2);font-family:'DM Mono',monospace;margin-top:1px"><?=H($o['total'])?></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:4px">
              <button onclick='oOD(<?=json_encode(["id"=>$o["id"],"order_number"=>$o["order_number"]??null,"cn"=>$o["cn"],"cp"=>$o["cp"],"ce"=>$o["ce"],"total"=>$o["total"],"status"=>$o["status"],"payment_status"=>$o["payment_status"],"payment_method"=>$o["payment_method"]??null,"delivery_date"=>$o["delivery_date"]??null,"created_at"=>$o["created_at"]??null])?> )' class="btn btn-g btn-xs" style="font-size:9.5px">👁️ Detay</button>
              <button onclick="gcQuick('<?=$o['id']?>','PROCESSING')" class="btn btn-p btn-xs" style="font-size:9.5px">🔄 Prepare</button>
            </div>
          </div>
          <?php endforeach; endif;?>
        </div>
      </div>

      <!-- 2. Historique Livrezon -->
      <div style="background:var(--s1);border:1px solid var(--b1);border-radius:14px;overflow:hidden">
        <div style="padding:14px 16px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px;background:rgba(16,185,129,.05)">
          <div style="width:36px;height:36px;border-radius:9px;background:rgba(16,185,129,.18);display:flex;align-items:center;justify-content:center;font-size:17px">📋</div>
          <div>
            <div style="font-family:'Syne',sans-serif;font-size:13.5px;font-weight:700;color:#fff">Historique Livrezon</div>
            <div style="font-size:10px;color:var(--tx3);margin-top:1px">Kòmand ki deja livre — DELIVERED</div>
          </div>
          <span class="b ba" style="margin-left:auto"><?=count(array_filter($orders,fn($o)=>$o['status']==='DELIVERED'))?> livre</span>
        </div>
        <div style="max-height:280px;overflow-y:auto">
          <?php $delivOrders=array_filter($orders,fn($o)=>$o['status']==='DELIVERED');?>
          <?php if(empty($delivOrders)):?>
          <div style="padding:20px;text-align:center;color:var(--tx3);font-size:12px">Pa gen livrezon anko</div>
          <?php else: foreach($delivOrders as $o):
            $fn=trim(($o['cp']??'').' '.($o['cn']??''));?>
          <div style="padding:10px 14px;border-bottom:1px solid rgba(26,40,64,.4);display:flex;align-items:center;gap:10px">
            <div style="width:7px;height:7px;border-radius:50%;background:var(--green);flex-shrink:0;box-shadow:0 0 5px var(--green)"></div>
            <div style="flex:1;min-width:0">
              <div style="font-size:11.5px;font-weight:700;color:var(--blue);font-family:'DM Mono',monospace"><?=esc($o['order_number']??'#'.substr($o['id'],0,8))?></div>
              <div style="font-size:11px;color:var(--tx2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=esc($fn)?></div>
              <div style="font-size:10px;color:var(--tx3);font-family:'DM Mono',monospace"><?=$o['delivery_date']?date('d M Y',strtotime($o['delivery_date'])):date('d M Y',strtotime($o['updated_at']??$o['created_at']))?></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-end">
              <div style="font-size:10.5px;color:var(--gold2);font-family:'DM Mono',monospace;font-weight:700"><?=H($o['total'])?></div>
              <button onclick='oOD(<?=json_encode(["id"=>$o["id"],"order_number"=>$o["order_number"]??null,"cn"=>$o["cn"],"cp"=>$o["cp"],"ce"=>$o["ce"],"total"=>$o["total"],"status"=>$o["status"],"payment_status"=>$o["payment_status"],"payment_method"=>$o["payment_method"]??null,"delivery_date"=>$o["delivery_date"]??null,"created_at"=>$o["created_at"]??null])?> )' class="btn btn-g btn-xs" style="font-size:9px">👁️ Detay</button>
            </div>
          </div>
          <?php endforeach; endif;?>
        </div>
      </div>

      <!-- 3. En Préparation -->
      <div style="background:var(--s1);border:1px solid var(--b1);border-radius:14px;overflow:hidden">
        <div style="padding:14px 16px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px;background:rgba(245,158,11,.05)">
          <div style="width:36px;height:36px;border-radius:9px;background:rgba(245,158,11,.18);display:flex;align-items:center;justify-content:center;font-size:17px">📦</div>
          <div>
            <div style="font-family:'Syne',sans-serif;font-size:13.5px;font-weight:700;color:#fff">En Préparation</div>
            <div style="font-size:10px;color:var(--tx3);margin-top:1px">Kòmand ki ap prepare — PROCESSING</div>
          </div>
          <span class="b bs" style="margin-left:auto"><?=count(array_filter($orders,fn($o)=>$o['status']==='PROCESSING'))?> kòmand</span>
        </div>
        <div style="max-height:280px;overflow-y:auto">
          <?php $procOrders=array_filter($orders,fn($o)=>$o['status']==='PROCESSING');?>
          <?php if(empty($procOrders)):?>
          <div style="padding:20px;text-align:center;color:var(--tx3);font-size:12px">Pa gen kòmand ap prepare</div>
          <?php else: foreach($procOrders as $o):
            $fn=trim(($o['cp']??'').' '.($o['cn']??''));?>
          <div style="padding:10px 14px;border-bottom:1px solid rgba(26,40,64,.4);display:flex;align-items:center;gap:10px">
            <div style="flex:1;min-width:0">
              <div style="font-size:11.5px;font-weight:700;color:var(--blue);font-family:'DM Mono',monospace"><?=esc($o['order_number']??'#'.substr($o['id'],0,8))?></div>
              <div style="font-size:11px;color:var(--tx2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=esc($fn)?></div>
              <div style="font-size:10px;color:var(--gold2);font-family:'DM Mono',monospace"><?=H($o['total'])?></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:4px">
              <button onclick='oOD(<?=json_encode(["id"=>$o["id"],"order_number"=>$o["order_number"]??null,"cn"=>$o["cn"],"cp"=>$o["cp"],"ce"=>$o["ce"],"total"=>$o["total"],"status"=>$o["status"],"payment_status"=>$o["payment_status"],"payment_method"=>$o["payment_method"]??null,"delivery_date"=>$o["delivery_date"]??null,"created_at"=>$o["created_at"]??null])?> )' class="btn btn-g btn-xs" style="font-size:9.5px">👁️ Detay</button>
              <button onclick="gcQuick('<?=$o['id']?>','DELIVERED')" class="btn btn-s btn-xs" style="font-size:9.5px">🚚 Livre</button>
            </div>
          </div>
          <?php endforeach; endif;?>
        </div>
      </div>

      <!-- 4. Produit Retour -->
      <div style="background:var(--s1);border:1px solid var(--b1);border-radius:14px;overflow:hidden">
        <div style="padding:14px 16px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px;background:rgba(239,68,68,.05)">
          <div style="width:36px;height:36px;border-radius:9px;background:rgba(239,68,68,.18);display:flex;align-items:center;justify-content:center;font-size:17px">🔙</div>
          <div>
            <div style="font-family:'Syne',sans-serif;font-size:13.5px;font-weight:700;color:#fff">Produit Retour</div>
            <div style="font-size:10px;color:var(--tx3);margin-top:1px">Kòmand anile / retounen — CANCELLED</div>
          </div>
          <span class="b bb" style="margin-left:auto"><?=count(array_filter($orders,fn($o)=>$o['status']==='CANCELLED'))?> retou</span>
        </div>
        <div style="max-height:280px;overflow-y:auto">
          <?php $cancOrders=array_filter($orders,fn($o)=>$o['status']==='CANCELLED');?>
          <?php if(empty($cancOrders)):?>
          <div style="padding:20px;text-align:center;color:var(--tx3);font-size:12px">✅ Pa gen retou</div>
          <?php else: foreach($cancOrders as $o):
            $fn=trim(($o['cp']??'').' '.($o['cn']??''));?>
          <div style="padding:10px 14px;border-bottom:1px solid rgba(26,40,64,.4);display:flex;align-items:center;gap:10px">
            <div style="width:7px;height:7px;border-radius:50%;background:var(--red);flex-shrink:0"></div>
            <div style="flex:1;min-width:0">
              <div style="font-size:11.5px;font-weight:700;color:var(--blue);font-family:'DM Mono',monospace"><?=esc($o['order_number']??'#'.substr($o['id'],0,8))?></div>
              <div style="font-size:11px;color:var(--tx2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=esc($fn)?></div>
              <div style="font-size:10px;color:var(--gold2);font-family:'DM Mono',monospace"><?=H($o['total'])?></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-end">
              <button onclick='oOD(<?=json_encode(["id"=>$o["id"],"order_number"=>$o["order_number"]??null,"cn"=>$o["cn"],"cp"=>$o["cp"],"ce"=>$o["ce"],"total"=>$o["total"],"status"=>$o["status"],"payment_status"=>$o["payment_status"],"payment_method"=>$o["payment_method"]??null,"delivery_date"=>$o["delivery_date"]??null,"created_at"=>$o["created_at"]??null])?> )' class="btn btn-g btn-xs" style="font-size:9px">👁️ Detay</button>
              <button onclick="gcQuick('<?=$o['id']?>','PENDING')" class="btn btn-w btn-xs" style="font-size:9.5px">↩ Restore</button>
            </div>
          </div>
          <?php endforeach; endif;?>
        </div>
      </div>

    </div><!-- /4 cards grid -->

    <!-- Tablo seleksyon ak efasman -->
    <div style="background:var(--s1);border:1px solid var(--b1);border-radius:14px;padding:16px">
      <div style="font-family:'Syne',sans-serif;font-size:13px;font-weight:700;color:#fff;margin-bottom:12px">🗑️ Netwaye Kòmand — Seleksyone pou Efase</div>

      <!-- Barre aksyon seleksyon -->
      <div id="gc-sel-bar" style="display:none;margin-bottom:10px;padding:9px 12px;background:rgba(239,68,68,.07);border:1px solid rgba(239,68,68,.2);border-radius:8px;align-items:center;gap:10px;flex-wrap:wrap">
        <span id="gc-sel-count" style="font-size:12px;color:var(--red2);font-weight:600">0 kòmand seleksyone</span>
        <button class="btn btn-del btn-sm" onclick="gcDeleteSelected()">🗑️ Efase seleksyone yo</button>
        <button class="btn btn-g btn-sm" onclick="gcClearSel()">✕ Anile seleksyon</button>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;align-items:center">
        <label style="display:flex;align-items:center;gap:5px;cursor:pointer;font-size:11.5px;color:var(--tx2)">
          <input type="checkbox" id="gc-chk-all" onchange="gcToggleAll(this.checked)" style="cursor:pointer;width:14px;height:14px;accent-color:var(--blue)"> Tout seleksyone
        </label>
        <input class="si" type="text" id="gc-search" placeholder="Nimewo kòmand..." style="max-width:200px" oninput="gcFilter(this.value)">
        <button class="btn btn-xs" onclick="gcFilterStatus('PENDING')"    style="background:rgba(245,158,11,.12);border-color:rgba(245,158,11,.3);color:#fbbf24">⏳ Pending</button>
        <button class="btn btn-xs" onclick="gcFilterStatus('PROCESSING')" style="background:rgba(59,130,246,.12);border-color:rgba(59,130,246,.3);color:#60a5fa">🔄 Processing</button>
        <button class="btn btn-xs" onclick="gcFilterStatus('DELIVERED')"  style="background:rgba(16,185,129,.12);border-color:rgba(16,185,129,.3);color:#34d399">✅ Delivered</button>
        <button class="btn btn-xs" onclick="gcFilterStatus('CANCELLED')"  style="background:rgba(239,68,68,.12);border-color:rgba(239,68,68,.3);color:#f87171">❌ Cancelled</button>
        <button class="btn btn-xs btn-g" onclick="gcFilter('');gcFilterStatus('')">✕ Filtre</button>
      </div>
      <div style="font-size:10.5px;color:var(--tx3);margin-bottom:10px;padding:7px 10px;background:rgba(245,158,11,.06);border:1px solid rgba(245,158,11,.15);border-radius:6px">
        ⚠️ Sèlman kòmand <strong style="color:#fbbf24">DELIVERED</strong> ak <strong style="color:#f87171">CANCELLED</strong> ka seleksyone pou efase.
      </div>

      <div style="overflow-x:auto">
        <table style="min-width:520px;width:100%;border-collapse:collapse" id="gc-table">
          <thead><tr>
            <th style="padding:7px 10px;width:32px;border-bottom:1px solid var(--b1)"></th>
            <th style="padding:7px 10px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;text-align:left;border-bottom:1px solid var(--b1)">Kòmand</th>
            <th style="padding:7px 10px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;text-align:left;border-bottom:1px solid var(--b1)">Kliyan</th>
            <th style="padding:7px 10px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;text-align:left;border-bottom:1px solid var(--b1)">Montan</th>
            <th style="padding:7px 10px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;text-align:left;border-bottom:1px solid var(--b1)">Estatè</th>
            <th style="padding:7px 10px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;text-align:left;border-bottom:1px solid var(--b1)">Aksyon Rapid</th>
          </tr></thead>
          <tbody id="gc-tbody">
          <?php foreach($orders as $o):
            $fn=trim(($o['cp']??'').' '.($o['cn']??''));
            $stb=['PENDING'=>'bp','PROCESSING'=>'bs','SHIPPED'=>'bs','DELIVERED'=>'ba','CANCELLED'=>'bb'];
            $stlbl=['PENDING'=>'⏳ Pending','PROCESSING'=>'🔄 Processing','SHIPPED'=>'🚚 Shipped','DELIVERED'=>'✅ Delivered','CANCELLED'=>'❌ Cancelled'];
            $canDelete = in_array($o['status'], ['DELIVERED','CANCELLED']);
          ?>
          <tr class="gc-row" data-id="<?=$o['id']?>" data-num="<?=esc(strtolower($o['order_number']??substr($o['id'],0,8)))?>" data-status="<?=$o['status']?>" style="border-bottom:1px solid rgba(26,40,64,.4)">
            <td style="padding:9px 10px">
              <?php if($canDelete):?>
              <input type="checkbox" class="gc-chk" data-id="<?=$o['id']?>" onchange="gcOnChk()" style="cursor:pointer;width:14px;height:14px;accent-color:var(--red)">
              <?php else:?>
              <div title="Sèlman DELIVERED/CANCELLED" style="width:14px;height:14px;border:1px solid var(--b2);border-radius:3px;opacity:.25;cursor:not-allowed"></div>
              <?php endif;?>
            </td>
            <td style="padding:9px 10px;font-family:'DM Mono',monospace;font-size:11px;color:var(--blue)"><?=esc($o['order_number']??'#'.substr($o['id'],0,8))?></td>
            <td style="padding:9px 10px;font-size:11.5px;color:var(--tx2)"><?=esc($fn)?></td>
            <td style="padding:9px 10px;font-family:'DM Mono',monospace;font-size:11px;color:var(--gold2);font-weight:700"><?=H($o['total'])?></td>
            <td style="padding:9px 10px"><span class="b <?=$stb[$o['status']]??'bp'?>"><?=$stlbl[$o['status']]??$o['status']?></span></td>
            <td style="padding:9px 10px">
              <div class="bgrp">
                <button onclick='oOD(<?=json_encode(["id"=>$o["id"],"order_number"=>$o["order_number"]??null,"cn"=>$o["cn"],"cp"=>$o["cp"],"ce"=>$o["ce"],"total"=>$o["total"],"status"=>$o["status"],"payment_status"=>$o["payment_status"],"payment_method"=>$o["payment_method"]??null,"delivery_date"=>$o["delivery_date"]??null,"created_at"=>$o["created_at"]??null])?> )' class="btn btn-g btn-xs">👁️ Wè</button>
                <?php if($o['status']!=='PROCESSING'):?><button onclick="gcQuick('<?=$o['id']?>','PROCESSING')" class="btn btn-p btn-xs">🔄 Prepare</button><?php endif;?>
                <?php if($o['status']!=='DELIVERED'):?><button onclick="gcQuick('<?=$o['id']?>','DELIVERED')" class="btn btn-s btn-xs">🚚 Livre</button><?php endif;?>
                <?php if($o['status']!=='CANCELLED'):?><button onclick="gcQuick('<?=$o['id']?>','CANCELLED')" class="btn btn-del btn-xs">🔙 Retou</button><?php endif;?>
              </div>
            </td>
          </tr>
          <?php endforeach;?>
          </tbody>
        </table>
      </div>
    </div><!-- /tablo -->

  </div><!-- /p-gestion -->

  <!-- ══════ PRODUITS ══════ -->
  <div class="panel <?=$ap==='products'?'active':''?>" id="p-products">

    <!-- Barre rechèch + filtre -->
    <div class="sbr" style="margin-bottom:14px">
      <input class="si" type="text" id="prod-search" placeholder="🔍 Chèche pwodui oswa vandè..." oninput="filterProds(this.value)" style="max-width:320px">
      <span style="font-size:11px;color:var(--tx3);margin-left:4px"><?= count($products) ?> pwodui · <?= count($productsBySeller) ?> vandè</span>
    </div>

    <?php if(empty($productsBySeller)): ?>
    <div class="es"><div class="eico">🛒</div><p>Aucun produit</p></div>
    <?php else: ?>

    <!-- ── VENDOR CARDS ── -->
    <div id="prod-container">
    <?php foreach($productsBySeller as $storeName => $group):
      $prods = $group['products'];
      $sellerId = $group['seller_id'];
      $totalStock = array_sum(array_column($prods,'stock'));
      $blocked = count(array_filter($prods, fn($p)=>$p['admin_blocked']));
      $totalRevenue = array_sum(array_map(fn($p)=>$p['price'], $prods));
      $storeInit = strtoupper(mb_substr($storeName,0,2));
      $storeColor = ['#3b82f6','#10b981','#f59e0b','#8b5cf6','#ef4444','#f97316'][abs(crc32($storeName))%6];
    ?>
    <div class="seller-block" data-store="<?=esc(strtolower($storeName))?>" style="margin-bottom:18px;background:var(--s1);border:1px solid var(--b1);border-radius:14px;overflow:hidden">

      <!-- ── Header vandè ── -->
      <div onclick="toggleStore('sb-<?=md5($storeName)?>')"
           style="display:flex;align-items:center;gap:13px;padding:13px 16px;cursor:pointer;background:rgba(255,255,255,.02);transition:background .15s;user-select:none"
           onmouseover="this.style.background='rgba(59,130,246,.04)'"
           onmouseout="this.style.background='rgba(255,255,255,.02)'">
        <!-- Avatar -->
        <div style="width:42px;height:42px;border-radius:10px;background:<?=$storeColor?>;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:800;color:#fff;flex-shrink:0;letter-spacing:-1px">
          <?=$storeInit?>
        </div>
        <!-- Info -->
        <div style="flex:1;min-width:0">
          <div style="font-size:13.5px;font-weight:800;color:#fff;display:flex;align-items:center;gap:8px">
            <?=esc($storeName)?>
            <?php if($blocked>0):?>
            <span class="b bb" style="font-size:9px">🚫 <?=$blocked?> bloke</span>
            <?php endif;?>
          </div>
          <div style="display:flex;gap:10px;margin-top:3px;flex-wrap:wrap">
            <span style="font-size:10.5px;color:var(--tx3)">📦 <strong style="color:var(--tx2)"><?=count($prods)?></strong> pwodui</span>
            <span style="font-size:10.5px;color:var(--tx3)">📊 Stock: <strong style="color:var(--tx2)"><?=number_format($totalStock)?></strong></span>
            <span style="font-size:10.5px;color:var(--gold2)">💰 Valè: <strong><?=H($totalRevenue)?></strong></span>
          </div>
        </div>
        <!-- Toggle arrow -->
        <div id="arr-<?=md5($storeName)?>" style="color:var(--tx3);font-size:14px;transition:transform .2s;transform:rotate(0deg)">▼</div>
      </div>

      <!-- ── Pwodui list (collapsible) ── -->
      <div id="sb-<?=md5($storeName)?>" style="display:block">
        <div style="overflow-x:auto">
        <table style="min-width:600px" class="sd-table">
          <thead style="background:rgba(0,0,0,.15)">
            <tr>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Pwodui</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Kategori</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Pri</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Stock</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Estatè</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Vues</th>
              <th style="padding:8px 14px;font-size:9px;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px">Aksyon</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($prods as $p):
            $imgs=json_decode($p['images']??'[]',true);
            if(!is_array($imgs))$imgs=[];
            $img=$imgs[0]??null;
            // Fix image URL
            if($img && !str_starts_with($img,'http')) $img = rtrim(SITE_URL,'/').'/uploads/'.$img;
            $blk=$p['admin_blocked'];
          ?>
          <tr class="prod-row" data-title="<?=esc(strtolower($p['title']))?>" style="border-bottom:1px solid rgba(26,40,64,.4)">
            <td style="padding:10px 14px">
              <div style="display:flex;align-items:center;gap:10px">
                <?php if($img):?>
                <img src="<?=esc($img)?>" style="width:44px;height:44px;border-radius:8px;object-fit:cover;flex-shrink:0;border:1px solid var(--b2)" onerror="this.style.display='none'">
                <?php else:?>
                <div style="width:44px;height:44px;border-radius:8px;background:var(--s2);display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;border:1px solid var(--b2)">🛒</div>
                <?php endif;?>
                <div>
                  <div style="font-size:12px;font-weight:700;color:var(--tx);line-height:1.3"><?=esc(mb_substr($p['title'],0,36))?></div>
                  <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace"><?=substr($p['id'],0,8)?></div>
                </div>
              </div>
            </td>
            <td style="padding:10px 14px;font-size:11px;color:var(--tx2)"><?=esc($p['cat']??'—')?></td>
            <td style="padding:10px 14px;font-family:'DM Mono',monospace;font-size:11.5px;color:var(--gold2);font-weight:700"><?=H($p['price'])?></td>
            <td style="padding:10px 14px;font-family:'DM Mono',monospace;font-size:11.5px;color:<?=$p['stock']===0?'var(--red)':($p['stock']<=5?'var(--gold)':'var(--green)')?>">
              <?=$p['stock']?>
            </td>
            <td style="padding:10px 14px">
              <?php if($blk):?><span class="b bb">Bloke</span>
              <?php elseif(!$p['is_active']):?><span class="b bg2">Inaktif</span>
              <?php else:?><span class="b ba">Aktif</span><?php endif;?>
            </td>
            <td style="padding:10px 14px;font-family:'DM Mono',monospace;font-size:10.5px;color:var(--tx3)"><?=number_format($p['views'])?></td>
            <td style="padding:10px 14px">
              <div class="bgrp">
                <?php if(!$blk):?>
                <button class="btn btn-del btn-sm" onclick="oBlockProd('<?=$p['id']?>','<?=esc(addslashes(mb_substr($p['title'],0,40)))?>')">🚫 Bloke</button>
                <?php else:?>
                <button class="btn btn-s btn-sm" onclick="sf({action:'unblock_product',product_id:'<?=$p['id']?>',panel:'products'})">✅ Debloke</button>
                <?php endif;?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    </div><!-- /prod-container -->
    <?php endif; ?>

    <script>
    function toggleStore(id){
      const el=document.getElementById(id);
      const arrId=id.replace('sb-','arr-');
      const arr=document.getElementById(arrId);
      if(el.style.display==='none'){el.style.display='block';if(arr)arr.style.transform='rotate(0deg)';}
      else{el.style.display='none';if(arr)arr.style.transform='rotate(-90deg)';}
    }
    function filterProds(q){
      q=q.toLowerCase().trim();
      document.querySelectorAll('.seller-block').forEach(blk=>{
        const store=blk.dataset.store||'';
        const rows=blk.querySelectorAll('.prod-row');
        let vis=0;
        rows.forEach(r=>{
          const t=r.dataset.title||'';
          const show=!q||t.includes(q)||store.includes(q);
          r.style.display=show?'':'none';
          if(show)vis++;
        });
        // Montre blok vandè a sèlman si gen yon ranje vizib oswa si rechèch vide
        blk.style.display=(vis>0||!q)?'':'none';
        // Ouvri otomatikman si rechèch aktif
        if(q&&vis>0){
          const sb=blk.querySelector('[id^="sb-"]');
          if(sb)sb.style.display='block';
        }
      });
    }
    </script>
  </div>

  <!-- ══════ ALÈT STOCK ══════ -->
  <div class="panel <?=$ap==='stock'?'active':''?>" id="p-stock">

    <!-- Header + kontrol -->
    <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:18px">
      <div>
        <div style="font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff;margin-bottom:4px">📉 Alèt Stock</div>
        <div style="font-size:12px;color:var(--tx3)">Pwodui ki bezwen reyalizasyon stòk — notifye vandè dirèkteman</div>
      </div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <!-- Chanje sèy -->
        <form method="GET" style="display:flex;align-items:center;gap:6px">
          <input type="hidden" name="panel" value="stock">
          <label style="font-size:11px;color:var(--tx3)">Sèy stock:</label>
          <select class="si" name="sth" style="width:70px;padding:5px 7px" onchange="this.form.submit()">
            <?php foreach([3,5,10,15,20] as $t):?>
            <option value="<?=$t?>" <?=$stockThreshold==$t?'selected':''?>><?=$t?></option>
            <?php endforeach;?>
          </select>
        </form>
        <!-- Notifye tout -->
        <form method="POST">
          <input type="hidden" name="action" value="notify_all_low_stock">
          <input type="hidden" name="panel" value="stock">
          <input type="hidden" name="threshold" value="<?=$stockThreshold?>">
          <button type="submit" class="btn btn-d btn-sm" <?=empty($stockAlerts)?'disabled':''?>>
            📢 Notifye Tout Vandè (<?=count($stockAlerts)?>)
          </button>
        </form>
      </div>
    </div>

    <!-- 3 kat rezime -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px">
      <div class="kard kr" style="cursor:pointer" onclick="stab2('st-out')">
        <div class="ki">🚨</div>
        <div class="kv"><?=count($outOfStock)?></div>
        <div class="kl">Pwodui San Stock (0)</div>
      </div>
      <div class="kard ko" style="cursor:pointer" onclick="stab2('st-low')">
        <div class="ki">⚠️</div>
        <div class="kv"><?=count($lowStock)?></div>
        <div class="kl">Stock Ba (1–<?=$stockThreshold?>)</div>
      </div>
      <div class="kard kg">
        <div class="ki">📦</div>
        <div class="kv"><?=$S['products']?></div>
        <div class="kl">Pwodui Aktif Total</div>
      </div>
    </div>

    <!-- Tabs -->
    <div class="tabs" id="stock-tabs">
      <button class="tab active" id="st-out-tab" onclick="stab2('st-out')">🚨 San Stock (<?=count($outOfStock)?>)</button>
      <button class="tab" id="st-low-tab" onclick="stab2('st-low')">⚠️ Stock Ba (<?=count($lowStock)?>)</button>
      <button class="tab" id="st-all-tab" onclick="stab2('st-all')">📋 Tout (<?=count($stockAlerts)?>)</button>
    </div>

    <!-- ── Tab: San Stock ── -->
    <div id="st-out" class="tp active">
      <?php if(empty($outOfStock)):?>
      <div class="al al-s">✅ Okenn pwodui ki pa gen stock.</div>
      <?php else:?>
      <div class="al al-e" style="margin-bottom:12px">🚨 <?=count($outOfStock)?> pwodui pa gen stock — kliyan pa ka kòmande yo.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Vandè</th><th>Pri</th><th>Stock</th><th>Kategori</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($outOfStock as $p):
          $imgs=json_decode($p['images']??'[]',true);
          if(!is_array($imgs))$imgs=[];
          $img=$imgs[0]??null;
          if($img&&!str_starts_with($img,'http'))$img=rtrim(SITE_URL,'/').'/uploads/'.$img;
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:9px">
              <?php if($img):?>
              <img src="<?=esc($img)?>" style="width:38px;height:38px;border-radius:7px;object-fit:cover;border:1px solid var(--b2)" onerror="this.style.display='none'">
              <?php else:?>
              <div style="width:38px;height:38px;border-radius:7px;background:var(--s2);display:flex;align-items:center;justify-content:center;font-size:16px;border:1px solid var(--b2)">🛒</div>
              <?php endif;?>
              <div>
                <div style="font-size:12px;font-weight:600;color:var(--tx)"><?=esc(mb_substr($p['title'],0,35))?></div>
                <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace">#<?=substr($p['id'],0,8)?></div>
              </div>
            </div>
          </td>
          <td style="font-size:11.5px;color:var(--tx2)"><?=esc($p['store_name'])?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px;color:var(--gold2)"><?=H($p['price'])?></td>
          <td><span class="b bb" style="font-size:12px;padding:3px 9px">0</span></td>
          <td style="font-size:11px;color:var(--tx3)"><?=esc($p['cat']??'—')?></td>
          <td>
            <div class="bgrp">
              <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="notify_low_stock">
                <input type="hidden" name="product_id" value="<?=$p['id']?>">
                <input type="hidden" name="panel" value="stock">
                <button type="submit" class="btn btn-d btn-sm">🔔 Notifye Vandè</button>
              </form>
              <button class="btn btn-del btn-sm" onclick="oBlockProd('<?=$p['id']?>','<?=esc(addslashes(mb_substr($p['title'],0,40)))?>')">🚫 Bloke</button>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ── Tab: Stock Ba ── -->
    <div id="st-low" class="tp">
      <?php if(empty($lowStock)):?>
      <div class="al al-s">✅ Okenn pwodui ak stock ba.</div>
      <?php else:?>
      <div class="al al-w" style="margin-bottom:12px">⚠️ <?=count($lowStock)?> pwodui gen stock ba (≤<?=$stockThreshold?>). Rekòmande reyalize anvan yo fini.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Vandè</th><th>Pri</th><th>Stock</th><th>Kategori</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($lowStock as $p):
          $imgs=json_decode($p['images']??'[]',true);
          if(!is_array($imgs))$imgs=[];
          $img=$imgs[0]??null;
          if($img&&!str_starts_with($img,'http'))$img=rtrim(SITE_URL,'/').'/uploads/'.$img;
          $stkcol=$p['stock']<=2?'var(--red2)':($p['stock']<=5?'var(--gold2)':'var(--green2)');
          $stkbg=$p['stock']<=2?'bb':($p['stock']<=5?'bp':'ba');
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:9px">
              <?php if($img):?>
              <img src="<?=esc($img)?>" style="width:38px;height:38px;border-radius:7px;object-fit:cover;border:1px solid var(--b2)" onerror="this.style.display='none'">
              <?php else:?>
              <div style="width:38px;height:38px;border-radius:7px;background:var(--s2);display:flex;align-items:center;justify-content:center;font-size:16px;border:1px solid var(--b2)">🛒</div>
              <?php endif;?>
              <div>
                <div style="font-size:12px;font-weight:600;color:var(--tx)"><?=esc(mb_substr($p['title'],0,35))?></div>
                <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace">#<?=substr($p['id'],0,8)?></div>
              </div>
            </div>
          </td>
          <td style="font-size:11.5px;color:var(--tx2)"><?=esc($p['store_name'])?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px;color:var(--gold2)"><?=H($p['price'])?></td>
          <td>
            <span class="b <?=$stkbg?>" style="font-size:12px;padding:3px 9px"><?=$p['stock']?></span>
          </td>
          <td style="font-size:11px;color:var(--tx3)"><?=esc($p['cat']??'—')?></td>
          <td>
            <div class="bgrp">
              <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="notify_low_stock">
                <input type="hidden" name="product_id" value="<?=$p['id']?>">
                <input type="hidden" name="panel" value="stock">
                <button type="submit" class="btn btn-w btn-sm">🔔 Notifye Vandè</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ── Tab: Tout ── -->
    <div id="st-all" class="tp">
      <?php if(empty($stockAlerts)):?>
      <div class="al al-s">✅ Okenn pwodui ki bezwen atansyon.</div>
      <?php else:?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Vandè</th><th>Pri</th><th>Stock</th><th>Nivo</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($stockAlerts as $p):
          $imgs=json_decode($p['images']??'[]',true);
          if(!is_array($imgs))$imgs=[];
          $img=$imgs[0]??null;
          if($img&&!str_starts_with($img,'http'))$img=rtrim(SITE_URL,'/').'/uploads/'.$img;
          if($p['stock']==0){$nivo='🚨 San Stock';$nb='bb';}
          elseif($p['stock']<=2){$nivo='🔴 Kritik';$nb='bb';}
          elseif($p['stock']<=5){$nivo='⚠️ Ba';$nb='bp';}
          else{$nivo='📉 Sèy';$nb='bg2';}
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:9px">
              <?php if($img):?>
              <img src="<?=esc($img)?>" style="width:38px;height:38px;border-radius:7px;object-fit:cover;border:1px solid var(--b2)" onerror="this.style.display='none'">
              <?php else:?>
              <div style="width:38px;height:38px;border-radius:7px;background:var(--s2);display:flex;align-items:center;justify-content:center;font-size:16px;border:1px solid var(--b2)">🛒</div>
              <?php endif;?>
              <div>
                <div style="font-size:12px;font-weight:600;color:var(--tx)"><?=esc(mb_substr($p['title'],0,35))?></div>
                <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace">#<?=substr($p['id'],0,8)?></div>
              </div>
            </div>
          </td>
          <td style="font-size:11.5px;color:var(--tx2)"><?=esc($p['store_name'])?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px;color:var(--gold2)"><?=H($p['price'])?></td>
          <td style="font-family:'DM Mono',monospace;font-size:13px;font-weight:700;color:<?=$p['stock']==0?'var(--red)':($p['stock']<=2?'var(--red2)':($p['stock']<=5?'var(--gold)':'var(--tx2)'))?>"><?=$p['stock']?></td>
          <td><span class="b <?=$nb?>"><?=$nivo?></span></td>
          <td>
            <form method="POST" style="display:inline">
              <input type="hidden" name="action" value="notify_low_stock">
              <input type="hidden" name="product_id" value="<?=$p['id']?>">
              <input type="hidden" name="panel" value="stock">
              <button type="submit" class="btn btn-g btn-sm">🔔 Notifye</button>
            </form>
          </td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

  </div><!-- /p-stock -->

  <!-- ══════ RETRAITS ══════ -->
  <div class="panel <?=$ap==='withdrawals'?'active':''?>" id="p-withdrawals">
    <div class="al al-i">💰 Vérifiez le moyen de paiement avant d'approuver. Le vendeur est notifié automatiquement.</div>
    <?php if(empty($withdrawals)):?><div class="al al-s">✅ Aucune demande de retrait.</div><?php endif;?>
    <?php foreach($withdrawals as $w):
      $sb=['PENDING'=>'bp','APPROVED'=>'ba','PROCESSING'=>'bs','COMPLETED'=>'ba','REJECTED'=>'bb'][$w['status']]??'bg2';?>
    <div class="wcard">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:8px">
        <div>
          <div style="font-size:13.5px;font-weight:700;color:#fff"><?=esc($w['store_name'])?></div>
          <div style="font-size:11px;color:var(--tx3);margin-top:1px"><?=esc($w['sn'])?> · <?=esc($w['se'])?></div>
          <div style="margin-top:6px;display:flex;gap:9px;align-items:center;flex-wrap:wrap">
            <div style="font-family:'DM Mono',monospace;font-size:17px;font-weight:700;color:var(--gold2)"><?=number_format($w['amount'],2)?> <?=$w['currency']?></div>
            <div style="font-size:10.5px;color:var(--tx3)">Frais 3%: -<?=number_format($w['fee'],2)?> → Net: <strong style="color:var(--green2)"><?=number_format($w['net_amount'],2)?> <?=$w['currency']?></strong></div>
          </div>
          <div style="margin-top:4px;font-size:11.5px;color:var(--blue)">📲 <?=esc($w['pt']??'—')?>: <strong><?=esc($w['pn']??'—')?></strong></div>
        </div>
        <div style="text-align:right">
          <span class="b <?=$sb?>"><?=$w['status']?></span>
          <div style="font-size:9px;color:var(--tx3);margin-top:3px;font-family:'DM Mono',monospace"><?=ts($w['created_at'])?></div>
        </div>
      </div>
      <?php if($w['status']==='PENDING'):?>
      <div style="display:flex;gap:7px;margin-top:11px;flex-wrap:wrap">
        <button class="btn btn-s" onclick="sf({action:'approve_withdrawal',withdrawal_id:'<?=$w['id']?>',panel:'withdrawals'})">✅ Approuver le retrait</button>
        <button class="btn btn-del" onclick="oRejectW('<?=$w['id']?>','<?=esc(addslashes($w['store_name']))?>')">❌ Rejeter</button>
      </div>
      <?php elseif($w['admin_note']):?>
      <div style="margin-top:7px;padding:7px;background:rgba(239,68,68,.07);border-radius:6px;font-size:11px;color:var(--red2)">Note: <?=esc($w['admin_note'])?></div>
      <?php endif;?>
      <?php if($w['status']!=='PENDING' && !empty(trim($w['processed_by_name']??''))):?>
      <div style="margin-top:6px;font-size:10.5px;color:var(--tx3)">👤 Trete pa: <strong style="color:var(--tx2)"><?=esc(trim($w['processed_by_name']))?></strong></div>
      <?php endif;?>
    </div>
    <?php endforeach;?>
  </div>

  </div>

  <!-- ══════ JESYON LIVREZON ══════ -->
  <div class="panel <?=$ap==='shipping'?'active':''?>" id="p-shipping">

    <!-- Header -->
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px">
      <div>
        <div style="font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff">🚚 Jesyon Livrezon</div>
        <div style="font-size:12px;color:var(--tx3);margin-top:2px"><?= count($shippingZones) ?> zòn defini • Tarif pa depatman &amp; vil</div>
      </div>
      <button class="btn btn-p" onclick="om('m-add-zone')" style="font-size:12px">＋ Ajoute Zòn</button>
    </div>

    <!-- Rezime rapid -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px">
      <div class="kard kb">
        <div class="ki">🗺️</div>
        <div class="kv"><?= count($shippingZones) ?></div>
        <div class="kl">Total Zòn</div>
      </div>
      <div class="kard kg">
        <div class="ki">✅</div>
        <div class="kv"><?= count(array_filter($shippingZones, fn($z)=>$z['is_active'])) ?></div>
        <div class="kl">Aktif</div>
      </div>
      <div class="kard kr">
        <div class="ki">⏸</div>
        <div class="kv"><?= count(array_filter($shippingZones, fn($z)=>!$z['is_active'])) ?></div>
        <div class="kl">Dezaktive</div>
      </div>
    </div>

    <!-- Tablo zòn yo -->
    <div class="kard" style="padding:0;overflow:hidden">
      <div style="overflow-x:auto">
      <table style="width:100%;min-width:560px;border-collapse:collapse;font-size:12.5px">
        <thead>
          <tr style="background:var(--s2);border-bottom:1px solid var(--b2)">
            <th style="padding:10px 14px;text-align:left;color:var(--tx3);font-weight:600">Depatman</th>
            <th style="padding:10px 14px;text-align:left;color:var(--tx3);font-weight:600">Vil / Komin</th>
            <th style="padding:10px 14px;text-align:right;color:var(--tx3);font-weight:600">Tarif (HTG)</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3);font-weight:600">Tan Livrezon</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3);font-weight:600">Estati</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3);font-weight:600">Aksyon</th>
          </tr>
        </thead>
        <tbody>
        <?php if(empty($shippingZones)): ?>
          <tr><td colspan="6" style="padding:30px;text-align:center;color:var(--tx3)">Pa gen okenn zòn. Klike <strong>Ajoute Zòn</strong> pou kòmanse.</td></tr>
        <?php endif; ?>
        <?php foreach($shippingZones as $z): ?>
          <tr style="border-bottom:1px solid var(--b1);transition:background .15s" onmouseover="this.style.background='var(--s2)'" onmouseout="this.style.background=''">
            <td style="padding:10px 14px;color:var(--tx);font-weight:600"><?= esc($z['department'] ?? '—') ?></td>
            <td style="padding:10px 14px;color:var(--tx2)"><?= esc($z['city'] ?? $z['name']) ?></td>
            <td style="padding:10px 14px;text-align:right;color:var(--gold2);font-weight:700;font-family:'DM Mono',monospace">
              <?= number_format((float)$z['price'], 2) ?>
            </td>
            <td style="padding:10px 14px;text-align:center">
              <span style="background:rgba(59,130,246,.12);color:var(--blue);padding:2px 8px;border-radius:5px;font-size:11px;font-weight:600">
                📅 <?= esc($z['delivery_days'] ?? '3-5') ?> jou
              </span>
            </td>
            <td style="padding:10px 14px;text-align:center">
              <?php if($z['is_active']): ?>
                <span style="background:rgba(16,185,129,.12);color:var(--green2);padding:2px 8px;border-radius:5px;font-size:11px;font-weight:600">✅ Aktif</span>
              <?php else: ?>
                <span style="background:rgba(239,68,68,.1);color:var(--red2);padding:2px 8px;border-radius:5px;font-size:11px;font-weight:600">⏸ Dezaktive</span>
              <?php endif; ?>
            </td>
            <td style="padding:10px 14px;text-align:center">
              <div style="display:flex;gap:5px;justify-content:center">
                <button class="btn btn-g btn-sm" style="font-size:10px"
                  onclick='szEdit(<?= htmlspecialchars(json_encode($z), ENT_QUOTES) ?>)'>✏️</button>
                <?php if($z['is_active']): ?>
                  <button class="btn btn-d btn-sm" style="font-size:10px"
                    onclick="sf({action:'toggle_shipping_zone',sz_id:'<?=$z['id']?>',sz_active:'0',panel:'shipping'})">⏸</button>
                <?php else: ?>
                  <button class="btn btn-s btn-sm" style="font-size:10px"
                    onclick="sf({action:'toggle_shipping_zone',sz_id:'<?=$z['id']?>',sz_active:'1',panel:'shipping'})">▶️</button>
                <?php endif; ?>
                <button class="btn btn-del btn-sm" style="font-size:10px"
                  onclick="szDelete('<?=$z['id']?>','<?=esc(addslashes($z['city'] ?? $z['name']))?>')">🗑️</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>

    <!-- Nòt enfòmasyon -->
    <div style="margin-top:12px;padding:10px 14px;background:rgba(59,130,246,.07);border:1px solid rgba(59,130,246,.2);border-radius:8px;font-size:11.5px;color:var(--tx3)">
      💡 <strong style="color:var(--blue)">Kijan sa travay:</strong> Lè kliyan ap pase yon kòmand nan <em>checkout</em>, li wè lis zòn aktif yo. Li chwazi zòn li a epi tarif livrezon an ajoute otomatikman nan total kòmand lan.
    </div>
  </div>

  <!-- Modal: Ajoute Zòn -->
  <div class="ov" id="m-add-zone" onclick="if(event.target===this)cm('m-add-zone')">
    <div class="modal" onclick="event.stopPropagation()" style="max-width:460px">
      <div class="mh"><div class="mt">🚚 Ajoute Zòn Livrezon</div><button class="mc" onclick="cm('m-add-zone')">×</button></div>
      <form method="POST">
        <input type="hidden" name="action" value="add_shipping_zone">
        <input type="hidden" name="panel"  value="shipping">
        <?= '<input type="hidden" name="_csrf" value="'.csrfToken().'">' ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
          <div class="fg">
            <label class="fl">Depatman *</label>
            <select name="sz_department" class="fi" required>
              <option value="">Chwazi depatman</option>
              <?php foreach(['Lwès','Nò','Sid','Atibonit','Sant','Nò-Lwès','Nòdès','Sidès','Grand-Ans','Nipès'] as $dept): ?>
              <option value="<?=$dept?>"><?=$dept?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label class="fl">Vil / Komin *</label>
            <input class="fi" type="text" name="sz_city" placeholder="ex: Pòtoprens, Okap..." required>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px">
          <div class="fg">
            <label class="fl">Tarif Livrezon (HTG) *</label>
            <input class="fi" type="number" name="sz_price" min="0" step="0.01" placeholder="250.00" required>
          </div>
          <div class="fg">
            <label class="fl">Tan Livrezon (jou)</label>
            <input class="fi" type="text" name="sz_days" value="3-5" placeholder="ex: 2-3" pattern="\d+-\d+" title="Format: 1-2, 3-5, etc.">
          </div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button type="button" class="btn btn-g" onclick="cm('m-add-zone')">Anile</button>
          <button type="submit" class="btn btn-p">✅ Ajoute</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal: Modifye Zòn -->
  <div class="ov" id="m-edit-zone" onclick="if(event.target===this)cm('m-edit-zone')">
    <div class="modal" onclick="event.stopPropagation()" style="max-width:460px">
      <div class="mh"><div class="mt">✏️ Modifye Zòn Livrezon</div><button class="mc" onclick="cm('m-edit-zone')">×</button></div>
      <form method="POST" id="form-edit-zone">
        <input type="hidden" name="action"       value="edit_shipping_zone">
        <input type="hidden" name="panel"        value="shipping">
        <input type="hidden" name="sz_id"        id="ez-id">
        <?= '<input type="hidden" name="_csrf" value="'.csrfToken().'">' ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
          <div class="fg">
            <label class="fl">Depatman *</label>
            <select name="sz_department" id="ez-dept" class="fi" required>
              <?php foreach(['Lwès','Nò','Sid','Atibonit','Sant','Nò-Lwès','Nòdès','Sidès','Grand-Ans','Nipès'] as $dept): ?>
              <option value="<?=$dept?>"><?=$dept?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label class="fl">Vil / Komin *</label>
            <input class="fi" id="ez-city" type="text" name="sz_city" required>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px">
          <div class="fg">
            <label class="fl">Tarif (HTG) *</label>
            <input class="fi" id="ez-price" type="number" name="sz_price" min="0" step="0.01" required>
          </div>
          <div class="fg">
            <label class="fl">Tan Livrezon (jou)</label>
            <input class="fi" id="ez-days" type="text" name="sz_days" pattern="\d+-\d+">
          </div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button type="button" class="btn btn-g" onclick="cm('m-edit-zone')">Anile</button>
          <button type="submit" class="btn btn-p">💾 Sove Chanjman</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ══════ NOTIFICATIONS ══════ -->
  <div class="panel <?=$ap==='notifications'?'active':''?>" id="p-notifications">
    <div class="two">
      <div>
        <div class="sh"><div class="st">📢 Envoyer une notification</div></div>
        <div class="card"><div class="cb">
          <form method="POST">
            <input type="hidden" name="action" value="send_notification">
            <input type="hidden" name="panel" value="notifications">
            <div class="fg">
              <label class="fl">Destinataire</label>
              <select class="fse" name="target_user_id">
                <option value="all">📢 Tous les utilisateurs</option>
                <?php foreach($users as $u):
                  $fn=trim(($u['prenom']??'').' '.($u['name']??''));?>
                <option value="<?=$u['id']?>"><?=esc($fn)?> (<?=esc($u['email'])?>)</option>
                <?php endforeach;?>
              </select>
            </div>
            <div class="fg"><label class="fl">Titre</label><input class="fi" name="notif_title" type="text" placeholder="Titre..." required></div>
            <div class="fg"><label class="fl">Message</label><textarea class="fta" name="notif_body" placeholder="Contenu..." required></textarea></div>
            <button type="submit" class="btn btn-p">🔔 Envoyer notification</button>
          </form>
        </div></div>
      </div>
      <div>
        <div class="sh">
          <div class="st">🔔 Mes notifications <span><?=$S['notifs']?> non lues</span></div>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="mark_notifs_read">
            <input type="hidden" name="panel" value="notifications">
            <button type="submit" class="btn btn-g btn-sm">Tout lire</button>
          </form>
        </div>
        <div class="card">
          <?php foreach(array_slice($adminNotifs,0,20) as $n):
            $ico=$nIco[$n['type']]??'🔔'; $unr=!$n['is_read'];?>
          <div style="display:flex;align-items:flex-start;gap:8px;padding:9px 13px;border-bottom:1px solid rgba(26,40,64,.4);<?=$unr?'border-left:3px solid var(--blue);':''?>">
            <div style="width:29px;height:29px;border-radius:6px;background:rgba(59,130,246,.12);display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0"><?=$ico?></div>
            <div style="flex:1">
              <div style="font-size:12px;color:var(--tx2);line-height:1.4"><strong style="color:#fff"><?=esc($n['title'])?></strong><br><?=esc($n['body'])?></div>
              <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace;margin-top:2px"><?=ts($n['created_at'])?></div>
            </div>
            <?php if($unr):?><div style="width:6px;height:6px;border-radius:50%;background:var(--blue);margin-top:5px;flex-shrink:0;box-shadow:0 0 5px var(--blue)"></div><?php endif;?>
          </div>
          <?php endforeach;?>
          <?php if(empty($adminNotifs)):?><div class="es"><div class="eico">🔔</div><p>Aucune notification</p></div><?php endif;?>
        </div>
      </div>
    </div>

    <!-- ══ MESAJ ITILIZATÈ ══ -->
    <div class="sh" style="margin-top:24px">
      <div class="st">✉️ Mesaj Itilizatè <span><?=$S['unread_msgs']?> non li</span></div>
      <a href="<?=SITE_URL?>/messages.php" class="btn btn-g btn-sm" style="text-decoration:none">Wè tout →</a>
    </div>
    <div class="card">
      <?php if(empty($adminMessages)): ?>
        <div class="es"><div class="eico">✉️</div><p>Pa gen mesaj</p></div>
      <?php else: ?>
        <?php foreach(array_slice($adminMessages,0,15) as $msg):
          $unr = !$msg['is_read'];
          $roleBadge = $msg['from_role']==='SELLER' ? '🏪' : '👤';
        ?>
        <a href="<?=SITE_URL?>/messages.php?id=<?=esc($msg['id'])?>" style="display:flex;align-items:flex-start;gap:10px;padding:10px 14px;border-bottom:1px solid rgba(26,40,64,.4);text-decoration:none;<?=$unr?'border-left:3px solid var(--gold);background:rgba(201,168,76,.04);':''?>transition:background .15s" onmouseover="this.style.background='rgba(255,255,255,.04)'" onmouseout="this.style.background='<?=$unr?'rgba(201,168,76,.04)':'transparent'?>'">
          <div style="width:34px;height:34px;border-radius:8px;background:rgba(201,168,76,.12);display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0"><?=$roleBadge?></div>
          <div style="flex:1;min-width:0">
            <div style="font-size:12px;font-weight:<?=$unr?'700':'500'?>;color:<?=$unr?'#fff':'var(--tx2)'?>;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?=esc($msg['subject'])?></div>
            <div style="font-size:11px;color:var(--tx3);margin-top:2px"><?=esc($msg['from_name'])?> · <?=esc($msg['from_email'])?></div>
            <div style="font-size:10px;color:var(--tx3);margin-top:1px"><?=ts($msg['created_at'])?></div>
          </div>
          <?php if($unr):?><div style="width:8px;height:8px;border-radius:50%;background:var(--gold);margin-top:6px;flex-shrink:0;box-shadow:0 0 5px rgba(201,168,76,.6)"></div><?php endif;?>
        </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- ══════ LOGS ══════ -->
  <div class="panel <?=$ap==='logs'?'active':''?>" id="p-logs">
    <div class="tw"><div class="tw-s"><table>
      <thead><tr><th>Action</th><th>Admin</th><th>Cible</th><th>Détails</th><th>IP</th><th>Date</th></tr></thead>
      <tbody>
      <?php foreach($logs as $log):?>
      <tr>
        <td><span class="b bs" style="font-size:9px"><?=esc($log['action'])?></span></td>
        <td style="font-size:11px"><?=esc($log['an']??'Admin')?></td>
        <td style="font-size:10.5px;font-family:'DM Mono',monospace;color:var(--blue)"><?=esc($log['target_type']??'—')?> #<?=esc(substr($log['target_id']??'',0,10))?></td>
        <td style="font-size:11px;max-width:200px"><?=esc(mb_substr($log['details']??'—',0,80))?></td>
        <td style="font-family:'DM Mono',monospace;font-size:9.5px"><?=esc($log['ip_address']??'—')?></td>
        <td style="font-size:9.5px;font-family:'DM Mono',monospace"><?=date('d/m H:i',strtotime($log['created_at']))?></td>
      </tr>
      <?php endforeach;?>
      <?php if(empty($logs)):?><tr><td colspan="6"><div class="es"><div class="eico">📋</div><p>Aucun log</p></div></td></tr><?php endif;?>
      </tbody>
    </table></div></div>
  </div>


  <!-- ═══════════ PANEL: DETEKSYON FWÒD ═══════════ -->
  <div class="panel <?=$ap==='fraud'?'active':''?>" id="p-fraud">

    <!-- ── Stats bar ── -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:11px;margin-bottom:18px">
      <div style="background:var(--s2);border:1px solid rgba(239,68,68,.3);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">🔴 Wo Risk</div>
        <div style="font-size:26px;font-weight:800;color:var(--red2);font-family:'Syne',sans-serif"><?= $fraudStats['high'] ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid rgba(249,115,22,.3);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">🟠 Modere</div>
        <div style="font-size:26px;font-weight:800;color:var(--ora);font-family:'Syne',sans-serif"><?= $fraudStats['medium'] ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">🟡 Fèb Risk</div>
        <div style="font-size:26px;font-weight:800;color:var(--gold2);font-family:'Syne',sans-serif"><?= $fraudStats['low'] ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid rgba(16,185,129,.25);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">✅ Klase</div>
        <div style="font-size:26px;font-weight:800;color:var(--green2);font-family:'Syne',sans-serif"><?= $fraudStats['cleared'] ?></div>
      </div>
    </div>

    <!-- ── Tabs: Alèt | Itilizatè Sispèk ── -->
    <div style="display:flex;gap:6px;margin-bottom:14px;border-bottom:1px solid var(--b1);padding-bottom:0">
      <button onclick="fdTab('alerts')" id="fdt-alerts"
        style="padding:8px 16px;font-size:11.5px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--blue);border-bottom:2px solid var(--blue);font-family:'Plus Jakarta Sans',sans-serif">
        🚨 Alèt Ouvè (<?= $S['fraud_open'] ?? 0 ?>)
      </button>
      <button onclick="fdTab('suspects')" id="fdt-suspects"
        style="padding:8px 16px;font-size:11.5px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--tx3);border-bottom:2px solid transparent;font-family:'Plus Jakarta Sans',sans-serif">
        👤 Itilizatè Sispèk (<?= count($suspectUsers) ?>)
      </button>
    </div>

    <!-- ── Tab 1: Alèt ── -->
    <div id="fd-alerts">
      <?php if(empty($fraudAlerts)): ?>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:48px;text-align:center">
        <div style="font-size:36px;margin-bottom:12px">🛡️</div>
        <div style="font-weight:700;color:var(--tx);font-size:15px">Pa gen alèt aktif!</div>
        <div style="color:var(--tx3);font-size:12px;margin-top:6px">Sistèm nan ap surveye kòmand yo otomatikman.</div>
      </div>
      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:10px">
      <?php
        $sevColor = ['HIGH'=>['bg'=>'rgba(239,68,68,.08)','border'=>'rgba(239,68,68,.35)','badge'=>'var(--red2)','label'=>'🔴 WO'],
                     'MEDIUM'=>['bg'=>'rgba(249,115,22,.06)','border'=>'rgba(249,115,22,.3)','badge'=>'var(--ora)','label'=>'🟠 MODERE'],
                     'LOW'=>['bg'=>'rgba(245,158,11,.05)','border'=>'rgba(245,158,11,.2)','badge'=>'var(--gold2)','label'=>'🟡 FÈB']];
        $typeLabel = ['FAILED_PAYMENTS'=>'💳 Pèman Echwe Repetitif','RAPID_ORDERS'=>'⚡ Kòmand Rapid','HIGH_VALUE_NEW_ACCT'=>'💰 Gwo Kòmand / Kont Neuf',
                      'EXCESSIVE_CANCELS'=>'🚫 Twòp Anilasyon','DUPLICATE_ORDER'=>'♊ Doublon Kòmand','SUSPICIOUS_SCREENSHOT'=>'🖼️ Screenshot Sispèk'];
        foreach($fraudAlerts as $fa):
          $sc = $sevColor[$fa['severity']] ?? $sevColor['MEDIUM'];
      ?>
      <div style="background:<?= $sc['bg'] ?>;border:1px solid <?= $sc['border'] ?>;border-radius:var(--r);padding:16px 18px">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap">

          <!-- Info gauche -->
          <div style="flex:1;min-width:0">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap">
              <span style="font-size:11px;font-weight:700;color:<?= $sc['badge'] ?>;background:rgba(0,0,0,.2);padding:3px 9px;border-radius:99px">
                <?= $sc['label'] ?>
              </span>
              <span style="font-size:11.5px;font-weight:700;color:var(--tx)">
                <?= $typeLabel[$fa['alert_type']] ?? $fa['alert_type'] ?>
              </span>
              <?php if($fa['fraud_score']): ?>
              <span style="font-size:10px;font-family:'DM Mono',monospace;color:var(--tx3)">Score: <strong style="color:<?= $fa['fraud_score']>=70?'var(--red2)':($fa['fraud_score']>=40?'var(--ora)':'var(--gold2)') ?>"><?= $fa['fraud_score'] ?>/100</strong></span>
              <?php endif; ?>
            </div>

            <!-- Itilizatè -->
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
              <div style="width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--red),var(--pur));display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0">
                <?= strtoupper(mb_substr($fa['uname']??'?',0,1)) ?>
              </div>
              <div>
                <div style="font-size:12px;font-weight:600;color:var(--tx)"><?= esc($fa['uname']??'Itilizatè') ?></div>
                <div style="font-size:10px;color:var(--tx3);font-family:'DM Mono',monospace"><?= esc($fa['uemail']??'') ?>  <?= $fa['uphone']?'· '.$fa['uphone']:'' ?></div>
              </div>
            </div>

            <!-- Detay alèt -->
            <div style="background:rgba(0,0,0,.2);border-radius:7px;padding:8px 12px;font-size:11.5px;color:var(--tx2);margin-bottom:8px">
              <?= esc($fa['details'] ?? '—') ?>
            </div>

            <!-- Kòmand konsène -->
            <?php if($fa['order_number'] || $fa['ototal']): ?>
            <div style="display:flex;align-items:center;gap:10px;font-size:10.5px;color:var(--tx3)">
              <?php if($fa['order_number']): ?><span style="font-family:'DM Mono',monospace;color:var(--blue)">📦 <?= esc($fa['order_number']) ?></span><?php endif; ?>
              <?php if($fa['ototal']): ?><span style="color:var(--gold2)">HTG <?= number_format($fa['ototal']) ?></span><?php endif; ?>
              <?php if($fa['payment_method']): ?><span><?= esc($fa['payment_method']) ?></span><?php endif; ?>
              <?php if($fa['ostatus']): ?><span class="b <?= $fa['ostatus']==='CANCELLED'?'bb':'bp' ?>"><?= $fa['ostatus'] ?></span><?php endif; ?>
            </div>
            <?php endif; ?>
          </div>

          <!-- Actions dwat -->
          <div style="display:flex;flex-direction:column;gap:6px;min-width:120px">
            <form method="POST" style="margin:0">
              <input type="hidden" name="action" value="fraud_dismiss">
              <input type="hidden" name="panel" value="fraud">
              <input type="hidden" name="alert_id" value="<?= esc($fa['id']) ?>">
              <button type="submit" class="btn ba btn-sm" style="width:100%;font-size:10.5px">✅ Klase</button>
            </form>
            <button onclick="fdOpenBan('<?= esc($fa['user_id']) ?>','<?= esc($fa['uname']??'') ?>')"
              class="btn bb btn-sm" style="width:100%;font-size:10.5px">🚫 Bloke Itilizatè</button>
            <form method="POST" style="margin:0">
              <input type="hidden" name="action" value="fraud_dismiss_user">
              <input type="hidden" name="panel" value="fraud">
              <input type="hidden" name="target_uid" value="<?= esc($fa['user_id']) ?>">
              <button type="submit" class="btn btn-g btn-sm" style="width:100%;font-size:10px;color:var(--tx3)">👤 Klase Tout Itilizatè</button>
            </form>
            <div style="font-size:9px;color:var(--tx4);font-family:'DM Mono',monospace;text-align:center;margin-top:2px">
              <?= date('d/m H:i', strtotime($fa['created_at'])) ?>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── Tab 2: Itilizatè Sispèk ── -->
    <div id="fd-suspects" style="display:none">
      <?php if(empty($suspectUsers)): ?>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:48px;text-align:center">
        <div style="font-size:36px;margin-bottom:12px">✅</div>
        <div style="font-weight:700;color:var(--tx);font-size:15px">Pa gen itilizatè sispèk!</div>
      </div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Itilizatè</th><th>Email / Tel</th><th>Alèt total</th><th>🔴 Wo risk</th><th>Dènye alèt</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($suspectUsers as $su): ?>
        <tr>
          <td><div style="display:flex;align-items:center;gap:7px">
            <div style="width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,var(--red),var(--pur));display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff">
              <?= strtoupper(mb_substr(trim($su['uname']??'?'),0,1)) ?>
            </div>
            <span style="font-size:12px;font-weight:600"><?= esc(trim($su['uname']??'—')) ?></span>
          </div></td>
          <td><div style="font-size:10.5px;font-family:'DM Mono',monospace;color:var(--tx2)"><?= esc($su['email']??'—') ?></div>
              <div style="font-size:10px;color:var(--tx3)"><?= esc($su['telephone']??'') ?></div></td>
          <td><span style="font-size:13px;font-weight:800;color:var(--ora)"><?= $su['alert_count'] ?></span></td>
          <td><span style="font-size:13px;font-weight:800;color:var(--red2)"><?= $su['high_count'] ?: '—' ?></span></td>
          <td style="font-size:10px;font-family:'DM Mono',monospace"><?= date('d/m H:i', strtotime($su['last_alert'])) ?></td>
          <td><div class="bgrp">
            <button onclick="fdOpenBan('<?= esc($su['id']) ?>','<?= esc(trim($su['uname']??'')) ?>')"
              class="btn bb btn-sm">🚫 Bloke</button>
            <form method="POST" style="margin:0;display:inline">
              <input type="hidden" name="action" value="fraud_dismiss_user">
              <input type="hidden" name="panel" value="fraud">
              <input type="hidden" name="target_uid" value="<?= esc($su['id']) ?>">
              <button type="submit" class="btn ba btn-sm">✅ Klase</button>
            </form>
          </div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div></div>
      <?php endif; ?>
    </div>

  </div><!-- /p-fraud -->

  <!-- ═══════════ PANEL: REVIEWS MODERATION ═══════════ -->
  <div class="panel <?=$ap==='reviews'?'active':''?>" id="p-reviews">

    <!-- Stats bar -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:11px;margin-bottom:18px">
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">⏳ Ap tann</div>
        <div style="font-size:24px;font-weight:800;color:var(--gold2);font-family:'Syne',sans-serif"><?= $S['pend_reviews'] ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">✅ Aprouve</div>
        <div style="font-size:24px;font-weight:800;color:var(--green2);font-family:'Syne',sans-serif"><?= (int)$db->query("SELECT COUNT(*) FROM reviews WHERE status='APPROVED'")->fetchColumn() ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">🚫 Rejte</div>
        <div style="font-size:24px;font-weight:800;color:var(--red2);font-family:'Syne',sans-serif"><?= (int)$db->query("SELECT COUNT(*) FROM reviews WHERE status='REJECTED'")->fetchColumn() ?></div>
      </div>
    </div>

    <?php if(empty($pendingReviews)): ?>
    <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:48px;text-align:center">
      <div style="font-size:36px;margin-bottom:12px">✅</div>
      <div style="font-weight:700;color:var(--tx);font-size:15px">Tout reviews modere!</div>
      <div style="color:var(--tx3);font-size:12px;margin-top:6px">Pa gen review k ap tann validasyon.</div>
    </div>
    <?php else: ?>

    <div style="display:flex;flex-direction:column;gap:11px">
    <?php foreach($pendingReviews as $rev): ?>
    <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:18px 20px;position:relative">

      <!-- Header: user + produit + date -->
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:10px">
          <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--pur));display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:#fff;flex-shrink:0">
            <?= strtoupper(mb_substr($rev['reviewer_name']??'U',0,1)) ?>
          </div>
          <div>
            <div style="font-weight:600;font-size:13px;color:var(--tx)"><?= esc($rev['reviewer_name']??'Itilizatè') ?></div>
            <div style="font-size:10px;color:var(--tx3);font-family:'DM Mono',monospace"><?= esc($rev['reviewer_email']??'') ?></div>
          </div>
        </div>
        <div style="text-align:right">
          <div style="font-size:9.5px;color:var(--tx3);font-family:'DM Mono',monospace"><?= date('d/m/Y H:i', strtotime($rev['created_at'])) ?></div>
          <div style="display:flex;gap:2px;justify-content:flex-end;margin-top:3px">
            <?php for($s=1;$s<=5;$s++): ?>
            <span style="color:<?=$s<=$rev['rating']?'var(--gold2)':'rgba(245,158,11,.2)'?>;font-size:13px">★</span>
            <?php endfor; ?>
          </div>
        </div>
      </div>

      <!-- Pwodui konsène -->
      <div style="background:var(--s1);border:1px solid var(--b1);border-radius:8px;padding:8px 12px;margin-bottom:10px;display:flex;align-items:center;gap:8px">
        <span style="font-size:10px;color:var(--tx3)">🛒 Pwodui:</span>
        <span style="font-size:11.5px;color:var(--blue);font-weight:600"><?= esc(mb_substr($rev['product_title']??'—',0,70)) ?></span>
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= esc($rev['product_id']) ?>" target="_blank"
           style="margin-left:auto;font-size:9px;color:var(--tx3);text-decoration:none;background:var(--b2);padding:2px 7px;border-radius:4px">↗ Wè</a>
      </div>

      <!-- Kòmantè -->
      <?php if($rev['comment']): ?>
      <div style="background:rgba(59,130,246,.04);border-left:3px solid var(--blue);border-radius:0 8px 8px 0;padding:10px 14px;margin-bottom:14px;font-size:12.5px;color:var(--tx);line-height:1.65">
        <?= esc($rev['comment']) ?>
      </div>
      <?php else: ?>
      <div style="color:var(--tx3);font-size:11px;font-style:italic;margin-bottom:14px">— Pa gen kòmantè —</div>
      <?php endif; ?>

      <!-- Actions -->
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <form method="POST" style="margin:0">
          <input type="hidden" name="action" value="approve_review">
          <input type="hidden" name="panel" value="reviews">
          <input type="hidden" name="review_id" value="<?= esc($rev['id']) ?>">
          <button type="submit" class="btn ba" style="padding:7px 16px;font-size:11px;display:flex;align-items:center;gap:5px;cursor:pointer">
            ✅ Aprouve &amp; Pibliye
          </button>
        </form>
        <button type="button"
          onclick="openRejectReview('<?= esc($rev['id']) ?>')"
          class="btn bb" style="padding:7px 16px;font-size:11px;display:flex;align-items:center;gap:5px;cursor:pointer">
          🚫 Rejte
        </button>
        <div style="margin-left:auto;font-size:9.5px;color:var(--tx4);font-family:'DM Mono',monospace">
          ID: <?= esc(substr($rev['id'],0,12)) ?>…
        </div>
        <!-- Hidden input pou modal reject -->
        <input type="hidden" id="rj-rid-<?= esc($rev['id']) ?>" value="">
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div><!-- /p-reviews -->

  <!-- ══════════ PANEL SIPÒ KLIYAN ══════════ -->
  <div class="panel <?=$ap==='support'?'active':''?>" id="p-support">

    <!-- Stats -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:11px;margin-bottom:18px">
      <?php
        $stTotal  = count($supportTickets);
        try { $stOpen  = (int)$db->query("SELECT COUNT(*) FROM support_tickets WHERE status='OPEN'")->fetchColumn(); } catch(\Exception $e){ $stOpen=0; }
        try { $stClosed= (int)$db->query("SELECT COUNT(*) FROM support_tickets WHERE status='CLOSED'")->fetchColumn(); } catch(\Exception $e){ $stClosed=0; }
      ?>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">📬 Ouvè</div>
        <div style="font-size:24px;font-weight:800;color:var(--gold2);font-family:'Syne',sans-serif"><?= $stOpen ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">✅ Reponn</div>
        <div style="font-size:24px;font-weight:800;color:var(--green2);font-family:'Syne',sans-serif"><?= $stClosed ?></div>
      </div>
      <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:15px 18px">
        <div style="font-size:9px;text-transform:uppercase;letter-spacing:1.5px;color:var(--tx3);margin-bottom:6px">📋 Total</div>
        <div style="font-size:24px;font-weight:800;color:var(--tx);font-family:'Syne',sans-serif"><?= $stOpen + $stClosed ?></div>
      </div>
    </div>

    <!-- Filtè -->
    <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
      <?php $stf = $_GET['st_filter']??'all'; ?>
      <a href="?panel=support&st_filter=all"    class="btn <?=$stf==='all'   ?'ba':'bg2'?>" style="font-size:11px;padding:6px 14px;text-decoration:none">Tout</a>
      <a href="?panel=support&st_filter=open"   class="btn <?=$stf==='open'  ?'ba':'bg2'?>" style="font-size:11px;padding:6px 14px;text-decoration:none">📬 Ouvè <?=$stOpen>0?"($stOpen)":''?></a>
      <a href="?panel=support&st_filter=closed" class="btn <?=$stf==='closed'?'ba':'bg2'?>" style="font-size:11px;padding:6px 14px;text-decoration:none">✅ Reponn/Fèmen</a>
    </div>

    <?php if(empty($supportTickets)): ?>
    <div style="background:var(--s2);border:1px solid var(--b2);border-radius:var(--r);padding:48px;text-align:center">
      <div style="font-size:40px;margin-bottom:12px">📭</div>
      <div style="font-weight:700;color:var(--tx);font-size:15px">Pa gen ticket sipò pou kounye a</div>
      <div style="color:var(--tx3);font-size:12px;margin-top:6px">Itilizatè yo poko voye mesaj sipò.</div>
    </div>
    <?php else: ?>

    <div style="display:flex;flex-direction:column;gap:12px">
    <?php foreach($supportTickets as $tk): ?>
    <?php
      $isOpen     = $tk['status'] === 'OPEN';
      $hasReply   = !empty($tk['admin_reply']);
      $hasPhone   = !empty($tk['phone']);
      $tkDate     = date('d/m/Y H:i', strtotime($tk['created_at']));
      $tkId       = esc($tk['id']);
      $tkName     = esc($tk['name'] ?? '');
      $tkEmail    = esc($tk['email'] ?? '');
      $tkPhone    = esc($tk['phone'] ?? '');
      $tkSubj     = esc($tk['subject'] ?? '');
      $tkMsg      = esc($tk['message'] ?? '');
      $tkReply    = esc($tk['admin_reply'] ?? '');
      $tkRepliedAt= $tk['replied_at'] ? date('d/m/Y H:i', strtotime($tk['replied_at'])) : '';
      // WhatsApp & SMS helpers
      $waPhone    = preg_replace('/[^0-9+]/', '', $tk['phone'] ?? '');
      // Haiti numbers: if starts with 509 without +, add +
      if($waPhone && !str_starts_with($waPhone,'+')) $waPhone='+509'.$waPhone;
      $waPhoneClean = ltrim($waPhone, '+');
    ?>
    <div style="background:var(--s1);border:1px solid <?=$isOpen?'rgba(201,168,76,.3)':'var(--b1)'?>;border-radius:var(--r);padding:18px 20px;position:relative;<?=$tk['is_read']?'':'border-left:3px solid var(--gold2);'?>">

      <!-- Row 1: info + date + badge -->
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:10px">
          <div style="width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--pur));display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;flex-shrink:0">
            <?= strtoupper(mb_substr($tk['name']??'?',0,1)) ?>
          </div>
          <div>
            <div style="font-weight:700;font-size:13px;color:var(--tx)"><?= $tkName ?></div>
            <div style="font-size:11px;color:var(--tx3);font-family:'DM Mono',monospace"><?= $tkEmail ?></div>
            <?php if($hasPhone): ?>
            <div style="font-size:11px;color:var(--tx3);margin-top:2px">📱 <?= $tkPhone ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div style="text-align:right;flex-shrink:0">
          <span class="btn <?=$isOpen?'bp':'ba'?>" style="font-size:10px;padding:3px 10px;display:inline-block;margin-bottom:5px">
            <?=$isOpen?'🔓 Ouvè':'✅ Fèmen'?>
          </span>
          <div style="font-size:10px;color:var(--tx4);font-family:'DM Mono',monospace"><?= $tkDate ?></div>
        </div>
      </div>

      <!-- Sijè + Mesaj -->
      <div style="margin-bottom:12px">
        <div style="font-size:10px;text-transform:uppercase;letter-spacing:1px;color:var(--tx3);margin-bottom:4px">📋 <?= $tkSubj ?></div>
        <div style="background:var(--s3);border-radius:8px;padding:12px 14px;font-size:12.5px;color:var(--tx);line-height:1.7;max-height:120px;overflow-y:auto">
          <?= nl2br($tkMsg) ?>
        </div>
      </div>

      <!-- Repons Admin (si genyen) -->
      <?php if($hasReply): ?>
      <div style="background:rgba(201,168,76,.07);border-left:3px solid var(--gold2);border-radius:0 8px 8px 0;padding:10px 14px;margin-bottom:12px;font-size:12px;color:var(--tx)">
        <div style="font-size:9.5px;color:var(--tx3);margin-bottom:6px;text-transform:uppercase;letter-spacing:.8px">✉️ Repons Admin — <?= $tkRepliedAt ?></div>
        <?= nl2br($tkReply) ?>
      </div>
      <?php endif; ?>

      <!-- Bouton Aksyon -->
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">

        <?php if($isOpen): ?>
        <!-- Bouton "Répondre" — bascule fòm repons -->
        <button type="button" class="btn ba" style="font-size:11px;padding:6px 14px"
          onclick="toggleReply('reply-<?= $tkId ?>')">
          ✏️ <?=$hasReply?'Korije Repons':'Reponn'?>
        </button>
        <!-- Fèmen san repons -->
        <form method="POST" style="margin:0">
          <input type="hidden" name="action"    value="close_ticket">
          <input type="hidden" name="ticket_id" value="<?= $tkId ?>">
          <input type="hidden" name="panel"     value="support">
          <button type="submit" class="btn bg2" style="font-size:11px;padding:6px 14px"
            onclick="return confirm('Fèmen ticket sa san voye repons?')">🔒 Fèmen</button>
        </form>
        <?php else: ?>
        <!-- Relouvri -->
        <form method="POST" style="margin:0">
          <input type="hidden" name="action"    value="reopen_ticket">
          <input type="hidden" name="ticket_id" value="<?= $tkId ?>">
          <input type="hidden" name="panel"     value="support">
          <button type="submit" class="btn bp" style="font-size:11px;padding:6px 14px">🔓 Relouvri</button>
        </form>
        <?php endif; ?>



        <!-- Mark as read -->
        <?php if(!$tk['is_read']): ?>
        <form method="POST" style="margin:0;margin-left:auto">
          <input type="hidden" name="action"    value="mark_ticket_read">
          <input type="hidden" name="ticket_id" value="<?= $tkId ?>">
          <input type="hidden" name="panel"     value="support">
          <button type="submit" class="btn bg2" style="font-size:10px;padding:4px 10px;opacity:.7">👁 Make li</button>
        </form>
        <?php endif; ?>
      </div>

      <!-- Fòm Repons (kache pa default) -->
      <?php if($isOpen): ?>
      <div id="reply-<?= $tkId ?>" style="display:none;margin-top:14px;border-top:1px solid var(--b2);padding-top:14px">
        <form method="POST">
          <input type="hidden" name="action"    value="reply_ticket">
          <input type="hidden" name="ticket_id" value="<?= $tkId ?>">
          <input type="hidden" name="panel"     value="support">
          <label style="font-size:11px;font-weight:700;color:var(--tx3);display:block;margin-bottom:6px;text-transform:uppercase;letter-spacing:.8px">
            ✉️ Repons pou <?= $tkName ?>
          </label>
          <textarea id="ta-<?= $tkId ?>" name="admin_reply" rows="5"
            style="width:100%;background:var(--s3);border:1px solid var(--b2);border-radius:8px;padding:10px 14px;color:var(--tx);font-size:13px;font-family:inherit;resize:vertical;box-sizing:border-box"
            placeholder="Ekri repons ou bay kliyan an..." required><?= $tkReply ?></textarea>

          <!-- Kanal ki pral voye -->
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin:10px 0 4px">
            <span style="font-size:10px;color:var(--tx3);align-self:center;margin-right:2px">Pral voye via:</span>
            <?php if(filter_var($ticket['email']??'',FILTER_VALIDATE_EMAIL)): ?>
            <span style="background:rgba(76,175,125,.12);border:1px solid rgba(76,175,125,.3);color:#4caf7d;font-size:10px;padding:2px 9px;border-radius:20px">✉️ Imel</span>
            <?php else: ?>
            <span style="background:rgba(224,82,82,.1);border:1px solid rgba(224,82,82,.2);color:#e05252;font-size:10px;padding:2px 9px;border-radius:20px">✉️ Pa gen imel valid</span>
            <?php endif; ?>
            <?php if(!empty($ticket['user_id'])): ?>
            <span style="background:rgba(79,70,229,.1);border:1px solid rgba(79,70,229,.3);color:#7c6fec;font-size:10px;padding:2px 9px;border-radius:20px">🔔 Notifikasyon platfòm</span>
            <?php else: ?>
            <span style="background:rgba(100,100,100,.1);border:1px solid rgba(100,100,100,.2);color:#888;font-size:10px;padding:2px 9px;border-radius:20px" title="Kliyan pa konekte — pa gen notifikasyon nan-app">🔔 Anonim (pa nan-app)</span>
            <?php endif; ?>
          </div>

          <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
            <button type="submit" class="btn ba" style="font-size:12px;padding:8px 20px">
              <i class="fas fa-paper-plane"></i> Voye Repons
            </button>
            <button type="button" class="btn bg2" style="font-size:12px;padding:8px 14px"
              onclick="toggleReply('reply-<?= $tkId ?>')">Anile</button>
          </div>
        </form>
      </div>
      <?php endif; ?>

    </div><!-- /ticket card -->
    <?php endforeach; ?>
    </div><!-- /ticket list -->

    <?php endif; ?>

  </div><!-- /p-support -->

  <!-- ═══════════ PANEL: KOUPON ═══════════ -->
  <div class="panel <?=$ap==='coupons'?'active':''?>" id="p-coupons">

    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px">
      <div>
        <div style="font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff">🎟️ Jesyon Koupon</div>
        <div style="font-size:12px;color:var(--tx3);margin-top:2px"><?= $couponStats['total'] ?> koupon • <?= $couponStats['active'] ?> aktif • <?= $couponStats['used'] ?> fwa itilize</div>
      </div>
      <button class="btn btn-p" onclick="om('m-add-coupon')" style="font-size:12px">＋ Nouvo Koupon</button>
    </div>

    <!-- Stats -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px">
      <div class="kard kb"><div class="ki">🎟️</div><div class="kv"><?= $couponStats['total'] ?></div><div class="kl">Total</div></div>
      <div class="kard kg"><div class="ki">✅</div><div class="kv"><?= $couponStats['active'] ?></div><div class="kl">Aktif</div></div>
      <div class="kard kr"><div class="ki">🔄</div><div class="kv"><?= $couponStats['used'] ?></div><div class="kl">Fwa Itilize</div></div>
    </div>

    <!-- Table -->
    <div class="kard" style="padding:0;overflow:hidden">
      <div style="overflow-x:auto">
      <table style="width:100%;min-width:680px;border-collapse:collapse;font-size:12.5px">
        <thead>
          <tr style="background:var(--s2);border-bottom:1px solid var(--b2)">
            <th style="padding:10px 14px;text-align:left;color:var(--tx3)">Kòd</th>
            <th style="padding:10px 14px;text-align:left;color:var(--tx3)">Tip</th>
            <th style="padding:10px 14px;text-align:right;color:var(--tx3)">Rabè</th>
            <th style="padding:10px 14px;text-align:right;color:var(--tx3)">Min. Achè</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Itilizasyon</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Valid Jiska</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Estati</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Aksyon</th>
          </tr>
        </thead>
        <tbody>
        <?php if(empty($coupons)): ?>
          <tr><td colspan="8" style="padding:30px;text-align:center;color:var(--tx3)">Pa gen koupon. Klike <strong>Nouvo Koupon</strong> pou kòmanse.</td></tr>
        <?php endif; ?>
        <?php foreach($coupons as $cp):
          $expired = $cp['valid_until'] && strtotime($cp['valid_until']) < time();
          $isActive = $cp['is_active'] && !$expired;
        ?>
          <tr style="border-bottom:1px solid var(--b1)">
            <td style="padding:10px 14px;font-weight:700;font-family:'DM Mono',monospace;color:var(--gold2)"><?= esc($cp['code']) ?></td>
            <td style="padding:10px 14px">
              <span style="background:rgba(99,102,241,.12);color:#818cf8;padding:2px 7px;border-radius:4px;font-size:11px">
                <?= $cp['type']==='percent' ? '% Pousantaj' : '$ Fiks' ?>
              </span>
            </td>
            <td style="padding:10px 14px;text-align:right;font-weight:700;color:var(--green2)">
              <?php if($cp['type']==='percent'): ?>
                <?= $cp['discount_percent'] ?>%
              <?php else: ?>
                HTG <?= number_format($cp['discount_value'],2) ?>
              <?php endif; ?>
            </td>
            <td style="padding:10px 14px;text-align:right;color:var(--tx2)">
              <?= $cp['min_purchase'] > 0 ? 'HTG '.number_format($cp['min_purchase'],0) : '—' ?>
            </td>
            <td style="padding:10px 14px;text-align:center;color:var(--tx2)">
              <?= $cp['used_count'] ?><?= $cp['usage_limit'] ? ' / '.$cp['usage_limit'] : '' ?>
            </td>
            <td style="padding:10px 14px;text-align:center;font-size:11px;color:var(--tx3)">
              <?= $cp['valid_until'] ? date('d/m/Y', strtotime($cp['valid_until'])) : '∞' ?>
              <?php if($expired): ?><br><span style="color:var(--red2);font-size:10px">Ekspire</span><?php endif; ?>
            </td>
            <td style="padding:10px 14px;text-align:center">
              <?php if($isActive): ?>
                <span style="background:rgba(16,185,129,.12);color:var(--green2);padding:2px 8px;border-radius:5px;font-size:11px;font-weight:600">✅ Aktif</span>
              <?php elseif($expired): ?>
                <span style="background:rgba(107,114,128,.12);color:var(--tx3);padding:2px 8px;border-radius:5px;font-size:11px">⏰ Ekspire</span>
              <?php else: ?>
                <span style="background:rgba(239,68,68,.1);color:var(--red2);padding:2px 8px;border-radius:5px;font-size:11px;font-weight:600">⏸ Dezaktive</span>
              <?php endif; ?>
            </td>
            <td style="padding:10px 14px;text-align:center">
              <div style="display:flex;gap:5px;justify-content:center">
                <form method="POST" style="display:inline">
                  <?= '<input type="hidden" name="_csrf" value="'.csrfToken().'">' ?>
                  <input type="hidden" name="coupon_action" value="toggle_coupon">
                  <input type="hidden" name="c_id" value="<?= $cp['id'] ?>">
                  <button type="submit" class="btn btn-g btn-sm" style="font-size:10px" title="<?= $cp['is_active']?'Dezaktive':'Aktive' ?>">
                    <?= $cp['is_active'] ? '⏸' : '▶️' ?>
                  </button>
                </form>
                <form method="POST" style="display:inline" onsubmit="return confirm('Efase koupon <?= esc(addslashes($cp['code'])) ?> ?')">
                  <?= '<input type="hidden" name="_csrf" value="'.csrfToken().'">' ?>
                  <input type="hidden" name="coupon_action" value="delete_coupon">
                  <input type="hidden" name="c_id" value="<?= $cp['id'] ?>">
                  <button type="submit" class="btn btn-del btn-sm" style="font-size:10px">🗑️</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div><!-- /p-coupons -->

  <!-- Modal: Nouvo Koupon -->
  <div class="ov" id="m-add-coupon" onclick="if(event.target===this)cm('m-add-coupon')">
    <div class="modal" onclick="event.stopPropagation()" style="max-width:500px">
      <div class="mh"><div class="mt">🎟️ Kreye Koupon</div><button class="mc" onclick="cm('m-add-coupon')">×</button></div>
      <form method="POST">
        <?= '<input type="hidden" name="_csrf" value="'.csrfToken().'">' ?>
        <input type="hidden" name="coupon_action" value="add_coupon">
        <input type="hidden" name="panel" value="coupons">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
          <div class="fg">
            <label class="fl">Kòd Koupon *</label>
            <input class="fi" type="text" name="c_code" placeholder="NOEL25" required style="text-transform:uppercase">
          </div>
          <div class="fg">
            <label class="fl">Tip Rabè *</label>
            <select class="fi" name="c_type" id="coup-type" onchange="toggleCoupType()">
              <option value="percent">% Pousantaj</option>
              <option value="fixed">Montant Fiks (HTG)</option>
            </select>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
          <div class="fg" id="coup-pct-fg">
            <label class="fl">Pousantaj Rabè (%)</label>
            <input class="fi" type="number" name="c_discount_percent" min="1" max="100" step="0.01" placeholder="10">
          </div>
          <div class="fg" id="coup-val-fg" style="display:none">
            <label class="fl">Montant Rabè (HTG)</label>
            <input class="fi" type="number" name="c_discount_value" min="1" step="0.01" placeholder="500">
          </div>
          <div class="fg">
            <label class="fl">Achè Minimòm (HTG)</label>
            <input class="fi" type="number" name="c_min_purchase" min="0" step="0.01" placeholder="0" value="0">
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
          <div class="fg">
            <label class="fl">Dat Debite</label>
            <input class="fi" type="datetime-local" name="c_valid_from">
          </div>
          <div class="fg">
            <label class="fl">Dat Ekspire</label>
            <input class="fi" type="datetime-local" name="c_valid_until">
          </div>
        </div>
        <div class="fg" style="margin-bottom:16px">
          <label class="fl">Limit Itilizasyon (vid = san limit)</label>
          <input class="fi" type="number" name="c_usage_limit" min="1" placeholder="ex: 100">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button type="button" class="btn btn-g" onclick="cm('m-add-coupon')">Anile</button>
          <button type="submit" class="btn btn-p">✅ Kreye Koupon</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ═══════════ PANEL: NEWSLETTER ═══════════ -->
  <div class="panel <?=$ap==='newsletter'?'active':''?>" id="p-newsletter">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px">
      <div>
        <div style="font-family:'Syne',sans-serif;font-size:22px;font-weight:800;color:#fff">📧 Newsletter</div>
        <div style="font-size:12px;color:var(--tx3);margin-top:2px"><?= $nlStats['total'] ?> abonè total • <?= $nlStats['active'] ?> aktif</div>
      </div>
      <a href="data:text/csv;charset=utf-8,Email,Nom,Lang,Date%0A<?= urlencode(implode('%0A', array_map(fn($s)=>$s['email'].','.$s['name'].','.$s['lang'].','.date('d/m/Y',strtotime($s['created_at'])), $newsletterSubs))) ?>"
         download="newsletter_subscribers.csv" class="btn btn-g" style="font-size:12px">⬇️ Ekspòte CSV</a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:16px">
      <div class="kard kb"><div class="ki">📧</div><div class="kv"><?= $nlStats['total'] ?></div><div class="kl">Total Abonè</div></div>
      <div class="kard kg"><div class="ki">✅</div><div class="kv"><?= $nlStats['active'] ?></div><div class="kl">Aktif</div></div>
    </div>

    <div class="kard" style="padding:0;overflow:hidden">
      <div style="overflow-x:auto">
      <table style="width:100%;min-width:500px;border-collapse:collapse;font-size:12.5px">
        <thead>
          <tr style="background:var(--s2);border-bottom:1px solid var(--b2)">
            <th style="padding:10px 14px;text-align:left;color:var(--tx3)">Imel</th>
            <th style="padding:10px 14px;text-align:left;color:var(--tx3)">Non</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Lang</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Estati</th>
            <th style="padding:10px 14px;text-align:center;color:var(--tx3)">Dat</th>
          </tr>
        </thead>
        <tbody>
        <?php if(empty($newsletterSubs)): ?>
          <tr><td colspan="5" style="padding:30px;text-align:center;color:var(--tx3)">Pa gen abonè newsletter ankò.</td></tr>
        <?php endif; ?>
        <?php foreach($newsletterSubs as $ns): ?>
          <tr style="border-bottom:1px solid var(--b1)">
            <td style="padding:10px 14px;font-family:'DM Mono',monospace;font-size:11.5px"><?= esc($ns['email']) ?></td>
            <td style="padding:10px 14px;color:var(--tx2)"><?= esc($ns['name'] ?? '—') ?></td>
            <td style="padding:10px 14px;text-align:center"><span style="background:rgba(99,102,241,.12);color:#818cf8;padding:2px 6px;border-radius:4px;font-size:11px"><?= esc(strtoupper($ns['lang'] ?? 'ht')) ?></span></td>
            <td style="padding:10px 14px;text-align:center">
              <?php if($ns['is_active']): ?>
                <span style="background:rgba(16,185,129,.12);color:var(--green2);padding:2px 8px;border-radius:5px;font-size:11px">✅</span>
              <?php else: ?>
                <span style="background:rgba(107,114,128,.12);color:var(--tx3);padding:2px 8px;border-radius:5px;font-size:11px">⏸</span>
              <?php endif; ?>
            </td>
            <td style="padding:10px 14px;text-align:center;font-size:11px;color:var(--tx3)"><?= date('d/m/Y', strtotime($ns['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div><!-- /p-newsletter -->

  </div><!-- /content -->
</div><!-- /main -->
</div><!-- /shell -->

<!-- ══════════════════ MODALS ══════════════════ -->

<!-- FRAUD: BAN USER -->
<div class="ov" id="m-fraud-ban" onclick="if(event.target===this)cm('m-fraud-ban')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:440px">
    <div class="mh">
      <div class="mt2">🚫 Bloke Itilizatè — Fwòd</div>
      <button class="mc" onclick="cm('m-fraud-ban')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="fraud_ban_user">
      <input type="hidden" name="panel" value="fraud">
      <input type="hidden" name="target_uid" id="fraud-ban-uid">
      <div class="mb">
        <div class="al al-w" style="margin-bottom:12px">⚠️ Itilizatè: <strong id="fraud-ban-name"></strong> pap ka konekte ankò.</div>
        <div class="fg">
          <label class="fl">Rezon</label>
          <input class="fi" name="reason" type="text" value="Aktivite sispèk — deteksyon fwòd" required>
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-fraud-ban')">Anile</button>
        <button type="submit" class="btn btn-d">🚫 Bloke Itilizatè</button>
      </div>
    </form>
  </div>
</div>

<!-- REJECT REVIEW -->
<div class="ov" id="m-reject-review" onclick="if(event.target===this)cm('m-reject-review')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:440px">
    <div class="mh">
      <div class="mt2">🚫 Rejte Review</div>
      <button class="mc" onclick="cm('m-reject-review')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="reject_review">
      <input type="hidden" name="panel" value="reviews">
      <input type="hidden" name="review_id" id="modal-reject-review-id">
      <div class="mb">
        <div class="al al-w" style="margin-bottom:12px">⚠️ Review sa a pap parèt piblikman sou pwodui a.</div>
        <div class="fg">
          <label class="fl">Rezon reji (opsyonèl)</label>
          <input class="fi" name="reject_reason" type="text"
                 placeholder="Ex: Kontenin ennapwopriye, spam, fo evalyasyon...">
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-reject-review')">Anile</button>
        <button type="submit" class="btn btn-d">🚫 Konfime Reji</button>
      </div>
    </form>
  </div>
</div>

<!-- BAN -->
<div class="ov" id="m-ban" onclick="if(event.target===this)cm('m-ban')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🚫 Bloquer l'utilisateur</div><button class="mc" onclick="cm('m-ban')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="ban_user"><input type="hidden" name="panel" value="users">
    <input type="hidden" name="user_id" id="ban-uid">
    <div class="mb">
      <div class="al al-w">⚠️ L'utilisateur sera suspendu et notifié.</div>
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Utilisateur: <strong id="ban-name"></strong></p>
      <div class="fg"><label class="fl">Raison</label><input class="fi" name="reason" type="text" placeholder="Ex: Fraude, violation des règles..." required></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-ban')">Annuler</button><button type="submit" class="btn btn-d">🚫 Confirmer</button></div>
  </form>
</div></div>

<!-- UNBAN -->
<div class="ov" id="m-unban" onclick="if(event.target===this)cm('m-unban')"><div class="modal" onclick="event.stopPropagation()" style="max-width:400px">
  <div class="mh"><div class="mt2">✅ Débloquer</div><button class="mc" onclick="cm('m-unban')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="unban_user"><input type="hidden" name="panel" value="users">
    <input type="hidden" name="user_id" id="unban-uid">
    <div class="mb" style="text-align:center;padding:20px">
      <div style="font-size:34px;margin-bottom:9px">✅</div>
      <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Débloquer <span id="unban-name"></span>?</div>
      <div style="font-size:12px;color:var(--tx2)">Le compte sera réactivé et l'utilisateur notifié.</div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-unban')">Annuler</button><button type="submit" class="btn btn-s">✅ Débloquer</button></div>
  </form>
</div></div>

<!-- RESET MDP -->
<div class="ov" id="m-reset" onclick="if(event.target===this)cm('m-reset')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🔑 Réinitialiser le mot de passe</div><button class="mc" onclick="cm('m-reset')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="panel" value="users">
    <input type="hidden" name="user_id" id="reset-uid">
    <div class="mb">
      <div class="al al-i">🔔 L'utilisateur sera notifié sur la plateforme.</div>
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Utilisateur: <strong id="reset-name"></strong></p>
      <div class="fg"><label class="fl">Nouveau mot de passe</label><input class="fi" name="new_password" type="password" placeholder="Minimum 8 caractères..." required minlength="8"></div>
      <div class="fg"><label class="fl">Confirmer</label><input class="fi" id="reset-c" type="password" placeholder="Répéter..." required minlength="8"></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-reset')">Annuler</button><button type="submit" class="btn btn-p" onclick="return chkP()">🔑 Mettre à jour</button></div>
  </form>
</div></div>

<!-- USER DETAIL -->
<div class="ov" id="m-ud" onclick="if(event.target===this)cm('m-ud')"><div class="modal" onclick="event.stopPropagation()" style="max-width:480px">
  <div class="mh"></div>
  <div class="mb"></div>
</div></div>

<!-- DELETE USER -->
<div class="ov" id="m-del" onclick="if(event.target===this)cm('m-del')"><div class="modal" onclick="event.stopPropagation()" style="max-width:390px">
  <div class="mh"><div class="mt2">🗑️ Supprimer l'utilisateur</div><button class="mc" onclick="cm('m-del')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="panel" value="users">
    <input type="hidden" name="user_id" id="del-uid">
    <div class="mb" style="text-align:center;padding:22px 16px">
      <div style="font-size:34px;margin-bottom:9px">🗑️</div>
      <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Supprimer <span id="del-name"></span>?</div>
      <div style="font-size:12px;color:var(--tx2);margin-bottom:10px">Toutes les données seront perdues définitivement.</div>
      <div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:6px;padding:7px;font-size:11.5px;color:var(--red2)">⚠️ Action <strong>irréversible</strong></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-del')">Annuler</button><button type="submit" class="btn btn-d">🗑️ Supprimer</button></div>
  </form>
</div></div>

<!-- SELLER DETAIL -->
<div class="ov" id="m-sd" onclick="if(event.target===this)cm('m-sd')"><div class="modal" onclick="event.stopPropagation()" style="max-width:560px">
  <div class="mh"></div>
  <div class="mb"></div>
</div></div>

<!-- APPROVE SELLER -->
<div class="ov" id="m-approve" onclick="if(event.target===this)cm('m-approve')"><div class="modal" onclick="event.stopPropagation()" style="max-width:400px">
  <div class="mh"><div class="mt2">✅ Approuver le vendeur</div><button class="mc" onclick="cm('m-approve')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="approve_seller"><input type="hidden" name="panel" value="sellers">
    <input type="hidden" name="seller_id" id="app-sid">
    <div class="mb" style="text-align:center;padding:20px">
      <div style="font-size:34px;margin-bottom:9px">🎉</div>
      <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Approuver <span id="app-sn"></span>?</div>
      <div style="font-size:12px;color:var(--tx2)">Le vendeur sera notifié et pourra commencer à vendre.</div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-approve')">Annuler</button><button type="submit" class="btn btn-s">✅ Approuver</button></div>
  </form>
</div></div>

<!-- REJECT SELLER -->
<div class="ov" id="m-reject" onclick="if(event.target===this)cm('m-reject')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">❌ Rejeter la demande</div><button class="mc" onclick="cm('m-reject')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="reject_seller"><input type="hidden" name="panel" value="sellers">
    <input type="hidden" name="seller_id" id="rej-sid">
    <div class="mb">
      <div class="al al-w">Le vendeur sera notifié avec la raison du rejet.</div>
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Boutique: <strong id="rej-sn"></strong></p>
      <div class="fg"><label class="fl">Raison du rejet</label><textarea class="fta" name="reason" placeholder="Ex: Documents illisibles, informations incomplètes..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-reject')">Annuler</button><button type="submit" class="btn btn-d">❌ Rejeter</button></div>
  </form>
</div></div>

<!-- BLOCK SELLER -->
<div class="ov" id="m-block" onclick="if(event.target===this)cm('m-block')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🚫 Bloquer le vendeur</div><button class="mc" onclick="cm('m-block')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="block_seller"><input type="hidden" name="panel" value="sellers">
    <input type="hidden" name="seller_id" id="blk-sid">
    <div class="mb">
      <div class="al al-e">⚠️ Tous les produits de cette boutique seront masqués.</div>
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Boutique: <strong id="blk-sn"></strong></p>
      <div class="fg"><label class="fl">Raison</label><textarea class="fta" name="reason" placeholder="Raison détaillée..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-block')">Annuler</button><button type="submit" class="btn btn-d">🚫 Bloquer</button></div>
  </form>
</div></div>

<!-- UNBLOCK SELLER -->
<div class="ov" id="m-unblock" onclick="if(event.target===this)cm('m-unblock')"><div class="modal" onclick="event.stopPropagation()" style="max-width:400px">
  <div class="mh"><div class="mt2">✅ Débloquer le vendeur</div><button class="mc" onclick="cm('m-unblock')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="unblock_seller"><input type="hidden" name="panel" value="sellers">
    <input type="hidden" name="seller_id" id="ubk-sid">
    <div class="mb" style="text-align:center;padding:20px">
      <div style="font-size:34px;margin-bottom:9px">✅</div>
      <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Débloquer <span id="ubk-sn"></span>?</div>
      <div style="font-size:12px;color:var(--tx2)">La boutique sera réactivée et le vendeur notifié.</div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-unblock')">Annuler</button><button type="submit" class="btn btn-s">✅ Débloquer</button></div>
  </form>
</div></div>

<!-- UPDATE ORDER -->
<div class="ov" id="m-order-upd" onclick="if(event.target===this)cm('m-order-upd')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">✏️ Mettre à jour la commande</div><button class="mc" onclick="cm('m-order-upd')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="update_order"><input type="hidden" name="panel" value="orders">
    <input type="hidden" name="order_id" id="uo-id">
    <div class="mb">
      <div class="al al-i">📲 Le client sera notifié automatiquement sur la plateforme.</div>
      <div class="fg"><label class="fl">Nouveau statut</label>
        <select class="fse" name="status" id="uo-st">
          <option value="PROCESSING">🔄 En préparation</option>
          <option value="SHIPPED">🚚 En livraison</option>
          <option value="DELIVERED">✅ Livrée</option>
          <option value="CANCELLED">❌ Annulée</option>
        </select>
      </div>
      <div class="fg"><label class="fl">Date de livraison estimée</label><input class="fi" name="delivery_date" id="uo-eta" type="date"></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-order-upd')">Annuler</button><button type="submit" class="btn btn-p">💾 Mettre à jour</button></div>
  </form>
</div></div>

<!-- ORDER DETAIL -->
<div class="ov" id="m-od" onclick="if(event.target===this)cm('m-od')"><div class="modal" onclick="event.stopPropagation()" style="max-width:620px">
  <div class="mh" style="justify-content:space-between">
    <div class="mt2">📦 Detay Kòmand</div>
    <button class="mc" onclick="cm('m-od')">×</button>
  </div>
  <div class="mb" id="od-b"></div>
  <div class="mf"><button class="btn btn-g" onclick="cm('m-od')">Fèmen</button></div>
</div></div>

<!-- REJECT WITHDRAWAL -->
<div class="ov" id="m-rw" onclick="if(event.target===this)cm('m-rw')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">❌ Rejeter le retrait</div><button class="mc" onclick="cm('m-rw')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="reject_withdrawal"><input type="hidden" name="panel" value="withdrawals">
    <input type="hidden" name="withdrawal_id" id="rw-id">
    <div class="mb">
      <div class="al al-w">Le vendeur sera notifié.</div>
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Boutique: <strong id="rw-n"></strong></p>
      <div class="fg"><label class="fl">Note / raison</label><textarea class="fta" name="admin_note" placeholder="Raison du rejet..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-rw')">Annuler</button><button type="submit" class="btn btn-d">❌ Rejeter</button></div>
  </form>
</div></div>

<!-- BLOCK PRODUCT -->
<div class="ov" id="m-bp" onclick="if(event.target===this)cm('m-bp')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🚫 Bloquer le produit</div><button class="mc" onclick="cm('m-bp')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="block_product"><input type="hidden" name="panel" value="products">
    <input type="hidden" name="product_id" id="bp-id">
    <div class="mb">
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Produit: <strong id="bp-n"></strong></p>
      <div class="fg"><label class="fl">Raison</label><input class="fi" name="reason" type="text" placeholder="Ex: Contenu inapproprié..." required></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-bp')">Annuler</button><button type="submit" class="btn btn-d">🚫 Bloquer</button></div>
  </form>
</div></div>

<!-- BROADCAST -->
<div class="ov" id="m-broadcast" onclick="if(event.target===this)cm('m-broadcast')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">📢 Message groupé</div><button class="mc" onclick="cm('m-broadcast')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="send_notification"><input type="hidden" name="panel" value="users"><input type="hidden" name="target_user_id" value="all">
    <div class="mb">
      <div class="al al-i">📨 Envoyé à tous les utilisateurs actifs comme notification plateforme.</div>
      <div class="fg"><label class="fl">Titre</label><input class="fi" name="notif_title" type="text" placeholder="Titre..." required></div>
      <div class="fg"><label class="fl">Message</label><textarea class="fta" name="notif_body" placeholder="Contenu..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-broadcast')">Annuler</button><button type="submit" class="btn btn-p">📢 Envoyer à tous</button></div>
  </form>
</div></div>

<!-- LOGOUT -->
<div class="ov" id="m-logout" onclick="if(event.target===this)cm('m-logout')"><div class="modal" onclick="event.stopPropagation()" style="max-width:360px">
  <div class="mh"><div class="mt2">⏻ Déconnexion</div><button class="mc" onclick="cm('m-logout')">×</button></div>
  <div class="mb" style="text-align:center;padding:20px">
    <div style="font-size:34px;margin-bottom:9px">👋</div>
    <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">Déconnecter votre session?</div>
    <div style="font-size:12px;color:var(--tx2)">Vous serez redirigé vers la page de connexion.</div>
  </div>
  <div class="mf" style="justify-content:center;gap:8px">
    <button class="btn btn-g" style="min-width:90px" onclick="cm('m-logout')">Annuler</button>
    <a href="<?= SITE_URL ?>/backend/auth/logout.php" class="btn btn-d" style="min-width:110px">⏻ Déconnecter</a>
  </div>
</div></div>

<!-- DELETE ORDERS -->
<div class="ov" id="m-del-orders" onclick="if(event.target===this)cm('m-del-orders')">
  <div class="modal" onclick="event.stopPropagation()" style="max-width:420px">
    <div class="mh">
      <div class="mt2">🗑️ Efase Kòmand Seleksyone</div>
      <button class="mc" onclick="cm('m-del-orders')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="delete_orders">
      <input type="hidden" name="panel" value="gestion">
      <input type="hidden" name="order_ids" id="del-orders-ids">
      <div class="mb" style="text-align:center;padding:20px 16px">
        <div style="font-size:34px;margin-bottom:9px">🗑️</div>
        <div style="font-size:14px;font-weight:700;color:#fff;margin-bottom:5px">
          Efase <span id="del-orders-count">0</span> kòmand?
        </div>
        <div style="font-size:12px;color:var(--tx2);margin-bottom:12px">
          Sèlman kòmand <span class="b ba">DELIVERED</span> ak <span class="b bb">CANCELLED</span> ka efase.
        </div>
        <div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:6px;padding:8px;font-size:11.5px;color:var(--red2)">
          ⚠️ Aksyon sa a <strong>ireversib</strong> — done yo pral pèdi pou toujou.
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn btn-g" onclick="cm('m-del-orders')">Anile</button>
        <button type="submit" class="btn btn-d">🗑️ Wi, efase yo</button>
      </div>
    </form>
  </div>
</div>

<div id="toast"><span id="tico">✅</span><span id="tmsg">Message</span></div>

<script>
const pTitles={overview:['Vue d\'ensemble','📊'],users:['Utilisateurs','👥'],sellers:['Vendeurs','🏪'],orders:['Commandes','📦'],gestion:['Gestion Commande','⚙️'],products:['Produits','🛒'],stock:['Alèt Stock','📉'],withdrawals:['Retraits','💰'],shipping:['Jesyon Livrezon','🚚'],notifications:['Notifications','🔔'],logs:['Journaux Admin','📋'],coupons:['Jesyon Koupon','🎟️'],newsletter:['Newsletter','📧']};

// ── Fraud JS helpers ──
function fdTab(tab){
    document.getElementById('fd-alerts').style.display   = tab==='alerts'?'block':'none';
    document.getElementById('fd-suspects').style.display = tab==='suspects'?'block':'none';
    document.getElementById('fdt-alerts').style.cssText   += tab==='alerts'  ?';color:var(--blue);border-bottom:2px solid var(--blue)'   :';color:var(--tx3);border-bottom:2px solid transparent';
    document.getElementById('fdt-suspects').style.cssText += tab==='suspects'?';color:var(--blue);border-bottom:2px solid var(--blue)'   :';color:var(--tx3);border-bottom:2px solid transparent';
}
function fdOpenBan(uid, name){
    document.getElementById('fraud-ban-uid').value = uid;
    document.getElementById('fraud-ban-name').textContent = name;
    om('m-fraud-ban');
}
// Wire up reject-review modal
function openRejectReview(rid){
    document.getElementById('modal-reject-review-id').value = rid;
    om('m-reject-review');
}
function szEdit(z){
  document.getElementById('ez-id').value    = z.id;
  document.getElementById('ez-city').value  = z.city  || '';
  document.getElementById('ez-price').value = z.price || '';
  document.getElementById('ez-days').value  = z.delivery_days || '3-5';
  const sel = document.getElementById('ez-dept');
  for(let o of sel.options){ if(o.value === (z.department||'')) { o.selected=true; break; } }
  om('m-edit-zone');
}
function szDelete(id, name){
  if(!confirm('Ou vle efase zòn "'+name+'" a? Aksyon sa pa ka defèt.')) return;
  sf({action:'delete_shipping_zone', sz_id:id, panel:'shipping'});
}
function go(id,title,icon){
  document.querySelectorAll('.panel').forEach(p=>p.classList.remove('active'));
  document.querySelectorAll('.ni').forEach(b=>b.classList.remove('active'));
  const p=document.getElementById('p-'+id);if(p)p.classList.add('active');
  document.querySelectorAll('.ni').forEach(b=>{if((b.getAttribute('onclick')||'').includes("'"+id+"'"))b.classList.add('active');});
  document.getElementById('ptitle').textContent=title;
  document.getElementById('pico').textContent=icon;
  history.replaceState(null,'','?panel='+id);
  closeND();
}
// Init
const cp=new URLSearchParams(location.search).get('panel')||'overview';
// Retire tout active PHP te mete, epi rele go() pou aktive bon panel la
document.querySelectorAll('.panel').forEach(p=>p.classList.remove('active'));
document.querySelectorAll('.ni').forEach(b=>b.classList.remove('active'));

function toggleCoupType(){
  const t=document.getElementById('coup-type').value;
  document.getElementById('coup-pct-fg').style.display=t==='percent'?'':'none';
  document.getElementById('coup-val-fg').style.display=t==='fixed'?'':'none';
}
if(pTitles[cp]){
  go(cp, pTitles[cp][0], pTitles[cp][1]);
} else {
  go('overview',"Vue d'ensemble",'📊');
}

function stab(btn,pid){
  const con=btn.closest('.panel')||document.body;
  con.querySelectorAll('.tab').forEach(b=>b.classList.remove('active'));
  con.querySelectorAll('.tp').forEach(p=>p.classList.remove('active'));
  btn.classList.add('active');
  const el=document.getElementById(pid);if(el)el.classList.add('active');
}

function om(id){const el=document.getElementById(id);if(el)el.classList.add('open');}
function cm(id){const el=document.getElementById(id);if(el)el.classList.remove('open');}

function tgND(){document.getElementById('nd').classList.toggle('open');}
function closeND(){document.getElementById('nd').classList.remove('open');}
document.addEventListener('click',e=>{if(!e.target.closest('#nbell')&&!e.target.closest('#nd'))closeND();});

// ── Users ──
function oBan(uid,name){document.getElementById('ban-uid').value=uid;document.getElementById('ban-name').textContent=name;om('m-ban');}
function oUnban(uid,name){document.getElementById('unban-uid').value=uid;document.getElementById('unban-name').textContent=name;om('m-unban');}
function oReset(uid,name){document.getElementById('reset-uid').value=uid;document.getElementById('reset-name').textContent=name;om('m-reset');}
function chkP(){
  const p1=document.querySelector('#m-reset [name=new_password]').value;
  const p2=document.getElementById('reset-c').value;
  if(p1!==p2){toast('⚠️ Mots de passe différents','e');return false;}return true;
}
// ════════════════════════════════════════════════════════════
//  MODAL DETAY ITILIZATÈ — Navigation Anvan/Apre + Foto/Avatar
// ════════════════════════════════════════════════════════════

let _udList  = [];
let _udIndex = 0;
let _sdList  = [];
let _sdIndex = 0;

function _buildUDList() {
  const rows = document.querySelectorAll('#p-users [data-id]');
  _udList = Array.from(rows).map(tr => {
    const btn = tr.querySelector('button[data-u]');
    if (!btn) return null;
    try { return JSON.parse(btn.dataset.u); } catch(e) { return null; }
  }).filter(Boolean);
}

function _buildSDList() {
  const rows = document.querySelectorAll('#p-sellers [data-id]');
  _sdList = Array.from(rows).map(tr => {
    const btn = tr.querySelector('button[data-s]');
    if (!btn) return null;
    try { return JSON.parse(btn.dataset.s); } catch(e) { return null; }
  }).filter(Boolean);
}

function _avatarColors() {
  return ['#4361ee','#10b981','#f59e0b','#8b5cf6','#ef4444','#f97316','#06b6d4','#ec4899'];
}
function _getColor(id) {
  const p = _avatarColors();
  return p[Math.abs((id||'').split('').reduce((a,c)=>a+c.charCodeAt(0),0)) % p.length];
}
function _initials(prenom, name) {
  return ((prenom||'?').charAt(0) + (name||'?').charAt(0)).toUpperCase();
}
function _timeAgo(dt) {
  if (!dt) return '—';
  return new Date(dt).toLocaleDateString('fr-FR', {day:'2-digit', month:'short', year:'numeric'});
}
function _infoRow(icon, label, value, accent) {
  const col = accent ? `color:${accent};font-weight:700` : 'color:var(--tx)';
  return `
  <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--b1)">
    <div style="width:34px;height:34px;border-radius:9px;background:var(--s2);border:1px solid var(--b1);display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0">${icon}</div>
    <div style="flex:1;min-width:0">
      <div style="font-size:9px;text-transform:uppercase;letter-spacing:1px;color:var(--tx3);font-weight:800;margin-bottom:1px">${label}</div>
      <div style="font-size:13px;${col};word-break:break-word;overflow-wrap:anywhere">${value||'—'}</div>
    </div>
  </div>`;
}
function _badge(cls, text) {
  return `<span class="b ${cls}" style="font-size:10px">${text}</span>`;
}

function oUD(u, listOverride) {
  if (listOverride) {
    _udList = listOverride;
  } else if (!_udList.length) {
    _buildUDList();
  }
  _udIndex = _udList.findIndex(x => x.id === u.id);
  if (_udIndex === -1) { _udIndex = 0; _udList = [u]; }
  _renderUD();
}

function _renderUD() {
  const u = _udList[_udIndex];
  if (!u) return;
  const total    = _udList.length;
  const current  = _udIndex + 1;
  const bg       = _getColor(u.id);
  const init     = _initials(u.prenom, u.name);
  const fullName = ((u.prenom||'') + ' ' + (u.name||'')).trim() || '—';
  const hasPhoto = !!(u.photo || u.avatar || u.profile_photo);
  const photoUrl = u.photo || u.avatar || u.profile_photo || '';
  const roleCls  = u.role==='SELLER' ? 'bs' : u.role==='ADMIN' ? 'bb' : 'ba';
  const statCls  = u.is_banned ? 'bb' : 'ba';
  const emailCls = u.email_verified ? 'ba' : 'bg2';
  const prevBtn = `<button onclick="_udNav(-1)" style="display:none" ${current<=1?'disabled':''}>◄ Anvan</button>`;
  const nextBtn = `<button onclick="_udNav(1)"  style="display:none" ${current>=total?'disabled':''}>Apre ►</button>`;
  const counter  = `<span style="font-size:11px;font-weight:700;color:var(--tx3);font-family:'JetBrains Mono',monospace">${current} / ${total}</span>`;
  const avatarHTML = hasPhoto ? `<img src="${photoUrl}" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid ${bg};box-shadow:0 6px 20px rgba(0,0,0,.2);cursor:zoom-in" onclick="adminLightbox(['${photoUrl}'])" onerror="this.style.display='none';document.getElementById('ud-av-fallback').style.display='flex'">` : '';
  const fallbackDisplay = hasPhoto ? 'none' : 'flex';
  const infoRows = [
    _infoRow('📧', 'Email', u.email, 'var(--blue2)'),
    _infoRow('📞', 'Telefòn', u.telephone || '—'),
    _infoRow('🌍', 'Peyi', u.pays || '—'),
    _infoRow('🏙️', 'Vil', u.vil || '—'),
    _infoRow('📅', 'Enskripsyon', _timeAgo(u.created_at)),
    _infoRow('🛒', 'Achte total', (u.total_items_purchased||0) + ' atik', 'var(--gold2)'),
    u.is_banned ? _infoRow('🚫', 'Rezon ban', u.ban_reason || '—', 'var(--red2)') : '',
  ].join('');
  const actHTML = `
    <button class="btn btn-w btn-sm" onclick="cm('m-ud');oReset('${u.id}','${fullName.replace(/'/g,"\\'")}')">🔑 Reset MDP</button>
    ${!u.is_banned
      ? `<button class="btn btn-d btn-sm" onclick="cm('m-ud');oBan('${u.id}','${fullName.replace(/'/g,"\\'")}')">🚫 Bannir</button>`
      : `<button class="btn btn-s btn-sm" onclick="cm('m-ud');sf({action:'unban_user',user_id:'${u.id}',panel:'users'})">✅ Debloke</button>`
    }
    ${u.role!=='ADMIN' ? `<button class="btn btn-del btn-sm" onclick="cm('m-ud');oDel('${u.id}','${fullName.replace(/'/g,"\\'")}')">🗑️ Siprime</button>` : ''}
  `;
  const el = document.getElementById('m-ud');
  if (!el) return;
  el.querySelector('.mh').innerHTML = `
    <div style="display:flex;align-items:center;gap:8px">
      <span style="font-size:16px">👤</span>
      <div class="mt2" style="font-size:13px">Pwofil Itilizatè</div>
    </div>
    <div style="display:flex;align-items:center;gap:7px">
      <button class="mc" onclick="cm('m-ud')">×</button>
    </div>
  `;
  el.querySelector('.mb').innerHTML = `
    <div style="display:flex;flex-direction:column;align-items:center;padding:24px 20px 18px;border-bottom:1.5px solid var(--b1);background:linear-gradient(135deg,rgba(67,97,238,.05),rgba(76,201,240,.03))">
      <div style="position:relative;margin-bottom:12px">
        ${avatarHTML}
        <div id="ud-av-fallback" style="width:72px;height:72px;border-radius:50%;background:${bg};display:${fallbackDisplay};align-items:center;justify-content:center;font-size:26px;font-weight:800;color:#fff;box-shadow:0 6px 20px rgba(0,0,0,.2)">${init}</div>
        <div style="position:absolute;bottom:2px;right:2px;width:16px;height:16px;border-radius:50%;background:${u.is_banned?'var(--red)':'var(--green)'};border:2px solid var(--s1);box-shadow:0 0 6px ${u.is_banned?'var(--red)':'var(--green)'}"></div>
      </div>
      <div style="font-size:17px;font-weight:800;color:var(--tx);text-align:center;letter-spacing:-.3px">${fullName}</div>
      <div style="font-size:10px;color:var(--tx3);font-family:'JetBrains Mono',monospace;margin-top:3px">#${(u.id||'').substring(0,8)}</div>
      <div style="display:flex;gap:6px;margin-top:9px;flex-wrap:wrap;justify-content:center">
        ${_badge(roleCls, u.role||'—')}
        ${_badge(statCls, u.is_banned ? '🚫 Banni' : '✅ Aktif')}
        ${_badge(emailCls, u.email_verified ? '📧 Verifye' : '📧 Pa verifye')}
      </div>
    </div>
    <div style="padding:6px 20px 4px">${infoRows}</div>
    <div style="padding:13px 20px 16px;border-top:1.5px solid var(--b1);display:flex;gap:7px;flex-wrap:wrap">${actHTML}</div>
  `;
  om('m-ud');
}

function _udNav(dir) {
  const next = _udIndex + dir;
  if (next < 0 || next >= _udList.length) return;
  _udIndex = next;
  _renderUD();
}
function oDel(uid,name){document.getElementById('del-uid').value=uid;document.getElementById('del-name').textContent=name;om('m-del');}

// ── Sellers ──
function oApprove(sid,name){document.getElementById('app-sid').value=sid;document.getElementById('app-sn').textContent=name;om('m-approve');}
function oReject(sid,name){document.getElementById('rej-sid').value=sid;document.getElementById('rej-sn').textContent=name;om('m-reject');}
function oBlock(sid,name){document.getElementById('blk-sid').value=sid;document.getElementById('blk-sn').textContent=name;om('m-block');}
function oUnblock(sid,name){document.getElementById('ubk-sid').value=sid;document.getElementById('ubk-sn').textContent=name;om('m-unblock');}
function oSD(s, listOverride) {
  if (listOverride) {
    _sdList = listOverride;
  } else if (!_sdList.length) {
    _buildSDList();
  }
  _sdIndex = _sdList.findIndex(x => x.id === s.id);
  if (_sdIndex === -1) { _sdIndex = 0; _sdList = [s]; }
  _renderSD();
}

function _renderSD() {
  const s = _sdList[_sdIndex];
  if (!s) return;
  const total     = _sdList.length;
  const current   = _sdIndex + 1;
  const sc        = _getColor(s.id);
  const storeInit = (s.store_name||'??').substring(0,2).toUpperCase();
  const ownerName = ((s.prenom||'') + ' ' + (s.name||'')).trim() || '—';
  const hasLogo   = !!(s.logo || s.store_logo || s.cover_photo || s.avatar);
  const logoUrl   = s.logo || s.store_logo || s.cover_photo || s.avatar || '';
  const statusBadge = {'APPROVED':'ba','PENDING':'bp','REJECTED':'bb','BLOCKED':'bb'}[s.status]||'bg2';
  const docBadge    = {'NONE':'bg2','PENDING':'bp','APPROVED':'ba','REJECTED':'bb'}[s.doc_status]||'bg2';
  const prevBtn = `<button onclick="_sdNav(-1)" style="display:none" ${current<=1?'disabled':''}>◄ Anvan</button>`;
  const nextBtn = `<button onclick="_sdNav(1)"  style="display:none" ${current>=total?'disabled':''}>Apre ►</button>`;
  const counter   = `<span style="font-size:11px;font-weight:700;color:var(--tx3);font-family:'JetBrains Mono',monospace">${current} / ${total}</span>`;
  const logoHTML  = hasLogo ? `<img src="${logoUrl}" style="width:72px;height:72px;border-radius:16px;object-fit:cover;border:2px solid ${sc};box-shadow:0 6px 20px rgba(0,0,0,.2);cursor:zoom-in" onclick="adminLightbox(['${logoUrl}'])" onerror="this.style.display='none';document.getElementById('sd-av-fallback').style.display='flex'">` : '';
  const fbDisplay = hasLogo ? 'none' : 'flex';
  const infoRows = [
    _infoRow('📧', 'Email', s.email, 'var(--blue2)'),
    _infoRow('📞', 'Telefòn', s.telephone || '—'),
    _infoRow('💸', 'Komisyon', (s.commission_rate||0) + '%'),
    _infoRow('📦', 'Pwodui', (s.total_products||0) + ' pwodui', 'var(--tx)'),
    _infoRow('💰', 'Balance', 'HTG ' + parseFloat(s.balance||0).toLocaleString('fr-HT'), 'var(--gold2)'),
    _infoRow('📅', 'Enskripsyon', s.id ? '#'+s.id : 'N/A'),
    s.description ? _infoRow('💬', 'Deskripsyon', (s.description||'').substring(0,100) + '…') : '',
    s.block_reason ? _infoRow('🚫', 'Rezon blokaj', s.block_reason, 'var(--red2)') : '',
    s.rejection_reason ? _infoRow('❌', 'Dènye reji', s.rejection_reason, 'var(--ora)') : '',
  ].join('');
  const actHTML = `
    ${s.status==='PENDING' ? `
      <button class="btn btn-s btn-sm" onclick="cm('m-sd');oApprove('${s.id}','${(s.store_name||'').replace(/'/g,"\\'")}')">✅ Apwouve</button>
      <button class="btn btn-d btn-sm" onclick="cm('m-sd');oReject('${s.id}','${(s.store_name||'').replace(/'/g,"\\'")}')">❌ Rejte</button>
    ` : ''}
    ${s.status==='APPROVED' ? `<button class="btn btn-d btn-sm" onclick="cm('m-sd');oBlock('${s.id}','${(s.store_name||'').replace(/'/g,"\\'")}')">🚫 Bloke</button>` : ''}
    ${s.status==='BLOCKED' ? `<button class="btn btn-s btn-sm" onclick="cm('m-sd');oUnblock('${s.id}','${(s.store_name||'').replace(/'/g,"\\'")}')">✅ Debloke</button>` : ''}
    <a href="seller_detail.php?seller_id=${s.id}" target="_blank" class="btn btn-w btn-sm">📋 Dosye konplè</a>
  `;
  const el = document.getElementById('m-sd');
  if (!el) return;
  el.querySelector('.mh').innerHTML = `
    <div style="display:flex;align-items:center;gap:8px">
      <span style="font-size:16px">🏪</span>
      <div class="mt2" style="font-size:13px">Detay Boutik</div>
    </div>
    <div style="display:flex;align-items:center;gap:7px">
      <button class="mc" onclick="cm('m-sd')">×</button>
    </div>
  `;
  el.querySelector('.mb').innerHTML = `
    <div style="display:flex;flex-direction:column;align-items:center;padding:24px 20px 18px;border-bottom:1.5px solid var(--b1);background:linear-gradient(135deg,rgba(114,9,183,.05),rgba(255,183,3,.03))">
      <div style="position:relative;margin-bottom:12px">
        ${logoHTML}
        <div id="sd-av-fallback" style="width:72px;height:72px;border-radius:16px;background:linear-gradient(135deg,${sc},${sc}cc);display:${fbDisplay};align-items:center;justify-content:center;font-size:22px;font-weight:800;color:#fff;letter-spacing:-1px;box-shadow:0 6px 20px rgba(0,0,0,.2)">${storeInit}</div>
        <div style="position:absolute;bottom:-3px;right:-3px;padding:2px 7px;border-radius:99px;font-size:9px;font-weight:700;background:${s.status==='APPROVED'?'var(--green)':s.status==='PENDING'?'var(--gold2)':'var(--red)'};color:#fff;border:2px solid var(--s1);font-family:'JetBrains Mono',monospace">
          ${s.status==='APPROVED'?'●':s.status==='PENDING'?'⏳':'✕'}
        </div>
      </div>
      <div style="font-size:17px;font-weight:800;color:var(--tx);text-align:center;letter-spacing:-.3px">${s.store_name||'—'}</div>
      <div style="font-size:11px;color:var(--tx3);margin-top:3px">👤 ${ownerName}</div>
      <div style="display:flex;gap:6px;margin-top:9px;flex-wrap:wrap;justify-content:center">
        ${_badge(statusBadge, s.status||'—')}
        ${_badge(docBadge, '📄 Doc: ' + (s.doc_status||'—'))}
        ${_badge(s.registration_fee_paid ? 'ba' : 'bp', s.registration_fee_paid ? '💰 Frais payé' : '⏳ Frais attente')}
        ${s.business_video ? _badge('bs', '📹 Vidéo ✅') : ''}
      </div>
    </div>
    <div style="padding:6px 20px 4px">${infoRows}</div>
    <div style="padding:13px 20px 16px;border-top:1.5px solid var(--b1);display:flex;gap:7px;flex-wrap:wrap">${actHTML}</div>
  `;
  om('m-sd');
}

function _sdNav(dir) {
  const next = _sdIndex + dir;
  if (next < 0 || next >= _sdList.length) return;
  _sdIndex = next;
  _renderSD();
}

// ── Orders ──
// Tout kòmand yo pou navigasyon ◀▶
const odAllOrders = <?php
  $navOrders = [];
  foreach($orders as $o2){
    $navOrders[] = [
      'id'             => $o2['id'],
      'order_number'   => $o2['order_number'] ?? null,
      'cn'             => $o2['cn'] ?? '',
      'cp'             => $o2['cp'] ?? '',
      'ce'             => $o2['ce'] ?? '',
      'total'          => $o2['total'],
      'status'         => $o2['status'],
      'payment_status' => $o2['payment_status'],
      'payment_method' => $o2['payment_method'] ?? null,
      'delivery_date'  => $o2['delivery_date']  ?? null,
      'created_at'     => $o2['created_at']     ?? null,
      // Adrese livrezon konplè
      'addr_full_name' => $o2['addr_full_name']  ?? null,
      'addr_id_name'   => $o2['addr_id_name']    ?? null,
      'addr_phone'     => $o2['addr_phone']      ?? null,
      'addr_phone_call'=> $o2['addr_phone_call'] ?? null,
      'addr_whatsapp'  => $o2['addr_whatsapp']   ?? null,
      'addr_dept'      => $o2['addr_dept']        ?? null,
      'addr_city'      => $o2['addr_city']        ?? null,
      'addr_street'    => $o2['addr_street']      ?? null,
      'addr_house_no'  => $o2['addr_house_no']    ?? null,
      'addr_quarter'   => $o2['addr_quarter']     ?? null,
      'addr_raw'       => $o2['addr_raw']         ?? null,
      'addr_notes'     => $o2['addr_notes']       ?? null,
    ];
  }
  echo json_encode($navOrders);
?>;
let odCurrentIdx = 0;

function oOD(o){
  // Jwenn pozisyon kòmand lan nan lis la
  const idx = odAllOrders.findIndex(x => x.id === o.id);
  odCurrentIdx = idx >= 0 ? idx : 0;
  _renderOD(odAllOrders[odCurrentIdx] || o);
}

function odNav(dir){
  const newIdx = odCurrentIdx + dir;
  if(newIdx < 0 || newIdx >= odAllOrders.length) return;
  odCurrentIdx = newIdx;
  _renderOD(odAllOrders[odCurrentIdx]);
}

function _renderOD(o){
  const fn=(o.cp||'').trim()+' '+(o.cn||'').trim();
  const stb={PENDING:'bp',PROCESSING:'bs',SHIPPED:'bs',DELIVERED:'ba',CANCELLED:'bb'};
  const pb={PAID:'ba',FAILED:'bb',PENDING:'bp',REFUNDED:'bs'};
  const siteUrl='<?= SITE_URL ?>';

  document.getElementById('od-b').innerHTML=`
    <div class="ig" style="margin-bottom:14px">
      <div style="grid-column:span 2">
        <div class="il">Nimewo Kòmand</div>
        <div class="iv" style="font-family:'DM Mono',monospace;color:var(--blue);font-size:1rem;font-weight:800">${o.order_number||'#'+o.id.substring(0,8)}</div>
      </div>
      <div><div class="il">Kliyan</div><div class="iv">${fn.trim()||'—'}</div></div>
      <div><div class="il">Email</div><div class="iv" style="font-size:11px">${o.ce||'—'}</div></div>
      <div><div class="il">Montan Total</div><div class="iv" style="color:var(--gold2);font-family:'DM Mono',monospace;font-weight:700">HTG ${parseFloat(o.total).toLocaleString()}</div></div>
      <div><div class="il">Estatè</div><div class="iv"><span class="b ${stb[o.status]||'bp'}">${o.status}</span></div></div>
      <div><div class="il">Pèman</div><div class="iv"><span class="b ${pb[o.payment_status]||'bp'}">${o.payment_status}</span></div></div>
      <div><div class="il">Metòd Pèman</div><div class="iv">${o.payment_method||'—'}</div></div>
      <div><div class="il">Livrezon estimé</div><div class="iv">${o.delivery_date?new Date(o.delivery_date).toLocaleDateString('fr-FR'):'—'}</div></div>
      <div><div class="il">Dat Kòmand</div><div class="iv" style="font-size:11px">${o.created_at?new Date(o.created_at).toLocaleString('fr-FR'):'—'}</div></div>
    </div>

    <div style="border-top:1px solid var(--b1);padding-top:13px;margin-bottom:13px">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:var(--tx3);letter-spacing:.8px;margin-bottom:10px">
        📍 Adrese Livrezon
      </div>
      <div class="ig" style="margin-bottom:4px">
        <div><div class="il">Non (Resevè)</div><div class="iv">${o.addr_full_name||'—'}</div></div>
        <div><div class="il">Non sou Pyès ID</div><div class="iv">${o.addr_id_name||'—'}</div></div>
        <div><div class="il">📞 Apel Normal</div><div class="iv" style="font-family:'DM Mono',monospace">${o.addr_phone_call||o.addr_phone||'—'}</div></div>
        <div><div class="il">💬 WhatsApp</div><div class="iv" style="font-family:'DM Mono',monospace">${o.addr_whatsapp||'—'}</div></div>
        <div><div class="il">Depatman</div><div class="iv">${o.addr_dept||'—'}</div></div>
        <div><div class="il">Vil / Kòmìn</div><div class="iv">${o.addr_city||'—'}</div></div>
        <div><div class="il">Lari / Ri</div><div class="iv">${o.addr_street||'—'}</div></div>
        <div><div class="il">Nimewo Kay</div><div class="iv">${o.addr_house_no||'—'}</div></div>
        ${(o.addr_quarter) ? `<div style="grid-column:span 2"><div class="il">Katye / Seksyon</div><div class="iv">${o.addr_quarter}</div></div>` : ''}
        ${(o.addr_raw) ? `<div style="grid-column:span 2"><div class="il">Adrese konplè</div><div class="iv" style="font-size:11px">${o.addr_raw}</div></div>` : ''}
        ${(o.addr_notes) ? `<div style="grid-column:span 2"><div class="il">🗒️ Nòt / Repè</div><div class="iv" style="color:var(--gold2)">${o.addr_notes}</div></div>` : ''}
      </div>
    </div>

    <div style="border-top:1px solid var(--b1);padding-top:13px;margin-bottom:13px">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:var(--tx3);letter-spacing:.8px;margin-bottom:10px">
        📦 Pwodui nan Kòmand lan
      </div>
      <div id="od-items-list">
        <div style="display:flex;align-items:center;gap:8px;color:var(--tx3);font-size:12px">
          <span style="animation:spin 1s linear infinite;display:inline-block">⏳</span> Ap chaje pwodui yo...
        </div>
      </div>
    </div>

    <button class="btn btn-s btn-sm" onclick="cm('m-od');oUO('${o.id}','${o.status}')">✏️ Modifye Estatè</button>
  `;
  om('m-od');

  // Mete ajou navigasyon
  const navPos = document.getElementById('od-nav-pos');
  if(navPos) navPos.textContent = (odCurrentIdx+1) + ' / ' + odAllOrders.length;
  const prevBtn = document.getElementById('od-prev');
  const nextBtn = document.getElementById('od-next');
  if(prevBtn) prevBtn.disabled = odCurrentIdx === 0;
  if(nextBtn) nextBtn.disabled = odCurrentIdx >= odAllOrders.length - 1;
  if(prevBtn) prevBtn.style.opacity = odCurrentIdx === 0 ? '0.35' : '1';
  if(nextBtn) nextBtn.style.opacity = odCurrentIdx >= odAllOrders.length - 1 ? '0.35' : '1';

  // Chaje pwodui via AJAX
  fetch('dashboard.php?action=get_order_items&order_id='+encodeURIComponent(o.id))
    .then(r=>{ if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
    .then(items=>{
      const listEl = document.getElementById('od-items-list');
      if(!listEl) return;
      if(!items||!items.length){
        listEl.innerHTML='<div style="color:var(--tx3);font-size:12px;font-style:italic">Pa gen pwodui nan kòmand sa a</div>';
        return;
      }
      let html='';
      items.forEach(it=>{
        // Itilize images_full (URL konplè soti nan PHP)
        let imgs = it.images_full || [];
        if(!Array.isArray(imgs)||!imgs.length){
          try{imgs=JSON.parse(it.images||'[]');}catch(e){imgs=[];}
          if(!Array.isArray(imgs))imgs=[];
          imgs=imgs.map(s=>s&&s.startsWith('http')?s:siteUrl+'/uploads/'+s);
        }
        const imgSrc = imgs[0] || '';
        const stBadge = {'PENDING':'bp','PROCESSING':'bs','DELIVERED':'ba','CANCELLED':'bb'}[it.status]||'bp';
        html+=`
        <div style="display:flex;gap:12px;padding:10px 0;border-bottom:1px solid rgba(26,40,64,.5)">
          <!-- Imaj -->
          <div style="flex-shrink:0">
            ${imgSrc
              ? `<img src="${imgSrc}" style="width:56px;height:56px;object-fit:cover;border-radius:9px;border:1px solid var(--b2)" onerror="this.parentNode.innerHTML='<div style=width:56px;height:56px;background:var(--s1);border-radius:9px;border:1px solid var(--b2);display:flex;align-items:center;justify-content:center;font-size:1.4rem>🛒</div>'">`
              : `<div style="width:56px;height:56px;background:var(--s1);border-radius:9px;border:1px solid var(--b2);display:flex;align-items:center;justify-content:center;font-size:1.4rem">🛒</div>`
            }
          </div>
          <!-- Info -->
          <div style="flex:1;min-width:0">
            <div style="font-size:12.5px;font-weight:700;color:var(--tx);margin-bottom:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${it.title||'—'}</div>
            <div style="font-size:10.5px;color:var(--tx3);margin-bottom:5px">🏪 ${it.store_name||'—'}</div>
            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:5px">
              ${it.size?`<span style="background:rgba(59,130,246,.15);color:#93c5fd;border-radius:20px;padding:2px 8px;font-size:.65rem;font-weight:700">📐 ${it.size}</span>`:''}
              ${it.color?`<span style="background:rgba(236,72,153,.15);color:#f9a8d4;border-radius:20px;padding:2px 8px;font-size:.65rem;font-weight:700">🎨 ${it.color}</span>`:''}
              <span style="background:rgba(255,255,255,.07);color:#94a3b8;border-radius:20px;padding:2px 8px;font-size:.65rem;font-weight:700">×${it.quantity}</span>
            </div>
            <div style="font-size:12px;color:var(--gold2);font-weight:700">HTG ${parseFloat(it.price*it.quantity).toLocaleString()}</div>
          </div>
          <!-- Estatè -->
          <div style="flex-shrink:0;display:flex;align-items:flex-start;padding-top:2px">
            <span class="b ${stBadge}">${it.status}</span>
          </div>
        </div>`;
      });
      listEl.innerHTML = html;
    })
    .catch(err=>{
      const listEl=document.getElementById('od-items-list');
      if(listEl) listEl.innerHTML='<div style="color:var(--red2);font-size:12px">❌ Erè chajman — '+err.message+'</div>';
      console.error('Order items error:', err);
    });
}

function oUO(oid,cur){
  document.getElementById('uo-id').value=oid;
  if(cur)document.getElementById('uo-st').value=cur;
  cm('m-od');om('m-order-upd');
}

// ── Withdrawals ──
function oRejectW(wid,name){document.getElementById('rw-id').value=wid;document.getElementById('rw-n').textContent=name;om('m-rw');}

// ── Products ──
function oBlockProd(pid,name){document.getElementById('bp-id').value=pid;document.getElementById('bp-n').textContent=name;om('m-bp');}

// ── Gestion Commande — aksyon rapid ──
function gcQuick(oid, status){
  sf({action:'update_order', order_id:oid, status:status, panel:'gestion'});
}

// ── Seleksyon kòmand pou efase ──
function gcOnChk(){
  const chks = document.querySelectorAll('.gc-chk:checked');
  const bar  = document.getElementById('gc-sel-bar');
  const cnt  = document.getElementById('gc-sel-count');
  const all  = document.getElementById('gc-chk-all');
  const total= document.querySelectorAll('.gc-chk').length;
  if(bar){ bar.style.display = chks.length ? 'flex' : 'none'; }
  if(cnt) cnt.textContent = chks.length + ' kòmand seleksyone';
  if(all){ all.indeterminate = chks.length > 0 && chks.length < total; all.checked = chks.length === total && total > 0; }
}
function gcToggleAll(checked){
  document.querySelectorAll('.gc-chk').forEach(c => {
    const row = c.closest('tr');
    if(row && row.style.display !== 'none') c.checked = checked;
  });
  gcOnChk();
}
function gcClearSel(){
  document.querySelectorAll('.gc-chk').forEach(c => c.checked = false);
  const all = document.getElementById('gc-chk-all');
  if(all){ all.checked = false; all.indeterminate = false; }
  gcOnChk();
}
function gcDeleteSelected(){
  const chks = document.querySelectorAll('.gc-chk:checked');
  if(!chks.length){ toast('⚠️ Seleksyone omwen yon kòmand', 'w'); return; }
  const ids = Array.from(chks).map(c => c.dataset.id).join(',');
  document.getElementById('del-orders-ids').value = ids;
  document.getElementById('del-orders-count').textContent = chks.length;
  om('m-del-orders');
}
let _gcFNum='', _gcFSt='';
function gcFilter(q){ _gcFNum=q.toLowerCase(); gcApplyFilter(); }
function gcFilterStatus(s){ _gcFSt=s; gcApplyFilter(); }
function gcApplyFilter(){
  document.querySelectorAll('.gc-row').forEach(r=>{
    const nm=r.dataset.num||''; const st=r.dataset.status||'';
    const showNum=!_gcFNum||nm.includes(_gcFNum);
    const showSt=!_gcFSt||st===_gcFSt;
    r.style.display=(showNum&&showSt)?'':'none';
  });
}

// ── Submit helper ──
function sf(data){
  const f=document.createElement('form');f.method='POST';
  Object.entries(data).forEach(([k,v])=>{const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i);});
  document.body.appendChild(f);f.submit();
}

// ── Toast ──
// ══ RECHÈCH GLOBAL ══
const GS_DATA = <?= json_encode($searchData, JSON_UNESCAPED_UNICODE) ?>;
const GS_ICONS = {user:'👤', seller:'🏪', order:'📦'};
const GS_COLORS = {user:'var(--blue2)', seller:'var(--gold2)', order:'var(--green2)'};

function gsearch(q){
  const box = document.getElementById('gsr');
  q = q.trim().toLowerCase();
  if(q.length < 2){ box.innerHTML='<div style="padding:12px 14px;font-size:12px;color:var(--tx3)">Ekri omwen 2 lèt…</div>'; box.style.display='block'; return; }
  const hits = GS_DATA.filter(d =>
    d.label.toLowerCase().includes(q) || d.sub.toLowerCase().includes(q) || d.id.toLowerCase().includes(q)
  ).slice(0,12);
  if(!hits.length){ box.innerHTML='<div style="padding:12px 14px;font-size:12px;color:var(--tx3)">Okenn rezilta pou «'+q+'»</div>'; return; }
  // Gwoup pa tip
  const groups = {};
  hits.forEach(h=>{ if(!groups[h.type]) groups[h.type]=[]; groups[h.type].push(h); });
  let html = '';
  for(const [type, items] of Object.entries(groups)){
    html += `<div style="padding:6px 14px 3px;font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.07em">${GS_ICONS[type]} ${type==='user'?'Itilizatè':type==='seller'?'Vandan':'Kòmand'}</div>`;
    items.forEach(item=>{
      html += `<div onclick="gsGo('${item.panel}','${item.id}')" style="padding:8px 14px;cursor:pointer;border-radius:0;transition:background .1s"
        onmouseover="this.style.background='var(--s2)'" onmouseout="this.style.background=''"
      >
        <div style="font-size:12.5px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${item.label}</div>
        <div style="font-size:11px;color:${GS_COLORS[item.type]};margin-top:1px">${item.sub}</div>
      </div>`;
    });
  }
  box.innerHTML = html;
}

function stab2(id){
  ['st-out','st-low','st-all'].forEach(tid=>{
    const el=document.getElementById(tid);
    const tb=document.getElementById(tid+'-tab');
    if(el){ el.classList.remove('active'); }
    if(tb){ tb.classList.remove('active'); }
  });
  const el=document.getElementById(id);
  const tb=document.getElementById(id+'-tab');
  if(el) el.classList.add('active');
  if(tb) tb.classList.add('active');
}

function gsGo(panel, id){
  document.getElementById('gsi').value = '';
  document.getElementById('gsr').style.display = 'none';
  const titles = {users:"Utilisateurs", sellers:"Vendeurs", orders:"Commandes"};
  const icons  = {users:"👥", sellers:"🏪", orders:"📦"};
  go(panel, titles[panel]||panel, icons[panel]||'📊');
  // Highlight ranje ki match la apre yon ti deplay
  setTimeout(()=>{
    const el = document.querySelector(`[data-id="${id}"]`);
    if(el){ el.scrollIntoView({behavior:'smooth',block:'center'}); el.style.outline='2px solid var(--gold2)'; setTimeout(()=>el.style.outline='',2500); }
  }, 300);
}

// Ouvri rechèch ak Ctrl+K
document.addEventListener('keydown', e=>{
  if((e.ctrlKey||e.metaKey) && e.key==='k'){ e.preventDefault(); const i=document.getElementById('gsi'); i.focus(); i.select(); }
  if(e.key==='Escape') document.getElementById('gsr').style.display='none';
});

let tT;
const TI={s:'✅',e:'🚫',i:'ℹ️',w:'⚠️'};
function toast(msg,type='s'){
  const el=document.getElementById('toast');
  document.getElementById('tico').textContent=TI[type]||'✅';
  document.getElementById('tmsg').textContent=msg;
  el.classList.add('show');clearTimeout(tT);
  tT=setTimeout(()=>el.classList.remove('show'),4500);
}
</script>

<!-- ══ CHART.JS ══ -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function(){
  const weeks   = <?= json_encode($chartWeeks)   ?>;
  const orders  = <?= json_encode($chartOrders)  ?>;
  const revenue = <?= json_encode($chartRevenue) ?>;

  let currentMode = 'orders';
  let chart;

  function buildChart(){
    const ctx = document.getElementById('salesChart');
    if(!ctx) return;

    const isOrders = currentMode === 'orders';
    const rawData  = isOrders ? orders  : revenue;
    const label    = isOrders ? 'Kòmand' : 'Revni (HTG)';

    // If no real data, inject demo-style placeholder zeros
    const data = rawData.length ? rawData : Array(weeks.length || 1).fill(0);

    const canvas = ctx;
    const gradBlue = canvas.getContext('2d').createLinearGradient(0, 0, 0, 300);
    gradBlue.addColorStop(0, 'rgba(67,97,238,0.85)');
    gradBlue.addColorStop(1, 'rgba(76,201,240,0.75)');

    const gradGold = canvas.getContext('2d').createLinearGradient(0, 0, 0, 300);
    gradGold.addColorStop(0, 'rgba(255,183,3,0.9)');
    gradGold.addColorStop(1, 'rgba(251,108,0,0.75)');

    const fillGrad = isOrders ? gradBlue : gradGold;
    const borderCol = isOrders ? '#4361ee' : '#ffb703';
    const hoverCol  = isOrders ? '#3451d1' : '#e09000';

    if(chart) chart.destroy();
    chart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: weeks.length ? weeks : ['—'],
        datasets:[{
          label,
          data,
          backgroundColor: fillGrad,
          borderColor: borderCol,
          borderWidth: 0,
          borderRadius: 8,
          borderSkipped: false,
          hoverBackgroundColor: hoverCol,
        }]
      },
      options:{
        responsive: true,
        maintainAspectRatio: true,
        interaction:{ mode:'index', intersect:false },
        plugins:{
          legend:{ display:false },
          tooltip:{
            backgroundColor: '#fff',
            titleColor: '#1a1c2e',
            bodyColor: borderCol,
            borderColor: 'rgba(67,97,238,.15)',
            borderWidth: 1,
            padding: 12,
            cornerRadius: 10,
            boxShadow: '0 8px 24px rgba(67,97,238,.15)',
            titleFont:{ family:'Barlow', weight:'800', size:12 },
            bodyFont:{ family:'Nunito', weight:'700', size:12 },
            callbacks:{
              label: c => isOrders
                ? '  ' + c.parsed.y + ' kòmand'
                : '  HTG ' + Number(c.parsed.y).toLocaleString('fr-HT')
            }
          }
        },
        scales:{
          x:{
            grid:{ display:false },
            border:{ display:false },
            ticks:{
              color:'rgba(74,76,106,.55)',
              font:{ size:11, family:'JetBrains Mono', weight:'500' },
              maxRotation:0
            }
          },
          y:{
            beginAtZero: true,
            grid:{ color:'rgba(67,97,238,.06)', drawBorder:false },
            border:{ display:false, dash:[4,4] },
            ticks:{
              color:'rgba(74,76,106,.55)',
              font:{ size:11, family:'JetBrains Mono' },
              callback: v => isOrders ? v : (v >= 1000 ? (v/1000).toFixed(0)+'k' : v)
            }
          }
        },
        animation:{
          duration: 600,
          easing: 'easeOutQuart'
        }
      }
    });
  }

  window.switchChart = function(mode){
    currentMode = mode;
    const btnO = document.getElementById('gc-orders');
    const btnR = document.getElementById('gc-revenue');
    if(mode === 'orders'){
      btnO.style.opacity = '1'; btnO.style.background = 'linear-gradient(135deg,#4361ee,#3a0ca3)';
      btnR.style.opacity = '.55'; btnR.style.background = '';
    } else {
      btnR.style.opacity = '1'; btnR.style.background = 'linear-gradient(135deg,#ffb703,#e07a00)';
      btnO.style.opacity = '.55'; btnO.style.background = '';
    }
    buildChart();
  };

  document.addEventListener('DOMContentLoaded', buildChart);
})();
</script>

<script>
// ══ BAR CHART: TOP VANDAN ══
(function(){
  const names = <?= $tsNames ?? '[]' ?>;
  const revs  = <?= $tsRevs  ?? '[]' ?>;
  const nbs   = <?= $tsNbs   ?? '[]' ?>;
  if(!names.length) return;

  const ctx = document.getElementById('chartSellers');
  if(!ctx) return;

  // Gradient bleu par barre
  const gradients = revs.map((_, i) => {
    const g = ctx.getContext('2d').createLinearGradient(0, 0, 0, 260);
    const palette = [
      ['#4361ee','#3a0ca3'],
      ['#4cc9f0','#0077b6'],
      ['#7209b7','#480ca8'],
      ['#06d6a0','#028a5b'],
      ['#ffb703','#e07a00'],
    ];
    const [c1, c2] = palette[i % palette.length];
    g.addColorStop(0, c1 + 'dd');
    g.addColorStop(1, c2 + 'aa');
    return g;
  });

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: names,
      datasets:[{
        label: 'Revni HTG',
        data: revs,
        backgroundColor: gradients,
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 8,
        borderSkipped: false,
      }]
    },
    options:{
      responsive: true,
      maintainAspectRatio: false,
      interaction:{ mode:'index', intersect:false },
      plugins:{
        legend:{ display:false },
        tooltip:{
          backgroundColor: '#fff',
          titleColor: '#1a1c2e',
          bodyColor: '#4361ee',
          borderColor: 'rgba(67,97,238,.2)',
          borderWidth: 1,
          padding: 12,
          cornerRadius: 10,
          titleFont:{ family:'Barlow', weight:'800', size:12 },
          bodyFont:{ family:'Nunito', weight:'700', size:12 },
          callbacks:{
            title: items => items[0].label,
            label: c => '  HTG ' + Number(c.parsed.y).toLocaleString('fr-HT') + ' · ' + (nbs[c.dataIndex]||0) + ' kmd'
          }
        }
      },
      scales:{
        x:{
          grid:{ display:false },
          border:{ display:false },
          ticks:{
            color:'rgba(74,76,106,.6)',
            font:{ size:10, family:'Nunito', weight:'700' },
            maxRotation: 25,
            callback: function(val, i){ 
              const l = this.getLabelForValue(val);
              return l.length > 12 ? l.substring(0,11)+'…' : l;
            }
          }
        },
        y:{
          beginAtZero: true,
          grid:{ color:'rgba(67,97,238,.06)' },
          border:{ display:false },
          ticks:{
            color:'rgba(74,76,106,.55)',
            font:{ size:10, family:'JetBrains Mono' },
            callback: v => v >= 1000000 ? (v/1000000).toFixed(1)+'M' : v >= 1000 ? (v/1000).toFixed(0)+'k' : v
          }
        }
      },
      animation:{ duration:700, easing:'easeOutQuart' }
    }
  });
})();

// ══ BAR CHART: TOP PWODUI ══
(function(){
  const names = <?= $tpNames  ?? '[]' ?>;
  const qtys  = <?= $tpQtys   ?? '[]' ?>;
  const revs  = <?= $tpRevs2  ?? '[]' ?>;
  const shops = <?= $tpShops  ?? '[]' ?>;
  if(!names.length) return;

  const ctx = document.getElementById('chartProducts');
  if(!ctx) return;

  const gradients = qtys.map((_, i) => {
    const g = ctx.getContext('2d').createLinearGradient(0, 0, 0, 260);
    const palette = [
      ['#06d6a0','#028a5b'],
      ['#ffb703','#e07a00'],
      ['#ef476f','#b5179e'],
      ['#4361ee','#3a0ca3'],
      ['#4cc9f0','#0077b6'],
    ];
    const [c1, c2] = palette[i % palette.length];
    g.addColorStop(0, c1 + 'dd');
    g.addColorStop(1, c2 + 'aa');
    return g;
  });

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: names,
      datasets:[{
        label: 'Kantite vann',
        data: qtys,
        backgroundColor: gradients,
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 8,
        borderSkipped: false,
      }]
    },
    options:{
      responsive: true,
      maintainAspectRatio: false,
      interaction:{ mode:'index', intersect:false },
      plugins:{
        legend:{ display:false },
        tooltip:{
          backgroundColor: '#fff',
          titleColor: '#1a1c2e',
          bodyColor: '#06d6a0',
          borderColor: 'rgba(6,214,160,.2)',
          borderWidth: 1,
          padding: 12,
          cornerRadius: 10,
          titleFont:{ family:'Barlow', weight:'800', size:12 },
          bodyFont:{ family:'Nunito', weight:'700', size:12 },
          callbacks:{
            title: items => items[0].label,
            label: c => '  ' + (qtys[c.dataIndex]||0) + ' vann · HTG ' + Number(revs[c.dataIndex]||0).toLocaleString('fr-HT') + ' · ' + (shops[c.dataIndex]||'')
          }
        }
      },
      scales:{
        x:{
          grid:{ display:false },
          border:{ display:false },
          ticks:{
            color:'rgba(74,76,106,.6)',
            font:{ size:10, family:'Nunito', weight:'700' },
            maxRotation: 25,
            callback: function(val, i){
              const l = this.getLabelForValue(val);
              return l.length > 12 ? l.substring(0,11)+'…' : l;
            }
          }
        },
        y:{
          beginAtZero: true,
          grid:{ color:'rgba(6,214,160,.07)' },
          border:{ display:false },
          ticks:{
            color:'rgba(74,76,106,.55)',
            font:{ size:10, family:'JetBrains Mono' },
            callback: v => v + ' unit'
          }
        }
      },
      animation:{ duration:700, easing:'easeOutQuart' }
    }
  });
})();
</script>

<script>
function toggleSidebar(){
  var sb=document.querySelector(".sb");
  var ov=document.getElementById("sbOverlay");
  sb.classList.toggle("open");
  ov.classList.toggle("open");
  document.body.style.overflow=sb.classList.contains("open")?"hidden":"";
}

// ── Sipò: bascule fòm repons ──────────────────────────────
function toggleReply(id){
  var el=document.getElementById(id);
  if(!el)return;
  el.style.display=el.style.display==='none'?'block':'none';
  if(el.style.display==='block'){
    var ta=el.querySelector('textarea');
    if(ta){ta.focus();ta.scrollIntoView({behavior:'smooth',block:'nearest'});}
  }
}

document.addEventListener("DOMContentLoaded",function(){
  setTimeout(function(){ _buildUDList(); _buildSDList(); }, 500);
  document.querySelectorAll(".sb a,.sb-nav-btn").forEach(function(el){
    el.addEventListener("click",function(){
      if(window.innerWidth<=900){
        var sb=document.querySelector(".sb");
        var ov=document.getElementById("sbOverlay");
        sb.classList.remove("open");
        ov.classList.remove("open");
        document.body.style.overflow="";
      }
    });
  });
});
</script>

<!-- ══ ADMIN LIGHTBOX ══════════════════════════════════════ -->
<div id="adm-lb" onclick="this.style.display='none';document.body.style.overflow=''" style="display:none;position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.92);align-items:center;justify-content:center">
  <button onclick="document.getElementById('adm-lb').style.display='none';document.body.style.overflow=''" style="position:absolute;top:14px;right:18px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);color:#fff;width:40px;height:40px;border-radius:50%;font-size:1.3rem;cursor:pointer;display:flex;align-items:center;justify-content:center;z-index:2">&#x2715;</button>
  <img id="adm-lb-img" src="" onclick="event.stopPropagation()" style="max-width:90vw;max-height:88vh;object-fit:contain;border-radius:12px;box-shadow:0 8px 48px rgba(0,0,0,.7)">
</div>
<script>
function adminLightbox(imgs) {
  var img = document.getElementById("adm-lb-img");
  var ov  = document.getElementById("adm-lb");
  img.src = imgs[0];
  ov.style.display = "flex";
  document.body.style.overflow = "hidden";
}
document.addEventListener("keydown", function(e) {
  var ov = document.getElementById("adm-lb");
  if (ov && ov.style.display !== "none" && e.key === "Escape") {
    ov.style.display = "none";
    document.body.style.overflow = "";
  }
});
</script>

</body>
</html>