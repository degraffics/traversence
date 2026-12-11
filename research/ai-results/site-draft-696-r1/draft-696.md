PLAN:
- Re-lane every audit / site-health / reader-fault / before-and-after ticket to release-qa-lead; it-manager stays only as a retired lane for old tickets (RETIRED_LANES already maps it).
- TeamRoster::lane: audit tickets return release-qa-lead.
- SiteHealth: LANE const and laneFor's fallback become release-qa-lead. laneFor also normalises a route result of it-manager (LANE_ROUTES still has the it-manager route) to release-qa-lead, so a new ticket never gets the retired lane.
- TaskCall::onReaderFault: setLane release-qa-lead.
- Releases::checkedByAdvocates: the UPDATE sets lane = 'release-qa-lead'; the "lane IS NULL OR lane = ''" guard is kept. A "data_reason" is not added, since this is a lane assignment on a new ticket, not a migration row-change.
- control-console.php: TV_WQ_LANE_AREA already maps it-manager to engineering for old tickets; no new lane is offered by the console, so no change is needed. The Assign dropdown's lane list (tv_wq_lanes) already labels it-manager as the Release & QA lead; no new code there.
- Assumes: QueueDispatch::setLane accepts 'release-qa-lead' (it is in TeamRoster::LANES). TeamRoster::laneOf may still return 'it-manager' from LANE_ROUTES, which laneFor remaps. TeamRoster::areaLane already maps retired lanes.
- Test the apply session adds (tools/team-tests): no new audit, site-health, reader-fault or before-after ticket gets it-manager, and RETIRED_LANES re-lanes old ones.
- Follow-ups, no site file: close incidents #272, #276, #277, #278 with corrections recorded; the CEO brief's 0179 cite for in-tier data fixes is not in app/lib, so the Project Manager must locate that brief text or ticket it as a decision/doc change.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817
app/lib/SiteHealth.php @ e48a7f8439e98a07
app/lib/TaskCall.php @ 9e95a168f9a3c2b2
app/lib/Releases.php @ 1253e81d54c46507

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'release-qa-lead';   // decisions/0180 G1/V12: it-manager is retired
>>>>>>> NEW

=== app/lib/SiteHealth.php ===
<<<<<<< OLD
    public const LANE = 'it-manager';
=======
    public const LANE = 'release-qa-lead';
>>>>>>> NEW
<<<<<<< OLD
            return in_array($l, TeamRoster::LANES, true) && $l !== 'project-manager' ? $l : self::LANE;
=======
            $l = TeamRoster::RETIRED_LANES[$l] ?? $l;   // a route may still name the retired it-manager
            return in_array($l, TeamRoster::LANES, true) && $l !== 'project-manager' ? $l : self::LANE;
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
            try { $pdo->prepare("UPDATE control_gauge_tasks SET lane = 'release-qa-lead' WHERE id = ? AND (lane IS NULL OR lane = '')")->execute([$t]); } catch (Throwable $e) {}   // R2's lane column, where it exists; it-manager is retired (0180 V12)
>>>>>>> NEW
