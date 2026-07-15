<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireLogin();
$db = getDB();
$user = currentUser();
$error = ''; $success = '';

// Update profile
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['update_profile'])) {
    verifyCsrf();
    // Profile editable once only for non-admins
    if ($user['role']==='CUSTOMER' && $user['profile_edits']>=1) {
        $error = '⚠️ Ou ka modifye pwofil ou yon sèl fwa sèlman. Kontakte admin si ou bezwen chanjman.';
    } else {
        $nom    = trim($_POST['nom']??'');
        $prenom = trim($_POST['prenom']??'');
        $tel    = trim($_POST['telephone']??'');
        // Champs verrouillés après première saisie
        $vil    = !empty($user['vil'])            ? $user['vil']            : trim($_POST['vil']  ?? '');
        $pays   = !empty($user['pays'])           ? $user['pays']           : trim($_POST['pays'] ?? 'Ayiti');
        $sexe   = !empty($user['sexe'])           ? $user['sexe']           : trim($_POST['sexe'] ?? '');
        $dob    = !empty($user['date_naissance']) ? $user['date_naissance'] : trim($_POST['dob']  ?? '');
        // Avatar upload
        $avatar = $user['avatar'];
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error']===UPLOAD_ERR_OK) {
            $newAvatar = handleImageUpload('avatar','profiles');
            if ($newAvatar) $avatar = $newAvatar;
        }
        $db->prepare("UPDATE users SET name=?,prenom=?,vil=?,pays=?,sexe=?,date_naissance=?,telephone=?,avatar=?,profile_edits=profile_edits+1 WHERE id=?")
           ->execute([$nom,$prenom,$vil,$pays,$sexe ?: null,$dob ?: null,$tel,$avatar,$user['id']]);
        $success = '✅ Pwofil mete ajou!';
        // Refresh user
        $s=$db->prepare("SELECT * FROM users WHERE id=?"); $s->execute([$user['id']]); $user=$s->fetch();
    }
}

// Orders
$orders=$db->prepare("SELECT o.*,COUNT(oi.id) as item_count FROM orders o LEFT JOIN order_items oi ON o.id=oi.order_id WHERE o.user_id=? GROUP BY o.id ORDER BY o.created_at DESC LIMIT 20"); $orders->execute([$user['id']]); $orders=$orders->fetchAll();
// Wishlist count
$wcount=$db->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id=?"); $wcount->execute([$user['id']]); $wcount=$wcount->fetchColumn();
// Coupons
$coupons=$db->prepare("SELECT * FROM user_coupons WHERE user_id=? AND is_used=0 AND expires_at>NOW()"); $coupons->execute([$user['id']]); $coupons=$coupons->fetchAll();
// Messages
$msgs=$db->prepare("SELECT * FROM messages WHERE to_user_id=? ORDER BY created_at DESC LIMIT 5"); $msgs->execute([$user['id']]); $msgs=$msgs->fetchAll();
// Reviews count
$rcount=$db->prepare("SELECT COUNT(*) FROM reviews WHERE user_id=?"); $rcount->execute([$user['id']]); $rcount=(int)$rcount->fetchColumn();

$pageTitle='Pwofil mwen HorizonStore';
$tab=$_GET['tab']??'overview';
include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.db-locked{background:rgba(255,255,255,.04)!important;border-color:rgba(255,255,255,.1)!important;color:var(--gray,#6b7a8d)!important;cursor:not-allowed!important;opacity:.75}
.db-lock-badge{display:inline-flex;align-items:center;gap:3px;background:rgba(239,68,68,.15);color:#f87171;border-radius:4px;padding:1px 6px;font-size:.68rem;font-weight:700;margin-left:5px;vertical-align:middle}
</style>
<div style="max-width:1100px;margin:0 auto;padding:32px 20px">
  <!-- Header card -->
  <div class="card" style="display:flex;align-items:center;gap:20px;margin-bottom:24px;flex-wrap:wrap">
    <div class="profile-photo-wrap">
      <?php if ($user['avatar']): ?>
        <img src="<?=htmlspecialchars($user['avatar'])?>" class="profile-photo" alt="Avatar">
      <?php else: ?>
        <div class="profile-photo" style="display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,var(--gold),var(--gold-dk));font-family:var(--font-h);font-size:2rem;font-weight:700;color:var(--dark)"><?=strtoupper(substr($user['name'],0,1))?></div>
      <?php endif; ?>
    </div>
    <div style="flex:1">
      <h2 style="font-family:var(--font-h);font-size:1.4rem"><?=htmlspecialchars($user['name'].' '.($user['prenom']??''))?></h2>
      <p style="color:var(--gray);font-size:.85rem"><?=htmlspecialchars($user['email'])?></p>
      <div style="display:flex;gap:16px;margin-top:8px;flex-wrap:wrap">
        <span style="font-size:.8rem;color:var(--gray-lt)"><i class="fas fa-box" style="color:var(--gold)"></i> <?=count($orders)?> kòmann</span>
        <span style="font-size:.8rem;color:var(--gray-lt)"><i class="fas fa-heart" style="color:var(--danger)"></i> <?=$wcount?> wishlist</span>
        <span style="font-size:.8rem;color:var(--gray-lt)"><i class="fas fa-shopping-bag" style="color:var(--gold)"></i> <?=$user['total_items_purchased']?> atik achte</span>
      </div>
    </div>
    <?php if (!empty($coupons)): ?>
    <div style="background:rgba(201,168,76,.1);border:1px solid var(--border-lt);border-radius:10px;padding:12px 16px;text-align:center">
      <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:var(--gold);margin-bottom:4px">🎁 Koupon ou</div>
      <div style="font-family:var(--font-h);font-size:1.2rem;color:var(--gold);font-weight:700"><?=htmlspecialchars($coupons[0]['code'])?></div>
      <div style="font-size:.7rem;color:var(--gray);margin-top:2px">-<?=$coupons[0]['discount_percent']?>% • Ekspire <?=date('d/m/Y',strtotime($coupons[0]['expires_at']))?></div>
    </div>
    <?php endif; ?>
    <?php
    // Progress bar pou koupon
    $total_bought = $user['total_items_purchased'];
    $next_coupon = ceil($total_bought/20)*20;
    $progress = $total_bought>0 ? min(100,($total_bought%20)/20*100) : 0;
    ?>
    <div style="min-width:160px">
      <div style="font-size:.75rem;color:var(--gray);margin-bottom:6px"><?=20-($total_bought%20)?> atik ankò pou koupon -5%</div>
      <div class="progress"><div class="progress-bar" style="width:<?=$progress?>%"></div></div>
    </div>
  </div>

  <!-- Tabs -->
  <div class="tabs-header">
    <?php foreach(['overview'=>'Vue d\'ensemble','orders'=>'Kòmann','profile'=>'Modifye Pwofil','messages'=>'Mesaj','reviews'=>'Review Mwen ('.($rcount?:'').')'] as $k=>$v): ?>
    <button class="tab-btn <?=$tab===$k?'active':''?>" data-tab="<?=$k?>" onclick="window.location='?tab=<?=$k?>'"><?=$v?></button>
    <?php endforeach; ?>
  </div>

  <?php if ($tab==='overview'): ?>
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px">
    <div class="stat-card gold"><div class="stat-card-ico">📦</div><div class="stat-card-val"><?=count($orders)?></div><div class="stat-card-lbl">Kòmann</div></div>
    <div class="stat-card green"><div class="stat-card-ico">❤️</div><div class="stat-card-val"><?=$wcount?></div><div class="stat-card-lbl">Wishlist</div></div>
    <div class="stat-card blue"><div class="stat-card-ico">🎁</div><div class="stat-card-val"><?=count($coupons)?></div><div class="stat-card-lbl">Koupon</div></div>
    <div class="stat-card" style="border-color:rgba(201,168,76,.3)"><div class="stat-card-ico">⭐</div><div class="stat-card-val"><?=$rcount?></div><div class="stat-card-lbl">Review</div></div>
  </div>
  <?php if($rcount>0): ?>
  <div style="margin-bottom:16px">
    <a href="<?= SITE_URL ?>/frontend/pages/my_reviews.php" class="btn btn-outline btn-sm">⭐ Wè tout Review Mwen (<?=$rcount?>)</a>
  </div>
  <?php endif; ?>

  <?php elseif ($tab==='orders'): ?>
  <div class="card" style="padding:0;overflow:hidden">
  <table class="data-table">
    <thead><tr><th>ID</th><th>Atik</th><th>Total</th><th>Pèman</th><th>Statut</th><th>Dat</th></tr></thead>
    <tbody>
    <?php foreach($orders as $o): ?>
    <tr>
      <td style="font-size:.75rem;color:var(--gray)">#<?=substr($o['id'],0,8)?></td>
      <td><?=$o['item_count']?> atik</td>
      <td style="color:var(--gold)">HTG <?=number_format($o['total'],2)?></td>
      <td><span class="badge badge-<?=strtolower($o['payment_status'])?>"><?=$o['payment_status']?></span></td>
      <td><span class="badge badge-<?=strtolower($o['status'])?>"><?=$o['status']?></span></td>
      <td style="font-size:.78rem;color:var(--gray)"><?=date('d/m/Y',strtotime($o['created_at']))?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <?php elseif ($tab==='profile'): ?>
  <?php if ($error): ?><div class="flash-msg flash-error" style="margin-bottom:14px"><?=htmlspecialchars($error)?></div><?php endif; ?>
  <?php if ($success): ?><div class="flash-msg flash-success" style="margin-bottom:14px"><?=$success?></div><?php endif; ?>
  <?php if ($user['role']==='CUSTOMER' && $user['profile_edits']>=1): ?>
  <div class="flash-msg flash-info" style="margin-bottom:14px">ℹ️ Ou deja modifye pwofil ou. Kontakte admin pou chanjman adisyonèl.</div>
  <?php else: ?>
  <div class="card" style="max-width:500px">
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?=csrfToken()?>">
      <input type="hidden" name="update_profile" value="1">
      <div class="form-group">
        <label>Foto Pwofil</label>
        <input type="file" name="avatar" class="form-control" accept="image/*" onchange="previewImages(this,'avatarPreview')">
        <div id="avatarPreview" style="margin-top:8px"></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div class="form-group"><label>Nom</label><input type="text" name="nom" class="form-control" value="<?=htmlspecialchars($user['name'])?>"></div>
        <div class="form-group"><label>Prenon</label><input type="text" name="prenom" class="form-control" value="<?=htmlspecialchars($user['prenom']??'')?>"></div>
      </div>
      <!-- Vil — verrouillé après saisie -->
      <?php $vilSet = !empty($user['vil']); ?>
      <div class="form-group">
        <label>Vil <?php if($vilSet):?><span class="db-lock-badge"><i class="fas fa-lock"></i> Fiks</span><?php endif;?></label>
        <?php if($vilSet):?>
          <input type="text" class="form-control db-locked" value="<?=htmlspecialchars($user['vil'])?>" disabled>
        <?php else:?>
          <input type="text" name="vil" class="form-control" value="" placeholder="Pòtoprens, Jakmèl...">
        <?php endif;?>
      </div>
      <!-- Pays — verrouillé après saisie -->
      <?php $paysSet = !empty($user['pays']); ?>
      <div class="form-group">
        <label>Peyi <?php if($paysSet):?><span class="db-lock-badge"><i class="fas fa-lock"></i> Fiks</span><?php endif;?></label>
        <?php if($paysSet):?>
          <input type="text" class="form-control db-locked" value="<?=htmlspecialchars($user['pays'])?>" disabled>
        <?php else:?>
          <input type="text" name="pays" class="form-control" value="Ayiti" placeholder="Ayiti">
        <?php endif;?>
      </div>
      <!-- Sexe — verrouillé après saisie -->
      <?php $sexeSet = !empty($user['sexe']); ?>
      <div class="form-group">
        <label>Sèks <?php if($sexeSet):?><span class="db-lock-badge"><i class="fas fa-lock"></i> Fiks</span><?php endif;?></label>
        <?php if($sexeSet):?>
          <input type="text" class="form-control db-locked" value="<?=htmlspecialchars($user['sexe']==='Gason'?'♂ Gason':'♀ Fi')?>" disabled>
        <?php else:?>
          <select name="sexe" class="form-control">
            <option value="">Chwazi...</option>
            <option value="Gason">♂ Gason</option>
            <option value="Fi">♀ Fi</option>
          </select>
        <?php endif;?>
      </div>
      <!-- Date naissance — verrouillée après saisie -->
      <?php $dobSet = !empty($user['date_naissance']); ?>
      <div class="form-group">
        <label>Dat Nesans <?php if($dobSet):?><span class="db-lock-badge"><i class="fas fa-lock"></i> Fiks</span><?php endif;?></label>
        <?php if($dobSet):?>
          <input type="text" class="form-control db-locked" value="<?=date('d/m/Y', strtotime($user['date_naissance']))?>" disabled>
        <?php else:?>
          <input type="date" name="dob" class="form-control" value="">
        <?php endif;?>
      </div>
      <div class="form-group"><label>Telefòn</label><input type="tel" name="telephone" class="form-control" value="<?=htmlspecialchars($user['telephone']??'')?>"></div>
      <button type="submit" class="btn btn-primary btn-full">Sove Chanjman</button>
    </form>
  </div>
  <?php endif; ?>

  <?php elseif ($tab==='messages'): ?>
  <?php if (empty($msgs)): ?><p style="color:var(--gray)">Pa gen mesaj.</p><?php else: ?>
  <div style="display:flex;flex-direction:column;gap:12px">
  <?php foreach($msgs as $m): ?>
  <div class="card" style="<?=$m['is_read']?'':'border-color:var(--gold)'?>">
    <div style="display:flex;justify-content:space-between;margin-bottom:6px">
      <strong style="font-size:.9rem"><?=htmlspecialchars($m['subject'])?></strong>
      <span style="font-size:.75rem;color:var(--gray)"><?=timeAgo($m['created_at'])?></span>
    </div>
    <p style="font-size:.85rem;color:var(--gray-lt)"><?=nl2br(htmlspecialchars(substr($m['body'],0,200)))?></p>
    <?php if(!$m['is_read']): $db->prepare("UPDATE messages SET is_read=1 WHERE id=?")->execute([$m['id']]); endif; ?>
  </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php elseif ($tab==='reviews'): ?>
  <?php
  $myReviews=$db->prepare("SELECT r.*, p.title AS product_title, p.images, p.id AS product_id FROM reviews r JOIN products p ON r.product_id=p.id WHERE r.user_id=? ORDER BY r.created_at DESC");
  $myReviews->execute([$user['id']]); $myReviews=$myReviews->fetchAll();
  ?>
  <?php if(empty($myReviews)): ?>
    <div style="text-align:center;padding:40px 20px;color:var(--gray)">
      <div style="font-size:2.5rem;margin-bottom:12px">⭐</div>
      <p>Ou poko ekri okenn review. Apre ou fin resevwa yon kòmand, ou ka bay opinion ou.</p>
      <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" class="btn btn-primary btn-sm" style="margin-top:12px">Wè Kòmann Mwen</a>
    </div>
  <?php else: ?>
  <div style="display:flex;flex-direction:column;gap:12px">
  <?php foreach($myReviews as $rv):
    $imgs=json_decode($rv['images']??'[]',true); $thumb=$imgs[0]??null;
    $stars=(int)($rv['rating']??0);
    $statusLabel=['PENDING'=>'⏳ An atant','APPROVED'=>'✅ Apwouve','REJECTED'=>'❌ Rejte'][$rv['status']??'PENDING']??$rv['status'];
  ?>
  <div class="card" style="display:flex;gap:14px;align-items:flex-start">
    <?php if($thumb): ?>
      <img src="<?=htmlspecialchars($thumb)?>" style="width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid var(--border);flex-shrink:0" onerror="this.style.display='none'">
    <?php else: ?>
      <div style="width:64px;height:64px;background:var(--dark-3);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;flex-shrink:0">📦</div>
    <?php endif; ?>
    <div style="flex:1;min-width:0">
      <div style="font-size:.8rem;color:var(--gray);margin-bottom:4px">
        <a href="<?= SITE_URL ?>/frontend/pages/product.php?id=<?=$rv['product_id']?>" style="color:var(--gold);text-decoration:none"><?=htmlspecialchars($rv['product_title'])?></a>
      </div>
      <div style="font-size:1rem;margin-bottom:4px">
        <?php for($i=1;$i<=5;$i++): ?><span style="color:<?=$i<=$stars?'#f5c518':'#444'?>"><?=$i<=$stars?'★':'☆'?></span><?php endfor; ?>
        <span style="font-size:.75rem;color:var(--gray);margin-left:4px"><?=$stars?>/5</span>
      </div>
      <?php if(!empty($rv['comment'])): ?>
      <p style="font-size:.85rem;color:var(--gray-lt);margin:4px 0">"<?=htmlspecialchars(substr($rv['comment'],0,200))?>"</p>
      <?php endif; ?>
      <div style="font-size:.72rem;color:var(--gray);margin-top:6px">
        <?=date('d/m/Y',strtotime($rv['created_at']))?> • <?=$statusLabel?>
      </div>
    </div>
    <form method="POST" action="<?= SITE_URL ?>/frontend/pages/my_reviews.php" onsubmit="return confirm('Efase review sa?')">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="review_id" value="<?=$rv['id']?>">
      <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,.1);color:#f87171;border-color:rgba(239,68,68,.2);font-size:.72rem;flex-shrink:0">🗑️</button>
    </form>
  </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>