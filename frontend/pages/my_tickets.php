<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';

$pageTitle = 'Mesaj Sipò Mwen — HorizonStore';

// Si pa konekte, redirijè
if (!isLoggedIn()) {
    setFlash('error', 'Ou dwe konekte pou wè mesaj sipò ou yo.');
    header('Location: ' . SITE_URL . '/backend/auth/login.php?redirect=' . urlencode('/frontend/pages/my_tickets.php'));
    exit;
}

$db   = getDB();
$user = currentUser();

// Chache tickets pa user_id OU pa imel
$tickets = [];
try {
    $tickets = $db->prepare("
        SELECT * FROM support_tickets
        WHERE user_id = ? OR email = ?
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $tickets->execute([$user['id'], $user['email']]);
    $tickets = $tickets->fetchAll();
} catch (\Exception $e) {
    $tickets = [];
}

$unread = array_filter($tickets, fn($t) => $t['status'] === 'OPEN' && empty($t['admin_reply']));

include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.st-page{max-width:800px;margin:40px auto;padding:0 16px 60px}
.st-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px;flex-wrap:wrap}
.st-title{font-family:var(--font-h);font-size:1.5rem;font-weight:800;color:var(--white)}
.st-title span{color:var(--gold)}
.st-new{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;background:var(--gold);color:#111;border-radius:9px;font-weight:700;font-size:.85rem;text-decoration:none}
.st-new:hover{opacity:.88}

.st-empty{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:60px 24px;text-align:center}
.st-empty .ico{font-size:48px;margin-bottom:14px}
.st-empty h3{color:var(--white);font-size:1.1rem;margin-bottom:6px}
.st-empty p{color:var(--gray);font-size:.88rem}

.tk-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:14px;transition:border-color .2s}
.tk-card.new-reply{border-color:rgba(76,175,125,.5)}
.tk-card.open{border-left:3px solid var(--gold)}
.tk-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:16px 18px;cursor:pointer;user-select:none}
.tk-head:hover{background:rgba(255,255,255,.03)}
.tk-subj{font-weight:700;font-size:.95rem;color:var(--white);margin-bottom:4px}
.tk-meta{font-size:.75rem;color:var(--gray)}
.tk-badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.7rem;font-weight:700;flex-shrink:0}
.tk-badge.open{background:rgba(201,168,76,.15);color:var(--gold);border:1px solid rgba(201,168,76,.3)}
.tk-badge.replied{background:rgba(76,175,125,.15);color:#4caf7d;border:1px solid rgba(76,175,125,.3)}
.tk-badge.pending{background:rgba(100,120,180,.15);color:#7a9fd4;border:1px solid rgba(100,120,180,.3)}

.tk-body{border-top:1px solid var(--border);padding:16px 18px;display:none}
.tk-body.open{display:block}
.tk-section-lbl{font-size:.7rem;text-transform:uppercase;letter-spacing:1.2px;color:var(--gray);margin-bottom:6px;font-weight:600}
.tk-msg-box{background:var(--dark-3);border-radius:8px;padding:12px 14px;font-size:.85rem;color:var(--white);line-height:1.7;white-space:pre-wrap}
.tk-reply-box{background:rgba(76,175,125,.06);border:1px solid rgba(76,175,125,.2);border-left:3px solid #4caf7d;border-radius:0 9px 9px 0;padding:14px 16px;font-size:.85rem;color:var(--white);line-height:1.7;white-space:pre-wrap;margin-top:12px}
.tk-reply-date{font-size:.72rem;color:var(--gray);margin-top:8px}
.tk-waiting{background:rgba(201,168,76,.05);border:1px dashed rgba(201,168,76,.2);border-radius:9px;padding:14px 16px;font-size:.82rem;color:var(--gray);margin-top:12px;text-align:center}

.st-notif{background:rgba(76,175,125,.12);border:1px solid rgba(76,175,125,.3);border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:.85rem;color:#4caf7d;display:flex;align-items:center;gap:8px}

@media(max-width:480px){
  .st-header{flex-direction:column;align-items:flex-start}
  .st-page{padding:0 12px 40px}
}
</style>

<div class="st-page">
  <div class="st-header">
    <div>
      <div class="st-title">📬 Mesaj <span>Sipò</span> Mwen</div>
      <div style="font-size:.82rem;color:var(--gray);margin-top:2px">
        Wè tout mesaj ou voye bay sipò HorizonStore yo
      </div>
    </div>
    <a href="<?= SITE_URL ?>/frontend/pages/contact.php" class="st-new">
      <i class="fas fa-plus"></i> Nouvo Mesaj
    </a>
  </div>

  <?php if(!empty($unread)): ?>
  <div class="st-notif">
    <i class="fas fa-clock"></i>
    <?= count($unread) ?> mesaj ap tann repons — ekip nou an ap travay sou sa yo.
  </div>
  <?php endif; ?>

  <?php if(empty($tickets)): ?>
  <div class="st-empty">
    <div class="ico">📭</div>
    <h3>Ou poko voye okenn mesaj sipò</h3>
    <p>Si ou gen yon pwoblèm oswa yon kesyon, klike "Nouvo Mesaj" pou kontakte nou.</p>
    <a href="<?= SITE_URL ?>/frontend/pages/contact.php" class="st-new" style="margin-top:18px;display:inline-flex">
      <i class="fas fa-paper-plane"></i> Kontakte Sipò
    </a>
  </div>
  <?php else: ?>

  <div id="ticketList">
  <?php foreach($tickets as $i => $tk):
    $isOpen    = $tk['status'] === 'OPEN';
    $hasReply  = !empty($tk['admin_reply']);
    $date      = date('d M Y, H:i', strtotime($tk['created_at']));
    $replyDate = $tk['replied_at'] ? date('d M Y, H:i', strtotime($tk['replied_at'])) : '';
    $bodyOpen  = ($i === 0 || $hasReply) ? ' open' : '';

    if ($hasReply) $badgeClass = 'replied'; 
    elseif ($isOpen) $badgeClass = 'open';
    else $badgeClass = 'pending';

    $badgeTxt = $hasReply ? '✅ Reponn' : ($isOpen ? '⏳ Ap tann' : '🔒 Fèmen');
    $borderClass = $hasReply ? ' new-reply' : ($isOpen ? ' open' : '');
  ?>
  <div class="tk-card<?= $borderClass ?>" id="tk-<?= $i ?>">

    <div class="tk-head" onclick="toggleTicket(<?= $i ?>)">
      <div style="flex:1;min-width:0">
        <div class="tk-subj"><?= htmlspecialchars($tk['subject'] ?? '') ?></div>
        <div class="tk-meta">
          <i class="fas fa-calendar-alt" style="margin-right:4px"></i><?= $date ?>
          <?php if($hasReply): ?>
          &nbsp;·&nbsp;<span style="color:#4caf7d"><i class="fas fa-reply"></i> Reponn <?= $replyDate ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
        <span class="tk-badge <?= $badgeClass ?>"><?= $badgeTxt ?></span>
        <i class="fas fa-chevron-down" id="chev-<?= $i ?>" style="color:var(--gray);font-size:.75rem;transition:transform .2s<?= $bodyOpen ? ';transform:rotate(180deg)' : '' ?>"></i>
      </div>
    </div>

    <div class="tk-body<?= $bodyOpen ?>" id="tbody-<?= $i ?>">

      <!-- Mesaj itilizatè a -->
      <div class="tk-section-lbl">Mesaj ou a</div>
      <div class="tk-msg-box"><?= htmlspecialchars($tk['message'] ?? '') ?></div>

      <!-- Repons admin -->
      <?php if($hasReply): ?>
      <div style="margin-top:14px">
        <div class="tk-section-lbl">✉️ Repons Ekip Sipò</div>
        <div class="tk-reply-box"><?= htmlspecialchars($tk['admin_reply']) ?></div>
        <div class="tk-reply-date">
          <i class="fas fa-check-circle" style="color:#4caf7d"></i>
          Reponn le <?= $replyDate ?>
        </div>
      </div>
      <?php else: ?>
      <div class="tk-waiting">
        <i class="fas fa-hourglass-half" style="color:var(--gold);margin-right:6px"></i>
        Ekip sipò nou an resevwa mesaj ou a epi ap travay pou reponn ou anvan 24 èdtan.<br>
        <span style="font-size:.75rem;margin-top:4px;display:block;opacity:.7">
          Repons la ap parèt isit dirèkteman, epi ou ap resevwa yon notifikasyon pa imel/WhatsApp/SMS.
        </span>
      </div>
      <?php endif; ?>

      <!-- Contact info (phone, if any) -->
      <?php if(!empty($tk['phone'])): ?>
      <div style="font-size:.75rem;color:var(--gray);margin-top:12px">
        <i class="fas fa-mobile-alt" style="margin-right:4px"></i>
        Nimewo ou a: <?= htmlspecialchars($tk['phone']) ?>
        — ekip la ap itilize sa pou kontakte ou si nesesè.
      </div>
      <?php endif; ?>

    </div>
  </div>
  <?php endforeach; ?>
  </div>

  <?php endif; ?>
</div>

<script>
function toggleTicket(i){
  var body  = document.getElementById('tbody-' + i);
  var chev  = document.getElementById('chev-' + i);
  var open  = body.classList.contains('open');
  body.classList.toggle('open', !open);
  if(chev) chev.style.transform = open ? '' : 'rotate(180deg)';
}
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>