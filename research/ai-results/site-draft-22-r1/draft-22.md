PLAN:
This is release 1 of phase 2, the thread with no AI. I can only draft the parts I can see in full, and two things stop a complete draft.

1. The ticket asks for a Thread section added last, after `tv_cb_wq_runs`, inside `tv_cb_wq_page`. That edit is possible: one OLD block in the excerpt.
2. `website/admin/api.php` and `website/js/admin-control.js` are carried whole, so I can edit them. But I cannot see how the page's JS opens the side panel or what the existing `.wqp` selectors expect for a new section, beyond what's in the file. I will follow the existing `wqpSend` and `wqpLoad` patterns.
3. TaskThread.php is new. `ensure()` creates `control_gauge_task_posts`, safe twice (CREATE TABLE IF NOT EXISTS). `post()` refuses an empty body. `posts()` and `thread()` merge staff posts with `GaugeTasks::history()` lines, oldest first, by (at, id).
4. `history()` rows gain a `kind` ('log'). `report()` gets a `thread` count per request.
5. The ticket asks for a test under tools/ for TaskThread. I do not know the tools/ test harness (its runner and conventions), so I give no test file. This is listed under QUESTIONS.
6. Access: the api action reuses the `control` tool's `ControlBoard::can()` check already above it, plus `Access::can('config.workq.thread', staff)` for the post itself.

FILES:
app/lib/TaskThread.php @ new
app/lib/GaugeTasks.php @ 9dc8d5555a07353a
app/admin/control-console.php @ 4260eb4519f9fb33
website/admin/api.php @ 0b10ed8f21536ad1
website/js/admin-control.js @ da494e769dd9e1a1

CHANGES:
=== app/lib/TaskThread.php ===
<<<<<<< OLD
=======
<?php
// app/lib/TaskThread.php: a ticket's thread (work queue phase 2, release 1; no AI here).
// Staff posts (control_gauge_task_posts) merged with the task's History lines, oldest first.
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
            at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', body TEXT NOT NULL,
            KEY task_at (task_id, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** Add a staff post; an empty body is refused. Returns its id. */
    public static function post(PDO $pdo, int $taskId, string $body, string $who, string $tz = ''): int
    {
        self::ensure($pdo);
        $body = trim(str_replace("\r", '', $body));
        if ($body === '') throw new RuntimeException('Write something to post.');
        if ($who === '') throw new RuntimeException('Only a staff member can post to a thread.');
        if (!GaugeTasks::task($pdo, $taskId)) throw new RuntimeException('That task isn\'t in the queue.');
        $tz = preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : '';
        $pdo->prepare('INSERT INTO control_gauge_task_posts (task_id, at, tz, who, body) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?)')
            ->execute([$taskId, $tz, mb_substr($who, 0, 80), mb_substr($body, 0, 4000)]);
        return (int) $pdo->lastInsertId();
    }

    /** Staff posts of a task, oldest first. */
    public static function posts(PDO $pdo, int $taskId): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, at, tz, who, body FROM control_gauge_task_posts WHERE task_id = ? ORDER BY at, id');
        $st->execute([$taskId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Posts and History lines in one list, oldest first: rows of [kind post|log, at, tz, who, text]. */
    public static function thread(PDO $pdo, int $taskId): array
    {
        $out = [];
        foreach (self::posts($pdo, $taskId) as $p) $out[] = ['kind' => 'post', 'at' => (string) $p['at'], 'tz' => (string) $p['tz'], 'who' => (string) $p['who'], 'text' => (string) $p['body'], 'n' => (int) $p['id']];
        foreach (GaugeTasks::history($pdo, $taskId) as $i => $h) $out[] = ['kind' => 'log', 'at' => (string) $h['at'], 'tz' => (string) $h['tz'], 'who' => (string) $h['who'], 'text' => (string) $h['what'], 'n' => 1000000 + $i];
        usort($out, fn ($a, $b) => [$a['at'], $a['n']] <=> [$b['at'], $b['n']]);
        return $out;
    }

    /** One entry's html (also used by the page to append a new post). */
    public static function entry(array $r): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $ts = (int) strtotime($r['at'] . ' UTC');
        return '<li class="wqp-th-' . $e($r['kind']) . '"><p><b>' . $e($r['who']) . '</b> · <time datetime="' . $e(gmdate('c', $ts)) . '" data-tv-time'
            . ($r['tz'] !== '' ? ' data-tz="' . $e($r['tz']) . '"' : '') . '>' . $e(gmdate('M j, H:i', $ts)) . ' UTC</time>'
            . ($r['kind'] === 'log' ? ' <small>History</small>' : '') . '</p><p>' . nl2br($e($r['text'])) . '</p></li>';
    }

    /** The Thread section's html (data-spell box, no browser dialogs). */
    public static function render(PDO $pdo, int $taskId, bool $closed): string
    {
        $rows = self::thread($pdo, $taskId);
        $h = '<h4 class="wqp-h">Thread <small>' . count($rows) . ' entries</small></h4><ul class="wqp-thread">';
        foreach ($rows as $r) $h .= self::entry($r);
        $h .= '</ul>';
        if (!$closed) $h .= '<form class="wq-form wqp-tf" data-wqp-thread><label>Say something on this ticket<textarea name="body" rows="3" maxlength="4000" required data-spell></textarea></label>'
            . '<div class="cbg-acts"><button type="submit" class="cbg-b">Post to the thread</button></div></form>';
        return $h;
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
            return array_map(fn ($r) => $r + ['kind' => 'log'], $st->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $x) { return []; }
    }

    /** The queue's counts for its gauge
>>>>>>> NEW
<<<<<<< OLD
                    'why' => (string) $r['why'], 'source' => (string) $r['source'],
=======
                    'why' => (string) $r['why'], 'source' => (string) $r['source'], 'thread' => self::threadCount($pdo, (int) $r['id']),
>>>>>>> NEW
<<<<<<< OLD
    /** Ready to Run (QueueDispatch::ready)
=======
    /** How many staff posts a task's thread holds (0 when the table isn't there yet). */
    private static function threadCount(PDO $pdo, int $id): int
    {
        try { require_once __DIR__ . '/TaskThread.php'; TaskThread::ensure($pdo); $st = $pdo->prepare('SELECT COUNT(*) FROM control_gauge_task_posts WHERE task_id = ?'); $st->execute([$id]); return (int) $st->fetchColumn(); }
        catch (Throwable $x) { return 0; }
    }

    /** Ready to Run (QueueDispatch::ready)
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
=======
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    require_once __DIR__ . '/../lib/TaskThread.php';
    $h .= TaskThread::render($pdo, $id, $closed);
>>>>>>> NEW

=== website/admin/api.php ===
<<<<<<< OLD
                    if ($act === 'qhistory') {
=======
                    if ($act === 'qpost') { require_once __DIR__ . '/../../app/lib/TaskThread.php';
                        [$okT, $whyT] = Access::can('config.workq.thread', ['min' => 'staff', 'depts' => []]); if (!$okT) Response::error($whyT . '.', 403);
                        $pn = TaskThread::post($pdo, $tid, (string) ($in['body'] ?? ''), $who, $tz);
                        Response::success(['id' => $pn, 'message' => 'Posted.', 'html' => TaskThread::render($pdo, $tid, false)]); }
                    if ($act === 'qhistory') {
>>>>>>> NEW
<<<<<<< OLD
'qhandoff', 'istart',
=======
'qhandoff', 'qpost', 'istart',
>>>>>>> NEW

=== website/js/admin-control.js ===
<<<<<<< OLD
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
=======
    if (f.hasAttribute('data-wqp-thread')) {   // a post to the thread: sent, then the thread drawn again in place; no dialogs
      TvAsk.busy(btn, true);
      post('/admin/api/config/control', { action: 'qpost', id: id, body: f.body.value, tz: wqTz() }).then(function (j) {
        TvAsk.busy(btn, false); var wrap = document.createElement('div'); wrap.innerHTML = j.html || '';
        var oldH = f.previousElementSibling, oldU = oldH && oldH.previousElementSibling; // the list, then its heading
        if (oldU && oldU.classList.contains('wqp-thread') && oldU.previousElementSibling) { oldU.previousElementSibling.remove(); oldU.remove(); }
        f.replaceWith.apply(f, [].slice.call(wrap.childNodes));
        var p = document.getElementById('cb-sp-wq'); if (window.TvTime) TvTime.paint(p); say(j.message || 'Posted.', p.querySelector('.wqp-thread'));
      }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
      return;
    }
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
>>>>>>> NEW

QUESTIONS:
- The tools/ test (ensure twice, post/posts order, history merge, empty body refused) is not drafted: I cannot see the tools/ test conventions or runner. The apply session should write it against TaskThread as above.
- The permission key `config.workq.thread` (min staff) is new: confirm it, or name the existing key to use.
- In api.php, my OLD anchor for the action-list edit ('qhandoff', 'istart',) must occur once; I read it from the `in_array($act, [...])` line. The apply session should verify it is unique, and also that `if ($act === 'qhistory') {` is unique, before applying.
- The JS redraw swaps the heading and list by sibling position; the section is drawn by render() as heading, ul, form, so this holds, but I have not run it.
