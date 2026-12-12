PLAN:
Assumes: Access::cliTest is the test seam for PHP_SAPI==='cli' (given in Access.php); Access::cli() is private, so the new helper sits inside Access.
Assumes: Scheduler::JOBS callers of can() are the ones named in the brief (Releases::can, StagingSite::canManage, ControlBoard/SystemStart::can via ControlAlarms, Blocks/Operations/Preflight::can). Operations/Preflight/Blocks web callers are already staff-gated and are left out (Blocks::can has its own PHP_SAPI bypass, outside the scope files).
Add Access::cron(label): [true,''] only when cli() is true and no web request; records the job label in a static list (Access::cronLabels()), never from the web (returns [false, 'Scheduled jobs only']). Access::can is unchanged: with no staff session off the CLI, who() already refuses (switchOver aside, which is the admin's own pages).
Releases::can: replace the bare PHP_SAPI cli bypass with Access::cron('releases:' . $perm); the job acts on what a person approved.
StagingSite::canManage: Access::can on the CLI would return true via who(), so add a CLI branch calling Access::cron('staging_site') for the job path; the web path keeps Access::can plus the owner check.
ControlAlarms: it only calls ControlBoard/SystemStart through other classes; no direct can() call exists in the given text, so no change there (noted, not guessed).
StagingPublish: its only gate is Releases::can (publish/rollback), which now goes through cron(); no change needed.
Audit listing and the tools/access-tests/cron.php check are written by the applying session (tests are not written here). Callers: Releases::can (acts on a person's approval, now cron()), StagingSite::canManage (job path, now cron()), others left on the staff-gated web path.

FILES:
app/admin/Access.php @ fca43e6a54a54201
app/lib/Releases.php @ 82464560fc738737
app/lib/StagingSite.php @ 1d2c91b24af9e13f

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }
=======
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }

    /** @var string[] the scheduled jobs that passed through cron() this run */
    private static array $cronLabels = [];

    /**
     * The explicit door for a scheduled job on the command line (it acts on what a person approved, or does a fixed
     * duty). [true, ''] only on the CLI; never from the web. Records the job's label (audit: tools/access-tests/cron.php).
     */
    public static function cron(string $label): array
    {
        if (!self::cli()) return [false, 'Scheduled jobs only'];
        self::$cronLabels[$label] = true;
        return [true, ''];
    }

    /** The labels cron() let through this run. */
    public static function cronLabels(): array { return array_keys(self::$cronLabels); }
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli') return [true, ''];   // the scheduled job acts on what a person already approved
        require_once __DIR__ . '/../admin/Access.php';
        [$ok, $why] = Access::can($perm, ['min' => 'founder', 'depts' => []]);
=======
        require_once __DIR__ . '/../admin/Access.php';
        if (PHP_SAPI === 'cli' || Access::cron('releases:' . $perm)[0]) return Access::cron('releases:' . $perm);   // the scheduled job acts on what a person already approved
        [$ok, $why] = Access::can($perm, ['min' => 'founder', 'depts' => []]);
>>>>>>> NEW

=== app/lib/StagingSite.php ===
<<<<<<< OLD
        if (!class_exists('Access')) return [false, $why];
        [$ok, $no] = Access::can('config.staging', ['min' => 'founder', 'depts' => []]);
=======
        if (!class_exists('Access')) return [false, $why];
        if (PHP_SAPI === 'cli') return Access::cron('staging_site');   // the scheduled job path, recorded
        [$ok, $no] = Access::can('config.staging', ['min' => 'founder', 'depts' => []]);
>>>>>>> NEW

QUESTIONS:
- none
