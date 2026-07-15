<?php
/**
 * ══════════════════════════════════════════════════════════════
 *  HorizonStore — Wallet Helper Santral
 *  Fichye sa jere tout kredi/debi wallet pou vandè ak platfòm HS
 *
 *  Fonksyon prensipal:
 *    creditSellersForOrder($db, $order)  → krede vandè yo apre pèman
 *    creditHSCommission($db, ...)        → krede wallet HS (platfòm)
 *    hsWithdraw($db, $amount, $currency) → HS fè retrait
 *    getHSWallet($db)                    → balans wallet HS
 * ══════════════════════════════════════════════════════════════
 */

// ── ID fiks pou wallet platfòm HS ────────────────────────────
// Pa chanje sa — ID sa idantifye kont HS nan tablo wallets
define('HS_PLATFORM_USER_ID', 'hs-platform-horizonstore-2024');
define('HS_WITHDRAWAL_FEE_RATE', 0.03); // 3% frè sou chak retrait vandè

/**
 * Asire wallet HS platfòm egziste nan BD
 */
function ensureHSWallet(PDO $db): void {
    try {
        $db->prepare(
            "INSERT IGNORE INTO wallets (id, user_id, balance_htg, balance_usd)
             VALUES (?, ?, 0.00, 0.00)"
        )->execute([uuid(), HS_PLATFORM_USER_ID]);
    } catch (\Exception $e) {
        error_log('[HSWallet] ensureHSWallet error: ' . $e->getMessage());
    }
}

/**
 * Retounen balans wallet HS platfòm
 */
function getHSWallet(PDO $db): array {
    ensureHSWallet($db);
    $s = $db->prepare("SELECT * FROM wallets WHERE user_id=?");
    $s->execute([HS_PLATFORM_USER_ID]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: ['balance_htg' => 0, 'balance_usd' => 0];
}

/**
 * Krede wallet HS platfòm ak komisyon yon vandè
 *
 * @param PDO    $db
 * @param string $sellerId    ID vandè a (sellers.id)
 * @param float  $commission  Montan komisyon HTG
 * @param string $orderNumber Referans kòmann
 * @param string $source      'MONCASH'|'NATCASH'|'STRIPE'|'MANUAL'
 */
function creditHSCommission(PDO $db, string $sellerId, float $commission, string $orderNumber, string $source = 'PAYMENT'): void {
    if ($commission <= 0) return;
    ensureHSWallet($db);
    try {
        // Krede balans HS
        $db->prepare("UPDATE wallets SET balance_htg = balance_htg + ? WHERE user_id=?")
           ->execute([$commission, HS_PLATFORM_USER_ID]);

        // Istorik
        $db->prepare(
            "INSERT INTO wallet_transactions
               (id, user_id, type, amount, currency, fee, net_amount, description, status)
             VALUES (?, ?, 'CREDIT', ?, 'HTG', 0, ?, ?, 'COMPLETED')"
        )->execute([
            uuid(),
            HS_PLATFORM_USER_ID,
            $commission,
            $commission,
            "Komisyon kòmann #{$orderNumber} — Vandè:{$sellerId} ({$source})"
        ]);
    } catch (\Exception $e) {
        error_log('[HSWallet] creditHSCommission error: ' . $e->getMessage());
    }
}

/**
 * Krede pòtfèy chak vandè apre pèman konfime
 * + Krede komisyon sou wallet HS platfòm
 *
 * @param PDO    $db
 * @param array  $order      Ranje kòmann nan BD (orders row)
 * @param string $source     'MONCASH'|'NATCASH'|'STRIPE'|'MANUAL'
 * @return array             ['credited'=>bool, 'sellers'=>[...]]
 */
function creditSellersForOrder(PDO $db, array $order, string $source = 'PAYMENT'): array {
    $result = ['credited' => false, 'sellers' => []];

    try {
        // Verifye si deja krede (pa fè doub kredi)
        $already = $db->prepare(
            "SELECT COUNT(*) FROM wallet_transactions
             WHERE description LIKE ? AND user_id != ? AND type='CREDIT'"
        );
        $already->execute(["%#{$order['order_number']}%", HS_PLATFORM_USER_ID]);
        if ((int)$already->fetchColumn() > 0) {
            error_log("[WalletHelper] Kòmann #{$order['order_number']} deja krede — inyore.");
            return $result;
        }

        // Jwenn tout items + taux komisyon chak vandè
        $itemStmt = $db->prepare(
            "SELECT oi.seller_id, oi.price, oi.quantity,
                    COALESCE(s.commission_rate, 10.00) AS commission_rate
             FROM order_items oi
             JOIN sellers s ON s.id = oi.seller_id
             WHERE oi.order_id = ?"
        );
        $itemStmt->execute([$order['id']]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($items)) return $result;

        // Gwoup pa vandè
        $sellerTotals = [];
        foreach ($items as $item) {
            $sid   = $item['seller_id'];
            $gross = (float)$item['price'] * (int)$item['quantity'];
            $rate  = (float)$item['commission_rate'];
            $fee   = round($gross * $rate / 100, 2);   // komisyon HS
            $net   = round($gross - $fee, 2);           // pou vandè

            if (!isset($sellerTotals[$sid])) {
                $sellerTotals[$sid] = ['gross'=>0, 'fee'=>0, 'net'=>0, 'rate'=>$rate];
            }
            $sellerTotals[$sid]['gross'] += $gross;
            $sellerTotals[$sid]['fee']   += $fee;
            $sellerTotals[$sid]['net']   += $net;
        }

        // Krede chak vandè + HS platfòm
        foreach ($sellerTotals as $sellerId => $totals) {
            // Jwenn user_id vandè a
            $uStmt = $db->prepare("SELECT user_id FROM sellers WHERE id=?");
            $uStmt->execute([$sellerId]);
            $sellerRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            if (!$sellerRow) continue;

            $userId = $sellerRow['user_id'];
            $net    = round($totals['net'],   2);
            $fee    = round($totals['fee'],   2);
            $gross  = round($totals['gross'], 2);
            $rate   = $totals['rate'];

            // ── Wallet vandè ──────────────────────────────────
            $db->prepare("INSERT IGNORE INTO wallets (id, user_id) VALUES (?, ?)")
               ->execute([uuid(), $userId]);

            $db->prepare("UPDATE wallets SET balance_htg = balance_htg + ? WHERE user_id=?")
               ->execute([$net, $userId]);

            $desc = "Kòmann #{$order['order_number']} — {$source} "
                  . "(Brut:{$gross}G | Komisyon HS {$rate}%:-{$fee}G)";

            $db->prepare(
                "INSERT INTO wallet_transactions
                   (id, user_id, type, amount, currency, fee, net_amount, description, status)
                 VALUES (?, ?, 'CREDIT', ?, 'HTG', ?, ?, ?, 'COMPLETED')"
            )->execute([uuid(), $userId, $gross, $fee, $net, $desc]);

            // ── Wallet HS platfòm ──────────────────────────────
            creditHSCommission($db, $sellerId, $fee, $order['order_number'], $source);

            // ── Notifye vandè ─────────────────────────────────
            if (function_exists('sendNotification')) {
                sendNotification(
                    'WALLET_CREDIT',
                    '💰 Pèman resevwa!',
                    "Kòmann #{$order['order_number']} ({$source}) — +"
                        . number_format($net, 2) . " G nan pòtfèy ou.",
                    $userId,
                    $sellerId
                );
            }

            $result['sellers'][] = [
                'seller_id' => $sellerId,
                'user_id'   => $userId,
                'gross'     => $gross,
                'fee'       => $fee,
                'net'       => $net,
            ];
        }

        $result['credited'] = true;

    } catch (\Exception $e) {
        error_log('[WalletHelper] creditSellersForOrder error: ' . $e->getMessage());
    }

    return $result;
}

/**
 * Dedui 3% frè retrait sou wallet HS apre admin apwouve yon retrait vandè
 * Apele sa apre admin konfime retrait
 *
 * @param PDO    $db
 * @param float  $withdrawalFee  Montan frè 3% ki deja kalkile
 * @param string $withdrawalId   ID demann retrait
 * @param string $storeName      Non boutik vandè a
 */
function creditHSWithdrawalFee(PDO $db, float $withdrawalFee, string $withdrawalId, string $storeName): void {
    if ($withdrawalFee <= 0) return;
    ensureHSWallet($db);
    try {
        $db->prepare("UPDATE wallets SET balance_htg = balance_htg + ? WHERE user_id=?")
           ->execute([$withdrawalFee, HS_PLATFORM_USER_ID]);

        $db->prepare(
            "INSERT INTO wallet_transactions
               (id, user_id, type, amount, currency, fee, net_amount, description, status)
             VALUES (?, ?, 'CREDIT', ?, 'HTG', 0, ?, ?, 'COMPLETED')"
        )->execute([
            uuid(),
            HS_PLATFORM_USER_ID,
            $withdrawalFee,
            $withdrawalFee,
            "Frè 3% retrait #{$withdrawalId} — Boutik: {$storeName}"
        ]);
    } catch (\Exception $e) {
        error_log('[HSWallet] creditHSWithdrawalFee error: ' . $e->getMessage());
    }
}

/**
 * Krede wallet HS platfòm ak frè enskripsyon yon vandè, apre admin apwouve li.
 * Idempotan: si $sellerId deja gen yon tranzaksyon REG_FEE pou li, pa double-kredite.
 *
 * @param PDO    $db
 * @param string $sellerId ID vandè a (sellers.id)
 * @param float  $fee      Montan frè enskripsyon an (HTG)
 * @param string $storeName Non magazen an (pou istorik)
 */
function creditHSRegistrationFee(PDO $db, string $sellerId, float $fee, string $storeName): void {
    if ($fee <= 0) return;
    ensureHSWallet($db);
    try {
        // Idempotans: si frè sa a deja kredite pou vandè sa a, pa fè l 2 fwa
        $already = $db->prepare(
            "SELECT id FROM wallet_transactions WHERE user_id=? AND description LIKE ? LIMIT 1"
        );
        $already->execute([HS_PLATFORM_USER_ID, "%REG_FEE:{$sellerId}%"]);
        if ($already->fetch()) return;

        $db->prepare("UPDATE wallets SET balance_htg = balance_htg + ? WHERE user_id=?")
           ->execute([$fee, HS_PLATFORM_USER_ID]);

        $db->prepare(
            "INSERT INTO wallet_transactions
               (id, user_id, type, amount, currency, fee, net_amount, description, status)
             VALUES (?, ?, 'CREDIT', ?, 'HTG', 0, ?, ?, 'COMPLETED')"
        )->execute([
            uuid(),
            HS_PLATFORM_USER_ID,
            $fee,
            $fee,
            "Frè enskripsyon vandè — Boutik: {$storeName} (REG_FEE:{$sellerId})"
        ]);
    } catch (\Exception $e) {
        error_log('[HSWallet] creditHSRegistrationFee error: ' . $e->getMessage());
    }
}

/**
 * HorizonStore fè yon retrait sou pwòp kont li
 *
 * @param PDO    $db
 * @param float  $amount
 * @param string $currency    'HTG'|'USD'
 * @param string $destination Deskripsyon kote lajan an ale
 * @param string $adminId     ID admin ki apwouve
 * @return array ['success'=>bool, 'message'=>string]
 */
function hsWithdraw(PDO $db, float $amount, string $currency = 'HTG', string $destination = '', string $adminId = ''): array {
    ensureHSWallet($db);

    $col = $currency === 'USD' ? 'balance_usd' : 'balance_htg';
    $wallet = getHSWallet($db);
    $balance = (float)($wallet[$col] ?? 0);

    if ($amount <= 0) {
        return ['success' => false, 'message' => 'Montan dwe pozitif.'];
    }
    if ($amount > $balance) {
        return ['success' => false, 'message' => "Balans HS ensifizan. Disponib: " . number_format($balance, 2) . " {$currency}"];
    }

    try {
        $db->prepare("UPDATE wallets SET {$col} = {$col} - ? WHERE user_id=?")
           ->execute([$amount, HS_PLATFORM_USER_ID]);

        $db->prepare(
            "INSERT INTO wallet_transactions
               (id, user_id, type, amount, currency, fee, net_amount, description, status)
             VALUES (?, ?, 'DEBIT', ?, ?, 0, ?, ?, 'COMPLETED')"
        )->execute([
            uuid(),
            HS_PLATFORM_USER_ID,
            $amount,
            $currency,
            $amount,
            "Retrait HS — {$destination} (Admin:{$adminId})"
        ]);

        return ['success' => true, 'message' => "✅ Retrait HS " . number_format($amount, 2) . " {$currency} reyisi."];
    } catch (\Exception $e) {
        return ['success' => false, 'message' => 'Erè BD: ' . $e->getMessage()];
    }
}