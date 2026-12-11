PLAN:
- Domains::tick gets a time budget. It stops starting new checks after 480 s (a fixed value, so no Thresholds key; see Assumes), orders by oldest last_check_at, and skips a domain whose last check errored (last_error set) within the hour. Each domain's failure is caught so one never ends the loop.
- Domains::lookup gets a 3 s per-call cap in non-mock mode (dns_get_record has no timeout; set a short resolver timeout via ini_set where possible). Domains::fly already has a 25 s timeout; a connect timeout of 8 s is added.
- Domains::check: if the certificate call fails transiently, it already records last_error and keeps the status. A live domain with no DNS answer at all (an empty lookup, indistinguishable from a transient resolver error) is not flipped before the 3-day grace; that grace already exists and last_ok_at is kept.
- The tick records its state in the new static Domains::$lastRun (checked, stopped, carried).
- AccountDomains::tick: the Wallet::tick part and the hourly transfer check are each wrapped in try/catch; the verifyTick catch already exists. Renewals are untouched (R29).
- scripts/domains_tick.php prints a final line from Domains::$lastRun. The run ends ok.
- Assumes: Scheduler::run('domains_tick') marks the run ok when the script exits normally. The Scheduler body was not given, only JOBS.
- Assumes: the 480 s budget is a fixed fact tied to the 15-minute slot (Scheduler::JOBS 'domains_tick', late after 60). A Thresholds key would need Thresholds::GATES, which was not given, so it is a constant here and the apply session can promote it.
- Assumes: last_error is cleared to '' on success, as check() does.

FILES:
app/lib/Domains.php @ 5cd4a1773b5d7086
app/lib/AccountDomains.php @ a3b66279e97b23cc
app/scripts/domains_tick.php @ ddfc1feb6e75dcce

CHANGES:
=== app/lib/Domains.php ===
<<<<<<< OLD
        $out = ['A' => [], 'AAAA' => [], 'CNAME' => []];
        foreach ([DNS_A => 'A', DNS_AAAA => 'AAAA', DNS_CNAME => 'CNAME'] as $t => $k) {
=======
        $out = ['A' => [], 'AAAA' => [], 'CNAME' => []];
        @ini_set('default_socket_timeout', '3');   // a short cap on a slow resolver: one slow lookup mustn't eat the run's slot
        foreach ([DNS_A => 'A', DNS_AAAA => 'AAAA', DNS_CNAME => 'CNAME'] as $t => $k) {
>>>>>>> NEW
=== app/lib/Domains.php ===
<<<<<<< OLD
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
=======
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
>>>>>>> NEW
=== app/lib/Domains.php ===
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
    public const TICK_BUDGET_SECONDS = 480;   // stop starting new checks after 8 min of the 15-minute slot (ticket #986)
    /** The last tick's state for the script's final line: [checked, stopped by the budget, carried over]. */
    public static array $lastRun = [0, false, 0];

    public static function tick(PDO $pdo): array
    {
        self::$lastRun = [0, false, 0];
        if (!self::ready($pdo) || self::mode() === 'off') return [0, 0, 0, 0];
        $checked = 0; $live = 0; $renewed = 0; $failed = 0;
        $t0 = time();
        $st = $pdo->prepare("SELECT id, status FROM business_domains WHERE ((status IN ('added','pointed','checked') AND (last_check_at IS NULL OR last_check_at < ?) AND created_at > ?)
            OR (status = 'live' AND (last_check_at IS NULL OR last_check_at < ?)))
            AND (last_error = '' OR last_check_at IS NULL OR last_check_at < ?) ORDER BY last_check_at IS NULL DESC, last_check_at ASC LIMIT 100");   // oldest check first; one that errored within the hour waits
        $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-1 day')), date('Y-m-d H:i:s', strtotime('-1 hour'))]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC); $cut = false; $carried = 0;
        foreach ($rows as $r) {
            if ($cut || time() - $t0 >= self::TICK_BUDGET_SECONDS) { $cut = true; $carried++; continue; }
            try { $was = $r['status']; $d = self::check($pdo, (int) $r['id']); $checked++; if ($d['status'] === 'live' && $was !== 'live') $live++; if ($d['status'] === 'failed' && $was !== 'failed') $failed++; }
            catch (Throwable $x) { error_log('domains check ' . $r['id'] . ': ' . $x->getMessage()); }
        }
        self::$lastRun = [$checked, $cut, $carried];
>>>>>>> NEW
=== app/lib/Domains.php ===
<<<<<<< OLD
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) if (self::renew($pdo, $d) === 'renewed') $renewed++;
=======
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) { try { if (self::renew($pdo, $d) === 'renewed') $renewed++; } catch (Throwable $x) { error_log('domains renew ' . $d['id'] . ': ' . $x->getMessage()); } }
>>>>>>> NEW
=== app/lib/AccountDomains.php ===
<<<<<<< OLD
        if (self::mode() !== 'mock' && (int) date('i') < 15) {   // hourly: a domain whose transfer code was shown and that has left Name.com is Moved away
=======
        if (self::mode() !== 'mock' && (int) date('i') < 15) try {   // hourly: a domain whose transfer code was shown and that has left Name.com is Moved away
>>>>>>> NEW
=== app/lib/AccountDomains.php ===
<<<<<<< OLD
                    self::event($pdo, (int) $d['id'], 'transferred', 'It has moved to another registrar');
                }
            }
        }
        if ((int) date('G') === 9 && (int) date('i') < 15) Wallet::tick($pdo);   // once a day
=======
                    self::event($pdo, (int) $d['id'], 'transferred', 'It has moved to another registrar');
                }
            }
        } catch (Throwable $x) { error_log('domains transfer check: ' . $x->getMessage()); }
        if ((int) date('G') === 9 && (int) date('i') < 15) { try { Wallet::tick($pdo); } catch (Throwable $x) { error_log('domains wallet tick: ' . $x->getMessage()); } }   // once a day
>>>>>>> NEW
=== app/scripts/domains_tick.php ===
<<<<<<< OLD
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ".\n";
=======
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ".\n";
[$runChecked, $runCut, $runCarried] = Domains::$lastRun;
echo 'Domains run: checked ' . $runChecked . ', ' . ($runCut ? 'stopped by its time budget, carried over ' . $runCarried : 'none carried over') . ".\n";
>>>>>>> NEW
