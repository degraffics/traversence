PLAN:
- releases-pull.php: the 60 s gate no longer returns early. It now sets `$tooSoon` instead of calling Response::error. The build look (fromGit, BeforeAfter::advance, tickPace) runs only when not too soon. The release watch always runs, and after it the 429 'too_soon' is answered when the gate held. POST-only, no-secret and staging 404 stay as they were.
- The watch runs under `Releases::asPing` so a ping with no staff session can write the "Live, byte-checked" record (the ping grant is `releases.publish`, as BeforeAfter::advance is called under it). ReleaseWatch::tick keeps its own GET_LOCK, so one caller at a time.
- ReleaseWatch::check(): when the newest Sync commit is not yet visible on GitHub (null) and the sync was asked less than NOSTART_MINUTES ago, return quietly (propagation). No mismatch is counted and state is left for the next tick.
- Because of that, a 'mismatch' state with a stale `$c['sha']` is not touched. The existing "asked again" branch for a run that never started is kept.
- Did not add an explicit 'ping' caller parameter to tick(): the wrapper in releases-pull.php (asPing) does the same job without changing tick()'s signature, which releases_tick also calls.
- Assumes: Releases::asPing(callable) sets Releases::$grant to ['releases.publish'] and returns the callable's result (as shown in the reference). Assumes: Response::error never returns (return type `never`), so the 429 can safely come last.
- Assumes: the 60 s figure in releases-pull.php stays as is. It is an existing fixed gate, and changing it is out of scope.

FILES:
website/api/releases-pull.php @ 6206b7169eea03a9
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== website/api/releases-pull.php ===
<<<<<<< OLD
try {
    $st = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'git_seen_ping'");
    $last = json_decode((string) $st->fetchColumn(), true);
    if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 60) Response::error('Looked under a minute ago: the next look takes it.', 429, 'too_soon');
} catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); }
@set_time_limit(240);
$lines = []; $stopped = '';
try { $lines = Releases::asPing(fn () => Releases::fromGit($pdo, 0, 'ping')); }   // as the job takes builds: publish only, for this one call
catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); $stopped = mb_substr($x->getMessage(), 0, 200); }
// each release whose look is back moves on now, as releases_tick does next (a step that throws leaves it waiting for the job)
try {
    require_once __DIR__ . '/../../app/lib/BeforeAfter.php';
    foreach (Releases::asPing(fn () => BeforeAfter::advance($pdo)) as $l) $lines[] = $l;
} catch (Throwable $x) { error_log('releases-pull before-and-after: ' . $x->getMessage()); }
// releases_tick to every minute the moment a build is taken (and back to 10 once nothing is in flight), so its next step
// waits a minute at most (BeforeAfter::tickPace; Jason, 2026-12-03)
try { $l = BeforeAfter::tickPace($pdo); if ($l !== '') $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull pace: ' . $x->getMessage()); }
=======
// the 60 s gate holds the build look only (a second ping within a minute of another): the release watch below still runs,
// so a sync's ping is never skipped for another ping's sake (help plan G27)
$tooSoon = false;
try {
    $st = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'git_seen_ping'");
    $last = json_decode((string) $st->fetchColumn(), true);
    if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 60) $tooSoon = true;
} catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); }
@set_time_limit(240);
$lines = []; $stopped = '';
if (!$tooSoon) {
    try { $lines = Releases::asPing(fn () => Releases::fromGit($pdo, 0, 'ping')); }   // as the job takes builds: publish only, for this one call
    catch (Throwable $x) { error_log('releases-pull: ' . $x->getMessage()); $stopped = mb_substr($x->getMessage(), 0, 200); }
    // each release whose look is back moves on now, as releases_tick does next (a step that throws leaves it waiting for the job)
    try {
        require_once __DIR__ . '/../../app/lib/BeforeAfter.php';
        foreach (Releases::asPing(fn () => BeforeAfter::advance($pdo)) as $l) $lines[] = $l;
    } catch (Throwable $x) { error_log('releases-pull before-and-after: ' . $x->getMessage()); }
    // releases_tick to every minute the moment a build is taken (and back to 10 once nothing is in flight), so its next step
    // waits a minute at most (BeforeAfter::tickPace; Jason, 2026-12-03)
    try { $l = BeforeAfter::tickPace($pdo); if ($l !== '') $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull pace: ' . $x->getMessage()); }
}
>>>>>>> NEW
<<<<<<< OLD
try { require_once __DIR__ . '/../../app/lib/ReleaseWatch.php'; foreach (ReleaseWatch::tick($pdo) as $l) $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull release watch: ' . $x->getMessage()); }
=======
// under the ping's one grant (as BeforeAfter::advance above), so the byte check's record is written with no staff session
try { require_once __DIR__ . '/../../app/lib/ReleaseWatch.php'; foreach (Releases::asPing(fn () => ReleaseWatch::tick($pdo)) as $l) $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull release watch: ' . $x->getMessage()); }
if ($tooSoon) Response::error('Looked under a minute ago: the next look takes it.', 429, 'too_soon');
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        if ($c === null) {
            // asked, and no run started on GitHub: asked once more (a dispatch GitHub dropped, as BeforeAfter does)
=======
        if ($c === null) {
            // the sync's commit may not be visible on GitHub yet (propagation): inside NOSTART_MINUTES of the ask, wait for the next tick, count nothing
            if (in_array($w['state'] ?? '', ['asked', 'covered'], true) && (self::now() - (int) ($w['asked_at'] ?? $since)) < self::NOSTART_MINUTES * 60) return '';
            // asked, and no run started on GitHub: asked once more (a dispatch GitHub dropped, as BeforeAfter does)
>>>>>>> NEW
