<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();

$db   = getDB();
$user = currentUser();

// Aksyon
$action = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if ($action === 'add' || $action === 'edit') {
        $full_name  = trim($_POST['full_name'] ?? '');
        $id_full    = trim($_POST['id_full_name'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $phone_wa   = trim($_POST['phone_whatsapp'] ?? '');
        $address    = trim($_POST['address'] ?? '');
        $street     = trim($_POST['street'] ?? '');
        $house_num  = trim($_POST['house_number'] ?? '');
        $quarter    = trim($_POST['quarter'] ?? '');
        $city       = trim($_POST['city'] ?? '');
        $dept       = trim($_POST['department'] ?? '');
        $notes      = trim($_POST['notes'] ?? '');
        $is_default = isset($_POST['is_default']) ? 1 : 0;

        if (empty($full_name) || empty($phone) || empty($city) || empty($dept)) {
            setFlash('error', 'Tanpri ranpli tout champ obligatwa yo.');
        } else {
            if ($is_default) {
                $db->prepare("UPDATE addresses SET is_default=0 WHERE user_id=?")->execute([$user['id']]);
            }
            if ($action === 'add') {
                $db->prepare("INSERT INTO addresses (id, user_id, full_name, id_full_name, phone, phone_whatsapp, address, street, house_number, quarter, city, department, notes, is_default)
                              VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                   ->execute([uuid(),$user['id'],$full_name,$id_full,$phone,$phone_wa,$address,$street,$house_num,$quarter,$city,$dept,$notes,$is_default]);
                setFlash('ok', '✅ Adrès ajoute!');
            } else {
                $aid = $_POST['addr_id'] ?? '';
                $db->prepare("UPDATE addresses SET full_name=?,id_full_name=?,phone=?,phone_whatsapp=?,address=?,street=?,house_number=?,quarter=?,city=?,department=?,notes=?,is_default=? WHERE id=? AND user_id=?")
                   ->execute([$full_name,$id_full,$phone,$phone_wa,$address,$street,$house_num,$quarter,$city,$dept,$notes,$is_default,$aid,$user['id']]);
                setFlash('ok', '✅ Adrès mete ajou!');
            }
        }
        header("Location: " . SITE_URL . "/frontend/pages/addresses.php"); exit;
    }

    if ($action === 'delete') {
        $aid = $_POST['addr_id'] ?? '';
        $db->prepare("DELETE FROM addresses WHERE id=? AND user_id=?")->execute([$aid, $user['id']]);
        setFlash('ok', 'Adrès efase.');
        header("Location: " . SITE_URL . "/frontend/pages/addresses.php"); exit;
    }

    if ($action === 'set_default') {
        $aid = $_POST['addr_id'] ?? '';
        $db->prepare("UPDATE addresses SET is_default=0 WHERE user_id=?")->execute([$user['id']]);
        $db->prepare("UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?")->execute([$aid, $user['id']]);
        setFlash('ok', '✅ Adrès pa defaut mete ajou.');
        header("Location: " . SITE_URL . "/frontend/pages/addresses.php"); exit;
    }
}

// Chaje adrès
$addrs = $db->prepare("SELECT * FROM addresses WHERE user_id=? ORDER BY is_default DESC, created_at DESC");
$addrs->execute([$user['id']]);
$addrs = $addrs->fetchAll();

// Adrès pou edite
$editAddr = null;
if (!empty($_GET['edit'])) {
    $es = $db->prepare("SELECT * FROM addresses WHERE id=? AND user_id=?");
    $es->execute([$_GET['edit'], $user['id']]);
    $editAddr = $es->fetch();
}

$depts = ['Lwès','Nò','Nòdès','Nò-Lwès','Atibonit','Sant','Artibonit','Sid','Sidès','Grand-Ans','Nipès'];

$pageTitle = 'Adrès Livrezon — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.addr-wrap{max-width:900px;margin:32px auto;padding:0 16px}
.addr-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-bottom:28px}
.addr-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px;position:relative;transition:border-color .2s}
.addr-card.default{border-color:var(--gold)}
.addr-card:hover{border-color:rgba(201,168,76,.5)}
.default-badge{position:absolute;top:12px;right:12px;background:var(--gold);color:#1a1a1a;font-size:.68rem;font-weight:800;padding:2px 10px;border-radius:20px;text-transform:uppercase}
.addr-name{font-weight:700;font-size:.95rem;margin-bottom:4px}
.addr-line{font-size:.82rem;color:var(--gray-lt);display:flex;align-items:flex-start;gap:6px;margin-bottom:4px}
.addr-line i{color:var(--gold);width:14px;flex-shrink:0;margin-top:2px}
.addr-actions{display:flex;gap:8px;margin-top:14px;flex-wrap:wrap}
.form-card{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:24px;margin-bottom:24px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:600px){.form-grid{grid-template-columns:1fr}}
.form-group label{display:block;font-size:.8rem;font-weight:600;color:var(--gray-lt);margin-bottom:5px}
.form-group label .req{color:var(--gold)}
.form-group input,.form-group select,.form-group textarea{width:100%;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:9px 12px;color:var(--white);font-size:.88rem;outline:none;transition:border-color .2s}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--gold)}
.form-group select option{background:var(--dark-2)}
.check-row{display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--gray-lt);margin-top:4px}
.check-row input[type=checkbox]{accent-color:var(--gold);width:16px;height:16px}
</style>

<div class="addr-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px">
    <h2 style="font-size:1.3rem;font-weight:800">
      <i class="fas fa-map-marker-alt" style="color:var(--gold)"></i> Adrès Livrezon
    </h2>
    <a href="?add=1" class="btn btn-primary btn-sm">
      <i class="fas fa-plus"></i> Nouvo Adrès
    </a>
  </div>

  <?php if ($flash = getFlash()): ?>
  <div class="alert <?= str_starts_with($flash,'ok:')?'alert-success':'alert-danger' ?>" style="margin-bottom:16px">
    <?= htmlspecialchars(substr($flash, 3)) ?>
  </div>
  <?php endif; ?>

  <!-- FÒMILÈ AJOUTE/EDITE -->
  <?php if (isset($_GET['add']) || $editAddr): ?>
  <div class="form-card">
    <h3 style="font-size:1rem;font-weight:700;margin-bottom:20px">
      <i class="fas fa-<?= $editAddr?'edit':'plus' ?>" style="color:var(--gold)"></i>
      <?= $editAddr ? 'Modifye Adrès' : 'Nouvo Adrès' ?>
    </h3>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="action" value="<?= $editAddr?'edit':'add' ?>">
      <?php if ($editAddr): ?><input type="hidden" name="addr_id" value="<?= $editAddr['id'] ?>"><?php endif; ?>

      <div class="form-grid">
        <div class="form-group">
          <label>Non konplè <span class="req">*</span></label>
          <input type="text" name="full_name" value="<?= htmlspecialchars($editAddr['full_name']??$user['name'].' '.($user['prenom']??'')) ?>" placeholder="Non ki sou pyès idantite" required>
        </div>
        <div class="form-group">
          <label>Non sou ID (si diferan)</label>
          <input type="text" name="id_full_name" value="<?= htmlspecialchars($editAddr['id_full_name']??'') ?>" placeholder="Non ofisyèl sou CIN/paspo">
        </div>
        <div class="form-group">
          <label>Telefòn <span class="req">*</span></label>
          <input type="tel" name="phone" value="<?= htmlspecialchars($editAddr['phone']??$user['telephone']??'') ?>" placeholder="509-XXXX-XXXX" required>
        </div>
        <div class="form-group">
          <label>WhatsApp (opsyonèl)</label>
          <input type="tel" name="phone_whatsapp" value="<?= htmlspecialchars($editAddr['phone_whatsapp']??'') ?>" placeholder="509-XXXX-XXXX">
        </div>
        <div class="form-group">
          <label>Non lari / Rout</label>
          <input type="text" name="street" value="<?= htmlspecialchars($editAddr['street']??'') ?>" placeholder="Rout Nasyonal 1, Rue Lafleur...">
        </div>
        <div class="form-group">
          <label>Nimewo Kay</label>
          <input type="text" name="house_number" value="<?= htmlspecialchars($editAddr['house_number']??'') ?>" placeholder="Kay #12, Apt 3B...">
        </div>
        <div class="form-group">
          <label>Katye / Seksyon</label>
          <input type="text" name="quarter" value="<?= htmlspecialchars($editAddr['quarter']??'') ?>" placeholder="Delmas 31, Turgeau, Pétion-Ville...">
        </div>
        <div class="form-group">
          <label>Vil / Komin <span class="req">*</span></label>
          <input type="text" name="city" value="<?= htmlspecialchars($editAddr['city']??'') ?>" placeholder="Pòtoprens, Okap, Jakmel..." required>
        </div>
        <div class="form-group">
          <label>Depatman <span class="req">*</span></label>
          <select name="department" required>
            <option value="">— Chwazi —</option>
            <?php foreach ($depts as $d): ?>
            <option value="<?= $d ?>" <?= ($editAddr['department']??'')===$d?'selected':'' ?>><?= $d ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Adrès Konplè</label>
          <input type="text" name="address" value="<?= htmlspecialchars($editAddr['address']??'') ?>" placeholder="Rezime adrès ou (opsyonèl)">
        </div>
      </div>

      <div class="form-group" style="margin-top:8px">
        <label>Nòt Livrezon (repè, enstriksyon)</label>
        <textarea name="notes" rows="2" placeholder="Pwòch lekòl X, devan magazen Y, pa gen gate..."><?= htmlspecialchars($editAddr['notes']??'') ?></textarea>
      </div>

      <div class="check-row" style="margin-top:14px">
        <input type="checkbox" name="is_default" id="is_default" value="1" <?= (!empty($editAddr['is_default'])||empty($addrs))?'checked':'' ?>>
        <label for="is_default">Mete kòm adrès pa defaut</label>
      </div>

      <div style="display:flex;gap:10px;margin-top:20px">
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-save"></i> <?= $editAddr?'Sove Chanjman':'Ajoute Adrès' ?>
        </button>
        <a href="<?= SITE_URL ?>/frontend/pages/addresses.php" class="btn btn-outline">Anile</a>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <!-- LIS ADRÈS -->
  <?php if (empty($addrs)): ?>
  <div style="text-align:center;padding:60px 20px;color:var(--gray)">
    <i class="fas fa-map-marked-alt" style="font-size:3rem;margin-bottom:14px;display:block;color:var(--border)"></i>
    <div style="margin-bottom:16px">Ou pa gen adrès ankò</div>
    <a href="?add=1" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Ajoute Adrès</a>
  </div>
  <?php else: ?>
  <div class="addr-grid">
    <?php foreach ($addrs as $a): ?>
    <div class="addr-card <?= $a['is_default']?'default':'' ?>">
      <?php if ($a['is_default']): ?>
      <div class="default-badge">⭐ Pa defaut</div>
      <?php endif; ?>

      <div class="addr-name"><?= htmlspecialchars($a['full_name']) ?></div>

      <?php if (!empty($a['quarter']) || !empty($a['street'])): ?>
      <div class="addr-line">
        <i class="fas fa-road"></i>
        <span><?= htmlspecialchars(implode(' — ', array_filter([$a['street'], $a['house_number'], $a['quarter']]))) ?></span>
      </div>
      <?php endif; ?>
      <div class="addr-line">
        <i class="fas fa-map-marker-alt"></i>
        <span><?= htmlspecialchars(implode(', ', array_filter([$a['city'], $a['department']]))) ?></span>
      </div>
      <div class="addr-line">
        <i class="fas fa-phone"></i>
        <span><?= htmlspecialchars($a['phone']) ?></span>
      </div>
      <?php if (!empty($a['phone_whatsapp'])): ?>
      <div class="addr-line">
        <i class="fab fa-whatsapp" style="color:#25D366"></i>
        <span><?= htmlspecialchars($a['phone_whatsapp']) ?></span>
      </div>
      <?php endif; ?>
      <?php if (!empty($a['notes'])): ?>
      <div class="addr-line" style="font-style:italic">
        <i class="fas fa-info-circle"></i>
        <span><?= htmlspecialchars($a['notes']) ?></span>
      </div>
      <?php endif; ?>

      <div class="addr-actions">
        <a href="?edit=<?= $a['id'] ?>" class="btn btn-outline btn-sm">
          <i class="fas fa-edit"></i> Edite
        </a>
        <?php if (!$a['is_default']): ?>
        <form method="POST" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="set_default">
          <input type="hidden" name="addr_id" value="<?= $a['id'] ?>">
          <button type="submit" class="btn btn-outline btn-sm" style="border-color:var(--gold);color:var(--gold)">
            <i class="fas fa-star"></i> Pa defaut
          </button>
        </form>
        <form method="POST" style="display:inline" onsubmit="return confirm('Efase adrès sa a?')">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="addr_id" value="<?= $a['id'] ?>">
          <button type="submit" class="btn btn-outline btn-sm" style="border-color:#e05252;color:#e05252">
            <i class="fas fa-trash"></i>
          </button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
