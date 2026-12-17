<?php
// app/lib/QueueReview.php — One organized queue: review, consolidate, retire (ticket #618, item 10 of research/discussions/
// 2026-12-09-batch-stall-and-scheduler.md; Jason, 2026-12-09: "every one needs to be reviewed, slotted as under review and then
// once a new ticket consolidating like actions gets a new ticket issued in proper priority and the old tickets should be phased
// out"; his ruling the same day: "Retire them, don't delete").
//   Under review: an open ticket paused while the queue is reviewed (review_at, review_why): agents don't pick it, the drain
//     doesn't move it, a dispatch skips it. A state of the queue's set (GaugeTasks::queue 'review', beside item 8's states).
//     Never paused (exempt): a release in flight (a release named, or Implementation or Confirmation), a Resolution waiting
//     for Jason, anything Critical, and the live draft loop (the CEO's instruction on #618, 2026-12-10, "so the agents keep
//     working"): a draft out, a passing draft waiting for the CEO's review, or a plan set with its files.
//   Consolidated into #N: the old ticket leaves the active queue (closed as withdrawn, done_how "Consolidated into #N",
//     merged_into N), its History kept; Undo puts it back open.
//   Retired: when #N is done, its consolidated tickets are retired (retired_at): hidden from every list, never deleted;
//     their rows, History and records stay (R3; item 9 learns from them). Undo (unretire) puts one back open.
// No numbers of its own: what to pause and what replaces what come from the CEO's recorded review on #618 (queue moves).
// The meta-ticket loop's cleanup (#1136; handoffs/pipeline-map-2026-12-11.md §3 S7, §5 order 10: "consolidate the … meta tickets into
//   their roots (QueueReview's consolidate, with Undo)"): consolidateMeta() closes, once, the open tickets about a ticket that the loop
//   made (an Unstick or privacy-check ticket whose subject is itself one; an Unstick ticket whose ticket is closed), each consolidated
//   into its root with why in its History, a copy of the tables first, recorded step by step in control_queue_apply as the reviewed
//   apply is, so its Undo is the same one (undoApply; queue.py undo-review <ticket> meta-1136). A privacy and 0066 check of a real
//   ticket is never closed (decisions/0066; CLAUDE.md R33), nor an Unstick of a real ticket still open (its stall's first step).
declare(strict_types=1);

final class QueueReview
{
    public const BY = 'system · the queue review (#618)';
    public const PREFIX = 'Consolidated into #';
    /** Who the meta tickets' cleanup acts as (#1136): the Project Manager's own cleanup, by code (map order 10: "the PM, with Undo, as #618's review"). */
    public const META_BY = 'system · the meta tickets\' cleanup (#1136)';
    /** True while the review's apply runs (release 2): a ticket it dispatches gets its gate, not an agent step; the Team's backstop picks after, in item 8's order. */
    public static bool $applying = false;
    private static bool $ready = false;

    /** The columns (2026-12-10_queue_review.sql adds them; here too where it hasn't run yet, as QueueTruth::ensure does). */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $have = array_flip(array_map('strtolower', array_column($pdo->query("SHOW COLUMNS FROM control_gauge_tasks")->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        foreach (['review_at' => 'DATETIME NULL', 'review_why' => "VARCHAR(255) NOT NULL DEFAULT ''", 'merged_into' => 'INT UNSIGNED NULL', 'merged_at' => 'DATETIME NULL', 'retired_at' => 'DATETIME NULL'] as $c => $def)
            if (!isset($have[$c])) { try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $def"); } catch (Throwable $x) { error_log('queue review: ' . $x->getMessage()); } }
        self::$ready = true;
    }

    /** Pure: why a row is never paused, from the row alone ('' when it may be): a release in flight, a Resolution waiting for Jason, Critical. */
    public static function exemptRow(array $r): string
    {
        $tk = (string) ($r['ticket'] ?? 'work') ?: 'work'; $sg = (string) ($r['stage'] ?? '');
        if (($r['cleared_at'] ?? null) !== null || ($r['undone_at'] ?? null) !== null) return 'closed';
        // #1136 r5: a Work ticket's release is in flight only once it is built (Implementation or Confirmation). A zip named at Planning or
        // Building is a plan, not a flight: #218 (company-identity.zip), #614 (fmtick.zip) and #1014 (order-partials.zip) were named at
        // Planning, so the proving set's review left them running and their calls went on after 21:40 UTC (moves 9666-9696).
        if ($tk === 'work' ? in_array($sg, ['implementation', 'confirmation'], true) : trim((string) ($r['rel'] ?? '')) !== '') return 'a release in flight';
        if ($tk === 'resolution' && $sg === 'waiting') return 'a Resolution waiting for Jason';
        if ((string) ($r['level'] ?? '') === 'critical') return 'Critical';
        return '';
    }

    /**
     * Why a ticket is never paused ('' when it may be): exemptRow, then the live draft loop read from its records and the batch ledger.
     * A proving set's review ($why starting PROVING) holds the draft loop too (#1136 release 3; Jason, 2026-12-11: "agents work only the
     * proving tickets"): a ticket in the loop is always in one of its steps (a draft out, a draft waiting, a plan set), so #618's loop
     * exemption never ended and #726, #769, #920, #1031 and #1114 were called on through the set. Only the row's exemptions stand.
     */
    public static function exempt(PDO $pdo, array $r, string $why = ''): string
    {
        $w = self::exemptRow($r); if ($w !== '') return $w;
        if (self::isProving($why)) return '';
        $id = (int) $r['id'];
        try {
            $t = class_exists('Database') ? Database::t('ai_batches') : 'ai_batches';
            $st = $pdo->prepare("SELECT COUNT(*) FROM $t WHERE ticket = ? AND status IN ('sending', 'sent')"); $st->execute([$id]);
            if ((int) $st->fetchColumn() > 0) return 'in the draft loop: a draft out';
        } catch (Throwable $x) {}
        try {
            require_once __DIR__ . '/DraftCheck.php';
            $last = function (string $like) use ($pdo, $id): int { $st = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ?"); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
            $pass = $last(DraftCheck::PREFIX . 'pass%'); $chk = $last(DraftCheck::PREFIX . '%'); $rev = $last(DraftCheck::REVIEW . '%');
            if ($pass > 0 && $pass === $chk && $rev < $pass) return 'in the draft loop: waiting for the CEO\'s review';
            if ($last(DraftCheck::PLAN . '%') > 0 && trim((string) ($r['in_scope'] ?? '')) !== '' && DraftCheck::planPaths((string) $r['in_scope'])) return 'in the draft loop: planned with its files';   // its site files, or a tools-only plan's tooling files (#1136)
        } catch (Throwable $x) {}
        return '';
    }

    /**
     * Pure (#2035; the CEO, 2026-12-17 12:56 UTC on Jason's move 16154, recorded as move 16316): what keeps a ticket open against a
     * spot-checked close or merge in apply() ('' when the verdict is carried out). Only a release in flight (it closes through its
     * verify) and a Resolution waiting for Jason; Critical and the draft loop exempt a pause, never an executive-checked close (pm-run
     * 50055751623 left 37 close verdicts open on them). 'closed' when it already is.
     */
    public static function applyKeeps(array $r): string
    {
        $w = self::exemptRow($r);
        return in_array($w, ['closed', 'a release in flight', 'a Resolution waiting for Jason'], true) ? $w : '';
    }

    /** Pure: is this row paused for review now (marked, and not exempt by its row: a ticket that became Critical or got a release runs). */
    public static function paused(array $r): bool
    {
        return ($r['review_at'] ?? null) !== null && self::exemptRow($r) === '' && ($r['merged_into'] ?? null) === null;
    }

    /** The words a proving set's review starts with (Jason, 2026-12-11: agents work only the proving tickets; the CEO's moves on #618). */
    public const PROVING = 'Proving set';
    /** Pure: are these a proving set's review words. */
    public static function isProving(string $why): bool { return str_starts_with(trim($why), self::PROVING); }
    /** A live alarm's ticket (SystemTickets: "The system: an alarm (<key>)"): never born under review. */
    public const ALARM_SOURCE = 'The system: an alarm';
    /** #1126 r9: the source a guard rail's cause ticket is born with (FlowGuard::trip: "The system: a guard rail (guard:t:1200, …"). */
    public const GUARD_SOURCE = 'The system: a guard rail (';

    /**
     * #1126 r9 (Jason, 2026-12-12 ~19:18 UTC, move 10599: "The process chain for escalation should apply to proving set like everything
     * else"): escalation work on a proving ticket is never held by the proving set's review. Pure: whether $r is a guard rail's cause
     * ticket for a ticket of the set ($ids; guard:t:N) or for a kind's pause (guard:k:, which holds the set's calls of that kind too).
     * #1211 (#1200's cause) and #1222 (#237's) were born under the set's review, so no agent could close them and their pauses never lifted.
     */
    public static function escalationRuns(array $r, array $ids): bool
    {
        $src = (string) ($r['source'] ?? ''); if (!str_starts_with($src, self::GUARD_SOURCE)) return false;
        $k = substr($src, strlen(self::GUARD_SOURCE));
        if (str_starts_with($k, 'guard:k:') || str_starts_with($k, 'cause:')) return true;   // #2031: one cause ticket per kind of trip holds proving tickets' pauses too
        return (bool) preg_match('/^guard:t:(\d+)\b/', $k, $m) && in_array((int) $m[1], $ids, true);
    }

    /** #1126 r9: escalationRuns against the set in force and releases/proving-set.json together (what pm-task.yml's gate reads). */
    public static function escalation(PDO $pdo, array $r): bool
    {
        if (!str_starts_with((string) ($r['source'] ?? ''), self::GUARD_SOURCE)) return false;
        try { $ids = array_values(array_unique(array_merge(self::inForce($pdo)[1], self::setIds()))); } catch (Throwable $x) { $ids = self::setIds(); }
        return self::escalationRuns($r, $ids);
    }

    /** #1126 r9: a guard's cause ticket the set's review holds is lifted, said once on it (held, every start; liftSet, the drain). Never throws. */
    public static function liftEscalation(PDO $pdo, array $r): bool
    {
        try {
            $id = (int) ($r['id'] ?? 0);
            if ($id < 1 || ($r['review_at'] ?? null) === null || !self::isProving((string) ($r['review_why'] ?? '')) || !self::escalation($pdo, $r)) return false;
            $st = $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '', offered_at = NULL WHERE id = ? AND review_at IS NOT NULL"); $st->execute([$id]);
            if ($st->rowCount() !== 1) return false;
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back from review: a guard rail\'s cause ticket on a proving ticket is escalation work, never held by the proving set (#1126 r9, move 10599)', self::BY);
            require_once __DIR__ . '/QueueDispatch.php';
            QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Back from review: this is a guard rail\'s cause ticket on a proving ticket, escalation work the proving set never holds (Jason, move 10599; #1126 r9); its calls start now.', 'project-manager');
            return true;
        } catch (Throwable $x) { error_log('escalation lift #' . (int) ($r['id'] ?? 0) . ': ' . $x->getMessage()); return false; }
    }

    /** The proving set's review words while one is in force (an open ticket under review for it, the newest), else ''. */
    public static function provingWhy(PDO $pdo): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT review_why FROM control_gauge_tasks WHERE kind = 'fix' AND review_at IS NOT NULL AND cleared_at IS NULL AND undone_at IS NULL AND merged_into IS NULL AND review_why LIKE ? ORDER BY review_at DESC, id DESC LIMIT 1");
        $st->execute([self::PROVING . '%']); return (string) ($st->fetchColumn() ?: '');
    }

    /**
     * A ticket just made (GaugeTasks::add; #1136 release 2, the CEO on Jason's proving set, 2026-12-11: #1159–#1166 were born after the
     * proving pause and agents worked them): while a proving set is in force it is born under review with the set's words, unless it is a
     * live alarm, exempt by its row (Critical, a release, a Resolution waiting), or the loop's own ticket for a proving ticket (childRuns:
     * its Tier 4 review, privacy check or split goes on; #1136 r6). The set is the reviews' words and releases/proving-set.json together
     * (inForce). '' when it runs, else the words.
     */
    public static function onNew(PDO $pdo, int $id, string $tz = ''): string
    {
        [$why, $ids] = self::inForce($pdo); if ($why === '') return '';
        $r = GaugeTasks::task($pdo, $id); if (!$r || $r['review_at'] !== null) return '';
        if (in_array($id, $ids, true) || str_starts_with((string) ($r['source'] ?? ''), self::ALARM_SOURCE) || self::exemptRow($r) !== '') return '';
        if (self::childRuns($pdo, $r, $ids)) return '';
        if (self::escalationRuns($r, array_values(array_unique(array_merge($ids, self::setIds()))))) return '';   // #1126 r9: escalation work runs
        $pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ? AND review_at IS NULL')->execute([mb_substr($why, 0, 255), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' born under review: ' . $why . ' (' . $r['what'] . ')', self::BY, '', $tz);
        return $why;
    }

    /** Where the proving set is also kept: pm-task.yml's gate reads it (CEO, PR #2255, 2026-12-12: a call runs only for a ticket it lists). */
    public const SET_PATH = 'releases/proving-set.json';
    /** Tests set this to stand in for releases/proving-set.json's tickets (an array of ids). */
    public static $setIds = null;

    /**
     * The tickets releases/proving-set.json lists on main ([] when it lists none, is absent or can't be read: pm-task.yml's gate then
     * lets every call through, and so does the site). Read through DocsRepo (raw, kept 10 minutes; GitHub away: the last copy read).
     * $fresh (#1126 r4): main's copy this moment (DocsRepo::now, never a kept copy), as outsideSet reads it before any refusal: #1200 was
     * refused at 11:48:24 by a copy ten seconds old, and nothing retried it for an hour (move 10378). Read fresh at most once in FRESH_S.
     */
    public const FRESH_S = 20;
    private static $freshAt = 0; private static $fresh = null;
    public static function setIds(bool $fresh = false): array
    {
        if (is_array(self::$setIds)) return array_values(array_map('intval', self::$setIds));
        if (self::switchOpen()) return [];   // #1126 r2: the switch is open: the set is empty now, before DocsRepo's copy of the file catches up
        try {
            require_once __DIR__ . '/DocsRepo.php';
            if (PHP_SAPI === 'cli' && getenv('TV_TEST') && DocsRepo::$fake === null) return [];   // a test never reads the real file (DocsRepo::$fake stands in for GitHub)
            if ($fresh) {   // main's copy now; the kept copy is refreshed with it, so later reads agree
                if (self::$fresh === null || microtime(true) - self::$freshAt > self::FRESH_S) {
                    $now = DocsRepo::now(self::SET_PATH); self::$freshAt = microtime(true); self::$fresh = $now ?? '';
                    DocsRepo::forget(self::SET_PATH);
                }
                $raw = self::$fresh !== '' ? self::$fresh : null;
            } else $raw = DocsRepo::raw(self::SET_PATH);
            $d = $raw !== null ? json_decode($raw, true) : null;
            if (!is_array($d)) return [];
            return array_values(array_unique(array_filter(array_map('intval', (array) ($d['tickets'] ?? [])), fn ($i) => $i > 0)));
        } catch (Throwable $x) { error_log('proving set file: ' . $x->getMessage()); return []; }
    }

    /**
     * '' when a task call may be sent for ticket $id by releases/proving-set.json, else why not (#1136 r6). pm-task.yml's gate skips a
     * call for a ticket the file doesn't list; the site sent them anyway, and each skipped job came back as a failed call with no verdict
     * (#1181: calls 1181-261212002007 and 1181-261212002506, 00:20 and 00:25 UTC), so the site checks the same file before it sends one.
     */
    public static function outsideSet(int $id): string
    {
        $ids = self::setIds(); if (!$ids || in_array($id, $ids, true)) return '';
        $ids = self::setIds(true); if (!$ids || in_array($id, $ids, true)) return '';   // #1126 r4: never refused on a stale copy: main's, read now
        return 'outside the proving set (' . self::SET_PATH . ': #' . implode(', #', $ids) . '): pm-task.yml runs no call for it, so none is sent (#1136 r6). Undo: empty the file\'s list.';
    }

    /**
     * The proving set in force: [its words, its tickets]. Its words are the newest open review's (provingWhy), else made from
     * releases/proving-set.json's list; its tickets are both lists together (the file names #1126 and #1136 too). ['', []] when none.
     */
    public static function inForce(PDO $pdo): array
    {
        $why = self::provingWhy($pdo); $file = self::setIds();
        $ids = array_values(array_unique(array_merge(self::provingIds($why), $file)));
        if ($why === '' && $file) $why = self::PROVING . ' (' . self::SET_PATH . '): agents work only its tickets (#' . implode(', #', $file) . ') until they reach Done on live; this ticket waits. Undo: unreview.';
        return [$why, $why === '' ? [] : $ids];
    }

    /**
     * Pure but for its parent's row: whether ticket $r is the loop's own ticket for a proving ticket (a proving ticket's Tier 4 review,
     * privacy check or split: its parent open, not under review, and one of the set's). #1136 r6: before this, any parent not under
     * review let its child run, and a ticket at Confirmation is never paused (a release in flight), so the PM's stall step opened Unstick
     * tickets #1174-#1186 for #22, #370, #372, #921, #924, #994, #996, #21, #744 and #1117 and 46 calls ran on them (23:46-00:19 UTC).
     */
    public static function childRuns(PDO $pdo, array $r, array $ids): bool
    {
        $p = (int) ($r['parent_id'] ?? 0); if ($p <= 0 || !in_array($p, $ids, true)) return false;
        $pr = GaugeTasks::task($pdo, $p);
        return $pr && $pr['cleared_at'] === null && $pr['undone_at'] === null && ($pr['review_at'] ?? null) === null;
    }

    /**
     * Whether work may start on ticket $r now (TaskCall::start, every call; TeamRunner::draftBatch, every draft): '' when it may, else
     * why not. Under review; or a review asked while the ticket was exempt (pause() keeps its words in review_why with no review_at)
     * whose exemption has ended, which takes effect now: marked under review and refused (#1136 release 2: #41, #81, #82, #193 and
     * #603 were in the draft loop at the proving pause, so pause() left them running, and their calls ran on after it). While a
     * proving set is in force, a ticket the set's own moves left running for its exemption (control_gauge_task_git's "not paused:"
     * since the set's first pause, before pause() kept its words) is the same. #618's exemptions stand while they hold.
     */
    public static function held(PDO $pdo, array $r): string
    {
        self::ensure($pdo);
        $id = (int) ($r['id'] ?? 0); $r = GaugeTasks::task($pdo, $id) ?? $r;
        if (self::liftProving($pdo, $r)) $r = GaugeTasks::task($pdo, $id) ?? $r;
        if (self::liftEscalation($pdo, $r)) $r = GaugeTasks::task($pdo, $id) ?? $r;   // #1126 r9: a guard's cause ticket on a proving ticket runs   // #1136 r11: the file names it now, so the set's review no longer holds it
        $why = (string) ($r['review_why'] ?? '');
        if (self::paused($r)) return $why !== '' ? $why : 'the queue review';
        if (($r['review_at'] ?? null) !== null || ($r['merged_into'] ?? null) !== null || ($r['cleared_at'] ?? null) !== null || ($r['undone_at'] ?? null) !== null) return '';
        // #1136 r11b: a ticket releases/proving-set.json names is never paused again by the set's review. r11 lifted #373, #374 and #379 at
        // 05:05:02 UTC on 2026-12-12; at 05:05:06 deferredByProving re-paused them from the set's moves of 2026-12-11 ("not paused: …")
        if ($why === '' && in_array($id, self::setIds(), true)) return '';
        if ($why === '') $why = self::deferredByProving($pdo, $id);
        if ($why === '') $why = self::outsideProving($pdo, $r);
        if ($why === '' || self::exempt($pdo, $r, $why) !== '') return '';
        $pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ? AND review_at IS NULL')->execute([mb_substr($why, 0, 255), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' under review now its exemption has ended: ' . $why . ' (' . (string) ($r['what'] ?? '') . ')', self::BY);
        return $why;
    }

    /**
     * #1136 r11: a ticket releases/proving-set.json lists is never held by the proving set's own review. #373, #374 and #379 were paused
     * at 20:30 UTC on 2026-12-11 by the review's words ("the 10 proving tickets (#10, … #13)"); Jason added them to the file on 2026-12-12
     * ("Fix p1", PR #2271), but their review_at stayed: the drain never offered them (review_at IS NULL) and every call was refused "under
     * review" (moves 10063, 10064: the session manager's answers at 03:22 started nothing). The review is lifted, said once on the ticket.
     * True when it lifted one. Never throws.
     */
    public static function liftProving(PDO $pdo, array $r): bool
    {
        try {
            $id = (int) ($r['id'] ?? 0);
            if ($id < 1 || ($r['review_at'] ?? null) === null || !self::isProving((string) ($r['review_why'] ?? '')) || !in_array($id, self::setIds(), true)) return false;
            $st = $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ? AND review_at IS NOT NULL"); $st->execute([$id]);
            if ($st->rowCount() !== 1) return false;
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back from review: ' . self::SET_PATH . ' names it, so the proving set\'s review no longer holds it (#1136 r11)', self::BY);
            require_once __DIR__ . '/QueueDispatch.php';
            QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Back from review: ' . self::SET_PATH . ' names #' . $id . ' (a proving ticket), so the proving set\'s review that paused it no longer holds it; its next call starts now (#1136 r11).', 'project-manager');
            return true;
        } catch (Throwable $x) { error_log('proving lift #' . (int) ($r['id'] ?? 0) . ': ' . $x->getMessage()); return false; }
    }

    /** #1136 r11: every ticket the file lists that the set's review still holds is lifted (the drain's first step). The ids lifted. */
    public static function liftSet(PDO $pdo): array
    {
        self::ensure($pdo); $out = [];
        // #1126 r9: the guards' cause tickets the set's review holds are lifted first (escalation work on a proving ticket runs)
        try { foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND source LIKE 'The system: a guard rail (%' AND review_at IS NOT NULL AND cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $r)
            if (self::liftEscalation($pdo, $r)) $out[] = (int) $r['id']; } catch (Throwable $x) { error_log('escalation lift: ' . $x->getMessage()); }
        $ids = self::setIds(); if (!$ids) return $out;
        $in = implode(',', array_map('intval', $ids));
        foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE id IN ($in) AND review_at IS NOT NULL AND cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $r)
            if (self::liftProving($pdo, $r)) $out[] = (int) $r['id'];
        return $out;
    }

    /** Pure: the ticket numbers a proving set's words name ("… the 10 proving tickets (#10, #47, …)"). */
    public static function provingIds(string $why): array
    {
        if (!self::isProving($why) || !preg_match('/\(([#\d,\s]+)\)/', $why, $m)) return [];
        preg_match_all('/#(\d+)/', $m[1], $n); return array_map('intval', $n[1]);
    }

    /**
     * The proving set's words for open ticket $r when a set is in force and $r is outside it, else '' (#1136 r5: #1014 was never
     * named by the set's review moves, so nothing held it and its scope, mockup and answer calls ran at 22:11-22:16 UTC). Outside
     * means: not one of the set's tickets, not a live alarm's, and not the loop's own ticket for one that runs (its parent open and not
     * under review), as onNew decides for a ticket born during the set.
     */
    public static function outsideProving(PDO $pdo, array $r): string
    {
        [$why, $ids] = self::inForce($pdo);
        if (!$ids || in_array((int) ($r['id'] ?? 0), $ids, true)) return '';
        if (str_starts_with((string) ($r['source'] ?? ''), self::ALARM_SOURCE)) return '';
        if (self::childRuns($pdo, $r, $ids)) return '';   // #1136 r6: only a proving ticket's own child runs, never any running parent's
        if (self::escalationRuns($r, array_values(array_unique(array_merge($ids, self::setIds()))))) return '';   // #1126 r9: escalation work runs
        // a ticket the set's moves already decided stands as they left it: one they found under review and someone resumed, or one
        // brought back from review or its waiting review withdrawn since the set began (resume(): a person's or a session's call)
        $id = (int) ($r['id'] ?? 0);
        try {
            $since = (string) $pdo->query("SELECT MIN(review_at) FROM control_gauge_tasks WHERE review_at IS NOT NULL AND review_why = " . $pdo->quote(mb_substr($why, 0, 255)))->fetchColumn();
            if ($since !== '') {
                $st = $pdo->prepare("SELECT COUNT(*) FROM control_gauge_task_git WHERE task_id = ? AND at >= ? - INTERVAL 1 HOUR AND result LIKE '%not paused: already under review%'");
                $st->execute([$id, $since]); if ((int) $st->fetchColumn() > 0) return '';
            }
        } catch (Throwable $x) {}   // no moves table (a bench): nothing decided by moves
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_log WHERE what LIKE ? OR what LIKE ?");
            $st->execute(['Task #' . $id . ' back from review%', 'Task #' . $id . ': its waiting review withdrawn%']); if ((int) $st->fetchColumn() > 0) return '';
        } catch (Throwable $x) {}
        return $why;
    }

    /** The proving set's words when a review move of the set's left ticket $id running for its exemption ("not paused: …"), else ''. */
    public static function deferredByProving(PDO $pdo, int $id): string
    {
        $why = self::provingWhy($pdo); if ($why === '') return '';
        try {
            $since = (string) $pdo->query("SELECT MIN(review_at) FROM control_gauge_tasks WHERE review_at IS NOT NULL AND review_why = " . $pdo->quote(mb_substr($why, 0, 255)))->fetchColumn();
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_gauge_task_git WHERE task_id = ? AND at >= ? - INTERVAL 1 HOUR AND result LIKE '%not paused: %' AND result NOT LIKE '%not paused: closed%' AND result NOT LIKE '%not paused: no such ticket%' AND result NOT LIKE '%not paused: already under review%'");
            $st->execute([$id, $since]); return (int) $st->fetchColumn() > 0 ? $why : '';
        } catch (Throwable $x) { return ''; }   // no moves table (a bench): nothing deferred
    }

    /** Mark open tickets Under review; exempt ones are left running and named. ['paused' => [ids], 'exempt' => [id => why], 'skipped' => [id => why]]. */
    public static function pause(PDO $pdo, array $ids, string $why, string $who, string $tz = ''): array
    {
        self::ensure($pdo); $why = trim($why);
        if ($why === '') throw new RuntimeException('Say why it is under review (e.g. "the queue review, #618").');
        $out = ['paused' => [], 'exempt' => [], 'skipped' => []];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $r = GaugeTasks::task($pdo, $id);
            if (!$r) { $out['skipped'][$id] = 'no such ticket'; continue; }
            if ($r['review_at'] !== null) { $out['skipped'][$id] = 'already under review'; continue; }
            $x = self::exempt($pdo, $r, $why);
            if ($x !== '') {   // left running while its exemption holds; its words kept, so the review takes effect when it ends (held(), #1136 release 2)
                if ($x !== 'closed') $pdo->prepare("UPDATE control_gauge_tasks SET review_why = ? WHERE id = ? AND review_at IS NULL AND review_why = ''")->execute([mb_substr($why, 0, 255), $id]);
                $out['exempt'][$id] = $x; continue;
            }
            $pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ? AND review_at IS NULL')->execute([mb_substr($why, 0, 255), $id]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' under review: ' . $why . ' (' . $r['what'] . ')', $who, '', $tz);
            $out['paused'][] = $id;
        }
        return $out;
    }

    /** Undo of pause: back to work where it stood. */
    public static function resume(PDO $pdo, int $id, string $who, string $why = '', string $tz = ''): string
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
        if ($r['review_at'] === null && (string) ($r['review_why'] ?? '') !== '') {   // a review waiting on its exemption (pause(), held()): withdrawn
            $pdo->prepare("UPDATE control_gauge_tasks SET review_why = '' WHERE id = ? AND review_at IS NULL")->execute([$id]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': its waiting review withdrawn' . (trim($why) !== '' ? ': ' . trim($why) : '') . ' (' . $r['what'] . ')', $who, '', $tz);
            return 'Its waiting review withdrawn.';
        }
        if ($r['review_at'] === null) return 'not under review';
        $pdo->prepare('UPDATE control_gauge_tasks SET review_at = NULL, review_why = \'\' WHERE id = ?')->execute([$id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back from review' . (trim($why) !== '' ? ': ' . trim($why) : '') . ' (' . $r['what'] . ')', $who, '', $tz);
        return 'Back from review.';
    }

    /** The old ticket leaves the active queue: "Consolidated into #N" (closed, its History kept). */
    public static function consolidate(PDO $pdo, int $old, int $new, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        $o = GaugeTasks::task($pdo, $old); $n = GaugeTasks::task($pdo, $new);
        if (!$o) throw new RuntimeException('No ticket #' . $old . '.');
        if (!$n || $n['undone_at'] !== null) throw new RuntimeException('Ticket #' . $new . ' isn\'t an open or done ticket to consolidate into.');
        if ($n['merged_into'] !== null) throw new RuntimeException('Ticket #' . $new . ' is itself consolidated into #' . (int) $n['merged_into'] . ': name that one.');
        if ($o['merged_into'] !== null) return 'already consolidated into #' . (int) $o['merged_into'];
        if ($o['cleared_at'] !== null && $o['undone_at'] === null) {   // #2067 r2e-b: closed before it was replaced (#2061, closed by r2d's Live): it stays
            // as it is, linked to its replacement, so its rescues count on the new ticket and the count is never reset by a replacement (Rescues::replacedBy)
            if (self::linkedTo($pdo, $old) === $new) return 'closed already: linked to #' . $new . ' (its rescues count there).';
            ControlLog::add($pdo, 'control', '', 'Task #' . $new . ' replaces #' . $old . ', closed before it was replaced: it stays as it was; its rescues count on #' . $new . ' (' . $o['what'] . ')', $who, '', $tz);
            return 'closed already: linked to #' . $new . ' (its rescues count there).';
        }
        if ($o['cleared_at'] !== null || $o['undone_at'] !== null) throw new RuntimeException('Ticket #' . $old . ' is already done or withdrawn.');
        if (self::exemptRow($o) === 'a release in flight') throw new RuntimeException('Ticket #' . $old . ' has a release in flight: it finishes first.');
        $how = self::PREFIX . $new;
        $pdo->prepare("UPDATE control_gauge_tasks SET merged_into = ?, merged_at = UTC_TIMESTAMP(), undone_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND undone_at IS NULL AND cleared_at IS NULL")
            ->execute([$new, $how, $old]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $old . ' consolidated into #' . $new . ': ' . $n['what'] . ' (' . $o['what'] . ')', $who, '', $tz);
        ControlLog::add($pdo, 'control', '', 'Task #' . $new . ' replaces #' . $old . ' (' . $o['what'] . ')', $who, '', $tz);
        return $how . '.';
    }

    /** #2067 r2e-b: the ticket a closed ticket was linked to by a replacement ("Task #N replaces #old, closed before it was replaced"), else 0. */
    public static function linkedTo(PDO $pdo, int $old): int
    {
        try { $st = $pdo->prepare("SELECT what FROM control_log WHERE kind = 'control' AND what LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute(['Task #% replaces #' . $old . ', closed before it was replaced%']);
            return preg_match('/^Task #(\d+) replaces #/', (string) $st->fetchColumn(), $m) ? (int) $m[1] : 0; } catch (Throwable $x) { return 0; }
    }

    /** Undo of consolidate (before it's retired): back open where it stood. */
    public static function unconsolidate(PDO $pdo, int $old, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $o = GaugeTasks::task($pdo, $old); if (!$o) throw new RuntimeException('No ticket #' . $old . '.');
        if ($o['merged_into'] === null) return 'not consolidated';
        if ($o['retired_at'] !== null) throw new RuntimeException('Ticket #' . $old . ' is retired: unretire it first.');
        $pdo->prepare("UPDATE control_gauge_tasks SET merged_into = NULL, merged_at = NULL, undone_at = NULL, done_how = '' WHERE id = ?")->execute([$old]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $old . ' no longer consolidated into #' . (int) $o['merged_into'] . ' (' . $o['what'] . ')', $who, '', $tz);
        return 'Back open.';
    }

    /** The event: a consolidating ticket is done, so its old tickets retire (hidden, kept). Returns how many. Never throws. */
    public static function retireDone(PDO $pdo, int $only = 0): int
    {
        try {
            self::ensure($pdo);
            $st = $pdo->prepare('SELECT o.id, o.merged_into, o.what FROM control_gauge_tasks o JOIN control_gauge_tasks n ON n.id = o.merged_into
                WHERE o.retired_at IS NULL AND o.merged_into IS NOT NULL AND n.cleared_at IS NOT NULL' . ($only > 0 ? ' AND n.id = ?' : ''));
            $st->execute($only > 0 ? [$only] : []); $n = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $u = $pdo->prepare('UPDATE control_gauge_tasks SET retired_at = UTC_TIMESTAMP() WHERE id = ? AND retired_at IS NULL'); $u->execute([(int) $r['id']]);
                if ($u->rowCount()) { $n++; ControlLog::add($pdo, 'control', '', 'Task #' . $r['id'] . ' retired: #' . $r['merged_into'] . ', which replaced it, is done. Kept as History (' . $r['what'] . ')', self::BY, '', ''); }
            }
            return $n;
        } catch (Throwable $x) { error_log('queue review retire: ' . $x->getMessage()); return 0; }
    }

    /** Undo of retire: back in the active queue, open where it stood (also no longer consolidated: retired again otherwise, as its new ticket is done). */
    public static function unretire(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
        if ($r['retired_at'] === null) return 'not retired';
        $pdo->prepare("UPDATE control_gauge_tasks SET retired_at = NULL, merged_into = NULL, merged_at = NULL, undone_at = NULL, done_how = '' WHERE id = ?")->execute([$id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' unretired: back open, no longer consolidated into #' . (int) $r['merged_into'] . ' (' . $r['what'] . ')', $who, '', $tz);
        return 'Back open.';
    }

    // ---- release 2: the duplicate check, a new ticket with the tickets it replaces, and the reviewed apply ------------------

    /** Pure: a title folded for the duplicate check (case, punctuation and spacing ignored; nothing else is guessed). */
    public static function norm(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}#]+/u', ' ', mb_strtolower($t))));
    }

    /**
     * The duplicate check (item 10 (5), R3/R20): open tickets whose title is the same as this one, folded (norm). Only the same
     * title counts: how similar a different title may be before it is a duplicate is a Thresholds setting not yet set (suggested
     * for Tier 4 on #618), so no number is guessed here. [[id, what]], oldest first.
     */
    public static function duplicates(PDO $pdo, string $what, int $not = 0): array
    {
        $k = self::norm($what); if ($k === '') return [];
        self::ensure($pdo); $out = [];
        $st = $pdo->prepare("SELECT id, what FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND merged_into IS NULL AND retired_at IS NULL AND id <> ? ORDER BY id");
        $st->execute([$not]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (self::norm((string) $r['what']) === $k) $out[] = [(int) $r['id'], (string) $r['what']];
        return $out;
    }

    /** A new ticket issued with the tickets it replaces (a `new` move's "replaces"): each old one consolidated into it; one that can't be (a release in flight, the draft loop, a Resolution waiting) is kept, with why. Lines. */
    public static function replaceInto(PDO $pdo, int $new, array $old, string $who): array
    {
        $out = [];
        foreach (array_unique(array_map('intval', $old)) as $o) {
            if ($o <= 0 || $o === $new) continue;
            $r = GaugeTasks::task($pdo, $o);
            if (!$r) { $out[] = '#' . $o . ' not found'; continue; }
            $x = self::exempt($pdo, $r);
            if ($x !== '' && $x !== 'closed') { $out[] = '#' . $o . ' kept (' . $x . ')'; continue; }
            try { $out[] = '#' . $o . ' ' . self::consolidate($pdo, $o, $new, $who); } catch (Throwable $e) { $out[] = '#' . $o . ' kept (' . $e->getMessage() . ')'; }
        }
        return $out;
    }

    /** The apply's own record: one row per step, its row before (for Undo), safe twice by (plan, step). */
    public static function ensureApply(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_queue_apply (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, plan VARCHAR(40) NOT NULL, step VARCHAR(40) NOT NULL,
            task_id INT UNSIGNED NULL, act VARCHAR(16) NOT NULL DEFAULT '', before_row MEDIUMTEXT NULL, result VARCHAR(400) NOT NULL DEFAULT '', at DATETIME NOT NULL,
            undone_at DATETIME NULL, UNIQUE KEY plan_step (plan, step), KEY plan_task (plan, task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** The columns the apply changes on a ticket (what Undo puts back). */
    private const COLS = ['undone_at', 'cleared_at', 'done_how', 'merged_into', 'merged_at', 'retired_at', 'review_at', 'review_why', 'session', 'session_at'];

    /** Pure: the plan's problems ([] when it may run): its key, ticket, review move, and every id named once. */
    public static function planProblems(array $p): array
    {
        $bad = [];
        if (!preg_match('/^[a-z0-9-]{3,40}$/', (string) ($p['key'] ?? ''))) $bad[] = 'no key';
        if ((int) ($p['ticket'] ?? 0) <= 0) $bad[] = 'no ticket';
        if ((int) ($p['review_move'] ?? 0) <= 0) $bad[] = 'no recorded review (its queue move)';
        $seen = [];
        $see = function ($id, $where) use (&$seen, &$bad) { $id = (int) $id; if ($id <= 0) { $bad[] = 'a bad id in ' . $where; return; } if (isset($seen[$id])) $bad[] = '#' . $id . ' named twice (' . $seen[$id] . ', ' . $where . ')'; else $seen[$id] = $where; };
        foreach ((array) ($p['groups'] ?? []) as $i => $g) {
            if ((int) ($g['anchor'] ?? 0) > 0) $see($g['anchor'], 'group ' . $i . ' anchor');
            elseif (trim((string) ($g['title'] ?? '')) === '' || trim((string) ($g['goal'] ?? '')) === '' || trim((string) ($g['done_when'] ?? '')) === '') $bad[] = 'group ' . $i . ' has no title, goal or Done when';
            foreach ((array) ($g['replaces'] ?? []) as $o) if ((int) $o !== (int) ($g['anchor'] ?? 0)) $see($o, 'group ' . $i);   // the anchor may be named in its own group
        }
        foreach ((array) ($p['done'] ?? []) as $d) { $see($d['id'] ?? 0, 'done'); if (!preg_match('/release #\d+/i', (string) ($d['evidence'] ?? ''))) $bad[] = '#' . (int) ($d['id'] ?? 0) . ' done without its cited release'; }
        foreach ((array) ($p['retire'] ?? []) as $d) { $see($d['id'] ?? 0, 'retire'); if (trim((string) ($d['why'] ?? '')) === '') $bad[] = '#' . (int) ($d['id'] ?? 0) . ' retired without why'; }
        foreach ((array) ($p['keep'] ?? []) as $k) $see($k, 'keep');
        // #2035: the deciding PM's triage verdicts, one note per ticket (a ticket may also be in a group, done, retired or kept)
        $noted = [];
        foreach ((array) ($p['notes'] ?? []) as $nt) { $id = (int) ($nt['id'] ?? 0); if ($id <= 0 || trim((string) ($nt['note'] ?? '')) === '') { $bad[] = 'a note without its ticket or words'; continue; }
            if (isset($noted[$id])) $bad[] = '#' . $id . ' noted twice'; $noted[$id] = true; }
        return $bad;
    }

    /**
     * The reviewed apply (#618 release 2; the CEO's review, queue move 1764). Safe twice: each step is recorded once by (plan,
     * step) and skipped when run again, so an apply cut short by the host's time limit finishes on its next run. In order:
     * a copy of the tables first (decisions/0162, Restore on Database updates); Under review for the plan's open tickets only
     * while it runs; each group's ticket issued (or its in-flight anchor kept, its plan and drafts untouched) and the old ones
     * Consolidated into it; done with its cited release; retired as History (never deleted); kept as they are; on every ticket
     * it closes, open proposals and asks closed with their reason and its claim cleared; on kept ones, repeated asks and
     * proposals and stale claims cleared; the review lifted; the group tickets restocked (their lane, then their gate: Planning
     * until complete, Building only when ready), the Team's backstop picking them in item 8's order. Never deletes a row.
     * Returns ['counts' => [...], 'lines' => [...], 'done' => bool].
     */
    public static function apply(PDO $pdo, array $p, string $who): array
    {
        $bad = self::planProblems($p); if ($bad) throw new RuntimeException('The plan is refused: ' . implode('; ', array_slice($bad, 0, 5)) . '.');
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/QueueTruth.php';
        $key = (string) $p['key']; $tk = (int) $p['ticket']; $why = 'the queue review\'s apply (#' . $tk . ')';
        $c = ['new' => 0, 'anchored' => 0, 'consolidated' => 0, 'done' => 0, 'retired' => 0, 'kept' => 0, 'held' => 0, 'cleared' => 0, 'restocked' => 0];
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        $snap = function (array $r) use ($why): array { $b = array_intersect_key($r, array_flip(self::COLS)); if ((string) ($r['review_why'] ?? '') === mb_substr($why, 0, 255)) { $b['review_at'] = null; $b['review_why'] = ''; } return $b; };   // as it stood before the apply's own pause
        @set_time_limit(300); @ignore_user_abort(true);
        // a copy first (0162): it never runs without it
        if (!$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id; UPDATE team_runs SET id = id; UPDATE control_ticket_sessions SET id = id;', 'the queue review');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? '') . ': ' . implode(', ', (array) ($cp['tables'] ?? [])));
            ControlLog::add($pdo, 'control', '', 'Task #' . $tk . ': the queue review\'s apply (' . $key . ') starts; the tables are copied first (' . (string) ($cp['id'] ?? '') . ', Restore on Database updates)', $who);
        }
        // Under review only while it runs: the plan's open tickets that aren't exempt
        $ids = [];
        foreach ((array) $p['groups'] as $g) { if ((int) ($g['anchor'] ?? 0) > 0) $ids[] = (int) $g['anchor']; foreach ((array) $g['replaces'] as $o) $ids[] = (int) $o; }
        foreach (['done', 'retire'] as $k) foreach ((array) ($p[$k] ?? []) as $d) $ids[] = (int) $d['id'];
        foreach ((array) ($p['keep'] ?? []) as $k) $ids[] = (int) $k;
        $paused = [];
        foreach (array_unique($ids) as $id) { $r = GaugeTasks::task($pdo, $id); if (!$r || $r['review_at'] !== null || self::exempt($pdo, $r) !== '') continue;
            $st = $pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ? AND review_at IS NULL'); $st->execute([mb_substr($why, 0, 255), $id]); if ($st->rowCount()) $paused[] = $id; }
        if ($paused) ControlLog::add($pdo, 'control', '', 'Task #' . $tk . ': ' . count($paused) . ' open tickets under review while the apply runs', $who);
        self::$applying = true;
        $closed = [];   // id => reason, for the clearing
        $issued = [];   // the group tickets, for the restock
        try {
            foreach ((array) $p['groups'] as $i => $g) {
                $anchor = (int) ($g['anchor'] ?? 0); $step = 'group:' . $i; $h = $have($step);
                if ($h) $nid = (int) $h['task_id'];
                elseif ($anchor > 0) { $nid = $anchor; $rec($step, $nid, 'anchor', null, 'kept #' . $nid . ' as the group\'s ticket (in flight: its plan, drafts and review stay)'); $c['anchored']++;
                    ControlLog::add($pdo, 'control', '', 'Task #' . $nid . ' is the group\'s ticket in the queue review (#' . $tk . '): the tickets like it are consolidated into it; its plan, drafts and review stay', $who); }
                else {
                    $lead = GaugeTasks::task($pdo, (int) ($g['lead'] ?? 0)) ?? GaugeTasks::task($pdo, (int) (((array) $g['replaces'])[0] ?? 0));
                    $gauge = $lead ? (string) $lead['gauge'] : 'area:queue';
                    $words = 'The queue review (#' . $tk . ', the CEO\'s review, queue move ' . (int) $p['review_move'] . '): replaces #' . implode(', #', array_map('intval', (array) $g['replaces'])) . '.';
                    $nid = GaugeTasks::add($pdo, $gauge, (string) $g['title'], $words, 'research/ai-results/618-queue-review/apply.json', $who, 0);
                    $ed = ['goal' => (string) $g['goal'], 'done_when' => (string) $g['done_when']]; if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['due'] ?? ''))) $ed['due_on'] = (string) $g['due'];
                    GaugeTasks::edit($pdo, $nid, $ed, $who);
                    if (QueueTruth::parse((string) ($g['level'] ?? '')) !== '') QueueTruth::set($pdo, $nid, QueueTruth::parse((string) $g['level']), $who, (string) ($g['level_why'] ?? ''));
                    if ((int) ($g['tier'] ?? 0) >= 1 && (int) $g['tier'] <= 5) $pdo->prepare('UPDATE control_gauge_tasks SET tier = ? WHERE id = ?')->execute([(int) $g['tier'], $nid]);
                    $lane = (string) ($g['lane'] ?? ''); require_once __DIR__ . '/TeamRoster.php'; $lane = TeamRoster::RETIRED_LANES[$lane] ?? $lane;
                    if (in_array($lane, TeamRoster::LANES, true)) QueueDispatch::setLane($pdo, $nid, $lane, $who);
                    if (trim((string) ($g['brief'] ?? '')) !== '') QueueDispatch::record($pdo, $nid, $who, 'decision', 'The queue review\'s brief (#' . $tk . '): ' . mb_substr(trim((string) $g['brief']), 0, 3000), 'CEO');
                    $rec($step, $nid, 'new', null, 'issued #' . $nid); $c['new']++;
                }
                $issued[] = $nid;
                foreach ((array) $g['replaces'] as $o) { $o = (int) $o; if ($o === $nid) continue; $s2 = 'merge:' . $o; if ($have($s2)) continue;
                    $r = GaugeTasks::task($pdo, $o); if (!$r) { $rec($s2, $o, 'none', null, 'no such ticket'); continue; }
                    $x = self::applyKeeps($r);   // #2035: a spot-checked merge carries out on a Critical or draft-loop ticket
                    if ($x !== '' && $x !== 'closed') { $rec($s2, $o, 'kept', null, 'kept: ' . $x); $c['kept']++; continue; }
                    if ($x === 'closed') { $rec($s2, $o, 'none', null, 'already closed'); continue; }
                    $before = $snap($r);
                    try { self::consolidate($pdo, $o, $nid, $who); } catch (Throwable $e) { $rec($s2, $o, 'kept', null, 'kept: ' . $e->getMessage()); $c['kept']++; continue; }
                    $rec($s2, $o, 'merge', $before, 'consolidated into #' . $nid); $c['consolidated']++; $closed[$o] = 'consolidated into #' . $nid . ' by the queue review (#' . $tk . ')'; }
            }
            foreach ((array) ($p['done'] ?? []) as $d) { $o = (int) $d['id']; $s2 = 'done:' . $o; if ($have($s2)) continue;
                $r = GaugeTasks::task($pdo, $o); if (!$r) { $rec($s2, $o, 'none', null, 'no such ticket'); continue; }
                $x = self::exempt($pdo, $r); if ($x === 'closed') { $rec($s2, $o, 'none', null, 'already closed'); continue; }
                if ($x !== '') { $rec($s2, $o, 'kept', null, 'kept: ' . $x); $c['kept']++; continue; }
                $how = mb_substr('Done: ' . trim((string) $d['evidence']) . ' (the queue review, #' . $tk . ')', 0, 255);
                $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL")->execute([$how, $o]);
                ControlLog::add($pdo, 'control', '', 'Task #' . $o . ' done: ' . trim((string) $d['evidence']) . ' (the queue review, #' . $tk . ') (' . $r['what'] . ')', $who);
                $rec($s2, $o, 'done', $snap($r), $how); $c['done']++; $closed[$o] = 'done (' . trim((string) $d['evidence']) . '), by the queue review (#' . $tk . ')'; }
            foreach ((array) ($p['retire'] ?? []) as $d) { $o = (int) $d['id']; $s2 = 'retire:' . $o; if ($have($s2)) continue;
                $r = GaugeTasks::task($pdo, $o); if (!$r) { $rec($s2, $o, 'none', null, 'no such ticket'); continue; }
                $x = self::applyKeeps($r);   // #2035: a spot-checked close carries out on a Critical or draft-loop ticket if ($x === 'closed') { $rec($s2, $o, 'none', null, 'already closed'); continue; }
                if ($x !== '') { $rec($s2, $o, 'kept', null, 'kept: ' . $x); $c['kept']++; continue; }
                $how = mb_substr('Retired: ' . trim((string) $d['why']), 0, 255);
                $pdo->prepare("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), retired_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL")->execute([$how, $o]);
                ControlLog::add($pdo, 'control', '', 'Task #' . $o . ' retired, kept as History: ' . trim((string) $d['why']) . ' (the queue review, #' . $tk . ') (' . $r['what'] . ')', $who);
                $rec($s2, $o, 'retire', $snap($r), $how); $c['retired']++; $closed[$o] = 'retired by the queue review (#' . $tk . '): ' . trim((string) $d['why']); }
            foreach ((array) ($p['keep'] ?? []) as $o) { $o = (int) $o; $s2 = 'keep:' . $o; if ($have($s2)) continue; $rec($s2, $o, 'keep', null, 'kept as it is'); $c['kept']++; }
            // #2035: each ticket's triage verdict, the deciding PM's decision record on it (quiet: no event starts from it); History, so Undo leaves it
            if (!empty($p['notes'])) { require_once __DIR__ . '/DecidingPm.php';
                foreach ((array) $p['notes'] as $nt) { $o = (int) $nt['id']; $s2 = 'note:' . $o; if ($have($s2)) continue;
                    $rid = DecidingPm::note($pdo, $o, $who, (string) $nt['note']); $rec($s2, $o, $rid ? 'note' : 'none', null, $rid ? 'noted (record ' . $rid . ')' : 'no such ticket'); if ($rid) $c['noted'] = ($c['noted'] ?? 0) + 1; } }
            // the inboxes cleared: on each ticket closed, its open proposals and asks answered with the reason
            foreach ($closed as $o => $reason) $c['cleared'] += self::clearClosed($pdo, $key, $o, $reason, $who, $rec, $have);
            // on what stays open: repeated asks and proposals, and stale claims
            $open = array_diff(array_unique(array_merge($issued, array_map('intval', (array) ($p['keep'] ?? [])))), array_keys($closed));
            foreach ($open as $o) $c['cleared'] += self::clearRepeats($pdo, $key, (int) $o, $who, $rec, $have);
        } finally {
            self::$applying = false;
            // the review lifted: back to work where they stood
            if ($paused) { $in = implode(',', array_map('intval', $paused)); $pdo->exec("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id IN ($in) AND review_why = " . $pdo->quote(mb_substr($why, 0, 255)));
                ControlLog::add($pdo, 'control', '', 'Task #' . $tk . ': the review lifted on the tickets still open (the apply has run)', $who); }
        }
        // restocked: each group ticket's lane, then its gate (Planning until complete; Building only when ready), in item 8's order
        require_once __DIR__ . '/TeamRunner.php';
        $q = array_values(array_filter(GaugeTasks::queue($pdo), fn ($t) => in_array((int) $t['id'], $issued, true)));
        foreach (TeamRunner::order($q, $pdo) as $t) { $s2 = 'restock:' . (int) $t['id']; if ($have($s2)) continue;
            try { TeamRunner::setLanes($pdo, (int) $t['id']); self::$applying = true; $d = QueueDispatch::dispatch($pdo, (int) $t['id'], $who); }
            catch (Throwable $e) { $d = ['message' => 'not restocked: ' . $e->getMessage()]; } finally { self::$applying = false; }
            $rec($s2, (int) $t['id'], 'restock', null, (string) ($d['message'] ?? '') ?: (string) ($d['state'] ?? '')); $c['restocked']++; }
        $tot = self::tally($pdo, $key);
        if (!$have('end')) { $rec('end', null, 'end', null, json_encode($tot));
            ControlLog::add($pdo, 'control', '', 'Task #' . $tk . ': the queue review\'s apply (' . $key . ') ran: ' . self::words($tot) . '. Undo puts each ticket back', $who); }
        return ['counts' => $tot, 'run' => $c, 'done' => true];
    }

    /** Pure: the counts in words. */
    public static function words(array $t): string
    {
        $w = []; foreach (['new' => 'new tickets', 'anchored' => 'in-flight tickets kept as their group\'s', 'consolidated' => 'consolidated', 'done' => 'done', 'retired' => 'retired', 'kept' => 'kept', 'cleared' => 'proposals, asks and claims cleared', 'restocked' => 'restocked'] as $k => $l) $w[] = (int) ($t[$k] ?? 0) . ' ' . $l;
        if ((int) ($t['noted'] ?? 0) > 0) $w[] = (int) $t['noted'] . ' triage verdicts recorded';   // #2035
        return implode(', ', $w);
    }

    /** What the apply did, from its own record (the live read's check against the review). */
    public static function tally(PDO $pdo, string $key): array
    {
        self::ensureApply($pdo); $t = ['new' => 0, 'anchored' => 0, 'consolidated' => 0, 'done' => 0, 'retired' => 0, 'kept' => 0, 'cleared' => 0, 'restocked' => 0, 'noted' => 0, 'undone' => 0];
        $map = ['new' => 'new', 'anchor' => 'anchored', 'merge' => 'consolidated', 'done' => 'done', 'retire' => 'retired', 'keep' => 'kept', 'kept' => 'kept', 'clear' => 'cleared', 'restock' => 'restocked', 'note' => 'noted'];
        $st = $pdo->prepare('SELECT act, undone_at IS NOT NULL AS u, COUNT(*) n FROM control_queue_apply WHERE plan = ? GROUP BY act, u'); $st->execute([$key]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { if ((int) $r['u']) { $t['undone'] += (int) $r['n']; continue; } if (isset($map[$r['act']])) $t[$map[$r['act']]] += (int) $r['n']; }
        return $t;
    }

    /** A closed ticket's open proposals settled and open asks answered, with the reason; its claim cleared. How many. */
    private static function clearClosed(PDO $pdo, string $key, int $id, string $reason, string $who, callable $rec, callable $have): int
    {
        $n = 0;
        try { $st = $pdo->prepare("SELECT id FROM team_runs WHERE task_id = ? AND state = 'proposed' AND settled_at IS NULL AND undone_at IS NULL"); $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $rid) { if ($have('run:' . $rid)) continue;
                $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ? AND settled_at IS NULL')->execute([mb_substr(self::BY, 0, 80), (int) $rid]);
                $rec('run:' . $rid, $id, 'clear', ['team_run' => (int) $rid], 'proposal closed: ' . $reason); $n++; } } catch (Throwable $x) {}
        try { $st = $pdo->prepare("SELECT id FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL"); $st->execute([$id]); $qs = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            if ($qs && !$have('asks:' . $id)) { QueueDispatch::record($pdo, $id, self::BY, 'answer', 'Closed: ' . $reason . '. Its open asks are answered by that.');
                $rec('asks:' . $id, $id, 'clear', ['questions' => $qs], count($qs) . ' asks answered: ' . $reason); $n += count($qs); } } catch (Throwable $x) {}
        return $n;
    }

    /** On a ticket that stays open: the older of repeated asks and proposals (the same words, the same step) closed, and a stale claim (silent past QueueDispatch::SILENT_MINUTES) given back. How many. */
    private static function clearRepeats(PDO $pdo, string $key, int $id, string $who, callable $rec, callable $have): int
    {
        $n = 0;
        try { $st = $pdo->prepare("SELECT id, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL ORDER BY id DESC"); $st->execute([$id]); $seen = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) { $k = self::norm((string) $q['body']); if (!isset($seen[$k])) { $seen[$k] = (int) $q['id']; continue; } if ($have('ask:' . $q['id'])) continue;
                $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE id = ? AND answered_at IS NULL')->execute([(int) $q['id']]);
                $rec('ask:' . $q['id'], $id, 'clear', ['questions' => [(int) $q['id']]], 'a repeated ask closed: the same as ask ' . $seen[$k] . ', still open'); $n++; } } catch (Throwable $x) {}
        try { $st = $pdo->prepare("SELECT id, step, proposal FROM team_runs WHERE task_id = ? AND state = 'proposed' AND settled_at IS NULL AND undone_at IS NULL ORDER BY id DESC"); $st->execute([$id]); $seen = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $k = $r['step'] . '|' . self::norm((string) $r['proposal']); if (!isset($seen[$k])) { $seen[$k] = (int) $r['id']; continue; } if ($have('run:' . $r['id'])) continue;
                $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ? AND settled_at IS NULL')->execute([mb_substr(self::BY, 0, 80), (int) $r['id']]);
                $rec('run:' . $r['id'], $id, 'clear', ['team_run' => (int) $r['id']], 'a repeated proposal closed: the same as ' . $seen[$k] . ', still open'); $n++; } } catch (Throwable $x) {}
        $r = GaugeTasks::task($pdo, $id);
        if ($r && trim((string) ($r['session'] ?? '')) !== '' && !$have('claim:' . $id)) {
            $at = strtotime((string) ($r['session_at'] ?? '') . ' UTC');
            if (!$at || $at < time() - QueueDispatch::SILENT_MINUTES * 60) {
                $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ?")->execute([$id]);
                QueueDispatch::record($pdo, $id, self::BY, 'end', 'A stale claim cleared by the queue review: ' . $r['session'] . ' was silent past ' . QueueDispatch::SILENT_MINUTES . ' minutes; back to its area role.');
                $rec('claim:' . $id, $id, 'clear', ['session' => (string) $r['session'], 'session_at' => $r['session_at']], 'stale claim cleared'); $n++;
            }
        }
        return $n;
    }

    // ---- #1136: the meta-ticket loop's cleanup (pipeline map 2026-12-11, S7 and order 10) -----------------------------------

    /** The cleanup's key in control_queue_apply (its Undo: queue.py undo-review 1136 meta-1136 → undoApply). */
    public const META_KEY = 'meta-1136';
    public const META_TICKET = 1136;
    /** How far a chain of tickets about tickets is walked up to its root (the loop reached 7; a guard against a cycle, not a limit on work). */
    private const META_WALK = 40;   // decisions/0182 Settled 7 (reconcile against reality): a walk that can't end stops, the ticket is kept

    /**
     * Pure: what the cleanup does with one open ticket about a ticket. $chain: its ancestors by parent_id, nearest first, each
     * ['id', 'meta' ('unstick'|'privacy'|''), 'closed' (done, withdrawn or retired), 'undone' (withdrawn, not consolidated),
     * 'merged_into']; the first with meta '' is its root (a real ticket). Returns ['keep', why], ['merge', rootId, why] or
     * ['retire', rootId, why].
     *   keep:   a privacy and 0066 check of a real ticket (decisions/0066, CLAUDE.md R33: a real control, whatever its ticket's state);
     *           an Unstick ticket of a real ticket still open (the stall step's first step, decisions/0180 §5 role 8; closed, the stall
     *           step would only open it again); one whose root can't be found.
     *   merge:  nested (its subject is itself a ticket about a ticket), or an Unstick ticket whose ticket is closed: consolidated into
     *           its root, or the ticket its root was consolidated into.
     *   retire: the same, when its root is withdrawn (nothing to consolidate into): retired as History, never deleted.
     */
    public static function metaPlan(string $kind, array $chain): array
    {
        if ($kind === '' || !$chain) return ['keep', 'not a ticket about a ticket, or its subject is gone'];
        $nested = (string) ($chain[0]['meta'] ?? '') !== '';
        $root = null; foreach ($chain as $a) if ((string) ($a['meta'] ?? '') === '') { $root = $a; break; }
        if ($root === null) return ['keep', 'its root wasn\'t found (the chain doesn\'t end at a real ticket)'];
        $rid = (int) $root['id'];
        if (!$nested && $kind === 'privacy') return ['keep', 'a privacy and 0066 check of a real ticket (#' . $rid . '): a real control (decisions/0066, CLAUDE.md R33)'];
        if (!$nested && empty($root['closed'])) return ['keep', 'an Unstick ticket of a real ticket still open (#' . $rid . '): its stall\'s first step (decisions/0180 §5, role 8)'];
        $what = $kind === 'privacy' ? 'a privacy check' : 'an Unstick ticket';
        $why = $nested
            ? $what . ' of a ticket that is itself ' . ((string) $chain[0]['meta'] === 'privacy' ? 'a privacy-check' : 'an Unstick') . ' ticket (#' . (int) $chain[0]['id'] . '): the stall and privacy steps no longer make a ticket about a ticket'
            : 'an Unstick ticket whose ticket (#' . $rid . ') is closed: nothing is left to unstick';
        $why .= ' (#' . self::META_TICKET . '; pipeline map 2026-12-11, S7 and order 10). Its root: #' . $rid;
        if ((int) ($root['merged_into'] ?? 0) > 0) return ['merge', (int) $root['merged_into'], $why . ', consolidated into #' . (int) $root['merged_into']];
        if (!empty($root['undone'])) return ['retire', $rid, $why . ', which is withdrawn'];
        return ['merge', $rid, $why];
    }

    /** A ticket's ancestors for metaPlan (nearest first), read from the queue's own rows: closed ones too. */
    private static function metaChain(PDO $pdo, array $r): array
    {
        require_once __DIR__ . '/TeamRunner.php';
        $out = []; $seen = [(int) $r['id'] => true]; $pid = (int) ($r['parent_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, parent_id, source, cleared_at, undone_at, retired_at, merged_into FROM control_gauge_tasks WHERE id = ?');
        while ($pid > 0 && !isset($seen[$pid]) && count($out) < self::META_WALK) {
            $seen[$pid] = true; $st->execute([$pid]); $a = $st->fetch(PDO::FETCH_ASSOC); if (!$a) break;
            $m = TeamRunner::metaKind($a); $into = (int) ($a['merged_into'] ?? 0);
            if ($m === '') { for ($i = 0; $i < 5 && $into > 0; $i++) { $st->execute([$into]); $n = $st->fetch(PDO::FETCH_ASSOC); if (!$n || (int) ($n['merged_into'] ?? 0) <= 0) break; $into = (int) $n['merged_into']; } }   // "name that one": the ticket it ended in
            $out[] = ['id' => (int) $a['id'], 'meta' => $m, 'closed' => $a['cleared_at'] !== null || $a['undone_at'] !== null || $a['retired_at'] !== null,
                'undone' => $a['undone_at'] !== null && $into <= 0, 'merged_into' => $m === '' ? $into : 0];
            if ($m === '') break;
            $pid = (int) ($a['parent_id'] ?? 0);
        }
        return $out;
    }

    /**
     * The cleanup, once (the Team's run calls it; '' when it has run or has nothing to say). Safe twice: each step is recorded once by
     * (META_KEY, step) and its 'end' stops any later run; a run cut short finishes on the next. A copy of the tables first (decisions/0162):
     * it never runs without it. For each open ticket about a ticket (TeamRunner::metaKind) that metaPlan closes: Consolidated into its
     * root (consolidate(): closed as withdrawn, done_how "Consolidated into #N", its History kept) or, its root withdrawn, retired as
     * History; its History says why and names its root; its open proposals and asks are closed with that reason (clearClosed). One with
     * a release in flight or in the draft loop is kept (exempt()). Never deletes a row. Undo: undoApply(META_KEY) puts every ticket
     * back open as it stood and reopens what was closed with it.
     */
    public static function consolidateMeta(PDO $pdo, string $who = self::META_BY): string
    {
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/TeamRunner.php';
        $key = self::META_KEY;
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        if ($have('end')) return '';   // it has run (or was undone: an Undo is never run over)
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL AND (source LIKE ? OR source LIKE ?) ORDER BY id");
        $st->execute([TeamRunner::PM_SOURCE . '%', TeamRunner::PRIVACY_SOURCE . '%']);
        $todo = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $plan = self::metaPlan(TeamRunner::metaKind($r), self::metaChain($pdo, $r));
            if ($plan[0] !== 'keep') $todo[] = [$r, $plan];
        }
        if ($todo && !$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id; UPDATE team_runs SET id = id; UPDATE control_ticket_sessions SET id = id;', 'the meta tickets\' cleanup (#' . self::META_TICKET . ')');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? '') . ': ' . implode(', ', array_map(fn ($t) => is_array($t) ? (string) ($t['table'] ?? '') : (string) $t, (array) ($cp['tables'] ?? []))));
            ControlLog::add($pdo, 'control', '', 'Task #' . self::META_TICKET . ': the meta tickets\' cleanup (' . $key . ') starts: ' . count($todo) . ' tickets about a ticket to close into their roots; the tables are copied first (' . (string) ($cp['id'] ?? '') . ', Restore on Database updates)', $who);
        }
        $n = ['consolidated' => 0, 'retired' => 0, 'kept' => 0, 'cleared' => 0];
        @set_time_limit(300);
        foreach ($todo as [$r, $plan]) {
            [$act, $root, $why] = $plan; $id = (int) $r['id']; $step = ($act === 'merge' ? 'merge:' : 'retire:') . $id;
            if ($have($step)) continue;
            $x = self::exempt($pdo, $r);
            if ($x !== '') { $rec($step, $id, 'kept', null, 'kept: ' . $x); $n['kept']++; continue; }
            $before = array_intersect_key($r, array_flip(self::COLS));
            if ($act === 'merge') {
                try { self::consolidate($pdo, $id, $root, $who); } catch (Throwable $e) { $rec($step, $id, 'kept', null, 'kept: ' . $e->getMessage()); $n['kept']++; continue; }
                $rec($step, $id, 'merge', $before, 'consolidated into #' . $root); $n['consolidated']++;
                $reason = 'consolidated into its root #' . $root . ' by the meta tickets\' cleanup (#' . self::META_TICKET . ')';
            } else {
                $how = mb_substr('Retired: ' . $why, 0, 255);
                $pdo->prepare("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), retired_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL")->execute([$how, $id]);
                $rec($step, $id, 'retire', $before, $how); $n['retired']++;
                $reason = 'retired as History by the meta tickets\' cleanup (#' . self::META_TICKET . '): its root #' . $root . ' is withdrawn';
            }
            // its History: why, its root, and the way back (the logbook line is the ticket's History, GaugeTasks::history)
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ' closed: ' . $why . '. Undo: queue.py undo-review ' . self::META_TICKET . ' ' . $key, 0, 400), $who);
            $n['cleared'] += self::clearClosed($pdo, $key, $id, $reason, $who, $rec, $have);
        }
        $tot = self::tally($pdo, $key);
        $rec('end', null, 'end', null, json_encode($tot));
        $line = 'The meta tickets\' cleanup (' . $key . ', #' . self::META_TICKET . ') ran: ' . (int) $tot['consolidated'] . ' consolidated into their roots, ' . (int) $tot['retired'] . ' retired (root withdrawn), ' . (int) $tot['kept'] . ' kept (a release or draft in flight), ' . (int) $tot['cleared'] . ' proposals and asks closed with them. Undo puts each back (queue.py undo-review ' . self::META_TICKET . ' ' . $key . ')';
        ControlLog::add($pdo, 'control', '', 'Task #' . self::META_TICKET . ': ' . mb_substr($line, 0, 380), $who);
        return $line . '.';
    }

    // ---- #1126 r2: the backlog's clean (Jason, 2026-12-12 ~10:00 UTC, move 10329: "the backlog must be grouped and sorted into like kinds,
    // and the Unstick/Privacy loop tickets and duplicates eliminated quickly and properly"). consolidateMeta (#1136) closed only the loop's
    // nested tickets; it kept an Unstick ticket of an open ticket and every privacy check of a real one. Since r2 the stall step says a stall
    // on the ticket itself (TeamRunner, step 'stall') and the 0066 check is done at a release's review (Releases::agentGate; CLAUDE.md R33),
    // so no ticket about a ticket is needed: every open one closes into its root, a privacy check carried onto its root as a History line.

    /** The clean's key in control_queue_apply (its Undo: queue.py undo-review 1126 backlog-1126 → undoApply). */
    public const BACKLOG_KEY = 'backlog-1126';
    public const BACKLOG_TICKET = 1126;
    public const BACKLOG_BY = 'system · the backlog\'s clean (#1126)';
    /** search_index_state: the open backlog grouped into like kinds (backlogGroups), for the brief batching. */
    public const GROUPS = 'backlog_groups';

    /**
     * Pure: what the clean does with one open ticket about a ticket. $chain as metaPlan's. ['keep', why], ['merge', rootId, why] or
     * ['retire', rootId, why]. Its root open: consolidated into it (an Unstick ticket's stall is now said on the root; a privacy check is
     * carried onto it). Its root consolidated: into the ticket that took it. Its root done or withdrawn: retired as History.
     */
    public static function backlogPlan(string $kind, array $chain): array
    {
        if ($kind === '' || !$chain) return ['keep', 'not a ticket about a ticket, or its subject is gone'];
        $root = null; foreach ($chain as $a) if ((string) ($a['meta'] ?? '') === '') { $root = $a; break; }
        if ($root === null) return ['keep', 'its root wasn\'t found (the chain doesn\'t end at a real ticket)'];
        $rid = (int) $root['id'];
        $why = ($kind === 'privacy' ? 'a privacy-check ticket' : 'an Unstick ticket') . ' of #' . $rid . ': '
            . ($kind === 'privacy' ? 'the privacy and 0066 check is done at its release\'s review (CLAUDE.md R33), carried onto #' . $rid . ' as a record'
                : 'a stall is now said on the ticket itself, never a ticket of its own') . ' (#' . self::BACKLOG_TICKET . ' r2; Jason, 2026-12-12, move 10329)';
        if ((int) ($root['merged_into'] ?? 0) > 0) return ['merge', (int) $root['merged_into'], $why . '. #' . $rid . ' was consolidated into #' . (int) $root['merged_into']];
        if (!empty($root['closed'])) return ['retire', $rid, $why . '. #' . $rid . ' is closed'];
        return ['merge', $rid, $why];
    }

    /** Pure: an open ticket's like kind for the brief batching: its area, and what its plan names (pages, site code, tooling, or not yet planned). */
    public static function groupKey(array $r): string
    {
        $s = (string) ($r['in_scope'] ?? '') . "\n" . (string) ($r['build_brief'] ?? '');
        $kind = preg_match('#\b(website/|app/ui/|app/admin/|trvgo/)#', $s) ? 'pages' : (preg_match('#\bapp/(lib|migrations|data)/#', $s) ? 'site code'
            : (preg_match('#(^|[\s`(])(tools/|workers/|\.github/|extension/)#', $s) ? 'tooling' : 'not yet planned'));
        $tk = (string) ($r['ticket'] ?? 'work') ?: 'work';
        return ($tk !== 'work' ? $tk . ' · ' : '') . ((string) ($r['gauge'] ?? '') ?: 'no area') . ' · ' . $kind;
    }

    /** The open tickets by kind: ['open', 'unstick', 'privacy', 'real'] counts. */
    public static function backlogCounts(PDO $pdo): array
    {
        require_once __DIR__ . '/TeamRunner.php';
        $n = ['open' => 0, 'unstick' => 0, 'privacy' => 0, 'real' => 0];
        foreach ($pdo->query("SELECT id, source FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $n['open']++; $m = TeamRunner::metaKind($r); $n[$m !== '' ? $m : 'real']++;
        }
        return $n;
    }

    /** The open backlog grouped into like kinds (groupKey), largest first: [key => [ids]]. Stored for the brief batching. Never throws. */
    public static function backlogGroups(PDO $pdo, bool $store = true): array
    {
        $g = [];
        try {
            foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) $g[self::groupKey($r)][] = (int) $r['id'];
            uasort($g, fn ($a, $b) => count($b) <=> count($a));
            if ($store) { require_once __DIR__ . '/SearchIndex.php'; SearchIndex::setState($pdo, self::GROUPS, json_encode(['at' => gmdate('Y-m-d H:i'), 'groups' => $g])); }
        } catch (Throwable $x) { error_log('backlog groups: ' . $x->getMessage()); }
        return $g;
    }

    /**
     * The clean, once (the Team's run calls it after consolidateMeta; '' when it has run). Safe twice, as consolidateMeta: a copy of the
     * tables first (decisions/0162), each step recorded once by (BACKLOG_KEY, step), 'end' stops any later run. (1) Open tickets with the
     * same title (norm): each newer one consolidated into the oldest (#1138 into #767). (2) Every open ticket about a ticket: backlogPlan.
     * A ticket with a release in flight or in the draft loop is kept (exempt()). Never deletes a row; each closed ticket's History says why
     * and names where it went. The counts before and after, and the groups of what remains, are recorded on #1126.
     * Undo: undoApply(BACKLOG_KEY) puts every ticket back open as it stood and reopens what was closed with it.
     */
    public static function cleanBacklog(PDO $pdo, string $who = self::BACKLOG_BY): string
    {
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/TeamRunner.php';
        $key = self::BACKLOG_KEY;
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        if ($have('end')) return '';   // it has run (or was undone: an Undo is never run over)
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        $b4 = $have('before'); $before = $b4 ? (array) json_decode((string) $b4['result'], true) : self::backlogCounts($pdo);
        if (!$b4) $rec('before', null, 'count', null, json_encode($before));
        $open = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL AND merged_into IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $todo = []; $first = [];
        foreach ($open as $r) { $k = self::norm((string) $r['what']); if ($k === '') continue;
            if (!isset($first[$k])) { $first[$k] = (int) $r['id']; continue; }
            $todo[(int) $r['id']] = [$r, ['merge', $first[$k], 'the same title as #' . $first[$k] . ', the oldest open one (#' . self::BACKLOG_TICKET . ' r2: duplicates go into the oldest)'], 'dup']; }
        foreach ($open as $r) { if (isset($todo[(int) $r['id']])) continue; $m = TeamRunner::metaKind($r); if ($m === '') continue;
            $p = self::backlogPlan($m, self::metaChain($pdo, $r)); if ($p[0] !== 'keep') $todo[(int) $r['id']] = [$r, $p, $m]; }
        if ($todo && !$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id; UPDATE team_runs SET id = id; UPDATE control_ticket_sessions SET id = id;', 'the backlog\'s clean (#' . self::BACKLOG_TICKET . ')');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? ''));
            ControlLog::add($pdo, 'control', '', 'Task #' . self::BACKLOG_TICKET . ': the backlog\'s clean (' . $key . ') starts: ' . count($todo) . ' tickets about a ticket or duplicates to close; the tables are copied first (' . (string) ($cp['id'] ?? '') . ', Restore on Database updates)', $who);
        }
        @set_time_limit(300);
        foreach ($todo as $id => [$r, $plan, $m]) {
            [$act, $root, $why] = $plan; $step = ($act === 'merge' ? 'merge:' : 'retire:') . $id;
            if ($have($step)) continue;
            $x = self::exempt($pdo, $r);
            if ($x !== '') { $rec($step, $id, 'kept', null, 'kept: ' . $x); continue; }
            $was = array_intersect_key($r, array_flip(self::COLS));
            if ($act === 'merge') {
                try { self::consolidate($pdo, $id, $root, $who); } catch (Throwable $e) { $rec($step, $id, 'kept', null, 'kept: ' . $e->getMessage()); continue; }
                $rec($step, $id, 'merge', $was, 'consolidated into #' . $root); $reason = 'consolidated into #' . $root . ' by the backlog\'s clean (#' . self::BACKLOG_TICKET . ')';
                if ($m === 'privacy') ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $root . ': its privacy and 0066 check (task #' . $id . ') carried here: done at its release\'s review (CLAUDE.md R33; decisions/0066)', 0, 400), $who);
            } else {
                $how = mb_substr('Retired: ' . $why, 0, 255);
                $pdo->prepare("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), retired_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL")->execute([$how, $id]);
                $rec($step, $id, 'retire', $was, $how); $reason = 'retired as History by the backlog\'s clean (#' . self::BACKLOG_TICKET . '): ' . $why;
            }
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ' closed: ' . $why . '. Undo: queue.py undo-review ' . self::BACKLOG_TICKET . ' ' . $key, 0, 400), $who);
            self::clearClosed($pdo, $key, $id, $reason, $who, $rec, $have);
        }
        $after = self::backlogCounts($pdo); $g = self::backlogGroups($pdo); $tot = self::tally($pdo, $key);
        $rec('end', null, 'end', null, json_encode(['before' => $before, 'after' => $after] + $tot));
        $top = array_slice(array_map(fn ($k, $ids) => $k . ' ' . count($ids), array_keys($g), $g), 0, 8);
        $line = 'The backlog\'s clean (' . $key . ') ran: open ' . (int) $before['open'] . ' → ' . (int) $after['open'] . ' (Unstick ' . (int) $before['unstick'] . ' → ' . (int) $after['unstick'] . ', privacy ' . (int) $before['privacy'] . ' → ' . (int) $after['privacy'] . ', real ' . (int) $before['real'] . ' → ' . (int) $after['real'] . '); '
            . (int) $tot['consolidated'] . ' consolidated, ' . (int) $tot['retired'] . ' retired, ' . (int) $tot['kept'] . ' kept (a release or draft in flight). ' . count($g) . ' like kinds: ' . implode('; ', $top) . '. Undo: queue.py undo-review ' . self::BACKLOG_TICKET . ' ' . $key;
        ControlLog::add($pdo, 'control', '', 'Task #' . self::BACKLOG_TICKET . ': ' . mb_substr($line, 0, 380), $who);
        try { QueueDispatch::record($pdo, self::BACKLOG_TICKET, $who, 'end', mb_substr($line, 0, 1900)); } catch (Throwable $x) {}
        return $line . '.';
    }

    // ---- #2030: the Work queue's cleanup (Jason, 2026-12-16 ~14:15 UTC: "Yes, queue the cleanup release"). One move, one key, one Undo
    // (queue.py clean 2030; its Undo: queue.py undo-review 2030 clean-2030). The tables copied first (decisions/0162). In order:
    // (1) each open guard-rail ticket "Guard rail: #N past its … time" (FlowMeasures' watch, one per slow ticket) consolidated into the
    //     ticket it names (followed through its consolidations; a guard's own guard to its ticket), where its lateness now stands as the
    //     History line "Task #N replaces #G (Guard rail: …)"; its ticket closed: retired as History. Never deleted (Jason, 2026-12-09).
    // (2) each open ticket about a ticket (Unstick, privacy and 0066 check; the loop between them) as the backlog's clean does it
    //     (backlogPlan), its root resolved the same way, so nothing goes into a guard ticket closed in (1).
    // (3) while releases/proving-set.json lists no ticket (#1126's switch emptied it 2026-12-13), every open ticket still Under review
    //     for the proving set, or with the set's review waiting on it, back from review (the switch's own lift, which these missed).
    // A ticket with a release in flight or in the draft loop is kept (exempt()). Resumable: a run past its time stops and the next
    // move goes on from its rows; 'end' stops any later run. The counts before and after are recorded on #2030.

    public const CLEAN_KEY = 'clean-2030';
    public const CLEAN_TICKET = 2030;
    public const CLEAN_BY = 'system · the Work queue\'s cleanup (#2030)';
    /** The guard rail's "past its time" title (FlowMeasures' watch): its group 1 is the ticket it names. */
    public const GUARD_TITLE = '/^Guard rail: #(\d+) past its /';
    /** Seconds one run works before it stops and leaves the rest to the next move (the move's request must answer). */
    public const CLEAN_BUDGET = 200;

    /** Pure: the ticket a "past its time" guard-rail ticket names, else 0. */
    public static function guardOf(array $r): int
    {
        if (!str_starts_with((string) ($r['source'] ?? ''), self::GUARD_SOURCE)) return 0;
        return preg_match(self::GUARD_TITLE, (string) ($r['what'] ?? ''), $m) ? (int) $m[1] : 0;
    }

    /**
     * Pure: what the cleanup does with a guard-rail ticket (or a ticket about a ticket) whose subject resolves to $end: the last
     * ticket reached from it ('id', 'closed', 'gone' (no such ticket)) after its consolidations and guard links are followed.
     * ['merge', id, why] into an open ticket, ['retire', id, why] when that ticket is closed or gone.
     */
    public static function cleanPlan(string $what, int $named, ?array $end): array
    {
        $why = $what . ' of #' . $named . ': lateness is a condition on the ticket itself, never a ticket of its own (#' . self::CLEAN_TICKET . '; Jason, 2026-12-16)';
        if ($end === null || !empty($end['gone'])) return ['retire', $named, $why . '. #' . $named . ' isn\'t found'];
        $id = (int) $end['id']; if ($id !== $named) $why .= '. #' . $named . ' went into #' . $id;
        if (!empty($end['closed'])) return ['retire', $id, $why . '. #' . $id . ' is closed'];
        return ['merge', $id, $why];
    }

    /** Where ticket $id ends: its consolidations and a guard's (or a ticket about a ticket's) subject followed. ['id', 'closed', 'gone']. */
    private static function cleanEnd(PDO $pdo, int $id): array
    {
        require_once __DIR__ . '/TeamRunner.php';
        $st = $pdo->prepare('SELECT id, what, source, parent_id, cleared_at, undone_at, retired_at, merged_into FROM control_gauge_tasks WHERE id = ?'); $seen = [];
        while (!isset($seen[$id]) && count($seen) < self::META_WALK) {
            $seen[$id] = true; $st->execute([$id]); $a = $st->fetch(PDO::FETCH_ASSOC);
            if (!$a) return ['id' => $id, 'closed' => true, 'gone' => true];
            if ((int) ($a['merged_into'] ?? 0) > 0) { $id = (int) $a['merged_into']; continue; }
            $g = self::guardOf($a); if ($g > 0) { $id = $g; continue; }
            if (TeamRunner::metaKind($a) !== '' && (int) ($a['parent_id'] ?? 0) > 0) { $id = (int) $a['parent_id']; continue; }
            return ['id' => $id, 'closed' => $a['cleared_at'] !== null || $a['undone_at'] !== null || $a['retired_at'] !== null, 'gone' => false];
        }
        return ['id' => $id, 'closed' => true, 'gone' => true];   // a cycle (decisions/0182 Settled 7): kept out of any ticket, retired as History
    }

    /** The open queue counted for the cleanup: open, guard (past its time), unstick, privacy, proving (paused or waiting for the set), real. */
    public static function cleanCounts(PDO $pdo): array
    {
        require_once __DIR__ . '/TeamRunner.php';
        $n = ['open' => 0, 'guard' => 0, 'unstick' => 0, 'privacy' => 0, 'real' => 0, 'proving' => 0];
        foreach ($pdo->query("SELECT id, what, source, review_why FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $n['open']++; if (self::isProving((string) ($r['review_why'] ?? ''))) $n['proving']++;
            if (self::guardOf($r) > 0) { $n['guard']++; continue; }
            $m = TeamRunner::metaKind($r); $n[$m !== '' ? $m : 'real']++;
        }
        return $n;
    }

    /** The cleanup (one move: queue.py clean 2030). Returns its words; '' never: a run that has ended says so. Safe twice, resumable. */
    public static function cleanQueue(PDO $pdo, string $who = self::CLEAN_BY): string
    {
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/TeamRunner.php';
        $key = self::CLEAN_KEY; $t0 = microtime(true);
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        if ($e = $have('end')) return 'The cleanup (' . $key . ') has run' . ($e['undone_at'] !== null ? ' and was undone' : '') . ': ' . (string) $e['result'] . '. Undo: queue.py undo-review ' . self::CLEAN_TICKET . ' ' . $key;
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        $b4 = $have('before'); $before = $b4 ? (array) json_decode((string) $b4['result'], true) : self::cleanCounts($pdo);
        if (!$b4) $rec('before', null, 'count', null, json_encode($before));
        if (!$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id; UPDATE team_runs SET id = id; UPDATE control_ticket_sessions SET id = id;', 'the Work queue\'s cleanup (#' . self::CLEAN_TICKET . ')');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? ''));
            ControlLog::add($pdo, 'control', '', 'Task #' . self::CLEAN_TICKET . ': the Work queue\'s cleanup (' . $key . ') starts: open ' . (int) $before['open'] . ' (guard rails ' . (int) $before['guard'] . ', Unstick ' . (int) $before['unstick'] . ', privacy ' . (int) $before['privacy'] . ', held by the proving set ' . (int) $before['proving'] . '); the tables are copied first (' . (string) ($cp['id'] ?? '') . ', Restore on Database updates)', $who);
        }
        @set_time_limit(self::CLEAN_BUDGET + 60); $left = 0;
        $over = function () use ($t0): bool { return microtime(true) - $t0 > self::CLEAN_BUDGET; };
        // (1) and (2): the guard rails first, then the tickets about a ticket, each against the queue as it stands by then
        foreach (['guard', 'meta'] as $pass) {
            $rows = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL AND merged_into IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $id = (int) $r['id']; $g = self::guardOf($r); $m = $g > 0 ? '' : TeamRunner::metaKind($r);
                if ($pass === 'guard' ? $g === 0 : ($m === '' || (int) ($r['parent_id'] ?? 0) <= 0)) continue;
                $named = $g > 0 ? $g : (int) $r['parent_id'];
                if ($pass === 'meta' && self::backlogPlan($m, self::metaChain($pdo, $r))[0] === 'keep') continue;   // as the backlog's clean keeps it
                $step = 'close:' . $id; if ($have($step)) continue;
                if ($over()) { $left++; continue; }
                $x = self::exempt($pdo, $r);
                if ($x !== '') { $rec($step, $id, 'kept', null, 'kept: ' . $x); continue; }
                [$act, $to, $why] = self::cleanPlan($g > 0 ? 'A guard-rail ticket' : ($m === 'privacy' ? 'A privacy-check ticket' : 'An Unstick ticket'), $named, self::cleanEnd($pdo, $named));
                if ($to === $id) { $act = 'retire'; }
                $was = array_intersect_key($r, array_flip(self::COLS));
                if ($act === 'merge') {
                    try { self::consolidate($pdo, $id, $to, $who); } catch (Throwable $e) { $rec($step, $id, 'kept', null, 'kept: ' . $e->getMessage()); continue; }
                    $rec($step, $id, 'merge', $was, 'consolidated into #' . $to); $reason = 'consolidated into #' . $to . ' by the Work queue\'s cleanup (#' . self::CLEAN_TICKET . ')';
                    if ($m === 'privacy') ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $to . ': its privacy and 0066 check (task #' . $id . ') carried here: done at its release\'s review (CLAUDE.md R33; decisions/0066)', 0, 400), $who);
                } else {
                    $how = mb_substr('Retired: ' . $why, 0, 255);
                    $pdo->prepare("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), retired_at = UTC_TIMESTAMP(), done_how = ?, review_at = NULL, review_why = '', session = '' WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL")->execute([$how, $id]);
                    $rec($step, $id, 'retire', $was, $how); $reason = 'retired as History by the Work queue\'s cleanup (#' . self::CLEAN_TICKET . '): ' . $why;
                }
                ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ' closed: ' . $why . '. Undo: queue.py undo-review ' . self::CLEAN_TICKET . ' ' . $key, 0, 400), $who);
                self::clearClosed($pdo, $key, $id, $reason, $who, $rec, $have);
            }
        }
        // (3) the proving set's hold, while its file lists none
        $set = self::setIds(true);
        if (!$set) {
            $rows = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL AND review_why LIKE " . $pdo->quote(self::PROVING . '%') . " ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $id = (int) $r['id']; $step = 'lift:' . $id; if ($have($step)) continue;
                if ($over()) { $left++; continue; }
                $rec($step, $id, 'lift', array_intersect_key($r, array_flip(['review_at', 'review_why'])), 'the proving set\'s review lifted: ' . self::SET_PATH . ' lists none');
                $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ?")->execute([$id]);
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back from review: ' . self::SET_PATH . ' lists no ticket since #1126\'s switch, so the proving set holds nothing (#' . self::CLEAN_TICKET . ', ' . $key . '). Undo: queue.py undo-review ' . self::CLEAN_TICKET . ' ' . $key, $who);
            }
        } elseif (!$have('lift-skipped')) $rec('lift-skipped', null, 'note', null, self::SET_PATH . ' lists #' . implode(', #', $set) . ': the proving set is in force, so its hold stays');
        $after = self::cleanCounts($pdo); $tot = self::tally($pdo, $key);
        $lifted = (int) $pdo->query('SELECT COUNT(*) FROM control_queue_apply WHERE plan = ' . $pdo->quote($key) . " AND act = 'lift' AND undone_at IS NULL")->fetchColumn();
        $line = 'open ' . (int) $before['open'] . ' → ' . (int) $after['open'] . ' (guard rails ' . (int) $before['guard'] . ' → ' . (int) $after['guard'] . ', Unstick ' . (int) $before['unstick'] . ' → ' . (int) $after['unstick'] . ', privacy ' . (int) $before['privacy'] . ' → ' . (int) $after['privacy'] . ', real ' . (int) $before['real'] . ' → ' . (int) $after['real'] . ', held by the proving set ' . (int) $before['proving'] . ' → ' . (int) $after['proving'] . '); '
            . (int) $tot['consolidated'] . ' consolidated, ' . (int) $tot['retired'] . ' retired, ' . $lifted . ' back from the proving set\'s review, ' . (int) $tot['kept'] . ' kept (a release or draft in flight)';
        if ($left > 0) {
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . self::CLEAN_TICKET . ': the cleanup (' . $key . ') paused for time with ' . $left . ' left; the next queue.py clean 2030 goes on: ' . $line, 0, 400), $who);
            return 'The cleanup (' . $key . ') ran for its time: ' . $left . ' left, so send queue.py clean ' . self::CLEAN_TICKET . ' again (it goes on). So far: ' . $line . '.';
        }
        $rec('end', null, 'end', null, json_encode(['before' => $before, 'after' => $after, 'lifted' => $lifted] + $tot));
        $line = 'The Work queue\'s cleanup (' . $key . ') ran: ' . $line . '. Undo: queue.py undo-review ' . self::CLEAN_TICKET . ' ' . $key;
        ControlLog::add($pdo, 'control', '', 'Task #' . self::CLEAN_TICKET . ': ' . mb_substr($line, 0, 380), $who);
        try { QueueDispatch::record($pdo, self::CLEAN_TICKET, $who, 'end', mb_substr($line, 0, 1900)); } catch (Throwable $x) {}
        return $line . '.';
    }

    // ---- #1126 r2 (g): the switch (Jason, 2026-12-12 ~10:00 UTC, move 10329: "the gate may open to everywhere as long as the work is monitored
    // and no harm is done to working concepts … the switch opens when its chain test passes"). One move with one Undo, flipped by the CEO
    // (queue.py switch 1126 open; its Undo: queue.py switch 1126 undo), never by a build session. In the same commit queue.py empties
    // releases/proving-set.json (pm-task.yml's gate); the move then, on the site: lifts every proving-set review pause, keeps front-end releases
    // at Ready to publish (Releases::FRONT_HOLD, until Jason lifts it: queue.py switch 1126 front-off on his word), and records the open state
    // so the site reads the set as empty at once (setIds, before DocsRepo's copy of the file catches up). Monitoring stays on: the before-and-
    // after check, the live audit, ReleaseWatch's byte check and rollback are not touched. Each step is in control_queue_apply (switch-1126-N).

    public const SWITCH_TICKET = 1126;
    public const SWITCH_STATE = 'flow_switch';   // search_index_state: {"open": true, "key", "at", "by", "set": [the file's tickets before]}
    public const SWITCH_BY = 'system · the switch (#1126)';

    /** The switch's state: ['open' => bool, 'key', 'at', 'by', 'set'] ([] when never flipped). Never throws. */
    public static function switchState(?PDO $pdo = null): array
    {
        try { require_once __DIR__ . '/SearchIndex.php'; $pdo = $pdo ?? Database::connection(); $s = json_decode((string) SearchIndex::state($pdo, self::SWITCH_STATE), true); return is_array($s) ? $s : []; }
        catch (Throwable $x) { return []; }
    }

    /** Whether the switch is open now (the proving set lifted). */
    public static function switchOpen(?PDO $pdo = null): bool { return !empty(self::switchState($pdo)['open']); }

    /**
     * The switch's move: 'open' (lift the proving set, hold front-end releases at Ready to publish), 'undo' (the last open put back as it
     * stood: the pauses it lifted, the front-end hold as it was; queue.py restores the file's list in the same commit), or 'front-off' (Jason
     * lifts the front-end hold himself; its Undo: 'front-on'). $set: the file's tickets before (queue.py sends them). Returns its words.
     */
    public static function flowSwitch(PDO $pdo, string $act, string $who, array $set = []): string
    {
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/SearchIndex.php'; require_once __DIR__ . '/Releases.php';
        $st = self::switchState($pdo);
        if ($act === 'front-off' || $act === 'front-on') {
            $on = $act === 'front-on'; Releases::setFrontHold($pdo, $on, $who);
            ControlLog::add($pdo, 'control', '', 'Task #' . self::SWITCH_TICKET . ': front-end releases ' . ($on ? 'hold at Ready to publish again' : 'no longer hold at Ready to publish: an agent\'s visitor-facing release publishes once its reviews pass') . ' (' . $who . ')', $who);
            if ($on) return 'Front-end releases hold at Ready to publish.';
            // the CEO's record on #1126 (move 14854): lifting the hold publishes what it held, at once (the releases tick catches any it missed)
            $pub = Releases::publishReady($pdo);
            if ($pub) ControlLog::add($pdo, 'control', '', 'Task #' . self::SWITCH_TICKET . ': the front-end hold lifted: ' . mb_substr(implode(' ', $pub), 0, 360), $who);
            return 'The front-end hold is lifted.' . ($pub ? ' ' . implode(' ', $pub) : ' No release was waiting at Ready to publish.');
        }
        if ($act === 'undo') {
            $key = (string) ($st['key'] ?? ''); if ($key === '' || empty($st['open'])) return 'The switch isn\'t open: nothing to undo.';
            $res = self::undoApply($pdo, $key, $who);
            SearchIndex::setState($pdo, self::SWITCH_STATE, json_encode(['open' => false, 'key' => $key, 'at' => gmdate('Y-m-d H:i'), 'by' => $who, 'set' => (array) ($st['set'] ?? [])]));
            try { require_once __DIR__ . '/DocsRepo.php'; DocsRepo::forget(self::SET_PATH); } catch (Throwable $x) {}
            ControlLog::add($pdo, 'control', '', 'Task #' . self::SWITCH_TICKET . ': the switch undone (' . $key . '): ' . $res . ' The proving set (' . self::SET_PATH . ') is back as it was', $who);
            return 'The switch is undone: ' . $res;
        }
        if ($act !== 'open') throw new RuntimeException('The switch is open, undo, front-off or front-on.');
        if (!empty($st['open'])) return 'The switch is already open (' . (string) ($st['key'] ?? '') . ', ' . (string) ($st['at'] ?? '') . ' UTC).';
        $n = 1; $q = $pdo->prepare('SELECT COUNT(*) FROM control_queue_apply WHERE plan = ?'); while (true) { $q->execute(['switch-' . self::SWITCH_TICKET . '-' . $n]); if ((int) $q->fetchColumn() === 0) break; $n++; }
        $key = 'switch-' . self::SWITCH_TICKET . '-' . $n;
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        $rec('front', null, 'front', ['front_hold' => Releases::frontHold($pdo)], 'front-end releases hold at Ready to publish');
        Releases::setFrontHold($pdo, true, $who);
        $lifted = [];
        $rows = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND review_at IS NOT NULL AND cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if (!self::isProving((string) $r['review_why'])) continue;
            $id = (int) $r['id']; $rec('lift:' . $id, $id, 'lift', array_intersect_key($r, array_flip(['review_at', 'review_why'])), 'the proving set\'s review lifted');
            $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ?")->execute([$id]); $lifted[] = $id;
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back from review: the switch opened the queue (#' . self::SWITCH_TICKET . ', ' . $key . '). Undo: queue.py switch ' . self::SWITCH_TICKET . ' undo', $who);
        }
        SearchIndex::setState($pdo, self::SWITCH_STATE, json_encode(['open' => true, 'key' => $key, 'at' => gmdate('Y-m-d H:i'), 'by' => $who, 'set' => array_values(array_map('intval', $set))]));
        try { require_once __DIR__ . '/DocsRepo.php'; DocsRepo::forget(self::SET_PATH); } catch (Throwable $x) {}
        $rec('end', null, 'end', null, count($lifted) . ' lifted');
        $line = 'The switch is open (' . $key . '): the proving set is empty, ' . count($lifted) . ' tickets back from its review; front-end releases hold at Ready to publish until Jason lifts it; the before-and-after check, the live audit and the rollback stay on. Undo: queue.py switch ' . self::SWITCH_TICKET . ' undo';
        ControlLog::add($pdo, 'control', '', 'Task #' . self::SWITCH_TICKET . ': ' . mb_substr($line, 0, 380), $who);
        return $line . '.';
    }

    /**
     * Undo of the apply: every ticket put back as it stood (its columns from its row before), the tickets it issued withdrawn
     * with the reason (kept, never deleted), proposals and asks it closed opened again. Safe twice. Returns its words.
     */
    public static function undoApply(PDO $pdo, string $key, string $who): string
    {
        self::ensure($pdo); self::ensureApply($pdo); require_once __DIR__ . '/QueueDispatch.php';
        $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND undone_at IS NULL ORDER BY id DESC'); $st->execute([$key]); $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $b = json_decode((string) $s['before_row'], true); $id = (int) $s['task_id'];
            if ($s['act'] === 'new' && $id > 0) { $r = GaugeTasks::task($pdo, $id); if ($r && $r['cleared_at'] === null && $r['undone_at'] === null) { GaugeTasks::withdraw($pdo, $id, 'Undo of the queue review\'s apply (' . $key . ')', $who);
                try { QueueDispatch::record($pdo, $id, self::BY, 'answer', 'Withdrawn by the Undo of the queue review\'s apply (' . $key . '): its asks are closed by that.'); } catch (Throwable $x) {} } }
            elseif ($s['act'] === 'front' && is_array($b)) { require_once __DIR__ . '/Releases.php'; Releases::setFrontHold($pdo, !empty($b['front_hold']), $who); }   // #1126 r2: the switch's front-end hold as it was
            elseif (in_array($s['act'], ['merge', 'done', 'retire', 'lift'], true) && is_array($b) && $id > 0) {
                $cols = array_values(array_intersect(array_keys($b), self::COLS));
                if ($cols) { $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($k) => $k . ' = ?', $cols)) . ' WHERE id = ?')->execute(array_merge(array_map(fn ($k) => $b[$k], $cols), [$id]));
                    ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back as it stood: Undo of the queue review\'s apply (' . $key . ')', $who); }
            } elseif ($s['act'] === 'restore' && is_array($b) && $id > 0) {   // #186: a ticket's tier and hold as they stood
                $cols = array_values(array_intersect(array_keys($b), ['tier', 'hold', 'due_on', 'due_by', 'due_why', 'level', 'priority']));   // #186 r2: a due date as it stood
                if ($cols) { $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($k) => $k . ' = ?', $cols)) . ' WHERE id = ?')->execute(array_merge(array_map(fn ($k) => $b[$k], $cols), [$id]));
                    ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' back as it stood: Undo of ' . $key, $who); }
            } elseif ($s['act'] === 'clear' && is_array($b)) {
                if (!empty($b['team_run'])) $pdo->prepare('UPDATE team_runs SET settled_at = NULL, settled_by = \'\' WHERE id = ?')->execute([(int) $b['team_run']]);
                foreach ((array) ($b['questions'] ?? []) as $q) $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = NULL WHERE id = ?')->execute([(int) $q]);
                if (isset($b['session']) && $id > 0) $pdo->prepare("UPDATE control_gauge_tasks SET session = ?, session_at = ? WHERE id = ? AND session = ''")->execute([(string) $b['session'], $b['session_at'], $id]);
            }
            $pdo->prepare('UPDATE control_queue_apply SET undone_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $s['id']]); $n++;
        }
        ControlLog::add($pdo, 'control', '', 'The queue review\'s apply (' . $key . ') undone: ' . $n . ' steps put back', $who);
        return $n ? 'Undone: ' . $n . ' steps put back.' : 'Nothing to undo.';
    }
    // ---- #186: the stale conditions of the retired stage dispatch (the CEO's order, 2026-12-16 ~18:40 UTC, on Jason's "if condition causes
    // delays or is in progress I should be able to see that"). With the deciding PM on (#2035, its switch pm_task_calls off, move 13807),
    // the stage-dispatched task calls never run again, so what they left reads as conditions nothing will end: their open questions and
    // help requests ("Waiting on a help request"), their claims ("In progress" with no call running), and Tier 5 holds the ADR manager
    // has since found "already set" or "below Tier 5" (handoffs/2035-tier5-briefs.md; #1136's "Waiting on Jason · 22 open questions"), or a
    // Founder's ruling has answered. Each is cleared once, the tables copied first, each step in control_queue_apply (conditions-186) so
    // its Undo (queue.py undo-review 186 conditions-186 → undoApply) puts every one back. It runs by itself on the Work queue's first
    // read after its release (tv_cb_wq_sections), safe twice: after its end step, one read. Never while the stage dispatch still runs.
    public const COND_KEY = 'conditions-186';
    public const COND_TICKET = 186;
    public const COND_BY = 'system · the Work queue\'s conditions (#186)';
    /** The tier a settled Tier 5 goes back to: "already set" carries out a decision (Tier 1-2, R20); "below Tier 5" and a ruled one keep their executive's check (Tier 4). */
    public const COND_TIER = ['already set' => 2, 'below Tier 5' => 4, 'ruled' => 4];

    /** Pure: a Tier 5 settled? The ADR manager's latest check ("ADR manager check …: already set|below Tier 5|open: …") or a Founder's ruling recorded after it. '' when not. */
    public static function settled(array $bodies): string
    {
        $v = '';
        foreach ($bodies as $b) {
            $b = (string) $b;
            if (preg_match('/^ADR manager check\b[^:]*:\s*(already set|below Tier 5|open)\b/i', $b, $m)) $v = strtolower($m[1]) === 'open' ? '' : (stripos($m[1], 'below') === 0 ? 'below Tier 5' : 'already set');
            elseif (str_starts_with($b, 'Founder\'s ruling')) $v = 'ruled';
        }
        return $v;
    }

    /** Pure: a hold's text without its Tier 5 items. */
    public static function holdWithoutTier5(string $hold): string
    {
        return implode(' · ', array_values(array_filter(array_map('trim', explode(' · ', $hold)), fn ($h) => $h !== '' && !str_starts_with($h, 'Tier 5'))));
    }

    /** The clean (#186). Returns its words; '' when it has run already or the stage dispatch still runs. Never throws for a step: a step that fails is kept and said. */
    public static function cleanConditions(PDO $pdo, string $who = self::COND_BY): string
    {
        self::ensureApply($pdo); $key = self::COND_KEY;
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        if ($have('end')) return '';
        require_once __DIR__ . '/DecidingPm.php'; require_once __DIR__ . '/QueueDispatch.php';
        $pm = DecidingPm::state($pdo); if (empty($pm['on'])) return '';
        $flip = (string) ($pm['at'] ?? ''); $flip = preg_match('/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d/', $flip) ? str_replace('T', ' ', substr($flip, 0, 19)) : gmdate('Y-m-d H:i:s');
        QueueDispatch::ensureRecords($pdo);
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        if (!$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id; UPDATE control_ticket_sessions SET id = id;', 'the Work queue\'s stale conditions (#' . self::COND_TICKET . ')');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? ''));
            ControlLog::add($pdo, 'control', '', 'Task #' . self::COND_TICKET . ': the stale conditions of the retired stage dispatch are cleared (' . $key . '); the tables are copied first (' . (string) ($cp['id'] ?? '') . ', Restore on Database updates)', $who);
        }
        $undo = '. Undo: queue.py undo-review ' . self::COND_TICKET . ' ' . $key;
        $open = "t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.retired_at IS NULL";
        $n = ['questions' => 0, 'help' => 0, 'claims' => 0, 'tier5' => 0, 'tickets' => []];
        // (1) the task calls' open questions and help requests, asked before the switch went off: nothing will answer them
        $st = $pdo->prepare("SELECT s.id, s.task_id, s.body FROM control_ticket_sessions s JOIN control_gauge_tasks t ON t.id = s.task_id WHERE s.kind = 'question' AND s.answered_at IS NULL AND s.session LIKE 'PM task call (%' AND s.at <= ? AND $open ORDER BY s.id");
        $st->execute([$flip]); $by = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) $by[(int) $q['task_id']][] = $q;
        foreach ($by as $id => $qs) {
            $step = 'q:' . $id; if ($have($step)) continue;
            $ids = array_map(fn ($q) => (int) $q['id'], $qs); $help = count(array_filter($qs, fn ($q) => str_starts_with((string) $q['body'], 'Help request')));
            $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE answered_at IS NULL AND id IN (' . implode(',', $ids) . ')')->execute();
            $rec($step, $id, 'clear', ['questions' => $ids], count($ids) . ' closed (' . $help . ' help requests)');
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': ' . count($ids) . ' open question' . (count($ids) === 1 ? '' : 's') . ($help ? ' (' . $help . ' help request' . ($help === 1 ? '' : 's') . ')' : '') . ' from the stage-dispatched task calls closed: their dispatch is switched off by the deciding PM (#2035, move 13807), so nothing would answer them; the PM takes the ticket in the queue\'s order (#186)' . $undo, 0, 400), $who);
            $n['questions'] += count($ids); $n['help'] += $help; $n['tickets'][$id] = true;
        }
        // (2) the task calls' claims taken before the switch: no call runs on them, so "In progress" would not be true
        $st = $pdo->prepare("SELECT t.id, t.session, t.session_at FROM control_gauge_tasks t WHERE t.session LIKE 'PM task call (%' AND (t.session_at IS NULL OR t.session_at <= ?) AND $open ORDER BY t.id");
        $st->execute([$flip]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $step = 's:' . $id; if ($have($step)) continue;
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, (string) $r['session']]);
            $rec($step, $id, 'clear', ['session' => (string) $r['session'], 'session_at' => $r['session_at']], 'claim cleared: ' . (string) $r['session']);
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': the claim of ' . (string) $r['session'] . ' cleared: the stage dispatch that took it is switched off (#2035, move 13807) and no call runs on it (#186)' . $undo, 0, 400), $who);
            $n['claims']++; $n['tickets'][$id] = true;
        }
        // (3) Tier 5 holds the ADR manager found settled ("already set", "below Tier 5") or a Founder's ruling answered; and, on an
        // "already set" ticket, the questions asked before that verdict (it answers them: #1136's 22)
        $hasTier = (bool) $pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'tier'")->fetchColumn();
        $rows = $pdo->query("SELECT t.* FROM control_gauge_tasks t WHERE $open AND (t.hold LIKE '%Tier 5%'" . ($hasTier ? ' OR t.tier >= 5' : '') . ') ORDER BY t.id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $id = (int) $r['id']; $step = 't5:' . $id; if ($have($step)) continue;
            $b = $pdo->prepare("SELECT id, at, body FROM control_ticket_sessions WHERE task_id = ? AND (body LIKE 'ADR manager check%' OR body LIKE 'Founder''s ruling%') ORDER BY id"); $b->execute([$id]); $recs = $b->fetchAll(PDO::FETCH_ASSOC);
            $v = self::settled(array_column($recs, 'body')); if ($v === '') continue;
            $was = ['hold' => (string) $r['hold']] + ($hasTier ? ['tier' => $r['tier']] : []);
            $hold = self::holdWithoutTier5((string) $r['hold']);
            $pdo->prepare('UPDATE control_gauge_tasks SET hold = ?' . ($hasTier ? ', tier = ?' : '') . ' WHERE id = ?')->execute($hasTier ? [$hold, self::COND_TIER[$v], $id] : [$hold, $id]);
            $rec($step, $id, 'restore', $was, 'Tier 5 settled (' . $v . '): tier ' . ($hasTier ? (string) ($r['tier'] ?? 'not set') . ' → ' . self::COND_TIER[$v] : 'unchanged') . ', its Tier 5 hold cleared');
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': no longer "Waiting on Jason": its Tier 5 is settled (' . ($v === 'ruled' ? 'the Founder\'s ruling on the ticket' : 'the ADR manager\'s check: ' . $v . ', handoffs/2035-tier5-briefs.md') . '), so it goes on in the queue\'s order' . ($hasTier ? ' at Tier ' . self::COND_TIER[$v] : '') . ' (#186, R20)' . $undo, 0, 400), $who);
            $n['tier5']++; $n['tickets'][$id] = true;
            if ($v === 'already set') {
                $at = ''; foreach ($recs as $x) if (preg_match('/^ADR manager check\b/i', (string) $x['body'])) $at = (string) $x['at'];
                $q = $pdo->prepare("SELECT id FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND at <= ? ORDER BY id"); $q->execute([$id, $at]);
                $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
                if ($ids && !$have('a:' . $id)) {
                    $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE answered_at IS NULL AND id IN (' . implode(',', $ids) . ')')->execute();
                    $rec('a:' . $id, $id, 'clear', ['questions' => $ids], count($ids) . ' answered by the ADR manager\'s "already set"');
                    ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': ' . count($ids) . ' open question' . (count($ids) === 1 ? '' : 's') . ' asked before the ADR manager\'s check answered by it: already set (handoffs/2035-tier5-briefs.md; #186)' . $undo, 0, 400), $who);
                    $n['questions'] += count($ids);
                }
            }
        }
        $line = count($n['tickets']) . ' tickets\' stale conditions cleared: ' . $n['questions'] . ' open questions closed (' . $n['help'] . ' help requests), ' . $n['claims'] . ' task-call claims cleared, ' . $n['tier5'] . ' settled Tier 5 holds no longer "Waiting on Jason"';
        $rec('end', null, 'end', null, json_encode(['tickets' => array_keys($n['tickets'])] + $n));
        ControlLog::add($pdo, 'control', '', mb_substr('Task #' . self::COND_TICKET . ': ' . $line . $undo, 0, 400), $who);
        try { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, '', 'result', ?)")->execute([self::COND_TICKET, mb_substr($who, 0, 120), mb_substr('The Work queue\'s stale conditions (' . $key . '): ' . $line . ' (tickets #' . implode(', #', array_keys($n['tickets'])) . ')' . $undo, 0, 8000)]); } catch (Throwable $x) {}
        return $line . '.';
    }

    // ---- #186 release 2: the due dates the system invented (Jason, 2026-12-16 ~14:55 UTC, move 13476: "we don't create arbitrary dates and
    // due. we must work immediately and constantly!"; the CEO's order on #186, move 13976: Late only against a due date a person or role set
    // with a reason). Each open ticket's due date is read against its History (the "edited: due … → <date>" line that set it, and who):
    // a date the system set (a task call, a PM run, an apply: QueueTruth::SYSTEM_WHO) or that no line accounts for is cleared, and a Due
    // level without its date goes back to Routine; a date a person or role set keeps its date and gets its setter (due_by), its reason to
    // be given with ✎ (until then never Late). Copied first, each step in control_queue_apply (dues-186), Undo: queue.py undo-review 186
    // dues-186. It runs by itself on the Work queue's first read after its release (tv_cb_wq_sections), safe twice. Goals' own dates
    // (area:goals, their owners') are not tickets' and are left as they are.
    public const DUE_KEY = 'dues-186';

    /**
     * Pure: what to do with ticket $r's due date, from its History lines ([at, who, what]) and its goal ($parent: its row, or null):
     * ['clear', why, ''] | ['keep', setter, reason ('' when none is on record)] | ['', '', ''] (nothing to do). A date its goal carries
     * (decisions/0181 §2's note: a goal has an owner, a measure and a due date) is that owner's, with its goal as the reason.
     */
    public static function duePlan(array $r, array $hist, ?array $parent = null): array
    {
        $due = trim((string) ($r['due_on'] ?? '')); if ($due === '' || trim((string) ($r['due_by'] ?? '')) !== '') return ['', '', ''];
        require_once __DIR__ . '/QueueTruth.php';
        if ($parent && trim((string) ($parent['due_on'] ?? '')) === $due) {
            $own = trim((string) ($parent['owner'] ?? ''));
            return ['keep', 'goal #' . (int) $parent['id'] . ($own !== '' ? ' (' . $own . ')' : ''), mb_substr('the due date of its goal #' . (int) $parent['id'] . ': ' . trim((string) ($parent['what'] ?? '')), 0, 255)];
        }
        $who = QueueTruth::dueSetter($hist, $due);
        if ($who === '') return ['clear', 'no line of its History says who set it, and its goal carries no such date', ''];
        if (preg_match(QueueTruth::SYSTEM_WHO, $who)) return ['clear', 'set by ' . $who . ', not a person or a role', ''];
        return ['keep', $who, ''];
    }

    /** The clean of the invented due dates (#186 r2). Its words; '' once it has run. */
    public static function cleanDues(PDO $pdo, string $who = self::COND_BY): string
    {
        self::ensureApply($pdo); $key = self::DUE_KEY; require_once __DIR__ . '/QueueTruth.php'; QueueTruth::ensure($pdo);
        $have = function (string $step) use ($pdo, $key): ?array { $st = $pdo->prepare('SELECT * FROM control_queue_apply WHERE plan = ? AND step = ?'); $st->execute([$key, $step]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        if ($have('end')) return '';
        $rec = function (string $step, ?int $id, string $act, ?array $before, string $res) use ($pdo, $key): void {
            $pdo->prepare('INSERT INTO control_queue_apply (plan, step, task_id, act, before_row, result, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE result = VALUES(result)')
                ->execute([$key, $step, $id, $act, $before === null ? null : json_encode($before), mb_substr($res, 0, 400)]); };
        if (!$have('copy')) {
            require_once __DIR__ . '/DbCopies.php';
            $cp = DbCopies::before($pdo, 'queue-review-' . $key, 'UPDATE control_gauge_tasks SET id = id;', 'the Work queue\'s invented due dates (#' . self::COND_TICKET . ')');
            if (($cp['error'] ?? '') !== '') throw new RuntimeException('The copy first couldn\'t be made, so nothing changed: ' . $cp['error']);
            $rec('copy', null, 'copy', null, 'copy ' . (string) ($cp['id'] ?? ''));
        }
        $undo = '. Undo: queue.py undo-review ' . self::COND_TICKET . ' ' . $key;
        $n = ['cleared' => 0, 'kept' => 0, 'tickets' => []];
        $rows = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND gauge <> 'area:goals' AND cleared_at IS NULL AND undone_at IS NULL AND retired_at IS NULL AND due_on IS NOT NULL AND due_by = '' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $lg = $pdo->prepare("SELECT at, who, what FROM control_log WHERE what LIKE ? ORDER BY id");
        foreach ($rows as $r) {
            $id = (int) $r['id']; $step = 'd:' . $id; if ($have($step)) continue;
            $lg->execute(['Task #' . $id . ' edited:%due%']); $hist = array_map(fn ($x) => [(string) $x['at'], (string) $x['who'], (string) $x['what']], $lg->fetchAll(PDO::FETCH_ASSOC));
            $par = null; if ((int) ($r['parent_id'] ?? 0) > 0) { $pp = $pdo->prepare('SELECT id, what, owner, due_on FROM control_gauge_tasks WHERE id = ?'); $pp->execute([(int) $r['parent_id']]); $par = $pp->fetch(PDO::FETCH_ASSOC) ?: null; }
            [$act, $w, $why] = self::duePlan($r, $hist, $par); if ($act === '') continue;
            $was = ['due_on' => $r['due_on'], 'due_by' => (string) $r['due_by'], 'due_why' => (string) $r['due_why'], 'level' => (string) ($r['level'] ?? ''), 'priority' => $r['priority']];
            if ($act === 'clear') {
                $lv = (string) ($r['level'] ?? '') === 'due' ? 'routine' : (string) ($r['level'] ?? '');
                $pdo->prepare('UPDATE control_gauge_tasks SET due_on = NULL, level = ?, priority = ? WHERE id = ?')->execute([$lv, $lv === 'routine' ? 4 : $r['priority'], $id]);
                $rec($step, $id, 'restore', $was, 'due ' . $r['due_on'] . ' cleared: ' . $w);
                ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': due ' . $r['due_on'] . ' cleared, ' . $w . ' (Jason, move 13476: no invented dates; #186)' . ($lv !== (string) ($r['level'] ?? '') ? '; Due → Routine' : '') . $undo, 0, 400), $who);
                $n['cleared']++;
            } else {
                $pdo->prepare('UPDATE control_gauge_tasks SET due_by = ?, due_why = ? WHERE id = ?')->execute([mb_substr($w, 0, 120), $why, $id]);
                $rec($step, $id, 'restore', $was, 'due ' . $r['due_on'] . ' kept: set by ' . $w . ($why !== '' ? ': ' . $why : ' (its reason to be given)'));
                ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $id . ': due ' . $r['due_on'] . ' kept, set by ' . $w . ($why !== '' ? ' (' . $why . ')' : '; no reason on record, so not counted as Late until one is given (✎ on its Due)') . '; #186' . $undo, 0, 400), $who);
                $n['kept']++;
            }
            $n['tickets'][$id] = true;
        }
        $line = $n['cleared'] . ' invented due dates cleared, ' . $n['kept'] . ' set by a person or role kept (their reason to be given; never Late until it is)';
        $rec('end', null, 'end', null, json_encode(['tickets' => array_keys($n['tickets'])] + $n));
        ControlLog::add($pdo, 'control', '', mb_substr('Task #' . self::COND_TICKET . ': ' . $line . $undo, 0, 400), $who);
        try { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, '', 'result', ?)")->execute([self::COND_TICKET, mb_substr($who, 0, 120), mb_substr('The Work queue\'s due dates (' . $key . '): ' . $line . ' (tickets #' . implode(', #', array_keys($n['tickets'])) . ')' . $undo, 0, 4000)]); } catch (Throwable $x) {}
        return $line . '.';
    }
}
