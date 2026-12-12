PLAN:
Assumes: Access::staff() returns null with no staff session (it calls StaffLogin::inSession, shown in the reference: it reads `$_SESSION['tv_staff']`, which a CLI job doesn't have), so a bare CLI job reaches the helper with staff() null.
Assumes: Access::cli() is private static; the new helper sits in the same class, so it may call it, and it honours the `$cliTest` seam.
Add `Access::cron(string $label)` in app/admin/Access.php: [true,''] only when cli() is true, no staff session exists, no failure flag is set, and the label is non-empty. It records the label in a private static list, readable via `Access::cronCalls()` for the test. Off the CLI it returns [false,'A scheduled job only'], and `can()` is unchanged (it still refuses with no staff session off the CLI).
Releases::can: replace the bare `PHP_SAPI === 'cli'` test with `Access::cron('releases.' . $perm)` for the unnamed-job case. The executive canAs narrowing it already does is kept, so the level-based check still applies and Permissions can still narrow it. This acts on what a person approved.
StagingPublish and StagingSite::canManage use no bare `can()` on the job path. canManage deliberately refuses a job (Founder-only staging). StagingPublish::start already uses Releases::can, which now goes through cron(). No further edit is needed there, so those files are untouched.
ControlAlarms: its ControlBoard/SystemStart::can calls are unchanged. SystemStart::can, Preflight::can and Operations/ControlBoard::can already use canAs with a named executive for the CLI case, or require a staff session. Nothing is changed there.
The audit list and the cron.php test go in the apply session. Callers of can() from JOBS/AUTO: Releases::can (now cron+canAs), SystemStart::can and Preflight::can (canAs), Blocks::can (the `PHP_SAPI==='cli'` bypass is left out, web staff-gated), StagingSite::canManage (refused for jobs).

FILES:
app/admin/Access.php @ 8a1505211fd0b774
app/lib/Releases.php @ 6132446984fa1f6c

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }
=======
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }

    /** Job names that passed cron(), for tools/access-tests/cron.php. */
    private static array $cronSeen = [];

    /**
     * A scheduled job on the command line, named for the record (ticket #51, #379). [true, ''] only on the CLI with no
     * staff session; never from the web. A caller still narrows by level with canAs.
     */
    public static function cron(string $label): array
    {
        if (!self::cli()) return [false, 'Only a scheduled job can do this'];
        if (self::staff() !== null || self::$failed || trim($label) === '') return [false, 'Not a named scheduled job'];
        self::$cronSeen[$label] = true;
        return [true, ''];
    }

    /** The job names cron() let through (for the test). */
    public static function cronCalls(): array { return array_keys(self::$cronSeen); }
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli' && Access::staff() === null && Access::acting() === null) {   // a scheduled job: executive, named here, never the Founder (ticket #51); Permissions can still narrow or widen it
            [$ok, $why] = Access::canAs($perm, 'executive', '', ['min' => 'executive', 'depts' => []]);
=======
        if (Access::staff() === null && Access::acting() === null && Access::cron('releases.' . $perm)[0]) {   // a scheduled job on the CLI, named: executive, never the Founder (ticket #51, #379); Permissions can still narrow or widen it
            [$ok, $why] = Access::canAs($perm, 'executive', '', ['min' => 'executive', 'depts' => []]);
>>>>>>> NEW
