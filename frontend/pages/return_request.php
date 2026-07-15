<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();

$db   = getDB();
$user = currentUser();
$oid  = trim($_GET['order_id'] ?? '');

// Verifye kòmann nan
if (!$oid) { header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit; }
$oStmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=? AND status='DELIVERED'");
$oStmt->execute([$oid, $user['id']]);
$order = $oStmt->fetch();
if (!$order) { header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit; }

// Verifye si retou deja ekziste
$existStmt = $db->prepare("SELECT id,status FROM return_requests WHERE order_id=? AND user_id=?");
$existStmt->execute([$oid, $user['id']]);
$existing = $existStmt->fetch();

// Chaje items
$items = $db->prepare("SELECT oi.*, p.title, p.images FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?");
$items->execute([$oid]);
$items = $items->fetchAll();

if ($_SERVER['REQUEST_METHOD']==='POST' && !$existing) {
    verifyCsrf();
    $reason      = trim($_POST['reason']     ?? '');
    $description = trim($_POST['description']?? '');
    $item_id     = trim($_POST['item_id']    ?? '');
    $type        = $_POST['return_type']     ?? 'REFUND';

    if (!$reason || !$description) {
        $error = 'Tanpri ranpli tout champ yo.';
    } else {
        $db->prepare("INSERT INTO return_requests (id,user_id,order_id,order_item_id,reason,description,return_type,status) VALUES (?,?,?,?,?,?,?,'PENDING')")
           ->execute([uuid(),$user['id'],$oid,$item_id,$reason,$description,$type]);
        // Notifikasyon admin
        $db->prepare("INSERT INTO notifications (id,user_id,title,message,type,action_url) VALUES (?,?,?,?,?,?)")
           ->execute([uuid(), 'ADMIN', 'Nouvo Demann Retou', 'Kòmann #'.($order['order_number']??$oid).' — '.$reason, 'warning', SITE_URL.'/admin/orders.php?return=1']);
        setFlash('ok', '✅ Demann retou voye! Admin pral kontakte ou nan 48h.');
        header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php'); exit;
    }
}

$reasons = [
    'DEFECTIVE'   => '🔴 Pwodui an pèman — pa travay',
    'WRONG_ITEM'  => '📦 Resevan mal pwodui',
    'NOT_AS_DESC' => '📝 Pwodui pa kòm deskripsyon',
    'DAMAGED'     => '💥 Pwodui andomaje nan livrezon',
    'CHANGED_MIND'=> '🔄 Chanje lide',
    'OTHER'       => '❓ Lòt rezon',
];

$pageTitle = 'Demann Retou — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.ret-wrap{max-width:680px;margin:32px auto;padding:0 16px}
.ret-card{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:28px;margin-bottom:20px}
.ret-card h3{font-size:1rem;font-weight:700;margin-bottom:20px;display:flex;align-items:center;gap:8px}
</style>

<div class="ret-wrap">
  <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" style="color:var(--gray);font-size:.83rem;display:inline-flex;align-items:center;gap:5px;margin-bottom:16px">
    <i class="fas fa-arrow-left"></i> Retounen
  </a>

  <?php if($existing): ?>
  <div class="ret-card" style="text-align:center;padding:40px">
    <i class="fas fa-clock" style="font-size:3rem;color:var(--gold);margin-bottom:16px;display:block"></i>
    <div style="font-size:1.1rem;font-weight:700;margin-bottom:8px">Demann Deja Voye</div>
    <div style="color:var(--gray-lt);font-size:.88rem">Estatif: <strong style="color:<?= $existing['status']==='APPROVED'?'#4caf7d':'var(--gold)' ?>"><?= $existing['status'] ?></strong></div>
    <div style="font-size:.82rem;color:var(--gray);margin-top:8px">Admin pral kontakte ou nan 48h</div>
  </div>

  <?php else: ?>
  <div class="ret-card">
    <h3><i class="fas fa-undo" style="color:var(--gold)"></i> Demann Retou — Kòmann #<?= htmlspecialchars($order['order_number']??substr($oid,0,8)) ?></h3>

    <?php if(isset($error)): ?>
    <div class="alert alert-danger" style="margin-bottom:16px"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">

      <!-- Chwazi atik -->
      <div class="form-group" style="margin-bottom:14px">
        <label style="display:block;font-size:.8rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px">Atik Konsène</label>
        <select name="item_id" style="width:100%;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:9px 12px;color:#f0f0f0;font-size:.88rem">
          <option value="">— Tout kòmann —</option>
          <?php foreach($items as $it): ?>
          <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['title']) ?> (×<?= $it['quantity'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Tip retou -->
      <div class="form-group" style="margin-bottom:14px">
        <label style="display:block;font-size:.8rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px">Ou vle <span style="color:var(--gold)">*</span></label>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:.88rem">
            <input type="radio" name="return_type" value="REFUND" checked style="accent-color:var(--gold)"> 💰 Ranbousman
          </label>
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:.88rem">
            <input type="radio" name="return_type" value="EXCHANGE" style="accent-color:var(--gold)"> 🔄 Echanj
          </label>
        </div>
      </div>

      <!-- Rezon -->
      <div class="form-group" style="margin-bottom:14px">
        <label style="display:block;font-size:.8rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px">Rezon <span style="color:var(--gold)">*</span></label>
        <select name="reason" required style="width:100%;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:9px 12px;color:#f0f0f0;font-size:.88rem">
          <option value="">— Chwazi rezon —</option>
          <?php foreach($reasons as $k=>$v): ?>
          <option value="<?= $k ?>"><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Deskripsyon -->
      <div class="form-group" style="margin-bottom:20px">
        <label style="display:block;font-size:.8rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px">Eksplikasyon <span style="color:var(--gold)">*</span></label>
        <textarea name="description" rows="4" required
                  style="width:100%;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:9px 12px;color:#f0f0f0;font-size:.88rem;resize:vertical"
                  placeholder="Dekri pwoblèm nan ak detay — foto oswa screenshot ka ede (voye pa WhatsApp)"></textarea>
      </div>

      <div style="background:rgba(201,168,76,.07);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:14px;font-size:.8rem;color:var(--gray-lt);margin-bottom:20px">
        <i class="fas fa-info-circle" style="color:var(--gold)"></i>
        Demann retou aksepte nan <strong>7 jou</strong> apre livrezon. Admin pral revize epi kontakte ou nan 48h.
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%">
        <i class="fas fa-paper-plane"></i> Voye Demann Retou
      </button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
