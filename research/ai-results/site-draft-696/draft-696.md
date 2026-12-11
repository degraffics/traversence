PLAN:
Retire it-manager as a lane that new tickets receive. RETIRED_LANES already maps it to release-qa-lead, so only the places that set it need changing.
- TeamRoster::lane: an audit ticket returns release-qa-lead.
- SiteHealth: the LANE const becomes release-qa-lead. laneFor falls back via self::LANE, so it follows.
- TaskCall::onReaderFault: setLane release-qa-lead.
- Releases::checkedByAdvocates (the before-and-after ticket, around l.2030): the UPDATE sets lane = 'release-qa-lead'.
- control-console.php: no change. TV_WQ_LANE_AREA keeps it-manager only to display old tickets. tv_cb_wq_trow already shows it as the Release & QA Engineering Lead, and the Assign menu lists only V12 roles, so it never offers it-manager. Not carried in the supplied excerpts, so not changed.

Assumes:
- TeamRoster::LANES still lists it-manager, and Releases::checkedByAdvocates's UPDATE is the only lane write in the before-and-after path.
- An old ticket stored with lane it-manager is re-laned by TeamRoster::areaLane through RETIRED_LANES. lane() returns a stored lane as stored, so it still returns it-manager for old rows; areaLane maps it.
- The lane test under tools/team-tests is added by the apply session.
- Follow-ups with no site file: closing incidents #272, #276, #277 and #278 with their corrections; locating the CEO brief text that should cite 0179 for in-tier data fixes. It is not in app/lib, so it needs a decision or doc ticket. The 0180 appendix is already marked superseded.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817
app/lib/SiteHealth.php @ e48a7f8439e98a07
app/lib/TaskCall.php @ 7cd99a7284bcc627
app/lib/Releases.php @ 5d96cc06dcf76826

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'release-qa-lead';   // V12: it-manager is retired (decisions/0180 G1)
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
UPDATE control_gauge_tasks SET lane = 'it-manager' WHERE id = ?
=======
UPDATE control_gauge_tasks SET lane = 'release-qa-lead' WHERE id = ?
>>>>>>> NEW
