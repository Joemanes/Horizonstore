<?php
ob_start();
ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/mailer.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
requireAdmin();

$db        = getDB();
$adminUser = currentUser();
$adminName = trim(($adminUser['prenom'] ?? '') . ' ' . ($adminUser['name'] ?? ''));
$adminInitials = strtoupper(substr($adminUser['prenom'] ?? 'A', 0, 1) . substr($adminUser['name'] ?? 'D', 0, 1));

// ─── POST ACTIONS ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $sid    = $_POST['seller_id'] ?? '';

    if ($action === 'approve_seller' && $sid) {
        $db->prepare("UPDATE sellers SET status='APPROVED', approved_by=?, approved_at=NOW() WHERE id=?")
           ->execute([$adminUser['id'], $sid]);
        $s = $db->prepare("SELECT user_id, store_name, registration_fee_paid, registration_fee_amount FROM sellers WHERE id=?");
        $s->execute([$sid]); $s = $s->fetch();
        if ($s) {
            $db->prepare("UPDATE users SET role='SELLER' WHERE id=?")->execute([$s['user_id']]);
            // Frè enskripsyon → kont finans HS (yon sèl fwa, gras a idempotans nan creditHSRegistrationFee)
            if (!$s['registration_fee_paid'] && (float)($s['registration_fee_amount'] ?? 0) > 0) {
                creditHSRegistrationFee($db, $sid, (float)$s['registration_fee_amount'], $s['store_name']);
                $db->prepare("UPDATE sellers SET registration_fee_paid=1 WHERE id=?")->execute([$sid]);
            }
            sendNotification('SELLER_APPROVED', '🎉 Boutik ou apwouve!',
                "Felisitasyon! Boutik « {$s['store_name']} » ou apwouve. Ou ka kòmanse vann kounye a.",
                $s['user_id'], $sid);
            // Voye imel konfirmasyon
            $uRow = $db->prepare("SELECT email, name, prenom FROM users WHERE id=?");
            $uRow->execute([$s['user_id']]); $uRow = $uRow->fetch();
            if ($uRow) sendSellerApprovedEmail($uRow['email'], $uRow['prenom'] ?: $uRow['name'], $s['store_name']);
        }
        header("Location: application.php?tab=pending&flash=approved"); exit;
    }

    if ($action === 'reject_seller' && $sid) {
        $reason = trim($_POST['reason'] ?? 'Demann rejte pa admin.');
        $db->prepare("UPDATE sellers SET status='REJECTED', rejection_reason=? WHERE id=?")->execute([$reason, $sid]);
        $s = $db->prepare("SELECT user_id, store_name FROM sellers WHERE id=?");
        $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_REJECTED', '❌ Demann Rejte',
            "Demann boutik « {$s['store_name']} » rejte. Rezon: $reason", $s['user_id'], $sid);
        header("Location: application.php?tab=pending&flash=rejected"); exit;
    }

    if ($action === 'block_seller' && $sid) {
        $reason = trim($_POST['reason'] ?? 'Bloke pa admin.');
        $db->prepare("UPDATE sellers SET status='BLOCKED', block_reason=?, blocked_at=NOW() WHERE id=?")->execute([$reason, $sid]);
        $db->prepare("UPDATE products SET is_active=0 WHERE seller_id=?")->execute([$sid]);
        $s = $db->prepare("SELECT user_id, store_name FROM sellers WHERE id=?");
        $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_BLOCKED', '⛔ Boutik Bloke',
            "Boutik « {$s['store_name']} » bloke. Rezon: $reason", $s['user_id'], $sid);
        header("Location: application.php?tab=approved&flash=blocked"); exit;
    }

    if ($action === 'unblock_seller' && $sid) {
        $db->prepare("UPDATE sellers SET status='APPROVED', block_reason=NULL, blocked_at=NULL WHERE id=?")->execute([$sid]);
        $db->prepare("UPDATE products SET is_active=1 WHERE seller_id=?")->execute([$sid]);
        $s = $db->prepare("SELECT user_id, store_name FROM sellers WHERE id=?");
        $s->execute([$sid]); $s = $s->fetch();
        if ($s) sendNotification('SELLER_UNBLOCKED', '✅ Boutik Debloke',
            "Boutik « {$s['store_name']} » aktif ankò!", $s['user_id'], $sid);
        header("Location: application.php?tab=blocked&flash=unblocked"); exit;
    }

    header("Location: application.php"); exit;
}

// ─── LOAD DATA ─────────────────────────────────────────────────
$activeTab = $_GET['tab'] ?? 'pending';
$flash     = $_GET['flash'] ?? '';

$baseQuery = "SELECT s.*, u.name AS u_name, u.email AS u_email,
                     u.telephone AS u_phone, u.prenom AS u_prenom,
                     u.is_banned AS u_banned
              FROM sellers s
              JOIN users u ON s.user_id = u.id";

$pending  = $db->query("$baseQuery WHERE s.status='PENDING'  ORDER BY s.id DESC")->fetchAll();
$approved = $db->query("$baseQuery WHERE s.status='APPROVED' ORDER BY s.id DESC")->fetchAll();
$rejected = $db->query("$baseQuery WHERE s.status='REJECTED' ORDER BY s.id DESC")->fetchAll();
$blocked  = $db->query("$baseQuery WHERE s.status='BLOCKED'  ORDER BY s.id DESC")->fetchAll();

// Dokiman idantite pa vandè
$allDocs = [];
try {
    $allDocs = $db->query("SELECT * FROM seller_documents ORDER BY submitted_at DESC")->fetchAll();
} catch(\Exception $e){}
$docsBySeller = [];
foreach ($allDocs as $d) {
    $docsBySeller[$d['seller_id']][] = $d;
}

$DOC_LABELS = [
    'LICENCE'        => '🪪 Lisans',
    'CARTE_IDENTITE' => '🪪 Kat Idantite (CIN)',
    'PASSEPORT'      => '📘 Passepo',
];

$DELIVERY_ZONES = [
    'port_au_prince' => '🏙️ Pòtoprens',
    'petion_ville'   => '🌆 Petyonvil',
    'delmas'         => '🏘️ Delmas',
    'tabarre'        => '🏘️ Tabare',
    'croix_des_bossales' => '🏪 Kwadèbosal',
    'cite_soleil'    => '🏘️ Site Solèy',
    'carrefour'      => '🏘️ Kafou',
    'gressier'       => '🏖️ Grésye',
    'leogane'        => '🏙️ Léogân',
    'jacmel'         => '🏖️ Jakmèl',
    'les_cayes'      => '🏙️ Okay',
    'cap_haitien'    => '🏙️ Okap',
    'gonaives'       => '🏙️ Gonayiv',
    'national'       => '🌍 Tout Peyi',
];

$CATEGORIES = [
    'rad'        => '👗 Rad & Modo',
    'elektwonik' => '📱 Elektwonik',
    'manje'      => '🍽️ Manje & Bwason',
    'sante'      => '💊 Sante',
    'beaute'     => '💄 Bote',
    'kay'        => '🏠 Kay & Dekorasyon',
    'auto'       => '🚗 Otomobil',
    'sport'      => '⚽ Espò',
    'jwet'       => '🎮 Jwèt',
    'liv'        => '📚 Edikasyon',
    'agrikilti'  => '🌱 Agrikilti',
    'bijou'      => '💍 Bijou',
    'materyo'    => '🔨 Materyèl',
    'animaux'    => '🐾 Bèt',
    'lòt'        => '📦 Lòt',
];

$flashMsgs = [
    'approved'  => ['t'=>'s','m'=>'✅ Vandè apwouve avèk siksè — notifye!'],
    'rejected'  => ['t'=>'e','m'=>'❌ Dossier rejte — vandè notifye.'],
    'blocked'   => ['t'=>'e','m'=>'⛔ Boutik bloke — pwodui yo kache.'],
    'unblocked' => ['t'=>'s','m'=>'✅ Boutik debloke — vandè notifye!'],
];

function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
function val($arr, $key): string { return esc((string)($arr[$key] ?? '')); }
function H(float $n): string { return 'HTG '.number_format($n,0,'.',','); }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>📂 Dossier Vandè — Admin HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;600;700;800;900&family=Nunito:wght@400;600;700;800&family=JetBrains+Mono:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root {
  --bg:    #0d1117;
  --s1:    #161b22;
  --s2:    #1c2333;
  --b1:    rgba(255,255,255,.08);
  --b2:    rgba(255,255,255,.12);
  --tx:    #e6edf3;
  --tx2:   #8b949e;
  --tx3:   #6e7681;
  --blue:  #4361ee;
  --green: #06d6a0;
  --gold:  #ffd166;
  --gold2: #e09000;
  --red:   #ef476f;
  --red2:  #f87171;
  --sw:    240px;
  --r:     14px;
  --rs:    10px;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh;display:flex}

/* ── SIDEBAR ── */
.sb{width:var(--sw);background:linear-gradient(180deg,#0d1117 0%,#0a0f1a 100%);
  border-right:1px solid var(--b1);height:100vh;position:fixed;top:0;left:0;
  display:flex;flex-direction:column;overflow-y:auto;z-index:100}
.sb-logo{padding:18px 16px 14px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px}
.sb-logo-img{width:38px;height:38px;border-radius:10px}
.sb-logo-text{font-family:'Barlow',sans-serif;font-size:14px;font-weight:900;color:#fff}
.sb-logo-sub{font-size:8px;color:var(--tx3);letter-spacing:2px;text-transform:uppercase;margin-top:1px}
.sb-nav{flex:1;padding:10px 8px}
.sec{font-size:8.5px;font-weight:800;text-transform:uppercase;letter-spacing:1.8px;
  color:var(--tx3);padding:14px 8px 6px}
.ni{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;
  cursor:pointer;border:none;background:transparent;color:var(--tx2);width:100%;
  text-align:left;font-family:'Nunito',sans-serif;font-size:12.5px;font-weight:700;
  transition:all .2s;position:relative;text-decoration:none;margin-bottom:2px}
.ni:hover{background:rgba(255,255,255,.06);color:var(--tx)}
.ni.active{background:linear-gradient(90deg,rgba(67,97,238,.18),rgba(67,97,238,.06));
  color:var(--blue);border-left:3px solid var(--blue)}
.ni-i{font-size:16px;width:22px;text-align:center;flex-shrink:0}
.nb{min-width:18px;height:18px;padding:0 5px;border-radius:99px;font-size:9px;
  font-weight:800;display:flex;align-items:center;justify-content:center;
  margin-left:auto;font-family:'JetBrains Mono',monospace}
.nb-r{background:rgba(239,71,111,.2);color:var(--red)}
.sb-ft{padding:12px;border-top:1px solid var(--b1)}
.ac{display:flex;align-items:center;gap:9px;padding:9px 11px;
  background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.1);
  border-radius:11px;margin-bottom:8px}
.ac-av{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#4361ee,#7209b7);
  display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0}
.ac-n{font-size:12px;font-weight:700;color:#fff}
.ac-r{font-size:9px;color:#4cc9f0;font-family:'JetBrains Mono',monospace;text-transform:uppercase;letter-spacing:1px}
.odot{width:8px;height:8px;border-radius:50%;background:var(--green);box-shadow:0 0 8px var(--green);flex-shrink:0}
.btn-out{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;
  padding:8px;background:rgba(239,71,111,.1);border:1px solid rgba(239,71,111,.25);
  color:#ff6b6b;border-radius:9px;cursor:pointer;font-size:12px;font-weight:700;
  font-family:'Nunito',sans-serif;transition:all .2s;text-decoration:none}
.btn-out:hover{background:rgba(239,71,111,.25);color:#fff}

/* ── MAIN ── */
.main{flex:1;margin-left:var(--sw);min-height:100vh;display:flex;flex-direction:column}
.topbar{height:62px;background:rgba(255,255,255,.9);backdrop-filter:blur(20px);
  border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:11px;
  padding:0 24px;position:sticky;top:0;z-index:50;box-shadow:0 2px 16px rgba(67,97,238,.06)}
.p-ico{font-size:19px}.p-ttl{font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;
  color:#1a1c2e;letter-spacing:-.3px}
.tb-r{margin-left:auto;display:flex;align-items:center;gap:7px}
.tb-btn{display:flex;align-items:center;gap:5px;background:#f8f9fc;border:1.5px solid #e2e8f0;
  color:#4a4c6a;padding:6px 12px;border-radius:9px;cursor:pointer;font-size:11.5px;font-weight:700;
  font-family:'Nunito',sans-serif;transition:all .2s;text-decoration:none}
.tb-btn:hover{border-color:var(--blue);color:var(--blue)}

/* ── CONTENT ── */
.content{padding:24px;flex:1}
.page-header{margin-bottom:22px}
.page-title{font-family:'Barlow',sans-serif;font-size:24px;font-weight:900;color:var(--tx);margin-bottom:4px}
.page-title span{color:var(--gold)}
.page-sub{font-size:12.5px;color:var(--tx3)}

/* ── FLASH ── */
.flash{border-radius:10px;padding:12px 18px;margin-bottom:18px;font-weight:600;
  font-size:13px;display:flex;align-items:center;gap:9px;border:1px solid}
.flash-s{background:rgba(6,214,160,.08);color:var(--green);border-color:rgba(6,214,160,.2)}
.flash-e{background:rgba(239,71,111,.08);color:var(--red);border-color:rgba(239,71,111,.2)}

/* ── TABS ── */
.tabs{display:flex;gap:4px;background:rgba(255,255,255,.04);border-radius:12px;
  padding:5px;margin-bottom:24px;border:1px solid var(--b1);flex-wrap:wrap}
.tab{padding:10px 18px;border-radius:8px;font-size:13px;font-weight:700;color:var(--tx3);
  cursor:pointer;transition:all .2s;text-decoration:none;display:inline-flex;align-items:center;gap:7px}
.tab:hover{color:var(--tx);background:rgba(255,255,255,.05)}
.tab.active{background:linear-gradient(135deg,#1e3a5f,#0f2340);color:#fff;box-shadow:0 2px 12px rgba(0,0,0,.3)}
.cnt{border-radius:999px;padding:2px 8px;font-size:11px;font-weight:800}
.cnt-y{background:rgba(255,183,3,.2);color:var(--gold)}
.cnt-g{background:rgba(6,214,160,.2);color:var(--green)}
.cnt-r{background:rgba(239,71,111,.2);color:var(--red)}
.cnt-z{background:rgba(138,155,181,.15);color:var(--tx3)}

/* ── CARDS ── */
.dossier-grid{display:flex;flex-direction:column;gap:16px}
.dcard{background:var(--s1);border:1.5px solid var(--b1);border-radius:16px;overflow:hidden;transition:border-color .2s}
.dcard:hover{border-color:rgba(201,168,76,.25)}
.dcard.c-pending {border-left:4px solid #fbbf24}
.dcard.c-approved{border-left:4px solid var(--green)}
.dcard.c-rejected{border-left:4px solid var(--red)}
.dcard.c-blocked {border-left:4px solid var(--tx3)}

/* Card header */
.dh{padding:18px 22px;display:flex;align-items:flex-start;justify-content:space-between;
  gap:14px;flex-wrap:wrap;cursor:pointer;transition:background .15s}
.dh:hover{background:rgba(255,255,255,.02)}
.dav{width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#1e3a5f,#3b82f6);
  display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:800;color:#fff;flex-shrink:0}
.di{flex:1;min-width:0}
.di-name{font-size:15px;font-weight:800;color:var(--tx);margin-bottom:3px}
.di-meta{font-size:12px;color:var(--tx3);display:flex;gap:14px;flex-wrap:wrap;align-items:center}
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:50px;font-size:11px;font-weight:700}
.badge-pending {background:rgba(251,191,36,.15);color:#fbbf24;border:1px solid rgba(251,191,36,.3)}
.badge-approved{background:rgba(6,214,160,.15);color:var(--green);border:1px solid rgba(6,214,160,.3)}
.badge-rejected{background:rgba(239,71,111,.15);color:var(--red);border:1px solid rgba(239,71,111,.3)}
.badge-blocked {background:rgba(138,155,181,.15);color:var(--tx3);border:1px solid rgba(138,155,181,.3)}
.da{display:flex;gap:7px;align-items:flex-start;flex-wrap:wrap}

/* Card body */
.db{display:none;padding:0 22px 22px}
.db.open{display:block;animation:dbIn .2s ease}
@keyframes dbIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}

/* Sections */
.sec-title{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;
  color:var(--tx3);margin-bottom:12px;display:flex;align-items:center;gap:8px;padding-top:18px}
.sec-title::after{content:'';flex:1;height:1px;background:var(--b1)}
.sec-divider{height:1px;background:var(--b1);margin:16px 0}

/* Info grid */
.ig{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px}
.ii{background:var(--s2);border:1px solid var(--b1);border-radius:10px;padding:11px 14px}
.il{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.8px;color:var(--tx3);margin-bottom:4px}
.iv{font-size:13px;color:var(--tx);font-weight:600;word-break:break-word}
.iv a{color:#60a5fa;text-decoration:none}
.iv a:hover{text-decoration:underline}
.iv.mono{font-family:'JetBrains Mono',monospace;font-size:12px}
.iv.gold{color:var(--gold);font-family:'JetBrains Mono',monospace;font-weight:700}
.ii.full{grid-column:1/-1}
.ii.warn{background:rgba(239,71,111,.06);border-color:rgba(239,71,111,.2)}
.ii.info{background:rgba(6,214,160,.06);border-color:rgba(6,214,160,.2)}

/* Media */
.media-row{display:flex;gap:14px;flex-wrap:wrap;align-items:flex-start}
.mbox{border-radius:12px;overflow:hidden;border:1.5px solid var(--b1);background:var(--bg);position:relative;cursor:pointer}
.mbox img{display:block;transition:transform .2s}
.mbox img:hover{transform:scale(1.03)}
.mbox-doc{width:180px;height:140px}
.mbox-doc img{width:100%;height:100%;object-fit:cover}
.mbox-selfie{width:110px;height:130px}
.mbox-selfie img{width:100%;height:100%;object-fit:cover}
.mbox-pay{width:140px;height:105px}
.mbox-pay img{width:100%;height:100%;object-fit:cover}
.mbox-vid{width:300px}
.mbox-vid video{width:100%;display:block}
.mlabel{font-size:10px;font-weight:700;color:#8a9bb5;padding:5px 9px;
  background:rgba(0,0,0,.55);position:absolute;bottom:0;left:0;right:0;text-align:center}
.no-media{font-size:12px;color:var(--tx3);padding:14px;background:var(--s2);
  border-radius:9px;border:1px solid var(--b1)}

/* Pills */
.pill{display:inline-flex;align-items:center;padding:3px 9px;border-radius:20px;
  font-size:11px;font-weight:700;margin:2px}
.pill-z{background:rgba(138,155,181,.1);color:var(--tx3);border:1px solid rgba(138,155,181,.2)}
.pill-b{background:rgba(67,97,238,.12);color:#93c5fd;border:1px solid rgba(67,97,238,.2)}
.pill-g{background:rgba(6,214,160,.1);color:var(--green);border:1px solid rgba(6,214,160,.2)}

/* Buttons */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:9px;
  font-size:12.5px;font-weight:700;cursor:pointer;border:none;font-family:'Nunito',sans-serif;
  transition:all .2s;text-decoration:none;white-space:nowrap}
.btn-approve{background:linear-gradient(135deg,var(--green),#028a5b);color:#fff;box-shadow:0 4px 12px rgba(6,214,160,.3)}
.btn-approve:hover{opacity:.88;transform:translateY(-1px)}
.btn-reject{background:rgba(239,71,111,.1);color:var(--red);border:1px solid rgba(239,71,111,.3)}
.btn-reject:hover{background:rgba(239,71,111,.25)}
.btn-block{background:rgba(138,155,181,.1);color:var(--tx2);border:1px solid rgba(138,155,181,.25)}
.btn-block:hover{background:rgba(138,155,181,.2);color:var(--tx)}
.btn-unblock{background:rgba(6,214,160,.1);color:var(--green);border:1px solid rgba(6,214,160,.25)}
.btn-unblock:hover{background:rgba(6,214,160,.2)}
.btn-detail{background:var(--s2);color:var(--tx2);border:1px solid var(--b1)}
.btn-detail:hover{border-color:var(--blue);color:var(--blue)}
.btn-sm{padding:6px 12px;font-size:11.5px}
.btn-xs{padding:4px 9px;font-size:11px}

/* Reject/block zone */
.rzone{background:rgba(239,71,111,.04);border:1px solid rgba(239,71,111,.18);
  border-radius:10px;padding:14px 22px;display:none}
.rzone.open{display:block}
.bzone{background:rgba(138,155,181,.04);border:1px solid rgba(138,155,181,.2);
  border-radius:10px;padding:14px 22px;display:none}
.bzone.open{display:block}
.rzone textarea,.bzone textarea{width:100%;background:rgba(0,0,0,.3);border:1px solid var(--b2);
  border-radius:8px;color:var(--tx);padding:10px 12px;font-size:13px;resize:vertical;
  min-height:80px;font-family:'Nunito',sans-serif;outline:none;margin-top:8px}
.rzone textarea:focus{border-color:var(--red)}
.bzone textarea:focus{border-color:var(--tx3)}

/* Action bar */
.action-bar{display:flex;gap:9px;padding-top:16px;border-top:1px solid var(--b1);flex-wrap:wrap;margin-top:8px}

/* Empty state */
.empty{text-align:center;padding:60px 20px;color:var(--tx3)}
.empty-ico{font-size:3rem;margin-bottom:14px;display:block}
.empty p{font-size:14px}

/* Lightbox */
.lb{display:none;position:fixed;inset:0;background:rgba(0,0,0,.94);z-index:9999;
  align-items:center;justify-content:center;flex-direction:column;gap:12px}
.lb.open{display:flex}
.lb-img{max-width:90vw;max-height:85vh;object-fit:contain;border-radius:10px}
.lb-close{position:fixed;top:18px;right:20px;background:rgba(255,255,255,.12);border:none;
  color:#fff;border-radius:50%;width:42px;height:42px;font-size:18px;cursor:pointer;
  display:flex;align-items:center;justify-content:center;transition:background .2s}
.lb-close:hover{background:rgba(255,255,255,.22)}
.lb-caption{color:rgba(255,255,255,.6);font-size:12px}

/* Chevron */
.chev{color:var(--tx3);transition:transform .3s;font-size:14px;margin-top:4px}

/* Toast */
#toast{position:fixed;bottom:22px;right:22px;background:#1e293b;color:#fff;
  padding:11px 18px;border-radius:11px;font-size:13px;font-weight:700;
  display:flex;align-items:center;gap:8px;box-shadow:0 8px 24px rgba(0,0,0,.4);
  z-index:9999;opacity:0;transform:translateY(10px);transition:all .3s}
#toast.show{opacity:1;transform:translateY(0)}

@media(max-width:900px){
  .sb{transform:translateX(-100%);transition:transform .3s}
  .sb.open{transform:translateX(0)}
  .main{margin-left:0}
  .mbox-doc{width:140px;height:110px}
  .ig{grid-template-columns:1fr 1fr}
}
@media(max-width:640px){
  .ig{grid-template-columns:1fr}
  .mbox-vid{width:100%}
}
</style>
</head>
<body>

<!-- LIGHTBOX -->
<div class="lb" id="lb" onclick="if(event.target===this)closeLb()">
  <button class="lb-close" onclick="closeLb()"><i class="fa fa-times"></i></button>
  <img class="lb-img" id="lb-img" src="" alt="">
  <div class="lb-caption" id="lb-cap"></div>
</div>

<!-- SIDEBAR -->
<aside class="sb" id="sb">
  <div class="sb-logo">
    <div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#4361ee,#7209b7);display:flex;align-items:center;justify-content:center;font-size:18px">🏬</div>
    <div>
      <div class="sb-logo-text">HorizonStore</div>
      <div class="sb-logo-sub">Centre de Contrôle</div>
    </div>
  </div>
  <nav class="sb-nav">
    <div class="sec">Vue d'Ensemble</div>
    <a href="index.php" class="ni"><span class="ni-i">📊</span><span>Tableau de bord</span></a>
    <div class="sec">Gestion</div>
    <a href="index.php?panel=users" class="ni"><span class="ni-i">👥</span><span>Utilisateurs</span></a>
    <a href="index.php?panel=sellers" class="ni"><span class="ni-i">🏪</span><span>Vendeurs</span></a>
    <a href="application.php" class="ni active"><span class="ni-i">📂</span><span>Dossier Vandè</span>
      <?php if(count($pending)>0):?><span class="nb nb-r"><?=count($pending)?></span><?php endif;?>
    </a>
    <a href="index.php?panel=products" class="ni"><span class="ni-i">🛒</span><span>Produits</span></a>
    <a href="index.php?panel=gestion" class="ni"><span class="ni-i">📦</span><span>Gestion Kòmand</span></a>
    <a href="index.php?panel=stock" class="ni"><span class="ni-i">📉</span><span>Alèt Stock</span></a>
    <div class="sec">Finansye</div>
    <a href="index.php?panel=withdrawals" class="ni"><span class="ni-i">💰</span><span>Retraits</span></a>
    <a href="index.php?panel=shipping" class="ni"><span class="ni-i">🚚</span><span>Livrezon</span></a>
    <div class="sec">Paramètres</div>
    <a href="index.php?panel=logs" class="ni"><span class="ni-i">📋</span><span>Journaux</span></a>
  </nav>
  <div class="sb-ft">
    <div class="ac">
      <div class="ac-av"><?=esc($adminInitials)?></div>
      <div style="flex:1;min-width:0">
        <div class="ac-n"><?=esc($adminName)?></div>
        <div class="ac-r">Super Admin</div>
      </div>
      <div class="odot"></div>
    </div>
    <a href="../logout.php" class="btn-out">⏻ Déconnecter</a>
  </div>
</aside>

<!-- MAIN -->
<div class="main">
  <!-- Topbar -->
  <div class="topbar">
    <span class="p-ico">📂</span>
    <span class="p-ttl">Dossier Vandè — Enskripsyon</span>
    <div class="tb-r">
      <a href="index.php" class="tb-btn"><i class="fa fa-arrow-left"></i> Dashboard</a>
    </div>
  </div>

  <div class="content">
    <div class="page-header">
      <div class="page-title">📂 Dossier <span>Vandè</span></div>
      <div class="page-sub">Revize tout dokiman ak enfòmasyon formulè enskripsyon vandè yo</div>
    </div>

    <!-- Flash -->
    <?php if($flash && isset($flashMsgs[$flash])): $fm=$flashMsgs[$flash]; ?>
    <div class="flash flash-<?=$fm['t']?>"><i class="fa fa-<?=$fm['t']==='s'?'check-circle':'exclamation-circle'?>"></i> <?=esc($fm['m'])?></div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="tabs">
      <a href="?tab=pending"  class="tab <?=$activeTab==='pending' ?'active':''?>">⏳ Pandan <span class="cnt cnt-y"><?=count($pending)?></span></a>
      <a href="?tab=approved" class="tab <?=$activeTab==='approved'?'active':''?>">✅ Apwouve <span class="cnt cnt-g"><?=count($approved)?></span></a>
      <a href="?tab=rejected" class="tab <?=$activeTab==='rejected'?'active':''?>">❌ Rejte <span class="cnt cnt-r"><?=count($rejected)?></span></a>
      <a href="?tab=blocked"  class="tab <?=$activeTab==='blocked' ?'active':''?>">⛔ Bloke <span class="cnt cnt-z"><?=count($blocked)?></span></a>
    </div>

    <?php
    $tabMap = ['pending'=>$pending,'approved'=>$approved,'rejected'=>$rejected,'blocked'=>$blocked];
    $sellers = $tabMap[$activeTab] ?? $pending;
    $cc = ['pending'=>'c-pending','approved'=>'c-approved','rejected'=>'c-rejected','blocked'=>'c-blocked'];
    $bc = ['pending'=>'badge-pending','approved'=>'badge-approved','rejected'=>'badge-rejected','blocked'=>'badge-blocked'];
    $sl = ['PENDING'=>'⏳ Pandan','APPROVED'=>'✅ Apwouve','REJECTED'=>'❌ Rejte','BLOCKED'=>'⛔ Bloke'];
    ?>

    <?php if(empty($sellers)): ?>
    <div class="empty">
      <span class="empty-ico">📁</span>
      <p>Pa gen dossier nan kategori sa a pou kounye a.</p>
    </div>
    <?php else: ?>
    <div class="dossier-grid">
    <?php foreach($sellers as $i => $s):
      $docs     = $docsBySeller[$s['id']] ?? [];
      $bodyId   = 'body-'.$s['id'];
      $rejId    = 'rej-'.$s['id'];
      $blkId    = 'blk-'.$s['id'];
      $initials = strtoupper(substr($s['store_name'],0,2));
      $fullName = trim(($s['u_prenom']??'').' '.($s['u_name']??''));
      $rawZones = $s['delivery_zones'] ?? null;
      $zones    = is_array($rawZones)
                    ? $rawZones
                    : (json_decode((string)$rawZones ?: '[]', true) ?: []);
      if(is_string($zones)) $zones = explode(',', $zones);
    ?>
    <div class="dcard <?=$cc[$activeTab]??''?>" id="card-<?=$s['id']?>">

      <!-- HEADER -->
      <div class="dh" onclick="toggleCard('<?=$s['id']?>')">
        <div class="dav"><?=esc($initials)?></div>
        <div class="di">
          <div class="di-name"><?=esc($s['store_name'])?></div>
          <div class="di-meta">
            <span><i class="fa fa-user" style="font-size:10px"></i> <?=esc(trim($fullName))?></span>
            <span><i class="fa fa-envelope" style="font-size:10px"></i> <?=esc($s['u_email']??'')?></span>
            <?php if($s['contact_phone']??$s['u_phone']): ?>
            <span><i class="fa fa-phone" style="font-size:10px"></i> <?=esc($s['contact_phone']??$s['u_phone']??'')?></span>
            <?php endif; ?>
            <span><i class="fa fa-calendar" style="font-size:10px"></i> <?=date('d/m/Y H:i',strtotime($s['created_at']))?></span>
          </div>
          <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
            <span class="badge <?=$bc[$activeTab]??'badge-pending'?>"><?=$sl[$s['status']]??$s['status']?></span>
            <?php if(!empty($docs)): ?>
              <span class="badge" style="background:rgba(99,102,241,.12);color:#818cf8;border:1px solid rgba(99,102,241,.2)"><i class="fa fa-id-card"></i> <?=$DOC_LABELS[$docs[0]['doc_type']??'']??'Dokiman'?></span>
            <?php endif; ?>
            <?php if($s['business_video']??null): ?>
              <span class="badge" style="background:rgba(6,214,160,.1);color:var(--green);border:1px solid rgba(6,214,160,.2)"><i class="fa fa-video"></i> Video</span>
            <?php endif; ?>
            <?php if($s['registration_fee_screenshot']??null): ?>
              <span class="badge" style="background:rgba(255,183,3,.1);color:var(--gold);border:1px solid rgba(255,183,3,.2)"><i class="fa fa-receipt"></i> Pèman</span>
            <?php endif; ?>
            <?php if($s['nif_number']??null): ?>
              <span class="badge" style="background:rgba(59,130,246,.1);color:#93c5fd;border:1px solid rgba(59,130,246,.2)"><i class="fa fa-building"></i> NIF</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="da">
          <?php if($activeTab==='pending'): ?>
            <button class="btn btn-approve btn-sm" onclick="event.stopPropagation();okApprove('<?=$s['id']?>','<?=esc($s['store_name'])?>')"><i class="fa fa-check"></i> Apwouve</button>
            <button class="btn btn-reject btn-sm"  onclick="event.stopPropagation();toggleRej('<?=$s['id']?>')"><i class="fa fa-times"></i> Rejte</button>
          <?php elseif($activeTab==='approved'): ?>
            <a href="seller_detail.php?seller_id=<?=$s['id']?>" class="btn btn-detail btn-sm" onclick="event.stopPropagation()"><i class="fa fa-eye"></i> Detay</a>
            <button class="btn btn-block btn-sm" onclick="event.stopPropagation();toggleBlk('<?=$s['id']?>')"><i class="fa fa-ban"></i> Bloke</button>
          <?php elseif($activeTab==='blocked'): ?>
            <form method="post" onclick="event.stopPropagation()">
              <input type="hidden" name="action" value="unblock_seller">
              <input type="hidden" name="seller_id" value="<?=$s['id']?>">
              <button type="submit" class="btn btn-unblock btn-sm"><i class="fa fa-unlock"></i> Debloke</button>
            </form>
          <?php endif; ?>
          <i class="fa fa-chevron-down chev" id="chev-<?=$s['id']?>"></i>
        </div>
      </div>

      <!-- REJECT FORM -->
      <div class="rzone" id="<?=$rejId?>">
        <form method="post">
          <input type="hidden" name="action" value="reject_seller">
          <input type="hidden" name="seller_id" value="<?=$s['id']?>">
          <div style="font-size:12px;font-weight:700;color:var(--red)"><i class="fa fa-exclamation-circle"></i> Ekri rezon rejè a (vandè ap resevwa li)</div>
          <textarea name="reason" placeholder="Eksplike rezon an..." required></textarea>
          <div style="display:flex;gap:8px;margin-top:10px">
            <button type="submit" class="btn btn-reject btn-sm"><i class="fa fa-times-circle"></i> Konfime Rejè</button>
            <button type="button" onclick="toggleRej('<?=$s['id']?>')" class="btn btn-detail btn-sm">Anile</button>
          </div>
        </form>
      </div>

      <!-- BLOCK FORM -->
      <div class="bzone" id="<?=$blkId?>">
        <form method="post">
          <input type="hidden" name="action" value="block_seller">
          <input type="hidden" name="seller_id" value="<?=$s['id']?>">
          <div style="font-size:12px;font-weight:700;color:var(--tx2)"><i class="fa fa-ban"></i> Rezon blokaj la</div>
          <textarea name="reason" placeholder="Rezon blokaj la..." required></textarea>
          <div style="display:flex;gap:8px;margin-top:10px">
            <button type="submit" class="btn btn-block btn-sm"><i class="fa fa-ban"></i> Konfime Blokaj</button>
            <button type="button" onclick="toggleBlk('<?=$s['id']?>')" class="btn btn-detail btn-sm">Anile</button>
          </div>
        </form>
      </div>

      <!-- APPROVE FORM (hidden) -->
      <form method="post" id="approve-form-<?=$s['id']?>" style="display:none">
        <input type="hidden" name="action" value="approve_seller">
        <input type="hidden" name="seller_id" value="<?=$s['id']?>">
      </form>

      <!-- BODY -->
      <div class="db <?=$i===0&&$activeTab==='pending'?'open':''?>" id="<?=$bodyId?>">

        <!-- 1. INFO BOUTIK -->
        <div class="sec-title"><i class="fa fa-store"></i> Enfòmasyon Boutik</div>
        <div class="ig">
          <div class="ii">
            <div class="il">Non Boutik</div>
            <div class="iv"><?=esc($s['store_name'])?></div>
          </div>
          <div class="ii">
            <div class="il">Non Konplè</div>
            <div class="iv"><?=esc(trim($fullName))?></div>
          </div>
          <div class="ii">
            <div class="il">Imèl Kont</div>
            <div class="iv"><a href="mailto:<?=esc($s['u_email']??'')?>"><?=esc($s['u_email']??'')?></a></div>
          </div>
          <?php if(($s['contact_email']??null) && $s['contact_email']!==$s['u_email']): ?>
          <div class="ii">
            <div class="il">Imèl Boutik</div>
            <div class="iv"><a href="mailto:<?=esc($s['contact_email'])?>"><?=esc($s['contact_email'])?></a></div>
          </div>
          <?php endif; ?>
          <?php if($s['contact_phone']??$s['u_phone']??null): ?>
          <div class="ii">
            <div class="il">Telefòn Prensipal</div>
            <div class="iv mono"><?=esc($s['contact_phone']??$s['u_phone']??'')?></div>
          </div>
          <?php endif; ?>
          <?php if($s['phone_whatsapp']??null): ?>
          <div class="ii">
            <div class="il"><i class="fab fa-whatsapp" style="color:#25d366"></i> WhatsApp</div>
            <div class="iv mono"><?=esc($s['phone_whatsapp'])?></div>
          </div>
          <?php endif; ?>
          <?php if($s['address_city']??null): ?>
          <div class="ii">
            <div class="il"><i class="fa fa-map-marker-alt"></i> Vil</div>
            <div class="iv"><?=esc($s['address_city'])?><?=$s['address_area']?' — '.esc($s['address_area']):''?></div>
          </div>
          <?php endif; ?>
          <?php if($s['work_hours']??null): ?>
          <div class="ii">
            <div class="il"><i class="fa fa-clock"></i> Orè Travay</div>
            <div class="iv"><?=esc($s['work_hours'])?></div>
          </div>
          <?php endif; ?>
          <div class="ii">
            <div class="il"><i class="fa fa-calendar-plus"></i> Dat Enskripsyon</div>
            <div class="iv"><?=date('d/m/Y \a H:i',strtotime($s['created_at']))?></div>
          </div>
          <?php if($s['product_category']??null): ?>
          <div class="ii">
            <div class="il"><i class="fa fa-tag"></i> Kategori Pwodui</div>
            <div class="iv"><?=esc($CATEGORIES[$s['product_category']] ?? $s['product_category'])?></div>
          </div>
          <?php endif; ?>
          <?php if($s['description']??null): ?>
          <div class="ii full">
            <div class="il">Deskripsyon Boutik</div>
            <div class="iv" style="color:var(--tx2);font-size:12.5px"><?=nl2br(esc($s['description']))?></div>
          </div>
          <?php endif; ?>
          <?php if($s['rejection_reason']??null): ?>
          <div class="ii full warn">
            <div class="il" style="color:var(--red)">Dènye Rezon Rejè</div>
            <div class="iv" style="color:var(--red2)"><?=esc($s['rejection_reason'])?></div>
          </div>
          <?php endif; ?>
          <?php if($s['block_reason']??null): ?>
          <div class="ii full" style="background:rgba(138,155,181,.06);border-color:rgba(138,155,181,.25)">
            <div class="il" style="color:var(--tx3)">Rezon Blokaj</div>
            <div class="iv" style="color:var(--tx2)"><?=esc($s['block_reason'])?></div>
          </div>
          <?php endif; ?>
        </div>

        <!-- 2. REZO SOSYAL -->
        <?php if(($s['social_facebook']??null)||($s['social_instagram']??null)): ?>
        <div class="sec-title"><i class="fa fa-share-alt"></i> Rezo Sosyal</div>
        <div class="ig">
          <?php if($s['social_facebook']??null): ?>
          <div class="ii">
            <div class="il"><i class="fab fa-facebook" style="color:#1877f2"></i> Facebook</div>
            <div class="iv"><a href="<?=esc($s['social_facebook'])?>" target="_blank"><?=esc($s['social_facebook'])?></a></div>
          </div>
          <?php endif; ?>
          <?php if($s['social_instagram']??null): ?>
          <div class="ii">
            <div class="il"><i class="fab fa-instagram" style="color:#e1306c"></i> Instagram</div>
            <div class="iv"><a href="<?=esc($s['social_instagram'])?>" target="_blank"><?=esc($s['social_instagram'])?></a></div>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- 3. PÈMAN & NIF -->
        <div class="sec-title"><i class="fa fa-money-bill-wave"></i> Pèman Enskripsyon & Idantifikasyon</div>
        <div class="ig">
          <?php if($s['nif_number']??null): ?>
          <div class="ii info">
            <div class="il"><i class="fa fa-building"></i> Nimewo NIF</div>
            <div class="iv gold"><?=esc($s['nif_number'])?></div>
          </div>
          <?php endif; ?>
          <?php if($s['transaction_id']??null): ?>
          <div class="ii info">
            <div class="il"><i class="fa fa-hashtag"></i> ID Tranzaksyon Pèman</div>
            <div class="iv gold"><?=esc($s['transaction_id'])?></div>
          </div>
          <?php endif; ?>
          <?php if(isset($s['has_patent'])): ?>
          <div class="ii">
            <div class="il"><i class="fa fa-certificate"></i> Gen Patant?</div>
            <div class="iv"><?=$s['has_patent']?'✅ Wi, gen patant':'❌ Pa gen patant'?></div>
          </div>
          <?php endif; ?>
          <?php
            $payMethods = [];
            if($s['phone_natcash']??null) $payMethods[] = ['📱 NatCash', $s['phone_natcash']];
            if($s['phone_moncash']??null) $payMethods[] = ['📲 MonCash', $s['phone_moncash']];
            if($s['seller_pay_natcash']??null) $payMethods[] = ['📱 NatCash (Pay)', $s['seller_pay_natcash']];
            if($s['seller_pay_moncash']??null) $payMethods[] = ['📲 MonCash (Pay)', $s['seller_pay_moncash']];
          ?>
          <?php foreach($payMethods as [$pm,$pv]): ?>
          <div class="ii">
            <div class="il"><?=esc($pm)?></div>
            <div class="iv mono"><?=esc($pv)?></div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Screenshot pèman -->
        <?php if($s['registration_fee_screenshot']??null): ?>
        <div style="margin-top:12px">
          <div style="font-size:11px;font-weight:700;color:var(--tx3);margin-bottom:8px"><i class="fa fa-receipt"></i> Screenshot Pèman Enskripsyon</div>
          <div class="media-row">
            <div class="mbox mbox-pay" onclick="openLb('<?=esc($s['registration_fee_screenshot'])?>','Screenshot Pèman')">
              <img src="<?=esc($s['registration_fee_screenshot'])?>" alt="Pèman">
              <div class="mlabel">Pèman Enskripsyon</div>
            </div>
            <div>
              <a href="<?=esc($s['registration_fee_screenshot'])?>" target="_blank" class="btn btn-detail btn-xs"><i class="fa fa-external-link-alt"></i> Ouvri</a>
              <a href="<?=esc($s['registration_fee_screenshot'])?>" download class="btn btn-detail btn-xs" style="margin-top:6px;display:inline-flex"><i class="fa fa-download"></i> Download</a>
            </div>
          </div>
        </div>
        <?php else: ?>
        <div class="no-media" style="margin-top:12px"><i class="fa fa-exclamation-triangle" style="color:var(--gold)"></i> Pa gen screenshot pèman.</div>
        <?php endif; ?>

        <!-- 4. ZÒN LIVREZON & RETOU -->
        <?php if(!empty($zones)||($s['return_policy']??null)): ?>
        <div class="sec-title"><i class="fa fa-truck"></i> Livrezon & Politik Retou</div>
        <?php if(!empty($zones)): ?>
        <div style="margin-bottom:12px">
          <div class="il" style="margin-bottom:8px"><i class="fa fa-map-marker-alt"></i> Zòn Livrezon Vandè Ofri</div>
          <div>
            <?php foreach($zones as $z): $z=trim($z); if(!$z) continue; ?>
            <span class="pill pill-b"><?=esc($DELIVERY_ZONES[$z]??$z)?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
        <?php if($s['return_policy']??null): ?>
        <div class="ii">
          <div class="il"><i class="fa fa-undo"></i> Politik Retou</div>
          <div class="iv" style="font-size:12px;color:var(--tx2)"><?=nl2br(esc($s['return_policy']))?></div>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <!-- 5. VIDEO BIZNIS -->
        <?php if($s['business_video']??null): ?>
        <div class="sec-title"><i class="fa fa-video"></i> Video Prezantasyon Biznis</div>
        <div class="media-row">
          <div class="mbox mbox-vid">
            <video controls preload="metadata">
              <source src="<?=esc($s['business_video'])?>" type="video/mp4">
              <source src="<?=esc($s['business_video'])?>" type="video/webm">
              Navigatè ou pa sipòte video.
            </video>
          </div>
          <div style="display:flex;flex-direction:column;gap:8px">
            <div class="ii" style="min-width:160px">
              <div class="il">Fichye</div>
              <div class="iv" style="font-size:11px;color:var(--tx3);word-break:break-all"><?=basename(esc($s['business_video']))?></div>
            </div>
            <a href="<?=esc($s['business_video'])?>" target="_blank" class="btn btn-detail btn-xs"><i class="fa fa-external-link-alt"></i> Ouvri</a>
            <a href="<?=esc($s['business_video'])?>" download class="btn btn-detail btn-xs"><i class="fa fa-download"></i> Download</a>
          </div>
        </div>
        <?php endif; ?>

        <!-- 6. DOKIMAN IDANTITE -->
        <div class="sec-title"><i class="fa fa-id-card"></i> Dokiman Idantite</div>
        <?php if(!empty($docs)): ?>
        <div class="media-row">
          <?php foreach($docs as $doc): ?>
            <?php if($doc['doc_front']??$doc['file_url']??null):
              $docUrl = $doc['doc_front']??$doc['file_url'];
              $ext = strtolower(pathinfo($docUrl, PATHINFO_EXTENSION));
              $label = $DOC_LABELS[$doc['doc_type']??'']??($doc['doc_type']??'Dokiman');
            ?>
            <div>
              <div style="font-size:11px;font-weight:700;color:var(--tx3);margin-bottom:7px"><?=esc($label)?></div>
              <?php if($ext==='pdf'): ?>
              <div class="ii" style="width:180px">
                <div class="il">PDF Dokiman</div>
                <div class="iv">
                  <a href="<?=esc($docUrl)?>" target="_blank" style="display:flex;align-items:center;gap:6px">
                    <i class="fa fa-file-pdf" style="color:#ef4444;font-size:1.4rem"></i> Ouvri PDF
                  </a>
                </div>
              </div>
              <?php else: ?>
              <div class="mbox mbox-doc" onclick="openLb('<?=esc($docUrl)?>','<?=esc($label)?> — Devan')">
                <img src="<?=esc($docUrl)?>" alt="<?=esc($label)?>" onerror="this.parentNode.innerHTML='<div style=padding:20px;color:var(--tx3);font-size:11px>❌ Imaj unavailable</div>'">
                <div class="mlabel">Devan — <?=esc($label)?></div>
              </div>
              <?php endif; ?>
              <div style="margin-top:6px;display:flex;gap:5px">
                <?php if($ext!=='pdf'): ?>
                <button onclick="openLb('<?=esc($docUrl)?>','<?=esc($label)?>')" class="btn btn-detail btn-xs"><i class="fa fa-expand"></i> Agrandir</button>
                <?php endif; ?>
                <a href="<?=esc($docUrl)?>" target="_blank" class="btn btn-detail btn-xs"><i class="fa fa-external-link-alt"></i> Ouvri</a>
                <a href="<?=esc($docUrl)?>" download class="btn btn-detail btn-xs"><i class="fa fa-download"></i></a>
              </div>
            </div>
            <?php endif; ?>

            <?php if($doc['doc_back']??null): ?>
            <div>
              <div style="font-size:11px;font-weight:700;color:var(--tx3);margin-bottom:7px">Dèyè — <?=esc($DOC_LABELS[$doc['doc_type']??'']??'')?></div>
              <div class="mbox mbox-doc" onclick="openLb('<?=esc($doc['doc_back'])?>','Dèyè')">
                <img src="<?=esc($doc['doc_back'])?>" alt="dèyè">
                <div class="mlabel">Dèyè</div>
              </div>
              <div style="margin-top:6px;display:flex;gap:5px">
                <button onclick="openLb('<?=esc($doc['doc_back'])?>','Dèyè')" class="btn btn-detail btn-xs"><i class="fa fa-expand"></i> Agrandir</button>
                <a href="<?=esc($doc['doc_back'])?>" download class="btn btn-detail btn-xs"><i class="fa fa-download"></i></a>
              </div>
            </div>
            <?php endif; ?>
          <?php endforeach; ?>

          <!-- Selfie -->
          <?php
            $selfieUrl = $s['selfie_doc']??$s['selfie_url']??null;
            if(!$selfieUrl && !empty($docs)):
              foreach($docs as $d) if(($d['doc_type']??'')==='selfie') { $selfieUrl=$d['doc_front']??$d['file_url']??null; break; }
            endif;
          ?>
          <?php if($selfieUrl): ?>
          <div>
            <div style="font-size:11px;font-weight:700;color:var(--tx3);margin-bottom:7px">🤳 Selfie Verifikasyon</div>
            <div class="mbox mbox-selfie" onclick="openLb('<?=esc($selfieUrl)?>','Selfie')">
              <img src="<?=esc($selfieUrl)?>" alt="Selfie">
              <div class="mlabel">Selfie</div>
            </div>
            <div style="margin-top:6px;display:flex;gap:5px">
              <button onclick="openLb('<?=esc($selfieUrl)?>','Selfie')" class="btn btn-detail btn-xs"><i class="fa fa-expand"></i></button>
              <a href="<?=esc($selfieUrl)?>" download class="btn btn-detail btn-xs"><i class="fa fa-download"></i></a>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="no-media"><i class="fa fa-info-circle" style="color:#60a5fa"></i> Vandè a pa soumèt dokiman idantite yo.</div>
        <?php endif; ?>

        <!-- ACTION BAR -->
        <div class="action-bar">
          <?php if($activeTab==='pending'): ?>
          <button class="btn btn-approve" onclick="okApprove('<?=$s['id']?>','<?=esc($s['store_name'])?>')"><i class="fa fa-check-circle"></i> Apwouve Dossier Sa</button>
          <button class="btn btn-reject" onclick="toggleRej('<?=$s['id']?>')"><i class="fa fa-times-circle"></i> Rejte Dossier</button>
          <?php elseif($activeTab==='approved'): ?>
          <a href="seller_detail.php?seller_id=<?=$s['id']?>" class="btn btn-detail"><i class="fa fa-store"></i> Wè Pwodui & Kòmand</a>
          <button class="btn btn-block" onclick="toggleBlk('<?=$s['id']?>')"><i class="fa fa-ban"></i> Bloke Boutik Sa</button>
          <?php elseif($activeTab==='blocked'): ?>
          <form method="post" style="display:inline">
            <input type="hidden" name="action" value="unblock_seller">
            <input type="hidden" name="seller_id" value="<?=$s['id']?>">
            <button type="submit" class="btn btn-unblock"><i class="fa fa-unlock"></i> Debloke Boutik Sa</button>
          </form>
          <?php endif; ?>
        </div>

      </div><!-- /db -->
    </div><!-- /dcard -->
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div><!-- /content -->
</div><!-- /main -->

<div id="toast"><span id="tico">✅</span> <span id="tmsg">Message</span></div>

<script>
// ── Toggle card ──
function toggleCard(id) {
  const body = document.getElementById('body-'+id);
  const chev = document.getElementById('chev-'+id);
  const open = body.classList.toggle('open');
  chev.style.transform = open ? 'rotate(180deg)' : 'rotate(0deg)';
}

// ── Reject zone ──
function toggleRej(id) {
  const z = document.getElementById('rej-'+id);
  z.classList.toggle('open');
  if(z.classList.contains('open')){
    document.getElementById('body-'+id).classList.add('open');
    document.getElementById('chev-'+id).style.transform = 'rotate(180deg)';
    setTimeout(()=>z.querySelector('textarea').focus(),100);
  }
}

// ── Block zone ──
function toggleBlk(id){
  const z = document.getElementById('blk-'+id);
  z.classList.toggle('open');
  if(z.classList.contains('open')){
    document.getElementById('body-'+id).classList.add('open');
    document.getElementById('chev-'+id).style.transform = 'rotate(180deg)';
    setTimeout(()=>z.querySelector('textarea').focus(),100);
  }
}

// ── Approve confirm ──
function okApprove(id, name){
  if(confirm('Apwouve boutik « '+name+' » ?\n\nVandè a pral resevwa yon notifikasyon.')){
    document.getElementById('approve-form-'+id).submit();
  }
}

// ── Lightbox ──
function openLb(src, caption){
  document.getElementById('lb-img').src = src;
  document.getElementById('lb-cap').textContent = caption || '';
  document.getElementById('lb').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeLb(){
  document.getElementById('lb').classList.remove('open');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if(e.key==='Escape') closeLb(); });

// ── Toast ──
function showToast(msg, ok=true){
  const t=document.getElementById('toast');
  document.getElementById('tico').textContent = ok?'✅':'❌';
  document.getElementById('tmsg').textContent = msg;
  t.classList.add('show');
  setTimeout(()=>t.classList.remove('show'),3200);
}
<?php if($flash && isset($flashMsgs[$flash])): $fm=$flashMsgs[$flash]; ?>
window.addEventListener('load',()=>showToast(<?=json_encode($fm['m'])?>, <?=$fm['t']==='s'?'true':'false'?>));
<?php endif; ?>
</script>
</body>
</html>