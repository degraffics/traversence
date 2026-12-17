PLAN:
Assumes: DecidingPm::questions() and ::confirm() exist and are safe to call; they are, in the carried DecidingPm.php.

(0) GaugeTasks::advance. Today the "stay at Building after an earlier release's Live" rule (movedBackSince) only fires when a move back to Building/Planning came after that release's Live. A multi-release ticket with the next part already named (new rel) is fine; the failing case is a ticket whose `rel` still names an old Live release while later parts are planned (#2035 and reopened #2033-style tickets). I add one guard in advance(): when `$live` and the ticket is at Building/Implementation and the ticket has an unsent plan or reopen marker after that release's Live (a "PM triage (#2035): Do — reopened:" or a DELIVER plan record newer than the Live), it is held like the moved-back case (rel cleared, EARLIER_LIVE decision once). Implemented as `newerPlanSince()`, pure on records.

(1) Rescue counter: Rescues::line and Rescues::streak exist and the Work-queue page already renders `wq-resc`. The only gap found is that the page shows nothing when the streak API errors; no change needed beyond the ticket guard above, so I leave Rescues and control-console untouched.

(2) Stall fixes: question routing (DecidingPm::questions/routeQuestion), "already done" (alreadyDone) and tools-only landing (land.py, triage.py) are outside the files given in full; land.py and triage.py are not carried, so I cannot change them correctly.

Tests under tools/deciding-pm-tests are the applying session's.

FILES:
app/lib/GaugeTasks.php @ a6f01e18e0cb3aa9

CHANGES:
=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            if ($live && $rel !== '' && in_array($sg, ['building', 'implementation'], true) && ($back = self::movedBackSince($pdo, $r, $rel)) !== '') {
=======
            if ($live && $rel !== '' && in_array($sg, ['building', 'implementation'], true) && ($back = (self::movedBackSince($pdo, $r, $rel) ?: self::newerPlanSince($pdo, $r, $rel))) !== '') {
>>>>>>> NEW
<<<<<<< OLD
    /** #1126 r5: the record a multi-release ticket's part going live leaves on it (advance). */
=======
    /**
     * #2061 r0: a PM delivery plan or a reopen record on ticket $r made after release $rel's newest Live means that release is an earlier
     * part: its Live never pulls the ticket on. Returns the record's words, '' when none. Never throws.
     */
    public static function newerPlanSince(PDO $pdo, array $r, string $rel): string
    {
        try {
            $lv = $pdo->prepare("SELECT MAX(live_at) FROM site_releases WHERE state = 'live' AND zip_name = ?"); $lv->execute([$rel]);
            $live = (string) $lv->fetchColumn(); if ($live === '') return '';
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at > ? AND (body LIKE 'PM delivery (#2035): %' OR body LIKE 'PM triage (#2035): Do — reopened: %') ORDER BY id DESC LIMIT 1");
            $st->execute([(int) $r['id'], $live]);
            $b = (string) $st->fetchColumn();
            return $b !== '' ? 'a later plan or reopen: ' . mb_substr($b, 0, 160) : '';
        } catch (Throwable $x) { return ''; }
    }

    /** #1126 r5: the record a multi-release ticket's part going live leaves on it (advance). */
>>>>>>> NEW

QUESTIONS:
- Release scope (2) needs tools/page-audit/land.py and triage.py, which were not given; send them to change tools-only landing and question routing.
