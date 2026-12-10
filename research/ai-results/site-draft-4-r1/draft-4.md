PLAN:
Assumes: the ticket's scope names the sources for the steps: ServiceHealth::fixOf and ControlAlarms::fixOf (R26) exist with a fix shape I can't see, so ControlDiagnose::first() returns the fix through ControlAlarms::fixOf only if that class has a callable fixOf, else an empty list; the fix arrays are [label, kind, ...] like tv_cb_alarms uses.
Assumes: Preflight::results($pdo) returns id => ['s' => state, 'said' => words, 'at' => time], the shape ControlRegister::route already reads.
Assumes: control-console.php is edited only at tv_cb_alarms and a new tv_cb_diagnose beside it; the drawer opens through data-peek-frame (R24) on a URL `?diagnose=<id>` that tv_admin_mod_control returns early for, as it does for `?gauge=`.
Cannot know: the exact signature of ServiceHealth::fixOf, so the fix lookup is guarded; the session applying this should confirm it.
Steps are stored states only, no live calls (R36, nothing spends money).
dependsOn: appends the item's own line last, only when it has none. Existing order stays; for ids with no dependencies the result was empty, now it holds the id itself.
Left out: faq.md and website/js/admin-control.js (the Peek drawer needs no new JS); tests/ is the applying session's.

FILES:
app/lib/ControlDiagnose.php @ new
app/lib/ControlRegister.php @ 2d276845850cb7f6
app/admin/control-console.php @ 4260eb4519f9fb33

CHANGES:
=== app/lib/ControlDiagnose.php ===
<<<<<<< OLD
=======
<?php
// app/lib/ControlDiagnose.php — Diagnose (decisions/0171, #4): one item's dependencies tested from the outside in, from the
// pre-flight's stored lines (no live calls), the first failing step offering its fix. Steps come from
// ControlRegister::dependsOn (services and workers first, then the source map's needs, then the item's own line).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlRegister.php';
require_once __DIR__ . '/Preflight.php';

final class ControlDiagnose
{
    /** The steps, outside in: [id, name, state, words, at]. state is ok|warn|bad|new (new: not tested yet). */
    public static function steps(PDO $pdo, string $id): array
    {
        $res = Preflight::results($pdo);
        $procs = ControlRegister::processes($pdo);
        $out = [];
        foreach (ControlRegister::dependsOn($pdo, $id) as $line) {
            $r = $res[$line] ?? null;
            $name = $line === $id ? (string) ($procs[$id][1] ?? $id)
                : (str_starts_with($line, 'nd:') ? (string) (Preflight::NEEDS[substr($line, 3)][0] ?? $line)
                : (string) ($procs[$line][1] ?? $line));
            $s = $r ? (string) ($r['s'] ?? 'new') : 'new';
            $out[] = [$line, $name, in_array($s, ['ok', 'warn', 'bad'], true) ? $s : 'new', $r ? (string) ($r['said'] ?? '') : '', $r ? (int) ($r['at'] ?? 0) : 0];
        }
        return $out;
    }

    /** The first step that isn't ok, with its fix, or ['next' => true] when every step is ok (R26: never a dead end). */
    public static function first(PDO $pdo, string $id): array
    {
        foreach (self::steps($pdo, $id) as $st) {
            if ($st[2] === 'ok') continue;
            $fix = [];
            try {
                require_once __DIR__ . '/ControlAlarms.php';
                if (class_exists('ControlAlarms') && method_exists('ControlAlarms', 'fixOf'))
                    $fix = (array) ControlAlarms::fixOf($pdo, ['proc' => $id, 'akey' => 'pf:' . $st[0], 'fix' => [], 'level' => 'warning', 'title' => $st[1]]);
            } catch (Throwable $x) { $fix = []; }
            return ['step' => $st, 'fix' => $fix];
        }
        return ['next' => true];
    }
}
>>>>>>> NEW

=== app/lib/ControlRegister.php ===
<<<<<<< OLD
        return array_merge(array_keys($first), array_keys($then));
=======
        $own = array_merge(array_keys($first), array_keys($then));
        // Diagnose: the item's own line comes last, only when the item has none of its own (existing order unchanged)
        if (!$own && $id !== '') $own[] = $id;
        return $own;
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
function tv_cb_alarms(array $alarms, array $ac, array $names, callable $pid, bool $canPf, string $whyPf, callable $btn, array $redChecks = [], string $focus = ''): string
{
=======
/** Diagnose (#4): one item's dependencies outside in, one task at a time; the first failing step with its fix button (R23). */
function tv_cb_diagnose(PDO $pdo, string $id): string
{
    $e = 'tv_w_e';
    require_once __DIR__ . '/../lib/ControlDiagnose.php';
    $steps = ControlDiagnose::steps($pdo, $id); $f = ControlDiagnose::first($pdo, $id);
    $h = '<div id="cb"><div id="cb-diag"><h3 class="cb-title">Diagnose</h3>';
    if (!$steps) return $h . '<p data-tv-status="info" data-tv-label="Nothing to test:">This item has no dependencies on the board.</p></div></div>';
    $h .= '<ol class="cb-steps">';
    foreach ($steps as $i => [$lid, $nm, $s, $said, $at]) {
        $cur = !empty($f['step']) && $f['step'][0] === $lid;
        $h .= '<li' . ($cur ? ' aria-current="step"' : '') . '>' . tv_cb_mark($s) . ' <b>' . $e($nm) . '</b> <small>' . ($s === 'new' ? 'not tested yet' : $e($said)) . ($at ? ' · ' . tv_cb_time($at) : '') . '</small>';
        if ($cur) {
            $fx = (array) $f['fix']; $fx = $fx && isset($fx[0]) && is_array($fx[0]) ? $fx : ($fx ? [$fx] : []);
            foreach ($fx as $x) if (($x[1] ?? '') === 'peek' || ($x[1] ?? '') === 'link') $h .= '<div class="cb-acts"><a class="ak-b cb-xs go" href="' . $e((string) $x[2]) . '" data-peek-frame>' . $e((string) $x[0]) . '</a></div>';
            if (!$fx) $h .= '<div class="cb-acts"><small>No fix is named for this step yet.</small></div>';
        }
        $h .= '</li>';
    }
    $h .= '</ol>';
    if (!empty($f['next'])) $h .= '<p data-tv-status="ok" data-tv-label="Next:">Every step passes. Nothing here holds it: look at its own check, or its next run.</p>';
    return $h . '</div></div>';
}

function tv_cb_alarms(array $alarms, array $ac, array $names, callable $pid, bool $canPf, string $whyPf, callable $btn, array $redChecks = [], string $focus = ''): string
{
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
        $acts = $holdBtn . $main . (!$cl ? $fb : $undo) . $evIc . ($more !== '' ?
=======
        $dg = !$cl && $proc !== '' ? '<a class="ak-b cb-xs" href="/admin/config/control?diagnose=' . $e(rawurlencode($proc)) . '" data-peek-frame="Diagnose">Diagnose</a>' : '';
        $acts = $holdBtn . $main . (!$cl ? $fb : $undo) . $dg . $evIc . ($more !== '' ?
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    if (isset($_GET['wqtask'])) return tv_cb_wq_page($pdo, (int) $_GET['wqtask']);
=======
    if (isset($_GET['diagnose'])) return tv_cb_diagnose($pdo, (string) $_GET['diagnose']);
    if (isset($_GET['wqtask'])) return tv_cb_wq_page($pdo, (int) $_GET['wqtask']);
>>>>>>> NEW
