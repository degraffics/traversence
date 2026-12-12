PLAN:
- Add `Access::cron(string $label)`: returns [true,''] only when the cli check passes (honouring the `cliTest` seam), no staff session exists, and no `actAs` level is named. It records the job label in a static (`Access::cronJob()` reads it). Off the CLI it returns [false, ...].
- `Access::can()` stays refusing with no staff session off the CLI. `who()` is unchanged: on the CLI with no `actAs` it returns ['',''], so `can()` already refuses there (the Founder reading is only the switch-over on /admin and /api/admin web paths, which Access::staff() gates).
- `Releases::can`: replace the bare `PHP_SAPI === 'cli'` condition with `Access::cron('releases')`; the job path keeps `canAs('executive')`, so Permissions can still narrow or widen it (it acts on what a person approved).
- `StagingSite::canManage`: staging stays Founder-only; replace the bare cli check with the same helper, so a scheduled job is refused by name instead of by `PHP_SAPI`.
- `StagingPublish`: no direct `Access::can()` call (it goes through `Releases::can`), so no code change; it is covered via `Releases::can`. This also covers `StagingPublish::start` and `rollBack`.
- `ControlAlarms`: no direct `Access::can()` call. Its ControlBoard/SystemStart::can callers: `SystemStart::can` and `Preflight::can` already take the `acting()` job path via `canAs`; `ControlBoard::can` and `Operations::can` are web/staff-gated (their cron paths do not exist), left unchanged. No change in ControlAlarms.php.
- The audit list of Scheduler::JOBS/AUTO callers, each marked as acting on what a person approved or moved to `canAs`, and the tools/access-tests/cron.php check, are written by the apply session (tests and ticket text are not drafted here).
- Assumes: `Access::staff()` returns null on the CLI with no staff session (StaffLogin::inSession); `Releases::can` is the only job entry into `StagingPublish`.

FILES:
app/admin/Access.php @ 8a1505211fd0b774
app/lib/Releases.php @ 6132446984fa1f6c
app/lib/StagingSite.php @ 79d2c95faa0a5464

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
    /** The level a job named with actAs, or null. */
    public static function acting(): ?array { return self::$act; }
=======
    /** The level a job named with actAs, or null. */
    public static function acting(): ?array { return self::$act; }

    /** The scheduled job that last passed cron(), for the record; '' none. */
    private static string $cronJob = '';

    /**
     * The one explicit door for a scheduled job (ticket #51, audit of Access::can() callers): [true, ''] only on the
     * command line, with no staff session and no level named by actAs, and it records the job's label. Never from the
     * web (refused). Callers use canAs for level-based checks; this only says "this is a cron job".
     */
    public static function cron(string $label): array
    {
        if (!self::cli()) return [false, 'Only a scheduled job can do this'];
        if (self::staff() !== null || self::$act !== null) return [false, 'Not a bare scheduled job'];
        self::$cronJob = mb_substr($label, 0, 60);
        return [true, ''];
    }

    /** The label of the job that last passed cron(), or ''. */
    public static function cronJob(): string { return self::$cronJob; }
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli' && Access::staff() === null && Access::acting() === null) {   // a scheduled job: executive, named here, never the Founder (ticket #51); Permissions can still narrow or widen it
=======
        if (Access::cron('releases')[0]) {   // a scheduled job (CLI only, no staff session, no named level): executive, named here, never the Founder (ticket #51); Permissions can still narrow or widen it
>>>>>>> NEW

=== app/lib/StagingSite.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli' && Access::staff() === null) return [false, $why];   // staging stays Founder-only: a scheduled job is refused (ticket #51)
=======
        if (Access::cron('staging')[0]) return [false, $why];   // staging stays Founder-only: a bare scheduled job is refused (ticket #51)
>>>>>>> NEW

QUESTIONS:
none
