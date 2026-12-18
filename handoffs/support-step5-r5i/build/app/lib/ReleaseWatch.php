<?php
// app/lib/ReleaseWatch.php — the release watch (Work-queue ticket #200, release 1; handoffs/session-jobs/plan-2026-12-03.md,
// "Releases" 1 and "Incidents"; CLAUDE.md R0, R10, R38). What the session manager and the hourly check did by hand, the
// site now does itself:
//  - Live → the 3-way sync at once. onLive(), called by Releases::goLive, asks GitHub to run sync.yml on
//    degraffics/traverse-3way-sync (workflow_dispatch, GITHUB_SYNC_TOKEN), once per release. One run at a time (R10): a run
//    already waiting, one that started after the publish, or one the site asked for SHARE_SECONDS ago covers it, and nothing
//    more is asked (a second request would cancel the waiting one). Whether the token may start it is probed first (O1): a
//    dispatch on a ref that doesn't exist answers 422 when it may, 403 or 404 when it may not; nothing runs either way. When
//    it may not, or GitHub refuses, the release's sync becomes a ticket for the session manager, never silence.
//  - The byte check (R20: "live" only when synced and byte-checked). releases_tick (tick()) reads the sync's newest "Sync:"
//    commit after the publish and compares each of the release's files on the live site with that commit's copy (git blob
//    ids). All match: the release's record says "Live, byte-checked". A mismatch asks for one more sync; still mismatched
//    on the next sync, or no sync commit LATE_MINUTES after the publish: a ticket and an incident (R10).
//    Each run reads the live releases whose watch isn't done (MAX_WAITING, oldest first; G21b: the 40 oldest, checked or not,
//    hid #483-#515), and a byte check is recorded on every ticket the release carries out (PmCommand::byteChecked, GaugeTasks' Done).
//  - Stuck or withdrawn (the hourly check's (2)): a build from git at Planned, Plan approved, On staging or Vetted for
//    STUCK_MINUTES, or withdrawn by itself, opens one ticket naming it for the Release & QA Engineering Lead (lane
//    release-qa-lead, TeamRoster::RETIRED_LANES). A release that waits on a person or on its own check
//    (the pipeline paused, its before-and-after look running, a review or a Founder ruling waiting) isn't stuck: those have
//    their own fallbacks and tickets.
//  - Incidents (plan "Incidents"; #200 move 118): each rule broken found here is recorded on its ticket as an "incident" record
//    (QueueDispatch::incident, #200 r2), with the rule, the release, the ticket, the time (UTC), an evidence link and what was
//    done, and how many came before it for that rule and that release (before r2: a "result" record starting "Incident:").
// Event first, the timer only as the fallback (R38): onLive runs on the publish; tick() catches a Live event that didn't ask
// (LATE_MINUTES at most) and does the byte check. Never from staging (R13; StagingGate holds every call there too).
// State: site_release_settings, 'sw:<id>' per release and 'sw:probe' (Releases' own table).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Releases.php';

final class ReleaseWatch
{
    public const REPO = 'degraffics/traverse-3way-sync';
    public const FLOW = 'sync.yml';
    /** the hourly check's "stuck over 20 minutes" (plan-2026-12-03, the checks table) */
    public const STUCK_MINUTES = 20;
    /** BeforeAfter::LATE_MINUTES (0179's note of 2026-12-03 ~00:45): no sync commit an hour after the publish is late */
    public const LATE_MINUTES = 60;
    /** BeforeAfter::NOSTART_MINUTES: asked, and no run started on GitHub, asked once more */
    public const NOSTART_MINUTES = 3;
    /** a request the site made this recently already covers another release going live in the same publish */
    public const SHARE_SECONDS = 120;
    /** files compared per release (the rest named in the note) */
    public const MAX_FILES = 60;
    /** releases still waiting for their byte check, read per run, oldest first (R38: a backlog drains over a few runs, GitHub never hammered) */
    public const MAX_WAITING = 12;
    /** what a release's watch is done with: its byte check passed, or it went live before the watch */
    public const DONE_STATES = ['checked', 'before'];
    /** how long a probe's answer is kept when the token may start the sync; "may not" is asked again on each Live event */
    public const PROBE_HOURS = 24;
    public const LANE = 'release-qa-lead';   // the Release & QA lead's lane (TeamRoster::RETIRED_LANES: it-manager's release work moved there); help plan G26
    public const OWNER = 'Release & QA Engineering Lead';
    public const WHO = 'the release watch (the site)';
    private const MAP = ['website' => 'sync-storage', 'app' => 'sync-app', 'trvgo' => 'sync-trvgo'];

    /** Tests (cli with TV_TEST only): fn (method, url, ?json) => [status, body]. */
    public static $fake = null;
    /** Tests: the time now. */
    public static ?int $now = null;

    private static function now(): int { return self::$now ?? time(); }

    private static function staging(): bool
    {
        if (self::$fake !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) return (string) getenv('STAGING') === '1';
        if (is_file(__DIR__ . '/Staging.php')) { require_once __DIR__ . '/Staging.php'; if (class_exists('Staging') && method_exists('Staging', 'here')) return Staging::here(); }
        Database::readEnv();
        return (string) getenv('STAGING') === '1';
    }

    private static function token(): string { Database::readEnv(); return trim((string) (getenv('GITHUB_SYNC_TOKEN') ?: '')); }

    /** One request to GitHub: [status, body]. */
    private static function http(string $method, string $url, ?array $json = null): array
    {
        if (self::$fake !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) return (self::$fake)($method, $url, $json);
        if (!function_exists('curl_init')) return [0, 'no curl'];
        $h = ['User-Agent: traversence-release-watch', 'Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'];
        if (self::token() !== '') $h[] = 'Authorization: Bearer ' . self::token();
        $body = $json !== null ? json_encode($json) : '';
        if ($body !== '') $h[] = 'Content-Type: application/json';
        require_once __DIR__ . '/StagingGate.php'; if (($w = StagingGate::hold($url, 'the release watch: GitHub ' . $method)) !== null) return [0, $w];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HTTPHEADER => $h]
            + ($body !== '' ? [CURLOPT_POSTFIELDS => $body] : []));
        $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        return [$code, is_string($res) ? $res : $err];
    }

    /**
     * #2263 r5i: the automatic Support live read (support-live-read.yml, #2271) of a delivery, for the release record's "Pages answer" line.
     * Pure: $runs are that workflow's recent runs [[display_title, status, conclusion, html_url]] (a push run's title is the delivery commit's
     * "Delivery <zip>: live ..."; a re-verify's "Support live read <zips>"). 'run <url> · Go|No-go|running' for the zip's newest, '' when none.
     */
    public static function supportReadLine(array $runs, string $zip): string
    {
        $name = preg_replace('/\.zip$/', '', basename($zip));
        if ($name === '') return '';
        foreach ($runs as [$title, $status, $conclusion, $url]) {
            if (strpos((string) $title, $name) === false) continue;
            $v = (string) $status !== 'completed' ? 'running' : ((string) $conclusion === 'success' ? 'Go' : 'No-go');
            return 'run ' . $url . ' · ' . $v;
        }
        return '';
    }

    /** The same, asking GitHub for the workflow's last runs; '' when none or GitHub couldn't be read. */
    public static function supportRead(string $zip): string
    {
        [$code, $body] = self::http('GET', 'https://api.github.com/repos/degraffics/traversence/actions/workflows/support-live-read.yml/runs?per_page=30');
        if ($code !== 200) return '';
        $runs = [];
        foreach ((array) ((json_decode((string) $body, true) ?: [])['workflow_runs'] ?? []) as $r)
            $runs[] = [(string) ($r['display_title'] ?? ''), (string) ($r['status'] ?? ''), (string) ($r['conclusion'] ?? ''), (string) ($r['html_url'] ?? '')];
        return self::supportReadLine($runs, $zip);
    }

    private static function said(int $code, string $body): string
    {
        $msg = (string) ((json_decode($body, true) ?: [])['message'] ?? '');
        return $code === 0 ? 'GitHub didn\'t answer' . (trim($body) !== '' ? ' (' . mb_substr(trim($body), 0, 120) . ')' : '') : 'GitHub said ' . $code . ($msg !== '' ? ': ' . $msg : '');
    }

    // ---- state ---------------------------------------------------------------------------------------------------------

    public static function get(PDO $pdo, string $k): ?array
    {
        Releases::ensure($pdo);
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['sw:' . $k]);
        $v = $st->fetchColumn();
        $d = $v === false ? null : json_decode((string) $v, true);
        return is_array($d) ? $d : null;
    }

    private static function put(PDO $pdo, string $k, array $d): void
    {
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['sw:' . $k, json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    }

    // ---- O1: may the token start the sync? -----------------------------------------------------------------------------

    /**
     * ['may' => true|false|null, 'code' => int, 'why' => words, 'at' => unix]. A dispatch on a ref that can't exist: 422 (no
     * such ref) means the token has Actions: write there; 403 or 404 that it hasn't; no token, false. null: GitHub didn't
     * say (asked again next time). Kept PROBE_HOURS when it may; asked again whenever it may not.
     */
    public static function probe(PDO $pdo, bool $fresh = false): array
    {
        $had = self::get($pdo, 'probe');
        if (self::token() !== '' && !$fresh && $had && ($had['may'] ?? null) === true && (int) ($had['at'] ?? 0) > self::now() - self::PROBE_HOURS * 3600) return $had;
        if (self::token() === '') $p = ['may' => false, 'code' => 0, 'why' => 'No GITHUB_SYNC_TOKEN in .env'];
        else {
            [$code, $body] = self::http('POST', 'https://api.github.com/repos/' . self::REPO . '/actions/workflows/' . self::FLOW . '/dispatches', ['ref' => 'tv-probe-no-such-ref-' . bin2hex(random_bytes(3))]);
            $may = $code === 422 ? true : (in_array($code, [401, 403, 404], true) ? false : null);
            $p = ['may' => $may, 'code' => $code, 'why' => $may === true ? 'GITHUB_SYNC_TOKEN may start the 3-way sync (GitHub answered 422 to a dispatch on a ref that doesn\'t exist)'
                : ($may === false ? 'GITHUB_SYNC_TOKEN may not start the 3-way sync (' . self::said($code, (string) $body) . '): it needs Actions: read and write on ' . self::REPO
                : 'GitHub didn\'t say whether GITHUB_SYNC_TOKEN may start the 3-way sync (' . self::said($code, (string) $body) . ')')];
        }
        $p['at'] = self::now();
        self::put($pdo, 'probe', $p);
        return $p;
    }

    // ---- the sync, on the Live event ------------------------------------------------------------------------------------

    /** The sync's runs waiting or running: [['id', 'status', 'created' (unix)]]; null when GitHub couldn't be read. */
    private static function activeRuns(): ?array
    {
        $out = [];
        foreach (['queued', 'in_progress', 'waiting', 'pending'] as $s) {
            [$code, $body] = self::http('GET', 'https://api.github.com/repos/' . self::REPO . '/actions/workflows/' . self::FLOW . '/runs?status=' . $s . '&per_page=10');
            if ($code !== 200) return null;
            foreach ((array) ((json_decode((string) $body, true) ?: [])['workflow_runs'] ?? []) as $r)
                $out[] = ['id' => (int) ($r['id'] ?? 0), 'status' => (string) ($r['status'] ?? $s), 'created' => (int) strtotime((string) ($r['created_at'] ?? ''))];
        }
        return $out;
    }

    /** The sync's newest run created at or after $since (unix), or null; false when GitHub couldn't be read. */
    private static function runSince(int $since)
    {
        [$code, $body] = self::http('GET', 'https://api.github.com/repos/' . self::REPO . '/actions/workflows/' . self::FLOW . '/runs?per_page=5&created=' . rawurlencode('>=' . gmdate('Y-m-d\TH:i:s\Z', $since)));
        if ($code !== 200) return false;
        $r = ((json_decode((string) $body, true) ?: [])['workflow_runs'] ?? [])[0] ?? null;
        return is_array($r) ? $r : null;
    }

    /**
     * Asks for one sync run, unless one already covers $since (the publish): ['asked' | 'covered' | 'refused', words].
     * Waiting (queued) runs start after the publish's files are on live, so they cover it; a running one covers it only if
     * it started after the publish.
     */
    private static function askSync(PDO $pdo, int $since, string $why): array
    {
        $last = (int) ((self::get($pdo, 'asked') ?? [])['at'] ?? 0);
        if ($last >= $since - 5 && $last > self::now() - self::SHARE_SECONDS) return ['covered', 'the 3-way sync the site asked for ' . max(0, self::now() - $last) . ' s ago covers it'];
        $runs = self::activeRuns();
        if ($runs !== null) foreach ($runs as $x) {
            if ($x['status'] !== 'in_progress' || $x['created'] >= $since) return ['covered', 'the 3-way sync\'s run ' . $x['id'] . ' (' . str_replace('_', ' ', $x['status']) . ') covers it'];
        }
        $ask = function () { return self::http('POST', 'https://api.github.com/repos/' . self::REPO . '/actions/workflows/' . self::FLOW . '/dispatches', ['ref' => 'main']); };
        [$code, $body] = $ask();
        if ($code === 0 && !str_starts_with((string) $body, 'Staging')) { if (!(self::$fake !== null && getenv('TV_TEST'))) sleep(5); [$code, $body] = $ask(); }   // no answer at all: once more (AuditClock's retry)
        if ($code === 204) { self::put($pdo, 'asked', ['at' => self::now(), 'why' => mb_substr($why, 0, 120)]); return ['asked', 'asked GitHub for the 3-way sync']; }
        return ['refused', self::said($code, (string) $body)];
    }

    /**
     * The Live event (Releases::goLive, once its files are on live): the sync asked for, once per release. Returns the line
     * for the release's record ('' when there's nothing to say: staging, or already handled).
     */
    public static function onLive(PDO $pdo, array $r): string
    {
        // #742: a chain-test ticket (staging) the release carries has its Publish step proved the moment it goes Live (staging too)
        if (($r['state'] ?? '') === 'live') { try { require_once __DIR__ . '/ChainTest.php'; ChainTest::markAll($pdo, self::ticketsOf($pdo, $r), 'publish', 'Releases', 'release #' . (int) $r['id'] . ' ' . (string) ($r['zip_name'] ?? '')); } catch (Throwable $x) { error_log('chain test publish: ' . $x->getMessage()); } }
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        // #1126 r8: a release's Live event sweeps the guard rails (its code may change what a pause measures; a pause waiting only on a
        // call's outcome held the very calls that would end it): those no longer over, or whose cause closed, lift and their calls start (R38)
        try { require_once __DIR__ . '/FlowGuard.php'; FlowGuard::sweep($pdo, false); } catch (Throwable $x) { error_log('flow guard on live #' . $id . ': ' . $x->getMessage()); }
        // #822: tickets whose apply waits on this release's zip start again now (R38); before the once-per-release return, as a sync state can already exist
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReleaseLive($pdo, (string) ($r['zip_name'] ?? '')); } catch (Throwable $x) { error_log('release live apply #' . $id . ': ' . $x->getMessage()); }
        if (self::get($pdo, (string) $id)) return '';   // once per release
        self::syncScheduler($pdo, $r);   // #2263 (R38): a release that adds or changes a job gets its cron line now, not up to an hour later
        $since = (int) strtotime((string) ($r['live_at'] ?: gmdate('Y-m-d H:i:s', self::now())) . ' UTC');
        $p = self::probe($pdo);
        $w = ['state' => 'asked', 'since' => $since, 'asked_at' => self::now(), 'tries' => 1, 'probe' => $p['why']];
        if ($p['may'] === false) {
            $t = self::ticket($pdo, 'Run the 3-way sync: release #' . $id . ' is live and the site can\'t start it',
                'Release #' . $id . ' (' . self::name($r) . ') went live ' . gmdate('H:i', $since) . ' UTC. ' . $p['why'] . ', so the sync is the session manager\'s until the key can (O1, #200): start it (https://github.com/' . self::REPO . '/actions/workflows/' . self::FLOW . ') and byte-check it. The key: https://github.com/settings/personal-access-tokens',
                'Session manager', 'project-manager');
            $w['state'] = 'ticket'; $w['ticket'] = $t;
            self::put($pdo, (string) $id, $w);
            return 'Live: ' . $p['why'] . '. The sync went to the Work queue for the session manager' . ($t ? ' (task #' . $t . ')' : '') . '; the site byte-checks it once it runs.';
        }
        [$how, $words] = self::askSync($pdo, $since, 'release #' . $id);
        if ($how === 'refused') {
            if (preg_match('/^GitHub said (401|403|404)/', $words)) self::probe($pdo, true);   // the key changed since its probe: asked again, so the next Live event knows
            $t = self::ticket($pdo, 'Run the 3-way sync: release #' . $id . ' is live and GitHub refused the site\'s request',
                'Release #' . $id . ' (' . self::name($r) . ') went live ' . gmdate('H:i', $since) . ' UTC; the site asked for the 3-way sync and ' . $words . '. Start it (https://github.com/' . self::REPO . '/actions/workflows/' . self::FLOW . '); the site byte-checks it once it runs.',
                'Session manager', 'project-manager');
            $w['state'] = 'ticket'; $w['ticket'] = $t; $w['why'] = $words;
            self::put($pdo, (string) $id, $w);
            return 'Live: the site couldn\'t start the 3-way sync (' . $words . '). It went to the Work queue' . ($t ? ' (task #' . $t . ')' : '') . '; the site byte-checks it once it runs.';
        }
        $w['state'] = $how;
        self::put($pdo, (string) $id, $w);
        return 'Live: ' . $words . '; the site byte-checks the files once its commit is in.';
    }

    /** Does this release's file list touch what puts a job on a cron line: Scheduler.php (its JOBS, AUTO, NOT_ON_STAGING) or app/scripts/ (a job's script)? */
    public static function touchesScheduler(array $r): bool
    {
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
            $p = (string) $p;
            if ($p === 'app/lib/Scheduler.php' || str_starts_with($p, 'app/scripts/')) return true;
        }
        return false;
    }

    /** test seam (cli with TV_TEST only): replaces Scheduler::sync */
    public static $syncFake = null;

    /**
     * #2263 (R38, events not timers): the Live event of a release that touches Scheduler's JOBS/AUTO or app/scripts/ calls Scheduler::sync($pdo, true),
     * so the new job gets its cron line at once (sync() otherwise runs at most hourly, from any running job). Live only (onLive returns before this on
     * staging, where Scheduler::syncStaging keeps NOT_ON_STAGING's jobs off). Returns whether it ran; a failure is logged and never stops the Live event.
     */
    public static function syncScheduler(PDO $pdo, array $r): bool
    {
        if (!self::touchesScheduler($r)) return false;
        try {
            if (self::$syncFake !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) { (self::$syncFake)($pdo, true); return true; }
            require_once __DIR__ . '/Scheduler.php';
            Scheduler::sync($pdo, true);
            return true;
        } catch (Throwable $x) { error_log('scheduler sync on live #' . (int) ($r['id'] ?? 0) . ': ' . $x->getMessage()); return false; }
    }

    // ---- the byte check ---------------------------------------------------------------------------------------------------

    /** git's blob id for some bytes (what GitHub's contents API gives as "sha"). */
    public static function blob(string $bytes): string { return sha1('blob ' . strlen($bytes) . "\0" . $bytes); }

    /** The mirror's path for a live path, or '' when it isn't mirrored (migrations run and go; dotfiles and app/storage/ never sync). */
    public static function mirrorPath(string $p): string
    {
        $top = strtok($p, '/');
        if (!isset(self::MAP[$top]) || str_starts_with($p, 'app/migrations/') || str_starts_with($p, 'app/storage/')) return '';
        foreach (explode('/', $p) as $seg) if ($seg === '' || $seg[0] === '.' || in_array($seg, ['_notes', '_SUPPORT', '_pending', '_concepts', 'error_log'], true)) return '';
        return self::MAP[$top] . substr($p, strlen($top));
    }

    /** The newest "Sync:" commit on the mirror's main since $since: ['sha', 'msg', 'url'], null if none, false if unread. */
    private static function syncCommit(int $since)
    {
        [$code, $body] = self::http('GET', 'https://api.github.com/repos/' . self::REPO . '/commits?sha=main&per_page=20&since=' . rawurlencode(gmdate('Y-m-d\TH:i:s\Z', $since)));
        if ($code !== 200) return false;
        foreach ((array) (json_decode((string) $body, true) ?: []) as $c) {
            $m = (string) ($c['commit']['message'] ?? '');
            if (str_starts_with($m, 'Sync:')) return ['sha' => (string) $c['sha'], 'msg' => strtok($m, "\n"), 'url' => (string) ($c['html_url'] ?? 'https://github.com/' . self::REPO . '/commit/' . $c['sha'])];
        }
        return null;
    }

    /** Each mirrored file of the release compared with the commit: [matched, mismatched paths, unread paths, skipped count]. */
    private static function compare(array $r, string $sha, string $root): array
    {
        $ok = 0; $bad = []; $unread = []; $n = 0; $skipped = 0;
        foreach (array_keys((array) $r['files']) as $p) {
            $m = self::mirrorPath((string) $p); if ($m === '') continue;
            if (++$n > self::MAX_FILES) { $skipped++; continue; }
            $live = $root . '/' . $p;
            $want = is_file($live) ? self::blob((string) file_get_contents($live)) : null;
            [$code, $body] = self::http('GET', 'https://api.github.com/repos/' . self::REPO . '/contents/' . implode('/', array_map('rawurlencode', explode('/', $m))) . '?ref=' . $sha);
            if ($code === 404) { if ($want !== null) $bad[] = $p; else $ok++; continue; }
            if ($code !== 200) { $unread[] = $p; continue; }
            $got = (string) ((json_decode((string) $body, true) ?: [])['sha'] ?? '');
            if ($want !== null && $got === $want) $ok++; else $bad[] = $p;
        }
        return [$ok, $bad, $unread, $skipped];
    }

    /**
     * The release's delivery record (deliveries/<zip stem>.json) read live the moment its byte check passes (#708), so
     * deliveries.py verify (twice a day) isn't what unblocks the next faq.md release. Only when every file of the record is
     * a mirrored file whose bytes (sha256) match the live copy just checked; otherwise it stays as it is. Best effort.
     */
    private static function markDelivery(array $r, string $sha, string $root): void
    {
        try {
            if (self::staging()) return;
            $stem = preg_replace('/\.zip$/i', '', basename((string) ($r['zip_name'] ?? '')));
            if ($stem === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]*$/', $stem)) return;
            $path = 'deliveries/' . $stem . '.json';
            require_once __DIR__ . '/DocsRepo.php';
            $txt = DocsRepo::now($path);
            $d = $txt === null ? null : json_decode($txt, true);
            if (!is_array($d) || ($d['status'] ?? '') === 'live' || empty($d['files']) || !is_array($d['files'])) return;
            foreach ($d['files'] as $p => $v) {
                if (!is_array($v) || self::mirrorPath((string) $p) === '') return;   // a file the check did not compare
                $f = $root . '/' . $p;
                if (!is_file($f) || !hash_equals((string) ($v['sha256'] ?? ''), hash_file('sha256', $f))) return;
            }
            foreach ($d['files'] as $p => $v) $d['files'][$p]['live'] = true;
            $d['status'] = 'live';
            $d['live_in'] = 'Release #' . (int) $r['id'] . ' (byte-checked by the site, sync ' . substr($sha, 0, 7) . ')';
            $res = DocsRepo::saveDelivery($path, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Delivery ' . $stem . ': live (release #' . (int) $r['id'] . ', byte-checked)');
            if (empty($res['ok'])) error_log('ReleaseWatch::markDelivery ' . $stem . ': ' . ($res['error'] ?? 'not saved'));
        } catch (Throwable $e) {
            error_log('ReleaseWatch::markDelivery: ' . $e->getMessage());
        }
    }

    /** One release's byte check (tick): the line for the run, '' when it's still waiting. */
    public static function check(PDO $pdo, array $r, ?string $root = null): string
    {
        $id = (int) $r['id']; $w = self::get($pdo, (string) $id) ?? [];
        if (!in_array($w['state'] ?? '', ['asked', 'covered', 'ticket', 'mismatch'], true)) return '';
        $since = (int) ($w['since'] ?? strtotime((string) $r['live_at'] . ' UTC'));
        $mins = (self::now() - $since) / 60;
        $c = self::syncCommit($since);
        if ($c === false) return '';   // GitHub unread: the next tick reads it again
        if ($c === null) {
            // asked, and no run started on GitHub: asked once more (a dispatch GitHub dropped, as BeforeAfter does)
            if (($w['state'] ?? '') === 'asked' && (int) ($w['tries'] ?? 1) < 2 && (self::now() - (int) ($w['asked_at'] ?? $since)) >= self::NOSTART_MINUTES * 60 && self::runSince((int) ($w['asked_at'] ?? $since)) === null) {
                [$how, $words] = self::askSync($pdo, $since, 'release #' . $id . ', again');
                $w['tries'] = 2; $w['asked_at'] = self::now(); self::put($pdo, (string) $id, $w);
                return 'Release #' . $id . ': no sync run had started ' . self::NOSTART_MINUTES . ' minutes after it was asked for; ' . $words . '.';
            }
            if ($mins < self::LATE_MINUTES || !empty($w['late'])) return '';
            $w['late'] = 1;
            $t = (int) ($w['ticket'] ?? 0) ?: self::ticket($pdo, 'Release #' . $id . ' is live with no 3-way sync after ' . self::LATE_MINUTES . ' minutes',
                'Release #' . $id . ' (' . self::name($r) . ') went live ' . gmdate('H:i', $since) . ' UTC and no "Sync:" commit has reached ' . self::REPO . ' since (' . ($w['why'] ?? $w['probe'] ?? '') . '). Run the sync (https://github.com/' . self::REPO . '/actions/workflows/' . self::FLOW . ') and check why it didn\'t run.',
                self::OWNER, self::LANE);
            $w['ticket'] = $t; self::put($pdo, (string) $id, $w);
            self::incident($pdo, $t, 'R10 (the sync after each publish)', $id, 'no "Sync:" commit ' . self::LATE_MINUTES . ' minutes after it went live', 'https://github.com/' . self::REPO . '/commits/main', 'task #' . $t . ' opened for the ' . self::OWNER);
            Releases::noteFromCheck($pdo, $id, 'Live, not byte-checked: no 3-way sync ' . self::LATE_MINUTES . ' minutes after it went live (task #' . $t . ' in the Work queue).');
            return 'Release #' . $id . ': no sync in ' . self::LATE_MINUTES . ' minutes; task #' . $t . '.';
        }
        if (($w['state'] ?? '') === 'mismatch' && ($w['sync'] ?? '') === $c['sha']) {
            // waiting for the sync it asked for: an hour from the mismatch, not from the publish (G21b: a release first compared hours
            // after it went live, as #483-#515 were, gets its one more sync too)
            if (self::now() - (int) ($w['mismatch_at'] ?? $since) < self::LATE_MINUTES * 60 || !empty($w['late'])) return '';
        }
        [$ok, $bad, $unread, $skipped] = self::compare($r, $c['sha'], $root ?? dirname(__DIR__, 2));
        if ($unread && !$bad) return '';   // read again next tick
        if (!$bad) {
            $w['state'] = 'checked'; $w['sync'] = $c['sha']; $w['checked_at'] = self::now(); self::put($pdo, (string) $id, $w);
            $line = 'Live, byte-checked: ' . $ok . ' file' . ($ok === 1 ? '' : 's') . ' on the live site match the 3-way sync\'s commit ' . substr($c['sha'], 0, 7) . ' (' . $c['msg'] . ')' . ($skipped ? '; ' . $skipped . ' more not compared' : '') . '.';
            Releases::noteFromCheck($pdo, $id, $line);
            if (!$skipped && !$unread) self::markDelivery($r, $c['sha'], $root ?? dirname(__DIR__, 2));
            try { require_once __DIR__ . '/ChainTest.php'; ChainTest::markAll($pdo, self::ticketsOf($pdo, $r), 'sync', 'Release watch', 'release #' . $id . ' byte-checked against ' . substr($c['sha'], 0, 7)); } catch (Throwable $x) { error_log('chain test sync: ' . $x->getMessage()); }
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
            // the tickets the release carries out are told too (G21b): GaugeTasks closes a Confirmation ticket only on a byte check
            // recorded on it (PmCommand::byteChecked), and the release log alone never reached it (#42, release #490)
            foreach (self::ticketsOf($pdo, $r) as $tid) if ($tid !== (int) ($w['ticket'] ?? 0))
                self::recordOn($pdo, $tid, 'outcome', 'Release #' . $id . ' (' . (string) $r['zip_name'] . ') synced and byte-checked by the site (' . $c['url'] . '): ' . $line);
            return 'Release #' . $id . ': ' . $line;
        }
        $list = implode(', ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? ' and ' . (count($bad) - 5) . ' more' : '');
        if (($w['state'] ?? '') !== 'mismatch') {
            // the system fixes first: one more sync, compared again on its commit (also when first compared over an hour after
            // it went live: a later release's files reach the mirror on the next sync, G21b)
            [$how, $words] = self::askSync($pdo, self::now(), 'release #' . $id . ', mismatch');
            $w['state'] = 'mismatch'; $w['sync'] = $c['sha']; $w['mismatch_at'] = self::now(); $w['bad'] = array_slice($bad, 0, 20); self::put($pdo, (string) $id, $w);
            return 'Release #' . $id . ': the sync\'s commit ' . substr($c['sha'], 0, 7) . ' differs from live (' . $list . '); ' . $words . '.';
        }
        if (!empty($w['late'])) return '';
        $w['state'] = 'mismatch'; $w['late'] = 1; $w['sync'] = $c['sha'];
        $t = self::ticket($pdo, 'Release #' . $id . ': the 3-way sync doesn\'t match the live site',
            'Release #' . $id . ' (' . self::name($r) . ') is live, but the sync\'s commit ' . $c['url'] . ' differs from the live site in ' . $list . ', after one more sync. Check the sync\'s run and its conflicts/ folder.',
            self::OWNER, self::LANE);
        $w['ticket'] = $t; self::put($pdo, (string) $id, $w);
        self::incident($pdo, $t, 'R10 (the mirror matches the live site byte for byte)', $id, 'the sync\'s commit differs from live in ' . $list, $c['url'], 'task #' . $t . ' opened for the ' . self::OWNER);
        Releases::noteFromCheck($pdo, $id, 'Live, not byte-checked: the 3-way sync differs from live in ' . $list . ' (task #' . $t . ').');
        return 'Release #' . $id . ': mismatch after one more sync; task #' . $t . '.';
    }

    // ---- stuck and withdrawn -------------------------------------------------------------------------------------------

    /** Why a release that hasn't moved is waiting on purpose ('' when nothing explains it: it's stuck). */
    private static function waitsOnPurpose(PDO $pdo, array $r): string
    {
        if (Releases::held($pdo, $r) !== '') return 'the release pipeline is paused';
        $id = (int) $r['id'];
        $st = $pdo->prepare('SELECT k, v FROM site_release_settings WHERE k IN (?, ?, ?, ?)'); $st->execute(['ba:' . $id, 'rv:' . $id, 'brief:' . $id, 'autopub:' . $id]);
        $k = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        if (isset($k['brief:' . $id])) return 'a Founder ruling';
        if (isset($k['autopub:' . $id])) return 'its publish after the pause';
        if (isset($k['rv:' . $id]) && !Releases::reviewed($pdo, $id)) return 'its review';
        $ba = isset($k['ba:' . $id]) ? (json_decode((string) $k['ba:' . $id], true) ?: []) : [];
        if (in_array($ba['phase'] ?? '', ['before', 'after'], true) || !empty($ba['ticket'])) return 'its before-and-after look';
        return '';
    }

    /** The stuck and withdrawn releases: one ticket each (per state it stuck in). Lines for the run. */
    public static function stuck(PDO $pdo): array
    {
        $out = [];
        $rows = $pdo->query("SELECT id FROM site_releases WHERE (state IN ('planned', 'approved', 'staged', 'vetted') AND updated_at < NOW() - INTERVAL " . self::STUCK_MINUTES . " MINUTE AND updated_at > NOW() - INTERVAL 2 DAY)
            OR (state = 'withdrawn' AND updated_at > NOW() - INTERVAL 2 DAY) ORDER BY id LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $rid) {
            $r = Releases::get($pdo, (int) $rid); if (!$r || !Releases::fromGitBuild($r)) continue;
            $id = (int) $r['id']; $key = 'st:' . $id; $had = self::get($pdo, $key);
            if ($had && ($had['state'] ?? '') === $r['state']) continue;   // one ticket per release and state
            if ($r['state'] === 'withdrawn') {
                $last = (string) (((array) $r['log'])[count((array) $r['log']) - 1]['msg'] ?? '');
                if (!str_starts_with($last, 'Withdrawn by itself')) continue;   // a person's choice, or replaced by a fixed build: nothing to chase
                $t = self::ticket($pdo, 'Release #' . $id . ' (' . self::name($r) . ') withdrew itself: send its fixed build',
                    mb_substr($last, 0, 300) . ' Its builder sends a fixed build as a new name (-2) with "replaces" (builder-playbook §3). Record: https://traversence.com/admin/config/releases',
                    self::OWNER, self::LANE);
            } else {
                if (self::waitsOnPurpose($pdo, $r) !== '') continue;
                $mins = (int) round((self::now() - (int) strtotime((string) $r['updated_at'] . ' UTC')) / 60);
                $t = self::ticket($pdo, 'Release #' . $id . ' (' . self::name($r) . ') is stuck at ' . Releases::STATES[$r['state']],
                    'It hasn\'t moved in ' . $mins . ' minutes and nothing it waits for explains it (the pipeline, its look, a review, a ruling). Its last line: "' . mb_substr(Releases::lastWordFor($r), 0, 200) . '". https://traversence.com/admin/config/releases',
                    self::OWNER, self::LANE);
            }
            self::put($pdo, $key, ['state' => $r['state'], 'ticket' => $t, 'at' => self::now()]);
            if ($t) $out[] = 'Release #' . $id . ' (' . Releases::STATES[$r['state']] . '): task #' . $t . ' for the ' . self::OWNER . '.';
        }
        return $out;
    }

    // ---- the job -------------------------------------------------------------------------------------------------------

    /** releases_tick's part: a Live event that didn't ask, the byte checks, the stuck and withdrawn. Lines for its log. */
    public static function tick(PDO $pdo, ?string $root = null): array
    {
        if (self::staging()) return [];
        Releases::ensure($pdo);
        // help plan G27: the sync's own ping (/api/releases-pull.php) runs the watch too, so one at a time: a second caller leaves it to the first
        $lock = false; try { $lock = (int) $pdo->query("SELECT GET_LOCK('tv_release_watch', 0)")->fetchColumn() === 1; } catch (Throwable $x) { $lock = true; }
        if (!$lock) return [];
        try { return self::tickNow($pdo, $root); }
        finally { try { $pdo->query("SELECT RELEASE_LOCK('tv_release_watch')"); } catch (Throwable $x) {} }
    }

    private static function tickNow(PDO $pdo, ?string $root): array
    {
        $out = [];
        // G21b: only the releases whose watch isn't done, oldest first. Before, the 40 oldest live releases of two days were read,
        // checked or not, so the 41st and every one after it (#483, 08:47 UTC, to #515) was never byte-checked.
        // One already late (its ticket and incident open) goes after the rest, so late ones never crowd out a new release.
        $rows = []; $late = [];
        foreach ($pdo->query("SELECT r.id, s.v FROM site_releases r LEFT JOIN site_release_settings s ON s.k = CONCAT('sw:', r.id) WHERE r.state = 'live' AND r.live_at > NOW() - INTERVAL 2 DAY ORDER BY r.id")->fetchAll(PDO::FETCH_NUM) as [$rid, $v]) {
            $sw = $v === null ? [] : (json_decode((string) $v, true) ?: []);
            if (in_array((string) ($sw['state'] ?? ''), self::DONE_STATES, true)) continue;
            if (!empty($sw['late'])) $late[] = (int) $rid; else $rows[] = (int) $rid;
        }
        $rows = array_slice(array_merge($rows, $late), 0, self::MAX_WAITING);
        foreach ($rows as $rid) {
            try {
                $r = Releases::get($pdo, (int) $rid); if (!$r) continue;
                $w = self::get($pdo, (string) $rid);
                if (!$w) {
                    // a Live event before the watch, or one whose ask was lost: inside LATE_MINUTES it's asked now; older ones were the session manager's
                    if ((int) strtotime((string) $r['live_at'] . ' UTC') < self::now() - self::LATE_MINUTES * 60) { self::put($pdo, (string) $rid, ['state' => 'before']); continue; }
                    $l = self::onLive($pdo, $r);
                    if ($l !== '') { Releases::noteFromCheck($pdo, (int) $rid, $l); $out[] = 'Release #' . $rid . ': ' . $l; }
                    continue;
                }
                $l = self::check($pdo, $r, $root);
                if ($l !== '') $out[] = $l;
            } catch (Throwable $e) { error_log('release watch #' . $rid . ': ' . $e->getMessage()); }
        }
        try { foreach (self::stuck($pdo) as $l) $out[] = $l; } catch (Throwable $e) { error_log('release watch, stuck: ' . $e->getMessage()); }
        return $out;
    }

    // ---- tickets and incidents -----------------------------------------------------------------------------------------

    private static function name(array $r): string { return mb_substr((string) ($r['title'] ?: $r['zip_name']), 0, 80); }

    /** A Work-queue ticket (the same words: the one ticket stands), its owner and lane. 0 when it couldn't be made (logged). */
    private static function ticket(PDO $pdo, string $what, string $why, string $owner, string $lane): int
    {
        try {
            // the release this is about has its own Work ticket: the watch says it there and raises it a step, never a new one (the support queue, step 3; #2031)
            require_once __DIR__ . '/AlertEscalate.php';
            $rel = AlertEscalate::releaseOf($what);
            if ($rel > 0 && ($on = AlertEscalate::onTicket($pdo, AlertEscalate::releaseTicket($pdo, $rel), 'watch:' . substr(sha1($what), 0, 16), $what, $why, false, self::WHO)) > 0) return $on;
            require_once __DIR__ . '/GaugeTasks.php';
            $id = GaugeTasks::add($pdo, 'area:releases', mb_substr($what, 0, 250), mb_substr($why, 0, 400), 'the release watch (#200)', self::WHO, 0);
            // help plan G26: GaugeTasks::add fills 'system · Project Manager' first, so a system owner counts as none (as TaskCall::onReaderFault)
            try { $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND (owner IS NULL OR owner = '' OR owner LIKE 'system%')")->execute([$owner, $id]); } catch (Throwable $x) {}
            try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::setLane($pdo, $id, $lane, self::WHO); } catch (Throwable $x) {}
            return $id;
        } catch (Throwable $e) { error_log('release watch ticket: ' . $e->getMessage()); return 0; }
    }

    /**
     * The Work-queue tickets a release carries out (G21b), as VerifyReads::releases matches them: its release.json's ticket and
     * team_ticket (site_release_settings wqticket:<id> / ticket:<id>), and each ticket whose named release is its zip.
     */
    public static function ticketsOf(PDO $pdo, array $r): array
    {
        $out = []; $id = (int) $r['id'];
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k IN (?, ?)'); $st->execute(['wqticket:' . $id, 'ticket:' . $id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) if ((int) $v > 0) $out[] = (int) $v;
        } catch (Throwable $x) {}
        $z = trim((string) ($r['zip_name'] ?? ''));
        if ($z !== '') {
            try { $st = $pdo->prepare('SELECT id FROM control_gauge_tasks WHERE rel = ?'); $st->execute([$z]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) $out[] = (int) $v; } catch (Throwable $x) {}
        }
        return array_values(array_unique(array_filter($out, fn ($t) => $t > 0)));
    }

    private static function recordOn(PDO $pdo, int $task, string $kind, string $body): void
    {
        if ($task < 1) return;
        try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $task, self::WHO, $kind, $body, 'Release watch'); }
        catch (Throwable $e) { error_log('release watch record #' . $task . ': ' . $e->getMessage()); }
    }

    /** An incident (plan "Incidents"): rule, release, ticket, time (UTC), evidence link, action; an "incident" record on its ticket (#200 r2). */
    public static function incident(PDO $pdo, int $task, string $rule, int $release, string $what, string $evidence, string $action): void
    {
        if ($task < 1) return;
        try { require_once __DIR__ . '/QueueDispatch.php'; if (isset(QueueDispatch::RECORD_KINDS['incident'])) { QueueDispatch::incident($pdo, $task, $rule, 'release #' . $release, $what, $evidence, $action, self::WHO, 'Release watch'); return; } }
        catch (Throwable $e) { error_log('release watch incident #' . $task . ': ' . $e->getMessage()); return; }
        self::recordOn($pdo, $task, 'result', 'Incident: ' . $rule . ' · release #' . $release . ' · task #' . $task . ' · ' . gmdate('Y-m-d H:i', self::now()) . ' UTC · ' . $what . ' · evidence: ' . $evidence . ' · action: ' . $action . '.');
    }
}
