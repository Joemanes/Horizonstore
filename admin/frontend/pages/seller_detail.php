<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../config/payment_methods.php';
requireAdmin();
$db = getDB();
$adminUser = currentUser();
$sellerId = $_GET['seller_id'] ?? '';
if (!$sellerId) { header("Location: index.php?tab=sellers"); exit; }

// Load seller
$seller = $db->prepare("SELECT s.*, u.name, u.email, u.phone FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.id=?");
$seller->execute([$sellerId]); $seller = $seller->fetch();
if (!$seller) { header("Location: index.php?tab=sellers"); exit; }

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'block_seller') {
        $reason = trim($_POST['reason'] ?? 'Bloke pa admin');
        $db->prepare("UPDATE sellers SET is_blocked=1, block_reason=?, blocked_at=NOW() WHERE id=?")->execute([$reason, $sellerId]);
        $db->prepare("UPDATE products SET is_active=0 WHERE seller_id=?")->execute([$sellerId]);
        if(function_exists('sendNotification')) sendNotification('SELLER_BLOCKED','⛔ Kont Bloke',"Kont ou bloke: {$reason}",$seller['user_id'],$sellerId);
        setFlash('success', 'Vandè bloke.');
    } elseif ($action === 'unblock_seller') {
        $db->prepare("UPDATE sellers SET is_blocked=0, block_reason=NULL, blocked_at=NULL WHERE id=?")->execute([$sellerId]);
        $db->prepare("UPDATE products SET is_active=1 WHERE seller_id=?")->execute([$sellerId]);
        if(function_exists('sendNotification')) sendNotification('SELLER_UNBLOCKED','✅ Kont Reaktive','Kont vandè ou debloke.',$seller['user_id'],$sellerId);
        setFlash('success', 'Vandè debloke.');
    } elseif ($action === 'admin_credit_wallet') {
        $amount = (float)($_POST['amount'] ?? 0);
        $currency = $_POST['currency'] ?? 'HTG';
        $note = trim($_POST['note'] ?? 'Kredi admin');
        if ($amount > 0) {
            $col = $currency === 'USD' ? 'balance_usd' : 'balance_htg';
            $db->prepare("UPDATE wallets SET {$col}={$col}+? WHERE user_id=?")->execute([$amount, $seller['user_id']]);
            $db->prepare("INSERT INTO wallet_transactions (id,user_id,type,amount,currency,fee,net_amount,description,status) VALUES (?,?,'CREDIT',?,?,0,?,?,'COMPLETED')")
               ->execute([uuid(),$seller['user_id'],$amount,$currency,$amount,$note]);
            if(function_exists('sendNotification')) sendNotification('WALLET_CREDIT','💰 Kredi Pòtfèy',"Admin ajoute {$amount} {$currency} nan pòtfèy ou.",$seller['user_id'],$sellerId);
            setFlash('success', "✅ Kredi {$amount} {$currency} ajoute.");
        }
    } elseif ($action === 'admin_debit_wallet') {
        $amount = (float)($_POST['amount'] ?? 0);
        $currency = $_POST['currency'] ?? 'HTG';
        $note = trim($_POST['note'] ?? 'Debi admin');
        if ($amount > 0) {
            $col = $currency === 'USD' ? 'balance_usd' : 'balance_htg';
            $db->prepare("UPDATE wallets SET {$col}=GREATEST(0,{$col}-?) WHERE user_id=?")->execute([$amount, $seller['user_id']]);
            $db->prepare("INSERT INTO wallet_transactions (id,user_id,type,amount,currency,fee,net_amount,description,status) VALUES (?,?,'DEBIT',?,?,0,?,?,'COMPLETED')")
               ->execute([uuid(),$seller['user_id'],$amount,$currency,$amount,$note]);
            setFlash('success', "✅ Debi {$amount} {$currency} retire.");
        }
    } elseif ($action === 'approve_withdrawal') {
        $wid = $_POST['withdrawal_id'] ?? '';
        $note = trim($_POST['admin_note'] ?? 'Apwouve pa admin');
        $db->prepare("UPDATE withdrawal_requests SET status='COMPLETED', admin_note=?, processed_at=NOW(), processed_by=? WHERE id=? AND seller_id=?")
           ->execute([$note, $adminUser['id'], $wid, $sellerId]);
        if(function_exists('sendNotification')) sendNotification('WITHDRAWAL_APPROVED','✅ Retrait Apwouve',"Retrait ou apwouve. {$note}",$seller['user_id'],$sellerId);
        setFlash('success', 'Retrait apwouve.');
    } elseif ($action === 'reject_withdrawal') {
        $wid = $_POST['withdrawal_id'] ?? '';
        $note = trim($_POST['admin_note'] ?? 'Rejte pa admin');
        // Restore balance
        $wRow = $db->prepare("SELECT * FROM withdrawal_requests WHERE id=?"); $wRow->execute([$wid]); $wRow = $wRow->fetch();
        if ($wRow) {
            $col = $wRow['currency'] === 'USD' ? 'balance_usd' : 'balance_htg';
            $db->prepare("UPDATE wallets SET {$col}={$col}+? WHERE user_id=?")->execute([$wRow['amount'], $seller['user_id']]);
        }
        $db->prepare("UPDATE withdrawal_requests SET status='REJECTED', admin_note=?, processed_at=NOW(), processed_by=? WHERE id=? AND seller_id=?")
           ->execute([$note, $adminUser['id'], $wid, $sellerId]);
        if(function_exists('sendNotification')) sendNotification('WITHDRAWAL_REJECTED','❌ Retrait Rejte',"Retrait ou rejte: {$note}",$seller['user_id'],$sellerId);
        setFlash('success', 'Retrait rejte. Balans retabli.');
    }
    header("Location: seller_detail.php?seller_id={$sellerId}"); exit;
}

// Load data
$products = $db->prepare("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE p.seller_id=? ORDER BY p.created_at DESC");
$products->execute([$sellerId]); $products = $products->fetchAll();

$orders = $db->prepare("SELECT o.*, u.name as cust_name, oi.quantity, oi.price as item_price, oi.status as item_status, p.title as prod_title, p.id as prod_id FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON o.user_id=u.id JOIN products p ON oi.product_id=p.id WHERE oi.seller_id=? ORDER BY o.created_at DESC LIMIT 50");
$orders->execute([$sellerId]); $orders = $orders->fetchAll();

$revenue = $db->prepare("SELECT COALESCE(SUM(oi.price*oi.quantity),0) FROM order_items oi WHERE oi.seller_id=?");
$revenue->execute([$sellerId]); $revenue = $revenue->fetchColumn();

$db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(),$seller['user_id']]);
$wallet = $db->prepare("SELECT * FROM wallets WHERE user_id=?"); $wallet->execute([$seller['user_id']]); $wallet = $wallet->fetch();
$withdrawals = $db->prepare("SELECT wr.*, wpm.label as pm_label, wpm.type as pm_type, CONCAT(COALESCE(adm.prenom,''),' ',adm.name) AS processed_by_name FROM withdrawal_requests wr LEFT JOIN wallet_payment_methods wpm ON wpm.id=wr.payment_method_id LEFT JOIN users adm ON wr.processed_by=adm.id WHERE wr.seller_id=? ORDER BY wr.created_at DESC");
$withdrawals->execute([$sellerId]); $withdrawals = $withdrawals->fetchAll();
$pendingWithdrawals = array_filter($withdrawals, fn($w) => $w['status'] === 'PENDING');
$flash = getFlash();
$pageTitle = 'Detay Vandè — ' . htmlspecialchars($seller['store_name']);
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.vd-wrap{max-width:1280px;margin:0 auto;padding:24px 20px}
.vd-header{background:linear-gradient(135deg,#0f172a,#1e3a5f);border-radius:16px;padding:28px;color:#fff;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px}
.vd-header-info{display:flex;align-items:center;gap:16px}
.vd-avatar{width:64px;height:64px;border-radius:16px;background:#0d1b2e;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:zoom-in;flex-shrink:0}
.vd-avatar img{width:100%;height:100%;object-fit:contain;padding:6px}
#logoViewerDetail{display:none;position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:99999;align-items:center;justify-content:center;cursor:zoom-out}
#logoViewerDetail.open{display:flex}
#logoViewerDetail img{max-width:80vw;max-height:80vh;object-fit:contain;border-radius:16px;box-shadow:0 0 60px rgba(59,130,246,.3)}
.vd-title{font-size:1.4rem;font-weight:800;color:#fff}
.vd-sub{font-size:.85rem;color:#94a3b8;margin-top:3px}
.vd-badge{display:inline-flex;align-items:center;padding:4px 12px;border-radius:50px;font-size:.75rem;font-weight:700}
.badge-ok{background:#dcfce7;color:#166534}.badge-warn{background:#fef3c7;color:#92400e}.badge-err{background:#fee2e2;color:#991b1b}.badge-inf{background:#dbeafe;color:#1e40af}
.vd-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}
.vd-stat{background:#fff;border-radius:14px;padding:20px;border:1px solid #e2e8f0;text-align:center}
.vd-stat .sval{font-size:1.5rem;font-weight:800;color:#0f172a}
.vd-stat .slbl{font-size:.78rem;color:#64748b;margin-top:4px}
.vd-tabs{display:flex;gap:2px;background:#f1f5f9;border-radius:12px;padding:4px;margin-bottom:20px}
.vd-tab{flex:1;padding:10px;border:none;background:none;font-size:.88rem;font-weight:600;color:#64748b;cursor:pointer;border-radius:8px;transition:all .15s}
.vd-tab.active{background:#fff;color:#0f172a;box-shadow:0 1px 4px rgba(0,0,0,.08)}
.vd-card{background:#fff;border-radius:14px;border:1px solid #e2e8f0;padding:22px;margin-bottom:20px}
.vd-card-title{font-size:1rem;font-weight:700;color:#0f172a;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between}
.pgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px}
.pcard{border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;transition:box-shadow .2s}
.pcard:hover{box-shadow:0 6px 20px rgba(0,0,0,.1)}
.pcard img{width:100%;height:130px;object-fit:cover;display:block}
.pcard-ph{width:100%;height:130px;background:#f8fafc;display:flex;align-items:center;justify-content:center;font-size:3rem}
.pcard-info{padding:10px}
.pcard-name{font-size:.85rem;font-weight:700;color:#0f172a;margin-bottom:4px}
.pcard-price{font-size:.9rem;font-weight:800;color:#3b82f6}
.pcard-stock{font-size:.75rem;color:#64748b}
.vtable{width:100%;border-collapse:collapse}
.vtable th{padding:10px 14px;font-size:.72rem;font-weight:700;text-transform:uppercase;color:#64748b;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left}
.vtable td{padding:11px 14px;font-size:.875rem;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.vtable tr:last-child td{border-bottom:none}
.vd-btn{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:7px;font-size:.82rem;font-weight:600;cursor:pointer;border:none;text-decoration:none;transition:all .15s}
.vd-btn-primary{background:#3b82f6;color:#fff}.vd-btn-success{background:#22c55e;color:#fff}.vd-btn-danger{background:#ef4444;color:#fff}.vd-btn-outline{background:#fff;color:#374151;border:1.5px solid #e2e8f0}
.vd-btn-sm{padding:5px 10px;font-size:.76rem}
.walgrid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px}
.walcard{border-radius:14px;padding:22px;color:#fff}
.flash-msg{padding:12px 16px;border-radius:10px;margin-bottom:18px;font-weight:600;font-size:.88rem;display:flex;align-items:center;gap:8px;border-left:4px solid}
.flash-success{background:#f0fdf4;border-color:#22c55e;color:#166534}
.flash-error{background:#fef2f2;border-color:#ef4444;color:#991b1b}
.fgroup{margin-bottom:14px}
.flabel{display:block;font-size:.76rem;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px}
.fcontrol{width:100%;padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:7px;font-size:.9rem;box-sizing:border-box;outline:none}
.fcontrol:focus{border-color:#3b82f6}
@media(max-width:700px){.vd-stats{grid-template-columns:1fr 1fr}.walgrid{grid-template-columns:1fr}}
</style>

<div class="vd-wrap">
    <div style="margin-bottom:16px">
        <a href="index.php?tab=sellers" style="color:#3b82f6;text-decoration:none;font-size:.88rem;font-weight:600">← Retounen nan Lis Vandè</a>
    </div>

    <?php if($flash): ?><div class="flash-msg flash-<?= $flash['type'] ?>"><?= $flash['type']==='success'?'✅':'❌' ?> <?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>

    <!-- HEADER -->
    <div class="vd-header">
        <div class="vd-header-info">
            <div class="vd-avatar" onclick="document.getElementById('logoViewerDetail').classList.add('open')"><img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore"></div>
            <div>
                <div class="vd-title"><?= htmlspecialchars($seller['store_name']) ?></div>
                <div class="vd-sub">
                    <?= htmlspecialchars($seller['name']) ?> • <?= htmlspecialchars($seller['email']) ?>
                    <?php if($seller['phone']): ?> • <?= htmlspecialchars($seller['phone']) ?><?php endif; ?>
                </div>
                <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
                    <?= $seller['verified'] ? '<span class="vd-badge badge-ok">✅ Verifye</span>' : '<span class="vd-badge badge-warn">⏳ Pa Verifye</span>' ?>
                    <?= $seller['is_blocked'] ? '<span class="vd-badge badge-err">⛔ Bloke</span>' : '<span class="vd-badge badge-ok">✅ Aktif</span>' ?>
                    <span class="vd-badge badge-inf">Komisyon: <?= $seller['commission_rate'] ?? 3 ?>%</span>
                    <span class="vd-badge badge-inf">Depi: <?= date('d/m/Y', strtotime($seller['created_at'])) ?></span>
                </div>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if($seller['is_blocked']): ?>
            <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="unblock_seller">
                <button type="submit" class="vd-btn vd-btn-success">✅ Debloke</button>
            </form>
            <?php else: ?>
            <button onclick="document.getElementById('blockPanel').style.display='block'" class="vd-btn vd-btn-danger">⛔ Bloke Vandè</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Block panel -->
    <div id="blockPanel" style="display:none;background:#fff;border:2px solid #ef4444;border-radius:12px;padding:18px;margin-bottom:20px">
        <form method="POST" style="display:flex;gap:10px;align-items:flex-end">
            <input type="hidden" name="action" value="block_seller">
            <div style="flex:1"><label class="flabel">Rezon Blokaj *</label><input type="text" name="reason" class="fcontrol" placeholder="Eksplike rezon an..." required></div>
            <button type="submit" class="vd-btn vd-btn-danger">⛔ Konfime Blokaj</button>
            <button type="button" onclick="document.getElementById('blockPanel').style.display='none'" class="vd-btn vd-btn-outline">Anile</button>
        </form>
    </div>

    <!-- STATS -->
    <div class="vd-stats">
        <div class="vd-stat"><div class="sval"><?= count($products) ?></div><div class="slbl">📦 Pwodui</div></div>
        <div class="vd-stat"><div class="sval"><?= count($orders) ?></div><div class="slbl">🛒 Kòmann</div></div>
        <div class="vd-stat"><div class="sval" style="font-size:1.1rem">HTG <?= number_format($revenue,0) ?></div><div class="slbl">💵 Revni Total</div></div>
        <div class="vd-stat"><div class="sval"><?= count($pendingWithdrawals) ?></div><div class="slbl">⏳ Retrait Pandan</div></div>
    </div>

    <!-- TABS -->
    <div class="vd-tabs">
        <button class="vd-tab active" onclick="showVTab('products',this)">📦 Pwodui (<?= count($products) ?>)</button>
        <button class="vd-tab" onclick="showVTab('orders',this)">🛒 Kòmand (<?= count($orders) ?>)</button>
        <button class="vd-tab" onclick="showVTab('wallet',this)">💰 Pòtfèy<?php if(count($pendingWithdrawals)>0): ?> <span style="background:#ef4444;color:#fff;border-radius:50px;padding:1px 6px;font-size:.65rem;margin-left:4px"><?= count($pendingWithdrawals) ?></span><?php endif; ?></button>
    </div>

    <!-- PRODUCTS TAB -->
    <div id="vtab_products">
        <?php if(empty($products)): ?>
        <div class="vd-card" style="text-align:center;padding:40px;color:#94a3b8"><div style="font-size:3rem;margin-bottom:10px">📦</div><p>Pa gen pwodui encore</p></div>
        <?php else: ?>
        <div class="pgrid">
        <?php foreach($products as $p):
            $imgs = json_decode($p['images']??'[]',true);
            $img = $imgs[0] ?? null;
        ?>
        <div class="pcard">
            <?php if($img): ?><img src="<?= htmlspecialchars($img) ?>" alt="" onerror="this.parentElement.innerHTML='<div class=pcard-ph>🖼️</div>'"><?php else: ?><div class="pcard-ph">🖼️</div><?php endif; ?>
            <div class="pcard-info">
                <div class="pcard-name"><?= htmlspecialchars(mb_strimwidth($p['title'],0,32,'…')) ?></div>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:4px">
                    <span class="pcard-price">HTG <?= number_format($p['price'],0) ?></span>
                    <span class="pcard-stock">📦 <?= $p['stock'] ?></span>
                </div>
                <div style="margin-top:6px">
                    <?= $p['is_active'] ? '<span class="vd-badge badge-ok">Aktif</span>' : '<span class="vd-badge badge-err">Inaktif</span>' ?>
                    <span style="font-size:.72rem;color:#94a3b8;margin-left:4px"><?= htmlspecialchars($p['cat_name']??'') ?></span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ORDERS TAB -->
    <div id="vtab_orders" style="display:none">
        <?php if(empty($orders)): ?>
        <div class="vd-card" style="text-align:center;padding:40px;color:#94a3b8"><div style="font-size:3rem;margin-bottom:10px">🛒</div><p>Pa gen kòmann encore</p></div>
        <?php else: ?>
        <div class="vd-card" style="padding:0;overflow:hidden">
        <div style="overflow-x:auto">
        <table class="vtable">
            <thead><tr><th>#Kòmann</th><th>Pwodui</th><th>Kliyan</th><th>Qte</th><th>Montan</th><th>Eta Atik</th><th>Dat</th></tr></thead>
            <tbody>
            <?php 
            $sStat = ['PENDING'=>'badge-warn','PREPARING'=>'badge-inf','EN_ROUTE'=>'badge-inf','DELIVERED'=>'badge-ok','CANCELLED'=>'badge-err','RETURNED'=>'badge-err'];
            $sLabl = ['PENDING'=>'⏳ Annatant','PREPARING'=>'📦 Prepare','EN_ROUTE'=>'🚚 An Wout','DELIVERED'=>'✅ Livre','CANCELLED'=>'❌ Anile','RETURNED'=>'↩️ Retounen'];
            foreach($orders as $o): ?>
            <tr>
                <td><code style="font-size:.75rem;background:#f1f5f9;padding:2px 7px;border-radius:4px">#<?= substr($o['id'],0,8) ?></code></td>
                <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars(mb_strimwidth($o['prod_title'],0,28,'…')) ?></td>
                <td><?= htmlspecialchars($o['cust_name']) ?></td>
                <td style="text-align:center"><?= $o['quantity'] ?></td>
                <td style="font-weight:700;color:#3b82f6">HTG <?= number_format($o['item_price']*$o['quantity'],0) ?></td>
                <td><span class="vd-badge <?= $sStat[$o['item_status']]??'badge-warn' ?>"><?= $sLabl[$o['item_status']]??$o['item_status'] ?></span></td>
                <td style="font-size:.8rem;color:#64748b"><?= date('d/m/Y',strtotime($o['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div></div>
        <?php endif; ?>
    </div>

    <!-- WALLET TAB -->
    <div id="vtab_wallet" style="display:none">
        <!-- Balances -->
        <div class="walgrid">
            <div class="walcard" style="background:linear-gradient(135deg,#1e3a5f,#2563eb)">
                <div style="font-size:.82rem;opacity:.8;margin-bottom:8px">🇭🇹G </div>
                <div style="font-size:2rem;font-weight:800"><?= number_format($wallet['balance_htg']??0,2) ?> <span style="font-size:.9rem;opacity:.6">HTG</span></div>
                <div style="font-size:.72rem;opacity:.6;margin-top:6px">Balans </div>
            </div>
            <div class="walcard" style="background:linear-gradient(135deg,#065f46,#16a34a)">
                <div style="font-size:.82rem;opacity:.8;margin-bottom:8px">🇺🇸d </div>
                <div style="font-size:2rem;font-weight:800"><?= number_format($wallet['balance_usd']??0,2) ?> <span style="font-size:.9rem;opacity:.6">USD</span></div>
                <div style="font-size:.72rem;opacity:.6;margin-top:6px">Balans </div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px">
            <!-- Credit wallet -->
            <div class="vd-card">
                <div class="vd-card-title">➕ Kredi Pòtfèy</div>
                <form method="POST">
                    <input type="hidden" name="action" value="admin_credit_wallet">
                    <div class="fgroup"><label class="flabel">Deviz</label><select name="currency" class="fcontrol"><option value="HTG">HTG — Goud</option><option value="USD">USD — Dola</option></select></div>
                    <div class="fgroup"><label class="flabel">Montant</label><input type="number" name="amount" class="fcontrol" step="0.01" min="0.01" required placeholder="0.00"></div>
                    <div class="fgroup"><label class="flabel">Nòt</label><input type="text" name="note" class="fcontrol" placeholder="Rezon kredi a..."></div>
                    <button type="submit" class="vd-btn vd-btn-success" style="width:100%;justify-content:center">➕ Ajoute Kredi</button>
                </form>
            </div>
            <!-- Debit wallet -->
            <div class="vd-card">
                <div class="vd-card-title">➖ Debi Pòtfèy</div>
                <form method="POST">
                    <input type="hidden" name="action" value="admin_debit_wallet">
                    <div class="fgroup"><label class="flabel">Deviz</label><select name="currency" class="fcontrol"><option value="HTG">HTG — Goud</option><option value="USD">USD — Dola</option></select></div>
                    <div class="fgroup"><label class="flabel">Montant</label><input type="number" name="amount" class="fcontrol" step="0.01" min="0.01" required placeholder="0.00"></div>
                    <div class="fgroup"><label class="flabel">Nòt</label><input type="text" name="note" class="fcontrol" placeholder="Rezon debi a..."></div>
                    <button type="submit" class="vd-btn vd-btn-danger" style="width:100%;justify-content:center">➖ Retire Debi</button>
                </form>
            </div>
        </div>

        <!-- Relve Bank (Retrè/Depo) -->
        <div class="vd-card" style="margin-bottom:20px">
            <div class="vd-card-title">🏦 Relve Bank — Retrè / Depo</div>
            <p style="font-size:.82rem;color:#94a3b8;margin:0 0 14px">
                Jenere yon relve bank ofisyèl pou vandè sa a, ak balans douvèti/femti ak yon kòd verifikasyon dijital HorizonStore.
            </p>
            <form method="GET" action="<?= SITE_URL ?>/admin/backend/export_finance_report.php" target="_blank" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:end">
                <input type="hidden" name="seller_id" value="<?= htmlspecialchars($sellerId, ENT_QUOTES) ?>">
                <div class="fgroup" style="margin:0">
                    <label class="flabel">Tip</label>
                    <select name="mvttype" class="fcontrol">
                        <option value="both">Retrè + Depo</option>
                        <option value="withdrawal">Sèlman Retrè</option>
                        <option value="deposit">Sèlman Depo</option>
                    </select>
                </div>
                <div class="fgroup" style="margin:0">
                    <label class="flabel">Peryòd</label>
                    <select name="periode" class="fcontrol" onchange="this.form.querySelectorAll('[data-p]').forEach(f=>f.style.display=(f.dataset.p===this.value?'':'none'))">
                        <option value="monthly">Mansyèl</option>
                        <option value="daily">Jounalye</option>
                        <option value="weekly">Ebdomadè</option>
                        <option value="quarterly">Trimès</option>
                        <option value="semiannual">Semès</option>
                        <option value="annual">Anyèl</option>
                        <option value="custom">Pèsonalize</option>
                    </select>
                </div>
                <div class="fgroup" style="margin:0" data-p="monthly">
                    <label class="flabel">Mwa</label>
                    <input type="month" name="month" class="fcontrol" value="<?= date('Y-m') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="daily">
                    <label class="flabel">Dat</label>
                    <input type="date" name="date" class="fcontrol" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="weekly">
                    <label class="flabel">Semèn</label>
                    <input type="week" name="week" class="fcontrol" value="<?= date('o-\WW') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="quarterly">
                    <label class="flabel">Ane</label>
                    <input type="number" name="year" class="fcontrol" value="<?= date('Y') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="quarterly">
                    <label class="flabel">Trimès</label>
                    <select name="quarter" class="fcontrol"><option value="1">T1</option><option value="2">T2</option><option value="3">T3</option><option value="4">T4</option></select>
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="semiannual">
                    <label class="flabel">Semès</label>
                    <select name="half" class="fcontrol"><option value="1">1ye</option><option value="2">2yèm</option></select>
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="annual">
                    <label class="flabel">Ane</label>
                    <input type="number" name="year" class="fcontrol" value="<?= date('Y') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="custom">
                    <label class="flabel">Dat Kòmansman</label>
                    <input type="date" name="start" class="fcontrol" value="<?= date('Y-m-01') ?>">
                </div>
                <div class="fgroup" style="margin:0;display:none" data-p="custom">
                    <label class="flabel">Dat Fen</label>
                    <input type="date" name="end" class="fcontrol" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="fgroup" style="margin:0">
                    <label class="flabel">Lang</label>
                    <select name="rlang" class="fcontrol">
                        <option value="ht">🇭🇹 Kreyòl</option>
                        <option value="fr">🇫🇷 Français</option>
                        <option value="en">🇺🇸 English</option>
                        <option value="es">🇪🇸 Español</option>
                    </select>
                </div>
                <div class="fgroup" style="margin:0">
                    <label class="flabel">Fòma</label>
                    <select name="format" class="fcontrol">
                        <option value="pdf">PDF</option>
                        <option value="docx">Word (.docx)</option>
                        <option value="xlsx">Excel (.xlsx)</option>
                    </select>
                </div>
                <button type="submit" class="vd-btn vd-btn-primary" style="justify-content:center">📄 Jenere Relve</button>
            </form>
        </div>


        <?php if(!empty($pendingWithdrawals)): ?>
        <div class="vd-card">
            <div class="vd-card-title">⏳ Demann Retrait Pandan (<?= count($pendingWithdrawals) ?>)</div>
            <?php foreach($pendingWithdrawals as $w): ?>
            <div style="border:1.5px solid #fbbf24;border-radius:12px;padding:16px;margin-bottom:12px;background:#fffbeb">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;margin-bottom:10px">
                    <div>
                        <div style="font-size:1.1rem;font-weight:800;color:#0f172a"><?= number_format($w['amount'],2) ?> <?= $w['currency'] ?></div>
                        <div style="font-size:.82rem;color:#64748b">Net: <strong><?= number_format($w['net_amount'],2) ?></strong> • Frè <?= COMMISSION_RATE ?>%: <?= number_format($w['fee'],2) ?></div>
                        <div style="font-size:.82rem;color:#64748b;margin-top:3px">Metòd: <?= getSellerPaymentIcon($w['pm_type']??'') ?> <?= htmlspecialchars($w['pm_label']??'—') ?> • <?= date('d/m/Y H:i',strtotime($w['created_at'])) ?></div>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                    <form method="POST">
                        <input type="hidden" name="action" value="approve_withdrawal">
                        <input type="hidden" name="withdrawal_id" value="<?= $w['id'] ?>">
                        <input type="text" name="admin_note" class="fcontrol" placeholder="Nòt apwobasyon..." style="margin-bottom:6px">
                        <button type="submit" class="vd-btn vd-btn-success" style="width:100%;justify-content:center" onclick="return confirm('Apwouve retrait sa?')">✅ Apwouve</button>
                    </form>
                    <form method="POST">
                        <input type="hidden" name="action" value="reject_withdrawal">
                        <input type="hidden" name="withdrawal_id" value="<?= $w['id'] ?>">
                        <input type="text" name="admin_note" class="fcontrol" placeholder="Rezon rejè..." style="margin-bottom:6px" required>
                        <button type="submit" class="vd-btn vd-btn-danger" style="width:100%;justify-content:center" onclick="return confirm('Rejte retrait sa?')">❌ Rejte</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- All withdrawals -->
        <?php if(!empty($withdrawals)): ?>
        <div class="vd-card">
            <div class="vd-card-title">📋 Tout Demann Retrait</div>
            <div style="overflow-x:auto">
            <table class="vtable">
                <thead><tr><th>Dat</th><th>Montant</th><th>Net</th><th>Metòd</th><th>Estati</th><th>Trete pa</th><th>Nòt Admin</th></tr></thead>
                <tbody>
                <?php $wStat = ['PENDING'=>'badge-warn','APPROVED'=>'badge-inf','PROCESSING'=>'badge-inf','COMPLETED'=>'badge-ok','REJECTED'=>'badge-err']; ?>
                <?php foreach($withdrawals as $w): ?>
                <tr>
                    <td style="font-size:.8rem"><?= date('d/m/Y H:i',strtotime($w['created_at'])) ?></td>
                    <td style="font-weight:700"><?= number_format($w['amount'],2) ?> <?= $w['currency'] ?></td>
                    <td style="color:#22c55e;font-weight:700"><?= number_format($w['net_amount'],2) ?></td>
                    <td style="font-size:.82rem"><?= getSellerPaymentIcon($w['pm_type']??'') ?> <?= htmlspecialchars($w['pm_label']??'—') ?></td>
                    <td><span class="vd-badge <?= $wStat[$w['status']]??'badge-warn' ?>"><?= $w['status'] ?></span></td>
                    <td style="font-size:.8rem;color:#64748b"><?php $pbName = trim($w['processed_by_name'] ?? ''); echo $pbName !== '' ? htmlspecialchars($pbName) : '—'; ?></td>
                    <td style="font-size:.8rem;color:#64748b"><?= htmlspecialchars($w['admin_note']??'—') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div>

<script>
function showVTab(tab, btn) {
    document.querySelectorAll('[id^="vtab_"]').forEach(el => el.style.display = 'none');
    document.getElementById('vtab_' + tab).style.display = 'block';
    document.querySelectorAll('.vd-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}
</script>

<!-- Logo fullscreen viewer -->
<div id="logoViewerDetail" onclick="this.classList.remove('open')">
  <img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore Logo">
</div>
<script>document.addEventListener('keydown',e=>{if(e.key==='Escape')document.getElementById('logoViewerDetail').classList.remove('open');});</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>