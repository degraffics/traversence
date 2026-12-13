PLAN:
- TeamRoster: LANES drops it-manager, adds data-trust-lead (keeps release-qa-lead). RETIRED_LANES unchanged. lane() maps a stored it-manager through RETIRED_LANES; the 'audit' fallback returns release-qa-lead. LANE_ROUTES key it-manager becomes release-qa-lead; a new data-trust-lead route holds the data/address/nations/privacy territories and is placed first so those territories still win. LANE_NAMES gets data-trust-lead and loses it-manager. New retireLanes() reassigns open it-manager tickets to release-qa-lead (UPDATE with data_reason, ControlLog entry), safe to run twice.
- QueueDispatch::setLane refuses a retired lane by name.
- SiteHealth::LANE, TaskCall (reader fault), Releases (before-and-after ticket SQL literal), BeforeAfter owner default: set to release-qa-lead.
- TeamRunner: setLanes calls retireLanes. The triage step keeps role slug it-manager.
- Assumes: ItManager::applies matches by lane via TeamRoster::lane() === self::SLUG. With TeamRoster::lane() now mapping it-manager to release-qa-lead, it needs a check by the apply session. If SLUG is 'it-manager' it will stop matching, so a follow-up ticket is needed.
- Assumes: no closed-set check elsewhere rejects 'data-trust-lead' or 'release-qa-lead' beyond TeamRoster::LANES.
- Assumes: control_gauge_tasks.lane holds the stored lane (QueueDispatch::ensure adds it).
- retireLanes() is called from the 5-minute tick (setLanes). The UPDATE carries data_reason in its comment.
- Test tools/team-tests/lanes-v12.php and the docs edits are for the apply session, not here.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817
app/lib/SiteHealth.php @ e48a7f8439e98a07
app/lib/TaskCall.php @ 6f829c74dfd98a2b
app/lib/Releases.php @ e7579ede7b09813c
app/lib/QueueDispatch.php @ c8f9b8a7b5cb0246
app/lib/TeamRunner.php @ fe397e9b5d295050
app/lib/BeforeAfter.php @ dff221e82b449e06

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead'];
=======
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead', 'data-trust-lead'];
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
=======
        $stored = (string) ($t['lane'] ?? ''); $stored = self::RETIRED_LANES[$stored] ?? $stored;
        if (in_array($stored, self::LANES, true)) return $stored;
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'release-qa-lead';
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
        'it-manager' => 'IT Manager', 'editorial-director' => 'Editorial Director', 'marketing-director' => 'Marketing Director', 'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead'];
=======
        'data-trust-lead' => 'Data & Trust Lead', 'editorial-director' => 'Editorial Director', 'marketing-director' => 'Marketing Director', 'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead'];

    /**
     * V12: open tickets still laned to the retired it-manager go to its successor. Safe to run twice (nothing left to move).
     * Returns how many it moved.
     */
    public static function retireLanes(PDO $pdo): int
    {
        $n = 0;
        try {
            foreach (self::RETIRED_LANES as $old => $new) {
                // data_reason: decisions/0180 V12, Tier 5 ruling of 2026-12-02: the roster of record has no IT Manager lane
                $st = $pdo->prepare("UPDATE control_gauge_tasks SET lane = ? WHERE lane = ? AND cleared_at IS NULL AND undone_at IS NULL");
                $st->execute([$new, $old]);
                $c = $st->rowCount();
                if ($c > 0) { $n += $c; ControlLog::add($pdo, 'control', '', $c . ' open ticket' . ($c === 1 ? '' : 's') . ' moved from the retired ' . $old . ' lane to ' . $new . ' (V12)', 'system · the Team'); }
            }
        } catch (Throwable $x) { error_log('retire lanes: ' . $x->getMessage()); }
        return $n;
    }
>>>>>>> NEW
=== app/lib/SiteHealth.php ===
<<<<<<< OLD
    public const LANE = 'it-manager';
=======
    public const LANE = 'release-qa-lead';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
            try { QueueDispatch::setLane($pdo, $t, 'it-manager', 'TaskCall'); } catch (Throwable $x) {}
=======
            try { QueueDispatch::setLane($pdo, $t, 'release-qa-lead', 'TaskCall'); } catch (Throwable $x) {}
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'it-manager' WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}
=======
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'release-qa-lead' WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        if (!in_array($lane, TeamRoster::LANES, true)) throw new RuntimeException(
=======
        if (isset(TeamRoster::RETIRED_LANES[$lane])) throw new RuntimeException('The ' . $lane . ' lane is retired by V12, use ' . TeamRoster::RETIRED_LANES[$lane] . '.');
        if (!in_array($lane, TeamRoster::LANES, true)) throw new RuntimeException(
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
            require_once __DIR__ . '/QueueDispatch.php';
            foreach (self::order(GaugeTasks::queue($pdo)) as $t) {
=======
            require_once __DIR__ . '/QueueDispatch.php';
            TeamRoster::retireLanes($pdo);
            foreach (self::order(GaugeTasks::queue($pdo)) as $t) {
>>>>>>> NEW
=== app/lib/BeforeAfter.php ===
<<<<<<< OLD
'owner' => in_array($x['owner'] ?? '', ['it-manager', 'editorial-director'], true) ? (string) $x['owner'] : 'it-manager'];
=======
'owner' => in_array($x['owner'] ?? '', ['it-manager', 'editorial-director'], true) ? (string) $x['owner'] : 'release-qa-lead'];
>>>>>>> NEW

QUESTIONS:
- Can't tell if ItManager::applies stops matching; its SLUG isn't shown, only that it tests TeamRoster::lane() === self::SLUG.
