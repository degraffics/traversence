<?php
// app/lib/Releases.php — planned, phased releases (decisions/0145 §5, §6; site-audit/phase-5-releases.md). A release is a
// zip of files at their real paths (app/…, website/…, trvgo/…, as every delivery), uploaded on System Configuration →
// Releases or dropped on the site manager on staging (decisions/0159 §5), which approve its plan (from its release.json)
// and put it on staging at once. From there:
//   planned   the zip is in, its files listed; the plan is read (its release.json, if any: title, why, proposals, switch)
//   approved  the plan is approved (title, why, switch, how it advances)
//   staged    its files are on staging.trvgo.us, its migrations ran there, and the checks ran: they passed, or say what failed
//   vetted    signed off after staging passed (since decisions/0159 §5, by Publish or Schedule itself, once someone has
//             opened it on staging: that look is the review and Publish is the sign-off)
//   scheduled waiting for its date and time
//   live      its files are on the live site, the previous copy of each kept; step 1 staff and test accounts, 2 a share of
//             members, 3 everyone (its switch: Switches). Each step advances on schedule (only when its checks are clean,
//             inside the release window) or on Publish next step. A failed check pauses it and tells whoever runs it.
//   off       Turn off: its switch off for everyone, at once (the files stay)
//   rolled_back  Roll back: the previous copy of every file put back, its new files removed. Migrations only ever add,
//             so no data is touched; what they made is recorded as left by the release (SchemaUpkeep), and proposed for
//             removal, by a later release, if it isn't sent again within 30 days (decisions/0162)
// Since decisions/0165 (and its correction, Jason 2026-11-15): Claude's builds from git, approved in chat, go live by
// themselves once their checks on staging pass (or by their own Publish after a review). Publish staging is for what's
// made on staging: its data merged into live (StagingPublish) with any zip uploaded there, in one run: their migrations,
// the data, their files, the checks (publishPart()). Releases stack on staging ("replaced by #57" where a later one changes
// a file again). The urgent fix keeps its own path: one release straight to live with a reason.
// Its migrations run as the first step of Publish, before any file goes live, each with a copy of the tables it touches
// kept first (DbCopies); one that fails stops the publish there, with the error in its record (decisions/0162). A
// migration that changes rows needs a "data_reason" in its release.json; one that drops needs the leftover named under
// "removes".
// An urgent fix can be published at once with a reason; it's checked on live straight after and recorded like any other.
// Its files and the previous copies are kept in app/storage/releases/<id>/ (never served, never synced). Once the plan is
// approved, the release's zip and its rollback zip can be downloaded, for an upload by FTP instead.
// Each change is written to git (deliveries/releases/, DocsRepo with GITHUB_DOCS_TOKEN) and shows as a Pulse case.
// Live asks GitHub for the 3-way sync at once, and the record says "Live, byte-checked" once the sync's commit matches the
// live files (ReleaseWatch, #200; R10, R20); a stuck or self-withdrawn release from git becomes a Work-queue ticket.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class Releases
{
    /** The four permissions (decisions/0145 §5): Founder only until a role is given one (System Configuration → Permissions). */
    public const PERMS = [
        'releases.publish'  => 'Releases: upload, approve, stage, sign off, publish and step on',
        'releases.schedule' => 'Releases: schedule a release',
        'releases.turn_off' => 'Releases: turn a release off (its switch, for everyone)',
        'releases.rollback' => 'Releases: roll a release back (its files)',
    ];
    public const STATES = [
        'planned' => 'Planned', 'approved' => 'Plan approved', 'staged' => 'On staging', 'vetted' => 'Vetted', 'scheduled' => 'Scheduled',
        'live' => 'Live', 'off' => 'Turned off', 'rolled_back' => 'Rolled back', 'withdrawn' => 'Withdrawn',
    ];
    public const STEPS = [1 => 'Staff and test accounts', 2 => 'A share of members', 3 => 'Everyone'];
    public const DEFAULTS = ['share_pct' => 25, 'members_after_h' => 24, 'everyone_after_h' => 72, 'days' => '1,2,3,4,5', 'from_h' => 6, 'to_h' => 18, 'tz' => 'America/Phoenix'];
    private const TOPS = ['app', 'website', 'trvgo'];
    private const NEVER = ['bootstrap-super-admin.php', 'error_log'];
    private const NEVER_DIRS = ['_notes', '_SUPPORT', '_pending', '_concepts', '_gsdata_'];
    private const MAX_FILES = 400;
    private const CHECK_USER = 'tv-releases';

    private static bool $made = false;
    /** While the staging bar acts (website/api/release-bar.php): the permissions its signed token carries, from when it was given. */
    private static ?array $grant = null;
    /** While fromGit takes the release that turns the pipeline's pause off: its fromUpload isn't held. */
    private static bool $resumeIntake = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$made) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL DEFAULT '', why TEXT NULL, proposals VARCHAR(255) NOT NULL DEFAULT '',
            switch_key VARCHAR(64) NOT NULL DEFAULT '', advance VARCHAR(10) NOT NULL DEFAULT 'schedule',
            state VARCHAR(20) NOT NULL DEFAULT 'planned', step TINYINT NOT NULL DEFAULT 0, step_at DATETIME NULL, paused TINYINT NOT NULL DEFAULT 0,
            schedule_at DATETIME NULL, urgent TEXT NULL, zip_name VARCHAR(190) NOT NULL DEFAULT '',
            files MEDIUMTEXT NULL, checks MEDIUMTEXT NULL, checks_ok TINYINT NULL, log MEDIUMTEXT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
            plan_by INT NULL, plan_at DATETIME NULL, staged_at DATETIME NULL, vetted_by INT NULL, vetted_at DATETIME NULL, live_at DATETIME NULL,
            created_by INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            KEY state (state)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // the read-only summary staging's Team reads (summarize(), below): site_releases itself never leaves live (decisions/0165)
        $pdo->exec("CREATE TABLE IF NOT EXISTS release_summaries (
            id INT UNSIGNED NOT NULL PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '',
            checks TEXT NULL, migrations TEXT NULL, live_at DATETIME NULL, updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$made = true;
    }

    // ---- who may -------------------------------------------------------------------------------------------------------

    /** [allowed, why not] for one of the four permissions. */
    public static function can(string $perm): array
    {
        if (!isset(self::PERMS[$perm])) return [false, 'Not a release permission.'];
        if (self::$grant !== null) return in_array($perm, self::$grant, true) ? [true, ''] : [false, 'Your role can\'t do this (System Configuration → Permissions).'];
        require_once __DIR__ . '/../admin/Access.php';
        if (Access::staff() === null && Access::acting() === null && Access::cron('releases.' . $perm)[0]) {   // a scheduled job on the CLI, named: executive, never the Founder (ticket #51, #379); Permissions can still narrow or widen it
            [$ok, $why] = Access::canAs($perm, 'executive', '', ['min' => 'executive', 'depts' => []]);
            return [$ok, $ok ? '' : (($why ?: 'Your role can\'t do this') . '. It\'s given in System Configuration → Permissions.')];
        }
        [$ok, $why] = Access::can($perm, ['min' => 'founder', 'depts' => []]);
        return [$ok, $ok ? '' : (($why ?: 'Your role can\'t do this') . '. It\'s given in System Configuration → Permissions.')];
    }

    private static function need(string $perm): void
    {
        [$ok, $why] = self::can($perm);
        if (!$ok) throw new RuntimeException($why);
    }

    // ---- settings: the rollout defaults and the release window ---------------------------------------------------------

    public static function settings(PDO $pdo): array
    {
        self::ensure($pdo);
        $out = self::DEFAULTS;
        try { foreach ($pdo->query('SELECT k, v FROM site_release_settings')->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) if (array_key_exists($k, $out)) $out[$k] = is_int(self::DEFAULTS[$k]) ? (int) $v : (string) $v; } catch (Throwable) {}
        return $out;
    }

    public static function saveSettings(PDO $pdo, array $in): string
    {
        self::need('releases.schedule');
        $s = self::settings($pdo);
        $s['share_pct'] = max(1, min(99, (int) ($in['share_pct'] ?? $s['share_pct'])));
        $s['members_after_h'] = max(1, min(720, (int) ($in['members_after_h'] ?? $s['members_after_h'])));
        $s['everyone_after_h'] = max(1, min(720, (int) ($in['everyone_after_h'] ?? $s['everyone_after_h'])));
        $days = array_values(array_unique(array_filter(array_map('intval', (array) ($in['days'] ?? explode(',', $s['days']))), fn ($d) => $d >= 0 && $d <= 6)));
        if (!$days) throw new RuntimeException('Choose at least one day releases may go live on schedule.');
        sort($days); $s['days'] = implode(',', $days);
        $s['from_h'] = max(0, min(23, (int) ($in['from_h'] ?? $s['from_h'])));
        $s['to_h'] = max(1, min(24, (int) ($in['to_h'] ?? $s['to_h'])));
        if ($s['to_h'] <= $s['from_h']) throw new RuntimeException('The window has to end after it starts.');
        $st = $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)');
        foreach (['share_pct', 'members_after_h', 'everyone_after_h', 'days', 'from_h', 'to_h'] as $k) $st->execute([$k, (string) $s[$k]]);
        return 'Saved: members after ' . $s['members_after_h'] . ' h (' . $s['share_pct'] . '%), everyone after ' . $s['everyone_after_h'] . ' h more, inside the window.';
    }

    /** Is it inside the release window now (Arizona time by default)? */
    public static function inWindow(PDO $pdo, ?int $at = null): bool
    {
        $s = self::settings($pdo);
        $d = (new DateTimeImmutable('@' . ($at ?? time())))->setTimezone(new DateTimeZone($s['tz']));
        $h = (int) $d->format('G');
        return in_array((int) $d->format('w'), array_map('intval', explode(',', $s['days'])), true) && $h >= $s['from_h'] && $h < $s['to_h'];
    }

    // ---- the release pipeline's one switch (Jason, 2026-12-02, through the CEO: "Enable a pipeline pause / hold switch first
    // before resuming active build/promotion work so scheduled/background jobs or release queues do not move live state while we
    // review and gate items"; ticket "Release pipeline paused", task-seed-12). While it's on, nothing is taken from git's inbox
    // or uploaded, nothing goes onto staging or live, and no live release steps on, by the job, the ping, the bar or a person:
    // one gate (held()) in each of those paths. The release that turns it off (its release.json says "resumes_pipeline": true,
    // and it came from git) is the one exception: it goes through and, once live, turns the switch off. The way back stays open
    // (Pause one release, Turn off, Roll back, Withdraw, Unschedule, notes, review marks), and a Publish staging run already
    // going finishes (the CEO, 2026-12-02: a half-merged live site is worse). Off, each release carries on from where it was;
    // the hours a live release waits for its next step don't count the pause. It never touches the 3-way sync, staging's own
    // catch-up from live, orders, payments, email or the Automation switches. Who, when and why are kept; each change is
    // written to git (deliveries/releases/<date>-0-release-pipeline.json) and shows in Pulse while it's on.

    /** What the pause holds: act()'s actions that take in, stage, publish or step on. */
    public const HELD_ACTS = ['approve', 'stage', 'signoff', 'publish', 'urgent', 'schedule', 'next', 'resume'];

    /** The switch: ['on', 'by', 'name', 'at' (UTC Y-m-d H:i:s), 'tz', 'why', 'log' => the last 20 changes, newest last]. */
    public static function pipeline(PDO $pdo): array
    {
        $p = ['on' => false, 'by' => 0, 'name' => '', 'at' => '', 'tz' => '', 'why' => '', 'log' => []];
        try {
            self::ensure($pdo);
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['pipeline_paused']);
            $j = json_decode((string) $st->fetchColumn(), true);
            if (is_array($j)) $p = array_merge($p, array_intersect_key($j, $p));
        } catch (Throwable $e) { error_log('release pipeline: ' . $e->getMessage()); }
        $p['on'] = (bool) $p['on']; $p['by'] = (int) $p['by']; $p['log'] = array_values((array) $p['log']);
        return $p;
    }

    /** '' when the pipeline may move (or $r is the release that turns the pause off); else the line saying why it's held. */
    public static function held(PDO $pdo, ?array $r = null): string
    {
        $p = self::pipeline($pdo);
        if (!$p['on'] || ($r && self::resumesPipeline($pdo, $r))) return '';
        return 'The release pipeline is paused' . ($p['name'] !== '' ? ' by ' . $p['name'] : '') . ($p['at'] !== '' ? ' since ' . gmdate('M j, H:i', (int) strtotime($p['at'] . ' UTC')) . ' UTC' : '')
            . ($p['why'] !== '' ? ' (' . $p['why'] . ')' : '') . ': nothing is taken in, put on staging, published or moved on a step until it\'s resumed on System Configuration → Releases.';
    }

    /** Is it the release that turns the pause off: from git (merged into main), its release.json saying "resumes_pipeline": true? */
    public static function resumesPipeline(PDO $pdo, array $r): bool
    {
        if ((int) ($r['id'] ?? 0) < 1 || !self::fromGitRelease($r)) return false;
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['resumes:' . (int) $r['id']]); return (string) $st->fetchColumn() === '1'; }
        catch (Throwable $e) { return false; }
    }

    /** The ids of the releases that turn the pause off (their buttons aren't greyed while it's on). */
    public static function resumeIds(PDO $pdo): array
    {
        try { return array_map(fn ($k) => (int) substr((string) $k, 8), $pdo->query("SELECT k FROM site_release_settings WHERE k LIKE 'resumes:%' AND v = '1'")->fetchAll(PDO::FETCH_COLUMN)); }
        catch (Throwable $e) { return []; }
    }

    /** Pause the pipeline (a reason of a sentence) or resume it; $by names who for the record ('' looks the person up). */
    public static function setPipeline(PDO $pdo, bool $on, string $why, int $uid, string $tz = '', string $by = ''): string
    {
        self::need('releases.publish');
        $p = self::pipeline($pdo);
        $why = mb_substr(trim(preg_replace('/\s+/', ' ', $why)), 0, 300);
        if ($on && mb_strlen($why) < 10) throw new RuntimeException('Say why it\'s paused (a sentence): it\'s kept with the pause and shown to everyone it holds.');
        if ($on === $p['on']) return $on ? 'The release pipeline is paused already.' : 'The release pipeline is running already.';
        if ($by === '') $by = self::nameOf($pdo, $uid);
        $now = gmdate('Y-m-d H:i:s');
        $tz = preg_match('#^[A-Za-z_]+(/[A-Za-z0-9_+-]+)*$#', $tz) ? $tz : '';
        $moved = 0;
        if (!$on) {   // the hours a live release waits for its next step don't count the pause: its clock moves on by as long
            $secs = $p['at'] !== '' ? max(0, time() - (int) strtotime($p['at'] . ' UTC')) : 0;
            if ($secs > 0) { $st = $pdo->prepare("UPDATE site_releases SET step_at = step_at + INTERVAL ? SECOND WHERE state = 'live' AND step < 3 AND step_at IS NOT NULL"); $st->execute([$secs]); $moved = $st->rowCount(); }
        }
        $log = array_slice(array_merge($p['log'], [['on' => $on, 'by' => $uid, 'name' => $by, 'at' => $now, 'tz' => $tz, 'why' => $why]]), -20);
        $new = ['on' => $on, 'by' => $uid, 'name' => $by, 'at' => $now, 'tz' => $tz, 'why' => $on ? $why : ($why !== '' ? $why : 'Resumed'), 'log' => $log];
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['pipeline_paused', json_encode($new, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        self::recordPipeline($new);
        if ($on) return 'The release pipeline is paused: nothing is taken in, put on staging, published or moved on a step until you resume it. Turn off, Roll back and Withdraw still work.';
        $due = 0; try { $due = (int) $pdo->query("SELECT COUNT(*) FROM site_releases WHERE state = 'scheduled' AND schedule_at <= UTC_TIMESTAMP()")->fetchColumn(); } catch (Throwable $e) {}
        return 'The release pipeline is running again: each release carries on from where it was within 10 minutes' . ($due ? ' (' . $due . ' scheduled while it was paused go live then)' : '') . ($moved ? '; ' . $moved . ' live release' . ($moved === 1 ? '\'s' : 's\'') . ' next step waits as long again as the pause took' : '') . '.';
    }

    /** A person's name for the record ('' becomes "the site" for the job). */
    private static function nameOf(PDO $pdo, int $uid): string
    {
        if ($uid < 1) return 'the site';
        try { $st = $pdo->prepare('SELECT display_name FROM users WHERE id = ?'); $st->execute([$uid]); $n = trim((string) $st->fetchColumn()); if ($n !== '') return mb_substr($n, 0, 80); } catch (Throwable $e) {}
        return 'user #' . $uid;
    }

    /** The switch's record in git, beside the releases' own (never stops anything when git doesn't answer). */
    private static function recordPipeline(array $p): void
    {
        try {
            require_once __DIR__ . '/DocsRepo.php';
            if (!DocsRepo::canSave()) return;
            // named as a release record (DocsRepo::saveRecord): the day's file, git keeps each change
            $res = DocsRepo::saveRecord('deliveries/releases/' . gmdate('Y-m-d', (int) strtotime($p['at'] . ' UTC')) . '-0-release-pipeline.json', json_encode($p, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Release pipeline: ' . ($p['on'] ? 'paused' : 'running') . ' (' . $p['name'] . ')');
            if (empty($res['ok'])) error_log('release pipeline record: ' . ($res['error'] ?? ''));
        } catch (Throwable $e) { error_log('release pipeline record: ' . $e->getMessage()); }
    }

    /** Throws the held line when the pause holds this release. */
    private static function holdCheck(PDO $pdo, ?array $r = null): void
    {
        if (($h = self::held($pdo, $r)) !== '') throw new RuntimeException($h);
    }

    // ---- where things are ---------------------------------------------------------------------------------------------

    private static function liveRoot(): string { return dirname(__DIR__, 2); }

    public static function dir(int $id): string { return dirname(__DIR__) . '/storage/releases/' . $id; }

    /** Staging's site root (it holds website/, app/, trvgo/ as live does), or null when staging isn't set up. */
    private static function stagingRoot(PDO $pdo): ?string
    {
        require_once __DIR__ . '/StagingSite.php';
        if (!StagingSite::isSetUp($pdo)) return null;
        $s = (array) StagingSite::get($pdo, 'setup');
        $L = StagingSite::layout((string) $s['base']);
        return is_dir($L['root']) ? $L['root'] : null;
    }

    // ---- the record ----------------------------------------------------------------------------------------------------

    public static function get(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM site_releases WHERE id = ?'); $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ? self::decode($r) : null;
    }

    /** The newest releases first. */
    public static function all(PDO $pdo, int $limit = 30): array
    {
        self::ensure($pdo);
        return array_map([self::class, 'decode'], $pdo->query('SELECT * FROM site_releases ORDER BY id DESC LIMIT ' . max(1, $limit))->fetchAll(PDO::FETCH_ASSOC));
    }

    private static function decode(array $r): array
    {
        foreach (['files', 'checks', 'log'] as $k) $r[$k] = json_decode((string) ($r[$k] ?? ''), true) ?: [];
        foreach (['id', 'step', 'paused', 'plan_by', 'vetted_by', 'created_by'] as $k) $r[$k] = (int) ($r[$k] ?? 0);
        $r['checks_ok'] = $r['checks_ok'] === null ? null : (bool) (int) $r['checks_ok'];
        return $r;
    }

    private static function save(PDO $pdo, array $r): void
    {
        $cols = ['title', 'why', 'proposals', 'switch_key', 'advance', 'state', 'step', 'step_at', 'paused', 'schedule_at', 'urgent', 'checks_ok', 'tz',
                 'plan_by', 'plan_at', 'staged_at', 'vetted_by', 'vetted_at', 'live_at'];
        $set = []; $vals = [];
        foreach ($cols as $c) { $set[] = "$c = ?"; $vals[] = $r[$c] === null ? null : (is_bool($r[$c]) ? (int) $r[$c] : $r[$c]); }
        foreach (['files', 'checks', 'log'] as $c) { $set[] = "$c = ?"; $vals[] = json_encode($r[$c], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
        $vals[] = $r['id'];
        $pdo->prepare('UPDATE site_releases SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ?')->execute($vals);
        self::summarize($pdo, $r);
    }

    /**
     * The release's read-only summary for staging's Team (the Staging & Release Workers' release-watch step; Tier 4, the IT
     * lane, 2026-12-02: the session manager, for the IT Manager). site_releases is live's own record and is never copied to
     * staging (decisions/0165 §3), and staging reads nothing from git, so live writes this row beside each save and the
     * nightly copy of follows-live tables carries it. It holds no person, no words and no file contents: the release's number,
     * its zip's name, its state, each check's name with passed, failed or not finished, when it went live, when it last
     * changed, and each migration's file name with the data-changing verbs it uses (never its SQL). Never written on
     * staging; a failure here is logged and never stops a release.
     */
    private static function summarize(PDO $pdo, array $r): void
    {
        try {
            require_once __DIR__ . '/Staging.php';
            if (Staging::here()) return;
            $id = (int) ($r['id'] ?? 0); if ($id < 1) return;
            $st = $pdo->prepare('SELECT zip_name, updated_at FROM site_releases WHERE id = ?'); $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC); if (!$row) return;
            $st = $pdo->prepare('SELECT migrations FROM release_summaries WHERE id = ?'); $st->execute([$id]);
            $had = $st->fetchColumn();
            $pdo->prepare('INSERT INTO release_summaries (id, zip_name, state, checks, migrations, live_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE zip_name = VALUES(zip_name), state = VALUES(state), checks = VALUES(checks), migrations = VALUES(migrations), live_at = VALUES(live_at), updated_at = VALUES(updated_at)')
                ->execute([$id, (string) $row['zip_name'], (string) ($r['state'] ?? ''), json_encode(['items' => self::summaryChecks($r)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    is_string($had) && $had !== '' ? $had : self::summaryMigrations($r), $r['live_at'] ?? null, (string) $row['updated_at']]);
        } catch (Throwable $e) { error_log('release summary #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage()); }
    }

    /** Each check's name and verdict (true, false, or null for not finished): never its detail. */
    public static function summaryChecks(array $r): array
    {
        $out = [];
        foreach ((array) ($r['checks']['items'] ?? []) as $i) {
            $n = trim((string) ($i[0] ?? '')); if ($n === '') continue;
            $v = $i[1] ?? null;
            $out[] = [mb_substr($n, 0, 120), $v === true ? true : ($v === false ? false : null)];
        }
        return $out;
    }

    /** Each migration's file name with the data-changing verbs it uses (ReleaseKind::writes), as JSON; null while its files can't be read. */
    private static function summaryMigrations(array $r): ?string
    {
        $ms = self::migrations($r); if (!$ms) return '[]';
        require_once __DIR__ . '/ReleaseKind.php';
        $out = [];
        foreach ($ms as $p) {
            $sql = @file_get_contents(self::dir((int) $r['id']) . '/new/' . $p);
            if (!is_string($sql)) return null;   // not kept (yet): asked again at the next save
            $out[] = [basename($p), ReleaseKind::writes($sql)];
        }
        return json_encode($out, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Pure (#2067 r2e-b): release.json's "more" as the text moreAfter reads ('' for the last part). A string as written; true, a number or
     * a non-empty list kept as "more parts to come" (r2d's "more": true was dropped, so its Live closed #2061 as if it were the last part);
     * false, null, '' or an empty list: no more.
     */
    public static function moreOf($more): string
    {
        if (is_string($more)) return trim($more);
        if (is_array($more)) { $l = array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : '', $more), fn ($x) => $x !== '')); return $l ? implode('; ', $l) : ''; }
        if ($more === true || (is_int($more) && $more > 0)) return 'more parts to come (release.json "more": ' . json_encode($more) . ')';
        return '';
    }

    /** A build that came from git (a Claude build, released through the inbox), not a person's upload. */
    public static function fromGitBuild(array $r): bool
    {
        foreach ((array) ($r['log'] ?? []) as $l) if (str_starts_with((string) ($l['msg'] ?? ''), 'Came from git:')) return true;
        return false;
    }

    private static function note(array &$r, string $msg, int $by): void
    {
        $r['log'][] = ['at' => gmdate('c'), 'by' => $by, 'msg' => $msg];
        if (count($r['log']) > 200) $r['log'] = array_slice($r['log'], -200);
    }

    /** Where it stands, in a line: [text, tone ok|info|bad]. */
    public static function standing(array $r): array
    {
        $st = $r['state'];
        if ($st === 'live' && $r['paused']) return ['Paused at step ' . $r['step'] . ' of 3 (' . self::STEPS[$r['step']] . '): ' . self::lastWord($r), 'bad'];
        if ($st === 'staged' && $r['checks_ok'] && (str_starts_with(self::lastWord($r), 'On staging and its checks passed; the release check') || str_starts_with(self::lastWord($r), 'On staging and its checks passed; the advocates look again')))   // the before-and-after check (Piece 3)
            return ['On staging and its checks passed: the release check is looking again (before and after). It goes on by itself once it passes.', 'info'];
        if ($st === 'vetted' && $r['paused']) return ['Didn\'t go live: ' . self::lastWord($r), 'bad'];   // its migrations failed at publish
        return match ($st) {
            // waiting for its before look: in its own words (asked, not asked yet and why, or staging closed; 2026-11-26)
            'planned' => str_starts_with(self::lastWord($r), 'Waiting for its before look') ? [self::lastWord($r), 'info'] : ['Planned: ' . count($r['files']) . ' files. Approve the plan to go on.', 'info'],
            'approved' => ['Plan approved: put it on staging to check it there.', 'info'],
            'staged' => $r['checks_ok'] ? ['On staging and its checks passed: look at it there, then Publish or Schedule.', 'ok'] : (self::fromGitRelease($r) ? ['On staging, and a check failed: see the checks. A build from git withdraws itself within 10 minutes, and its session sends a fixed one; nothing to do here.', 'bad'] : ['On staging, and a check failed: see the checks. Upload a fixed zip as a new release, or put it on staging again.', 'bad']),
            'vetted' => ['Vetted: ready to publish now or on a schedule.', 'ok'],
            'scheduled' => ['Scheduled for ' . self::when((string) $r['schedule_at'], (string) $r['tz']) . '.', 'info'],
            'live' => $r['step'] >= 3 ? ['Live for everyone' . ($r['switch_key'] === '' ? ' (no switch: all at once)' : '') . '.', 'ok']
                : ['Live at step ' . $r['step'] . ' of 3: ' . self::STEPS[$r['step']] . ($r['advance'] === 'schedule' ? '; the next step comes on schedule.' : '; the next step waits for Publish next step.'), 'ok'],
            'off' => ['Turned off: its switch is off for everyone. Its files are still live; Roll back takes them out.', 'bad'],
            'rolled_back' => ['Rolled back: the previous copy of every file is live again.', 'info'],
            'withdrawn' => [str_starts_with(self::lastWord($r), 'Withdrawn by itself') ? 'Withdrawn by itself: a check on staging failed (its checks, below). Nothing on the live site changed; a fixed build follows.'
                : (str_starts_with(self::lastWord($r), 'Replaced by') ? (string) strtok(self::lastWord($r), ',') . '.' : 'Withdrawn before it went live.'), 'info'],
            default => [$st, 'info'],
        };
    }

    /** The last line of a release's record (its standing's own words; the tests read it). */
    public static function lastWordFor(array $r): string { return self::lastWord($r); }

    private static function lastWord(array $r): string
    {
        $l = end($r['log']);
        return $l ? (string) $l['msg'] : '';
    }

    private static function when(string $utc, string $tz): string
    {
        if ($utc === '') return '';
        try { $z = new DateTimeZone($tz !== '' ? $tz : 'America/Phoenix'); } catch (Throwable) { $z = new DateTimeZone('America/Phoenix'); }
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($z)->format('M j, g:i A T');
    }

    // ---- 1. the upload -------------------------------------------------------------------------------------------------

    /** A path a release may carry: [ok, why not]. */
    public static function pathOk(string $p): array
    {
        if (!preg_match('#^(app|website|trvgo)/[A-Za-z0-9._\-/]+$#', $p) || str_contains($p, '..') || str_contains($p, '//')) return [false, 'not at a real path under app/, website/ or trvgo/'];
        foreach (explode('/', $p) as $seg) {
            if ($seg === '' || $seg[0] === '.') return [false, 'a dotfile (.htaccess, .env): those are delivered by hand, never in a release'];
            if (in_array($seg, self::NEVER_DIRS, true)) return [false, 'a notes folder, never on the server'];
        }
        if (in_array(basename($p), self::NEVER, true)) return [false, 'never delivered'];
        if (str_starts_with($p, 'app/storage/')) return [false, 'app/storage is the site\'s own, never delivered'];
        return [true, ''];
    }

    /** A zip uploaded on the Releases page (the release_zip upload target). Returns what the page shows. */
    public static function fromUpload(PDO $pdo, int $uid, string $zipPath, string $zipName, string $tz = ''): array
    {
        self::need('releases.publish');
        self::ensure($pdo);
        if (!self::$resumeIntake && ($h = self::held($pdo)) !== '') throw new RuntimeException($h . ' Upload it again once it\'s running.');   // nothing taken in while paused
        if (!class_exists('ZipArchive')) throw new RuntimeException('The server\'s PHP can\'t open zips (its zip extension is off). Ask Bluehost to turn it on, or send releases by FTP for now.');
        $z = new ZipArchive();
        if ($z->open($zipPath) !== true) throw new RuntimeException('That isn\'t a zip the server can open. Make it again and upload it.');
        $files = []; $refused = []; $plan = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $n = (string) $z->getNameIndex($i);
            if ($n === '' || str_ends_with($n, '/') || str_starts_with($n, '__MACOSX/')) continue;
            if ($n === 'release.json') { $plan = json_decode((string) $z->getFromIndex($i), true) ?: []; continue; }
            if (!in_array(strtok($n, '/'), self::TOPS, true)) { $refused[] = $n . ' (not under app/, website/ or trvgo/)'; continue; }
            [$ok, $why] = self::pathOk($n);
            if (!$ok) { $refused[] = $n . ' (' . $why . ')'; continue; }
            $files[$n] = $i;
        }
        if ($refused) { $z->close(); throw new RuntimeException('Not taken: ' . implode('; ', array_slice($refused, 0, 6)) . (count($refused) > 6 ? ' and ' . (count($refused) - 6) . ' more' : '') . '. Take them out of the zip and upload it again.'); }
        if (!$files) { $z->close(); throw new RuntimeException('The zip has no files at app/…, website/… or trvgo/….'); }
        if (count($files) > self::MAX_FILES) { $z->close(); throw new RuntimeException('That\'s ' . count($files) . ' files; a release carries at most ' . self::MAX_FILES . '. Split it into smaller releases.'); }
        $title = trim((string) ($plan['title'] ?? '')) ?: preg_replace('/\.zip$/i', '', $zipName);
        $props = $plan['proposals'] ?? '';
        $props = is_array($props) ? implode(', ', array_map('strval', $props)) : (string) $props;
        // "none", "off" or "no" in release.json mean no switch (#108, #109, 2026-11-17: stored as a switch, they stranded the
        // release at Planned); a switch the site doesn't know is checked at its approval, which says why on its card
        $sw = strtolower(trim((string) ($plan['switch'] ?? '')));
        $sw = in_array($sw, ['none', 'off', 'no', 'null', '-'], true) || !preg_match('/^[a-z0-9_]{2,64}$/', $sw) ? '' : $sw;
        $pdo->prepare('INSERT INTO site_releases (title, why, proposals, switch_key, zip_name, tz, state, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, \'planned\', ?, NOW(), NOW())')
            ->execute([mb_substr($title, 0, 160), mb_substr(trim((string) ($plan['why'] ?? '')), 0, 4000), mb_substr($props, 0, 255), $sw, mb_substr($zipName, 0, 190), $tz, $uid ?: null]);
        $id = (int) $pdo->lastInsertId();
        $dir = self::dir($id);
        if (!is_dir($dir . '/new') && !@mkdir($dir . '/new', 0750, true)) throw new RuntimeException('Couldn\'t make the release\'s folder in app/storage.');
        @file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\n");
        $list = [];
        foreach ($files as $n => $i) {
            $data = $z->getFromIndex($i);
            if ($data === false) { $z->close(); throw new RuntimeException('Couldn\'t read ' . $n . ' from the zip.'); }
            $to = $dir . '/new/' . $n;
            if (!is_dir(dirname($to))) @mkdir(dirname($to), 0750, true);
            file_put_contents($to, $data);
            $list[$n] = ['sha' => hash('sha256', $data), 'size' => strlen($data), 'live_was' => self::liveSha($n)];
        }
        $z->close();
        @copy($zipPath, $dir . '/release.zip');
        $r = self::get($pdo, $id);
        $r['files'] = $list;
        $same = array_filter($list, fn ($f) => $f['live_was'] === $f['sha']);
        self::note($r, 'Uploaded ' . $zipName . ': ' . count($list) . ' files' . ($same ? ' (' . count($same) . ' already the same as live)' : '') . '.', $uid);
        self::save($pdo, $r);
        self::record($pdo, $r);
        return ['id' => $id, 'message' => 'Release #' . $id . ' is in: ' . count($list) . ' files. Read its plan and approve it to go on.'];
    }

    private static function liveSha(string $p): ?string
    {
        $f = self::liveRoot() . '/' . $p;
        return is_file($f) ? hash_file('sha256', $f) : null;
    }

    private static function migrations(array $r): array
    {
        return array_values(array_filter(array_keys($r['files']), fn ($p) => preg_match('#^app/migrations/[^/]+\.sql$#', $p)));
    }

    /**
     * #193: the decision note a release cites as carrying Jason's recorded ruling (release.json "ruling": "decisions/0180-….md"), or ''.
     * Pure: the path must be a decisions/ note's own file name.
     */
    public static function rulingCited(array $plan): string
    {
        $v = trim((string) ($plan['ruling'] ?? ''));
        return preg_match('#^decisions/\d{4}[\w.-]*\.md(?:\s*§\s*[\w.]+)?$#u', $v) ? $v : '';
    }

    /**
     * #193: the live releases since $since (UTC) whose files touch the decision tree's rules (app/lib/TeamRunner.php), as "release #N
     * (decisions/NNNN…)"; [] when there are none or when any of them cites no ruling (that change clears the approval, as before).
     */
    public static function rulingsSince(PDO $pdo, string $since): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT * FROM site_releases WHERE state = 'live' AND live_at >= ? ORDER BY id");
        $st->execute([$since !== '' ? $since : '1970-01-01 00:00:00']);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $r = self::decode($row);
            if (!isset($r['files']['app/lib/TeamRunner.php'])) continue;
            $c = self::rulingCited(self::plan($r));
            if ($c === '') return [];
            $out[] = 'release #' . $r['id'] . ' (' . $c . ')';
        }
        return $out;
    }

    /** The release's release.json, read again from its kept zip ([] if there's none). */
    private static function plan(array $r): array
    {
        $f = self::dir((int) $r['id']) . '/release.zip';
        if (!class_exists('ZipArchive') || !is_file($f)) return [];
        $z = new ZipArchive();
        if ($z->open($f) !== true) return [];
        $p = json_decode((string) $z->getFromName('release.json'), true); $z->close();
        return is_array($p) ? $p : [];
    }

    /**
     * Its migrations' own checks (decisions/0145 §6, 0162): add-only, except a drop of a recorded leftover the release
     * names under "removes"; one that changes rows has a "data_reason". Returns [items, first failure or ''].
     */
    private static function migrationChecks(array $r): array
    {
        $migs = self::migrations($r);
        if (!$migs) return [[], ''];
        require_once __DIR__ . '/DbCopies.php';
        require_once __DIR__ . '/SchemaUpkeep.php';
        $dir = self::dir((int) $r['id']) . '/new/';
        $plan = self::plan($r);
        $removes = array_map(fn ($x) => strtolower(trim((string) $x)), (array) ($plan['removes'] ?? []));
        $reason = trim((string) ($plan['data_reason'] ?? ''));
        $known = SchemaUpkeep::removable();
        $mBad = []; $gone = []; $data = [];
        foreach ($migs as $p) {
            $sql = (string) file_get_contents($dir . $p);
            if (preg_match('/\b(DROP\s+(TABLE|COLUMN|INDEX|KEY|DATABASE|VIEW|TRIGGER)|RENAME\s+(TABLE|COLUMN|TO)|TRUNCATE|DELIMITER|CREATE\s+(DEFINER\S*\s+)?PROCEDURE|MODIFY\s+(COLUMN\s+)?\w+|CHANGE\s+(COLUMN\s+)?\w+)\b/i', $sql, $m)) {
                $d = SchemaUpkeep::drops($sql);
                $unasked = array_diff($d['drops'], $removes); $unknown = array_diff($d['drops'], $known);
                if (preg_match('/\b(DELIMITER|CREATE\s+(DEFINER\S*\s+)?PROCEDURE)\b/i', $sql, $mm)) $mBad[] = basename($p) . ' (' . strtoupper($mm[1]) . ')';
                elseif ($d['other'] || !$d['drops']) $mBad[] = basename($p) . ' (' . ($d['other'] ? implode(', ', $d['other']) : strtoupper(preg_replace('/\s+/', ' ', $m[1]))) . ')';
                elseif ($unasked) $mBad[] = basename($p) . ' (drops ' . implode(', ', $unasked) . ', not named under "removes" in release.json)';
                elseif ($unknown) $mBad[] = basename($p) . ' (' . implode(', ', $unknown) . ': not a recorded leftover, so not removed)';
                else $gone = array_merge($gone, $d['drops']);
            }
            if (DbCopies::changesData($sql)) $data[] = basename($p);
        }
        $items = [['Migrations only add', !$mBad, $mBad ? 'Not add-only: ' . implode(', ', $mBad) . '. A removal comes in a later release, of what a rolled-back release left (decisions/0145 §6, 0162).'
            : count($migs) . ' checked' . ($gone ? '; removes recorded leftovers named in release.json: ' . implode(', ', $gone) . ' (each table copied first)' : '')]];
        if ($data) $items[] = ['Data changes have a reason', mb_strlen($reason) >= 10, mb_strlen($reason) >= 10
            ? implode(', ', $data) . ' change rows: ' . mb_substr($reason, 0, 300) . ' (a copy of every table they touch is kept first)'
            : implode(', ', $data) . ' change rows (UPDATE, DELETE or a drop), and release.json has no "data_reason": say why in a sentence and send it again.'];
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        return [$items, $first];
    }

    /**
     * Publish's first step when a release carries migrations (decisions/0162): its migration files go into the live
     * app/migrations and the site's runner runs them now (unthrottled; each copies what it touches first). Those that
     * didn't run are taken out again, so the hourly run never runs them without the release's code. Returns
     * [ok, the paths that ran, what went wrong].
     */
    private static function runMigrationsFirst(PDO $pdo, array $r): array
    {
        require_once __DIR__ . '/DbUpdates.php';
        $dir = self::dir((int) $r['id']) . '/new/'; $root = self::liveRoot(); $placed = []; $ran = [];
        foreach (self::migrations($r) as $p) {
            $sql = (string) file_get_contents($dir . $p);
            if (DbUpdates::ranAlready($pdo, $p, $sql)) { $ran[] = $p; continue; }   // ran on an earlier try of this publish
            $live = $root . '/' . $p;
            if (!is_dir(dirname($live))) @mkdir(dirname($live), 0755, true);
            if (!@copy($dir . $p, $live)) { foreach ($placed as $q) @unlink($root . '/' . $q); return [false, $ran, 'couldn\'t put ' . basename($p) . ' in app/migrations']; }
            $placed[] = $p;
        }
        if (!$placed) return [true, $ran, ''];
        DbUpdates::retry($pdo, $placed);
        $res = DbUpdates::autoRun($pdo, false, 'publish of release #' . $r['id']);
        foreach ($placed as $p) if (in_array(basename($p), $res['ran'], true)) $ran[] = $p;
        $left = array_values(array_diff($placed, $ran));
        if (!$left) return [true, $ran, ''];
        foreach ($left as $p) @unlink($root . '/' . $p);
        $why = $res['failed'] ? implode('; ', array_map(fn ($k, $v) => $k . ' failed: ' . $v, array_keys($res['failed']), $res['failed']))
            : 'an earlier migration waiting on the server failed, so the ones after it wait (see Database updates)';
        return [false, $ran, $why];
    }

    // ---- the actions -----------------------------------------------------------------------------------------------------

    /** One action on a release, from the page or a Pulse case. Returns the line to show. */
    public static function act(PDO $pdo, int $id, string $what, array $a, int $uid): string
    {
        $tz = preg_match('#^[A-Za-z_]+(/[A-Za-z0-9_+-]+)*$#', (string) ($a['tz'] ?? '')) ? (string) $a['tz'] : '';
        if ($id === 0 && in_array($what, ['pipeline', 'resume'], true))   // the release pipeline's switch (the page's card, Pulse's Resume as release:0)
            return self::setPipeline($pdo, $what === 'pipeline', (string) ($a['why'] ?? ''), $uid, $tz, (string) ($a['name'] ?? ''));
        $r = self::get($pdo, $id);
        if (!$r) throw new RuntimeException('That release isn\'t here.');
        if (in_array($what, self::HELD_ACTS, true)) self::holdCheck($pdo, $r);   // the pause holds what takes in, stages, publishes or steps on
        switch ($what) {
            case 'approve': return self::approve($pdo, $r, $a, $uid);
            case 'stage': return self::stage($pdo, $r, $uid);
            case 'signoff': return self::signOff($pdo, $r, $uid);
            case 'publish': if (!self::fromGitRelease($r)) throw new RuntimeException('A zip uploaded on staging goes live with staging\'s own work: Publish ▾ → Preview and publish on the site manager, or System Configuration → Staging. An urgent fix goes straight to live with a reason.');
                return self::publish($pdo, $r, $uid, '');
            case 'urgent': return self::publish($pdo, $r, $uid, trim((string) ($a['reason'] ?? '')));
            case 'schedule': if ($r['state'] !== 'scheduled' && !self::fromGitRelease($r)) throw new RuntimeException('A zip uploaded on staging is scheduled with staging\'s own work: Publish ▾ → Schedule on the site manager.');
                return self::schedule($pdo, $r, (string) ($a['at'] ?? ''), $tz ?: (string) $r['tz'], $uid);
            case 'unschedule': return self::unschedule($pdo, $r, $uid);
            case 'next': return self::nextStep($pdo, $r, $uid, false);
            case 'pause': return self::pause($pdo, $r, $uid, true, 'Paused by hand.');
            case 'resume': return self::pause($pdo, $r, $uid, false, 'Carried on.');
            case 'off': return self::turnOff($pdo, $r, $uid);
            case 'back': return self::rollBack($pdo, $r, $uid);
            case 'withdraw': return self::withdraw($pdo, $r, $uid);
            case 'review': return self::reviewPart($pdo, $r, $a, $uid);
            case 'note': return self::addNote($pdo, $r, (string) ($a['text'] ?? ''), (string) ($a['page'] ?? ''), $uid, (string) ($a['name'] ?? ''));
        }
        throw new RuntimeException('That can\'t be done to a release.');
    }

    /** A note on the release (from the staging bar, while looking): what was seen, on which page. Kept in its record. */
    private static function addNote(PDO $pdo, array $r, string $text, string $page, int $uid, string $name): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if ($text === '') throw new RuntimeException('Write what you saw.');
        $page = preg_match('#^/[^\s]{0,300}$#', $page) ? $page : '';
        self::note($r, 'Note' . ($name !== '' ? ' from ' . $name : '') . ($page !== '' ? ' on ' . $page : '') . ': ' . mb_substr($text, 0, 1000), $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Noted on release #' . $r['id'] . '.';
    }

    // ---- the staging bar: from the live admin to staging and back ---------------------------------------------------------

    /** A signed value: base64url(json) . '.' . base64url(hmac). */
    public static function sign(array $data, string $key): string
    {
        $j = json_encode($data, JSON_UNESCAPED_SLASHES);
        return rtrim(strtr(base64_encode($j), '+/', '-_'), '=') . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $j, $key, true)), '+/', '-_'), '=');
    }

    /** The data of a signed value, if its signature is right and it hasn't run out ('exp'); else null. */
    public static function verify(string $tok, string $key): ?array
    {
        if ($key === '' || !preg_match('/^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $tok, $m)) return null;
        $j = base64_decode(strtr($m[1], '-_', '+/'), true);
        $sig = base64_decode(strtr($m[2], '-_', '+/'), true);
        if ($j === false || $sig === false || !hash_equals(hash_hmac('sha256', $j, $key, true), $sig)) return null;
        $d = json_decode($j, true);
        return is_array($d) && (int) ($d['exp'] ?? 0) >= time() ? $d : null;
    }

    /**
     * Open on staging: the address that takes this staff member onto staging.trvgo.us, past its viewing password, signed in
     * as themselves ('me': staging's copy of their own account and staff login, the default), or as one of the audit's test
     * accounts ('m:<key>' a test member, 's:<key>' a test staff login), or signed out (''), with the staging bar. Good for 10 minutes, once. The bar carries what this person may do with releases.
     */
    public static function enterUrl(PDO $pdo, int $id, string $as, string $to, int $uid, string $name, int $sid = 0): string
    {
        require_once __DIR__ . '/StagingSite.php';
        $k = StagingSite::barKeys($pdo);
        if (!$k) throw new RuntimeException('Staging isn\'t set up: System Configuration → Staging → Set up staging.');
        if (StagingSite::running($pdo)) throw new RuntimeException('Staging is being refreshed: try again once it\'s done (you get an email).');
        if ($id) { $r = self::get($pdo, $id); if (!$r) throw new RuntimeException('That release isn\'t here.'); }
        if (!preg_match('/^(me|[ms]:[a-z0-9-]{2,40})?$/', $as)) $as = 'me';
        if (!preg_match('#^/[A-Za-z0-9/_.\-?=&%]{0,300}$#', $to)) $to = '/';
        $perms = [];
        foreach (array_keys(self::PERMS) as $p) if (self::can($p)[0]) $perms[] = $p;
        if ($id && in_array($r['state'], ['staged', 'vetted', 'scheduled'], true)) {   // the look a sign-off needs
            self::note($r, 'Opened on staging' . ($name !== '' ? ' by ' . $name : '') . '.', $uid);
            self::save($pdo, $r);
        }
        $tok = self::sign(['rel' => $id, 'uid' => $uid, 'sid' => $sid, 'name' => mb_substr($name, 0, 60), 'perms' => $perms, 'as' => $as, 'to' => $to, 'n' => bin2hex(random_bytes(8)), 'exp' => time() + 600], $k[0]);
        return 'https://staging.trvgo.us/stg-enter.php?t=' . rawurlencode($tok);
    }

    /**
     * The release ping (website/api/releases-pull.php) taking builds as the 10-minute job does: only those already merged
     * into main, listed by DocsRepo with the token, nothing from the request. It carries releases.publish for that one call
     * and no other permission, dropped after it even when it throws (the CEO's Tier 4, 2026-11-27: since #314 a web call
     * with no staff session is nobody, and every ping was refused "Sign in with your staff login first").
     */
    public static function asPing(callable $fn)
    {
        self::$grant = ['releases.publish'];
        try { return $fn(); } finally { self::$grant = null; }
    }

    /** Acts for the staging bar with the permissions its token carries (website/api/release-bar.php). */
    public static function actFromBar(PDO $pdo, array $bar, int $id, string $what, array $a): string
    {
        if (!in_array($what, ['note', 'signoff', 'schedule', 'unschedule', 'publish', 'stage', 'withdraw', 'next', 'off', 'back', 'review'], true)) throw new RuntimeException('That isn\'t done from the staging bar: open the release on the live admin.');
        self::$grant = array_values(array_filter((array) ($bar['perms'] ?? []), fn ($p) => isset(self::PERMS[$p])));
        try { return self::act($pdo, $id, $what, $a + ['name' => (string) ($bar['name'] ?? '')], (int) ($bar['uid'] ?? 0)); }
        finally { self::$grant = null; }
    }

    /**
     * What the site manager shows (decisions/0159 §5): its Releases ▾ (on staging now, waiting, live and at which step),
     * the release chosen (or the newest on staging), its line, pages, checks and notes, and its Publish ▾ (Publish now,
     * Schedule, the next step; Turn off and Roll back once it's live), each only where the bar's permissions allow.
     */
    public static function barState(PDO $pdo, int $id, array $perms): array
    {
        self::ensure($pdo);
        $can = fn ($p) => in_array($p, $perms, true);
        $group = fn (string $st) => in_array($st, ['staged', 'vetted'], true) ? 'staging' : (in_array($st, ['planned', 'approved', 'scheduled'], true) ? 'waiting' : 'live');
        $list = [];
        foreach ($pdo->query("SELECT id, title, state, step, switch_key FROM site_releases WHERE state IN ('planned', 'approved', 'staged', 'vetted', 'scheduled', 'live', 'off') ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC) as $x)
            $list[] = ['id' => (int) $x['id'], 'title' => (string) $x['title'], 'state' => self::STATES[$x['state']] ?? $x['state'], 'group' => $group((string) $x['state']),
                       'step' => $x['state'] === 'live' && (string) $x['switch_key'] !== '' ? 'step ' . (int) $x['step'] . ' of 3' : ''];
        $r = $id ? self::get($pdo, $id) : null;
        if (!$r) foreach ($list as $x) if ($x['group'] === 'staging') { $r = self::get($pdo, $x['id']); break; }   // the newest on staging
        if (!$r && $list) $r = self::get($pdo, $list[0]['id']);   // else the newest of all (Jason, 2026-11-13: the bar still showed #18 after #27)
        $seen = [];
        foreach (['job', 'hand'] as $w) { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['git_seen_' . $w]); $seen[$w] = json_decode((string) $st->fetchColumn(), true) ?: null; }
        $base = ['releases' => $list, 'can_upload' => $can('releases.publish') && self::held($pdo) === '', 'git_seen' => $seen, 'now' => time(), 'held' => self::held($pdo)];
        // what's checked out (decisions/0161 §10): the files Claude sessions are writing a release for, shown in Releases ▾
        try { if (is_file(__DIR__ . '/Checkouts.php')) { require_once __DIR__ . '/Checkouts.php'; $base['checkouts'] = Checkouts::forBar(); } } catch (Throwable) {}
        if (!$r) return $base + ['release' => null];
        [$line, $tone] = self::standing($r);
        if (($rl = self::recordLine($pdo, (int) $r['id'])) !== '') $line .= ' ' . $rl;   // its record in git behind it (2026-11-26, #301)
        $notes = array_values(array_map(fn ($l) => ['at' => $l['at'], 'msg' => $l['msg']], array_filter($r['log'], fn ($l) => str_starts_with((string) $l['msg'], 'Note'))));
        $st = $r['state']; $pub = [];   // Publish ▾: [action, label, needs a yes]
        if ($st === 'approved' && $can('releases.publish')) $pub[] = ['stage', 'Put it on staging', 0];
        if (in_array($st, ['staged', 'vetted', 'scheduled'], true) && ($st !== 'staged' || $r['checks_ok']) && self::fromGitRelease($r)) {   // Claude's builds: their own Publish (an upload goes with Publish staging)
            if ($can('releases.publish')) $pub[] = ['publish', 'Publish now', 1];
            if ($can('releases.schedule')) $pub[] = ['schedule', $st === 'scheduled' ? 'Change the time' : 'Schedule', 0];
        }
        if ($st === 'scheduled' && $can('releases.schedule')) $pub[] = ['unschedule', 'Take off the schedule', 0];
        if ($st === 'staged' && $can('releases.publish')) $pub[] = ['stage', $r['checks_ok'] ? 'Put it on staging again' : 'Try staging again', 0];
        // Withdraw from the bar too (Jason, 2026-11-15: #65 failed its checks and could only be withdrawn on the live admin)
        if (in_array($st, ['staged', 'vetted', 'scheduled', 'approved', 'planned'], true) && $can('releases.publish')) $pub[] = ['withdraw', 'Withdraw (it won\'t go live)', 2];
        if ($st === 'live' && $r['step'] < 3 && $r['switch_key'] !== '' && $can('releases.publish')) $pub[] = ['next', $r['step'] === 1 ? 'Next step: a share of members' : 'Next step: everyone', 1];
        if ($st === 'live' && $r['switch_key'] !== '' && $can('releases.turn_off')) $pub[] = ['off', 'Turn off', 2];
        if (in_array($st, ['live', 'off'], true) && $can('releases.rollback')) $pub[] = ['back', 'Roll back', 2];
        if (in_array($st, ['planned', 'approved', 'staged', 'vetted', 'scheduled'], true) && $can('releases.publish')) $pub[] = ['withdraw', 'Withdraw', 2];
        if (self::held($pdo, $r) !== '') $pub = array_values(array_filter($pub, fn ($x) => !in_array($x[0], self::HELD_ACTS, true)));   // paused: only the way back
        return $base + ['release' => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'state' => $st, 'state_name' => self::STATES[$st] ?? $st, 'line' => $line, 'tone' => $tone,
            'group' => $group($st), 'step' => (int) $r['step'], 'switch' => (string) $r['switch_key'], 'pages' => self::pagesOf($r), 'files' => array_keys($r['files']), 'why' => (string) $r['why'],
            'checks' => $r['checks'] ? array_map(fn ($i) => ['name' => $i[0], 'ok' => $i[1], 'detail' => $i[2]], $r['checks']['items']) : [],
            'notes' => array_slice(array_reverse($notes), 0, 20), 'acts' => $pub, 'admin' => 'https://traversence.com/admin/config/releases#rel-' . (int) $r['id'],
            'stale' => in_array($st, ['staged', 'vetted'], true) && self::refreshedSince($pdo, $r),
            'review' => ($rv = self::review($pdo, (int) $r['id'])) === null ? null : array_map(fn ($k, $d) => [$k, $d[0], $d[1], $rv['parts'][$k]['ok'] ?? null, (string) ($rv['parts'][$k]['by'] ?? ''), (string) ($rv['parts'][$k]['note'] ?? '')], array_keys(self::REVIEW_PARTS), self::REVIEW_PARTS),
            'reviewed' => self::reviewed($pdo, (int) $r['id']),
            'replaced' => self::replacedIn($pdo, $r),
            'changes' => self::changes($r),
            'from_git' => self::fromGitRelease($r),
        ]];
    }

    private static function approve(PDO $pdo, array $r, array $a, int $uid): string
    {
        self::need('releases.publish');
        if (!in_array($r['state'], ['planned', 'approved'], true)) throw new RuntimeException('Its plan was approved already.');
        $title = trim((string) ($a['title'] ?? $r['title']));
        if ($title === '') throw new RuntimeException('Give the release a title.');
        $sw = trim((string) ($a['switch'] ?? $r['switch_key']));
        if ($sw !== '' && !preg_match('/^[a-z0-9_]{2,64}$/', $sw)) throw new RuntimeException('A switch\'s key is lower case letters, numbers and _.');
        if ($sw !== '' && !self::switchKnown($r, $sw)) throw new RuntimeException('There\'s no switch "' . $sw . '" on the live site or in this release\'s Switches.php. Leave it empty for a release without one (it goes to everyone at once).');
        $r['title'] = mb_substr($title, 0, 160);
        $r['why'] = mb_substr(trim((string) ($a['why'] ?? $r['why'])), 0, 4000);
        $r['proposals'] = mb_substr(trim((string) ($a['proposals'] ?? $r['proposals'])), 0, 255);
        $r['switch_key'] = $sw;
        $r['advance'] = ($a['advance'] ?? $r['advance']) === 'publish' ? 'publish' : 'schedule';
        $r['state'] = 'approved'; $r['plan_by'] = $uid; $r['plan_at'] = gmdate('Y-m-d H:i:s');
        self::note($r, 'Plan approved' . ($sw !== '' ? ' (switch ' . $sw . ')' : ' (no switch: everyone at once when published)') . ', advancing ' . ($r['advance'] === 'schedule' ? 'on schedule' : 'on Publish next step') . '.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Plan approved. Next: put it on staging.';
    }

    /** Is the switch on the live site already, or added by this release's own Switches.php? */
    private static function switchKnown(array $r, string $key): bool
    {
        require_once __DIR__ . '/Switches.php';
        if (isset(Switches::DEFS[$key])) return true;
        $mine = self::dir((int) $r['id']) . '/new/app/lib/Switches.php';
        return is_file($mine) && str_contains((string) file_get_contents($mine), "'" . $key . "' =>");
    }

    // ---- 2. staging ----------------------------------------------------------------------------------------------------

    private static function stage(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.publish');
        if (!in_array($r['state'], ['approved', 'staged'], true)) throw new RuntimeException($r['state'] === 'planned' ? 'Approve the plan first.' : 'It\'s past staging already.');
        $root = self::stagingRoot($pdo);
        if (!$root) throw new RuntimeException('Staging isn\'t set up: System Configuration → Staging → Set up staging.');
        require_once __DIR__ . '/StagingSite.php';
        if (StagingSite::running($pdo)) throw new RuntimeException('Staging is being refreshed: put it on staging once that\'s done (you get an email).');
        @set_time_limit(300);
        $n = 0;
        foreach ($r['files'] as $p => $f) {
            $to = $root . '/' . $p;
            if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0755, true)) throw new RuntimeException('Couldn\'t make staging\'s folder for ' . $p . '.');
            if (!@copy(self::dir((int) $r['id']) . '/new/' . $p, $to)) throw new RuntimeException('Couldn\'t copy ' . $p . ' to staging.');
            $n++;
        }
        if (function_exists('opcache_reset')) @opcache_reset();
        $r['staged_at'] = gmdate('Y-m-d H:i:s');
        // the environment pre-check (the support queue, step 3): the database answers and the test accounts can sign in, asked again with a
        // back-off; if it still can't be, the release is "couldn't check", never a failure (it isn't withdrawn) and an alert escalates its ticket
        require_once __DIR__ . '/ReleaseEnv.php';
        $env = ReleaseEnv::check($pdo);
        if ($env['state'] === 'couldnt') {
            $words = ReleaseEnv::words($env);
            $r['checks'] = ['ok' => null, 'where' => 'staging', 'at' => gmdate('c'), 'items' => [['Environment pre-check', null, $words]], 'first_fail' => ''];
            $r['checks_ok'] = null; $r['state'] = 'staged';
            self::note($r, 'Put on staging (' . $n . ' files); ' . $words, $uid);
            self::save($pdo, $r); self::record($pdo, $r);
            try { require_once __DIR__ . '/AlertEscalate.php'; AlertEscalate::envAlert($pdo, (int) $r['id'], $env); } catch (Throwable $e) { error_log('release #' . $r['id'] . ' env alert: ' . $e->getMessage()); }
            return 'On staging, but it couldn\'t be checked: ' . $env['why'] . '. It isn\'t withdrawn; put it on staging again when the environment is back.';
        }
        $c = self::checks($pdo, $r, 'staging');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok']; $r['state'] = 'staged';
        self::note($r, 'Put on staging (' . $n . ' files); its checks ' . ($c['ok'] ? 'passed.' : 'found a problem: ' . $c['first_fail'] . '.'), $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return $c['ok'] ? 'On staging, and its checks passed. Look at it on staging.trvgo.us, then Publish or Schedule.' : 'On staging, but a check failed: ' . $c['first_fail'] . '.';
    }

    private static function signOff(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.publish');
        if ($r['state'] !== 'staged') throw new RuntimeException('Put it on staging first.');
        if (!$r['checks_ok']) throw new RuntimeException('Its checks on staging didn\'t pass, so it can\'t be signed off.');
        if (self::refreshedSince($pdo, $r)) throw new RuntimeException('Staging was refreshed from live since it went there, so it isn\'t on staging any more: put it on staging again.');
        if (!self::lookedAt($r)) throw new RuntimeException('Look at it on staging first (Open on staging): a release is signed off only after someone has looked at it there (Jason, 2026-11-13).');
        $r['state'] = 'vetted'; $r['vetted_by'] = $uid; $r['vetted_at'] = gmdate('Y-m-d H:i:s');
        self::note($r, 'Signed off after staging.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Signed off: Publish and Schedule are open now.';
    }

    /**
     * Publish (or Schedule) on a release that's on staging is its sign-off (decisions/0159 §5: the separate Sign it off
     * goes): the same conditions as signOff (its checks passed, staging not refreshed since, someone looked at it there),
     * then vetted, in place, for the action to carry on.
     */
    private static function signedByPublish(PDO $pdo, array &$r, int $uid, string $by): void
    {
        if (!$r['checks_ok']) throw new RuntimeException('Its checks on staging didn\'t pass: put it on staging again, or upload a fixed zip.');
        if (self::refreshedSince($pdo, $r)) throw new RuntimeException('Staging was refreshed from live since it went there, so it isn\'t on staging any more: put it on staging again.');
        if (!self::lookedAt($r)) throw new RuntimeException('Look at it on staging first (Open on staging): a release goes live only after someone has looked at it there (Jason, 2026-11-13).');
        $r['state'] = 'vetted'; $r['vetted_by'] = $uid; $r['vetted_at'] = gmdate('Y-m-d H:i:s');
        self::note($r, 'Signed off by ' . $by . ', after a look on staging.', $uid);
    }

    /**
     * Upload, straight onto staging (decisions/0159 §5): a release just uploaded gets its plan approved as its release.json
     * gives it and goes onto staging, where its checks run; no separate Approve the plan or Put it on staging. When it
     * can't go on yet (staging refreshing, not set up), it waits approved and says why. Returns the line to show.
     */
    public static function straightOn(PDO $pdo, int $id, int $uid): string
    {
        $r = self::get($pdo, $id);
        if (!$r) throw new RuntimeException('That release isn\'t here.');
        // a build that can't go on says why on its card (and in its record for git), never sits silently (#108, #109)
        $why = function (string $msg) use ($pdo, $id, $uid): string { $x = self::get($pdo, $id); $lg = (array) ($x['log'] ?? []); if ($x && (string) ($lg ? ($lg[count($lg) - 1]['msg'] ?? '') : '') !== $msg) { self::note($x, $msg, $uid); self::save($pdo, $x); try { self::record($pdo, $x); } catch (Throwable $e) {} } return $msg; };
        if (self::held($pdo, $r) !== '') return $why('Release #' . $id . ' waits: the release pipeline is paused. It goes on staging once it\'s resumed.');
        try { self::approve($pdo, $r, [], $uid); }
        catch (RuntimeException $e) { return $why('Release #' . $id . ' is in, but its plan needs a look: ' . $e->getMessage() . ' Approve it on System Configuration → Releases.'); }
        try { return 'Release #' . $id . ': ' . self::stage($pdo, (array) self::get($pdo, $id), $uid); }
        catch (RuntimeException $e) { return $why('Release #' . $id . ' is in and approved, but not on staging yet: ' . $e->getMessage() . ' The site tries again every 10 minutes.'); }
    }

    /**
     * Upload from the site manager on staging: the zip the bar's upload kept in staging's own inbox (target release_zip_bar,
     * app/storage/release-inbox/ on staging, which this live server can read: the same hosting account) becomes a release
     * and goes straight onto staging, as the person the bar belongs to with the permissions it carries.
     */
    public static function fromStagingInbox(PDO $pdo, array $bar, string $inbox, string $name, string $tz): array
    {
        if (!preg_match('/^[a-f0-9]{32}\.zip$/', $inbox)) throw new RuntimeException('That upload isn\'t here: upload the zip again.');
        self::holdCheck($pdo);   // nothing taken in while the pipeline is paused
        $root = self::stagingRoot($pdo);
        $f = $root ? $root . '/app/storage/release-inbox/' . $inbox : '';
        if ($f === '' || !is_file($f)) throw new RuntimeException('That upload isn\'t on staging any more: upload the zip again.');
        $name = preg_match('/^[A-Za-z0-9 ._()-]{1,120}\.zip$/', $name) ? $name : 'release.zip';
        self::$grant = array_values(array_filter((array) ($bar['perms'] ?? []), fn ($p) => isset(self::PERMS[$p])));
        try {
            $up = self::fromUpload($pdo, (int) ($bar['uid'] ?? 0), $f, $name, $tz);
            $msg = self::straightOn($pdo, (int) $up['id'], (int) ($bar['uid'] ?? 0));
        } finally { self::$grant = null; @unlink($f); }
        return ['id' => (int) $up['id'], 'message' => $msg];
    }

    /**
     * Builds from git (decisions/0159 §5, Phase 6): each release zip Claude merged into releases/inbox on
     * degraffics/traversence's main is fetched (its bytes checked against git's id), made a release and put straight onto
     * staging, then taken out of the inbox (the history keeps it). Once its checks there pass it goes live by itself
     * (autoPublish), unless its release.json sends it for review: then it waits for the review and its own Publish.
     * Publish staging (StagingPublish) is for what's made on staging: its data and zips uploaded there (decisions/0165
     * correction, Jason 2026-11-15). Run by releases_tick every 10 minutes, and by Check for
     * builds on the site manager. A zip taken before (its git id remembered) is only taken out again. Returns a line each.
     */
    public static function fromGit(PDO $pdo, int $uid = 0, string $by = ''): array
    {
        self::ensure($pdo);
        // one taker at a time (the 10-minute job, Check for builds, the ping from git), so a build is never made twice
        $got = 1; try { $got = (int) $pdo->query("SELECT GET_LOCK('tv_rel_git', 0)")->fetchColumn(); } catch (Throwable $x) { $got = 1; }
        if ($got !== 1) {
            // #2071: the taker holding the lock is looking in git right now, so this run's look counts: the job isn't "quiet" because a ping or Check for builds had the lock
            if (!$uid && $by !== 'ping') { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['git_seen_job', json_encode(['at' => time(), 'found' => 0])]); } catch (Throwable $x) {} }
            return ['Another check is taking builds from git right now: look again in a minute.'];
        }
        try { return self::fromGitLocked($pdo, $uid, $by); }
        finally { try { $pdo->query("SELECT RELEASE_LOCK('tv_rel_git')"); } catch (Throwable $x) {} }
    }

    /** #2067 r3: how many times one build is checked again after its release was withdrawn. */
    public const RECHECK_MAX = 2;

    /**
     * #2067 r3: a build (git blob $sha) already made as release $had: '' when that stands (any state but withdrawn), else the words for checking
     * it again (its release was withdrawn: by a gate's fault or its own checks, it is judged again, as a new release), counted per build.
     */
    public static function recheckOf(PDO $pdo, string $sha, int $had): string
    {
        try {
            $st = $pdo->prepare('SELECT state FROM site_releases WHERE id = ?'); $st->execute([$had]);
            if ((string) $st->fetchColumn() !== 'withdrawn') return '';
            $k = 'gr:' . substr($sha, 0, 37);
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); $n = (int) $st->fetchColumn();
            if ($n >= self::RECHECK_MAX) return '';
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, (string) ($n + 1)]);
            return 'the same build as release #' . $had . ', which was withdrawn: checked again as a new release (#2067 r3; ' . ($n + 1) . ' of ' . self::RECHECK_MAX . ').';
        } catch (Throwable $e) { error_log('release recheck: ' . $e->getMessage()); return ''; }
    }

    private static function fromGitLocked(PDO $pdo, int $uid, string $by): array
    {
        require_once __DIR__ . '/DocsRepo.php';
        $list = DocsRepo::inbox();
        // when the site last looked, and who (the 10-minute job or Check for builds): shown on the site manager, so a job
        // that isn't running shows (2026-11-13: two builds waited for Check for builds)
        $seenKey = $uid ? 'git_seen_hand' : ($by === 'ping' ? 'git_seen_ping' : 'git_seen_job');
        $seen = function (int $found, string $why) use ($pdo, $seenKey) {   // when it looked and what it found; -1 with why when GitHub didn't answer
            try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$seenKey, json_encode(['at' => time(), 'found' => $found] + ($why !== '' ? ['why' => mb_substr($why, 0, 200)] : []))]); } catch (Throwable $e) {}
        };
        // a look that took nothing says why, never silently (2026-11-27: b2-backups-3 waited 55 minutes in the inbox, the job's
        // two runs silent): the Releases page's "looked … (GitHub didn't answer)" and the error log, with GitHub's answer
        if ($list === null) { $why = DocsRepo::$inboxCode ? 'GitHub answered HTTP ' . DocsRepo::$inboxCode . ' for the inbox' : ''; error_log('releases from git (' . $seenKey . '): ' . ($why ?: 'GitHub didn\'t answer the inbox listing')); $seen(-1, $why); }
        else $seen(count($list), '');
        if ($list === null) return !$uid ? [] : (DocsRepo::canSave() ? ['GitHub didn\'t answer: try again in a minute (the site also looks every 10 minutes).'] : ['No GITHUB_DOCS_TOKEN in .env: builds can\'t come from git.']);   // the job stays quiet
        $out = [];
        // the release pipeline paused: every build stays in git's inbox, untouched, except the one that turns the pause off
        $paused = self::held($pdo) !== ''; $waits = [];
        foreach (array_slice($list, 0, 5) as $f) {
            $gk = 'g:' . substr($f['sha'], 0, 38);   // the settings key holds 40 characters
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$gk]);
            $had = (int) $st->fetchColumn();
            if ($paused && $had) { $waits[] = $f['name']; continue; }
            // #2067 r3 (#2090's report-2090-4, move 16687): the same build sent again after the release it made was withdrawn (a gate's fault, since
            // fixed) is checked again as a new release, never answered "already release #N" and left; at most RECHECK_MAX times per build, so a file
            // that can't leave the inbox never loops. Said on the new release and in the answer.
            $again = $had > 0 ? self::recheckOf($pdo, $f['sha'], $had) : '';
            if ($again !== '') { $had = 0; }
            if ($had) { DocsRepo::takeFromInbox($f['path'], $f['sha'], 'Release #' . $had . ': taken from the inbox (it was already in)'); $out[] = $f['name'] . ': already release #' . $had . '.'; continue; }
            $data = DocsRepo::blob($f['sha']);
            if ($data === null) { $out[] = $f['name'] . ': couldn\'t fetch it whole from GitHub; tried again next time.'; $why = 'a build\'s file couldn\'t be fetched: ' . $f['name'] . ', ' . (DocsRepo::$blobWhy ?: 'no answer'); error_log('releases from git (' . $seenKey . '): ' . $why); $seen(-1, $why); continue; }
            $resumes = !empty(self::planOf($data)['resumes_pipeline']);
            if ($paused && !$resumes) { $waits[] = $f['name']; continue; }
            $tmp = tempnam(sys_get_temp_dir(), 'tvrel');
            file_put_contents($tmp, $data);
            $id = 0;
            try {
                self::$resumeIntake = $paused && $resumes;
                try { $up = self::fromUpload($pdo, $uid, $tmp, $f['name'], ''); } finally { self::$resumeIntake = false; }
                $id = (int) $up['id'];
                if ($resumes) { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['resumes:' . $id, '1']); } catch (Throwable $e) { error_log('release #' . $id . ' resumes the pipeline: ' . $e->getMessage()); } }
                try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$gk, (string) $id]); } catch (Throwable $e) { error_log('release from git, remembering ' . $gk . ': ' . $e->getMessage()); }
                $r = self::get($pdo, $id);
                if ($r) { self::note($r, 'Came from git: ' . $f['path'] . ' (git ' . substr($f['sha'], 0, 10) . ').' . ($again !== '' ? ' ' . $again : ''), $uid); self::save($pdo, $r); }
                if ($again !== '') $out[] = $f['name'] . ': ' . $again . ' Release #' . $id . '.';
                // a fixed build withdraws the one it replaces before it's staged, so its files and migrations are clear
                $out = array_merge($out, self::replaceEarlier($pdo, $id, (array) (self::planOf($data)['replaces'] ?? [])));
                // the before-and-after check (Piece 3, P3-2): while it's on, the release waits for its before look first, and
                // BeforeAfter::advance() puts it on staging and decides it (checkedByAdvocates); off, it goes on as always
                $kind = (string) (self::planOf($data)['kind'] ?? '');   // rule 2's low-risk kind it says it is (ReleaseKind proves it at publish)
                if ($kind !== '') { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['kind:' . $id, mb_substr($kind, 0, 20)]); } catch (Throwable $e) {} }
                $wt = self::planOf($data)['ticket'] ?? null;   // its Work ticket (no ticket, no work): where its Tier 4 review is recorded (#188)
                if (is_int($wt) || (is_string($wt) && preg_match('/^#?\d+$/', trim($wt)))) { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $id, (string) (int) ltrim(trim((string) $wt), '#')]); } catch (Throwable $e) {} }
                $more = self::moreOf(self::planOf($data)['more'] ?? '');   // #1126 r5: one part of a multi-release ticket, its later parts named (GaugeTasks::moreAfter)
                if (is_string($more) && trim($more) !== '') { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['more:' . $id, mb_substr(trim($more), 0, 500)]); } catch (Throwable $e) {} }
                $tk = (int) (self::planOf($data)['team_ticket'] ?? 0);   // an agent's release (P3-6, the fence): the Work queue ticket it builds
                if ($tk > 0) { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ticket:' . $id, (string) $tk]); } catch (Throwable $e) {} }
                require_once __DIR__ . '/BeforeAfter.php';
                // #722 (0179 order 2): a release that touches no page needs no browser look: it goes on staging and publishes on its code tests
                $nopage = self::pagelessWhy($pdo, $id) === '';
                if ($nopage) { $out[] = self::straightOn($pdo, $id, $uid); self::passPageless($pdo, $id); $out[] = self::autoPublish($pdo, $id, $uid, self::planHold($data)); if (($w = self::selfWithdraw($pdo, (array) self::get($pdo, $id))) !== '') $out[] = $w; continue; }
                if (($ba = BeforeAfter::begin($pdo, $id, $f['name'], $f['sha'], self::planHold($data), (array) (self::planOf($data)['replaces'] ?? []))) !== '') { $out[] = $ba; continue; }
                $out[] = self::straightOn($pdo, $id, $uid);
                // it stays on staging (decisions/0165 §2: nothing goes live by itself); "review": true also asks for the review
                // approved in chat before it was sent: it goes live by itself once its checks on staging pass, unless its
                // release.json sends it for review (decisions/0165 correction, Jason 2026-11-15)
                $out[] = self::autoPublish($pdo, $id, $uid, self::planHold($data));
                if (($w = self::selfWithdraw($pdo, (array) self::get($pdo, $id))) !== '') $out[] = $w;   // failed on staging: off by itself
            } catch (Throwable $e) {
                $out[] = $f['name'] . ': ' . ($id ? 'release #' . $id . ' made, then stopped: ' : 'not taken: ') . $e->getMessage();
            } finally {
                @unlink($tmp);
                // once it's a release, it leaves the inbox whatever happened next, so it's never made twice
                if ($id) { $t = DocsRepo::takeFromInbox($f['path'], $f['sha'], 'Release #' . $id . ': ' . $f['name'] . ' taken from the inbox onto staging'); if (empty($t['ok'])) $out[] = 'Release #' . $id . ' stays in the inbox for now (' . ($t['error'] ?? '') . '); it won\'t be made again.'; }
            }
        }
        // what waits in git, for the Releases page ("N builds wait in git"), and the line for whoever looked
        try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['git_held', json_encode(['at' => time(), 'names' => $waits], JSON_UNESCAPED_SLASHES)]); } catch (Throwable $e) {}
        if ($waits) $out[] = count($waits) . ' build' . (count($waits) === 1 ? '' : 's') . ' wait' . (count($waits) === 1 ? 's' : '') . ' in git, untouched, while the release pipeline is paused: ' . implode(', ', array_slice($waits, 0, 5)) . '.';
        return array_values(array_filter($out, fn ($l) => $l !== ''));
    }

    /** Does a release zip's release.json send it for review ("review": true; "hold" as before)? */
    private static function planHold(string $zipData): bool
    {
        if (!class_exists('ZipArchive')) return true;   // can't read it: wait, to be safe
        $tmp = tempnam(sys_get_temp_dir(), 'tvhold'); file_put_contents($tmp, $zipData);
        $z = new ZipArchive(); $hold = false;
        if ($z->open($tmp) === true) { $p = json_decode((string) $z->getFromName('release.json'), true); $hold = is_array($p) && (!empty($p['review']) || !empty($p['hold'])); $z->close(); }
        @unlink($tmp);
        return $hold;
    }

    /**
     * A build from git goes live by itself once its checks on staging pass (Jason, 2026-11-13: "I would have already
     * approved it in claude before it got pushed"; kept by decisions/0165's correction, 2026-11-15: "The publish feature
     * is for me to push the changes I make from within staging"). Held ones, failed checks and a
     * refresh in the way leave it on staging, saying why. Returns the line to show.
     */
    /**
     * #722: '' when release $id touches no page (ReleaseKind::pageless on its files and the reach map), else why not. Never for a
     * release a person already has hold of (state other than planned/approved/staged) or when its files can't be read.
     */
    public static function pagelessWhy(PDO $pdo, int $id): string
    {
        try {
            $r = self::get($pdo, $id); if (!$r) return 'no such release';
            require_once __DIR__ . '/ReleaseKind.php'; require_once __DIR__ . '/TeamRunner.php';
            return ReleaseKind::pageless(self::filesOf($r), TeamRunner::backendFiles($pdo));
        } catch (Throwable $e) { return 'couldn\'t be judged: ' . $e->getMessage(); }   // unknown is never "no page": it keeps its look
    }

    /**
     * #722: the release check's item for a release that touches no page: passed on its code tests, no browser look (the release's own
     * staging checks have already passed, or it isn't marked). Its after look is "no visitor view changed", so agentGate and rule 2 read
     * it as any other passed release; the territory holds, Tier 4 and the data rules run as ever.
     */
    private static function passPageless(PDO $pdo, int $id): void
    {
        $r = self::get($pdo, $id); if (!$r || $r['state'] !== 'staged' || !$r['checks_ok']) return;
        require_once __DIR__ . '/BeforeAfter.php';
        $items = array_values(array_filter((array) ($r['checks']['items'] ?? []), fn ($i) => !BeforeAfter::isItem($i[0] ?? '')));
        $items[] = [BeforeAfter::ITEM, true, 'No page touched: it goes live on its code tests, no browser look (#722)'];
        $r['checks'] = ['ok' => true, 'where' => 'staging', 'at' => gmdate('c'), 'items' => $items, 'first_fail' => ''];
        self::note($r, 'The release check: this release touches no page (migrations that add, new or backend-only files, no high-risk territory), so it has no browser look and goes live on its code tests (decisions/0179 order 2, #722).', 0);
        self::save($pdo, $r);
        try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['visitor:' . $id, '[]']); } catch (Throwable $e) {}
    }

    private static function autoPublish(PDO $pdo, int $id, int $uid, bool $hold): string
    {
        $r = self::get($pdo, $id);
        if (!$r) return '';
        if ($hold) return self::sendForReview($pdo, $r, $uid);
        if (self::held($pdo, $r) !== '') {   // paused while it was on its way: it carries on from here once resumed (tick)
            try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['autopub:' . $id, '1']); } catch (Throwable $e) {}
            self::note($r, 'Waits on staging: the release pipeline is paused. It publishes by itself, as it would have, once it\'s resumed.', $uid); self::save($pdo, $r);
            return 'Release #' . $id . ' waits on staging: the release pipeline is paused.';
        }
        if ($r['state'] === 'staged' && $r['checks_ok'] && ($why = self::agentGate($pdo, $r)) !== '') {   // an agent's release: never unchecked (P3-6); its effect reviewed (A7)
            if (str_starts_with($why, self::AGENT_HOLD)) return self::agentHold($pdo, $id, $why);   // A7: the reviews' calls, never the Founder
            if (str_starts_with($why, self::AGENT_BACK)) return $why;   // A7: a review asked for changes: withdrawn, back to the agent
            if (str_starts_with($why, self::FRONT_HOLD)) return self::readyToPublish($pdo, $id, $why, $uid);   // #1126 r2: the switch's front-end hold
            $r = (array) self::get($pdo, $id); self::note($r, 'An agent\'s release waits: ' . $why, $uid); self::save($pdo, $r);
            // #1136 r7 (Jason's tier mandate, #1136 move 7899): only a Tier 5 hold asks the Founder (sendForReview's email); any other wait of an
            // agent's release stays on staging, said on its record, for its agents (#546 emailed him at 00:34 UTC on 2026-12-12 for a CIO review)
            if (!self::agentWaitAsksFounder($why)) return 'Release #' . $id . ' waits on staging: ' . $why;
            return self::sendForReview($pdo, (array) self::get($pdo, $id), $uid);
        }
        if ($r['state'] === 'staged' && $r['checks_ok'] && ($why = self::rule2($pdo, $r)) !== '') {   // 0179: rule 1 and rule 2, when the site keeps them
            $r = (array) self::get($pdo, $id); self::note($r, 'Waits for the daily batch: ' . $why, $uid); self::save($pdo, $r);
            return self::sendForReview($pdo, (array) self::get($pdo, $id), $uid);
        }
        if ($r['state'] !== 'staged' || !$r['checks_ok']) return 'Release #' . $id . ' stays on staging: ' . (self::standing($r)[0]) . '';
        $r['state'] = 'vetted'; $r['vetted_by'] = $uid ?: null; $r['vetted_at'] = gmdate('Y-m-d H:i:s');
        self::note($r, 'Approved in chat before it was sent through git, and its checks on staging passed: publishing by itself.', $uid);
        self::save($pdo, $r);
        try { return 'Release #' . $id . ': ' . self::publish($pdo, $r, $uid, ''); }
        catch (RuntimeException $e) { return self::refusedAtPublish($pdo, $id, $e->getMessage()); }
    }

    /**
     * A release that passed but whose publish was refused (a file changed on live since it was built, its review unfinished,
     * a migration stopped): never left Vetted in silence (#410 and #426, 2026-12-04, #218). Unless its migrations paused it,
     * it goes back to On staging, so the check and Publish still see it as it is. The refusal is said on its record and
     * raised once as a Work-queue ticket in its own ticket's lane, with the way forward (send it again on the live copy).
     */
    public static function refusedAtPublish(PDO $pdo, int $id, string $why): string
    {
        error_log('release #' . $id . ' publish refused: ' . $why);   // the whole reason, kept (the record and ticket carry it cut)
        $r = self::get($pdo, $id);
        // back On staging: nothing re-vets it by itself (autoPublish runs at intake, on a verdict, once retake's guard allows, and
        // for an autopub: key set only while the pipeline is paused), so it never flaps or loops; a new build replaces it
        if ($r && $r['state'] === 'vetted' && !$r['paused']) { $r['state'] = 'staged'; $r['vetted_by'] = null; $r['vetted_at'] = null; }
        if ($r) { self::note($r, 'Passed on staging, but its publish was refused: ' . mb_substr($why, 0, 300) . ' It stays unpublished; a ticket is in the Work queue.', 0); self::save($pdo, $r); }
        $t = 0;
        try {
            require_once __DIR__ . '/GaugeTasks.php';
            $t = self::onItsTicket($pdo, $id, 'pub-refused:' . $id, 'Release #' . $id . ' passed on staging but its publish was refused',
                'Release #' . $id . ($r ? ' (' . (string) $r['zip_name'] . ')' : '') . ': ' . mb_substr($why, 0, 400) . ' Nothing on the live site changed. The way forward: ' . (stripos($why, 'review') !== false ? 'finish its review (UI, UX and Functional) and Publish it, or send it again without "review" (#410, 2026-12-04).' : 'build it again on the live copy and send it, naming the old zip under "replaces" (#426, 2026-12-04).'),
                2, 'system · the release pipeline');
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $id]); $tk = (int) $st->fetchColumn();
            if ($tk > 0 && $t > 0 && $t !== $tk) $pdo->prepare('UPDATE control_gauge_tasks SET parent_id = ? WHERE id = ? AND parent_id IS NULL')->execute([$tk, $t]);   // in its ticket's lane (#2031: said on that ticket itself when it is open)
        } catch (Throwable $e) { error_log('publish refusal #' . $id . ': ' . $e->getMessage()); }
        return 'Release #' . $id . ' passed on staging but its publish was refused: ' . $why . ($t ? ' Task #' . $t . ' in the Work queue.' : '');
    }

    // ---- review (Jason, 2026-11-13): a build sent for review waits on staging until UI, UX and Functional are approved ---

    public const REVIEW_PARTS = ['ui' => ['UI', 'How it looks: layout, type, colours, icons, the phone layout'],
        'ux' => ['UX', 'How it works for a person: the steps, the words, where things are'],
        'fn' => ['Functional', 'It does what it should: buttons, saving, results, nothing broken']];

    /** The review of a release: null when it wasn't sent for review; else ['parts' => [key => ['ok' => bool|null, 'by', 'at', 'note']]]. */
    public static function review(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['rv:' . $id]);
        $v = $st->fetchColumn();
        return $v === false ? null : (json_decode((string) $v, true) ?: ['parts' => []]);
    }

    private static function saveReview(PDO $pdo, int $id, array $rv): void
    {
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['rv:' . $id, json_encode($rv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    /**
     * What a release changes, as short items: [[what, where]]. From release.json's "changes" ([{"what", "where"}] or
     * strings); when it has none, its "why" split into its numbered parts (Jason, 2026-11-15: the review email was one
     * unreadable paragraph on a phone).
     */
    public static function changes(array $r): array
    {
        $out = [];
        foreach ((array) (self::plan($r)['changes'] ?? []) as $c) {
            if (is_string($c) && trim($c) !== '') $out[] = [mb_substr(trim($c), 0, 300), ''];
            elseif (is_array($c) && trim((string) ($c['what'] ?? '')) !== '') $out[] = [mb_substr(trim((string) $c['what']), 0, 300), mb_substr(trim((string) ($c['where'] ?? '')), 0, 200)];
        }
        if ($out) return array_slice($out, 0, 30);
        $why = trim((string) $r['why']);
        if ($why === '') return [];
        $parts = preg_split('/\s*(?:\n\s*|(?<=[.!?])\s+)(?=\(?\d{1,2}[.)]\s)/', $why) ?: [$why];
        foreach ($parts as $p) { $p = trim((string) preg_replace('/^\(?\d{1,2}[.)]\s*/', '', trim($p))); if ($p !== '') $out[] = [mb_strlen($p) > 300 ? mb_substr($p, 0, 297) . '…' : $p, '']; }
        return array_slice($out, 0, 30);
    }

    /** Are all three parts approved (or no review asked)? */
    public static function reviewed(PDO $pdo, int $id): bool
    {
        $rv = self::review($pdo, $id);
        if ($rv === null) return true;
        foreach (array_keys(self::REVIEW_PARTS) as $k) if (($rv['parts'][$k]['ok'] ?? null) !== true) return false;
        return true;
    }

    /**
     * Sent for review: it waits on staging, and the Founder is told (an email, a system one, and the Pulse case) with the
     * way onto staging. There, the site manager's Review takes UI, UX and Functional, each Approve or Needs changes with a
     * note; Publish opens when all three are approved.
     */
    /**
     * The review email's first line. "Its checks passed" only when the before-and-after check passed (ruling 1, 2026-11-28:
     * never said of a release the release check didn't pass); then why it waits for the Founder, from its own record.
     */
    public static function reviewLead(array $r): string
    {
        require_once __DIR__ . '/BeforeAfter.php';
        $ba = 'none'; foreach ((array) ($r['checks']['items'] ?? []) as $i) if (BeforeAfter::isItem($i[0] ?? '')) $ba = $i[1] === true ? 'pass' : ($i[1] === null ? 'unjudged' : 'not');
        $why = ''; foreach (array_reverse((array) ($r['log'] ?? [])) as $l) { $m = (string) ($l['msg'] ?? ''); if (str_starts_with($m, 'Waits for the daily batch: ') || str_starts_with($m, 'An agent\'s release waits: ')) { $why = ' Why it waits for you: ' . rtrim(substr($m, strpos($m, ': ') + 2), '.') . '.'; break; } }
        $id = (int) $r['id'];
        if ($ba === 'pass') return 'Release #' . $id . ' is on staging, its checks passed, and it waits for your review.' . $why;
        if ($ba === 'unjudged') return 'Release #' . $id . ' is on staging and couldn\'t be judged: the before-and-after check tried ' . BeforeAfter::INCOMPLETE_LOOKS . ' times and its test accounts couldn\'t sign in, so nothing was compared. It stays unpublished until you review it or it is sent again; a ticket is with the IT Manager.' . $why;
        return 'Release #' . $id . ' is on staging and waits for your review. ' . ($ba === 'not' ? 'The before-and-after check has not passed it.' : 'Staging\'s own checks passed; the before-and-after check didn\'t run on it.') . $why;
    }

    private static function sendForReview(PDO $pdo, array $r, int $uid): string
    {
        $id = (int) $r['id'];
        self::saveReview($pdo, $id, ['parts' => [], 'asked' => gmdate('c')]);
        self::note($r, 'Sent for review on staging: UI, UX and Functional, then Publish.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        $link = 'https://traversence.com/admin/api/config/releases?action=enter&id=' . $id . '&as=me&to=' . rawurlencode(self::landing($r));   // its own page (FRD §2C)
        try {
            $to = [];
            foreach ($pdo->query("SELECT s.email, u.email AS uemail FROM " . Database::t('staff_accounts') . " s LEFT JOIN users u ON u.id = s.user_id WHERE s.role = 'owner' AND s.status = 'active'")->fetchAll(PDO::FETCH_ASSOC) as $o)
                foreach ([(string) $o['uemail'], (string) $o['email']] as $e) if (filter_var($e, FILTER_VALIDATE_EMAIL) && !str_ends_with($e, '.invalid')) { $to[strtolower($e)] = $e; break; }
            if ($to) {
                require_once __DIR__ . '/Mailer.php';
                require_once __DIR__ . '/DailyReport.php';
                $subject = 'Review release #' . $id . ' on staging: ' . $r['title'];
                $changes = self::changes($r);
                $steps = ['Use it on staging (the button signs you in as you).', 'In the site manager at the top: Review ▸ UI, UX and Functional, each Approve or Needs changes with a note.', 'Then Publish ▾ → Publish now (it opens once all three are approved).'];
                $h = fn ($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
                $li = '';
                foreach ($changes as [$w, $where]) $li .= '<div style="padding:8px 0;border-top:1px solid #EEE3CA;font-size:14px">' . $h($w) . ($where !== '' ? '<div style="font-size:12px;color:#8A7355;margin-top:2px">' . $h($where) . '</div>' : '') . '</div>';
                $ol = ''; foreach ($steps as $i => $st) $ol .= '<div style="padding:6px 0;border-top:1px solid #EEE3CA;font-size:14px"><b style="color:#92400E">' . ($i + 1) . '.</b> ' . $h($st) . '</div>';
                $lead = self::reviewLead($r);
                $body = '<p style="margin:0 6px 10px;font-size:15px">' . $h($lead) . '</p>'
                      . '<p style="margin:0 6px 12px">' . DailyReport::button('Open it on staging', $link) . '</p>'
                      . ($li !== '' ? DailyReport::box('What changes', (string) count($changes), $li) : '')
                      . DailyReport::box('What to do', '', $ol);
                $foot = 'The button stopped working? Open System Configuration → Releases → Open on staging (<a href="https://traversence.com/admin/config/releases" style="color:#92400E">Releases</a>), or write to <a href="mailto:support@traversence.com" style="color:#92400E">support@traversence.com</a>. This email changes nothing by itself.';
                $html = DailyReport::frame($subject, 'Release #' . $id . ' · waiting for your review', (string) $r['title'], $body, $foot);
                $text = $lead . "\n\nOpen it on staging: " . $link
                      . ($changes ? "\n\nWhat changes (" . count($changes) . "):\n" . implode("\n", array_map(fn ($c) => '• ' . $c[0] . ($c[1] !== '' ? ' (' . $c[1] . ')' : ''), $changes)) : '')
                      . "\n\nWhat to do:\n" . implode("\n", array_map(fn ($i, $st) => ($i + 1) . '. ' . $st, array_keys($steps), $steps))
                      . "\n\nThe link stopped working? Open System Configuration → Releases → Open on staging, or write to support@traversence.com.";
                foreach ($to as $e) Mailer::send($e, $subject, $text, null, '', $html);
            }
        } catch (Throwable $e) { error_log('release review email: ' . $e->getMessage()); }
        return 'Release #' . $id . ' is on staging, waiting for your review (UI, UX, Functional).';
    }

    /** One part of a review, from the site manager: approve, or needs changes with a note (kept with the release, in git). */
    private static function reviewPart(PDO $pdo, array $r, array $a, int $uid): string
    {
        self::need('releases.publish');
        $id = (int) $r['id'];
        $rv = self::review($pdo, $id);
        if ($rv === null) throw new RuntimeException('This release wasn\'t sent for review: Publish it when you\'re ready.');
        if (!in_array($r['state'], ['staged', 'vetted'], true)) throw new RuntimeException('It\'s past review: ' . self::standing($r)[0]);
        $k = (string) ($a['part'] ?? '');
        if (!isset(self::REVIEW_PARTS[$k])) throw new RuntimeException('Choose UI, UX or Functional.');
        $ok = !empty($a['ok']);
        $note = trim(mb_substr((string) ($a['text'] ?? ''), 0, 2000));
        if (!$ok && $note === '') throw new RuntimeException('Say what needs changing, so it can be fixed.');
        $who = trim((string) ($a['name'] ?? ''));
        if ($who === '' && $uid > 0) {   // given on the Releases page: the signed-in staff member's name
            try { $q = $pdo->prepare('SELECT COALESCE(NULLIF(s.name, \'\'), u.display_name) FROM ' . Database::t('staff_accounts') . ' s JOIN users u ON u.id = s.user_id WHERE s.user_id = ? LIMIT 1'); $q->execute([$uid]); $who = trim((string) $q->fetchColumn()); } catch (Throwable $x) { $who = ''; }
        }
        $rv['parts'][$k] = ['ok' => $ok, 'by' => $who, 'at' => gmdate('c'), 'note' => $note, 'page' => mb_substr((string) ($a['page'] ?? ''), 0, 200)];
        self::saveReview($pdo, $id, $rv);
        $name = self::REVIEW_PARTS[$k][0];
        self::note($r, 'Review ' . $name . ': ' . ($ok ? 'approved' : 'needs changes') . ($who !== '' ? ' (' . $who . ')' : '') . ($note !== '' ? ': ' . $note : '') . ($rv['parts'][$k]['page'] !== '' ? ' [on ' . $rv['parts'][$k]['page'] . ']' : '') . '.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        if (!$ok) return $name . ': needs changes, noted with the release. The build gets fixed and sent again.';
        return self::reviewed($pdo, $id) ? 'All three approved: Publish is open.' : $name . ' approved.';
    }

    /** Runs $f as the staging bar's person, with the permissions its signed token carries (StagingApi from the site manager). */
    public static function asBar(array $bar, callable $f)
    {
        self::$grant = array_values(array_filter((array) ($bar['perms'] ?? []), fn ($p) => isset(self::PERMS[$p])));
        try { return $f(); } finally { self::$grant = null; }
    }

    /**
     * Check for builds on the live Releases page (Jason, 2026-11-15: a fix waited in git with no way to fetch it from the
     * live admin): takes Claude's builds from git now. A build not sent for review then goes live by itself once its
     * checks on staging pass, as from the 10-minute job.
     */
    public static function pullNow(PDO $pdo, int $uid): string
    {
        self::need('releases.publish');
        $l = self::fromGit($pdo, max(1, $uid));
        return $l ? implode(' ', $l) : 'Nothing waiting in git: every build there is already a release.';
    }

    /** When the site last looked in git for builds, by whom, and what it found: [[who, unix time, found]], newest first. */
    public static function lastLooked(PDO $pdo): array
    {
        $out = [];
        try {
            self::ensure($pdo);
            $names = ['git_seen_job' => 'the 10-minute job', 'git_seen_ping' => 'the ping from git', 'git_seen_hand' => 'Check for builds'];
            $st = $pdo->query("SELECT k, v FROM site_release_settings WHERE k IN ('git_seen_job', 'git_seen_ping', 'git_seen_hand')");
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) { $j = json_decode((string) $v, true) ?: []; $out[] = [$names[$k], (int) ($j['at'] ?? 0), (int) ($j['found'] ?? 0), (string) ($j['why'] ?? '')]; }   // why: '' when GitHub didn't answer
        } catch (Throwable $x) {}
        usort($out, fn ($a, $b) => $b[1] <=> $a[1]);
        return $out;
    }

    /** Check for builds, from the site manager: fromGit now, as the bar's person with its permissions. */
    public static function pullFromBar(PDO $pdo, array $bar): string
    {
        self::$grant = array_values(array_filter((array) ($bar['perms'] ?? []), fn ($p) => isset(self::PERMS[$p])));
        try { self::need('releases.publish'); $l = self::fromGit($pdo, (int) ($bar['uid'] ?? 0)); }
        finally { self::$grant = null; }
        return $l ? implode(' ', $l) : 'No new builds in git: nothing is waiting.';
    }

    /** The staging bar showed this release to someone on staging: that's a look, for its sign-off (once each time it's staged). */
    public static function sawOnStaging(PDO $pdo, int $id, int $uid, string $name): void
    {
        $r = self::get($pdo, $id);
        if (!$r || !in_array($r['state'], ['staged', 'vetted', 'scheduled'], true) || self::lookedAt($r)) return;
        self::note($r, 'Opened on staging' . ($name !== '' ? ' by ' . $name : '') . ' (the staging bar).', $uid);
        self::save($pdo, $r);
    }

    /** Has someone opened it on staging since it was last put there (Open on staging, or the staging bar on it)? */
    private static function lookedAt(array $r): bool
    {
        $since = strtotime((string) $r['staged_at'] . ' UTC');
        foreach ($r['log'] as $l) if (str_starts_with((string) $l['msg'], 'Opened on staging') && strtotime((string) $l['at']) >= $since) return true;
        return false;
    }

    /** Was staging refreshed from live after this release went there (wiping it)? */
    private static function refreshedSince(PDO $pdo, array $r): bool
    {
        require_once __DIR__ . '/StagingSite.php';
        $last = StagingSite::get($pdo, 'last');
        return $last && !empty($last['at']) && !empty($r['staged_at']) && strtotime((string) $last['at']) > strtotime((string) $r['staged_at'] . ' UTC');
    }

    // ---- releases stack on staging (decisions/0165 §2) -------------------------------------------------------------

    /**
     * The releases on staging (its checks ran there), oldest first. $forPublish: only those Publish staging takes, the zips
     * uploaded on staging (the site manager's Upload, System Configuration → Releases); Claude's builds from git go live
     * on their own, or by their own Publish after a review (decisions/0165 correction, Jason 2026-11-15).
     */
    public static function onStaging(PDO $pdo, bool $forPublish = true): array
    {
        self::ensure($pdo);
        $out = [];
        foreach ($pdo->query("SELECT id FROM site_releases WHERE state IN ('staged', 'vetted') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) if ($r = self::get($pdo, (int) $id)) if (!$forPublish || !self::fromGitRelease($r)) $out[] = $r;
        return $out;
    }

    /** Did it come from git (one of Claude's builds, approved in chat)? */
    public static function fromGitRelease(array $r): bool
    {
        foreach ((array) $r['log'] as $l) if (str_starts_with((string) ($l['msg'] ?? ''), 'Came from git')) return true;
        return false;
    }

    /** A release's files a later release on staging changes again: [path => the later release's id] ("replaced by #57"). */
    public static function replacedIn(PDO $pdo, array $r): array
    {
        $out = [];
        if (!in_array($r['state'], ['staged', 'vetted'], true)) return $out;
        foreach (self::onStaging($pdo, false) as $x) if ((int) $x['id'] > (int) $r['id']) foreach (array_keys($x['files']) as $p) if (isset($r['files'][$p])) $out[$p] = (int) $x['id'];
        return $out;
    }

    /**
     * One part of Publish for a release on staging, run by StagingPublish in order across every release on staging:
     * 'migrations' (its own, first; 0162), 'files' (each file's live copy kept, then renamed into place; it's live), or
     * 'checks' (on live, then step 1 of its switch; returns '' when they pass, else the failure). Throws on a failure that
     * stops the publish. Its review (when asked) and its checks on staging must have passed; the look on staging is the
     * whole of staging's (Publish is the sign-off).
     */
    public static function publishPart(PDO $pdo, int $id, int $uid, string $part, string $pub): string
    {
        self::need('releases.publish');
        $r = self::get($pdo, $id);
        if (!$r) throw new RuntimeException('Release #' . $id . ' isn\'t here.');
        if ($part === 'migrations') {
            if (!in_array($r['state'], ['staged', 'vetted'], true)) return '';
            if (!$r['checks_ok']) throw new RuntimeException('Release #' . $id . '\'s checks on staging didn\'t pass.');
            if (!self::reviewed($pdo, $id)) throw new RuntimeException('Release #' . $id . ' waits for its review (UI, UX and Functional).');
            if (!self::migrations($r)) return '';
            [, $mFail] = self::migrationChecks($r);
            if ($mFail !== '') throw new RuntimeException('Release #' . $id . ': ' . $mFail);
            [$ok, $ran, $why] = self::runMigrationsFirst($pdo, $r);
            self::note($r, 'Publish of staging (' . $pub . '): its migrations ' . ($ok ? 'ran first' : 'stopped: ' . $why) . ($ran ? ' (' . implode(', ', array_map('basename', $ran)) . ')' : '') . '.', $uid);
            self::save($pdo, $r); self::record($pdo, $r);
            if (!$ok) throw new RuntimeException('Release #' . $id . '\'s migrations stopped: ' . $why . '. No file went live.');
            return '';
        }
        if ($part === 'files') {
            if ($r['state'] === 'live') return '';   // carried on after a stop: already done
            if (!in_array($r['state'], ['staged', 'vetted'], true)) return '';
            $r['state'] = 'vetted'; $r['vetted_by'] = $uid ?: null; $r['vetted_at'] = gmdate('Y-m-d H:i:s');
            $also = [];   // what the releases before it in this publish wrote
            foreach ($pdo->query("SELECT id FROM site_releases WHERE state = 'live' AND id < " . (int) $id . " ORDER BY id DESC LIMIT 40")->fetchAll(PDO::FETCH_COLUMN) as $o) {
                $x = self::get($pdo, (int) $o);
                if (!$x || !array_filter($x['log'], fn ($l) => str_contains((string) $l['msg'], '(' . $pub . ')'))) continue;
                foreach ($x['files'] as $fp => $ff) $also[$fp][] = (string) $ff['sha'];
            }
            self::goLive($pdo, $r, $uid, '', 'Published with all of staging (' . $pub . ')', [], $also);
            self::save($pdo, $r); self::record($pdo, $r);
            return '';
        }
        if ($part === 'checks') {
            if ($r['state'] !== 'live') return '';
            $c = self::checks($pdo, $r, 'live');
            $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
            if (!$c['ok']) { $r['paused'] = 1; self::note($r, 'A check on live failed: ' . $c['first_fail'] . '. Paused: Turn off or Roll back is your call.', 0); self::alert($pdo, $r, $c['first_fail']); }
            self::save($pdo, $r); self::record($pdo, $r);
            return $c['ok'] ? '' : 'Release #' . $id . ': ' . $c['first_fail'];
        }
        throw new RuntimeException('Not a part of Publish.');
    }

    // ---- the checks ----------------------------------------------------------------------------------------------------

    /**
     * The release's checks, on staging (before) or live (after each step): every PHP file parses; migrations only add; on
     * staging its migrations run there; its pages and the home page answer without a server error; no new fatal errors
     * in the site's error logs while they were asked. ['ok', 'where', 'at', 'items' => [[name, ok true|false|null, detail]], 'first_fail'].
     */
    public static function checks(PDO $pdo, array $r, string $where): array
    {
        $items = [];
        $dir = self::dir((int) $r['id']) . '/new/';
        // PHP that doesn't parse
        $bad = [];
        foreach (array_keys($r['files']) as $p) {
            if (!str_ends_with($p, '.php')) continue;
            try { token_get_all((string) file_get_contents($dir . $p), TOKEN_PARSE); } catch (Throwable $e) { $bad[] = $p . ' line ' . $e->getLine() . ': ' . $e->getMessage(); }
        }
        $php = count(array_filter(array_keys($r['files']), fn ($p) => str_ends_with($p, '.php')));
        $items[] = ['PHP files parse', !$bad, $bad ? implode('; ', array_slice($bad, 0, 3)) : $php . ' checked'];
        // migrations: add-only (or a recorded leftover's removal), a reason for a data change, nothing the runner can't run.
        // On staging only: on live they ran as Publish's first step (decisions/0162).
        $migs = self::migrations($r); $mFail = '';
        if ($where === 'staging' && $migs) { [$mItems, $mFail] = self::migrationChecks($r); $items = array_merge($items, $mItems); }
        if ($where === 'staging' && $migs && $mFail === '') {
            [$ok, $detail] = self::runStagingMigrations($pdo);
            $items[] = ['Migrations ran on staging', $ok, $detail];
        }
        // pages answer, and the error logs stay quiet while they're asked
        $base = $where === 'staging' ? 'https://staging.trvgo.us' : 'https://traversence.com';
        $root = $where === 'staging' ? self::stagingRoot($pdo) : self::liveRoot();
        $auth = $where === 'staging' ? self::checkLogin($pdo) : null;
        $urls = self::pagesOf($r);
        $logs = $root ? self::errorLogs($root, $r) : [];
        $sizes = []; foreach ($logs as $f) $sizes[$f] = (int) @filesize($f);
        $answers = [];
        foreach ($urls as $u) { [$code, $body, $loc] = self::fetch($base . $u, $auth); $answers[] = [$u, $code, $body, $loc]; }
        $smoke = self::smokeItem($answers, (string) parse_url($base, PHP_URL_HOST));
        if ($smoke[1] === null && strpos((string) $smoke[2], 'Couldn\'t check') === 0 && !empty($r['zip_name'])) {   // r5i: name the automatic Support read of this release, with its Go/No-go once read
            require_once __DIR__ . '/ReleaseWatch.php'; $smoke = self::smokeItem($answers, (string) parse_url($base, PHP_URL_HOST), ReleaseWatch::supportRead((string) $r['zip_name']));   // supportRead never throws: GitHub unreadable reads ''
        }
        $items[] = $smoke;
        clearstatcache();
        $fatal = []; $warn = 0;
        foreach ($sizes as $f => $was) {
            $now = (int) @filesize($f);
            if ($now <= $was) continue;
            $h = @fopen($f, 'rb'); if (!$h) continue;
            fseek($h, $was); $new = (string) fread($h, min(200000, $now - $was)); fclose($h);
            foreach (explode("\n", $new) as $l) {
                if (preg_match('/PHP (Fatal|Parse) error/i', $l)) $fatal[] = trim(mb_substr(preg_replace('/^\[[^\]]+\]\s*/', '', $l), 0, 220));
                elseif (preg_match('/PHP (Warning|Deprecated)/i', $l)) $warn++;
            }
        }
        // #740 (Jason, 2026-12-03): a release is blocked only by failures in what its own code touches. A fatal that names a file this release
        // doesn't carry isn't its doing: it goes to the audit as a ticket naming this release, never a block.
        [$fatal, $outside] = self::scopeFatals($fatal, array_keys($r['files']));
        if ($outside) {
            try {
                require_once __DIR__ . '/BeforeAfter.php'; $aud = [];
                foreach (array_slice(array_unique($outside), 0, 10) as $l) $aud['log:' . substr(md5(preg_replace('/[\d:\-]{6,}/', '', $l)), 0, 12)] = ['page' => 'error log', 'what' => $l, 'cause' => 'a file this release doesn\'t carry', 'owner' => 'release-qa-lead'];
                BeforeAfter::auditTickets($pdo, (int) $r['id'], $aud);
            } catch (Throwable $e) { error_log('release #' . $r['id'] . ', out-of-scope log findings: ' . $e->getMessage()); }
        }
        $items[] = ['No new fatal errors in the logs', !$fatal, $fatal ? implode(' · ', array_slice(array_unique($fatal), 0, 3)) : ($warn ? $warn . ' warning' . ($warn === 1 ? '' : 's') . ' (not blocking)' : count($sizes) . ' logs read') . ($outside ? ($fatal ? '; ' : ' · ') . count(array_unique($outside)) . ' in files this release doesn\'t carry, passed to the audit (not blocking)' : '')];
        // the before-and-after look is no longer a gate (the support queue, step 3, 2026-12-18): the smoke check above, the access check and
        // the held-names check (decisions/0066) stand in for it. A look's findings off the page still go to the daily audit, never a block.
        if ($where === 'staging') {
            try {
                require_once __DIR__ . '/ReleaseGate.php';
                $newCode = []; $root = self::liveRoot();
                foreach (array_keys($r['files']) as $p) { if (str_starts_with($p, 'app/migrations/')) continue; $c = @file_get_contents($dir . $p); if ($c !== false) $newCode[$p] = $c; }
                $items = array_merge($items, ReleaseGate::items($pdo, $newCode, function (string $p) use ($root) { $c = @file_get_contents($root . '/' . $p); return $c === false ? null : $c; }));
            } catch (Throwable $e) { error_log('release #' . $r['id'] . ' gate: ' . $e->getMessage()); $items[] = ['Access and held names', null, 'Couldn\'t be read (' . mb_substr($e->getMessage(), 0, 100) . '): not counted as a failure']; }
        }
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        if ($where === 'staging') {   // the line the agents' gate and rule 2 read as the release check
            require_once __DIR__ . '/BeforeAfter.php'; require_once __DIR__ . '/ReleaseGate.php';
            $unjudged = count(array_filter($items, fn ($i) => $i[1] === null && in_array($i[0], array_merge(ReleaseGate::SMOKE_ITEMS, ['Access: no guard loosened', 'Held names (0066): none added']), true)));
            $items[] = [BeforeAfter::ITEM, $first !== '' ? false : ($unjudged ? null : true), $first !== '' ? 'Stopped by a check above' : ReleaseGate::RETIRED];
        }
        return ['ok' => $first === '', 'where' => $where, 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first];
    }

    /**
     * The pages a release touches, as addresses: its own first (its website/*.php that aren't endpoints, then each page its
     * release.json's "changes" names in "where" on this site), then the home and FAQ pages (Jason's FRD §2C, 2026-12-02:
     * "direct preview and deep links to the affected view or route for a staged release"; #383's reviews all read "[on /]").
     */
    private static function pagesOf(array $r): array { return self::pages($r); }

    /** pagesOf for the Releases page and the review email: the release's own pages first, then / and /faq.php (at most 25). */
    public static function pages(array $r): array
    {
        $own = [];
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
            if (!preg_match('#^website/(.+\.php)$#', $p, $m)) continue;
            if (preg_match('#(^|/)(api|includes|_[a-z]+)/#', $m[1]) || preg_match('#(^|/)api\.php$#', $m[1])) continue;   // endpoints aren't pages: admin/api.php answers JSON (#410's review email opened staging on it, 2026-12-04; tools/page-audit/reach.py's NOT_PAGE says the same)
            $own[] = '/' . preg_replace('#(^|/)index\.php$#', '$1', $m[1]);
        }
        try { foreach (self::changes($r) as [, $where]) if (($p = self::pathOf((string) $where)) !== '') $own[] = $p; } catch (Throwable $x) {}
        return array_slice(array_values(array_unique(array_merge($own, ['/', '/faq.php']))), 0, 25);
    }

    /** A "where" as a path on this site ('' when it's elsewhere): https://traversence.com/admin/config/control#cb-wq → /admin/config/control. */
    public static function pathOf(string $where): string
    {
        $where = trim($where); if ($where === '') return '';
        if (preg_match('#^https?://(www\.)?traversence\.com(/[^\s]*)?$#i', $where, $m)) $where = $m[2] ?? '/';
        if (!str_starts_with($where, '/') || str_starts_with($where, '//')) return '';
        $where = (string) preg_replace('/#.*$/', '', $where);
        return preg_match('#^/[A-Za-z0-9/_.\-?=&%]{0,300}$#', $where) ? $where : '';
    }

    /** The page a release opens on, on staging: the first page it changes (the home page only when it changes none). */
    public static function landing(array $r): string { return self::pages($r)[0] ?? '/'; }

    /**
     * #740, pure: split fatal log lines into [the release's, outside its scope]. A line is outside only when it names a .php file ("in /path/x.php")
     * and no file the release carries has that name; a line naming no file stays the release's.
     */
    public static function scopeFatals(array $lines, array $files): array
    {
        $mine = array_map(fn ($p) => strtolower(basename((string) $p)), $files); $in = []; $out = [];
        foreach ($lines as $l) {
            if (preg_match_all('#(?:in|at) (/[^\s:()]+\.php)#i', (string) $l, $m) && $m[1] && !array_intersect(array_map(fn ($p) => strtolower(basename($p)), $m[1]), $mine)) $out[] = $l; else $in[] = $l;
        }
        return [$in, $out];
    }

    private static function errorLogs(string $root, array $r): array
    {
        $dirs = ['website', 'website/admin', 'website/api'];
        foreach (array_keys($r['files']) as $p) if (str_starts_with($p, 'website/')) $dirs[] = dirname($p);
        $out = [];
        foreach (array_unique($dirs) as $d) { $f = $root . '/' . $d . '/error_log'; $out[] = $f; }
        return $out;
    }

    private static function fetch(string $url, ?array $auth): array
    {
        require_once __DIR__ . '/StagingGate.php'; if (($w = StagingGate::hold($url, 'a release check')) !== null) return [0, $w, ''];   // staging itself always goes; live's pages from staging don't
        $ch = curl_init($url);
        $loc = '';
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
              CURLOPT_USERAGENT => 'Traversence release check', CURLOPT_HTTPHEADER => ['X-Tv-Check: release'],
              CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9)); return strlen($h); }];   // where a redirect goes (smokeItem: a sign-in is no answer)
        if ($auth) { $o[CURLOPT_USERPWD] = $auth[0] . ':' . $auth[1]; $o[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC; }
        curl_setopt_array($ch, $o);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($body) ? $body : '', $loc];
    }

    /**
     * The smoke check's "Pages answer" line from what each page gave: [[page, HTTP code, body, Location]] (ticket #2271, 2026-12-18: the blank Support page of
     * releases #789-#791 passed because /admin/backoffice/support answered 302 to sign-in and a redirect counted as "pages answer").
     * false: a server error or a fatal in the page. null ("couldn't check", never a pass): the server couldn't reach the site, or a page sent the check to
     * sign-in (a redirect to a login page, or 401/403 on an admin page): this check has no sign-in on live, so a signed-in read of those pages
     * (live-read.yml "support" and the done_when tool of the release's map) is what judges them. true only when every page really answered.
     * Pure: no network.
     */
    public static function smokeItem(array $answers, string $host, string $read = ''): array
    {
        $fails = []; $silent = 0; $gated = []; $ok = 0;
        foreach ($answers as [$u, $code, $body, $loc]) {
            $code = (int) $code; $body = (string) $body; $loc = (string) $loc;
            if ($code === 0) { $silent++; continue; }
            if ($code >= 500 || preg_match('/<b>(Fatal|Parse) error<\/b>|PHP (Fatal|Parse) error|Fatal error: Uncaught/i', $body)) { $fails[] = $u . ' (' . $code . ')'; continue; }
            if (($code >= 300 && $code < 400 && preg_match('#(^|/)(admin/)?(login|signin|sign-in)(\.php)?(\?|/|$)#i', (string) parse_url($loc, PHP_URL_PATH)))
                || (in_array($code, [401, 403], true) && str_starts_with($u, '/admin'))) { $gated[] = $u . ' (' . $code . ')'; continue; }
            $ok++;
        }
        $n = count($answers);
        if ($fails || ($silent && $silent < $n)) return ['Pages answer', false, 'Server errors: ' . implode(', ', array_slice(array_merge($fails, $silent ? [$silent . ' gave no answer'] : []), 0, 5))];
        if ($n && $silent === $n) return ['Pages answer', null, 'The server couldn\'t reach ' . $host . ' to ask (not counted as a failure; the error logs below still are)'];
        if ($gated) return ['Pages answer', null, 'Couldn\'t check ' . count($gated) . ' page' . (count($gated) === 1 ? '' : 's') . ' (' . implode(', ', array_slice($gated, 0, 4)) . '): sent to sign-in, which is not an answer; this check has no sign-in on live, so the signed-in read of them judges them: the automatic support-live-read.yml run (#2271) reads each page the release\'s Done-when names and records Go or No-go per item on its ticket' . ($read !== '' ? ' (' . $read . ')' : ' (its run is named for this release on https://github.com/degraffics/traversence/actions/workflows/support-live-read.yml)') . ($ok ? '; ' . $ok . ' other page' . ($ok === 1 ? '' : 's') . ' answered' : '')];
        return ['Pages answer', true, $n . ' pages answered on ' . $host];
    }

    /**
     * The checks' own sign-in on staging: a second line in its viewing-password file, its password kept here on the live
     * server only (never shown). Put back if a new viewing password rewrote the file.
     */
    public static function checkLogin(PDO $pdo): ?array   // public for Check the way in (StagingSite::checkWayIn)
    {
        require_once __DIR__ . '/StagingSite.php';
        $s = (array) StagingSite::get($pdo, 'setup');
        if (empty($s['base'])) return null;
        $f = StagingSite::layout((string) $s['base'])['htpasswd'];
        $st = $pdo->prepare("SELECT v FROM site_release_settings WHERE k = 'check_pw'"); $st->execute();
        $pw = (string) $st->fetchColumn();
        if ($pw === '') { $pw = bin2hex(random_bytes(18)); $pdo->prepare("REPLACE INTO site_release_settings (k, v) VALUES ('check_pw', ?)")->execute([$pw]); }
        $lines = is_file($f) ? (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $have = null;
        foreach ($lines as $l) if (str_starts_with($l, self::CHECK_USER . ':')) $have = substr($l, strlen(self::CHECK_USER) + 1);
        if ($have === null || !password_verify($pw, $have)) {
            $lines = array_values(array_filter($lines, fn ($l) => !str_starts_with($l, self::CHECK_USER . ':')));
            $lines[] = self::CHECK_USER . ':' . password_hash($pw, PASSWORD_BCRYPT);
            $tmp = $f . '.new-' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, implode("\n", $lines) . "\n") !== false) { @chmod($tmp, 0644); @rename($tmp, $f); }
        }
        return [self::CHECK_USER, $pw];
    }

    /** Asks staging to run the migrations waiting in its app/migrations (website/api/staging-updates.php, staging only). */
    private static function runStagingMigrations(PDO $pdo): array
    {
        require_once __DIR__ . '/StagingSite.php';
        $s = (array) StagingSite::get($pdo, 'setup');
        $env = StagingSite::readEnvFile(StagingSite::layout((string) $s['base'])['env']);
        $tok = (string) ($env['HEALTH_TOKEN'] ?? '');
        if ($tok === '') return [false, 'Staging has no HEALTH_TOKEN in its .env: press Set up staging again.'];
        $auth = self::checkLogin($pdo);
        require_once __DIR__ . '/StagingGate.php'; if (($w = StagingGate::hold('https://staging.trvgo.us/api/staging-updates.php', 'staging\'s migrations')) !== null) return [false, $w];   // a call to staging itself: always goes
        $ch = curl_init('https://staging.trvgo.us/api/staging-updates.php');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_TIMEOUT => 240,
            CURLOPT_HTTPHEADER => ['X-Health-Token: ' . $tok], CURLOPT_USERPWD => $auth[0] . ':' . $auth[1], CURLOPT_HTTPAUTH => CURLAUTH_BASIC]);
        $body = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = json_decode($body, true);
        if ($code !== 200 || !is_array($j)) return [false, 'Staging didn\'t run them (HTTP ' . ($code ?: 'no answer') . ').'];
        $failed = (array) ($j['failed'] ?? []);
        if ($failed) return [false, implode('; ', array_map(fn ($k, $v) => $k . ': ' . $v, array_keys($failed), $failed))];
        $ran = (array) ($j['ran'] ?? []);
        return [true, $ran ? 'Ran ' . implode(', ', $ran) : 'Nothing waiting (run already)'];
    }

    // ---- 3. live ---------------------------------------------------------------------------------------------------------

    private static function publish(PDO $pdo, array $r, int $uid, string $urgent): string
    {
        self::need('releases.publish');
        if ($urgent !== '') {
            if (mb_strlen($urgent) < 10) throw new RuntimeException('Say why it can\'t wait (a sentence): it\'s recorded with the release.');
            if (!in_array($r['state'], ['planned', 'approved', 'staged', 'vetted', 'scheduled'], true)) throw new RuntimeException('It\'s gone out already.');
        } elseif (!self::reviewed($pdo, (int) $r['id'])) {
            throw new RuntimeException('Its review isn\'t finished: UI, UX and Functional each need Approve (site manager → Review).');
        } elseif ($r['state'] === 'staged') {
            self::signedByPublish($pdo, $r, $uid, 'Publish');   // the look on staging was the review; Publish is the sign-off (decisions/0159 §5)
        } elseif (!in_array($r['state'], ['vetted', 'scheduled'], true)) {
            throw new RuntimeException('Publish opens once it\'s on staging, its checks passed and someone has looked at it there.');
        }
        @set_time_limit(300);
        $dir = self::dir((int) $r['id']); $root = self::liveRoot();
        // a live file changed since the release was built (another upload, another release): never written over unseen
        $moved = [];
        foreach ($r['files'] as $p => $f) { $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        if ($moved && $urgent === '') throw new RuntimeException('Changed on the live site since this release was built: ' . implode(', ', array_slice($moved, 0, 5)) . (count($moved) > 5 ? ' and ' . (count($moved) - 5) . ' more' : '') . '. Nothing was published: rebuild the release on the live copy (upload it again as a new release).');
        if ($moved) self::note($r, 'Published over files changed on live since it was built (urgent): ' . implode(', ', array_slice($moved, 0, 5)) . '.', $uid);
        // its migrations first, before any file goes live (Jason, 2026-11-14; decisions/0162): they ran on staging, each
        // copies what it touches first, and a failure stops the publish here with nothing else changed
        $migs = self::migrations($r); $ranNow = [];
        if ($migs) {
            [, $mFail] = self::migrationChecks($r);
            if ($mFail !== '') throw new RuntimeException('Not published: ' . $mFail);
            [$ok, $ranNow, $why] = self::runMigrationsFirst($pdo, $r);
            if (!$ok) {
                $r['paused'] = 1;
                if ($r['state'] === 'scheduled') { $r['state'] = 'vetted'; $r['schedule_at'] = null; }   // not tried again every 10 minutes
                if ($r['state'] === 'staged') $r['state'] = 'vetted';
                $msg = 'Not published: its migrations run first, and ' . $why . '.' . ($ranNow ? ' Ran before it stopped: ' . implode(', ', array_map('basename', $ranNow)) . ' (a copy of what ' . (count($ranNow) === 1 ? 'it' : 'they') . ' touched is on System Configuration → Database updates).' : '')
                     . ' No file went live. Send a fixed release, or Publish again once the cause is fixed: it tries them again.';
                self::note($r, $msg, $uid); self::save($pdo, $r); self::record($pdo, $r);
                throw new RuntimeException($msg);
            }
        }
        $n = self::goLive($pdo, $r, $uid, $urgent, '', $ranNow);
        $c = self::checks($pdo, $r, 'live');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
        require_once __DIR__ . '/ReleaseGate.php';
        $smoke = !$c['ok'] && ReleaseGate::smokeFailed($c);   // the pages it changed give a server error: it rolls back by itself, no person needed (the support queue, step 3)
        if (!$c['ok']) { $r['paused'] = 1; self::note($r, 'A check on live failed: ' . $c['first_fail'] . '.' . ($smoke ? ' Its smoke check failed, so it is rolling back by itself.' : ' Paused: Turn off or Roll back is your call.'), 0); self::alert($pdo, $r, $c['first_fail']); }
        self::save($pdo, $r); self::record($pdo, $r);
        if ($smoke) { $rb = self::autoRollBack($pdo, (int) $r['id']); return 'Published, but its smoke check on live failed (' . $c['first_fail'] . '): ' . $rb; }
        return $c['ok'] ? 'Published: ' . $n . ' files are live' . ($r['step'] === 1 ? ', on for staff and test accounts.' : '.') . ' Its checks on live passed.'
                        : 'Published, but a check on live failed (' . $c['first_fail'] . '): it\'s paused. Turn it off or roll it back if it needs it.';
    }

    /** The files of a release live (each previous copy kept first, renamed into place), its state live, its switch's step 1. */
    private static function goLive(PDO $pdo, array &$r, int $uid, string $urgent, string $how, array $ranNow = [], array $also = []): int
    {
        @set_time_limit(300);
        $dir = self::dir((int) $r['id']); $root = self::liveRoot();
        $moved = array_values(array_filter(self::movedOnLive($r), fn ($p) => !in_array(self::liveSha($p), (array) ($also[$p] ?? []), true)));   // an earlier release of the same publish wrote it: expected (releases stack)
        if ($moved && $urgent === '' && $how !== '') throw new RuntimeException('Release #' . $r['id'] . ': changed on the live site since it was built: ' . implode(', ', array_slice($moved, 0, 5)) . '. Its files weren\'t published: rebuild it on the live copy.');
        // the previous copy of every file first, so a rollback always has it
        foreach ($r['files'] as $p => &$f) {
            if (str_starts_with($p, 'app/migrations/')) continue;   // ran above (and cleared, as every run file is)
            $live = $root . '/' . $p;
            $f['existed'] = is_file($live);
            if ($f['existed']) {
                $old = $dir . '/old/' . $p;
                if (!is_dir(dirname($old))) @mkdir(dirname($old), 0750, true);
                if (!@copy($live, $old)) throw new RuntimeException('Couldn\'t keep the previous copy of ' . $p . ', so nothing was published.');
                $f['old_sha'] = hash_file('sha256', $old);
            }
        }
        unset($f);
        $done = [];
        foreach ($r['files'] as $p => $f) {
            if (str_starts_with($p, 'app/migrations/')) continue;
            $live = $root . '/' . $p;
            if (!is_dir(dirname($live)) && !@mkdir(dirname($live), 0755, true)) { self::putBack($r, $done); throw new RuntimeException('Couldn\'t make the folder for ' . $p . '; the files already copied were put back.'); }
            $tmp = $live . '.rel-' . bin2hex(random_bytes(3));
            if (!@copy($dir . '/new/' . $p, $tmp) || !@rename($tmp, $live)) { @unlink($tmp); self::putBack($r, $done); throw new RuntimeException('Couldn\'t write ' . $p . '; the files already copied were put back.'); }
            $done[] = $p;
        }
        if (function_exists('opcache_reset')) @opcache_reset();
        $wasDue = $r['state'] === 'scheduled';
        $migs = self::migrations($r);   // the job publishing it at its time, not a build going live by itself
        $r['state'] = 'live'; $r['live_at'] = gmdate('Y-m-d H:i:s'); $r['step_at'] = $r['live_at']; $r['paused'] = 0; $r['schedule_at'] = null;
        if ($urgent !== '') $r['urgent'] = $urgent;
        if ($r['switch_key'] !== '') { self::switchTo($pdo, $r['switch_key'], 'test', 0, $uid, 'Release #' . $r['id'] . ': step 1'); $r['step'] = 1; }
        else $r['step'] = 3;
        if ($migs) { try { require_once __DIR__ . '/SchemaUpkeep.php'; $up = SchemaUpkeep::takenUp($r, $migs, $dir . '/new/'); if ($up) self::note($r, 'Takes up what a rolled-back release left: ' . implode(', ', $up) . '.', $uid); } catch (Throwable $x) { error_log('release leftovers taken up: ' . $x->getMessage()); } }
        if ($how !== '') self::note($r, $how . ': ' . count($done) . ' files' . ($r['step'] === 1 ? '; step 1, staff and test accounts.' : '; everyone at once (no switch).'), $uid);
        else self::note($r, ($urgent !== '' ? 'Published at once (urgent: ' . $urgent . ')' : ($uid || !$wasDue ? 'Published' : 'Published on schedule')) . ': ' . count($done) . ' files'
            . ($migs ? ', after its ' . count($migs) . ' migration' . (count($migs) === 1 ? '' : 's') . ' ran first (' . implode(', ', array_map('basename', $ranNow)) . '; a copy of what each touched is kept 14 days)' : '')
            . ($r['step'] === 1 ? '; step 1, staff and test accounts.' : '; everyone at once (no switch).'), $uid);
        // the release that turns the pipeline's pause off: live, so the pipeline runs again (its record says by which release)
        if (self::resumesPipeline($pdo, $r) && self::pipeline($pdo)['on']) {
            try { self::setPipeline($pdo, false, 'Resumed by release #' . $r['id'] . ', live', $uid, '', 'release #' . $r['id']); self::note($r, 'Live: the release pipeline\'s pause is off, as its release.json asked.', $uid); }
            catch (Throwable $e) { error_log('release #' . $r['id'] . ' resuming the pipeline: ' . $e->getMessage()); self::note($r, 'Live, but the release pipeline\'s pause couldn\'t be turned off (' . $e->getMessage() . '): resume it on System Configuration → Releases.', $uid); }
        }
        // the Live event: the site asks for the 3-way sync at once, and byte-checks it from releases_tick (ReleaseWatch; #200, R10, R38)
        try { require_once __DIR__ . '/ReleaseWatch.php'; $sw = ReleaseWatch::onLive($pdo, $r); if ($sw !== '') self::note($r, $sw, $uid); }
        catch (Throwable $e) { error_log('release #' . $r['id'] . ' sync on live: ' . $e->getMessage()); }
        try { require_once __DIR__ . '/FixFollow.php'; $ff = FixFollow::onLive($pdo, $r); if ($ff !== '') self::note($r, $ff, $uid); }
        catch (Throwable $e) { error_log('release #' . $r['id'] . ' fix follow-through: ' . $e->getMessage()); }
        return count($done);
    }

    /** The files a release changes that changed on live since it was built (another release, an upload): never written over unseen. */
    public static function movedOnLive(array $r): array
    {
        $moved = [];
        foreach ($r['files'] as $p => $f) { if (str_starts_with($p, 'app/migrations/')) continue; $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        return $moved;
    }

    /** After a failed write: the files already copied go back to their previous copy (or away, if they were new). */
    private static function putBack(array $r, array $paths): void
    {
        $dir = self::dir((int) $r['id']); $root = self::liveRoot();
        foreach ($paths as $p) {
            if (!empty($r['files'][$p]['existed'])) @copy($dir . '/old/' . $p, $root . '/' . $p); else @unlink($root . '/' . $p);
        }
    }

    /** Sets a switch (one this release may have just added, so the class loaded on this request may not know it yet). */
    private static function switchTo(PDO $pdo, string $key, string $state, int $pct, int $by, string $note, bool $killed = false): void
    {
        require_once __DIR__ . '/Switches.php';
        if (isset(Switches::DEFS[$key])) { Switches::set($pdo, $key, $state, $pct, $killed, $note, $by); return; }
        $pdo->prepare('INSERT INTO feature_switches (switch_key, state, share_pct, killed, note, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW())
                       ON DUPLICATE KEY UPDATE state = VALUES(state), share_pct = VALUES(share_pct), killed = VALUES(killed), note = VALUES(note), updated_by = VALUES(updated_by), updated_at = NOW()')
            ->execute([$key, $state, max(0, min(100, $pct)), $killed ? 1 : 0, mb_substr($note, 0, 255), $by ?: null]);
    }

    private static function schedule(PDO $pdo, array $r, string $at, string $tz, int $uid): string
    {
        self::need('releases.schedule');
        if (!self::reviewed($pdo, (int) $r['id'])) throw new RuntimeException('Its review isn\'t finished: UI, UX and Functional each need Approve (site manager → Review).');
        if ($r['state'] === 'staged') self::signedByPublish($pdo, $r, $uid, 'Schedule');
        elseif (!in_array($r['state'], ['vetted', 'scheduled'], true)) throw new RuntimeException('Schedule opens once it\'s on staging, its checks passed and someone has looked at it there.');
        try { $z = new DateTimeZone($tz !== '' ? $tz : 'America/Phoenix'); $d = new DateTimeImmutable($at, $z); } catch (Throwable) { throw new RuntimeException('Choose a date and time.'); }
        if ($d->getTimestamp() < time() + 60) throw new RuntimeException('Choose a time in the future (or Publish now).');
        $r['schedule_at'] = $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); $r['tz'] = $z->getName(); $r['state'] = 'scheduled';
        self::note($r, 'Scheduled for ' . self::when($r['schedule_at'], $r['tz']) . '.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Scheduled for ' . self::when($r['schedule_at'], $r['tz']) . '.';
    }

    private static function unschedule(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.schedule');
        if ($r['state'] !== 'scheduled') throw new RuntimeException('It isn\'t scheduled.');
        $r['state'] = 'vetted'; $r['schedule_at'] = null;
        self::note($r, 'Schedule taken off.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Taken off the schedule: it\'s ready to publish or schedule again.';
    }

    private static function nextStep(PDO $pdo, array $r, int $uid, bool $auto): string
    {
        self::need('releases.publish');
        if ($r['state'] !== 'live' || $r['step'] >= 3) throw new RuntimeException($r['state'] === 'live' ? 'It\'s live for everyone already.' : 'It isn\'t live.');
        if ($r['paused'] && $auto) return 'Paused: waiting for you.';
        $c = self::checks($pdo, $r, 'live');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
        if (!$c['ok']) {
            $r['paused'] = 1;
            self::note($r, 'A check failed at step ' . $r['step'] . ' (' . $c['first_fail'] . '): paused before the next step. Turn off or Roll back is your call.', $uid);
            self::save($pdo, $r); self::record($pdo, $r);
            self::alert($pdo, $r, $c['first_fail']);
            return 'Not moved on: a check failed (' . $c['first_fail'] . '). It\'s paused.';
        }
        $s = self::settings($pdo);
        $r['step']++; $r['step_at'] = gmdate('Y-m-d H:i:s'); $r['paused'] = 0;
        if ($r['step'] === 2) self::switchTo($pdo, $r['switch_key'], 'share', (int) $s['share_pct'], $uid, 'Release #' . $r['id'] . ': step 2');
        else self::switchTo($pdo, $r['switch_key'], 'on', 100, $uid, 'Release #' . $r['id'] . ': step 3, everyone');
        self::note($r, ($auto ? 'On schedule: ' : '') . 'step ' . $r['step'] . ', ' . ($r['step'] === 2 ? $s['share_pct'] . '% of members (and staff and test accounts).' : 'everyone.'), $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return $r['step'] === 2 ? 'Step 2: on for ' . $s['share_pct'] . '% of members as well.' : 'Step 3: on for everyone.';
    }

    private static function pause(PDO $pdo, array $r, int $uid, bool $on, string $why): string
    {
        self::need('releases.publish');
        if ($r['state'] !== 'live') throw new RuntimeException('Only a release that\'s live can be paused.');
        $r['paused'] = $on ? 1 : 0;
        if (!$on) $r['step_at'] = gmdate('Y-m-d H:i:s');   // its clock starts again
        self::note($r, $why, $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return $on ? 'Paused: it stays at step ' . $r['step'] . ' until you carry on.' : 'Carrying on from step ' . $r['step'] . '.';
    }

    private static function turnOff(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.turn_off');
        if (!in_array($r['state'], ['live', 'off'], true)) throw new RuntimeException('It isn\'t live.');
        if ($r['switch_key'] === '') throw new RuntimeException('It has no switch, so it can\'t be turned off: Roll back takes its files out.');
        self::switchTo($pdo, $r['switch_key'], 'off', 0, $uid, 'Release #' . $r['id'] . ': turned off', true);
        $r['state'] = 'off'; $r['paused'] = 1;
        self::note($r, 'Turned off for everyone (switch ' . $r['switch_key'] . ').', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Turned off for everyone. Its files are still there; Roll back takes them out.';
    }

    /** The smoke check on live failed: the release rolls back by itself (its previous copies put back), said on its card; a roll back that can't be done leaves it paused for a person. */
    private static function autoRollBack(PDO $pdo, int $id): string
    {
        $was = self::$grant; self::$grant = ['releases.publish', 'releases.rollback'];
        try {
            $r = self::get($pdo, $id); if (!$r) return 'it isn\'t there to roll back.';
            $out = self::rollBack($pdo, $r, 0);
            $r2 = (array) self::get($pdo, $id); self::note($r2, 'Rolled back by itself: its smoke check on live found a server error on a page it changed (no person was needed).', 0); self::save($pdo, $r2); self::record($pdo, $r2);
            return 'rolled back by itself. ' . $out;
        } catch (Throwable $e) { error_log('release #' . $id . ' auto roll back: ' . $e->getMessage()); return 'it couldn\'t roll back by itself (' . $e->getMessage() . '): it stays paused; Roll back is your call.'; }
        finally { self::$grant = $was; }
    }

    private static function rollBack(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.rollback');
        if (!in_array($r['state'], ['live', 'off'], true)) throw new RuntimeException('Only a release that went live can be rolled back.');
        $dir = self::dir((int) $r['id']); $root = self::liveRoot();
        $back = 0; $gone = 0; $changed = [];
        foreach ($r['files'] as $p => $f) {
            if (preg_match('#^app/migrations/#', $p)) continue;   // migrations only add, and run once: nothing to undo
            $live = $root . '/' . $p;
            if (is_file($live) && hash_file('sha256', $live) !== $f['sha']) $changed[] = $p;   // changed again since: still put back, but said
            if (!empty($f['existed'])) { if (@copy($dir . '/old/' . $p, $live)) $back++; }
            elseif (is_file($live) && @unlink($live)) $gone++;
        }
        if (function_exists('opcache_reset')) @opcache_reset();
        if ($r['switch_key'] !== '') self::switchTo($pdo, $r['switch_key'], 'off', 0, $uid, 'Release #' . $r['id'] . ': rolled back');
        // a release whose migration changed data carries its way back (app/rollbacks/<name>.sql, the same name as the migration):
        // run here, so the code put back reads the data it was written for (decisions/0180 R1: the stored tier 5 back to 3)
        $undone = []; $undoFail = '';
        foreach (array_keys($r['files']) as $p) {
            if (!preg_match('#^app/rollbacks/[A-Za-z0-9_.-]+\.sql$#', $p)) continue;
            $sql = @file_get_contents($dir . '/new/' . $p); if ($sql === false) { $undoFail = basename($p) . ' isn\'t in the release\'s copy'; break; }
            try { require_once __DIR__ . '/DbUpdates.php'; foreach (DbUpdates::statements((string) $sql) as $q) $pdo->exec($q); $undone[] = basename($p); }
            catch (Throwable $x) { $undoFail = basename($p) . ': ' . mb_substr($x->getMessage(), 0, 200); error_log('release #' . $r['id'] . ' rollback sql: ' . $x->getMessage()); break; }
        }
        $r['state'] = 'rolled_back'; $r['paused'] = 0;
        // what its migrations made stays (they only add), recorded as left by this release (decisions/0162)
        $migs = self::migrations($r); $left = [];
        if ($migs) { try { require_once __DIR__ . '/SchemaUpkeep.php'; $left = SchemaUpkeep::recordLeftovers($pdo, $r, $migs, $dir . '/new/'); } catch (Throwable $x) { error_log('release leftovers: ' . $x->getMessage()); } }
        $migNote = !$migs ? '' : ($left ? ' Its migrations stay (they only add); what they made is recorded as left by release #' . $r['id'] . ': ' . implode(', ', array_slice($left, 0, 6)) . (count($left) > 6 ? ' and ' . (count($left) - 6) . ' more' : '') . '. If it isn\'t sent again within ' . SchemaUpkeep::DUE_DAYS . ' days, removing them is proposed (Database updates lists them).'
            : ' Its migrations stay (they only add); nothing they made is left to track.') . ' A copy of what they touched before they ran is on Database updates (14 days).';
        if ($undone) $migNote .= ' Its data put back as it was (' . implode(', ', $undone) . ').';
        if ($undoFail !== '') $migNote .= ' Its data couldn\'t be put back (' . $undoFail . '): a copy from before its migration is on Database updates.';
        self::note($r, 'Rolled back: ' . $back . ' file' . ($back === 1 ? '' : 's') . ' put back to their previous copy, ' . $gone . ' new file' . ($gone === 1 ? '' : 's') . ' removed' . ($changed ? '; ' . count($changed) . ' had changed again since (' . implode(', ', array_slice($changed, 0, 3)) . ')' : '') . '.' . $migNote, $uid);
        $c = self::checks($pdo, $r, 'live');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
        self::save($pdo, $r); self::record($pdo, $r);
        return 'Rolled back: ' . $back . ' file' . ($back === 1 ? '' : 's') . ' put back, ' . $gone . ' removed.' . ($c['ok'] ? ' The checks on live passed.' : ' A check on live still fails: ' . $c['first_fail'] . '.');
    }

    private static function withdraw(PDO $pdo, array $r, int $uid): string
    {
        self::need('releases.publish');
        return self::withdrawAs($pdo, $r, $uid, 'Withdrawn before it went live');
    }

    /**
     * Withdraws a release that isn't live, for a person or for the site itself (Jason, 2026-11-18: "having to require me to
     * remove bad releases is not helpful. Since you create them, you need a way to deal with issues"). Staging is put back
     * as it was before the release: its migrations, which never ran on live, leave staging's folder (a failed one would
     * otherwise hold every migration after it on staging); each of its other files gets live's copy back, or is removed
     * when it was new, unless a later release on staging carries it too. $why opens the note in its record.
     */
    private static function withdrawAs(PDO $pdo, array $r, int $uid, string $why): string
    {
        if (!in_array($r['state'], ['planned', 'approved', 'staged', 'vetted', 'scheduled'], true)) throw new RuntimeException('It went live: roll it back instead.');
        $put = self::unstage($pdo, $r);
        $r['state'] = 'withdrawn'; $r['schedule_at'] = null;
        self::note($r, $why . ($put !== '' ? ' ' . $put : '') . '.', $uid);
        self::save($pdo, $r); self::record($pdo, $r);
        try { require_once __DIR__ . '/GaugeTasks.php'; GaugeTasks::onReleaseWithdrawn($pdo, (string) $r['zip_name']); } catch (Throwable $e) { error_log('release #' . $r['id'] . ' withdrawn, its tickets: ' . $e->getMessage()); }   // #1136: a ticket naming it goes back to Building, or on to the build that replaced it (R38)
        return 'Withdrawn.' . ($put !== '' ? ' ' . $put : '');
    }

    /** Staging put back as it was before a release that's being withdrawn: what was done, in a few words ('' when nothing). */
    private static function unstage(PDO $pdo, array $r): string
    {
        if (empty($r['staged_at'])) return '';
        $root = self::stagingRoot($pdo);
        if (!$root) return '';
        $later = self::replacedIn($pdo, $r);
        $back = 0; $gone = 0; $kept = 0;
        foreach (array_keys((array) $r['files']) as $p) {
            if (isset($later[$p])) { $kept++; continue; }   // a later release on staging carries it: its copy stays
            $to = $root . '/' . $p; $live = self::liveRoot() . '/' . $p;
            if (str_starts_with($p, 'app/migrations/')) { if (is_file($to) && @unlink($to)) $gone++; continue; }
            if (is_file($live)) { if (@copy($live, $to)) $back++; }
            elseif (is_file($to) && @unlink($to)) $gone++;
        }
        if (function_exists('opcache_reset')) @opcache_reset();
        $w = [];
        if ($back) $w[] = $back . ' file' . ($back === 1 ? '' : 's') . ' back to live\'s copy on staging';
        if ($gone) $w[] = $gone . ' taken off staging (its migrations, and files that were new)';
        if ($kept) $w[] = $kept . ' kept for a later release on staging';
        return $w ? '(' . implode('; ', $w) . ')' : '';
    }

    /**
     * A build from git that fails its checks on staging withdraws itself (2026-11-18): nothing on the live site changed, its
     * record in git says why, so the session that built it sends a fixed build. A zip a person uploaded stays for them.
     * Returns the line to show, or '' when it doesn't apply.
     */
    /**
     * Rule 1 and rule 2 kept by the site (decisions/0179; Piece 3, P3-3), only while the switch rule2_autopublish is on: a
     * release from git may go live by itself when its zip is in a daily batch the Founder approved (today's or yesterday's,
     * UTC), or when it's a low-risk kind ReleaseKind proves and the release check passed it. '' when it may; else why it waits.
     * Off (as shipped): '' always, as before.
     */
    private static function rule2(PDO $pdo, array $r): string
    {
        require_once __DIR__ . '/Switches.php';
        $s = Switches::all($pdo)['rule2_autopublish'] ?? null;
        if (!$s || $s['killed'] || $s['state'] !== 'on') return '';
        $zip = (string) $r['zip_name'];
        try {
            require_once __DIR__ . '/GaugeTasks.php';
            $ap = GaugeTasks::approvals($pdo);
            foreach ([gmdate('Y-m-d'), gmdate('Y-m-d', time() - 86400)] as $day) {
                $v = (string) ($ap['area:batch-' . $day]['batch']['value'] ?? '');
                if ($zip !== '' && in_array($zip, array_map('trim', explode(',', $v)), true)) return '';
            }
        } catch (Throwable $e) {}
        $kind = ''; try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['kind:' . (int) $r['id']]); $kind = (string) $st->fetchColumn(); } catch (Throwable $e) {}
        require_once __DIR__ . '/ReleaseKind.php'; require_once __DIR__ . '/BeforeAfter.php';
        $files = [];
        foreach (array_keys($r['files']) as $p) { $new = @file_get_contents(self::dir((int) $r['id']) . '/new/' . $p); $old = is_file(self::liveRoot() . '/' . $p) ? @file_get_contents(self::liveRoot() . '/' . $p) : null; $files[$p] = [(string) $new, $old === false ? null : $old]; }
        // Jason, 2026-11-25 (0179's note "Tier 2 publishes on its own once Piece 3 is live"): Tier 1 and Tier 2 both go live by
        // themselves once staging's checks and the release check pass; one that touches a high-risk territory waits for its Tier 4
        // executive's review (decisions/0180 §3-§4, tier4Gate; #188), and comes to the Founder as a Decision Brief only when
        // that review says it needs a Founder ruling (Tier 5).
        if (($bw = self::bookkeeperWrites($files)) !== '') return $bw;   // the Bookkeeper only documents (Jason, 2026-12-03, on #184)
        $t3 = self::holdArea($pdo, $r, $files);   // its territory, the Bookkeeper's calculations, or a Tier 3-4 ticket's (#374)
        if ($t3 !== '' && ($why4 = self::tier4Gate($pdo, $r, $t3)) !== '') return $why4;   // its Tier 4 review first (decisions/0180 §3-§4; #188)
        // Jason's ruling 1 (2026-11-28): only a migration that changes or removes rows (its "data_reason") waits as data; adding rows goes live on its checks
        if (ReleaseKind::changesRows($files)) return 'its migration changes or removes rows (UPDATE or DELETE, with its data_reason): it waits in the daily batch for the Founder.';
        $k = ReleaseKind::prove($kind, $files);
        $ba = null; foreach ((array) ($r['checks']['items'] ?? []) as $i) if (BeforeAfter::isItem($i[0] ?? '')) $ba = $i[1];
        if ($ba !== true) return 'it\'s ' . ($k['ok'] ? ReleaseKind::KINDS[$kind] . ' (Tier 1)' : 'Tier 2') . ', but the release check hasn\'t passed it (before and after).';
        $r2 = (array) self::get($pdo, (int) $r['id']);
        self::note($r2, $k['ok'] ? 'Published alone (low-risk: ' . $kind . '): ' . $k['why'] : 'Published alone (Tier 2): it touches no high-risk territory, and staging\'s checks and the release check passed it.', 0);
        self::save($pdo, $r2);
        return '';
    }

    /**
     * A release that touches a high-risk territory waits for its Tier 4 review (decisions/0180 §3-§4: every territory change
     * gets its executive's review and Prior Ruling Check; Tier 5 only on §3's triggers; 0179's note of 2026-12-02 ~13:45: "High-
     * risk territories go to their Tier 4 executive, not to him"; the CEO's ticket #188). The review is recorded on the release's
     * Work ticket as a session record, kind decision, by the territory's executive (the ADR manager's check, 2026-12-03):
     *   queue.py record <ticket> decision --as "CFO (<session>)" --note "Tier 4 review of release #<id>: pass. Prior Ruling Check: <ADR §>"
     * pass → it goes on to publish on its checks (the note says "Kept in Tier 4 by the Prior Ruling Check"); hold → it waits, with
     * the executive's words; ruling → today's Decision Brief for the Founder (Tier 5). None yet → it waits, the hold naming who
     * reviews it and how. Real money moving keeps 0178's person (§4.1): this only lets code go live. '' to go on; else why it waits.
     */
    public const TIER4_EXEC = ['bookkeeper' => 'Accounting Manager', 'money' => 'CFO', 'data' => 'CIO', 'privacy' => 'CIO', 'address' => 'CTO', 'nations' => 'Privacy & 0066 Guards', 'mission' => 'CMO', 'deadlock' => 'CEO'];

    /** The Bookkeeper's own files (Jason's ruling of 2026-12-03 on #184: it documents, it never handles money). */
    public const BOOKKEEPER_FILES = ['app/lib/Bookkeeper.php', 'app/admin/bookkeeper-console.php'];

    public static function touchesBookkeeper(array $paths): bool { return (bool) array_intersect($paths, self::BOOKKEEPER_FILES); }

    /**
     * The Bookkeeper's guard (Jason, 2026-12-03, on #184: it documents money; and "we should be able to write in the ledger"):
     * its own bookkeeping entries are fine (its tables: ledger entries, reconciliation records, attributions, notes; each with
     * who and why, undone by a reversing entry, never deleted). What moves or changes money, or its operational state, fails the
     * release's checks: a write to orders, their lines, events, payment states or operational ledger rows (order_ledger),
     * refunds, payment cancels, subscriptions and their charges, wallets and cards, payments, credits or domains bought; a
     * DELETE of any row (an entry is reversed, never deleted); any call to QuickBooks or a payment provider. '' when none.
     */
    public const MONEY_OPS_TABLES = '(orders|order_lines|order_events|order_ledger|order_refund_requests|order_payment_cancels|order_files|subscriptions|subscription_\w+|wallet\w*|payments?\w*|credits?\w*|payouts?\w*|refunds?\w*|account_domains)';

    /** The provider calls that only read whether it's connected: allowed from the Bookkeeper. */
    public const PROVIDER_READS = ['env', 'connection', 'needsreconnect', 'connected', 'isconnected', 'status', 'mode', 'testhere'];

    public static function bookkeeperWrites(array $files): string
    {
        $hits = [];
        foreach (self::BOOKKEEPER_FILES as $p) {
            if (!isset($files[$p])) continue; $src = (string) $files[$p][0]; $f = basename($p);
            if (preg_match_all('/\b(INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|REPLACE\s+INTO)\s+`?' . self::MONEY_OPS_TABLES . '`?\b/i', $src, $m)) foreach ($m[2] as $t) $hits[] = $f . ' changes ' . strtolower($t) . ' (money or its operational state)';
            if (preg_match_all('/\bDELETE\s+FROM\s+`?([a-z_0-9]+)/i', $src, $m)) foreach ($m[1] as $t) $hits[] = $f . ' deletes from ' . strtolower($t) . ' (an entry is reversed, never deleted)';
            // a call to QuickBooks or a payment provider, other than asking whether it's connected (Books::requirements' own reads)
            if (preg_match_all('/\b(QuickBooksPay|QuickBooks|MarketPay|Wallet|Stripe\w*|Square\w*)::(\w+)/i', $src, $m)) foreach ($m[2] as $i => $fn) if (!in_array(strtolower($fn), self::PROVIDER_READS, true)) $hits[] = $f . ' calls ' . $m[1][$i] . '::' . $fn . ' (QuickBooks or a payment provider)';
            if (preg_match('/quickbooks\.api\.intuit\.com|api\.stripe\.com|connect\.squareup\.com/i', $src)) $hits[] = $f . ' calls QuickBooks or a payment provider directly';
        }
        return $hits ? 'Fails its checks: the Bookkeeper writes bookkeeping entries, never money or its operational state (Jason, 2026-12-03, on #184): ' . implode('; ', array_unique($hits)) . '.' : '';
    }

    /** #374: the tier of the Work ticket a release names (wqticket:<rid>); 0 when none or unreadable. */
    /**
     * #2035 r3g-2: the area a release's Tier 4 hold is for, one reading for every reader: its high-risk territory (ReleaseKind), the
     * Bookkeeper's calculations, or a Tier 3-4 ticket's release (#374, 'ticket-tier'); '' when none. rule2, agentGate and reviewsDue read it.
     * Release #632 (#735, a Tier 3 ticket) was held at 22:43 UTC on 2026-12-16 for its ticket-tier Tier 4 review, while reviewsDue read the
     * territory alone, found no review due, and so no review call started and the PM's joins saw nothing due: it sat on staging, silent.
     */
    public static function holdArea(PDO $pdo, array $r, array $files): string
    {
        require_once __DIR__ . '/ReleaseKind.php';
        $t3 = ReleaseKind::territory(array_keys($files), $files);
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        if ($t3 === '' && self::ticketTier($pdo, $r) >= 3) $t3 = 'ticket-tier';
        return $t3;
    }

    /** #2035 r3g-2: who gives $area's Tier 4 review of release $rid (TIER4_EXEC; for 'ticket-tier' the ticket's lane's, #374). tier4Gate and reviewsDue read it. */
    public static function tier4Exec(PDO $pdo, int $rid, string $area): string
    {
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive';
        if ($area === 'ticket-tier') {   // #374: the executive is the ticket's lane's
            try { require_once __DIR__ . '/TeamRoster.php';
                $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([(int) ($pdo->query("SELECT v FROM site_release_settings WHERE k = 'wqticket:" . $rid . "'")->fetchColumn() ?: 0)]);
                if ($row = $st->fetch(PDO::FETCH_ASSOC)) { $n = TeamRoster::laneName($pdo, TeamRoster::lane($pdo, $row)); if ($n !== '') $exec = $n; }
            } catch (Throwable $x) {}
        }
        return $exec;
    }

    public static function ticketTier(PDO $pdo, array $r): int
    {
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]); $tid = (int) $st->fetchColumn();
            if ($tid < 1) return 0;
            $st = $pdo->prepare('SELECT tier FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    public static function tier4Review(PDO $pdo, int $rid): ?array
    {
        $tid = 0; try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $rid]); $tid = (int) $st->fetchColumn(); } catch (Throwable $e) {}
        if ($tid < 1) return null;
        try {
            $st = $pdo->prepare("SELECT session, role, at, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?) ORDER BY id DESC LIMIT 20");
            $st->execute([$tid, 'Tier 4 review of release #' . $rid . ':%', 'Review of release #' . $rid . ':%']);
            $own = self::builders($pdo, $rid, $tid); $x = null;   // #2067 r3: the newest review that isn't its builder's own
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $y) if (!self::isOwn((string) $y['session'], $own)) { $x = $y; break; }
            if ($x) {
                // #1136 r7: a release-review call's verdicts too: "changes" (back to the agent) and "tier 5" (a Founder ruling, never decided by the call)
                $v = preg_match('/^(?:Tier 4 review|Review) of release #\d+:\s*(pass|hold|fail|ruling|changes|tier 5)\b\.?\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu', (string) $x['body'], $m) ? strtolower($m[1]) : 'hold';
                if ($v === 'tier 5') $v = 'ruling';
                return ['ticket' => $tid, 'verdict' => $v, 'words' => trim((string) ($m[2] ?? '')), 'by' => (string) $x['session'], 'role' => (string) $x['role'], 'at' => (string) $x['at']];
            }
        } catch (Throwable $e) {}
        // #1136 r7: the resend of a build a review sent back carries the Tier 4 pass of the build it replaces (only what was asked is reviewed again)
        if (($c = self::carried($pdo, $rid)) && isset($c['pass']['exec'])) { $e = (array) $c['pass']['exec'];
            return ['ticket' => $tid, 'verdict' => 'pass', 'words' => 'carried from release #' . (int) $c['rid'] . ((string) ($e['words'] ?? '') !== '' ? ': ' . $e['words'] : ''), 'by' => (string) ($e['by'] ?? ''), 'role' => (string) ($e['role'] ?? ''), 'at' => (string) ($e['at'] ?? '')]; }
        return ['ticket' => $tid, 'verdict' => '', 'words' => '', 'by' => '', 'role' => '', 'at' => ''];
    }

    public static function tier4Gate(PDO $pdo, array $r, string $area): string
    {
        $rid = (int) $r['id']; $exec = self::tier4Exec($pdo, $rid, $area);
        $rv = self::tier4Review($pdo, $rid);
        if ($rv === null) return 'it touches a high-risk territory (' . $area . ') and names no Work ticket for its Tier 4 review: send it again with "ticket" in its release.json (no ticket, no work).';
        $by = $rv['by'] !== '' ? $rv['by'] : '';
        $okRole = $by !== '' && (stripos($by, $exec) === 0 || stripos((string) $rv['role'], $exec) === 0);   // only the territory's own executive's record counts
        if ($area === 'bookkeeper' && ($rv['verdict'] === '' || !$okRole)) return 'Held: it changes the Bookkeeper\'s calculations or entries (what its reports show), so it waits for the Accounting Manager\'s review (Jason, 2026-12-03, on #184), recorded on ticket #' . $rv['ticket'] . ' (queue.py record ' . $rv['ticket'] . ' decision --as "Accounting Manager (<session>)" --note "Review of release #' . $rid . ': pass. <what was checked>").';
        if ($rv['verdict'] === '' || !$okRole) return 'Held: it touches ' . $area . ', so it waits for the ' . $exec . '\'s Tier 4 review and Prior Ruling Check (decisions/0180 §4), recorded on ticket #' . $rv['ticket'] . ' (queue.py record ' . $rv['ticket'] . ' decision --as "' . $exec . ' (<session>)" --note "Tier 4 review of release #' . $rid . ': pass. Prior Ruling Check: <ADR §>").';
        if ($rv['verdict'] === 'fail') {   // #374: a FAIL withdraws it, once
            $k = 'tier4withdrawn:' . $rid;
            try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]);
                if ($st->fetchColumn() === false) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, '1']);
                    $r2 = self::get($pdo, $rid); if ($r2) self::withdrawAs($pdo, $r2, 0, 'the ' . $exec . '\'s Tier 4 review failed it'); }
            } catch (Throwable $x) { error_log('release #' . $rid . ' tier4 withdraw: ' . $x->getMessage()); }
            return 'Withdrawn: the ' . $exec . '\'s Tier 4 review failed it' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 240) : '') . ' (ticket #' . $rv['ticket'] . ').';
        }
        if ($rv['verdict'] === 'ruling') { self::briefFor($pdo, $r, $area); return 'the ' . $exec . '\'s Tier 4 review found it needs a Founder ruling (Tier 5): a Decision Brief in the Work queue.' . ($rv['words'] !== '' ? ' (' . mb_substr($rv['words'], 0, 200) . ')' : ''); }
        if ($rv['verdict'] === 'changes') return self::T4_CHANGES . ' the ' . $exec . '\'s Tier 4 review asked for changes' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 300) : '') . ' (ticket #' . $rv['ticket'] . ')';   // #1136 r7
        if ($rv['verdict'] === 'hold') return 'Held by the ' . $exec . '\'s Tier 4 review' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 240) : '') . ' (ticket #' . $rv['ticket'] . ').';
        $k = 'tier4note:' . $rid;   // pass: kept in Tier 4, said once on the release
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); if ($st->fetchColumn() === false) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, '1']);
            $r2 = self::get($pdo, $rid); if ($r2) { self::note($r2, 'Kept in Tier 4 by the Prior Ruling Check: the ' . $exec . ' passed it' . ($rv['words'] !== '' ? ' (' . mb_substr($rv['words'], 0, 200) . ')' : '') . ', ' . $rv['at'] . ' UTC, ticket #' . $rv['ticket'] . '.', 0); self::save($pdo, $r2); } } } catch (Throwable $e) {}
        return '';
    }

    /** A release that touches a high-risk territory: its Decision Brief for a Founder ruling (Tier 5, decisions/0180 §1): one Resolution ticket in the Work queue, once per release, for its brief to be written and the Founder to answer. */
    private static function briefFor(PDO $pdo, array $r, string $area): void
    {
        $k = 'brief:' . (int) $r['id'];
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); if ($st->fetchColumn() !== false) return; } catch (Throwable $e) { return; }
        try {
            require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/AlertEscalate.php';
            // a hold for the Founder is said on the release's own Work ticket and raises it (the support queue, step 3; #2031); the Decision Brief's own
            // Resolution ticket is opened only for a release that names no open ticket
            $own = AlertEscalate::releaseTicket($pdo, (int) $r['id']);
            if ($own > 0 && AlertEscalate::onTicket($pdo, $own, 'brief:' . (int) $r['id'], 'Release #' . (int) $r['id'] . ' touches ' . $area . ' and waits for a Founder ruling (Tier 5, decisions/0180 §4)', 'It passed staging but never goes live by itself; its Decision Brief is written on this ticket.', false) > 0) {
                $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, (string) $own]);
                $r2 = (array) self::get($pdo, (int) $r['id']); self::note($r2, 'Tier 5 · Founder ruling (' . $area . '): waiting for the Founder; said on its ticket #' . $own . ' in the Work queue.', 0); self::save($pdo, $r2);
                return;
            }
            $id = GaugeTasks::add($pdo, 'area:backlog', mb_substr('Release #' . (int) $r['id'] . ' (' . ($r['title'] ?: $r['zip_name']) . ') touches ' . $area . ': your decision', 0, 250),
                'It passed staging but touches a high-risk territory (' . $area . '), so it never goes live by itself (decisions/0180 §4). It stays on staging until you give your ruling. A data fix inside Tier 1-2 goes live on its checks by decisions/0179 (ruling 1, 2026-11-28: only a change that takes content off the site waits for you), so this one is here because it is not that.',
                'Releases: release #' . (int) $r['id'] . ' on staging', 'the system', 0, '', 'resolution');
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, (string) $id]);
            $r2 = (array) self::get($pdo, (int) $r['id']); self::note($r2, 'Tier 5 · Founder ruling (' . $area . '): waiting for the Founder, Decision Brief #' . $id . ' in the Work queue.', 0); self::save($pdo, $r2);
        } catch (Throwable $e) { error_log('release #' . (int) $r['id'] . ' brief: ' . $e->getMessage()); }
    }

    /**
     * An agent's release (release.json "team_ticket"; P3-6, decisions/0179's note "agents work on the backend first", Jason,
     * 2026-11-26: "Let the backend release go live"): it publishes by itself only when the release check passed it (the
     * before-and-after check, so never unchecked: off, or its day's minutes spent, it waits), nothing in it touches a high-risk territory, and,
     * while the Team says Backend only, every file is backend (TeamRunner::backendFile, the live mirror's reach map). '' to go
     * on (as any release, then rule 2); else why it waits for a person. Not an agent's release: ''.
     */
    private static function agentGate(PDO $pdo, array $r, bool $say = true): string
    {
        $tk = ''; try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ticket:' . (int) $r['id']]); $tk = (string) $st->fetchColumn(); } catch (Throwable $e) {}
        if ($tk === '' || (int) $tk < 1) return '';
        require_once __DIR__ . '/BeforeAfter.php'; require_once __DIR__ . '/TeamRunner.php'; require_once __DIR__ . '/ReleaseKind.php';
        $ba = null; foreach ((array) ($r['checks']['items'] ?? []) as $i) if (BeforeAfter::isItem($i[0] ?? '')) $ba = $i[1];
        if ($ba !== true) return 'task #' . (int) $tk . '\'s build hasn\'t been passed by the release check (its smoke, access and held-names checks), and an agent\'s release never goes live unchecked.';
        $files = self::filesOf($r);
        if (($bw = self::bookkeeperWrites($files)) !== '') return 'task #' . (int) $tk . '\'s build: ' . $bw;
        $t3 = self::holdArea($pdo, $r, $files);   // #374's ticket-tier included; reviewsDue reads the same (#2035 r3g-2)
        // #1136 r11: a review that asked for changes sends it back whatever else it waits for. #546 (#222): the Design reviewer's "changes"
        // (01:05 UTC, 2026-12-12) was read only on the visitor-facing branch, but its after look changed no visitor view (visitor:546 = []) and
        // the CIO passed it, so agentGate said "publish alone", the tick acted only on a hold or a send-back, and it sat on staging, no rework
        $rv0 = self::agentReviews($pdo, (int) $r['id'], (int) $tk, $t3, array_keys($files));
        if ($rv0['changes'] !== '') return self::agentBack($pdo, $r, (int) $tk, $rv0['changes'], $t3);
        if ($t3 !== '' && ($why4 = self::tier4Gate($pdo, $r, $t3)) !== '') {   // its Tier 4 review first (#188)
            // #1136 r7 (R0, Jason 2026-12-11 #1136 move 7899: only Tier 5 reaches him): an agent's release waiting for its executive's review is held
            // for that review's call (agentHold → TaskCall::onReviewHold), never sent to a person; the executive's "changes" send it back to the agent
            if (str_starts_with($why4, 'Held: it ')) return self::AGENT_HOLD . ' task #' . (int) $tk . '\'s build: ' . $why4;
            if (str_starts_with($why4, self::T4_CHANGES)) return self::agentBack($pdo, $r, (int) $tk, trim(substr($why4, strlen(self::T4_CHANGES))), $t3);
            return 'task #' . (int) $tk . '\'s build: ' . $why4;
        }
        // A7 (Jason's ruling, 2026-12-11, #1014 move 6005): the effect decides, not the files' reach. No visitor-facing page changed
        // in its after look: it publishes by itself. One did (or the look didn't say): it holds for the Design reviewer's and its Tier 4
        // executive's reviews, recorded on its ticket; both pass → it publishes by itself; "changes" → withdrawn, back to the agent.
        $vis = self::visitorChanged($pdo, (int) $r['id']);
        if ($vis !== []) {
            $rv = self::agentReviews($pdo, (int) $r['id'], (int) $tk, $t3, array_keys($files));
            if ($rv['changes'] !== '') return self::agentBack($pdo, $r, (int) $tk, $rv['changes'], $t3);
            // #1136 r7: a Tier 5 matter found by the review is the Founder's (a Decision Brief the CEO takes to Jason), never decided by the call: held, no call
            if ($rv['ruling'] !== '') { self::briefFor($pdo, $r, $t3 !== '' ? $t3 : 'a Founder ruling its review found'); return self::AGENT_HOLD . ' task #' . (int) $tk . '\'s build waits for a Founder ruling (Tier 5) its ' . $rv['who'] . '\'s review found: ' . mb_substr($rv['ruling'], 0, 240) . ' (a Decision Brief in the Work queue).'; }
            if (!$rv['design'] || !$rv['exec']) return self::AGENT_HOLD . ' task #' . (int) $tk . '\'s build changes ' . ($vis === null ? 'pages for visitors (its look didn\'t say which, so it\'s treated as changing them)' : 'what visitors see (' . mb_substr(implode('; ', array_slice($vis, 0, 4)), 0, 240) . ')')
                . ', so it waits on staging for ' . implode(' and ', array_filter([$rv['design'] ? '' : 'the Design reviewer\'s review', $rv['exec'] ? '' : 'the ' . $rv['who'] . '\'s Tier 4 review'])) . ' (Jason\'s ruling, #1014 move 6005).';
            if (self::frontHold($pdo)) return self::FRONT_HOLD . ' task #' . (int) $tk . '\'s build changes what visitors see and passed its reviews (the Design reviewer and the ' . $rv['who'] . '); front-end releases wait at Ready to publish for Jason\'s Publish while the switch\'s front-end hold is on (#1126).';
            if ($say) { $r2 = (array) self::get($pdo, (int) $r['id']); self::note($r2, 'Published alone (agent, visitor-facing): task #' . (int) $tk . '\'s build, passed by the release check, the Design reviewer and the ' . $rv['who'] . '.', 0); self::save($pdo, $r2); }
            return '';
        }
        if ($say) { $r2 = (array) self::get($pdo, (int) $r['id']); self::note($r2, 'Published alone (agent, no visitor-facing change): task #' . (int) $tk . '\'s build, passed by the release check; its after look changed no public, member or business page.', 0); self::save($pdo, $r2); }
        return '';
    }

    /**
     * #1126 r2 (g): the switch's front-end hold (the CEO's instruction on #1126: "front-end releases stay holding at Ready to publish"): while
     * it is on, an agent's release that changes what visitors see stops at Vetted ("ready to publish now or on a schedule") once its reviews
     * pass, and publishes only on Jason's Publish. Set by the switch (QueueReview::flowSwitch), lifted by Jason (queue.py switch 1126 front-off).
     */
    public const FRONT_HOLD = 'Ready to publish:';
    public const FRONT_KEY = 'front_hold';
    public static function frontHold(PDO $pdo): bool
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([self::FRONT_KEY]); return (string) $st->fetchColumn() === '1'; } catch (Throwable $e) { return false; }
    }
    public static function setFrontHold(PDO $pdo, bool $on, string $who = ''): void
    {
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::FRONT_KEY, $on ? '1' : '0']);
    }
    /**
     * #1126 (the CEO's record, move 14854, after Jason's Tier 5 "Lift A", move 14752): with the front-end hold off, every release left at
     * Ready to publish (Vetted, its last step FRONT_HOLD's words) publishes through autoPublish, as it would have with no hold: back On
     * staging for a moment, its gate read again, then published (or held by rule 2, or refused at publish, each said on its record).
     * Called by QueueReview::flowSwitch('front-off') at once, and by tick() for any it missed. One its migrations paused stays. Never throws.
     */
    public static function publishReady(PDO $pdo): array
    {
        $out = [];
        try {
            if (self::frontHold($pdo) || self::held($pdo) !== '') return [];
            foreach ($pdo->query("SELECT id FROM site_releases WHERE state = 'vetted' AND paused = 0 ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_COLUMN) as $id) {
                try {
                    $r = self::get($pdo, (int) $id);
                    if (!$r || $r['state'] !== 'vetted' || !empty($r['paused']) || !str_starts_with(self::lastWord($r), self::FRONT_HOLD)) continue;
                    $r['state'] = 'staged'; $r['vetted_by'] = null; $r['vetted_at'] = null;
                    self::note($r, 'The front-end hold is lifted (Jason\'s Tier 5 "Lift A", #1126 move 14752): it goes on from Ready to publish as any release whose reviews passed.', 0);
                    self::save($pdo, $r);
                    $l = (string) self::asSystem(fn () => self::autoPublish($pdo, (int) $id, 0, false));
                    $out[] = $l !== '' ? $l : 'Release #' . (int) $id . ': the front-end hold is lifted.';
                } catch (Throwable $e) { error_log('front-end hold lifted, release #' . $id . ': ' . $e->getMessage()); }
            }
        } catch (Throwable $e) { error_log('front-end hold lifted: ' . $e->getMessage()); }
        return $out;
    }

    /** A front-end agent release whose reviews passed: Vetted, said once on its record; Jason's Publish (or a schedule) takes it live. */
    private static function readyToPublish(PDO $pdo, int $id, string $why, int $uid = 0): string
    {
        $r = self::get($pdo, $id); if (!$r || $r['state'] !== 'staged') return '';
        $r['state'] = 'vetted'; $r['vetted_by'] = $uid ?: null; $r['vetted_at'] = gmdate('Y-m-d H:i:s');
        self::note($r, mb_substr($why, 0, 400), $uid); self::save($pdo, $r);
        return 'Release #' . $id . ' is ready to publish: ' . substr($why, strlen(self::FRONT_HOLD) + 1);
    }

    /** A7: agentGate's words for a release held for its visitor-facing reviews, and for one a review sent back. */
    public const AGENT_HOLD = 'Held for its reviews:';
    public const AGENT_BACK = 'Back to the agent:';
    /** #1136 r7 (Jason's tier mandate, move 7899): whether an agent's release's wait goes to the Founder (an email): only a Tier 5 hold does. Pure. */
    public static function agentWaitAsksFounder(string $why): bool
    {
        if (str_starts_with($why, self::AGENT_HOLD) || str_starts_with($why, self::AGENT_BACK) || str_starts_with($why, self::FRONT_HOLD)) return false;   // the agents' reviews, back to the agent, or Ready to publish (#1126)
        return (bool) preg_match('/\bFounder ruling \(Tier 5\)/', $why);
    }

    /** #1136 r7: tier4Gate's words for a Tier 4 review that asked for changes (a release-review call's "changes"). */
    public const T4_CHANGES = 'Changes asked:';

    /** A release's files as agentGate reads them: path => [new, live or null]. */
    private static function filesOf(array $r): array
    {
        $files = [];
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) { $new = @file_get_contents(self::dir((int) $r['id']) . '/new/' . $p); $old = is_file(self::liveRoot() . '/' . $p) ? @file_get_contents(self::liveRoot() . '/' . $p) : null; $files[$p] = [(string) $new, $old === false ? null : $old]; }
        return $files;
    }

    /**
     * #1136 r7 (#534's resend fast path, for the reviews): the reviews of the build a review sent back, for the release that resends it:
     * ['rid', 'zip', 'what' (the changes asked), 'pass' => ['design'|'exec' => ['by', 'role', 'words', 'at']], 'files'], when release $rid
     * carries the same ticket, is newer, and changes no file that one didn't ($paths, else its own files). Else null.
     */
    public static function carried(PDO $pdo, int $rid, ?array $paths = null): ?array
    {
        try {
            $st = $pdo->prepare('SELECT k, v FROM site_release_settings WHERE k IN (?, ?)'); $st->execute(['ticket:' . $rid, 'wqticket:' . $rid]);
            $tk = 0; foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $v) if ((int) $v > 0) $tk = (int) $v;
            if ($tk < 1) return null;
            $st->execute(['reviewcarry:' . $tk, '']); $c = json_decode((string) ($st->fetchAll(PDO::FETCH_KEY_PAIR)['reviewcarry:' . $tk] ?? ''), true);
            if (!is_array($c) || (int) ($c['rid'] ?? 0) >= $rid || (int) ($c['rid'] ?? 0) < 1) return null;
            if ($paths === null) { $r = self::get($pdo, $rid); $paths = $r ? array_keys((array) ($r['files'] ?? [])) : []; }
            if (!$paths || array_diff($paths, (array) ($c['files'] ?? []))) return null;   // it changes a file that one didn't: reviewed in full
            return $c;
        } catch (Throwable $e) { return null; }
    }

    /**
     * #1136 r7: what an agent's held release still waits for, for its release-review call (TaskCall::onReviewHold): 'due' => ['design' =>
     * 'Design reviewer'] and/or ['exec' => '<the executive>'], with its ticket, zip, territory, the visitor-facing views its after look
     * changed, and the build it resends (carried()), when it is one. A review that asked for a Founder ruling leaves nothing due.
     */
    public static function reviewsDue(PDO $pdo, int $rid): array
    {
        $r = self::get($pdo, $rid); $out = ['rid' => $rid, 'ticket' => 0, 'zip' => '', 'area' => '', 'visitor' => [], 'due' => [], 'resend' => null];
        if (!$r) return $out;
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ticket:' . $rid]); $out['ticket'] = (int) $st->fetchColumn(); } catch (Throwable $e) {}
        if ($out['ticket'] < 1) return $out;
        $files = self::filesOf($r); $paths = array_keys($files); $out['zip'] = (string) $r['zip_name'];
        $t3 = self::holdArea($pdo, $r, $files); $out['area'] = $t3;   // #2035 r3g-2: ticket-tier too, as agentGate holds it (#632)
        if ($t3 !== '') { $exec = self::tier4Exec($pdo, $rid, $t3); $rv = self::tier4Review($pdo, $rid);
            $ok = $rv && $rv['verdict'] !== '' && $rv['by'] !== '' && (stripos($rv['by'], $exec) === 0 || stripos((string) $rv['role'], $exec) === 0);
            if ($ok && $rv['verdict'] === 'ruling') return $out;
            if (!$ok) $out['due']['exec'] = $exec; }
        $vis = self::visitorChanged($pdo, $rid); $out['visitor'] = $vis === null ? null : array_slice($vis, 0, 8);
        if ($vis !== []) { $a = self::agentReviews($pdo, $rid, $out['ticket'], $t3, $paths);
            if ($a['ruling'] !== '') { $out['due'] = []; return $out; }
            if (!$a['design']) $out['due']['design'] = 'Design reviewer';
            if (!$a['exec'] && !isset($out['due']['exec'])) $out['due']['exec'] = $a['who']; }
        if (($c = self::carried($pdo, $rid, $paths))) $out['resend'] = ['rid' => (int) $c['rid'], 'zip' => (string) ($c['zip'] ?? ''), 'asked' => (string) ($c['what'] ?? '')];
        return $out;
    }

    /** A7: the visitor-facing views its after look changed ([] none), or null when its verdict didn't say (held: unknown is never "none"). */
    public static function visitorChanged(PDO $pdo, int $rid): ?array
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['visitor:' . $rid]); $v = $st->fetchColumn(); } catch (Throwable $e) { return null; }
        if ($v === false) return null;
        $a = json_decode((string) $v, true); return is_array($a) ? array_values(array_map('strval', $a)) : null;
    }

    /**
     * A7: the reviews of an agent's release recorded on its ticket (session records, kind decision): "Design review of release #N:
     * pass|changes — …" by the Design reviewer, and "Tier 4 review of release #N: pass|changes — …" by its Tier 4 executive (the
     * territory's, TIER4_EXEC, else the executive over the ticket's lane, PmCommand::approverFor). The newest of each counts.
     */
    public static function agentReviews(PDO $pdo, int $rid, int $tk, string $area = '', ?array $paths = null): array
    {
        $who = self::TIER4_EXEC[$area] ?? '';
        if ($who === '') { try { require_once __DIR__ . '/PmCommand.php'; require_once __DIR__ . '/GaugeTasks.php'; $t = GaugeTasks::task($pdo, $tk); $who = $t ? PmCommand::approverFor($pdo, $t, 4) : ''; } catch (Throwable $e) { $who = ''; } }
        $who = preg_replace('/^the\s+|\s*\(.*$/i', '', (string) $who); if ($who === '' || stripos($who, 'executive over') !== false) $who = 'CTO';   // no lane executive found: the CTO, as for public addresses (TIER4_EXEC)
        $out = ['design' => false, 'exec' => false, 'changes' => '', 'who' => $who, 'ruling' => '', 'rec' => []];
        $seen = [];
        try {
            $st = $pdo->prepare("SELECT session, role, body, at FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?) ORDER BY id");
            $st->execute([$tk, 'Design review of release #' . $rid . ':%', 'Tier 4 review of release #' . $rid . ':%']);
            $seen = []; $own = self::builders($pdo, $rid, $tk);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
                if (!preg_match('/^(Design|Tier 4) review of release #\d+:\s*(pass|changes|tier 5)\b\.?\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu', (string) $x['body'], $m)) continue;
                if (self::isOwn((string) $x['session'], $own)) continue;   // #2067 r3: a session never reviews its own release (blueprint: the builder never checks its own work)
                $by = (string) $x['session'] . ' ' . (string) $x['role'];
                if (strtolower($m[1]) === 'design' ? stripos($by, 'design') === false : !self::reviewerIs($who, (string) $x['session'], (string) $x['role'])) continue;   // only the reviewer's own record counts
                $seen[strtolower($m[1])] = [strtolower($m[2]), trim((string) $m[3]), (string) $x['role'] ?: (string) $x['session'], (string) $x['session'], (string) ($x['at'] ?? '')];
            }
            foreach ($seen as $k => [$verdict, $words, $role, $sess, $at]) {
                $out['rec'][$k === 'design' ? 'design' : 'exec'] = ['verdict' => $verdict, 'words' => mb_substr($words, 0, 300), 'role' => $role, 'by' => $sess, 'at' => $at];
                if ($verdict === 'tier 5') { if ($k !== 'design') $out['ruling'] = $words !== '' ? $words : 'a Founder ruling'; continue; }   // #1136 r7: never decided by a call
                if ($verdict === 'changes') { $out['changes'] = ($k === 'design' ? 'the Design reviewer' : 'the ' . $who) . ' asked for changes' . ($words !== '' ? ': ' . mb_substr($words, 0, 300) : ''); continue; }
                $out[$k === 'design' ? 'design' : 'exec'] = true;
            }
        } catch (Throwable $e) {}
        // #1136 r7: a resend carries the passes of the build it replaces (carried()): only what was asked is reviewed again
        if ((!$out['design'] || !$out['exec']) && ($c = self::carried($pdo, $rid, $paths))) {
            if (!$out['design'] && !isset($seen['design']) && isset($c['pass']['design'])) $out['design'] = true;
            if (!$out['exec'] && !isset($seen['tier 4']) && isset($c['pass']['exec']) && self::reviewerIs($who, (string) ($c['pass']['exec']['by'] ?? ''), (string) ($c['pass']['exec']['role'] ?? ''))) $out['exec'] = true;
        }
        return $out;
    }

    /**
     * #1136 r8: is a review record the named Tier 4 executive's own? Its role is matched by the executive's name, its slug or its
     * initials, as the Work queue records roles ("coo", "chief-operating-officer", "Chief Operating Officer", "COO"). #545's COO pass
     * (move 10040, role "coo") never counted against "Chief Operating Officer" (PmCommand::approverFor's roster name), so #545 sat held
     * on staging with both its reviews recorded. Pure.
     */
    /**
     * #2067 r3: who built release $rid: the sessions and runs that named its zip on ticket $tk (the queue move "release", applied as "Being
     * fixed in <zip>") or claimed its files for it (releases/checkouts.json, DecidingPm::claims). Their review of it never counts. Never throws.
     */
    public static function builders(PDO $pdo, int $rid, int $tk): array
    {
        $out = [];
        try {
            $r = self::get($pdo, $rid); $zip = trim((string) ($r['zip_name'] ?? ''));
            if ($zip === '' || $tk < 1) return [];
            $st = $pdo->prepare('SELECT session FROM control_gauge_task_git WHERE task_id = ? AND result LIKE ?'); $st->execute([$tk, '%Being fixed in ' . $zip . '%']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $s) foreach (self::idsIn((string) $s) as $i) $out[$i] = true;
            try { require_once __DIR__ . '/DecidingPm.php'; foreach ((array) (DecidingPm::claims() ?? []) as $c) if (is_array($c) && trim((string) ($c['release'] ?? '')) === $zip) foreach (self::idsIn((string) ($c['session'] ?? '')) as $i) $out[$i] = true; } catch (Throwable $e) {}
        } catch (Throwable $e) { error_log('release builders #' . $rid . ': ' . $e->getMessage()); }
        return array_keys($out);
    }

    /** Pure: the session and run ids a name carries ("Builder (session_01X…)" -> session_01X…, "… (pm-run 123, group 000)" -> pm-run 123). */
    public static function idsIn(string $s): array
    {
        preg_match_all('/\b(session_[A-Za-z0-9]{6,}|pm-run \d{6,})\b/', $s, $m);
        return array_values(array_unique($m[1]));
    }

    /** Pure: whether a review record's session is one of the release's builders (builders()). */
    public static function isOwn(string $session, array $builders): bool
    {
        foreach (self::idsIn($session) as $i) if (in_array($i, $builders, true)) return true;
        return false;
    }

    public static function reviewerIs(string $who, string $session, string $role): bool
    {
        if (trim($who) === '') return false;
        if (stripos($session . ' ' . $role, $who) !== false) return true;
        $names = function (string $s): array {
            $s = strtolower(trim((string) preg_replace(['/\s*\(.*$/s', '/^the\s+/i'], '', trim($s))));
            $w = preg_split('/[\s_&-]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (!$w) return [];
            $out = [implode(' ', $w), implode('-', $w)];
            if (count($w) >= 2) $out[] = implode('', array_map(fn ($x) => $x[0], $w));
            return $out;
        };
        return (bool) array_intersect($names($who), $names($role));
    }

    /** A7: an agent's release held on staging for its reviews: said once on the release and its ticket (the exact records), never to the Founder. */
    private static function agentHold(PDO $pdo, int $id, string $why): string
    {
        // #1136 r7 (R38): the hold is the event that starts the release-review call for each review still due (TaskCall::onReviewHold; once per
        // release and reviews due, so the tick's look again never repeats one)
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReviewHold($pdo, self::reviewsDue($pdo, $id)); } catch (Throwable $e) { error_log('review calls #' . $id . ': ' . $e->getMessage()); }
        $k = 'agenthold:' . $id; $first = true;
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); $was = $st->fetchColumn(); $first = $was === false || (string) $was !== $why; $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, mb_substr($why, 0, 1000)]); } catch (Throwable $e) {}
        if ($first) {
            $r = (array) self::get($pdo, $id); self::note($r, mb_substr($why, 0, 600), 0); self::save($pdo, $r);
            $tk = 0; try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ticket:' . $id]); $tk = (int) $st->fetchColumn(); } catch (Throwable $e) {}
            if ($tk > 0) { try { require_once __DIR__ . '/QueueDispatch.php';
                QueueDispatch::record($pdo, $tk, QueueDispatch::pm($pdo), 'decision', mb_substr('Release #' . $id . ' held for its reviews: ' . substr($why, strlen(self::AGENT_HOLD) + 1) . ' Each records on this ticket: "Design review of release #' . $id . ': pass|changes — …" (the Design reviewer) and "Tier 4 review of release #' . $id . ': pass|changes — …" (the executive named), as a decision.', 0, 1500), 'project-manager');
            } catch (Throwable $e) { error_log('agent hold #' . $id . ': ' . $e->getMessage()); } }
        }
        return 'Release #' . $id . ': ' . $why;
    }

    /** A7: a review asked for changes: the release is withdrawn (nothing on the live site changed) and its ticket goes back to the agent. */
    private static function agentBack(PDO $pdo, array $r, int $tk, string $what, string $area = ''): string
    {
        $id = (int) $r['id'];
        // #1136 r7: the reviews that passed carry to its resend (carried()); taken before it is withdrawn
        $pass = []; try { $a = self::agentReviews($pdo, $id, $tk, $area);
            foreach ((array) $a['rec'] as $k => $x) if (($x['verdict'] ?? '') === 'pass') $pass[$k] = $x;
            if ($area !== '' && !isset($pass['exec']) && ($t4 = self::tier4Review($pdo, $id)) && $t4['verdict'] === 'pass') $pass['exec'] = ['by' => $t4['by'], 'role' => $t4['role'], 'words' => mb_substr($t4['words'], 0, 300), 'at' => $t4['at']];
        } catch (Throwable $e) {}
        try { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['agenthold:' . $id]); } catch (Throwable $e) {}
        $line = self::withdrawAs($pdo, $r, 0, 'Withdrawn by itself: ' . mb_substr($what, 0, 400) . '. Nothing on the live site changed; task #' . $tk . ' goes back to its agent for a fixed build');
        try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $tk, QueueDispatch::pm($pdo), 'decision', mb_substr('Release #' . $id . ' withdrawn: ' . $what . '. Back to the agent: a fixed build answers it (A7).', 0, 1200), 'project-manager'); } catch (Throwable $e) {}
        // #1136 r7: the agent's rework starts (an apply call with the changes as its brief), now or when the review call that asked them ends
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReviewChanges($pdo, $tk, $id, (string) $r['zip_name'], $what, $pass, array_keys((array) ($r['files'] ?? []))); } catch (Throwable $e) { error_log('rework #' . $tk . ': ' . $e->getMessage()); }
        return self::AGENT_BACK . ' release #' . $id . ' (' . $what . ') ' . $line;
    }

    /** A7: a review was recorded (TaskCall::onRecord), or the tick looks again: a held agent release publishes, goes back, or keeps waiting. */
    public static function agentReviewed(PDO $pdo, int $rid): string
    {
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['agenthold:' . $rid]); if ($st->fetchColumn() === false) return '';
        $r = self::get($pdo, $rid);
        if (!$r || $r['state'] !== 'staged') { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['agenthold:' . $rid]); return ''; }
        // #1136 r8b: the review recorded is the approval, as a verdict's ping is (asPing): what follows (withdrawn, or published) acts as
        // the system with releases.publish, whoever's request carried the record. TaskCall::onRecord runs it in a web request with no staff
        // session (GaugeTasks::fromGit), where publish() refused #545 at 01:42 UTC on 2026-12-12 ("Sign in with your staff login first")
        return self::asSystem(function () use ($pdo, $rid, $r): string {
            $why = self::agentGate($pdo, $r, false);
            if (str_starts_with($why, self::AGENT_HOLD)) { self::agentHold($pdo, $rid, $why); return ''; }   // still waiting: said once (agentHold says a changed wait once; its calls are deduplicated)
            $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['agenthold:' . $rid]);
            if (str_starts_with($why, self::FRONT_HOLD)) return self::readyToPublish($pdo, $rid, $why);   // #1126 r2: reviews passed, the front-end hold keeps it at Ready to publish
            if ($why !== '') return $why;   // sent back (withdrawn), or another hold: said by its own step
            return self::autoPublish($pdo, $rid, 0, false);   // both passed: it goes on as any release (rule 2 included), saying so once
        });
    }

    /**
     * #1136 r8b: runs $fn as the system with releases.publish (the grant asPing gives a verdict's ping), then puts back the grant
     * it found (a staging-bar call's, or none), so a nested call never widens or clears its caller's. Only for steps a recorded
     * approval already authorizes (R3a), never for a person's own button.
     */
    public static function asSystem(callable $fn)
    {
        $was = self::$grant;
        self::$grant = array_values(array_unique(array_merge((array) $was, ['releases.publish'])));
        try { return $fn(); } finally { self::$grant = $was; }
    }

    /** A line in a release's record from the before-and-after check (BeforeAfter, Piece 3), as its other steps write theirs. */
    public static function noteFromCheck(PDO $pdo, int $id, string $msg): void
    {
        $r = self::get($pdo, $id); if (!$r) return;
        self::note($r, mb_substr($msg, 0, 400), 0); self::save($pdo, $r);
    }

    /**
     * The release check's verdict on a release on staging (named for the advocates until #1123; Piece 3, P3-2; decisions/0179's note "Piece 3's decisions"): it joins
     * the release's checks as "Release check (before and after)". A pass goes on as a release that passed always has (it
     * publishes by itself, or waits for review when $hold: its release.json asks, or the day's minutes are spent, DB4); a
     * block withdraws it as a failed check does, and puts the failure in the Work queue (DB2); an incomplete look (the
     * accounts couldn't sign in) is asked again by BeforeAfter; after its last look the release stays on staging, unpublished,
     * with a ticket for the IT Manager, and only then reaches the Founder, in an email that says it couldn't be judged, never
     * "its checks passed" (ruling 1, 2026-11-28). Returns the line for the run.
     */
    public static function checkedByAdvocates(PDO $pdo, int $id, array $v, bool $hold): string
    {
        $r = self::get($pdo, $id);
        if (!$r || $r['state'] !== 'staged') return 'Release #' . $id . ': its before-and-after verdict came, but it isn\'t on staging any more.';
        require_once __DIR__ . '/BeforeAfter.php';
        $ok = $v['verdict'] === 'pass' ? true : ($v['verdict'] === 'block' ? false : null);
        if (is_array($v['visitor'] ?? null)) { try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['visitor:' . $id, json_encode($v['visitor'], JSON_UNESCAPED_SLASHES)]); } catch (Throwable $e) {} }   // A7: what it changed for visitors
        $detail = $v['verdict'] === 'pass' ? $v['views'] . ' views, before and after: nothing this release caused is worse'
            : ($v['verdict'] === 'block' ? $v['blocks'] . ' problem' . ($v['blocks'] === 1 ? '' : 's') . ': ' . $v['first'] : 'Couldn\'t be judged in ' . BeforeAfter::INCOMPLETE_LOOKS . ' looks (the test accounts couldn\'t sign in): it stays on staging, unpublished, and waits for a person; a ticket is with the IT Manager');
        $items = array_values(array_filter((array) ($r['checks']['items'] ?? []), fn ($i) => !BeforeAfter::isItem($i[0] ?? '')));
        $items[] = [BeforeAfter::ITEM, $ok, $detail . ($v['run'] !== '' ? ' · ' . $v['run'] : '')];
        $first = ''; foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        $r['checks'] = ['ok' => $first === '', 'where' => 'staging', 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first];
        $r['checks_ok'] = $first === '';
        self::note($r, 'The release check (before and after): ' . ($ok === true ? 'passed (' . $detail . ').' : ($ok === false ? 'blocked it: ' . $v['first'] : 'couldn\'t judge it in ' . BeforeAfter::INCOMPLETE_LOOKS . ' looks (the test accounts couldn\'t sign in). It stays on staging, unpublished: it waits for the Founder, and a ticket is in the Work queue for the IT Manager.')), 0);
        self::save($pdo, $r);
        if ($ok === null) {   // Jason's ruling 1 (2026-11-28): an incomplete look never goes to the Founder and never publishes; the IT Manager (11) gets a ticket
            require_once __DIR__ . '/GaugeTasks.php';
            $t = self::onItsTicket($pdo, $id, 'ba-incomplete:' . $id, 'The before-and-after check couldn\'t judge release #' . $id . ' in ' . BeforeAfter::INCOMPLETE_LOOKS . ' looks',
                'For the IT Manager (11). The test accounts couldn\'t sign in on each look, so nothing was compared.' . ($v['run'] !== '' ? ' The last report: ' . $v['run'] . '.' : '') . ' The release stays on staging, unpublished: never live unchecked. Find why the sign-in fails (https://github.com/degraffics/traversence/actions/workflows/beforeafter.yml), then send it again.', 2, 'system · before-and-after check');
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'release-qa-lead' WHERE id = ? AND ticket = 'audit' AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}   // R2's lane column, where it exists; only its own audit ticket's (#2031)
            // it reaches the Founder only now, after its last look, and the email says it couldn't be judged (the CEO's shape of ruling 1, 2026-11-28)
            return self::sendForReview($pdo, (array) self::get($pdo, $id), 0) . ' The before-and-after check couldn\'t judge it in ' . BeforeAfter::INCOMPLETE_LOOKS . ' looks; it stays on staging, unpublished. Task #' . $t . ' in the Work queue (the IT Manager).';
        }
        if ($ok === false && ($v['done_misses'] ?? []) !== []) {
            // #2067 (0183 §2): a Done-when item unmet on staging, before publish: withdrawn, and the miss is its re-take's brief (agentBack:
            // the decision on its ticket and the rework call, as a review's "changes"); a release naming no ticket withdraws as below
            $tk = 0; try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $id]); $tk = (int) $st->fetchColumn(); } catch (Throwable $e) {}
            $r1 = (array) self::get($pdo, $id);
            if ($tk > 0 && ($r1['state'] ?? '') === 'staged') return self::agentBack($pdo, $r1, $tk, 'its Done when isn\'t met on staging: ' . mb_substr(implode('; ', $v['done_misses']), 0, 900) . ($v['run'] !== '' ? ' (the report: ' . $v['run'] . ')' : ''));
        }
        if ($ok === false) {
            $w = self::selfWithdraw($pdo, (array) self::get($pdo, $id));
            require_once __DIR__ . '/GaugeTasks.php';
            $t = self::onItsTicket($pdo, $id, 'ba:' . $id, 'Release #' . $id . ' was stopped by the before-and-after check: ' . mb_substr($v['first'], 0, 200),
                'A view was worse after it, caused by its own changed lines (decisions/0179 rule 2\'s four rules): ' . $v['first'] . '. It withdrew itself; nothing on the live site changed. Fix it and send it again.' . ($v['run'] !== '' ? ' The report: ' . $v['run'] : ''), 2, 'system · before-and-after check');
            GaugeTasks::onReleaseStopped($pdo, $t, $id, 'release #' . $id . ' was stopped by the before-and-after check: ' . mb_substr((string) $v['first'], 0, 200));   // #2067 r6
            return ($w !== '' ? $w : 'Release #' . $id . ': stopped by the before-and-after check.') . ' Task #' . $t . ' in the Work queue.';
        }
        return self::autoPublish($pdo, $id, 0, $hold);
    }

    /**
     * #2031 (Jason, 2026-12-16: "a ticket should not spawn multiple tickets that clog the queue"): what a check finds about a release
     * (its publish refused, its check stopped it or couldn't judge it) is a state and a record on the release's own Work ticket
     * (wqticket:<id>), never a new ticket; only a release that names no open ticket gets the audit ticket (one per key, auditOpen).
     * Returns the ticket it is on.
     */
    public static function onItsTicket(PDO $pdo, int $id, string $key, string $what, string $why, int $tier, string $owner): int
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $tk = 0;
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $id]); $tk = (int) $st->fetchColumn(); } catch (Throwable $e) {}
        $t = $tk > 0 ? GaugeTasks::task($pdo, $tk) : null;
        if ($t && $t['cleared_at'] === null && $t['undone_at'] === null) {
            try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $tk, $owner, 'decision', mb_substr($what . '. ' . $why . ' (No new ticket: it is said on this one, #2031.)', 0, 2000), 'project-manager'); return $tk; }
            catch (Throwable $e) { error_log('release #' . $id . ' on ticket #' . $tk . ': ' . $e->getMessage()); }
        }
        return GaugeTasks::auditOpen($pdo, $key, $what, $why, $tier, $owner);
    }

    public static function selfWithdraw(PDO $pdo, array $r): string
    {
        if ($r['state'] !== 'staged' || $r['checks_ok'] !== false || !self::fromGitRelease($r)) return '';   // checked and failed only, never not checked yet
        $first = (string) ($r['checks']['first_fail'] ?? 'a check failed');
        return 'Release #' . $r['id'] . ': ' . self::withdrawAs($pdo, $r, 0, 'Withdrawn by itself: its checks on staging failed (' . mb_substr($first, 0, 400) . '). Nothing on the live site changed; the session that built it sends a fixed build');
    }

    /** A new build that names earlier ones it replaces ("replaces" in its release.json: zip names or release numbers). */
    private static function replaceEarlier(PDO $pdo, int $id, array $names): array
    {
        $out = [];
        foreach (array_slice($names, 0, 10) as $n) {
            $n = trim((string) $n); if ($n === '') continue;
            $st = is_numeric(ltrim($n, '#'))
                ? $pdo->prepare("SELECT id FROM site_releases WHERE id = ? AND id <> ? AND state IN ('planned', 'approved', 'staged', 'vetted', 'scheduled')")
                : $pdo->prepare("SELECT id FROM site_releases WHERE (zip_name = ? OR zip_name = CONCAT(?, '.zip')) AND id <> ? AND state IN ('planned', 'approved', 'staged', 'vetted', 'scheduled')");
            $st->execute(is_numeric(ltrim($n, '#')) ? [(int) ltrim($n, '#'), $id] : [$n, $n, $id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $old) {
                $o = self::get($pdo, (int) $old);
                if ($o) { self::withdrawAs($pdo, $o, 0, 'Replaced by release #' . $id . ', a fixed build, and withdrawn by itself'); $out[] = 'Release #' . $old . ' withdrawn: replaced by #' . $id . '.'; }
            }
        }
        return $out;
    }

    /** What a zip's release.json says ([] when it can't be read). */
    private static function planOf(string $zipData): array
    {
        if (!class_exists('ZipArchive')) return [];
        $tmp = tempnam(sys_get_temp_dir(), 'tvplan'); file_put_contents($tmp, $zipData);
        $z = new ZipArchive(); $p = [];
        if ($z->open($tmp) === true) { $j = json_decode((string) $z->getFromName('release.json'), true); $p = is_array($j) ? $j : []; $z->close(); }
        @unlink($tmp);
        return $p;
    }

    /** A failed check: an email to whoever approved the plan (and the Pulse case turns red). A system email: no cost. */
    private static function alert(PDO $pdo, array $r, string $what): void
    {
        try {
            $uid = (int) ($r['plan_by'] ?: $r['created_by']);
            if (!$uid) return;
            $st = $pdo->prepare('SELECT email FROM users WHERE id = ?'); $st->execute([$uid]);
            $to = (string) $st->fetchColumn();
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return;
            require_once __DIR__ . '/Mailer.php';
            Mailer::send($to, 'Release #' . $r['id'] . ' is paused: a check failed', 'Release #' . $r['id'] . ' (' . $r['title'] . ') is paused at step ' . $r['step'] . ' of 3: ' . $what
                . "\n\nNothing was undone. Open System Configuration → Releases to carry on, turn it off or roll it back: https://traversence.com/admin/config/releases"
                . "\n\nSomething not right? Write to support@traversence.com.");
        } catch (Throwable $e) { error_log('release alert: ' . $e->getMessage()); }
    }

    // ---- the scheduled job -----------------------------------------------------------------------------------------------

    /**
     * #754 (decisions/0179 §Orders 6, 8): what the daily digest says about releases: those that went live in the last 24 hours (id, title,
     * minutes from the inbox to Live), the releases per day over the last 7 days, and the median inbox-to-Live minutes over them (created_at is
     * when the build was taken from the inbox). No per-release Live email exists: this is where Live is told; alarms still go out at once. Never throws.
     */
    public static function digest(PDO $pdo): array
    {
        $out = ['live' => [], 'per_day' => 0.0, 'median_min' => null, 'n' => 0];
        try {
            self::ensure($pdo);
            $rows = $pdo->query("SELECT id, title, zip_name, created_at, live_at FROM site_releases WHERE live_at IS NOT NULL AND live_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY ORDER BY live_at")->fetchAll(PDO::FETCH_ASSOC);
            $mins = []; $cut = time() - 86400;
            foreach ($rows as $x) {
                $m = max(0, (int) round((strtotime((string) $x['live_at'] . ' UTC') - strtotime((string) $x['created_at'] . ' UTC')) / 60)); $mins[] = $m;
                if (strtotime((string) $x['live_at'] . ' UTC') >= $cut) $out['live'][] = ['id' => (int) $x['id'], 'title' => (string) ($x['title'] !== '' ? $x['title'] : $x['zip_name']), 'min' => $m];
            }
            $out['n'] = count($rows); $out['per_day'] = round(count($rows) / 7, 1); $out['median_min'] = self::medianOf($mins);
        } catch (Throwable $e) { error_log('releases digest: ' . $e->getMessage()); }
        return $out;
    }

    /** The median of whole numbers (null when none). Pure. */
    public static function medianOf(array $v): ?int
    {
        if (!$v) return null;
        sort($v); $n = count($v); $h = intdiv($n, 2);
        return $n % 2 ? (int) $v[$h] : (int) round(($v[$h - 1] + $v[$h]) / 2);
    }

    /** Publishes what's due and moves live releases on when their time comes (releases_tick, which runs the release watch,
     *  ReleaseWatch::tick, before it). Returns lines for its log. */
    public static function tick(PDO $pdo): array
    {
        self::ensure($pdo);
        $out = [];
        // the release pipeline paused: only the release that turns it off moves; the rest stay exactly where they are
        $paused = self::held($pdo) !== '';
        if ($paused) $out[] = 'The release pipeline is paused: nothing taken in, put on staging, published or moved on a step.';
        // resumed: a release that passed on staging while it was paused publishes now, as it would have then
        if (!$paused) foreach ($pdo->query("SELECT k FROM site_release_settings WHERE k LIKE 'autopub:%'")->fetchAll(PDO::FETCH_COLUMN) as $k) {
            $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]);
            try { $l = self::autoPublish($pdo, (int) substr((string) $k, 8), 0, false); if ($l !== '') $out[] = $l; } catch (Throwable $e) { error_log('releases tick, ' . $k . ': ' . $e->getMessage()); }
        }
        // A7: an agent's release held for its visitor-facing reviews publishes once both pass (agentReviewed asks at once; this is the fallback)
        if (!$paused) foreach ($pdo->query("SELECT k FROM site_release_settings WHERE k LIKE 'agenthold:%'")->fetchAll(PDO::FETCH_COLUMN) as $k) {
            try { $l = self::agentReviewed($pdo, (int) substr((string) $k, 10)); if ($l !== '') $out[] = $l; } catch (Throwable $e) { error_log('releases tick, ' . $k . ': ' . $e->getMessage()); }
        }
        // #1136 r7: an agent's release on staging that waits for its reviews with no hold of its own (sent for a person's review before the
        // review calls, as #546 for its CIO review at 00:34 UTC on 2026-12-12) is held for them now: its calls start, or its reviews decide it
        if (!$paused) foreach ($pdo->query("SELECT r.id FROM site_releases r JOIN site_release_settings t ON t.k = CONCAT('ticket:', r.id) WHERE r.state = 'staged' AND r.checks_ok = 1
                AND NOT EXISTS (SELECT 1 FROM site_release_settings h WHERE h.k = CONCAT('agenthold:', r.id)) ORDER BY COALESCE(r.staged_at, r.created_at), r.id LIMIT 5")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try { $r = self::get($pdo, (int) $id); if (!$r) continue; $why = self::agentGate($pdo, $r, false);
                if (str_starts_with($why, self::AGENT_HOLD)) $out[] = self::agentHold($pdo, (int) $id, $why); elseif (str_starts_with($why, self::AGENT_BACK)) $out[] = $why;
                elseif (str_starts_with($why, self::FRONT_HOLD)) $out[] = self::readyToPublish($pdo, (int) $id, $why);
                // #149 (#351, #353 sat at staged with a passed after look): the gate says "publish alone" ('') and nothing acted on it. Now the
                // tick publishes it, oldest staged first so two staged together go live in their staged order; a file moved on live is refused
                // loudly by autoPublish (refusedAtPublish: its record, a ticket), never left silent
                elseif ($why === '' && !str_starts_with(self::lastWord($r), 'Passed on staging, but its publish was refused')) { $l = (string) self::asSystem(fn () => self::autoPublish($pdo, (int) $id, 0, false)); if ($l !== '') $out[] = $l; } }
            catch (Throwable $e) { error_log('releases tick, agent release #' . $id . ': ' . $e->getMessage()); }
        }
        // #1126 (the CEO's move 14854): the front-end hold off, a release still at Ready to publish publishes (flowSwitch's front-off does it at once)
        if (!$paused) foreach (self::publishReady($pdo) as $l) $out[] = $l;
        // a build from git left at Planned or Plan approved (its zip here, nothing wrong with it now) goes on by itself (#106,
        // 2026-11-17: a rebuilt zip sat at Plan approved until a person pressed Put it on staging); a person's own upload waits for them
        foreach ($pdo->query("SELECT id FROM site_releases WHERE state IN ('planned', 'approved') AND updated_at < NOW() - INTERVAL 10 MINUTE ORDER BY id LIMIT 5")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $r = self::get($pdo, (int) $id);
            if (!$r || !self::fromGitBuild($r)) continue;
            if ($paused && !self::resumesPipeline($pdo, $r)) continue;
            // one waiting for its before look stays off staging until that look is in (BeforeAfter::step puts it on): staged
            // meanwhile, the look would be half of staging with the change already on (#304, 2026-11-26: staged at 11:00 while
            // its before look ran 10:46 to 11:13)
            require_once __DIR__ . '/BeforeAfter.php';
            if (($ba = BeforeAfter::state($pdo, (int) $id)) && ($ba['phase'] ?? '') === 'before') continue;
            try { $out[] = self::straightOn($pdo, (int) $id, 0); } catch (Throwable $e) { error_log('releases tick, staging #' . $id . ': ' . $e->getMessage()); }
        }
        foreach ($pdo->query("SELECT id FROM site_releases WHERE state = 'staged' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try { $w = self::selfWithdraw($pdo, (array) self::get($pdo, (int) $id)); if ($w !== '') $out[] = $w; }
            catch (Throwable $e) { error_log('releases tick, withdrawing #' . $id . ': ' . $e->getMessage()); }
        }
        try { foreach (self::recordBehind($pdo) as $l) $out[] = $l; } catch (Throwable $e) { error_log('releases tick, records: ' . $e->getMessage()); }
        foreach ($pdo->query("SELECT id FROM site_releases WHERE state IN ('scheduled', 'live') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $r = self::get($pdo, (int) $id);
            if ($paused && !self::resumesPipeline($pdo, (array) $r)) continue;   // no scheduled publish, no step on
            try {
                if ($r['state'] === 'scheduled' && strtotime((string) $r['schedule_at'] . ' UTC') <= time()) { $out[] = '#' . $id . ': ' . self::publish($pdo, $r, 0, ''); continue; }
                if ($r['state'] !== 'live' || $r['paused'] || $r['step'] >= 3 || $r['advance'] !== 'schedule' || $r['switch_key'] === '') continue;
                $s = self::settings($pdo);
                $after = $r['step'] === 1 ? $s['members_after_h'] : $s['everyone_after_h'];
                if (strtotime((string) $r['step_at'] . ' UTC') + $after * 3600 > time() || !self::inWindow($pdo)) continue;
                $out[] = '#' . $id . ': ' . self::nextStep($pdo, $r, 0, true);
            } catch (Throwable $e) { $out[] = '#' . $id . ': ' . $e->getMessage(); error_log('releases tick #' . $id . ': ' . $e->getMessage()); }
        }
        return $out;
    }

    // ---- the zips, for FTP ---------------------------------------------------------------------------------------------

    /** The release's own zip, or its rollback zip (the previous copies, and a list of its new files to delete): [path, name]. */
    public static function zip(PDO $pdo, int $id, string $which): array
    {
        self::need('releases.publish');
        $r = self::get($pdo, $id);
        if (!$r) throw new RuntimeException('That release isn\'t here.');
        if ($r['state'] === 'planned') throw new RuntimeException('The zips are ready once the plan is approved.');
        $dir = self::dir($id);
        if ($which === 'release') {
            if (!is_file($dir . '/release.zip')) throw new RuntimeException('Its zip isn\'t kept any more.');
            return [$dir . '/release.zip', 'release-' . $id . '.zip'];
        }
        if (!class_exists('ZipArchive')) throw new RuntimeException('The server\'s PHP can\'t make zips.');
        $f = $dir . '/rollback.zip';
        $z = new ZipArchive();
        if ($z->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Couldn\'t make the rollback zip.');
        $new = []; $root = self::liveRoot();
        foreach ($r['files'] as $p => $x) {
            if (preg_match('#^app/migrations/#', $p)) continue;
            $existed = array_key_exists('existed', $x) ? (bool) $x['existed'] : $x['live_was'] !== null;
            if (!$existed) { $new[] = $p; continue; }
            $src = is_file($dir . '/old/' . $p) ? $dir . '/old/' . $p : ($r['state'] === 'live' || $r['state'] === 'off' ? null : $root . '/' . $p);   // not live yet: today's live copy is the previous one
            if ($src && is_file($src)) $z->addFile($src, $p);
        }
        $z->addFromString('ROLLBACK.txt', "Rollback for release #$id (" . $r['title'] . ").\nUpload these files over the live ones. Then delete these files, which the release added:\n" . ($new ? implode("\n", $new) : '(none)') . "\nMigrations aren't undone: they only added.\n");
        $z->close();
        return [$f, 'rollback-' . $id . '.zip'];
    }

    // ---- the record in git -------------------------------------------------------------------------------------------------

    /** Writes the release to deliveries/releases/ in the docs repo (best effort: the page says when it couldn't). */
    private static function record(PDO $pdo, array $r): void
    {
        try {
            require_once __DIR__ . '/DocsRepo.php';
            if (!DocsRepo::canSave()) return;
            $slug = gmdate('Y-m-d', strtotime((string) $r['created_at'] . ' UTC')) . '-' . $r['id'] . '-' . (substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $r['title'])), '-'), 0, 40) ?: 'release');
            $doc = ['id' => $r['id'], 'title' => $r['title'], 'why' => $r['why'], 'proposals' => $r['proposals'], 'zip' => $r['zip_name'], 'switch' => $r['switch_key'],
                    'advance' => $r['advance'], 'state' => $r['state'], 'step' => $r['step'], 'paused' => (bool) $r['paused'], 'urgent' => $r['urgent'],
                    'schedule_at' => $r['schedule_at'], 'plan_at' => $r['plan_at'], 'staged_at' => $r['staged_at'], 'vetted_at' => $r['vetted_at'], 'live_at' => $r['live_at'],
                    'files' => $r['files'], 'migrations' => self::migrations($r), 'checks' => $r['checks'], 'log' => $r['log']];
            $res = DocsRepo::saveRecord('deliveries/releases/' . $slug . '.json', json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Release #' . $r['id'] . ': ' . self::STATES[$r['state']]);
            // the record in git is what the batch strip, the zip check's in-flight list and the deliveries log read: one that
            // didn't save is remembered and saved again by the 10-minute job (recordBehind), never left behind silently
            if (!empty($res['ok'])) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['rec:' . (int) $r['id'], self::recKey($r)]); return; }
            error_log('release record #' . $r['id'] . ': ' . ($res['error'] ?? ''));
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['rec:' . (int) $r['id'], 'behind: ' . mb_substr((string) ($res['error'] ?? 'not saved'), 0, 200)]);
        } catch (Throwable $e) { error_log('release record: ' . $e->getMessage()); }
    }

    /** What a saved record held: its state and how many log lines, so a later change shows it's behind. */
    private static function recKey(array $r): string { return (string) $r['state'] . '|' . count((array) $r['log']); }

    /**
     * Records in git that are behind the release (one didn't save, or none was ever kept, as #301's Live, 2026-11-26):
     * saved again, the last two days' releases, once each tick. A record that still won't save says so on its card.
     */
    public static function recordBehind(PDO $pdo): array
    {
        self::ensure($pdo);
        require_once __DIR__ . '/DocsRepo.php';
        if (!DocsRepo::canSave()) return [];
        $out = [];
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?');
        foreach ($pdo->query("SELECT id FROM site_releases WHERE updated_at > NOW() - INTERVAL 2 DAY ORDER BY id LIMIT 40")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $r = self::get($pdo, (int) $id); if (!$r) continue;
            $st->execute(['rec:' . (int) $id]); $was = $st->fetchColumn();
            if ($was === self::recKey($r)) continue;
            self::record($pdo, $r);
            $st->execute(['rec:' . (int) $id]); $now = (string) $st->fetchColumn();
            $out[] = 'Release #' . $id . ': ' . ($now === self::recKey($r) ? 'its record in git caught up (' . self::STATES[$r['state']] . ').' : 'its record in git is still behind: ' . substr($now, 8));
        }
        return $out;
    }

    /** '' when the release's record in git matches it; else the line its card shows. */
    public static function recordLine(PDO $pdo, int $id): string
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['rec:' . $id]); $v = (string) $st->fetchColumn(); } catch (Throwable $e) { return ''; }
        return str_starts_with($v, 'behind: ') ? 'Its record in git didn\'t save (' . substr($v, 8) . '); the site saves it again every 10 minutes.' : '';
    }

    // ---- Pulse -------------------------------------------------------------------------------------------------------------

    /** The releases waiting on someone or paused: [key, severity, title, why, when, action word]. */
    public static function pulseItems(PDO $pdo): array
    {
        self::ensure($pdo);
        $out = [];
        // the release pipeline paused: one case while it's on, its Resume a button (release:0, Releases::act's switch)
        $p = self::pipeline($pdo);
        if ($p['on']) $out[] = ['release:0', 'alert', 'Release pipeline paused', 'Paused by ' . ($p['name'] ?: 'someone') . ': ' . $p['why'] . '. Nothing is taken in, put on staging, published or moved on a step until it\'s resumed; Turn off, Roll back and Withdraw still work.', $p['at'], 'Resume'];
        foreach ($pdo->query("SELECT * FROM site_releases WHERE state IN ('planned', 'approved', 'staged', 'vetted', 'scheduled', 'live', 'off') ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $r = self::decode($row);
            if ($r['state'] === 'live' && $r['step'] >= 3 && !$r['paused']) continue;   // done: nothing to do
            if ($r['state'] === 'live' && !$r['paused'] && $r['advance'] === 'schedule') continue;   // moving on by itself
            if ($r['state'] === 'scheduled') continue;
            [$line, $tone] = self::standing($r);
            $sev = $tone === 'bad' ? 'alert' : 'update';
            $out[] = ['release:' . $r['id'], $sev, 'Release #' . $r['id'] . ': ' . $r['title'], $line, (string) $r['updated_at'], self::nextWord($r)];
        }
        return $out;
    }

    private static function nextWord(array $r): string
    {
        if ($r['state'] === 'live' && $r['paused']) return 'Decide';
        return match ($r['state']) { 'planned' => 'Approve the plan', 'approved' => 'Put it on staging', 'staged' => $r['checks_ok'] ? 'Look, then Publish' : 'See the checks', 'vetted' => 'Publish', 'live' => 'Publish next step', 'off' => 'Roll back', default => 'Open' };
    }

    /** The Pulse case's steps: its next move as a button (decisions: a step doable from the case is a button). */
    public static function pulseSteps(PDO $pdo, int $id, callable $s): array
    {
        if ($id === 0) {   // the release pipeline's pause
            $p = self::pipeline($pdo);
            if (!$p['on']) return [$s('Open Releases', 'The release pipeline is running.', ['tool', '/admin/config/releases'])];
            return [$s('Why it\'s paused', 'Paused by ' . ($p['name'] ?: 'someone') . ' at ' . gmdate('M j, H:i', (int) strtotime($p['at'] . ' UTC')) . ' UTC: ' . $p['why'] . "\n\nWhile it's paused, builds wait in git untouched, uploads are refused, nothing goes onto staging or live, and no live release steps on. Turn off, Roll back and Withdraw still work.", ['tool', '/admin/config/releases#rel-0']),
                $s('Resume the pipeline', 'Each release carries on from where it was within 10 minutes; a live release\'s next step waits as long again as the pause took.', ['do', 'rel_resume', 'Resume'])];
        }
        $r = self::get($pdo, $id);
        $page = '/admin/config/releases#rel-' . $id;
        if (!$r) return [$s('Open Releases', 'The release isn\'t here any more.', ['tool', '/admin/config/releases'])];
        $ch = self::changes($r);
        $read = $s('Read the release', ($ch ? "What changes:\n" . implode("\n", array_map(fn ($c) => '• ' . $c[0] . ($c[1] !== '' ? ' (' . $c[1] . ')' : ''), array_slice($ch, 0, 12))) . "\n\n" : '') . 'Its files, plan and checks are on System Configuration → Releases.', ['tool', $page]);
        $pubStg = fn (string $t) => $s($t, 'An upload on staging goes live with staging\'s own work (decisions/0165): preview it, choose any conflict, then Publish, on System Configuration → Staging or the site manager.', ['tool', '/admin/config/staging#against']);
        if ($r['state'] === 'live' && $r['paused']) return [$read,
            $s('Carry on', 'If the failed check doesn\'t matter, carry on from this step.', ['do', 'rel_resume', 'Carry on']),
            $s('Turn it off', 'Its switch off for everyone at once; the files stay.', ['do', 'rel_off', 'Turn off']),
            $s('Roll it back', 'The previous copy of every file goes back.', ['do', 'rel_back', 'Roll back'])];
        if ($r['state'] === 'staged' && !self::reviewed($pdo, $id))
            return [$read, $s('Review it on staging', 'Use it there, then in the site manager at the top: Review ▸ UI, UX and Functional, each Approve or Needs changes. Publish opens when all three are approved.')
                + ['ext' => ['staging (signed in as you)', 'https://traversence.com/admin/api/config/releases?action=enter&id=' . $id . '&as=me&to=%2F']]];
        return match ($r['state']) {
            'planned' => [$read, $s('Approve the plan', 'Check its title, switch and how it advances on the page first (it can be changed there).', ['do', 'rel_approve', 'Approve the plan'])],
            'approved' => [$read, $s('Put it on staging', 'Copies its files to staging.trvgo.us, runs its migrations there and its checks.', ['do', 'rel_stage', 'Put it on staging'])],
            'staged' => $r['checks_ok'] ? [$read, self::fromGitRelease($r) ? $s('Look at it on staging, then publish it', 'Open staging (its site manager has Publish ▾); Publish here works once someone has looked at it there.', ['do', 'rel_publish', 'Publish']) : $pubStg('Look at it on staging, then publish staging')]
                                        : [$read, $s('Fix what failed', 'Upload a fixed zip as a new release, or put this one on staging again.', ['do', 'rel_stage', 'Put it on staging again'])],
            'vetted' => [$read, self::fromGitRelease($r) ? $s('Publish it', 'Or schedule it on the page.', ['do', 'rel_publish', 'Publish']) : $pubStg('Publish staging')],
            'live' => [$read, $s('Publish the next step', 'It waits for you (it advances on Publish next step).', ['do', 'rel_next', 'Publish next step'])],
            'off' => [$read, $s('Roll it back', 'Its files are still live behind the switch.', ['do', 'rel_back', 'Roll back'])],
            default => [$read],
        };
    }
}
