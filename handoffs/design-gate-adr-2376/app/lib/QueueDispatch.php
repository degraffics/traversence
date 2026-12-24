<?php
// app/lib/QueueDispatch.php — the Work queue's push dispatch (Jason, 2026-12-03, "System Control Board & Work Queue Overhaul"
// §1, through the CEO; handoffs/queue-overhaul/frd-2026-12-03.md; his direction is the ruling, CLAUDE.md R20). A ticket the
// Founder approves ("Approve and queue it", TicketIntake::approve), or a person gives to someone (Take it, Move, Give it to
// the Team), is dispatched at once: the Project Manager (8) takes it when nobody has it (a single-owner lock: one UPDATE that
// only takes an empty owner, under a named database lock so two presses never both take it), then runs its Pre-Build Scope
// Gate in code ($0, no AI): the Planning gate (GaugeTasks::gate: a goal, Done when, a decision or "none", someone who has it),
// what the conversation still misses (TicketIntake::stillMissing: "Still missing: nothing"), and the invariants (decisions/
// 0180 §1, §4, §4.1): Tier 1 or 2, no high-risk territory (its Tier 4 review), not a Founder ruling (Tier 5), no real-money
// action, and the release pipeline not paused (the guard STOP, #383; the ADR manager's check, 2026-12-03). All pass:
// Planning → Building by the Project Manager (already set: 0179's "Building: the Project Manager moves tickets by itself",
// 0180's note of 2026-11-26), and it reads "Building · ready to run": no release named, owned by a role, no session working
// it yet (a reading of the one state model, never a stage of its own). Any fails: it stays at Planning and its hold says
// exactly why (the amber badge on its row; a person's fix lifts it).
// The drain (queue_drain_tick, every 10 minutes, live only, $0) checks again each held ticket a role has, and each Planning
// ticket nobody has, at most once an hour (0180 §7: "work any one ticket at most once an hour"), and offers each ready
// ticket to the session manager at most once an hour: GaugeTasks::report carries it to build-requests.json (ready_to_run),
// and a ticket newly ready asks GitHub to write that file at once (AuditClock::dispatch 'gauge-requests'). A ready ticket
// with a fetched batch answer gets a task call: the PM starts a session itself (decisions/0182 §2, release 2, move 923;
// TaskCall). It builds the Task Brief in code, sends a repository_dispatch 'pm-task' to .github/workflows/pm-task.yml, and
// records the call on the ticket. A ready ticket with no answer yet is still offered through build-requests.json.
// The Project Manager owns every ticket from intake to Confirmation (Jason, 2026-12-03); a session that takes one is recorded
// as working it (session), never as its owner; its area role is its lane (setLane, from the page or a "lane" move); and every
// session documents its work back to the ticket (record(): start, end, decisions, questions and answers, files, releases,
// results, the outcome), kept in control_ticket_sessions and its History, for the PM's learning.
// Session silence and incidents (#200 release 2; handoffs/session-jobs/plan-2026-12-03.md, Releases 2 and Incidents, and
// plan-200-r2.md): the drain also returns a claim whose session has been silent on it past SILENT_MINUTES (silence is the one
// thing no event reports, so the drain's watch is its check: decisions/0171's note "the watch stays only for silence"); the
// session is cleared (the PM stays owner), an "end" and an "incident" record say why, and the session manager is told at once
// through build-requests.json ("returned"). A hand-off's spend (its "end" record's context and cost, plan O3) is totalled per
// ticket (spend()). Every rule broken is an "incident" record (rule, who, evidence, action), with its history per rule and per
// session (incidents()), each one's line saying how many came before it.
// Lost task calls and open questions (#1136; handoffs/pipeline-map-2026-12-11.md S4, S6, orders 9 and 11) ride the sweep, which
// the drain's tick and every event already run (R38: no timer of their own): lostCalls() gives a task call with no outcome past
// its kind's minutes plus CADENCE_MIN its machinery outcome (TaskCall::onLost: "call-lost", not counted, one retry, then the
// escalation flow's help request), and TaskCall::answerSweep() answers a planning step's open question by code where it is set,
// else by the role with authority at its tier (only Tier 5 reaches the Founder).
// Every move is the ticket's History; the way back is ✎ Back to Planning, or giving it to someone else. Nothing here spends
// money, moves money or calls an AI (R29, R36).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/PmCommand.php';

final class QueueDispatch
{
    /** The role a dispatched ticket goes to (decisions/0180 §5, row 8: queue order and the Planning gate are its). */
    public const PM_SLUG = 'project-manager';
    /** Each ticket is checked again, and offered again, at most once an hour (the 1-hour per-ticket cadence). */
    public const CADENCE_MIN = 60;
    /** The longest a claim stays silent before it goes back to the queue: 12 hours. P1 returns after 1 hour and P2 after 4
     *  (decisions/0182 Settled 1; PmCommand::stallMinutes, the stall rule's mirror; replaces #287 and #288). */
    public const SILENT_MINUTES = 720;
    /** An incident's rule in plain words for its badge (the UI/UX manager's review, #200 r2): the code stays in its title. */
    public const RULE_WORDS = ['R2' => 'One-copy rule', 'R4' => 'Work-silently rule', 'R6' => 'Hand-off rule', 'R7' => 'End-to-end rule', 'R10' => 'Sync rule', 'R11' => 'Migration rule', 'R20' => 'Asking rule'];
    /** Who the queue's own records are by. */
    public const BY = 'system · the queue';
    /** Words that mean real money would move (CLAUDE.md R29; 0180 §4.1): a person's check, never automatic. */
    public const MONEY_WORDS = '/\b(charge|refund|payout|transfer|invoice|payment|pay out|capture)s?\b/i';
    private static bool $ready = false;

    /** The columns it keeps on a ticket (2026-12-03_queue_dispatch.sql adds them; here where it hasn't run yet). */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        GaugeTasks::ensure($pdo);
        $have = array_flip(array_map('strtolower', array_column($pdo->query("SHOW COLUMNS FROM control_gauge_tasks")->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        foreach (['hold' => "VARCHAR(400) NOT NULL DEFAULT ''", 'hold_at' => 'DATETIME NULL', 'offered_at' => 'DATETIME NULL', 'session' => "VARCHAR(120) NOT NULL DEFAULT ''", 'session_at' => 'DATETIME NULL', 'lane' => "VARCHAR(40) NOT NULL DEFAULT ''"] as $c => $def)
            if (!isset($have[$c])) { try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $def"); } catch (Throwable $x) { error_log('queue dispatch: ' . $x->getMessage()); } }
        self::$ready = true;
    }

    /** The Project Manager as a ticket's owner ("system · Project Manager", TeamRoster::actor). */
    public static function pm(PDO $pdo): string
    {
        try { require_once __DIR__ . '/TeamRoster.php'; $r = TeamRoster::bySlug($pdo, self::PM_SLUG); if ($r && trim((string) $r['name']) !== '') return TeamRoster::actor($r); } catch (Throwable $x) {}
        return 'system · Project Manager';
    }

    /** Is the owner a Team role (a role holds it for the queue), not a person or a session? */
    public static function isRole(string $owner): bool { return str_starts_with($owner, 'system · '); }

    /** Ready to Run: a Work ticket at Building, no release named, held by a role (waiting for a build session to take it). */
    public static function ready(array $r): bool
    {
        return ($r['cleared_at'] ?? null) === null && ($r['undone_at'] ?? null) === null && (string) ($r['ticket'] ?? 'work') === 'work'
            && (string) ($r['stage'] ?? '') === 'building' && trim((string) ($r['rel'] ?? '')) === '' && self::isRole(trim((string) ($r['owner'] ?? '')))
            && trim((string) ($r['session'] ?? '')) === '';   // no build session has taken it yet
    }

    /**
     * The Pre-Build Scope Gate (code, $0): [] when the ticket may leave Planning by itself, else each reason, in words a person
     * acts on. $owner: who will have it (the lock's answer), so "someone to have it" isn't asked when the PM is taking it.
     */
    public static function scope(PDO $pdo, array $r, string $owner = ''): array
    {
        $why = []; $tk = (string) ($r['ticket'] ?? 'work') ?: 'work';
        if ($tk === 'resolution') return ['A Founder ruling (Tier 5): only the Founder decides it (decisions/0180 §3)'];
        if ($tk !== 'work') return ['An Audit ticket moves by its own second look'];
        $gate = GaugeTasks::gate($pdo, $owner !== '' ? ['owner' => $owner] + $r : $r);
        if ($gate) $why[] = 'Still missing: ' . implode(', ', $gate);
        try { require_once __DIR__ . '/TicketIntake.php'; if (class_exists('TicketIntake') && method_exists('TicketIntake', 'stillMissing') && ($m = TicketIntake::stillMissing($pdo, (int) $r['id']))) $why[] = 'Still missing in its conversation: ' . implode(' ', $m); } catch (Throwable $x) {}
        $text = implode("\n", [(string) $r['what'], (string) $r['why'], (string) ($r['goal'] ?? ''), (string) ($r['in_scope'] ?? ''), (string) ($r['done_when'] ?? '')]);
        $tier = isset($r['tier']) && $r['tier'] !== null && $r['tier'] !== '' ? (int) $r['tier'] : 0; $terr = '';
        try { require_once __DIR__ . '/TeamRunner.php'; [$t2, $terr] = TeamRunner::tier($text, TeamRunner::targetsOf('', [], $text)); if ($tier === 0) $tier = $terr !== '' ? 4 : (int) $t2; } catch (Throwable $x) { if ($tier === 0) $tier = 2; }
        $fl = (string) ($r['flag'] ?? '');
        $okd = false; try { $okd = PmCommand::approved($pdo, (int) $r['id']); } catch (Throwable $x) {}
        if ($okd) { /* approved by its approver, or its plan above it (decisions/0182 Settled 3, R3a): the tier holds no more */ }
        elseif ($tier >= 5) $why[] = 'Tier 5: a Founder ruling first (decisions/0180 §3)';
        elseif ($terr !== '' || $tier === 4) $why[] = 'Tier 4 review: it touches ' . (GaugeTasks::BOUNDARIES[$terr ?: $fl] ?? 'a high-risk territory') . ', so an executive reviews it first (decisions/0180 §4)';
        elseif ($tier === 3) $why[] = 'Tier 3: its lane manager triages it first (decisions/0180 §1)';
        if ($fl !== '' && $terr === '') $why[] = 'Its words suggest ' . (GaugeTasks::BOUNDARIES[$fl] ?? $fl) . ': a person checks the flag first (decisions/0180 §4)';
        if (preg_match(self::MONEY_WORDS, $text)) $why[] = 'Real money: a charge, refund or payout keeps its person\'s check (decisions/0180 §4.1, 0178)';
        // the guard STOP (the ADR manager's check, 2026-12-03): the release pipeline's one switch (#383) holds what would move on
        try { require_once __DIR__ . '/Releases.php'; if (class_exists('Releases') && method_exists('Releases', 'held') && ($p = Releases::held($pdo)) !== '') $why[] = 'Guard STOP: ' . $p; } catch (Throwable $x) {}
        return $why;
    }

    /**
     * Dispatch one ticket now (on approval, on being given to someone, or by the drain). Returns ['state' => ready|held|
     * moving|skip, 'hold' => words, 'message' => the line for its toast]. Never throws for a hold: a hold is an answer.
     */
    public static function dispatch(PDO $pdo, int $id, string $by, string $tz = '', bool $take = true): array
    {
        $res = self::gateRun($pdo, $id, $by, $tz, $take);
        if ($res['state'] === 'review') return $res;   // Under review (#618): no agent step either
        if (QueueReview::$applying) return $res;   // the review's apply restocks: its gate only; the Team's backstop picks in item 8's order (#618 release 2)
        self::teamStep($pdo, $id);   // the event (decisions/0182 Settled 1, R38): the ticket's next agent step runs now
        return $res;
    }

    /**
     * A ticket entering Critical, whoever or whatever set it (the Founder's direction, a live alarm, an executive or the code): the
     * Project Manager takes it and its first agent call starts on that same event (#1126; the Founder's ruling, move 10376: "the
     * moment ... I authorize it as critical I dont want any stalls or waiting around actions. The PM should immediately accept a
     * critical ticket and start its processing"; the CEO's correction of ~11:53 UTC: the trigger is the Critical state itself, not
     * the Founder's word or the expedite flag). No drain tick, backstop or timer between (R38): the hourly re-check is cleared, the
     * dispatch runs (the PM's lock and its Pre-Build Scope Gate), and when that leaves no call running, the call its state asks for
     * starts now (TaskCall::forStall: the scope call that fills its decisions, scope and expectations; a gate's own resolving call;
     * at Building its apply). #1200 (moves 10373, 10374): set Critical at 11:48 UTC, its scope call was refused by a stale read of
     * the proving set and nothing tried again for an hour. What happened is recorded on the ticket either way (R26). Never throws.
     */
    public static function onCritical(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        try {
            self::ensure($pdo); self::ensureRecords($pdo);
            $r = GaugeTasks::task($pdo, $id);
            if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null || (string) ($r['level'] ?? '') !== 'critical') return '';
            $pdo->prepare('UPDATE control_gauge_tasks SET hold_at = NULL, offered_at = NULL WHERE id = ?')->execute([$id]);   // no hourly cadence for a Critical
            $d = self::dispatch($pdo, $id, $who, $tz, true);
            $t = GaugeTasks::task($pdo, $id) ?? $r; $why = '';
            if (trim((string) ($t['session'] ?? '')) === '' && ($d['state'] ?? '') !== 'review') {
                try { require_once __DIR__ . '/TaskCall.php'; $why = TaskCall::forStall($pdo, $id); } catch (Throwable $x) { $why = $x->getMessage(); }
                $t = GaugeTasks::task($pdo, $id) ?? $t;
            }
            $sess = trim((string) ($t['session'] ?? '')); $owner = trim((string) ($t['owner'] ?? ''));
            $body = 'Critical: ' . ($owner !== '' ? 'taken at once by ' . $owner : 'nobody has it') . ' (set by ' . $who . '). '
                . ($sess !== '' ? 'Its call is running now: ' . $sess . '.' : 'No call started: ' . ($why !== '' ? $why : (string) ($d['message'] ?? 'no call fits its state')) . '.');
            self::record($pdo, $id, self::pm($pdo), 'decision', mb_substr($body, 0, 1000), 'project-manager');
            return $body;
        } catch (Throwable $x) { error_log('critical #' . $id . ': ' . $x->getMessage()); return 'The Critical dispatch stopped: ' . $x->getMessage(); }
    }

    /** The Team's runner, one step on this one ticket (TeamRunner::onEvent: its switch, lock and once-an-hour rule). Never throws. */
    private static function teamStep(PDO $pdo, int $id, bool $answered = false): void
    {
        try { require_once __DIR__ . '/TeamRunner.php'; TeamRunner::onEvent($pdo, $id, $answered); } catch (Throwable $x) { error_log('team step #' . $id . ': ' . $x->getMessage()); }
    }

    /** dispatch()'s Pre-Build Scope Gate run, before the ticket's agent step. */
    private static function gateRun(PDO $pdo, int $id, string $by, string $tz, bool $take): array
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return ['state' => 'skip', 'hold' => '', 'message' => ''];
        if ((string) ($r['ticket'] ?? 'work') !== 'work' && (string) ($r['ticket'] ?? '') !== '') return ['state' => 'skip', 'hold' => '', 'message' => ''];
        require_once __DIR__ . '/QueueReview.php'; QueueReview::ensure($pdo); $r = GaugeTasks::task($pdo, $id) ?? $r;
        if (QueueReview::paused($r)) return ['state' => 'review', 'hold' => '', 'message' => 'Task #' . $id . ' is under review (' . ((string) $r['review_why'] ?: 'the queue review') . '): it waits for the review.'];   // #618
        if ((int) $pdo->query("SELECT GET_LOCK('wq_dispatch_" . $id . "', 5)")->fetchColumn() !== 1) return ['state' => 'skip', 'hold' => '', 'message' => 'Task #' . $id . ' is being dispatched already.'];
        try {
            $pm = self::pm($pdo);
            if ($take && trim((string) $r['owner']) === '') {   // the single-owner lock: only an empty owner is taken
                $st = $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND owner = '' AND cleared_at IS NULL AND undone_at IS NULL");
                $st->execute([mb_substr($pm, 0, 80), $id]);
                if ($st->rowCount() === 1) ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' dispatched to ' . $pm . ' (' . $by . '): it runs the Pre-Build Scope Gate', $by, '', $tz);
                $r = GaugeTasks::task($pdo, $id);
            }
            $sg = (string) $r['stage'];
            if ($sg === 'building') {   // already past Planning: Ready to Run while a role holds it and no release is named
                self::setHold($pdo, $id, '');
                return self::ready($r) ? ['state' => 'ready', 'hold' => '', 'message' => 'Task #' . $id . ' is Ready to Run: offered to the session manager for a build session.'] : ['state' => 'skip', 'hold' => '', 'message' => ''];
            }
            if ($sg !== 'planning') return ['state' => 'skip', 'hold' => '', 'message' => ''];
            $holds = self::scope($pdo, $r, trim((string) $r['owner']) === '' ? $pm : '');   // nobody has it: the PM would, if its gate passes
            if ($holds) {
                $h = mb_substr(implode(' · ', $holds), 0, 400);
                if ($h !== (string) ($r['hold'] ?? '') && $take) ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' held at Planning: ' . $h, $pm, '', $tz);
                self::setHold($pdo, $id, $h);
                // #628 R3 (help plan G2): the hold is the event for its gate's agent step: the PM's scope call, or the tier's approve call
                try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onHeld($pdo, GaugeTasks::task($pdo, $id) ?? $r, $holds); } catch (Throwable $x) { error_log('gate call #' . $id . ': ' . $x->getMessage()); }
                return ['state' => 'held', 'hold' => $h, 'message' => 'Task #' . $id . ' stays at Planning: ' . $h . '.'];
            }
            if (trim((string) $r['owner']) === '') {   // the drain found it ready but nobody has it: the PM takes it now, under the same lock
                $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND owner = ''")->execute([mb_substr($pm, 0, 80), $id]);
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' dispatched to ' . $pm . ' (' . $by . '): its Pre-Build Scope Gate passes', $by, '', $tz);
            }
            GaugeTasks::move($pdo, $id, 'building', $pm, 'the Pre-Build Scope Gate passed: Tier 1–2, still missing nothing, the pipeline not paused, no Tier 4 or 5 hold, no real money (Jason, 2026-12-03)', $tz);
            self::setHold($pdo, $id, '');
            $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = NULL WHERE id = ?')->execute([$id]);
            $r = GaugeTasks::task($pdo, $id);
            self::offer($pdo, [$r]);
            return ['state' => 'ready', 'hold' => '', 'message' => 'Task #' . $id . ' passed the Pre-Build Scope Gate: Building · ready to run, offered to the session manager for a build session.'];
        } catch (Throwable $x) {
            error_log('queue dispatch #' . $id . ': ' . $x->getMessage());
            self::setHold($pdo, $id, mb_substr('The dispatch stopped: ' . $x->getMessage(), 0, 400));
            return ['state' => 'held', 'hold' => $x->getMessage(), 'message' => 'Task #' . $id . ' stays at Planning: ' . $x->getMessage()];
        } finally { $pdo->query("SELECT RELEASE_LOCK('wq_dispatch_" . $id . "')"); }
    }

    /**
     * Request session (the Work queue's Ready to run, #186): the session manager is asked now for a build session, through
     * build-requests.json's ready_to_run, written at once (R38), not at the hourly offer. Only a Ready to run ticket.
     */
    public static function request(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
        if (!self::ready($r)) throw new RuntimeException('Task #' . $id . ' isn\'t Ready to run: the Project Manager\'s scope gate passes it first' . (trim((string) ($r['hold'] ?? '')) !== '' ? ' (held: ' . trim((string) $r['hold']) . ')' : '') . '.');
        $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = NULL WHERE id = ?')->execute([$id]);
        $n = self::offer($pdo, [GaugeTasks::task($pdo, $id)]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': a build session requested from the session manager', $who, '', $tz);
        return $n ? 'Requested: the session manager is asked for a build session for #' . $id . ' (its list of ready tickets is written now).' : 'Task #' . $id . ' couldn\'t be offered just now: try again in a minute.';
    }

    /** The PM's task call for a ready ticket (TaskCall::onReady): true when one started. */
    private static function taskCall(PDO $pdo, array $r): bool
    {
        try { require_once __DIR__ . '/TaskCall.php'; return TaskCall::onReady($pdo, $r) === ''; } catch (Throwable $x) { error_log('task call #' . (int) $r['id'] . ': ' . $x->getMessage()); return false; }
    }

    /**
     * #151 (Jason, 2026-12-02; decisions/0179 order 4): the untaken Work tickets at Planning whose Pre-Build Scope Gate passes: the
     * Project Manager takes each at the next drain, so this count reads 0 once the drain has run. Counted on the Work queue page.
     */
    public static function untakenPassing(PDO $pdo): int
    {
        try {
            self::ensure($pdo); $n = 0;
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'planning' AND review_at IS NULL AND owner = '' LIMIT 200");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (!self::scope($pdo, $r, self::pm($pdo))) $n++;
            return $n;
        } catch (Throwable $x) { error_log('untaken count: ' . $x->getMessage()); return 0; }
    }

    /** Pure: what a ticket still lacks of its goal and Done when, in words ('' when both are written). */
    public static function missingWords(array $r): string
    {
        $m = []; if (trim((string) ($r['goal'] ?? '')) === '') $m[] = 'a goal'; if (trim((string) ($r['done_when'] ?? '')) === '') $m[] = 'Done when';
        return $m ? 'Still missing: ' . implode(', ', $m) : '';
    }

    /** A ticket that can't be ready to run for a missing goal or Done when carries a hold saying exactly that (the gate's rules unchanged). */
    public static function holdMissing(PDO $pdo, array $r): void
    {
        $h = self::missingWords($r); $cur = (string) ($r['hold'] ?? '');
        if ($h !== '' && $h !== $cur) self::setHold($pdo, (int) $r['id'], $h);
        // #735: recomputed when the item is filled: a "Still missing: …" hold with nothing left missing is cleared, one with less missing is reworded
        elseif ($h === '' && str_starts_with($cur, 'Still missing')) $pdo->prepare('UPDATE control_gauge_tasks SET hold = \'\', hold_at = NULL WHERE id = ?')->execute([(int) $r['id']]);
    }

    private static function setHold(PDO $pdo, int $id, string $h): void
    {
        $pdo->prepare('UPDATE control_gauge_tasks SET hold = ?, hold_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$h, $id]);
    }

    /** Offer Ready to Run tickets to the session manager: offered_at stamped; GitHub asked once to write build-requests.json now. */
    private static function offer(PDO $pdo, array $rows): int
    {
        $n = 0;
        foreach ($rows as $r) { if (!$r || !self::ready($r)) continue;
            if (self::taskCall($pdo, $r)) { $n++; continue; }   // a fetched batch answer: the PM called a session for it now (0182 §2)
            $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $r['id']]); $n++; }
        if ($n) { try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'queue'); if ($w !== '') error_log('queue offer: ' . $w); } catch (Throwable $x) { error_log('queue offer: ' . $x->getMessage()); } }
        return $n;
    }

    /**
     * The drain (queue_drain_tick, every 10 minutes): held tickets a role has, and Planning tickets nobody has, checked again
     * (at most once an hour each); Ready to Run tickets offered again (at most once an hour each). Lines for its run.
     */
    public static function drain(PDO $pdo): array
    {
        self::ensure($pdo); require_once __DIR__ . '/QueueReview.php'; QueueReview::ensure($pdo);   // #618: a ticket under review is left where it is
        require_once __DIR__ . '/QueueTruth.php'; QueueTruth::ensure($pdo);   // #1136: the drain's order reads expedited_at (an expedited ticket first, then the queue's order)
        if ((int) $pdo->query("SELECT GET_LOCK('queue_drain', 0)")->fetchColumn() !== 1) return ['Another drain is running: this one did nothing.'];
        try {
            $out = []; $moved = 0; $held = 0; $cad = self::CADENCE_MIN;
            // #1136 r11: a ticket releases/proving-set.json names is out of the set's review first, so it is offered below (#373, #374, #379)
            try { if (method_exists('QueueReview', 'liftSet') && ($lift = QueueReview::liftSet($pdo))) { $out[] = 'Back from review (the proving set names them): #' . implode(', #', $lift) . '.';
                $pdo->exec('UPDATE control_gauge_tasks SET offered_at = NULL WHERE id IN (' . implode(',', array_map('intval', $lift)) . ')'); } } catch (Throwable $x) { error_log('proving lift: ' . $x->getMessage()); }
            // #1126 r8: the guard rails swept first (the backstop to a call's outcome and a release's Live event): a pause no longer over, or whose
            // cause closed, lifts and its call is offered before anything else in this run
            try { require_once __DIR__ . '/FlowGuard.php'; if (method_exists('FlowGuard', 'sweep') && ($gl = FlowGuard::sweep($pdo, false))) $out[] = 'Guard rails lifted: ' . implode(', ', $gl) . '.'; } catch (Throwable $x) { error_log('drain guard sweep: ' . $x->getMessage()); }
            // #1126: the Delayed tickets before any other start in this run, the highest priority first, while capacity allows (their wait's end, e.g. a usage hold's reset, is due)
            try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'resumeDelayed')) foreach (TaskCall::resumeDelayed($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('resume delayed: ' . $x->getMessage()); }
            // #2033 r3 (item h): the backstop to a batch's end: an idle Batch lane takes the next draft or scope call while the promotional balance lasts
            try { require_once __DIR__ . '/BatchFeeder.php'; foreach (BatchFeeder::feed($pdo, 'the drain found the Batch lane idle') as $l) $out[] = $l; } catch (Throwable $x) { error_log('batch feeder: ' . $x->getMessage()); }
            // #2067 r4 (result vs time, Jason's moves 14102 and 14104): every open ticket's expected time kept current; one past it with no move is
            // recorded once and acted on, and the PM kicked (ExpectedTime::check). Before resume(), so its kick is the run this slot asks
            try { require_once __DIR__ . '/ExpectedTime.php'; foreach (ExpectedTime::check($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('expected time: ' . $x->getMessage()); }
            // #2035 r2: the deciding PM's run that waited for capacity (its wait a state on #2035) starts again once a session may start
            try { require_once __DIR__ . '/DecidingPm.php'; if (($l = DecidingPm::resume($pdo)) !== '') $out[] = $l; } catch (Throwable $x) { error_log('deciding pm resume: ' . $x->getMessage()); }
            // #1136 r11: a failed verify's help request becomes its rework (an apply call with the failure as its brief)
            try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'reworkSweep')) foreach (TaskCall::reworkSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('verify rework: ' . $x->getMessage()); }
            // #1136 r15: a help request left by a call the machinery stopped (files held at send, a stale draft) is answered by code, and the ticket's call starts
            try { if (method_exists('TaskCall', 'helpSweep')) foreach (TaskCall::helpSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('help sweep: ' . $x->getMessage()); }
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'planning' AND review_at IS NULL
                AND (owner = '' OR owner LIKE 'system · %') AND (hold_at IS NULL OR hold_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY expedited_at IS NULL, expedited_at, COALESCE(priority, 4), COALESCE(due_on, DATE(at)), id LIMIT 40");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (str_starts_with((string) ($r['hold'] ?? ''), 'Still missing')) { self::holdMissing($pdo, $r); $r['hold'] = ''; }   // #735: its words read again before the gate
                // nobody has it: checked, and taken only when its gate passes (a hold is shown, nobody's queue changes)
                $d = self::gateRun($pdo, (int) $r['id'], 'the queue\'s drain', '', trim((string) $r['owner']) !== '');   // the drain is the backstop's: team_tick takes the agents' steps, not one per ticket here
                if ($d['state'] === 'ready') { $moved++; $out[] = 'Task #' . $r['id'] . ': Building, Ready to Run.'; } elseif ($d['state'] === 'held') $held++;
            }
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND stage = 'building' AND rel = '' AND review_at IS NULL AND owner LIKE 'system · %'
                AND (offered_at IS NULL OR offered_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY expedited_at IS NULL, expedited_at, COALESCE(priority, 4), COALESCE(due_on, DATE(at)), id LIMIT 40");
            $again = self::offer($pdo, $st->fetchAll(PDO::FETCH_ASSOC));
            if ($again) $out[] = $again . ' Ready to Run ticket' . ($again === 1 ? '' : 's') . ' offered to the session manager (build-requests.json).';
            $left = self::untakenPassing($pdo); if ($left) $out[] = $left . ' untaken at Planning with the gate passing (the next drain takes ' . ($left === 1 ? 'it' : 'them') . ').';
            if ($held) $out[] = $held . ' held at Planning, each with its reason on its row.';
            // #1136: a session's draft still held under the old Founder rule is settled by its tier (queued, or discarded as a duplicate); Tier 5 stays
            try { require_once __DIR__ . '/TicketIntake.php'; if (method_exists('TicketIntake', 'catchUp')) foreach (TicketIntake::catchUp($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('intake catch-up: ' . $x->getMessage()); }
            foreach (self::silent($pdo) as $l) $out[] = $l;
            foreach (self::sweep($pdo) as $l) $out[] = $l;
            try { require_once __DIR__ . '/QueueTruth.php'; foreach (QueueTruth::stallCheck($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('critical stall: ' . $x->getMessage()); }   // a Critical ticket stalled past 1 hour: Jason told (#609)
            // the PM's backstop (decisions/0182 Settled 1) rides the drain until Scheduler holds its own 5-minute job
            try { foreach (PmCommand::backstop($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('pm backstop: ' . $x->getMessage()); }
            return $out ?: ['Nothing to move: no ticket due its hourly check.'];
        } finally { $pdo->query("SELECT RELEASE_LOCK('queue_drain')"); }
    }

    // ---- the sessions on a ticket (Jason, 2026-12-03, through the CEO: "Every session is documented back to its ticket"; "the
    // Project Manager is assigned on every ticket") -------------------------------------------------------------------------
    /** What a session records on a ticket: kind => its words in the History. */
    public const RECORD_KINDS = ['start' => 'started work', 'end' => 'finished work', 'decision' => 'decided', 'question' => 'asked', 'answer' => 'answered',
        'files' => 'claimed files', 'release' => 'sent a release', 'result' => 'reported a result', 'outcome' => 'recorded the outcome',
        'incident' => 'recorded an incident'];   // a rule broken (#200 r2): its rule and who in their own columns, for the history

    /** The table of session records (2026-12-03_queue_dispatch.sql makes it; here where it hasn't run). */
    public static function ensureRecords(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_ticket_sessions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            session VARCHAR(120) NOT NULL DEFAULT '', role VARCHAR(80) NOT NULL DEFAULT '', kind VARCHAR(12) NOT NULL DEFAULT 'start', body TEXT NULL, answered_at DATETIME NULL,
            KEY task_at (task_id, at), KEY open_q (kind, answered_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // a hand-off's spend and an incident's rule and who (#200 r2): added here, add-only, as ensure() adds the ticket's columns
        static $cols = false; if ($cols) return;
        $have = array_flip(array_map('strtolower', array_column($pdo->query("SHOW COLUMNS FROM control_ticket_sessions")->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        // #2067 r3 (the 5W record, blueprint Step 14): who (who_id), where (stage, link), when (stage_s: seconds into its stage), why (why_ref)
        foreach (['context_k' => 'INT UNSIGNED NULL', 'cost_usd' => 'DECIMAL(9,2) NULL', 'rule' => "VARCHAR(20) NOT NULL DEFAULT ''", 'who_ref' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'who_id' => "VARCHAR(80) NOT NULL DEFAULT ''", 'stage' => "VARCHAR(20) NOT NULL DEFAULT ''", 'stage_s' => 'INT UNSIGNED NULL', 'link' => "VARCHAR(255) NOT NULL DEFAULT ''", 'why_ref' => "VARCHAR(120) NOT NULL DEFAULT ''"] as $c => $def)
            if (!isset($have[$c])) { try { $pdo->exec("ALTER TABLE control_ticket_sessions ADD COLUMN $c $def"); } catch (Throwable $x) { error_log('ticket sessions: ' . $x->getMessage()); } }
        if (!isset($have['rule'])) { try { $pdo->exec('ALTER TABLE control_ticket_sessions ADD KEY rule_at (rule, at)'); } catch (Throwable $x) {} }
        $cols = true;
    }

    /**
     * A session takes a ticket: the Project Manager stays its owner (it has every ticket from intake to Confirmation), the
     * session is recorded as the one working it. A ticket nobody owned gets the PM first (the lock). Returns its line.
     */
    public static function takeBySession(PDO $pdo, int $id, string $session, string $tz = ''): string
    {
        self::ensure($pdo); $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        $pm = self::pm($pdo);
        $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = COALESCE(owner_at, UTC_TIMESTAMP()) WHERE id = ? AND owner = ''")->execute([mb_substr($pm, 0, 80), $id]);
        if ((string) ($r['session'] ?? '') === $session) return 'It\'s already with ' . $session . '.';
        $pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ?')->execute([mb_substr($session, 0, 120), $id]);
        self::record($pdo, $id, $session, 'start', 'took it' . ((string) ($r['session'] ?? '') !== '' ? ' from ' . $r['session'] : ''));
        return 'Working it: ' . $session . ' (the Project Manager stays its owner).';
    }

    /** Set a ticket's area role (its lane, TeamRoster::LANES), from either way in (the page, or a session's "lane" move). */
    public static function setLane(PDO $pdo, int $id, string $lane, string $who, string $tz = ''): string
    {
        self::ensure($pdo); require_once __DIR__ . '/TeamRoster.php';
        if (!in_array($lane, TeamRoster::LANES, true)) throw new RuntimeException('An area role is one of: ' . implode(', ', TeamRoster::LANES) . '.');
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('No open ticket by that id.');
        if ((string) ($r['lane'] ?? '') === $lane) return 'Its area role is ' . TeamRoster::laneName($pdo, $lane) . ' already.';
        $pdo->prepare('UPDATE control_gauge_tasks SET lane = ? WHERE id = ?')->execute([$lane, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' area role: ' . ((string) ($r['lane'] ?? '') !== '' ? TeamRoster::laneName($pdo, (string) $r['lane']) . ' → ' : '') . TeamRoster::laneName($pdo, $lane), $who, '', $tz);
        return 'Area role: ' . TeamRoster::laneName($pdo, $lane) . '.';
    }

    /**
     * #2067 r3 (blueprint Step 14, "Every ticket records each call's start, decision, question and end, with its role, cost and stage timings";
     * Jason's moves 14096, 14097): a record's who, what, where, when and why, from its writer's words. Pure. $t: its ticket's row (stage,
     * stage_at); $x: what the writer gives (role, who_id, link, why, at, cost_usd, context_k). 'who' (the who_id column): its role and the
     * session, run or call ("Builder · session_…"); the role column keeps the writer's own. The role in 'who': given, else read from the session's name
     * ("Builder (session_…)" -> Builder, "PM task call (…)" -> PM task call, "Project Manager (pm-run …)" -> Project Manager, "system · …" ->
     * system). who_id: the session, run or call it names. link: given, else the body's first URL. why: given, else the body's first rule
     * (R<n>, decisions/NNNN §, 0183 §n, "move N"). at: given when a real past time within 30 days (a move's own time, not when the site read
     * it), else now. Cost: given (any kind), else an outcome's or result's own "cost $N" words (an end's is only
     * what its writer gives: UsageMeter::costs counts an end's cost_usd as spend).
     */
    public static function fiveW(string $session, string $role, string $kind, string $body, array $x = [], array $t = [], int $now = 0): array
    {
        $now = $now ?: time(); $s = trim($session);
        $role = trim((string) ($x['role'] ?? $role)); $given = $role;   // the role column stays the writer's own (readers key on it: 'verifier', 'project-manager')
        if ($role === '') {
            if (str_starts_with($s, 'system · ') || $s === 'the system') $role = 'system';
            elseif (preg_match('/^(.{2,60}?)\s*\((?:session_|pm-run|call |\d+-\d{12})/u', $s, $m)) $role = trim($m[1]);
            elseif ($s !== '' && !str_contains($s, '(')) $role = mb_substr($s, 0, 60);
        }
        $who = trim((string) ($x['who_id'] ?? ''));
        if ($who === '') {
            if (preg_match('/\b(session_[A-Za-z0-9]{6,})\b/', $s, $m)) $who = $m[1];
            elseif (preg_match('/\bpm-run (\d{6,})\b/', $s, $m)) $who = 'pm-run ' . $m[1];
            elseif (preg_match('/\b(\d{1,9}-\d{12})\b/', $s, $m)) $who = 'call ' . $m[1];
            elseif (str_starts_with($s, 'system · ') || $s === 'the system' || $s === 'the queue') $who = 'system';
        }
        $link = trim((string) ($x['link'] ?? ''));
        if ($link === '' && preg_match('~https?://[^\s)<>"\']+~', $body, $m)) $link = rtrim($m[0], '.,;:');
        $why = trim((string) ($x['why'] ?? ''));
        if ($why === '' && preg_match('/\b(?:decisions\/\d{4}(?:\s*§\s*[\d.]+)?|0\d{3}\s*§\s*[\d.]+|R\d{1,2}[a-z]?\b|move \d{3,6}|Jason\'s (?:move|ruling) [^,;)]{1,40})/u', $body, $m)) $why = trim($m[0]);
        $at = $now; $ax = trim((string) ($x['at'] ?? ''));
        if ($ax !== '' && ($u = strtotime(str_ends_with($ax, 'Z') || preg_match('/[+-]\d\d:?\d\d$/', $ax) ? $ax : $ax . ' UTC')) !== false && $u <= $now && $u >= $now - 30 * 86400) $at = $u;
        $cost = isset($x['cost_usd']) && is_numeric($x['cost_usd']) ? round(max(0.0, min(100000.0, (float) $x['cost_usd'])), 2) : null;
        if ($cost === null && in_array($kind, ['outcome', 'result'], true) && preg_match('/\bcost(?:_usd)?:? \$?(\d{1,5}(?:\.\d{1,4})?)\b/i', $body, $m)) $cost = round((float) $m[1], 2);
        $stage = (string) ($t['stage'] ?? ''); $sa = trim((string) ($t['stage_at'] ?? ''));
        $ss = $sa !== '' && ($u = strtotime($sa . ' UTC')) !== false ? max(0, $at - $u) : null;
        $whoAll = trim($role . ($who !== '' && $who !== $role ? ($role !== '' ? ' · ' : '') . $who : ''));
        return ['role' => mb_substr($given, 0, 80), 'who' => mb_substr($whoAll, 0, 80), 'who_id' => mb_substr($who, 0, 80), 'link' => mb_substr($link, 0, 255), 'why_ref' => mb_substr($why, 0, 120),
            'at' => gmdate('Y-m-d H:i:s', $at), 'stage' => mb_substr($stage, 0, 20), 'stage_s' => $ss, 'cost_usd' => $cost];
    }

    /**
     * #2067 r3: the one writer of a ticket's record (who, what, where, when, why: fiveW). record() and every quiet writer (DecidingPm::note,
     * helpRequest and its run questions, QueueReview's results, ExpectedTime's escalation) insert through here, so no record has its own
     * format. It only writes: the History line and the events that follow are the caller's (record() starts them; a quiet note starts none).
     * Returns the record's id.
     */
    public static function insertRecord(PDO $pdo, int $id, string $session, string $kind, string $body, string $role = '', array $x = []): int
    {
        self::ensureRecords($pdo);
        $t = []; try { $st = $pdo->prepare('SELECT stage, stage_at FROM control_gauge_tasks WHERE id = ?'); $st->execute([$id]); $t = $st->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
        $w = self::fiveW($session, $role, $kind, $body, $x, $t);
        $ck = isset($x['context_k']) && is_numeric($x['context_k']) ? max(0, min(100000, (int) $x['context_k'])) : null;
        $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body, context_k, cost_usd, rule, who_ref, who_id, stage, stage_s, link, why_ref) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $w['at'], mb_substr($session, 0, 120), $w['role'], mb_substr($kind, 0, 12), mb_substr($body, 0, 8000), $ck, $w['cost_usd'], mb_substr((string) ($x['rule'] ?? ''), 0, 20), mb_substr((string) ($x['who_ref'] ?? ''), 0, 120),
                $w['who'], $w['stage'], $w['stage_s'], $w['link'], $w['why_ref']]);
        return (int) $pdo->lastInsertId();
    }

    /** One session record on a ticket: kept in its table and as a History line (the PM's learning reads the table). */
    public static function record(PDO $pdo, int $id, string $session, string $kind, string $body, string $role = '', array $x = []): int
    {
        self::ensureRecords($pdo);
        if (!isset(self::RECORD_KINDS[$kind])) throw new RuntimeException('A record is one of: ' . implode(', ', array_keys(self::RECORD_KINDS)) . '.');
        $body = trim($body); if ($body === '') throw new RuntimeException('Say what to record.');
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('No ticket #' . $id . '.');
        // #1114 (Corrections review-unverified-cause): an incident, decision or result that names a cause as fixed cites the record proving it
        if (in_array($kind, ['incident', 'decision', 'result'], true) && $session !== self::BY) { require_once __DIR__ . '/Corrections.php'; if (($why = Corrections::unverifiedCause($body)) !== '') throw new RuntimeException($why); }
        // a hand-off's spend (an "end" record: context in thousands of tokens, cost in US dollars; plan O3) and an incident's rule
        $ck = isset($x['context_k']) && is_numeric($x['context_k']) ? max(0, min(100000, (int) $x['context_k'])) : null;   // any record may carry the session's context (R6's check on each event, #709)
        $cu = isset($x['cost_usd']) && is_numeric($x['cost_usd']) ? round(max(0.0, min(100000.0, (float) $x['cost_usd'])), 2) : null;
        $rule = ''; $ref = '';
        // a correction's error type and the role or step that made it (item 9, #612): checked against the fixed list first
        $etype = trim((string) ($x['etype'] ?? '')); if ($etype !== '') { require_once __DIR__ . '/Corrections.php'; $etype = Corrections::check($etype); }
        if ($kind === 'incident') { $rule = (string) ($x['rule'] ?? (preg_match('/^(R\d{1,2}[a-z]?|0\d{3})\b/', $body, $mm) ? $mm[1] : ''));
            if ($rule === '') throw new RuntimeException('An incident starts with its rule ("R6: …").');
            // who broke it: given, else the words between the rule and the first " · " ("R4: <session> · …"), else the recorder
            $ref = (string) ($x['who'] ?? (preg_match('/^\S+:\s*([^·]{2,120}?)\s*·/u', $body, $mw) ? trim($mw[1]) : $session)); }
        $rid = self::insertRecord($pdo, $id, $session, $kind, $body, $role, ['context_k' => $ck, 'cost_usd' => $cu, 'rule' => $rule, 'who_ref' => $ref] + $x);
        if ($ck !== null && $kind !== 'incident') { try { self::overGuide($pdo, $id, $session, $ck, $cu, $kind); } catch (Throwable $x) { error_log('context guide #' . $id . ': ' . $x->getMessage()); } }
        if ($etype !== '') { try { Corrections::tag($pdo, $rid, $etype, (string) ($x['eby'] ?? '')); } catch (Throwable $e) { error_log('correction type #' . $id . ': ' . $e->getMessage()); } }
        if ($kind === 'answer') $pdo->prepare("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL")->execute([$id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' · ' . $session . ' ' . self::RECORD_KINDS[$kind] . ': ' . mb_strimwidth($body, 0, 300, '…'), $session);
        if (class_exists('DesignGate', false) && method_exists('DesignGate', 'forget')) DesignGate::forget($id);   // #2376: the gate reads this ticket's records again
        // an ADR answer or a tests result can complete a design review: the PM's approval is the site's own then (#200 r2, move 171)
        if (in_array($kind, ['answer', 'result'], true) && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { require_once __DIR__ . '/DesignGate.php'; DesignGate::autoApprove($pdo, $id); } catch (Throwable $x) { error_log('design auto-approve #' . $id . ': ' . $x->getMessage()); } }
        // #2376: a record that completes Planning's ADR check (the ADR manager's decision, answer or result) asks the design gate's next role now (R38)
        if (in_array($kind, ['decision', 'answer', 'result'], true) && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { require_once __DIR__ . '/DesignGate.php'; DesignGate::onAdr($pdo, $id); } catch (Throwable $x) { error_log('design ask #' . $id . ': ' . $x->getMessage()); try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'design-ask-' . $id, 'what' => 'The design gate could not ask the next role on ticket #' . $id, 'component' => 'config/control', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the session manager reads design_due in build-requests.json (it carries who is due) and the IT manager looks at DesignGate::onAdr.'], $pdo); } catch (Throwable $y) {} } }
        // an answer can free a ticket held at Planning (the ADR manager's check, #187): its scope gate runs again at once (R38)
        if ($kind === 'answer' && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { self::dispatch($pdo, $id, $session, '', false); } catch (Throwable $x) {} }
        // a task call's outcome, a fetched batch answer, an answered help request: the PM acts at once (decisions/0182 §2, R38)
        if (in_array($kind, ['outcome', 'result', 'answer', 'decision'], true)) { try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onRecord($pdo, $id, $session, $kind, $body); } catch (Throwable $x) { error_log('task call #' . $id . ': ' . $x->getMessage()); } }
        self::teamStep($pdo, $id, $kind === 'answer');   // a record is an event too: the ticket's next agent step runs now (decisions/0182 release 0)
        // every record is an event for the Project Manager (decisions/0182 Settled 1 and 7, R38)
        try { PmCommand::onEvent($pdo, $id, 'a ' . $kind . ' record'); } catch (Throwable $x) { error_log('pm event #' . $id . ': ' . $x->getMessage()); }
        return $rid;
    }

    /**
     * Record an incident (plan "Incidents"): the rule, who broke it (a session or a release), the ticket, the time (UTC, the
     * record's own), what happened, the evidence link and the action taken; its words end with how many came before it, per
     * rule and per who ("R6's 3rd; this session's 2nd"), so repeats show. Returns the record's id.
     */
    public static function incident(PDO $pdo, int $id, string $rule, string $who, string $what, string $evidence, string $action, string $by = self::BY, string $role = 'the queue'): int
    {
        self::ensureRecords($pdo);
        $code = preg_match('/^(R\d{1,2}[a-z]?|0\d{3})\b/', trim($rule), $mm) ? $mm[1] : mb_substr(trim($rule), 0, 20);   // "R10 (the sync…)" is kept as R10
        $n = function (string $col, string $v) use ($pdo): int { $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'incident' AND $col = ?"); $st->execute([$v]); return (int) $st->fetchColumn() + 1; };
        $ord = fn (int $k) => $k . (($k % 100 >= 11 && $k % 100 <= 13) ? 'th' : ([1 => 'st', 2 => 'nd', 3 => 'rd'][$k % 10] ?? 'th'));
        $body = $rule . ': ' . $who . ' · task #' . $id . ' · ' . gmdate('Y-m-d H:i') . ' UTC · ' . trim($what) . ' · evidence: ' . (trim($evidence) !== '' ? trim($evidence) : 'none') . ' · action: ' . trim($action)
            . ' (' . $code . '\'s ' . $ord($n('rule', $code)) . ' incident; ' . (stripos($who, 'release') === 0 ? 'this release' : 'this session') . '\'s ' . $ord($n('who_ref', $who)) . ').';
        return self::record($pdo, $id, $by, 'incident', $body, $role, ['rule' => $code, 'who' => $who]);
    }

    /**
     * R6's hand-off guide on each event (#709): a record that carries its session's context (thousands of tokens) is checked against
     * the guide (Thresholds handoff_context_k, 200). Past it, one R6 incident per session names the context and the cost so far, and
     * says the session hands off at its next handoff point (never mid-build); an "end" record is the hand-off itself and is never a
     * breach. The session manager is checked the same way as any session. Returns true when this record opened the incident.
     */
    public static function overGuide(PDO $pdo, int $id, string $session, int $contextK, ?float $costUsd = null, string $kind = ''): bool
    {
        if ($kind === 'end' || $session === '' || $session === self::BY) return false;
        require_once __DIR__ . '/Thresholds.php';
        $guide = (int) Thresholds::get($pdo, 'handoff_context_k'); if ($guide <= 0 || $contextK <= $guide) return false;
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'incident' AND rule = 'R6' AND who_ref = ? AND body LIKE '%context guide%' AND at > UTC_TIMESTAMP() - INTERVAL 1 DAY");
        $st->execute([$session]); if ((int) $st->fetchColumn() > 0) return false;   // once per session a day: the repeat is the same breach
        $cost = $costUsd !== null ? ' and $' . number_format($costUsd, 2) . ' so far' : '';
        self::incident($pdo, $id, 'R6', $session, 'context guide: ' . $contextK . 'k past the ' . $guide . 'k guide' . $cost . ' on a ' . $kind . ' record', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'hand off at the next handoff point (release live, synced, claims returned, hand-off file written)');
        return true;
    }

    /** The incidents' history, newest first: all, or one rule's ($rule), or one session's or release's ($who). */
    public static function incidents(PDO $pdo, string $rule = '', string $who = '', int $limit = 100): array
    {
        try { self::ensureRecords($pdo);
            $w = ["kind = 'incident'"]; $a = [];
            if ($rule !== '') { $w[] = 'rule = ?'; $a[] = $rule; } if ($who !== '') { $w[] = 'who_ref = ?'; $a[] = $who; }
            $st = $pdo->prepare('SELECT * FROM control_ticket_sessions WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit))); $st->execute($a);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return []; }
    }

    /** A ticket's sessions' spend from their hand-off records: ['n' => hand-offs with a figure, 'usd' => total, 'peak_k' => largest context]. */
    public static function spend(PDO $pdo, int $id): array
    {
        try { self::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT COUNT(CASE WHEN kind = 'end' THEN 1 END) n, COALESCE(SUM(CASE WHEN kind = 'end' THEN cost_usd END), 0) usd, COALESCE(MAX(context_k), 0) peak FROM control_ticket_sessions WHERE task_id = ? AND (cost_usd IS NOT NULL OR context_k IS NOT NULL)");
            $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            require_once __DIR__ . '/Thresholds.php'; $g = (int) Thresholds::get($pdo, 'handoff_context_k');
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0), 'guide_k' => $g, 'over' => $g > 0 && (int) ($r['peak'] ?? 0) > $g];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0, 'guide_k' => 0, 'over' => false]; }
    }

    /**
     * Session silence (#200 r2): a ticket at Planning or Building whose session has given no sign of work on it (a record, or a
     * move it sent on that ticket; else when it took it) for SILENT_MINUTES, with no release named for it yet, goes back to the
     * queue once: the session is cleared (only if it is still that session), an "end" record and an R6 incident say why, and
     * the session manager is told at once (build-requests.json's "returned"). Lines for the drain's run.
     */
    public static function silent(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); $out = []; $mins = self::SILENT_MINUTES; $p1 = PmCommand::stallMinutes(1); $p2 = PmCommand::stallMinutes(2);
        $hasGit = (bool) $pdo->query("SHOW TABLES LIKE 'control_gauge_task_git'")->fetchColumn();
        $git = $hasGit ? "(SELECT MAX(g.at) FROM control_gauge_task_git g WHERE g.task_id = t.id AND g.session = t.session)" : 'NULL';
        $st = $pdo->query("SELECT t.id, t.priority, t.session, t.session_at, GREATEST(COALESCE(t.session_at, '1970-01-01'), COALESCE((SELECT MAX(s.at) FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session), '1970-01-01'), COALESCE($git, '1970-01-01')) last_sign
            FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = '' AND t.stage IN ('planning', 'building')
            HAVING last_sign < UTC_TIMESTAMP() - INTERVAL (CASE COALESCE(t.priority, 0) WHEN 1 THEN $p1 WHEN 2 THEN $p2 ELSE $mins END) MINUTE ORDER BY t.id LIMIT 40");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?"); $u->execute([$id, $s]);
            if ($u->rowCount() < 1) continue;   // taken or freed meanwhile: nothing to return
            $since = gmdate('M j, H:i', (int) strtotime($r['last_sign'] . ' UTC')) . ' UTC';
            self::record($pdo, $id, self::BY, 'end', 'returned to the queue: ' . $s . ' gave no sign of work on it since ' . $since . ' (' . round(PmCommand::stallMinutes(isset($r['priority']) ? (int) $r['priority'] : null) / 60, 1) . ' hours with no record or move). The Project Manager still owns it; the session manager can start a Builder for it.', 'the queue');
            self::incident($pdo, $id, 'R6', $s, 'silent on its claimed ticket since ' . $since . ' without a hand-off', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'claim returned to the queue; the session manager told');
            $out[] = 'Task #' . $id . ': back to the queue (' . $s . ' silent since ' . $since . ').';
        }
        if ($out) { try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'silent'); if ($w !== '') error_log('queue silent: ' . $w); } catch (Throwable $x) { error_log('queue silent: ' . $x->getMessage()); } }
        return $out;
    }

    /**
     * The queue tells the truth about who is working (Jason, 2026-12-04): on each event and in the 5-minute backstop, a claim whose
     * session has already ended (its last record on the ticket is its own "end": finished or archived) goes back to the queue with an
     * "end" and an R6 incident, so "Working" shows live workers only; an intake draft (Brief) idle over an hour gets a PM chase
     * record, at most one an hour. First (#1136; pipeline map 2026-12-11, orders 11 and 9), a task call with no outcome past its
     * time is given its machinery outcome and its one retry (lostCalls), before the claim rules below could return its claim as a
     * silent session's, and a planning step's open question is answered or sent to its answerer (TaskCall::answerSweep). Safe to
     * run again.
     */
    public static function sweep(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
        foreach (self::lostCalls($pdo) as $l) $out[] = $l;
        try { require_once __DIR__ . '/TaskCall.php'; foreach (TaskCall::answerSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('queue sweep, questions: ' . $x->getMessage()); }
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end'
            AND NOT (t.session LIKE 'PM task call (%' AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = t.id AND o.session = t.session AND o.kind = 'outcome')) ORDER BY t.id LIMIT 40");   // G32 (#1031): a task call's claim is kept past its own 'end' until its outcome (TaskCall::outcome clears it); the no-sign rule below still returns a call that never posts
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?"); $u->execute([$id, $s]);
            if ($u->rowCount() < 1) continue;
            self::record($pdo, $id, self::BY, 'end', 'returned to the queue: ' . $s . ' has ended its work on it, so it is not a live worker.', 'the queue');
            self::incident($pdo, $id, 'R6', $s, 'claim held after the session ended', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'claim returned to the queue');
            $out[] = 'Task #' . $id . ': back to the queue (' . $s . ' had ended).';
        }
        // Working only with a live sign (#434): any claim, at any stage or with a release named, with no record, move, git sign or team_runs event inside its stall time goes back.
        $hasGit = (bool) $pdo->query("SHOW TABLES LIKE 'control_gauge_task_git'")->fetchColumn();
        $hasRuns = (bool) $pdo->query("SHOW TABLES LIKE 'team_runs'")->fetchColumn();
        $git = $hasGit ? "(SELECT MAX(g.at) FROM control_gauge_task_git g WHERE g.task_id = t.id AND g.session = t.session)" : 'NULL';
        $run = $hasRuns ? "(SELECT MAX(r.at) FROM team_runs r WHERE r.task_id = t.id)" : 'NULL';
        $st = $pdo->query("SELECT t.id, t.priority, t.session, GREATEST(COALESCE(t.session_at, '1970-01-01'), COALESCE((SELECT MAX(s.at) FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session AND s.kind <> 'incident'), '1970-01-01'), COALESCE($git, '1970-01-01'), COALESCE($run, '1970-01-01')) last_sign
            FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> ''
            HAVING last_sign < UTC_TIMESTAMP() - INTERVAL " . max(60, PmCommand::stallMinutes(null)) . " MINUTE ORDER BY t.id LIMIT 60");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?"); $u->execute([$id, $s]);
            if ($u->rowCount() < 1) continue;
            $since = gmdate('M j, H:i', (int) strtotime($r['last_sign'] . ' UTC')) . ' UTC';
            self::record($pdo, $id, self::BY, 'end', 'returned to the queue: ' . $s . ' shows no sign of work (record, move, step or call) since ' . $since . ', so it is not a live worker.', 'the queue');
            self::incident($pdo, $id, 'R6', $s, 'claim held with no sign of work since ' . $since, 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'claim returned to the queue');
            $out[] = 'Task #' . $id . ': back to the queue (' . $s . ' no sign since ' . $since . ').';
        }
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
            AND GREATEST(t.at, COALESCE((SELECT MAX(s.at) FROM control_ticket_sessions s WHERE s.task_id = t.id), '1970-01-01')) < UTC_TIMESTAMP() - INTERVAL 1 HOUR ORDER BY t.id LIMIT 40");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            self::record($pdo, (int) $id, self::BY, 'question', 'Chase: this intake draft has sat untouched for over an hour. The Project Manager asks whoever filed it to finish and send its brief, or withdraw it.', 'the Project Manager');
            $out[] = 'Task #' . $id . ': intake draft chased.';
        }
        return $out;
    }

    private static bool $losing = false;
    /**
     * Minutes after which a call that recorded nothing at all (not even its start) is lost (#1136 r6). A call's start record reaches
     * the site within a few minutes (queue.py's move on main, the queue ping); #222's and #224's apply calls, sent at 22:35 UTC while
     * pm-task.yml was off, never ran, and held both tickets until the outcome margin ran out at 00:20 (105 minutes). Not set in a
     * decision: 20 minutes covers a runner's queue and the queue pull (every 10 minutes) twice over. Undo: set it to the kinds' minutes.
     */
    public const UNSTARTED_MIN = 20;

    /**
     * Lost task calls (#1136; handoffs/pipeline-map-2026-12-11.md S4, order 11): a "Called a task session (<kind>, call <call>)"
     * on an open ticket, the ticket's latest call of that kind, with no outcome record from that call and no call-lost mark,
     * older than its kind's minutes (TaskCall::KINDS, the job's own timeout in pm-task.yml) plus a margin. No margin is set in a
     * decision: CADENCE_MIN is reused (decisions/0180 §7's "work any one ticket at most once an hour"), which covers the report
     * job (5 minutes) and the queue pull that carries the outcome (every 10 minutes). TaskCall::onLost marks it (the machinery's,
     * not counted), returns its claim and starts that kind once more; a call older than the stall time
     * (PmCommand::STALL_MAX_MINUTES: its claim went back under the rules below before this was built) is marked, so it no longer
     * counts as the ticket's call, and left to the ticket's next event. On the sweep (the drain's tick and every event): no timer
     * of its own (R38). Lines for the run. Never throws.
     */
    public static function lostCalls(PDO $pdo, int $limit = 40): array
    {
        if (self::$losing) return [];
        self::$losing = true; $out = [];
        try {
            require_once __DIR__ . '/TaskCall.php';
            if (!TaskCall::on($pdo)) return [];
            $margin = self::CADENCE_MIN; $least = min(self::UNSTARTED_MIN, min(array_map(fn ($k) => (int) $k[1], TaskCall::KINDS)) + $margin); $stall = PmCommand::STALL_MAX_MINUTES;
            $call = "SUBSTRING_INDEX(SUBSTRING_INDEX(c.body, ', call ', -1), ')', 1)"; $kind = "SUBSTRING_INDEX(SUBSTRING(c.body, 24), ',', 1)";
            $st = $pdo->query("SELECT c.task_id, c.body, TIMESTAMPDIFF(MINUTE, c.at, UTC_TIMESTAMP()) age,
                EXISTS (SELECT 1 FROM control_ticket_sessions s WHERE s.task_id = c.task_id AND s.id > c.id AND s.session = CONCAT('PM task call (', $call, ')')) started
                FROM control_ticket_sessions c
                JOIN control_gauge_tasks t ON t.id = c.task_id AND t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL
                WHERE c.kind = 'decision' AND c.body LIKE 'Called a task session (%' AND c.at < UTC_TIMESTAMP() - INTERVAL $least MINUTE
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = c.task_id AND o.id > c.id AND o.kind = 'outcome' AND o.session = CONCAT('PM task call (', $call, ')'))
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions l WHERE l.task_id = c.task_id AND l.id > c.id AND l.kind = 'incident' AND l.who_ref = CONCAT('PM task call (', $call, ')') AND l.body LIKE '%call-lost%')
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions n WHERE n.task_id = c.task_id AND n.id > c.id AND n.kind = 'decision' AND n.body LIKE CONCAT('Called a task session (', $kind, ', call %'))
                ORDER BY c.id LIMIT " . max(1, min(200, $limit)));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!preg_match('/^Called a task session \(([\w-]+), call ([^\s)]+)\)/', (string) $r['body'], $m) || !isset(TaskCall::KINDS[$m[1]])) continue;
                if (defined('TaskCall::BATCH_LANE') && str_contains((string) $r['body'], TaskCall::BATCH_LANE . ' (')) continue;   // #2032: a Batch-lane call waits on its batch (TaskCall::batchLost), not a run
                $mins = (int) TaskCall::KINDS[$m[1]][1]; $age = (int) $r['age'];
                // a call that recorded nothing never started (#1136 r6): lost after UNSTARTED_MIN, not after its whole limit and margin
                $never = !(int) $r['started'] && $age >= self::UNSTARTED_MIN;
                if (!$never && $age < $mins + $margin) continue;
                try { $l = TaskCall::onLost($pdo, (int) $r['task_id'], $m[1], $m[2], $age, $mins, $margin, $age <= $stall, $never); if ($l !== '') $out[] = $l; }
                catch (Throwable $x) { error_log('lost call #' . $r['task_id'] . ' (' . $m[2] . '): ' . $x->getMessage()); }
            }
        } catch (Throwable $x) { error_log('lost calls: ' . $x->getMessage()); }
        finally { self::$losing = false; }
        return $out;
    }

    /** Claims returned for silence in the last 24 hours, per ticket: id => its line (build-requests.json's "returned"). */
    public static function returns(PDO $pdo): array
    {
        try { self::ensureRecords($pdo); $out = [];
            foreach ($pdo->query("SELECT task_id, at, who_ref FROM control_ticket_sessions WHERE kind = 'incident' AND rule = 'R6' AND session = '" . self::BY . "' AND at > UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $x)
                $out[(int) $x['task_id']] = 'Returned to the queue ' . gmdate('M j, H:i', (int) strtotime($x['at'] . ' UTC')) . ' UTC: ' . $x['who_ref'] . ' was silent on it.';
            return $out;
        } catch (Throwable $x) { return []; }
    }

    /** A ticket's session records, oldest first; open questions: those not answered yet. */
    public static function records(PDO $pdo, int $id): array
    {
        try { self::ensureRecords($pdo); $st = $pdo->prepare('SELECT * FROM control_ticket_sessions WHERE task_id = ? ORDER BY id'); $st->execute([$id]); return $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $x) { return []; }
    }

    /** Open help requests per ticket (a "question" that starts "Help request"): id => [their words], for build-requests.json. */
    public static function openHelp(PDO $pdo): array
    {
        try { self::ensureRecords($pdo); $out = []; foreach ($pdo->query("SELECT task_id, body FROM control_ticket_sessions WHERE kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $x) $out[(int) $x['task_id']][] = mb_substr((string) $x['body'], 0, 2000); return $out; } catch (Throwable $x) { return []; }
    }

    /** Open questions per ticket: id => count (for Needs Founder and Active Now). */
    public static function openQuestions(PDO $pdo): array
    {
        try { self::ensureRecords($pdo); $out = []; foreach ($pdo->query("SELECT task_id, COUNT(*) n FROM control_ticket_sessions WHERE kind = 'question' AND answered_at IS NULL GROUP BY task_id")->fetchAll(PDO::FETCH_ASSOC) as $x) $out[(int) $x['task_id']] = (int) $x['n']; return $out; } catch (Throwable $x) { return []; }
    }

    /** For a row: [the badge's words, its title] when held, or Ready to Run; null otherwise. */
    public static function badge(array $r): ?array
    {
        if (self::ready($r)) return ['Building · ready to run', 'Building, with ' . trim((string) $r['owner']) . ': offered to the session manager for a build session' . (!empty($r['offered_at']) ? ' (last offered ' . gmdate('M j, H:i', (int) strtotime($r['offered_at'] . ' UTC')) . ' UTC)' : '')];
        $h = trim((string) ($r['hold'] ?? ''));
        return $h !== '' && (string) ($r['stage'] ?? '') === 'planning' ? ['Held', $h] : null;
    }
}
