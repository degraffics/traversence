PLAN:
- Move the lane for audit, site-health, reader-fault and before-after tickets from it-manager to release-qa-lead (V12 G1), so no new ticket lands in the retired lane.
- TeamRoster.php::lane: audit tickets return release-qa-lead. Its LANE_ROUTES 'it-manager' key is routing data for old tickets; to stop it assigning new tickets there, rename that key to 'release-qa-lead' (same routes). A key rename is the smallest change that makes laneOf return a live lane. LANES, RETIRED_LANES and LANE_NAMES keep it-manager for reading old tickets.
- SiteHealth.php: LANE const becomes release-qa-lead; laneFor falls back to it, and its `!== 'project-manager'` check is kept.
- TaskCall.php (reader-fault): setLane release-qa-lead.
- Releases.php (before-and-after): UPDATE lane = 'release-qa-lead'.
- control-console.php: TV_WQ_LANE_AREA keeps it-manager only for old tickets; the tests' route check already handles it. The area-routing line `$lane !== 'it-manager'` stays so old it-manager tickets route by words. No code change is needed there, and the lane label in tv_cb_wq_tables already shows it-manager as Release & QA Engineering Lead.
- Assumes: QueueDispatch::setLane(PDO, int, string, string, string) throws unless the lane is in TeamRoster::LANES; release-qa-lead is in LANES, so it is accepted.
- Assumes: the apply session adds a tools/team-tests lane test (audit, site-health, reader-fault and before-after tickets never get it-manager; RETIRED_LANES re-lanes old ones).
- Assumes: control_gauge_tasks.lane is a free-text column that accepts 'release-qa-lead'.
- Not in this draft: the follow-ups (incidents #272, #276, #277, #278 closed with corrections; the CEO brief's 0179 cite; the 0180 appendix, already marked superseded). These are not site files.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817
app/lib/SiteHealth.php @ e48a7f8439e98a07
app/lib/TaskCall.php @ 6f829c74dfd98a2b
app/lib/Releases.php @ e7579ede7b09813c

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        'it-manager' => ['territories' => ['data', 'address', 'nations', 'privacy'],
=======
        'release-qa-lead' => ['territories' => ['data', 'address', 'nations', 'privacy'],   // V12 G1: it-manager is retired; its routes are the Release & QA Engineering Lead's
>>>>>>> NEW
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'release-qa-lead';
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
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'it-manager' WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}   // R2's lane column, where it exists
=======
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'release-qa-lead' WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}   // R2's lane column, where it exists (V12 G1: it-manager is retired)
>>>>>>> NEW
