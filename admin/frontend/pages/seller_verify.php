<?php
// =============================================
// HorizonStore — Verifikasyon Vandè Amelyore
// Admin vwa demann vandè ki pann + apwouve/rejte
// =============================================
ob_start();
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
requireAdmin();

$db   = getDB();
$user = currentUser();

function logAdmin(string $a, string $t, string $id, string $d=''):void{
    global $db,$user;
    try{$db->prepare("INSERT INTO admin_logs(id,admin_id,action,target_type,target_id,details,ip_address)VALUES(?,?,?,?,?,?,?)")->execute([uuid(),$user['id'],$a,$t,$id,$d,$_SERVER['REMOTE_ADDR']??'']);}catch(\Exception $e){}
}

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $sid    = $_POST['seller_id'] ?? '';

    if ($action === 'approve') {
        $db->prepare("UPDATE sellers SET status='APPROVED',approved_by=?,approved_at=NOW() WHERE id=?")->execute([$user['id'],$sid]);
        $s=$db->prepare("SELECT user_id,store_name,registration_fee_paid,registration_fee_amount FROM sellers WHERE id=?");$s->execute([$sid]);$s=$s->fetch();
        if($s){
            $db->prepare("UPDATE users SET role='SELLER' WHERE id=?")->execute([$s['user_id']]);
            // Frè enskripsyon → kont finans HS (yon sèl fwa, gras a idempotans nan creditHSRegistrationFee)
            if (!$s['registration_fee_paid'] && (float)($s['registration_fee_amount'] ?? 0) > 0) {
                creditHSRegistrationFee($db, $sid, (float)$s['registration_fee_amount'], $s['store_name']);
                $db->prepare("UPDATE sellers SET registration_fee_paid=1 WHERE id=?")->execute([$sid]);
            }
            try{$db->prepare("INSERT INTO notifications(id,user_id,title,message,type,action_url)VALUES(?,?,?,?,?,?)")->execute([uuid(),$s['user_id'],'🎉 Boutik ou apwouve!',
            "Felisitasyon! Boutik «{$s['store_name']}» aktif. Kòmanse ajoute pwodui ou kounye a!",'success',SITE_URL.'/seller/frontend/pages/dashboard.php']);}catch(\Exception $e){}
        }
        logAdmin('APPROVE_SELLER','seller',$sid,'Apwouve pa admin');
        $flash = json_encode(['t'=>'s','m'=>'✅ Vandè apwouve — notifye']);
    }
    if ($action === 'reject') {
        $reason = trim($_POST['reason'] ?? 'Demann rejte pa admin.');
        $db->prepare("UPDATE sellers SET status='REJECTED',rejection_reason=? WHERE id=?")->execute([$reason,$sid]);
        $s=$db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?");$s->execute([$sid]);$s=$s->fetch();
        if($s){try{$db->prepare("INSERT INTO notifications(id,user_id,title,message,type)VALUES(?,?,?,?,?)")->execute([uuid(),$s['user_id'],'❌ Demann rejte',"Boutik «{$s['store_name']}» rejte. Rezon: $reason",'error']);}catch(\Exception $e){}}
        logAdmin('REJECT_SELLER','seller',$sid,"Rezon: $reason");
        $flash = json_encode(['t'=>'e','m'=>'❌ Vandè rejte — notifye']);
    }
    if ($action === 'block') {
        $reason = trim($_POST['reason'] ?? 'Bloke pa admin.');
        $db->prepare("UPDATE sellers SET status='BLOCKED',block_reason=?,blocked_at=NOW() WHERE id=?")->execute([$reason,$sid]);
        $db->prepare("UPDATE products SET is_active=0 WHERE seller_id=?")->execute([$sid]);
        $s=$db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?");$s->execute([$sid]);$s=$s->fetch();
        if($s){try{$db->prepare("INSERT INTO notifications(id,user_id,title,message,type)VALUES(?,?,?,?,?)")->execute([uuid(),$s['user_id'],'⛔ Boutik bloke',"Boutik «{$s['store_name']}» bloke. Rezon: $reason",'error']);}catch(\Exception $e){}}
        logAdmin('BLOCK_SELLER','seller',$sid,"Rezon: $reason");
        $flash = json_encode(['t'=>'w','m'=>'🚫 Vandè bloke']);
    }
    if ($action === 'unblock') {
        $db->prepare("UPDATE sellers SET status='APPROVED',block_reason=NULL,blocked_at=NULL WHERE id=?")->execute([$sid]);
        $db->prepare("UPDATE products SET is_active=1 WHERE seller_id=?")->execute([$sid]);
        $s=$db->prepare("SELECT user_id,store_name FROM sellers WHERE id=?");$s->execute([$sid]);$s=$s->fetch();
        if($s){try{$db->prepare("INSERT INTO notifications(id,user_id,title,message,type)VALUES(?,?,?,?,?)")->execute([uuid(),$s['user_id'],'✅ Boutik debloke',"Boutik «{$s['store_name']}» aktif ankò!",'success']);}catch(\Exception $e){}}
        logAdmin('UNBLOCK_SELLER','seller',$sid);
        $flash = json_encode(['t'=>'s','m'=>'✅ Vandè debloke']);
    }
    header("Location: seller_verify.php?flash=" . urlencode($flash)); exit;
}

$fd = null;
if (!empty($_GET['flash'])) $fd = json_decode(urldecode($_GET['flash']), true);

// Chaje tout vandè
$pending  = $db->query("SELECT s.*,u.name,u.email,u.telephone,u.prenom,u.avatar FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.status='PENDING'  ORDER BY s.id DESC")->fetchAll();
$approved = $db->query("SELECT s.*,u.name,u.email,u.telephone,u.prenom,u.avatar FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.status='APPROVED' ORDER BY s.id DESC LIMIT 50")->fetchAll();
$rejected = $db->query("SELECT s.*,u.name,u.email,u.telephone,u.prenom,u.avatar FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.status='REJECTED' ORDER BY s.id DESC LIMIT 30")->fetchAll();
$blocked  = $db->query("SELECT s.*,u.name,u.email,u.telephone,u.prenom,u.avatar FROM sellers s JOIN users u ON s.user_id=u.id WHERE s.status='BLOCKED'  ORDER BY s.id DESC LIMIT 30")->fetchAll();

// Chaje dokiman pou chak vandè
$allDocs = [];
try { $allDocs = $db->query("SELECT * FROM seller_documents ORDER BY submitted_at DESC")->fetchAll(); } catch(Exception $e){}
$docsBySeller = [];
foreach ($allDocs as $d) $docsBySeller[$d['seller_id']][] = $d;

$DOC_TYPES = ['CARTE_IDENTITE'=>'🪪 CIN','LICENCE'=>'📜 Lisans','PHOTO'=>'🤳 Foto','PASSEPORT'=>'📘 Passepo','OTHER'=>'📎 Dokiman'];

function docIcon(string $path): string {
    return str_ends_with(strtolower($path), '.pdf') ? 'pdf' : 'img';
}

// ── Rann kontni "Dosye" konplè yon vandè (enfo + dokiman) pou modal la ──
function renderDossierBody(array $s, array $docs, string $fn): string {
    global $DOC_TYPES;
    $status = $s['status'] ?? '—';
    $created = !empty($s['created_at']) ? date('d/m/Y H:i', strtotime($s['created_at'])) : '—';
    $reasonRow = '';
    if ($status === 'REJECTED' && !empty($s['rejection_reason'])) {
        $reasonRow = '<div class="info-item" style="grid-column:1/-1"><div class="lbl">❌ Rezon Rejèksyon</div><div class="val" style="color:#dc2626">'.htmlspecialchars($s['rejection_reason']).'</div></div>';
    } elseif ($status === 'BLOCKED' && !empty($s['block_reason'])) {
        $reasonRow = '<div class="info-item" style="grid-column:1/-1"><div class="lbl">🚫 Rezon Blokaj</div><div class="val" style="color:#dc2626">'.htmlspecialchars($s['block_reason']).'</div></div>';
    }

    ob_start(); ?>
    <div class="info-grid" style="margin-bottom:16px">
        <div class="info-item"><div class="lbl">🏪 Boutik</div><div class="val"><?= htmlspecialchars($s['store_name'] ?? '—') ?></div></div>
        <div class="info-item"><div class="lbl">👤 Vandè</div><div class="val"><?= htmlspecialchars($fn) ?></div></div>
        <div class="info-item"><div class="lbl">📧 Imel</div><div class="val" style="font-size:11.5px;word-break:break-all"><?= htmlspecialchars($s['email'] ?? '—') ?></div></div>
        <div class="info-item"><div class="lbl">📱 Telefòn</div><div class="val"><?= htmlspecialchars($s['telephone'] ?? $s['store_phone'] ?? '—') ?></div></div>
        <div class="info-item"><div class="lbl">📍 Lokalizasyon</div><div class="val"><?= htmlspecialchars(trim(($s['store_city']??'').' '.($s['store_department']??'')) ?: '—') ?></div></div>
        <?php if (!empty($s['nif_number'])): ?>
        <div class="info-item"><div class="lbl">🏢 NIF</div><div class="val" style="font-family:'JetBrains Mono',monospace;font-size:11px"><?= htmlspecialchars($s['nif_number']) ?></div></div>
        <?php endif; ?>
        <div class="info-item"><div class="lbl">📅 Dat Enskripsyon</div><div class="val" style="font-family:'JetBrains Mono',monospace;font-size:11px"><?= $created ?></div></div>
        <div class="info-item"><div class="lbl">📌 Estati Aktyèl</div><div class="val"><?= htmlspecialchars($status) ?></div></div>
        <?= $reasonRow ?>
    </div>
    <?php if (!empty($docs)): ?>
    <div class="docs-section">
        <div class="docs-title">📎 Dokiman Soumèt (<?= count($docs) ?>)</div>
        <div class="docs-grid">
        <?php foreach ($docs as $d):
            $type = $DOC_TYPES[$d['doc_type']] ?? '📎 Dokiman';
            $sides = array_filter(['front' => $d['doc_front'] ?? null, 'back' => $d['doc_back'] ?? null]);
            foreach ($sides as $side => $path):
                if (!$path) continue;
                $isPdf = str_ends_with(strtolower($path), '.pdf');
                $url   = SITE_URL . '/uploads/seller_docs/' . $path;
                $lbl   = $type . ($side === 'back' ? ' (do)' : '');
        ?>
            <?php if ($isPdf): ?>
            <div class="doc-item">
                <a href="<?= htmlspecialchars($url) ?>" target="_blank"><div class="doc-pdf-icon">📄</div></a>
                <div class="doc-label"><?= $lbl ?></div>
            </div>
            <?php else: ?>
            <div class="doc-item" onclick="showLightbox('<?= htmlspecialchars($url) ?>')">
                <img src="<?= htmlspecialchars($url) ?>" class="doc-thumb" alt="<?= $lbl ?>">
                <div class="doc-label"><?= $lbl ?></div>
            </div>
            <?php endif; ?>
        <?php endforeach; endforeach; ?>
        </div>
    </div>
    <?php else: ?>
    <div style="background:rgba(255,183,3,.07);border:1px solid rgba(255,183,3,.2);border-radius:8px;padding:10px 12px;font-size:11.5px;color:#92400e">
        ⚠️ Okenn dokiman pa soumèt pou vandè sa a.
    </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verifikasyon Vandè — HorizonStore Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@700;800;900&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#ffffff;--s2:#f7f8fc;--b1:#e4e6f0;--b2:#d6d9e8;
--sidebar:#2c1654;--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--gold2:#ffb703;
--pur:#7b2d8b;--ora:#ff9f1c;--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;
--r:14px;--sw:240px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);
--shadow-lg:0 20px 60px rgba(26,28,46,.2);}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;}
::-webkit-scrollbar{width:5px;height:5px;}::-webkit-scrollbar-thumb{background:var(--b2);border-radius:99px;}

/* ── SIDEBAR MINI ── */
.sb{width:var(--sw);background:linear-gradient(180deg,#2c1654,#1a0d35);position:fixed;
  top:0;left:0;bottom:0;z-index:100;display:flex;flex-direction:column;
  box-shadow:4px 0 32px rgba(44,22,84,.3);}
.sb-logo{padding:18px 16px 14px;border-bottom:1px solid rgba(255,255,255,.08);}
.sb-brand{font-family:'Barlow',sans-serif;font-size:17px;font-weight:900;color:#fff;letter-spacing:-.3px;}
.sb-brand span{color:#4cc9f0;}
.sb-sub{font-size:9px;color:rgba(255,255,255,.35);text-transform:uppercase;letter-spacing:2px;font-family:'JetBrains Mono',monospace;}
.sbn{flex:1;padding:8px 0;overflow-y:auto;}
.sec{padding:14px 16px 4px;font-size:9px;font-weight:800;color:rgba(255,255,255,.25);text-transform:uppercase;letter-spacing:2px;}
.ni{display:flex;align-items:center;gap:10px;padding:9px 12px;cursor:pointer;
  width:calc(100% - 12px);margin:1px 6px;text-align:left;color:rgba(255,255,255,.6);
  font-size:13px;font-weight:600;transition:all .18s;border-radius:10px;text-decoration:none;border:none;background:none;font-family:'Nunito',sans-serif;}
.ni:hover{color:#fff;background:rgba(255,255,255,.07);}
.ni.active{color:#fff;background:linear-gradient(90deg,rgba(67,97,238,.4),rgba(67,97,238,.12));border-left:3px solid #4361ee;}
.ni-i{width:30px;height:30px;border-radius:8px;background:rgba(255,255,255,.07);display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;}
.nb{font-size:9px;font-weight:800;padding:2px 6px;border-radius:99px;font-family:'JetBrains Mono',monospace;
  background:rgba(239,71,111,.22);color:#ff6b6b;border:1px solid rgba(239,71,111,.3);margin-left:auto;}
.sb-ft{padding:12px;border-top:1px solid rgba(255,255,255,.08);}
.sb-ft a{display:flex;align-items:center;gap:8px;padding:8px 10px;background:rgba(255,255,255,.06);
  border-radius:9px;text-decoration:none;color:rgba(255,255,255,.7);font-size:12px;font-weight:700;transition:all .2s;}
.sb-ft a:hover{background:rgba(255,255,255,.1);color:#fff;}

/* ── MAIN ── */
.main{margin-left:var(--sw);min-height:100vh;display:flex;flex-direction:column;}
.topbar{height:60px;background:rgba(255,255,255,.92);backdrop-filter:blur(20px);
  border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:12px;padding:0 24px;
  position:sticky;top:0;z-index:50;box-shadow:0 2px 16px rgba(67,97,238,.06);}
.topbar h1{font-family:'Barlow',sans-serif;font-size:16px;font-weight:800;color:var(--tx);}
.topbar a.back{display:flex;align-items:center;gap:6px;padding:7px 14px;background:var(--s2);
  border:1.5px solid var(--b1);border-radius:9px;color:var(--tx2);font-size:12px;font-weight:700;
  text-decoration:none;margin-left:auto;transition:all .2s;}
.topbar a.back:hover{border-color:var(--blue);color:var(--blue);}
.content{padding:24px;flex:1;}

/* ── STATS BAND ── */
.stats-band{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px;}
.stat-kard{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);padding:18px 20px;
  display:flex;align-items:center;gap:14px;box-shadow:var(--shadow-sm);transition:all .25s;position:relative;overflow:hidden;}
.stat-kard:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);}
.stat-kard::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;border-radius:var(--r) var(--r) 0 0;}
.sk-pending::before{background:linear-gradient(90deg,#ffb703,#ffd166);}
.sk-approved::before{background:linear-gradient(90deg,#06d6a0,#2ec4b6);}
.sk-rejected::before{background:linear-gradient(90deg,#ef476f,#ff6b6b);}
.sk-blocked::before{background:linear-gradient(90deg,#7b2d8b,#b5179e);}
.sk-icon{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;}
.sk-pending .sk-icon{background:rgba(255,183,3,.12);}
.sk-approved .sk-icon{background:rgba(6,214,160,.12);}
.sk-rejected .sk-icon{background:rgba(239,71,111,.12);}
.sk-blocked .sk-icon{background:rgba(123,45,139,.12);}
.sk-val{font-family:'Barlow',sans-serif;font-size:26px;font-weight:900;color:var(--tx);line-height:1;}
.sk-lbl{font-size:11px;font-weight:700;color:var(--tx3);margin-top:2px;}

/* ── TABS ── */
.tabs{display:flex;gap:4px;border-bottom:2px solid var(--b1);margin-bottom:20px;}
.tab{padding:10px 18px;border:none;background:none;cursor:pointer;font-size:13px;font-weight:700;
  color:var(--tx3);border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s;
  font-family:'Nunito',sans-serif;display:flex;align-items:center;gap:6px;white-space:nowrap;}
.tab:hover{color:var(--tx);}
.tab.active{color:var(--blue);border-bottom-color:var(--blue);}
.tab-badge{padding:2px 7px;border-radius:99px;font-size:10px;font-weight:800;
  font-family:'JetBrains Mono',monospace;background:rgba(67,97,238,.1);color:var(--blue);}
.tab.active .tab-badge{background:var(--blue);color:#fff;}
.tp{display:none;}.tp.active{display:block;animation:pi .2s ease;}
@keyframes pi{from{opacity:0;transform:translateY(4px);}to{opacity:1;transform:translateY(0);}}

/* ── SELLER CARDS (Pending) ── */
.seller-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(380px,1fr));gap:18px;}
.scard{background:var(--s1);border:1.5px solid var(--b1);border-radius:18px;
  box-shadow:var(--shadow-sm);overflow:hidden;transition:all .25s;}
.scard:hover{box-shadow:var(--shadow-md);transform:translateY(-2px);}
.scard-head{padding:18px 20px;background:linear-gradient(135deg,rgba(67,97,238,.05),rgba(67,97,238,.01));
  border-bottom:1px solid var(--b1);display:flex;align-items:flex-start;gap:14px;}
.scard-logo{width:54px;height:54px;border-radius:13px;background:linear-gradient(135deg,#4361ee,#7209b7);
  display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:900;color:#fff;
  flex-shrink:0;font-family:'Barlow',sans-serif;box-shadow:0 4px 16px rgba(67,97,238,.3);}
.scard-name{font-size:16px;font-weight:900;color:var(--tx);line-height:1.2;}
.scard-sub{font-size:11.5px;color:var(--tx3);margin-top:4px;}
.scard-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:8px;}
.scard-body{padding:16px 20px;}
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;}
.info-item .lbl{font-size:9.5px;font-weight:800;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;margin-bottom:3px;}
.info-item .val{font-size:12.5px;color:var(--tx);font-weight:600;}

/* ── DOCS ── */
.docs-section{background:var(--s2);border-radius:10px;padding:12px 14px;margin-bottom:14px;}
.docs-title{font-size:10px;font-weight:800;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;margin-bottom:8px;}
.docs-grid{display:flex;flex-wrap:wrap;gap:8px;}
.doc-item{display:flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;}
.doc-thumb{width:60px;height:60px;object-fit:cover;border-radius:8px;border:1.5px solid var(--b2);transition:border-color .2s;}
.doc-thumb:hover{border-color:var(--blue);}
.doc-pdf-icon{width:60px;height:60px;border-radius:8px;background:rgba(239,71,111,.08);
  border:1.5px solid rgba(239,71,111,.2);display:flex;align-items:center;justify-content:center;
  font-size:22px;transition:all .2s;}
.doc-pdf-icon:hover{background:rgba(239,71,111,.15);}
.doc-label{font-size:9px;font-weight:700;color:var(--tx3);text-align:center;line-height:1.2;}

/* ── REASONS TEXTAREA ── */
.reason-note{font-size:11px;font-weight:700;color:var(--tx3);margin-bottom:5px;}
.reason-inp{width:100%;background:var(--s2);border:1.5px solid var(--b1);border-radius:8px;
  padding:8px 12px;font-size:12px;color:var(--tx);font-family:'Nunito',sans-serif;resize:none;outline:none;}
.reason-inp:focus{border-color:var(--blue);}

/* ── ACTION BUTTONS ── */
.scard-actions{padding:14px 20px;border-top:1px solid var(--b1);display:flex;gap:8px;flex-wrap:wrap;}
.btn{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:9px;font-size:12px;
  font-weight:800;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:all .2s;white-space:nowrap;}
.btn-approve{background:linear-gradient(135deg,#06d6a0,#028a5b);color:#fff;box-shadow:0 4px 14px rgba(6,214,160,.3);}
.btn-approve:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(6,214,160,.4);}
.btn-reject{background:rgba(239,71,111,.1);color:#ef476f;border:1.5px solid rgba(239,71,111,.25);}
.btn-reject:hover{background:rgba(239,71,111,.2);}
.btn-block{background:rgba(123,45,139,.1);color:#7b2d8b;border:1.5px solid rgba(123,45,139,.2);}
.btn-block:hover{background:rgba(123,45,139,.2);}
.btn-unblock{background:linear-gradient(135deg,#4361ee,#3a0ca3);color:#fff;}
.btn-view{background:var(--s2);color:var(--tx2);border:1.5px solid var(--b1);}
.btn-view:hover{border-color:var(--blue);color:var(--blue);}
.btn-sm{padding:5px 11px;font-size:11px;}

/* ── BADGES ── */
.badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:99px;font-size:9.5px;
  font-weight:800;font-family:'JetBrains Mono',monospace;white-space:nowrap;}
.badge-pending{background:rgba(255,183,3,.12);color:#b45309;border:1px solid rgba(255,183,3,.3);}
.badge-approved{background:rgba(6,214,160,.12);color:#047857;border:1px solid rgba(6,214,160,.25);}
.badge-rejected{background:rgba(239,71,111,.12);color:#dc2626;border:1px solid rgba(239,71,111,.25);}
.badge-blocked{background:rgba(123,45,139,.12);color:#7b2d8b;border:1px solid rgba(123,45,139,.25);}
.badge-paid{background:rgba(6,214,160,.12);color:#047857;border:1px solid rgba(6,214,160,.25);}
.badge-unpaid{background:rgba(255,183,3,.1);color:#b45309;border:1px solid rgba(255,183,3,.2);}

/* ── TABLE (approved/rejected) ── */
.tw{background:var(--s1);border:1.5px solid var(--b1);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-sm);}
.tw-s{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:640px;}
th{font-size:9.5px;font-weight:800;color:var(--tx3);text-transform:uppercase;letter-spacing:1px;
  padding:10px 14px;background:var(--s2);border-bottom:1.5px solid var(--b1);text-align:left;white-space:nowrap;}
td{padding:10px 14px;font-size:12.5px;color:var(--tx2);border-bottom:1px solid var(--b1);vertical-align:middle;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(67,97,238,.025);}

/* ── EMPTY STATE ── */
.empty{text-align:center;padding:48px 20px;}
.empty .eico{font-size:3rem;margin-bottom:12px;opacity:.4;}
.empty p{font-size:13px;font-weight:700;color:var(--tx3);}

/* ── MODAL ── */
.overlay{position:fixed;inset:0;background:rgba(26,28,46,.6);z-index:500;display:none;
  align-items:center;justify-content:center;backdrop-filter:blur(4px);padding:16px;}
.overlay.open{display:flex;animation:ov .2s ease;}
@keyframes ov{from{opacity:0}to{opacity:1}}
.modal{background:var(--s1);border-radius:18px;width:100%;max-width:500px;max-height:85vh;
  overflow-y:auto;box-shadow:var(--shadow-lg);animation:md .25s cubic-bezier(.34,1.56,.64,1);}
@keyframes md{from{transform:scale(.92);opacity:0}to{transform:scale(1);opacity:1}}
.modal-h{padding:18px 20px;border-bottom:1px solid var(--b1);display:flex;align-items:center;justify-content:space-between;}
.modal-t{font-size:15px;font-weight:800;}
.modal-x{width:30px;height:30px;border-radius:8px;background:var(--s2);border:1.5px solid var(--b1);
  cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:13px;
  color:var(--tx3);transition:all .2s;}
.modal-x:hover{background:rgba(239,71,111,.1);color:#ef476f;border-color:rgba(239,71,111,.25);}
.modal-b{padding:20px;}
.modal-f{padding:14px 20px;border-top:1px solid var(--b1);display:flex;gap:10px;justify-content:flex-end;}

/* ── IMAGE LIGHTBOX ── */
#lightbox{position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:999;display:none;
  align-items:center;justify-content:center;cursor:zoom-out;}
#lightbox.open{display:flex;}
#lightbox img{max-width:90vw;max-height:90vh;object-fit:contain;border-radius:12px;box-shadow:0 20px 60px rgba(0,0,0,.8);}
#lightbox-x{position:absolute;top:16px;right:16px;width:36px;height:36px;border-radius:50%;
  background:rgba(255,255,255,.1);color:#fff;border:none;cursor:pointer;font-size:18px;
  display:flex;align-items:center;justify-content:center;}

/* ── TOAST ── */
#toast{position:fixed;bottom:20px;right:20px;background:var(--s1);border:1.5px solid var(--b1);
  border-radius:12px;padding:11px 16px;display:flex;align-items:center;gap:8px;font-size:13px;
  font-weight:700;color:var(--tx);box-shadow:0 12px 40px rgba(26,28,46,.15);z-index:600;
  opacity:0;transform:translateY(10px) scale(.96);transition:all .3s cubic-bezier(.34,1.56,.64,1);}
#toast.show{opacity:1;transform:translateY(0) scale(1);}

@media(max-width:800px){
  .sb{transform:translateX(-100%);transition:.25s;}
  .sb.open{transform:translateX(0);}
  .main{margin-left:0;}
  .stats-band{grid-template-columns:1fr 1fr;}
  .seller-grid{grid-template-columns:1fr;}
}
</style>
</head>
<body>

<!-- ══ SIDEBAR ══ -->
<nav class="sb" id="sidebar">
  <div class="sb-logo">
    <div class="sb-brand">Horizon<span>Store</span></div>
    <div class="sb-sub">Centre de Contrôle</div>
  </div>
  <div class="sbn">
    <div class="sec">Navigasyon</div>
    <a href="dashboard.php" class="ni"><span class="ni-i">📊</span> Vue d'ensemble</a>
    <a href="dashboard.php?panel=users" class="ni"><span class="ni-i">👥</span> Utilisateurs</a>
    <a href="seller_verify.php" class="ni active"><span class="ni-i">🏪</span> Verifikasyon Vandè <?php if(count($pending)>0):?><span class="nb"><?= count($pending) ?></span><?php endif;?></a>
    <a href="dashboard.php?panel=products" class="ni"><span class="ni-i">🛒</span> Produits</a>
    <a href="dashboard.php?panel=gestion" class="ni"><span class="ni-i">📦</span> Kòmand</a>
    <div class="sec">Finansye</div>
    <a href="dashboard.php?panel=withdrawals" class="ni"><span class="ni-i">💰</span> Retraits</a>
    <a href="dashboard.php?panel=shipping" class="ni"><span class="ni-i">🚚</span> Livrezon</a>
    <div class="sec">Sekirite</div>
    <a href="dashboard.php?panel=fraud" class="ni"><span class="ni-i">🛡️</span> Fwòd</a>
    <a href="dashboard.php?panel=reviews" class="ni"><span class="ni-i">⭐</span> Reviews</a>
    <div class="sec">Paramèt</div>
    <a href="categories.php" class="ni"><span class="ni-i">🗂️</span> Kategori</a>
    <a href="dashboard.php?panel=logs" class="ni"><span class="ni-i">📋</span> Jounal Admin</a>
  </div>
  <div class="sb-ft">
    <a href="<?= SITE_URL ?>/logout.php">⏻ Dekonekte</a>
  </div>
</nav>

<!-- ══ MAIN ══ -->
<div class="main">
  <header class="topbar">
    <button onclick="document.getElementById('sidebar').classList.toggle('open')" style="background:none;border:1.5px solid var(--b1);border-radius:8px;width:36px;height:36px;cursor:pointer;display:none" id="hambtn">☰</button>
    <span style="font-size:18px">🏪</span>
    <h1>Verifikasyon Vandè</h1>
    <a href="dashboard.php" class="back">← Retounen Dashboard</a>
  </header>

  <div class="content">
    <?php if($fd): ?><script>document.addEventListener('DOMContentLoaded',()=>toast(<?=json_encode($fd['m'])?>,<?=json_encode($fd['t'])?>));</script><?php endif; ?>

    <!-- STATS BAND -->
    <div class="stats-band">
      <div class="stat-kard sk-pending">
        <div class="sk-icon">⏳</div>
        <div><div class="sk-val"><?= count($pending) ?></div><div class="sk-lbl">An Atant</div></div>
      </div>
      <div class="stat-kard sk-approved">
        <div class="sk-icon">✅</div>
        <div><div class="sk-val"><?= count($approved) ?></div><div class="sk-lbl">Apwouve</div></div>
      </div>
      <div class="stat-kard sk-rejected">
        <div class="sk-icon">❌</div>
        <div><div class="sk-val"><?= count($rejected) ?></div><div class="sk-lbl">Rejte</div></div>
      </div>
      <div class="stat-kard sk-blocked">
        <div class="sk-icon">🚫</div>
        <div><div class="sk-val"><?= count($blocked) ?></div><div class="sk-lbl">Bloke</div></div>
      </div>
    </div>

    <!-- TABS -->
    <div class="tabs">
      <button class="tab active" onclick="stab(this,'t-pend')">⏳ An Atant <span class="tab-badge"><?= count($pending) ?></span></button>
      <button class="tab" onclick="stab(this,'t-appr')">✅ Apwouve <span class="tab-badge"><?= count($approved) ?></span></button>
      <button class="tab" onclick="stab(this,'t-rej')">❌ Rejte <span class="tab-badge"><?= count($rejected) ?></span></button>
      <button class="tab" onclick="stab(this,'t-blk')">🚫 Bloke <span class="tab-badge"><?= count($blocked) ?></span></button>
    </div>

    <!-- PENDING -->
    <div class="tp active" id="t-pend">
      <?php if(empty($pending)): ?>
      <div class="empty"><div class="eico">🎉</div><p>Pa gen demann an atant!</p></div>
      <?php else: ?>
      <div class="seller-grid">
        <?php foreach($pending as $s):
          $fn = trim(($s['prenom']??'').' '.($s['name']??''));
          $docs = $docsBySeller[$s['id']] ?? [];
          $init = strtoupper(substr($s['store_name'],0,2));
        ?>
        <div class="scard" id="sc-<?= $s['id'] ?>">
          <!-- HEAD -->
          <div class="scard-head">
            <?php if(!empty($s['store_logo'])): ?>
            <img src="<?= SITE_URL ?>/uploads/<?= htmlspecialchars($s['store_logo']) ?>" style="width:54px;height:54px;border-radius:13px;object-fit:cover;flex-shrink:0" onerror="this.style.display='none'">
            <?php else: ?>
            <div class="scard-logo"><?= $init ?></div>
            <?php endif; ?>
            <div style="flex:1;min-width:0">
              <div class="scard-name"><?= htmlspecialchars($s['store_name']) ?></div>
              <div class="scard-sub"><?= htmlspecialchars($fn) ?> · <?= date('d/m/Y H:i', strtotime($s['created_at'])) ?></div>
              <div class="scard-badges">
                <span class="badge badge-pending">⏳ PENDING</span>
                <?php if(!empty($s['store_type'])): ?><span class="badge" style="background:rgba(67,97,238,.1);color:#4361ee;border-color:rgba(67,97,238,.2)"><?= htmlspecialchars($s['store_type']) ?></span><?php endif; ?>
                <span class="badge <?= ($s['registration_fee_paid']??0) ? 'badge-paid' : 'badge-unpaid' ?>">
                  <?= ($s['registration_fee_paid']??0) ? '✅ Frè Peye' : '⏳ Frè An Atant' ?>
                </span>
              </div>
            </div>
          </div>

          <!-- BODY -->
          <div class="scard-body">
            <div class="info-grid">
              <div class="info-item">
                <div class="lbl">📧 Imel</div>
                <div class="val" style="font-size:11.5px;word-break:break-all"><?= htmlspecialchars($s['email']) ?></div>
              </div>
              <div class="info-item">
                <div class="lbl">📱 Telefòn</div>
                <div class="val"><?= htmlspecialchars($s['telephone'] ?? $s['store_phone'] ?? '—') ?></div>
              </div>
              <div class="info-item">
                <div class="lbl">📍 Lokalizasyon</div>
                <div class="val"><?= htmlspecialchars(($s['store_city']??'').' '.($s['store_department']??'')) ?></div>
              </div>
              <?php if(!empty($s['nif_number'])): ?>
              <div class="info-item">
                <div class="lbl">🏢 NIF</div>
                <div class="val" style="font-family:'JetBrains Mono',monospace;font-size:11px"><?= htmlspecialchars($s['nif_number']) ?></div>
              </div>
              <?php endif; ?>
              <?php if(!empty($s['store_description'])): ?>
              <div class="info-item" style="grid-column:1/-1">
                <div class="lbl">📝 Deskripsyon</div>
                <div class="val" style="font-size:11.5px;color:#4a4c6a"><?= htmlspecialchars(mb_substr($s['store_description'],0,120)) ?>...</div>
              </div>
              <?php endif; ?>
            </div>

            <!-- DOKIMAN -->
            <?php if(!empty($docs)): ?>
            <div class="docs-section">
              <div class="docs-title">📎 Dokiman Soumèt (<?= count($docs) ?>)</div>
              <div class="docs-grid">
                <?php foreach($docs as $d):
                  $type = $DOC_TYPES[$d['doc_type']] ?? '📎 Dokiman';
                  $sides = array_filter(['front' => $d['doc_front'] ?? null, 'back' => $d['doc_back'] ?? null]);
                  foreach ($sides as $side => $path):
                    if (!$path) continue;
                    $isPdf = str_ends_with(strtolower($path), '.pdf');
                    $url   = SITE_URL . '/uploads/seller_docs/' . $path;
                    $lbl   = $type . ($side === 'back' ? ' (do)' : '');
                ?>
                <?php if($isPdf): ?>
                <div class="doc-item">
                  <a href="<?= htmlspecialchars($url) ?>" target="_blank">
                    <div class="doc-pdf-icon">📄</div>
                  </a>
                  <div class="doc-label"><?= $lbl ?></div>
                </div>
                <?php else: ?>
                <div class="doc-item" onclick="showLightbox('<?= htmlspecialchars($url) ?>')">
                  <img src="<?= htmlspecialchars($url) ?>" class="doc-thumb" alt="<?= $lbl ?>">
                  <div class="doc-label"><?= $lbl ?></div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
                <?php endforeach; ?>
              </div>
            </div>
            <?php else: ?>
            <div style="background:rgba(255,183,3,.07);border:1px solid rgba(255,183,3,.2);border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:11.5px;color:#92400e">
              ⚠️ Okenn dokiman pa soumèt — verifikasyon pa posib.
            </div>
            <?php endif; ?>

            <!-- AKSYON RAPID: REZON REJTE/BLOKE -->
            <form method="POST" id="frm-<?= $s['id'] ?>">
              <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
              <input type="hidden" name="seller_id" value="<?= $s['id'] ?>">
              <input type="hidden" name="action" id="act-<?= $s['id'] ?>" value="">
              <div class="reason-note" id="rlbl-<?= $s['id'] ?>" style="display:none">Rezon (obligatwa pou rejte/bloke):</div>
              <textarea class="reason-inp" name="reason" id="reason-<?= $s['id'] ?>" rows="2"
                        placeholder="Eksplike rezon an..." style="display:none;margin-bottom:10px"></textarea>
              <div class="scard-actions">
                <button type="button" class="btn btn-approve" onclick="doAction('<?= $s['id'] ?>','approve')">
                  ✅ Apwouve Boutik
                </button>
                <button type="button" class="btn btn-reject" onclick="doAction('<?= $s['id'] ?>','reject')">
                  ❌ Rejte
                </button>
                <a href="<?= SITE_URL ?>/seller/frontend/pages/store.php?id=<?= $s['id'] ?>" target="_blank" class="btn btn-view">
                  👁 Wè
                </a>
              </div>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- APPROVED TABLE -->
    <div class="tp" id="t-appr">
      <?php if(empty($approved)): ?>
      <div class="empty"><div class="eico">🏪</div><p>Pa gen vandè apwouve ankò</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s">
        <table>
          <thead><tr><th>Boutik</th><th>Vandè</th><th>Imel</th><th>Vil</th><th>Dat Apwobasyon</th><th>Aksyon</th></tr></thead>
          <tbody>
          <?php foreach($approved as $s): $fn=trim(($s['prenom']??'').' '.($s['name']??'')); ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:32px;height:32px;border-radius:8px;background:linear-gradient(135deg,#4361ee,#7209b7);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0"><?= strtoupper(substr($s['store_name'],0,2)) ?></div>
                <strong><?= htmlspecialchars($s['store_name']) ?></strong>
              </div>
            </td>
            <td><?= htmlspecialchars($fn) ?></td>
            <td style="font-size:11px"><?= htmlspecialchars($s['email']) ?></td>
            <td><?= htmlspecialchars($s['store_city']??'—') ?></td>
            <td style="font-size:11px;font-family:'JetBrains Mono',monospace"><?= $s['approved_at'] ? date('d/m/Y',strtotime($s['approved_at'])) : '—' ?></td>
            <td>
              <button type="button" class="btn btn-view btn-sm" onclick="openDossier('<?= $s['id'] ?>','<?= htmlspecialchars($s['store_name'], ENT_QUOTES) ?>')">📁 Dosye</button>
              <form method="POST" style="display:inline" onsubmit="return confirm('Bloke vandè sa a?')">
                <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="block">
                <input type="hidden" name="seller_id" value="<?= $s['id'] ?>">
                <input type="hidden" name="reason" value="Bloke pa admin">
                <button type="submit" class="btn btn-block btn-sm">🚫 Bloke</button>
              </form>
            </td>
          </tr>
          <div id="docsdata-<?= $s['id'] ?>" style="display:none"><?= renderDossierBody($s, $docsBySeller[$s['id']] ?? [], $fn) ?></div>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div></div>
      <?php endif; ?>
    </div>

    <!-- REJECTED TABLE -->
    <div class="tp" id="t-rej">
      <?php if(empty($rejected)): ?>
      <div class="empty"><div class="eico">✅</div><p>Pa gen demann rejte</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s">
        <table>
          <thead><tr><th>Boutik</th><th>Vandè</th><th>Rezon Rejèksyon</th><th>Dat</th><th>Aksyon</th></tr></thead>
          <tbody>
          <?php foreach($rejected as $s): $fn=trim(($s['prenom']??'').' '.($s['name']??'')); ?>
          <tr>
            <td><strong><?= htmlspecialchars($s['store_name']) ?></strong></td>
            <td><?= htmlspecialchars($fn) ?></td>
            <td style="font-size:11.5px;color:#dc2626;max-width:220px"><?= htmlspecialchars($s['rejection_reason']??'—') ?></td>
            <td style="font-size:11px;font-family:'JetBrains Mono',monospace"><?= date('d/m/Y',strtotime($s['created_at'])) ?></td>
            <td>
              <button type="button" class="btn btn-view btn-sm" onclick="openDossier('<?= $s['id'] ?>','<?= htmlspecialchars($s['store_name'], ENT_QUOTES) ?>')">📁 Dosye</button>
              <form method="POST" style="display:inline" onsubmit="return confirm('Apwouve vandè sa a malgre rejèksyon?')">
                <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="seller_id" value="<?= $s['id'] ?>">
                <button type="submit" class="btn btn-approve btn-sm">✅ Apwouve Kanmèm</button>
              </form>
            </td>
          </tr>
          <div id="docsdata-<?= $s['id'] ?>" style="display:none"><?= renderDossierBody($s, $docsBySeller[$s['id']] ?? [], $fn) ?></div>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div></div>
      <?php endif; ?>
    </div>

    <!-- BLOCKED TABLE -->
    <div class="tp" id="t-blk">
      <?php if(empty($blocked)): ?>
      <div class="empty"><div class="eico">✅</div><p>Pa gen vandè bloke</p></div>
      <?php else: ?>
      <div class="tw"><div class="tw-s">
        <table>
          <thead><tr><th>Boutik</th><th>Vandè</th><th>Rezon</th><th>Dat Blokaj</th><th>Aksyon</th></tr></thead>
          <tbody>
          <?php foreach($blocked as $s): $fn=trim(($s['prenom']??'').' '.($s['name']??'')); ?>
          <tr>
            <td><strong><?= htmlspecialchars($s['store_name']) ?></strong></td>
            <td><?= htmlspecialchars($fn) ?></td>
            <td style="font-size:11.5px;color:#dc2626;max-width:200px"><?= htmlspecialchars($s['block_reason']??'—') ?></td>
            <td style="font-size:11px;font-family:'JetBrains Mono',monospace"><?= $s['blocked_at'] ? date('d/m/Y',strtotime($s['blocked_at'])) : '—' ?></td>
            <td>
              <button type="button" class="btn btn-view btn-sm" onclick="openDossier('<?= $s['id'] ?>','<?= htmlspecialchars($s['store_name'], ENT_QUOTES) ?>')">📁 Dosye</button>
              <form method="POST" style="display:inline" onsubmit="return confirm('Debloke vandè sa a?')">
                <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="unblock">
                <input type="hidden" name="seller_id" value="<?= $s['id'] ?>">
                <button type="submit" class="btn btn-unblock btn-sm">✅ Debloke</button>
              </form>
            </td>
          </tr>
          <div id="docsdata-<?= $s['id'] ?>" style="display:none"><?= renderDossierBody($s, $docsBySeller[$s['id']] ?? [], $fn) ?></div>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- LIGHTBOX -->
<div id="lightbox" onclick="closeLightbox()">
  <button id="lightbox-x" onclick="closeLightbox()">✕</button>
  <img id="lightbox-img" src="" alt="">
</div>

<!-- DOSSIER MODAL (pou verifikasyon legal / prezante dosye a) -->
<div class="overlay" id="dossierOverlay" onclick="if(event.target===this)closeDossier()">
  <div class="modal" style="max-width:640px">
    <div class="modal-h">
      <div class="modal-t" id="dossierTitle">📁 Dosye Vandè</div>
      <button class="modal-x" onclick="closeDossier()">✕</button>
    </div>
    <div class="modal-b" id="dossierBody"></div>
    <div class="modal-f">
      <button class="btn btn-view" onclick="window.print()">🖨️ Enprime / Prezante</button>
      <button class="btn btn-block" onclick="closeDossier()">Fèmen</button>
    </div>
  </div>
</div>

<!-- TOAST -->
<div id="toast"></div>

<script>
// Tabs
function stab(btn,id){
  document.querySelectorAll('.tab').forEach(b=>b.classList.remove('active'));
  document.querySelectorAll('.tp').forEach(p=>p.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById(id).classList.add('active');
}

// Action: approve / reject / block
function doAction(sid, action){
  const frm = document.getElementById('frm-'+sid);
  const act = document.getElementById('act-'+sid);
  const ra  = document.getElementById('reason-'+sid);
  const rl  = document.getElementById('rlbl-'+sid);

  if(action === 'approve'){
    if(!confirm('Apwouve boutik sa a?')) return;
    act.value = 'approve';
    frm.submit();
    return;
  }

  // Rejte oswa bloke — montre textarea rezon
  act.value = action;
  ra.style.display  = 'block';
  rl.style.display  = 'block';
  ra.required = true;
  ra.placeholder = action === 'reject' ? 'Eksplike poukisa demann nan rejte...' : 'Eksplike poukisa boutik la bloke...';

  // Chanje bouton
  const existingSubmit = frm.querySelector('.btn-submit-confirm');
  if(!existingSubmit){
    const btn = document.createElement('button');
    btn.type = 'submit';
    btn.className = 'btn ' + (action==='reject'?'btn-reject':'btn-block') + ' btn-submit-confirm';
    btn.textContent = action==='reject' ? '❌ Konfime Rejèksyon' : '🚫 Konfime Blokaj';
    btn.style.marginTop = '8px';
    frm.querySelector('.scard-actions').appendChild(btn);
    frm.onsubmit = ()=>{
      if(!ra.value.trim()){ ra.style.borderColor='#ef476f'; return false; }
      return true;
    };
  }
  ra.focus();
}

// Lightbox
function showLightbox(url){ const lb=document.getElementById('lightbox'); lb.classList.add('open'); document.getElementById('lightbox-img').src=url; }
function closeLightbox(){ document.getElementById('lightbox').classList.remove('open'); }

// Dosye Vandè (verifikasyon legal)
function openDossier(sid, storeName){
  const src = document.getElementById('docsdata-'+sid);
  if(!src){ toast('Pa gen done dosye pou vandè sa a', 'e'); return; }
  document.getElementById('dossierTitle').textContent = '📁 Dosye — ' + storeName;
  document.getElementById('dossierBody').innerHTML = src.innerHTML;
  document.getElementById('dossierOverlay').classList.add('open');
}
function closeDossier(){ document.getElementById('dossierOverlay').classList.remove('open'); }

// Toast
function toast(msg, type='s'){
  const t=document.getElementById('toast');
  const colors={'s':'#06d6a0','e':'#ef476f','w':'#ffd166','i':'#4361ee'};
  t.style.borderLeftColor = colors[type]||colors.i;
  t.style.borderLeftWidth = '4px';
  t.innerHTML = `<span style="font-size:16px">${{'s':'✅','e':'❌','w':'⚠️','i':'ℹ️'}[type]||'ℹ️'}</span> ${msg}`;
  t.classList.add('show');
  setTimeout(()=>t.classList.remove('show'), 3800);
}

// Hamburguer responsive
document.addEventListener('DOMContentLoaded', ()=>{
  document.getElementById('hambtn').style.display = window.innerWidth<=800 ? 'flex':'none';
});
window.addEventListener('resize', ()=>{
  document.getElementById('hambtn').style.display = window.innerWidth<=800 ? 'flex':'none';
});
</script>
</body></html>