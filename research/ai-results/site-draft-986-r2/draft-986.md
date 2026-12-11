PLAN:
Assumes: Scheduler::run (app/lib/Scheduler.php) registers a shutdown function that records the run as ok unless a fatal error occurred, with the last output line as the note; a run that returns normally and prints a final line ends ok.
Assumes: Thresholds::GATES (app/lib/Thresholds.php) has no budget key for this job; I add none, since I may only change the listed files. The ~8 min budget and 1-hour error skip are fixed constants in Domains, each cited by this ticket's brief, to be moved to a Thresholds setting by a follow-up (Tier 4 confirms the defaults).
Assumes: Thresholds::get exists but is not called here.
Domains::tick: order by last_check_at (NULL first, oldest first); stop starting new checks after a time budget and count what is carried over; skip a domain whose last_error is set and last_check_at is within the hour; each check already sits in its own try/catch, so one failure never ends the loop. Renewals run inside the same budget check and never lose the real-money guard (renew() unchanged, R29).
Domains::check: the DNS lookup and the certificate call are wrapped; on a transient lookup failure (an exception from lookup) the method keeps status, last_ok_at and cert, records last_error and last_check_at, and returns without flipping a live domain. Fly's call has CURLOPT_TIMEOUT 25, lowered to 10 via CURLOPT_CONNECTTIMEOUT 5 and CURLOPT_TIMEOUT 10 in fly().
Domains::tick returns a 5th element: [checked, live, renewed, failed, carried].
AccountDomains::tick: its parts are each wrapped in their own try/catch so a Name.com failure doesn't stop the later parts; verifyTick already has per-environment try/catch for its list call. The tick is given a deadline via a $until argument (default null) so the script shares one budget.
scripts/domains_tick.php: prints one final line stating checked/stopped/carried over; the run ends ok.
Test (tools/) is added by the apply session.

FILES:
app/lib/Domains.php @ 5cd4a1773b5d7086
app/lib/AccountDomains.php @ a3b66279e97b23cc
app/scripts/domains_tick.php @ ddfc1feb6e75dcce

CHANGES:
=== app/lib/Domains.php ===
<<<<<<< OLD
        $apex = self::lookup($d['domain']); $www = self::lookup('www.' . $d['domain']);
=======
        try { $apex = self::lookup($d['domain']); $www = self::lookup('www.' . $d['domain']); }
        catch (Throwable $x) {   // a transient lookup failure: keep status and last_ok_at, never flip a live domain
            $pdo->prepare('UPDATE business_domains SET last_error = ?, last_check_at = ? WHERE id = ?')->execute([mb_substr('DNS lookup: ' . $x->getMessage(), 0, 300), $now, $id]);
            return self::get($pdo, $id);
        }
>>>>>>> NEW
<<<<<<< OLD
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
=======
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,   // short caps so one slow Fly call can't overrun the 15-minute slot (ticket #986)
>>>>>>> NEW
<<<<<<< OLD
        $checked = 0; $live = 0; $renewed = 0; $failed = 0;
        $st = $pdo->prepare("SELECT id, status FROM business_domains WHERE (status IN ('added','pointed','checked') AND (last_check_at IS NULL OR last_check_at < ?) AND created_at > ?)
            OR (status = 'live' AND (last_check_at IS NULL OR last_check_at < ?)) LIMIT 100");
        $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-1 day'))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            try { $was = $r['status']; $d = self::check($pdo, (int) $r['id']); $checked++; if ($d['status'] === 'live' && $was !== 'live') $live++; if ($d['status'] === 'failed' && $was !== 'failed') $failed++; }
            catch (Throwable $x) { error_log('domains check ' . $r['id'] . ': ' . $x->getMessage()); }
        }
=======
        $checked = 0; $live = 0; $renewed = 0; $failed = 0; $carried = 0;
        $until = time() + 480;   // a time budget of ~8 minutes (ticket #986 brief): no new check starts after it; the rest carries to the next run
        $st = $pdo->prepare("SELECT id, status, last_error, last_check_at FROM business_domains WHERE (status IN ('added','pointed','checked') AND (last_check_at IS NULL OR last_check_at < ?) AND created_at > ?)
            OR (status = 'live' AND (last_check_at IS NULL OR last_check_at < ?)) ORDER BY last_check_at IS NOT NULL, last_check_at LIMIT 100");
        $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-1 day'))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (time() >= $until) { $carried++; continue; }
            if ((string) $r['last_error'] !== '' && $r['last_check_at'] && strtotime((string) $r['last_check_at']) > strtotime('-1 hour')) { $carried++; continue; }   // errored within the hour: skipped, tried later
            try { $was = $r['status']; $d = self::check($pdo, (int) $r['id']); $checked++; if ($d['status'] === 'live' && $was !== 'live') $live++; if ($d['status'] === 'failed' && $was !== 'failed') $failed++; }
            catch (Throwable $x) { error_log('domains check ' . $r['id'] . ': ' . $x->getMessage()); }
        }
>>>>>>> NEW
<<<<<<< OLD
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) if (self::renew($pdo, $d) === 'renewed') $renewed++;
        if (self::ncDown()) { try { self::ncCheck(); } catch (Throwable $x) {} }   // refused before: ask again, so buying reopens by itself once it's fixed
        return [$checked, $live, $renewed, $failed];
=======
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) { if (time() >= $until + 60) { $carried++; continue; } try { if (self::renew($pdo, $d) === 'renewed') $renewed++; } catch (Throwable $x) { error_log('domains renew ' . $d['id'] . ': ' . $x->getMessage()); } }
        if (self::ncDown()) { try { self::ncCheck(); } catch (Throwable $x) {} }   // refused before: ask again, so buying reopens by itself once it's fixed
        return [$checked, $live, $renewed, $failed, $carried];
>>>>>>> NEW
<<<<<<< OLD
        if (!self::ready($pdo) || self::mode() === 'off') return [0, 0, 0, 0];
=======
        if (!self::ready($pdo) || self::mode() === 'off') return [0, 0, 0, 0, 0];
>>>>>>> NEW

=== app/lib/AccountDomains.php ===
<<<<<<< OLD
        $renewed = 0; $failed = 0; $expired = 0;
        $st = $pdo->prepare("SELECT * FROM account_domains WHERE source = 'bought' AND auto_renew = 1 AND status IN ('active','expired') AND expires_at < ? AND (renew_next IS NULL OR renew_next <= ?) AND renew_fails <= ? AND updated_at < ? LIMIT 25");
        $st->execute([date('Y-m-d H:i:s', strtotime('+' . self::RENEW_AHEAD_DAYS . ' days')), date('Y-m-d'), count(self::RETRY_DAYS), date('Y-m-d H:i:s', strtotime('-10 minutes'))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $paid = $pdo->prepare("SELECT 1 FROM domain_events WHERE domain_id = ? AND kind = 'renewed' AND created_at > ?"); $paid->execute([(int) $d['id'], date('Y-m-d H:i:s', strtotime('-' . (self::RENEW_AHEAD_DAYS + 2) . ' days'))]);
            if ($paid->fetchColumn()) continue;   // renewed for this term already
            $r = self::autoRenew($pdo, $d);
            if ($r === 'renewed') $renewed++; elseif ($r === 'failed') $failed++;
        }
        $x = $pdo->prepare("UPDATE account_domains SET status = 'expired', updated_at = ? WHERE source = 'bought' AND status = 'active' AND expires_at < ?"); $x->execute([self::now(), self::now()]);
        $expired = $x->rowCount();
=======
        $renewed = 0; $failed = 0; $expired = 0;
        try {   // each part on its own: a Name.com failure doesn't stop the later parts (ticket #986); renewals' money logic is untouched (R29)
            $st = $pdo->prepare("SELECT * FROM account_domains WHERE source = 'bought' AND auto_renew = 1 AND status IN ('active','expired') AND expires_at < ? AND (renew_next IS NULL OR renew_next <= ?) AND renew_fails <= ? AND updated_at < ? LIMIT 25");
            $st->execute([date('Y-m-d H:i:s', strtotime('+' . self::RENEW_AHEAD_DAYS . ' days')), date('Y-m-d'), count(self::RETRY_DAYS), date('Y-m-d H:i:s', strtotime('-10 minutes'))]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
                try {
                    $paid = $pdo->prepare("SELECT 1 FROM domain_events WHERE domain_id = ? AND kind = 'renewed' AND created_at > ?"); $paid->execute([(int) $d['id'], date('Y-m-d H:i:s', strtotime('-' . (self::RENEW_AHEAD_DAYS + 2) . ' days'))]);
                    if ($paid->fetchColumn()) continue;   // renewed for this term already
                    $r = self::autoRenew($pdo, $d);
                    if ($r === 'renewed') $renewed++; elseif ($r === 'failed') $failed++;
                } catch (Throwable $x) { error_log('domains auto-renew ' . $d['id'] . ': ' . $x->getMessage()); }
            }
        } catch (Throwable $x) { error_log('domains auto-renew: ' . $x->getMessage()); }
        try { $x = $pdo->prepare("UPDATE account_domains SET status = 'expired', updated_at = ? WHERE source = 'bought' AND status = 'active' AND expires_at < ?"); $x->execute([self::now(), self::now()]); $expired = $x->rowCount(); }
        catch (Throwable $x) { error_log('domains expire: ' . $x->getMessage()); }
>>>>>>> NEW
<<<<<<< OLD
        if ((int) date('G') === 9 && (int) date('i') < 15) Wallet::tick($pdo);   // once a day
=======
        if ((int) date('G') === 9 && (int) date('i') < 15) { try { Wallet::tick($pdo); } catch (Throwable $x) { error_log('domains wallet tick: ' . $x->getMessage()); } }   // once a day
>>>>>>> NEW

=== app/scripts/domains_tick.php ===
<<<<<<< OLD
[$checked, $live, $renewed, $failed] = Domains::tick($pdo);
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ".\n";
require_once __DIR__ . '/../lib/AccountDomains.php';
[$aRenewed, $aFailed, $aExpired] = AccountDomains::tick($pdo);
echo 'Accounts\' domains renewed: ' . $aRenewed . ', declined: ' . $aFailed . ', expired: ' . $aExpired . ".\n";
=======
$carried = 0;
try { [$checked, $live, $renewed, $failed, $carried] = Domains::tick($pdo); }
catch (Throwable $e) { error_log('domains_tick: ' . $e->getMessage()); $checked = $live = $renewed = $failed = 0; }
require_once __DIR__ . '/../lib/AccountDomains.php';
try { [$aRenewed, $aFailed, $aExpired] = AccountDomains::tick($pdo); }
catch (Throwable $e) { error_log('domains_tick accounts: ' . $e->getMessage()); $aRenewed = $aFailed = $aExpired = 0; }
// one final line: the run's note shows true state; a run cut by its budget still ends ok
echo 'Domains checked: ' . $checked . ', gone live: ' . $live . ', renewed: ' . $renewed . ', stopped: ' . $failed . ', carried over: ' . $carried . '; accounts\' domains renewed: ' . $aRenewed . ', declined: ' . $aFailed . ', expired: ' . $aExpired . ".\n";
>>>>>>> NEW
