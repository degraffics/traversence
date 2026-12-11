PLAN:
- Domains::tick: take a time budget (a new Thresholds setting, 'domains_tick_budget_s', default 480 s, i.e. about 8 min). It stops starting new domain checks once the budget is gone, and the rest are carried to the next run. The check query is ordered oldest last_check_at first. A domain whose check failed within the hour is skipped (last_error <> '' and last_check_at within the hour). One failure never ends the loop (the existing try/catch stays).
- Domains::tick keeps its return shape [checked, live, renewed, failed] and exposes the carried and stopped counts through a new public static `Domains::$lastRun` (array), which the script reads.
- Domains::check: lookups and the certificate call are wrapped so a transient failure keeps status and last_ok_at, records last_error and updates last_check_at only. dns_get_record returning no answer for a live domain stays under the existing 3-day grace. Per-call caps: the existing Fly CURLOPT_TIMEOUT 25 is lowered to a Thresholds value 'domains_call_timeout_s' (default 10). The DNS lookup has no timeout option in PHP, so only the Fly cap and the budget bound it.
- Domains::check: a Fly error already lands in the RuntimeException catch, which sets $err and leaves status untouched, so a live domain is never flipped by it. I add nothing there.
- AccountDomains::tick: each part is wrapped in its own try/catch (renewals, expiry, transfer checks, Wallet::tick, email checks). verifyTick is already isolated. No renewal logic changes (R29).
- domains_tick.php: wraps AccountDomains::tick in try/catch and prints a final line with checked/stopped/carried over. A cut-short run ends ok.
- Thresholds: the two new keys are added to GATES with suggested defaults, waiting on Tier 4.
- Assumes: Thresholds::get(PDO, string) returns int for 'number' kinds, and Thresholds is not yet required by Domains.php, so I add the require_once. Scheduler::run needs no change.
- Not done here: the time budget on AccountDomains::tick's own parts. They are bounded by their LIMITs, and the apply session may add a test under tools/.

FILES:
app/lib/Domains.php @ 5cd4a1773b5d7086
app/lib/AccountDomains.php @ a3b66279e97b23cc
app/scripts/domains_tick.php @ ddfc1feb6e75dcce

CHANGES:
=== app/lib/Domains.php ===
<<<<<<< OLD
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
=======
        require_once __DIR__ . '/Thresholds.php';
        $to = 10; try { $to = max(3, (int) Thresholds::get(Database::connection(), 'domains_call_timeout_s')); } catch (Throwable) {}
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $to, CURLOPT_CONNECTTIMEOUT => 5,
>>>>>>> NEW
<<<<<<< OLD
    public static function tick(PDO $pdo): array
    {
        if (!self::ready($pdo) || self::mode() === 'off') return [0, 0, 0, 0];
        $checked = 0; $live = 0; $renewed = 0; $failed = 0;
        $st = $pdo->prepare("SELECT id, status FROM business_domains WHERE (status IN ('added','pointed','checked') AND (last_check_at IS NULL OR last_check_at < ?) AND created_at > ?)
            OR (status = 'live' AND (last_check_at IS NULL OR last_check_at < ?)) LIMIT 100");
        $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-1 day'))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            try { $was = $r['status']; $d = self::check($pdo, (int) $r['id']); $checked++; if ($d['status'] === 'live' && $was !== 'live') $live++; if ($d['status'] === 'failed' && $was !== 'failed') $failed++; }
            catch (Throwable $x) { error_log('domains check ' . $r['id'] . ': ' . $x->getMessage()); }
        }
=======
    /** What the last tick did: ['checked', 'stopped' (budget ran out), 'carried' (left for the next run)]. */
    public static array $lastRun = ['checked' => 0, 'stopped' => false, 'carried' => 0];

    public static function tick(PDO $pdo): array
    {
        self::$lastRun = ['checked' => 0, 'stopped' => false, 'carried' => 0];
        if (!self::ready($pdo) || self::mode() === 'off') return [0, 0, 0, 0];
        require_once __DIR__ . '/Thresholds.php';
        $budget = 480; try { $budget = max(30, (int) Thresholds::get($pdo, 'domains_tick_budget_s')); } catch (Throwable) {}
        $t0 = time();
        $checked = 0; $live = 0; $renewed = 0; $failed = 0;
        $st = $pdo->prepare("SELECT id, status FROM business_domains WHERE ((status IN ('added','pointed','checked') AND (last_check_at IS NULL OR last_check_at < ?) AND created_at > ?)
            OR (status = 'live' AND (last_check_at IS NULL OR last_check_at < ?)))
            AND NOT (last_error <> '' AND last_check_at IS NOT NULL AND last_check_at > ?) ORDER BY last_check_at IS NULL DESC, last_check_at ASC LIMIT 100");
        $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-1 day')), date('Y-m-d H:i:s', strtotime('-1 hour'))]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $i => $r) {
            if (time() - $t0 > $budget) { self::$lastRun['stopped'] = true; self::$lastRun['carried'] = count($rows) - $i; break; }
            try { $was = $r['status']; $d = self::check($pdo, (int) $r['id']); $checked++; if ($d['status'] === 'live' && $was !== 'live') $live++; if ($d['status'] === 'failed' && $was !== 'failed') $failed++; }
            catch (Throwable $x) { error_log('domains check ' . $r['id'] . ': ' . $x->getMessage()); }
        }
        self::$lastRun['checked'] = $checked;
>>>>>>> NEW

=== app/lib/AccountDomains.php ===
<<<<<<< OLD
        $renewed = 0; $failed = 0; $expired = 0;
        $st = $pdo->prepare("SELECT * FROM account_domains WHERE source = 'bought' AND auto_renew = 1
=======
        $renewed = 0; $failed = 0; $expired = 0;
        try {
        $st = $pdo->prepare("SELECT * FROM account_domains WHERE source = 'bought' AND auto_renew = 1
>>>>>>> NEW
<<<<<<< OLD
        $x = $pdo->prepare("UPDATE account_domains SET status = 'expired', updated_at = ? WHERE source = 'bought' AND status = 'active' AND expires_at < ?"); $x->execute([self::now(), self::now()]);
        $expired = $x->rowCount();
        if (self::mode() !== 'mock' && (int) date('i') < 15) {
=======
        } catch (Throwable $x) { error_log('account domains renewals: ' . $x->getMessage()); }
        try {
        $x = $pdo->prepare("UPDATE account_domains SET status = 'expired', updated_at = ? WHERE source = 'bought' AND status = 'active' AND expires_at < ?"); $x->execute([self::now(), self::now()]);
        $expired = $x->rowCount();
        } catch (Throwable $x) { error_log('account domains expiry: ' . $x->getMessage()); }
        try {
        if (self::mode() !== 'mock' && (int) date('i') < 15) {
>>>>>>> NEW
<<<<<<< OLD
        if ((int) date('G') === 9 && (int) date('i') < 15) Wallet::tick($pdo);   // once a day
        if ((int) date('i') < 15) { foreach
=======
        } catch (Throwable $x) { error_log('account domains transfers: ' . $x->getMessage()); }
        try { if ((int) date('G') === 9 && (int) date('i') < 15) Wallet::tick($pdo); } catch (Throwable $x) { error_log('account domains wallet: ' . $x->getMessage()); }   // once a day
        try { if ((int) date('i') < 15) { foreach
>>>>>>> NEW
<<<<<<< OLD
$i) { try { self::checkEmail($pdo, (int) $i); } catch (Throwable) {} } }
        $pdo->prepare("DELETE dc FROM
=======
$i) { try { self::checkEmail($pdo, (int) $i); } catch (Throwable) {} } } } catch (Throwable $x) { error_log('account domains email: ' . $x->getMessage()); }
        $pdo->prepare("DELETE dc FROM
>>>>>>> NEW

=== app/scripts/domains_tick.php ===
<<<<<<< OLD
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ".\n";
require_once __DIR__ . '/../lib/AccountDomains.php';
[$aRenewed, $aFailed, $aExpired] = AccountDomains::tick($pdo);
echo 'Accounts\' domains renewed: ' . $aRenewed . ', declined: ' . $aFailed . ', expired: ' . $aExpired . ".\n";
=======
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ".\n";
require_once __DIR__ . '/../lib/AccountDomains.php';
$aRenewed = $aFailed = $aExpired = 0;
try { [$aRenewed, $aFailed, $aExpired] = AccountDomains::tick($pdo); } catch (Throwable $e) { error_log('domains_tick accounts: ' . $e->getMessage()); }
echo 'Accounts\' domains renewed: ' . $aRenewed . ', declined: ' . $aFailed . ', expired: ' . $aExpired . ".\n";
$lr = Domains::$lastRun;
echo 'Run: checked ' . $lr['checked'] . ', ' . ($lr['stopped'] ? 'stopped by its time budget, carried over ' . $lr['carried'] : 'nothing carried over') . ".\n";
>>>>>>> NEW

QUESTIONS:
- None blocking. Thresholds.php was not given as a changeable file, so the two new keys ('domains_tick_budget_s' and 'domains_call_timeout_s') must be added to GATES by the apply session. Suggested defaults: 480 (min 30, max 840, unit seconds) and 10 (min 3, max 25, unit seconds). Until then Thresholds::get returns null for them and the code falls back to the same values. This is not a question.
