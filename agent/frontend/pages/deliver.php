<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAgent();
$agent = currentAgent();
$db = getDB();

$id = $_GET['id'] ?? '';
$d = $db->prepare("
    SELECT od.*, o.order_number, o.ship_full_name, o.ship_phone, o.ship_address, o.ship_city, o.total
    FROM order_deliveries od JOIN orders o ON o.id=od.order_id
    WHERE od.id=? AND od.agent_id=?");
$d->execute([$id, $agent['id']]);
$d = $d->fetch();

if (!$d) { header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php"); exit; }

$isDone = $d['status'] === 'DELIVERED';
$flash = getFlash();
function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Konplete Livrezon — Ajan HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:#f0f2f8;color:#1a1c2e;min-height:100vh;padding-bottom:60px}
.top{background:#0f172a;color:#fff;padding:16px 20px;display:flex;align-items:center;gap:10px}
.top a{color:#8ea3ff;text-decoration:none;font-weight:700;font-size:13px}
.wrap{max-width:560px;margin:0 auto;padding:18px 16px}
.ord-card{background:#fff;border-radius:14px;padding:14px 16px;margin-bottom:18px;font-size:12.5px;color:#555;line-height:1.7;box-shadow:0 4px 16px rgba(0,0,0,.05)}
.ord-card b{color:#1a1c2e;font-size:14px}
.flash{padding:12px 15px;border-radius:12px;margin-bottom:16px;font-size:13px;font-weight:700}
.flash.success{background:#e6faf3;color:#06a877}
.flash.error{background:#fdeaea;color:#d6293e}
.step{background:#fff;border-radius:16px;padding:16px;margin-bottom:14px;box-shadow:0 4px 16px rgba(0,0,0,.05)}
.step h3{font-size:13.5px;font-weight:800;margin-bottom:10px;display:flex;align-items:center;gap:7px}
.fl{display:block;font-size:11px;font-weight:800;color:#4a4c6a;text-transform:uppercase;margin-bottom:6px}
.fi{width:100%;background:#f7f8fc;border:1.5px solid #e4e6f0;border-radius:10px;padding:11px 13px;font-size:14px;margin-bottom:10px}
.mode-tabs{display:flex;gap:8px;margin-bottom:10px}
.mode-tab{flex:1;text-align:center;padding:8px;border-radius:9px;background:#f7f8fc;border:1.5px solid #e4e6f0;font-size:12px;font-weight:700;cursor:pointer}
.mode-tab.active{background:#4361ee;color:#fff;border-color:#4361ee}
.cam-box{display:none}
.cam-box.active{display:block}
video,canvas.preview-canvas{width:100%;border-radius:12px;background:#000;display:block}
.preview-img{width:100%;border-radius:12px;display:none;margin-top:8px}
.mini-btn{padding:9px 14px;border-radius:9px;border:none;font-weight:800;font-size:12.5px;cursor:pointer;margin-top:8px;margin-right:6px}
.mini-btn.p{background:#4361ee;color:#fff}
.mini-btn.g{background:#f0f2f8;color:#4a4c6a}
.ok-tag{color:#06a877;font-weight:800;font-size:12px;margin-top:6px;display:none}
#sigPad{width:100%;height:160px;background:#f7f8fc;border:1.5px dashed #c7c9dd;border-radius:12px;touch-action:none}
.submit-btn{width:100%;padding:15px;border:none;border-radius:14px;background:#06d6a0;color:#fff;font-weight:900;font-size:15px;cursor:pointer;margin-top:10px}
.done-photos{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.done-photos img{width:100%;border-radius:10px}
.done-badge{background:#e6faf3;color:#06a877;padding:12px;border-radius:12px;font-weight:800;text-align:center;margin-bottom:14px}
</style>
</head>
<body>
<div class="top"><a href="dashboard.php">← Tounen</a></div>
<div class="wrap">
  <div class="ord-card">
    <b>📦 #<?= esc($d['order_number'] ?: substr($d['order_id'],0,8)) ?></b><br>
    👤 <?= esc($d['ship_full_name'] ?: '—') ?> · 📞 <?= esc($d['ship_phone'] ?: '—') ?><br>
    📍 <?= esc($d['ship_address'] ?: '') ?><?= $d['ship_city'] ? ', '.esc($d['ship_city']) : '' ?><br>
    💰 <?= number_format((float)$d['total'],2) ?> HTG
  </div>

  <?php if ($flash): ?><div class="flash <?= esc($flash['type']) ?>"><?= esc($flash['msg']) ?></div><?php endif; ?>

  <?php if ($isDone): ?>
    <div class="done-badge">✅ Livrezon sa a konplete nan <?= date('d/m/Y H:i', strtotime($d['delivered_at'])) ?></div>
    <div class="step">
      <h3>🚗 Plak Machin</h3>
      <div><?= esc($d['vehicle_plate']) ?></div>
    </div>
    <div class="step">
      <h3>🖼️ Foto Prèv</h3>
      <div class="done-photos">
        <?php if ($d['agent_id_card_photo']): ?><img src="<?= esc($d['agent_id_card_photo']) ?>" alt="ID Ajan"><?php endif; ?>
        <?php if ($d['product_in_hand_photo']): ?><img src="<?= esc($d['product_in_hand_photo']) ?>" alt="Pwodui"><?php endif; ?>
        <?php if ($d['client_id_card_photo']): ?><img src="<?= esc($d['client_id_card_photo']) ?>" alt="ID Kliyan"><?php endif; ?>
      </div>
    </div>
    <?php if ($d['client_signature']): ?>
    <div class="step">
      <h3>✍️ Siyati Kliyan</h3>
      <img class="preview-img" style="display:block" src="<?= esc($d['client_signature']) ?>" alt="Siyati">
    </div>
    <?php endif; ?>

  <?php else: ?>
    <form id="deliverForm" method="POST" action="../../backend/deliver.php">
      <input type="hidden" name="delivery_id" value="<?= esc($d['id']) ?>">
      <input type="hidden" name="agent_id_card_photo_data" id="agentIdData">
      <input type="hidden" name="product_in_hand_photo_data" id="productData">
      <input type="hidden" name="client_id_card_photo_data" id="clientIdData">
      <input type="hidden" name="client_signature_data" id="signatureData">

      <div class="step">
        <h3>🚗 1. Plak Vehikil ak Foto Kat Idantite Ajan an</h3>
        <label class="fl">Plak Machin/Moto</label>
        <input class="fi" name="vehicle_plate" placeholder="Egzanp: AA-1234" required value="<?= esc($d['vehicle_plate'] ?? '') ?>">
        <div data-photo="agentId"></div>
      </div>

      <div class="step">
        <h3>📷 2. Foto Pwodui a nan Men Ajan an</h3>
        <div data-photo="product"></div>
      </div>

      <div class="step">
        <h3>🪪 3. Foto Kat Idantite Kliyan an</h3>
        <label class="fl">Non Kliyan Konfime (opsyonèl)</label>
        <input class="fi" name="client_name_confirmed" placeholder="Non konplè kliyan an">
        <div data-photo="clientId"></div>
      </div>

      <div class="step">
        <h3>✍️ 4. Siyati Elektwonik Kliyan an</h3>
        <canvas id="sigPad"></canvas>
        <button type="button" class="mini-btn g" onclick="clearSig()">🧹 Efase Siyati</button>
        <div class="ok-tag" id="sig-ok">✅ Siyati anrejistre</div>
      </div>

      <button class="submit-btn" type="submit">✅ Konplete Livrezon</button>
    </form>
  <?php endif; ?>
</div>

<script>
// ══ Photo capture widget (kamera oswa enpòte) ══
function buildPhotoWidget(container, key, hiddenInputId) {
  container.innerHTML = `
    <div class="mode-tabs">
      <div class="mode-tab active" data-m="cam">📷 Kamera</div>
      <div class="mode-tab" data-m="imp">📁 Enpòte</div>
    </div>
    <div class="cam-box active" data-b="cam">
      <video autoplay playsinline muted></video>
      <button type="button" class="mini-btn p" data-a="start">🎥 Louvri Kamera</button>
      <button type="button" class="mini-btn g" data-a="snap" style="display:none">📸 Pran Foto</button>
      <button type="button" class="mini-btn g" data-a="retake" style="display:none">🔄 Reprann</button>
    </div>
    <div class="cam-box" data-b="imp">
      <input class="fi" type="file" accept="image/*" data-a="file">
    </div>
    <canvas class="preview-canvas" style="display:none"></canvas>
    <img class="preview-img">
    <div class="ok-tag">✅ Foto anrejistre</div>
  `;
  const tabs   = container.querySelectorAll('.mode-tab');
  const boxes  = container.querySelectorAll('.cam-box');
  const video  = container.querySelector('video');
  const canvas = container.querySelector('.preview-canvas');
  const img    = container.querySelector('.preview-img');
  const okTag  = container.querySelector('.ok-tag');
  const hidden = document.getElementById(hiddenInputId);
  let stream = null;

  tabs.forEach(t => t.addEventListener('click', () => {
    tabs.forEach(x=>x.classList.remove('active'));
    t.classList.add('active');
    boxes.forEach(b => b.classList.toggle('active', b.dataset.b === t.dataset.m));
    stopStream();
  }));

  function stopStream(){ if(stream){ stream.getTracks().forEach(tr=>tr.stop()); stream=null; } }

  container.querySelector('[data-a="start"]').addEventListener('click', async () => {
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      video.srcObject = stream;
      video.style.display = 'block';
      container.querySelector('[data-a="start"]').style.display = 'none';
      container.querySelector('[data-a="snap"]').style.display = 'inline-block';
    } catch(e) { alert('Pa ka jwenn aksè kamera a. Eseye enpòte yon foto pito.'); }
  });

  container.querySelector('[data-a="snap"]').addEventListener('click', () => {
    canvas.width = video.videoWidth; canvas.height = video.videoHeight;
    canvas.getContext('2d').drawImage(video, 0, 0);
    hidden.value = canvas.toDataURL('image/jpeg', 0.85);
    img.src = hidden.value; img.style.display='block';
    video.style.display='none';
    stopStream();
    container.querySelector('[data-a="snap"]').style.display='none';
    container.querySelector('[data-a="retake"]').style.display='inline-block';
    okTag.style.display='block';
  });

  container.querySelector('[data-a="retake"]').addEventListener('click', () => {
    img.style.display='none'; okTag.style.display='none'; hidden.value='';
    container.querySelector('[data-a="retake"]').style.display='none';
    container.querySelector('[data-a="start"]').style.display='inline-block';
  });

  container.querySelector('[data-a="file"]').addEventListener('change', (e) => {
    const file = e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (ev) => {
      hidden.value = ev.target.result;
      img.src = ev.target.result; img.style.display='block';
      okTag.style.display='block';
    };
    reader.readAsDataURL(file);
  });
}

document.querySelectorAll('[data-photo]').forEach(el => {
  const key = el.dataset.photo;
  const hiddenId = key === 'agentId' ? 'agentIdData' : key === 'product' ? 'productData' : 'clientIdData';
  buildPhotoWidget(el, key, hiddenId);
});

// ══ Signature pad ══
const sigCanvas = document.getElementById('sigPad');
if (sigCanvas) {
  const ctx = sigCanvas.getContext('2d');
  function resizeSig(){
    const ratio = window.devicePixelRatio || 1;
    sigCanvas.width = sigCanvas.clientWidth * ratio;
    sigCanvas.height = sigCanvas.clientHeight * ratio;
    ctx.scale(ratio, ratio);
    ctx.lineWidth = 2.4; ctx.lineCap='round'; ctx.strokeStyle='#0f172a';
  }
  resizeSig();
  let drawing=false, hasDrawn=false;
  function pos(e){
    const r = sigCanvas.getBoundingClientRect();
    const p = e.touches ? e.touches[0] : e;
    return { x: p.clientX - r.left, y: p.clientY - r.top };
  }
  function start(e){ drawing=true; hasDrawn=true; const p=pos(e); ctx.beginPath(); ctx.moveTo(p.x,p.y); e.preventDefault(); }
  function move(e){ if(!drawing) return; const p=pos(e); ctx.lineTo(p.x,p.y); ctx.stroke(); e.preventDefault(); }
  function end(){ drawing=false; if(hasDrawn){ document.getElementById('signatureData').value = sigCanvas.toDataURL('image/png'); document.getElementById('sig-ok').style.display='block'; } }
  sigCanvas.addEventListener('mousedown', start); sigCanvas.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
  sigCanvas.addEventListener('touchstart', start); sigCanvas.addEventListener('touchmove', move); sigCanvas.addEventListener('touchend', end);
}
function clearSig(){
  if (!sigCanvas) return;
  const ctx = sigCanvas.getContext('2d');
  ctx.clearRect(0,0,sigCanvas.width,sigCanvas.height);
  document.getElementById('signatureData').value='';
  document.getElementById('sig-ok').style.display='none';
}

document.getElementById('deliverForm')?.addEventListener('submit', function(e){
  const sig = document.getElementById('signatureData').value;
  if (!sig) { e.preventDefault(); alert('Tanpri fè kliyan an siyen anvan ou soumèt.'); }
});
</script>
</body>
</html>
