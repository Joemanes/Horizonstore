<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();

$db   = getDB();
$user = currentUser();
$uid  = $user['id'];

// Kalkile pwen total
$ptsStmt = $db->prepare("SELECT COALESCE(SUM(points),0) AS total, COALESCE(SUM(CASE WHEN type='EARN' THEN points ELSE 0 END),0) AS earned, COALESCE(SUM(CASE WHEN type='REDEEM' THEN points ELSE 0 END),0) AS used FROM loyalty_points WHERE user_id=?");
$ptsStmt->execute([$uid]);
$pts = $ptsStmt->fetch();
$balance = (int)$pts['total'];

// Nivo
function loyaltyLevel(int $pts): array {
    if ($pts >= 5000) return ['name'=>'💎 Platinyòm','color'=>'#b9f2ff','min'=>5000,'next'=>PHP_INT_MAX,'pct'=>100];
    if ($pts >= 2000) return ['name'=>'🥇 Lò',       'color'=>'#FFD700','min'=>2000,'next'=>5000, 'pct'=>round(($pts-2000)/3000*100)];
    if ($pts >= 500)  return ['name'=>'🥈 Ajan',      'color'=>'#C0C0C0','min'=>500, 'next'=>2000, 'pct'=>round(($pts-500)/1500*100)];
    return                   ['name'=>'🥉 Bronz',     'color'=>'#CD7F32','min'=>0,   'next'=>500,  'pct'=>round($pts/500*100)];
}
$level = loyaltyLevel($balance);

// Referans
$referralCode  = ensureReferralCode($uid);
$referralLink  = rtrim(SITE_URL, '/') . '/backend/auth/register.php?ref=' . $referralCode;
$referralCount = countReferrals($uid);

// Istorik dènye 20
$hist = $db->prepare("SELECT * FROM loyalty_points WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
$hist->execute([$uid]);
$hist = $hist->fetchAll();

// Koupon disponib
$coupons = $db->prepare("SELECT * FROM user_coupons WHERE user_id=? AND is_used=0 AND expires_at > NOW() ORDER BY expires_at");
$coupons->execute([$uid]);
$coupons = $coupons->fetchAll();

// Echange pwen kont koupon (aksyon)
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['redeem'])) {
    verifyCsrf();
    $cost = 2000; // 2000 pwen = Koupon 10% (maks 500 HTG)
    if ($balance >= $cost) {
        $code = 'LOYAL-' . strtoupper(substr(uniqid(),4,6));
        $db->prepare("INSERT INTO user_coupons (id,user_id,code,discount_percent,min_order,expires_at) VALUES (?,?,?,?,500,DATE_ADD(NOW(),INTERVAL 30 DAY))")
           ->execute([uuid(),$uid,$code,10]);
        $db->prepare("INSERT INTO loyalty_points (id,user_id,type,points,description) VALUES (?,?,?,?,?)")
           ->execute([uuid(),$uid,'REDEEM',-$cost,'Echange: Koupon '.$code]);
        setFlash('ok','✅ Koupon '.$code.' kreye! 10% rabè, valid 30 jou.');
        header('Location: ?'); exit;
    } else {
        setFlash('err','Pa ase pwen. Ou bezwen '.($cost-$balance).' pwen anplis.');
    }
}

$pageTitle = 'Pwogram Fidèlite — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<style>
.loy-wrap{max-width:860px;margin:32px auto;padding:0 16px}
.loy-hero{background:linear-gradient(135deg,#0b1523,#1a2433);border:1px solid var(--border);border-radius:20px;padding:32px;margin-bottom:24px;text-align:center;position:relative;overflow:hidden}
.loy-hero::before{content:'';position:absolute;top:-80px;right:-80px;width:250px;height:250px;background:radial-gradient(circle,rgba(201,168,76,.15),transparent 70%)}
.loy-pts{font-size:3.5rem;font-weight:900;color:var(--gold);line-height:1}
.loy-pts-lbl{font-size:.9rem;color:var(--gray-lt);margin-bottom:16px}
.loy-level{display:inline-block;padding:6px 20px;border-radius:20px;font-weight:800;font-size:.9rem;border:2px solid}
.progress-bar{height:10px;background:rgba(255,255,255,.1);border-radius:5px;overflow:hidden;margin:16px 0 8px}
.progress-fill{height:100%;border-radius:5px;transition:width 1s}
.loy-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px}
@media(max-width:600px){.loy-grid{grid-template-columns:1fr}}
.loy-card{background:var(--dark-2);border:1px solid var(--border);border-radius:14px;padding:20px}
.loy-card h3{font-size:.95rem;font-weight:700;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.level-row{display:flex;justify-content:space-around;flex-wrap:wrap;gap:12px}
.level-badge{text-align:center;padding:12px 16px;border-radius:12px;border:2px solid rgba(255,255,255,.1);min-width:90px}
.level-badge.active{border-color:var(--gold);background:rgba(201,168,76,.1)}
.level-badge .icon{font-size:1.6rem;display:block;margin-bottom:4px}
.level-badge .name{font-size:.75rem;font-weight:700}
.level-badge .req{font-size:.68rem;color:var(--gray-lt)}
.hist-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.05);font-size:.83rem}
.hist-row:last-child{border:none}
.pts-earn{color:#4caf7d;font-weight:700}
.pts-use{color:#e05252;font-weight:700}
.redeem-box{background:linear-gradient(135deg,rgba(201,168,76,.1),rgba(201,168,76,.03));border:1px solid rgba(201,168,76,.25);border-radius:14px;padding:24px;text-align:center;margin-bottom:24px}
.coupon-item{background:var(--dark-2);border:2px dashed rgba(201,168,76,.3);border-radius:12px;padding:16px;text-align:center;margin-bottom:10px}
.coupon-code{font-size:1.2rem;font-weight:900;color:var(--gold);letter-spacing:.1em;font-family:monospace}
.coupon-meta{font-size:.75rem;color:var(--gray-lt);margin-top:4px}
</style>

<div class="loy-wrap">
  <!-- HERO PWEN -->
  <div class="loy-hero">
    <div class="loy-pts"><?= number_format($balance) ?></div>
    <div class="loy-pts-lbl">Pwen Fidèlite</div>
    <div class="loy-level" style="color:<?= $level['color'] ?>;border-color:<?= $level['color'] ?>"><?= $level['name'] ?></div>
    <?php if($level['next'] !== PHP_INT_MAX): ?>
    <div class="progress-bar" style="margin-top:20px">
      <div class="progress-fill" style="width:<?= $level['pct'] ?>%;background:<?= $level['color'] ?>"></div>
    </div>
    <div style="font-size:.75rem;color:var(--gray-lt)"><?= number_format($level['next']-$balance) ?> pwen pou <?= ['🥉'=>'🥈 Ajan','🥈'=>'🥇 Lò','🥇'=>'💎 Platinyòm'][$level['name'][0]] ?? 'pwochen nivo' ?></div>
    <?php else: ?>
    <div style="font-size:.82rem;color:var(--gold);margin-top:12px">🏆 Ou nan nivo maksimòm!</div>
    <?php endif; ?>
    <div style="display:flex;justify-content:center;gap:24px;margin-top:20px;font-size:.82rem;color:var(--gray-lt)">
      <span>📈 Touche: <strong style="color:#4caf7d"><?= number_format($pts['earned']) ?></strong></span>
      <span>🎁 Itilize: <strong style="color:#e05252"><?= number_format(abs($pts['used'])) ?></strong></span>
    </div>
  </div>

  <!-- KÒMAN TOUCHE PWEN -->
  <div class="loy-card" style="margin-bottom:24px">
    <h3><i class="fas fa-info-circle" style="color:var(--gold)"></i> Kòman Touche Pwen?</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
      <?php foreach([
        ['🛒','Achte','1 HTG = 1 pwen sou chak achte'],
        ['⭐','Evalye','1 pwen pou chak revizyon'],
        ['👥','Referans','10 pwen lè yon zanmi rejwenn (100 pwen pou chak 10 zanmi)'],
      ] as $a): ?>
      <div style="background:rgba(255,255,255,.04);border-radius:10px;padding:14px;text-align:center">
        <span style="font-size:1.5rem;display:block;margin-bottom:6px"><?= $a[0] ?></span>
        <div style="font-weight:700;font-size:.85rem"><?= $a[1] ?></div>
        <div style="font-size:.75rem;color:var(--gray-lt)"><?= $a[2] ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ECHANGE PWEN -->
  <div class="redeem-box">
    <div style="font-size:1.1rem;font-weight:800;margin-bottom:6px">🎁 Echange Pwen pou Koupon</div>
    <div style="font-size:.85rem;color:var(--gray-lt);margin-bottom:16px">2000 pwen = Koupon 10% (maks 500 HTG)</div>
    <?php if($balance >= 2000): ?>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <button type="submit" name="redeem" class="btn btn-primary">
        <i class="fas fa-exchange-alt"></i> Echange 2000 pwen → Koupon 10%
      </button>
    </form>
    <?php else: ?>
    <div style="color:var(--gray-lt);font-size:.85rem">Ou bezwen omwen <strong style="color:var(--gold)">2000 pwen</strong> pou echange. Ou manke <strong style="color:var(--gold)"><?= number_format(2000-$balance) ?></strong> pwen.</div>
    <?php endif; ?>
  </div>

  <!-- LYEN REFERANS -->
  <div class="loy-card" style="margin-bottom:24px">
    <h3><i class="fas fa-user-plus" style="color:var(--gold)"></i> Envite Zanmi ou (<?= number_format($referralCount) ?> deja rejwenn)</h3>
    <div style="font-size:.82rem;color:var(--gray-lt);margin-bottom:12px">Chak fwa yon moun kreye yon kont ak lyen sa a, ou touche <strong style="color:var(--gold)">10 pwen</strong>. 10 zanmi = 100 pwen.</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <input id="refLinkInput" type="text" readonly value="<?= htmlspecialchars($referralLink) ?>"
             style="flex:1;min-width:220px;background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:10px 12px;color:var(--gray-lt);font-size:.82rem">
      <button type="button" class="btn btn-primary" onclick="copyReferralLink()">
        <i class="fas fa-copy"></i> Kopye
      </button>
    </div>
  </div>
  <script>
  function copyReferralLink(){
    const inp = document.getElementById('refLinkInput');
    inp.select(); inp.setSelectionRange(0, 99999);
    navigator.clipboard.writeText(inp.value).then(()=>{
      const btn = event.target.closest('button');
      const old = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-check"></i> Kopye!';
      setTimeout(()=>btn.innerHTML = old, 1800);
    });
  }
  </script>

  <div class="loy-grid">
    <!-- KOUPON AKTIF -->
    <div class="loy-card">
      <h3><i class="fas fa-ticket-alt" style="color:var(--gold)"></i> Koupon Aktif (<?= count($coupons) ?>)</h3>
      <?php if(empty($coupons)): ?>
      <div style="color:var(--gray);font-size:.82rem;text-align:center;padding:16px">Pa gen koupon pou kounye a</div>
      <?php else: foreach($coupons as $c): ?>
      <div class="coupon-item">
        <div class="coupon-code"><?= htmlspecialchars($c['code']) ?></div>
        <div class="coupon-meta"><?= $c['discount_percent'] ?>% rabè • Min <?= number_format($c['min_order']) ?> HTG</div>
        <div class="coupon-meta">Ekspire: <?= date('d/m/Y', strtotime($c['expires_at'])) ?></div>
      </div>
      <?php endforeach; endif; ?>
    </div>

    <!-- NIVO -->
    <div class="loy-card">
      <h3><i class="fas fa-star" style="color:var(--gold)"></i> Nivo Fidèlite</h3>
      <div class="level-row">
        <?php foreach([
          ['🥉 Bronz','#CD7F32','0 pwen','0+'],
          ['🥈 Ajan','#C0C0C0','500 pwen','500+'],
          ['🥇 Lò','#FFD700','2000 pwen','2000+'],
          ['💎 Platinyòm','#b9f2ff','5000 pwen','5000+'],
        ] as $lv): ?>
        <div class="level-badge <?= $level['name']===$lv[0]?'active':'' ?>">
          <span class="icon"><?= mb_substr($lv[0],0,2) ?></span>
          <div class="name" style="color:<?= $lv[1] ?>"><?= substr($lv[0],3) ?></div>
          <div class="req"><?= $lv[3] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <div style="margin-top:16px;font-size:.78rem;color:var(--gray-lt)">
        <div>🥇 Lò: livrezon gratis sou kòmand 500+ HTG</div>
        <div style="margin-top:4px">💎 Platinyòm: 5% rabè adisyonèl + sipò prioritè</div>
      </div>
    </div>
  </div>

  <!-- ISTORIK -->
  <div class="loy-card">
    <h3><i class="fas fa-history" style="color:var(--gold)"></i> Istorik Pwen</h3>
    <?php if(empty($hist)): ?>
    <div style="color:var(--gray);text-align:center;padding:24px;font-size:.85rem">Ou pa gen pwen ankò — kòmanse achte!</div>
    <?php else: ?>
    <?php foreach($hist as $h): ?>
    <div class="hist-row">
      <div>
        <div style="font-weight:600"><?= htmlspecialchars($h['description']) ?></div>
        <div style="font-size:.72rem;color:var(--gray)"><?= date('d/m/Y H:i', strtotime($h['created_at'])) ?></div>
      </div>
      <div class="<?= $h['points']>0?'pts-earn':'pts-use' ?>">
        <?= $h['points']>0?'+':'' ?><?= number_format($h['points']) ?> pts
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>