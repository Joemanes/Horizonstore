<?php
// =============================================
// HorizonStore — Rate Limiter
// Sèvi ak sa nan paj koneksyon, pèman, API
// =============================================

function checkRateLimit(string $action, int $maxAttempts = 5, int $windowSeconds = 900): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $db = getDB();

    try {
        // Netwaye vye antreman
        $db->prepare("DELETE FROM rate_limits WHERE last_attempt < DATE_SUB(NOW(), INTERVAL ? SECOND) AND blocked_until IS NULL")
           ->execute([$windowSeconds]);

        // Verifye si bloke
        $row = $db->prepare("SELECT attempts, blocked_until FROM rate_limits WHERE ip_address=? AND action=?");
        $row->execute([$ip, $action]);
        $r = $row->fetch();

        if ($r && $r['blocked_until'] && strtotime($r['blocked_until']) > time()) {
            return false; // Toujou bloke
        }

        if ($r) {
            if ($r['attempts'] >= $maxAttempts) {
                // Bloke pou 15 minit
                $db->prepare("UPDATE rate_limits SET blocked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE), attempts=attempts+1 WHERE ip_address=? AND action=?")
                   ->execute([$ip, $action]);
                return false;
            }
            $db->prepare("UPDATE rate_limits SET attempts=attempts+1, last_attempt=NOW(), blocked_until=NULL WHERE ip_address=? AND action=?")
               ->execute([$ip, $action]);
        } else {
            $db->prepare("INSERT INTO rate_limits (ip_address, action, attempts) VALUES (?,?,1)")
               ->execute([$ip, $action]);
        }
        return true;
    } catch(Exception $e) {
        return true; // Si erè DB, pa bloke itilizatè
    }
}

function resetRateLimit(string $action): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    try {
        getDB()->prepare("DELETE FROM rate_limits WHERE ip_address=? AND action=?")->execute([$ip, $action]);
    } catch(Exception $e){}
}

function getRateLimitRemaining(string $action, int $maxAttempts = 5): int {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    try {
        $row = getDB()->prepare("SELECT attempts FROM rate_limits WHERE ip_address=? AND action=?");
        $row->execute([$ip, $action]);
        $r = $row->fetch();
        return max(0, $maxAttempts - ($r['attempts'] ?? 0));
    } catch(Exception $e){ return $maxAttempts; }
}

function getRateLimitBlockedUntil(string $action): ?string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    try {
        $row = getDB()->prepare("SELECT blocked_until FROM rate_limits WHERE ip_address=? AND action=?");
        $row->execute([$ip, $action]);
        $r = $row->fetch();
        if ($r && $r['blocked_until'] && strtotime($r['blocked_until']) > time()) {
            return date('H:i:s', strtotime($r['blocked_until']));
        }
    } catch(Exception $e){}
    return null;
}
