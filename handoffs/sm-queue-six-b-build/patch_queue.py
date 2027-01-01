import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()

def rep(old, new, count=1):
    global s
    n = s.count(old)
    if n != count:
        raise SystemExit('expected %d of: %r, found %d' % (count, old[:120], n))
    s = s.replace(old, new)

# 1. the column and §8's one-time state step, at the end of ensureTaskColumns
rep("""            foreach (self::TASK_STATUS_WAS as $was => $now) $pdo->prepare('UPDATE support_tasks SET status = ? WHERE status = ?')->execute([$now, $was]);
        }
    }
""", """            foreach (self::TASK_STATUS_WAS as $was => $now) $pdo->prepare('UPDATE support_tasks SET status = ? WHERE status = ?')->execute([$now, $was]);
        }
        // sm-queue-six-tickets (#407 move 4747 §1; R34, add-only, guarded, safe twice): the moment a ticket took one of SupportRun::RUN_CAP's places;
        // NULL: it holds none. Then §8's one-time step (placeStep), keyed on its marker, not on the column.
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'run_place'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN run_place DATETIME NULL');
        self::placeStep($pdo);
    }

    /** sm-queue-six-tickets (#407 move 4747 §8): the site_release_settings row that says today's state was moved to ticket-held places (UTC time and counts). */
    public const PLACE_S8_KEY = 'support_run_place_s8';
    /** Tests only: called inside §8's transaction before its writes (a throw there leaves no marker, so the next request runs it). Nothing on the live site. */
    public static $placeSeam = null;

    /**
     * sm-queue-six-tickets (#407 move 4747 §8; data_reason: "tickets worked before the ticket-held place (#407 move 4747 §8)"): once, while
     * site_release_settings has no PLACE_S8_KEY row, in one transaction: each open ticket with a task at work today (SupportRun::inFlight's terms)
     * holds a place from that task's start (all keep theirs, even past RUN_CAP: no run is killed, and nothing more is granted until below it); every
     * other paid task of a ticket with no place, ready to start, waits in line (PLACE); then the marker. Safe twice: the marker, run_place IS NULL
     * and the next_step guards. A failure leaves no marker (the next request runs it) and never breaks the request.
     */
    private static function placeStep(PDO $pdo): void
    {
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $q = $pdo->prepare('SELECT COUNT(*) FROM site_release_settings WHERE k = ?'); $q->execute([self::PLACE_S8_KEY]);
            if ((int) $q->fetchColumn() > 0) return;
        } catch (Throwable $x) { error_log('support place step: ' . $x->getMessage()); return; }
        require_once __DIR__ . '/SupportRun.php';
        $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            if (self::$placeSeam !== null) (self::$placeSeam)($pdo);
            $sent = $pdo->quote(SupportRun::SENT . '%');
            $open = "k.run_place IS NULL AND k.merged_into IS NULL AND k.status NOT IN ('Pending', 'Escalated', 'Resolved', 'Closed') AND NOT (k.category = 'Alert' AND k.channel = 'System')";
            $held = $pdo->exec("UPDATE support_tickets k JOIN (SELECT t.ticket_id, MIN(t.at) AS a FROM support_tasks t WHERE t.call_id <> ''"
                . " AND ((t.call_id NOT LIKE 'rel-st%' AND (t.status = 'Running' OR (t.status = 'Queued' AND t.next_step LIKE " . $sent . "))) OR (t.call_id LIKE 'rel-st%' AND t.status = 'Queued'))"
                . " GROUP BY t.ticket_id) f ON f.ticket_id = k.id SET k.run_place = f.a WHERE " . $open);
            $acts = "'" . implode("', '", array_merge(SupportRun::SESSION_ACTIONS, ['build'])) . "'";
            $line = mb_substr(SupportRun::PLACE . ': ' . SupportRun::RUN_CAP . ' tickets are worked at once, each start to finish; it starts by itself, in the queue\\'s order, as soon as a place is free (support #407, move 4747 §8).', 0, 400);
            $q = $pdo->prepare("UPDATE support_tasks t JOIN support_tickets k ON k.id = t.ticket_id SET t.next_step = ? WHERE " . $open . " AND k.visibility = 'staff'"
                . " AND t.status = 'Queued' AND t.call_id = '' AND t.action IN (" . $acts . ")"
                . " AND t.next_step NOT LIKE 'waiting for %' AND t.next_step NOT LIKE 'after %' AND t.next_step NOT LIKE " . $pdo->quote(SupportRun::AI_HELD . '%') . " AND t.next_step NOT LIKE " . $pdo->quote(SupportRun::PLACE . '%')
                . " AND NOT (t.action = 'diagnose' AND (t.task LIKE 'ADR check%' OR t.task LIKE 'ADR and duplicate check%' OR (t.task LIKE 'Confirm category%' AND (t.task NOT LIKE '%needs mapping%' OR k.legacy_task_id > 0))))");
            $q->execute([$line]); $lined = $q->rowCount();
            $pdo->prepare('INSERT IGNORE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::PLACE_S8_KEY, (string) json_encode(['at' => gmdate('Y-m-d H:i:s') . ' UTC', 'held' => (int) $held, 'in_line' => $lined])]);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); error_log('support place step: ' . $x->getMessage()); }
    }
""")

# 2. merge: the old ticket's place is free after the commit
rep("""        if ((string) ($o['visibility'] ?? 'restricted') !== 'staff') self::publishPrivate($pdo);
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $o['ticket_no'] . ' merged into ' . $n['ticket_no'], $who, '', $tz);""",
"""        if ((string) ($o['visibility'] ?? 'restricted') !== 'staff') self::publishPrivate($pdo);
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $o['ticket_no'] . ' merged into ' . $n['ticket_no'], $who, '', $tz);
        require_once __DIR__ . '/SupportRun.php'; SupportRun::release($pdo, $old, 'it was merged into ' . $n['ticket_no'], $tz);   // sm-queue-six-tickets (#407 move 4747 §3): after the commit, so the next ticket takes it now""")

# 3. after(): Resolved, Closed, Escalated, Pending let the place go
rep("""        if (in_array((string) $res['to'], ['Resolved', 'Closed', 'Pending'], true)) self::passTurn($pdo);   // #2426: its turn is over (last: everything of this move is done)""",
"""        if (in_array((string) $res['to'], ['Resolved', 'Closed', 'Escalated', 'Pending'], true)) { require_once __DIR__ . '/SupportRun.php'; SupportRun::release($pdo, (int) $res['id'], 'it is ' . $res['to'], $tz); }   // sm-queue-six-tickets (#407 move 4747 §3): after the move's commit, so the next ticket in line takes it now
        if (in_array((string) $res['to'], ['Resolved', 'Closed', 'Pending'], true)) self::passTurn($pdo);   // #2426: its turn is over (last: everything of this move is done)""")

open(p, 'w', encoding='utf-8').write(s)
print('ok')
