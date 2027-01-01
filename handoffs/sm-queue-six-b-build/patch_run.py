import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()

def rep(old, new, count=1):
    global s
    n = s.count(old)
    if n != count:
        raise SystemExit('expected %d of: %r, found %d' % (count, old[:120], n))
    s = s.replace(old, new)

# A. the sweep's seam (test (c): a freed place goes on its event, never the clock)
rep("""    public static $beforeClaim = null;
""", """    public static $beforeClaim = null;
    /** sm-queue-six-tickets (#407 move 4747, test (c)): tests' seam, called first in sweep(), so a test proves a freed place goes on its event, never the clock. Nothing on the live site. */
    public static $sweepSeam = null;
""")

# B. waiting: a holder with nothing to run gives its place back
rep("""        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);
        return 'waiting';""", """        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);
        self::parkIfIdle($pdo, (int) $ticket['id'], 'its task waits for an event, and nothing else of it is ready to run', $tz);   // sm-queue-six-tickets (#407 move 4747 §3)
        return 'waiting';""")

# C. block's stop branch
rep("""        return 'stopped; ' . self::handOff($pdo, $t, $ticket, $why . ($next !== '' ? ' (suggested: ' . $next . ')' : ''), $tz);
    }""", """        $h = self::handOff($pdo, $t, $ticket, $why . ($next !== '' ? ' (suggested: ' . $next . ')' : ''), $tz);
        self::parkIfIdle($pdo, (int) $ticket['id'], 'its task stopped with its one question, and nothing else of it is ready to run', $tz);   // sm-queue-six-tickets (#407 move 4747 §3): its decide task, if one was made, keeps it
        return 'stopped; ' . $h;
    }""")

# D. noRunner
rep("""        return 'no runner; ' . self::handOff($pdo, $t, $ticket, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')' . ($why !== '' ? ': ' . $why : '') . ($no !== '' ? ', runner ticket ' . $no : ''), $tz, $owner);
    }""", """        $h = self::handOff($pdo, $t, $ticket, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')' . ($why !== '' ? ': ' . $why : '') . ($no !== '' ? ', runner ticket ' . $no : ''), $tz, $owner);
        self::parkIfIdle($pdo, (int) $ticket['id'], 'its task has no runner and asks its one question, and nothing else of it is ready to run', $tz);   // sm-queue-six-tickets (#407 move 4747 §3)
        return 'no runner; ' . $h;
    }""")

# E. sweep
rep("""        $pz = self::pause($pdo); if ($pz !== null && !$pz['allow']) return 0;
        SupportQueue::ensure($pdo);
        // sm-sweep-starve""", """        if (self::$sweepSeam !== null) (self::$sweepSeam)();
        $pz = self::pause($pdo); if ($pz !== null && !$pz['allow']) return 0;
        SupportQueue::ensure($pdo);
        // sm-queue-six-tickets (#407 move 4747 §3): the backstop for a missed release call (counted, so the caller is found and fixed), and a walk
        // owed by a release made inside a transaction that no later event paid
        $idle = self::idleHolders($pdo);
        if (self::$freeOwed) { try { ControlLog::add($pdo, 'control', '', 'Support queue: a place released inside a transaction was filled by the sweep (no later event did; support #407 move 4747 §3)', 'the system'); } catch (Throwable $x) {} self::freed($pdo); }
        // sm-sweep-starve""")
rep("""        $first = self::inFlight($pdo) < self::cap() ? self::startReady($pdo, 0, $limit, true) : 0;
        $rest = $first < $limit ? self::startReady($pdo, 0, $limit - $first, false, true) : 0;
        return $first + $rest + self::codeReady""", """        // sm-queue-six-tickets: the places are tickets (placesHeld); a holder's next task is never held by a full house, so the second pass reaches it
        $first = self::placesHeld($pdo) < self::cap() ? self::startReady($pdo, 0, $limit, true) : 0;
        $rest = $first < $limit ? self::startReady($pdo, 0, $limit - $first, false, true) : 0;
        return $idle + $first + $rest + self::codeReady""")

# F. startReady
rep("""     * and, outside the tests, test tickets' (they start nothing here), so the sweep's $limit is spent on work that can run.
     */
    public static function startReady(PDO $pdo, int $ticket = 0, int $limit = 50, bool $untilFull = false, bool $notInLine = false): int
    {""", """     * and, outside the tests, test tickets' (they start nothing here), so the sweep's $limit is spent on work that can run.
     * sm-queue-six-tickets (#407 move 4747 §5): the tickets holding a place first (ORDER BY k.run_place IS NULL); $untilFull stops once all of
     * RUN_CAP's places are held (placesHeld, tickets), never on tasks; $holders (freed's first pass): only those tickets' tasks, never stopped by a
     * full house (a holder's next task needs no new place; Release & QA move 4840). startReady never grants a place: inPlace does, at the door.
     */
    public static function startReady(PDO $pdo, int $ticket = 0, int $limit = 50, bool $untilFull = false, bool $notInLine = false, bool $holders = false): int
    {
        SupportQueue::ensure($pdo);""")
rep("""AND k.status <> 'Closed' AND k.merged_into IS NULL" . $skip . self::pauseSql('k.id', $pdo) . ($ticket > 0 ? ' AND k.id = ' . $ticket : '') . " ORDER BY k.priority, k.tier DESC, k.due_at, k.id, t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        $n = 0;
        foreach ($ids as $id) { if ($untilFull && self::inFlight($pdo) >= self::cap()) break; self::onTask($pdo, (int) $id); $n++; }""",
"""AND k.status <> 'Closed' AND k.merged_into IS NULL" . $skip . ($holders ? ' AND k.run_place IS NOT NULL' : '') . self::pauseSql('k.id', $pdo) . ($ticket > 0 ? ' AND k.id = ' . $ticket : '') . " ORDER BY k.run_place IS NULL, k.priority, k.tier DESC, k.due_at, k.id, t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        $n = 0;
        foreach ($ids as $id) { if ($untilFull && !$holders && self::placesHeld($pdo) >= self::cap()) break; self::onTask($pdo, (int) $id); $n++; }""")

# G. RUN_CAP's words and PLACE
rep("""     * plan or the AI budget. Code's own $0 checks are never counted or held. The one number for it.
     */
    public const RUN_CAP = 6;""", """     * plan or the AI budget. Code's own $0 checks are never counted or held. The one number for it.
     * sm-queue-six-tickets (Jason, move 4735: "6 tickets at a time should allow for those tickets to be processed completely start to finish and as
     * one is completed the next is pickup by the queue"; the CTO's ruling, moves 4747, 4750, 4758): the unit is the TICKET. A ticket takes one of the
     * RUN_CAP places at its first paid start (inPlace) and keeps it until it is Resolved, Closed, Escalated, Pending or merged (release), or until
     * nothing of it runs or is ready to run (parkIfIdle); its tasks run one at a time while it holds it. A freed place goes to the next ticket in the
     * queue's order (freed's walk, nextInLine). A system Alert needs no place (isAlert).
     */
    public const RUN_CAP = 6;""")
rep("""    /** #399: what a task waiting for one of RUN_CAP's places says (plain words; never "waiting for …", so startReady selects it again). */""",
    """    /** #399: what a task waiting for one of RUN_CAP's places says (plain words; never "waiting for …", so startReady selects it again). Since
     *  sm-queue-six-tickets the places are tickets': the line goes on "N tickets are worked at once … ticket N of M in line". */""")

# M. inFlight is a report
rep("""    /**
     * #399: the runs under way now: Running with its call""", """    /**
     * sm-queue-six-tickets (#407 move 4747 §1): a REPORT only since the places became tickets' (placesHeld is what the cap tests); flightNow still
     * reads it to see that a run ended (the event that starts a holder's next task and the line's walk).
     * #399: the runs under way now: Running with its call""")

# H. inPlace
old_in = s[s.index("    /**\n     * #399: the door of every paid start"):s.index("    /** #399: a held task's next step (kept as it is")]
new_in = r'''    /**
     * #399: the door of every paid start (toSession, which sends to toBatch while the plan is out, and toBuildJob; startTask reaches them only once
     * code can't settle the task). sm-queue-six-tickets (#407 move 4747 §2, revision 2 for Release & QA's No-go 4817): the place is granted here,
     * at the moment a paid task is really sent, and only here, in this order:
     *   1. a restricted ticket goes straight on: its own hold (PRIVATE_HOLD) says why; it is never granted a place and never picked (nextInLine);
     *   2. under one lock (tv-st-cap-), so two processes never both take the last place;
     *   3. a system Alert (isAlert): inside the AI cap (R36), then it starts; no place, never counted (move 4758);
     *   4. a run the plan and the AI budget can't pay for is held (AI_HELD, R36): nothing is granted to it, holder or not;
     *   5. a ticket holding a place runs one paid task at a time: another of its tasks at work (busyTask) holds this one, else it starts;
     *   6. all RUN_CAP places held: in line (PLACE, ticket N of M);
     *   7. a place free and this ticket is freed's pick, or (outside the walk) first in line: the place is granted, one thread line, and it starts
     *      (a start that sends nothing gives it back in the same request: parkIfIdle in block, waiting and noRunner);
     *   8. a place free but another ticket is first: in line (PLACE), then the line's walk (freed) starts from its head, so nobody waits on a head
     *      that can't run and this ticket is reached in the same request unless the places fill first.
     */
    private static function inPlace(PDO $pdo, array $t, array $ticket, callable $start): string
    {
        if ((string) ($ticket['visibility'] ?? 'restricted') !== 'staff') return $start();
        $kid = (int) $ticket['id']; $walk = false;
        $lock = null; $name = "CONCAT('tv-st-cap-', LEFT(MD5(DATABASE()), 12))";
        try { $lock = (string) $pdo->query('SELECT GET_LOCK(' . $name . ', 10)')->fetchColumn(); } catch (Throwable $x) { /* no such lock here (a test's own database) */ }
        try {
            if (self::isAlert($ticket)) {
                if (($why = self::aiHeld($pdo, (string) $t['action'])) !== '') { self::holdAs($pdo, $t, self::AI_HELD . ': ' . $why . '. It starts by itself when either is back (R36: nothing is spent that the budget does not cover).'); return 'held: ' . $why; }
                return $start();   // move 4758: a machinery Alert needs no place and is never counted
            }
            if (($why = self::aiHeld($pdo, (string) $t['action'])) !== '') {
                self::holdAs($pdo, $t, self::AI_HELD . ': ' . $why . '. It starts by itself when either is back (R36: nothing is spent that the budget does not cover).');
                return 'held: ' . $why;
            }
            if (self::holdsPlace($pdo, $kid)) {
                if (($w = self::busyTask($pdo, $kid, (int) $t['id'])) > 0) {
                    self::holdAs($pdo, $t, 'Queued: waits for its ticket\'s task #' . $w . ' (one paid task at a time while it holds its place; support #407, move 4747)');
                    return 'waits for its ticket\'s task #' . $w;
                }
                return $start();
            }
            if ((string) ($ticket['status'] ?? '') === 'Escalated' && stripos((string) $t['task'], 'Answer the escalation') !== 0) {   // builder 2: the line holds an Escalated ticket only for its answer (move 4929); say so, never "the tickets before it"
                self::holdAs($pdo, $t, 'Queued: its ticket is Escalated, so it holds no place: this task runs by itself once the escalation is answered (the ticket\'s "Answer the escalation" task goes first; support #407, moves 4747, 4929).');
                return 'waits for its escalation\'s answer';
            }
            if ($lock === '0') {
                self::holdAs($pdo, $t, self::PLACE . ': ' . self::RUN_CAP . ' tickets are worked at once and another start holds the count now; it starts by itself, in the queue\'s order, as soon as a place is free (support #407, move 4747).');
                return 'in line: another start holds the count';
            }
            $held = self::placesHeld($pdo);
            if ($held >= self::cap()) {
                self::holdAs($pdo, $t, self::PLACE . ': ' . self::RUN_CAP . ' tickets are worked at once, each start to finish, and all ' . self::cap() . ' places are held' . self::lineWords($pdo, $kid) . '; it starts by itself, in the queue\'s order, as soon as a place is free (support #407, move 4747).');
                return 'in line: ' . $held . ' of ' . self::cap() . ' places held';
            }
            if (self::$pick === $kid || (self::$pick === 0 && !self::$freeing && self::nextInLine($pdo) === $kid)) {
                $q = $pdo->prepare('UPDATE support_tickets SET run_place = ? WHERE id = ? AND run_place IS NULL'); $q->execute([self::now(), $kid]);
                if ($q->rowCount() === 1) SupportQueue::line($pdo, $kid, 'action', 'the system', 'Holds one of the ' . self::RUN_CAP . ' places: its tasks run one at a time until it is Resolved, Closed, Escalated or Pending (support #407, move 4747).');
                return $start();
            }
            self::holdAs($pdo, $t, self::PLACE . ': ' . self::RUN_CAP . ' tickets are worked at once, each start to finish; a place is free and the tickets before it in the queue\'s order take it first' . self::lineWords($pdo, $kid) . '; it starts by itself as soon as its turn comes (support #407, move 4747).');
            $walk = !self::$freeing;
        } finally { if ($lock === '1') { try { $pdo->query('SELECT RELEASE_LOCK(' . $name . ')'); } catch (Throwable $x) { /* it ends with the connection */ } } }
        if (!$walk) return 'in line: a ticket before it takes the free place first';
        self::freed($pdo);   // the line's walk, head first, down to this ticket (R38)
        $now = self::task($pdo, (int) $t['id']) ?: $t;
        return (string) $now['call_id'] !== '' || (string) $now['status'] !== 'Queued' ? 'started by the line\'s walk (' . $now['status'] . ')' : 'in line: the tickets before it took the free places';
    }

    /** sm-queue-six-tickets (#407 moves 4750, 4758): a machinery Alert (the system channel's Alert category) needs no place and is never counted. */
    public static function isAlert(array $ticket): bool { return (string) ($ticket['category'] ?? '') === 'Alert' && (string) ($ticket['channel'] ?? '') === 'System'; }

    /** sm-queue-six-tickets (#407 move 4747 §1): the places held now: tickets with run_place set, open, not merged, not an Alert. What RUN_CAP tests. */
    public static function placesHeld(PDO $pdo): int
    {
        SupportQueue::ensure($pdo);
        return (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE run_place IS NOT NULL AND status <> 'Closed' AND merged_into IS NULL AND NOT (category = 'Alert' AND channel = 'System')")->fetchColumn();
    }

    /** sm-queue-six-tickets: the ticket holds a place now (read afresh). */
    private static function holdsPlace(PDO $pdo, int $kid): bool
    {
        $q = $pdo->prepare('SELECT run_place FROM support_tickets WHERE id = ?'); $q->execute([$kid]); $v = $q->fetchColumn();
        return $v !== false && $v !== null;
    }

    /** sm-queue-six-tickets (#407 move 4747 §2): a task of the ticket's own at work: inFlight's terms for one ticket (a build confirmed at Batch is not, #574). */
    private static function holdsWorkSql(PDO $pdo): string
    {
        return "((t.status = 'Running' AND t.call_id <> '' AND t.call_id NOT LIKE 'rel-st%') OR (t.status = 'Queued' AND t.call_id <> '' AND t.call_id NOT LIKE 'rel-st%' AND t.next_step LIKE " . $pdo->quote(self::SENT . '%') . ") OR (t.status = 'Queued' AND t.call_id LIKE 'rel-st%'))";
    }

    /** sm-queue-six-tickets: the id of another of the ticket's tasks at work (holdsWorkSql), else 0. */
    private static function busyTask(PDO $pdo, int $kid, int $not = 0): int
    {
        $q = $pdo->prepare('SELECT t.id FROM support_tasks t WHERE t.ticket_id = ? AND t.id <> ? AND ' . self::holdsWorkSql($pdo) . ' ORDER BY t.id LIMIT 1'); $q->execute([$kid, $not]);
        return (int) $q->fetchColumn();
    }

    /**
     * sm-queue-six-tickets (#407 move 4747 §5): a task that can start now and is not code's own $0 check (so a ticket whose only Queued task is the
     * code-settled Diagnostic or Confirm is never in line): Queued, unsent, not waiting for an event, not AI-held, not a test ticket's hold, not by
     * codeReady's own names; while a pause is on, not one code has already looked at (CODE_TRIED: it waits for its turn). "t" and "k" are bound.
     */
    private static function startableSql(PDO $pdo, bool $paused): string
    {
        return "t.status = 'Queued' AND t.call_id = '' AND t.next_step NOT LIKE 'waiting for %' AND t.next_step NOT LIKE " . $pdo->quote(self::AI_HELD . '%')
            . ($paused ? ' AND t.next_step NOT LIKE ' . $pdo->quote('%' . self::CODE_TRIED . '%') : '')
            . " AND t.next_step NOT LIKE 'Queued: a test ticket%'"
            . " AND NOT (t.action = 'diagnose' AND (t.task LIKE 'ADR check%' OR t.task LIKE 'ADR and duplicate check%' OR (t.task LIKE 'Confirm category%' AND (t.task NOT LIKE '%needs mapping%' OR COALESCE(k.legacy_task_id, 0) > 0))))";   // COALESCE: a new ticket's legacy_task_id is NULL, and NOT (… NULL) would leave its flagged Confirm out of the line (r5h)
    }

    /** sm-queue-six-tickets: the line's SQL (nextInLine's predicate), its tickets in the queue's order. */
    private static function lineSql(PDO $pdo, array $skip = []): string
    {
        $paused = self::pause($pdo) !== null;
        return "SELECT k.id FROM support_tickets k WHERE k.run_place IS NULL AND k.merged_into IS NULL AND k.status NOT IN ('Closed', 'Resolved', 'Escalated', 'Pending')"
            . " AND k.visibility = 'staff' AND NOT (k.category = 'Alert' AND k.channel = 'System')"
            . (getenv('TV_TEST') !== '1' && self::testCol($pdo) ? ' AND k.is_test = 0' : '')
            . self::pauseSql('k.id', $pdo)
            . ($skip ? ' AND k.id NOT IN (' . implode(',', array_map('intval', $skip)) . ')' : '')
            . ' AND EXISTS (SELECT 1 FROM support_tasks t WHERE t.ticket_id = k.id AND ' . self::startableSql($pdo, $paused) . ')'
            . ' ORDER BY k.priority, k.tier DESC, k.due_at, k.id';
    }

    /** sm-queue-six-tickets (#407 move 4747 §5): the next ticket in line for a free place (0: none). $skip: the walk's tickets already tried. */
    public static function nextInLine(PDO $pdo, array $skip = []): int
    {
        SupportQueue::ensure($pdo);
        return (int) $pdo->query(self::lineSql($pdo, $skip) . ' LIMIT 1')->fetchColumn();
    }

    /** sm-queue-six-tickets (admin's test): "; it is ticket N of M in line" for a waiting task's words, '' when it can't be read. */
    private static function lineWords(PDO $pdo, int $kid): string
    {
        try { $ids = array_map('intval', $pdo->query(self::lineSql($pdo) . ' LIMIT 1000')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $x) { return ''; }
        $at = array_search($kid, $ids, true);
        return $at === false ? '' : '; it is ticket ' . ($at + 1) . ' of ' . count($ids) . ' in line';
    }

    /**
     * sm-queue-six-tickets (#407 move 4747 §3): the ticket lets its place go (it is Resolved, Closed, Escalated or Pending, merged, or has nothing
     * to run: parkIfIdle, the backstop): one thread line, and the line's walk (freed, R38) gives the place to the next ticket now. Inside a
     * transaction the column and the line go with the caller's commit and the walk is owed ($freeOwed: the next freed outside one pays it).
     * $line: the thread line in place of the usual one (the backstop's). True when a place was released. Never throws.
     */
    public static function release(PDO $pdo, int $ticket, string $why, string $tz = '', string $line = ''): bool
    {
        try {
            $q = $pdo->prepare('UPDATE support_tickets SET run_place = NULL WHERE id = ? AND run_place IS NOT NULL'); $q->execute([$ticket]);
            if ($q->rowCount() < 1) return false;
            SupportQueue::line($pdo, $ticket, 'action', 'the system', $line !== '' ? $line : 'Its place is free (' . $why . '): the next ticket in line takes it now.', '', '', $tz);
        } catch (Throwable $x) { error_log('support release: ' . $x->getMessage()); return false; }
        if ($pdo->inTransaction()) self::$freeOwed = true;
        else self::freed($pdo);
        return true;
    }

    /** sm-queue-six-tickets (#407 move 4747 §3): a holder with no task at work (busyTask) and none startable lets its place go. */
    public static function parkIfIdle(PDO $pdo, int $ticket, string $why, string $tz = ''): bool
    {
        try {
            if (!self::holdsPlace($pdo, $ticket) || self::busyTask($pdo, $ticket) > 0) return false;
            $q = $pdo->prepare('SELECT COUNT(*) FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.ticket_id = ? AND ' . self::startableSql($pdo, false)); $q->execute([$ticket]);
            if ((int) $q->fetchColumn() > 0) return false;
        } catch (Throwable $x) { error_log('support park: ' . $x->getMessage()); return false; }
        return self::release($pdo, $ticket, $why, $tz);
    }

    /** sm-queue-six-tickets (#407 move 4747 §3): the backstop's minutes: a place held this long with nothing at work or ready is a missed release call. */
    public const HOLD_IDLE_MIN = self::LOST_CALL_MIN;

    /** sm-queue-six-tickets (#407 move 4747 §3): the sweep's backstop: each idle holder past HOLD_IDLE_MIN is released, in words naming the session manager, and counted. */
    public static function idleHolders(PDO $pdo, string $tz = ''): int
    {
        $n = 0;
        try {
            $q = $pdo->prepare('SELECT id, ticket_no FROM support_tickets WHERE run_place IS NOT NULL AND run_place < ? ORDER BY id LIMIT 50'); $q->execute([gmdate('Y-m-d H:i:s', time() - self::HOLD_IDLE_MIN * 60)]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return 0; }
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            try {
                if (self::busyTask($pdo, $id) > 0) continue;
                $q = $pdo->prepare('SELECT COUNT(*) FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.ticket_id = ? AND ' . self::startableSql($pdo, false)); $q->execute([$id]);
                if ((int) $q->fetchColumn() > 0) continue;
            } catch (Throwable $x) { continue; }
            if (!self::release($pdo, $id, 'the backstop', $tz, 'Released by the sweep\'s backstop: it held a place with nothing running for ' . self::HOLD_IDLE_MIN . ' minutes (a missed release call: tell the session manager).')) continue;
            $n++;
            try { ControlLog::add($pdo, 'control', '', 'Support ticket ' . $r['ticket_no'] . ': its place was released by the sweep\'s backstop (a missed release call; support #407 move 4747 §3)', 'the system', '', $tz); } catch (Throwable $x) {}
        }
        return $n;
    }

'''
s = s.replace(old_in, new_in)

# I. freed
old_fr = s[s.index("    /** #399: the guard that keeps a finish event's start from running inside another. */"):s.index("    /** #399: inFlight for a finish event's before-and-after")]
new_fr = r'''    /** #399: the guard that keeps a finish event's start from running inside another. */
    private static bool $freeing = false;
    /** sm-queue-six-tickets (#407 move 4747 §5): the ticket freed's walk is starting now (inPlace grants it the free place); 0 outside the walk. */
    private static int $pick = 0;
    /** sm-queue-six-tickets (#407 move 4747 §3): a place was released inside a transaction, so the walk is owed: the next freed outside one pays it. */
    public static bool $freeOwed = false;

    /**
     * #399 (R38: events, not a timer): a run has ended (its result, a stop, a build job's or a Batch call's answer, a timeout) or a place was let go:
     * sm-queue-six-tickets (#407 move 4747 §5): under the cap lock, (1) the tickets holding a place start their next task (never stopped by a full
     * house, Release & QA move 4840), then (2) the walk: while a place is free, the next ticket in line (nextInLine) is this walk's pick and its
     * tasks are started; a pick whose task takes a place (inPlace) fills it, one settled by code, AI-held or stopped takes none and the next is
     * tried. freed never writes run_place. Not inside a caller's transaction (the owed flag) and never during a full stop. Returns how many tasks
     * were looked at. Never throws.
     */
    public static function freed(PDO $pdo): int
    {
        if (self::$freeing || $pdo->inTransaction()) return 0;
        $lock = null; $name = "CONCAT('tv-st-cap-', LEFT(MD5(DATABASE()), 12))";
        try {
            $pz = self::pause($pdo); if ($pz !== null && !$pz['allow']) return 0;
            self::$freeing = true;
            try { $lock = (string) $pdo->query('SELECT GET_LOCK(' . $name . ', 10)')->fetchColumn(); } catch (Throwable $x) { /* no such lock here (a test's own database) */ }
            if ($lock === '0') return 0;   // another process holds the count: its own walk fills the places
            $n = self::startReady($pdo, 0, 50, false, false, true);   // 1. holders first
            $skip = [];
            while (self::placesHeld($pdo) < self::cap() && count($skip) < 50 && ($k = self::nextInLine($pdo, $skip)) > 0) {   // 2. the walk
                $skip[] = $k; self::$pick = $k;
                try { $n += self::startReady($pdo, $k, 5); } finally { self::$pick = 0; }
            }
            self::$freeOwed = false;
            return $n;
        } catch (Throwable $x) {   // no dead end: one ticket event (a repeat finds the open one); the clock's sweep still starts the next in line
            error_log('support freed: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'support-run-cap-freed', 'what' => 'A finished support run did not start the next in line', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the session manager reads SupportRun::freed\'s error and fixes it (support #399); until then the support queue\'s 5-minute sweep starts the next in line, within the hour.', 'component' => 'support-queue'], $pdo); }
            catch (Throwable $y) { self::$lastError = $y->getMessage(); }
            return 0;
        } finally {
            self::$freeing = false; self::$pick = 0;
            if ($lock === '1') { try { $pdo->query('SELECT RELEASE_LOCK(' . $name . ')'); } catch (Throwable $x) { /* it ends with the connection */ } }
        }
    }

'''
s = s.replace(old_fr, new_fr)

# J. sendBuildJob: confirmed at Batch, the place is free (#574)
rep("""        self::ran($pdo, $ticket);
        return 'build job ' . $call;""", """        self::ran($pdo, $ticket);
        self::parkIfIdle($pdo, (int) $ticket['id'], 'its build job waits at the Batch service, which needs no place (#574)', $tz);   // sm-queue-six-tickets (#407 move 4747 §3)
        return 'build job ' . $call;""")

# K. applyActions pays an owed walk
rep("""        if ($flight > 0 && self::flightNow($pdo) < $flight) self::freed($pdo);   // #399 (R38): a run ended here: the next in line starts now""",
    """        if (($flight > 0 && self::flightNow($pdo) < $flight) || (self::$freeOwed && !$pdo->inTransaction())) self::freed($pdo);   // #399 (R38): a run ended here: the next in line starts now; sm-queue-six-tickets: or a place let go inside a transaction is owed its walk""")

# L. the comment names the test that exists
rep("tools/support-step5-tests/no_dead_ends.php and stop_rule.php check every state's exit.", "tools/support-step5-tests/no_dead_ends.php checks every state's exit.")

# founder_wait (builder 2, session_01CXLi5jxjSAwxtmy4CVDxmN): one paid task at a time: Jason's own answer to a task is never closed by another's result
rep("""        $esc = stripos((string) $t['task'], 'Answer the escalation') === 0;   // the ticket's open question; any other decide task: only the stopped task its words name
        return self::answerOf(""", """        $esc = stripos((string) $t['task'], 'Answer the escalation') === 0;   // the ticket's open question; any other decide task: only the stopped task its words name
        // sm-queue-six-tickets (#407 move 4747 §2.5; founder_wait): one paid task at a time means a brief's task Jason answered can come after another
        // decide task's result; his own answer to this task, still counting, is its own to run with his words, never closed by another's
        $own = self::ownRulings($pdo, (int) $t['ticket_id']);
        foreach ($own as $x) if ($x['brief'] === (int) $t['id'] && self::rulingCounts($pdo, (int) $t['ticket_id'], $own, $x)) return null;
        return self::answerOf(""")

open(p, 'w', encoding='utf-8').write(s)
print('ok')
