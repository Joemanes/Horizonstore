<?php
// admin/sub_login.php — Page koneksyon pou Sous Admin
session_start();

// Si deja konekte kòm sous admin, redirije
if (!empty($_SESSION['sub_admin_id'])) {
    header('Location: ../frontend/pages/sub_dashboard.php'); exit;
}

require_once __DIR__ . '/../../backend/helpers/functions.php';
$db = getDB();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email  = trim($_POST['email']  ?? '');
    $passwd = trim($_POST['password'] ?? '');

    if ($email && $passwd) {
        try {
            $st = $db->prepare("SELECT * FROM sub_admins WHERE email = ? AND is_active = 1 LIMIT 1");
            $st->execute([$email]);
            $sa = $st->fetch(PDO::FETCH_ASSOC);

            if ($sa && password_verify($passwd, $sa['password'])) {
                // Bon modpas — kreye sesyon
                $_SESSION['sub_admin_id']    = $sa['id'];
                $_SESSION['sub_admin_name']  = trim($sa['prenom'] . ' ' . $sa['name']);
                $_SESSION['sub_admin_email'] = $sa['email'];
                $_SESSION['sub_admin_perms'] = json_decode($sa['permissions'] ?? '[]', true);

                // Mete ajou last_login
                $db->prepare("UPDATE sub_admins SET last_login = NOW() WHERE id = ?")
                   ->execute([$sa['id']]);

                header('Location: ../frontend/pages/sub_dashboard.php'); exit;
            } else {
                $error = 'Email oswa modpas enkòrèk.';
            }
        } catch (Exception $e) {
            $error = 'Erè sistèm. Tanpri eseye ankò.';
        }
    } else {
        $error = 'Tanpri ranpli tout champ yo.';
    }
}
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>HorizonStore — Sous Admin Login</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;600;700;800;900&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:#0d0820;min-height:100vh;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
body::before{content:'';position:fixed;inset:0;background:radial-gradient(ellipse 700px 500px at 20% 30%,rgba(67,97,238,.18),transparent 60%),radial-gradient(ellipse 500px 400px at 80% 80%,rgba(114,9,183,.12),transparent 60%);pointer-events:none}
.wrap{width:100%;max-width:420px;padding:20px;position:relative;z-index:1}
.card{background:rgba(255,255,255,.04);border:1.5px solid rgba(255,255,255,.1);border-radius:24px;padding:40px 36px;backdrop-filter:blur(20px);box-shadow:0 32px 80px rgba(0,0,0,.4)}
.logo{text-align:center;margin-bottom:32px}
.logo-img{height:48px;width:auto;margin-bottom:12px}
.logo-title{font-family:'Barlow',sans-serif;font-size:24px;font-weight:900;color:#fff;letter-spacing:-.5px}
.logo-title span{color:#4cc9f0}
.logo-sub{font-size:11px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:2px;margin-top:4px}
.badge{display:inline-flex;align-items:center;gap:6px;background:rgba(201,168,76,.12);border:1px solid rgba(201,168,76,.25);border-radius:99px;padding:5px 14px;font-size:11px;font-weight:700;color:#c9a84c;margin-bottom:28px}
h2{font-family:'Barlow',sans-serif;font-size:20px;font-weight:800;color:#fff;margin-bottom:6px}
p.sub{font-size:12px;color:rgba(255,255,255,.45);margin-bottom:24px}
.fg{margin-bottom:16px}
.fl{display:block;font-size:10px;font-weight:800;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:1.2px;margin-bottom:6px}
.fi{width:100%;background:rgba(255,255,255,.06);border:1.5px solid rgba(255,255,255,.1);color:#fff;font-family:'Nunito',sans-serif;font-size:13.5px;font-weight:600;padding:11px 14px;border-radius:12px;outline:none;transition:all .2s}
.fi:focus{border-color:#4361ee;background:rgba(67,97,238,.08);box-shadow:0 0 0 3px rgba(67,97,238,.15)}
.fi::placeholder{color:rgba(255,255,255,.25)}
.err{background:rgba(239,71,111,.1);border:1px solid rgba(239,71,111,.3);border-radius:10px;padding:10px 14px;font-size:12.5px;color:#ff6b6b;margin-bottom:16px;display:flex;align-items:center;gap:7px}
.btn{width:100%;padding:13px;background:linear-gradient(135deg,#4361ee,#3a0ca3);color:#fff;font-family:'Barlow',sans-serif;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;transition:all .2s;box-shadow:0 8px 24px rgba(67,97,238,.35);letter-spacing:.3px}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 32px rgba(67,97,238,.45)}
.btn:active{transform:translateY(0)}
.back{text-align:center;margin-top:20px}
.back a{font-size:12px;color:rgba(255,255,255,.35);text-decoration:none;transition:color .2s}
.back a:hover{color:rgba(255,255,255,.7)}
.dots{position:fixed;inset:0;pointer-events:none;z-index:0}
.dot{position:absolute;border-radius:50%;animation:float linear infinite}
@keyframes float{0%{transform:translateY(0) rotate(0);opacity:0}10%{opacity:1}90%{opacity:1}100%{transform:translateY(-100vh) rotate(720deg);opacity:0}}
</style>
</head>
<body>

<div class="wrap">
  <div class="card">
    <div class="logo">
      <img src="<?= SITE_URL ?>/images/hs_logo.png" alt="HorizonStore" class="logo-img" onerror="this.style.display='none'">
      <div class="logo-title">Horizon<span>Store</span></div>
      <div class="logo-sub">Centre de Contrôle</div>
    </div>

    <div style="text-align:center;margin-bottom:24px">
      <div class="badge">🛡️ Sous Administrateur</div>
      <h2>Koneksyon</h2>
      <p class="sub">Antre enfòmasyon ou pou aksede panel ou</p>
    </div>

    <?php if ($error): ?>
    <div class="err">🚫 <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <div class="fg">
        <label class="fl">Adrès Imel</label>
        <input class="fi" type="email" name="email" placeholder="sous.admin@horizonstore.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus>
      </div>
      <div class="fg">
        <label class="fl">Modpas</label>
        <input class="fi" type="password" name="password" placeholder="••••••••••" required>
      </div>
      <button class="btn" type="submit">🔐 Konekte</button>
    </form>

    <div class="back">
      <a href="index.php">← Retounen nan Admin prensipal</a>
    </div>
  </div>
</div>

</body>
</html>