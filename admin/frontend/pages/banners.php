<?php
ob_start();
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAdmin();
$db = getDB();

$msg = '';
$err = '';

// ── Ajoute kolòn media_type si li pa egziste ──
try {
    $db->exec("CREATE TABLE IF NOT EXISTS banners (
        id        INT AUTO_INCREMENT PRIMARY KEY,
        title     VARCHAR(255) DEFAULT NULL,
        image_url VARCHAR(500) NOT NULL,
        media_type VARCHAR(10) DEFAULT 'image',
        link_url  VARCHAR(500) DEFAULT NULL,
        position  INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    // Ajoute kolòn media_type si ansyen tab la pa gen li
    try { $db->exec("ALTER TABLE banners ADD COLUMN media_type VARCHAR(10) DEFAULT 'image' AFTER image_url"); } catch(Exception $e) {}
} catch(Exception $e) {}

// ── Aksyon POST ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // AJOUTE yon nouvo banner
    if ($action === 'add') {
        $title    = trim($_POST['title'] ?? '');
        $link_url = trim($_POST['link_url'] ?? '');
        $pos      = (int)($_POST['position'] ?? 0);

        if (empty($_FILES['media']['tmp_name'])) {
            $err = 'Ou dwe chwazi yon imaj oswa videyo.';
        } else {
            $file       = $_FILES['media'];
            $imgTypes   = ['image/jpeg','image/png','image/webp','image/gif'];
            $videoTypes = ['video/mp4','video/webm','video/ogg'];
            $allTypes   = array_merge($imgTypes, $videoTypes);

            $detectedType = mime_content_type($file['tmp_name']);
            $isVideo = in_array($detectedType, $videoTypes);
            $isImage = in_array($detectedType, $imgTypes);

            if (!$isImage && !$isVideo) {
                $err = 'Sèlman JPG, PNG, WEBP, GIF (imaj) oswa MP4, WEBM (videyo) ki aksepte.';
            } elseif ($isImage && $file['size'] > 5 * 1024 * 1024) {
                $err = 'Imaj la twò gwo (max 5 MB).';
            } elseif ($isVideo && $file['size'] > 50 * 1024 * 1024) {
                $err = 'Videyo a twò gwo (max 50 MB).';
            } else {
                $bannerDir = UPLOAD_PATH . 'banners/';
                if (!is_dir($bannerDir)) mkdir($bannerDir, 0755, true);
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $prefix   = $isVideo ? 'banner_vid_' : 'banner_';
                $filename = $prefix . uniqid() . '.' . strtolower($ext);
                $dest     = $bannerDir . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $media_url  = UPLOAD_URL . 'banners/' . $filename;
                    $media_type = $isVideo ? 'video' : 'image';
                    $stmt = $db->prepare("INSERT INTO banners (title, image_url, media_type, link_url, position) VALUES (?,?,?,?,?)");
                    $stmt->execute([$title ?: null, $media_url, $media_type, $link_url ?: null, $pos]);
                    $msg = $isVideo ? '✅ Videyo ajoute avèk siksè!' : '✅ Imaj ajoute avèk siksè!';
                } else {
                    $err = 'Echèk upload. Verifye pèmisyon dosye uploads/.';
                }
            }
        }
    }

    // TOGGLE aktif/inaktif
    if ($action === 'toggle') {
        $id = (int)$_POST['id'];
        $db->prepare("UPDATE banners SET is_active = NOT is_active WHERE id=?")->execute([$id]);
        header("Location: banners.php"); exit;
    }

    // EFASE
    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $row = $db->prepare("SELECT image_url FROM banners WHERE id=?");
        $row->execute([$id]);
        $b = $row->fetch();
        if ($b) {
            $path = str_replace(UPLOAD_URL, UPLOAD_PATH, $b['image_url']);
            if (file_exists($path)) @unlink($path);
            $db->prepare("DELETE FROM banners WHERE id=?")->execute([$id]);
        }
        header("Location: banners.php"); exit;
    }
}

// ── Chaje tout banner ──
$banners = $db->query("SELECT * FROM banners ORDER BY position ASC, created_at DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jere Foto & Videyo Piblisite — Admin</title>
<link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/style.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
body{background:var(--dark-1,#0f172a);color:var(--white,#f1f5f9);font-family:var(--font-b,'Inter',sans-serif);padding:0;margin:0}
.page-wrap{max-width:1100px;margin:0 auto;padding:32px 20px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.5rem;font-weight:800;display:flex;align-items:center;gap:10px}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:rgba(255,255,255,.07);border:1px solid var(--border,#1e293b);border-radius:8px;color:var(--gray-lt,#94a3b8);font-size:.84rem;text-decoration:none;transition:all .2s}
.back-btn:hover{border-color:var(--gold,#c9a84c);color:var(--gold,#c9a84c)}
.card{background:var(--dark-2,#1e293b);border:1px solid var(--border,#334155);border-radius:16px;padding:24px;margin-bottom:24px}
.card-title{font-size:1rem;font-weight:700;margin-bottom:18px;color:var(--gold,#c9a84c);display:flex;align-items:center;gap:8px}
.form-group{margin-bottom:16px}
.form-label{display:block;font-size:.82rem;color:var(--gray-lt,#94a3b8);margin-bottom:6px;font-weight:600}
.form-control{width:100%;background:var(--dark-3,#0f172a);border:1px solid var(--border,#334155);border-radius:8px;padding:10px 14px;color:var(--white,#f1f5f9);font-size:.88rem;outline:none;transition:border .2s}
.form-control:focus{border-color:var(--gold,#c9a84c)}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
@media(max-width:600px){.form-row{grid-template-columns:1fr}}

/* Upload zone */
.upload-zone{border:2px dashed var(--border,#334155);border-radius:12px;padding:32px;text-align:center;cursor:pointer;transition:all .2s;position:relative;overflow:hidden}
.upload-zone:hover,.upload-zone.drag{border-color:var(--gold,#c9a84c);background:rgba(201,168,76,.05)}
.upload-zone input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.upload-icon{font-size:2.5rem;margin-bottom:8px}
.upload-text{font-size:.85rem;color:var(--gray-lt,#94a3b8)}
.upload-hint{font-size:.75rem;color:var(--gray,#64748b);margin-top:4px}
.type-pills{display:flex;gap:8px;justify-content:center;margin-top:10px;flex-wrap:wrap}
.type-pill{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:700}
.pill-img{background:rgba(59,130,246,.12);color:#60a5fa;border:1px solid rgba(59,130,246,.25)}
.pill-vid{background:rgba(139,92,246,.12);color:#a78bfa;border:1px solid rgba(139,92,246,.25)}
.preview-wrap{margin-top:12px;display:none}
.preview-wrap img,.preview-wrap video{max-width:100%;max-height:180px;border-radius:8px;display:block;margin:0 auto}

/* Bouton */
.btn-submit{background:var(--gold,#c9a84c);color:#000;border:none;border-radius:10px;padding:11px 28px;font-weight:700;font-size:.9rem;cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:8px}
.btn-submit:hover{opacity:.88;transform:translateY(-1px)}
.alert{padding:12px 16px;border-radius:10px;margin-bottom:20px;font-size:.88rem;font-weight:600}
.alert-success{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:#10b981}
.alert-error{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:#ef4444}

/* Banner grid */
.banner-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px}
.banner-item{background:var(--dark-3,#0f172a);border:1px solid var(--border,#334155);border-radius:12px;overflow:hidden;transition:border .2s}
.banner-item.inactive{opacity:.45;border-style:dashed}
.banner-thumb{width:100%;height:150px;object-fit:cover;display:block}
.banner-video-thumb{width:100%;height:150px;object-fit:cover;display:block;background:#000}
.banner-thumb-placeholder{width:100%;height:150px;background:rgba(255,255,255,.04);display:flex;align-items:center;justify-content:center;font-size:2.5rem;color:var(--gray,#64748b)}
.banner-meta{padding:12px}
.banner-name{font-weight:700;font-size:.88rem;margin-bottom:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.banner-link{font-size:.75rem;color:var(--gray-lt,#94a3b8);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block;margin-bottom:10px}
.banner-actions{display:flex;gap:8px;flex-wrap:wrap}
.btn-sm{padding:6px 12px;border-radius:7px;font-size:.78rem;font-weight:600;cursor:pointer;border:none;display:inline-flex;align-items:center;gap:5px;transition:all .15s}
.btn-toggle{background:rgba(16,185,129,.12);color:#10b981;border:1px solid rgba(16,185,129,.25)}
.btn-toggle.off{background:rgba(148,163,184,.08);color:#94a3b8;border-color:rgba(148,163,184,.2)}
.btn-delete{background:rgba(239,68,68,.1);color:#ef4444;border:1px solid rgba(239,68,68,.25)}
.btn-delete:hover{background:rgba(239,68,68,.2)}
.status-badge{display:inline-block;padding:2px 8px;border-radius:20px;font-size:.7rem;font-weight:700;margin-bottom:6px}
.badge-on{background:rgba(16,185,129,.15);color:#10b981}
.badge-off{background:rgba(148,163,184,.1);color:#94a3b8}
.media-badge{display:inline-block;padding:2px 8px;border-radius:20px;font-size:.68rem;font-weight:700;margin-left:6px}
.media-img{background:rgba(59,130,246,.12);color:#60a5fa}
.media-vid{background:rgba(139,92,246,.12);color:#a78bfa}
.video-play-overlay{position:relative}
.video-play-overlay::after{content:'▶';position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);font-size:2rem;color:rgba(255,255,255,.9);text-shadow:0 2px 8px rgba(0,0,0,.7);pointer-events:none}
.empty-state{text-align:center;padding:48px 20px;color:var(--gray,#64748b)}
.empty-icon{font-size:3rem;margin-bottom:12px}
</style>
</head>
<body>
<div class="page-wrap">

  <div class="page-header">
    <div class="page-title">🖼️ Foto & Videyo Piblisite</div>
    <a href="<?= SITE_URL ?>/admin/frontend/pages/dashboard.php" class="back-btn"><i class="fas fa-arrow-left"></i> Retounen Admin</a>
  </div>

  <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

  <!-- FÒMILÈ AJOUTE -->
  <div class="card">
    <div class="card-title"><i class="fas fa-plus-circle"></i> Ajoute Nouvo Piblisite</div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="action" value="add">

      <div class="form-group">
        <label class="form-label">Imaj oswa Videyo <span style="color:#ef4444">*</span></label>
        <div class="upload-zone" id="uploadZone">
          <input type="file" name="media" id="mediaInput" accept="image/*,video/mp4,video/webm,video/ogg">
          <div id="uploadContent">
            <div class="upload-icon">🖼️🎬</div>
            <div class="upload-text">Klike oswa glise fichye ou isit</div>
            <div class="type-pills">
              <span class="type-pill pill-img">📷 JPG PNG WEBP GIF — max 5MB</span>
              <span class="type-pill pill-vid">🎬 MP4 WEBM — max 50MB</span>
            </div>
            <div class="upload-hint" style="margin-top:8px">Rekòmande: 1920×600px pou imaj, 1920×600 pou videyo</div>
          </div>
          <div class="preview-wrap" id="previewWrap">
            <img id="imgPreview" src="" alt="" style="display:none">
            <video id="vidPreview" controls muted style="display:none"></video>
            <div id="previewLabel" style="font-size:.78rem;color:var(--gold,#c9a84c);margin-top:8px;font-weight:600"></div>
          </div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Tit (opsyonèl)</label>
          <input type="text" name="title" class="form-control" placeholder="Ex: Promo Fèt, Nouvo Koleksyon…">
        </div>
        <div class="form-group">
          <label class="form-label">Lyen klika (opsyonèl)</label>
          <input type="text" name="link_url" class="form-control" placeholder="Ex: /products.php?flash=1">
          <small style="color:var(--gray,#64748b);font-size:.72rem">Pa nesesè pou videyo</small>
        </div>
      </div>

      <div class="form-group" style="max-width:180px">
        <label class="form-label">Lòd afichaj</label>
        <input type="number" name="position" class="form-control" value="0" min="0" max="99">
        <small style="color:var(--gray,#64748b);font-size:.75rem">0 = premye, 1 = dezyèm…</small>
      </div>

      <button type="submit" class="btn-submit" id="submitBtn">
        <i class="fas fa-upload"></i> Ajoute
      </button>
    </form>
  </div>

  <!-- LISTA BANNER YO -->
  <div class="card">
    <div class="card-title"><i class="fas fa-images"></i> Piblisite Aktyèl (<?= count($banners) ?>)</div>

    <?php if (empty($banners)): ?>
    <div class="empty-state">
      <div class="empty-icon">🖼️</div>
      <p>Pa gen piblisite ankò.</p>
      <p style="font-size:.82rem;margin-top:4px">Ajoute premye foto oswa videyo ou a pi wo a!</p>
    </div>
    <?php else: ?>
    <div class="banner-grid">
      <?php foreach($banners as $b):
        $isVideo = ($b['media_type'] ?? 'image') === 'video';
      ?>
      <div class="banner-item <?= $b['is_active'] ? '' : 'inactive' ?>">

        <?php if($isVideo): ?>
        <div class="video-play-overlay">
          <video class="banner-video-thumb" muted preload="metadata">
            <source src="<?= htmlspecialchars($b['image_url']) ?>" type="video/mp4">
          </video>
        </div>
        <?php elseif($b['image_url']): ?>
        <img src="<?= htmlspecialchars($b['image_url']) ?>" class="banner-thumb" alt="banner">
        <?php else: ?>
        <div class="banner-thumb-placeholder">🖼️</div>
        <?php endif; ?>

        <div class="banner-meta">
          <span class="status-badge <?= $b['is_active'] ? 'badge-on' : 'badge-off' ?>">
            <?= $b['is_active'] ? '● Aktif' : '○ Kache' ?>
          </span>
          <span class="media-badge <?= $isVideo ? 'media-vid' : 'media-img' ?>">
            <?= $isVideo ? '🎬 Videyo' : '📷 Imaj' ?>
          </span>
          <div class="banner-name"><?= htmlspecialchars($b['title'] ?: 'Sans titre') ?></div>
          <?php if($b['link_url']): ?>
          <span class="banner-link"><i class="fas fa-link" style="font-size:.7rem"></i> <?= htmlspecialchars($b['link_url']) ?></span>
          <?php endif; ?>
          <div class="banner-actions">
            <form method="POST" style="margin:0">
              <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= $b['id'] ?>">
              <button type="submit" class="btn-sm btn-toggle <?= $b['is_active'] ? '' : 'off' ?>">
                <i class="fas fa-<?= $b['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                <?= $b['is_active'] ? 'Kache' : 'Montre' ?>
              </button>
            </form>
            <form method="POST" style="margin:0" onsubmit="return confirm('Efase <?= $isVideo ? 'videyo' : 'foto' ?> sa a?')">
              <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $b['id'] ?>">
              <button type="submit" class="btn-sm btn-delete">
                <i class="fas fa-trash"></i> Efase
              </button>
            </form>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

</div>

<script>
const mediaInput = document.getElementById('mediaInput');
const imgPreview = document.getElementById('imgPreview');
const vidPreview = document.getElementById('vidPreview');
const previewWrap = document.getElementById('previewWrap');
const uploadContent = document.getElementById('uploadContent');
const previewLabel = document.getElementById('previewLabel');
const submitBtn = document.getElementById('submitBtn');

mediaInput.addEventListener('change', function(){
  const file = this.files[0];
  if (!file) return;

  const isVideo = file.type.startsWith('video/');
  const isImage = file.type.startsWith('image/');

  uploadContent.style.display = 'none';
  previewWrap.style.display = 'block';

  if (isImage) {
    const reader = new FileReader();
    reader.onload = e => {
      imgPreview.src = e.target.result;
      imgPreview.style.display = 'block';
      vidPreview.style.display = 'none';
    };
    reader.readAsDataURL(file);
    previewLabel.textContent = '📷 Imaj: ' + file.name + ' (' + (file.size/1024/1024).toFixed(2) + ' MB)';
    submitBtn.innerHTML = '<i class="fas fa-upload"></i> Ajoute Imaj';
  } else if (isVideo) {
    vidPreview.src = URL.createObjectURL(file);
    vidPreview.style.display = 'block';
    imgPreview.style.display = 'none';
    previewLabel.textContent = '🎬 Videyo: ' + file.name + ' (' + (file.size/1024/1024).toFixed(2) + ' MB)';
    submitBtn.innerHTML = '<i class="fas fa-film"></i> Ajoute Videyo';
  }
});

// Drag & drop
const zone = document.getElementById('uploadZone');
zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag'); });
zone.addEventListener('dragleave', () => zone.classList.remove('drag'));
zone.addEventListener('drop', e => { e.preventDefault(); zone.classList.remove('drag'); });
</script>
</body>
</html>