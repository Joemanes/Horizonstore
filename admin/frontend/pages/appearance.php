<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();

$db   = getDB();
$user = currentUser();

function logAdmin(string $action, string $tt, string $tid, string $det = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $action, $tt, $tid, $det, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

// ── Asire tab la egziste (premye fwa) ─────────────────────────
try {
    $db->exec("CREATE TABLE IF NOT EXISTS site_appearance (
        id INT NOT NULL,
        brand_dark VARCHAR(7) NOT NULL DEFAULT '#1a4d80',
        brand_light VARCHAR(7) NOT NULL DEFAULT '#2770c8',
        brand_bg_image VARCHAR(500) DEFAULT NULL,
        brand_overlay_opacity INT NOT NULL DEFAULT 55,
        updated_by VARCHAR(64) DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("INSERT IGNORE INTO site_appearance (id, brand_dark, brand_light) VALUES (1, '#1a4d80', '#2770c8')");
    // Si tab la te deja egziste (enstalasyon pi ansyen), ajoute kolòn ki manke yo san danje.
    try { $db->exec("ALTER TABLE site_appearance ADD COLUMN brand_bg_image VARCHAR(500) DEFAULT NULL"); } catch (\Exception $e) {}
    try { $db->exec("ALTER TABLE site_appearance ADD COLUMN brand_overlay_opacity INT NOT NULL DEFAULT 55"); } catch (\Exception $e) {}
} catch (\Exception $e) {}

$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_theme') {
        $dark  = trim($_POST['brand_dark']  ?? '');
        $light = trim($_POST['brand_light'] ?? '');
        $hexOk = '/^#[0-9a-fA-F]{6}$/';

        if (!preg_match($hexOk, $dark) || !preg_match($hexOk, $light)) {
            $flash = 'erreur:Koulè yo dwe nan fòmat #rrggbb.';
        } else {
            $db->prepare("UPDATE site_appearance SET brand_dark=?, brand_light=?, updated_by=?, updated_at=NOW() WHERE id=1")
               ->execute([$dark, $light, $user['id']]);
            logAdmin('THEME_UPDATE', 'site_appearance', '1', "dark=$dark light=$light");
            $flash = 'ok:Koulè tèm lan anrejistre — li aplike sou Vandè ak Admin kounye a.';
        }
    }

    if ($action === 'reset_theme') {
        $db->prepare("UPDATE site_appearance SET brand_dark='#1a4d80', brand_light='#2770c8', updated_by=?, updated_at=NOW() WHERE id=1")
           ->execute([$user['id']]);
        logAdmin('THEME_RESET', 'site_appearance', '1', 'reset to default');
        $flash = 'ok:Koulè tèm lan retounen nan default.';
    }

    if ($action === 'save_bg_image') {
        $opacity = max(0, min(100, (int)($_POST['brand_overlay_opacity'] ?? 55)));
        $newImg  = handleImageUpload('brand_bg_image');

        if ($newImg) {
            $db->prepare("UPDATE site_appearance SET brand_bg_image=?, brand_overlay_opacity=?, updated_by=?, updated_at=NOW() WHERE id=1")
               ->execute([$newImg, $opacity, $user['id']]);
            logAdmin('THEME_BG_UPDATE', 'site_appearance', '1', "img=$newImg opacity=$opacity");
            $flash = 'ok:Foto background sidebar la anrejistre!';
        } else {
            // Pa gen nouvo foto — sèlman opasite a chanje pètèt
            $db->prepare("UPDATE site_appearance SET brand_overlay_opacity=?, updated_by=?, updated_at=NOW() WHERE id=1")
               ->execute([$opacity, $user['id']]);
            $flash = 'ok:Opasite vwal la mete ajou.';
        }
    }

    if ($action === 'remove_bg_image') {
        $db->prepare("UPDATE site_appearance SET brand_bg_image=NULL, updated_by=?, updated_at=NOW() WHERE id=1")
           ->execute([$user['id']]);
        logAdmin('THEME_BG_REMOVE', 'site_appearance', '1', 'background image removed');
        $flash = 'ok:Foto background retire — sidebar la retounen nan koulè yo.';
    }

    header("Location: appearance.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

$colors     = getThemeColors();
$brandDark  = $colors['brand_dark'];
$brandLight = $colors['brand_light'];
$bgImage    = $colors['brand_bg_image'] ?? null;
$bgOpacity  = (int)($colors['brand_overlay_opacity'] ?? 55);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Aparans &amp; Koulè — Admin HorizonStore</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--r:14px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx);min-height:100vh}
.wrap{max-width:980px;margin:0 auto;padding:24px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.4rem;font-weight:800}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--rs);font-size:.83rem;font-weight:700;color:var(--tx2);text-decoration:none;transition:all .15s}
.back-btn:hover{border-color:var(--blue);color:var(--blue)}
.flash-bar{padding:12px 20px;border-radius:var(--rs);margin-bottom:20px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}
.card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:22px;margin-bottom:20px;box-shadow:var(--shadow-sm)}
.card h2{font-size:1rem;font-weight:800;margin-bottom:6px}
.card .sub{font-size:.82rem;color:var(--tx3);margin-bottom:18px;line-height:1.5}
.cpick-row{display:flex;flex-wrap:wrap;gap:24px;margin-bottom:20px}
.cpick{flex:1;min-width:220px}
.cpick label{display:block;font-size:.78rem;font-weight:700;color:var(--tx2);margin-bottom:8px}
.cpick-box{display:flex;align-items:center;gap:10px;background:var(--s2);border:1.5px solid var(--b1);border-radius:10px;padding:8px 10px}
.cpick-box input[type=color]{width:38px;height:38px;border:none;border-radius:8px;cursor:pointer;background:none;padding:0}
.cpick-box input[type=text]{flex:1;border:none;background:none;font-family:'JetBrains Mono',monospace;font-size:.88rem;color:var(--tx);outline:none;text-transform:lowercase}
.preview{border-radius:var(--r);overflow:hidden;border:1px solid var(--b1);display:flex;min-height:200px}
.pv-side{width:140px;flex-shrink:0;background:var(--pv-dark);padding:16px 12px;display:flex;flex-direction:column;gap:10px}
.pv-logo{width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,var(--pv-dark),var(--pv-light));border:1px solid rgba(255,255,255,.25)}
.pv-navitem{font-size:.7rem;color:rgba(255,255,255,.55);padding:7px 8px;border-radius:7px;font-weight:600}
.pv-navitem.active{color:#fff;background:var(--pv-light)}
.pv-main{flex:1;background:#f8fafc;padding:18px}
.pv-card{background:linear-gradient(135deg,var(--pv-dark),var(--pv-light));border-radius:12px;padding:16px;color:#fff;margin-bottom:14px;max-width:260px}
.pv-card .l{font-size:.7rem;opacity:.85}
.pv-card .v{font-size:1.3rem;font-weight:800;margin-top:4px}
.pv-btn{display:inline-block;background:var(--pv-light);color:#fff;padding:8px 16px;border-radius:8px;font-size:.8rem;font-weight:700}
.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;border-radius:9px;font-size:.85rem;font-weight:700;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:all .15s}
.btn-blue{background:var(--blue);color:#fff} .btn-blue:hover{opacity:.9}
.btn-gray{background:var(--s2);border:1px solid var(--b2);color:var(--tx2)} .btn-gray:hover{border-color:var(--blue);color:var(--blue)}
.actions{display:flex;gap:10px;margin-top:20px}
.note{font-size:.78rem;color:var(--tx3);margin-top:14px;line-height:1.6;background:var(--s2);border-radius:10px;padding:12px 14px}
</style>
</head>
<body>
<div class="wrap">

  <div class="page-header">
    <div style="display:flex;align-items:center;gap:12px">
      <a href="index.php" class="back-btn">← Admin</a>
      <h1 class="page-title">🎨 Aparans &amp; Koulè</h1>
    </div>
  </div>

  <?php if ($flash):
      [$ftype, $fmsg] = array_pad(explode(':', $flash, 2), 2, '');
  ?>
  <div class="flash-bar <?= $ftype === 'ok' ? 'flash-ok' : 'flash-er' ?>"><?= esc($fmsg ?: $flash) ?></div>
  <?php endif; ?>

  <form method="POST" id="theme-form">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="save_theme">

    <div class="card">
      <h2>Koulè Mak Sit la (Brand Color)</h2>
      <div class="sub">Sa a kontwole sidebar, bouton prensipal yo, ak kat balans yo nan toulède dashboard — <strong>Vandè</strong> ak <strong>Admin</strong>. Yon sèl chanjman isit la aplike toupatou.</div>

      <div class="cpick-row">
        <div class="cpick">
          <label>Koulè Fonse</label>
          <div class="cpick-box">
            <input type="color" id="pick-dark" value="<?= esc($brandDark) ?>" oninput="hsSyncFromPicker('dark')">
            <input type="text" id="hex-dark" name="brand_dark" value="<?= esc($brandDark) ?>" maxlength="7" oninput="hsSyncFromHex('dark')">
          </div>
        </div>
        <div class="cpick">
          <label>Koulè Klè / Aksan</label>
          <div class="cpick-box">
            <input type="color" id="pick-light" value="<?= esc($brandLight) ?>" oninput="hsSyncFromPicker('light')">
            <input type="text" id="hex-light" name="brand_light" value="<?= esc($brandLight) ?>" maxlength="7" oninput="hsSyncFromHex('light')">
          </div>
        </div>
      </div>

      <label style="display:block;font-size:.78rem;font-weight:700;color:var(--tx2);margin-bottom:8px">Apèsi</label>
      <div class="preview" id="hs-preview" style="--pv-dark:<?= esc($brandDark) ?>;--pv-light:<?= esc($brandLight) ?>">
        <div class="pv-side">
          <div class="pv-logo"></div>
          <div class="pv-navitem active">Pòtfèy</div>
          <div class="pv-navitem">Pwodui</div>
          <div class="pv-navitem">Kòmann</div>
        </div>
        <div class="pv-main">
          <div class="pv-card"><div class="l">🇭🇹 Kont Goud (HTG)</div><div class="v">12,450.00 HTG</div></div>
          <span class="pv-btn">📤 Voye Demann</span>
        </div>
      </div>

      <div class="actions">
        <button type="submit" class="btn btn-blue">💾 Anrejistre Koulè</button>
        <button type="submit" form="reset-form" class="btn btn-gray">↺ Default</button>
      </div>

      <div class="note">
        ℹ️ Nou pa retouche kèk lòt koulè ki itilize pou rezon fonksyonèl (egzanp: vèt pou "apwouve", wouj pou "danje", oranj pou "annatant") — sa yo rete fiks pou yo ka toujou klè. Sètman koulè "mak" prensipal la (sidebar, bouton, kat balans) swiv chwa ou fè isit la.
      </div>
    </div>
  </form>
  <form method="POST" id="reset-form" style="display:none">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="reset_theme">
  </form>

  <form method="POST" enctype="multipart/form-data" id="bg-form">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="save_bg_image">

    <div class="card">
      <h2>🖼️ Foto Background Sidebar (opsyonèl)</h2>
      <div class="sub">Ajoute yon foto pou l ranplase koulè fon sidebar la. Yon vwal fonse rete sou li pou tèks blan yo toujou lizib — ou ka regle fòs vwal la anba a. Efase foto a nenpòt lè pou retounen nan koulè yo.</div>

      <?php if ($bgImage): ?>
      <div style="margin-bottom:16px;border-radius:10px;overflow:hidden;border:1px solid var(--b1);max-width:280px;position:relative">
        <img src="<?= esc($bgImage) ?>" style="width:100%;display:block;filter:brightness(<?= 1 - $bgOpacity/200 ?>)" alt="Aktyèl">
        <div style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.55);color:#fff;font-size:.7rem;padding:3px 8px;border-radius:5px">Aktyèl (apèsi)</div>
      </div>
      <?php endif; ?>

      <div class="form-group" style="margin-bottom:16px">
        <label style="display:block;font-size:.78rem;font-weight:700;color:var(--tx2);margin-bottom:8px">
          <?= $bgImage ? 'Ranplase foto a' : 'Chwazi yon foto' ?>
        </label>
        <input type="file" name="brand_bg_image" accept="image/png,image/jpeg,image/webp,image/gif"
               style="display:block;font-size:.83rem;color:var(--tx2)">
        <div style="font-size:.72rem;color:var(--tx3);margin-top:6px">PNG, JPG, WEBP oswa GIF — maks 5MB. Fòma peyizaj (kap laj) mache pi byen.</div>
      </div>

      <div class="form-group" style="margin-bottom:8px">
        <label style="display:flex;justify-content:space-between;font-size:.78rem;font-weight:700;color:var(--tx2);margin-bottom:8px">
          <span>Fòs Vwal Fonse (pou lizibilite tèks)</span>
          <span id="op-val" style="color:var(--blue)"><?= $bgOpacity ?>%</span>
        </label>
        <input type="range" id="op-slider" name="brand_overlay_opacity" min="0" max="90" value="<?= $bgOpacity ?>"
               style="width:100%" oninput="document.getElementById('op-val').textContent=this.value+'%'">
        <div style="display:flex;justify-content:space-between;font-size:.7rem;color:var(--tx3);margin-top:4px">
          <span>0% = foto san vwal</span>
          <span>90% = prèske tou nwa</span>
        </div>
      </div>

      <div class="actions">
        <button type="submit" class="btn btn-blue">💾 Anrejistre Foto/Opasite</button>
        <?php if ($bgImage): ?>
        <button type="submit" form="remove-bg-form" class="btn btn-gray" onclick="return confirm('Efase foto background la?')">🗑️ Efase Foto</button>
        <?php endif; ?>
      </div>
    </div>
  </form>
  <?php if ($bgImage): ?>
  <form method="POST" id="remove-bg-form" style="display:none">
    <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="remove_bg_image">
  </form>
  <?php endif; ?>
</div>

<script>
function hsSyncFromPicker(which){
    var hex = document.getElementById('pick-'+which).value;
    document.getElementById('hex-'+which).value = hex;
    hsApplyPreview();
}
function hsSyncFromHex(which){
    var v = document.getElementById('hex-'+which).value.trim();
    if (/^#[0-9a-fA-F]{6}$/.test(v)) {
        document.getElementById('pick-'+which).value = v;
        hsApplyPreview();
    }
}
function hsApplyPreview(){
    var dark = document.getElementById('hex-dark').value;
    var light = document.getElementById('hex-light').value;
    var pv = document.getElementById('hs-preview');
    if (/^#[0-9a-fA-F]{6}$/.test(dark)) pv.style.setProperty('--pv-dark', dark);
    if (/^#[0-9a-fA-F]{6}$/.test(light)) pv.style.setProperty('--pv-light', light);
}
</script>
</body>
</html>