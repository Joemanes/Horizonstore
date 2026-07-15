<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../backend/helpers/wallet_helper.php';
require_once __DIR__ . '/../../../config/payment_methods.php';
requireAdmin();

$db   = getDB();
$user = currentUser();

function logAdmin(string $act, string $tt, string $tid, string $det = ''): void {
    global $db, $user;
    try {
        $db->prepare("INSERT INTO admin_logs (id,admin_id,action,target_type,target_id,details,ip_address) VALUES (?,?,?,?,?,?,?)")
           ->execute([uuid(), $user['id'], $act, $tt, $tid, $det, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (\Exception $e) {}
}
function H(float $n, string $c = 'HTG'): string { return $c . ' ' . number_format($n, 2, '.', ','); }
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

ensureHSWallet($db);
$flash = '';

// ── POST: Retrait HS ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_hs_payment_method') {
        $type    = $_POST['type'] ?? '';
        $label   = trim($_POST['label'] ?? '');
        $account = trim($_POST['account_number'] ?? '');
        $curr    = $_POST['currency'] ?? 'HTG';
        $allowed = getActiveSellerPaymentTypes();
        if ($type && $label && $account && in_array($type, $allowed)) {
            try {
                $db->prepare("INSERT INTO wallet_payment_methods (id,user_id,type,label,account_number,currency) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), HS_PLATFORM_USER_ID, $type, $label, $account, $curr]);
                logAdmin('HS_PM_ADD', 'wallet_payment_methods', HS_PLATFORM_USER_ID, "$type — $label ($account)");
                $flash = '✅ Metòd retrait ajoute!';
            } catch (\Exception $e) {
                $flash = '❌ Erè: ' . $e->getMessage();
            }
        } else {
            $flash = '❌ Ranpli tout chan yo pou ajoute yon metòd.';
        }
        header("Location: hs_wallet.php?flash=" . urlencode($flash)); exit;
    }

    if ($action === 'delete_hs_payment_method') {
        $pmId = $_POST['pm_id'] ?? '';
        if ($pmId) {
            $db->prepare("UPDATE wallet_payment_methods SET is_active=0 WHERE id=? AND user_id=?")
               ->execute([$pmId, HS_PLATFORM_USER_ID]);
            logAdmin('HS_PM_REMOVE', 'wallet_payment_methods', $pmId, '');
            $flash = '🗑️ Metòd retrait efase.';
        }
        header("Location: hs_wallet.php?flash=" . urlencode($flash)); exit;
    }

    if ($action === 'hs_withdraw') {
        $amount   = (float)($_POST['amount'] ?? 0);
        $currency = $_POST['currency']       ?? 'HTG';
        $pmId     = $_POST['payment_method_id'] ?? '';
        $note     = trim($_POST['note']      ?? '');

        $pm = null;
        if ($pmId) {
            $pmStmt = $db->prepare("SELECT * FROM wallet_payment_methods WHERE id=? AND user_id=? AND is_active=1");
            $pmStmt->execute([$pmId, HS_PLATFORM_USER_ID]);
            $pm = $pmStmt->fetch();
        }

        if (!$pm) {
            $flash = '❌ Chwazi yon metòd retrait valid (konfigire youn anba si w poko genyen).';
        } elseif ($pm['currency'] !== $currency) {
            $flash = '❌ Metòd retrait ou chwazi a se an ' . $pm['currency'] . ', men w ap retire an ' . $currency . '. Chwazi yon metòd ki nan menm deviz la.';
        } else {
            $destination = getSellerPaymentLabel($pm['type']) . ' — ' . $pm['label'] . ' (' . $pm['account_number'] . ')';
            $result = hsWithdraw($db, $amount, $currency, $destination . ($note ? " | $note" : ''), $user['id']);
            if ($result['success']) {
                logAdmin('HS_WITHDRAW', 'hs_wallet', HS_PLATFORM_USER_ID,
                    "Montan: " . H($amount, $currency) . " → $destination");
                $flash = $result['message'];
            } else {
                $flash = '❌ ' . $result['message'];
            }
        }

        header("Location: hs_wallet.php?flash=" . urlencode($flash)); exit;
    }

    header("Location: hs_wallet.php?flash=" . urlencode($flash)); exit;
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// ── Done ─────────────────────────────────────────────────────
$hsWallet = getHSWallet($db);

// Tranzaksyon HS (50 dènye)
$transactions = $db->prepare(
    "SELECT * FROM wallet_transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 50"
);
$transactions->execute([HS_PLATFORM_USER_ID]);
$transactions = $transactions->fetchAll(PDO::FETCH_ASSOC);

// Statistik
$stats = $db->prepare(
    "SELECT
        SUM(CASE WHEN type='CREDIT' THEN amount ELSE 0 END) AS total_in,
        SUM(CASE WHEN type='DEBIT'  THEN amount ELSE 0 END) AS total_out,
        COUNT(CASE WHEN type='CREDIT' THEN 1 END)            AS credit_count,
        COUNT(CASE WHEN type='DEBIT'  THEN 1 END)            AS debit_count
     FROM wallet_transactions WHERE user_id=?"
);
$stats->execute([HS_PLATFORM_USER_ID]);
$stats = $stats->fetch(PDO::FETCH_ASSOC);

// Balans total vandè yo (pou konparison)
$totalSellerBalance = $db->query(
    "SELECT COALESCE(SUM(balance_htg),0) FROM wallets WHERE user_id != '" . HS_PLATFORM_USER_ID . "'"
)->fetchColumn();

// Metòd retrait konfigire pou HS (menm sistèm ak wallet_payment_methods vandè yo)
$hsPayMethods = $db->prepare("SELECT * FROM wallet_payment_methods WHERE user_id=? AND is_active=1 ORDER BY created_at DESC");
$hsPayMethods->execute([HS_PLATFORM_USER_ID]);
$hsPayMethods = $hsPayMethods->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Wallet HorizonStore — Admin';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?></title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
:root{--bg:#f0f2f8;--s1:#fff;--s2:#f7f8fc;--s3:#eef0f8;--b1:#e4e6f0;--b2:#d6d9e8;
--blue:#4361ee;--green:#06d6a0;--red:#ef476f;--gold:#ffd166;--pur:#7b2d8b;
--tx:#1a1c2e;--tx2:#4a4c6a;--tx3:#8385a8;--r:14px;--rs:10px;
--shadow-sm:0 2px 8px rgba(67,97,238,.08);--shadow-md:0 8px 24px rgba(67,97,238,.12);}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--tx)}
.wrap{max-width:1200px;margin:0 auto;padding:28px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:12px}
.page-title{font-size:1.5rem;font-weight:900}
.back-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--rs);font-size:.83rem;font-weight:700;color:var(--tx2);text-decoration:none;transition:.15s}
.back-btn:hover{border-color:var(--blue);color:var(--blue)}
/* Balance cards */
.balance-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:28px}
.bal-card{border-radius:18px;padding:26px;color:#fff;position:relative;overflow:hidden}
.bal-card::before{content:'';position:absolute;top:-20px;right:-20px;width:100px;height:100px;border-radius:50%;background:rgba(255,255,255,.08)}
.bal-card .lbl{font-size:.8rem;opacity:.8;margin-bottom:8px;font-weight:700;letter-spacing:.04em}
.bal-card .amount{font-size:2rem;font-weight:900;line-height:1}
.bal-card .sub{font-size:.75rem;opacity:.6;margin-top:6px}
.bal-htg{background:linear-gradient(135deg,#1e3a5f,#2563eb)}
.bal-usd{background:linear-gradient(135deg,#065f46,#16a34a)}
.bal-sellers{background:linear-gradient(135deg,#6d28d9,#7c3aed)}
/* Stats */
.stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:28px}
.stat-card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px;text-align:center;box-shadow:var(--shadow-sm)}
.stat-num{font-size:1.3rem;font-weight:900}
.stat-lbl{font-size:.7rem;color:var(--tx3);margin-top:3px;font-weight:700;text-transform:uppercase}
/* Grid layout */
.content-grid{display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start}
@media(max-width:900px){.content-grid{grid-template-columns:1fr}}
/* Table */
.card{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-sm)}
.card-header{padding:16px 20px;border-bottom:1px solid var(--b1);display:flex;align-items:center;gap:10px}
.card-header h3{font-size:.95rem;font-weight:800}
table{width:100%;border-collapse:collapse}
th{background:var(--s3);padding:10px 14px;font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--tx3);text-align:left;border-bottom:1px solid var(--b1)}
td{padding:10px 14px;font-size:.82rem;border-bottom:1px solid var(--b1);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--s2)}
.badge-credit{background:rgba(6,214,160,.12);color:#028a5b;padding:2px 9px;border-radius:50px;font-size:.7rem;font-weight:800}
.badge-debit{background:rgba(239,71,111,.1);color:var(--red);padding:2px 9px;border-radius:50px;font-size:.7rem;font-weight:800}
/* Form */
.form-box{background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:20px;box-shadow:var(--shadow-sm)}
.form-box h3{font-size:.95rem;font-weight:800;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--b1)}
.form-group{margin-bottom:14px}
.form-group label{display:block;font-size:.74rem;font-weight:700;color:var(--tx2);margin-bottom:5px;text-transform:uppercase;letter-spacing:.04em}
.form-group input,.form-group select,.form-group textarea{width:100%;background:var(--s2);border:1.5px solid var(--b1);color:var(--tx);border-radius:8px;padding:9px 12px;font-size:.84rem;font-family:'Nunito',sans-serif;outline:none;transition:.15s}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--blue)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 20px;border-radius:9px;font-size:.84rem;font-weight:800;cursor:pointer;border:none;font-family:'Nunito',sans-serif;transition:.15s;width:100%}
.btn-blue{background:var(--blue);color:#fff}.btn-blue:hover{opacity:.9}
.flash-bar{padding:13px 18px;border-radius:var(--rs);margin-bottom:22px;font-size:.85rem;font-weight:700}
.flash-ok{background:rgba(6,214,160,.12);border:1px solid var(--green);color:#028a5b}
.flash-er{background:rgba(239,71,111,.1);border:1px solid var(--red);color:var(--red)}
.info-box{background:linear-gradient(135deg,rgba(67,97,238,.06),rgba(67,97,238,.02));border:1px solid rgba(67,97,238,.15);border-radius:12px;padding:14px;font-size:.8rem;color:var(--tx2);line-height:1.6;margin-bottom:14px}
.info-box strong{color:var(--blue)}
.empty{text-align:center;padding:40px;color:var(--tx3)}
</style>
</head>
<body>
<div class="wrap">

  <div class="page-header">
    <div style="display:flex;align-items:center;gap:12px">
      <a href="index.php" class="back-btn"><i class="fas fa-arrow-left"></i> Admin</a>
      <h1 class="page-title">🏦 Wallet HorizonStore</h1>
    </div>
    <div style="font-size:.8rem;color:var(--tx3)">Kont platfòm HorizonStore</div>
  </div>

  <?php if ($flash): ?>
  <div class="flash-bar <?= str_contains($flash, '✅') ? 'flash-ok' : 'flash-er' ?>"><?= esc($flash) ?></div>
  <?php endif; ?>

  <!-- Balans Cards -->
  <div class="balance-grid">
    <div class="bal-card bal-htg">
      <div class="lbl">💵 Balans HTG — HorizonStore</div>
      <div class="amount"><?= number_format($hsWallet['balance_htg'] ?? 0, 2) ?></div>
      <div class="sub">Goud disponib pou retrait HS</div>
    </div>
    <div class="bal-card bal-usd">
      <div class="lbl">💰 Balans USD — HorizonStore</div>
      <div class="amount"><?= number_format($hsWallet['balance_usd'] ?? 0, 2) ?></div>
      <div class="sub">Dola disponib pou retrait HS</div>
    </div>
    <div class="bal-card bal-sellers">
      <div class="lbl">👥 Total Balans Vandè yo</div>
      <div class="amount"><?= number_format((float)$totalSellerBalance, 2) ?></div>
      <div class="sub">HTG kominote distribye</div>
    </div>
  </div>

  <!-- Statistik -->
  <div class="stats-row">
    <div class="stat-card">
      <div class="stat-num" style="color:var(--green)"><?= H((float)($stats['total_in'] ?? 0)) ?></div>
      <div class="stat-lbl">Total Komisyon Resevwa</div>
    </div>
    <div class="stat-card">
      <div class="stat-num" style="color:var(--red)"><?= H((float)($stats['total_out'] ?? 0)) ?></div>
      <div class="stat-lbl">Total Retrè HS</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= (int)($stats['credit_count'] ?? 0) ?></div>
      <div class="stat-lbl">Tranzaksyon Kredi</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= (int)($stats['debit_count'] ?? 0) ?></div>
      <div class="stat-lbl">Retrè Efektye</div>
    </div>
  </div>

  <div class="content-grid">

    <!-- Istorik Tranzaksyon -->
    <div class="card">
      <div class="card-header">
        <i class="fas fa-history" style="color:var(--blue)"></i>
        <h3>Istorik Tranzaksyon HS</h3>
      </div>
      <?php if (empty($transactions)): ?>
        <div class="empty">
          <div style="font-size:2.5rem;margin-bottom:10px">🏦</div>
          <strong>Pa gen tranzaksyon ankò</strong><br>
          <small>Yo ap parèt isit apre kliyan yo kòmanse peye.</small>
        </div>
      <?php else: ?>
      <table>
        <thead><tr>
          <th>Dat</th><th>Tip</th><th>Montan</th><th>Deskripsyon</th>
        </tr></thead>
        <tbody>
          <?php foreach ($transactions as $t): ?>
          <tr>
            <td style="font-size:.76rem;color:var(--tx3)">
              <?= date('d/m/Y', strtotime($t['created_at'])) ?><br>
              <span style="color:var(--tx3)"><?= date('H:i', strtotime($t['created_at'])) ?></span>
            </td>
            <td>
              <span class="badge-<?= strtolower($t['type']) === 'credit' ? 'credit' : 'debit' ?>">
                <?= $t['type'] === 'CREDIT' ? '↑ KREDI' : '↓ DEBI' ?>
              </span>
            </td>
            <td style="font-weight:800;color:<?= $t['type'] === 'CREDIT' ? 'var(--green)' : 'var(--red)' ?>">
              <?= $t['type'] === 'CREDIT' ? '+' : '-' ?><?= number_format($t['amount'], 2) ?> <?= $t['currency'] ?>
            </td>
            <td style="font-size:.78rem;color:var(--tx2);max-width:300px">
              <?= esc(mb_substr($t['description'] ?? '—', 0, 80)) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- Fòmilè Retrait HS -->
    <div id="retrait">
      <div class="form-box">
        <h3>💸 Fè Retrait HS</h3>
        <div class="info-box">
          <strong>Kòman sa mache:</strong><br>
          • Komisyon vandè (%) monte otomatikman isit apre chak pèman.<br>
          • Frè 3% sou chak retrait vandè tou monte isit.<br>
          • Ou ka retire lajan sa sou yon kont MonCash, NatCash, Bank, etc.
        </div>
        <form method="POST" onsubmit="return confirm('Konfime retrait HS sa a?')">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="hs_withdraw">
          <div class="form-group">
            <label>Deviz</label>
            <select name="currency" id="hs_wd_currency" class="form-control" onchange="hsFilterDestByCurrency()">
              <option value="HTG">HTG — Goud (<?= number_format($hsWallet['balance_htg'] ?? 0, 2) ?> disponib)</option>
              <option value="USD">USD — Dola (<?= number_format($hsWallet['balance_usd'] ?? 0, 2) ?> disponib)</option>
            </select>
          </div>
          <div class="form-group">
            <label>Montan</label>
            <input type="number" name="amount" step="0.01" min="1"
                   placeholder="Egz: 5000" required>
          </div>
          <div class="form-group">
            <label>Destinasyon (kote lajan ale)</label>
            <?php if ($hsPayMethods): ?>
            <select name="payment_method_id" id="hs_wd_destination" required>
              <option value="">-- Chwazi yon metòd --</option>
              <?php foreach ($hsPayMethods as $pm): ?>
              <option value="<?= $pm['id'] ?>" data-currency="<?= esc($pm['currency']) ?>">
                <?= getSellerPaymentIcon($pm['type']) . ' ' . esc(getSellerPaymentLabel($pm['type'])) . ' — ' . esc($pm['label']) . ' (' . esc($pm['account_number']) . ') · ' . esc($pm['currency']) ?>
              </option>
              <?php endforeach; ?>
            </select>
            <div id="hs_wd_empty_msg" style="display:none;font-size:.78rem;color:var(--tx3);margin-top:6px">
              ⚠️ Ou pa gen okenn metòd konfigire nan deviz sa a. Ajoute youn anba nan "Konfigire Metòd Retrait".
            </div>
            <?php else: ?>
            <div style="font-size:.8rem;color:var(--tx3);background:var(--s2);border:1.5px dashed var(--b2);border-radius:8px;padding:12px">
              ⚠️ Ou poko konfigire okenn metòd retrait. Ajoute youn nan seksyon "🏦 Konfigire Metòd Retrait" anba a.
            </div>
            <?php endif; ?>
          </div>
          <div class="form-group">
            <label>Nòt adisyonèl (opsyonèl)</label>
            <textarea name="note" rows="2" placeholder="Referans, rezon..."></textarea>
          </div>
          <button type="submit" class="btn btn-blue" <?= $hsPayMethods ? '' : 'disabled' ?>>
            <i class="fas fa-money-bill-wave"></i> Fè Retrait HS
          </button>
        </form>
      </div>

      <!-- Konfigire Metòd Retrait HS -->
      <div class="form-box" style="margin-top:16px">
        <h3>🏦 Konfigire Metòd Retrait</h3>

        <?php if ($hsPayMethods): ?>
        <div style="margin-bottom:16px">
          <?php foreach ($hsPayMethods as $pm): ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 12px;background:var(--s2);border:1px solid var(--b1);border-radius:8px;margin-bottom:8px">
            <div style="font-size:.83rem">
              <strong><?= getSellerPaymentIcon($pm['type']) . ' ' . esc($pm['label']) ?></strong><br>
              <span style="color:var(--tx3);font-size:.76rem"><?= esc($pm['account_number']) ?> · <?= esc($pm['currency']) ?></span>
            </div>
            <form method="POST" onsubmit="return confirm('Efase metòd sa a?')">
              <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="delete_hs_payment_method">
              <input type="hidden" name="pm_id" value="<?= $pm['id'] ?>">
              <button type="submit" style="background:none;border:none;color:var(--red);cursor:pointer;font-size:.9rem" title="Efase">🗑️</button>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST">
          <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="add_hs_payment_method">
          <div class="form-group">
            <label>Tip</label>
            <select name="type" id="hs_pm_type" class="form-control" required onchange="hsSyncCurrency(this)">
              <option value=""> Chwazi </option>
              <optgroup label="💵 HTG — Goud">
                <?php foreach (SELLER_PAYMENT_TYPES as $key => $t): ?>
                  <?php if ($t['currency'] === 'HTG' && $t['active']): ?>
                  <option value="<?= $key ?>" data-currency="HTG"><?= $t['label'] ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </optgroup>
              <optgroup label="💰 USD — Dola">
                <?php foreach (SELLER_PAYMENT_TYPES as $key => $t): ?>
                  <?php if ($t['currency'] === 'USD' && $t['active']): ?>
                  <option value="<?= $key ?>" data-currency="USD"><?= $t['label'] ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </optgroup>
            </select>
          </div>
          <div class="form-group">
            <label>Non Label</label>
            <input type="text" name="label" placeholder="Non ki sou kont la" required>
          </div>
          <div class="form-group">
            <label>Nimewo / Kont</label>
            <input type="text" name="account_number" placeholder=" 509-3010-294" required>
          </div>
          <div class="form-group">
            <label>Deviz</label>
            <select name="currency" id="hs_pm_currency">
              <option value="HTG">HTG </option>
              <option value="USD">USD </option>
            </select>
          </div>
          <button type="submit" class="btn btn-blue" style="background:var(--green)">
            <i class="fas fa-plus"></i> Ajoute Metòd
          </button>
        </form>
      </div>

      <!-- Lyen rapid -->
      <div style="margin-top:16px;background:var(--s1);border:1px solid var(--b1);border-radius:var(--r);padding:16px">
        <div style="font-size:.8rem;font-weight:800;color:var(--tx3);margin-bottom:10px;text-transform:uppercase">Lyen Rapid</div>
        <a href="withdrawals.php" style="display:flex;align-items:center;gap:8px;padding:9px;border-radius:8px;text-decoration:none;color:var(--tx2);font-size:.84rem;font-weight:700;transition:.15s;border:1px solid var(--b1);margin-bottom:8px" onmouseover="this.style.borderColor='var(--blue)'" onmouseout="this.style.borderColor='var(--b1)'">
          <i class="fas fa-exchange-alt" style="color:var(--blue)"></i> Retrait Vandè yo
        </a>
        <a href="deposits.php" style="display:flex;align-items:center;gap:8px;padding:9px;border-radius:8px;text-decoration:none;color:var(--tx2);font-size:.84rem;font-weight:700;transition:.15s;border:1px solid var(--b1);margin-bottom:8px" onmouseover="this.style.borderColor='var(--blue)'" onmouseout="this.style.borderColor='var(--b1)'">
          <i class="fas fa-plus-circle" style="color:var(--green)"></i> Depo Vandè yo
        </a>
        <a href="commissions.php" style="display:flex;align-items:center;gap:8px;padding:9px;border-radius:8px;text-decoration:none;color:var(--tx2);font-size:.84rem;font-weight:700;transition:.15s;border:1px solid var(--b1)" onmouseover="this.style.borderColor='var(--blue)'" onmouseout="this.style.borderColor='var(--b1)'">
          <i class="fas fa-percent" style="color:var(--gold)"></i> Komisyon Vandè yo
        </a>
      </div>
    </div>

  </div>
</div>
<script>
function hsSyncCurrency(sel) {
    var opt = sel.options[sel.selectedIndex];
    var curr = opt ? opt.getAttribute('data-currency') : null;
    if (curr) document.getElementById('hs_pm_currency').value = curr;
}

function hsFilterDestByCurrency() {
    var currSel = document.getElementById('hs_wd_currency');
    var destSel = document.getElementById('hs_wd_destination');
    if (!currSel || !destSel) return;
    var curr = currSel.value;
    var anyVisible = false;
    var hadSelected = false;

    Array.prototype.forEach.call(destSel.options, function(opt) {
        if (!opt.value) return; // kite "  Chwazi yon metòd " toujou parèt
        var match = opt.getAttribute('data-currency') === curr;
        opt.hidden = !match;
        opt.disabled = !match;
        if (match) anyVisible = true;
        if (match && opt.selected) hadSelected = true;
    });

    if (!hadSelected) destSel.value = '';

    var emptyMsg = document.getElementById('hs_wd_empty_msg');
    if (emptyMsg) emptyMsg.style.display = anyVisible ? 'none' : 'block';
}
document.addEventListener('DOMContentLoaded', hsFilterDestByCurrency);
</script>
</body>
</html>