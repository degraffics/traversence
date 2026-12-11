PLAN:
This draft covers the fail-closed half only, not parallel-ask reservation, because the second half cannot be drafted safely yet (see QUESTIONS).
- AiCredits::count: on a database error it throws a new AiCreditsUnavailable instead of returning 0.
- AiCredits::pots: no longer swallows that error. A throw from count propagates; only unrelated pot-building errors (Billing/Team) stay swallowed. pots() lets AiCreditsUnavailable through.
- AiCredits::state: catches AiCreditsUnavailable around pots/spent/free reads and returns next=null, why='unavailable', funded=false, pots=[]. The spent query no longer swallows its error into 0 spent.
- AiCredits::funded: catches AiCreditsUnavailable and returns false (the Chameleon read just doesn't run).
- AiClient::monthUsd: on a DB error returns INF, so overCap() is true and allow() refuses. allow() gets a distinct message when the spend is INF ("The AI cap can't be checked right now: try again in a few minutes").
- AiClient::used: on a DB error returns today = PHP_INT_MAX, usd = INF, so per-feature limits read at their limit (fail closed). Features with per_day=0 and month_usd=0 are unaffected by those limits, but overCap already refuses the ask on the same error.
- AiAssist::ask and ItemWriter::can: show a way forward ("try again in a few minutes") when why='unavailable'.
- Assumes: Thresholds::get($pdo, 'ai_cover') returns numeric (existing usage).
- Assumes: Billing::current and Team::listingsOf throw only on their own errors, not AiCreditsUnavailable.
- Not done here: reserve()/release and the FOR UPDATE reservation, and the tests under tools/. The apply session writes the tests; the reservation needs the answers below.

FILES:
app/lib/AiCredits.php @ 30178df788a815e7
app/lib/AiClient.php @ 376d317c14cc47b2
app/lib/AiAssist.php @ 39edb04437c62390
app/lib/ItemWriter.php @ f1dd8b1216cc5ae1

CHANGES:
=== app/lib/AiCredits.php ===
<<<<<<< OLD
final class AiCredits
{
=======
/** The ai_jobs table could not be read: what a member has used is unknown, so an ask is refused (R5, R36; fail closed). */
final class AiCreditsUnavailable extends RuntimeException {}

final class AiCredits
{
>>>>>>> NEW
<<<<<<< OLD
        try { $try('user', $uid, 'Your plan'); } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (Throwable $e) {}
=======
        try { $try('user', $uid, 'Your plan'); } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
>>>>>>> NEW
<<<<<<< OLD
        $pots = self::pots($pdo, $uid);
        $cents = array_sum(array_column($pots, 'cents'));
        $spent = 0.0;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) {}
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
        $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
        $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
=======
        try {
            $pots = self::pots($pdo, $uid);
            $cents = array_sum(array_column($pots, 'cents'));
            $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?");
            $st->execute([$uid, date('Y-m-01')]);
            $spent = (int) $st->fetchColumn() / 1e6;
            require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
            $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
            $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
        } catch (Throwable $e) {   // the database could not say what is used: refuse the ask (fail closed), with a way forward (R26)
            return ['pots' => [], 'funded' => false, 'free_left' => 0, 'spent' => 0.0, 'cover' => 0.0, 'next' => null, 'why' => 'unavailable', 'trial' => ''];
        }
>>>>>>> NEW
<<<<<<< OLD
        return $uid ? (bool) self::pots($pdo, $uid) : false;
=======
        try { return $uid ? (bool) self::pots($pdo, $uid) : false; }
        catch (AiCreditsUnavailable $e) { return false; }   // can't tell: the Chameleon read doesn't run
>>>>>>> NEW
<<<<<<< OLD
        catch (Throwable $e) { return 0; }
=======
        catch (Throwable $e) { throw new AiCreditsUnavailable('AI credits could not be counted: ' . $e->getMessage()); }
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
=======
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return INF; }   // unknown spend: treated as over the cap (fail closed, R36)
>>>>>>> NEW
<<<<<<< OLD
        } catch (Throwable) { return ['today' => 0, 'month' => 0, 'usd' => 0.0]; }
=======
        } catch (Throwable) { return ['today' => PHP_INT_MAX, 'month' => PHP_INT_MAX, 'usd' => INF]; }   // unknown use: at every limit (fail closed, R36)
>>>>>>> NEW
<<<<<<< OLD
        if (self::overCap($pdo)) return [false, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
=======
        if (self::overCap($pdo)) return [false, is_infinite(self::monthUsd($pdo)) ? 'The AI cap can\'t be checked right now: try again in a few minutes.' : 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
>>>>>>> NEW

=== app/lib/AiAssist.php ===
<<<<<<< OLD
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ?
=======
        if (!$cr['next'] && $cr['why'] === 'unavailable') throw new RuntimeException('AI credits can\'t be checked right now: please try again in a few minutes.');
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ?
>>>>>>> NEW

=== app/lib/ItemWriter.php ===
<<<<<<< OLD
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan' ?
=======
        if (!$cr['next'] && $cr['why'] === 'unavailable') return [false, 'AI credits can\'t be checked right now: try again in a few minutes.'];
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan' ?
>>>>>>> NEW

QUESTIONS:
- The brief's reserve() writes an ai_jobs row with status 'working' and makes count()/monthUsd treat 'working' as used. Is it right that the claim() queue path also uses status 'working' (AiClient::claim, ai_jobs rows in the queue), so a count over status IN ('done','working') would include queued-job rows that have their own cost accounting? And may reserve() mark its row with a distinguishing value (e.g. charged_to set at reserve, a kind unchanged), or does it need a new column or table (a migration, R11/R14)? Without this answer the parallel-ask reservation cannot be drafted safely, so it is left for a follow-up draft.
