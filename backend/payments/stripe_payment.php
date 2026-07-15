<?php
/**
 * backend/payments/stripe_payment.php
 * ─────────────────────────────────────────────────────────────
 * Paj pèman Stripe — kliyan rive isit apre checkout.php.
 * Montre fòmilè kart Stripe Elements epi voye token nan
 * stripe_process.php via AJAX.
 *
 * Flux:
 *   checkout.php → backend/payments/stripe_payment.php?order_id=XXX
 *                → (kliyan ranpli kart → AJAX)
 *                → backend/payments/stripe_process.php
 *                → frontend/pages/order_confirmation.php?id=XXX
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
requireLogin();

$orderId = trim($_GET['order_id'] ?? '');
if (!$orderId) {
    header('Location: ' . SITE_URL . '/frontend/pages/cart.php');
    exit;
}

$db   = getDB();
$user = currentUser();

$orderStmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");
$orderStmt->execute([$orderId, $user['id']]);
$order = $orderStmt->fetch();

if (!$order || !in_array($order['payment_status'], ['PENDING'])) {
    setFlash('error', 'Kòmann invalide oswa deja paye.');
    header('Location: ' . SITE_URL . '/customer/frontend/pages/orders.php');
    exit;
}

// ── Jwenn Stripe public key ───────────────────────────────────
$creds = getPaymentApiCredentials('STRIPE');
$stripePubKey = $creds['api_key'] ?? '';

if (empty($stripePubKey) || empty($creds['api_secret'])) {
    setFlash('error', 'Stripe pa konfigire. Kontakte admin.');
    header('Location: ' . SITE_URL . '/frontend/pages/checkout.php');
    exit;
}

// ── Konvèti HTG → USD ─────────────────────────────────────────
// Mete ajou RATE_HTG_TO_USD selon taux reyèl jounen an
define('RATE_HTG_TO_USD', 130.0);
$totalHTG = (float)$order['total'];
$totalUSD = round($totalHTG / RATE_HTG_TO_USD, 2);
if ($totalUSD < 0.50) $totalUSD = 0.50;

// Mete estati PENDING_STR
$db->prepare(
    "UPDATE orders SET payment_method='STRIPE' WHERE id=? AND payment_status='PENDING'"
)->execute([$orderId]);

$pageTitle = 'Pèman Kart — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
.str-wrap{min-height:80vh;display:flex;align-items:center;justify-content:center;padding:30px 16px}
.str-box{width:100%;max-width:460px;background:var(--dark-2);border:1px solid var(--border);border-radius:16px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.4)}
.str-head{background:linear-gradient(135deg,#4338ca,#635bff);padding:20px 26px;display:flex;align-items:center;justify-content:space-between}
.str-head-title{font-size:1.05rem;font-weight:800;color:#fff;display:flex;align-items:center;gap:8px}
.str-head-lock{background:rgba(255,255,255,.15);border-radius:7px;padding:5px 10px;font-size:.7rem;color:rgba(255,255,255,.85);font-weight:700;display:flex;align-items:center;gap:4px}
.str-order{padding:14px 26px;background:rgba(99,91,255,.06);border-bottom:1px solid rgba(99,91,255,.15);display:flex;justify-content:space-between;align-items:center}
.str-order-num{font-size:.76rem;color:#8b8fff;font-weight:700}
.str-order-amt{font-size:1.2rem;font-weight:800;color:#fff}
.str-order-sub{font-size:.68rem;color:#64748b;margin-top:1px}
.str-logos{display:flex;gap:6px;padding:14px 26px 0;align-items:center}
.str-logo-chip{padding:3px 9px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:4px;font-size:.67rem;color:#94a3b8;font-weight:700}
.str-body{padding:16px 26px 26px}
.str-field{margin-bottom:13px}
.str-label{display:block;font-size:.69rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:5px}
.str-input{width:100%;padding:11px 13px;background:rgba(255,255,255,.05);border:1.5px solid rgba(99,91,255,.25);color:#e2e8f0;border-radius:8px;font-size:.9rem;outline:none;box-sizing:border-box;transition:border-color .2s;font-family:inherit}
.str-input:focus{border-color:#635bff;background:rgba(99,91,255,.08)}
.str-input::placeholder{color:#475569}
#str-card-element{padding:11px 13px;background:rgba(255,255,255,.05);border:1.5px solid rgba(99,91,255,.25);border-radius:8px;transition:border-color .2s}
#str-card-element.StripeElement--focus{border-color:#635bff;background:rgba(99,91,255,.08)}
#str-card-element.StripeElement--invalid{border-color:#f87171}
#str-card-errors{font-size:.74rem;color:#f87171;margin-top:6px;min-height:17px}
.str-pay-btn{width:100%;padding:14px;background:linear-gradient(135deg,#4338ca,#635bff);color:#fff;border:none;border-radius:9px;font-size:.97rem;font-weight:800;cursor:pointer;transition:all .2s;margin-top:6px;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 4px 18px rgba(99,91,255,.35);font-family:inherit}
.str-pay-btn:hover:not(:disabled){box-shadow:0 6px 26px rgba(99,91,255,.5);transform:translateY(-1px)}
.str-pay-btn:disabled{opacity:.6;cursor:not-allowed;transform:none}
.str-secure{display:flex;align-items:center;justify-content:center;gap:5px;font-size:.67rem;color:#475569;margin-top:12px}
.str-secure a{color:#6366f1;text-decoration:none}
.str-back{display:flex;align-items:center;justify-content:center;gap:4px;font-size:.76rem;color:#64748b;margin-top:12px;cursor:pointer;text-decoration:none;transition:color .2s}
.str-back:hover{color:#94a3b8}
.str-alert{padding:9px 13px;border-radius:7px;font-size:.79rem;margin-bottom:13px;display:none;align-items:center;gap:7px}
.str-alert.error{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.3);color:#f87171}
.str-alert.success{background:rgba(76,175,125,.1);border:1px solid rgba(76,175,125,.3);color:#4caf7d}
body.theme-light .str-box{background:#fff;border-color:#e2e8f0}
body.theme-light .str-order{background:#f4f3ff;border-color:#c7d2fe}
body.theme-light .str-input{background:#f8fafc;border-color:#c7d2fe;color:#1e1b4b}
body.theme-light .str-input::placeholder{color:#94a3b8}
body.theme-light #str-card-element{background:#f8fafc;border-color:#c7d2fe}
body.theme-light .str-order-amt{color:#1e1b4b}
body.theme-light .str-logo-chip{background:#f1f5f9;border-color:#e2e8f0;color:#475569}
</style>

<script src="https://js.stripe.com/v3/"></script>

<div class="str-wrap">
  <div class="str-box">

    <div class="str-head">
      <div class="str-head-title">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
          <rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>
        </svg>
        Pèman pa Kart
      </div>
      <div class="str-head-lock">
        <i class="fas fa-lock" style="font-size:.6rem"></i> SSL
      </div>
    </div>

    <div class="str-order">
      <div>
        <div class="str-order-num">Kòmann #<?= htmlspecialchars($order['order_number']) ?></div>
        <div class="str-order-sub">HorizonStore · <?= htmlspecialchars($user['name'] ?? $user['prenom'] ?? '') ?></div>
      </div>
      <div style="text-align:right">
        <div class="str-order-amt">$<?= number_format($totalUSD, 2) ?></div>
        <div class="str-order-sub">≈ <?= number_format($totalHTG, 0) ?> HTG</div>
      </div>
    </div>

    <div class="str-logos">
      <span class="str-logo-chip">VISA</span>
      <span class="str-logo-chip">Mastercard</span>
      <span class="str-logo-chip">Amex</span>
      <span class="str-logo-chip">Discover</span>
      <span style="margin-left:auto;font-size:.63rem;color:#475569">
        <i class="fas fa-shield-alt" style="color:#635bff"></i> Stripe PCI-DSS
      </span>
    </div>

    <div class="str-body">
      <div class="str-alert" id="strAlert"></div>

      <form id="stripeForm">
        <input type="hidden" name="order_id" value="<?= htmlspecialchars($orderId) ?>">
        <input type="hidden" name="_csrf"    value="<?= csrfToken() ?>">

        <div class="str-field">
          <label class="str-label" for="strCardholder">Non sou kart la</label>
          <input type="text" id="strCardholder" class="str-input"
                 placeholder="JEAN PAUL PIERRE"
                 autocomplete="cc-name" spellcheck="false"
                 style="text-transform:uppercase" required>
        </div>

        <div class="str-field">
          <label class="str-label">Nimewo Kart · Ekspirasyon · CVC</label>
          <div id="str-card-element"></div>
          <div id="str-card-errors"></div>
        </div>

        <button type="submit" class="str-pay-btn" id="strPayBtn">
          <i class="fas fa-lock" style="font-size:.8rem"></i>
          Peye $<?= number_format($totalUSD, 2) ?> USD
        </button>
      </form>

      <div class="str-secure">
        <i class="fas fa-shield-alt" style="color:#635bff"></i>
        Pèman kripte — pwoteje pa
        <a href="https://stripe.com" target="_blank" rel="noopener">Stripe</a>
        · Kart ou pa janm sou sèvè nou.
      </div>

      <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" class="str-back">
        <i class="fas fa-arrow-left" style="font-size:.68rem"></i>
        Tounen nan kòmann yo
      </a>
    </div>
  </div>
</div>

<script>
(function(){
  var PK          = <?= json_encode($stripePubKey) ?>;
  var AMOUNT      = "<?= number_format($totalUSD, 2) ?>";
  var ORDER_ID    = <?= json_encode($orderId) ?>;
  var CSRF        = <?= json_encode(csrfToken()) ?>;
  var PROCESS_URL = <?= json_encode(SITE_URL . '/backend/payments/stripe_process.php') ?>;

  var stripe   = Stripe(PK);
  var elements = stripe.elements();

  var card = elements.create('card', {
    hidePostalCode: true,
    style: {
      base: {
        color:'#e2e8f0',fontFamily:'"Inter","Helvetica Neue",Helvetica,sans-serif',
        fontSmoothing:'antialiased',fontSize:'15px',
        '::placeholder':{color:'#475569'},iconColor:'#8b8fff'
      },
      invalid:{color:'#f87171',iconColor:'#f87171'}
    }
  });
  card.mount('#str-card-element');
  card.addEventListener('change',function(e){
    document.getElementById('str-card-errors').textContent = e.error ? e.error.message : '';
  });

  document.getElementById('stripeForm').addEventListener('submit',function(e){
    e.preventDefault();
    var holder = document.getElementById('strCardholder').value.trim();
    if (!holder){ showAlert('Antre non titilè kart la.','error'); return; }

    setLoading(true);
    stripe.createToken(card,{name:holder}).then(function(result){
      if (result.error){
        document.getElementById('str-card-errors').textContent = result.error.message;
        setLoading(false); return;
      }
      fetch(PROCESS_URL,{
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({stripeToken:result.token.id,order_id:ORDER_ID,_csrf:CSRF,cardholder:holder})
      })
      .then(function(r){return r.json();})
      .then(function(data){
        if(data.success){
          showAlert('✅ Pèman reyisi! Redireksyon...','success');
          setTimeout(function(){window.location.href=data.redirect;},1200);
        }else{
          showAlert(data.error||'❌ Pèman echwe. Eseye ankò.','error');
          setLoading(false);
        }
      })
      .catch(function(){
        showAlert('❌ Erè rezo. Eseye ankò.','error');
        setLoading(false);
      });
    });
  });

  function setLoading(on){
    var btn=document.getElementById('strPayBtn');
    btn.disabled=on;
    btn.innerHTML=on
      ?'<i class="fas fa-spinner fa-spin"></i> Tretman...'
      :'<i class="fas fa-lock" style="font-size:.8rem"></i> Peye $'+AMOUNT+' USD';
  }
  function showAlert(msg,type){
    var el=document.getElementById('strAlert');
    el.textContent=msg;el.className='str-alert '+type;el.style.display='flex';
    if(type==='error')setTimeout(function(){el.style.display='none';},6000);
  }
})();
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>
