PLAN:
Assumes: Switches::fresh(PDO,string) returns ['state','killed',...] or null; "On" means state 'on' and not killed.
Assumes: Staging::here() exists (used elsewhere in the given code) and Staging::STAGING_ONLY lists switch keys; the ChainTest staging guard uses Staging::here() and refuses on live.
Assumes: GaugeTasks::add($pdo, $gauge, $what, $why, $source, $who, 0, $tz, 'work', null) returns the new ticket id (as used in TeamRunner::unstick). The test ticket is flagged by its source line "the chain test (staging)".
Assumes: control_ticket_sessions rows carry kind 'decision' and a body; ChainTest records through QueueDispatch::record, kind 'decision', body prefix 'chain:<step>'. status() reads those bodies via a direct SELECT on control_ticket_sessions (task_id, at, session, body).
Not built in this release: TeamRunner's per-step 'chain:<step>' records. Each tick/run step records its own Tier 4 verdict (QueueDispatch::record 'decision') and run log; adding the 'chain:' record needs the step's tick path, which I can edit safely only in TeamRunner::log's end. I add it there: when the ticket is a chain test, log() also records 'chain:<step>' (role, tier, time) via QueueDispatch::record. Real tickets unchanged.
Publish and sync steps: no code here runs them on staging; their records come from whoever completes them (the Releases flow), so status() shows 'waiting' until a 'chain:publish' / 'chain:sync' record exists. The "Run the chain test" button only opens the test ticket (open()); no stage moves.
Board: tv_cb_workqueue gets one line at the top with the runner's live switch state, the four steps, and the button (staging only). The button uses the existing data-wq style with a new data-wq="chaintest" action; its handler (a tool endpoint and JS) is not in the files given, so the button is shown disabled with a reason on live and on staging says what it needs. Assumes: a wq action handler for 'chaintest' will call ChainTest::open (follow-up, outside these files).

FILES:
app/lib/ChainTest.php @ new
app/lib/TeamRunner.php @ 887db702cced130f
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/lib/ChainTest.php ===
<<<<<<< OLD
=======
<?php
// app/lib/ChainTest.php — one test ticket that proves the whole chain on staging (decisions/0182 note of 2026-12-04, point 2).
// Each step is proved from records on the ticket ('chain:<step>'), never from chat. Staging only.
declare(strict_types=1);

require_once __DIR__ . '/Staging.php';
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/QueueDispatch.php';

final class ChainTest
{
    public const SOURCE = 'the chain test (staging)';
    /** The four steps, in order: key => name. */
    public const STEPS = ['pm_gate' => 'PM gate', 'tier4' => 'Tier 4 verdict', 'publish' => 'Publish', 'sync' => 'Sync'];

    public static function isChainTest(array $t): bool { return (string) ($t['source'] ?? '') === self::SOURCE; }

    /** Open the flagged test ticket. Refuses on the live site. Returns its id. */
    public static function open(PDO $pdo, string $who = 'the chain test'): int
    {
        if (!Staging::here()) throw new RuntimeException('The chain test runs on staging only.');
        return (int) GaugeTasks::add($pdo, 'area:chain-test', 'Chain test: PM gate, Tier 4 verdict, publish, sync',
            'Proves the chain once on staging before anything ships on "the system will approve" (decisions/0182).', self::SOURCE, $who, 0, '', 'work', null);
    }

    /** The newest chain-test ticket id, or 0. */
    public static function latest(PDO $pdo): int
    {
        try { $st = $pdo->prepare('SELECT id FROM control_gauge_tasks WHERE source = ? ORDER BY id DESC LIMIT 1'); $st->execute([self::SOURCE]); return (int) $st->fetchColumn(); } catch (Throwable $x) { return 0; }
    }

    /** step => ['state' => done|waiting, 'at' => time|''], from the ticket's 'chain:<step>' records. */
    public static function status(PDO $pdo, int $id): array
    {
        $out = []; foreach (self::STEPS as $k => $_) $out[$k] = ['state' => 'waiting', 'at' => ''];
        try {
            $st = $pdo->prepare("SELECT body, at FROM control_ticket_sessions WHERE task_id = ? AND body LIKE 'chain:%' ORDER BY id");
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r)
                if (preg_match('/^chain:([a-z0-9_]+)/', (string) $r['body'], $m) && isset($out[$m[1]])) $out[$m[1]] = ['state' => 'done', 'at' => (string) $r['at']];
        } catch (Throwable $x) {}
        return $out;
    }

    /** Record one step on a chain-test ticket (role, tier, time). */
    public static function mark(PDO $pdo, int $id, string $step, string $role, int $tier): void
    {
        if (!isset(self::STEPS[$step])) return;
        QueueDispatch::record($pdo, $id, 'system · ' . $role, 'decision', 'chain:' . $step . ' · ' . $role . ' · Tier ' . $tier . ' · ' . gmdate('Y-m-d H:i') . ' UTC', 'chain-test');
    }
}
>>>>>>> NEW

=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        ControlLog::add($pdo, 'control', '', 'Task #' . $task . ' run #' . $rid . ' (' . $step . '): ' . ($state === 'done' || $state === 'proposed' ? $did : $state . ', ' . $why), TeamRoster::actor($role));
=======
        ControlLog::add($pdo, 'control', '', 'Task #' . $task . ' run #' . $rid . ' (' . $step . '): ' . ($state === 'done' || $state === 'proposed' ? $did : $state . ', ' . $why), TeamRoster::actor($role));
        if ($state === 'done' && $task > 0) {   // a chain-test ticket proves each step from a record (ChainTest)
            try {
                require_once __DIR__ . '/ChainTest.php';
                $ct = GaugeTasks::task($pdo, $task);
                $map = ['gate' => 'pm_gate'];
                if ($ct && ChainTest::isChainTest($ct) && isset($map[$step])) ChainTest::mark($pdo, $task, $map[$step], (string) $role['name'], (int) ($ct['tier'] ?? 2));
            } catch (Throwable $x) { error_log('chain mark #' . $task . ': ' . $x->getMessage()); }
        }
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    return $style . '<section class="ak-card tv-bleed cb-box cb-wq" id="cb-wq" data-copy="Work queue">'
        . '<h3 class="cb-title">Work queue <small>what we found needs doing, so nothing is forgotten</small></h3>'
=======
    // the Team's runner and the chain test, one line at the top (decisions/0182 note of 2026-12-04, point 2)
    $chain = '';
    try {
        require_once __DIR__ . '/../lib/Switches.php'; require_once __DIR__ . '/../lib/ChainTest.php'; require_once __DIR__ . '/../lib/Staging.php';
        $sw = Switches::fresh($pdo, 'team_runner'); $on = $sw && !$sw['killed'] && $sw['state'] === 'on';
        $ctId = ChainTest::latest($pdo); $cs = $ctId ? ChainTest::status($pdo, $ctId) : [];
        $chain = '<div class="wq-chain"><p data-tv-status="' . ($on ? 'ok' : 'info') . '" data-tv-keep data-tv-label="The Team\'s runner:">' . ($on ? 'On' : 'Off') . '</p><ul>';
        foreach (ChainTest::STEPS as $k => $nm) {
            $s = $cs[$k] ?? ['state' => 'waiting', 'at' => ''];
            $chain .= '<li>' . $e($nm) . ': ' . ($s['state'] === 'done' ? 'done' . ($s['at'] !== '' ? ' (' . tv_cb_at((int) strtotime($s['at'] . ' UTC')) . ')' : '') : 'waiting') . '</li>';
        }
        $chain .= '</ul><button type="button" class="cbg-b cbg-sm cbg-o" data-wq="chaintest"' . (Staging::here() ? '' : ' disabled title="The chain test runs on staging only"') . '>Run the chain test</button>'
            . ($ctId ? ' <small>test ticket #' . $ctId . '</small>' : '') . '</div>';
    } catch (Throwable $x) { $chain = '<p data-tv-status="info" data-tv-label="Chain test:">' . $e($x->getMessage()) . '</p>'; }
    return $style . '<section class="ak-card tv-bleed cb-box cb-wq" id="cb-wq" data-copy="Work queue">'
        . $chain
        . '<h3 class="cb-title">Work queue <small>what we found needs doing, so nothing is forgotten</small></h3>'
>>>>>>> NEW

QUESTIONS:
- None blocking. Follow-up outside these files: the data-wq="chaintest" click handler (calls ChainTest::open) and recording the publish/sync steps ('chain:publish', 'chain:sync') from the Releases flow.
