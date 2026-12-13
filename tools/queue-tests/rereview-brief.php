<?php
// tools/queue-tests/rereview-brief.php — ticket #1033 (help plan G34; Jason's ruling 3 of 2026-12-10): a design re-review (a newer
// mockup after a 'changes' verdict) checks only (1) the changes it asked for earlier, (2) what the new mockup changed, (3) a page
// standard broken or the Done when unmet; any other new point passes "for the build". A first review's brief is unchanged.
//   php tools/queue-tests/rereview-brief.php <root>/app   (no database: a stub PDO stands in for control_design_reviews)
declare(strict_types=1);
$app = rtrim($argv[1] ?? __DIR__ . '/../../traverse-3way-sync/sync-app', '/');
require_once $app . '/lib/TaskCall.php'; require_once $app . '/lib/DesignGate.php';
$fail = 0; $ok = function (bool $c, string $m) use (&$fail) { if (!$c) $fail++; echo ($c ? '  ok  ' : 'FAIL  ') . $m . "\n"; };

class RrStmt { public function __construct(public array $rows) {} public function execute($a = null) { return true; } public function fetchAll($m = 0) { return $this->rows; } public function fetchColumn($c = 0) { return false; } public function fetch($m = 0) { return false; } }
class RrPDO extends PDO {
    public function __construct(public array $rows) {}
    #[\ReturnTypeWillChange] public function exec($sql) { return 0; }
    #[\ReturnTypeWillChange] public function prepare($sql, $o = []) { return new RrStmt(str_contains($sql, 'control_design_reviews') ? $this->rows : []); }
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) { return new RrStmt([]); }
}
$rec = fn (int $id, string $kind, string $role = '', string $verdict = '', string $note = '', string $ref = '') => ['id' => $id, 'task_id' => 0, 'at' => '2026-12-12 00:00:00', 'tz' => '', 'kind' => $kind, 'role' => $role, 'verdict' => $verdict, 'note' => $note, 'ref' => $ref, 'who' => 't'];
$t = ['id' => 0, 'ticket' => 'work', 'stage' => 'planning', 'what' => 'Add the cancellation answer to /faq.php', 'why' => '', 'goal' => 'The FAQ answers it', 'done_when' => 'The FAQ page shows the new answer at 1280 and 390', 'in_scope' => ''];
$brief = fn (array $t, string $ask) => TaskCall::briefFrom($t, 'design-review', null, [], $t['id'] . '-1', 'PM task call (' . $t['id'] . '-1)', $ask);
$P = 'This is a re-review';

// a first review: one mockup, no verdicts yet → no earlier line, no re-review paragraph; the whole-mockup check as before
$t1 = ['id' => 9101] + $t;
$ask1 = TaskCall::designAsk(new RrPDO([$rec(1, 'mockup', 'ux-prototyper', '', 'first', 'a-1280.png a-390.png')]), $t1, 'design-review');
$b1 = $brief($t1, $ask1);
$ok(!str_contains($ask1, "\nearlier|"), 'first review: its ask carries no earlier changes');
$ok(!str_contains($b1, $P) && str_contains($b1, 'Review it as each role below, each only for what that role checks'), 'first review: no re-review paragraph; its whole-mockup check is kept');
$ok($b1 === $brief($t1, implode("\n", array_filter(explode("\n", $ask1), fn ($l) => !str_starts_with($l, 'earlier|')))), 'first review: the brief is what it was');

// a re-review: the Editor asked for changes on mockup 1; mockup 3 is newer
$t2 = ['id' => 9102] + $t;
$ask2 = TaskCall::designAsk(new RrPDO([$rec(1, 'mockup', 'ux-prototyper', '', 'first', 'a-1280.png a-390.png'), $rec(2, 'review', 'content-editor', 'changes', "Shorten the answer | to two lines\nand drop the link"),
    $rec(3, 'mockup', 'ux-prototyper', '', 'second', 'b-1280.png b-390.png')]), $t2, 'design-review');
$b2 = $brief($t2, $ask2);
$ok(str_contains($ask2, "\nearlier|") && str_contains($ask2, 'Shorten the answer / to two lines and drop the link'), 'its ask carries the changes asked earlier, on one line, no pipe');
$ok(str_contains($b2, $P) && str_contains($b2, 'Shorten the answer'), 're-review: the paragraph, naming the changes asked then');
$ok(str_contains($b2, '(1) the changes it asked for earlier') && str_contains($b2, '(2) what the new mockup changed from the previous one') && str_contains($b2, '(3) a page standard broken (R17, R23, R24, R26) or the Done when unmet'), 're-review: its three checks');
$ok(str_contains($b2, 'a pass with the note "for the build", not changes') && str_contains($b2, 'Each role is still asked again'), 're-review: any other point passes for the build; each role still asked (0180 §8)');
$ok(strpos($b2, $P) > strpos($b2, 'Review it as each role below'), 're-review: the paragraph follows the "Review it as each role" line');
$ok(!str_contains($b2, '(--role earlier)') && TaskCall::designRoles($ask2) === TaskCall::designRoles(implode("\n", array_filter(explode("\n", $ask2), fn ($l) => !str_starts_with($l, 'earlier|')))), 're-review: the earlier line is never read as a role');
// a verdict on the newest mockup isn't "earlier"
$t3 = ['id' => 9103] + $t;
$ask3 = TaskCall::designAsk(new RrPDO([$rec(1, 'mockup', 'ux-prototyper', '', 'first', 'a-1280.png a-390.png'), $rec(2, 'review', 'content-editor', 'changes', 'Shorten it')]), $t3, 'design-review');
$ok(!str_contains($ask3, "\nearlier|"), 'a changes verdict on the newest mockup is not an earlier one');

echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
