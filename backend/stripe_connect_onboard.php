<?php
/**
 * backend/payments/stripe_connect_onboard.php
 * ─────────────────────────────────────────────────────────────
 * Kreye (oswa kontinye) yon kont Stripe Express pou yon vandè,
 * epi redirije l sou paj onboarding ofisyèl Stripe la.
 *
 * IMPORTANT: Stripe Connect (transfè/payout) PA disponib pou tout
 * peyi. Si vandè a chwazi yon peyi Stripe pa sipòte (egzanp Ayiti),
 * Stripe limenm ap rejte kreyasyon kont la — nou kaptire sa epi
 * montre yon mesaj klè ki redirije vandè a sou MonCash/NatCash.
 * Nou pa "hardcode" lis peyi yo — se Stripe ki deside.
 *
 * Flux:
 *   wallet.php → (klike "Konekte Kont Stripe")
 *              → stripe_connect_onboard.php (GET: chwazi peyi)
 *              → stripe_connect_onboard.php (POST: kreye kont + AccountLink)
 *              → dashboard.stripe.com (onboarding ofisyèl Stripe)
 *              → stripe_connect_return.php (verifye + aktive)
 * ─────────────────────────────────────────────────────────────
 */
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
requireLogin();

$db   = getDB();
$user = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();
if (!$seller) {
    header('Location: ' . SITE_URL . '/seller/frontend/pages/application.php');
    exit;
}

// ── Si deja aktif, pa gen rezon retounen sou Stripe ───────────
if (($seller['stripe_connect_status'] ?? '') === 'ACTIVE') {
    setFlash('success', '✅ Kont Stripe ou deja konekte ak aktif.');
    header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
    exit;
}

$creds     = getPaymentApiCredentials('STRIPE');
$secretKey = $creds['api_secret'] ?? '';
if (empty($secretKey)) {
    setFlash('error', '⚠️ Stripe pa konfigire sou platfòm lan. Kontakte admin.');
    header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
    exit;
}

$autoload = __DIR__ . '/../../Stripe-payment-with-PHP-master/Stripe-payment-with-PHP-master/stripe/vendor/autoload.php';
if (!file_exists($autoload)) {
    setFlash('error', '⚠️ Librairi Stripe pa disponib. Kontakte admin.');
    header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
    exit;
}
require_once $autoload;
\Stripe\Stripe::setApiKey($secretKey);

// Peyi ki pi komen pami vandè ak kont bankè etranje.
// Lis sa se sèlman pou konvenyans UI — si vandè a chwazi yon peyi
// Stripe Connect pa sipòte, Stripe limenm ap rejte l pi ba.
$countries = [
    'US' => '🇺🇸 Etazini',     'CA' => '🇨🇦 Kanada',
    'FR' => '🇫🇷 Frans',       'GB' => '🇬🇧 Wayòm Ini',
    'DE' => '🇩🇪 Almay',       'ES' => '🇪🇸 Espay',
    'PT' => '🇵🇹 Pòtigal',     'BE' => '🇧🇪 Bèljik',
    'IT' => '🇮🇹 Itali',       'NL' => '🇳🇱 Pei-Ba',
    'CH' => '🇨🇭 Swis',        'BR' => '🇧🇷 Brezil',
    'MX' => '🇲🇽 Meksik',
];

// ════════════════════════════════════════════════════════════
// POST — vandè a chwazi peyi, n ap kreye kont + AccountLink
// ════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $country = trim($_POST['country'] ?? '');

    if (!isset($countries[$country])) {
        setFlash('error', '⚠️ Chwazi yon peyi valab.');
        header('Location: ' . SITE_URL . '/backend/payments/stripe_connect_onboard.php');
        exit;
    }

    try {
        $acctId = $seller['stripe_connect_id'] ?? null;

        // Kreye kont Express sèlman si li pa egziste deja
        if (!$acctId) {
            $account = \Stripe\Account::create([
                'type'         => 'express',
                'country'      => $country,
                'email'        => $user['email'] ?? null,
                'capabilities' => [
                    'transfers' => ['requested' => true],
                ],
                'business_type' => 'individual',
                'metadata' => [
                    'seller_id' => $seller['id'],
                    'platform'  => 'HorizonStore',
                ],
            ]);
            $acctId = $account->id;
            $db->prepare("UPDATE sellers SET stripe_connect_id=?, stripe_connect_status='ONBOARDING' WHERE id=?")
               ->execute([$acctId, $seller['id']]);
        }

        $link = \Stripe\AccountLink::create([
            'account'     => $acctId,
            'refresh_url' => SITE_URL . '/backend/payments/stripe_connect_onboard.php',
            'return_url'  => SITE_URL . '/backend/payments/stripe_connect_return.php',
            'type'        => 'account_onboarding',
        ]);

        header('Location: ' . $link->url);
        exit;

    } catch (\Stripe\Exception\InvalidRequestException $e) {
        // ── Peyi sa a pa sipòte pa Stripe Connect ──────────────
        $db->prepare("UPDATE sellers SET stripe_connect_status='RESTRICTED' WHERE id=?")
           ->execute([$seller['id']]);

        $pageTitle = 'Kont Stripe — HorizonStore';
        include __DIR__ . '/../../frontend/components/header.php';
        ?>
        <div style="max-width:560px;margin:60px auto;padding:0 16px">
          <div style="background:#fff;border:1.5px solid #fecaca;border-radius:16px;padding:32px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.08)">
            <div style="font-size:2.6rem;margin-bottom:12px">🚫</div>
            <h2 style="font-size:1.15rem;font-weight:800;color:#111;margin-bottom:10px">
              Stripe pa disponib pou peyi sa a
            </h2>
            <p style="color:#6b7280;font-size:.9rem;line-height:1.65;margin-bottom:22px">
              Stripe poko sipòte transfè bankè (Connect) pou peyi ou chwazi a.
              Sa pa gen rapò ak HorizonStore — se yon limit Stripe limenm enpoze.<br><br>
              Pa gen pwoblèm — itilize <strong>MonCash</strong> oswa <strong>NatCash</strong>
              pou retrait ou pou kounye a, yo ap toujou disponib epi yo rapid.
            </p>
            <a href="<?= SITE_URL ?>/seller/frontend/pages/wallet.php"
               style="display:inline-block;padding:11px 26px;background:#c9a84c;color:#1a1a1a;
                      border-radius:10px;font-weight:700;text-decoration:none;font-size:.88rem">
              ← Tounen nan Pòtfèy
            </a>
          </div>
        </div>
        <?php
        include __DIR__ . '/../../frontend/components/footer.php';
        exit;

    } catch (\Exception $e) {
        error_log('[StripeConnect Onboard] ' . $e->getMessage());
        setFlash('error', '❌ Erè Stripe: ' . $e->getMessage());
        header('Location: ' . SITE_URL . '/seller/frontend/pages/wallet.php');
        exit;
    }
}

// ════════════════════════════════════════════════════════════
// GET — montre fòm pou chwazi peyi kont bankè a
// ════════════════════════════════════════════════════════════
$pageTitle = 'Konekte Kont Stripe — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="max-width:520px;margin:50px auto;padding:0 16px">
  <div style="background:#fff;border:1.5px solid #e5e7eb;border-radius:16px;padding:30px;box-shadow:0 10px 30px rgba(0,0,0,.06)">
    <div style="text-align:center;margin-bottom:6px;font-size:2.2rem">💳</div>
    <h2 style="font-size:1.15rem;font-weight:800;color:#111;text-align:center;margin-bottom:8px">
      Konekte Kont Stripe ou
    </h2>
    <p style="color:#6b7280;font-size:.86rem;text-align:center;line-height:1.6;margin-bottom:22px">
      Pou resevwa retrait ou yo dirèkteman sou kat/kont bankè ou san pase pa admin,
      Stripe bezwen konnen ki peyi kont bankè ou ye.
    </p>

    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <label style="display:block;font-size:.74rem;font-weight:700;color:#374151;text-transform:uppercase;margin-bottom:6px">
        Peyi kont bankè ou
      </label>
      <select name="country" required
              style="width:100%;border:1.5px solid #e5e7eb;border-radius:10px;padding:11px 13px;
                     font-size:.92rem;outline:none;margin-bottom:18px;background:#fff">
        <option value="">-- Chwazi peyi --</option>
        <?php foreach ($countries as $code => $label): ?>
        <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit"
              style="width:100%;padding:13px;background:linear-gradient(135deg,#4338ca,#635bff);
                     color:#fff;border:none;border-radius:10px;font-size:.92rem;font-weight:800;
                     cursor:pointer;font-family:inherit">
        Kontinye sou Stripe →
      </button>
    </form>

    <div style="margin-top:16px;padding:11px 14px;background:#fef3c7;border-radius:9px;font-size:.78rem;color:#92400e;line-height:1.55">
      ⚠️ Si kont bankè ou se yon kont <strong>Ayisyen</strong>, Stripe pa pral aksepte l —
      itilize MonCash oswa NatCash pito pou retrait ou.
    </div>

    <a href="<?= SITE_URL ?>/seller/frontend/pages/wallet.php"
       style="display:block;text-align:center;margin-top:16px;font-size:.82rem;color:#6b7280;text-decoration:none">
      ← Tounen nan Pòtfèy
    </a>
  </div>
</div>
<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>