<?php
ob_start();
// admin/sub_dashboard.php — Dashboard Sous Admin
session_start();

// Verifye koneksyon sous admin
if (empty($_SESSION['sub_admin_id'])) {
    header('Location: ../../backend/sub_login.php'); exit;
}

require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
$db    = getDB();
$saId  = $_SESSION['sub_admin_id'];
$saName= $_SESSION['sub_admin_name'];
$perms = $_SESSION['sub_admin_perms'] ?? [];

// Helper pèmisyon
function can(string $p): bool {
    global $perms;
    return in_array($p, $perms);
}

function saEsc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES);
}

// ── Dekoneksyon ──
if (($_GET['logout'] ?? '') === '1') {
    session_destroy();
    header('Location: ../../backend/sub_login.php'); exit;
}

// ── Aksyon POST ──
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Jere Itilizatè
    if ($action === 'ban_user' && can('manage_users')) {
        $uid = $_POST['user_id'] ?? '';
        $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE users SET is_banned=1, ban_reason=? WHERE id=? AND role!='ADMIN'")->execute([$reason, $uid]);
        sendNotification('ACCOUNT_BANNED','⛔ Kont ou bloke',"Rezon: $reason",$uid);
        $flash = ['t'=>'s','m'=>'✅ Itilizatè bloke!'];
    }
    if ($action === 'unban_user' && can('manage_users')) {
        $uid = $_POST['user_id'] ?? '';
        $db->prepare("UPDATE users SET is_banned=0, ban_reason=NULL WHERE id=?")->execute([$uid]);
        sendNotification('ACCOUNT_UNBANNED','✅ Kont ou aktif ankò','Ou ka itilize HorizonStore ankò.',$uid);
        $flash = ['t'=>'s','m'=>'✅ Itilizatè debloke!'];
    }

    // Jere Vandè
    if ($action === 'approve_seller' && can('manage_sellers')) {
        $sid = $_POST['seller_id'] ?? '';
        $db->prepare("UPDATE sellers SET status='APPROVED', approved_at=NOW() WHERE id=?")->execute([$sid]);
        $s = $db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?"); $s->execute([$sid]); $s=$s->fetch();
        if ($s) {
            $db->prepare("UPDATE users SET role='SELLER' WHERE id=?")->execute([$s['user_id']]);
            sendNotification('SELLER_APPROVED','🎉 Boutik ou apwouve!',"Boutik « {$s['store_name']} » aktif. Kòmanse vann kounye a!",$s['user_id'],$sid);
        }
        $flash = ['t'=>'s','m'=>'✅ Vandè apwouve!'];
    }
    if ($action === 'reject_seller' && can('manage_sellers')) {
        $sid = $_POST['seller_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE sellers SET status='REJECTED', rejection_reason=? WHERE id=?")->execute([$reason, $sid]);
        $s = $db->prepare("SELECT user_id FROM sellers WHERE id=?"); $s->execute([$sid]); $s=$s->fetch();
        if ($s) sendNotification('SELLER_REJECTED','❌ Demann repouss',"Rezon: $reason",$s['user_id'],$sid);
        $flash = ['t'=>'w','m'=>'❌ Vandè rejte!'];
    }

    // Jere Kòmand
    if ($action === 'update_order' && can('manage_orders')) {
        $oid = $_POST['order_id'] ?? ''; $status = $_POST['status'] ?? '';
        $allowed = ['PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED'];
        if (in_array($status, $allowed)) {
            $db->prepare("UPDATE orders SET status=?, updated_at=NOW() WHERE id=?")->execute([$status, $oid]);
            $o = $db->prepare("SELECT user_id FROM orders WHERE id=?"); $o->execute([$oid]); $o=$o->fetch();
            $sl=['PROCESSING'=>'📦 Ap prepare','SHIPPED'=>'🚚 An wout','DELIVERED'=>'✅ Livre','CANCELLED'=>'❌ Anile','PENDING'=>'⏳ An atant'];
            if ($o) sendNotification('ORDER_STATUS','📦 Kòmann #'.substr($oid,0,8),'Estatè kòmann ou: '.($sl[$status]??$status),$o['user_id']);
            $flash = ['t'=>'s','m'=>'✅ Kòmand mete ajou!'];
        }
    }

    // Voye Notifikasyon
    if ($action === 'send_notification' && can('send_notifications')) {
        $uid = $_POST['target_user_id'] ?? null;
        $title = trim($_POST['notif_title'] ?? '');
        $body  = trim($_POST['notif_body']  ?? '');
        if ($title && $body) {
            if ($uid === 'all') {
                $all = $db->query("SELECT id FROM users WHERE is_banned=0")->fetchAll();
                foreach ($all as $u) sendNotification('ADMIN_BROADCAST',$title,$body,$u['id']);
                $flash = ['t'=>'s','m'=>'📢 Broadcast voye bay '.count($all).' itilizatè!'];
            } else {
                sendNotification('ADMIN_MSG',$title,$body,$uid);
                $flash = ['t'=>'s','m'=>'🔔 Notifikasyon voye!'];
            }
        }
    }

    // Jere Livrezon
    if ($action === 'update_delivery' && can('manage_delivery')) {
        $oid = $_POST['order_id'] ?? ''; $status = $_POST['status'] ?? '';
        $allowed = ['SHIPPED','DELIVERED'];
        if (in_array($status, $allowed)) {
            $db->prepare("UPDATE orders SET status=?, updated_at=NOW() WHERE id=?")->execute([$status, $oid]);
            $o = $db->prepare("SELECT user_id FROM orders WHERE id=?"); $o->execute([$oid]); $o=$o->fetch();
            $sl=['SHIPPED'=>'🚚 An wout','DELIVERED'=>'✅ Livre'];
            if ($o) sendNotification('ORDER_STATUS','📦 Kòmann #'.substr($oid,0,8),'Estatè livrezon ou: '.($sl[$status]??$status),$o['user_id']);
            $flash = ['t'=>'s','m'=>'✅ Livrezon mete ajou!'];
        }
    }

    // Jere Retrè — Apwouve
    if ($action === 'approve_withdrawal' && can('manage_withdrawals')) {
        $wid  = $_POST['withdrawal_id'] ?? '';
        $note = trim($_POST['admin_note'] ?? '');
        try {
            $db->beginTransaction();
            $wr = $db->prepare("
                SELECT w.*, pm.type AS pm_type, s.user_id AS seller_user_id, s.store_name
                FROM withdrawal_requests w
                LEFT JOIN wallet_payment_methods pm ON pm.id = w.payment_method_id
                JOIN sellers s ON s.id = w.seller_id
                WHERE w.id=? AND w.status='PENDING'
            ");
            $wr->execute([$wid]); $wr = $wr->fetch();
            if ($wr && ($wr['pm_type'] ?? '') === 'STRIPE_CONNECT') {
                $db->rollBack();
                $flash = ['t'=>'w','m'=>'⚠️ Retrè Stripe otomatik dwe trete nan Admin Prensipal la.'];
            } elseif ($wr) {
                $noteFull = trim(($note ? $note.' — ' : '').'Trete pa sous admin: '.$saName);
                $db->prepare("UPDATE withdrawal_requests SET status='APPROVED', admin_note=?, processed_at=NOW() WHERE id=?")
                   ->execute([$noteFull, $wid]);
                $col = $wr['currency'] === 'USD' ? 'balance_usd' : 'balance_htg';
                $db->prepare("UPDATE wallets SET $col = $col - ? WHERE user_id=?")
                   ->execute([$wr['amount'], $wr['seller_user_id']]);
                $db->prepare("INSERT INTO wallet_transactions (id,user_id,type,amount,currency,net_amount,description,reference_id,status) VALUES (?,?,?,?,?,?,?,?,?)")
                   ->execute([uuid(), $wr['seller_user_id'], 'DEBIT', $wr['amount'], $wr['currency'], $wr['net_amount'],
                              'Retrait apwouve pa sous admin', $wid, 'COMPLETED']);
                sendNotification('WITHDRAWAL_APPROVED', '💰 Retrait Apwouve!',
                    "Demann retrait HTG " . number_format($wr['amount']) . " ou apwouve. Ou pral resevwa HTG " . number_format($wr['net_amount']) . " (frè dedui).",
                    $wr['seller_user_id'], $wr['seller_id']);
                creditHSWithdrawalFee($db, (float)$wr['fee'], $wid, $wr['store_name'] ?? '');
                $db->commit();
                $flash = ['t'=>'s','m'=>'✅ Retrait apwouve — vandè notifye!'];
            } else {
                $db->rollBack();
                $flash = ['t'=>'e','m'=>'❌ Demann sa a pa disponib ankò.'];
            }
        } catch (Exception $e) {
            try { $db->rollBack(); } catch (Exception $e2) {}
            $flash = ['t'=>'e','m'=>'❌ Erè: '.$e->getMessage()];
        }
    }

    // Jere Retrè — Rejte
    if ($action === 'reject_withdrawal' && can('manage_withdrawals')) {
        $wid  = $_POST['withdrawal_id'] ?? '';
        $note = trim($_POST['admin_note'] ?? '');
        $noteFull = trim(($note ? $note.' — ' : 'Rejte pa sous admin — ').$saName);
        $db->prepare("UPDATE withdrawal_requests SET status='REJECTED', admin_note=?, processed_at=NOW() WHERE id=? AND status='PENDING'")
           ->execute([$noteFull, $wid]);
        $wr = $db->prepare("SELECT w.seller_id, w.amount, s.user_id AS seller_user_id FROM withdrawal_requests w JOIN sellers s ON s.id = w.seller_id WHERE w.id=?");
        $wr->execute([$wid]); $wr = $wr->fetch();
        if ($wr) {
            sendNotification('WITHDRAWAL_REJECTED', '❌ Retrait Rejte',
                "Demann retrait HTG " . number_format($wr['amount']) . " rejte. Rezon: $note",
                $wr['seller_user_id'], $wr['seller_id']);
        }
        $flash = ['t'=>'w','m'=>'❌ Retrè rejte!'];
    }

    // Jere Pwodui
    if ($action === 'block_product' && can('manage_products')) {
        $pid = $_POST['product_id'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        $db->prepare("UPDATE products SET admin_blocked=1, admin_block_reason=? WHERE id=?")->execute([$reason, $pid]);
        $p = $db->prepare("SELECT s.user_id,p.title FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $p->execute([$pid]); $p = $p->fetch();
        if ($p) sendNotification('PRODUCT_BLOCKED','🚫 Pwodui Bloke',"Pwodui \"{$p['title']}\" bloke. Rezon: $reason",$p['user_id']);
        $flash = ['t'=>'w','m'=>'🚫 Pwodui bloke!'];
    }
    if ($action === 'unblock_product' && can('manage_products')) {
        $pid = $_POST['product_id'] ?? '';
        $db->prepare("UPDATE products SET admin_blocked=0, admin_block_reason=NULL WHERE id=?")->execute([$pid]);
        $flash = ['t'=>'s','m'=>'✅ Pwodui debloke!'];
    }

    // Jere Alèt Stock
    if ($action === 'notify_low_stock' && can('manage_stock')) {
        $pid = $_POST['product_id'] ?? '';
        $p2 = $db->prepare("SELECT p.title,p.stock,s.user_id,s.id as sid FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $p2->execute([$pid]); $p2 = $p2->fetch();
        if ($p2) {
            sendNotification('LOW_STOCK','📉 Alèt Stock',"Pwodui \"{$p2['title']}\" gen sèlman {$p2['stock']} rete an stock.",$p2['user_id'],$p2['sid']);
            $flash = ['t'=>'s','m'=>'📉 Vandè a notifye!'];
        }
    }

    // Jere Koupon
    if ($action === 'add_coupon' && can('manage_coupons')) {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $type = ($_POST['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $val  = (float)($_POST['value'] ?? 0);
        $min  = (float)($_POST['min_purchase'] ?? 0);
        $until= trim($_POST['valid_until'] ?? '') ?: null;
        if ($code) {
            $chk = $db->prepare("SELECT id FROM coupons WHERE code=?"); $chk->execute([$code]);
            if ($chk->fetch()) {
                $flash = ['t'=>'e','m'=>'⚠️ Kòd koupon sa a deja egziste.'];
            } else {
                $db->prepare("INSERT INTO coupons (id,code,type,discount_percent,discount_value,min_purchase,valid_until,is_active) VALUES (?,?,?,?,?,?,?,1)")
                   ->execute([uuid(),$code,$type,$type==='percent'?$val:null,$type==='fixed'?$val:null,$min,$until]);
                $flash = ['t'=>'s','m'=>'✅ Koupon kreye!'];
            }
        }
    }
    if ($action === 'toggle_coupon' && can('manage_coupons')) {
        $cid = $_POST['coupon_id'] ?? ''; $active = (int)($_POST['active'] ?? 0);
        $db->prepare("UPDATE coupons SET is_active=? WHERE id=?")->execute([$active,$cid]);
        $flash = ['t'=>'s','m'=> $active ? '✅ Koupon aktive!' : '⏸ Koupon dezaktive!'];
    }
    if ($action === 'delete_coupon' && can('manage_coupons')) {
        $cid = $_POST['coupon_id'] ?? '';
        $db->prepare("DELETE FROM coupons WHERE id=?")->execute([$cid]);
        $flash = ['t'=>'w','m'=>'🗑️ Koupon efase!'];
    }

    // Redirect anti re-POST
    $p = urlencode(json_encode($flash));
    header("Location: sub_dashboard.php?panel=".($_POST['panel']??'overview')."&flash=$p");
    exit;
}

// Flash message
$fd = null;
if (!empty($_GET['flash'])) $fd = json_decode(urldecode($_GET['flash']), true);
$ap = $_GET['panel'] ?? 'overview';

// ── Chaje done selon pèmisyon ──
$users = $sellers = $orders = $logs = $fraudAlerts = [];
$S = [];

try {
    $S['users']   = (int)$db->query("SELECT COUNT(*) FROM users WHERE role!='ADMIN'")->fetchColumn();
    $S['sellers'] = (int)$db->query("SELECT COUNT(*) FROM sellers WHERE status='APPROVED'")->fetchColumn();
    $S['orders']  = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $S['pend_sell']= (int)$db->query("SELECT COUNT(*) FROM sellers WHERE status='PENDING'")->fetchColumn();
    $S['pend_ord'] = (int)$db->query("SELECT COUNT(*) FROM orders WHERE status='PENDING'")->fetchColumn();
    $S['revenue']  = (float)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='PAID'")->fetchColumn();
} catch(Exception $e){ $S = array_fill_keys(['users','sellers','orders','pend_sell','pend_ord','revenue'],0); }

if (can('manage_users')) {
    try { $users = $db->query("SELECT * FROM users WHERE role!='ADMIN' ORDER BY created_at DESC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}
if (can('manage_sellers')) {
    try { $sellers = $db->query("SELECT s.*,u.name,u.email,u.prenom FROM sellers s JOIN users u ON s.user_id=u.id ORDER BY s.id DESC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}
if (can('manage_orders')) {
    try { $orders = $db->query("SELECT o.*,u.name as cn,u.prenom as cp,u.email as ce FROM orders o JOIN users u ON o.user_id=u.id ORDER BY o.created_at DESC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}
if (can('view_logs')) {
    try { $logs = $db->query("SELECT al.*,u.name as an FROM admin_logs al JOIN users u ON al.admin_id=u.id ORDER BY al.created_at DESC LIMIT 80")->fetchAll(); } catch(Exception $e){}
}
if (can('view_fraud')) {
    try {
        $fraudAlerts = $db->query("SELECT fa.*,u.name AS uname,u.email AS uemail FROM fraud_alerts fa LEFT JOIN users u ON u.id=fa.user_id WHERE fa.status='OPEN' ORDER BY FIELD(fa.severity,'HIGH','MEDIUM','LOW'),fa.created_at DESC LIMIT 50")->fetchAll();
    } catch(Exception $e){}
}

$reportStats = []; $topProducts = []; $deliveries = []; $withdrawals = [];

if (can('view_reports')) {
    try {
        $reportStats['today']  = (float)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='PAID' AND DATE(created_at)=CURDATE()")->fetchColumn();
        $reportStats['week']   = (float)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='PAID' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
        $reportStats['month']  = (float)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='PAID' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
        $reportStats['orders_today'] = (int)$db->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()")->fetchColumn();
        $topProducts = $db->query("
            SELECT COALESCE(oi.product_title,'—') AS name, SUM(oi.quantity) AS qty, SUM(oi.quantity*oi.price) AS rev
            FROM order_items oi JOIN orders o ON o.id = oi.order_id
            WHERE o.payment_status='PAID'
            GROUP BY oi.product_title ORDER BY qty DESC LIMIT 8
        ")->fetchAll();
    } catch(Exception $e){}
}

if (can('manage_delivery')) {
    try {
        $deliveries = $db->query("
            SELECT o.*, u.name AS cn, u.prenom AS cp
            FROM orders o JOIN users u ON o.user_id = u.id
            WHERE o.status IN ('PROCESSING','SHIPPED')
            ORDER BY o.created_at DESC LIMIT 100
        ")->fetchAll();
    } catch(Exception $e){}
}

if (can('manage_withdrawals')) {
    try {
        $withdrawals = $db->query("
            SELECT w.*, s.store_name, pm.type AS pm_type, pm.account_number AS pm_account,
                   CONCAT(COALESCE(u.prenom,''),' ',u.name) AS seller_name, u.email AS seller_email
            FROM withdrawal_requests w
            JOIN sellers s ON s.id = w.seller_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN wallet_payment_methods pm ON pm.id = w.payment_method_id
            ORDER BY FIELD(w.status,'PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED'), w.created_at DESC LIMIT 100
        ")->fetchAll();
    } catch(Exception $e){}
}

$products = $lowStockProducts = $coupons = [];
$stockThreshold = 5;

if (can('manage_products')) {
    try { $products = $db->query("SELECT p.*, s.store_name FROM products p JOIN sellers s ON p.seller_id=s.id ORDER BY p.created_at DESC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}
if (can('manage_stock')) {
    try { $lowStockProducts = $db->query("SELECT p.*, s.store_name FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.stock <= $stockThreshold AND p.is_active=1 AND p.admin_blocked=0 ORDER BY p.stock ASC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}
if (can('manage_coupons')) {
    try { $coupons = $db->query("SELECT * FROM coupons ORDER BY created_at DESC LIMIT 100")->fetchAll(); } catch(Exception $e){}
}

function ts($dt):string{$d=time()-strtotime($dt);if($d<60)return"il y a {$d}s";if($d<3600)return"il y a ".round($d/60)."min";if($d<86400)return"il y a ".round($d/3600)."h";return"il y a ".round($d/86400)."j";}
function H(float $n):string{return'HTG '.number_format($n,0,'.',',');}

$initials = strtoupper(implode('', array_map(fn($w)=>$w[0], array_slice(explode(' ', trim($saName)), 0, 2))));
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>HorizonStore — Sous Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@400;600;700;800;900&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--b1:#e4e6f0;--sidebar:#1a0d35;--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--gold2:#ffb703;--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--sw:240px;--r:14px;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;overflow-x:hidden;}
.shell{display:flex;min-height:100vh;}
/* SIDEBAR */
.sb{width:var(--sw);min-height:100vh;background:linear-gradient(180deg,#1a0d35 0%,#0d0820 100%);display:flex;flex-direction:column;position:fixed;left:0;top:0;bottom:0;z-index:100;box-shadow:4px 0 24px rgba(0,0,0,.3);}
.sb-logo{padding:18px 14px 14px;border-bottom:1px solid rgba(255,255,255,.07);}
.sb-br{font-family:'Barlow',sans-serif;font-size:17px;font-weight:900;color:#fff;}
.sb-br span{color:#4cc9f0;}
.sb-sub{font-size:9px;color:rgba(255,255,255,.35);text-transform:uppercase;letter-spacing:2px;margin-top:1px;}
.sb-badge{display:inline-flex;align-items:center;gap:4px;background:rgba(201,168,76,.12);border:1px solid rgba(201,168,76,.25);border-radius:99px;padding:3px 10px;font-size:9px;font-weight:700;color:#c9a84c;margin-top:7px;}
.sbn{flex:1;padding:8px 0;overflow-y:auto;}
.sec{padding:14px 16px 4px;font-size:9px;font-weight:800;color:rgba(255,255,255,.25);text-transform:uppercase;letter-spacing:2px;}
.ni{display:flex;align-items:center;gap:10px;padding:8px 10px;cursor:pointer;border:none;background:none;width:calc(100%-14px);margin:1px 7px;text-align:left;color:rgba(255,255,255,.6);font-size:13px;font-weight:600;font-family:'Nunito',sans-serif;transition:all .18s;border-radius:9px;text-decoration:none;}
.ni:hover{color:#fff;background:rgba(255,255,255,.07);}
.ni.active{color:#fff;background:rgba(67,97,238,.3);}
.ni-i{width:30px;height:30px;min-width:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:14px;background:rgba(255,255,255,.07);}
.ni.active .ni-i{background:rgba(67,97,238,.3);}
.sb-ft{padding:10px;border-top:1px solid rgba(255,255,255,.07);}
.ac{display:flex;align-items:center;gap:8px;padding:8px 10px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.09);border-radius:10px;margin-bottom:7px;}
.ac-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,#4361ee,#7209b7);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0;}
.ac-n{font-size:12px;font-weight:700;color:#fff;}
.ac-r{font-size:9px;color:#c9a84c;text-transform:uppercase;letter-spacing:1px;}
/* MAIN */
.main{flex:1;margin-left:var(--sw);min-height:100vh;display:flex;flex-direction:column;}
.topbar{height:58px;background:rgba(255,255,255,.92);backdrop-filter:blur(16px);border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px;padding:0 22px;position:sticky;top:0;z-index:50;box-shadow:0 2px 12px rgba(67,97,238,.06);}
.p-ttl{font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;color:var(--tx);}
.content{padding:20px 22px;flex:1;}
/* PANELS */
.panel{display:none;}.panel.active{display:block;animation:pi .22s ease;}
@keyframes pi{from{opacity:0;transform:translateY(5px);}to{opacity:1;transform:translateY(0);}}
/* STAT CARDS */
.sg{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px;}
.kard{border-radius:var(--r);padding:16px;position:relative;overflow:hidden;transition:all .2s;}
.kard:hover{transform:translateY(-3px);}
.kb{background:linear-gradient(135deg,#4361ee,#3a0ca3);box-shadow:0 6px 20px rgba(67,97,238,.3);}
.kg{background:linear-gradient(135deg,#06d6a0,#028a5b);box-shadow:0 6px 20px rgba(6,214,160,.3);}
.ko{background:linear-gradient(135deg,#ffd166,#fb8500);box-shadow:0 6px 20px rgba(255,183,3,.25);}
.kr{background:linear-gradient(135deg,#ef476f,#b5179e);box-shadow:0 6px 20px rgba(239,71,111,.3);}
.kp{background:linear-gradient(135deg,#7209b7,#480ca8);box-shadow:0 6px 20px rgba(114,9,183,.3);}
.kv{font-family:'Barlow',sans-serif;font-size:26px;font-weight:900;color:#fff;line-height:1.1;}
.ki{font-size:18px;margin-bottom:6px;}
.kl{font-size:11px;color:rgba(255,255,255,.8);margin-top:3px;font-weight:600;}
/* CARD */
.card{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);overflow:hidden;margin-bottom:12px;box-shadow:0 2px 8px rgba(67,97,238,.06);}
/* TABLE */
.tw{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);overflow:hidden;margin-bottom:12px;}
.tw-s{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:520px;}
th{font-size:9px;font-weight:800;color:var(--tx3);text-transform:uppercase;letter-spacing:1.2px;padding:9px 12px;background:var(--s2);border-bottom:1.5px solid var(--b1);text-align:left;}
td{padding:9px 12px;font-size:12px;color:var(--tx2);border-bottom:1px solid var(--b1);vertical-align:middle;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(67,97,238,.02);}
/* BADGES */
.b{display:inline-flex;align-items:center;padding:2px 7px;border-radius:99px;font-size:9px;font-weight:800;font-family:'JetBrains Mono',monospace;}
.bp{background:rgba(255,183,3,.12);color:#e09000;border:1px solid rgba(255,183,3,.25);}
.ba{background:rgba(6,214,160,.12);color:#059669;border:1px solid rgba(6,214,160,.25);}
.bb{background:rgba(239,71,111,.12);color:#ef476f;border:1px solid rgba(239,71,111,.25);}
.bs{background:rgba(67,97,238,.12);color:#4361ee;border:1px solid rgba(67,97,238,.25);}
.bg2{background:rgba(131,133,168,.1);color:var(--tx3);border:1px solid rgba(131,133,168,.2);}
/* BUTTONS */
.btn{display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:11.5px;font-weight:700;cursor:pointer;border:none;transition:all .2s;font-family:'Nunito',sans-serif;}
.btn-p{background:var(--blue);color:#fff;}
.btn-p:hover{background:#3451d1;}
.btn-s{background:var(--green);color:#fff;}
.btn-d{background:var(--red);color:#fff;}
.btn-g{background:var(--s1);border:1.5px solid var(--b1);color:var(--tx2);}
.btn-sm{padding:4px 9px;font-size:10.5px;}
.bgrp{display:flex;gap:4px;flex-wrap:wrap;}
/* FORMS */
.fi,.fta,.fse{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);font-family:'Nunito',sans-serif;font-size:12.5px;font-weight:600;padding:8px 10px;border-radius:8px;outline:none;transition:all .2s;}
.fi:focus,.fta:focus,.fse:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(67,97,238,.1);}
.fta{resize:vertical;min-height:65px;}
.fg{margin-bottom:10px;}
.fl{display:block;font-size:9.5px;font-weight:800;color:var(--tx2);margin-bottom:4px;text-transform:uppercase;letter-spacing:.8px;}
/* MODALS */
.ov{position:fixed;inset:0;background:rgba(0,0,0,.6);backdrop-filter:blur(8px);z-index:200;display:none;align-items:center;justify-content:center;padding:16px;}
.ov.open{display:flex;}
.modal{background:var(--s1);border:1.5px solid var(--b1);border-radius:18px;width:100%;max-width:480px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 60px rgba(0,0,0,.25);}
.mh{padding:14px 18px;border-bottom:1.5px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.mt2{font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;color:var(--tx);}
.mc{background:var(--s2);border:1.5px solid var(--b1);color:var(--tx3);font-size:14px;cursor:pointer;width:26px;height:26px;border-radius:7px;display:flex;align-items:center;justify-content:center;}
.mb{padding:14px 18px;}
.mf{padding:11px 18px;border-top:1.5px solid var(--b1);display:flex;gap:7px;justify-content:flex-end;}
/* TOAST */
#toast{position:fixed;bottom:18px;right:18px;background:var(--s1);border:1.5px solid var(--b1);border-radius:12px;padding:10px 14px;display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;color:var(--tx);box-shadow:0 10px 32px rgba(0,0,0,.15);z-index:999;opacity:0;transform:translateY(10px) scale(.97);transition:all .28s cubic-bezier(.34,1.56,.64,1);pointer-events:none;}
#toast.show{opacity:1;transform:translateY(0) scale(1);}
/* ALERT */
.al{padding:9px 12px;border-radius:8px;font-size:12px;margin-bottom:10px;display:flex;align-items:center;gap:6px;font-weight:600;}
.al-w{background:rgba(255,183,3,.08);border:1px solid rgba(255,183,3,.2);color:#b07800;}
.al-s{background:rgba(6,214,160,.08);border:1px solid rgba(6,214,160,.2);color:#028a5b;}
.al-i{background:rgba(67,97,238,.08);border:1px solid rgba(67,97,238,.2);color:var(--blue);}
/* LOCK */
.lock{text-align:center;padding:40px;color:var(--tx3);}
.lock .lock-ico{font-size:36px;margin-bottom:10px;opacity:.4;}
.lock p{font-size:13px;font-weight:600;}
</style>
</head>
<body>
<div class="shell">

<!-- ════ SIDEBAR ════ -->
<nav class="sb">
  <div class="sb-logo">
    <div style="display:flex;align-items:center;gap:9px">
      <img src="<?= SITE_URL ?>/images/hs_logo.png" style="height:32px;width:auto" onerror="this.style.display='none'">
      <div>
        <div class="sb-br">Horizon<span>Store</span></div>
        <div class="sb-sub">Centre de Contrôle</div>
      </div>
    </div>
    <div class="sb-badge">🛡️ Sous Administrateur</div>
  </div>

  <div class="sbn">
    <div class="sec">Vue d'ensemble</div>
    <button class="ni active" id="ni-overview" onclick="go('overview','📊 Tableau de bord')">
      <span class="ni-i">📊</span> Tableau de bord
    </button>

    <?php if(can('manage_users')): ?>
    <div class="sec">Gestion</div>
    <button class="ni" id="ni-users" onclick="go('users','👥 Utilisateurs')">
      <span class="ni-i">👥</span> Utilisateurs
    </button>
    <?php endif; ?>

    <?php if(can('manage_sellers')): ?>
    <button class="ni" id="ni-sellers" onclick="go('sellers','🏪 Vendeurs')">
      <span class="ni-i">🏪</span> Vendeurs
      <?php if($S['pend_sell']>0):?><span style="margin-left:auto;background:rgba(239,71,111,.2);color:#ff6b6b;border-radius:99px;font-size:9px;font-weight:800;padding:2px 6px"><?=$S['pend_sell']?></span><?php endif;?>
    </button>
    <?php endif; ?>

    <?php if(can('manage_orders')): ?>
    <button class="ni" id="ni-orders" onclick="go('orders','📦 Kòmand')">
      <span class="ni-i">📦</span> Kòmand
      <?php if($S['pend_ord']>0):?><span style="margin-left:auto;background:rgba(255,183,3,.2);color:#ffd166;border-radius:99px;font-size:9px;font-weight:800;padding:2px 6px"><?=$S['pend_ord']?></span><?php endif;?>
    </button>
    <?php endif; ?>

    <?php if(can('send_notifications')): ?>
    <div class="sec">Kominikasyon</div>
    <button class="ni" id="ni-notifs" onclick="go('notifs','📢 Notifikasyon')">
      <span class="ni-i">📢</span> Notifikasyon
    </button>
    <?php endif; ?>

    <?php if(can('view_fraud')): ?>
    <div class="sec">Sekirite</div>
    <button class="ni" id="ni-fraud" onclick="go('fraud','🛡️ Deteksyon Fwòd')">
      <span class="ni-i">🛡️</span> Deteksyon Fwòd
    </button>
    <?php endif; ?>

    <?php if(can('view_logs')): ?>
    <button class="ni" id="ni-logs" onclick="go('logs','📋 Jounal Admin')">
      <span class="ni-i">📋</span> Jounal Admin
    </button>
    <?php endif; ?>

    <?php if(can('view_reports') || can('manage_delivery') || can('manage_withdrawals')): ?>
    <div class="sec">Operasyon</div>
    <?php endif; ?>

    <?php if(can('view_reports')): ?>
    <button class="ni" id="ni-reports" onclick="go('reports','📊 Rapò')">
      <span class="ni-i">📊</span> Rapò
    </button>
    <?php endif; ?>

    <?php if(can('manage_delivery')): ?>
    <button class="ni" id="ni-delivery" onclick="go('delivery','🚚 Livrezon')">
      <span class="ni-i">🚚</span> Livrezon
      <?php if(count($deliveries)>0):?><span style="margin-left:auto;background:rgba(255,159,28,.2);color:#ff9f1c;border-radius:99px;font-size:9px;font-weight:800;padding:2px 6px"><?=count($deliveries)?></span><?php endif;?>
    </button>
    <?php endif; ?>

    <?php if(can('manage_withdrawals')): ?>
    <button class="ni" id="ni-withdrawals" onclick="go('withdrawals','💰 Retrè')">
      <span class="ni-i">💰</span> Retrè
      <?php $pendWd = count(array_filter($withdrawals, fn($w)=>$w['status']==='PENDING')); if($pendWd>0):?><span style="margin-left:auto;background:rgba(239,71,111,.2);color:#ff6b6b;border-radius:99px;font-size:9px;font-weight:800;padding:2px 6px"><?=$pendWd?></span><?php endif;?>
    </button>
    <?php endif; ?>

    <?php if(can('manage_products') || can('manage_stock') || can('manage_coupons')): ?>
    <div class="sec">Boutik & Maketing</div>
    <?php endif; ?>

    <?php if(can('manage_products')): ?>
    <button class="ni" id="ni-products" onclick="go('products','🛒 Pwodui')">
      <span class="ni-i">🛒</span> Pwodui
    </button>
    <?php endif; ?>

    <?php if(can('manage_stock')): ?>
    <button class="ni" id="ni-stock" onclick="go('stock','📉 Alèt Stock')">
      <span class="ni-i">📉</span> Alèt Stock
      <?php if(count($lowStockProducts)>0):?><span style="margin-left:auto;background:rgba(239,71,111,.2);color:#ff6b6b;border-radius:99px;font-size:9px;font-weight:800;padding:2px 6px"><?=count($lowStockProducts)?></span><?php endif;?>
    </button>
    <?php endif; ?>

    <?php if(can('manage_coupons')): ?>
    <button class="ni" id="ni-coupons" onclick="go('coupons','🎟️ Koupon')">
      <span class="ni-i">🎟️</span> Koupon
    </button>
    <?php endif; ?>
  </div>

  <div class="sb-ft">
    <div class="ac">
      <div class="ac-av"><?= saEsc($initials) ?></div>
      <div style="flex:1;overflow:hidden">
        <div class="ac-n"><?= saEsc($saName) ?></div>
        <div class="ac-r">Sous Admin</div>
      </div>
      <div style="width:7px;height:7px;border-radius:50%;background:var(--green);box-shadow:0 0 6px var(--green)"></div>
    </div>
    <a href="?logout=1" style="display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:8px;background:rgba(239,71,111,.08);border:1px solid rgba(239,71,111,.2);color:#ef476f;border-radius:8px;cursor:pointer;font-size:12px;font-weight:700;text-decoration:none;transition:all .2s" onmouseover="this.style.background='rgba(239,71,111,.18)'" onmouseout="this.style.background='rgba(239,71,111,.08)'">⏻ Dekonekte</a>
  </div>
</nav>

<!-- ════ MAIN ════ -->
<div class="main">
  <header class="topbar">
    <div style="font-size:18px" id="pico">📊</div>
    <div class="p-ttl" id="ptitle">Tableau de bord</div>
    <div style="margin-left:auto;display:flex;align-items:center;gap:8px">
      <div style="font-size:11px;color:var(--tx3);background:var(--s2);border:1px solid var(--b1);padding:5px 11px;border-radius:7px;font-weight:600">
        🛡️ <?= saEsc($saName) ?>
      </div>
    </div>
  </header>

  <div class="content">
    <?php if($fd):?><script>document.addEventListener('DOMContentLoaded',()=>toast(<?=json_encode($fd['m'])?>,<?=json_encode($fd['t'])?>));</script><?php endif;?>

    <!-- ════ OVERVIEW ════ -->
    <div class="panel active" id="p-overview">
      <div class="sg">
        <div class="kard kb"><div class="ki">👥</div><div class="kv"><?=number_format($S['users'])?></div><div class="kl">Itilizatè Total</div></div>
        <div class="kard kg"><div class="ki">💰</div><div class="kv" style="font-size:clamp(.8rem,1.4vw,1rem)"><?=H($S['revenue'])?></div><div class="kl">Revni Total Peye</div></div>
        <div class="kard ko"><div class="ki">📦</div><div class="kv"><?=number_format($S['orders'])?></div><div class="kl">Kòmand Total</div></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div class="kard kp"><div class="ki">🏪</div><div class="kv"><?=$S['sellers']?></div><div class="kl">Vandè Aktif</div></div>
        <div class="kard kr"><div class="ki">⏳</div><div class="kv"><?=$S['pend_sell']+$S['pend_ord']?></div><div class="kl">Aksyon An Atant</div></div>
      </div>

      <div style="margin-top:18px">
        <div style="font-family:'Barlow',sans-serif;font-size:13px;font-weight:800;color:var(--tx);margin-bottom:10px">🔐 Pèmisyon Ou</div>
        <div style="display:flex;flex-wrap:wrap;gap:7px">
          <?php
          $permLabels = [
            'manage_users'      => ['👥','Jere Itilizatè'],
            'manage_sellers'    => ['🏪','Apwouve Vandè'],
            'manage_orders'     => ['📦','Jere Kòmand'],
            'send_notifications'=> ['📢','Voye Notifikasyon'],
            'view_fraud'        => ['🛡️','Wè Alèt Fwòd'],
            'view_logs'         => ['📋','Wè Jounal Admin'],
            'view_reports'      => ['📊','Wè Rapò'],
            'manage_delivery'   => ['🚚','Jere Livrezon'],
            'manage_withdrawals'=> ['💰','Jere Retrè'],
          ];
          foreach($permLabels as $key=>[$ico,$lbl]):
            $has = in_array($key,$perms);
          ?>
          <div style="display:flex;align-items:center;gap:5px;padding:5px 12px;border-radius:99px;background:<?=$has?'rgba(6,214,160,.1)':'rgba(131,133,168,.07)'?>;border:1px solid <?=$has?'rgba(6,214,160,.25)':'rgba(131,133,168,.15)'?>;font-size:11px;font-weight:700;color:<?=$has?'#059669':'var(--tx3)'?>">
            <?=$ico?> <?=$lbl?> <?=$has?'✓':'✕'?>
          </div>
          <?php endforeach;?>
        </div>
      </div>
    </div>

    <!-- ════ ITILIZATÈ ════ -->
    <div class="panel" id="p-users">
      <?php if(!can('manage_users')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Non</th><th>Email</th><th>Wòl</th><th>Estatè</th><th>Dat</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($users as $u):
          $fn=trim(($u['prenom']??'').' '.($u['name']??''));
          $bg=['#3b82f6','#10b981','#f59e0b','#8b5cf6'][abs(crc32($u['id']))%4];
        ?>
        <tr>
          <td><div style="display:flex;align-items:center;gap:8px">
            <div style="width:27px;height:27px;border-radius:50%;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;color:#fff;flex-shrink:0"><?=strtoupper(substr($fn,0,2))?></div>
            <span style="font-weight:700;font-size:12px"><?=saEsc($fn)?></span>
          </div></td>
          <td style="font-size:11px"><?=saEsc($u['email'])?></td>
          <td><span class="b <?=$u['role']==='SELLER'?'bs':'ba'?>"><?=$u['role']?></span></td>
          <td><span class="b <?=$u['is_banned']?'bb':'ba'?>"><?=$u['is_banned']?'Banni':'Aktif'?></span></td>
          <td style="font-size:10px;font-family:'JetBrains Mono',monospace"><?=date('d/m/Y',strtotime($u['created_at']))?></td>
          <td><div class="bgrp">
            <?php if(!$u['is_banned']):?>
            <button class="btn btn-d btn-sm" onclick="oBan('<?=$u['id']?>','<?=saEsc(addslashes($fn))?>')">🚫 Ban</button>
            <?php else:?>
            <button class="btn btn-s btn-sm" onclick="sf({action:'unban_user',user_id:'<?=$u['id']?>',panel:'users'})">✅ Debloke</button>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($users)):?><tr><td colspan="6" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen itilizatè</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ VANDÈ ════ -->
    <div class="panel" id="p-sellers">
      <?php if(!can('manage_sellers')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="al al-i">Ou ka apwouve oswa rejte demann vandè yo sèlman.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Boutik</th><th>Vandè</th><th>Email</th><th>Estatè</th><th>Dat</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php
        $sb=['APPROVED'=>'ba','PENDING'=>'bp','REJECTED'=>'bb','BLOCKED'=>'bb'];
        foreach($sellers as $s):
          $fn=trim(($s['prenom']??'').' '.($s['name']??''));?>
        <tr>
          <td><strong style="color:var(--tx);font-size:12px"><?=saEsc($s['store_name'])?></strong></td>
          <td><?=saEsc($fn)?></td>
          <td style="font-size:11px"><?=saEsc($s['email'])?></td>
          <td><span class="b <?=$sb[$s['status']]??'bg2'?>"><?=$s['status']?></span></td>
          <td style="font-size:10px;font-family:'JetBrains Mono',monospace"><?=date('d/m/Y',strtotime($s['created_at']))?></td>
          <td><div class="bgrp">
            <?php if($s['status']==='PENDING'):?>
            <button class="btn btn-s btn-sm" onclick="sf({action:'approve_seller',seller_id:'<?=$s['id']?>',panel:'sellers'})">✅ Apwouve</button>
            <button class="btn btn-d btn-sm" onclick="oRej('<?=$s['id']?>','<?=saEsc(addslashes($s['store_name']))?>')">❌ Rejte</button>
            <?php else:?>
            <span style="font-size:11px;color:var(--tx3)">—</span>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($sellers)):?><tr><td colspan="6" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen vandè</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ KÒMAND ════ -->
    <div class="panel" id="p-orders">
      <?php if(!can('manage_orders')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Nimewo</th><th>Kliyan</th><th>Montan</th><th>Pèman</th><th>Estatè</th><th>Dat</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php
        $stb=['PENDING'=>'bp','PROCESSING'=>'bs','SHIPPED'=>'bs','DELIVERED'=>'ba','CANCELLED'=>'bb'];
        $pb=['PAID'=>'ba','FAILED'=>'bb','PENDING'=>'bp'];
        foreach($orders as $o):
          $fn=trim(($o['cp']??'').' '.($o['cn']??''));?>
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;font-size:10.5px;color:var(--blue)"><?=saEsc($o['order_number']??'#'.substr($o['id'],0,8))?></td>
          <td style="font-size:12px;font-weight:600"><?=saEsc($fn)?></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:var(--gold2);font-weight:700"><?=H($o['total'])?></td>
          <td><span class="b <?=$pb[$o['payment_status']]??'bp'?>"><?=$o['payment_status']?></span></td>
          <td><span class="b <?=$stb[$o['status']]??'bp'?>"><?=$o['status']?></span></td>
          <td style="font-size:10px;font-family:'JetBrains Mono',monospace"><?=date('d/m/Y',strtotime($o['created_at']))?></td>
          <td><button class="btn btn-g btn-sm" onclick="oUO('<?=$o['id']?>','<?=$o['status']?>')">✏️ Mete ajou</button></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($orders)):?><tr><td colspan="7" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen kòmand</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ NOTIFIKASYON ════ -->
    <div class="panel" id="p-notifs">
      <?php if(!can('send_notifications')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="card" style="max-width:520px"><div style="padding:18px 20px">
        <div style="font-family:'Barlow',sans-serif;font-size:14px;font-weight:800;color:var(--tx);margin-bottom:14px">📢 Voye Notifikasyon</div>
        <form method="POST">
          <input type="hidden" name="action" value="send_notification">
          <input type="hidden" name="panel" value="notifs">
          <div class="fg">
            <label class="fl">Destinatè</label>
            <select class="fse" name="target_user_id">
              <option value="all">📢 Tout Itilizatè</option>
              <?php foreach($users as $u): $fn2=trim(($u['prenom']??'').' '.($u['name']??''));?>
              <option value="<?=$u['id']?>"><?=saEsc($fn2)?> (<?=saEsc($u['email'])?>)</option>
              <?php endforeach;?>
            </select>
          </div>
          <div class="fg"><label class="fl">Tit</label><input class="fi" name="notif_title" type="text" placeholder="Tit mesaj..." required></div>
          <div class="fg"><label class="fl">Mesaj</label><textarea class="fta" name="notif_body" placeholder="Kontni notifikasyon an..." required></textarea></div>
          <button type="submit" class="btn btn-p">🔔 Voye</button>
        </form>
      </div></div>
      <?php endif;?>
    </div>

    <!-- ════ FWÒD ════ -->
    <div class="panel" id="p-fraud">
      <?php if(!can('view_fraud')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="al al-w">⚠️ Ou ka wè alèt fwòd yo sèlman. Kontakte Super Admin pou pran aksyon.</div>
      <?php if(empty($fraudAlerts)):?>
      <div class="al al-s">✅ Pa gen alèt fwòd ouvè kounye a.</div>
      <?php else: foreach($fraudAlerts as $fa):
        $sc=['HIGH'=>['bb','🔴'],'MEDIUM'=>['bp','🟠'],'LOW'=>['bg2','🟡']][$fa['severity']]??['bg2','⚪'];
      ?>
      <div class="card" style="margin-bottom:10px"><div style="padding:14px 16px">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px">
          <div>
            <div style="display:flex;gap:7px;align-items:center;margin-bottom:6px">
              <span class="b <?=$sc[0]?>"><?=$sc[1]?> <?=$fa['severity']?></span>
              <span style="font-size:12px;font-weight:700;color:var(--tx)"><?=saEsc($fa['alert_type'])?></span>
            </div>
            <div style="font-size:12px;color:var(--tx2)"><?=saEsc($fa['uname']??'—')?> · <?=saEsc($fa['uemail']??'—')?></div>
            <div style="font-size:11.5px;color:var(--tx3);margin-top:4px;line-height:1.5"><?=saEsc(mb_substr($fa['details']??'—',0,120))?></div>
          </div>
          <div style="font-size:9px;color:var(--tx3);font-family:'JetBrains Mono',monospace;flex-shrink:0"><?=ts($fa['created_at'])?></div>
        </div>
      </div></div>
      <?php endforeach; endif;?>
      <?php endif;?>
    </div>

    <!-- ════ JOUNAL ════ -->
    <div class="panel" id="p-logs">
      <?php if(!can('view_logs')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Aksyon</th><th>Admin</th><th>Sib</th><th>Detay</th><th>Dat</th></tr></thead>
        <tbody>
        <?php foreach($logs as $log):?>
        <tr>
          <td><span class="b bs" style="font-size:9px"><?=saEsc($log['action'])?></span></td>
          <td style="font-size:11px"><?=saEsc($log['an']??'Admin')?></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:10px;color:var(--blue)"><?=saEsc($log['target_type']??'—')?></td>
          <td style="font-size:11px;max-width:180px"><?=saEsc(mb_substr($log['details']??'—',0,70))?></td>
          <td style="font-size:9.5px;font-family:'JetBrains Mono',monospace"><?=date('d/m H:i',strtotime($log['created_at']))?></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($logs)):?><tr><td colspan="5" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen jounal</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ RAPÒ ════ -->
    <div class="panel" id="p-reports">
      <?php if(!can('view_reports')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="sg">
        <div class="kard kg"><div class="ki">💰</div><div class="kv" style="font-size:clamp(.75rem,1.3vw,.95rem)"><?=H($reportStats['today']??0)?></div><div class="kl">Revni Jodi a</div></div>
        <div class="kard kb"><div class="ki">📅</div><div class="kv" style="font-size:clamp(.75rem,1.3vw,.95rem)"><?=H($reportStats['week']??0)?></div><div class="kl">Revni 7 Jou</div></div>
        <div class="kard kp"><div class="ki">🗓️</div><div class="kv" style="font-size:clamp(.75rem,1.3vw,.95rem)"><?=H($reportStats['month']??0)?></div><div class="kl">Revni 30 Jou</div></div>
      </div>
      <div class="al al-i">📊 Ou ka wè estatistik yo sèlman — sa a se yon seksyon lekti sèlman.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Total Vann</th><th>Revni</th></tr></thead>
        <tbody>
        <?php foreach($topProducts as $tp):?>
        <tr>
          <td style="font-size:12px;font-weight:600;color:var(--tx)"><?=saEsc($tp['name'])?></td>
          <td><span class="b bs"><?=number_format($tp['qty'])?></span></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:var(--gold2);font-weight:700"><?=H($tp['rev'])?></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($topProducts)):?><tr><td colspan="3" style="text-align:center;padding:24px;color:var(--tx3)">Poko gen done vant</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ LIVREZON ════ -->
    <div class="panel" id="p-delivery">
      <?php if(!can('manage_delivery')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="al al-i">🚚 Ou ka mete ajou kòmand ki Ap Prepare oswa An Wout sèlman.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Nimewo</th><th>Kliyan</th><th>Adrès Livrezon</th><th>Telefòn</th><th>Estatè</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php
        $dstb=['PROCESSING'=>'bp','SHIPPED'=>'bs'];
        foreach($deliveries as $d):
          $fn=trim(($d['cp']??'').' '.($d['cn']??''));
          $addr = trim(($d['ship_address']??'').' '.($d['ship_city']??'').' '.($d['ship_department']??''));
        ?>
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;font-size:10.5px;color:var(--blue)"><?=saEsc($d['order_number']??'#'.substr($d['id'],0,8))?></td>
          <td style="font-size:12px;font-weight:600"><?=saEsc($fn)?></td>
          <td style="font-size:11px;max-width:200px"><?=saEsc($addr ?: '—')?></td>
          <td style="font-size:11px;font-family:'JetBrains Mono',monospace"><?=saEsc($d['ship_phone']??'—')?></td>
          <td><span class="b <?=$dstb[$d['status']]??'bg2'?>"><?=$d['status']?></span></td>
          <td><div class="bgrp">
            <?php if($d['status']==='PROCESSING'):?>
            <button class="btn btn-p btn-sm" onclick="sf({action:'update_delivery',order_id:'<?=$d['id']?>',status:'SHIPPED',panel:'delivery'})">🚚 Mete An Wout</button>
            <?php elseif($d['status']==='SHIPPED'):?>
            <button class="btn btn-s btn-sm" onclick="sf({action:'update_delivery',order_id:'<?=$d['id']?>',status:'DELIVERED',panel:'delivery'})">✅ Mete Livre</button>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($deliveries)):?><tr><td colspan="6" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen livrezon an atant</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ RETRÈ ════ -->
    <div class="panel" id="p-withdrawals">
      <?php if(!can('manage_withdrawals')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="al al-i">💰 Retrè kat bankè (Stripe) otomatik dwe trete nan Admin Prensipal la.</div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Boutik</th><th>Vandè</th><th>Montan</th><th>Metòd</th><th>Estatè</th><th>Dat</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php
        $wstb=['PENDING'=>'bp','APPROVED'=>'ba','PROCESSING'=>'bs','COMPLETED'=>'ba','REJECTED'=>'bb'];
        foreach($withdrawals as $w):?>
        <tr>
          <td><strong style="color:var(--tx);font-size:12px"><?=saEsc($w['store_name'])?></strong></td>
          <td style="font-size:11px"><?=saEsc($w['seller_name'])?></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:var(--gold2);font-weight:700"><?=H($w['amount'])?></td>
          <td style="font-size:11px"><?=saEsc($w['pm_type']??'—')?></td>
          <td><span class="b <?=$wstb[$w['status']]??'bg2'?>"><?=$w['status']?></span></td>
          <td style="font-size:10px;font-family:'JetBrains Mono',monospace"><?=date('d/m/Y',strtotime($w['created_at']))?></td>
          <td><div class="bgrp">
            <?php if($w['status']==='PENDING'):?>
            <button class="btn btn-s btn-sm" onclick="sf({action:'approve_withdrawal',withdrawal_id:'<?=$w['id']?>',panel:'withdrawals'})">✅ Apwouve</button>
            <button class="btn btn-d btn-sm" onclick="oRejWd('<?=$w['id']?>')">❌ Rejte</button>
            <?php else:?>
            <span style="font-size:11px;color:var(--tx3)">—</span>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($withdrawals)):?><tr><td colspan="7" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen demann retrè</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ PWODUI ════ -->
    <div class="panel" id="p-products">
      <?php if(!can('manage_products')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Vandè</th><th>Pri</th><th>Stock</th><th>Estatè</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($products as $p): ?>
        <tr>
          <td style="font-size:12px;font-weight:700;max-width:200px"><?=saEsc($p['title'])?></td>
          <td style="font-size:11px;color:var(--tx2)"><?=saEsc($p['store_name'])?></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:var(--gold2);font-weight:700"><?=H($p['price'])?></td>
          <td style="font-size:12px;font-weight:700"><?=(int)$p['stock']?></td>
          <td><?php if($p['admin_blocked']):?><span class="b bb">🚫 Bloke</span><?php else:?><span class="b ba">✅ Aktif</span><?php endif;?></td>
          <td>
            <?php if($p['admin_blocked']): ?>
            <button class="btn btn-s btn-sm" onclick="sf({action:'unblock_product',product_id:'<?=$p['id']?>',panel:'products'})">✅ Debloke</button>
            <?php else: ?>
            <button class="btn btn-d btn-sm" onclick="oBlockProd('<?=$p['id']?>','<?=saEsc(addslashes($p['title']))?>')">🚫 Bloke</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($products)):?><tr><td colspan="6" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen pwodui</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

    <!-- ════ ALÈT STOCK ════ -->
    <div class="panel" id="p-stock">
      <?php if(!can('manage_stock')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div class="al al-w">📉 Pwodui ki gen <?=$stockThreshold?> oswa mwens an stock.</div>
      <?php if(empty($lowStockProducts)):?>
      <div class="al al-s">✅ Pa gen pwodui ki prèske fini kounye a.</div>
      <?php else: ?>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Pwodui</th><th>Vandè</th><th>Stock Rete</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($lowStockProducts as $p): ?>
        <tr>
          <td style="font-size:12px;font-weight:700;max-width:220px"><?=saEsc($p['title'])?></td>
          <td style="font-size:11px;color:var(--tx2)"><?=saEsc($p['store_name'])?></td>
          <td><span class="b <?=$p['stock']<=0?'bb':'bp'?>"><?=(int)$p['stock']?> rete</span></td>
          <td><button class="btn btn-g btn-sm" onclick="sf({action:'notify_low_stock',product_id:'<?=$p['id']?>',panel:'stock'})">📉 Notifye Vandè</button></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
      <?php endif;?>
    </div>

    <!-- ════ KOUPON ════ -->
    <div class="panel" id="p-coupons">
      <?php if(!can('manage_coupons')): ?>
      <div class="lock"><div class="lock-ico">🔒</div><p>Ou pa gen aksè a seksyon sa a.</p></div>
      <?php else: ?>
      <div style="margin-bottom:14px"><button class="btn btn-p btn-sm" onclick="om('m-addcoupon')">+ Kreye Koupon</button></div>
      <div class="tw"><div class="tw-s"><table>
        <thead><tr><th>Kòd</th><th>Rabè</th><th>Min. Acha</th><th>Itilize</th><th>Ekspire</th><th>Estatè</th><th>Aksyon</th></tr></thead>
        <tbody>
        <?php foreach($coupons as $c):
          $rabe = $c['type']==='percent' ? $c['discount_percent'].'%' : H($c['discount_value']);
        ?>
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px;font-weight:700;color:var(--blue)"><?=saEsc($c['code'])?></td>
          <td style="font-size:12px;font-weight:700;color:var(--gold2)"><?=$rabe?></td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:11px"><?=H($c['min_purchase'])?></td>
          <td style="font-size:11px"><?=(int)$c['used_count']?><?=$c['usage_limit']?' / '.$c['usage_limit']:''?></td>
          <td style="font-size:10px;font-family:'JetBrains Mono',monospace"><?=$c['valid_until']?date('d/m/Y',strtotime($c['valid_until'])):'—'?></td>
          <td><?php if($c['is_active']):?><span class="b ba">✅ Aktif</span><?php else:?><span class="b bg2">⏸ Inaktif</span><?php endif;?></td>
          <td>
            <div class="bgrp">
              <button class="btn btn-g btn-sm" onclick="sf({action:'toggle_coupon',coupon_id:'<?=$c['id']?>',active:<?=$c['is_active']?0:1?>,panel:'coupons'})"><?=$c['is_active']?'⏸':'✅'?></button>
              <button class="btn btn-d btn-sm" onclick="if(confirm('Efase koupon sa a?'))sf({action:'delete_coupon',coupon_id:'<?=$c['id']?>',panel:'coupons'})">🗑️</button>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
        <?php if(empty($coupons)):?><tr><td colspan="7" style="text-align:center;padding:24px;color:var(--tx3)">Pa gen koupon</td></tr><?php endif;?>
        </tbody>
      </table></div></div>
      <?php endif;?>
    </div>

  </div><!-- /content -->
</div><!-- /main -->
</div><!-- /shell -->

<!-- MODAL: Ban User -->
<div class="ov" id="m-ban" onclick="if(event.target===this)cm('m-ban')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🚫 Bloke Itilizatè</div><button class="mc" onclick="cm('m-ban')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="ban_user"><input type="hidden" name="panel" value="users">
    <input type="hidden" name="user_id" id="ban-uid">
    <div class="mb">
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Itilizatè: <strong id="ban-name"></strong></p>
      <div class="fg"><label class="fl">Rezon</label><input class="fi" name="reason" type="text" placeholder="Rezon blokaj la..." required></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-ban')">Anile</button><button type="submit" class="btn btn-d">🚫 Bloke</button></div>
  </form>
</div></div>

<!-- MODAL: Reject Seller -->
<div class="ov" id="m-rej" onclick="if(event.target===this)cm('m-rej')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">❌ Rejte Vandè</div><button class="mc" onclick="cm('m-rej')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="reject_seller"><input type="hidden" name="panel" value="sellers">
    <input type="hidden" name="seller_id" id="rej-sid">
    <div class="mb">
      <p style="font-size:13px;color:var(--tx);margin-bottom:10px">Boutik: <strong id="rej-sn"></strong></p>
      <div class="fg"><label class="fl">Rezon Reji</label><textarea class="fta" name="reason" placeholder="Rezon..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-rej')">Anile</button><button type="submit" class="btn btn-d">❌ Rejte</button></div>
  </form>
</div></div>

<!-- MODAL: Update Order -->
<div class="ov" id="m-uo" onclick="if(event.target===this)cm('m-uo')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">✏️ Mete Ajou Kòmand</div><button class="mc" onclick="cm('m-uo')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="update_order"><input type="hidden" name="panel" value="orders">
    <input type="hidden" name="order_id" id="uo-id">
    <div class="mb">
      <div class="al al-i">📲 Kliyan an pral resevwa yon notifikasyon otomatikman.</div>
      <div class="fg"><label class="fl">Nouvo Estatè</label>
        <select class="fse" name="status" id="uo-st">
          <option value="PROCESSING">🔄 Ap Prepare</option>
          <option value="SHIPPED">🚚 An Wout</option>
          <option value="DELIVERED">✅ Livre</option>
          <option value="CANCELLED">❌ Anile</option>
        </select>
      </div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-uo')">Anile</button><button type="submit" class="btn btn-p">💾 Sove</button></div>
  </form>
</div></div>

<!-- MODAL: Reject Withdrawal -->
<div class="ov" id="m-rejwd" onclick="if(event.target===this)cm('m-rejwd')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">❌ Rejte Demann Retrè</div><button class="mc" onclick="cm('m-rejwd')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="reject_withdrawal"><input type="hidden" name="panel" value="withdrawals">
    <input type="hidden" name="withdrawal_id" id="rejwd-id">
    <div class="mb">
      <div class="fg"><label class="fl">Rezon Reji (opsyonèl)</label><textarea class="fta" name="admin_note" placeholder="Rezon..."></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-rejwd')">Anile</button><button type="submit" class="btn btn-d">❌ Rejte</button></div>
  </form>
</div></div>

<!-- MODAL: Block Product -->
<div class="ov" id="m-blockprod" onclick="if(event.target===this)cm('m-blockprod')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🚫 Bloke Pwodui</div><button class="mc" onclick="cm('m-blockprod')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="block_product"><input type="hidden" name="panel" value="products">
    <input type="hidden" name="product_id" id="bp-id">
    <div class="mb">
      <div style="font-size:13px;color:var(--tx);margin-bottom:12px">Pwodui: <strong id="bp-name"></strong></div>
      <div class="fg"><label class="fl">Rezon Blokaj</label><textarea class="fta" name="reason" placeholder="Poukisa w bloke pwodui sa a..." required></textarea></div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-blockprod')">Anile</button><button type="submit" class="btn btn-d">🚫 Bloke</button></div>
  </form>
</div></div>

<!-- MODAL: Add Coupon -->
<div class="ov" id="m-addcoupon" onclick="if(event.target===this)cm('m-addcoupon')"><div class="modal" onclick="event.stopPropagation()">
  <div class="mh"><div class="mt2">🎟️ Kreye Koupon</div><button class="mc" onclick="cm('m-addcoupon')">×</button></div>
  <form method="POST"><input type="hidden" name="action" value="add_coupon"><input type="hidden" name="panel" value="coupons">
    <div class="mb">
      <div class="fg"><label class="fl">Kòd Koupon</label><input class="fi" type="text" name="code" placeholder="EX: PROMO2026" required style="text-transform:uppercase"></div>
      <div class="fg-grid">
        <div class="fg">
          <label class="fl">Tip Rabè</label>
          <select class="fi" name="type">
            <option value="percent">Pousantaj (%)</option>
            <option value="fixed">Montan Fiks (HTG)</option>
          </select>
        </div>
        <div class="fg"><label class="fl">Valè</label><input class="fi" type="number" step="0.01" name="value" placeholder="10" required></div>
      </div>
      <div class="fg-grid">
        <div class="fg"><label class="fl">Acha Min. (HTG)</label><input class="fi" type="number" step="0.01" name="min_purchase" placeholder="0"></div>
        <div class="fg"><label class="fl">Ekspire (opsyonèl)</label><input class="fi" type="date" name="valid_until"></div>
      </div>
    </div>
    <div class="mf"><button type="button" class="btn btn-g" onclick="cm('m-addcoupon')">Anile</button><button type="submit" class="btn btn-p">🎟️ Kreye</button></div>
  </form>
</div></div>

<div id="toast"><span id="tico">✅</span><span id="tmsg"></span></div>

<script>
const panels=['overview','users','sellers','orders','notifs','fraud','logs','reports','delivery','withdrawals','products','stock','coupons'];

function go(id,title){
  panels.forEach(p=>{
    const el=document.getElementById('p-'+p);
    const ni=document.getElementById('ni-'+p);
    if(el) el.classList.remove('active');
    if(ni) ni.classList.remove('active');
  });
  const el=document.getElementById('p-'+id);
  const ni=document.getElementById('ni-'+id);
  if(el) el.classList.add('active');
  if(ni) ni.classList.add('active');
  const parts=title.split(' ');
  document.getElementById('pico').textContent=parts[0];
  document.getElementById('ptitle').textContent=parts.slice(1).join(' ');
  history.replaceState(null,'','?panel='+id);
}

// Init panel selon URL
const cp=new URLSearchParams(location.search).get('panel')||'overview';
const titles={overview:'📊 Tableau de bord',users:'👥 Itilizatè',sellers:'🏪 Vandè',orders:'📦 Kòmand',notifs:'📢 Notifikasyon',fraud:'🛡️ Deteksyon Fwòd',logs:'📋 Jounal Admin',reports:'📊 Rapò',delivery:'🚚 Livrezon',withdrawals:'💰 Retrè',products:'🛒 Pwodui',stock:'📉 Alèt Stock',coupons:'🎟️ Koupon'};
if(titles[cp]) go(cp, titles[cp]);

function om(id){document.getElementById(id)?.classList.add('open');}
function cm(id){document.getElementById(id)?.classList.remove('open');}
function sf(data){
  const f=document.createElement('form');f.method='POST';
  Object.entries(data).forEach(([k,v])=>{const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i);});
  document.body.appendChild(f);f.submit();
}
function oBan(uid,name){document.getElementById('ban-uid').value=uid;document.getElementById('ban-name').textContent=name;om('m-ban');}
function oRej(sid,name){document.getElementById('rej-sid').value=sid;document.getElementById('rej-sn').textContent=name;om('m-rej');}
function oUO(oid,cur){document.getElementById('uo-id').value=oid;if(cur)document.getElementById('uo-st').value=cur;om('m-uo');}
function oRejWd(wid){document.getElementById('rejwd-id').value=wid;om('m-rejwd');}
function oBlockProd(pid,name){document.getElementById('bp-id').value=pid;document.getElementById('bp-name').textContent=name;om('m-blockprod');}

let tT;
function toast(msg,type='s'){
  const icons={s:'✅',e:'🚫',w:'⚠️',i:'ℹ️'};
  document.getElementById('tico').textContent=icons[type]||'✅';
  document.getElementById('tmsg').textContent=msg;
  const el=document.getElementById('toast');
  el.classList.add('show');clearTimeout(tT);
  tT=setTimeout(()=>el.classList.remove('show'),4000);
}
</script>
</body>
</html>