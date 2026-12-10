PLAN:
Assumes: Staging::here, Operations::can, Blocks::can, Preflight::can, SystemStart::can, ControlBoard::can as given in the references (Operations/Preflight/SystemStart/ControlBoard call Access::can directly; Blocks::can has its own `PHP_SAPI === 'cli'` bypass).
Assumes: no caller outside the files given relies on Access::can returning true with no staff session on the CLI, other than the scheduled-job callers listed below.

Audit (to be listed on the ticket by the applying session), CLI cron callers of Access::can:
- Releases::can → Access::can, reached by StagingPublish::start/rollBack and Releases::act/publishPart/fromGit: it has a bare PHP_SAPI cli bypass, acting on what a person approved. Moved to Access::cron.
- StagingSite::canManage: the Founder-only job path (keepCaughtUp/jobs) is web-only. With no staff session on the CLI its Access::can call passes via who(), but the owner check right after fails, so it already refuses. Left as is.
- ControlBoard::can, SystemStart::can, Preflight::can, Operations::can (the ControlAlarms.php callers through resolve/pulseDo): these are web or Pulse paths and need a staff login. On the CLI they pass only through who()'s founder fallback, which this change narrows.
- Blocks::can has its own cli bypass. It is a separate file, outside scope, and left as a follow-up.

Change:
- Access.php: add Access::cron(label), returning [true,''] only when cli() is true and recording the job's label (read back via Access::cronJobs()). Off the CLI it returns [false, 'Scheduled jobs only'].
- Access::who() no longer treats cli() as the Founder. With no staff session it is nobody on the CLI as well; switchOver() is kept for the admin pages.
- Releases::can calls Access::cron('releases') on the CLI in place of its bare bypass; the grant (asPing/asBar) path is unchanged.
- StagingPublish.php needs no change: it calls Releases::can, which now uses cron.
- StagingSite.php: unchanged, because canManage already refuses with no staff session.
- ControlAlarms.php: unchanged. Its can callers sit behind ControlBoard::can and SystemStart::can on the web, and the job path (control_tick) calls ControlAlarms methods that don't gate.
- Tests (tools/access-tests/cron.php) are written by the applying session.

FILES:
app/admin/Access.php @ fca43e6a54a54201
app/lib/Releases.php @ 6ec4da66068da58e

CHANGES:
=== app/admin/Access.php ===
<<<<<<< OLD
        if ($s === null) return !self::$failed && (self::cli() || self::switchOver()) ? ['founder', ''] : ['', ''];
=======
        if ($s === null) return !self::$failed && self::switchOver() ? ['founder', ''] : ['', ''];
>>>>>>> NEW
=== app/admin/Access.php ===
<<<<<<< OLD
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }
=======
    private static function cli(): bool { return self::$cliTest ?? (PHP_SAPI === 'cli'); }

    /** Job labels that passed cron() in this run (the audit in tools/access-tests/cron.php reads it). */
    private static array $cronJobs = [];

    /**
     * A scheduled job acting on what a person already approved: [true, ''] only on the command line, never from the web.
     * It records the job's name. It is not a staff session; level-based checks use canAs.
     */
    public static function cron(string $label): array
    {
        if (!self::cli()) return [false, 'Scheduled jobs only'];
        self::$cronJobs[$label] = true;
        return [true, ''];
    }

    public static function cronJobs(): array { return array_keys(self::$cronJobs); }
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
        if (PHP_SAPI === 'cli') return [true, ''];   // the scheduled job acts on what a person already approved
        require_once __DIR__ . '/../admin/Access.php';
=======
        require_once __DIR__ . '/../admin/Access.php';
        if (PHP_SAPI === 'cli') return Access::cron('releases');   // the scheduled job acts on what a person already approved
>>>>>>> NEW

QUESTIONS:
- none
