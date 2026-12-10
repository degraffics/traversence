PLAN:
Release 1 of phase 2 (Thread section, no AI). Revision 3: the GaugeTasks::report() 'thread' count is dropped (no reader, and two queries per ticket on every build-requests.json write); no TaskThread::count at all.
- app/lib/TaskThread.php (new): ensure() makes control_gauge_task_posts (CREATE TABLE IF NOT EXISTS, safe twice, no migration file); post() refuses an empty body; posts() reads a ticket's staff posts; thread() merges posts with GaugeTasks::history(), oldest first; render() returns the section (data-spell box, TvAsk, data-tv-time).
- GaugeTasks::history gives each row a kind ('log') and an id (for a stable merge); a Thread post's own log line also appears there, so thread() skips history rows whose text starts "Task #N thread post" (the post itself is the entry).
- control-console.php::tv_cb_wq_page: Thread section last, after tv_cb_wq_runs, via TaskThread::render.
- api.php: 'qpost' added to the qhistory in_array list; qhistory returns the merged thread (rows keep at, tz, what, who, and add kind); qpost stores the post and answers with a message.
- admin-control.js: the Post button, via the wqpSend/wqpLoad pattern; the page is read again so the section redraws.
Assumes: $who, $uid, $tz, $in and $tid are in scope at the control branch (as the reviewer confirmed); tv_w_e is loaded in the console; ControlLog::add signature (pdo, kind, proc, what, who, why, tz) as used in GaugeTasks. Posts are the "Thread" entries only; no AI call is made here (R36 not touched). PHP 8.0 compatible. The apply session adds tools/control-board-tests/thread.php and the Design reviewer's look at 1280 and 390.

FILES:
app/lib/TaskThread.php @ new
app/lib/GaugeTasks.php @ 8389b72a85f8104e
app/admin/control-console.php @ 58cd5f8f3ee6191b
website/admin/api.php @ 71fc0b56aa14d574
website/js/admin-control.js @ f4a3ece201c58bae

CHANGES:
=== app/lib/TaskThread.php ===
<<<<<<< OLD
=======
<?php
// app/lib/TaskThread.php: a ticket's Thread (Work queue phase 2, release 1): staff posts and the ticket's History in one
// list, oldest first. No AI here (Ask Claude, Start the build and the Gemini read are follow-ups).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';

final class TaskThread
{
    public const MAX = 4000;
    private static bool $ready = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_posts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, body TEXT NOT NULL,
            KEY task_at (task_id, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** A staff member's post on a ticket. An empty body is refused. Returns the post's id. */
    public static function post(PDO $pdo, int $id, string $body, string $who, int $uid, string $tz = ''): int
    {
        self::ensure($pdo);
        $body = trim(str_replace("\r", '', $body));
        if ($body === '') throw new RuntimeException('Write something to post.');
        if ($who === '') throw new RuntimeException('Only a staff member can post on a ticket.');
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('That task isn\'t in the queue.');
        $tz = preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : '';
        $pdo->prepare('INSERT INTO control_gauge_task_posts (task_id, at, tz, who, uid, body) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)')
            ->execute([$id, $tz, mb_substr($who, 0, 80), $uid, mb_substr($body, 0, self::MAX)]);
        $pid = (int) $pdo->lastInsertId();
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' thread post: ' . mb_substr($body, 0, 120), $who, '', $tz);
        return $pid;
    }

    /** A ticket's staff posts, oldest first. */
    public static function posts(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, at, tz, who, body FROM control_gauge_task_posts WHERE task_id = ? ORDER BY at, id');
        $st->execute([$id]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r)
            $out[] = ['kind' => 'post', 'at' => (string) $r['at'], 'tz' => (string) $r['tz'], 'what' => (string) $r['body'], 'who' => (string) $r['who']];
        return $out;
    }

    /** Posts and History merged, oldest first. The post's own log line is left out (the post stands for it). */
    public static function thread(PDO $pdo, int $id): array
    {
        $rows = self::posts($pdo, $id);
        foreach (GaugeTasks::history($pdo, $id) as $h) {
            if (strpos((string) $h['what'], 'Task #' . $id . ' thread post') === 0) continue;
            $rows[] = ['kind' => 'log', 'at' => (string) $h['at'], 'tz' => (string) $h['tz'], 'what' => (string) $h['what'], 'who' => (string) $h['who']];
        }
        usort($rows, function ($a, $b) { return strcmp($a['at'], $b['at']); });
        return $rows;
    }

    /** The Thread section for a ticket's page. $closed: no new post on a done or withdrawn ticket. */
    public static function render(PDO $pdo, int $id, bool $closed): string
    {
        $e = 'tv_w_e'; $rows = self::thread($pdo, $id);
        $h = '<h4 class="wqp-h">Thread <small>' . count($rows) . ' entr' . (count($rows) === 1 ? 'y' : 'ies') . '</small></h4><ul class="wqp-runs wqp-thread" data-wqp-thread>';
        foreach ($rows as $r) {
            $ts = (int) strtotime($r['at'] . ' UTC');
            $h .= '<li class="wqp-run wqp-th-' . $e($r['kind']) . '"><p><b>' . $e($r['who'] !== '' ? $r['who'] : 'the system') . '</b>' . ($r['kind'] === 'log' ? ' <span class="wqp-tag">History</span>' : '') . ' · <time datetime="' . $e(gmdate('c', $ts)) . '" data-tv-time'
                . ($r['tz'] !== '' ? ' data-tz="' . $e($r['tz']) . '"' : '') . '>' . $e(gmdate('M j, H:i', $ts)) . ' UTC</time></p><p>' . nl2br($e($r['what'])) . '</p></li>';
        }
        if (!$rows) $h .= '<li class="wqp-none">Nothing in the thread yet.</li>';
        $h .= '</ul>';
        if (!$closed) $h .= '<form class="wq-form wqp-ef wqp-tf" data-wqp-tform><label>Post to the thread (staff see it with the ticket\'s History)<textarea name="body" rows="3" maxlength="' . self::MAX . '" required data-spell></textarea></label>'
            . '<div class="cbg-acts"><button type="submit" class="cbg-b">Post</button></div></form>';
        return $h;
    }
}
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            $st = $pdo->prepare("SELECT at, tz, what, who FROM control_log WHERE what LIKE ? ORDER BY id"); $st->execute(['Task #' . $id . ' %']);
            return $st->fetchAll(PDO::FETCH_ASSOC);
=======
            $st = $pdo->prepare("SELECT at, tz, what, who FROM control_log WHERE what LIKE ? ORDER BY id"); $st->execute(['Task #' . $id . ' %']);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) $r['kind'] = 'log';   // a History line; TaskThread adds its staff posts beside these
            unset($r);
            return $rows;
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
=======
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    require_once __DIR__ . '/../lib/TaskThread.php';
    $h .= TaskThread::render($pdo, $id, $closed);   // the Thread section, last
>>>>>>> NEW

=== website/admin/api.php ===
<<<<<<< OLD
            if (in_array($act, ['qadd', 'qedit', 'qassign', 'qrelease', 'qwithdraw', 'qhistory', 'qstep',
=======
            if (in_array($act, ['qadd', 'qedit', 'qassign', 'qrelease', 'qwithdraw', 'qhistory', 'qpost', 'qstep',
>>>>>>> NEW

=== website/admin/api.php ===
<<<<<<< OLD
                    if ($act === 'qhistory') { $rows = GaugeTasks::history($pdo, $tid);
                        Response::success(['rows' => array_map(fn ($r) => ['at' => gmdate('c', (int) strtotime($r['at'] . ' UTC')), 'tz' => (string) $r['tz'], 'what' => (string) $r['what'], 'who' => (string) $r['who']], $rows)]); }
=======
                    if ($act === 'qhistory') { require_once __DIR__ . '/../../app/lib/TaskThread.php'; $rows = TaskThread::thread($pdo, $tid);
                        Response::success(['rows' => array_map(fn ($r) => ['kind' => (string) $r['kind'], 'at' => gmdate('c', (int) strtotime($r['at'] . ' UTC')), 'tz' => (string) $r['tz'], 'what' => (string) $r['what'], 'who' => (string) $r['who']], $rows)]); }
                    if ($act === 'qpost') { require_once __DIR__ . '/../../app/lib/TaskThread.php';
                        TaskThread::post($pdo, $tid, (string) ($in['body'] ?? ''), $who, $uid, $tz); Response::success(['id' => $tid, 'message' => 'Posted to the thread.']); }
>>>>>>> NEW

=== website/js/admin-control.js ===
<<<<<<< OLD
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
=======
    if (f.hasAttribute('data-wqp-tform')) { wqpSend(btn, { action: 'qpost', id: id, body: f.body.value }, id, '[data-wqp-thread]'); return; }
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
>>>>>>> NEW

QUESTIONS:
