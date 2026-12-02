**Cause.** `beforeafter.yml` already asks `releases-pull.php` once the verdict is on main. Two gaps still delay a pass by up to 10 minutes:

1. **The site drops the ping if the lock is taken.** `BeforeAfter::advance()` takes `GET_LOCK('tv_rel_ba', 0)` and returns `[]` without doing anything when another run holds it. If the ping lands while `releases_tick` is mid-pass, and that pass read the verdict file before the push, the pass waits for the next tick.
2. **The workflow can ping when the verdict never reached main.** The commit loop ends in `sleep`, so four failed pushes still pass the step, and the ping goes out anyway.

**Fix.**
- A ping that finds the lock taken leaves a flag. The run holding the lock reads every waiting release again when it finishes. A second try at the lock covers the moment just as it's released.
- The workflow stops if the push never landed. It then waits until GitHub's API on main shows this run's verdict before it pings.
- The site still decides only from the verdict file, so nothing publishes unchecked.

### sync-app/lib/BeforeAfter.php

```php
<?php
// app/lib/BeforeAfter.php — Piece 3's before-and-after check, the site's side (decisions/0179 rule 2 and its notes "How the
// Team's capacity grows" §4 and "Piece 3's decisions"; handoffs/piece3-check.md §3, P3-2). A release from git, while the
// switch before_after is on, waits before it goes on staging: GitHub's run (.github/workflows/beforeafter.yml) looks at
// staging as it is (DB1: never live), then the release is staged as before, then the run looks again and writes its
// verdict to site-audit/results/beforeafter/<N>.json on main. Releases::checkedByAdvocates() adds it to the release's
// checks: a pass goes on to publish (or holds for the batch), a block withdraws it and puts the failure in the Work queue
// (DB2), an incomplete look is asked again (3 looks in all), then stays on staging with a ticket for the IT Manager (ruling 1, 2026-11-28). The minutes a day the runs may use (DB4) are counted here; once spent,
// a release holds for the batch. Run by releases_tick every 10 minutes (advance()), and at once by the ping beforeafter.yml
// sends once its verdict is on main ("Push to live should be done immediately, upon pass.", Jason, 2026-11-28). Never on staging.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class BeforeAfter
{
    public const SWITCH = 'before_after';
    public const LATE_MINUTES = 60;        // no answer in an hour: asked again once
    public const GIVE_UP_MINUTES = 120;    // still nothing: a ticket in the Work queue for a person
    public const NOTE_MINUTES = 30;        // no verdict file yet: said once on the release's card (the run takes 15 to 25 minutes)
    public const INCOMPLETE_LOOKS = 3;     // an incomplete look (the test accounts couldn't sign in) is asked again, this many looks in all (ruling 1, 2026-11-28)
    public const ROUNDS = 3;               // passes one advance() makes at most when pings arrive while it runs (2026-11-28)
    public const ITEM = 'Before and after (advocates)';

    /** Tests replace these: fn(string $event, array $payload): string ('' = asked), and fn(string $path): ?string. */
    public static $askFn = null;
    public static $readFn = null;
    /** Test seam: stands in for Releases::checkedByAdvocates (tools/piece3-tests/tickverdict.php); null in use. */
    public static $decideFn = null;
    /** Test seam: fn(string $op): int for the 'tv_rel_ba' lock, $op 'get' (1 = got it) or 'release'; null in use. */
    public static $lockFn = null;

    public static function on(PDO $pdo): bool
    {
        require_once __DIR__ . '/Staging.php'; if (Staging::here()) return false;
        require_once __DIR__ . '/Switches.php';
        $s = Switches::all($pdo)[self::SWITCH] ?? null;
        // any state but off (Jason's note on 0179: "Turn on P3-2's before-and-after switch with it"): a release's switch steps
        // (staff and test accounts, then a share) are about who sees a feature, and this check runs as the system with no one
        // signed in, so read as "staff first" it was off until step 3 (2026-11-26, #297 to #302 went out unchecked)
        return $s && !$s['killed'] && $s['state'] !== 'off';
    }

    // ---- the record of each release's check (site_release_settings, the Releases page's own table) ----------------------

    public static function state(PDO $pdo, int $id): ?array
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ba:' . $id]); $v = $st->fetchColumn(); } catch (Throwable $x) { return null; }
        $d = $v === false ? null : json_decode((string) $v, true);
        return is_array($d) ? $d : null;
    }

    private static function put(PDO $pdo, int $id, ?array $d): void
    {
        if ($d === null) { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['ba:' . $id]); return; }
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba:' . $id, json_encode($d, JSON_UNESCAPED_SLASHES)]);
    }

    /** Every release waiting on the check: id => its record. */
    public static function waiting(PDO $pdo): array
    {
        $out = [];
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'ba:%'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $d = json_decode((string) $r['v'], true); if (is_array($d) && preg_match('/^ba:(\d+)$/', $r['k'], $m)) $out[(int) $m[1]] = $d; } } catch (Throwable $x) {}
        ksort($out);
        return $out;
    }

    // ---- the daily budget (DB4) ------------------------------------------------------------------------------------------

    /** [minutes used today (UTC), the day's budget or null when it isn't set yet]. */
    public static function budget(PDO $pdo): array
    {
        $get = function (string $k) use ($pdo) { try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); return $st->fetchColumn(); } catch (Throwable $x) { return false; } };
        $used = json_decode((string) ($get('ba_used') ?: ''), true);
        $mins = is_array($used) && ($used['day'] ?? '') === gmdate('Y-m-d') ? (float) $used['minutes'] : 0.0;
        $b = $get('ba_budget');
        return [round($mins, 1), ($b === false || $b === '' || !is_numeric($b)) ? null : (int) $b];
    }

    public static function setBudget(PDO $pdo, ?int $minutes): void
    {
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba_budget', $minutes === null ? '' : (string) max(0, $minutes)]);
    }

    private static function spend(PDO $pdo, float $seconds): void
    {
        [$mins] = self::budget($pdo);
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba_used', json_encode(['day' => gmdate('Y-m-d'), 'minutes' => round($mins + $seconds / 60, 2)])]);
    }

    public static function spent(PDO $pdo): bool { [$used, $cap] = self::budget($pdo); return $cap !== null && $used >= $cap; }

    /**
     * DB4 since ruling 1 (2026-11-28): once the day's minutes are spent no new look is asked for. A release waits on staging,
     * unpublished, until they reset (the count is by UTC day), then it is looked at and published as any other: nobody is
     * emailed, and nothing publishes unchecked. '' when a look may be asked now, else why not and when it resumes.
     */
    public static function minutesHold(PDO $pdo): string
    {
        if (!self::spent($pdo)) return '';
        [$used, $cap] = self::budget($pdo);
        return 'today\'s check minutes are spent (' . rtrim(rtrim(number_format($used, 1), '0'), '.') . ' of ' . (int) $cap . ' used); its look is asked for once they reset, at 00:00 UTC';
    }

    // ---- asking GitHub, reading the verdict ------------------------------------------------------------------------------

    private static function ask(int $id, string $phase, array $d): string
    {
        $payload = ['release' => (string) $id, 'phase' => $phase, 'zip' => (string) ($d['zip'] ?? ''), 'blob' => (string) ($d['blob'] ?? '')];
        if (self::$askFn) return (string) (self::$askFn)('before-after', $payload);
        require_once __DIR__ . '/AuditClock.php';
        return AuditClock::askGitHub('before-after', $payload);
    }

    /** The run's verdict file, checked field by field; null when there's none yet. */
    public static function verdict(int $id): ?array
    {
        $path = 'site-audit/results/beforeafter/' . $id . '.json';
        if (self::$readFn) $raw = (self::$readFn)($path);
        else { require_once __DIR__ . '/DocsRepo.php'; $raw = DocsRepo::now($path); }   // through GitHub's API, as main is now (2026-11-27: raw reads came back empty for an hour)
        $v = $raw === null ? null : json_decode((string) $raw, true);
        if (!is_array($v) || (string) ($v['release'] ?? '') !== (string) $id) return null;
        $s = fn ($k, $n = 400) => mb_substr(trim((string) ($v[$k] ?? '')), 0, $n);
        return ['phase' => in_array($v['phase'] ?? '', ['before-done', 'after-done'], true) ? $v['phase'] : '', 'verdict' => in_array($v['verdict'] ?? '', ['waiting', 'pass', 'block', 'incomplete'], true) ? $v['verdict'] : '',
                'first' => $s('first'), 'run' => preg_match('#^https://github\.com/degraffics/traversence/actions/runs/\d+$#', (string) ($v['run'] ?? '')) ? (string) $v['run'] : '',
                'blocks' => (int) ($v['blocks_total'] ?? 0), 'views' => (int) ($v['views'] ?? 0), 'seconds' => (float) ($v['seconds'] ?? 0),
                // its slow pages reached only through a shared file, said on the release's card (the CEO's Tier 4 condition, 2026-11-27)
                'far' => self::farLines((array) ($v['far'] ?? []))];
    }

    // ---- the steps ---------------------------------------------------------------------------------------------------------

    /**
     * A release just taken from git: while the check is on, it waits for its before look instead of going on staging. Returns
     * the line for the run, or '' when the check isn't on (the release then goes on as it always has). $hold: its release.json
     * sends it for review.
     */
    public static function begin(PDO $pdo, int $id, string $zip, string $blob, bool $hold): string
    {
        if (!self::on($pdo) || !preg_match('/^[0-9a-f]{40}$/', $blob)) return '';
        $d = ['phase' => 'before', 'asked_at' => time(), 'zip' => mb_substr($zip, 0, 120), 'blob' => $blob, 'hold' => $hold, 'tries' => 1];
        // staging closed (a fresh copy going in, or one stopped part way: every page answers 503): a look now would be of
        // nothing, so it isn't asked until staging opens; the 10-minute step asks then (2026-11-26)
        if (($closed = self::closed($pdo)) === '') $closed = self::minutesHold($pdo);   // closed, or the day's minutes spent: asked later by the 10-minute step
        $why = $closed !== '' ? $closed : self::ask($id, 'before', $d);
        if ($why !== '') { $d['asked_at'] = 0; $d['ask_error'] = $why; }
        self::put($pdo, $id, $d);
        require_once __DIR__ . '/Releases.php';
        Releases::noteFromCheck($pdo, $id, $closed !== '' ? 'Waiting for its before look: ' . $closed . '.' : ($why === '' ? 'Waiting for its before look: the advocates look at staging as it is, then it goes on staging (the before-and-after check).' : 'Waiting for its before look, but GitHub wasn\'t asked yet (' . $why . '); the site asks again within 10 minutes.'));
        return 'Release #' . $id . ': waiting for its before look (the advocates).';
    }

    private static function lock(PDO $pdo, string $op): int
    {
        if (self::$lockFn) return (int) (self::$lockFn)($op);
        try { return (int) $pdo->query($op === 'get' ? "SELECT GET_LOCK('tv_rel_ba', 0)" : "SELECT RELEASE_LOCK('tv_rel_ba')")->fetchColumn(); } catch (Throwable $x) { return 1; }
    }

    /** The "read again" flag a ping leaves when another run holds the lock: set, cleared, or read (null). */
    private static function again(PDO $pdo, ?bool $set = null): bool
    {
        try {
            if ($set !== null) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba_again', $set ? '1' : '']); return $set; }
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ba_again']); return $st->fetchColumn() === '1';
        } catch (Throwable $x) { return false; }
    }

    /**
     * The 10-minute step, and the ping from beforeafter.yml: each waiting release moves on when its look is back. Lines for
     * the run's note. One at a time (releases_tick and the ping, 2026-11-27), so a release is never put on staging twice. A
     * ping that finds the lock taken isn't dropped (2026-11-28: a verdict pushed after the tick had read it waited for the
     * next tick): it leaves a flag, and the run holding the lock reads every waiting release again before it lets go.
     */
    public static function advance(PDO $pdo): array
    {
        if (self::staging()) return [];
        require_once __DIR__ . '/Releases.php';
        $out = [];
        for ($round = 0; $round < self::ROUNDS; $round++) {
            if (self::lock($pdo, 'get') !== 1) {
                self::again($pdo, true);                              // the holder reads again once it finishes
                if (self::lock($pdo, 'get') !== 1) return $out;       // still held: the holder has the flag; else it just let go and this run reads
            }
            try {
                self::again($pdo, false);                             // cleared before reading: a ping from here on is seen below
                foreach (self::waiting($pdo) as $id => $d) {
                    try { $l = self::step($pdo, $id, $d); if ($l !== '') $out[] = $l; }
                    catch (Throwable $e) { $out[] = 'Release #' . $id . ' (before-and-after): ' . $e->getMessage(); }
                }
            } finally { self::lock($pdo, 'release'); }
            if (!self::again($pdo)) break;
        }
        return $out;
    }

    /**
     * The verdict's far list as the card's sentences, at most three (the Design reviewer's words, 2026-11-27): a slow page the
     * release reaches only through a file nearly every page loads, tried again after the look. "blocks" isn't one: its block
     * says it. Only what the check gives in its own fields: an account's slug, the page's address, the width, the file.
     */
    public static function farLines(array $far): array
    {
        $out = [];
        foreach ($far as $x) {
            if (!is_array($x) || !in_array($x['outcome'] ?? '', ['opened', 'before_too'], true)) continue;
            $who = (string) ($x['who'] ?? ''); $page = (string) ($x['page'] ?? '');
            if (!preg_match('/^[a-z0-9-]{1,40}$/', $who) || !preg_match('#^/[A-Za-z0-9/._?=&%-]{0,200}$#', $page)) continue;
            $via = array_values(array_filter(array_map('strval', (array) ($x['via'] ?? [])), fn ($f) => (bool) preg_match('#^[A-Za-z0-9/_.-]{1,120}$#', $f)));
            $at = ($x['size'] ?? '') === 'phone' ? '390' : '1280';
            $head = 'Before-and-after check: ' . $page . ' (as the test ' . ucfirst(str_replace('-', ' ', $who)) . ', at ' . $at . ') ';
            $tail = ' Staging is slow there; it\'s reached only through ' . ($via ? implode(', ', $via) : 'a file nearly every page loads') . '.';
            $out[] = $x['outcome'] === 'opened'
                ? $head . 'timed out, then opened when tried again.' . $tail . ' The IT Manager\'s lane has it.'
                : $head . 'was slow before this release too, and still didn\'t open after it.' . $tail . ' The slow-pages ticket has it.';
            if (count($out) === 3) break;
        }
        return $out;
    }

    /** Tests only: fn(): cron lines, and fn(job, preset) for Scheduler::change, in place of cPanel. */
    public static $linesFn = null;
    public static $changeFn = null;

    /**
     * releases_tick's own cron line to every 10 minutes, as Scheduler::JOBS sets it and this check counts on (piece3-check.md
     * §3: "releases_tick (every 10 minutes)"), once (2026-11-27: live's line read every 24 minutes, so each step of a release waited up to
     * 24 minutes; the session manager's ruling). Done once and remembered: a later Change on Scheduled tasks is a person's
     * and stays. Waits, saying nothing, while cPanel isn't connected. Returns the line for the run's note ('' for none).
     */
    public static function tickLine(PDO $pdo): string
    {
        if (self::staging()) return '';
        require_once __DIR__ . '/Releases.php'; Releases::ensure($pdo);
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['tick_line_10min']);
        if ($st->fetchColumn() !== false) return '';
        require_once __DIR__ . '/Scheduler.php';
        if (!self::$linesFn && !CPanel::ready()) return '';
        $line = Scheduler::lineFor(self::$linesFn ? (self::$linesFn)() : Scheduler::cronLines(), 'releases_tick');
        $was = $line['minute'] ?? null; $msg = '';
        if ($line && $was !== '*/10') { self::$changeFn ? (self::$changeFn)('releases_tick', '10min') : Scheduler::change('releases_tick', '10min'); $msg = 'releases_tick: its cron line moved from ' . $was . ' to */10.'; }
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['tick_line_10min', json_encode(['at' => gmdate('c'), 'was' => $was])]);
        return $msg;
    }

    private static function staging(): bool { require_once __DIR__ . '/Staging.php'; return Staging::here(); }

    /** Why staging can't be looked at now ('' when it can): a fresh copy going in, or one that stopped part way. */
    private static function closed(PDO $pdo): string
    {
        require_once __DIR__ . '/StagingSite.php';
        if (StagingSite::copyHold($pdo) === '') return '';
        return 'staging is closed until a fresh copy finishes (' . (StagingSite::running($pdo) ? 'one is going in now' : 'the last one stopped part way: Start staging over opens it') . '); it\'s asked for once staging opens';
    }

    private static function step(PDO $pdo, int $id, array $d): string
    {
        $r = Releases::get($pdo, $id);
        // a release withdrawn, replaced or published some other way meanwhile: nothing left to wait for
        if (!$r || in_array($r['state'], ['withdrawn', 'live', 'off', 'rolled_back'], true)) { self::put($pdo, $id, null); return ''; }
        if ((int) ($d['asked_at'] ?? 0) === 0) {   // GitHub wasn't reached, or staging was closed: ask now, once staging is open
            if (($closed = self::closed($pdo)) === '') $closed = self::minutesHold($pdo);
            if ($closed !== '') {
                if (($d['ask_error'] ?? '') !== $closed) { $d['ask_error'] = $closed; self::put($pdo, $id, $d); Releases::noteFromCheck($pdo, $id, 'Waiting for its ' . $d['phase'] . ' look: ' . $closed); }
                return '';
            }
            $why = self::ask($id, (string) $d['phase'], $d);
            if ($why === '' && $d['phase'] === 'before' && !empty($d['ask_error'])) Releases::noteFromCheck($pdo, $id, 'Waiting for its before look: asked for now (the advocates look at staging as it is, then it goes on staging).');
            if ($why === '') { $d['asked_at'] = time(); unset($d['ask_error']); } else $d['ask_error'] = $why;
            self::put($pdo, $id, $d);
            return $why === '' ? 'Release #' . $id . ': asked for its ' . $d['phase'] . ' look.' : 'Release #' . $id . ': GitHub still not asked (' . $why . ').';
        }
        $v = self::verdict($id);
        if ($d['phase'] === 'before' && $v && $v['phase'] === 'before-done') {
            if (empty($d['counted_before'])) { self::spend($pdo, $v['seconds']); $d['counted_before'] = 1; self::put($pdo, $id, $d); }   // once, though staging may not take it this run
            // already on staging (put there some other way): nothing to approve again, straight to its after look (#304's
            // "its plan needs a look: Its plan was approved already", 2026-11-26)
            $line = $r['state'] === 'staged' ? 'Release #' . $id . ': on staging already.' : Releases::straightOn($pdo, $id, 0);
            $r = (array) Releases::get($pdo, $id);
            if (($r['state'] ?? '') !== 'staged') return $line . ' (its before look is in; it goes on staging when it can)';
            if (!$r['checks_ok']) { $w = Releases::selfWithdraw($pdo, $r); self::put($pdo, $id, null); return $line . ($w !== '' ? ' ' . $w : ''); }   // its waiting cleared only once that's done
            $d['phase'] = 'after'; $d['asked_at'] = time(); $d['tries'] = 1; $d['before_seconds'] = $v['seconds']; unset($d['noted_missing']);   // the after verdict counts the before looks again
            $why = ($mh = self::minutesHold($pdo)) !== '' ? $mh : self::ask($id, 'after', $d); if ($why !== '') { $d['asked_at'] = 0; $d['ask_error'] = $why; }
            self::put($pdo, $id, $d);
            Releases::noteFromCheck($pdo, $id, $mh !== '' ? 'On staging and its checks passed. Waiting for its after look: ' . $mh . '. It stays unpublished until then.' : 'On staging and its checks passed; the advocates look again now (the before-and-after check).');
            return 'Release #' . $id . ': on staging; its after look asked for.';
        }
        // an incomplete after look (Jason's ruling 1, 2026-11-28): never to the Founder. Asked again, INCOMPLETE_LOOKS looks in
        // all; each look is known by its run, so the last look's verdict (still on main) isn't read as the new one
        $seen = (array) ($d['seen_runs'] ?? []);
        $stale = $d['phase'] === 'after' && $v && $v['phase'] === 'after-done' && $v['verdict'] === 'incomplete' && $v['run'] !== '' && in_array($v['run'], $seen, true);
        if ($d['phase'] === 'after' && $v && $v['phase'] === 'after-done' && $v['verdict'] === 'incomplete' && !$stale && $v['run'] !== '' && count($seen) + 1 < self::INCOMPLETE_LOOKS) {
            self::spend($pdo, max(0.0, $v['seconds'] - (float) ($d['before_seconds'] ?? 0)));
            $seen[] = $v['run']; $d['seen_runs'] = $seen; $d['tries'] = 1; unset($d['noted_missing'], $d['ticket']);
            $why = ($mh = self::minutesHold($pdo)) !== '' ? $mh : self::ask($id, 'after', $d); $d['asked_at'] = $why === '' ? time() : 0; if ($why !== '') $d['ask_error'] = $why; else unset($d['ask_error']);
            self::put($pdo, $id, $d);
            Releases::noteFromCheck($pdo, $id, 'The before-and-after check couldn\'t judge it (the test accounts couldn\'t sign in): look ' . count($seen) . ' of ' . self::INCOMPLETE_LOOKS . '. Asked again; it stays on staging, unpublished, until a look judges it.');
            return 'Release #' . $id . ': an incomplete look (' . count($seen) . ' of ' . self::INCOMPLETE_LOOKS . '); asked for its after look again' . ($why !== '' ? ' (' . $why . ')' : '') . '.';
        }
        if ($d['phase'] === 'after' && $v && $v['phase'] === 'after-done' && $v['verdict'] !== 'waiting' && !$stale) {
            // decided first, its waiting cleared after: a step that throws (a permission, the database) leaves it waiting, so the
            // next run decides it again, never a release left on staging with nothing waiting for it (2026-11-27)
            if (empty($d['counted_after'])) { self::spend($pdo, max(0.0, $v['seconds'] - (float) ($d['before_seconds'] ?? 0))); $d['counted_after'] = 1; self::put($pdo, $id, $d); }   // once, as the before look's
            $line = self::$decideFn ? (string) (self::$decideFn)($id, $v) : Releases::checkedByAdvocates($pdo, $id, $v, (bool) ($d['hold'] ?? false));   // looked at and passed: it publishes as any other, whatever the day's minutes (ruling 1: no review for spent minutes)
            self::put($pdo, $id, null);
            foreach ($v['far'] as $n) Releases::noteFromCheck($pdo, $id, $n);   // kept on its card and in the daily summary's record
            return $line;
        }
        // late: asked again once, then a person is told in the Work queue
        $mins = (time() - (int) $d['asked_at']) / 60;
        // no verdict on main yet past NOTE_MINUTES: said once on the release's card and record, with where it's read (2026-11-27:
        // #318 waited an hour and its job, quiet by design, said nothing of why)
        if (!$v && $mins >= self::NOTE_MINUTES && empty($d['noted_missing'])) {
            $d['noted_missing'] = 1; self::put($pdo, $id, $d);
            Releases::noteFromCheck($pdo, $id, 'Waiting for its ' . $d['phase'] . ' look: no verdict file on main yet (site-audit/results/beforeafter/' . $id . '.json), asked ' . (int) $mins . ' minutes ago; the site reads it again every 10 minutes.');
        }
        if ($mins >= self::GIVE_UP_MINUTES && empty($d['ticket'])) {
            require_once __DIR__ . '/GaugeTasks.php';
            $d['ticket'] = GaugeTasks::auditOpen($pdo, 'ba-late:' . $id, 'The before-and-after check didn\'t answer for release #' . $id,
                'Its ' . $d['phase'] . ' look was asked for ' . (int) $mins . ' minutes ago and twice, with no verdict on main (site-audit/results/beforeafter/' . $id . '.json). The release waits on staging and never publishes without it. Look at the workflow\'s runs: https://github.com/degraffics/traversence/actions/workflows/beforeafter.yml', 2, 'system · before-and-after check');
            self::put($pdo, $id, $d);
            return 'Release #' . $id . ': no answer from the before-and-after check in ' . (int) $mins . ' minutes; task #' . $d['ticket'] . ' in the Work queue.';
        }
        if ($mins >= self::LATE_MINUTES && (int) ($d['tries'] ?? 1) < 2 && self::minutesHold($pdo) === '') {
            $why = self::ask($id, (string) $d['phase'], $d); $d['tries'] = 2;
            self::put($pdo, $id, $d);
            return 'Release #' . $id . ': no answer in ' . (int) $mins . ' minutes; asked for its ' . $d['phase'] . ' look again' . ($why !== '' ? ' (' . $why . ')' : '') . '.';
        }
        return '';
    }

    /** The line the Releases page shows for a release still waiting (or '' when it isn't). */
    public static function words(PDO $pdo, int $id): string
    {
        $d = self::state($pdo, $id); if (!$d) return '';
        $mins = $d['asked_at'] ? (int) ((time() - (int) $d['asked_at']) / 60) : 0;
        return ($d['phase'] === 'before' ? 'Waiting for its before look' : 'Being checked by the advocates') . ($d['asked_at'] ? ' (asked ' . $mins . ' min ago)' : (str_starts_with((string) ($d['ask_error'] ?? ''), 'staging is closed') || str_starts_with((string) ($d['ask_error'] ?? ''), 'today\'s check minutes') ? ': ' . $d['ask_error'] : ' (GitHub not asked yet: ' . ($d['ask_error'] ?? '') . ')')) . '.';
    }
}
```

### .github/workflows/beforeafter.yml

This file is changed in the repo by a PR. It is not part of the zip.

```yaml
name: Before and after (the advocates' check)
# Piece 3 (decisions/0179 rule 2 and its notes "How the Team's capacity grows" §4 and "Piece 3's decisions"; handoffs/
# piece3-check.md). For one release on staging, in two runs the site asks for in turn (repository_dispatch, as AuditClock
# asks for the audit's runs):
#   before: the release's pages (tools/page-audit/reach.py from its zip and the live mirror), looked at twice on staging
#           just before the change (DB1: never live), kept one day as this run's artifact; the verdict file says
#           "before-done" so the site goes on and stages it.
#   after:  the same pages once the change is on staging, compared with the two before looks (beforeafter.mjs compare);
#           the verdict file (pass, block or incomplete, each block with its advocate, page, size and rule) is committed,
#           and the site reads it (P3-2): a pass goes on to publish or the batch, a block withdraws the release (DB2).
# Each run tells the site once its verdict is on main and GitHub's API shows it (the last step), so the release moves on
# then, not at the site's next 10-minute run. A verdict that never reached main fails the run and the site isn't told.
# Read only on staging: the test accounts and the staff test logins sign in and look; nothing is sent. Never runs against
# live (no staging block in CHECK_ACCOUNTS: it stops). Secrets: CHECK_ACCOUNTS, MIRROR_READ_TOKEN.
on:
  repository_dispatch:
    types: [before-after]   # client_payload: {release, phase: before|after, zip, blob}
  workflow_dispatch:
    inputs:
      release: { description: 'The release number', required: true }
      phase: { description: 'before or after', required: true, type: choice, options: [before, after] }
      zip: { description: "The release zip's name (releases/inbox/…)", required: true }
      blob: { description: "The zip's git blob id (as the site took it)", required: true }

permissions:
  contents: write
  actions: read

jobs:
  check:
    concurrency:
      group: before-after-${{ github.event.client_payload.release || inputs.release }}
      cancel-in-progress: false
    runs-on: ubuntu-latest
    timeout-minutes: 45
    env:
      RELEASE: ${{ github.event.client_payload.release || inputs.release }}
      PHASE: ${{ github.event.client_payload.phase || inputs.phase }}
      ZIP: ${{ github.event.client_payload.zip || inputs.zip }}
      BLOB: ${{ github.event.client_payload.blob || inputs.blob }}
      RUN: ${{ github.server_url }}/${{ github.repository }}/actions/runs/${{ github.run_id }}   # the report's link
    steps:
      - name: What was asked
        run: |
          echo "Release #$RELEASE, $PHASE, $ZIP ($BLOB)"
          [[ "$RELEASE" =~ ^[0-9]{1,7}$ && "$PHASE" =~ ^(before|after)$ && "$BLOB" =~ ^[0-9a-f]{40}$ ]] || { echo "::error::A release number, before or after, and a 40-character blob id"; exit 1; }

      - uses: actions/checkout@v4

      - name: The live mirror (the pages a file reaches)
        uses: actions/checkout@v4
        with:
          repository: degraffics/traverse-3way-sync
          token: ${{ secrets.MIRROR_READ_TOKEN }}
          path: mirror
          fetch-depth: 1
          sparse-checkout-cone-mode: false
          sparse-checkout: |
            /sync-app/
            /sync-storage/
            !/sync-storage/uploads/
            !/sync-storage/image/

      - name: The release's zip, by its blob id, and its pages
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          gh api "repos/${{ github.repository }}/git/blobs/$BLOB" --jq .content | base64 -d > release.zip
          python3 tools/page-audit/reach.py --mirror mirror --zip release.zip --out-pages ba-pages.json --out-expected ba-expected.json

      - uses: actions/setup-node@v4
        with:
          node-version: '20'

      - name: Playwright and Chromium
        run: |
          npm install --no-save --no-audit --no-fund playwright@1.48.2
          npx playwright install --with-deps chromium

      - name: Before (twice, on staging just before the change)
        if: env.PHASE == 'before'
        env:
          CHECK_ACCOUNTS: ${{ secrets.CHECK_ACCOUNTS }}
        run: |
          node tools/page-audit/beforeafter.mjs held --out ba-held.json   # 0066: the held names as keyed hashes only (P3-5); unread makes it incomplete
          node tools/page-audit/beforeafter.mjs capture --pages ba-pages.json --out ba-before-1.json
          node tools/page-audit/beforeafter.mjs capture --pages ba-pages.json --out ba-before-2.json --shots ba-shots/before --slow ba-before-1.json
          mkdir -p site-audit/results/beforeafter
          python3 -c "import json,os;b=json.load(open('ba-before-1.json'));json.dump({'release':os.environ['RELEASE'],'phase':'before-done','verdict':'waiting','views':len(b['results']),'seconds':b['seconds'],'run':os.environ['RUN']},open('site-audit/results/beforeafter/'+os.environ['RELEASE']+'.json','w'),indent=1)"
      - name: Keep the before looks with this run (one day, never committed)
        if: env.PHASE == 'before'
        uses: actions/upload-artifact@v4
        with:
          name: ba-before-${{ env.RELEASE }}
          path: |
            ba-before-1.json
            ba-before-2.json
            ba-pages.json
            ba-expected.json
            ba-held.json
            ba-shots/
          retention-days: 1

      - name: The before looks (from the before run)
        if: env.PHASE == 'after'
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          id=$(gh api "repos/${{ github.repository }}/actions/artifacts?name=ba-before-$RELEASE&per_page=1" --jq '.artifacts[0].workflow_run.id // empty')
          [ -n "$id" ] || { echo "::error::No before look for release #$RELEASE (its before run didn't finish, or its day passed)"; exit 1; }
          echo "BEFORE_RUN=$id" >> "$GITHUB_ENV"
      - uses: actions/download-artifact@v4
        if: env.PHASE == 'after'
        with:
          name: ba-before-${{ env.RELEASE }}
          run-id: ${{ env.BEFORE_RUN }}
          github-token: ${{ github.token }}
          path: before

      - name: After, and the verdict
        if: env.PHASE == 'after'
        env:
          CHECK_ACCOUNTS: ${{ secrets.CHECK_ACCOUNTS }}
        run: |
          node tools/page-audit/beforeafter.mjs capture --pages before/ba-pages.json --out ba-after.json --shots ba-shots/after --slow before/ba-before-1.json --expected before/ba-expected.json --before before/ba-before-1.json --before2 before/ba-before-2.json
          mkdir -p site-audit/results/beforeafter
          node tools/page-audit/beforeafter.mjs compare --before before/ba-before-1.json --before2 before/ba-before-2.json --after ba-after.json \
            --expected before/ba-expected.json --held before/ba-held.json --release "$RELEASE" --out "site-audit/results/beforeafter/$RELEASE.json" || true
          python3 -c "import json,os;f='site-audit/results/beforeafter/'+os.environ['RELEASE']+'.json';v=json.load(open(f));v['run']=os.environ['RUN'];v['phase']='after-done';json.dump(v,open(f,'w'),indent=1)"
          # what the look found on pages this release doesn't run goes to the daily audit, one line per page and finding
          # (Jason, 2026-11-28): site-audit/results/beforeafter/audit.json, newest first, the last 200, for the Work queue
          python3 -c "import json,os;d='site-audit/results/beforeafter/';v=json.load(open(d+os.environ['RELEASE']+'.json'));a=json.load(open(d+'audit.json')) if os.path.exists(d+'audit.json') else [];k=lambda x:(x.get('page'),x.get('size'),x.get('who'),x.get('what'));seen={k(x) for x in a};new=[x for x in v.get('audit') or [] if k(x) not in seen];json.dump((new+a)[:200],open(d+'audit.json','w'),indent=1)"
      - name: Keep the after looks with this run (one day, never committed)
        if: env.PHASE == 'after'
        uses: actions/upload-artifact@v4
        with:
          name: ba-after-${{ env.RELEASE }}
          path: |
            ba-after.json
            ba-shots/
          retention-days: 1

      # the verdict on main, or the run fails (2026-11-28: four failed pushes ended in "sleep" and passed, and the site was
      # told of a verdict it couldn't read)
      - name: Commit the verdict
        run: |
          git config user.name "before-after"
          git config user.email "before-after@users.noreply.github.com"
          git add "site-audit/results/beforeafter/$RELEASE.json" site-audit/results/beforeafter/audit.json 2>/dev/null || git add "site-audit/results/beforeafter/$RELEASE.json"
          if git diff --cached --quiet; then echo "No change."; exit 0; fi
          git commit -m "Before and after: release #$RELEASE, $PHASE"
          pushed=0
          for i in 1 2 3 4; do
            if git pull --rebase -q && git push; then pushed=1; break; fi
            sleep $((i * 5))
          done
          [ "$pushed" = 1 ] || { echo "::error::The verdict for release #$RELEASE didn't reach main; the site isn't told."; exit 1; }

      # Jason, 2026-11-28: "Push to live should be done immediately, upon pass." The verdict is on main now, so the site
      # is asked to read it at once (website/api/releases-pull.php, as release-ping.yml asks when a build lands): a
      # before look in puts the release on staging, an after pass publishes it, a block withdraws it. The site decides
      # from the verdict file on main (read through GitHub's API), never from this call, so the call waits until that API
      # shows this run's verdict. If the site doesn't answer, nothing is lost: its 10-minute job reads the same file.
      - name: Tell the site the verdict is in
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          for i in $(seq 1 12); do
            if gh api "repos/${{ github.repository }}/contents/site-audit/results/beforeafter/$RELEASE.json?ref=main" --jq .content 2>/dev/null | base64 -d 2>/dev/null | grep -qF "$RUN"; then echo "The verdict reads on main."; break; fi
            [ "$i" = 12 ] && echo "::warning::GitHub's API doesn't show this run's verdict on main yet; telling the site anyway."
            sleep 5
          done
          url=https://traversence.com/api/releases-pull.php
          cookie='humans_21909=1'   # the host's bot check (research/bluehost-bot-check-2026-11-15.md)
          for try in 1 2 3 4; do
            code=$(curl -sS -o out.txt -w '%{http_code}' -X POST --max-time 240 -A 'Mozilla/5.0 (compatible; TraversenceReleasePing/1.0)' -H 'Content-Type: application/json' -H 'Accept: application/json, */*' --data '{}' -b "$cookie" "$url" || echo 000)
            echo "try $try: $code"; head -c 1500 out.txt; echo
            if [ "$code" = 200 ]; then exit 0; fi
            if [ "$code" = 409 ]; then
              n=$(grep -o 'humans_[0-9]*=[0-9]*' out.txt | head -1); [ -n "$n" ] && cookie="$n"
            fi
            if [ "$code" = 429 ]; then sleep 65; continue; fi   # the site looked under a minute ago: wait past the minute
            sleep 20
          done
          echo "::warning::The site didn't answer; its 10-minute job reads the verdict."
```

### tools/piece3-tests/pingduringtick.php

```php
<?php
// tools/piece3-tests/pingduringtick.php — DRAFT. A ping from beforeafter.yml that finds releases_tick holding 'tv_rel_ba'
// isn't dropped: the tick reads again and the pass is decided in the same call; a lock held throughout leaves the flag for
// the next run; a verdict that isn't a judged after look is never decided (nothing publishes unchecked).
// Run: php tools/piece3-tests/pingduringtick.php   (exit 0 = all passed)
declare(strict_types=1);

$src = __DIR__ . '/../../sync-app/lib/BeforeAfter.php';
$dir = sys_get_temp_dir() . '/ba-ping-' . getmypid();
@mkdir($dir);
copy($src, $dir . '/BeforeAfter.php');
$stubs = [
    'Database.php'    => '',
    'Staging.php'     => 'final class Staging { public static function here(): bool { return false; } }',
    'StagingSite.php' => 'final class StagingSite { public static function copyHold($p): string { return ""; } public static function running($p): bool { return false; } }',
    'Switches.php'    => 'final class Switches { public static function all($p): array { return []; } }',
    'AuditClock.php'  => 'final class AuditClock { public static function askGitHub($e, $p): string { return ""; } }',
    'DocsRepo.php'    => 'final class DocsRepo { public static function now($p) { return null; } }',
    'GaugeTasks.php'  => 'final class GaugeTasks { public static function auditOpen(...$a): int { return 1; } }',
    'Releases.php'    => 'final class Releases { public static array $notes = [];
        public static function get($p, int $id): ?array { return ["state" => "staged", "checks_ok" => 1]; }
        public static function noteFromCheck($p, int $id, string $n): void { self::$notes[] = $n; }
        public static function ensure($p): void {} }',
];
foreach ($stubs as $f => $code) file_put_contents($dir . '/' . $f, "<?php\n" . $code . "\n");
require $dir . '/BeforeAfter.php';

$fails = 0;
$ok = function (bool $c, string $what) use (&$fails) { echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fails++; };

$fresh = function (): PDO {
    $pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE site_release_settings (k TEXT PRIMARY KEY, v TEXT)');
    $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba:401', json_encode(['phase' => 'after', 'asked_at' => time() - 1200, 'zip' => 'r401.zip', 'blob' => str_repeat('a', 40), 'hold' => false, 'tries' => 1])]);
    return $pdo;
};
$flag = function (PDO $pdo): string { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ba_again']); return (string) $st->fetchColumn(); };
$verdictJson = fn (string $verdict, string $phase = 'after-done') => json_encode(['release' => '401', 'phase' => $phase, 'verdict' => $verdict, 'run' => 'https://github.com/degraffics/traversence/actions/runs/9001', 'seconds' => 300]);

$decided = [];
BeforeAfter::$decideFn = function (int $id, array $v) use (&$decided) { $decided[] = [$id, $v['verdict']]; return 'Release #' . $id . ': published.'; };
BeforeAfter::$askFn = fn ($e, $p) => '';

// 1. The tick holds the lock and reads before the push; the ping lands meanwhile. The pass is decided in the same tick.
$pdo = $fresh(); $held = false; $pushed = false; $nested = null; $decided = [];
BeforeAfter::$lockFn = function (string $op) use (&$held) { if ($op === 'get') { if ($held) return 0; $held = true; return 1; } $held = false; return 1; };
BeforeAfter::$readFn = function (string $path) use (&$pushed, &$nested, $pdo, $verdictJson) {
    if (!$pushed) { $pushed = true; $nested = BeforeAfter::advance($pdo); return null; }   // read just before the push, then the ping
    return $verdictJson('pass');
};
$lines = BeforeAfter::advance($pdo);
$ok($nested === [], 'the ping during the tick returns at once');
$ok($decided === [[401, 'pass']], 'the tick reads again and decides the pass');
$ok(BeforeAfter::state($pdo, 401) === null, 'release #401 is no longer waiting');
$ok($flag($pdo) === '', 'the flag is cleared');
$ok(in_array('Release #401: published.', $lines, true), 'the tick\'s note has the publish line');

// 2. The lock is held by another run throughout: nothing decided here, the flag stays for that run.
$pdo = $fresh(); $decided = [];
BeforeAfter::$lockFn = fn (string $op) => $op === 'get' ? 0 : 1;
BeforeAfter::$readFn = fn ($p) => $verdictJson('pass');
$ok(BeforeAfter::advance($pdo) === [] && $decided === [], 'a held lock: nothing decided by the ping');
$ok($flag($pdo) === '1', 'a held lock: the flag is left for the holder');
BeforeAfter::$lockFn = fn (string $op) => 1;
BeforeAfter::advance($pdo);
$ok($decided === [[401, 'pass']] && $flag($pdo) === '', 'the next run decides it and clears the flag');

// 3. Never unchecked: a "waiting" verdict, or the before look's file still on main, decides nothing.
foreach ([['waiting', 'after-done'], ['waiting', 'before-done'], ['pass', 'before-done']] as [$vd, $ph]) {
    $pdo = $fresh(); $decided = [];
    BeforeAfter::$readFn = fn ($p) => $verdictJson($vd, $ph);
    BeforeAfter::advance($pdo);
    $ok($decided === [] && BeforeAfter::state($pdo, 401) !== null, "verdict $vd/$ph: not decided, still waiting");
}

// 4. The ping arrives as the holder lets go: its second try takes the lock and decides itself.
$pdo = $fresh(); $decided = []; $tries = 0;
BeforeAfter::$lockFn = function (string $op) use (&$tries) { if ($op !== 'get') return 1; $tries++; return $tries === 1 ? 0 : 1; };
BeforeAfter::$readFn = fn ($p) => $verdictJson('pass');
BeforeAfter::advance($pdo);
$ok($decided === [[401, 'pass']], 'a lock freed between tries: the ping decides it');

array_map('unlink', glob($dir . '/*.php')); @rmdir($dir);
echo $fails === 0 ? "All passed.\n" : "$fails failed.\n";
exit($fails === 0 ? 0 : 1);
```

### releases/inbox release.json (DRAFT: match the release.json schema in use)

```json
{
  "title": "Before-and-after: a pass publishes at once after the ping (a ping during releases_tick is no longer dropped)",
  "asked_by": "Jason, 2026-11-28: \"Push to live should be done immediately, upon pass.\"",
  "files": [
    "sync-app/lib/BeforeAfter.php"
  ],
  "not_in_zip": [
    ".github/workflows/beforeafter.yml (PR to main: fails if the verdict never reached main; pings once GitHub's API shows it)",
    "tools/piece3-tests/pingduringtick.php (PR to main)"
  ],
  "review": false,
  "tests": [
    "php -l sync-app/lib/BeforeAfter.php",
    "php tools/piece3-tests/pingduringtick.php",
    "php tools/piece3-tests/tickverdict.php"
  ],
  "verify": [
    "website/api/releases-pull.php calls BeforeAfter::advance($pdo) on each ping (BeforeAfter::advance's comment says so; confirm before shipping)",
    "site_release_settings key 'ba_again' does not match waiting()'s LIKE 'ba:%'",
    "after release: one after pass on staging publishes within a minute of the verdict commit (beforeafter.yml run log: 'The verdict reads on main.' then 'try 1: 200')",
    "zip check: the zip holds only sync-app/lib/BeforeAfter.php, PHP 8.0 syntax (no readonly, enum, first-class callables)"
  ],
  "draft": true
}
```