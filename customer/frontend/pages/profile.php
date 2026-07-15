<?php
/**
 * customer/profile.php — Pwofil kliyan konplè (adrès, sekirite, reviews)
 */
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireLogin();

$db   = getDB();
$user = currentUser();
$lang = currentLang();
$error = ''; $success = '';

function lbl($ht,$fr,$en,$es) { global $lang; return match($lang){'fr'=>$fr,'en'=>$en,'es'=>$es,default=>$ht}; }

// ── Trètman POST ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // Mete ajou enfòmasyon pèsonèl
    if ($action === 'update_info') {
        $nom    = trim($_POST['nom']    ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['tel']    ?? '');

        // Champs verrouillés après première saisie (impossible à modifier une fois définis)
        $vil    = !empty($user['vil'])            ? $user['vil']            : trim($_POST['vil']  ?? '');
        $pays   = !empty($user['pays'])           ? $user['pays']           : trim($_POST['pays'] ?? 'Ayiti');
        $sexe   = !empty($user['sexe'])           ? $user['sexe']           : trim($_POST['sexe'] ?? '');
        $dob    = !empty($user['date_naissance']) ? $user['date_naissance'] : trim($_POST['dob']  ?? '');

        $avatar = $user['avatar'];

        if (!$nom) { $error = lbl('Non obligatwa.','Nom requis.','Name required.','Nombre requerido.'); }
        else {
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $newAv = handleImageUpload('avatar','profiles');
                if ($newAv) $avatar = $newAv;
            }
            $db->prepare("UPDATE users SET name=?,prenom=?,telephone=?,vil=?,pays=?,sexe=?,date_naissance=?,avatar=?,updated_at=NOW() WHERE id=?")
               ->execute([$nom,$prenom,$tel,$vil,$pays,$sexe ?: null, $dob ?: null,$avatar,$user['id']]);
            // Refresh
            $s=$db->prepare("SELECT * FROM users WHERE id=?");$s->execute([$user['id']]);$user=$s->fetch();
            $_SESSION['user_id']=$user['id'];
            $success = lbl('✅ Pwofil mete ajou!','✅ Profil mis à jour!','✅ Profile updated!','✅ ¡Perfil actualizado!');
        }
    }

    // Chanje modpas
    if ($action === 'change_password') {
        $cur  = $_POST['current_password'] ?? '';
        $new  = $_POST['new_password']     ?? '';
        $conf = $_POST['confirm_password'] ?? '';
        if (!password_verify($cur, $user['password'] ?? '')) {
            $error = lbl('Modpas aktyèl la mal.','Mot de passe actuel incorrect.','Current password incorrect.','Contraseña actual incorrecta.');
        } elseif (strlen($new) < 8) {
            $error = lbl('Modpas nouvo dwe gen 8 karaktè omwen.','Nouveau mot de passe trop court (min. 8).','New password too short (min 8).','Nueva contraseña muy corta (min. 8).');
        } elseif ($new !== $conf) {
            $error = lbl('Konfirmasyon pa matche.','Confirmation incorrecte.','Passwords do not match.','Las contraseñas no coinciden.');
        } else {
            $db->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?")
               ->execute([password_hash($new, PASSWORD_BCRYPT), $user['id']]);
            $success = lbl('✅ Modpas chanje!','✅ Mot de passe changé!','✅ Password changed!','✅ ¡Contraseña cambiada!');
        }
    }

    // Ajoute/modifye adrès
    if ($action === 'save_address') {
        $aid  = trim($_POST['address_id']  ?? '');
        $fn   = trim($_POST['full_name']   ?? '');
        $ph   = trim($_POST['phone']       ?? '');
        $addr = trim($_POST['address']     ?? '');
        $city = trim($_POST['city']        ?? '');
        $dept = trim($_POST['department']  ?? '');
        $isD  = !empty($_POST['is_default']) ? 1 : 0;
        if ($fn && $ph && $addr && $city && $dept) {
            if ($isD) $db->prepare("UPDATE addresses SET is_default=0 WHERE user_id=?")->execute([$user['id']]);
            if ($aid) {
                $db->prepare("UPDATE addresses SET full_name=?,phone=?,address=?,city=?,department=?,is_default=? WHERE id=? AND user_id=?")
                   ->execute([$fn,$ph,$addr,$city,$dept,$isD,$aid,$user['id']]);
            } else {
                $db->prepare("INSERT INTO addresses (id,user_id,full_name,phone,address,city,department,is_default) VALUES (?,?,?,?,?,?,?,?)")
                   ->execute([uuid(),$user['id'],$fn,$ph,$addr,$city,$dept,$isD]);
            }
            $success = lbl('✅ Adrès sove!','✅ Adresse sauvegardée!','✅ Address saved!','✅ ¡Dirección guardada!');
        } else {
            $error = lbl('Ranpli tout chan yo.','Remplissez tous les champs.','Fill all fields.','Complete todos los campos.');
        }
    }

    // Efase adrès
    if ($action === 'delete_address') {
        $aid = trim($_POST['address_id'] ?? '');
        if ($aid) $db->prepare("DELETE FROM addresses WHERE id=? AND user_id=?")->execute([$aid,$user['id']]);
        $success = lbl('Adrès efase.','Adresse supprimée.','Address deleted.','Dirección eliminada.');
    }
}

// ── Chaje done ───────────────────────────────────────────────
$addresses = $db->prepare("SELECT * FROM addresses WHERE user_id=? ORDER BY is_default DESC, created_at DESC");
$addresses->execute([$user['id']]); $addresses = $addresses->fetchAll();

$ordersStmt = $db->prepare("SELECT o.*, COUNT(oi.id) AS item_count FROM orders o LEFT JOIN order_items oi ON o.id=oi.order_id WHERE o.user_id=? GROUP BY o.id ORDER BY o.created_at DESC LIMIT 10");
$ordersStmt->execute([$user['id']]); $recentOrders = $ordersStmt->fetchAll();

$reviewsStmt = $db->prepare("SELECT r.*, p.title AS product_title, p.images AS product_images FROM reviews r JOIN products p ON p.id=r.product_id WHERE r.user_id=? ORDER BY r.created_at DESC LIMIT 10");
$reviewsStmt->execute([$user['id']]); $myReviews = $reviewsStmt->fetchAll();

$wCount = (int)$db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id=?")->execute([$user['id']]) ? $db->query("SELECT COUNT(*) FROM wishlist WHERE user_id='".$user['id']."'")->fetchColumn() : 0;
try { $wCount = (int)$db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id=?")->execute([$user['id']]) && ($wq=$db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id=?")) && $wq->execute([$user['id']]) ? (int)$wq->fetchColumn() : 0; } catch(\Exception $e){ $wCount=0; }

$pageTitle = lbl('Pwofil Mwen — HorizonStore','Mon Profil — HorizonStore','My Profile — HorizonStore','Mi Perfil — HorizonStore');
$tab = $_GET['tab'] ?? 'info';

$depts = ['Ouest','Nord','Nord-Est','Nord-Ouest','Centre','Artibonite','Sud','Sud-Est','Grand\'Anse','Nippes'];

include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.profile-wrap{max-width:1100px;margin:0 auto;padding:32px 20px 60px;display:grid;grid-template-columns:240px 1fr;gap:24px;align-items:start}
@media(max-width:768px){.profile-wrap{grid-template-columns:1fr}}
.profile-sidebar{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;overflow:hidden;position:sticky;top:80px}
.profile-avatar-area{padding:24px;text-align:center;background:linear-gradient(135deg,rgba(201,168,76,.08),transparent)}
.p-ava{width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--gold);margin:0 auto 12px}
.p-ava-ph{width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,var(--gold),var(--gold-dk));display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:700;color:var(--dark);margin:0 auto 12px;font-family:var(--font-h)}
.p-name{font-size:1rem;font-weight:700;color:var(--white)}
.p-email{font-size:.75rem;color:var(--gray);margin-top:3px}
.p-nav a{display:flex;align-items:center;gap:10px;padding:12px 20px;font-size:.85rem;color:var(--gray-lt);text-decoration:none;transition:all .15s;border-top:1px solid var(--border)}
.p-nav a:hover,.p-nav a.active{background:rgba(201,168,76,.08);color:var(--gold)}
.p-nav a i{width:16px;text-align:center}
.profile-main{display:flex;flex-direction:column;gap:20px}
.card{background:var(--dark-2);border:1px solid var(--border);border-radius:16px;padding:24px}
.card-title{font-size:1rem;font-weight:700;color:var(--white);margin-bottom:20px;display:flex;align-items:center;gap:8px}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:560px){.form-row{grid-template-columns:1fr}}
.form-group{margin-bottom:14px}
.form-group label{display:block;font-size:.78rem;font-weight:700;color:var(--gray-lt);margin-bottom:6px}
.form-group input,.form-group select,.form-group textarea{width:100%;background:var(--dark-3);border:1px solid var(--border);color:var(--white);border-radius:8px;padding:9px 14px;font-size:.85rem;font-family:var(--font-b);outline:none;transition:border-color .2s}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--gold)}
.form-group select option{background:var(--dark-3)}
.locked-field{background:rgba(255,255,255,.04)!important;border-color:rgba(255,255,255,.1)!important;color:var(--gray)!important;cursor:not-allowed!important;opacity:.75}
.lock-badge{display:inline-flex;align-items:center;gap:3px;background:rgba(239,68,68,.15);color:#f87171;border-radius:4px;padding:1px 6px;font-size:.7rem;font-weight:600;margin-left:6px;vertical-align:middle}
.flash-ok{background:rgba(76,175,125,.12);border:1px solid var(--success);color:#a8f0ca;padding:12px 16px;border-radius:10px;font-size:.85rem;margin-bottom:16px}
.flash-er{background:rgba(224,82,82,.12);border:1px solid var(--danger);color:#f5a0a0;padding:12px 16px;border-radius:10px;font-size:.85rem;margin-bottom:16px}
.address-card{background:var(--dark-3);border:1px solid var(--border);border-radius:12px;padding:16px;position:relative}
.address-card.default{border-color:var(--gold)}
.default-badge{position:absolute;top:10px;right:10px;background:rgba(201,168,76,.15);color:var(--gold);font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:50px}
.address-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px}
.order-row{display:flex;align-items:center;gap:12px;padding:12px;background:var(--dark-3);border-radius:10px;margin-bottom:8px}
.order-ref{font-size:.78rem;font-weight:700;color:var(--gold);font-family:monospace}
.stat-mini{background:var(--dark-3);border-radius:10px;padding:12px 16px;text-align:center}
.stat-mini-num{font-size:1.4rem;font-weight:900;color:var(--gold)}
.stat-mini-lbl{font-size:.72rem;color:var(--gray);margin-top:2px}
.status-badge{display:inline-flex;padding:3px 10px;border-radius:50px;font-size:.7rem;font-weight:700}
</style>

<div class="profile-wrap">

  <!-- Sidebar -->
  <aside class="profile-sidebar">
    <div class="profile-avatar-area">
      <?php if ($user['avatar']): ?>
        <img src="<?=htmlspecialchars($user['avatar'])?>" class="p-ava" alt="Avatar">
      <?php else: ?>
        <div class="p-ava-ph"><?=strtoupper(mb_substr($user['name'],0,1))?></div>
      <?php endif; ?>
      <div class="p-name"><?=htmlspecialchars(trim($user['prenom'].' '.$user['name']))?></div>
      <div class="p-email"><?=htmlspecialchars($user['email'])?></div>
    </div>
    <nav class="p-nav">
      <a href="?tab=info"      class="<?=$tab==='info'?'active':''?>"><i class="fas fa-user"></i> <?=lbl('Enfòmasyon Mwen','Mes Infos','My Info','Mis Datos')?></a>
      <a href="?tab=addresses" class="<?=$tab==='addresses'?'active':''?>"><i class="fas fa-map-marker-alt"></i> <?=lbl('Adrès Mwen','Mes Adresses','My Addresses','Mis Direcciones')?></a>
      <a href="?tab=orders"    class="<?=$tab==='orders'?'active':''?>"><i class="fas fa-box"></i> <?=lbl('Kòmand Mwen','Mes Commandes','My Orders','Mis Pedidos')?></a>
      <a href="?tab=reviews"   class="<?=$tab==='reviews'?'active':''?>"><i class="fas fa-star"></i> <?=lbl('Evalyasyon','Mes Avis','My Reviews','Mis Reseñas')?></a>
      <a href="?tab=security"  class="<?=$tab==='security'?'active':''?>"><i class="fas fa-lock"></i> <?=lbl('Sekirite','Sécurité','Security','Seguridad')?></a>
      <a href="<?=SITE_URL?>/customer/dashboard.php"><i class="fas fa-th-large"></i> <?=lbl('Dashboard','Tableau de bord','Dashboard','Panel')?></a>
    </nav>
  </aside>

  <!-- Kontni prensipal -->
  <main class="profile-main">

    <?php if ($error): ?><div class="flash-er"><?=htmlspecialchars($error)?></div><?php endif; ?>
    <?php if ($success): ?><div class="flash-ok"><?=htmlspecialchars($success)?></div><?php endif; ?>

    <?php if ($tab === 'info'): ?>
    <!-- ENFÒMASYON PÈSONÈL -->
    <div class="card">
      <div class="card-title"><i class="fas fa-user" style="color:var(--gold)"></i> <?=lbl('Enfòmasyon Pèsonèl','Informations personnelles','Personal Information','Información Personal')?></div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="update_info">
        <input type="hidden" name="_csrf" value="<?=csrfToken()?>">
        <!-- Avatar upload amélioré -->
        <div style="margin-bottom:22px">
          <label style="font-size:.78rem;color:var(--gray-lt);font-weight:700;display:block;margin-bottom:10px;text-transform:uppercase;letter-spacing:.5px">
            <?=lbl('Foto Pwofil','Photo de profil','Profile photo','Foto de perfil')?>
          </label>
          <div style="display:flex;align-items:center;gap:16px">
            <div style="position:relative;flex-shrink:0">
              <?php if ($user['avatar']): ?>
                <img src="<?=htmlspecialchars($user['avatar'])?>" id="avatar-preview"
                     style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid var(--gold);display:block">
              <?php else: ?>
                <div id="avatar-preview-ph" style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--gold),var(--gold-dk));display:flex;align-items:center;justify-content:center;font-size:1.8rem;font-weight:700;color:var(--dark);font-family:var(--font-h)">
                  <?=strtoupper(mb_substr($user['name'],0,1))?>
                </div>
                <img id="avatar-preview" src="" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid var(--gold);display:none">
              <?php endif; ?>
            </div>
            <div style="flex:1">
              <input type="file" name="avatar" id="avatar-input" accept="image/*" style="display:none" onchange="previewAvatar(this)">
              <label for="avatar-input"
                     style="display:inline-flex;align-items:center;gap:8px;padding:9px 18px;background:rgba(201,168,76,.12);border:1.5px solid rgba(201,168,76,.35);color:var(--gold);border-radius:8px;font-size:.82rem;font-weight:700;cursor:pointer;transition:all .2s"
                     onmouseover="this.style.background='rgba(201,168,76,.2)'"
                     onmouseout="this.style.background='rgba(201,168,76,.12)'">
                📸 <?=lbl('Chwazi Foto','Choisir photo','Choose photo','Elegir foto')?>
              </label>
              <div id="avatar-filename" style="font-size:.75rem;color:var(--gray);margin-top:6px">
                <?=lbl('PNG, JPG, WEBP — max 3MB','PNG, JPG, WEBP — max 3MB','PNG, JPG, WEBP — max 3MB','PNG, JPG, WEBP — máx 3MB')?>
              </div>
            </div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label><?=lbl('Non (Siyati)','Nom (Famille)','Last Name','Apellido')?> *</label>
            <input type="text" name="nom" value="<?=htmlspecialchars($user['name'])?>" required>
          </div>
          <div class="form-group">
            <label><?=lbl('Prenon','Prénom','First Name','Nombre')?></label>
            <input type="text" name="prenom" value="<?=htmlspecialchars($user['prenom']??'')?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label><?=lbl('Telefòn','Téléphone','Phone','Teléfono')?></label>
            <input type="tel" name="tel" value="<?=htmlspecialchars($user['telephone']??'')?>">
          </div>
          <div class="form-group">
            <?php $vilSet = !empty($user['vil']); ?>
            <label>
              <?=lbl('Vil','Ville','City','Ciudad')?>
              <?php if ($vilSet): ?><span class="lock-badge"><i class="fas fa-lock"></i> <?=lbl('Fiks','Fixé','Locked','Fijo')?></span><?php endif; ?>
            </label>
            <?php if ($vilSet): ?>
              <input type="text" value="<?=htmlspecialchars($user['vil'])?>" disabled class="locked-field">
            <?php else: ?>
              <input type="text" name="vil" value="" placeholder="<?=lbl('Pòtoprens...','Port-au-Prince...','City...','Ciudad...')?>">
            <?php endif; ?>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <?php $paysSet = !empty($user['pays']); ?>
            <label>
              <?=lbl('Peyi','Pays','Country','País')?>
              <?php if ($paysSet): ?><span class="lock-badge"><i class="fas fa-lock"></i> <?=lbl('Fiks','Fixé','Locked','Fijo')?></span><?php endif; ?>
            </label>
            <?php if ($paysSet): ?>
              <input type="text" value="<?=htmlspecialchars($user['pays'])?>" disabled class="locked-field">
            <?php else: ?>
              <input type="text" name="pays" value="Ayiti" placeholder="Ayiti">
            <?php endif; ?>
          </div>
          <div class="form-group">
            <?php $sexeSet = !empty($user['sexe']); ?>
            <label>
              <?=lbl('Sèks','Genre','Gender','Género')?>
              <?php if ($sexeSet): ?><span class="lock-badge"><i class="fas fa-lock"></i> <?=lbl('Fiks','Fixé','Locked','Fijo')?></span><?php endif; ?>
            </label>
            <?php if ($sexeSet): ?>
              <input type="text" value="<?=htmlspecialchars($user['sexe']==='Gason'?'♂ '.lbl('Gason','Homme','Male','Masculino'):'♀ '.lbl('Fi','Femme','Female','Femenino'))?>" disabled class="locked-field">
            <?php else: ?>
              <select name="sexe">
                <option value=""><?=lbl('Chwazi...','Choisir...','Choose...','Elegir...')?></option>
                <option value="Gason" <?=($user['sexe']??'')==='Gason'?'selected':''?>>♂ <?=lbl('Gason','Homme','Male','Masculino')?></option>
                <option value="Fi"    <?=($user['sexe']??'')==='Fi'?'selected':''?>>♀ <?=lbl('Fi','Femme','Female','Femenino')?></option>
              </select>
            <?php endif; ?>
          </div>
        </div>
        <div class="form-group" style="max-width:280px">
          <?php $dobSet = !empty($user['date_naissance']); ?>
          <label>
            <?=lbl('Dat nesans','Date de naissance','Date of birth','Fecha de nacimiento')?>
            <?php if ($dobSet): ?><span class="lock-badge"><i class="fas fa-lock"></i> <?=lbl('Fiks','Fixé','Locked','Fijo')?></span><?php endif; ?>
          </label>
          <?php if ($dobSet): ?>
            <input type="text" value="<?=date('d/m/Y', strtotime($user['date_naissance']))?>" disabled class="locked-field">
          <?php else: ?>
            <input type="date" name="dob" value="">
          <?php endif; ?>
        </div>
        <div style="margin-top:4px">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> <?=lbl('Sove Chanjman','Sauvegarder','Save Changes','Guardar Cambios')?>
          </button>
        </div>
      </form>
    </div>

    <!-- Statistik kout -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">
      <div class="stat-mini">
        <div class="stat-mini-num"><?=count($recentOrders)?></div>
        <div class="stat-mini-lbl"><?=lbl('Kòmand','Commandes','Orders','Pedidos')?></div>
      </div>
      <div class="stat-mini">
        <div class="stat-mini-num"><?=$user['total_items_purchased']??0?></div>
        <div class="stat-mini-lbl"><?=lbl('Atik Achte','Articles achetés','Items bought','Artículos')?></div>
      </div>
      <div class="stat-mini">
        <div class="stat-mini-num"><?=count($myReviews)?></div>
        <div class="stat-mini-lbl"><?=lbl('Evalyasyon','Avis','Reviews','Reseñas')?></div>
      </div>
    </div>

    <?php elseif ($tab === 'addresses'): ?>
    <!-- ADRÈS -->
    <div class="card">
      <div class="card-title"><i class="fas fa-map-marker-alt" style="color:var(--gold)"></i> <?=lbl('Adrès Mwen','Mes Adresses','My Addresses','Mis Direcciones')?></div>
      <?php if (empty($addresses)): ?>
      <div style="text-align:center;color:var(--gray);padding:24px 0">
        <i class="fas fa-map-marker-alt" style="font-size:2rem;margin-bottom:10px;display:block;opacity:.4"></i>
        <?=lbl('Pa gen adrès ankò.','Aucune adresse.','No addresses yet.','Sin direcciones.')?>
      </div>
      <?php else: ?>
      <div class="address-grid">
        <?php foreach ($addresses as $a): ?>
        <div class="address-card <?=$a['is_default']?'default':''?>">
          <?php if ($a['is_default']): ?><span class="default-badge">⭐ Defaut</span><?php endif; ?>
          <div style="font-weight:700;color:var(--white);margin-bottom:4px"><?=htmlspecialchars($a['full_name'])?></div>
          <div style="font-size:.82rem;color:var(--gray-lt);line-height:1.6">
            📞 <?=htmlspecialchars($a['phone'])?><br>
            <?=htmlspecialchars($a['address'])?><br>
            <?=htmlspecialchars($a['city'])?>, <?=htmlspecialchars($a['department'])?>
          </div>
          <div style="display:flex;gap:8px;margin-top:12px">
            <button class="btn btn-outline" style="padding:5px 12px;font-size:.75rem" onclick="openEditAddr(<?=htmlspecialchars(json_encode($a))?>)">
              <i class="fas fa-edit"></i> <?=lbl('Modifye','Modifier','Edit','Editar')?>
            </button>
            <form method="POST" onsubmit="return confirm('<?=lbl('Efase adrès sa?','Supprimer cette adresse?','Delete this address?','¿Eliminar esta dirección?')?>')">
              <input type="hidden" name="action" value="delete_address">
              <input type="hidden" name="_csrf" value="<?=csrfToken()?>">
              <input type="hidden" name="address_id" value="<?=$a['id']?>">
              <button type="submit" class="btn btn-danger" style="padding:5px 12px;font-size:.75rem">
                <i class="fas fa-trash"></i>
              </button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div style="margin-top:20px">
        <button class="btn btn-outline" onclick="openNewAddr()">
          <i class="fas fa-plus"></i> <?=lbl('Ajoute Adrès','Ajouter une adresse','Add Address','Agregar Dirección')?>
        </button>
      </div>
    </div>

    <?php elseif ($tab === 'orders'): ?>
    <!-- KÒMAND -->
    <div class="card">
      <div class="card-title"><i class="fas fa-box" style="color:var(--gold)"></i> <?=lbl('Dènye Kòmand','Dernières commandes','Recent Orders','Pedidos Recientes')?></div>
      <?php if (empty($recentOrders)): ?>
        <div style="text-align:center;color:var(--gray);padding:24px">
          <?=lbl('Pa gen kòmand ankò.','Aucune commande.','No orders yet.','Sin pedidos aún.')?>
          <br><a href="<?=SITE_URL?>/products.php" class="btn btn-outline" style="margin-top:14px"><?=lbl('Kòmanse Achte','Commencer','Shop Now','Comprar')?>  </a>
        </div>
      <?php else: ?>
      <?php
      $stColors=['PENDING'=>'#ffd166','PROCESSING'=>'#4cc9f0','SHIPPED'=>'#7b2d8b','DELIVERED'=>'#06d6a0','CANCELLED'=>'#ef476f'];
      foreach ($recentOrders as $o):
        $sc=$stColors[$o['status']]??'#888';
        $ref=htmlspecialchars($o['order_number']??substr($o['id'],0,8));
      ?>
      <div class="order-row">
        <div style="flex:1">
          <div class="order-ref">#<?=$ref?></div>
          <div style="font-size:.75rem;color:var(--gray)"><?=date('d/m/Y',strtotime($o['created_at']))?> · <?=$o['item_count']?> <?=lbl('atik','articles','items','artículos')?></div>
        </div>
        <div style="text-align:right">
          <div style="font-weight:700;color:var(--gold);font-size:.88rem">HTG <?=number_format($o['total'],0)?></div>
          <span class="status-badge" style="background:<?=$sc?>22;color:<?=$sc?>"><?=$o['status']?></span>
        </div>
        <a href="<?=SITE_URL?>/customer/orders.php?id=<?=$o['id']?>" style="color:var(--gray);padding:4px 8px;font-size:.78rem">›</a>
      </div>
      <?php endforeach; ?>
      <div style="margin-top:14px">
        <a href="<?=SITE_URL?>/customer/orders.php" class="btn btn-outline" style="font-size:.8rem"><?=lbl('Wè tout kòmand','Voir toutes','View all','Ver todo')?></a>
      </div>
      <?php endif; ?>
    </div>

    <?php elseif ($tab === 'reviews'): ?>
    <!-- EVALYASYON -->
    <div class="card">
      <div class="card-title"><i class="fas fa-star" style="color:var(--gold)"></i> <?=lbl('Evalyasyon Mwen','Mes avis','My Reviews','Mis Reseñas')?></div>
      <?php if (empty($myReviews)): ?>
        <div style="text-align:center;color:var(--gray);padding:24px">
          <?=lbl('Pa gen evalyasyon ankò.','Aucun avis.','No reviews yet.','Sin reseñas aún.')?>
        </div>
      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:12px">
        <?php foreach ($myReviews as $r):
          $imgs=json_decode($r['product_images']??'[]',true);
          $img=!empty($imgs[0])?(str_starts_with($imgs[0],'http')?$imgs[0]:SITE_URL.'/uploads/'.$imgs[0]):null;
          $stMap=['PENDING'=>['#ffd166','⏳'],'APPROVED'=>['#06d6a0','✅'],'REJECTED'=>['#ef476f','❌']];
          [$rsc,$rsico]=$stMap[$r['status']]??['#888','?'];
        ?>
        <div style="background:var(--dark-3);border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;gap:12px">
          <?php if ($img): ?>
            <img src="<?=htmlspecialchars($img)?>" style="width:52px;height:52px;object-fit:cover;border-radius:8px;flex-shrink:0">
          <?php endif; ?>
          <div style="flex:1">
            <div style="font-weight:700;font-size:.85rem;color:var(--white)"><?=htmlspecialchars(mb_strimwidth($r['product_title'],0,60,'...'))?></div>
            <div style="display:flex;gap:2px;margin:4px 0"><?php for($s=1;$s<=5;$s++): ?><span style="color:<?=$s<=$r['rating']?'var(--gold)':'rgba(201,168,76,.2)'?>;font-size:.85rem">★</span><?php endfor; ?></div>
            <?php if($r['comment']): ?><div style="font-size:.82rem;color:var(--gray-lt)"><?=htmlspecialchars(mb_strimwidth($r['comment'],0,120,'...'))?></div><?php endif; ?>
            <div style="margin-top:6px;display:flex;gap:8px;align-items:center">
              <span style="font-size:.7rem;font-weight:700;padding:2px 8px;border-radius:50px;background:<?=$rsc?>22;color:<?=$rsc?>"><?=$rsico?> <?=$r['status']?></span>
              <span style="font-size:.72rem;color:var(--gray)"><?=date('d/m/Y',strtotime($r['created_at']))?></span>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php elseif ($tab === 'security'): ?>
    <!-- SEKIRITE -->
    <div class="card">
      <div class="card-title"><i class="fas fa-lock" style="color:var(--gold)"></i> <?=lbl('Chanje Modpas','Changer le mot de passe','Change Password','Cambiar Contraseña')?></div>
      <form method="POST" style="max-width:420px">
        <input type="hidden" name="action" value="change_password">
        <input type="hidden" name="_csrf" value="<?=csrfToken()?>">
        <div class="form-group">
          <label><?=lbl('Modpas Aktyèl','Mot de passe actuel','Current Password','Contraseña actual')?> *</label>
          <input type="password" name="current_password" required autocomplete="current-password">
        </div>
        <div class="form-group">
          <label><?=lbl('Nouvo Modpas','Nouveau mot de passe','New Password','Nueva contraseña')?> * (min. 8)</label>
          <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="form-group">
          <label><?=lbl('Konfime Nouvo Modpas','Confirmer','Confirm New Password','Confirmar')?> *</label>
          <input type="password" name="confirm_password" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-lock"></i> <?=lbl('Chanje Modpas','Changer','Change Password','Cambiar')?>
        </button>
      </form>
    </div>

    <div class="card" style="border-color:rgba(224,82,82,.3)">
      <div class="card-title" style="color:var(--danger)"><i class="fas fa-sign-out-alt"></i> <?=lbl('Sekirite Kont','Sécurité compte','Account Security','Seguridad')?></div>
      <p style="font-size:.84rem;color:var(--gray);margin-bottom:14px">
        <?=lbl('Dekonekte sou tout aparèy.','Se déconnecter de tous les appareils.','Log out from all devices.','Cerrar sesión en todos los dispositivos.')?>
      </p>
      <a href="<?=SITE_URL?>/logout.php" class="btn btn-danger">
        <i class="fas fa-sign-out-alt"></i> <?=lbl('Dekonekte','Déconnexion','Logout','Cerrar sesión')?>
      </a>
    </div>
    <?php endif; ?>

  </main>
</div>

<!-- MODAL: Adrès -->
<div id="modal-addr" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;align-items:center;justify-content:center">
  <div style="background:var(--dark-2);border:1px solid var(--border-lt);border-radius:16px;padding:24px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;position:relative">
    <button onclick="document.getElementById('modal-addr').style.display='none'" style="position:absolute;top:14px;right:14px;background:none;border:none;color:var(--gray);font-size:1.2rem;cursor:pointer">✕</button>
    <h3 id="addr-modal-title" style="font-size:1rem;font-weight:700;color:var(--white);margin-bottom:18px">Ajoute Adrès</h3>
    <form method="POST">
      <input type="hidden" name="action" value="save_address">
      <input type="hidden" name="_csrf" value="<?=csrfToken()?>">
      <input type="hidden" name="address_id" id="addr-id">
      <div class="form-row">
        <div class="form-group"><label><?=lbl('Non Konplè','Nom complet','Full Name','Nombre completo')?> *</label><input type="text" name="full_name" id="a-fn" required></div>
        <div class="form-group"><label><?=lbl('Telefòn','Téléphone','Phone','Teléfono')?> *</label><input type="tel" name="phone" id="a-ph" required></div>
      </div>
      <div class="form-group"><label><?=lbl('Adrès','Adresse','Address','Dirección')?> *</label><input type="text" name="address" id="a-addr" required placeholder="Rye, kay, ap..."></div>
      <div class="form-row">
        <div class="form-group"><label><?=lbl('Vil','Ville','City','Ciudad')?> *</label><input type="text" name="city" id="a-city" required></div>
        <div class="form-group">
          <label><?=lbl('Depatman','Département','Department','Departamento')?> *</label>
          <select name="department" id="a-dept" required>
            <option value=""><?=lbl('Chwazi...','Choisir...','Choose...','Elegir...')?></option>
            <?php foreach ($depts as $d): ?><option value="<?=$d?>"><?=$d?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <label style="display:flex;align-items:center;gap:8px;font-size:.83rem;color:var(--gray-lt);cursor:pointer;margin-bottom:16px">
        <input type="checkbox" name="is_default" id="a-def" style="accent-color:var(--gold)"> <?=lbl('Adrès defo','Adresse par défaut','Default address','Dirección predeterminada')?>
      </label>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">
        <i class="fas fa-save"></i> <?=lbl('Sove Adrès','Sauvegarder','Save Address','Guardar')?>
      </button>
    </form>
  </div>
</div>

<script>
function openNewAddr(){
  document.getElementById('addr-modal-title').textContent='<?=lbl('Ajoute Adrès','Ajouter adresse','Add Address','Agregar Dirección')?>';
  ['addr-id','a-fn','a-ph','a-addr','a-city'].forEach(id=>document.getElementById(id).value='');
  document.getElementById('a-dept').value='';
  document.getElementById('a-def').checked=false;
  document.getElementById('modal-addr').style.display='flex';
}
function openEditAddr(a){
  document.getElementById('addr-modal-title').textContent='<?=lbl('Modifye Adrès','Modifier adresse','Edit Address','Editar Dirección')?>';
  document.getElementById('addr-id').value=a.id;
  document.getElementById('a-fn').value=a.full_name;
  document.getElementById('a-ph').value=a.phone;
  document.getElementById('a-addr').value=a.address;
  document.getElementById('a-city').value=a.city;
  document.getElementById('a-dept').value=a.department;
  document.getElementById('a-def').checked=a.is_default=='1';
  document.getElementById('modal-addr').style.display='flex';
}
document.getElementById('modal-addr').addEventListener('click',function(e){if(e.target===this)this.style.display='none';});

function previewAvatar(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const preview = document.getElementById('avatar-preview');
  const ph = document.getElementById('avatar-preview-ph');
  const fname = document.getElementById('avatar-filename');
  const reader = new FileReader();
  reader.onload = e => {
    preview.src = e.target.result;
    preview.style.display = 'block';
    if (ph) ph.style.display = 'none';
  };
  reader.readAsDataURL(file);
  if (fname) fname.textContent = file.name + ' (' + (file.size/1024).toFixed(0) + ' KB)';
}
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>