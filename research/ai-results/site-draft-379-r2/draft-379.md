PLAN:
Assumes: Releases::can is the only cron-reachable Access::can caller in the five scope files that needs a code change (StagingSite::canManage returns false when Staging::here() and Access::can with no cron path; ControlBoard::can, SystemStart::can and Preflight::can are one-line Access::can calls, given as references).
Assumes: Operations::can and Blocks::can were not given; they are left unchanged (the ticket's follow-up says web callers are staff-gated).
Add Access::cron(string $label): returns [true,''] only when PHP_SAPI==='cli' (via the existing cli() seam, so the test can fake web/CLI) and with no staff session; it records the job label in a static list (Access::cronLog()). Never true on the web; can() is untouched and still refuses with no staff session off the CLI (who() already returns ['',''] there).
Releases::can: the bare PHP_SAPI==='cli' bypass is replaced by Access::cron('releases'). A person's staff session on the CLI never reaches it as nobody, and a web call still goes through Access::can.
Audit result, for the ticket (each acts on what a person approved, so Access::cron, not canAs): Releases::can via releases_tick (publishes only a release a person approved or scheduled), staging_publish_tick (carries a Publish a person started), StagingPublish::start/rollBack (the cron tick path; the person-started path still goes through Access::can inside Releases::can). StagingSite::canManage has no cron caller: staging_*_tick call start/carry/step directly. ControlBoard::can and SystemStart::can are called only from board/web actions (resolve, pulseDo), never from ControlAlarms::tick, so no change; they stay on Access::can and are refused with no staff login.
StagingPublish.php, StagingSite.php, ControlAlarms.php: no code change needed (they reach Releases::can, now fixed).
Test (session that applies this): tools/access-tests/cron.php lists the callers above, checks that with cliTest=false and no staff session Access::cron and Releases::can are refused, and that with cliTest=true Access::cron passes and logs its label.

FILES:
app/admin/Access.php @ fca43e6a54a54201
app/lib/Releases.php @ 6ec4da66068da58e

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }
=======
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }

    private static array $cronLog = [];

    /**
     * A scheduled job's own pass (Scheduler::JOBS/AUTO), for work a person already approved or moved (decisions/0109, 0127):
     * [true, ''] only on the command line with no staff session, and it records the job's label. Never from the web.
     */
    public static function cron(string $label): array
    {
        if (!self::cli() || self::staff() !== null) return [false, 'Sign in with your staff login first'];
        self::$cronLog[$label] = true;
        return [true, ''];
    }

    /** The job labels that passed Access::cron in this process. */
    public static function cronLog(): array { return array_keys(self::$cronLog); }
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli') return [true, ''];   // the scheduled job acts on what a person already approved
        require_once __DIR__ . '/../admin/Access.php';
=======
        require_once __DIR__ . '/../admin/Access.php';
        if (Access::cron('releases')[0]) return [true, ''];   // the scheduled job acts on what a person already approved (CLI only, never the web)
>>>>>>> NEW
