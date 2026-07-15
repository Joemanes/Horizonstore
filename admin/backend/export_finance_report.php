<?php
/**
 * HorizonStore — Relve Bank Admin (Retrè / Depo pou nenpòt vandè)
 * admin/backend/export_finance_report.php
 *
 * Menm jenerasyon relve bank ak sistèm vandè a (seller/backend/export_finance_report.php),
 * men Admin ka jenere l pou NENPÒT vandè lè l bay yon seller_id.
 *
 * Paramèt GET/POST:
 *   seller_id = <id vandè>  (OBLIGATWA)
 *   periode   = daily | weekly | monthly | quarterly | semiannual | annual | custom
 *   mvttype   = withdrawal | deposit | both
 *   format    = pdf | docx | xlsx
 *   rlang     = ht | fr | en | es   (oswa 'lang')
 */

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/report_i18n.php';
requireAdmin();

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

$req = array_merge($_GET, $_POST);

$db = getDB();

$sellerId = trim((string)($req['seller_id'] ?? ''));
if ($sellerId === '') { header("Location: " . SITE_URL . "/admin/frontend/pages/index.php?tab=sellers"); exit; }

$sq = $db->prepare("SELECT s.*, u.name, u.prenom, u.email FROM sellers s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
$sq->execute([$sellerId]);
$seller = $sq->fetch(PDO::FETCH_ASSOC);
if (!$seller) { header("Location: " . SITE_URL . "/admin/frontend/pages/index.php?tab=sellers"); exit; }

$uid = $seller['user_id'];

$periode  = $req['periode'] ?? 'monthly';
$format   = $req['format']  ?? 'pdf';
$lang     = $req['rlang']   ?? $req['lang'] ?? 'ht';
$mvttype  = $req['mvttype'] ?? 'both';
if (!in_array($mvttype, ['withdrawal','deposit','both'], true)) $mvttype = 'both';
$L = hs_report_labels($lang);

/* ══════════════════════════════════════════════════════════════
   1) DETÈMINE ENTÈVAL DAT LA
   ══════════════════════════════════════════════════════════════ */
$today      = new DateTime('now');
$moisLabels = $L['months'];

switch ($periode) {
    case 'daily':
        $d = $req['date'] ?? $today->format('Y-m-d');
        $rangeStart = DateTime::createFromFormat('Y-m-d', $d) ?: new DateTime('today');
        $rangeStart->setTime(0,0,0);
        $rangeEnd = (clone $rangeStart)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y');
        $periodeNonKout = $L['period_daily'];
        break;

    case 'weekly':
        $wk = $req['week'] ?? $today->format('o-\WW');
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', $wk, $mm)) {
            $wy = (int)$mm[1]; $wn = (int)$mm[2];
        } else {
            $wy = (int)$today->format('o'); $wn = (int)$today->format('W');
        }
        $rangeStart = (new DateTime())->setISODate($wy, $wn, 1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+6 days')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_weekly'], $wn, $wy);
        break;

    case 'monthly':
        $m = $req['month'] ?? $today->format('Y-m');
        $parts = explode('-', $m);
        $y = (int)($parts[0] ?? $today->format('Y'));
        $mo = (int)($parts[1] ?? $today->format('m'));
        $rangeStart = (new DateTime())->setDate($y,$mo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_monthly'], $moisLabels[$mo] ?? '', $y);
        break;

    case 'quarterly':
        $y = (int)($req['year'] ?? $today->format('Y'));
        $q = max(1, min(4, (int)($req['quarter'] ?? ceil((int)$today->format('n')/3))));
        $startMo = (($q-1)*3)+1;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+2 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_quarterly'], $q, $y);
        break;

    case 'semiannual':
        $y = (int)($req['year'] ?? $today->format('Y'));
        $h = (int)($req['half'] ?? ($today->format('n') <= 6 ? 1 : 2));
        $startMo = $h === 1 ? 1 : 7;
        $rangeStart = (new DateTime())->setDate($y,$startMo,1)->setTime(0,0,0);
        $rangeEnd   = (clone $rangeStart)->modify('+5 months')->modify('last day of this month')->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_semiannual'], ($h===1 ? $L['period_semiannual_h1'] : $L['period_semiannual_h2']), $y);
        break;

    case 'annual':
        $y = (int)($req['year'] ?? $today->format('Y'));
        $rangeStart = (new DateTime())->setDate($y,1,1)->setTime(0,0,0);
        $rangeEnd   = (new DateTime())->setDate($y,12,31)->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = sprintf($L['period_annual'], $y);
        break;

    case 'custom':
    default:
        $s = $req['start'] ?? $today->format('Y-m-01');
        $e = $req['end']   ?? $today->format('Y-m-d');
        $rangeStart = (DateTime::createFromFormat('Y-m-d', $s) ?: new DateTime('first day of this month'))->setTime(0,0,0);
        $rangeEnd   = (DateTime::createFromFormat('Y-m-d', $e) ?: new DateTime('today'))->setTime(23,59,59);
        $periodeLabel   = $rangeStart->format('d/m/Y') . ' — ' . $rangeEnd->format('d/m/Y');
        $periodeNonKout = $L['period_custom'];
        break;
}
$sqlEnd = $rangeEnd->format('Y-m-d H:i:s');

switch ($mvttype) {
    case 'withdrawal': $reportTitle = $L['fin_report_title_withdrawal']; break;
    case 'deposit':    $reportTitle = $L['fin_report_title_deposit'];    break;
    default:            $reportTitle = $L['fin_report_title_both'];       break;
}

/* ══════════════════════════════════════════════════════════════
   2) LEJÈ KONPLÈ (menm lojik ak seller/backend/export_finance_report.php)
   ══════════════════════════════════════════════════════════════ */
$stmt = $db->prepare("
    SELECT wt.*, wpm.label AS pm_label
    FROM wallet_transactions wt
    LEFT JOIN wallet_payment_methods wpm ON wpm.id = wt.payment_method_id
    WHERE wt.user_id = ?
      AND wt.created_at <= ?
    ORDER BY wt.created_at ASC, wt.id ASC
");
$stmt->execute([$uid, $sqlEnd]);
$allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

function hs_is_deposit_desc(string $desc): bool  { return stripos(trim($desc), 'Depo') === 0; }
function hs_is_withdrawal_desc(string $desc): bool { return stripos(trim($desc), 'Retrait') === 0; }

$running = 0.0;
$rangeStartTs = $rangeStart->getTimestamp();
$ledger = [];

foreach ($allRows as $t) {
    $desc   = (string)($t['description'] ?? '');
    $amount = (float)$t['amount'];
    $delta  = ($t['type'] === 'CREDIT') ? $amount : (($t['type'] === 'DEBIT') ? -$amount : 0.0);
    $tsCreated = (new DateTime($t['created_at']))->getTimestamp();

    $running += $delta;
    if ($tsCreated < $rangeStartTs) continue;

    $isDeposit    = $t['type'] === 'CREDIT' && hs_is_deposit_desc($desc);
    $isWithdrawal = $t['type'] === 'DEBIT'  && hs_is_withdrawal_desc($desc);

    if (!$isDeposit && !$isWithdrawal) continue;
    if ($mvttype === 'deposit'    && !$isDeposit)    continue;
    if ($mvttype === 'withdrawal' && !$isWithdrawal) continue;

    $ledger[] = [
        'date_fmt'     => (new DateTime($t['created_at']))->format('d/m/Y H:i'),
        'type'         => $isDeposit ? 'DEPOSIT' : 'WITHDRAWAL',
        'type_label'   => $isDeposit ? $L['txn_type_deposit'] : $L['txn_type_withdrawal'],
        'description'  => ($isDeposit ? $L['txn_type_deposit'] : $L['txn_type_withdrawal']) . (($t['reference_id'] || !empty($t['pm_label'])) ? ' — ' . ($t['reference_id'] ?: $t['pm_label']) : ''),
        'amount'       => $amount,
        'fee'          => (float)$t['fee'],
        'net_amount'   => (float)$t['net_amount'],
        'currency'     => $t['currency'],
        'reference'    => $t['reference_id'] ?: ($t['pm_label'] ?? '—'),
        'status'       => $t['status'],
        'status_label' => $L['txn_status_' . strtolower($t['status'])] ?? $t['status'],
        'balance_after'=> $running,
    ];
}

$closingBalance = $running;
$deltaInPeriod = 0.0;
foreach ($allRows as $t) {
    $tsCreated = (new DateTime($t['created_at']))->getTimestamp();
    if ($tsCreated >= $rangeStartTs) {
        $amount = (float)$t['amount'];
        $deltaInPeriod += ($t['type'] === 'CREDIT') ? $amount : (($t['type'] === 'DEBIT') ? -$amount : 0.0);
    }
}
$openingBalance = $closingBalance - $deltaInPeriod;

$totalDeposit = 0.0; $totalWithdrawal = 0.0; $totalFee = 0.0;
foreach ($ledger as $t) {
    if ($t['type'] === 'DEPOSIT')    $totalDeposit    += $t['net_amount'];
    if ($t['type'] === 'WITHDRAWAL') $totalWithdrawal += $t['net_amount'];
    $totalFee += $t['fee'];
}

/* ══════════════════════════════════════════════════════════════
   3) SIYATI ELEKTWONIK — kòd verifikasyon HorizonStore.
      NÒT: se Admin ki jenere dokiman sa a nan non platfòm lan; kòm
      vandè a pa la pou siyen ak men, bwat "Vandè" ap montre sa.
   ══════════════════════════════════════════════════════════════ */
$storeName    = $seller['store_name'] ?? 'Vandè HorizonStore';
$sellerName   = trim(($seller['prenom'] ?? '') . ' ' . ($seller['name'] ?? '')) ?: $storeName;
$adminUser    = currentUser();
$adminName    = trim(($adminUser['prenom'] ?? '') . ' ' . ($adminUser['name'] ?? '')) ?: 'Admin HorizonStore';
$signedAt     = (new DateTime('now'))->format('d/m/Y H:i:s');
$sigPayload   = $sellerId . '|' . $mvttype . '|' . $rangeStart->format('Ymd') . '|' . $rangeEnd->format('Ymd') . '|' . count($ledger) . '|' . number_format($closingBalance,2,'.','') . '|' . $signedAt . '|ADMIN:' . $adminName;
$sigSecret    = defined('HS_SIGNATURE_SECRET') ? HS_SIGNATURE_SECRET : 'horizonstore-default-signing-key';
$sigCode      = strtoupper(substr(hash_hmac('sha256', $sigPayload, $sigSecret), 0, 16));
$sigCodeFmt   = implode('-', str_split($sigCode, 4));

/* ══════════════════════════════════════════════════════════════
   4) PAKÈT DONE POU RENDERÈ YO (menm renderè ak vandè a)
   ══════════════════════════════════════════════════════════════ */
$accountNumber = 'HS-' . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/','',$sellerId), 0, 8));

$data = [
    'lang'            => $lang,
    'labels'          => $L,
    'store_name'      => $storeName,
    'seller_name'     => $sellerName,
    'seller_email'    => $seller['contact_email'] ?? ($seller['email'] ?? ''),
    'account_number'  => $accountNumber,
    'mvttype'         => $mvttype,
    'report_title'    => $reportTitle . ' (' . $L['sig_hs_role'] . ': ' . $adminName . ')',
    'periode_titre'   => $reportTitle,
    'periode_label'   => $periodeLabel,
    'genere_le'       => (new DateTime('now'))->format('d/m/Y H:i'),
    'opening_balance' => $openingBalance,
    'opening_row_date'=> $rangeStart->format('d/m/Y'),
    'closing_balance' => $closingBalance,
    'transactions'    => $ledger,
    'totals'          => [
        'total_deposit'    => $totalDeposit,
        'total_withdrawal' => $totalWithdrawal,
        'total_fee'        => $totalFee,
        'net_flow'         => $closingBalance - $openingBalance,
        'count'            => count($ledger),
    ],
    'signature' => [
        'code'          => $sigCodeFmt,
        'signed_at'     => $signedAt,
        'seller_name'   => $sellerName,
        'store_name'    => $storeName,
        'seller_sig_png'=> null, // vandè a pa la — pa gen siyati desine sou vèsyon Admin
    ],
];

$baseFilename = 'releve_admin_' . preg_replace('/[^a-z0-9]+/i','_', $storeName) . '_' . $rangeStart->format('Ymd') . '_' . $rangeEnd->format('Ymd');

require __DIR__ . '/../../seller/backend/report_renderers/render_finance_' . (in_array($format,['pdf','docx','xlsx']) ? $format : 'pdf') . '.php';
