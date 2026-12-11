PLAN:
Assumes: Scheduler::JOBS keys are the job names; KIND gets one entry per key, internal or outside, outside ones carrying limit and pace text.
Assumes: Dispatcher::wake(PDO, string) is callable from the ping; releases_tick is already in CLASS_OF as 'fast', so no change is needed there.
Assumes: Releases::asPing grants releases.publish only for the call it wraps; BeforeAfter::advance is already called under it in releases-pull.php.
- Scheduler: add `KIND` (job => [internal|outside, limit, pace]) and `kinds()` returning it for every JOBS key, with a default of internal for any key not listed, so the Scheduled tasks page and tests always get one answer per job.
- Outside jobs are marked with their service, limit and pace text, taken from each job's own description. No outside job's behaviour is changed.
- Releases-pull ping: the 60 s "too soon" 429 now refuses only a repeat build look. A verdict ping that follows a build ping runs BeforeAfter::advance, so a pass publishes or a block withdraws at once. This is done by moving the "too soon" test so it skips the build look but not the verdict step, and by waking releases_tick on the dispatcher.
- BeforeAfter::advance: after a verdict is decided (the pass/block/incomplete-final branches), wake releases_tick so any follow-on step runs on the next Fast run.
- Releases and the script are unchanged: the timer stays as fallback.
- Tests (verdict-on-main, KIND coverage) are written by the applying session.

FILES:
app/lib/Scheduler.php @ c418593d09844cec
app/lib/BeforeAfter.php @ 59fb226252928419
website/api/releases-pull.php @ 6206b7169eea03a9

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    /** Jobs that set themselves up in cPanel (sync()), on their usual schedule, with no one opening cPanel (Jason, 2026-10-28):
=======
    /** Each job's kind (R38; decisions/0182 Settled 1): 'internal' (our own timed job: fires on its event, the timer only as fallback) or
     *  'outside' (talks to an outside service: paced within that service's limit). Value: [kind, limit, pace]; limit and pace are '' for internal.
     *  A job not listed is internal. Read through kinds(). */
    public const KIND = [
        'guide_live_tick' => ['outside', 'National Weather Service and AZ 511: polite use, no published hard cap', 'every 15 minutes, a few guides a run'],
        'qb_orders_tick' => ['outside', 'QuickBooks Online API: about 500 requests a minute per company', 'hourly, open orders only, read only'],
        'audit_clock_tick' => ['outside', 'GitHub API: 5000 requests an hour with the token', 'hourly, one dispatch per due check'],
        'releases_tick' => ['internal', '', ''],
        'landmark_photos_tick' => ['outside', 'Wikimedia Commons API: polite use, one request at a time', 'hourly, 20 landmarks and 15 places a run'],
        'journeys_tick' => ['outside', 'openrouteservice: free-plan daily request cap', 'hourly, asked once per town and kept'],
        'supabase_keepalive' => ['outside', 'Supabase free project: pauses after a week of no use', 'one tiny read a day'],
        'vectors_tick' => ['outside', 'Supabase free project limits', 'hourly, shipped off'],
        'files_tick' => ['outside', 'Cloudflare R2: no per-request cap that matters here', 'every 10 minutes, a batch at a time'],
        'ses_setup_tick' => ['outside', 'Amazon SES and the cPanel API: low call limits', 'every 15 minutes, does nothing once set up'],
        'domains_tick' => ['outside', 'DNS and certificate checks: polite use', 'every 15 minutes, live ones once a day'],
        'region_tick' => ['outside', 'DB-IP free country file: one download a month', 'daily check, monthly download'],
    ];

    /** Every job with its kind: key => [kind, limit, pace]. A job with no KIND entry is internal. For the Scheduled tasks page and tests. */
    public static function kinds(): array
    {
        $out = [];
        foreach (array_keys(self::JOBS) as $k) $out[$k] = self::KIND[$k] ?? ['internal', '', ''];
        return $out;
    }

    /** Jobs that set themselves up in cPanel (sync()), on their usual schedule, with no one opening cPanel (Jason, 2026-10-28):
>>>>>>> NEW

=== app/lib/BeforeAfter.php ===
<<<<<<< OLD
            self::put($pdo, $id, null);
            foreach ($v['far'] as $n) Releases::noteFromCheck($pdo, $id, $n);   // kept on its card and in the daily summary's record
            return $line;
=======
            self::put($pdo, $id, null);
            foreach ($v['far'] as $n) Releases::noteFromCheck($pdo, $id, $n);   // kept on its card and in the daily summary's record
            try { require_once __DIR__ . '/Dispatcher.php'; Dispatcher::wake($pdo, 'releases_tick'); } catch (Throwable $x) {}   // a verdict is committed: the next step follows on its event (R38)
            return $line;
>>>>>>> NEW

=== website/api/releases-pull.php ===
<<<<<<< OLD
    if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 60) Response::error('Looked under a minute ago: the next look takes it.', 429, 'too_soon');
} catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); }
@set_time_limit(240);
$lines = []; $stopped = '';
try { $lines = Releases::asPing(fn () => Releases::fromGit($pdo, 0, 'ping')); }   // as the job takes builds: publish only, for this one call
catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); $stopped = mb_substr($x->getMessage(), 0, 200); }
=======
    $tooSoon = is_array($last) && time() - (int) ($last['at'] ?? 0) < 60;   // only a repeat build look is refused; a verdict is never refused (R38)
} catch (Throwable $x) { $tooSoon = false; error_log('releases-pull: ' . $x->getMessage()); }
@set_time_limit(240);
$lines = []; $stopped = '';
if (!$tooSoon) {
    try { $lines = Releases::asPing(fn () => Releases::fromGit($pdo, 0, 'ping')); }   // as the job takes builds: publish only, for this one call
    catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); $stopped = mb_substr($x->getMessage(), 0, 200); }
}
>>>>>>> NEW

<<<<<<< OLD
if ($stopped !== '') Response::error('The look in git stopped: ' . $stopped, 500, 'failed');
=======
try { require_once __DIR__ . '/../../app/lib/Dispatcher.php'; Dispatcher::wake($pdo, 'releases_tick'); } catch (Throwable $x) { error_log('releases-pull wake: ' . $x->getMessage()); }
if ($stopped !== '') Response::error('The look in git stopped: ' . $stopped, 500, 'failed');
>>>>>>> NEW
