<?php
require_once __DIR__ . '/../backend/helpers/functions.php';
if (currentAgent()) { header("Location: " . SITE_URL . "/agent/frontend/pages/dashboard.php"); exit; }
$flash = getFlash();
function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Konekte Ajan — HorizonStore Livrezon</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;
  background:linear-gradient(135deg,#0f172a,#1e2a4a);padding:20px}
.box{background:#fff;border-radius:20px;padding:34px 30px;max-width:380px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.logo{text-align:center;font-family:'Barlow',sans-serif;font-weight:900;font-size:22px;color:#0f172a;margin-bottom:2px}
.tag{text-align:center;font-size:12px;color:#8385a8;margin-bottom:24px;font-weight:700;letter-spacing:.5px;text-transform:uppercase}
.fg{margin-bottom:14px}
.fl{display:block;font-size:11px;font-weight:800;color:#4a4c6a;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px}
.fi{width:100%;background:#f7f8fc;border:1.5px solid #e4e6f0;border-radius:10px;padding:12px 14px;font-size:14px;font-weight:600;outline:none}
.fi:focus{border-color:#4361ee}
.btn{width:100%;padding:13px;border:none;border-radius:12px;background:#4361ee;color:#fff;font-weight:800;font-size:14px;cursor:pointer;margin-top:6px}
.btn:hover{background:#3451d1}
.flash{padding:11px 14px;border-radius:10px;margin-bottom:16px;font-size:12.5px;font-weight:700;background:#fdeaea;color:#d6293e}
.foot{text-align:center;margin-top:18px;font-size:11.5px;color:#b0b2cc}
</style>
</head>
<body>
<div class="box">
  <div class="logo">🚚 HorizonStore</div>
  <div class="tag">Pòtay Ajan Livrezon</div>
  <?php if ($flash): ?><div class="flash"><?= esc($flash['msg']) ?></div><?php endif; ?>
  <form method="POST" action="backend/auth.php">
    <input type="hidden" name="action" value="login">
    <div class="fg">
      <label class="fl">Kòd Ajan</label>
      <input class="fi" name="agent_code" placeholder="HS-XXXXXX" required autofocus autocapitalize="characters">
    </div>
    <div class="fg">
      <label class="fl">Modpas</label>
      <input class="fi" type="password" name="password" required>
    </div>
    <button class="btn" type="submit">🔓 Konekte</button>
  </form>
  <div class="foot">Kont sa a rezève pou Ajan Livrezon apwouve yo.</div>
</div>
</body>
</html>
