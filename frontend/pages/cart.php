<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = 'Panye mwen — HorizonStore';
$cart  = getCart();
$total = getCartTotal();
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="max-width:980px;margin:40px auto;padding:0 20px">
  <h1 style="font-family:var(--font-h);font-size:1.6rem;margin-bottom:24px">
    🛒 Panye mwen <span style="font-size:.95rem;color:var(--gray);font-weight:400">(<?= getCartCount() ?> atik)</span>
  </h1>

  <?php if (empty($cart)): ?>
  <div style="text-align:center;padding:80px 20px;border:1px dashed var(--border);border-radius:var(--radius)">
    <div style="font-size:4rem;margin-bottom:16px">🛍️</div>
    <h2 style="font-family:var(--font-h);margin-bottom:10px;color:var(--white)">Panye ou vid</h2>
    <p style="color:var(--gray);margin-bottom:24px">Ou pa gen okenn pwodui nan panye ou ankò.</p>
    <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="btn btn-primary">Gade Pwodui</a>
  </div>

  <?php else: ?>
  <div style="display:grid;grid-template-columns:1fr 300px;gap:24px;align-items:start">
    <div id="cart-items-container">
      <?php foreach ($cart as $cartKey => $item):
        $img     = $item['image'] ?? '';
        $pid     = $item['id']    ?? $cartKey;
        $size    = $item['size']  ?? '';
        $color   = $item['color'] ?? '';
        $qty     = (int)($item['qty'] ?? 1);
      ?>
      <div class="cart-item" id="item-<?= htmlspecialchars($cartKey) ?>"
           style="display:flex;gap:14px;background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);padding:14px;margin-bottom:10px;align-items:center;transition:opacity .2s">
        <!-- Imaj -->
        <?php if ($img): ?>
          <img src="<?= htmlspecialchars($img) ?>" style="width:76px;height:76px;object-fit:cover;border-radius:8px;flex-shrink:0" alt="">
        <?php else: ?>
          <div style="width:76px;height:76px;background:var(--dark-3);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;flex-shrink:0">🖼️</div>
        <?php endif; ?>

        <!-- Enfòmasyon pwodui -->
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:.92rem;color:var(--white);margin-bottom:4px;line-height:1.3">
            <?= htmlspecialchars($item['title']) ?>
          </div>
          <!-- Koule ak Size si yo egziste -->
          <?php if ($color || $size): ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:4px">
            <?php if ($color): ?>
              <span style="font-size:.75rem;background:rgba(201,168,76,.1);border:1px solid rgba(201,168,76,.25);color:var(--gold);padding:2px 8px;border-radius:20px">🎨 <?= htmlspecialchars($color) ?></span>
            <?php endif; ?>
            <?php if ($size): ?>
              <span style="font-size:.75rem;background:rgba(255,255,255,.06);border:1px solid var(--border);color:var(--gray-lt);padding:2px 8px;border-radius:20px">📐 <?= htmlspecialchars($size) ?></span>
            <?php endif; ?>
          </div>
          <?php endif; ?>
          <div style="color:var(--gold);font-weight:700">HTG <?= number_format($item['price'], 2) ?></div>
        </div>

        <!-- Kontwòl kantite -->
        <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
          <button
            onclick="updateCart('<?= htmlspecialchars($cartKey, ENT_QUOTES) ?>','<?= htmlspecialchars($pid, ENT_QUOTES) ?>',<?= $qty - 1 ?>,'<?= htmlspecialchars($size, ENT_QUOTES) ?>','<?= htmlspecialchars($color, ENT_QUOTES) ?>')"
            style="width:32px;height:32px;border:1px solid var(--border);background:var(--dark-3);color:var(--white);border-radius:8px;cursor:pointer;font-size:1.1rem">−</button>
          <span style="min-width:28px;text-align:center;font-weight:700;color:var(--white)"><?= $qty ?></span>
          <button
            onclick="updateCart('<?= htmlspecialchars($cartKey, ENT_QUOTES) ?>','<?= htmlspecialchars($pid, ENT_QUOTES) ?>',<?= $qty + 1 ?>,'<?= htmlspecialchars($size, ENT_QUOTES) ?>','<?= htmlspecialchars($color, ENT_QUOTES) ?>')"
            style="width:32px;height:32px;border:1px solid var(--border);background:var(--dark-3);color:var(--white);border-radius:8px;cursor:pointer;font-size:1.1rem">+</button>
        </div>

        <!-- Total liy + bouton retire -->
        <div style="text-align:right;flex-shrink:0;min-width:100px">
          <div style="font-weight:700;color:var(--white)">HTG <?= number_format($item['price'] * $qty, 2) ?></div>
          <button
            onclick="removeFromCart('<?= htmlspecialchars($cartKey, ENT_QUOTES) ?>')"
            style="font-size:.78rem;color:var(--danger);background:none;border:1px solid rgba(228,74,74,.3);border-radius:6px;cursor:pointer;margin-top:6px;padding:3px 9px;transition:all .2s"
            onmouseover="this.style.background='rgba(228,74,74,.12)'"
            onmouseout="this.style.background='none'">
            🗑 Retire
          </button>
        </div>
      </div>
      <?php endforeach; ?>
      <a href="<?= SITE_URL ?>/frontend/pages/products.php" style="font-size:.85rem;color:var(--gray);text-decoration:none">← Kontinye achte</a>
    </div>

    <!-- Rezime -->
    <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);padding:20px;position:sticky;top:20px">
      <h2 style="font-family:var(--font-h);font-size:1.05rem;margin-bottom:16px;color:var(--white)">Rezime</h2>
      <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:.88rem">
        <span style="color:var(--gray)">Sou-total</span>
        <span id="summary-subtotal" style="color:var(--white)">HTG <?= number_format($total, 2) ?></span>
      </div>
      <div style="display:flex;justify-content:space-between;margin-bottom:16px;font-size:.88rem">
        <span style="color:var(--gray)">Livrezon</span>
        <span style="color:var(--gold)">Kalkile nan checkout</span>
      </div>
      <div style="border-top:1px solid var(--border);padding-top:14px;display:flex;justify-content:space-between;font-size:1.05rem;font-weight:700;margin-bottom:18px">
        <span style="color:var(--white)">Total</span>
        <span id="summary-total" style="color:var(--gold)">HTG <?= number_format($total, 2) ?></span>
      </div>
      <?php if (isLoggedIn() && currentUser()['role'] === 'SELLER'): ?>
      <div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:10px;padding:12px 14px;text-align:center;font-size:.85rem;color:#991b1b;font-weight:600">
        ⛔ Kont vandè pa ka fè kòmand.<br>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php" style="color:#1d4ed8;font-weight:700">Retounen nan Dashboard Vandè</a>
      </div>
      <?php elseif (isLoggedIn()): ?>
      <a href="<?= SITE_URL ?>/frontend/pages/checkout.php" class="btn btn-primary btn-full" style="display:block;text-align:center;padding:12px">Checkout <i class="fas fa-arrow-right"></i></a>
      <?php else: ?>
      <a href="<?= SITE_URL ?>/backend/auth/login.php" class="btn btn-primary btn-full" style="display:block;text-align:center;padding:12px">Konekte pou checkout</a>
      <?php endif; ?>

      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border)">
        <div style="font-size:.82rem;color:var(--gray);margin-bottom:8px">Ou gen yon koupon?</div>
        <div style="display:flex;gap:6px">
          <input type="text" id="coupon-code" placeholder="Kòd koupon"
            style="flex:1;background:var(--dark-3);border:1px solid var(--border);color:var(--white);padding:7px 10px;border-radius:8px;font-size:.82rem;outline:none">
          <button onclick="applyCoupon()"
            style="padding:7px 12px;background:transparent;border:1px solid var(--border);color:var(--gray-lt);border-radius:8px;cursor:pointer;font-size:.82rem">Aplike</button>
        </div>
        <div id="coupon-msg" style="font-size:.78rem;margin-top:6px"></div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
const SITE_URL = '<?= SITE_URL ?>';

// ── Retire yon pwodui nan panye ──────────────────────────────────────
function removeFromCart(cartKey) {
  const el = document.getElementById('item-' + cartKey);
  if (el) { el.style.opacity = '0.4'; el.style.pointerEvents = 'none'; }

  fetch(SITE_URL + '/backend/api/cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=remove&cart_key=' + encodeURIComponent(cartKey)
  })
  .then(r => r.json())
  .then(d => {
    if (d.success) {
      if (el) {
        el.style.transition = 'all .25s';
        el.style.maxHeight  = el.offsetHeight + 'px';
        setTimeout(() => {
          el.style.maxHeight  = '0';
          el.style.padding    = '0';
          el.style.margin     = '0';
          el.style.overflow   = 'hidden';
          el.style.opacity    = '0';
        }, 10);
        setTimeout(() => {
          el.remove();
          updateBadge(d.cart_count);
          // Si panye vid, rechaje pou afiche mesaj vid
          if (!document.querySelector('.cart-item')) location.reload();
        }, 280);
      }
    } else {
      if (el) { el.style.opacity = '1'; el.style.pointerEvents = ''; }
      alert('Erè: ' + (d.message || 'Pa ka retire pwodui a.'));
    }
  })
  .catch(() => {
    if (el) { el.style.opacity = '1'; el.style.pointerEvents = ''; }
    alert('Erè rezo — eseye ankò.');
  });
}

// ── Mete ajou kantite ────────────────────────────────────────────────
function updateCart(cartKey, pid, newQty, size, color) {
  if (newQty < 1) {
    removeFromCart(cartKey);
    return;
  }

  fetch(SITE_URL + '/backend/api/cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=update'
        + '&cart_key='    + encodeURIComponent(cartKey)
        + '&product_id='  + encodeURIComponent(pid)
        + '&qty='         + encodeURIComponent(newQty)
        + '&size='        + encodeURIComponent(size  || '')
        + '&color='       + encodeURIComponent(color || '')
  })
  .then(r => r.json())
  .then(d => {
    if (d.success) location.reload();
  })
  .catch(() => alert('Erè rezo — eseye ankò.'));
}

// ── Koupon ───────────────────────────────────────────────────────────
function applyCoupon() {
  const code = document.getElementById('coupon-code').value.trim();
  const msg  = document.getElementById('coupon-msg');
  if (!code) { msg.style.color = 'var(--gold)'; msg.textContent = 'Antre yon kòd koupon.'; return; }

  fetch(SITE_URL + '/backend/api/cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=coupon&code=' + encodeURIComponent(code)
  })
  .then(r => r.json())
  .then(d => {
    msg.style.color = d.success ? 'var(--success)' : 'var(--danger)';
    msg.textContent = d.message || (d.success ? '✅ Koupon aplike!' : '❌ Koupon pa valid.');
  })
  .catch(() => { msg.style.color = 'var(--danger)'; msg.textContent = 'Erè rezo.'; });
}

// ── Mete ajou badge nav ──────────────────────────────────────────────
function updateBadge(count) {
  const badge = document.querySelector('.nav-badge');
  if (badge) badge.textContent = count;
}
</script>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>