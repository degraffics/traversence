PLAN:
- Add app/lib/TaskThread.php: ensure() creates control_gauge_task_posts (CREATE TABLE IF NOT EXISTS, safe twice, not routed through GaugeTasks::ensure); post() refuses an empty body; posts() reads staff posts; thread() merges posts with GaugeTasks::history(), oldest first by time; render() returns the Thread section (data-spell textarea, a Post button, TvAsk-style data attributes, data-tv-time times).
- GaugeTasks::history gives each row kind 'history'; report() adds a per-ticket 'thread' count by calling TaskThread::count, in a try so a failure never breaks health.php.
- control-console.php::tv_cb_wq_page: Thread section last, after tv_cb_wq_runs, via TaskThread::render.
- api.php: 'qpost' added to the existing list; qhistory returns the merged thread (keeping the 'rows' shape the History view reads); qpost posts and answers.
- admin-control.js: a Post click goes through wqpSend, then wqpLoad redraws the section; Enter in the box is not special.
- No migration file: ensure() creates the table. R37: no readonly/enum.
Assumes: a post row stores at (UTC), tz, who, uid, body; history rows' 'at' is UTC text. Assumes the page's body for a closed task still allows posting (posting never changes the ticket).

FILES:
app/lib/TaskThread.php @ new
app/lib/GaugeTasks.php @ b326cc863d8b68c3
app/admin/control-console.php @ 0007816cbe0b09b3
website/admin/api.php @ 71fc0b56aa14d574
website/js/admin-control.js @ f4a3ece201c58bae

CHANGES:
=== app/lib/TaskThread.php ===
<<<<<<< OLD
=======
<?php
// app/lib/TaskThread.php — a ticket's Thread (Work queue phase 2, release 1): staff posts and the ticket's History, one list.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/GaugeTasks.php';

final class TaskThread
{
    private static bool $ready = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_posts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, body TEXT NOT NULL,
            KEY task_at (task_id, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** Add a staff post to a ticket. Refuses an empty body. Returns the new post's id. */
    public static function post(PDO $pdo, int $id, string $body, string $who, int $uid, string $tz = ''): int
    {
        self::ensure($pdo);
        $body = trim(str_replace("\r", '', $body));
        if ($body === '') throw new RuntimeException('Write something to post.');
        if ($who === '') throw new RuntimeException('Only a staff member can post.');
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('That task isn\'t in the queue.');
        $z = preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : '';
        $pdo->prepare('INSERT INTO control_gauge_task_posts (task_id, at, tz, who, uid, body) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)')
            ->execute([$id, $z, mb_substr($who, 0, 80), $uid, mb_substr($body, 0, 8000)]);
        return (int) $pdo->lastInsertId();
    }

    /** The staff posts on a ticket, oldest first. */
    public static function posts(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT at, tz, who, body FROM control_gauge_task_posts WHERE task_id = ? ORDER BY at, id'); $st->execute([$id]);
        return array_map(fn ($r) => ['kind' => 'post', 'at' => (string) $r['at'], 'tz' => (string) $r['tz'], 'who' => (string) $r['who'], 'what' => (string) $r['body']], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Posts and History merged, oldest first. Each row: kind (post|history), at, tz, who, what. */
    public static function thread(PDO $pdo, int $id): array
    {
        $rows = self::posts($pdo, $id);
        foreach (GaugeTasks::history($pdo, $id) as $h)
            $rows[] = ['kind' => 'history', 'at' => (string) $h['at'], 'tz' => (string) $h['tz'], 'who' => (string) $h['who'], 'what' => (string) $h['what']];
        usort($rows, fn ($a, $b) => strcmp($a['at'], $b['at']));
        return $rows;
    }

    /** How many posts and history lines a ticket has (for the health report). Never throws. */
    public static function count(PDO $pdo, int $id): int
    {
        try { return count(self::thread($pdo, $id)); } catch (Throwable $x) { return 0; }
    }

    /** The Thread section for a ticket's page. */
    public static function render(PDO $pdo, int $id, bool $closed): string
    {
        $e = 'tv_w_e';
        $rows = self::thread($pdo, $id);
        $h = '<h4 class="wqp-h">Thread <small>' . count($rows) . ' entr' . (count($rows) === 1 ? 'y' : 'ies') . '</small></h4><ul class="wqp-runs wqp-thread">';
        foreach ($rows as $r) {
            $t = (int) strtotime($r['at'] . ' UTC');
            $h .= '<li class="wqp-run"><p><b>' . $e($r['who'] !== '' ? $r['who'] : 'the system') . '</b> · ' . ($r['kind'] === 'post' ? 'posted' : 'History') . ' · <time datetime="' . $e(gmdate('c', $t)) . '" data-tv-time'
                . ($r['tz'] !== '' ? ' data-tz="' . $e($r['tz']) . '"' : '') . '>' . $e(gmdate('M j, H:i', $t)) . ' UTC</time></p><p>' . nl2br($e($r['what'])) . '</p></li>';
        }
        $h .= '</ul>';
        if ($rows === []) $h .= '<p class="ak-note">Nothing yet. A post here stays with the ticket.</p>';
        return $h . '<form class="wq-form wqp-ef wqp-pform" data-wqp-pform><label>Post to the thread<textarea name="body" rows="3" maxlength="8000" required data-spell></textarea></label>'
            . '<div class="cbg-acts"><button type="submit" class="cbg-b">Post</button></div></form>';
    }
}
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return []; }
    }

    /** The queue's counts for its gauge
=======
            return array_map(fn ($r) => $r + ['kind' => 'history'], $st->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $x) { return []; }
    }

    /** The queue's counts for its gauge
>>>>>>> NEW
<<<<<<< OLD
                    'ticket' => (string) ($r['ticket'] ?? 'work'), 'stage' => (string) ($r['stage'] ?? ''), 'tier' => isset($r['tier']) ? (int) $r['tier'] : null,
=======
                    'thread' => (function () use ($pdo, $r) { try { require_once __DIR__ . '/TaskThread.php'; return TaskThread::count($pdo, (int) $r['id']); } catch (Throwable $x) { return 0; } })(),
                    'ticket' => (string) ($r['ticket'] ?? 'work'), 'stage' => (string) ($r['stage'] ?? ''), 'tier' => isset($r['tier']) ? (int) $r['tier'] : null,
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    // the sessions on it
=======
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    // its Thread, last (Work queue phase 2): staff posts and its History in one list
    try { require_once __DIR__ . '/../lib/TaskThread.php'; $h .= TaskThread::render($pdo, $id, $closed); } catch (Throwable $x) { $h .= '<p data-tv-status="bad" data-tv-label="Couldn\'t read its thread:">' . $e($x->getMessage()) . '</p>'; }
    // the sessions on it
>>>>>>> NEW

=== website/admin/api.php ===
<<<<<<< OLD
'qadd', 'qedit', 'qassign', 'qrelease', 'qwithdraw', 'qhistory', 'qstep',
=======
'qadd', 'qedit', 'qassign', 'qrelease', 'qwithdraw', 'qhistory', 'qpost', 'qstep',
>>>>>>> NEW
<<<<<<< OLD
                    if ($act === 'qhistory') { $rows = GaugeTasks::history($pdo, $tid);
                        Response::success(['rows' => array_map(fn ($r) => ['at' => gmdate('c', (int) strtotime($r['at'] . ' UTC')), 'tz' => (string) $r['tz'], 'what' => (string) $r['what'], 'who' => (string) $r['who']], $rows)]); }
=======
                    if ($act === 'qpost') { require_once __DIR__ . '/../../app/lib/TaskThread.php'; $pid2 = TaskThread::post($pdo, $tid, (string) ($in['body'] ?? ''), $who, $uid, $tz); Response::success(['id' => $pid2, 'message' => 'Posted.']); }
                    if ($act === 'qhistory') { require_once __DIR__ . '/../../app/lib/TaskThread.php'; $rows = TaskThread::thread($pdo, $tid);
                        Response::success(['rows' => array_map(fn ($r) => ['kind' => (string) $r['kind'], 'at' => gmdate('c', (int) strtotime($r['at'] . ' UTC')), 'tz' => (string) $r['tz'], 'what' => (string) $r['what'], 'who' => (string) $r['who']], $rows)]); }
>>>>>>> NEW

=== website/js/admin-control.js ===
<<<<<<< OLD
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
=======
    if (f.hasAttribute('data-wqp-pform')) { wqpSend(btn, { action: 'qpost', id: id, body: f.body.value }, id, '.wqp-pform'); return; }
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
>>>>>>> NEW

QUESTIONS:
