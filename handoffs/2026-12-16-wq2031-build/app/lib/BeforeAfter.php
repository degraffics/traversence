<?php
// app/lib/BeforeAfter.php — the release check (before and after), the site's side: the release's own regression check, not the
// advocates' look (ticket #1123; decisions/0180's note of 2026-11-28; the advocates' audit runs on its own schedule) (decisions/0179 rule 2 and its notes "How the
// Team's capacity grows" §4 and "Piece 3's decisions"; handoffs/piece3-check.md §3, P3-2). A release from git, while the
// switch before_after is on, waits before it goes on staging: GitHub's run (.github/workflows/beforeafter.yml) looks at
// staging as it is (DB1: never live), then the release is staged as before, then the run looks again and writes its
// verdict to site-audit/results/beforeafter/<N>.json on main. Releases::checkedByAdvocates() adds it to the release's
// checks: a pass goes on to publish (or holds for the batch), a block withdraws it and puts the failure in the Work queue
// (DB2), an incomplete look is asked again (3 looks in all), then stays on staging with a ticket for the IT Manager (ruling 1, 2026-11-28). The minutes a day the runs may use (DB4) are counted here; once spent,
// a release holds for the batch. Run by releases_tick (advance()): every minute while a release is in flight, every 10
// when none is (tickPace(); Jason, 2026-12-03: "10 minutes is to long for things already approved"). Never on staging.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class BeforeAfter
{
    public const SWITCH = 'before_after';
    public const LATE_MINUTES = 60;        // no answer in an hour: asked again once
    public const GIVE_UP_MINUTES = 120;    // still nothing: a ticket in the Work queue for a person
    public const NOTE_MINUTES = 30;        // no verdict file yet: said once on the release's card (the run takes 15 to 25 minutes)
    public const INCOMPLETE_LOOKS = 3;     // an incomplete look (the test accounts couldn't sign in) is asked again, this many looks in all (ruling 1, 2026-11-28)
    // the release check, recorded as that (ticket #1123; decisions/0180's note of 2026-11-28: the advocates are an independent
    // audit, not a release gate). ITEM_WAS: its name on releases checked before 2026-12-11, still read (isItem)
    public const ITEM = 'Release check (before and after)';
    public const ITEM_WAS = 'Before and after (advocates)';
    public const REUSE_HOURS = 20;         // the resend fast path: a before look this old or newer is reused (its artifact is kept one day)
    // the look's own run on GitHub, read back (Jason's FRD §2B, 2026-12-02: "release status transitions reflect actual
    // execution, not stale or delayed polling"): the one re-ask comes as soon as the run shows it won't answer, not after LATE_MINUTES
    public const NOSTART_MINUTES = 3;      // asked, and no run has started on GitHub: the dispatch is asked for again (10 until 2026-12-03)
    public const LOST_MINUTES = 5;         // its run finished and no verdict reached main this long after: asked for again
    public const WORKFLOW = 'beforeafter.yml';

    /** Tests replace these: fn(string $event, array $payload): string ('' = asked), and fn(string $path): ?string. */
    public static $askFn = null;
    public static $readFn = null;
    /** Test seam: stands in for Releases::checkedByAdvocates (tools/piece3-tests/tickverdict.php); null in use. */
    public static $decideFn = null;
    /** Test seam: fn(int $id, string $phase, int $since): array|null|false, in place of GitHub's list of runs (run()). */
    public static $runsFn = null;

    /** Is this a release's check item for the release check, under its name now or the one it had? */
    public static function isItem($name): bool { return $name === self::ITEM || $name === self::ITEM_WAS; }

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
        $payload = ['release' => (string) $id, 'phase' => $phase, 'zip' => (string) ($d['zip'] ?? ''), 'blob' => (string) ($d['blob'] ?? '')] + self::signinSettings();
        if ($phase === 'after' && (int) ($d['reuse'] ?? 0) > 0) $payload['reuse'] = (string) (int) $d['reuse'];   // the resend fast path (#1123): the withdrawn release's before looks
        if (self::$askFn) return (string) (self::$askFn)('before-after', $payload);
        require_once __DIR__ . '/AuditClock.php';
        return AuditClock::askGitHub('before-after', $payload);
    }

    /** How the look's sign-ins treat a connection staging drops (#284): Thresholds ba_signin_tries and ba_signin_wait_s, sent
     *  with the dispatch (the workflow hands them to check-kit.mjs). Unreadable: none sent, and check-kit uses the same defaults. */
    private static function signinSettings(): array
    {
        try {
            require_once __DIR__ . '/Thresholds.php'; $pdo = Database::connection();
            return ['signin_tries' => (string) max(1, (int) Thresholds::get($pdo, 'ba_signin_tries')), 'signin_wait_s' => (string) max(0, (int) Thresholds::get($pdo, 'ba_signin_wait_s'))];
        } catch (Throwable $x) { return []; }
    }

    /** Before looks in all for a release whose before look missed a test account's sign-in (#284; Thresholds ba_before_looks). */
    public static function beforeLooks(PDO $pdo): int
    {
        try { require_once __DIR__ . '/Thresholds.php'; return max(1, (int) Thresholds::get($pdo, 'ba_before_looks')); } catch (Throwable $x) { return 1; }
    }

    /**
     * The look's run on GitHub, the newest one started since it was asked for: ['status' => queued|in_progress|completed,
     * 'conclusion' => …, 'url', 'started' => unix, 'ended' => unix]. null: no such run yet. false: GitHub couldn't be read
     * (no key, no answer), or the run can't be told apart from another release's (runFrom), so nothing is decided from it.
     * $alone: this is the only release waiting for a look in this phase.
     */
    public static function run(int $id, string $phase, int $since, bool $alone = true)
    {
        if (self::$runsFn) return (self::$runsFn)($id, $phase, $since, $alone);
        Database::readEnv(); $tok = trim((string) (getenv('GITHUB_DOCS_TOKEN') ?: '')); if ($tok === '' || !function_exists('curl_init')) return false;
        $url = 'https://api.github.com/repos/degraffics/traversence/actions/workflows/' . self::WORKFLOW . '/runs?per_page=30&created=' . rawurlencode('>=' . gmdate('Y-m-d\TH:i:s\Z', max(0, $since - 120)));
        require_once __DIR__ . '/StagingGate.php'; if (StagingGate::hold($url, 'GitHub runs GET') !== null) return false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['User-Agent: traversence-admin', 'Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'Authorization: Bearer ' . $tok]]);
        $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || !is_string($res)) return false;
        return self::runFrom((array) (json_decode($res, true)['workflow_runs'] ?? []), $id, $phase, $since, $alone);
    }

    /**
     * The newest run for this release and phase in GitHub's list, as run() gives it (null: none). A run asked for through
     * workflow_dispatch carries its name ("before-after #<N> <phase>"); one asked for through repository_dispatch, as the site
     * asks, is named after the event only ("before-after": GitHub doesn't apply run-name to it; 2026-12-03, #388's before look
     * ran 23 minutes unseen and was asked for twice). Such a run counts when it was created no earlier than 2 minutes before
     * the look was asked for and this is the only release waiting in this phase; with several waiting it can't be told whose
     * it is, so the answer is false (undecided: the late rule stays the fallback).
     * @return array|null|false
     */
    public static function runFrom(array $runs, int $id, string $phase, int $since = 0, bool $alone = true)
    {
        $best = null; $unsure = false;
        foreach ($runs as $r) {
            if (!is_array($r)) continue;
            $title = trim((string) ($r['display_title'] ?? ''));
            if ($title !== 'before-after #' . $id . ' ' . $phase) {
                if ($title !== 'before-after' || ($r['event'] ?? 'repository_dispatch') !== 'repository_dispatch') continue;
                if ((int) strtotime((string) ($r['created_at'] ?? $r['run_started_at'] ?? '')) < $since - 120) continue;
                if (!$alone) { $unsure = true; continue; }
            }
            $at = (int) strtotime((string) ($r['run_started_at'] ?? $r['created_at'] ?? ''));
            if ($best && $best['started'] >= $at) continue;
            $url = (string) ($r['html_url'] ?? '');
            $best = ['status' => in_array($r['status'] ?? '', ['queued', 'in_progress', 'completed'], true) ? (string) $r['status'] : 'queued', 'conclusion' => (string) ($r['conclusion'] ?? ''),
                'url' => preg_match('#^https://github\.com/degraffics/traversence/actions/runs/\d+$#', $url) ? $url : '', 'started' => $at,
                'ended' => ($r['status'] ?? '') === 'completed' ? (int) strtotime((string) ($r['updated_at'] ?? '')) : 0];
        }
        return $best ?? ($unsure ? false : null);
    }

    /** The run's state in words, for the card ('' when unknown). */
    public static function runWords(?array $run): string
    {
        if (!$run) return '';
        $t = fn ($u) => gmdate('H:i', $u) . ' UTC';
        if ($run['status'] === 'completed') return 'its run finished at ' . $t($run['ended'] ?: time()) . ($run['conclusion'] !== '' && $run['conclusion'] !== 'success' ? ' (' . $run['conclusion'] . ')' : '');
        return $run['status'] === 'in_progress' ? 'its run is going, since ' . $t($run['started']) : 'its run is queued on GitHub';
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
                'far' => self::farLines((array) ($v['far'] ?? [])),
                // the before-and-after screens at 1280 and 390 (queue move 25, part d; ba-screens.mjs): the card and the ticket show them
                'screens' => self::screensOf((array) ($v['screens'] ?? []), $id),
                // the test accounts that couldn't sign in in either pass of a before look, with what each said (#284): the before
                // look is asked again before the release goes on staging
                'signins_failed' => self::failedOf($v['signins_failed'] ?? []),
                // A7 (#1014 move 6005): the visitor-facing views (public, member, business; never /admin) whose after look changed,
                // "who page size" each; null when the verdict doesn't say (an older beforeafter.mjs): unknown, so an agent's release holds
                // what the check found that the release's changed lines don't cause (#1123): one Work-queue ticket each, never a block
                'audit' => self::auditOf($v['audit'] ?? []),
                // the resend fast path's line (#1123): which release's before look it reused and whether what withdrew it is resolved
                'fast' => is_array($v['fast'] ?? null) && preg_match('/^\d{1,7}$/', (string) ($v['fast']['reused'] ?? '')) ? mb_substr(trim((string) ($v['fast']['line'] ?? '')), 0, 380) : '',
                'visitor' => is_array($v['visitor_changed'] ?? null) ? array_values(array_map(fn ($x) => mb_substr((string) $x, 0, 200), array_slice($v['visitor_changed'], 0, 20))) : null];
    }

    /** A before look's failed sign-ins as the verdict file gives them ({account: what it said}), kept to accounts' keys. */
    private static function failedOf($f): array
    {
        $out = [];
        foreach (is_array($f) ? $f : [] as $who => $said) if (is_string($who) && preg_match('/^[a-z0-9-]{1,40}$/', $who)) $out[$who] = mb_substr(preg_replace('/\s+/', ' ', (string) $said), 0, 160);
        return array_slice($out, 0, 20, true);
    }

    /** The verdict's audit list, field by field: findings the release didn't cause, one per page and finding (who and width left out). */
    private static function auditOf($list): array
    {
        $out = [];
        foreach (array_slice(is_array($list) ? $list : [], 0, 50) as $x) {
            if (!is_array($x)) continue;
            $page = (string) ($x['page'] ?? ''); $what = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($x['what'] ?? ''))), 0, 240);
            if ($what === '' || !preg_match('#^/[A-Za-z0-9/._?=&%-]{0,200}$#', $page)) continue;
            $k = substr(sha1($page . '|' . preg_replace('/\b\d+\b/', '#', $what)), 0, 16);
            if (isset($out[$k])) continue;
            $out[$k] = ['page' => $page, 'what' => $what, 'rule' => preg_replace('/[^a-z]/', '', (string) ($x['rule'] ?? '')), 'cause' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($x['cause'] ?? ''))), 0, 300),
                'owner' => in_array($x['owner'] ?? '', ['it-manager', 'editorial-director'], true) ? (string) $x['owner'] : 'it-manager'];
            if (count($out) === 10) break;
        }
        return $out;
    }

    /**
     * What the release check found that the release didn't cause (older, or caused elsewhere; Jason, 2026-11-28: "The found issue
     * should be passed to the audit and the specific issue should be addressed in a subsequent work queue fix"): one Work-queue
     * ticket each in its owner's lane, the same finding on the same page never twice (its key), and a line on the release's
     * record. Never a block. Returns the line ('' when there's nothing).
     */
    public static function auditTickets(PDO $pdo, int $id, array $audit): string
    {
        if (!$audit) return '';
        require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/Releases.php';
        $ids = [];
        foreach ($audit as $k => $x) {
            try {
                $t = GaugeTasks::auditOpen($pdo, 'ba-audit:' . $k, mb_substr($x['page'] . ': ' . $x['what'], 0, 200),
                    'Found by the release check on release #' . $id . ', which didn\'t cause it' . ($x['cause'] !== '' ? ' (' . $x['cause'] . ')' : '') . ', so it never blocked that release. Fix it at its cause in its own release. The findings: https://github.com/degraffics/traversence/blob/main/site-audit/results/beforeafter/audit.json', 2, 'system · release check');
                $lane = $x['owner']; try { require_once __DIR__ . '/TeamRoster.php'; $lane = TeamRoster::RETIRED_LANES[$lane] ?? $lane; } catch (Throwable $e) {}
                try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = ? WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$lane, $t]); } catch (Throwable $e) {}
                $ids[] = '#' . $t;
            } catch (Throwable $e) { error_log('release #' . $id . ', the release check\'s audit ticket: ' . $e->getMessage()); }
        }
        if (!$ids) return '';
        $line = 'The release check passed ' . count($audit) . ' finding' . (count($audit) === 1 ? '' : 's') . ' to the audit, not a block: this release\'s changed lines didn\'t cause ' . (count($audit) === 1 ? 'it' : 'them') . ' (' . mb_substr(reset($audit)['page'] . ': ' . reset($audit)['what'], 0, 160) . '). Work-queue task ' . implode(', ', array_unique($ids)) . '.';
        Releases::noteFromCheck($pdo, $id, $line);
        return $line;
    }

    /**
     * The resend fast path (ticket #1123; Jason, 2026-12-11: "should the recheck not just confirm the specific issue has been
     * resolved and if so expedite the release?"): the withdrawn release this one replaces whose before look can be reused, or 0.
     * It replaces it when its release.json's "replaces" names it, or both carry the same Work ticket. Reused only when: the
     * release check withdrew that one (its item failed, its verdict on main is a block); its before look is REUSE_HOURS old
     * or newer; this release changes no file that one didn't; and staging hasn't changed since (no other release staged or
     * published, no fresh copy of staging, since that one went on staging).
     */
    public static function reusable(PDO $pdo, int $id, array $replaces): int
    {
        try {
            require_once __DIR__ . '/Releases.php';
            $r = Releases::get($pdo, $id); if (!$r || !is_array($r['files'] ?? null) || !$r['files']) return 0;
            $set = function (int $rid) use ($pdo): string { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $rid]); return (string) $st->fetchColumn(); };
            $tk = $set($id); $names = array_map(fn ($n) => ltrim(trim((string) $n), '#'), $replaces);
            $st = $pdo->prepare("SELECT id FROM site_releases WHERE id < ? AND state = 'withdrawn' AND staged_at IS NOT NULL AND staged_at >= UTC_TIMESTAMP() - INTERVAL " . self::REUSE_HOURS . " HOUR ORDER BY id DESC LIMIT 5"); $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $o = Releases::get($pdo, (int) $oid); if (!$o) continue;
                $zip = (string) ($o['zip_name'] ?? '');
                $named = in_array((string) $oid, $names, true) || ($zip !== '' && (in_array($zip, $names, true) || in_array(preg_replace('/\.zip$/', '', $zip), $names, true)));
                if (!$named && !($tk !== '' && $tk !== '0' && $set((int) $oid) === $tk)) continue;
                foreach ((array) ($o['log'] ?? []) as $l) if (str_starts_with((string) ($l['msg'] ?? ''), 'Resend fast path')) return 0;   // it had no before look of its own to reuse
                $failed = false; foreach ((array) ($o['checks']['items'] ?? []) as $i) if (self::isItem($i[0] ?? '') && ($i[1] ?? null) === false) $failed = true;
                if (!$failed) return 0;   // withdrawn for something else: a full check
                if (array_diff(array_keys($r['files']), array_keys((array) ($o['files'] ?? [])))) return 0;   // it changes a file that one didn't: its pages may differ
                $q = $pdo->prepare('SELECT COUNT(*) FROM site_releases WHERE id NOT IN (?, ?) AND (staged_at >= ? OR live_at >= ?)'); $q->execute([$id, (int) $oid, $o['staged_at'], $o['staged_at']]);
                if ((int) $q->fetchColumn() > 0) return 0;   // another release went on staging or live since
                require_once __DIR__ . '/StagingSite.php';
                if (StagingSite::running($pdo) || self::closed($pdo) !== '') return 0;
                $last = StagingSite::get($pdo, 'last');
                if ($last && !empty($last['at']) && strtotime((string) $last['at']) >= strtotime((string) $o['staged_at'] . ' UTC')) return 0;   // a fresh copy since
                $v = self::verdict((int) $oid);
                if (!$v || $v['phase'] !== 'after-done' || $v['verdict'] !== 'block') return 0;
                return (int) $oid;
            }
        } catch (Throwable $e) { error_log('release #' . $id . ', the resend fast path: ' . $e->getMessage()); }
        return 0;
    }

    private static function screensFile(int $id): string { return __DIR__ . '/../storage/ba-screens/' . $id . '.json'; }

    /** Keep a release's screens list (paths only) where its card and its ticket read it. */
    public static function keepScreens(int $id, array $screens): void
    {
        $f = self::screensFile($id); if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
        @file_put_contents($f, json_encode(self::screensOf($screens, $id), JSON_UNESCAPED_SLASHES));
    }

    /** A release's kept screens: [] when its look wrote none. */
    public static function screens(int $id): array
    {
        $f = self::screensFile($id); $v = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($v) ? self::screensOf($v, $id) : [];
    }

    /**
     * One kept screen's bytes (#189, part d): from the release's own list (never a path from the request), read once from
     * GitHub (DocsRepo) and kept beside the list. $i: its row, $w: before or after. Null when it isn't there.
     */
    public static function screen(int $id, int $i, string $w): ?string
    {
        $row = self::screens($id)[$i] ?? null;
        if (!is_array($row) || !in_array($w, ['before', 'after'], true) || (string) ($row[$w] ?? '') === '') return null;
        $path = (string) $row[$w]; $f = dirname(self::screensFile($id)) . '/' . $id . '-' . basename($path);
        if (is_file($f) && filesize($f) > 0) return (string) file_get_contents($f);
        require_once __DIR__ . '/DocsRepo.php'; $raw = DocsRepo::now($path);
        if ($raw === null || strncmp($raw, "\xFF\xD8\xFF", 3) !== 0) return null;   // a JPEG, or nothing
        @file_put_contents($f, $raw);
        return $raw;
    }

    /** The verdict's screens, each {page, size 1280|390, who, before, after} with paths only under its release's own folder. */
    public static function screensOf(array $list, int $id): array
    {
        $out = []; $ok = fn ($p) => is_string($p) && preg_match('#^site-audit/results/beforeafter/screens/' . $id . '/[a-z0-9-]{1,80}-(1280|390)-(before|after)\.jpg$#', $p) ? $p : '';
        foreach (array_slice($list, 0, 12) as $x) {
            if (!is_array($x) || !in_array((int) ($x['size'] ?? 0), [1280, 390], true)) continue;
            $b = $ok($x['before'] ?? ''); $a = $ok($x['after'] ?? ''); if ($b === '' && $a === '') continue;
            $out[] = ['page' => mb_substr((string) ($x['page'] ?? ''), 0, 200), 'size' => (int) $x['size'], 'who' => mb_substr((string) ($x['who'] ?? ''), 0, 40), 'before' => $b, 'after' => $a];
        }
        return $out;
    }

    // ---- the steps ---------------------------------------------------------------------------------------------------------

    /**
     * A release just taken from git: while the check is on, it waits for its before look instead of going on staging. Returns
     * the line for the run, or '' when the check isn't on (the release then goes on as it always has). $hold: its release.json
     * sends it for review.
     */
    public static function begin(PDO $pdo, int $id, string $zip, string $blob, bool $hold, array $replaces = []): string
    {
        if (!self::on($pdo) || !preg_match('/^[0-9a-f]{40}$/', $blob)) return '';
        // the resend fast path (#1123): no new before look. It goes on staging at the next step (within a minute), then the
        // check rechecks the rule that withdrew the one it replaces and the pages its changed files reach
        if (($reuse = self::reusable($pdo, $id, $replaces)) > 0) {
            self::put($pdo, $id, ['phase' => 'before', 'asked_at' => time(), 'zip' => mb_substr($zip, 0, 120), 'blob' => $blob, 'hold' => $hold, 'tries' => 1, 'reuse' => $reuse]);
            require_once __DIR__ . '/Releases.php';
            Releases::noteFromCheck($pdo, $id, 'Resend fast path: it replaces release #' . $reuse . ', which the release check withdrew, and staging hasn\'t changed since, so that release\'s before look is reused. No new before look: it goes on staging now, and the check rechecks the rule that withdrew #' . $reuse . ' and the pages its changed files reach.');
            return 'Release #' . $id . ': resend fast path (release #' . $reuse . '\'s before look reused).';
        }
        $d = ['phase' => 'before', 'asked_at' => time(), 'zip' => mb_substr($zip, 0, 120), 'blob' => $blob, 'hold' => $hold, 'tries' => 1];
        // staging closed (a fresh copy going in, or one stopped part way: every page answers 503): a look now would be of
        // nothing, so it isn't asked until staging opens; the 10-minute step asks then (2026-11-26)
        if (($closed = self::closed($pdo)) === '') $closed = self::minutesHold($pdo);   // closed, or the day's minutes spent: asked later by the 10-minute step
        $why = $closed !== '' ? $closed : self::ask($id, 'before', $d);
        if ($why !== '') { $d['asked_at'] = 0; $d['ask_error'] = $why; }
        self::put($pdo, $id, $d);
        require_once __DIR__ . '/Releases.php';
        Releases::noteFromCheck($pdo, $id, $closed !== '' ? 'Waiting for its before look: ' . $closed . '.' : ($why === '' ? 'Waiting for its before look: the release check looks at staging as it is, then it goes on staging (before and after).' : 'Waiting for its before look, but GitHub wasn\'t asked yet (' . $why . '); the site asks again within a minute.'));
        return 'Release #' . $id . ': waiting for its before look (the release check).';
    }

    /** releases_tick's step (every minute while a release is in flight): each waiting release moves on when its look is back. Lines for the run's note. */
    public static function advance(PDO $pdo): array
    {
        if (self::staging()) return [];
        require_once __DIR__ . '/Releases.php';
        // one at a time (releases_tick and the ping from beforeafter.yml, 2026-11-27), so a release is never put on staging twice
        $got = 1; try { $got = (int) $pdo->query("SELECT GET_LOCK('tv_rel_ba', 0)")->fetchColumn(); } catch (Throwable $x) { $got = 1; }
        if ($got !== 1) return [self::lockLine($pdo)];   // never silent (the CEO, 2026-12-04, #426): who holds it and for how long
        $out = []; $held = 0;
        try {
            foreach (self::waiting($pdo) as $id => $d) {
                // the release pipeline paused (Releases::held): nothing moves on to staging or live but the release that resumes it
                if (Releases::held($pdo, Releases::get($pdo, (int) $id)) !== '') { $held++; continue; }
                try { $l = self::step($pdo, $id, $d); if ($l !== '') $out[] = $l; }
                catch (Throwable $e) { $out[] = 'Release #' . $id . ' (before-and-after): ' . $e->getMessage(); }
            }
            try { foreach (self::retake($pdo) as $l) $out[] = $l; } catch (Throwable $e) { $out[] = 'before-and-after (retake): ' . $e->getMessage(); }
        } finally { try { $pdo->query("SELECT RELEASE_LOCK('tv_rel_ba')"); } catch (Throwable $x) {} }
        if ($held) $out[] = $held . ' release' . ($held === 1 ? '' : 's') . ' waiting for the before-and-after check stay' . ($held === 1 ? 's' : '') . ' where ' . ($held === 1 ? 'it is' : 'they are') . ': the release pipeline is paused.';
        return $out;
    }

    /** The line when another connection holds the check's lock: its connection id and how long it has run (processlist). */
    public static function lockLine(PDO $pdo): string
    {
        $who = 0; $secs = null; $what = '';
        try { $who = (int) $pdo->query("SELECT IS_USED_LOCK('tv_rel_ba')")->fetchColumn(); } catch (Throwable $x) {}
        if ($who > 0) { try { $st = $pdo->prepare('SELECT TIME, COALESCE(STATE, \'\'), COALESCE(LEFT(INFO, 80), \'\') FROM information_schema.PROCESSLIST WHERE ID = ?'); $st->execute([$who]); $row = $st->fetch(PDO::FETCH_NUM); if ($row) { $secs = (int) $row[0]; $what = trim($row[1] . ' ' . $row[2]); } } catch (Throwable $x) {} }
        return 'The before-and-after check\'s lock (tv_rel_ba) is held by another connection' . ($who > 0 ? ' (#' . $who . ($secs !== null ? ', running ' . $secs . ' s' : '') . ($what !== '' ? ': ' . mb_substr($what, 0, 80) : '') . ')' : '') . ': nothing was decided this run.';
    }

    /**
     * A release the check couldn't judge in its last look stays on staging with its record here cleared, so a later look (asked
     * again by a person or the system; its verdict is on main) was never taken: #410 sat staged for hours after its re-run passed
     * (2026-12-04, the Release & QA Lead's diagnosis, Jason's order: a passing verdict publishes by itself). Each run, a staged release
     * whose release-check item still reads "couldn't be judged" looks at its verdict again: an after verdict, pass or
     * block, from a run that item doesn't name, is decided as any verdict is. Lines for the run.
     */
    public static function retake(PDO $pdo): array
    {
        $out = []; $waiting = self::waiting($pdo);
        foreach (Releases::all($pdo, 30) as $r) {
            if (($r['state'] ?? '') !== 'staged') continue;
            $item = null; foreach ((array) ($r['checks']['items'] ?? []) as $i) if (self::isItem($i[0] ?? '')) $item = $i;
            $id = (int) $r['id'];
            // also one with no item at all and nothing waiting for it: its waiting entry went without its verdict being decided
            // (#426, 2026-12-04: passed at 03:08 on main, still staged, no item), so no step would ever read it again
            if ($item === null ? (isset($waiting[$id]) || !self::on($pdo)) : $item[1] !== null) continue;
            if (Releases::held($pdo, $r) !== '') continue;   // the pipeline paused: nothing moves, as for the waiting releases (CTO review, fix 2)
            $v = self::verdict($id);
            if (!$v || $v['phase'] !== 'after-done' || !in_array($v['verdict'], ['pass', 'block'], true) || $v['run'] === '' || str_contains((string) ($item[2] ?? ''), $v['run'])) continue;
            // a verdict is taken once, even if deciding it throws before the release is saved (CTO review, fix 1): its run is kept first
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ba-retake:' . $id]);
            if ((string) $st->fetchColumn() === $v['run']) continue;
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba-retake:' . $id, $v['run']]);
            $line = self::$decideFn ? (string) (self::$decideFn)($id, $v) : Releases::checkedByAdvocates($pdo, $id, $v, false);
            foreach ($v['far'] as $n) Releases::noteFromCheck($pdo, $id, $n);
            self::auditTickets($pdo, $id, $v['audit']);
            $out[] = 'Release #' . $id . ' (a later look took its verdict): ' . $line;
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
    public const PACE_KEY = 'tick_pace';
    public const LOOK_MINUTES = 10;   // help plan G27: how often the live cron line is read again while its remembered pace says it's right

    /**
     * Is a release moving on by itself, so the next step is the site's and not a person's: waiting for a look, approved and
     * waiting to go on staging, scheduled to publish within 10 minutes, passed and waiting to publish while the pipeline is paused, live and stepping on to
     * members and everyone, or live with its 3-way sync waiting to be byte-checked (ReleaseWatch, #200). A release on staging waiting for a person (Publish) isn't: no step of the job moves it.
     */
    public static function inFlight(PDO $pdo): bool
    {
        if (self::waiting($pdo)) return true;
        try {
            return (int) $pdo->query("SELECT (SELECT COUNT(*) FROM site_releases WHERE state = 'approved' OR (state = 'scheduled' AND schedule_at <= UTC_TIMESTAMP() + INTERVAL 10 MINUTE) OR (state = 'live' AND step < 3 AND paused = 0))
                + (SELECT COUNT(*) FROM site_release_settings WHERE k LIKE 'autopub:%')
                + (SELECT COUNT(*) FROM site_releases r JOIN site_release_settings s ON s.k = CONCAT('sw:', r.id) WHERE r.state = 'live' AND r.live_at > NOW() - INTERVAL 2 DAY
                   AND s.v REGEXP '\"state\":\"(asked|covered|mismatch)\"' AND s.v NOT LIKE '%\"late\":1%')")->fetchColumn() > 0;   // a sync the release watch waits to byte-check (#200)
        } catch (Throwable $x) { return false; }
    }

    /**
     * releases_tick's own cron line: every minute while a release is in flight, every 10 minutes when none is (Jason,
     * 2026-12-03: "10 minutes is to long for things already approved"; it replaced tickLine's one-time move to every 10 minutes of 2026-11-27).
     * cPanel is read and changed only when the pace wanted differs from the one this last set (kept under PACE_KEY), so
     * not every minute. Waits, saying nothing, while cPanel isn't connected. Returns the line for the run's note ('' for none).
     */
    public static function tickPace(PDO $pdo): string
    {
        if (self::staging()) return '';
        require_once __DIR__ . '/Releases.php'; Releases::ensure($pdo);
        $want = self::inFlight($pdo) ? 'minute' : '10min';
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([self::PACE_KEY]);
        $had = json_decode((string) $st->fetchColumn(), true);
        // help plan G27: the pace this last set is no proof of the live line (live read 2026-12-10: releases_tick at */21 while tick_pace said
        // it had set it), so the line itself is looked at again: at most every LOOK_MINUTES while a release is in flight, hourly otherwise
        $looked = is_array($had) ? (int) strtotime((string) ($had['looked'] ?? ($had['at'] ?? ''))) : 0;
        if (is_array($had) && ($had['preset'] ?? '') === $want && time() - $looked < ($want === 'minute' ? self::LOOK_MINUTES : 60) * 60) return '';
        require_once __DIR__ . '/Scheduler.php';
        if (!self::$linesFn && !CPanel::ready()) return '';
        $line = Scheduler::lineFor(self::$linesFn ? (self::$linesFn)() : Scheduler::cronLines(), 'releases_tick');
        if (!$line) return '';   // not set up in cPanel: Scheduler::sync() adds it, at 10 minutes
        $was = Scheduler::presetOf($line); $msg = '';
        if ($was !== $want) {
            self::$changeFn ? (self::$changeFn)('releases_tick', $want) : Scheduler::change('releases_tick', $want);
            $msg = 'releases_tick: now ' . ($want === 'minute' ? 'every minute (a release is in flight)' : 'every 10 minutes (no release in flight)') . '.';
        }
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::PACE_KEY, json_encode(['preset' => $want, 'at' => $was !== $want || !is_array($had) ? gmdate('c') : (string) ($had['at'] ?? gmdate('c')), 'looked' => gmdate('c'), 'was' => $was !== '' ? $was : trim($line['minute'] . ' ' . $line['hour'])])]);
        return $msg;
    }

    /** The one-time move to every 10 minutes it was (2026-11-27), now tickPace's: kept so callers of the old name still work. */
    public static function tickLine(PDO $pdo): string { return self::tickPace($pdo); }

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
            if ($why === '' && $d['phase'] === 'before' && !empty($d['ask_error'])) Releases::noteFromCheck($pdo, $id, 'Waiting for its before look: asked for now (the release check looks at staging as it is, then it goes on staging).');
            if ($why === '') { $d['asked_at'] = time(); unset($d['ask_error']); } else $d['ask_error'] = $why;
            self::put($pdo, $id, $d);
            return $why === '' ? 'Release #' . $id . ': asked for its ' . $d['phase'] . ' look.' : 'Release #' . $id . ': GitHub still not asked (' . $why . ').';
        }
        $v = self::verdict($id);
        if ($v && !empty($v['screens'])) self::keepScreens($id, $v['screens']);   // its before-and-after screens, for its card and its ticket (#189, part d)
        // a before look in which a test account couldn't sign in in either pass (#284: #469's ops-staff, a connection staging
        // refused): the release isn't on staging yet, so the before look is asked again, ba_before_looks in all, each known by
        // its run (the last look's verdict, still on main, isn't read as the new one). Its after look could never be compared
        // for that account otherwise: the after look is the only one asked again (INCOMPLETE_LOOKS). Then it goes on as today
        $seenB = (array) ($d['before_runs'] ?? []);
        $staleB = $d['phase'] === 'before' && $v && $v['phase'] === 'before-done' && $v['run'] !== '' && in_array($v['run'], $seenB, true);
        if ($d['phase'] === 'before' && $v && $v['phase'] === 'before-done' && !$staleB && $v['signins_failed'] && $v['run'] !== '' && count($seenB) + 1 < self::beforeLooks($pdo) && self::minutesHold($pdo) === '') {
            self::spend($pdo, $v['seconds']);   // this look's minutes, counted now: the next one's are counted when it's in
            $seenB[] = $v['run']; $d['before_runs'] = $seenB; $d['tries'] = 1; unset($d['noted_missing'], $d['ticket'], $d['run_state'], $d['run_url']);
            $why = self::ask($id, 'before', $d); $d['asked_at'] = $why === '' ? time() : 0; if ($why !== '') $d['ask_error'] = $why; else unset($d['ask_error']);
            self::put($pdo, $id, $d);
            $who = implode(', ', array_map(fn ($w, $s) => $w . ' (' . $s . ')', array_keys($v['signins_failed']), $v['signins_failed']));
            Releases::noteFromCheck($pdo, $id, 'Its before look couldn\'t sign in as ' . mb_substr($who, 0, 300) . ': before look ' . count($seenB) . ' of ' . self::beforeLooks($pdo) . '. Asked for it again; it goes on staging once a before look is in.');
            return 'Release #' . $id . ': its before look missed a sign-in (' . implode(', ', array_keys($v['signins_failed'])) . '); asked for its before look again' . ($why !== '' ? ' (' . $why . ')' : '') . '.';
        }
        $fast = $d['phase'] === 'before' && (int) ($d['reuse'] ?? 0) > 0;   // the resend fast path (#1123): no before look of its own to wait for
        if ($fast || ($d['phase'] === 'before' && $v && $v['phase'] === 'before-done' && !$staleB)) {
            if (!$fast && empty($d['counted_before'])) { self::spend($pdo, $v['seconds']); $d['counted_before'] = 1; self::put($pdo, $id, $d); }   // once, though staging may not take it this run
            // already on staging (put there some other way): nothing to approve again, straight to its after look (#304's
            // "its plan needs a look: Its plan was approved already", 2026-11-26)
            $line = $r['state'] === 'staged' ? 'Release #' . $id . ': on staging already.' : Releases::straightOn($pdo, $id, 0);
            $r = (array) Releases::get($pdo, $id);
            if (($r['state'] ?? '') !== 'staged') return $line . ' (its before look is in; it goes on staging when it can)';
            if (!$r['checks_ok']) { $w = Releases::selfWithdraw($pdo, $r); self::put($pdo, $id, null); return $line . ($w !== '' ? ' ' . $w : ''); }   // its waiting cleared only once that's done
            $d['phase'] = 'after'; $d['asked_at'] = time(); $d['tries'] = 1; $d['before_seconds'] = $fast ? 0.0 : $v['seconds']; unset($d['noted_missing']);   // the after verdict counts the before looks again
            $why = ($mh = self::minutesHold($pdo)) !== '' ? $mh : self::ask($id, 'after', $d); if ($why !== '') { $d['asked_at'] = 0; $d['ask_error'] = $why; }
            self::put($pdo, $id, $d);
            Releases::noteFromCheck($pdo, $id, $mh !== '' ? 'On staging and its checks passed. Waiting for its after look: ' . $mh . '. It stays unpublished until then.' : ($fast ? 'On staging and its checks passed; the release check rechecks it now (resend fast path: release #' . (int) $d['reuse'] . '\'s before look reused, no new one).' : 'On staging and its checks passed; the release check looks again now (before and after).'));
            return 'Release #' . $id . ': on staging; its ' . ($fast ? 'recheck (resend fast path)' : 'after look') . ' asked for.';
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
            if ($v['fast'] !== '') Releases::noteFromCheck($pdo, $id, $v['fast']);   // the resend fast path's own line (#1123)
            if (($al = self::auditTickets($pdo, $id, $v['audit'])) !== '') $line .= ' ' . $al;   // what it didn't cause: the audit's tickets (#1123)
            return $line;
        }
        // late: asked again once, then a person is told in the Work queue
        $mins = (time() - (int) $d['asked_at']) / 60;
        // what its run on GitHub is doing (FRD §2B): kept for the card, and the one re-ask made at once when the run shows it
        // won't answer: none started NOSTART_MINUTES after asking (a dispatch GitHub dropped), or finished LOST_MINUTES ago with
        // no verdict on main (a verdict that didn't reach main). LATE_MINUTES stays the fallback when GitHub can't be read.
        $alone = count(array_filter(self::waiting($pdo), fn ($w) => ($w['phase'] ?? '') === $d['phase'] && (int) ($w['asked_at'] ?? 0) > 0)) <= 1;
        $run = self::run($id, (string) $d['phase'], (int) $d['asked_at'], $alone);
        if ($run !== false) {
            $was = (string) ($d['run_state'] ?? ''); $d['run_state'] = $run ? $run['status'] . ($run['status'] === 'completed' ? ':' . $run['conclusion'] : '') : 'none';
            $d['run_url'] = $run ? $run['url'] : ''; $d['run_started'] = $run ? $run['started'] : 0; $d['run_ended'] = $run ? $run['ended'] : 0;
            if ($was !== $d['run_state']) { self::put($pdo, $id, $d);   // its card says when the run really started (one line a look)
                if ($run && $run['status'] === 'in_progress' && !str_starts_with($was, 'in_progress')) Releases::noteFromCheck($pdo, $id, 'Its ' . $d['phase'] . ' look is running on GitHub, since ' . gmdate('H:i', $run['started']) . ' UTC' . ($run['url'] !== '' ? ': ' . $run['url'] : '') . '.'); }
            $why = !$run ? ($mins >= self::NOSTART_MINUTES ? 'no run had started on GitHub ' . (int) $mins . ' minutes after it was asked for' : '')
                : ($run['status'] === 'completed' && $run['ended'] && time() - $run['ended'] >= self::LOST_MINUTES * 60 ? 'its run finished at ' . gmdate('H:i', $run['ended']) . ' UTC' . ($run['conclusion'] !== 'success' ? ' (' . $run['conclusion'] . ')' : '') . ' but no verdict reached main' : '');
            if ($why !== '' && (int) ($d['tries'] ?? 1) < 2 && self::minutesHold($pdo) === '') {
                $err = self::ask($id, (string) $d['phase'], $d); $d['tries'] = 2; $d['run_state'] = 'none'; $d['run_url'] = ''; $d['asked_at'] = $err === '' ? time() : (int) $d['asked_at'];
                self::put($pdo, $id, $d);
                Releases::noteFromCheck($pdo, $id, 'Its ' . $d['phase'] . ' look: ' . $why . '. Asked for it again now' . ($err !== '' ? ', but GitHub wasn\'t reached (' . $err . ')' : '') . '.');
                return 'Release #' . $id . ': ' . $why . '; asked for its ' . $d['phase'] . ' look again' . ($err !== '' ? ' (' . $err . ')' : '') . '.';
            }
        }
        // no verdict on main yet past NOTE_MINUTES: said once on the release's card and record, with where it's read (2026-11-27:
        // #318 waited an hour and its job, quiet by design, said nothing of why)
        if (!$v && $mins >= self::NOTE_MINUTES && empty($d['noted_missing'])) {
            $d['noted_missing'] = 1; self::put($pdo, $id, $d);
            Releases::noteFromCheck($pdo, $id, 'Waiting for its ' . $d['phase'] . ' look: no verdict file on main yet (site-audit/results/beforeafter/' . $id . '.json), asked ' . (int) $mins . ' minutes ago; the site reads it again every minute.');
        }
        if ($mins >= self::GIVE_UP_MINUTES && empty($d['ticket'])) {
            require_once __DIR__ . '/GaugeTasks.php';
            // #2031: one open ticket for the cause (the check not answering), every late release said on it; never a ticket per release
            $d['ticket'] = GaugeTasks::auditOpen($pdo, 'ba-late', 'The before-and-after check isn\'t answering',
                'A release\'s look was asked for twice with no verdict on main (site-audit/results/beforeafter/<release>.json). Each release it holds is said on this ticket; they wait on staging and never publish without it. Look at the workflow\'s runs: https://github.com/degraffics/traversence/actions/workflows/beforeafter.yml', 2, 'system · before-and-after check');
            try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, (int) $d['ticket'], 'system · before-and-after check', 'decision', 'Release #' . $id . ': its ' . $d['phase'] . ' look was asked for ' . (int) $mins . ' minutes ago and twice, with no verdict on main (site-audit/results/beforeafter/' . $id . '.json).', 'project-manager'); } catch (Throwable $x) { error_log('ba-late record: ' . $x->getMessage()); }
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
        $rs = (string) ($d['run_state'] ?? ''); $rw = $rs === '' ? '' : ($rs === 'none' ? 'no run started on GitHub yet' : self::runWords(['status' => explode(':', $rs)[0], 'conclusion' => (string) (explode(':', $rs)[1] ?? ''), 'started' => (int) ($d['run_started'] ?? 0), 'ended' => (int) ($d['run_ended'] ?? 0)]));
        return ($d['phase'] === 'before' ? 'Waiting for its before look' : 'Being checked by the release check') . ($d['asked_at'] ? ' (asked ' . $mins . ' min ago)' : (str_starts_with((string) ($d['ask_error'] ?? ''), 'staging is closed') || str_starts_with((string) ($d['ask_error'] ?? ''), 'today\'s check minutes') ? ': ' . $d['ask_error'] : ' (GitHub not asked yet: ' . ($d['ask_error'] ?? '') . ')')) . ($d['asked_at'] && $rw !== '' ? '; ' . $rw : '') . '.';
    }
}
