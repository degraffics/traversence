<?php
/**
 * #2534: how much of the work the site does (Jason, 2026-12-25 ~15:00 UTC: "ensure the site is doing more of the work, so monitoring it
 * and stepping in for machinery fixes is expedited and is the only work that can bypass site functions"; decisions/0184 §8's note, move 22459).
 *
 * For every support ticket, the moves made by the site's own code and agents (the system, task runs, Verify by code, workflows, release
 * jobs, PM task calls, staff on the page) are counted against those made by sessions (a move whose author names a session id): its thread
 * lines (support_thread.agent) and the queue moves on its Work ticket (control_gauge_task_git.session, by legacy_task_id). Success is zero
 * session moves (0184 §8 item 1).
 *
 * A session move on a ticket that isn't machinery work opens a machinery ticket by code (SupportIntake::receive('system', …)), naming the
 * step the site didn't take: one open ticket per ticket, one line per further move, each move once. Machinery work: a ticket the site
 * opened about itself (channel System), or one whose area is an area the site's own failure tickets go to (the intake map's system
 * component table, read at run time, never a hand list). Called after each batch of moves is applied (SupportRun::fromGit,
 * GaugeTasks::fromGit): an event, never a timer (R38). Never throws into its caller. PHP 8.0 (R37).
 */
declare(strict_types=1);

require_once __DIR__ . '/SupportQueue.php';

final class SiteShare
{
    private static bool $ready = false;
    /**
     * FAILURE-IS-A-TICKET: a fault in the count is one System ticket (one per kind of fault while open), with the log line beside it.
     * If the door itself can't open a ticket, the fault is kept and named in the next fault's ticket (the log line stays beside it).
     */
    private static array $held = [];

    public static function ticketEvent(?PDO $pdo, string $where, Throwable $x): void
    {
        error_log('site share (' . $where . '): ' . $x->getMessage());
        try {
            require_once __DIR__ . '/SupportIntake.php';
            SupportIntake::receive('system', ['id' => 'site-share-fault-' . substr(md5($where), 0, 8), 'what' => 'The site share count failed (' . $where . ')',
                'detail' => mb_substr($x->getMessage(), 0, 300) . (self::$held ? '. Earlier faults no ticket could be opened for: ' . implode('; ', array_splice(self::$held, 0)) : '') . '. The moves themselves were applied; only the count and its machinery ticket were skipped. Next: the session manager reads the error and fixes its cause (SiteShare.php); the next batch of moves counts again.',
                'component' => 'support-queue'], $pdo);
        } catch (Throwable $y) { self::$held[] = $where . ': ' . mb_substr($x->getMessage(), 0, 160) . ' (the door: ' . mb_substr($y->getMessage(), 0, 100) . ')'; }   // kept for the next fault's ticket
    }

    public static function reset(): void { self::$ready = false; self::$areas = null; }

    /** Its one table: each session move flagged once (source support|queue, the move's n). Safe twice. */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_share_flags (source VARCHAR(8) NOT NULL, n INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            ticket_id INT UNSIGNED NOT NULL, flag_ticket_id INT UNSIGNED NULL, who VARCHAR(80) NOT NULL DEFAULT '', step VARCHAR(255) NOT NULL DEFAULT '',
            PRIMARY KEY (source, n), KEY ticket (ticket_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** A Claude Code session's name, whatever role it acts as (Rescues::bySession, #2061 r1: the same rule that counts rescues). */
    public static function isSession(string $who): bool { require_once __DIR__ . '/Rescues.php'; return Rescues::bySession($who); }

    /** The areas the site's own failure tickets go to: the values of the system source's component table in the intake map. */
    private static ?array $areas = null;

    public static function machineryAreas(): array
    {
        if (self::$areas !== null) return self::$areas;   // once a request (Tier 4 advisory b, move 22538)
        try {
            require_once __DIR__ . '/SupportIntake.php';
            $sys = (array) (SupportIntake::map()['sources']['system'] ?? []); $a = [];
            foreach ((array) ($sys['fields']['area']['rules'] ?? []) as $r) if (($r['op'] ?? '') === 'table' && is_array($r['table'] ?? null)) $a = array_merge($a, array_map('strval', $r['table']));
            if ((string) ($sys['provisional']['area'] ?? '') !== '') $a[] = (string) $sys['provisional']['area'];   // ADR condition 1 (move 22531)
            return self::$areas = array_values(array_unique($a));
        } catch (Throwable $x) { self::ticketEvent(null, 'machinery areas', $x); }
        return [];
    }

    /**
     * Machinery work (the CTO's Tier IV ruling, move 22539): the site opened it about itself (channel System, so a machinery ticket never opens
     * another), or its area is a machinery area that the site gave it: at the start, or by an author that isn't a session (the site's code,
     * a Project Manager run or task call as the site records them, staff on the page). A session's own area change, whatever role it names,
     * is a counted session move and never exempts its later moves; nor does the area a session named when it opened the ticket (the session door).
     */
    public static function isMachinery(array $t, ?PDO $pdo = null): bool
    {
        if ((string) ($t['channel'] ?? '') === 'System') return true;
        $area = (string) ($t['area'] ?? '');
        if (!in_array($area, self::machineryAreas(), true)) return false;
        if (!$pdo || (int) ($t['id'] ?? 0) < 1) return true;
        $q = $pdo->prepare("SELECT agent, body FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE ? ORDER BY id DESC");
        $q->execute([(int) $t['id'], '%Area %→ ' . $area . '%']);
        $rx = '/(?:^|; )Area .*? → ' . preg_quote($area, '/') . '(?:;|:|$)/u';   // that area exactly, never a longer one starting with it
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (preg_match($rx, (string) $r['body'])) return !self::isSession((string) $r['agent']);
        return strpos((string) ($t['intake_key'] ?? ''), 'session:') !== 0;   // its area from the start, unless a session opened it naming that area (QA, move 22540)
    }

    /** Per ticket: site, session, all, pct (site ÷ all, whole percent; null with no moves). Two grouped queries for a page of tickets. */
    public static function forTickets(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        $out = []; foreach ($ids as $i) $out[$i] = ['site' => 0, 'session' => 0];
        if (!$ids) return [];
        $in = implode(',', $ids);
        try {
            foreach ($pdo->query("SELECT ticket_id, agent AS who, COUNT(*) c FROM support_thread WHERE ticket_id IN ($in) GROUP BY ticket_id, agent")->fetchAll(PDO::FETCH_ASSOC) as $r)
                $out[(int) $r['ticket_id']][self::isSession((string) $r['who']) ? 'session' : 'site'] += (int) $r['c'];
        } catch (Throwable $x) { self::ticketEvent($pdo, 'thread count', $x); }
        try {
            foreach ($pdo->query("SELECT t.id, g.session AS who, COUNT(*) c FROM support_tickets t JOIN control_gauge_task_git g ON g.task_id = t.legacy_task_id
                                  WHERE t.id IN ($in) AND t.legacy_task_id IS NOT NULL GROUP BY t.id, g.session")->fetchAll(PDO::FETCH_ASSOC) as $r)
                $out[(int) $r['id']][self::isSession((string) $r['who']) ? 'session' : 'site'] += (int) $r['c'];
        } catch (Throwable $x) { if (self::hasGit($pdo)) self::ticketEvent($pdo, 'queue move count', $x); }
        foreach ($out as $i => $s) $out[$i] = self::shape($s['site'], $s['session']);
        return $out;
    }

    /** Is the queue's applied-moves table there (GaugeTasks::fromGit makes it)? Where it isn't, there are no queue moves to count. */
    private static function hasGit(PDO $pdo): bool
    {
        try { $q = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_task_git'"); return (int) $q->fetchColumn() > 0; }
        catch (Throwable $x) { return true; }
    }

    private static function shape(int $site, int $ses): array
    {
        $all = $site + $ses;
        return ['site' => $site, 'session' => $ses, 'all' => $all, 'pct' => $all > 0 ? (int) floor(100 * $site / $all) : null];
    }

    /** "Site 12 of 14 moves (85%) · 2 by sessions"; "Site 14 of 14 moves"; "No moves yet". Floor, so 100% means no session move at all. */
    public static function words(array $s): string
    {
        $all = (int) ($s['all'] ?? 0); $ses = (int) ($s['session'] ?? 0);
        if ($all === 0) return 'No moves yet';
        if ($ses === 0) return 'Site ' . $all . ' of ' . $all . ' move' . ($all === 1 ? '' : 's');
        return 'Site ' . (int) $s['site'] . ' of ' . $all . ' moves (' . (int) $s['pct'] . '%) · ' . $ses . ' by session' . ($ses === 1 ? '' : 's');
    }

    /** The words as one muted span for a page (escaped). */
    public static function html(array $s): string
    {
        $t = self::words($s);
        return '<span class="tv-site-share" data-site-share="' . (int) ($s['pct'] ?? -1) . '" title="Moves made by the site\'s own code and agents, against moves made by sessions">' . htmlspecialchars($t, ENT_QUOTES) . '</span>';
    }

    /** The queue's share over the last $hours, and the tickets with session moves (each with its counts and whether it is machinery work). */
    public static function summary(PDO $pdo, int $hours = 24): array
    {
        SupportQueue::ensure($pdo);
        $hours = max(1, min(24 * 90, $hours)); $since = gmdate('Y-m-d H:i:s', time() - 3600 * $hours);
        $site = 0; $ses = 0; $by = [];
        $q = $pdo->prepare("SELECT ticket_id, agent AS who, COUNT(*) c FROM support_thread WHERE at >= ? GROUP BY ticket_id, agent"); $q->execute([$since]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $k = self::isSession((string) $r['who']) ? 'session' : 'site'; $by[(int) $r['ticket_id']][$k] = ($by[(int) $r['ticket_id']][$k] ?? 0) + (int) $r['c']; }
        try {
            $q = $pdo->prepare("SELECT t.id, g.session AS who, COUNT(*) c FROM control_gauge_task_git g JOIN support_tickets t ON t.legacy_task_id = g.task_id WHERE g.at >= ? GROUP BY t.id, g.session"); $q->execute([$since]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $k = self::isSession((string) $r['who']) ? 'session' : 'site'; $by[(int) $r['id']][$k] = ($by[(int) $r['id']][$k] ?? 0) + (int) $r['c']; }
        } catch (Throwable $x) { if (self::hasGit($pdo)) self::ticketEvent($pdo, 'queue move summary', $x); }
        $list = [];
        $ids = array_keys(array_filter($by, fn ($b) => (int) ($b['session'] ?? 0) > 0));
        $rows = [];
        if ($ids) foreach ($pdo->query('SELECT id, ticket_no, channel, area, status, intake_key FROM support_tickets WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int) $r['id']] = $r;
        foreach ($by as $id => $b) {
            $site += (int) ($b['site'] ?? 0); $ses += (int) ($b['session'] ?? 0);
            if ((int) ($b['session'] ?? 0) > 0 && isset($rows[$id])) $list[] = ['id' => $id, 'ticket_no' => (string) $rows[$id]['ticket_no'], 'status' => (string) $rows[$id]['status'],
                'machinery' => self::isMachinery($rows[$id], $pdo)] + self::shape((int) ($b['site'] ?? 0), (int) $b['session']);
        }
        usort($list, fn ($a, $b) => $b['session'] <=> $a['session'] ?: $a['id'] <=> $b['id']);
        return ['hours' => $hours, 'since_utc' => str_replace(' ', 'T', $since) . 'Z', 'words' => self::words(self::shape($site, $ses))] + self::shape($site, $ses) + ['tickets' => $list];
    }

    /**
     * After a batch of moves is applied: each one made with a session id on a support ticket that isn't machinery work opens (or adds to)
     * that ticket's machinery ticket, naming the step the site didn't take. $source 'support' (support-moves.json: ticket, or task) or
     * 'queue' (queue-moves.json: id, the Work ticket, by its support ticket). Returns how many moves it flagged. Never throws.
     */
    public static function afterMoves(PDO $pdo, string $source, array $moves): int
    {
        $flagged = 0;
        try {
            SupportQueue::ensure($pdo); self::ensure($pdo);
            foreach ($moves as $m) {
                if (!is_array($m)) continue;
                $who = trim((string) ($m['session'] ?? '')); $n = (int) ($m['n'] ?? 0);
                if ($n < 1 || !self::isSession($who)) continue;
                if ($source === 'support' && (string) ($m['event'] ?? '') === 'new') continue;   // a session's request is the door's (2026-12-24), not a step
                if ($source === 'queue' && (isset($m['new']) || isset($m['what']))) continue;     // a new Work ticket: no support ticket yet
                if ($source === 'queue') {   // a refused move changed nothing; a move that made the ticket isn't a touch of its work (Rescues::isRescue)
                    $q = $pdo->prepare('SELECT task_id, result FROM control_gauge_task_git WHERE n = ?'); $q->execute([$n]); $g = $q->fetch(PDO::FETCH_ASSOC);
                    require_once __DIR__ . '/Rescues.php';
                    if (!$g || !Rescues::isRescue($who, $g['task_id'] === null ? null : (int) $g['task_id'], (string) $g['result'])) continue;
                } elseif (preg_match('/^refused: /', (string) self::supportResult($pdo, $n))) continue;
                $t = self::ticketOf($pdo, $source, $m);
                if (!$t || self::isMachinery($t, $pdo)) continue;
                [$kind, $step] = self::stepKind($source, $m);
                $ins = $pdo->prepare('INSERT IGNORE INTO site_share_flags (source, n, at, ticket_id, who, step) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?, ?)');
                $ins->execute([$source, $n, (int) $t['id'], mb_substr($who, 0, 80), mb_substr($step, 0, 255)]);
                if ($ins->rowCount() < 1) continue;   // this move was flagged already
                $flagged++;
                $what = 'A session took a step the site should take: ' . $step;
                $detail = ucfirst($source) . ' move ' . $n . ' by ' . $who . ' on ' . $t['ticket_no'] . ' (' . $t['area'] . ', ' . $t['status'] . '), which isn\'t machinery work: ' . $step
                    . '. Next: the site takes this step itself (the code that should have, or a machinery fix), so no session has to (0184 §8, move 22459).';
                require_once __DIR__ . '/SupportIntake.php';
                $r = SupportIntake::receive('system', ['id' => 'site-share-' . $kind, 'what' => $what, 'detail' => $detail, 'component' => 'support-queue'], $pdo, 'Site share (code)');
                $fid = (int) ($r['id'] ?? 0);
                if ($fid > 0) {
                    $pdo->prepare('UPDATE site_share_flags SET flag_ticket_id = ? WHERE source = ? AND n = ?')->execute([$fid, $source, $n]);
                    SupportQueue::line($pdo, $fid, 'action', 'Site share (code)', (empty($r['created']) ? 'Another session move: ' : 'Session move: ') . $detail);   // every ticket it was taken on, named on the thread
                }
            }
        } catch (Throwable $x) { self::ticketEvent($pdo, 'after moves', $x); }
        return $flagged;
    }

    private static function supportResult(PDO $pdo, int $n): string
    {
        $q = $pdo->prepare('SELECT result FROM support_moves_applied WHERE n = ?'); $q->execute([$n]); $r = (string) $q->fetchColumn();
        return (string) preg_replace('/^Support move \d+ \(.*?\): /', '', $r);
    }

    /** The support ticket a move is on: a support move's ticket (or its task's), a queue move's Work ticket's support ticket. */
    private static function ticketOf(PDO $pdo, string $source, array $m): ?array
    {
        if ($source === 'support') {
            $id = (int) ($m['ticket'] ?? 0);
            if ($id < 1 && (int) ($m['task'] ?? 0) > 0) { $q = $pdo->prepare('SELECT ticket_id FROM support_tasks WHERE id = ?'); $q->execute([(int) $m['task']]); $id = (int) $q->fetchColumn(); }
            if ($id < 1 && trim((string) ($m['key'] ?? '')) !== '') { $q = $pdo->prepare('SELECT id FROM support_tickets WHERE intake_key = ? ORDER BY id DESC LIMIT 1'); $q->execute(['session:' . trim((string) $m['key'])]); $id = (int) $q->fetchColumn(); }
            if ($id < 1) return null;
            $q = $pdo->prepare('SELECT id, ticket_no, channel, area, status, intake_key FROM support_tickets WHERE id = ?'); $q->execute([$id]);
        } else {
            $w = (int) ($m['id'] ?? 0); if ($w < 1) return null;
            $q = $pdo->prepare('SELECT id, ticket_no, channel, area, status, intake_key FROM support_tickets WHERE legacy_task_id = ? ORDER BY id LIMIT 1'); $q->execute([$w]);
        }
        $r = $q->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** The step the site didn't take, in words. */
    public static function step(string $source, array $m): string { return self::stepKind($source, $m)[1]; }

    /**
     * [kind, words]: the kind keys the machinery ticket, one open per kind of step (the CTO's Tier 4, move 22538: per step, never per ticket,
     * so a session working many tickets opens one ticket for each step the site didn't take, not a twin of each ticket).
     */
    public static function stepKind(string $source, array $m): array
    {
        $slug = fn (string $s) => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-') ?: 'other';
        $words = self::stepWords($source, $m);
        if ($source === 'support') return [$slug('support-' . ((string) ($m['event'] ?? '') === 'record' ? 'record-' . (string) ($m['kind'] ?? '') : (string) ($m['event'] ?? ''))), $words];
        $r = $m['record'] ?? null;
        if (is_array($r)) return [$slug('queue-' . ((string) ($r['gate'] ?? '') !== '' ? 'gate-' . (string) $r['gate'] : 'record-' . (string) ($r['kind'] ?? ''))), $words];
        foreach (self::QUEUE_KEYS as $k => $w) if (array_key_exists($k, $m)) return [$slug('queue-' . $k), $words];
        return ['queue-other', $words];
    }

    private const QUEUE_KEYS = ['stage' => 'moving the ticket\'s stage', 'take' => 'taking the ticket', 'release' => 'naming or returning its release', 'lane' => 'setting its lane', 'design' => 'a design record',
        'hold' => 'holding the ticket', 'priority' => 'setting its priority', 'expedite' => 'expediting it', 'withdraw' => 'withdrawing it', 'done_when' => 'setting its Done when', 'goal' => 'setting its goal'];

    private static function stepWords(string $source, array $m): string
    {
        if ($source === 'support') {
            $e = (string) ($m['event'] ?? '');
            if ($e === 'record') return 'recording the ticket\'s ' . self::one((string) ($m['kind'] ?? 'record')) . ' by hand';
            $words = ['result' => 'returning a task\'s result', 'started' => 'starting a task\'s run', 'task_done' => 'marking a task done', 'cannot' => 'saying a task can\'t be done',
                      'verify' => 'giving a Verify\'s verdict', 'verify_ticket' => 'reading the Done-when items', 'release_live' => 'saying a release is live'];
            return ($words[$e] ?? 'a move (' . self::one($e) . ')') . ' by hand';
        }
        $r = $m['record'] ?? null;
        if (is_array($r)) {
            if ((string) ($r['gate'] ?? '') !== '') return 'the ' . self::one((string) $r['gate']) . ' gate\'s verdict (' . self::one((string) ($r['verdict'] ?? '')) . ') recorded by hand';
            return 'recording the ticket\'s ' . self::one((string) ($r['kind'] ?? 'record')) . ' by hand';
        }
        foreach (self::QUEUE_KEYS as $k => $w) {
            if (array_key_exists($k, $m)) return $w . ' by hand' . ($k === 'stage' && is_scalar($m[$k]) ? ' (to ' . self::one((string) $m[$k]) . ')' : '');
        }
        return 'a queue move by hand';
    }

    private static function one(string $s): string { return mb_substr(trim((string) preg_replace('/\s+/', ' ', $s)), 0, 60); }
}
