PLAN:
- Adds `Access::cron(label)`: returns [true,''] only when `PHP_SAPI==='cli'` (via the existing `Access::cli()`, so tests can drive it with `cliTest`). It records the job's label in a list `Access::cronCallers()` and never allows anything from the web, where it returns [false, reason].
- `Access::can()` is unchanged: with no staff session off the CLI, `who()` already returns nobody and `can()` refuses. That is the web-side fix already shipped.
- `Releases::can`: replaces the bare `PHP_SAPI === 'cli'` bypass with `Access::cron('releases:<perm>')`. It acts on what a person approved, so it stays on the cron path rather than moving to `canAs`.
- `StagingSite::canManage`: the Founder-only gate calls `Access::can`. Its cron callers (`staging_*_tick`) get a CLI path through `Access::cron('staging:manage')`, placed before the `Access::can` call.
- `StagingPublish`: it has no direct `Access::can` call. It reaches it through `Releases::can('releases.publish')` in `start` and `rollBack`, so the `Releases::can` change covers the cron path.
- `ControlAlarms`: it has no direct `Access::can` call. Its `ControlBoard::can` and `SystemStart::can` callers are web-only (`pulseDo`) and already staff-gated, so nothing changes there. They are listed in the audit as web-only.
- Assumes: `Access::cli()` is private, so `cron()` lives inside `Access`.
- Assumes: no `ControlBoard::can` body was given, so it is not touched.
- Tests (`tools/access-tests/cron.php`) and the ticket's list are written by the applying session.

FILES:
app/admin/Access.php @ fca43e6a54a54201
app/lib/Releases.php @ 6ec4da66068da58e
app/lib/StagingSite.php @ 1d2c91b24af9e13f

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }
=======
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }

    /** Labels of the scheduled jobs that passed through cron() in this process (the audit's record). */
    private static array $cronSeen = [];

    /**
     * The one explicit path for a scheduled job on the command line (it acts on what a person approved): [true, ''] only on the
     * CLI, recording the job's label; from the web, always refused. Never reads a staff session.
     */
    public static function cron(string $label): array
    {
        if (!self::cli()) return [false, 'Only a scheduled job may do this without a staff login'];
        self::$cronSeen[$label] = true;
        return [true, ''];
    }

    /** The labels cron() let through in this process. */
    public static function cronCallers(): array { return array_keys(self::$cronSeen); }
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli') return [true, ''];   // the scheduled job acts on what a person already approved
        require_once __DIR__ . '/../admin/Access.php';
=======
        require_once __DIR__ . '/../admin/Access.php';
        if (PHP_SAPI === 'cli') return Access::cron('releases:' . $perm);   // the scheduled job acts on what a person already approved
>>>>>>> NEW

=== app/lib/StagingSite.php ===
<<<<<<< OLD
        if (!class_exists('Access')) return [false, $why];
        [$ok, $no] = Access::can('config.staging', ['min' => 'founder', 'depts' => []]);
=======
        if (!class_exists('Access')) return [false, $why];
        if (PHP_SAPI === 'cli') return Access::cron('staging:manage');   // the scheduled staging jobs act on what a person set up
        [$ok, $no] = Access::can('config.staging', ['min' => 'founder', 'depts' => []]);
>>>>>>> NEW
