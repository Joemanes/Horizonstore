<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();

$db        = getDB();
$adminUser = currentUser();
$pageTitle = 'Jesyon Vandè — Admin';

// ─── POST ACTIONS ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Block product with notification to seller
    if ($action === 'block_product') {
        $pid    = $_POST['product_id'] ?? '';
        $reason = trim($_POST['reason'] ?? 'Kalite imaj pa bon');
        $db->prepare("UPDATE products SET admin_blocked=1, admin_block_reason=?, is_active=0 WHERE id=?")->execute([$reason, $pid]);
        // Notify seller
        $prod = $db->prepare("SELECT p.title, s.user_id, s.id as sid FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $prod->execute([$pid]); $prod = $prod->fetch();
        if ($prod) {
            sendNotification('PRODUCT_BLOCKED', '🚫 Pwodui Bloke', "Pwodui « {$prod['title']} » bloke. Rezon: $reason", $prod['user_id'], $prod['sid']);
        }
        setFlash('success', "Pwodui bloke. Vandè notifye.");
        header("Location: vendors.php?tab=products&seller=" . ($_POST['seller_id'] ?? '')); exit;
    }

    if ($action === 'unblock_product') {
        $pid = $_POST['product_id'] ?? '';
        $db->prepare("UPDATE products SET admin_blocked=0, admin_block_reason=NULL, is_active=1 WHERE id=?")->execute([$pid]);
        $prod = $db->prepare("SELECT p.title, s.user_id, s.id as sid FROM products p JOIN sellers s ON p.seller_id=s.id WHERE p.id=?");
        $prod->execute([$pid]); $prod = $prod->fetch();
        if ($prod) {
            sendNotification('PRODUCT_UNBLOCKED', '✅ Pwodui Debloke', "Pwodui « {$prod['title']} » aktif ankò!", $prod['user_id'], $prod['sid']);
        }
        setFlash('success', "Pwodui debloke.");
        header("Location: vendors.php?tab=products&seller=" . ($_POST['seller_id'] ?? '')); exit;
    }

    // Wallet: activate/approve currency account
    if ($action === 'approve_wallet_currency') {
        $uid      = $_POST['user_id'] ?? '';
        $currency = $_POST['currency'] ?? 'HTG'; // HTG or USD
        $col      = $currency === 'USD' ? 'account_usd_enabled' : 'account_htg_enabled';
        $db->prepare("UPDATE wallets SET {$col}=1, accounts_configured=1 WHERE user_id=?")->execute([$uid]);
        // Notify seller
        $sel = $db->prepare("SELECT s.id FROM sellers s WHERE s.user_id=?"); $sel->execute([$uid]); $sel = $sel->fetch();
        sendNotification('WALLET_APPROVED', '💰 Kont Pòtfèy Aktif', "Kont $currency ou nan pòtfèy ou aktif pa admin.", $uid, $sel['id'] ?? null);
        setFlash('success', "Kont $currency aktive.");
        header("Location: vendors.php?tab=wallet&uid=" . $uid); exit;
    }

    // Send message to vendor(s)
    if ($action === 'send_message') {
        $target   = $_POST['target'] ?? 'all';  // all, sellers, or specific user_id
        $subject  = trim($_POST['subject'] ?? '');
        $body     = trim($_POST['body'] ?? '');
        $adminId  = $adminUser['id'];

        if ($subject && $body) {
            if ($target === 'all') {
                $users = $db->query("SELECT id FROM users WHERE is_banned=0 AND role != 'ADMIN'")->fetchAll();
                foreach ($users as $u) {
                    $db->prepare("INSERT INTO messages (id,from_user_id,to_user_id,is_broadcast,broadcast_target,subject,body) VALUES (?,?,?,1,'ALL',?,?)")
                       ->execute([uuid(), $adminId, $u['id'], $subject, $body]);
                }
                sendNotification('ADMIN_MSG', $subject, $body, null);
                setFlash('success', "Mesaj voye bay tout itilizatè (" . count($users) . ").");
            } elseif ($target === 'sellers') {
                $sellers = $db->query("SELECT u.id FROM users u JOIN sellers s ON s.user_id=u.id WHERE s.status='APPROVED'")->fetchAll();
                foreach ($sellers as $u) {
                    $db->prepare("INSERT INTO messages (id,from_user_id,to_user_id,is_broadcast,broadcast_target,subject,body) VALUES (?,?,?,1,'SELLERS',?,?)")
                       ->execute([uuid(), $adminId, $u['id'], $subject, $body]);
                    sendNotification('ADMIN_MSG', $subject, $body, $u['id']);
                }
                setFlash('success', "Mesaj voye bay " . count($sellers) . " vandè.");
            } else {
                // specific user
                $db->prepare("INSERT INTO messages (id,from_user_id,to_user_id,subject,body) VALUES (?,?,?,?,?)")
                   ->execute([uuid(), $adminId, $target, $subject, $body]);
                sendNotification('ADMIN_MSG', $subject, $body, $target);
                setFlash('success', "Mesaj voye.");
            }
        }
        header("Location: vendors.php?tab=messages"); exit;
    }

    // Reply to a message
    if ($action === 'reply_message') {
        $toId    = $_POST['to_user_id'] ?? '';
        $subject = trim($_POST['subject'] ?? 'Repons Admin');
        $body    = trim($_POST['body'] ?? '');
        $parent  = $_POST['parent_id'] ?? null;
        if ($body && $toId) {
            $db->prepare("INSERT INTO messages (id,from_user_id,to_user_id,subject,body,parent_id) VALUES (?,?,?,?,?,?)")
               ->execute([uuid(), $adminUser['id'], $toId, $subject, $body, $parent ?: null]);
            sendNotification('ADMIN_REPLY', '💬 ' . $subject, $body, $toId);
            setFlash('success', "Repons voye.");
        }
        header("Location: vendors.php?tab=messages&thread=" . ($parent ?? '')); exit;
    }

    header("Location: vendors.php"); exit;
}

// ─── LOAD DATA ─────────────────────────────────────────────────
$activeTab    = $_GET['tab'] ?? 'products';
$sellerFilter = $_GET['seller'] ?? '';
$flash        = getFlash();

// Load all approved sellers for dropdown
$allSellers = $db->query("SELECT s.id, s.store_name, u.name, u.email FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.status='APPROVED' ORDER BY s.store_name")->fetchAll();

// Products tab: load products, optionally filtered by seller
$products = [];
if ($activeTab === 'products' || $activeTab === '') {
    $sql = "SELECT p.*, s.store_name, s.id as seller_id, u.name as seller_name, c.name as cat_name
            FROM products p
            JOIN sellers s ON p.seller_id=s.id
            JOIN users u ON s.user_id=u.id
            LEFT JOIN categories c ON p.category_id=c.id
            WHERE s.status='APPROVED'";
    $params = [];
    if ($sellerFilter) { $sql .= " AND s.id=?"; $params[] = $sellerFilter; }
    $sql .= " ORDER BY s.store_name, p.created_at DESC LIMIT 300";
    $st = $db->prepare($sql); $st->execute($params); $products = $st->fetchAll();
}

// Wallet tab
$walletUser = null; $wallet = null; $walletSeller = null;
if ($activeTab === 'wallet') {
    $uid = $_GET['uid'] ?? '';
    if ($uid) {
        $walletUser = $db->prepare("SELECT * FROM users WHERE id=?"); $walletUser->execute([$uid]); $walletUser = $walletUser->fetch();
        $walletSeller = $db->prepare("SELECT * FROM sellers WHERE user_id=?"); $walletSeller->execute([$uid]); $walletSeller = $walletSeller->fetch();
        $db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(), $uid]);
        $wallet = $db->prepare("SELECT * FROM wallets WHERE user_id=?"); $wallet->execute([$uid]); $wallet = $wallet->fetch();
    }
}

// Messages tab
$messages = [];
$threadMessages = [];
$threadId = $_GET['thread'] ?? '';
if ($activeTab === 'messages') {
    if ($threadId) {
        $threadMessages = $db->prepare("
            SELECT m.*, u.name as sender_name, u.email as sender_email
            FROM messages m JOIN users u ON m.from_user_id=u.id
            WHERE m.id=? OR m.parent_id=?
            ORDER BY m.created_at ASC
        ");
        $threadMessages->execute([$threadId, $threadId]); $threadMessages = $threadMessages->fetchAll();
        // Mark as read
        $db->prepare("UPDATE messages SET is_read=1 WHERE (id=? OR parent_id=?) AND to_user_id=?")
           ->execute([$threadId, $threadId, $adminUser['id']]);
    } else {
        $messages = $db->query("
            SELECT m.*, u.name as sender_name, u.email as sender_email,
                   fu.name as from_name
            FROM messages m
            JOIN users u ON m.from_user_id=u.id
            LEFT JOIN users fu ON m.to_user_id=fu.id
            WHERE (m.to_user_id='{$adminUser['id']}' OR m.from_user_id='{$adminUser['id']}')
              AND m.parent_id IS NULL
            ORDER BY m.created_at DESC
            LIMIT 100
        ")->fetchAll();
    }
}

// Count products per seller (for product tab grouping)
$productsBySeller = [];
foreach ($products as $p) {
    $productsBySeller[$p['seller_id']][] = $p;
}

include __DIR__ . '/../../../frontend/components/header.php';
?>

<style>
/* ─── Main wrapper ─── */
.vm-wrap { max-width:1400px; margin:0 auto; padding:28px 20px; }
.vm-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; flex-wrap:wrap; gap:12px; }
.vm-title { font-size:1.6rem; font-weight:900; color:#fff; letter-spacing:-.5px; }
.vm-title span { color:var(--gold); }

/* ─── Tabs ─── */
.vm-tabs { display:flex; gap:4px; background:rgba(255,255,255,.04); border-radius:12px; padding:5px; margin-bottom:28px; border:1px solid rgba(255,255,255,.08); flex-wrap:wrap; }
.vm-tab { flex:1; min-width:120px; padding:10px 18px; border-radius:8px; font-size:.87rem; font-weight:600; color:#8a9bb5; text-align:center; cursor:pointer; transition:all .2s; text-decoration:none; display:flex; align-items:center; justify-content:center; gap:6px; }
.vm-tab:hover { color:#fff; background:rgba(255,255,255,.05); }
.vm-tab.active { background:linear-gradient(135deg,#1e3a5f,#0f2340); color:#fff; box-shadow:0 2px 12px rgba(0,0,0,.3); }
.vm-tab .badge { background:var(--gold); color:#000; border-radius:999px; padding:1px 7px; font-size:.72rem; font-weight:800; }

/* ─── Seller filter bar ─── */
.seller-filter { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); border-radius:12px; padding:16px 20px; margin-bottom:22px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
.seller-filter label { color:#8a9bb5; font-size:.85rem; font-weight:600; white-space:nowrap; }
.seller-filter select, .seller-filter input { background:#0d1929; border:1px solid rgba(255,255,255,.12); border-radius:8px; color:#fff; padding:8px 14px; font-size:.87rem; min-width:220px; }
.seller-filter select:focus, .seller-filter input:focus { outline:none; border-color:var(--gold); }
.btn-go { background:var(--gold); color:#000; border:none; border-radius:8px; padding:8px 18px; font-weight:700; font-size:.85rem; cursor:pointer; }
.btn-go:hover { opacity:.9; }

/* ─── Seller accordion ─── */
.seller-section { background:rgba(255,255,255,.03); border:1px solid rgba(255,255,255,.08); border-radius:14px; margin-bottom:18px; overflow:hidden; }
.seller-header { padding:18px 22px; display:flex; align-items:center; gap:14px; cursor:pointer; transition:background .2s; user-select:none; }
.seller-header:hover { background:rgba(255,255,255,.04); }
.seller-avatar { width:46px; height:46px; border-radius:12px; background:#0d1b2e; display:flex; align-items:center; justify-content:center; flex-shrink:0; overflow:hidden; cursor:zoom-in; }
.seller-avatar img { width:100%; height:100%; object-fit:contain; padding:4px; }
.swc-avatar { width:40px; height:40px; border-radius:10px; background:#0d1b2e; display:flex; align-items:center; justify-content:center; flex-shrink:0; overflow:hidden; cursor:zoom-in; }
.swc-avatar img { width:100%; height:100%; object-fit:contain; padding:3px; }
/* Logo fullscreen overlay */
#logoViewer { display:none; position:fixed; inset:0; background:rgba(0,0,0,.92); z-index:99999; align-items:center; justify-content:center; cursor:zoom-out; }
#logoViewer.open { display:flex; }
#logoViewer img { max-width:80vw; max-height:80vh; object-fit:contain; border-radius:16px; box-shadow:0 0 60px rgba(59,130,246,.3); }
.seller-info { flex:1; }
.seller-info h3 { font-size:1rem; font-weight:700; color:#fff; margin:0 0 2px; }
.seller-info p { font-size:.8rem; color:#6b7a8d; margin:0; }
.seller-stats { display:flex; gap:14px; align-items:center; }
.stat-chip { background:rgba(255,255,255,.06); border-radius:8px; padding:5px 12px; font-size:.8rem; color:#8a9bb5; }
.stat-chip strong { color:#fff; }
.stat-chip.blocked { background:rgba(239,68,68,.15); color:#f87171; }
.chevron-icon { color:#4a5568; transition:transform .3s; font-size:.9rem; }
.seller-section.open .chevron-icon { transform:rotate(180deg); }

/* ─── Products grid ─── */
.products-panel { display:none; padding:0 22px 22px; }
.seller-section.open .products-panel { display:block; }
.prod-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:16px; margin-top:16px; }

/* ─── Product card ─── */
.prod-card { background:#0d1929; border:1px solid rgba(255,255,255,.08); border-radius:12px; overflow:hidden; transition:all .2s; position:relative; }
.prod-card:hover { border-color:rgba(201,168,76,.3); transform:translateY(-2px); }
.prod-card.blocked-card { border-color:rgba(239,68,68,.4); opacity:.8; }
.prod-imgs { position:relative; height:180px; background:#0a1220; overflow:hidden; cursor:pointer; }
.prod-imgs img { width:100%; height:100%; object-fit:cover; transition:transform .3s; }
.prod-imgs:hover img { transform:scale(1.05); }
.img-nav { position:absolute; bottom:8px; left:50%; transform:translateX(-50%); display:flex; gap:4px; }
.img-dot { width:6px; height:6px; border-radius:50%; background:rgba(255,255,255,.4); cursor:pointer; transition:all .2s; }
.img-dot.active { background:#fff; width:16px; border-radius:3px; }
.img-counter { position:absolute; top:8px; right:8px; background:rgba(0,0,0,.7); color:#fff; border-radius:6px; padding:2px 8px; font-size:.75rem; font-weight:700; }
.quality-overlay { position:absolute; top:8px; left:8px; display:flex; gap:4px; }
.quality-badge { border-radius:6px; padding:3px 8px; font-size:.72rem; font-weight:700; }
.quality-ok  { background:rgba(34,197,94,.2); color:#4ade80; border:1px solid rgba(34,197,94,.3); }
.quality-low { background:rgba(239,68,68,.2); color:#f87171; border:1px solid rgba(239,68,68,.3); }
.blocked-banner { position:absolute; inset:0; background:rgba(0,0,0,.7); display:flex; align-items:center; justify-content:center; flex-direction:column; gap:6px; }
.blocked-banner i { font-size:2rem; color:#f87171; }
.blocked-banner span { color:#f87171; font-weight:700; font-size:.85rem; }

.prod-body { padding:14px; }
.prod-title { font-size:.9rem; font-weight:700; color:#e2e8f0; margin:0 0 6px; line-height:1.35; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.prod-meta { display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:12px; }
.prod-price { font-size:1rem; font-weight:800; color:var(--gold); }
.prod-cat { background:rgba(59,130,246,.15); color:#60a5fa; border-radius:5px; padding:2px 8px; font-size:.72rem; font-weight:600; }
.prod-stock { background:rgba(255,255,255,.07); color:#8a9bb5; border-radius:5px; padding:2px 8px; font-size:.72rem; }

.prod-actions { display:flex; gap:6px; flex-wrap:wrap; }
.btn-sm { padding:5px 12px; border-radius:7px; font-size:.78rem; font-weight:700; cursor:pointer; border:none; transition:all .2s; display:inline-flex; align-items:center; gap:4px; }
.btn-block  { background:rgba(239,68,68,.15); color:#f87171; border:1px solid rgba(239,68,68,.3); }
.btn-block:hover  { background:rgba(239,68,68,.3); }
.btn-unblock{ background:rgba(34,197,94,.15); color:#4ade80; border:1px solid rgba(34,197,94,.3); }
.btn-unblock:hover{ background:rgba(34,197,94,.3); }
.btn-view   { background:rgba(255,255,255,.06); color:#cbd5e1; border:1px solid rgba(255,255,255,.1); }
.btn-view:hover { background:rgba(255,255,255,.12); }

/* ─── Block modal ─── */
.modal-bg { display:none; position:fixed; inset:0; background:rgba(0,0,0,.75); z-index:9000; align-items:center; justify-content:center; padding:20px; }
.modal-bg.open { display:flex; }
.modal-box { background:#0f1e2e; border:1px solid rgba(255,255,255,.12); border-radius:16px; padding:28px; width:100%; max-width:480px; animation:slideUp .25s ease; }
@keyframes slideUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
.modal-title { font-size:1.1rem; font-weight:800; color:#fff; margin:0 0 6px; }
.modal-sub { font-size:.85rem; color:#6b7a8d; margin:0 0 20px; }
.modal-textarea { width:100%; background:#0d1929; border:1px solid rgba(255,255,255,.12); border-radius:8px; color:#fff; padding:12px; font-size:.88rem; resize:vertical; min-height:90px; font-family:inherit; box-sizing:border-box; }
.modal-textarea:focus { outline:none; border-color:#f87171; }
.modal-footer { display:flex; gap:10px; justify-content:flex-end; margin-top:16px; }
.btn-cancel { background:transparent; border:1px solid rgba(255,255,255,.15); color:#8a9bb5; border-radius:8px; padding:9px 20px; font-weight:600; font-size:.87rem; cursor:pointer; }
.btn-cancel:hover { border-color:rgba(255,255,255,.3); color:#fff; }
.btn-danger { background:linear-gradient(135deg,#dc2626,#b91c1c); color:#fff; border:none; border-radius:8px; padding:9px 22px; font-weight:700; font-size:.87rem; cursor:pointer; }
.btn-danger:hover { opacity:.88; }
.btn-success { background:linear-gradient(135deg,#16a34a,#15803d); color:#fff; border:none; border-radius:8px; padding:9px 22px; font-weight:700; font-size:.87rem; cursor:pointer; }

/* ─── Image viewer ─── */
.imgviewer-bg { display:none; position:fixed; inset:0; background:rgba(0,0,0,.92); z-index:9999; align-items:center; justify-content:center; }
.imgviewer-bg.open { display:flex; }
.imgviewer-inner { max-width:90vw; max-height:90vh; position:relative; }
.imgviewer-inner img { max-width:90vw; max-height:80vh; object-fit:contain; border-radius:12px; }
.imgviewer-nav { position:absolute; top:50%; transform:translateY(-50%); background:rgba(0,0,0,.7); color:#fff; border:none; border-radius:50%; width:40px; height:40px; cursor:pointer; font-size:1rem; display:flex; align-items:center; justify-content:center; }
.imgviewer-prev { left:-52px; }
.imgviewer-next { right:-52px; }
.imgviewer-close { position:fixed; top:20px; right:20px; background:rgba(255,255,255,.1); border:none; color:#fff; border-radius:50%; width:40px; height:40px; cursor:pointer; font-size:1.1rem; display:flex; align-items:center; justify-content:center; }
.imgviewer-info { text-align:center; color:#8a9bb5; font-size:.85rem; margin-top:10px; }
.imgviewer-quality { display:flex; gap:12px; justify-content:center; margin-top:10px; }
.quality-chip { border-radius:8px; padding:6px 16px; font-weight:700; font-size:.85rem; }

/* ─── Wallet panel ─── */
.wallet-grid { display:grid; grid-template-columns:1fr 1fr; gap:18px; margin-bottom:24px; }
@media(max-width:600px) { .wallet-grid{grid-template-columns:1fr;} }
.wallet-card { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); border-radius:14px; padding:22px; }
.wallet-currency { font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:#8a9bb5; margin:0 0 6px; }
.wallet-amount { font-size:2rem; font-weight:900; color:#fff; margin:0 0 4px; }
.wallet-amount.htg { color:#f59e0b; }
.wallet-amount.usd { color:#34d399; }
.wallet-status { font-size:.8rem; margin:0 0 14px; }
.wallet-status .on  { color:#4ade80; }
.wallet-status .off { color:#f87171; }
.wallet-status .pending { color:#fbbf24; }
.wallet-approve-btn { background:rgba(34,197,94,.15); color:#4ade80; border:1px solid rgba(34,197,94,.3); border-radius:8px; padding:7px 16px; font-weight:700; font-size:.82rem; cursor:pointer; width:100%; }
.wallet-approve-btn:hover { background:rgba(34,197,94,.3); }
.wallet-active-badge { display:inline-flex; align-items:center; gap:5px; background:rgba(34,197,94,.1); color:#4ade80; border-radius:8px; padding:5px 12px; font-size:.8rem; font-weight:700; }
.wallet-note { font-size:.8rem; color:#6b7a8d; margin-top:10px; line-height:1.5; }

/* ─── Messages panel ─── */
.msg-compose { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); border-radius:14px; padding:22px; margin-bottom:24px; }
.msg-compose h3 { font-size:1rem; font-weight:800; color:#fff; margin:0 0 16px; }
.form-row { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
.form-group { flex:1; min-width:200px; }
.form-group label { display:block; font-size:.8rem; font-weight:600; color:#8a9bb5; margin-bottom:6px; }
.form-group select, .form-group input, .form-group textarea { width:100%; background:#0d1929; border:1px solid rgba(255,255,255,.12); border-radius:8px; color:#fff; padding:10px 14px; font-size:.88rem; font-family:inherit; box-sizing:border-box; }
.form-group select:focus, .form-group input:focus, .form-group textarea:focus { outline:none; border-color:var(--gold); }
.form-group textarea { resize:vertical; min-height:100px; }
.btn-send { background:linear-gradient(135deg,var(--gold),#b8960e); color:#000; border:none; border-radius:8px; padding:10px 28px; font-weight:800; font-size:.9rem; cursor:pointer; }
.btn-send:hover { opacity:.9; }

.msg-list { display:flex; flex-direction:column; gap:10px; }
.msg-item { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.08); border-radius:12px; padding:16px 20px; cursor:pointer; transition:all .2s; }
.msg-item:hover { border-color:rgba(201,168,76,.3); background:rgba(255,255,255,.06); }
.msg-item.unread { border-color:rgba(59,130,246,.3); background:rgba(59,130,246,.06); }
.msg-item-header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:6px; }
.msg-sender { font-weight:700; color:#e2e8f0; font-size:.9rem; }
.msg-time { font-size:.75rem; color:#6b7a8d; }
.msg-subject { font-size:.88rem; color:#94a3b8; margin-bottom:4px; font-weight:600; }
.msg-preview { font-size:.82rem; color:#6b7a8d; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }

.thread-wrap { background:rgba(255,255,255,.03); border:1px solid rgba(255,255,255,.08); border-radius:14px; padding:20px; margin-bottom:20px; }
.thread-msg { margin-bottom:18px; padding-bottom:18px; border-bottom:1px solid rgba(255,255,255,.06); }
.thread-msg:last-child { border-bottom:none; margin-bottom:0; }
.thread-from { font-weight:700; font-size:.88rem; color:var(--gold); margin-bottom:4px; }
.thread-from.admin { color:#60a5fa; }
.thread-time { font-size:.75rem; color:#6b7a8d; margin-bottom:8px; }
.thread-body { font-size:.9rem; color:#cbd5e1; line-height:1.6; white-space:pre-wrap; }
.reply-box { margin-top:16px; }
.reply-box h4 { font-size:.88rem; font-weight:700; color:#8a9bb5; margin:0 0 10px; }
.back-link { display:inline-flex; align-items:center; gap:6px; color:#6b7a8d; font-size:.85rem; text-decoration:none; margin-bottom:16px; }
.back-link:hover { color:#fff; }

/* ─── Flash ─── */
.flash-bar { border-radius:10px; padding:12px 18px; margin-bottom:20px; font-weight:600; font-size:.9rem; }
.flash-success { background:rgba(34,197,94,.15); color:#4ade80; border:1px solid rgba(34,197,94,.25); }
.flash-error   { background:rgba(239,68,68,.15); color:#f87171; border:1px solid rgba(239,68,68,.25); }

.empty-state { text-align:center; padding:60px 20px; color:#4a5568; }
.empty-state i { font-size:3rem; margin-bottom:14px; }
.empty-state p { font-size:1rem; }

/* ─── Wallet seller selector ─── */
.seller-wallet-list { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:14px; margin-top:16px; }
.seller-wallet-card { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); border-radius:12px; padding:16px; display:flex; align-items:center; gap:12px; cursor:pointer; transition:all .2s; text-decoration:none; }
.seller-wallet-card:hover { border-color:rgba(201,168,76,.4); background:rgba(201,168,76,.04); }

.swc-info h4 { font-size:.9rem; font-weight:700; color:#e2e8f0; margin:0 0 2px; }
.swc-info p  { font-size:.78rem; color:#6b7a8d; margin:0; }
.swc-balances { margin-left:auto; text-align:right; }
.swc-bal { font-size:.78rem; font-weight:700; }
.swc-bal.htg { color:#f59e0b; }
.swc-bal.usd { color:#34d399; }
</style>

<div class="vm-wrap">
  <div class="vm-header">
    <div class="vm-title">🏪 Jesyon <span>Vandè</span></div>
    <a href="index.php" class="btn-view btn-sm"><i class="fa fa-arrow-left"></i> Tableau de bord</a>
  </div>

  <?php if ($flash): ?>
    <div class="flash-bar flash-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
      <?= htmlspecialchars($flash['message']) ?>
    </div>
  <?php endif; ?>

  <!-- Tabs -->
  <div class="vm-tabs">
    <a href="?tab=products" class="vm-tab <?= $activeTab==='products'?'active':'' ?>">
      <i class="fa fa-box"></i> Pwodui Vandè
    </a>
    <a href="seller_applications.php" class="vm-tab">
      <i class="fa fa-folder-open"></i> Dossier Vandè
      <?php
        $pendCount = (int)$db->query("SELECT COUNT(*) FROM sellers WHERE status='PENDING'")->fetchColumn();
        if ($pendCount > 0): ?>
        <span class="badge"><?= $pendCount ?></span>
      <?php endif; ?>
    </a>
    <a href="?tab=wallet" class="vm-tab <?= $activeTab==='wallet'?'active':'' ?>">
      <i class="fa fa-wallet"></i> Pòtfèy
    </a>
    <a href="?tab=messages" class="vm-tab <?= $activeTab==='messages'?'active':'' ?>">
      <i class="fa fa-comments"></i> Mesaj & Chat
    </a>
  </div>

  <!-- ═══════════════════════════════════════════════
       TAB: PRODUCTS
  ═══════════════════════════════════════════════ -->
  <?php if ($activeTab === 'products'): ?>
  <div class="seller-filter">
    <label><i class="fa fa-filter"></i> Filtre pa boutik:</label>
    <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="hidden" name="tab" value="products">
      <select name="seller" onchange="this.form.submit()">
        <option value="">— Tout vandè —</option>
        <?php foreach ($allSellers as $s): ?>
          <option value="<?= $s['id'] ?>" <?= $sellerFilter===$s['id']?'selected':'' ?>>
            <?= htmlspecialchars($s['store_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
    <span style="margin-left:auto;color:#6b7a8d;font-size:.83rem;">
      <?= count($products) ?> pwodui, <?= count($productsBySeller) ?> boutik
    </span>
  </div>

  <?php if (empty($productsBySeller)): ?>
    <div class="empty-state"><i class="fa fa-box-open"></i><p>Pa gen pwodui pou montre.</p></div>
  <?php else: ?>
    <?php foreach ($productsBySeller as $sid => $prods):
      $firstProd = $prods[0];
      $blockedCount = count(array_filter($prods, fn($p)=>$p['admin_blocked']));
      $initials = strtoupper(substr($firstProd['store_name'],0,2));
    ?>
    <div class="seller-section" id="sec-<?= $sid ?>">
      <div class="seller-header" onclick="toggleSeller('<?= $sid ?>')">
        <div class="seller-avatar" onclick="openLogoViewer(event)"><img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore" title="HorizonStore"></div>
        <div class="seller-info">
          <h3><?= htmlspecialchars($firstProd['store_name']) ?></h3>
          <p><?= htmlspecialchars($firstProd['seller_name']) ?></p>
        </div>
        <div class="seller-stats">
          <div class="stat-chip"><strong><?= count($prods) ?></strong> pwodui</div>
          <?php if ($blockedCount): ?>
            <div class="stat-chip blocked"><strong><?= $blockedCount ?></strong> bloke</div>
          <?php endif; ?>
        </div>
        <i class="fa fa-chevron-down chevron-icon"></i>
      </div>

      <div class="products-panel">
        <div class="prod-grid">
          <?php foreach ($prods as $p):
            $imgs = json_decode($p['images'] ?? '[]', true);
            if (!is_array($imgs)) $imgs = [];
            if (empty($imgs) && $p['images']) $imgs = [$p['images']];
            $imgCount = count($imgs);
            $isBlocked = (bool)$p['admin_blocked'];
          ?>
          <div class="prod-card <?= $isBlocked?'blocked-card':'' ?>" id="card-<?= $p['id'] ?>">
            <div class="prod-imgs" onclick="openViewer('<?= $p['id'] ?>', <?= json_encode($imgs) ?>, '<?= htmlspecialchars($p['title'],ENT_QUOTES) ?>', <?= $p['price'] ?>, '<?= $p['seller_id'] ?>')">
              <?php if ($imgs): ?>
                <img src="<?= SITE_URL ?>/uploads/<?= htmlspecialchars($imgs[0]) ?>"
                     alt="<?= htmlspecialchars($p['title']) ?>"
                     id="img-main-<?= $p['id'] ?>"
                     onerror="this.src='<?= SITE_URL ?>/img/placeholder.jpg'">
                <?php if ($imgCount > 1): ?>
                  <div class="img-counter"><?= $imgCount ?> foto</div>
                  <div class="img-nav">
                    <?php for ($i=0;$i<min($imgCount,5);$i++): ?>
                      <div class="img-dot <?= $i===0?'active':'' ?>" id="dot-<?= $p['id'] ?>-<?= $i ?>"></div>
                    <?php endfor; ?>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <div style="display:flex;align-items:center;justify-content:center;height:100%;color:#4a5568;flex-direction:column;gap:8px">
                  <i class="fa fa-image" style="font-size:2.5rem"></i>
                  <span style="font-size:.8rem">Pa gen imaj</span>
                </div>
              <?php endif; ?>
              <div class="quality-overlay">
                <?php if ($imgCount >= 3): ?>
                  <span class="quality-badge quality-ok"><i class="fa fa-check"></i> Bon kalite</span>
                <?php elseif ($imgCount > 0): ?>
                  <span class="quality-badge quality-low"><i class="fa fa-exclamation-triangle"></i> Kèk imaj</span>
                <?php else: ?>
                  <span class="quality-badge quality-low"><i class="fa fa-times"></i> 0 imaj</span>
                <?php endif; ?>
              </div>
              <?php if ($isBlocked): ?>
              <div class="blocked-banner">
                <i class="fa fa-ban"></i>
                <span>BLOKE</span>
              </div>
              <?php endif; ?>
            </div>

            <div class="prod-body">
              <div class="prod-title"><?= htmlspecialchars($p['title']) ?></div>
              <div class="prod-meta">
                <span class="prod-price"><?= number_format($p['price'],2) ?> HTG</span>
                <?php if ($p['cat_name']): ?>
                  <span class="prod-cat"><?= htmlspecialchars($p['cat_name']) ?></span>
                <?php endif; ?>
                <span class="prod-stock">Stock: <?= $p['stock'] ?></span>
              </div>
              <?php if ($isBlocked && $p['admin_block_reason']): ?>
                <div style="font-size:.75rem;color:#f87171;margin-bottom:10px;background:rgba(239,68,68,.1);padding:6px 10px;border-radius:7px;">
                  <i class="fa fa-ban"></i> <?= htmlspecialchars($p['admin_block_reason']) ?>
                </div>
              <?php endif; ?>
              <div class="prod-actions">
                <button class="btn-sm btn-view" onclick="openViewer('<?= $p['id'] ?>', <?= json_encode($imgs) ?>, '<?= htmlspecialchars($p['title'],ENT_QUOTES) ?>', <?= $p['price'] ?>, '<?= $p['seller_id'] ?>')">
                  <i class="fa fa-eye"></i> Wè imaj
                </button>
                <?php if (!$isBlocked): ?>
                  <button class="btn-sm btn-block" onclick="openBlockModal('<?= $p['id'] ?>', '<?= htmlspecialchars($p['title'],ENT_QUOTES) ?>', '<?= $sid ?>')">
                    <i class="fa fa-ban"></i> Bloke
                  </button>
                <?php else: ?>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="action" value="unblock_product">
                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="seller_id" value="<?= $sid ?>">
                    <button type="submit" class="btn-sm btn-unblock"><i class="fa fa-check"></i> Debloke</button>
                  </form>
                <?php endif; ?>
                <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?= $p['id'] ?>" target="_blank" class="btn-sm btn-view">
                  <i class="fa fa-external-link-alt"></i>
                </a>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php endif; /* end products tab */ ?>

  <!-- ═══════════════════════════════════════════════
       TAB: WALLET
  ═══════════════════════════════════════════════ -->
  <?php if ($activeTab === 'wallet'): ?>
  <?php if (!$walletUser): ?>
    <!-- Seller selection -->
    <div style="margin-bottom:20px">
      <h3 style="color:#e2e8f0;font-size:1rem;font-weight:700;margin:0 0 6px">Chwazi yon vandè pou jere pòtfèy li:</h3>
      <p style="color:#6b7a8d;font-size:.85rem;margin:0 0 16px">Klike sou yon boutik pou wè ak jere pòtfèy HTG / USD</p>
    </div>
    <?php
    $walletSellers = $db->query("
      SELECT s.id, s.store_name, u.id as uid, u.name, u.email,
             COALESCE(w.balance_htg,0) as bal_htg, COALESCE(w.balance_usd,0) as bal_usd,
             COALESCE(w.account_htg_enabled,1) as htg_on, COALESCE(w.account_usd_enabled,1) as usd_on,
             COALESCE(w.accounts_configured,0) as configured
      FROM sellers s
      JOIN users u ON s.user_id=u.id
      LEFT JOIN wallets w ON w.user_id=u.id
      WHERE s.status='APPROVED'
      ORDER BY s.store_name
    ")->fetchAll();
    ?>
    <div class="seller-wallet-list">
      <?php foreach ($walletSellers as $sw): ?>
        <a href="?tab=wallet&uid=<?= $sw['uid'] ?>" class="seller-wallet-card">
          <div class="swc-avatar" onclick="openLogoViewer(event)"><img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore"></div>
          <div class="swc-info">
            <h4><?= htmlspecialchars($sw['store_name']) ?></h4>
            <p><?= htmlspecialchars($sw['name']) ?></p>
          </div>
          <div class="swc-balances">
            <div class="swc-bal htg"><?= number_format($sw['bal_htg'],2) ?> G</div>
            <div class="swc-bal usd">$<?= number_format($sw['bal_usd'],2) ?></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <!-- Wallet detail for specific seller -->
    <a href="?tab=wallet" class="back-link"><i class="fa fa-arrow-left"></i> Retounen nan lis</a>
    <div style="display:flex;align-items:center;gap:14px;margin-bottom:24px">
      <div class="seller-avatar" style="width:54px;height:54px;" onclick="openLogoViewer(event)">
        <img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore">
      </div>
      <div>
        <h2 style="color:#fff;font-size:1.2rem;font-weight:800;margin:0 0 2px"><?= htmlspecialchars($walletSeller['store_name'] ?? '') ?></h2>
        <p style="color:#6b7a8d;margin:0;font-size:.85rem"><?= htmlspecialchars($walletUser['name']) ?> — <?= htmlspecialchars($walletUser['email']) ?></p>
      </div>
    </div>

    <div class="wallet-grid">
      <!-- HTG Card -->
      <div class="wallet-card">
        <p class="wallet-currency">🇭🇹 Gourde (HTG)</p>
        <p class="wallet-amount htg"><?= number_format($wallet['balance_htg'] ?? 0, 2) ?> G</p>
        <?php $htgOn = (bool)($wallet['account_htg_enabled'] ?? 1); ?>
        <p class="wallet-status">
          Estatè: <?php if ($htgOn): ?><span class="on">✅ Aktif (Vandè ative li)</span>
          <?php else: ?><span class="pending">⏳ Pa aktive</span><?php endif; ?>
        </p>
        <?php if (!$htgOn): ?>
          <form method="post">
            <input type="hidden" name="action" value="approve_wallet_currency">
            <input type="hidden" name="user_id" value="<?= $walletUser['id'] ?>">
            <input type="hidden" name="currency" value="HTG">
            <button type="submit" class="wallet-approve-btn"><i class="fa fa-check-circle"></i> Aprouve Kont HTG</button>
          </form>
        <?php else: ?>
          <div class="wallet-active-badge"><i class="fa fa-check-circle"></i> Kont HTG aktif</div>
        <?php endif; ?>
        <p class="wallet-note">
          💡 Vandè a ka aktive kont HTG li menm. Admin ka aprouve kont deuxième a.
        </p>
      </div>

      <!-- USD Card -->
      <div class="wallet-card">
        <p class="wallet-currency">🇺🇸 Dollar (USD)</p>
        <p class="wallet-amount usd">$<?= number_format($wallet['balance_usd'] ?? 0, 2) ?></p>
        <?php $usdOn = (bool)($wallet['account_usd_enabled'] ?? 1); ?>
        <p class="wallet-status">
          Estatè: <?php if ($usdOn): ?><span class="on">✅ Aktif</span>
          <?php elseif ($wallet['accounts_configured'] ?? 0): ?><span class="pending">⏳ Ap tann aprobasyon admin</span>
          <?php else: ?><span class="off">❌ Pa konfigire</span><?php endif; ?>
        </p>
        <?php if (!$usdOn): ?>
          <form method="post">
            <input type="hidden" name="action" value="approve_wallet_currency">
            <input type="hidden" name="user_id" value="<?= $walletUser['id'] ?>">
            <input type="hidden" name="currency" value="USD">
            <button type="submit" class="wallet-approve-btn" style="background:rgba(52,211,153,.15);color:#34d399;border:1px solid rgba(52,211,153,.3)">
              <i class="fa fa-check-circle"></i> Aprouve Kont USD
            </button>
          </form>
        <?php else: ?>
          <div class="wallet-active-badge" style="background:rgba(52,211,153,.1);color:#34d399"><i class="fa fa-check-circle"></i> Kont USD aktif</div>
        <?php endif; ?>
        <p class="wallet-note">
          💡 Kont USD deuxième a — vandè a pa ka aktive l; se admin sèlman ki ka aprouve l.
        </p>
      </div>
    </div>

    <!-- Wallet history -->
    <?php
    $walletTxs = $db->prepare("SELECT * FROM wallet_transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 30");
    $walletTxs->execute([$walletUser['id']]); $walletTxs = $walletTxs->fetchAll();
    ?>
    <?php if ($walletTxs): ?>
    <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:20px">
      <h3 style="color:#fff;font-size:.95rem;font-weight:700;margin:0 0 16px"><i class="fa fa-history"></i> Istorik Tranzaksyon</h3>
      <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:.85rem">
          <thead>
            <tr style="color:#6b7a8d;text-align:left">
              <th style="padding:8px 12px">Tip</th>
              <th style="padding:8px 12px">Montan</th>
              <th style="padding:8px 12px">Deskripsyon</th>
              <th style="padding:8px 12px">Dat</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($walletTxs as $tx): ?>
            <tr style="border-top:1px solid rgba(255,255,255,.06)">
              <td style="padding:8px 12px">
                <span style="<?= $tx['type']==='CREDIT'?'color:#4ade80':'color:#f87171' ?>;font-weight:700">
                  <?= $tx['type']==='CREDIT'?'↑ KREDI':'↓ DEBI' ?>
                </span>
              </td>
              <td style="padding:8px 12px;font-weight:700;color:#fff">
                <?= number_format($tx['amount'],2) ?> <?= $tx['currency'] ?>
              </td>
              <td style="padding:8px 12px;color:#94a3b8"><?= htmlspecialchars($tx['description'] ?? '') ?></td>
              <td style="padding:8px 12px;color:#6b7a8d"><?= date('d/m/Y H:i', strtotime($tx['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  <?php endif; ?>
  <?php endif; /* end wallet tab */ ?>

  <!-- ═══════════════════════════════════════════════
       TAB: MESSAGES
  ═══════════════════════════════════════════════ -->
  <?php if ($activeTab === 'messages'): ?>

  <!-- Compose panel -->
  <div class="msg-compose">
    <h3><i class="fa fa-paper-plane"></i> Voye Nouvo Mesaj</h3>
    <form method="post">
      <input type="hidden" name="action" value="send_message">
      <div class="form-row">
        <div class="form-group">
          <label>Destinatè</label>
          <select name="target" id="msgTarget" onchange="updateTargetInfo(this.value)">
            <option value="all">📢 Tout moun (itilizatè + vandè)</option>
            <option value="sellers">🏪 Tout vandè sèlman</option>
            <optgroup label="— Yon vandè espesifik —">
              <?php foreach ($allSellers as $s): ?>
                <option value="<?= $s['user_id'] ?? $s['id'] ?>">
                  <?= htmlspecialchars($s['store_name']) ?> (<?= htmlspecialchars($s['email']) ?>)
                </option>
              <?php endforeach; ?>
            </optgroup>
          </select>
        </div>
        <div class="form-group">
          <label>Sijè</label>
          <input type="text" name="subject" placeholder="Ekri sijè mesaj la..." required>
        </div>
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label>Mesaj</label>
        <textarea name="body" placeholder="Ekri mesaj ou a isit..." required></textarea>
      </div>
      <button type="submit" class="btn-send"><i class="fa fa-paper-plane"></i> Voye Mesaj</button>
    </form>
  </div>

  <!-- Thread view -->
  <?php if ($threadId && $threadMessages): ?>
    <a href="?tab=messages" class="back-link"><i class="fa fa-arrow-left"></i> Retounen nan lis mesaj</a>
    <div class="thread-wrap">
      <h3 style="color:#fff;font-size:.95rem;font-weight:700;margin:0 0 18px">
        <i class="fa fa-comments"></i> Konvèsasyon
      </h3>
      <?php foreach ($threadMessages as $tm): ?>
        <div class="thread-msg">
          <div class="thread-from <?= $tm['from_user_id']===$adminUser['id']?'admin':'' ?>">
            <?= $tm['from_user_id']===$adminUser['id'] ? '🔵 Admin (Ou)' : '👤 ' . htmlspecialchars($tm['sender_name']) ?>
          </div>
          <div class="thread-time"><?= date('d/m/Y H:i', strtotime($tm['created_at'])) ?></div>
          <div class="thread-body"><?= nl2br(htmlspecialchars($tm['body'])) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <!-- Reply form -->
    <?php $firstMsg = $threadMessages[0]; $replyTo = null;
      foreach ($threadMessages as $tm) { if ($tm['from_user_id'] !== $adminUser['id']) { $replyTo = $tm; break; } }
    ?>
    <?php if ($replyTo): ?>
    <div class="msg-compose">
      <div class="reply-box">
        <h4>Reponn <?= htmlspecialchars($replyTo['sender_name']) ?></h4>
        <form method="post">
          <input type="hidden" name="action" value="reply_message">
          <input type="hidden" name="to_user_id" value="<?= $replyTo['from_user_id'] ?>">
          <input type="hidden" name="subject" value="Re: <?= htmlspecialchars($firstMsg['subject'] ?? '') ?>">
          <input type="hidden" name="parent_id" value="<?= $threadId ?>">
          <div class="form-group" style="margin-bottom:12px">
            <textarea name="body" placeholder="Ekri repons ou..." required></textarea>
          </div>
          <button type="submit" class="btn-send"><i class="fa fa-reply"></i> Reponn</button>
        </form>
      </div>
    </div>
    <?php endif; ?>

  <?php elseif (!empty($messages)): ?>
    <!-- Messages list -->
    <h3 style="color:#e2e8f0;font-size:.95rem;font-weight:700;margin:0 0 14px">
      <i class="fa fa-inbox"></i> Mesaj Resevwa (<?= count($messages) ?>)
    </h3>
    <div class="msg-list">
      <?php foreach ($messages as $msg): ?>
        <div class="msg-item <?= !$msg['is_read']?'unread':'' ?>" onclick="window.location='?tab=messages&thread=<?= $msg['id'] ?>'">
          <div class="msg-item-header">
            <span class="msg-sender">
              <?= $msg['from_user_id']===$adminUser['id'] ? '→ ' . htmlspecialchars($msg['from_name'] ?? 'Ou') : htmlspecialchars($msg['sender_name']) ?>
              <?php if (!$msg['is_read'] && $msg['to_user_id']===$adminUser['id']): ?>
                <span style="background:#3b82f6;color:#fff;border-radius:999px;padding:1px 8px;font-size:.72rem;margin-left:6px">Nouvo</span>
              <?php endif; ?>
            </span>
            <span class="msg-time"><?= date('d/m H:i', strtotime($msg['created_at'])) ?></span>
          </div>
          <div class="msg-subject">📌 <?= htmlspecialchars($msg['subject']) ?></div>
          <div class="msg-preview"><?= htmlspecialchars(substr($msg['body'],0,120)) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-state"><i class="fa fa-inbox"></i><p>Pa gen mesaj.</p></div>
  <?php endif; ?>

  <?php endif; /* end messages tab */ ?>

</div>

<!-- ─── BLOCK PRODUCT MODAL ─── -->
<div class="modal-bg" id="blockModal">
  <div class="modal-box">
    <p class="modal-title">🚫 Bloke Pwodui</p>
    <p class="modal-sub" id="blockModalSub">Ekri rezon ki fè ou bloke pwodui sa a. Vandè a ap resevwa yon notifikasyon.</p>
    <form method="post" id="blockForm">
      <input type="hidden" name="action" value="block_product">
      <input type="hidden" name="product_id" id="blockProductId">
      <input type="hidden" name="seller_id"  id="blockSellerId">
      <textarea class="modal-textarea" name="reason" id="blockReason" placeholder="Eks: Kalite imaj pa satisfezan — foto floue, imaj pa montre pwodui reyèl la..."></textarea>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeBlockModal()">Anile</button>
        <button type="submit" class="btn-danger"><i class="fa fa-ban"></i> Bloke Pwodui</button>
      </div>
    </form>
  </div>
</div>

<!-- ─── IMAGE VIEWER ─── -->
<div class="imgviewer-bg" id="imgViewer">
  <button class="imgviewer-close" onclick="closeViewer()"><i class="fa fa-times"></i></button>
  <button class="imgviewer-nav imgviewer-prev" onclick="viewerNav(-1)"><i class="fa fa-chevron-left"></i></button>
  <div class="imgviewer-inner">
    <img id="viewerImg" src="" alt="">
    <div class="imgviewer-info" id="viewerInfo"></div>
    <div class="imgviewer-quality" id="viewerQuality"></div>
    <div style="text-align:center;margin-top:14px" id="viewerActions"></div>
  </div>
  <button class="imgviewer-nav imgviewer-next" onclick="viewerNav(1)"><i class="fa fa-chevron-right"></i></button>
</div>

<script>
// ─── Seller accordion ───
function toggleSeller(sid) {
  const sec = document.getElementById('sec-' + sid);
  sec.classList.toggle('open');
}
// Open seller if filter is active
<?php if ($sellerFilter): ?>
  document.addEventListener('DOMContentLoaded', () => {
    const s = document.getElementById('sec-<?= $sellerFilter ?>');
    if (s) s.classList.add('open');
  });
<?php endif; ?>

// ─── Block modal ───
function openBlockModal(pid, title, sid) {
  document.getElementById('blockProductId').value = pid;
  document.getElementById('blockSellerId').value  = sid;
  document.getElementById('blockModalSub').textContent = `Bloke: « ${title} » — Vandè a ap resevwa notifikasyon ak rezon an.`;
  document.getElementById('blockReason').value = '';
  document.getElementById('blockModal').classList.add('open');
}
function closeBlockModal() {
  document.getElementById('blockModal').classList.remove('open');
}
document.getElementById('blockModal').addEventListener('click', function(e) {
  if (e.target === this) closeBlockModal();
});

// ─── Image viewer ───
let viewerImgs = [], viewerIdx = 0, viewerPid = '', viewerSid = '';

function openViewer(pid, imgs, title, price, sid) {
  viewerPid = pid; viewerSid = sid; viewerImgs = imgs; viewerIdx = 0;
  document.getElementById('imgViewer').classList.add('open');
  renderViewer(title, price);
}
function closeViewer() {
  document.getElementById('imgViewer').classList.remove('open');
}
function viewerNav(dir) {
  if (!viewerImgs.length) return;
  viewerIdx = (viewerIdx + dir + viewerImgs.length) % viewerImgs.length;
  renderViewer();
}
function renderViewer(title, price) {
  const base = '<?= SITE_URL ?>/uploads/';
  const img  = document.getElementById('viewerImg');
  const info = document.getElementById('viewerInfo');
  const qual = document.getElementById('viewerQuality');
  const acts = document.getElementById('viewerActions');

  if (viewerImgs.length > 0) {
    img.src = base + viewerImgs[viewerIdx];
    img.onerror = () => { img.src = '<?= SITE_URL ?>/img/placeholder.jpg'; };
  } else {
    img.src = '<?= SITE_URL ?>/img/placeholder.jpg';
  }

  info.textContent = viewerImgs.length
    ? `Foto ${viewerIdx + 1} / ${viewerImgs.length}${title ? ' — ' + title : ''}`
    : 'Pa gen imaj';

  const n = viewerImgs.length;
  if (n >= 3) {
    qual.innerHTML = `<span class="quality-chip" style="background:rgba(34,197,94,.2);color:#4ade80">✅ ${n} foto — Bon kalite</span>`;
  } else if (n > 0) {
    qual.innerHTML = `<span class="quality-chip" style="background:rgba(251,191,36,.2);color:#fbbf24">⚠️ ${n} foto sèlman — Pa satisfezan (min 3)</span>`;
  } else {
    qual.innerHTML = `<span class="quality-chip" style="background:rgba(239,68,68,.2);color:#f87171">❌ Okenn imaj — Dwe bloke</span>`;
  }

  acts.innerHTML = `
    <button class="btn-sm btn-block" onclick="closeViewer();openBlockModal('${viewerPid}','Pwodui','${viewerSid}')">
      <i class="fa fa-ban"></i> Bloke Pwodui Sa A
    </button>
  `;
}
document.getElementById('imgViewer').addEventListener('click', function(e) {
  if (e.target === this) closeViewer();
});
document.addEventListener('keydown', e => {
  if (document.getElementById('imgViewer').classList.contains('open')) {
    if (e.key === 'ArrowLeft')  viewerNav(-1);
    if (e.key === 'ArrowRight') viewerNav(1);
    if (e.key === 'Escape')     closeViewer();
  }
  if (document.getElementById('blockModal').classList.contains('open') && e.key === 'Escape') closeBlockModal();
  if (document.getElementById('logoViewer').classList.contains('open') && e.key === 'Escape') closeLogo();
});
function openLogoViewer(e) {
  e.stopPropagation();
  document.getElementById('logoViewer').classList.add('open');
}
function closeLogo() {
  document.getElementById('logoViewer').classList.remove('open');
}
</script>

<!-- Logo fullscreen viewer -->
<div id="logoViewer" onclick="closeLogo()">
  <img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore Logo">
</div>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>