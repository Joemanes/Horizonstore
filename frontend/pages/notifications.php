<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Notifikasyon — HorizonStore';

$db   = getDB();
$user = currentUser();

// Mak yon sèl notifikasyon li
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['mark_one'])) {
    $nid = $_POST['mark_one'];
    $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$nid, $user['id']]);
    header("Location: notifications.php"); exit;
}

// Efase yon sèl notifikasyon
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['delete_one'])) {
    $nid = $_POST['delete_one'];
    $db->prepare("DELETE FROM notifications WHERE id=? AND user_id=?")->execute([$nid, $user['id']]);
    header("Location: notifications.php"); exit;
}

// Mak tout li
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all'])) {
    $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$user['id']]);
    header("Location: notifications.php"); exit;
}
// Efase tout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_all'])) {
    $db->prepare("DELETE FROM notifications WHERE user_id=?")->execute([$user['id']]);
    header("Location: notifications.php"); exit;
}

// Backwards compat GET mark_read
if (isset($_GET['mark_read'])) {
    $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$user['id']]);
    header("Location: notifications.php"); exit;
}

$notifs = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 80");
$notifs->execute([$user['id']]);
$notifs = $notifs->fetchAll();

$unreadCount = count(array_filter($notifs, fn($n) => !$n['is_read']));

include __DIR__ . '/../../frontend/components/header.php';

// Icôn pa type
function notifIcon(string $type): string {
    return match(true) {
        str_contains($type,'ORDER')    => '📦',
        str_contains($type,'COUPON')   => '🎁',
        str_contains($type,'SELLER')   => '🏪',
        str_contains($type,'TICKET')   => '✉️',
        str_contains($type,'PAYMENT')  => '💳',
        str_contains($type,'ACCOUNT')  => '👤',
        default                        => '🔔',
    };
}
?>
<style>
.notif-wrap{max-width:740px;margin:36px auto;padding:0 16px}
.notif-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.notif-actions{display:flex;gap:8px;flex-wrap:wrap}
.notif-card{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:0;margin-bottom:10px;overflow:hidden;transition:border-color .2s}
.notif-card:hover{border-color:rgba(201,168,76,.4)}
.notif-card.unread{border-left:3px solid var(--gold)}
.notif-inner{display:flex;align-items:flex-start;gap:14px;padding:16px 18px;cursor:pointer;text-decoration:none;color:inherit}
.notif-icon{font-size:1.3rem;flex-shrink:0;margin-top:1px;width:32px;text-align:center}
.notif-content{flex:1;min-width:0}
.notif-title{font-size:.9rem;font-weight:700;color:var(--white);margin-bottom:3px;line-height:1.4}
.notif-card.read .notif-title{font-weight:500;color:var(--gray-lt);opacity:.85}
.notif-body{font-size:.82rem;color:var(--gray);line-height:1.5;margin-bottom:5px}
.notif-time{font-size:.73rem;color:var(--gray);opacity:.7}
.notif-dot{width:8px;height:8px;border-radius:50%;background:var(--gold);flex-shrink:0;margin-top:6px}
.notif-btns{display:flex;gap:0;border-top:1px solid var(--border)}
.notif-btn{flex:1;padding:9px;font-size:.78rem;font-weight:600;border:none;background:transparent;cursor:pointer;transition:background .15s;color:var(--gray)}
.notif-btn:hover{background:rgba(255,255,255,.05)}
.notif-btn.del:hover{background:rgba(224,82,82,.1);color:#e05252}
.notif-btn.mark:hover{background:rgba(76,175,125,.08);color:#4caf7d}
.notif-sep{width:1px;background:var(--border);flex-shrink:0}
.badge-count{background:var(--gold);color:#111;border-radius:20px;font-size:.72rem;font-weight:800;padding:2px 8px;margin-left:8px}
.empty-state{text-align:center;padding:70px 20px;color:var(--gray)}
</style>

<div class="notif-wrap">
  <div class="notif-header">
    <h2 style="font-size:1.35rem;font-weight:800">
      🔔 Notifikasyon
      <?php if($unreadCount > 0): ?>
      <span class="badge-count"><?= $unreadCount ?> nouvo</span>
      <?php endif; ?>
    </h2>
    <?php if ($notifs): ?>
    <div class="notif-actions">
      <?php if($unreadCount > 0): ?>
      <form method="POST" style="margin:0">
        <button name="mark_all" type="submit" class="btn btn-outline btn-sm" style="font-size:.8rem">
          ✅ Mak tout li
        </button>
      </form>
      <?php endif; ?>
      <form method="POST" style="margin:0" onsubmit="return confirm('Efase tout notifikasyon yo?')">
        <button name="delete_all" type="submit" class="btn btn-outline btn-sm" style="font-size:.8rem;border-color:#e05252;color:#e05252">
          🗑 Efase tout
        </button>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$notifs): ?>
  <div class="empty-state">
    <div style="font-size:3rem;margin-bottom:14px;opacity:.35">🔕</div>
    <p style="font-size:.95rem">Pa gen notifikasyon pou kounye a.</p>
  </div>
  <?php else: ?>
  <div>
    <?php foreach($notifs as $n):
      $isRead   = (bool)$n['is_read'];
      $icon     = notifIcon($n['type'] ?? '');
      $title    = htmlspecialchars($n['title'] ?? '');
      $body     = htmlspecialchars($n['body'] ?? $n['message'] ?? '');
      $dateStr  = date('d/m/Y H:i', strtotime($n['created_at']));
      $nid      = $n['id'];

      // Lyen selon type
      $data  = json_decode($n['data'] ?? '{}', true) ?? [];
      $link  = '#';
      if (!empty($data['order_id']))  $link = SITE_URL . '/customer/frontend/pages/orders.php?id='  . $data['order_id'];
      if (!empty($data['ticket_id'])) $link = SITE_URL . '/frontend/pages/contact.php';
      if (!empty($data['coupon_code'])) $link = SITE_URL . '/frontend/pages/products.php';
    ?>
    <div class="notif-card <?= $isRead ? 'read' : 'unread' ?>">
      <!-- Zone cliquable → lire + naviguer -->
      <form method="POST" style="margin:0">
        <input type="hidden" name="mark_one" value="<?= htmlspecialchars($nid) ?>">
        <button type="submit" formaction="notifications.php"
          onclick="<?= $link !== '#' ? "event.preventDefault();document.getElementById('mf-$nid').submit();setTimeout(()=>window.location='$link',80)" : '' ?>"
          class="notif-inner" style="width:100%;text-align:left;border:none;background:none;cursor:pointer">
          <div class="notif-icon"><?= $icon ?></div>
          <div class="notif-content">
            <div class="notif-title"><?= $title ?></div>
            <?php if($body): ?><div class="notif-body"><?= $body ?></div><?php endif; ?>
            <div class="notif-time"><?= $dateStr ?></div>
          </div>
          <?php if(!$isRead): ?><div class="notif-dot"></div><?php endif; ?>
        </button>
      </form>
      <!-- Hidden form pou mark then redirect -->
      <form id="mf-<?= $nid ?>" method="POST" style="display:none">
        <input type="hidden" name="mark_one" value="<?= htmlspecialchars($nid) ?>">
      </form>

      <!-- Bouton aksyon -->
      <div class="notif-btns">
        <?php if(!$isRead): ?>
        <form method="POST" style="margin:0;flex:1;display:flex">
          <input type="hidden" name="mark_one" value="<?= htmlspecialchars($nid) ?>">
          <button class="notif-btn mark" type="submit">✅ Mak li</button>
        </form>
        <div class="notif-sep"></div>
        <?php endif; ?>
        <form method="POST" style="margin:0;flex:1;display:flex"
          onsubmit="return confirm('Efase notifikasyon sa a?')">
          <input type="hidden" name="delete_one" value="<?= htmlspecialchars($nid) ?>">
          <button class="notif-btn del" type="submit">🗑 Efase</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
