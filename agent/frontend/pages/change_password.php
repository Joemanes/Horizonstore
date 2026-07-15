<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireAgent();
$agent = currentAgent();
$flash = getFlash();
function esc($s):string{ return htmlspecialchars($s??'', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Chanje Modpas — Ajan Livrezon</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Barlow:wght@800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f0f2f8;padding:20px}
.box{background:#fff;border-radius:20px;padding:32px 28px;max-width:380px;width:100%;box-shadow:0 10px 40px rgba(0,0,0,.08)}
.title{font-family:'Barlow',sans-serif;font-weight:900;font-size:19px;margin-bottom:4px}
.sub{font-size:12.5px;color:#8385a8;margin-bottom:20px}
.fg{margin-bottom:14px}
.fl{display:block;font-size:11px;font-weight:800;color:#4a4c6a;text-transform:uppercase;margin-bottom:6px}
.fi{width:100%;background:#f7f8fc;border:1.5px solid #e4e6f0;border-radius:10px;padding:11px 13px;font-size:14px}
.btn{width:100%;padding:13px;border:none;border-radius:12px;background:#4361ee;color:#fff;font-weight:800;cursor:pointer;margin-top:6px}
.flash{padding:11px 14px;border-radius:10px;margin-bottom:16px;font-size:12.5px;font-weight:700}
.flash.error{background:#fdeaea;color:#d6293e}
.flash.success{background:#e6faf3;color:#06a877}
</style>
</head>
<body>
<div class="box">
  <div class="title">🔐 Premye Koneksyon</div>
  <div class="sub">Byenveni <?= esc($agent['first_name']) ?>! Ou dwe chanje modpas ou anvan ou kontinye.</div>
  <?php if ($flash): ?><div class="flash <?= esc($flash['type']) ?>"><?= esc($flash['msg']) ?></div><?php endif; ?>
  <form method="POST" action="../../backend/auth.php">
    <input type="hidden" name="action" value="change_password">
    <div class="fg">
      <label class="fl">Nouvo Modpas (min. 8 karaktè)</label>
      <input class="fi" type="password" name="new_password" minlength="8" required>
    </div>
    <div class="fg">
      <label class="fl">Konfime Modpas</label>
      <input class="fi" type="password" name="confirm_password" minlength="8" required>
    </div>
    <button class="btn" type="submit">✅ Chanje Modpas</button>
  </form>
</div>
</body>
</html>
