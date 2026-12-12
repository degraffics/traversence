PLAN:
- releases-pull.php: the 60 s gate no longer returns before the watch. It sets a `$tooSoon` flag instead. The build look (fromGit, BeforeAfter::advance, tickPace) runs only when the gate was not hit. The release watch always runs, under `Releases::asPing`, so a ping that follows another ping within a minute still byte-checks. The 429 `too_soon` is answered only after the watch has run. POST, staging 404 and the no-secret rule are unchanged.
- ReleaseWatch::tick gains an optional 3rd arg `$asPing` (default false). When true, the whole tick runs inside `Releases::asPing`, so `PmCommand::byteChecked` and the "Live, byte-checked" record writes work without a staff session. The `tv_release_watch` lock stays in tick, so only one caller runs at a time.
- ReleaseWatch::check: when the sync's newest Sync commit is not yet visible on GitHub (`$c === null`), the existing path already returns quietly. The change is that the "asked again" and "late" branches only act once their own time has passed, which was already the case. The mismatch case is made stricter. If the Sync commit seen is newer than the live publish but its files don't yet match, and it is the first compare (state not yet 'mismatch'), it still asks one more sync, as before. A commit that predates the release's files reaching the mirror is a propagation case, not a mismatch. For a first compare within NOSTART_MINUTES of the publish, check returns quietly and leaves the state for the next tick. This uses the existing `$mins` value.
- Assumes: `Releases::asPing(callable)` returns the callable's result and is re-entrant enough to be called around `ReleaseWatch::tick` (it only sets `Releases::$grant` and clears it in `finally`).
- Assumes: Response::error exits, so the 429 can be sent at the end of the script after the watch has run.
- Assumes: the 60 s gate's own `git_seen_ping` is written elsewhere, by fromGit, so skipping fromGit leaves it untouched.
- Assumes: the quiet-return window reuses the existing NOSTART_MINUTES constant rather than a new number.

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
$tooSoon = false;
try {
    $st = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'git_seen_ping'");
    $last = json_decode((string) $st->fetchColumn(), true);
    if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 60) $tooSoon = true;   // only the build look waits; the release watch below still runs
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
    try { require_once __DIR__ . '/../../app/lib/BeforeAfter.php'; $l = BeforeAfter::tickPace($pdo); if ($l !== '') $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull pace: ' . $x->getMessage()); }
}
>>>>>>> NEW
<<<<<<< OLD
try { require_once __DIR__ . '/../../app/lib/ReleaseWatch.php'; foreach (ReleaseWatch::tick($pdo) as $l) $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull release watch: ' . $x->getMessage()); }
if ($stopped !== '') Response::error(
=======
try { require_once __DIR__ . '/../../app/lib/ReleaseWatch.php'; foreach (ReleaseWatch::tick($pdo, null, true) as $l) $lines[] = $l; } catch (Throwable $x) { error_log('releases-pull release watch: ' . $x->getMessage()); }
if ($tooSoon) Response::error('Looked under a minute ago: the next look takes it (the release watch ran).', 429, 'too_soon');
if ($stopped !== '') Response::error(
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    public static function tick(PDO $pdo, ?string $root = null): array
    {
        if (self::staging()) return [];
=======
    public static function tick(PDO $pdo, ?string $root = null, bool $asPing = false): array
    {
        if (self::staging()) return [];
>>>>>>> NEW
<<<<<<< OLD
        try { return self::tickNow($pdo, $root); }
        finally {
=======
        try { return $asPing ? Releases::asPing(fn () => self::tickNow($pdo, $root)) : self::tickNow($pdo, $root); }   // the ping carries releases.publish for this call, as BeforeAfter::advance does
        finally {
>>>>>>> NEW
<<<<<<< OLD
        [$ok, $bad, $unread, $skipped] = self::compare($r, $c['sha'], $root ?? dirname(__DIR__, 2));
        if ($unread && !$bad) return '';   // read again next tick
=======
        [$ok, $bad, $unread, $skipped] = self::compare($r, $c['sha'], $root ?? dirname(__DIR__, 2));
        if ($unread && !$bad) return '';   // read again next tick
        // propagation: the sync commit is only just visible and its files don't match yet; leave the state for the next tick, not a mismatch
        if ($bad && ($w['state'] ?? '') !== 'mismatch' && $mins < self::NOSTART_MINUTES) return '';
>>>>>>> NEW
