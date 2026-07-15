<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
requireLogin();
$pageTitle = 'Demann An Atant — HorizonStore';

$db   = getDB();
$user = currentUser();

// Si pa gen sesyon pending, chèche nan baz done
if (empty($_SESSION['seller_pending_until'])) {
    $sel = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
    $sel->execute([$user['id']]);
    $seller = $sel->fetch();
    if ($seller && $seller['doc_status'] === 'APPROVED') {
        header("Location: " . SITE_URL . "/seller/frontend/pages/dashboard.php"); exit;
    }
    if (!$seller) {
        header("Location: " . SITE_URL . "/seller/frontend/pages/application.php"); exit;
    }
    $_SESSION['seller_pending_until'] = time() + rand(300, 600);
    $_SESSION['seller_pending_id']    = $seller['id'];
}

$pendingUntil = (int) $_SESSION['seller_pending_until'];
$sellerId     = $_SESSION['seller_pending_id'] ?? '';
$secondsLeft  = max(0, $pendingUntil - time());

// AJAX check: apwouve otomatik le tan fini
if (isset($_GET['check'])) {
    header('Content-Type: application/json');
    if (time() >= $pendingUntil && $sellerId) {
        $db->prepare("UPDATE sellers SET doc_status='APPROVED', registration_fee_paid=1 WHERE id=?")
           ->execute([$sellerId]);
        $db->prepare("INSERT INTO notifications (id, user_id, type, title, body) VALUES (?,?,?,?,?)")
           ->execute([uuid(), $user['id'], 'SELLER_APPROVED', 'Boutik ou apwouve!', 'Felisitasyon! Kont vande ou aktif kounye a. Ou ka komanse vann.']);
        unset($_SESSION['seller_pending_until'], $_SESSION['seller_pending_id']);
        echo json_encode(['approved' => true, 'redirect' => SITE_URL . '/seller/frontend/pages/dashboard.php']);
    } else {
        echo json_encode(['approved' => false, 'seconds_left' => max(0, $pendingUntil - time())]);
    }
    exit;
}

include __DIR__ . '/../../frontend/components/header.php';
?>
<div style="min-height:70vh;display:flex;align-items:center;justify-content:center;padding:40px 20px">
<div style="text-align:center;max-width:480px">

  <div style="font-size:4rem;margin-bottom:16px" id="mainIcon">&#x23F3;</div>

  <h2 style="font-family:var(--font-h);font-size:1.8rem;margin-bottom:12px" id="mainTitle">Demann ou An Atant</h2>
  <p style="color:var(--gray-lt);margin-bottom:24px" id="mainDesc">
    Sistèm nou ap verifye dokiman ou otomatikman.<br>
    <strong style="color:var(--gold)">Pa fèmen paj sa a.</strong>
  </p>

  <!-- Kont arebò -->
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);padding:20px;margin-bottom:16px" id="countdownBlock">
    <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--gray);margin-bottom:12px">Tan rete anvan konfirmasyon</div>
    <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:14px">
      <div style="text-align:center">
        <div id="dMin" style="background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:10px 16px;font-size:2rem;font-weight:900;color:var(--gold);font-family:monospace;min-width:70px">00</div>
        <div style="font-size:.7rem;color:var(--gray);margin-top:4px;text-transform:uppercase">Minit</div>
      </div>
      <div style="font-size:2rem;font-weight:900;color:var(--gold);margin-bottom:20px">:</div>
      <div style="text-align:center">
        <div id="dSec" style="background:var(--dark-3);border:1px solid var(--border);border-radius:8px;padding:10px 16px;font-size:2rem;font-weight:900;color:var(--gold);font-family:monospace;min-width:70px">00</div>
        <div style="font-size:.7rem;color:var(--gray);margin-top:4px;text-transform:uppercase">Segond</div>
      </div>
    </div>
    <div style="background:var(--dark-3);border-radius:99px;height:5px;overflow:hidden">
      <div id="progressFill" style="height:100%;border-radius:99px;background:var(--gold);width:0%;transition:width 1s linear"></div>
    </div>
  </div>

  <!-- Etap estati — menm style orijinal -->
  <div style="background:var(--dark-2);border:1px solid var(--border);border-radius:var(--radius);padding:20px;text-align:left;margin-bottom:20px;font-size:.85rem;color:var(--gray-lt)">
    <p>&#x2705; Kont kreye</p>
    <p>&#x2705; Dokiman soumèt</p>
    <p>&#x2705; Frè enskripsyon peye</p>
    <p id="statusLine" style="color:var(--gold)">&#x23F3; Verifikasyon otomatik ap fèt...</p>
  </div>

  <a href="<?= SITE_URL ?>/" class="btn btn-outline" id="backBtn">&#x2190; Retounen Boutik</a>

</div>
</div>

<script>
(function () {
    var TOTAL = <?= $secondsLeft ?>;
    var remaining = TOTAL;

    var dMin   = document.getElementById('dMin');
    var dSec   = document.getElementById('dSec');
    var fill   = document.getElementById('progressFill');
    var status = document.getElementById('statusLine');

    function pad(n) { return String(n).padStart(2, '0'); }

    function render() {
        var m = Math.floor(remaining / 60);
        var s = remaining % 60;
        dMin.textContent = pad(m);
        dSec.textContent = pad(s);
        var pct = ((TOTAL - remaining) / TOTAL) * 100;
        fill.style.width = pct + '%';
        if (pct >= 70) {
            status.textContent = '\u23F3 Aktivasyon kont vande...';
        } else if (pct >= 30) {
            status.textContent = '\u23F3 Verifikasyon idantite...';
        }
    }

    function checkApproval() {
        fetch('?check=1')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.approved) {
                    showApproved(data.redirect);
                } else {
                    remaining = data.seconds_left;
                }
            })
            .catch(function() {});
    }

    function showApproved(url) {
        clearInterval(timer);
        document.getElementById('mainIcon').textContent  = '\uD83C\uDF89';
        document.getElementById('mainTitle').textContent = 'Boutik ou Apwouve!';
        document.getElementById('mainDesc').innerHTML    = 'Felisitasyon! Kont vande ou <strong style="color:var(--gold)">aktif kounye a</strong>.<br>Ou redirijye otomatik nan 3 segond...';
        document.getElementById('countdownBlock').style.display = 'none';
        status.style.color   = '#4caf7d';
        status.textContent   = '\u2705 Kont vande aktif!';
        document.getElementById('backBtn').href        = url;
        document.getElementById('backBtn').textContent = '\uD83C\uDFEA Ale nan Dashboard mwen';
        setTimeout(function() { window.location.href = url; }, 3000);
    }

    render();

    var timer = setInterval(function () {
        if (remaining <= 0) {
            clearInterval(timer);
            fill.style.width = '100%';
            checkApproval();
            return;
        }
        remaining--;
        render();
        if (remaining % 15 === 0) checkApproval();
    }, 1000);
})();
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>