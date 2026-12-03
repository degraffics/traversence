<?php
// app/lib/QueueDispatch.php — the Work queue's push dispatch (Jason, 2026-12-03, "System Control Board & Work Queue Overhaul"
// §1, through the CEO; handoffs/queue-overhaul/frd-2026-12-03.md; his direction is the ruling, CLAUDE.md R20). A ticket the
// Founder approves ("Approve and queue it", TicketIntake::approve), or a person gives to someone (Take it, Move, Give it to
// the Team), is dispatched at once: the Project Manager (8) takes it when nobody has it (a single-owner lock: one UPDATE that
// only takes an empty owner, under a named database lock so two presses never both take it), then runs its Pre-Build Scope
// Gate in code ($0, no AI): the Planning gate (GaugeTasks::gate: a goal, Done when, a decision or "none", someone who has it),
// what the conversation still misses (TicketIntake::stillMissing: "Still missing: nothing"), and the invariants (decisions/
// 0180 §1, §4, §4.1): Tier 1 or 2, no high-risk territory (its Tier 4 review), not a Founder ruling (Tier 5), no guard's check
// open on it, no real-money action. All pass: Planning → Building by the Project Manager, and it is Ready to Run (Building,
// no release named yet, held by a role, not a session: a reading of the one state model, never a stage of its own). Any
// fails: it stays at Planning and its hold says exactly why (the amber badge on its row; a person's fix lifts it).
// The drain (queue_drain_tick, every 10 minutes, live only, $0) checks again each held ticket a role has, and each Planning
// ticket nobody has, at most once an hour (the 1-hour per-ticket cadence), and offers each Ready to Run ticket to the session
// manager at most once an hour: GaugeTasks::report carries it to build-requests.json (ready_to_run), and a ticket newly ready
// asks GitHub to write that file at once (AuditClock::dispatch 'gauge-requests'). The site can't start a Claude session: the
// session manager picks the ticket up from there. Every move is the ticket's History; the way back is ✎ Back to Planning, or
// giving it to someone else. Nothing here spends money, moves money or calls an AI (R29, R36).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';

final class QueueDispatch
{
    /** The role a dispatched ticket goes to (decisions/0180 §5, row 8: queue order and the Planning gate are its). */
    public const PM_SLUG = 'project-manager';
    /** Each ticket is checked again, and offered again, at most once an hour (the 1-hour per-ticket cadence). */
    public const CADENCE_MIN = 60;
    /** The guards whose open check holds a ticket (decisions/0180 §7 guardrails; TeamRunner::STEPS): their proposal unsettled = a STOP. */
    public const GUARD_STEPS = ['schema', 'privacy', 'policy', 'tier4-ops', 'tier4-eng', 'tier4-data', 'tier4-mission', 'tier4-money', 'billing-check'];
    /** Words that mean real money would move (CLAUDE.md R29; 0180 §4.1): a person's check, never automatic. */
    public const MONEY_WORDS = '/\b(charge|refund|payout|transfer|invoice|payment|pay out|capture)s?\b/i';
    private static bool $ready = false;

    /** The columns it keeps on a ticket (2026-12-03_queue_dispatch.sql adds them; here where it hasn't run yet). */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        GaugeTasks::ensure($pdo);
        $have = array_flip(array_map('strtolower', array_column($pdo->query("SHOW COLUMNS FROM control_gauge_tasks")->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        foreach (['hold' => "VARCHAR(400) NOT NULL DEFAULT ''", 'hold_at' => 'DATETIME NULL', 'offered_at' => 'DATETIME NULL'] as $c => $def)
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
            && (string) ($r['stage'] ?? '') === 'building' && trim((string) ($r['rel'] ?? '')) === '' && self::isRole(trim((string) ($r['owner'] ?? '')));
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
        if ($tier >= 5) $why[] = 'Tier 5: a Founder ruling first (decisions/0180 §3)';
        elseif ($terr !== '' || $tier === 4) $why[] = 'Tier 4 review: it touches ' . (GaugeTasks::BOUNDARIES[$terr ?: $fl] ?? 'a high-risk territory') . ', so an executive reviews it first (decisions/0180 §4)';
        elseif ($tier === 3) $why[] = 'Tier 3: its lane manager triages it first (decisions/0180 §1)';
        if ($fl !== '' && $terr === '') $why[] = 'Its words suggest ' . (GaugeTasks::BOUNDARIES[$fl] ?? $fl) . ': a person checks the flag first (decisions/0180 §4)';
        if (preg_match(self::MONEY_WORDS, $text)) $why[] = 'Real money: a charge, refund or payout keeps its person\'s check (decisions/0180 §4.1, 0178)';
        try {
            $st = $pdo->prepare("SELECT step, role, did FROM team_runs WHERE task_id = ? AND state = 'proposed' AND settled_at IS NULL AND step IN ('" . implode("','", self::GUARD_STEPS) . "') ORDER BY id LIMIT 3");
            $st->execute([(int) $r['id']]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) $why[] = 'A guard\'s check is open (' . (string) $g['role'] . ': ' . mb_strimwidth((string) $g['did'], 0, 120, '…') . '): accept or dismiss it on its page';
        } catch (Throwable $x) {}   // no team_runs yet: no guard has spoken
        return $why;
    }

    /**
     * Dispatch one ticket now (on approval, on being given to someone, or by the drain). Returns ['state' => ready|held|
     * moving|skip, 'hold' => words, 'message' => the line for its toast]. Never throws for a hold: a hold is an answer.
     */
    public static function dispatch(PDO $pdo, int $id, string $by, string $tz = '', bool $take = true): array
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return ['state' => 'skip', 'hold' => '', 'message' => ''];
        if ((string) ($r['ticket'] ?? 'work') !== 'work' && (string) ($r['ticket'] ?? '') !== '') return ['state' => 'skip', 'hold' => '', 'message' => ''];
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
                return ['state' => 'held', 'hold' => $h, 'message' => 'Task #' . $id . ' stays at Planning: ' . $h . '.'];
            }
            if (trim((string) $r['owner']) === '') {   // the drain found it ready but nobody has it: the PM takes it now, under the same lock
                $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND owner = ''")->execute([mb_substr($pm, 0, 80), $id]);
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' dispatched to ' . $pm . ' (' . $by . '): its Pre-Build Scope Gate passes', $by, '', $tz);
            }
            GaugeTasks::move($pdo, $id, 'building', $pm, 'the Pre-Build Scope Gate passed: Tier 1–2, still missing nothing, no guard open, no Tier 4 or 5 hold (Jason, 2026-12-03)', $tz);
            self::setHold($pdo, $id, '');
            $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = NULL WHERE id = ?')->execute([$id]);
            $r = GaugeTasks::task($pdo, $id);
            self::offer($pdo, [$r]);
            return ['state' => 'ready', 'hold' => '', 'message' => 'Task #' . $id . ' passed the Pre-Build Scope Gate: Building, Ready to Run, offered to the session manager for a build session.'];
        } catch (Throwable $x) {
            error_log('queue dispatch #' . $id . ': ' . $x->getMessage());
            self::setHold($pdo, $id, mb_substr('The dispatch stopped: ' . $x->getMessage(), 0, 400));
            return ['state' => 'held', 'hold' => $x->getMessage(), 'message' => 'Task #' . $id . ' stays at Planning: ' . $x->getMessage()];
        } finally { $pdo->query("SELECT RELEASE_LOCK('wq_dispatch_" . $id . "')"); }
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
        self::ensure($pdo);
        if ((int) $pdo->query("SELECT GET_LOCK('queue_drain', 0)")->fetchColumn() !== 1) return ['Another drain is running: this one did nothing.'];
        try {
            $out = []; $moved = 0; $held = 0; $cad = self::CADENCE_MIN;
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'planning'
                AND (owner = '' OR owner LIKE 'system · %') AND (hold_at IS NULL OR hold_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY COALESCE(priority, 4), id LIMIT 40");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                // nobody has it: checked, and taken only when its gate passes (a hold is shown, nobody's queue changes)
                $d = self::dispatch($pdo, (int) $r['id'], 'the queue\'s drain', '', trim((string) $r['owner']) !== '');
                if ($d['state'] === 'ready') { $moved++; $out[] = 'Task #' . $r['id'] . ': Building, Ready to Run.'; } elseif ($d['state'] === 'held') $held++;
            }
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND stage = 'building' AND rel = '' AND owner LIKE 'system · %'
                AND (offered_at IS NULL OR offered_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY COALESCE(priority, 4), id LIMIT 40");
            $again = self::offer($pdo, $st->fetchAll(PDO::FETCH_ASSOC));
            if ($again) $out[] = $again . ' Ready to Run ticket' . ($again === 1 ? '' : 's') . ' offered to the session manager (build-requests.json).';
            if ($held) $out[] = $held . ' held at Planning, each with its reason on its row.';
            return $out ?: ['Nothing to move: no ticket due its hourly check.'];
        } finally { $pdo->query("SELECT RELEASE_LOCK('queue_drain')"); }
    }

    /** For a row: [the badge's words, its title] when held, or Ready to Run; null otherwise. */
    public static function badge(array $r): ?array
    {
        if (self::ready($r)) return ['Ready to Run', 'Building, with ' . trim((string) $r['owner']) . ': offered to the session manager for a build session' . (!empty($r['offered_at']) ? ' (last offered ' . gmdate('M j, H:i', (int) strtotime($r['offered_at'] . ' UTC')) . ' UTC)' : '')];
        $h = trim((string) ($r['hold'] ?? ''));
        return $h !== '' && (string) ($r['stage'] ?? '') === 'planning' ? ['Held', $h] : null;
    }
}
