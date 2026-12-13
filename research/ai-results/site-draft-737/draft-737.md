PLAN:
- TeamRoster: LANES drops 'it-manager' and adds 'data-trust-lead' (keeps release-qa-lead). RETIRED_LANES keeps it-manager => release-qa-lead. lane() maps a stored retired lane, and the 'audit' fallback, through RETIRED_LANES. LANE_ROUTES key 'it-manager' becomes 'release-qa-lead' for libs/paths/jobs/words, and the territory routes (data, address, nations, privacy) move to a new 'data-trust-lead' entry placed before it. LANE_NAMES drops 'it-manager' and adds 'data-trust-lead'.
- QueueDispatch::setLane refuses a retired lane by name, before the generic list check.
- SiteHealth::LANE = 'release-qa-lead'. TaskCall (reader fault) and Releases (before-and-after incomplete ticket) set 'release-qa-lead'.
- TeamRunner: the triage step's role slug stays 'it-manager', so the roster row is kept (ItManager.php is out of scope). Its lane checks compare against the new lane through a small helper, so the step keeps working for tickets in the release-qa-lead lane. tier4-eng compares to 'it-manager'; changed to 'release-qa-lead'.
- Existing open tickets laned it-manager: a self-safe sweep, TeamRoster::retireLanes, reassigns them to release-qa-lead with an UPDATE carrying data_reason and a ControlLog line. It is called from TeamRunner::setLanes each run (idempotent).
- Assumes: ItManager::applies checks lane 'it-manager' internally; I could not see it, so triage may stop matching. ItManager.php is out of scope; it needs a follow-up.
- Assumes: TeamRoster::ticketTargets and laneOf are unchanged otherwise.
- Tests (tools/team-tests/lanes-v12.php) and docs are added by the apply session.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817
app/lib/SiteHealth.php @ e48a7f8439e98a07
app/lib/TaskCall.php @ 6f829c74dfd98a2b
app/lib/Releases.php @ e7579ede7b09813c
app/lib/QueueDispatch.php @ c8f9b8a7b5cb0246
app/lib/TeamRunner.php @ fe397e9b5d295050

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead'];
=======
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'release-qa-lead', 'data-trust-lead', 'editorial-director', 'marketing-director', 'sales-director'];
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        'it-manager' => ['territories' => ['data', 'address', 'nations', 'privacy'],
            'libs' => ['Releases',
=======
        'data-trust-lead' => ['territories' => ['data', 'address', 'nations', 'privacy']],
        'release-qa-lead' => [
            'libs' => ['Releases',
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
=======
        $stored = (string) ($t['lane'] ?? ''); $stored = self::RETIRED_LANES[$stored] ?? $stored; if (in_array($stored, self::LANES, true)) return $stored;
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return self::RETIRED_LANES['it-manager'];
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        'it-manager' => 'IT Manager', 'editorial-director'
=======
        'data-trust-lead' => 'Data & Trust Lead', 'editorial-director'
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
    /** Edit a role's words (CLAUDE.md "Edit or Undo")
=======
    /** Moves every open ticket still laned to a retired lane onto its V12 holder (self-safe: a second run finds none). Returns how many. */
    public static function retireLanes(PDO $pdo): int
    {
        $n = 0;
        try {
            foreach (self::RETIRED_LANES as $old => $new) {
                $st = $pdo->prepare("UPDATE control_gauge_tasks SET lane = ? /* data_reason: decisions/0180 V12 retired this lane; its holder is the new lane (ticket #737) */ WHERE lane = ? AND cleared_at IS NULL AND undone_at IS NULL");
                $st->execute([$new, $old]); $n += $st->rowCount();
            }
            if ($n) ControlLog::add($pdo, 'control', '', $n . ' open ticket' . ($n === 1 ? '' : 's') . ' moved off the retired IT Manager lane to release-qa-lead (decisions/0180 V12)', 'system');
        } catch (Throwable $x) { error_log('retire lanes: ' . $x->getMessage()); }
        return $n;
    }

    /** Edit a role's words (CLAUDE.md "Edit or Undo")
>>>>>>> NEW
=== app/lib/SiteHealth.php ===
<<<<<<< OLD
    public const LANE = 'it-manager';
=======
    public const LANE = 'release-qa-lead';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
QueueDispatch::setLane($pdo, $t, 'it-manager', 'TaskCall');
=======
QueueDispatch::setLane($pdo, $t, 'release-qa-lead', 'TaskCall');
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
SET lane = 'it-manager' WHERE id = ?
=======
SET lane = 'release-qa-lead' WHERE id = ?
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        if (!in_array($lane, TeamRoster::LANES, true)) throw
=======
        if (isset(TeamRoster::RETIRED_LANES[$lane])) throw new RuntimeException('The ' . $lane . ' lane is retired by V12, use ' . TeamRoster::RETIRED_LANES[$lane] . '.');
        if (!in_array($lane, TeamRoster::LANES, true)) throw
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        try { if (TeamRoster::lane($pdo, $t) !== 'it-manager') return null; $by = self::tier4EngFrom
=======
        try { if (TeamRoster::lane($pdo, $t) !== 'release-qa-lead') return null; $by = self::tier4EngFrom
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        $n = 0;
        try {
            require_once __DIR__ . '/QueueDispatch.php';
            foreach (self::order(GaugeTasks::queue($pdo)) as $t) {
=======
        $n = 0;
        try {
            require_once __DIR__ . '/QueueDispatch.php';
            if ($only === 0) TeamRoster::retireLanes($pdo);
            foreach (self::order(GaugeTasks::queue($pdo)) as $t) {
>>>>>>> NEW

QUESTIONS:
- None blocking. Note: the 'triage' step's role slug stays 'it-manager', so the roster row must still exist, and ItManager::applies (not given) may check lane 'it-manager'; verify there.
