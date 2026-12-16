<?php
// app/lib/TicketGuard.php — a ticket never spawns tickets that clog the queue (#2031; Jason, 2026-12-16: "a ticket should not spawn
// multiple tickets that clog the queue"; the CEO's move 13469). One gate, read by GaugeTasks::add for every ticket the system makes
// (no person's account: uid 0), so no path can go round it:
//   1. A ticket about a ticket (its parent, or "task #N" in its source) never targets a system-made ticket that is itself about a
//      ticket, a guard rail's or this guard's own: no nesting (the 7-deep Unstick → check → Unstick chain, #1136 map S7). The would-be
//      ticket is said on that subject instead, and the caller is told why (RuntimeException "Not opened: …").
//   2. At most one open system ticket per cause: the same path about the same subject is said again on the open ticket ("Seen again"),
//      never a second ticket (done when: "a second trip on the same subject and kind updates the open ticket").
//   3. The growth check (event-driven, on every system ticket, R38): a path opening more than ticket_spawn_hour tickets in an hour is
//      paused and alarmed with ONE ticket for the cause in the COO's lane; while paused, what it would open is said on that ticket and the
//      caller is told "Paused: …". Closing that ticket lifts the pause (Undo: lift()).
// A system state about a ticket (late, stalled, over cost, unstick, check due) is a condition and a record on THAT ticket (FlowGuard,
// FlowMeasures, TeamRunner, BeforeAfter), never a new ticket; this gate is the backstop that holds whatever path forgets.
// decisions/0183 §5 (a trip records why on its ticket and opens a ticket for the cause, pausing only the offender); 0182 Settled 6.
// State: ticket_guard (one row per system-made ticket: its path and subject); site_release_settings 'spawn:<path>' = a paused path.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class TicketGuard
{
    public const BY = 'system · Ticket guard';
    /** Seed: system tickets one path may open in an hour before it is paused (Thresholds ticket_spawn_hour, when set). */
    public const SPAWN_HOUR = 20;
    /** Sources that are a person's own act through a system path (the person's name is the who): never counted as system-made. */
    public const PERSON_SOURCES = ['research/ai-results/618-queue-review/apply.json', 'System Configuration → Team'];
    /** This guard's own flood ticket: never counted, never paused. */
    public const SOURCE = 'The system: the ticket guard (';
    private static bool $ready = false;
    /** Tests: the clock. */
    public static $now = null;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        // the same as app/migrations/2026-12-16_ticket_guard.sql (here too where it hasn't run yet)
        $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_guard (task_id INT UNSIGNED NOT NULL PRIMARY KEY, path VARCHAR(80) NOT NULL, subject INT UNSIGNED NOT NULL DEFAULT 0,
            at DATETIME NOT NULL, KEY path_at (path, at), KEY subject_path (subject, path)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        self::$ready = true;
    }

    private static function now(): int { return self::$now ?? time(); }
    private static function dt(int $t): string { return gmdate('Y-m-d H:i:s', $t); }

    // ---- pure ---------------------------------------------------------------------------------------------------------------------

    /** Who a session's or a task call's queue move is (GaugeTasks::fromGit): a deliberate act on the queue, through its own duplicate check. */
    public const SESSION_WHO = '/\bsession_\w+|^PM task call \(/';

    /** Is a ticket with this source, account and opener system-made (no person's act, no session's queue move)? Pure. */
    public static function systemMade(string $source, int $uid, string $who = ''): bool
    {
        if ($uid !== 0 || preg_match(self::SESSION_WHO, $who)) return false;
        foreach (self::PERSON_SOURCES as $p) if (str_starts_with(trim($source), $p)) return false;
        return true;
    }

    /** The ticket it is about: its parent, else "task #N" in its source; 0 for none. */
    public static function subject(string $source, ?int $parent): int
    {
        if ($parent !== null && $parent > 0) return $parent;
        return preg_match('/\btask #(\d+)/i', $source, $m) ? (int) $m[1] : 0;
    }

    /** The path that makes it: its source up to its first "(", numbers as #, lower case (the Privacy Guards, the system: an alarm …). */
    public static function path(string $source): string
    {
        $p = strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/\d+/', '#', explode('(', $source, 2)[0]))));
        $p = rtrim($p, " :·-");
        return mb_substr($p !== '' ? $p : 'unnamed', 0, 80);
    }

    /** The settings key a paused path holds (40 characters: a hash of the path). */
    public static function key(string $path): string { return 'spawn:' . substr(sha1($path), 0, 20); }

    /** Is this row a ticket about a ticket, or a guard's cause ticket: one no check, Unstick or split may target (no nesting). */
    public static function nests(array $t): bool
    {
        $src = (string) ($t['source'] ?? '');
        if (!self::systemMade($src, (int) ($t['uid'] ?? 0), (string) ($t['who'] ?? ''))) return false;
        if ((string) ($t['ticket'] ?? 'work') === 'audit') return false;   // the audit's own finding: its confirmation is its designed child
        if (preg_match('/\(Audit\)\s*$/', $src)) return false;              // a confirmed audit's Fix ticket is real work
        if (str_starts_with($src, 'The system: a guard rail (') || str_starts_with($src, self::SOURCE)) return true;
        return self::subject($src, isset($t['parent_id']) ? (int) $t['parent_id'] : null) > 0;
    }

    // ---- the gate (GaugeTasks::add) -------------------------------------------------------------------------------------------------

    /**
     * Before a system-made ticket is inserted: 0 to go ahead, else the open ticket that stands for it (said again there). Throws
     * "Not opened: …" when it would nest, "Paused: …" when its path is paused. Only for system-made tickets; a person's never comes here.
     */
    public static function before(PDO $pdo, string $gauge, string $what, string $source, ?int $parent, string $ticket = 'work'): int
    {
        if (!self::systemMade($source, 0) || str_starts_with($source, self::SOURCE)) return 0;
        self::ensure($pdo);
        $path = self::path($source); $subj = self::subject($source, $parent);
        // 3. a paused path: said on its flood ticket, nothing opened
        if ($held = self::paused($pdo, $path)) {
            self::say($pdo, (int) $held['ticket'], 'Held while this path is paused: "' . mb_substr($what, 0, 200) . '"' . ($subj ? ' (about #' . $subj . ')' : '') . '. Nothing was opened.', true);
            throw new RuntimeException('Paused: the ticket guard holds "' . $path . '" (it opened ' . (int) $held['n'] . ' tickets in an hour); said on #' . (int) $held['ticket'] . ' instead (#2031).');
        }
        if ($subj > 0) {
            require_once __DIR__ . '/GaugeTasks.php';
            $s = GaugeTasks::task($pdo, $subj);
            // 1. never about a ticket that is itself about a ticket (Work tickets: a Founder's brief or an audit's confirmation keeps its path)
            if ($s && $ticket === 'work' && self::nests($s)) {
                self::say($pdo, $subj, 'Not opened (#2031: a check, Unstick or split never targets a system-made ticket): "' . mb_substr($what, 0, 200) . '" from ' . $path . '. Its parent\'s own record carries it.', true);
                throw new RuntimeException('Not opened: #' . $subj . ' is a system-made ticket about a ticket; nothing is opened about it (#2031). It is said on #' . $subj . '.');
            }
            // 2. one open per path and subject
            $st = $pdo->prepare('SELECT g.task_id FROM ticket_guard g JOIN control_gauge_tasks t ON t.id = g.task_id WHERE g.subject = ? AND g.path = ? AND t.cleared_at IS NULL AND t.undone_at IS NULL ORDER BY g.task_id LIMIT 1');
            $st->execute([$subj, $path]);
            if ($open = (int) $st->fetchColumn()) {
                self::say($pdo, $open, 'Seen again on #' . $subj . ': "' . mb_substr($what, 0, 200) . '". One open ticket per cause: this one stands (#2031).', true);
                return $open;
            }
        }
        return 0;
    }

    /** After a system-made ticket is inserted: its row, then the growth check on its path (an event, R38). Never throws. */
    public static function opened(PDO $pdo, int $id, string $source, ?int $parent): void
    {
        if (!self::systemMade($source, 0) || str_starts_with($source, self::SOURCE)) return;
        try {
            self::ensure($pdo);
            $path = self::path($source);
            $pdo->prepare('INSERT IGNORE INTO ticket_guard (task_id, path, subject, at) VALUES (?, ?, ?, ?)')->execute([$id, $path, self::subject($source, $parent), self::dt(self::now())]);
            self::growth($pdo, $path);
        } catch (Throwable $x) { error_log('ticket guard #' . $id . ': ' . $x->getMessage()); }
    }

    // ---- the growth check -----------------------------------------------------------------------------------------------------------

    public static function limit(PDO $pdo): int
    {
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'ticket_spawn_hour'); if (is_numeric($v) && (int) $v > 0) return (int) $v; } catch (Throwable $x) {}
        return self::SPAWN_HOUR;
    }

    /** System tickets this path opened in the last hour. */
    public static function count(PDO $pdo, string $path): int
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT COUNT(*) FROM ticket_guard WHERE path = ? AND at > ?'); $st->execute([$path, self::dt(self::now() - 3600)]);
        return (int) $st->fetchColumn();
    }

    /** Over the limit: the path paused, one ticket for the cause in the COO's lane, the alarm logged. Returns the cause ticket (0: not over). */
    public static function growth(PDO $pdo, string $path): int
    {
        if ($held = self::paused($pdo, $path)) return (int) $held['ticket'];
        $n = self::count($pdo, $path); $lim = self::limit($pdo);
        if ($n <= $lim) return 0;
        require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/ControlLog.php';
        $words = 'The path "' . $path . '" opened ' . $n . ' tickets in the last hour, more than ticket_spawn_hour (' . $lim . '). It is paused: what it would open is said on this ticket, nothing more is opened (Jason, 2026-12-16: "a ticket should not spawn multiple tickets that clog the queue"; #2031). Find why it spawns (a state about a ticket belongs on that ticket) and fix it at the cause; closing this ticket lifts the pause.';
        $c = GaugeTasks::add($pdo, 'area:alarms', 'Ticket guard: "' . mb_substr($path, 0, 120) . '" opened ' . $n . ' tickets in an hour', $words, self::SOURCE . self::key($path) . ', #2031)', self::BY, 0);
        try { GaugeTasks::adrAttach($pdo, $c, '0183', self::BY); } catch (Throwable $x) {}
        try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::setLane($pdo, $c, 'project-manager', self::BY); } catch (Throwable $x) {}
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::key($path), json_encode(['path' => $path, 'n' => $n, 'ticket' => $c, 'at' => self::dt(self::now())], JSON_UNESCAPED_UNICODE)]);
        ControlLog::add($pdo, 'control', '', 'Ticket guard tripped: "' . $path . '" opened ' . $n . ' tickets in an hour (limit ' . $lim . '); paused, task #' . $c . ' opened in the project-manager lane (#2031)', self::BY);
        // the alarm is this ticket in area:alarms and the log line: never a ControlAlarms alarm, whose own ticket (SystemTickets) would be a second
        return $c;
    }

    /** The paused path's state, or null; a pause whose ticket closed lifts here (the next ticket goes). */
    public static function paused(PDO $pdo, string $path): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([self::key($path)]);
        $g = json_decode((string) $st->fetchColumn(), true); if (!is_array($g)) return null;
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, (int) ($g['ticket'] ?? 0));
        if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) { self::lift($pdo, $path, 'its ticket #' . (int) ($g['ticket'] ?? 0) . ' closed'); return null; }
        return $g;
    }

    /** The Undo: the path opens tickets again (its count starts over). */
    public static function lift(PDO $pdo, string $path, string $how): bool
    {
        self::ensure($pdo);
        $st = $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?'); $st->execute([self::key($path)]);
        if ($st->rowCount() < 1) return false;
        $pdo->prepare('DELETE FROM ticket_guard WHERE path = ? AND at > ?')->execute([$path, self::dt(self::now() - 3600)]);
        try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Ticket guard lifted on "' . $path . '": ' . $how . ' (#2031)', self::BY); } catch (Throwable $x) {}
        return true;
    }

    /** The paths paused now: path => state. */
    public static function all(PDO $pdo): array
    {
        $out = [];
        try { self::ensure($pdo); foreach ($pdo->query("SELECT v FROM site_release_settings WHERE k LIKE 'spawn:%'")->fetchAll(PDO::FETCH_COLUMN) as $v) { $g = json_decode((string) $v, true); if (is_array($g)) $out[(string) $g['path']] = $g; } }
        catch (Throwable $x) {}
        return $out;
    }

    /** A line on a ticket's record (its History); $once: never the same line twice (a path retried every tick says it once). Never throws. */
    public static function say(PDO $pdo, int $id, string $body, bool $once = false): void
    {
        if ($id <= 0) return;
        try {
            require_once __DIR__ . '/QueueDispatch.php';
            if ($once) { QueueDispatch::ensureRecords($pdo); $st = $pdo->prepare('SELECT 1 FROM control_ticket_sessions WHERE task_id = ? AND body = ? LIMIT 1'); $st->execute([$id, $body]); if ($st->fetchColumn()) return; }
            QueueDispatch::record($pdo, $id, self::BY, 'decision', $body, 'project-manager');
        }
        catch (Throwable $x) { error_log('ticket guard say #' . $id . ': ' . $x->getMessage()); }
    }
}
