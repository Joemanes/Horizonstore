<?php
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../config/payment_methods.php';
requireLogin();
$db   = getDB();
$user = currentUser();

// Jwenn seller a
$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();
if (!$seller) { header("Location: " . SITE_URL . "/seller/frontend/pages/application.php"); exit; }

// ── Estati Stripe Connect (pou kat "Carte de Crédit") ────────
$stripeStatus = $seller['stripe_connect_status'] ?? 'NONE';
$stripeActive = $stripeStatus === 'ACTIVE';
$stripeLabel  = $stripeStatus === 'ONBOARDING'
    ? 'Kontinye Konfigirasyon Stripe →'
    : ($stripeStatus === 'RESTRICTED' ? 'Eseye ankò (lòt peyi) →' : 'Konekte Kont Stripe →');

$pageTitle = 'Pòtfèy — ' . htmlspecialchars($seller['store_name']);

// ── Actions ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Efase metòd peman
    if ($action === 'delete_payment_method') {
        $pmId = $_POST['pm_id'] ?? '';
        if ($pmId) {
            $db->prepare("UPDATE wallet_payment_methods SET is_active=0 WHERE id=? AND user_id=?")
               ->execute([$pmId, $user['id']]);
            setFlash('success', '🗑️ Metòd peman efase.');
        }
        header("Location: wallet.php"); exit;
    }

    // Ajoute metòd peman
    if ($action === 'add_payment_method') {
        $type    = $_POST['type'] ?? '';
        $label   = trim($_POST['label'] ?? '');
        $account = trim($_POST['account_number'] ?? '');
        $curr    = $_POST['currency'] ?? 'HTG';
        $allowed = getActiveSellerPaymentTypes();
        if ($type && $label && $account && in_array($type, $allowed)) {
            try {
                $db->prepare("INSERT INTO wallet_payment_methods (id,user_id,type,label,account_number,currency) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), $user['id'], $type, $label, $account, $curr]);
                setFlash('success', '✅ Metòd peman ajoute!');
            } catch (\Exception $e) {
                setFlash('error', 'Erè: ' . $e->getMessage());
            }
        }
        header("Location: wallet.php"); exit;
    }

    // ── Soumèt demann dépôt ─────────────────────────────────
    if ($action === 'request_deposit') {
        $amount  = (float)($_POST['amount'] ?? 0);
        $method  = trim($_POST['payment_method'] ?? '');
        $ref     = trim($_POST['reference'] ?? '');
        $note    = trim($_POST['note'] ?? '');
        $currency = $_POST['currency'] ?? 'HTG';
        $screenshotUrl = null;

        // Screenshot (opsyonèl)
        if (!empty($_FILES['screenshot']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['screenshot']['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg','jpeg','png','webp','pdf'];
            if (in_array($ext, $allowed_ext) && $_FILES['screenshot']['size'] <= 5*1024*1024) {
                $uploadDir = __DIR__ . '/../../../uploads/deposits/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $fname = 'dep_' . uuid() . '.' . $ext;
                if (move_uploaded_file($_FILES['screenshot']['tmp_name'], $uploadDir . $fname)) {
                    $screenshotUrl = 'deposits/' . $fname;
                }
            }
        }

        if ($amount <= 0) {
            setFlash('error', '⚠️ Montan dwe pozitif.');
        } elseif (!$method) {
            setFlash('error', '⚠️ Chwazi yon metòd pèman.');
        } elseif (strlen($ref) < 3) {
            setFlash('error', '⚠️ Referans tranzaksyon obligatwa (mimimòm 3 karaktè).');
        } else {
            try {
                $db->prepare(
                    "INSERT INTO deposit_requests
                       (id, seller_id, amount, currency, payment_method, reference, screenshot_url, note, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')"
                )->execute([uuid(), $seller['id'], $amount, $currency, $method, $ref, $screenshotUrl, $note ?: null]);
                setFlash('success', "✅ Demann dépôt HTG " . number_format($amount, 2) . " voye! Admin ap verifye li ak konfime li byento.");
            } catch (\Exception $e) {
                setFlash('error', 'Erè: ' . $e->getMessage());
            }
        }
        header("Location: wallet.php"); exit;
    }

    // Fè demann retrait
    if ($action === 'request_withdrawal') {
        $amount   = (float)($_POST['amount'] ?? 0);
        $currency = $_POST['currency'] ?? 'HTG';
        $card     = $_POST['payment_card'] ?? '';      // MONCASH | NATCASH | STRIPE_CONNECT (nouvo flux 3-kat)
        $cardPhone = trim($_POST['card_phone'] ?? '');
        $pmId     = '';
        $cardErr  = '';

        if ($card === 'STRIPE_CONNECT') {
            $pm = $db->prepare("SELECT id FROM wallet_payment_methods WHERE user_id=? AND type='STRIPE_CONNECT' AND is_active=1 LIMIT 1");
            $pm->execute([$user['id']]);
            $pm = $pm->fetch();
            $pmId = $pm['id'] ?? '';
            if (!$pmId) $cardErr = '⚠️ Konekte kont Stripe ou anvan ou fè yon demann sou Carte de Crédit.';

        } elseif (in_array($card, ['MONCASH', 'NATCASH'], true)) {
            $cleanPhone = preg_replace('/\D/', '', $cardPhone);
            if (strlen($cleanPhone) < 8) {
                $cardErr = '⚠️ Antre yon nimewo telefòn valab.';
            } else {
                // Find-or-create yon antre wallet_payment_methods pou nimewo sa a
                $pm = $db->prepare("SELECT id FROM wallet_payment_methods WHERE user_id=? AND type=? AND account_number=? LIMIT 1");
                $pm->execute([$user['id'], $card, $cleanPhone]);
                $pm = $pm->fetch();
                if ($pm) {
                    $pmId = $pm['id'];
                    $db->prepare("UPDATE wallet_payment_methods SET is_active=1 WHERE id=?")->execute([$pmId]);
                } else {
                    $pmId = uuid();
                    $label = ($card === 'MONCASH' ? 'MonCash ' : 'NatCash ') . $cleanPhone;
                    $db->prepare("INSERT INTO wallet_payment_methods (id,user_id,type,label,account_number,currency) VALUES (?,?,?,?,?,'HTG')")
                       ->execute([$pmId, $user['id'], $card, $label, $cleanPhone]);
                }
            }
        } else {
            // Fallback — fòm "Lòt Metòd" (Wise, Bank Ayiti, elatriye)
            $pmId = $_POST['payment_method_id'] ?? '';
        }

        // Verifye balans
        $wallet = $db->prepare("SELECT * FROM wallets WHERE user_id=?");
        $wallet->execute([$user['id']]);
        $wallet = $wallet->fetch();
        $balance = $currency === 'USD' ? ($wallet['balance_usd'] ?? 0) : ($wallet['balance_htg'] ?? 0);

        if ($cardErr) {
            setFlash('error', $cardErr);
        } elseif ($amount <= 0) {
            setFlash('error', 'Montant dwe pozitif.');
        } elseif ($amount > $balance) {
            setFlash('error', 'Balans ensifizan. Ou gen ' . number_format($balance, 2) . ' ' . $currency);
        } elseif (!$pmId) {
            setFlash('error', 'Chwazi yon metòd peman.');
        } else {
            $fee = round($amount * 0.03, 2);
            $net = $amount - $fee;
            try {
                $wid = uuid();
                $db->prepare("INSERT INTO withdrawal_requests (id,seller_id,amount,currency,fee,net_amount,payment_method_id,status) VALUES (?,?,?,?,?,?,?,'PENDING')")
                   ->execute([$wid, $seller['id'], $amount, $currency, $fee, $net, $pmId]);
                // ✅ Balans dedui sèlman lè admin apwouve — pa imedyatman
                setFlash('success', "✅ Demann retrait voye! Net: " . number_format($net, 2) . " {$currency} (frè 3%: " . number_format($fee, 2) . ")");
            } catch (\Exception $e) {
                setFlash('error', 'Erè: ' . $e->getMessage());
            }
        }
        header("Location: wallet.php"); exit;
    }
}

// ── Chaje done ───────────────────────────────────────────────
$db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(), $user['id']]);

$wallet = $db->prepare("SELECT * FROM wallets WHERE user_id=?");
$wallet->execute([$user['id']]);
$wallet = $wallet->fetch();

$payMethods = $db->prepare("SELECT * FROM wallet_payment_methods WHERE user_id=? AND is_active=1 ORDER BY created_at DESC");
$payMethods->execute([$user['id']]);
$payMethods = $payMethods->fetchAll();

$transactions = $db->prepare("SELECT wt.*, wpm.label as pm_label FROM wallet_transactions wt LEFT JOIN wallet_payment_methods wpm ON wpm.id=wt.payment_method_id WHERE wt.user_id=? ORDER BY wt.created_at DESC LIMIT 50");
$transactions->execute([$user['id']]);
$transactions = $transactions->fetchAll();

$withdrawals = $db->prepare("SELECT wr.*, wpm.label as pm_label, wpm.type as pm_type FROM withdrawal_requests wr LEFT JOIN wallet_payment_methods wpm ON wpm.id=wr.payment_method_id WHERE wr.seller_id=? ORDER BY wr.created_at DESC LIMIT 20");
$withdrawals->execute([$seller['id']]);
$withdrawals = $withdrawals->fetchAll();

// Dépôt
try {
    $deposits = $db->prepare("SELECT * FROM deposit_requests WHERE seller_id=? ORDER BY created_at DESC LIMIT 20");
    $deposits->execute([$seller['id']]);
    $deposits = $deposits->fetchAll();
} catch(\Exception $e) { $deposits = []; }

include __DIR__ . '/../../../frontend/components/header.php';

$statusColors = ['PENDING'=>'badge-warning','APPROVED'=>'badge-info','PROCESSING'=>'badge-info','COMPLETED'=>'badge-success','REJECTED'=>'badge-danger'];
?>

<div style="display:flex;gap:0;min-height:80vh">
  <!-- Sidebar -->
  <div class="seller-sidebar">
    <div style="padding:16px 0 8px;text-align:center;border-bottom:1px solid rgba(255,255,255,.08);margin-bottom:8px">
      <div style="font-size:1.3rem;font-weight:800;color:#fff"><?= htmlspecialchars($seller['store_name']) ?></div>
      <div style="font-size:.75rem;color:#94a3b8">Vandè</div>
    </div>
    <a href="dashboard.php"><i class="fas fa-chart-line"></i> <span>Dashboard</span></a>
    <a href="dashboard.php?tab=products"><i class="fas fa-box"></i> <span>Pwodui</span></a>
    <a href="dashboard.php?tab=orders"><i class="fas fa-shopping-bag"></i> <span>Lòd</span></a>
    <a href="wallet.php" class="active"><i class="fas fa-wallet"></i> <span>Pòtfèy</span></a>
    <a href="messages.php"><i class="fas fa-comments"></i> <span>Mesaj</span></a>
  </div>

  <!-- Main -->
  <div style="flex:1;padding:28px;background:var(--light);overflow-x:hidden">

    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px">
      <h1 style="font-size:1.5rem;font-weight:800">💰 Pòtfèy mwen</h1>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <button onclick="document.getElementById('depot-modal').style.display='flex'"
                class="btn btn-primary btn-sm"
                style="background:linear-gradient(135deg,#16a34a,#15803d);border:none">
          <i class="fas fa-plus-circle"></i> ➕ Dépôt
        </button>
        <a href="dashboard.php" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left"></i> Dashboard</a>
      </div>
    </div>

    <!-- ══ MODAL DÉPÔT ══════════════════════════════════════ -->
    <div id="depot-modal" onclick="if(event.target===this)this.style.display='none'"
         style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.55);align-items:center;justify-content:center;padding:16px">
      <div style="background:#fff;border-radius:18px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
        <!-- Header -->
        <div style="display:flex;align-items:center;justify-content:space-between;padding:20px 24px;border-bottom:1px solid #e5e7eb">
          <h2 style="font-size:1.1rem;font-weight:800;color:#111">➕ Fè yon Dépôt</h2>
          <button onclick="document.getElementById('depot-modal').style.display='none'"
                  style="background:#f3f4f6;border:none;border-radius:50%;width:32px;height:32px;font-size:1rem;cursor:pointer;display:flex;align-items:center;justify-content:center">✕</button>
        </div>
        <!-- Body -->
        <div style="padding:24px">
          <div style="background:linear-gradient(135deg,#f0fdf4,#dcfce7);border:1px solid #86efac;border-radius:12px;padding:14px;margin-bottom:20px;font-size:.84rem;color:#166534;line-height:1.6">
            <strong>📌 Kijan sa mache:</strong><br>
            1. Voye lajan ou sou youn nan nimewo nou yo<br>
            2. Ranpli fòm sa ak referans tranzaksyon an<br>
            3. Admin va verifye epi krede kont ou nan <strong>24h</strong>
          </div>

          <!-- Nimewo pou voye lajan -->
          <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:20px">
            <div style="font-size:.75rem;font-weight:800;color:#64748b;text-transform:uppercase;margin-bottom:10px">📲 Voye lajan sou:</div>
            <div style="display:flex;flex-direction:column;gap:8px">
              <div style="display:flex;align-items:center;gap:10px;padding:8px 12px;background:#fff;border-radius:8px;border:1px solid #e2e8f0">
                <span style="font-size:1.2rem">📱</span>
                <div>
                  <div style="font-weight:700;font-size:.88rem">MonCash</div>
                  <div style="color:#64748b;font-size:.82rem;font-family:monospace">+509 XXXX-XXXX</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;padding:8px 12px;background:#fff;border-radius:8px;border:1px solid #e2e8f0">
                <span style="font-size:1.2rem">🟠</span>
                <div>
                  <div style="font-weight:700;font-size:.88rem">NatCash</div>
                  <div style="color:#64748b;font-size:.82rem;font-family:monospace">+509 XXXX-XXXX</div>
                </div>
              </div>
            </div>
          </div>

          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="request_deposit">

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">
              <div>
                <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">Montan *</label>
                <input type="number" name="amount" min="100" step="0.01" placeholder="5000" required
                       style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none;transition:.15s"
                       onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#e5e7eb'">
              </div>
              <div>
                <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">Deviz *</label>
                <select name="currency" style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none">
                  <option value="HTG">💵 HTG </option>
                  <option value="USD">💰 USD  </option>
                </select>
              </div>
            </div>

            <div style="margin-bottom:14px">
              <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">Metòd Pèman *</label>
              <select name="payment_method" required
                      style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none;transition:.15s"
                      onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#e5e7eb'">
                <option value=""> Chwazi </option>
                <option value="MONCASH">📱 MonCash</option>
                <option value="NATCASH">🟠 NatCash</option>
                <option value="BANK">🏦 Virement Bancaire</option>
                <option value="CASH">💵 Espès (depo fizik)</option>
              </select>
            </div>

            <div style="margin-bottom:14px">
              <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">Referans Tranzaksyon * <span style="font-weight:400;text-transform:none;color:#6b7280">(nimewo konfirmasyon)</span></label>
              <input type="text" name="reference" placeholder="Egz: MC-2024-78901234" required maxlength="255"
                     style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none;transition:.15s"
                     onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#e5e7eb'">
            </div>

            <div style="margin-bottom:14px">
              <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">📸 Screenshot Prèv <span style="font-weight:400;text-transform:none;color:#6b7280">(opsyonèl, maks 5MB)</span></label>
              <input type="file" name="screenshot" accept="image/*,.pdf"
                     style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:8px 12px;font-size:.85rem;background:#f9fafb">
            </div>

            <div style="margin-bottom:20px">
              <label style="display:block;font-size:.75rem;font-weight:700;color:#374151;margin-bottom:5px;text-transform:uppercase">Nòt adisyonèl <span style="font-weight:400;text-transform:none;color:#6b7280">(opsyonèl)</span></label>
              <textarea name="note" rows="2" placeholder="Nenpòt enfòmasyon itil..."
                        style="width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none;resize:vertical;font-family:inherit;transition:.15s"
                        onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#e5e7eb'"></textarea>
            </div>

            <button type="submit"
                    style="width:100%;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;border:none;border-radius:10px;padding:12px;font-size:.95rem;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;font-family:inherit">
              <i class="fas fa-paper-plane"></i> Voye Demann Dépôt
            </button>
          </form>
        </div>
      </div>
    </div>

    <?php if ($flash = getFlash()): ?>
    <div class="flash-<?= $flash['type'] ?>" style="margin-bottom:16px;padding:12px 16px;border-radius:8px;border-left:4px solid <?= $flash['type']==='success'?'var(--success)':'var(--danger)' ?>;background:<?= $flash['type']==='success'?'#dcfce7':'#fee2e2' ?>;color:<?= $flash['type']==='success'?'#166534':'#991b1b' ?>">
      <?= htmlspecialchars($flash['msg']) ?>
    </div>
    <?php endif; ?>

    <!-- Balans -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px">
      <div class="stat-card" style="background:linear-gradient(135deg,#1e3a5f,#2563eb);color:#fff;border-radius:16px;padding:24px">
        <div style="font-size:.85rem;opacity:.8;margin-bottom:8px">💵 Balans HTG </div>
        <div style="font-size:2.2rem;font-weight:800"><?= number_format($wallet['balance_htg'] ?? 0, 2) ?> <span style="font-size:1rem;opacity:.7">HTG</span></div>
        <div style="font-size:.75rem;opacity:.6;margin-top:4px">Disponib pou retrait</div>
      </div>
      <div class="stat-card" style="background:linear-gradient(135deg,#065f46,#16a34a);color:#fff;border-radius:16px;padding:24px">
        <div style="font-size:.85rem;opacity:.8;margin-bottom:8px">💰 Balans USD </div>
        <div style="font-size:2.2rem;font-weight:800"><?= number_format($wallet['balance_usd'] ?? 0, 2) ?> <span style="font-size:1rem;opacity:.7">USD</span></div>
        <div style="font-size:.75rem;opacity:.6;margin-top:4px">Disponib pou retrait</div>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">

      <!-- ── Fè Demann Retrait — 3 KAT (menm style ak checkout) ── -->
      <div class="table-card" style="padding:20px;border-radius:14px">
        <h3 style="font-size:1rem;font-weight:700;margin-bottom:16px">📤 Demann Retrait</h3>

        <form method="POST" id="withdrawForm">
          <input type="hidden" name="action" value="request_withdrawal">
          <input type="hidden" name="currency" value="HTG">
          <input type="hidden" name="payment_card" id="wd_card" value="">

          <div class="wd-methods-grid">
            <label class="wd-method-card" onclick="selectWdCard('MONCASH', this)">
              <div class="wd-method-inner">
                <div class="wd-method-logo" style="background:linear-gradient(135deg,#0057a8,#0096d6)">
                  <span style="font-size:1.4rem">📱</span>
                </div>
                <div class="wd-method-name">MonCash</div>
                <div class="wd-method-desc">Manyèl · 24h</div>
              </div>
            </label>

            <label class="wd-method-card" onclick="selectWdCard('NATCASH', this)">
              <div class="wd-method-inner">
                <div class="wd-method-logo" style="background:linear-gradient(135deg,#c84b00,#f97316)">
                  <span style="font-size:1.4rem">🟠</span>
                </div>
                <div class="wd-method-name">NatCash</div>
                <div class="wd-method-desc">Manyèl · 24h</div>
              </div>
            </label>

            <label class="wd-method-card" onclick="selectWdCard('STRIPE_CONNECT', this)">
              <div class="wd-method-inner">
                <div class="wd-method-logo" style="background:linear-gradient(135deg,#4338ca,#635bff)">
                  <span style="font-size:1.4rem">💳</span>
                </div>
                <div class="wd-method-name">Carte de Crédit</div>
                <div class="wd-method-desc"><?= $stripeActive ? 'Otomatik' : 'Konekte kont' ?></div>
                <?php if ($stripeActive): ?>
                <div class="wd-method-badge">⚡ Otomatik</div>
                <?php endif; ?>
              </div>
            </label>
          </div>

          <!-- MonCash/NatCash: telefòn pou voye lajan an -->
          <div id="wd-phone-wrap" style="display:none;margin-top:14px">
            <label class="form-label">Nimewo Telefòn kap resevwa lajan an </label>
            <input type="text" name="card_phone" class="form-control" placeholder="+509 xxxx-xxxx">
          </div>

          <!-- Stripe — pa konekte ankò -->
          <?php if (!$stripeActive): ?>
          <div id="wd-stripe-connect-wrap" style="display:none;margin-top:14px;padding:14px;background:#f4f3ff;border:1.5px solid #c7d2fe;border-radius:10px;text-align:center">
            <div style="font-size:.84rem;color:#4338ca;margin-bottom:10px;line-height:1.5">
              🔗 Konekte kont Stripe ou pou resevwa retrait dirèkteman sou kat/kont bankè ou.
            </div>
            <a href="<?= SITE_URL ?>/backend/payments/stripe_connect_onboard.php"
               style="display:inline-block;padding:9px 18px;background:linear-gradient(135deg,#4338ca,#635bff);color:#fff;border-radius:8px;font-weight:700;font-size:.85rem;text-decoration:none">
              <?= htmlspecialchars($stripeLabel) ?>
            </a>
          </div>
          <?php endif; ?>

          <!-- Montant + soumèt -->
          <div id="wd-amount-wrap" style="display:none;margin-top:14px">
            <label class="form-label">Montant </label>
            <input type="number" name="amount" class="form-control" step="0.01" min="100" placeholder="Ex: 5000">
            <div style="background:var(--light);border-radius:8px;padding:10px;font-size:.8rem;color:var(--gray);margin:10px 0 12px">
              <i class="fas fa-info-circle"></i> Frè retrait: <strong>3%</strong>  Ou ap resevwa <strong>97%</strong> montant ou mande a.
            </div>
            <button type="submit" class="btn btn-primary btn-full">📤 Voye Demann</button>
          </div>
        </form>

        <!-- Lòt metòd (Wise, Bank Ayiti, UniCarte, elatriye) -->
        <div style="margin-top:16px;border-top:1px solid var(--border-lt,#e5e7eb);padding-top:12px">
          <button type="button" onclick="toggleOtherWd()"
                  style="background:none;border:none;color:var(--gray);font-size:.8rem;cursor:pointer;
                         text-decoration:underline;padding:0;font-family:inherit">
            Itilize yon lòt metòd (Wise, Bank, elatriye) ▾
          </button>
          <div id="wd-other-wrap" style="display:none;margin-top:12px">
            <form method="POST">
              <input type="hidden" name="action" value="request_withdrawal">
              <div class="form-group">
                <label class="form-label">Deviz</label>
                <select name="currency" class="form-control">
                  <option value="HTG">HTG </option>
                  <option value="USD">USD </option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Montant</label>
                <input type="number" name="amount" class="form-control" step="0.01" min="100" placeholder="Ex: 5000" required>
              </div>
              <div class="form-group">
                <label class="form-label">Voye nan</label>
                <?php
                  $otherPm = array_filter($payMethods, fn($pm) => $pm['type'] !== 'STRIPE_CONNECT');
                ?>
                <?php if ($otherPm): ?>
                <select name="payment_method_id" class="form-control" required>
                  <option value="">-- Chwazi metòd --</option>
                  <?php foreach ($otherPm as $pm): ?>
                  <option value="<?= $pm['id'] ?>"><?= getSellerPaymentIcon($pm['type']) . ' ' . htmlspecialchars($pm['label']) . ' — ' . htmlspecialchars($pm['account_number']) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php else: ?>
                <div style="background:#fef3c7;padding:10px;border-radius:8px;font-size:.85rem;color:#92400e">⚠️ Ajoute yon metòd peman pi ba.</div>
                <?php endif; ?>
              </div>
              <button type="submit" class="btn btn-outline btn-full">📤 Voye Demann (Lòt Metòd)</button>
            </form>
          </div>
        </div>
      </div>

      <style>
      .wd-methods-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
      @media(max-width:560px){ .wd-methods-grid{ grid-template-columns:1fr; } }
      .wd-method-card { cursor:pointer; display:block; }
      .wd-method-inner {
        border:2px solid #e5e7eb; border-radius:12px; padding:14px 6px;
        text-align:center; background:#fff; transition:all .18s;
        display:flex; flex-direction:column; align-items:center; gap:5px;
        min-height:104px; justify-content:center;
      }
      .wd-method-card.selected .wd-method-inner { border-color:#c9a84c; background:#fef9ec; box-shadow:0 0 0 1px #c9a84c; }
      .wd-method-card:hover .wd-method-inner { border-color:#cbd5e1; }
      .wd-method-logo { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; }
      .wd-method-name { font-size:.82rem; font-weight:800; color:#111; }
      .wd-method-desc { font-size:.66rem; color:#6b7280; }
      .wd-method-badge { font-size:.6rem; font-weight:700; padding:2px 7px; border-radius:20px; background:#635bff22; color:#635bff; }
      </style>

      <script>
      function selectWdCard(method, el) {
        document.querySelectorAll('.wd-method-card').forEach(c => c.classList.remove('selected'));
        el.classList.add('selected');
        document.getElementById('wd_card').value = method;

        var phoneWrap  = document.getElementById('wd-phone-wrap');
        var stripeWrap = document.getElementById('wd-stripe-connect-wrap');
        var amountWrap = document.getElementById('wd-amount-wrap');
        var phoneInput = phoneWrap.querySelector('input[name="card_phone"]');

        phoneWrap.style.display = 'none';
        if (stripeWrap) stripeWrap.style.display = 'none';
        amountWrap.style.display = 'none';
        phoneInput.required = false;

        if (method === 'MONCASH' || method === 'NATCASH') {
          phoneWrap.style.display = 'block';
          phoneInput.required = true;
          amountWrap.style.display = 'block';
        } else if (method === 'STRIPE_CONNECT') {
          <?php if ($stripeActive): ?>
          amountWrap.style.display = 'block';
          <?php else: ?>
          if (stripeWrap) stripeWrap.style.display = 'block';
          <?php endif; ?>
        }
      }
      function toggleOtherWd() {
        var w = document.getElementById('wd-other-wrap');
        w.style.display = (w.style.display === 'none' || !w.style.display) ? 'block' : 'none';
      }
      </script>

      <!-- ── Ajoute Metòd Peman ── -->
      <div class="table-card" style="padding:20px;border-radius:14px">
        <h3 style="font-size:1rem;font-weight:700;margin-bottom:16px">➕ Ajoute Metòd Peman</h3>
        <form method="POST">
          <input type="hidden" name="action" value="add_payment_method">
          <div class="form-group">
            <label class="form-label">Tip</label>
            <select name="type" id="pm_type" class="form-control" required onchange="syncCurrency(this)">
              <option value=""> Chwazi </option>
              <optgroup label="💵 HTG — Goud">
                <?php foreach (SELLER_PAYMENT_TYPES as $key => $t): ?>
                  <?php if ($t['currency'] === 'HTG' && $t['active']): ?>
                  <option value="<?= $key ?>" data-currency="HTG"><?= $t['label'] ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </optgroup>
              <optgroup label="💰 USD  ">
                <?php foreach (SELLER_PAYMENT_TYPES as $key => $t): ?>
                  <?php if ($t['currency'] === 'USD' && $t['active']): ?>
                  <option value="<?= $key ?>" data-currency="USD"><?= $t['label'] ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </optgroup>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Non Label ( Joseph Germa )</label>
            <input type="text" name="label" class="form-control" placeholder="Egz: MonCash mwen" required>
          </div>
          <div class="form-group">
            <label class="form-label" id="account_number_label">Nimewo / Kont</label>
            <input type="text" name="account_number" id="account_number_input" class="form-control" placeholder="Egz: 509 3010294" required>
          </div>
          <div class="form-group">
            <label class="form-label">Deviz <span id="currency_badge" style="font-size:.75rem;font-weight:700;padding:2px 8px;border-radius:20px;background:rgba(201,168,76,.15);color:var(--gold);margin-left:6px"></span></label>
            <select name="currency" id="pm_currency" class="form-control">
              <option value="HTG">HTG </option>
              <option value="USD">USD </option>
            </select>
          </div>
          <button type="submit" class="btn btn-primary btn-full">✅ Ajoute</button>
        </form>
        <script>
        var ACCOUNT_FIELD_CONFIG = {
          MONCASH:    { label: 'Nimewo Telefòn (MonCash)',   placeholder: 'Egz: 509 3010294' },
          NATCASH:    { label: 'Nimewo Telefòn (NatCash)',   placeholder: 'Egz: 509 3010294' },
          BANK_HAITI: { label: 'Nimewo Kont Bankè',          placeholder: 'Egz: 001-234567-01' },
          MASTERCARD: { label: 'Nimewo Kat (MasterCard)',    placeholder: 'Egz: 4123 5678 9012 3456' },
          WISE:       { label: 'Imel Kont Wise',             placeholder: 'Egz: [email protected]' },
          UNICARTE:   { label: 'Nimewo Kat (UniCarte)',      placeholder: 'Egz: 5123 4567 8901 2345' },
          BUH:        { label: 'Nimewo Kont BUH',            placeholder: 'Egz: 001-234567-01' },
          OTHER:      { label: 'Nimewo / Referans Kont',     placeholder: 'Egz: Detay kont ou' }
        };
        function syncCurrency(sel) {
          var opt = sel.options[sel.selectedIndex];
          var curr = opt.getAttribute('data-currency') || '';
          var currSel = document.getElementById('pm_currency');
          var badge   = document.getElementById('currency_badge');
          if (curr) {
            currSel.value = curr;
            badge.textContent = curr === 'HTG' ? '💵 HTG' : '💰 USD';
          } else {
            badge.textContent = '';
          }

          var label = document.getElementById('account_number_label');
          var input = document.getElementById('account_number_input');
          var cfg = ACCOUNT_FIELD_CONFIG[sel.value];
          if (cfg) {
            label.textContent = cfg.label;
            input.placeholder = cfg.placeholder;
            input.type = (sel.value === 'WISE') ? 'email' : 'text';
          } else {
            label.textContent = 'Nimewo / Kont';
            input.placeholder = 'Egz: 509 3010294';
            input.type = 'text';
          }
        }
        </script>

        <!-- Metòd existant -->
        <?php if ($payMethods): ?>
        <div style="margin-top:16px;border-top:1px solid var(--border);padding-top:12px">
          <div style="font-size:.82rem;font-weight:700;color:var(--gray);margin-bottom:8px">Metòd ou yo:</div>
          <?php foreach ($payMethods as $pm): ?>
          <div style="display:flex;align-items:center;gap:10px;padding:8px;background:var(--light);border-radius:8px;margin-bottom:6px;font-size:.82rem">
            <span style="font-size:1.1rem"><?= getSellerPaymentIcon($pm['type']) ?></span>
            <div style="flex:1">
              <div style="font-weight:600"><?= htmlspecialchars($pm['label']) ?></div>
              <div style="color:var(--gray)"><?= htmlspecialchars($pm['account_number']) ?> · <?= $pm['currency'] ?></div>
            </div>
            <form method="POST" style="margin:0" onsubmit="return confirm('Efase metòd sa a?')">
              <input type="hidden" name="action" value="delete_payment_method">
              <input type="hidden" name="pm_id" value="<?= $pm['id'] ?>">
              <button type="submit" style="background:rgba(224,82,82,.15);border:1px solid var(--danger);color:var(--danger);border-radius:6px;padding:3px 8px;font-size:.75rem;cursor:pointer">🗑️</button>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── Istorik Retrait ── -->
    <?php if ($withdrawals): ?>
    <div class="table-card" style="margin-top:20px;border-radius:14px">
      <div class="table-header">
        <h3>📋 Istorik Retrait</h3>
      </div>
      <table>
        <thead><tr>
          <th>Dat</th><th>Montant</th><th>Frè 3%</th><th>Net</th><th>Metòd</th><th>Estati</th><th>Nòt Admin</th>
        </tr></thead>
        <tbody>
          <?php foreach ($withdrawals as $w): ?>
          <tr>
            <td><?= date('d/m/Y H:i', strtotime($w['created_at'])) ?></td>
            <td><strong><?= number_format($w['amount'], 2) ?> <?= $w['currency'] ?></strong></td>
            <td style="color:var(--danger)">-<?= number_format($w['fee'], 2) ?></td>
            <td style="color:var(--success);font-weight:700"><?= number_format($w['net_amount'], 2) ?></td>
            <td><?= getSellerPaymentIcon($w['pm_type'] ?? '') . ' ' . htmlspecialchars($w['pm_label'] ?? '—') ?></td>
            <td><span class="badge <?= $statusColors[$w['status']] ?? 'badge-gray' ?>"><?= $w['status'] ?></span></td>
            <td style="font-size:.8rem;color:var(--gray)"><?= htmlspecialchars($w['admin_note'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <!-- ── Istorik Dépôt ── -->
    <?php if ($deposits): ?>
    <div class="table-card" style="margin-top:20px;border-radius:14px">
      <div class="table-header" style="display:flex;align-items:center;justify-content:space-between">
        <h3>➕ Istorik Dépôt</h3>
        <button onclick="document.getElementById('depot-modal').style.display='flex'"
                style="background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;border:none;border-radius:8px;padding:7px 14px;font-size:.8rem;font-weight:700;cursor:pointer;font-family:inherit">
          + Nouvo Dépôt
        </button>
      </div>
      <table>
        <thead><tr>
          <th>Dat</th><th>Montant</th><th>Metòd</th><th>Referans</th><th>Estati</th><th>Nòt Admin</th>
        </tr></thead>
        <tbody>
          <?php
          $depotColors = ['PENDING'=>'badge-warning','APPROVED'=>'badge-success','REJECTED'=>'badge-danger'];
          $depotLabels = ['PENDING'=>'⏳ Ap tann','APPROVED'=>'✅ Apwouve','REJECTED'=>'❌ Refize'];
          $depotMethods = ['MONCASH'=>'📱 MonCash','NATCASH'=>'🟠 NatCash','BANK'=>'🏦 Bank','CASH'=>'💵 Espès'];
          foreach ($deposits as $d): ?>
          <tr>
            <td style="font-size:.82rem;color:#6b7280"><?= date('d/m/Y H:i', strtotime($d['created_at'])) ?></td>
            <td style="font-weight:700;color:#16a34a">+<?= number_format($d['amount'], 2) ?> <?= htmlspecialchars($d['currency']) ?></td>
            <td><?= $depotMethods[$d['payment_method']] ?? htmlspecialchars($d['payment_method']) ?></td>
            <td style="font-size:.8rem;font-family:monospace;color:#374151"><?= htmlspecialchars(mb_substr($d['reference'],0,30)) ?><?= strlen($d['reference'])>30?'…':'' ?></td>
            <td><span class="badge <?= $depotColors[$d['status']] ?? 'badge-gray' ?>"><?= $depotLabels[$d['status']] ?? $d['status'] ?></span></td>
            <td style="font-size:.8rem;color:#6b7280"><?= htmlspecialchars($d['admin_note'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <!-- Pa gen dépôt ankò — montre ti mesaj -->
    <div style="margin-top:20px;background:#f0fdf4;border:1px solid #86efac;border-radius:14px;padding:24px;text-align:center">
      <div style="font-size:2rem;margin-bottom:8px">➕</div>
      <div style="font-weight:700;color:#166534;margin-bottom:6px">Pa gen dépôt ankò</div>
      <div style="font-size:.85rem;color:#4ade80;margin-bottom:14px">Fè premye dépôt ou a pou rechaje pòtfèy ou</div>
      <button onclick="document.getElementById('depot-modal').style.display='flex'"
              style="background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-size:.88rem;font-weight:700;cursor:pointer;font-family:inherit">
        ➕ Fè yon Dépôt
      </button>
    </div>
    <?php endif; ?>

    <!-- ── Istorik Tranzaksyon ── -->
    <?php if ($transactions): ?>
    <div class="table-card" style="margin-top:20px;border-radius:14px">
      <div class="table-header"><h3>📈 Istorik Tranzaksyon</h3></div>
      <table>
        <thead><tr><th>Dat</th><th>Tip</th><th>Montant</th><th>Deskripsyon</th><th>Estati</th></tr></thead>
        <tbody>
          <?php foreach ($transactions as $t): ?>
          <tr>
            <td><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>
            <td><?= $t['type'] ?></td>
            <td style="color:<?= $t['type']==='CREDIT'?'var(--success)':'var(--danger)' ?>;font-weight:700">
              <?= $t['type']==='CREDIT'?'+':'-' ?><?= number_format($t['amount'], 2) ?> <?= $t['currency'] ?>
            </td>
            <td style="font-size:.85rem"><?= htmlspecialchars($t['description'] ?? '—') ?></td>
            <td><span class="badge <?= $statusColors[$t['status']] ?? 'badge-gray' ?>"><?= $t['status'] ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <!-- Rapò Finansye — Relve Bank ── -->
    <div class="table-card" style="margin-top:20px;border-radius:14px;padding:22px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
      <div>
        <h3 style="font-size:1rem;font-weight:700;margin-bottom:4px">🏦 Relve Bank — Retrè / Depo</h3>
        <p style="font-size:.85rem;color:#94a3b8;margin:0">
          Jenere yon relve bank ofisyèl, siyen elektwonikman, pou retrè ou, depo ou, oswa tou de.
        </p>
      </div>
      <a href="<?= SITE_URL ?>/seller/frontend/pages/finance_report.php" class="btn" style="background:#FFB703;color:#0f172a;font-weight:700;white-space:nowrap">
        <i class="fas fa-file-invoice-dollar"></i> Jenere Relve Bank
      </a>
    </div>


  </div>
</div>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>