PLAN:
- Work queue (`tv_cb_workqueue`): add a status line at the top, "The Team's runner: On/Off", read live from `Switches::on($pdo, 'team_runner')`. A read failure prints "couldn't be read"; a Switches link sits beside the line.
- `TeamRunner::switchState($pdo)` is a new pure helper returning `['on'|'off'|'unreadable', words]`. `blocked()` and the line both call it, so the line and the runner agree. `tick()` already goes through `blocked()`, so it follows.
- `Staging.php` is not changed: `ON_AFTER_COPY` already sets `team_runner` on after a staging copy, as the brief says.
- Assumes: `Switches::on($pdo, 'team_runner')` returns a bool and throws on a read failure.
- Assumes: `TeamRunner.php` is already loaded wherever `tv_cb_workqueue` runs; the line requires it once to be safe.
- Assumes: the Switches page is at `/admin/config/switches`, which the code in this file already links to.
- Not done here: the staging run of the test ticket and the `tools/` test for the line (On, Off, unreadable) are written and run by the apply session.

FILES:
app/lib/TeamRunner.php @ 4fd126e3d182cee1
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
    /** May it run here, now? null when yes, else why not (in words). */
    public static function blocked(PDO $pdo): ?string
    {
        // the live site too, against the live queue (decisions/0182 release 0; Jason, 2026-12-04): the switch stays the way to stop it
        require_once __DIR__ . '/Switches.php';
        try { if (!Switches::on($pdo, self::SWITCH)) return 'The Team\'s runner is switched off (System Configuration → Switches).'; } catch (Throwable $x) { return 'The switches couldn\'t be read: ' . $x->getMessage(); }
=======
    /** The runner's switch as one state: ['on'|'off'|'unreadable', words]. The Work queue's status line and blocked() both use it. */
    public static function switchState(PDO $pdo): array
    {
        require_once __DIR__ . '/Switches.php';
        try { return Switches::on($pdo, self::SWITCH) ? ['on', 'On'] : ['off', 'Off']; }
        catch (Throwable $x) { return ['unreadable', 'couldn\'t be read: ' . $x->getMessage()]; }
    }

    /** May it run here, now? null when yes, else why not (in words). */
    public static function blocked(PDO $pdo): ?string
    {
        // the live site too, against the live queue (decisions/0182 release 0; Jason, 2026-12-04): the switch stays the way to stop it
        [$sw, $say] = self::switchState($pdo);
        if ($sw === 'off') return 'The Team\'s runner is switched off (System Configuration → Switches).';
        if ($sw === 'unreadable') return 'The switches ' . $say;
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $c = $q['counts']; $tasks = $q['tasks']; $places = tv_cb_wq_places($pdo, $tasks);
    if (is_file(__DIR__ . '/../lib/QueueDispatch.php')) require_once __DIR__ . '/../lib/QueueDispatch.php';   // Ready to Run and holds (Jason, 2026-12-03 §1)
=======
    $c = $q['counts']; $tasks = $q['tasks']; $places = tv_cb_wq_places($pdo, $tasks);
    // the Team's switch, read live (release 0 of decisions/0182): the same helper the runner asks
    $runnerLine = '';
    try {
        require_once __DIR__ . '/../lib/TeamRunner.php';
        [$sw, $say] = TeamRunner::switchState($pdo);
        $runnerLine = '<p class="wq-runner" data-tv-status="' . ($sw === 'on' ? 'ok' : ($sw === 'off' ? 'info' : 'bad')) . '" data-tv-keep data-tv-label="The Team\'s runner:">'
            . $e($say) . ' <a class="underline" href="/admin/config/switches" data-peek-frame>Switches</a></p>';
    } catch (Throwable $x) {
        $runnerLine = '<p class="wq-runner" data-tv-status="bad" data-tv-keep data-tv-label="The Team\'s runner:">couldn\'t be read <a class="underline" href="/admin/config/switches" data-peek-frame>Switches</a></p>';
    }
    if (is_file(__DIR__ . '/../lib/QueueDispatch.php')) require_once __DIR__ . '/../lib/QueueDispatch.php';   // Ready to Run and holds (Jason, 2026-12-03 §1)
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
        . '<h3 class="cb-title">Work queue <small>what we found needs doing, so nothing is forgotten</small></h3>'
=======
        . '<h3 class="cb-title">Work queue <small>what we found needs doing, so nothing is forgotten</small></h3>' . $runnerLine
>>>>>>> NEW
