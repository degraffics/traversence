<?php
// app/lib/Dispatcher.php — one scheduler dispatcher instead of a cron line per job (ticket #608; research/discussions/
// 2026-12-09-batch-stall-and-scheduler.md item 6, approved by Jason 2026-12-09). Three cron lines, each with its own lock:
//   Fast     every minute: woken work first (something waiting), then the critical jobs (the control watch, the batch look,
//            the queue drain, the release and staging watches, the Founder's mail, the Team's runner, mailboxes)
//   Routine  every 15 minutes: digests, reminders, photos, moments, guides and the other upkeep
//   Heavy    nightly, 1–5 am Arizona, one job after another: staging's nightly pass, the Team's audit, the big tidy-ups
// Each job keeps its own schedule (its Scheduler::JOBS preset) and is due when a moment of that schedule has passed since it
// last started. Within a class the fastest go first (each job's measured average), with ageing so nothing starves; a run has a
// budget (50 of 60 seconds on Fast) and what doesn't fit waits for the next run, the first job of a run always starting. Each
// job runs as its own PHP process (its script, as cron ran it, so it keeps its own job_runs records) under a hard kill timer.
// A job that fails or overruns twice in a row is set aside with back-off (10 minutes doubling to 6 hours) and raises one alarm
// and one ticket; a dispatcher that died while a job ran records the crash against that job and sets it aside next run.
// Locks are rows that expire (dispatch_locks), never a connection's lock, so none outlives its run.
// #2626 (2026-12-26, the Daily report's late alarm flapping): the one call was killed three times that day while it waited on
// guide_live_tick (2-3 minutes; the job itself finished), and Routine's lock, taken for its whole 900 s life, stood every call
// down for 15 minutes (16:01 to 16:17 UTC): every Routine job started late. A class's lock is now a lease (LEASE) the live run
// renews every BEAT seconds while it runs and waits (beat()), so a killed call frees its class within LEASE; and a job whose own
// run finished well when the call died is not counted as failed (crashes()).
// Mode (job_setup '_dispatch'): 'measure' (release 1, the default) plans every run and records it in dispatch_runs without
// running anything, while the jobs' own cron lines still run them; 'run' runs the jobs (the switch-over, release 2).
// What the switch-over was missing (ticket #744, 2026-12-10; the live reads of dispatch_runs and Scheduled tasks): a planned
// job counts as started in measure mode too, so each plan forecasts what run mode would do (before, the same jobs were planned
// again every run); a heavy job whose own schedule falls inside the night window keeps its own time (staging's nightly pass at
// 2:13 am); and check() compares, for each job, the dispatcher's plans with the cron lines' starts and its measured times with
// its class's kill timer (ready, runs longer than its kill timer, or not measured), kept in one dispatch_runs row (cls 'check')
// that each Routine run brings up to date. The switch-over waits until that check reads ready.
// One scheduler call (ticket #1200; decisions/0183 §9, Jason 2026-12-12): callAll() runs Fast, then Routine, then Heavy in turn,
// in one process, from one cron line every minute (app/scripts/scheduler_call.php), within one total budget and each class's own
// lock; Scheduler::toDispatcher() removes the per-job lines (Undo: fromDispatcher()). Lead scores (sales_tick, #13) is a Routine
// job, so it runs every hour at :17; staging's refresh, carried on (147 s on average against Fast's 45 s kill timer), is Routine
// too (300 s). check() also names any Scheduler job with no class (it keeps its own cron line).
// #1200 r2 (its verify found the switch still off: it waited for every job to read ready): the switch comes on by itself
// (Scheduler::autoSwitch(), hourly) once a job reads ready; a job check() doesn't read ready keeps its own line and the one call
// skips it (Scheduler::ownLine()) until it does, then moves over; a person's Undo stands.
// #57 (6:13 jobs that never started on live): Plans and renewals (billing_tick) had no class and no AUTO line, so only a hand-made
// cron line ran it, and Earned storage was Heavy, which runs only 1-5 am, never at its 6:13. Both are Routine now: the call starts a
// job when a moment of its schedule has passed since its last start, so a missed 6:13 is made up at the next 15-minute run; billing_tick
// is in AUTO (its line put back if missing) and never on staging (money); a job that reads longer than Routine's 300 s keeps its own line.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AdminTables.php';
require_once __DIR__ . '/Scheduler.php';

final class Dispatcher
{
    public const TZ = 'America/Phoenix';
    public const WINDOW = [1, 5];   // Heavy: from 1:00 to 5:00 am Arizona

    /** class => [cron script, budget s (null: to the window's end), a job's kill timer s, lock lifetime s]. */
    public const CLASSES = [
        'fast' => ['dispatch_fast', 50, 45, 90],
        'routine' => ['dispatch_routine', 720, 300, 900],
        'heavy' => ['dispatch_heavy', null, 1800, 2100],
    ];

    /** Every automatic job (Scheduler::AUTO) and its class. */
    public const CLASS_OF = [
        'control_tick' => 'fast', 'batch_tick' => 'fast', 'queue_drain_tick' => 'fast', 'founder_mail_tick' => 'fast', 'team_tick' => 'fast',
        'releases_tick' => 'fast', 'staging_push_tick' => 'fast', 'staging_publish_tick' => 'fast',
        'system_start_tick' => 'fast', 'mail_sync' => 'fast', 'notify_release' => 'fast', 'support_tick' => 'fast',
        'files_tick' => 'routine', 'work_orders_tick' => 'routine', 'guide_finds_tick' => 'routine', 'listings_tick' => 'routine',
        'guide_live_tick' => 'routine', 'got_it_tick' => 'routine', 'qb_orders_tick' => 'routine', 'pay_wait_tick' => 'routine', 'cart_hold_tick' => 'fast',
        'services_tick' => 'routine', 'takedowns_tick' => 'routine', 'heritage_tick' => 'routine', 'daily_report' => 'routine', 'ladder_report' => 'routine',
        'market_tick' => 'routine', 'pulse_followup' => 'routine', 'booking_remind' => 'routine', 'listing_messages_tick' => 'routine',
        'notice_digest' => 'routine', 'ses_setup_tick' => 'routine', 'domains_tick' => 'routine', 'guide_ondemand_tick' => 'routine',
        'journeys_tick' => 'routine', 'landmark_photos_tick' => 'routine', 'like_watch_tick' => 'routine', 'moments_tick' => 'routine',
        'vault_digest_tick' => 'routine', 'audit_clock_tick' => 'routine', 'frontier_tick' => 'routine', 'preflight_tick' => 'routine', 'staging_carry_tick' => 'routine',
        'sales_tick' => 'routine', 'billing_tick' => 'routine', 'earned_storage_tick' => 'routine', 'staging_scope_tick' => 'routine', 'team_vet_tick' => 'routine', 'qb_probe_tick' => 'routine',
        'staging_night_tick' => 'heavy', 'team_audit_tick' => 'heavy', 'region_tick' => 'heavy',
        'guest_tick' => 'heavy', 'mail_keep' => 'heavy',
    ];

    public const BACKOFF_MIN = 10;    // minutes, the first set-aside
    public const BACKOFF_MAX = 360;   // 6 hours
    public const STRIKES = 2;         // fails or overruns in a row before a job is set aside
    public const UNKNOWN_AVG = 5;     // seconds, a job with no measured runs yet
    public const AGE_PER = 60;        // a minute waited forgives a second of a job's expected time (ageing)
    public const CALL_BUDGET = 55;    // seconds, the one scheduler call's total budget (every minute, #1200)
    public const LEASE = 90;          // seconds a class's lock lasts unless its run renews it (#2626)
    public const BEAT = 15;           // seconds between a live run's renewals of its lease (#2626)
    /** #2626: the lease and beat this process uses (LEASE, BEAT; a test shortens them, as it stands in the clock with $now). */
    public static int $leaseS = self::LEASE;
    public static int $beatS = self::BEAT;
    /** #2626: the lock this process holds now, [pdo, cls, holder, its longest hold (unix)] (beat() renews it); null between runs. */
    private static ?array $held = null;
    /** The scheduler's own jobs, never a class's: the three class lines and the one call that replaces them (#1200). */
    public const SELF = ['dispatch_fast', 'dispatch_routine', 'dispatch_heavy', 'scheduler_call'];
    /**
     * #372 (decisions/0183 §6, move 10369: Confirm runs the job at once unless evidence shows it can't run safely): a heavy job's scoped
     * stand-in, the same code path over a few tables, run at once when a verify waits on the heavy job (TaskCall::jobWait). The heavy
     * job's own run stays the live audit after Done (move 10459's pattern).
     */
    public const STAND_IN = ['staging_night_tick' => 'staging_scope_tick', 'team_audit_tick' => 'team_vet_tick'];
    /** #2110: what each stand-in runs, said in a verify's wait and brief (TaskCall::jobWait, standInRuns). */
    public const STAND_IN_WHAT = [
        'staging_scope_tick' => 'the same pass, StagingSync::passTable, over a few tables',
        'team_vet_tick' => 'the same code, TeamVet::runAll only: the test ticket of each active Team role whose last one hasn\'t passed, on the staging copy',
    ];
    /** How a stand-in's finished pass starts its run's note (job_runs.note): a verify counts only such a run. */
    public const SCOPED_NOTE = 'Scoped pass: ';
    /** Tables a scoped pass takes when none are named: the fewest-rowed kept tables that have base rows. */
    public const SCOPED_TABLES = 5;

    /** A scoped pass is asked (a verify's wait): $tables names realm-free table names, [] for the default few. Never throws. */
    public static function askScoped(PDO $pdo, array $tables = []): void
    {
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->prepare("INSERT IGNORE INTO site_release_settings (k, v) VALUES ('scopedpass', ?)")->execute([(string) json_encode(array_values(array_map('strval', $tables)))]);
            self::wake($pdo, 'staging_scope_tick');
        } catch (Throwable $e) { error_log('dispatcher scoped ask: ' . $e->getMessage()); }
    }

    /**
     * #2110: a stand-in is asked (a verify's wait, TaskCall::jobWait): the nightly pass's through askScoped; any other's as 'ask:<job>'
     * (the moment first asked, kept until its run is recorded, so asking again while it waits never moves it) and woken, so the next Fast
     * run starts it. Never throws.
     */
    public static function askStandIn(PDO $pdo, string $job): void
    {
        if ($job === 'staging_scope_tick') { self::askScoped($pdo); return; }
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            if (self::standInAsked($pdo, $job) === null) $pdo->prepare('INSERT INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ask:' . $job, (string) self::now()]);
            self::wake($pdo, $job);
        } catch (Throwable $e) { error_log('dispatcher stand-in ask ' . $job . ': ' . $e->getMessage()); }
    }

    /** #2110: when stand-in $job was asked (a Unix time), or null when it isn't. */
    public static function standInAsked(PDO $pdo, string $job): ?int
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ask:' . $job]); $v = $st->fetchColumn(); } catch (Throwable $e) { return null; }
        return $v === false ? null : (int) $v;
    }

    /** #2110: stand-in $job's ask is answered (its run recorded). */
    public static function standInDone(PDO $pdo, string $job): void
    {
        try { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['ask:' . $job]); } catch (Throwable $e) { error_log('dispatcher stand-in done ' . $job . ': ' . $e->getMessage()); }
    }

    /** The scoped pass asked, as its named tables ([] for the default), or null when none is asked. */
    public static function scopedAsked(PDO $pdo): ?array
    {
        try { $v = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'scopedpass'")->fetchColumn(); } catch (Throwable $e) { return null; }
        if ($v === false) return null;
        $a = json_decode((string) $v, true);
        return is_array($a) ? array_values(array_filter(array_map('strval', $a), fn ($t) => preg_match('/^[A-Za-z0-9_]{1,64}$/', $t) === 1)) : [];
    }

    public static function scopedDone(PDO $pdo): void
    {
        try { $pdo->exec("DELETE FROM site_release_settings WHERE k = 'scopedpass'"); } catch (Throwable $e) { error_log('dispatcher scoped done: ' . $e->getMessage()); }
    }

    /**
     * The tables a scoped pass takes in $realm: those named that StagingSync keeps (StagingSync::tables), else the SCOPED_TABLES kept
     * tables with the fewest base rows (each with at least one, so both of passTable's stg_base queries run on real rows).
     */
    public static function scopedTables(PDO $pdo, string $realm, array $named): array
    {
        $kept = StagingSync::tables($realm);
        if ($named !== []) return array_values(array_intersect($kept, $named));
        [$c, , $s] = StagingSync::pairs()[$realm];
        $n = [];
        foreach ($c->query('SELECT tbl, COUNT(*) AS n FROM ' . StagingSync::q($s, 'stg_base') . " WHERE lh <> '' GROUP BY tbl")->fetchAll(PDO::FETCH_ASSOC) as $r) $n[(string) $r['tbl']] = (int) $r['n'];
        $out = array_values(array_filter($kept, fn ($t) => ($n[$t] ?? 0) > 0));
        usort($out, fn ($a, $b) => [$n[$a], $a] <=> [$n[$b], $b]);
        return array_slice($out, 0, self::SCOPED_TABLES);
    }

    /** Tests stand in for the clock and the process runner: fn(string $job, int $kill): array{0:string,1:string} [result, note]. */
    public static ?int $now = null;
    /** @var callable|null */
    public static $runner = null;

    private static function now(): int { return self::$now ?? time(); }

    public static function ensure(PDO $pdo): void
    {
        Scheduler::ensure($pdo);
        AdminTables::make($pdo, [
            'dispatch_locks' => '(cls VARCHAR(10) NOT NULL PRIMARY KEY, holder VARCHAR(40) NOT NULL, taken_at INT UNSIGNED NOT NULL, expires_at INT UNSIGNED NOT NULL)',
            'dispatch_state' => '(job VARCHAR(40) NOT NULL PRIMARY KEY, last_start INT UNSIGNED NOT NULL DEFAULT 0, strikes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                aside_until INT UNSIGNED NOT NULL DEFAULT 0, backoff_min INT UNSIGNED NOT NULL DEFAULT 0, last_result VARCHAR(20) NOT NULL DEFAULT \'\',
                last_note VARCHAR(255) NOT NULL DEFAULT \'\', running_by VARCHAR(40) NULL, running_since INT UNSIGNED NULL, woken_at INT UNSIGNED NULL,
                deferred INT UNSIGNED NOT NULL DEFAULT 0, ticket INT UNSIGNED NULL, updated_at INT UNSIGNED NOT NULL DEFAULT 0)',
            'dispatch_runs' => '(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, cls VARCHAR(10) NOT NULL, mode VARCHAR(10) NOT NULL, started_at INT UNSIGNED NOT NULL,
                finished_at INT UNSIGNED NULL, ran TEXT NULL, deferred TEXT NULL, note VARCHAR(255) NOT NULL DEFAULT \'\', KEY idx_dispatch_runs (cls, id))',
        ]);
    }

    /** 'measure' (plans only) or 'run'. */
    public static function mode(PDO $pdo): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT state FROM ' . Database::t('job_setup') . " WHERE job = '_dispatch'"); $st->execute();
        return (string) $st->fetchColumn() === 'run' ? 'run' : 'measure';
    }

    public static function setMode(PDO $pdo, string $mode): void
    {
        self::ensure($pdo);
        $pdo->prepare('REPLACE INTO ' . Database::t('job_setup') . " (job, state, at) VALUES ('_dispatch', ?, NOW())")->execute([$mode === 'run' ? 'run' : 'measure']);
    }

    /** Something is waiting for a job (an event): the next Fast run starts it first. Never throws. */
    public static function wake(PDO $pdo, string $job): void
    {
        try {
            if (!isset(self::CLASS_OF[$job]) || self::CLASS_OF[$job] === 'heavy') return;
            self::ensure($pdo); self::row($pdo, $job);
            $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET woken_at = COALESCE(woken_at, ?) WHERE job = ?')->execute([self::now(), $job]);
        } catch (Throwable $e) { error_log('dispatcher wake: ' . $e->getMessage()); }
    }

    // ---- the schedule ----------------------------------------------------------------------------------------------------

    /** Does one cron field allow this value? '*', 'n', 'a-b', '*\/n', 'a-b/n' and lists of them. */
    public static function fieldMatch(string $spec, int $v): bool
    {
        foreach (explode(',', $spec) as $part) {
            $step = 1;
            if (str_contains($part, '/')) { [$part, $s] = explode('/', $part, 2); $step = max(1, (int) $s); }
            if ($part === '*') { $lo = 0; $hi = 59; }
            elseif (str_contains($part, '-')) { [$lo, $hi] = array_map('intval', explode('-', $part, 2)); }
            else { $lo = $hi = (int) $part; if ($step > 1) $hi = 59; }
            if ($v >= $lo && $v <= $hi && ($v - $lo) % $step === 0) return true;
        }
        return false;
    }

    /** Does a cron schedule [minute, hour, day, month, weekday] fall on this moment (Arizona time)? */
    public static function cronMatch(array $c, int $t): bool
    {
        $d = (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone(self::TZ));
        return self::fieldMatch((string) $c[0], (int) $d->format('i')) && self::fieldMatch((string) $c[1], (int) $d->format('G'))
            && self::fieldMatch((string) $c[2], (int) $d->format('j')) && self::fieldMatch((string) $c[3], (int) $d->format('n'))
            && (self::fieldMatch((string) $c[4], (int) $d->format('w')) || ((int) $d->format('w') === 0 && self::fieldMatch((string) $c[4], 7)));
    }

    /** A job's schedule: [minute, hour, day, month, weekday] from its preset. */
    public static function cronOf(string $job): array
    {
        $p = Scheduler::PRESETS[Scheduler::JOBS[$job][2] ?? ''] ?? Scheduler::PRESETS['hourly'];
        return array_slice($p, 1, 5);
    }

    /** When a job became due: the first moment of its schedule after its last start (null: not due yet). A job never seen, or
     *  last seen over 8 days ago, has been due 8 days. Heavy jobs: once a night, at their own time when their schedule falls
     *  inside the window (staging's nightly pass at 2:13 am, #744), else from the window's opening. */
    public static function dueAt(string $job, int $last, int $now): ?int
    {
        if ((self::CLASS_OF[$job] ?? '') === 'heavy') {
            $open = self::windowOpen($now); if ($open === null) return null;
            $at = $open; $c = self::cronOf($job);
            for ($m = $open, $end = $open + (self::WINDOW[1] - self::WINDOW[0]) * 3600; $m < $end; $m += 60) if (self::cronMatch($c, $m)) { $at = $m; break; }
            return $last < $at && $at <= $now ? $at : null;
        }
        $from = max($last, $now - 8 * 86400);
        if ($last <= 0 || $from > $last) return $now - 8 * 86400;
        $c = self::cronOf($job);
        for ($m = intdiv($last, 60) * 60 + 60; $m <= $now; $m += 60) if (self::cronMatch($c, $m)) return $m;
        return null;
    }

    /** Heavy jobs with no job_runs start in the last 26 hours (#829): in measure mode only their own cron line runs them. */
    public static function heavyStale(PDO $pdo): array
    {
        $out = []; $jr = Database::t('job_runs');
        $st = $pdo->prepare("SELECT COUNT(*) FROM $jr WHERE job = ? AND started_at > NOW() - INTERVAL 26 HOUR");
        foreach (self::CLASS_OF as $job => $c) {
            if ($c !== 'heavy' || !isset(Scheduler::JOBS[$job])) continue;
            $st->execute([$job]);
            if ((int) $st->fetchColumn() === 0) $out[] = $job;
        }
        return $out;
    }

    /** Tonight's window opening (unix), when $now is inside it; else null. */
    public static function windowOpen(int $now): ?int
    {
        $d = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(self::TZ));
        $h = (int) $d->format('G'); if ($h < self::WINDOW[0] || $h >= self::WINDOW[1]) return null;
        return $d->setTime(self::WINDOW[0], 0)->getTimestamp();
    }

    /**
     * #2035 r3f: the jobs that take a class's first slot whenever they are due (the first job of a run always starts): the queue's drain,
     * the deciding PM's backstop (0182 Settled 1). On 2026-12-16 at 23:00 and 23:15 UTC team_tick (40 s) and batch_tick (stopped at its
     * 45 s) used Fast's budget and the drain waited 45 minutes ("Fast: Ran 2, 8 to the next run"); its slot no longer depends on what the
     * others leave. The PM's runs themselves start on events (DecidingPm::kick), never on this job's time.
     */
    public const FIRST = ['queue_drain_tick'];

    /** The order of a run: FIRST, then woken (oldest wake first), then what was put off most often, then fastest by measured average
     *  less ageing. $jobs: job => [avg, due, woken, deferred]. */
    public static function order(array $jobs, int $now): array
    {
        $keys = array_keys($jobs);
        usort($keys, function ($a, $b) use ($jobs, $now) {
            $fa = array_search($a, self::FIRST, true); $fb = array_search($b, self::FIRST, true);
            if ($fa !== false || $fb !== false) { if ($fa === false) return 1; if ($fb === false) return -1; return $fa <=> $fb; }
            $wa = $jobs[$a]['woken'] ?? null; $wb = $jobs[$b]['woken'] ?? null;
            if ($wa !== null || $wb !== null) { if ($wa === null) return 1; if ($wb === null) return -1; if ($wa !== $wb) return $wa <=> $wb; }
            $da = (int) ($jobs[$a]['deferred'] ?? 0); $db = (int) ($jobs[$b]['deferred'] ?? 0);
            if ($da !== $db) return $db <=> $da;   // what didn't fit last run goes first in this one
            $ka = $jobs[$a]['avg'] - max(0, $now - (int) $jobs[$a]['due']) / self::AGE_PER;
            $kb = $jobs[$b]['avg'] - max(0, $now - (int) $jobs[$b]['due']) / self::AGE_PER;
            return $ka <=> $kb ?: strcmp((string) $a, (string) $b);
        });
        return $keys;
    }

    // ---- what the records say ------------------------------------------------------------------------------------------

    private static function row(PDO $pdo, string $job): array
    {
        $t = Database::t('dispatch_state');
        $pdo->prepare("INSERT IGNORE INTO $t (job, updated_at) VALUES (?, ?)")->execute([$job, self::now()]);
        $st = $pdo->prepare("SELECT * FROM $t WHERE job = ?"); $st->execute([$job]);
        return (array) $st->fetch(PDO::FETCH_ASSOC);
    }

    /** Every job's dispatch row, by job. */
    private static function states(PDO $pdo): array
    {
        $out = [];
        foreach ($pdo->query('SELECT * FROM ' . Database::t('dispatch_state'))->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['job']] = $r;
        return $out;
    }

    /** A job's last start (its own job_runs record, or the dispatcher's start of it, the later) and its average run in seconds. */
    public static function measure(PDO $pdo, string $job, array $state): array
    {
        $t = Database::t('job_runs');
        $st = $pdo->prepare("SELECT UNIX_TIMESTAMP(started_at) FROM $t WHERE job = ? ORDER BY id DESC LIMIT 1"); $st->execute([$job]);
        $last = max((int) $st->fetchColumn(), (int) ($state['last_start'] ?? 0));
        $st = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, started_at, finished_at) FROM $t WHERE job = ? AND finished_at IS NOT NULL AND note NOT LIKE 'Paused:%' ORDER BY id DESC LIMIT 20");
        $st->execute([$job]); $d = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        return [$last, $d ? array_sum($d) / count($d) : (float) self::UNKNOWN_AVG];
    }

    // ---- the lock ---------------------------------------------------------------------------------------------------------

    /** Takes a class's lock for $life seconds, or false while another run holds it. An expired lock is taken over. */
    public static function lock(PDO $pdo, string $cls, string $me, int $life): bool
    {
        $t = Database::t('dispatch_locks'); $now = self::now();
        $pdo->prepare("INSERT INTO $t (cls, holder, taken_at, expires_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE
            holder = IF(expires_at < VALUES(taken_at), VALUES(holder), holder), taken_at = IF(expires_at < VALUES(taken_at), VALUES(taken_at), taken_at),
            expires_at = IF(expires_at < VALUES(taken_at), VALUES(expires_at), expires_at)")->execute([$cls, $me, $now, $now + $life]);
        $st = $pdo->prepare("SELECT holder FROM $t WHERE cls = ?"); $st->execute([$cls]);
        return (string) $st->fetchColumn() === $me;
    }

    /** #2626: renews the lease this process holds (LEASE seconds from now, never past the class's life from its take: the longest
     *  hold), at most every BEAT seconds unless $now. Never throws: a missed renewal only shortens the lease. */
    public static function beat(bool $now = false): void
    {
        static $last = 0;   // the wall clock, so a stand-in clock (Dispatcher::$now) never stops the renewals
        if (self::$held === null || (!$now && time() - $last < self::$beatS)) return;
        [$pdo, $cls, $me, $cap] = self::$held; $last = time();
        try { $pdo->prepare('UPDATE ' . Database::t('dispatch_locks') . ' SET expires_at = GREATEST(expires_at, ?) WHERE cls = ? AND holder = ?')->execute([min(self::now() + self::$leaseS, $cap), $cls, $me]); }
        catch (Throwable $x) { error_log('dispatcher beat: ' . $x->getMessage());
            // one keyed ticket however often it fails (the door makes one per key); never stops the run
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'dispatcher-beat-' . $cls, 'what' => 'The scheduler could not renew its ' . $cls . ' lock',
                'detail' => mb_substr('dispatcher beat: ' . $x->getMessage(), 0, 300) . '. The run goes on; its lock lapses within ' . self::$leaseS . ' s and the next call takes it over (#2626). Repeated, the database is refusing writes: the session manager checks the database and the scheduler\'s runs (System Configuration, Scheduled tasks) within the day.',
                'component' => 'config/scheduler'], $pdo); } catch (Throwable $y) {} }
    }

    public static function unlock(PDO $pdo, string $cls, string $me): void
    {
        $pdo->prepare('DELETE FROM ' . Database::t('dispatch_locks') . ' WHERE cls = ? AND holder = ?')->execute([$cls, $me]);
    }

    // ---- a run -------------------------------------------------------------------------------------------------------------

    /** One run of a class. Returns its line for the job's own record. $within: the seconds left of the one scheduler call's
     *  budget (#1200; null: the class's own budget): what doesn't fit waits for the next call, the first job still starting under
     *  its class's full kill timer, and the lock outlives that job. $check: bring check() up to date (Routine). */
    public static function tick(PDO $pdo, string $cls, ?int $within = null, ?bool $check = null): string
    {
        if (!isset(self::CLASSES[$cls])) throw new InvalidArgumentException('No such class: ' . $cls);
        self::ensure($pdo);
        [, $budget, $kill, $life] = self::CLASSES[$cls];
        $start = self::now(); $mode = self::mode($pdo);
        if ($cls === 'heavy') {
            $open = self::windowOpen($start); if ($open === null) return 'Heavy: outside the night window (1–5 am Arizona); nothing due.';
            $budget = $open + (self::WINDOW[1] - self::WINDOW[0]) * 3600 - $start - 60;
            $life = $budget + 300;
        }
        if ($within !== null) { $budget = max(0, min((int) $budget, $within)); $life = max($life, $budget + $kill + 60); }
        $off = $mode === 'run' ? self::removedJobs($pdo) + Scheduler::ownLine($pdo) : [];   // a job a person removed on Scheduled tasks stays off, and one kept on its own line runs from it (#1200)
        $me = substr(bin2hex(random_bytes(6)), 0, 12) . '.' . getmypid();
        // #2626: every class (Fast, Routine, Heavy) takes its lock as a lease, renewed while this run lives (beat()); $life, as set
        // above (budget + kill + 60 at least), stays its longest hold, so a hung run still can't hold it for ever
        if (!self::lock($pdo, $cls, $me, min($life, self::$leaseS))) return ucfirst($cls) . ': the last run still holds its lock; this one stood down.';
        self::$held = [$pdo, $cls, $me, $start + $life];
        $runId = 0;
        try {
            $pdo->prepare('INSERT INTO ' . Database::t('dispatch_runs') . ' (cls, mode, started_at) VALUES (?, ?, ?)')->execute([$cls, $mode, $start]);
            $runId = (int) $pdo->lastInsertId();
            if (random_int(1, 100) === 1) $pdo->prepare('DELETE FROM ' . Database::t('dispatch_runs') . ' WHERE started_at < ?')->execute([$start - 14 * 86400]);
            $crashed = self::crashes($pdo, $mode);
            // what's due: this class's jobs, and on Fast every woken job but the heavy ones
            $due = []; $states = self::states($pdo);
            foreach (self::CLASS_OF as $job => $c) {
                if (!isset(Scheduler::JOBS[$job]) || isset($off[$job])) continue;
                $s = $states[$job] ?? self::row($pdo, $job);
                $woken = $s['woken_at'] !== null ? (int) $s['woken_at'] : null;
                if ($c !== $cls && !($cls === 'fast' && $woken !== null && $c === 'routine')) continue;
                if ((int) $s['aside_until'] > $start) continue;
                if (($s['running_by'] ?? null) !== null) continue;   // #2626 r2: still running (a live run, or a killed call's orphan in its window): never a second copy
                [$last, $avg] = self::measure($pdo, $job, $s);
                $at = self::dueAt($job, $last, $start);
                if ($at === null && $woken === null) continue;
                $due[$job] = ['avg' => $avg, 'due' => $at ?? $start, 'woken' => $woken, 'deferred' => (int) $s['deferred']];
            }
            $ran = []; $deferred = [];
            foreach (self::order($due, $start) as $job) {
                $used = self::now() - $start; $est = (int) ceil($due[$job]['avg']);
                if ($ran && $used + $est > $budget) { $deferred[] = $job; continue; }   // the first always starts; ageing brings a long one first
                if ($mode !== 'run') { $ran[] = ['job' => $job, 'est' => round($due[$job]['avg'], 1), 'waited' => max(0, $start - (int) $due[$job]['due'])]; continue; }
                $ran[] = self::start($pdo, $job, $me, !$ran && $within !== null ? $kill : min($kill, max(10, $budget - $used + 5))) + ['est' => round($due[$job]['avg'], 1)];
            }
            // measuring: a planned job counts as started, as it would in run mode, so the next plan forecasts run mode (#744)
            if ($mode !== 'run' && $ran) $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET woken_at = NULL, last_start = GREATEST(last_start, ?), deferred = 0 WHERE job IN (' . implode(',', array_fill(0, count($ran), '?')) . ')')->execute(array_merge([$start], array_column($ran, 'job')));
            if ($deferred) $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET deferred = deferred + 1 WHERE job IN (' . implode(',', array_fill(0, count($deferred), '?')) . ')')->execute($deferred);
            $note = ($mode === 'run' ? 'Ran ' : 'Would run ') . count($ran) . ($deferred ? ', ' . count($deferred) . ' to the next run' : '') . ($crashed ? '; crash recorded: ' . implode(', ', $crashed) : '');
            $pdo->prepare('UPDATE ' . Database::t('dispatch_runs') . ' SET finished_at = ?, ran = ?, deferred = ?, note = ? WHERE id = ?')
                ->execute([self::now(), json_encode($ran, JSON_UNESCAPED_SLASHES), json_encode($deferred), mb_substr($note, 0, 255), $runId]);
            $line = ucfirst($cls) . ' (' . $mode . '): ' . $note . ' in ' . (self::now() - $start) . ' s.';
            if ($cls === 'routine' && ($check ?? true)) { self::beat(true); try { $line .= ' ' . self::check($pdo)['note']; } catch (Throwable $x) { error_log('dispatcher check: ' . $x->getMessage()); } }
            return $line;
        } finally {
            self::$held = null;
            self::unlock($pdo, $cls, $me);
        }
    }

    /**
     * The one scheduler call (#1200): Fast, then Routine, then Heavy, in turn, in this one process, within one total budget
     * (CALL_BUDGET) and each class's own lock (a class whose last run still holds it stands down). Each job's job_runs row is its
     * own script's (start()/spawn()); Heavy returns at once outside the night window. Routine brings check() up to date every
     * 15 minutes. Returns the call's line for its own job_runs record.
     */
    public static function callAll(PDO $pdo, int $total = self::CALL_BUDGET): string
    {
        $start = self::now(); $out = [];
        self::callMarker($pdo);
        foreach (array_keys(self::CLASSES) as $cls) {
            $left = max(0, $total - (self::now() - $start));
            $out[] = self::tick($pdo, $cls, $left, $cls === 'routine' ? self::checkDue($pdo) : null);
        }
        return 'One call in ' . (self::now() - $start) . ' s. ' . implode(' ', $out);
    }

    /**
     * #2626 r2 (the CTO, move 23370): so the server tells us what kills the call, its own job_runs row says at its start how it runs
     * (CLI cron or a web request, max_execution_time, its pid); a call that never reaches its shutdown keeps that line (a SIGKILL, which
     * nothing can catch, or the host's process limit), and SIGTERM, SIGINT and SIGHUP are caught where pcntl exists, said as the call's
     * last line ("Stopped by signal N after S s …"), which Scheduler::run's shutdown keeps. A fatal error keeps its own "Stopped: …".
     * Never throws.
     */
    private static function callMarker(PDO $pdo): void
    {
        $how = 'Running: ' . (PHP_SAPI === 'cli' ? 'CLI (cron)' : 'web request (' . PHP_SAPI . ')') . ', max_execution_time ' . (string) ini_get('max_execution_time')
            . ', memory_limit ' . (string) ini_get('memory_limit') . ', pid ' . getmypid() . ' (#2626: a call that stops here was killed from outside)';
        try { $pdo->prepare('UPDATE ' . Database::t('job_runs') . " SET note = ? WHERE job = 'scheduler_call' AND finished_at IS NULL AND started_at > NOW() - INTERVAL 2 MINUTE ORDER BY id DESC LIMIT 1")->execute([mb_substr($how, 0, 255)]); }
        catch (Throwable $x) { error_log('dispatcher call marker: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'dispatcher-call-marker', 'what' => 'The scheduler call could not record how it runs',
                'detail' => mb_substr('dispatcher call marker: ' . $x->getMessage(), 0, 300) . '. The call goes on; only the note that tells what killed a call is missing (#2626). The session manager checks job_runs and the database within the day.',
                'component' => 'config/scheduler'], $pdo); } catch (Throwable $y) {} }
        if (!function_exists('pcntl_signal') || !function_exists('pcntl_async_signals')) return;
        $t0 = time(); pcntl_async_signals(true);
        foreach ([15 => 'SIGTERM', 2 => 'SIGINT', 1 => 'SIGHUP'] as $sig => $name) {
            pcntl_signal($sig, function () use ($sig, $name, $t0, $how) {
                if (self::$held !== null) { [$p, $c, $m] = self::$held; try { self::unlock($p, $c, $m); } catch (Throwable $x) {} }   // exit skips finally: free the class now
                echo "\nStopped by signal " . $sig . ' (' . $name . ') after ' . (time() - $t0) . ' s; ' . substr($how, 9) . "\n"; exit(1); });
        }
    }

    /**
     * #857, #2028: seconds a job may start after its schedule before it counts as late, beyond the usual 5 minutes. Switched over
     * (one scheduler call, #1200) the call starts it, not a cron line: it waits for its class's turn (a class's kill timer
     * at most) and for each run that held it back (a minute each, up to 10). 0 when the job has its own line or the call isn't on.
     */
    public static function graceFor(PDO $pdo, string $job): int
    {
        try {
            if (!isset(self::CLASS_OF[$job]) || Scheduler::oneCall($pdo) === false || isset(Scheduler::ownLine($pdo)[$job])) return 0;
            $s = self::states($pdo)[$job] ?? null;
            return (int) self::CLASSES[self::CLASS_OF[$job]][2] + 60 * min(10, (int) ($s['deferred'] ?? 0));
        } catch (Throwable $e) { return 0; }
    }

    /** #857, #2028: what a late alarm says about the dispatcher: set aside, held back, or ''. Never throws. */
    public static function deferNote(PDO $pdo, string $job): string
    {
        try {
            if (!isset(self::CLASS_OF[$job]) || !Scheduler::oneCall($pdo)) return '';
            $s = self::states($pdo)[$job] ?? null; if (!$s) return '';
            if ((int) $s['aside_until'] > self::now()) return ' · set aside by the scheduler until ' . gmdate('H:i', (int) $s['aside_until']) . ' UTC after failed runs';
            return (int) $s['deferred'] > 0 ? ' · held back ' . (int) $s['deferred'] . ' run(s) by the scheduler call' : '';
        } catch (Throwable $e) { return ''; }
    }

    /** Is the check row older than 15 minutes (or missing)? */
    private static function checkDue(PDO $pdo): bool
    {
        try {
            $at = $pdo->query('SELECT MAX(finished_at) FROM ' . Database::t('dispatch_runs') . " WHERE cls = 'check'")->fetchColumn();
            return $at === null || $at === false || (int) $at <= self::now() - 14 * 60;
        } catch (Throwable $x) { return true; }
    }

    /** Jobs a person removed on Scheduled tasks (job_setup 'removed'): job => true. */
    private static function removedJobs(PDO $pdo): array
    {
        $st = $pdo->query('SELECT job FROM ' . Database::t('job_setup') . " WHERE state = 'removed'");
        return array_fill_keys(array_map('strval', $st ? $st->fetchAll(PDO::FETCH_COLUMN) : []), true);
    }

    /** Scheduler jobs with no class (beside the scheduler's own and the retired): they keep their own cron line (#1200). */
    public static function unclassed(): array
    {
        return array_values(array_filter(array_keys(Scheduler::JOBS), fn ($j) => !isset(self::CLASS_OF[$j]) && !in_array($j, self::SELF, true) && !in_array($j, Scheduler::RETIRED, true)));
    }

    /** A dispatcher that died while a job ran (its lock expired or gone, the job still marked running): the crash is recorded
     *  against that job and it is set aside (a strike, as a failure). Returns the jobs. */
    public static function crashes(PDO $pdo, string $mode): array
    {
        $t = Database::t('dispatch_state'); $l = Database::t('dispatch_locks'); $out = [];
        foreach ($pdo->query("SELECT job, running_by, running_since FROM $t WHERE running_by IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM $l WHERE holder = ? AND expires_at >= ?"); $st->execute([$r['running_by'], self::now()]);
            if ((int) $st->fetchColumn() > 0) continue;   // its run is still going
            // #2626 r2 (the CTO's No-go, move 23370): a killed call's child lives on as an orphan with no kill timer. While its own run
            // (started since) is still open and its kill timer plus a minute hasn't passed, it counts as running: kept marked, so no
            // second copy starts beside it (tick skips a marked job); past that window it is the crash it always was
            $since = (int) ($r['running_since'] ?? 0); $killS = (int) (self::CLASSES[self::CLASS_OF[(string) $r['job']] ?? 'routine'][2] ?? 300);
            if ($since > 0 && self::now() < $since + $killS + 60) { $jr = Database::t('job_runs');
                $st = $pdo->prepare("SELECT COUNT(*) FROM $jr WHERE job = ? AND UNIX_TIMESTAMP(started_at) >= ? AND finished_at IS NULL"); $st->execute([$r['job'], $since - 1]);
                if ((int) $st->fetchColumn() > 0) continue; }
            $pdo->prepare("UPDATE $t SET running_by = NULL, running_since = NULL WHERE job = ?")->execute([$r['job']]);
            // #2626: the call can die while its job lives on and finishes well (guide_live_tick, 2026-12-26): that's the call's stop,
            // not the job's failure, so it takes no strike; a job with no finished good run since it was started keeps the crash
            $ok = 0; if ((int) ($r['running_since'] ?? 0) > 0) { $jr = Database::t('job_runs');
                $st = $pdo->prepare("SELECT ok FROM $jr WHERE job = ? AND UNIX_TIMESTAMP(started_at) >= ? AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 1");
                $st->execute([$r['job'], (int) $r['running_since'] - 1]); $ok = (int) $st->fetchColumn(); }
            if ($ok === 1) { self::result($pdo, (string) $r['job'], 'ok', ''); $out[] = (string) $r['job'] . ' (the call stopped; its own run finished)'; continue; }
            self::result($pdo, (string) $r['job'], 'crash', 'The dispatcher stopped while it ran (the process was killed or ran out of memory).');
            $out[] = (string) $r['job'];
        }
        return $out;
    }

    /** Runs one job in its own process under a kill timer, and records its result. */
    private static function start(PDO $pdo, string $job, string $me, int $kill): array
    {
        $t = Database::t('dispatch_state'); $t0 = self::now();
        $pdo->prepare("UPDATE $t SET running_by = ?, running_since = ?, last_start = ?, woken_at = NULL, deferred = 0, updated_at = ? WHERE job = ?")->execute([$me, $t0, $t0, $t0, $job]);
        self::beat(true);   // #2626: each job starts with a full lease
        $jr = Database::t('job_runs');
        $before = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM $jr")->fetchColumn();
        [$result, $note] = self::$runner ? (self::$runner)($job, $kill) : self::spawn($job, $kill);
        // the job's own record: a killed run never reached its shutdown, so it's closed here; a run that wrote ok = 0 failed
        if ($result === 'overrun' || $result === 'crash') {
            $pdo->prepare("UPDATE $jr SET finished_at = NOW(), ok = 0, note = ? WHERE job = ? AND id > ? AND finished_at IS NULL")->execute([mb_substr('Stopped: ' . $note, 0, 255), $job, $before]);
        } else {
            $st = $pdo->prepare("SELECT ok, note FROM $jr WHERE job = ? AND id > ? ORDER BY id DESC LIMIT 1"); $st->execute([$job, $before]);
            if (($r = $st->fetch(PDO::FETCH_ASSOC)) && $r['ok'] !== null && (int) $r['ok'] === 0) { $result = 'fail'; $note = (string) $r['note']; }
        }
        $pdo->prepare("UPDATE $t SET running_by = NULL, running_since = NULL WHERE job = ?")->execute([$job]);
        self::result($pdo, $job, $result, $note);
        return ['job' => $job, 'result' => $result, 's' => self::now() - $t0];
    }

    /** The real runner: php <script>, output to nowhere, SIGTERM at the kill timer and SIGKILL 3 s later. [result, note] */
    public static function spawn(string $job, int $kill): array
    {
        $script = (realpath(__DIR__ . '/../scripts') ?: __DIR__ . '/../scripts') . '/' . $job . '.php';
        if (!is_file($script)) return ['crash', 'Its script is missing (' . $job . '.php).'];
        $php = PHP_BINARY ?: 'php';
        $p = @proc_open([$php, $script], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($p)) return ['crash', 'Its process could not be started.'];
        $end = microtime(true) + $kill; $code = -1; $termAt = null;
        while (true) {
            $s = proc_get_status($p);
            if (!$s['running']) { $code = (int) $s['exitcode']; break; }
            $n = microtime(true);
            self::beat();   // #2626: the lease renewed while the job runs, so only a dead call lets it lapse
            if ($termAt === null && $n >= $end) { proc_terminate($p, 15); $termAt = $n; }
            elseif ($termAt !== null && $n >= $termAt + 3) { proc_terminate($p, 9); $termAt = $n + 3600; }
            usleep(100000);
        }
        proc_close($p);
        if ($termAt !== null) return ['overrun', 'ran past its ' . $kill . ' s limit, stopped by the dispatcher'];
        return $code === 0 ? ['ok', ''] : ['crash', 'its process ended with code ' . $code];
    }

    /** A job's result: a good run clears its strikes and its alarm; the second fail or overrun in a row sets it aside with back-off,
     *  raises one alarm and one ticket; later ones double the back-off, to 6 hours. */
    public static function result(PDO $pdo, string $job, string $result, string $note): void
    {
        $t = Database::t('dispatch_state'); $s = self::row($pdo, $job); $now = self::now();
        if ($result === 'ok') {
            $pdo->prepare("UPDATE $t SET strikes = 0, backoff_min = 0, aside_until = 0, last_result = 'ok', last_note = '', updated_at = ? WHERE job = ?")->execute([$now, $job]);
            if ((int) $s['strikes'] >= self::STRIKES) {
                try { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::clear($pdo, 'dispatch:' . $job, 'It ran well again (' . gmdate('H:i') . ' UTC).'); } catch (Throwable $x) {}
            }
            return;
        }
        $strikes = (int) $s['strikes'] + 1; $aside = 0; $back = (int) $s['backoff_min'];
        if ($strikes >= self::STRIKES) { $back = $back ? min(self::BACKOFF_MAX, $back * 2) : self::BACKOFF_MIN; $aside = $now + $back * 60; }
        $pdo->prepare("UPDATE $t SET strikes = ?, backoff_min = ?, aside_until = ?, last_result = ?, last_note = ?, updated_at = ? WHERE job = ?")
            ->execute([$strikes, $back, $aside, $result, mb_substr($note, 0, 255), $now, $job]);
        if ($strikes < self::STRIKES) return;
        $name = Scheduler::JOBS[$job][0] ?? $job; $first = $strikes === self::STRIKES;
        $what = $name . ' set aside by the scheduler (' . $strikes . ' ' . ($result === 'overrun' ? 'overruns' : 'failures') . ' in a row)';
        try {
            require_once __DIR__ . '/ControlAlarms.php';
            ControlAlarms::raise($pdo, 'dispatch:' . $job, 'job:' . $job, 'warning', 'crash', $what,
                'The dispatcher tries it again in ' . $back . ' minutes, the wait doubling to 6 hours while it keeps failing. Last: ' . ($note ?: $result) . '.',
                'Open its job for its runs and notes; its next good run clears this.', $result, [], $first);
        } catch (Throwable $x) { error_log('dispatcher alarm: ' . $x->getMessage()); }
        if (!$first || (int) ($s['ticket'] ?? 0) > 0 && self::ticketOpen($pdo, (int) $s['ticket'])) return;
        try {
            require_once __DIR__ . '/GaugeTasks.php';
            $id = GaugeTasks::add($pdo, 'area:records', 'Fix the scheduled job ' . $job . ': ' . $name . ' keeps ' . ($result === 'overrun' ? 'running past its time limit' : 'failing'),
                'The scheduler set it aside after ' . $strikes . ' in a row (ticket #608\'s dispatcher). Last: ' . mb_substr($note ?: $result, 0, 200), 'the scheduler (#608)', 'the scheduler (the site)', 0);
            $pdo->prepare("UPDATE $t SET ticket = ? WHERE job = ?")->execute([$id, $job]);
        } catch (Throwable $x) { error_log('dispatcher ticket: ' . $x->getMessage()); }
    }

    private static function ticketOpen(PDO $pdo, int $id): bool
    {
        try { $st = $pdo->prepare('SELECT cleared_at IS NULL AND undone_at IS NULL FROM control_gauge_tasks WHERE id = ?'); $st->execute([$id]); return (bool) $st->fetchColumn(); }
        catch (Throwable $x) { return false; }
    }

    /**
     * Is each job ready for the switch-over (#744)? For every job of CLASS_OF, since the check began (job_setup '_dispatch_check'):
     * how often the dispatcher planned it and how often its cron line started it, its failures, and its average and longest run
     * (the last 20 finished runs, as measure() reads them) against its class's kill timer. Verdict: 'ready', 'longer than its kill
     * timer' (it would be stopped and set aside; it stays on its own line, or its timer becomes a Thresholds setting for Tier 4),
     * or 'not measured' (no finished run yet: it stays on its own line). Kept in one dispatch_runs row (cls 'check'): ran = each
     * job's line, deferred = the jobs not ready, note = the summary. Returns that row's fields.
     */
    public static function check(PDO $pdo): array
    {
        self::ensure($pdo);
        $js = Database::t('job_setup'); $dr = Database::t('dispatch_runs'); $jr = Database::t('job_runs');
        $pdo->exec("INSERT IGNORE INTO $js (job, state, at) VALUES ('_dispatch_check', 'since', NOW())");
        $since = (int) $pdo->query("SELECT UNIX_TIMESTAMP(at) FROM $js WHERE job = '_dispatch_check'")->fetchColumn();
        $planned = [];
        $st = $pdo->prepare("SELECT ran FROM $dr WHERE cls IN ('fast', 'routine', 'heavy') AND started_at >= ?"); $st->execute([$since]);
        while (($r = $st->fetchColumn()) !== false) foreach ((array) json_decode((string) $r, true) as $x) if (isset($x['job'])) $planned[$x['job']] = ($planned[$x['job']] ?? 0) + 1;
        $cron = [];
        $st = $pdo->prepare("SELECT job, COUNT(*) n, SUM(ok = 0) f FROM $jr WHERE started_at >= FROM_UNIXTIME(?) GROUP BY job"); $st->execute([$since]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $cron[(string) $r['job']] = [(int) $r['n'], (int) $r['f']];
        $times = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, started_at, finished_at) FROM $jr WHERE job = ? AND finished_at IS NOT NULL AND note NOT LIKE 'Paused:%' ORDER BY id DESC LIMIT 20");
        $jobs = []; $notReady = []; $long = []; $none = [];
        foreach (self::CLASS_OF as $job => $cls) {
            $times->execute([$job]); $d = array_map('intval', $times->fetchAll(PDO::FETCH_COLUMN));
            $kill = (int) self::CLASSES[$cls][2];
            $avg = $d ? round(array_sum($d) / count($d), 1) : null; $max = $d ? max($d) : null;
            $verdict = $max === null ? 'not measured' : ($max > $kill ? 'longer than its kill timer' : 'ready');
            if ($verdict !== 'ready') $notReady[] = $job;
            if ($verdict === 'not measured') $none[] = $job; elseif ($verdict !== 'ready') $long[] = $job . ' (' . $max . ' s, kill ' . $kill . ' s)';
            $jobs[] = ['job' => $job, 'cls' => $cls, 'planned' => $planned[$job] ?? 0, 'cron' => $cron[$job][0] ?? 0, 'fails' => $cron[$job][1] ?? 0,
                'avg' => $avg, 'max' => $max, 'kill' => $kill, 'verdict' => $verdict];
        }
        $stale = self::heavyStale($pdo); $unclassed = self::unclassed();
        $note = 'Ready ' . (count($jobs) - count($notReady)) . ' of ' . count($jobs) . ($unclassed ? '; ' . count($unclassed) . ' with no class keep their own line' : '') . ($stale ? '; heavy job with no run in 26 h: ' . implode(', ', $stale) : '') . ($long ? '; longer than the kill timer: ' . implode(', ', $long) : '')
            . ($none ? '; not measured: ' . implode(', ', $none) : '') . '.';
        $row = ['mode' => self::mode($pdo), 'started_at' => $since, 'finished_at' => self::now(), 'ran' => json_encode($jobs, JSON_UNESCAPED_SLASHES),
            'deferred' => json_encode($notReady), 'note' => mb_substr($note, 0, 255)];
        $id = (int) $pdo->query("SELECT COALESCE(MIN(id), 0) FROM $dr WHERE cls = 'check'")->fetchColumn();
        if ($id) $pdo->prepare("UPDATE $dr SET mode = ?, started_at = ?, finished_at = ?, ran = ?, deferred = ?, note = ? WHERE id = ?")->execute(array_merge(array_values($row), [$id]));
        else { $pdo->prepare("INSERT INTO $dr (cls, mode, started_at, finished_at, ran, deferred, note) VALUES ('check', ?, ?, ?, ?, ?, ?)")->execute(array_values($row)); $id = (int) $pdo->lastInsertId(); }
        return $row + ['id' => $id, 'jobs' => $jobs, 'ready' => !$notReady, 'unclassed' => $unclassed];
    }

    /** For the Scheduler page and the Pre-flight: each class's last run, and the jobs set aside. */
    public static function status(PDO $pdo): array
    {
        self::ensure($pdo); $out = ['mode' => self::mode($pdo), 'classes' => [], 'aside' => []];
        foreach (array_keys(self::CLASSES) as $c) {
            $st = $pdo->prepare('SELECT * FROM ' . Database::t('dispatch_runs') . ' WHERE cls = ? ORDER BY id DESC LIMIT 1'); $st->execute([$c]);
            $out['classes'][$c] = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $st = $pdo->prepare('SELECT job, aside_until, strikes, last_result, last_note FROM ' . Database::t('dispatch_state') . ' WHERE aside_until > ?'); $st->execute([self::now()]);
        $out['aside'] = $st->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    }
}
