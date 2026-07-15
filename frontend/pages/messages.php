<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Mesaj — HorizonStore';

$db   = getDB();
$user = currentUser();

// Siprime mesaj
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_msg'])) {
    verifyCsrf();
    $delId = trim($_POST['msg_id'] ?? '');
    if ($delId === 'all') {
        // Jwenn tout mesaj itilizatè a
        $myMsgs = $db->prepare("SELECT id FROM messages WHERE (from_user_id=? OR to_user_id=?) AND parent_id IS NULL");
        $myMsgs->execute([$user['id'], $user['id']]);
        foreach ($myMsgs->fetchAll() as $row) {
            $db->prepare("DELETE FROM messages WHERE parent_id=?")->execute([$row['id']]);
        }
        $db->prepare("DELETE FROM messages WHERE from_user_id=? OR to_user_id=?")->execute([$user['id'], $user['id']]);
        setFlash('success', '🗑 Tout mesaj efase.');
    } elseif ($delId) {
        $db->prepare("DELETE FROM messages WHERE id=? AND (from_user_id=? OR to_user_id=?)")
           ->execute([$delId, $user['id'], $user['id']]);
        $db->prepare("DELETE FROM messages WHERE parent_id=?")->execute([$delId]);
        setFlash('success', '🗑 Mesaj efase.');
    }
    header("Location: " . SITE_URL . "/frontend/pages/messages.php"); exit;
}

// Voye mesaj
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_msg'])) {
    verifyCsrf();
    $subject  = trim($_POST['subject']  ?? '');
    $body     = trim($_POST['body']     ?? '');
    $toId     = trim($_POST['to_id']    ?? '');
    $parentId = $_POST['parent_id']     ?? null;

    // Sekirite: si to_id vid, chache admin otomatikman
    if (!$toId && !$parentId) {
        $adminRow = $db->query("SELECT id FROM users WHERE role='ADMIN' LIMIT 1")->fetch();
        if ($adminRow) $toId = $adminRow['id'];
    }

    // Si se repons, jwenn destinatè orijinal la
    if ($parentId) {
        $orig = $db->prepare("SELECT * FROM messages WHERE id=?");
        $orig->execute([$parentId]);
        $orig = $orig->fetch();
        if ($orig) {
            $toId = $orig['from_user_id'] === $user['id'] ? $orig['to_user_id'] : $orig['from_user_id'];
        }
    }

    $errs = [];
    if (!$subject) $errs[] = 'Sijè a obligatwa.';
    if (!$body)    $errs[] = 'Mesaj la obligatwa.';
    if (!$toId)    $errs[] = 'Pa jwenn destinatè — pa gen Admin nan sistèm nan.';

    if (empty($errs)) {
        $msgId = uuid();
        $db->prepare("INSERT INTO messages (id,from_user_id,to_user_id,subject,body,parent_id) VALUES (?,?,?,?,?,?)")
           ->execute([$msgId, $user['id'], $toId, $subject, $body, $parentId]);

        // Notifye destinatè a imedyatman
        $senderName = $user['name'] ?? 'Yon moun';
        $isReply    = !empty($parentId);
        $notifTitle = $isReply
            ? "\u{1F4AC} Nouvo repons: " . mb_strimwidth($subject, 0, 50, '...')
            : "\u{2709}\u{FE0F} Nouvo mesaj: " . mb_strimwidth($subject, 0, 50, '...');
        $notifBody  = $senderName . " voye ou: \"" . mb_strimwidth($body, 0, 80, '...') . "\"";
        sendNotification(
            'new_message',
            $notifTitle,
            $notifBody,
            $toId,
            null,
            ['message_id' => $msgId, 'from_id' => $user['id'], 'from_name' => $senderName]
        );

        setFlash('success', '✅ Mesaj voye avèk siksè!');
        header("Location: " . SITE_URL . "/frontend/pages/messages.php"); exit;
    } else {
        setFlash('error', implode(' ', $errs));
    }
}

// Mak kòm li
if (!empty($_GET['read'])) {
    $db->prepare("UPDATE messages SET is_read=1 WHERE id=? AND to_user_id=?")->execute([$_GET['read'], $user['id']]);
}

// Chwazi yon mesaj
$viewMsg = null;
if (!empty($_GET['id'])) {
    $s = $db->prepare("SELECT m.*,u.name AS from_name,u.avatar AS from_avatar FROM messages m JOIN users u ON m.from_user_id=u.id WHERE m.id=? AND (m.to_user_id=? OR m.from_user_id=?)");
    $s->execute([$_GET['id'], $user['id'], $user['id']]);
    $viewMsg = $s->fetch();
    if ($viewMsg) {
        $db->prepare("UPDATE messages SET is_read=1 WHERE id=? AND to_user_id=?")->execute([$_GET['id'], $user['id']]);
        // Repons yo
        $replies = $db->prepare("SELECT m.*,u.name AS from_name FROM messages m JOIN users u ON m.from_user_id=u.id WHERE m.parent_id=? ORDER BY m.created_at");
        $replies->execute([$_GET['id']]);
        $viewMsg['replies'] = $replies->fetchAll();
    }
}

// Lis mesaj yo (resevwa + voye)
$msgs = $db->prepare("SELECT m.*,
    u1.name AS from_name,
    u2.name AS to_name
    FROM messages m
    JOIN users u1 ON m.from_user_id=u1.id
    LEFT JOIN users u2 ON m.to_user_id=u2.id
    WHERE (m.to_user_id=? OR m.from_user_id=?) AND m.parent_id IS NULL
    ORDER BY m.created_at DESC");
$msgs->execute([$user['id'], $user['id']]);
$msgs = $msgs->fetchAll();

include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.msg-wrap{max-width:1000px;margin:32px auto;padding:0 16px;display:grid;grid-template-columns:300px 1fr;gap:20px;min-height:70vh}
@media(max-width:768px){.msg-wrap{grid-template-columns:1fr}}
.msg-list{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;overflow:hidden}
.msg-list-header{padding:16px;border-bottom:1px solid var(--border);font-weight:700;font-size:.95rem;display:flex;justify-content:space-between;align-items:center}
.msg-item{padding:14px 16px;border-bottom:1px solid var(--border);cursor:pointer;transition:background .15s;text-decoration:none;display:block}
.msg-item:hover,.msg-item.active{background:rgba(201,168,76,.08)}
.msg-item.unread .msg-subject{font-weight:700;color:var(--white)}
.msg-subject{font-size:.88rem;color:var(--gray-lt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.msg-meta{font-size:.75rem;color:var(--gray);margin-top:3px}
.msg-detail{background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:24px;display:flex;flex-direction:column}
.msg-bubble{background:var(--dark-3);border:1px solid var(--border);border-radius:10px;padding:14px;margin-bottom:12px}
.msg-bubble.mine{background:rgba(201,168,76,.08);border-color:rgba(201,168,76,.2)}
.unread-dot{width:8px;height:8px;background:var(--gold);border-radius:50%;display:inline-block;margin-left:6px}
</style>

<div class="msg-wrap">
  <!-- LIS -->
  <div class="msg-list">
    <div class="msg-list-header">
      <span><i class="fas fa-envelope" style="color:var(--gold)"></i> Mesaj</span>
      <div style="display:flex;gap:6px">
        <?php if (!empty($msgs)): ?>
        <form method="POST" onsubmit="return confirm('Efase tout mesaj yo?')" style="margin:0">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <input type="hidden" name="msg_id" value="all">
          <button type="submit" name="delete_msg" class="btn btn-sm" style="background:rgba(228,74,74,.12);border:1px solid rgba(228,74,74,.3);color:#e44a4a;font-size:.75rem;padding:4px 10px">🗑 Tout</button>
        </form>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm" onclick="document.getElementById('newMsgModal').style.display='flex'">
          <i class="fas fa-plus"></i> Nouvo
        </button>
      </div>
    </div>

    <?php if (empty($msgs)): ?>
    <div style="padding:40px;text-align:center;color:var(--gray)">
      <i class="fas fa-inbox" style="font-size:2rem;display:block;margin-bottom:8px"></i>
      Pa gen mesaj
    </div>
    <?php else: ?>
    <?php foreach ($msgs as $m):
      $isUnread = !$m['is_read'] && $m['to_user_id'] === $user['id'];
      $other = $m['from_user_id'] === $user['id'] ? $m['to_name'] : $m['from_name'];
    ?>
    <div id="msg-row-<?= $m['id'] ?>" style="display:flex;align-items:center;border-bottom:1px solid var(--border);<?= $isUnread?'border-left:3px solid var(--gold);':'' ?>">
      <a href="?id=<?= $m['id'] ?>" class="msg-item <?= $viewMsg && $viewMsg['id']===$m['id']?'active':'' ?> <?= $isUnread?'unread':'' ?>" style="flex:1;border-bottom:none">
        <div class="msg-subject">
          <?= htmlspecialchars($m['subject']) ?>
          <?= $isUnread ? '<span class="unread-dot"></span>' : '' ?>
        </div>
        <div class="msg-meta">
          <?= $m['from_user_id']===$user['id'] ? '→ '.$other : '← '.$m['from_name'] ?>
          · <?= date('d/m H:i', strtotime($m['created_at'])) ?>
        </div>
      </a>
      <form method="POST" style="flex-shrink:0;padding:0 8px" onsubmit="return confirm('Efase mesaj sa?')">
        <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
        <input type="hidden" name="msg_id" value="<?= $m['id'] ?>">
        <button type="submit" name="delete_msg" title="Siprime" style="background:none;border:none;color:var(--gray);cursor:pointer;font-size:.85rem;padding:4px 6px;border-radius:6px;transition:all .15s" onmouseover="this.style.color='#e44a4a';this.style.background='rgba(228,74,74,.1)'" onmouseout="this.style.color='var(--gray)';this.style.background='none'">
          <i class="fas fa-times"></i>
        </button>
      </form>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- DETAY -->
  <div class="msg-detail">
    <?php if ($viewMsg): ?>
    <div style="margin-bottom:16px;padding-bottom:14px;border-bottom:1px solid var(--border)">
      <h3 style="font-size:1.05rem;font-weight:700;margin-bottom:4px"><?= htmlspecialchars($viewMsg['subject']) ?></h3>
      <div style="font-size:.8rem;color:var(--gray)"><?= htmlspecialchars($viewMsg['from_name']) ?> · <?= date('d/m/Y H:i', strtotime($viewMsg['created_at'])) ?></div>
    </div>

    <div class="msg-bubble <?= $viewMsg['from_user_id']===$user['id']?'mine':'' ?>">
      <?= nl2br(htmlspecialchars($viewMsg['body'])) ?>
    </div>

    <?php foreach ($viewMsg['replies'] as $r): ?>
    <div class="msg-bubble <?= $r['from_user_id']===$user['id']?'mine':'' ?>">
      <div style="font-size:.75rem;color:var(--gray);margin-bottom:6px"><?= htmlspecialchars($r['from_name']) ?> · <?= date('d/m H:i', strtotime($r['created_at'])) ?></div>
      <?= nl2br(htmlspecialchars($r['body'])) ?>
    </div>
    <?php endforeach; ?>

    <!-- Repons -->
    <form method="POST" style="margin-top:auto;padding-top:16px;border-top:1px solid var(--border)">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="parent_id" value="<?= $viewMsg['id'] ?>">
      <input type="hidden" name="subject" value="Re: <?= htmlspecialchars($viewMsg['subject']) ?>">
      <textarea name="body" class="form-control" rows="3" placeholder="Ekri repons ou..." required style="margin-bottom:10px"></textarea>
      <button type="submit" name="send_msg" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Repons</button>
    </form>

    <?php else: ?>
    <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;color:var(--gray)">
      <i class="fas fa-envelope-open" style="font-size:3rem;margin-bottom:12px;color:var(--border)"></i>
      <div>Chwazi yon mesaj pou li oswa kreye yon nouvo</div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- MODAL NOUVO MESAJ -->
<?php
// Jwenn ID admin an pou voye mesaj dirèkteman
$adminUser = $db->query("SELECT id, name FROM users WHERE role='ADMIN' LIMIT 1")->fetch();
$isAdmin   = ($user['role'] === 'ADMIN');

// Si se admin k ap voye, li bezwen chwazi destinatè
$allUsers = [];
if ($isAdmin) {
    $allUsers = $db->query("SELECT id, name, role FROM users WHERE id != '{$user['id']}' ORDER BY name")->fetchAll();
}
?>
<div id="newMsgModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:99999;align-items:center;justify-content:center">
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:12px;padding:28px;width:100%;max-width:480px;margin:16px">
    <div style="display:flex;justify-content:space-between;margin-bottom:18px">
      <h3 style="font-size:1rem;font-weight:700">✉️ Nouvo Mesaj</h3>
      <button onclick="document.getElementById('newMsgModal').style.display='none'" style="background:none;border:none;color:var(--gray);cursor:pointer;font-size:1.2rem">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">

      <?php if ($isAdmin && !empty($allUsers)): ?>
        <!-- Admin chwazi ki moun pou voye mesaj la -->
        <div class="form-group">
          <label style="font-size:.85rem;color:var(--gray-lt);margin-bottom:6px;display:block">Destinatè</label>
          <select name="to_id" class="form-control" required>
            <option value="">— Chwazi yon itilizatè —</option>
            <?php foreach ($allUsers as $u): ?>
              <option value="<?= htmlspecialchars($u['id']) ?>">
                <?= htmlspecialchars($u['name']) ?> (<?= $u['role'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php elseif ($adminUser): ?>
        <!-- Vendeur/Kliyan — voye otomatikman bay Admin -->
        <input type="hidden" name="to_id" value="<?= htmlspecialchars($adminUser['id']) ?>">
        <div style="background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:.83rem;color:var(--gold)">
          <i class="fas fa-shield-alt"></i> Mesaj sa ap voye bay Admin: <strong><?= htmlspecialchars($adminUser['name']) ?></strong>
        </div>
      <?php else: ?>
        <div style="color:var(--danger);font-size:.85rem;margin-bottom:12px">⚠️ Pa gen admin disponib.</div>
      <?php endif; ?>

      <div class="form-group">
        <label style="font-size:.85rem;color:var(--gray-lt);margin-bottom:6px;display:block">Sijè</label>
        <input type="text" name="subject" class="form-control" required placeholder="Sijè mesaj ou...">
      </div>
      <div class="form-group">
        <label style="font-size:.85rem;color:var(--gray-lt);margin-bottom:6px;display:block">Mesaj</label>
        <textarea name="body" class="form-control" rows="5" required placeholder="Ekri mesaj ou..."></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" onclick="document.getElementById('newMsgModal').style.display='none'" class="btn btn-outline btn-sm">Anile</button>
        <button type="submit" name="send_msg" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Voye</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>