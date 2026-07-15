<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$seller = currentSeller();
$sid    = $seller['id'];

$zones = $db->prepare("SELECT * FROM seller_delivery_zones WHERE seller_id=? ORDER BY created_at DESC");
$zones->execute([$sid]);
$zones = $zones->fetchAll();

$agents = $db->prepare("SELECT * FROM delivery_agents WHERE seller_id=? ORDER BY created_at DESC");
$agents->execute([$sid]);
$agents = $agents->fetchAll();

$pageTitle = 'Livrezon — HorizonStore';
$flash = getFlash();
include __DIR__ . '/../../../frontend/components/header.php';

function esc($s): string { return htmlspecialchars($s ?? '', ENT_QUOTES); }
$statusLabels = [
    'PENDING'  => ['⏳ Ap tann Admin', '#fb8500'],
    'APPROVED' => ['✅ Apwouve', '#06d6a0'],
    'REJECTED' => ['🚫 Rejte', '#ef476f'],
    'SUSPENDED'=> ['⏸ Sispann', '#8385a8'],
];
?>
<style>
.dv-wrap{max-width:1100px;margin:0 auto;padding:32px 20px 70px}
.dv-title{font-size:1.6rem;font-weight:900;margin-bottom:6px;display:flex;align-items:center;gap:10px}
.dv-sub{color:var(--text-muted,#666);font-size:.92rem;margin-bottom:22px}
.dv-tabs{display:flex;gap:8px;margin-bottom:22px;border-bottom:2px solid #eee}
.dv-tab{padding:10px 18px;font-weight:700;font-size:.9rem;cursor:pointer;color:#888;border-bottom:2px solid transparent;margin-bottom:-2px}
.dv-tab.active{color:var(--primary,#4361ee);border-color:var(--primary,#4361ee)}
.dv-panel{display:none}
.dv-panel.active{display:block}
.dv-grid{display:grid;grid-template-columns:340px 1fr;gap:20px;align-items:start}
@media(max-width:800px){.dv-grid{grid-template-columns:1fr}}
.dv-card{background:#fff;border:1.5px solid #eceef5;border-radius:16px;padding:20px;box-shadow:0 4px 20px rgba(0,0,0,.05)}
.dv-card h3{font-size:1rem;font-weight:800;margin-bottom:14px}
.dv-fg{margin-bottom:12px}
.dv-fl{display:block;font-size:.75rem;font-weight:700;color:#666;text-transform:uppercase;letter-spacing:.5px;margin-bottom:5px}
.dv-fi{width:100%;background:#f7f8fc;border:1.5px solid #e4e6f0;border-radius:10px;padding:9px 12px;font-size:.88rem;outline:none}
.dv-fi:focus{border-color:var(--primary,#4361ee)}
.dv-row2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.dv-btn{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;border-radius:10px;font-weight:700;font-size:.87rem;border:none;cursor:pointer;width:100%;justify-content:center}
.dv-btn-p{background:var(--primary,#4361ee);color:#fff}
.dv-list{display:flex;flex-direction:column;gap:12px}
.dv-item{background:#fff;border:1.5px solid #eceef5;border-radius:14px;padding:14px 16px;display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
.dv-item-name{font-weight:800;font-size:.95rem}
.dv-item-meta{font-size:.78rem;color:#888;margin-top:3px}
.dv-badge{font-size:.72rem;font-weight:800;padding:4px 10px;border-radius:20px;color:#fff}
.dv-actions{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}
.dv-btn-sm{padding:5px 12px;font-size:.75rem;border-radius:8px;border:1.5px solid #e4e6f0;background:#fff;cursor:pointer;font-weight:700}
.dv-zone-check{display:flex;align-items:center;gap:8px;padding:7px 10px;background:#f7f8fc;border-radius:8px;margin-bottom:6px;font-size:.85rem}
.dv-empty{text-align:center;padding:40px 20px;color:#999}
.dv-code-box{background:#0f172a;color:#4cc9f0;font-family:monospace;padding:10px 14px;border-radius:10px;font-size:.85rem;margin-top:6px;display:inline-block}
</style>

<div class="dv-wrap">
  <div class="dv-title">🚚 Jesyon Livrezon</div>
  <div class="dv-sub">Jere zòn livrezon ou ak ajan livrezon ou yo (Agent Livraison_HS).</div>

  <?php if ($flash): ?>
    <div style="padding:12px 16px;border-radius:10px;margin-bottom:18px;font-weight:600;font-size:.88rem;
      background:<?= $flash['type']==='success'?'#e6faf3':'#fdeaea' ?>;
      color:<?= $flash['type']==='success'?'#06a877':'#d6293e' ?>">
      <?= esc($flash['msg']) ?>
    </div>
  <?php endif; ?>

  <div class="dv-tabs">
    <div class="dv-tab active" data-tab="zones" onclick="dvTab('zones')">📍 Zòn Livrezon</div>
    <div class="dv-tab" data-tab="agents" onclick="dvTab('agents')">🧑‍✈️ Ajan Livrezon</div>
  </div>

  <!-- ══ ZONES ══ -->
  <div class="dv-panel active" id="panel-zones">
    <div class="dv-grid">
      <div class="dv-card">
        <h3>➕ Ajoute yon Zòn</h3>
        <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php">
          <input type="hidden" name="action" value="zone_add">
          <div class="dv-fg">
            <label class="dv-fl">Non Zòn *</label>
            <input class="dv-fi" name="name" placeholder="Egzanp: Pòtoprens Downtown" required>
          </div>
          <div class="dv-row2">
            <div class="dv-fg">
              <label class="dv-fl">Depatman</label>
              <input class="dv-fi" name="department" placeholder="Lwès">
            </div>
            <div class="dv-fg">
              <label class="dv-fl">Vil</label>
              <input class="dv-fi" name="city" placeholder="Pòtoprens">
            </div>
          </div>
          <div class="dv-fg">
            <label class="dv-fl">Frè Livrezon (HTG)</label>
            <input class="dv-fi" type="number" step="0.01" min="0" name="delivery_fee" placeholder="0.00">
          </div>
          <div class="dv-fg">
            <label class="dv-fl">Nòt</label>
            <input class="dv-fi" name="notes" placeholder="Detay adisyonèl...">
          </div>
          <button class="dv-btn dv-btn-p" type="submit">✅ Ajoute Zòn</button>
        </form>
      </div>

      <div class="dv-list">
        <?php if (!$zones): ?>
          <div class="dv-empty">🗺️ Ou poko ajoute okenn zòn livrezon.</div>
        <?php endif; ?>
        <?php foreach ($zones as $z): ?>
          <div class="dv-item">
            <div>
              <div class="dv-item-name"><?= esc($z['name']) ?></div>
              <div class="dv-item-meta">
                <?= esc($z['city'] ?: '') ?><?= $z['department'] ? ' — '.esc($z['department']) : '' ?>
                <?php if ($z['delivery_fee'] > 0): ?> · <?= number_format($z['delivery_fee'],2) ?> HTG<?php endif; ?>
              </div>
              <?php if ($z['notes']): ?><div class="dv-item-meta"><?= esc($z['notes']) ?></div><?php endif; ?>
              <div class="dv-actions">
                <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" style="display:inline">
                  <input type="hidden" name="action" value="zone_toggle">
                  <input type="hidden" name="zone_id" value="<?= esc($z['id']) ?>">
                  <input type="hidden" name="active" value="<?= $z['is_active'] ? 0 : 1 ?>">
                  <button class="dv-btn-sm" type="submit"><?= $z['is_active'] ? '⏸ Dezaktive' : '▶️ Aktive' ?></button>
                </form>
                <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" style="display:inline" onsubmit="return confirm('Efase zòn sa a?')">
                  <input type="hidden" name="action" value="zone_delete">
                  <input type="hidden" name="zone_id" value="<?= esc($z['id']) ?>">
                  <button class="dv-btn-sm" type="submit">🗑️ Efase</button>
                </form>
              </div>
            </div>
            <span class="dv-badge" style="background:<?= $z['is_active'] ? '#06d6a0' : '#8385a8' ?>"><?= $z['is_active'] ? 'Aktif' : 'Inaktif' ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- ══ AGENTS ══ -->
  <div class="dv-panel" id="panel-agents">
    <div class="dv-grid">
      <div class="dv-card">
        <h3>➕ Kreye yon Ajan Livrezon</h3>
        <p style="font-size:.78rem;color:#888;margin-bottom:12px">Ajan an ap bezwen apwobasyon Admin anvan li ka konekte sou HorizonStore ak yon Kòd Ajan otomatik.</p>
        <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" enctype="multipart/form-data">
          <input type="hidden" name="action" value="agent_create">
          <div class="dv-row2">
            <div class="dv-fg">
              <label class="dv-fl">Prenon *</label>
              <input class="dv-fi" name="first_name" required>
            </div>
            <div class="dv-fg">
              <label class="dv-fl">Non *</label>
              <input class="dv-fi" name="last_name" required>
            </div>
          </div>
          <div class="dv-row2">
            <div class="dv-fg">
              <label class="dv-fl">Telefòn *</label>
              <input class="dv-fi" name="phone" required>
            </div>
            <div class="dv-fg">
              <label class="dv-fl">WhatsApp</label>
              <input class="dv-fi" name="whatsapp">
            </div>
          </div>
          <div class="dv-row2">
            <div class="dv-fg">
              <label class="dv-fl">Tip Machin</label>
              <input class="dv-fi" name="vehicle_type" placeholder="Moto, Machin...">
            </div>
            <div class="dv-fg">
              <label class="dv-fl">Plak Machin</label>
              <input class="dv-fi" name="vehicle_plate" placeholder="AA-1234">
            </div>
          </div>
          <div class="dv-fg">
            <label class="dv-fl">Foto Kat Idantite Ajan an</label>
            <input class="dv-fi" type="file" name="id_card_photo" accept="image/*">
          </div>
          <?php if ($zones): ?>
          <div class="dv-fg">
            <label class="dv-fl">Zòn Ajan an ka Livre</label>
            <?php foreach ($zones as $z): ?>
              <label class="dv-zone-check"><input type="checkbox" name="zone_ids[]" value="<?= esc($z['id']) ?>"> <?= esc($z['name']) ?></label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <button class="dv-btn dv-btn-p" type="submit">📤 Voye Demann bay Admin</button>
        </form>
      </div>

      <div class="dv-list">
        <?php if (!$agents): ?>
          <div class="dv-empty">🧑‍✈️ Ou poko gen okenn ajan livrezon.</div>
        <?php endif; ?>
        <?php foreach ($agents as $a):
          $st = $statusLabels[$a['status']] ?? ['?','#888']; ?>
          <div class="dv-item">
            <div>
              <div class="dv-item-name"><?= esc($a['first_name'].' '.$a['last_name']) ?></div>
              <div class="dv-item-meta">📞 <?= esc($a['phone']) ?><?= $a['vehicle_plate'] ? ' · 🚗 '.esc($a['vehicle_plate']) : '' ?></div>
              <?php if ($a['status']==='APPROVED' && $a['agent_code']): ?>
                <div class="dv-code-box">Kòd: <?= esc($a['agent_code']) ?></div>
              <?php elseif ($a['status']==='REJECTED' && $a['rejection_reason']): ?>
                <div class="dv-item-meta" style="color:#d6293e">Rezon: <?= esc($a['rejection_reason']) ?></div>
              <?php endif; ?>
              <div class="dv-actions">
                <?php if ($a['status']==='APPROVED'): ?>
                <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" style="display:inline">
                  <input type="hidden" name="action" value="agent_toggle">
                  <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
                  <input type="hidden" name="active" value="<?= $a['is_active'] ? 0 : 1 ?>">
                  <button class="dv-btn-sm" type="submit"><?= $a['is_active'] ? '⏸ Sispann' : '▶️ Reyaktive' ?></button>
                </form>
                <?php endif; ?>
                <form method="POST" action="<?= SITE_URL ?>/seller/backend/delivery.php" style="display:inline" onsubmit="return confirm('Efase ajan sa a?')">
                  <input type="hidden" name="action" value="agent_delete">
                  <input type="hidden" name="agent_id" value="<?= esc($a['id']) ?>">
                  <button class="dv-btn-sm" type="submit">🗑️ Efase</button>
                </form>
              </div>
            </div>
            <span class="dv-badge" style="background:<?= $st[1] ?>"><?= $st[0] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
function dvTab(name){
  document.querySelectorAll('.dv-tab').forEach(t=>t.classList.toggle('active', t.dataset.tab===name));
  document.querySelectorAll('.dv-panel').forEach(p=>p.classList.toggle('active', p.id==='panel-'+name));
  location.hash = name;
}
if (location.hash === '#agents') dvTab('agents');
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>
