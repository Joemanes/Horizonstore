<?php
/**
 * HorizonStore — Konstriktè done Relve Bank Vandè (Retrè / Depo)
 *
 * Fonksyon sa a ekstrè AK sentetize done ki nesesè pou ni jenerasyon
 * fichye final la (PDF/DOCX/XLSX nan export_finance_report.php) ni
 * apèsi HTML anvan telechajman (preview_finance_report.php).
 *
 * Konsève EGZAKTEMAN menm lojik kalkil balans/tranzaksyon pou apèsi a
 * toujou matche fichye final la san diferans.
 */

require_once __DIR__ . '/../../../backend/helpers/report_i18n.php';

if (!function_exists('esc')) {
    function esc($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES); }
}

function hs_is_deposit_desc(string $desc): bool  { return stripos(trim($desc), 'Depo') === 0; }
function hs_is_withdrawal_desc(string $desc): bool { return stripos(trim($desc), 'Retrait') === 0; }

/**
 * @param array $req    Requête merge ($_GET + $_POST)
 * @param array $seller  Ranje kouran nan tab `sellers`
 * @param array $user    Ranje kouran nan tab `users`
 * @return array{data: array, baseFilename: string}
 */
function hs_build_finance_report_data(array $req, array $seller, array $user): array {
    $db  = getDB();
    $sid = $seller['id'];
    $uid = $seller['user_id'];

    $periode  = $req['periode'] ?? 'monthly';
    $lang     = $req['lang']    ?? 'ht';
    $mvttype  = $req['mvttype'] ?? 'both';
    if (!in_array($mvttype, ['withdrawal','deposit','both'], true)) $mvttype = 'both';
    $L = hs_report_labels($lang);

    /* 1) Entèval dat la */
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

    /* 2) Tip rapò / tit */
    switch ($mvttype) {
        case 'withdrawal': $reportTitle = $L['fin_report_title_withdrawal']; break;
        case 'deposit':    $reportTitle = $L['fin_report_title_deposit'];    break;
        default:            $reportTitle = $L['fin_report_title_both'];       break;
    }

    /* 3) Lejè konplè pou balans kap kouri */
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

    /* 4) Siyati elektwonik */
    $storeName    = $seller['store_name'] ?? 'Vandè HorizonStore';
    $sellerName   = trim(($user['prenom'] ?? '') . ' ' . ($user['name'] ?? '')) ?: $storeName;
    $sellerCategory = $seller['product_category'] ?? null;
    $statementDisclaimer = hs_report_statement_disclaimer($lang, $sellerCategory);
    $signedAt     = (new DateTime('now'))->format('d/m/Y H:i:s');
    $sigPayload   = $sid . '|' . $mvttype . '|' . $rangeStart->format('Ymd') . '|' . $rangeEnd->format('Ymd') . '|' . count($ledger) . '|' . number_format($closingBalance,2,'.','') . '|' . $signedAt;
    $sigSecret    = defined('HS_SIGNATURE_SECRET') ? HS_SIGNATURE_SECRET : 'horizonstore-default-signing-key';
    $sigCode      = strtoupper(substr(hash_hmac('sha256', $sigPayload, $sigSecret), 0, 16));
    $sigCodeFmt   = implode('-', str_split($sigCode, 4));

    $sellerSigPng = null;
    $rawSig = $req['signature_png'] ?? '';
    if (is_string($rawSig) && str_starts_with($rawSig, 'data:image/png;base64,')) {
        $b64 = substr($rawSig, strlen('data:image/png;base64,'));
        $decoded = base64_decode($b64, true);
        if ($decoded !== false && strlen($decoded) < 1_500_000 && substr($decoded, 0, 8) === "\x89PNG\r\n\x1a\n") {
            $sellerSigPng = $b64;
        }
    }

    /* 5) Pakèt done pou renderè yo */
    $accountNumber = 'HS-' . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/','',$sid), 0, 8));

    $data = [
        'lang'            => $lang,
        'labels'          => $L,
        'store_name'      => $storeName,
        'seller_name'     => $sellerName,
        'seller_email'    => $seller['contact_email'] ?? ($user['email'] ?? ''),
        'account_number'  => $accountNumber,
        'mvttype'         => $mvttype,
        'report_title'    => $reportTitle,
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
        'category_disclaimer' => $statementDisclaimer,
        'signature' => [
            'code'          => $sigCodeFmt,
            'signed_at'     => $signedAt,
            'seller_name'   => $sellerName,
            'store_name'    => $storeName,
            'seller_sig_png'=> $sellerSigPng,
            'category'      => $sellerCategory,
            'disclaimer'    => $statementDisclaimer,
        ],
    ];

    $baseFilename = 'releve_' . preg_replace('/[^a-z0-9]+/i','_', $storeName) . '_' . $rangeStart->format('Ymd') . '_' . $rangeEnd->format('Ymd');

    return ['data' => $data, 'baseFilename' => $baseFilename];
}
