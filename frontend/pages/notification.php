<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = 'Notifikasyon — HorizonStore';

if (!isLoggedIn()) {
    setFlash('info', 'Konekte pou wè notifikasyon ou yo.');
    header('Location: ' . SITE_URL . '/backend/auth/login.php');
    exit;
}

$db  = getDB();
$uid = currentUser()['id'];

// ── AJAX: Efase yon notifikasyon ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $act = $_POST['action'] ?? '';

    if ($act === 'delete') {
        $nid = $_POST['id'] ?? '';
        if ($nid) {
            $db->prepare("DELETE FROM notifications WHERE id=? AND user_id=?")
               ->execute([$nid, $uid]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($act === 'delete_all') {
        $db->prepare("DELETE FROM notifications WHERE user_id=?")->execute([$uid]);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($act === 'read_one') {
        $nid = $_POST['id'] ?? '';
        if ($nid) {
            $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")
               ->execute([$nid, $uid]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }
    echo json_encode(['ok' => false]);
    exit;
}

// ── Mak tout kòm li lè paj la chaje ─────────────────────────────
$db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0")
   ->execute([$uid]);

// ── Pran tout notifikasyon ───────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100");
$stmt->execute([$uid]);
$notifs = $stmt->fetchAll();

// ── Ikòn & coulè selon tip ────────────────────────────────────────
function notifMeta(string $type): array {
    return match(true) {
        str_contains($type, 'ORDER')      => ['🛍️', '#f59e0b', 'rgba(245,158,11,.12)'],
        str_contains($type, 'SELLER')     => ['🏪', '#3b82f6', 'rgba(59,130,246,.12)'],
        str_contains($type, 'COUPON')     => ['🎁', '#10b981', 'rgba(16,185,129,.12)'],
        str_contains($type, 'COMMISSION') => ['💰', '#f59e0b', 'rgba(245,158,11,.12)'],
        str_contains($type, 'PAYMENT')    => ['💳', '#8b5cf6', 'rgba(139,92,246,.12)'],
        str_contains($type, 'APPROVED')   => ['✅', '#10b981', 'rgba(16,185,129,.12)'],
        str_contains($type, 'REJECTED')   => ['❌', '#ef4444', 'rgba(239,68,68,.12)'],
        str_contains($type, 'BLOCKED')    => ['🚫', '#ef4444', 'rgba(239,68,68,.12)'],
        str_contains($type, 'BROADCAST')  => ['📢', '#8b5cf6', 'rgba(139,92,246,.12)'],
        str_contains($type, 'PASSWORD')   => ['🔑', '#f59e0b', 'rgba(245,158,11,.12)'],
        default                           => ['🔔', '#94a3b8', 'rgba(148,163,184,.10)'],
    };
}

function timeAgo(string $dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60)      return 'Kounye a';
    if ($d < 3600)    return intval($d/60)    . ' min de sa';
    if ($d < 86400)   return intval($d/3600)  . ' è de sa';
    if ($d < 604800)  return intval($d/86400) . ' jou de sa';
    return date('d M Y', strtotime($dt));
}

$total   = count($notifs);
$unreadN = count(array_filter($notifs, fn($n) => !$n['is_read']));

include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
/* ─── Variables lokales ─── */
:root {
  --nr: 14px;
  --nt: all .18s ease;
}

/* ─── Layout ─── */
.notif-wrap {
  max-width: 740px;
  margin: 36px auto;
  padding: 0 16px 60px;
}

/* ─── Entèt ─── */
.notif-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 22px;
  gap: 10px;
  flex-wrap: wrap;
}
.notif-head h1 {
  font-family: var(--font-h);
  font-size: 1.45rem;
  display: flex;
  align-items: center;
  gap: 10px;
}
.notif-badge {
  font-size: .75rem;
  background: rgba(201,168,76,.18);
  color: var(--gold);
  border: 1px solid rgba(201,168,76,.3);
  padding: 2px 9px;
  border-radius: 99px;
  font-weight: 700;
}
.notif-head-btns {
  display: flex;
  gap: 7px;
  flex-wrap: wrap;
}
.nh-btn {
  font-size: .78rem;
  padding: 6px 13px;
  border-radius: 20px;
  border: 1px solid var(--border);
  background: none;
  color: var(--gray);
  cursor: pointer;
  font-family: inherit;
  transition: var(--nt);
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.nh-btn:hover { border-color: var(--gold); color: var(--gold); }
.nh-btn.danger:hover { border-color: #ef4444; color: #f87171; }

/* ─── Filtre tabs ─── */
.notif-tabs {
  display: flex;
  gap: 4px;
  margin-bottom: 16px;
  border-bottom: 1px solid var(--border);
  padding-bottom: 0;
}
.ntab {
  padding: 8px 16px;
  font-size: .82rem;
  font-weight: 600;
  color: var(--gray);
  background: none;
  border: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  cursor: pointer;
  font-family: inherit;
  transition: var(--nt);
  white-space: nowrap;
}
.ntab:hover { color: var(--white); }
.ntab.active { color: var(--gold); border-bottom-color: var(--gold); }

/* ─── Lis ─── */
.notif-list { display: flex; flex-direction: column; gap: 7px; }

/* ─── Kat notifikasyon ─── */
.notif-card {
  display: flex;
  gap: 13px;
  align-items: flex-start;
  background: var(--dark-2);
  border: 1px solid var(--border);
  border-radius: var(--nr);
  padding: 14px 16px;
  cursor: pointer;
  transition: var(--nt);
  position: relative;
  overflow: hidden;
  animation: nSlide .25s ease both;
}
@keyframes nSlide {
  from { opacity:0; transform: translateY(8px); }
  to   { opacity:1; transform: translateY(0); }
}
.notif-card.unread {
  border-color: rgba(201,168,76,.35);
  background: linear-gradient(135deg, var(--dark-2) 80%, rgba(201,168,76,.04));
}
.notif-card:hover {
  border-color: var(--gold);
  transform: translateX(3px);
  box-shadow: 0 4px 20px rgba(0,0,0,.3);
}
.notif-card.removing {
  opacity: 0;
  transform: translateX(40px) scale(.97);
  transition: all .25s ease;
  pointer-events: none;
  max-height: 0;
  padding: 0;
  margin: 0;
  overflow: hidden;
}

/* ─── Ikòn ─── */
.n-ico {
  width: 42px;
  height: 42px;
  border-radius: 11px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.3rem;
  flex-shrink: 0;
  margin-top: 1px;
}

/* ─── Contenu ─── */
.n-body { flex: 1; min-width: 0; }
.n-title {
  font-size: .93rem;
  font-weight: 700;
  color: var(--white);
  margin-bottom: 4px;
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
}
.n-dot {
  width: 7px; height: 7px;
  border-radius: 50%;
  background: var(--gold);
  box-shadow: 0 0 6px rgba(201,168,76,.6);
  flex-shrink: 0;
}
.n-msg {
  font-size: .84rem;
  color: var(--gray-lt);
  line-height: 1.55;
  margin-bottom: 6px;
  /* Tronke apre 2 liy */
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.n-meta {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.n-time { font-size: .73rem; color: var(--gray); }
.n-type {
  font-size: .68rem;
  padding: 1px 7px;
  border-radius: 99px;
  font-weight: 700;
  letter-spacing: .3px;
}

/* ─── Bouton efase ─── */
.n-del {
  flex-shrink: 0;
  width: 26px;
  height: 26px;
  border-radius: 7px;
  background: none;
  border: 1px solid transparent;
  color: var(--gray);
  font-size: .85rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  opacity: 0;
  transition: var(--nt);
  font-family: inherit;
  margin-top: 1px;
}
.notif-card:hover .n-del { opacity: 1; }
.n-del:hover {
  background: rgba(239,68,68,.12);
  border-color: rgba(239,68,68,.3);
  color: #f87171;
}

/* ─── Lyen "Wè detay" ─── */
.n-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 8px;
  font-size: .76rem;
  color: var(--gold);
  text-decoration: none;
  border: 1px solid rgba(201,168,76,.3);
  padding: 3px 11px;
  border-radius: 20px;
  transition: var(--nt);
}
.n-link:hover { background: rgba(201,168,76,.1); }

/* ─── Empty state ─── */
.notif-empty {
  text-align: center;
  padding: 80px 20px;
  border: 1px dashed var(--border);
  border-radius: var(--nr);
}
.notif-empty .e-ico { font-size: 3.5rem; margin-bottom: 14px; opacity: .5; }
.notif-empty h3 { font-family: var(--font-h); margin-bottom: 8px; }
.notif-empty p { color: var(--gray); font-size: .88rem; }

/* ─── MODAL ─── */
.n-overlay {
  position: fixed; inset: 0;
  background: rgba(0,0,0,.75);
  backdrop-filter: blur(8px);
  z-index: 9000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  opacity: 0;
  pointer-events: none;
  transition: opacity .2s;
}
.n-overlay.open {
  opacity: 1;
  pointer-events: all;
}
.n-modal {
  background: var(--dark-2);
  border: 1px solid var(--border);
  border-radius: 16px;
  width: 100%;
  max-width: 500px;
  max-height: 88vh;
  overflow-y: auto;
  box-shadow: 0 24px 60px rgba(0,0,0,.7);
  transform: translateY(20px) scale(.97);
  transition: transform .22s cubic-bezier(.34,1.56,.64,1), opacity .2s;
}
.n-overlay.open .n-modal {
  transform: translateY(0) scale(1);
}

.nm-head {
  padding: 16px 18px 13px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}
.nm-title {
  font-family: var(--font-h);
  font-size: 1rem;
  font-weight: 700;
  color: var(--white);
  display: flex;
  align-items: center;
  gap: 9px;
}
.nm-close {
  width: 28px; height: 28px;
  border-radius: 7px;
  background: rgba(255,255,255,.06);
  border: 1px solid var(--border);
  color: var(--gray);
  font-size: 1rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: var(--nt);
  flex-shrink: 0;
}
.nm-close:hover { background: rgba(239,68,68,.15); color: #f87171; border-color: rgba(239,68,68,.3); }

.nm-body { padding: 18px; }
.nm-ico-wrap {
  width: 52px; height: 52px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.6rem;
  margin: 0 auto 14px;
}
.nm-msg {
  font-size: .93rem;
  color: var(--gray-lt);
  line-height: 1.7;
  padding: 13px 16px;
  background: var(--dark-3, #0a1020);
  border-radius: 9px;
  border: 1px solid var(--border);
  word-break: break-word;
  margin-bottom: 13px;
}
.nm-meta {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 16px;
}
.nm-foot {
  padding: 13px 18px;
  border-top: 1px solid var(--border);
  display: flex;
  gap: 7px;
  justify-content: flex-end;
  flex-wrap: wrap;
}
.nm-btn {
  padding: 8px 16px;
  border-radius: 9px;
  font-size: .84rem;
  font-weight: 600;
  cursor: pointer;
  border: none;
  font-family: inherit;
  transition: var(--nt);
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.nm-btn.close  { background: rgba(255,255,255,.07); color: var(--gray-lt); border: 1px solid var(--border); }
.nm-btn.close:hover  { background: rgba(255,255,255,.12); color: var(--white); }
.nm-btn.del    { background: rgba(239,68,68,.1);  color: #f87171; border: 1px solid rgba(239,68,68,.25); }
.nm-btn.del:hover    { background: #ef4444; color: #fff; }

/* ─── Toast ─── */
.n-toast {
  position: fixed;
  bottom: 24px; right: 24px;
  background: var(--dark-2);
  border: 1px solid var(--border);
  border-radius: 11px;
  padding: 11px 18px;
  font-size: .84rem;
  color: var(--white);
  box-shadow: 0 8px 28px rgba(0,0,0,.5);
  display: flex;
  align-items: center;
  gap: 9px;
  z-index: 9999;
  opacity: 0;
  transform: translateY(12px);
  transition: all .3s cubic-bezier(.34,1.56,.64,1);
  pointer-events: none;
  max-width: 300px;
}
.n-toast.show { opacity: 1; transform: translateY(0); }

/* Responsiv */
@media (max-width: 500px) {
  .notif-card:hover .n-del { opacity: 1; }
  .n-del { opacity: .6; }
}
</style>

<!-- ══════════════ PWOGRÈS ══════════════ -->
<div class="notif-wrap">

  <!-- Entèt -->
  <div class="notif-head">
    <h1>
      🔔 Notifikasyon
      <?php if ($total): ?>
      <span class="notif-badge"><?= $total ?></span>
      <?php endif; ?>
    </h1>
    <?php if ($total): ?>
    <div class="notif-head-btns">
      <button class="nh-btn" onclick="deleteAll()">🗑️ Efase tout</button>
    </div>
    <?php endif; ?>
  </div>

  <?php if (empty($notifs)): ?>
  <!-- ── Vid ── -->
  <div class="notif-empty">
    <div class="e-ico">🔕</div>
    <h3>Okenn notifikasyon</h3>
    <p>Lè gen aktivite sou kont ou,<br>notifikasyon yo pral parèt isit.</p>
  </div>

  <?php else: ?>

  <!-- ── Filtre tabs ── -->
  <div class="notif-tabs">
    <button class="ntab active" onclick="filterTab('all', this)">Tout (<?= $total ?>)</button>
    <button class="ntab" onclick="filterTab('unread', this)">Non li (<?= $unreadN ?>)</button>
    <button class="ntab" onclick="filterTab('read', this)">Deja li (<?= $total - $unreadN ?>)</button>
  </div>

  <!-- ── Lis ── -->
  <div class="notif-list" id="notifList">
    <?php foreach ($notifs as $idx => $n):
      [$ico, $clr, $bgClr] = notifMeta($n['type']);
      $data = json_decode($n['data'] ?? '{}', true) ?? [];
      $unread = !$n['is_read'];
      $bodyEsc = htmlspecialchars($n['body'] ?? '');
      $titleEsc = htmlspecialchars($n['title'] ?? '');
    ?>
    <div class="notif-card <?= $unread ? 'unread' : '' ?>"
         data-id="<?= esc($n['id']) ?>"
         data-read="<?= $unread ? '0' : '1' ?>"
         onclick="openModal(<?= htmlspecialchars(json_encode([
           'id'      => $n['id'],
           'type'    => $n['type'],
           'title'   => $n['title'],
           'body'    => $n['body'] ?? '',
           'time'    => timeAgo($n['created_at']),
           'date'    => date('d/m/Y à H:i', strtotime($n['created_at'])),
           'is_read' => $n['is_read'],
           'url'     => $data['url'] ?? '',
           'ico'     => $ico,
           'clr'     => $clr,
           'bg'      => $bgClr,
         ]), ENT_QUOTES) ?>)"
         style="animation-delay: <?= min($idx * 0.04, 0.4) ?>s">

      <!-- Ikòn -->
      <div class="n-ico" style="background:<?= $bgClr ?>; box-shadow: 0 0 0 1px <?= $clr ?>22">
        <?= $ico ?>
      </div>

      <!-- Contenu -->
      <div class="n-body">
        <div class="n-title">
          <?= $titleEsc ?>
          <?php if ($unread): ?><span class="n-dot"></span><?php endif; ?>
        </div>
        <div class="n-msg"><?= $bodyEsc ?></div>
        <div class="n-meta">
          <span class="n-time">🕐 <?= timeAgo($n['created_at']) ?></span>
          <span class="n-type" style="background:<?= $bgClr ?>;color:<?= $clr ?>;border:1px solid <?= $clr ?>33">
            <?= htmlspecialchars($n['type']) ?>
          </span>
        </div>
        <?php if (!empty($data['url'])): ?>
        <a href="<?= htmlspecialchars($data['url']) ?>" class="n-link" onclick="event.stopPropagation()">
          Wè detay →
        </a>
        <?php endif; ?>
      </div>

      <!-- Bouton efase -->
      <button class="n-del" onclick="event.stopPropagation(); deleteOne('<?= esc($n['id']) ?>', this)" title="Efase">✕</button>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Mesaj si filtre vid -->
  <div id="emptyFilter" style="display:none" class="notif-empty" style="margin-top:16px">
    <div class="e-ico">🔍</div>
    <h3>Okenn rezilta</h3>
    <p>Pa gen notifikasyon nan kategori sa a.</p>
  </div>

  <?php endif; ?>
</div>

<!-- ══════════════ MODAL ══════════════ -->
<div class="n-overlay" id="nOverlay" onclick="if(event.target===this)closeModal()">
  <div class="n-modal" id="nModal" onclick="event.stopPropagation()">
    <div class="nm-head">
      <div class="nm-title">
        <span id="nm-ico" style="font-size:1.3rem"></span>
        <span id="nm-title"></span>
      </div>
      <button class="nm-close" onclick="closeModal()">✕</button>
    </div>
    <div class="nm-body">
      <div id="nm-msg" class="nm-msg"></div>
      <div class="nm-meta">
        <span id="nm-type" class="n-type"></span>
        <span id="nm-date" style="font-size:.75rem;color:var(--gray)"></span>
      </div>
      <div id="nm-link-wrap"></div>
    </div>
    <div class="nm-foot" id="nmFoot"></div>
  </div>
</div>

<!-- Toast -->
<div class="n-toast" id="nToast">
  <span id="nToastIco">✅</span>
  <span id="nToastMsg">Notifikasyon efase</span>
</div>

<script>
// ── Eta kouran ────────────────────────────────────────────────────
let currentNotif = null;
const BASE = '<?= rtrim(SITE_URL, '/') ?>/notifications.php';

// ── Ouvri modal ────────────────────────────────────────────────────
function openModal(n) {
  currentNotif = n;
  document.getElementById('nm-ico').textContent   = n.ico;
  document.getElementById('nm-title').textContent = n.title;
  document.getElementById('nm-msg').textContent   = n.body || '—';
  document.getElementById('nm-date').textContent  = '📅 ' + n.date;

  const typeEl = document.getElementById('nm-type');
  typeEl.textContent  = n.type;
  typeEl.style.background = n.bg;
  typeEl.style.color      = n.clr;
  typeEl.style.border     = '1px solid ' + n.clr + '33';

  // Lyen detay
  const lw = document.getElementById('nm-link-wrap');
  lw.innerHTML = n.url
    ? `<a href="${n.url}" class="n-link" style="display:inline-flex">Wè detay →</a>`
    : '';

  // Pye modal
  const foot = document.getElementById('nmFoot');
  foot.innerHTML = `
    <button class="nm-btn del" onclick="deleteFromModal('${n.id}')">🗑️ Efase</button>
    <button class="nm-btn close" onclick="closeModal()">Fèmen</button>
  `;

  document.getElementById('nOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeModal() {
  document.getElementById('nOverlay').classList.remove('open');
  document.body.style.overflow = '';
  currentNotif = null;
}

// ── Efase yon sèl ─────────────────────────────────────────────────
async function deleteOne(id, btnEl) {
  const card = btnEl ? btnEl.closest('.notif-card') : document.querySelector(`.notif-card[data-id="${id}"]`);
  if (!card) return;

  try {
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    const r = await fetch(BASE, { method: 'POST', body: fd });
    const d = await r.json();
    if (d.ok) {
      card.classList.add('removing');
      setTimeout(() => { card.remove(); checkEmpty(); }, 270);
      showToast('🗑️ Notifikasyon efase');
    }
  } catch(e) { showToast('❌ Erè koneksyon', true); }
}

// ── Efase depi modal ──────────────────────────────────────────────
async function deleteFromModal(id) {
  closeModal();
  await deleteOne(id, null);
}

// ── Efase tout ────────────────────────────────────────────────────
async function deleteAll() {
  if (!confirm('Efase tout notifikasyon yo?')) return;
  try {
    const fd = new FormData();
    fd.append('action', 'delete_all');
    const r = await fetch(BASE, { method: 'POST', body: fd });
    const d = await r.json();
    if (d.ok) {
      document.querySelectorAll('.notif-card').forEach((c, i) => {
        setTimeout(() => c.classList.add('removing'), i * 40);
      });
      setTimeout(() => {
        document.getElementById('notifList').innerHTML = '';
        checkEmpty(true);
        showToast('🗑️ Tout notifikasyon efase');
      }, 300);
    }
  } catch(e) { showToast('❌ Erè koneksyon', true); }
}

// ── Filtre tabs ───────────────────────────────────────────────────
function filterTab(type, btn) {
  document.querySelectorAll('.ntab').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');

  let vis = 0;
  document.querySelectorAll('.notif-card').forEach(card => {
    const isRead = card.dataset.read === '1';
    const show =
      type === 'all' ? true :
      type === 'unread' ? !isRead :
      isRead;
    card.style.display = show ? '' : 'none';
    if (show) vis++;
  });

  document.getElementById('emptyFilter').style.display = vis === 0 ? 'block' : 'none';
}

// ── Verifye si lis vid ────────────────────────────────────────────
function checkEmpty(force = false) {
  const list = document.getElementById('notifList');
  if (!list) return;
  const remaining = list.querySelectorAll('.notif-card:not(.removing)').length;
  if (remaining === 0 || force) {
    list.innerHTML = '';
    list.closest('.notif-wrap').innerHTML += `
      <div class="notif-empty">
        <div class="e-ico">🔕</div>
        <h3>Okenn notifikasyon</h3>
        <p>Lis ou vid kounye a.</p>
      </div>`;
  }
}

// ── Toast ─────────────────────────────────────────────────────────
let toastTimer;
function showToast(msg, err = false) {
  const t = document.getElementById('nToast');
  document.getElementById('nToastMsg').textContent = msg;
  t.style.borderColor = err ? 'rgba(239,68,68,.3)' : 'var(--border)';
  t.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove('show'), 3500);
}

// ── Fèmen modal ak Escape ─────────────────────────────────────────
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeModal();
});
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>