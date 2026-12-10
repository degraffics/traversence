<?php
// "The PM acts" (#368, decisions/0182 Settled 3): pure parts run, the wiring is checked in source. No database.
// Run: php pm-acts.php <the release's app/lib folder>
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/'); $f = 0;
function ok(bool $b, string $w): void { global $f; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; }
$src = fn (string $n) => (string) @file_get_contents("$lib/$n.php");
$code = '<?php namespace PA; use PDO; ' . preg_replace('/^<\?php/', '', preg_replace('/^(declare\(strict_types=1\);|require_once [^\n]*)$/m', '', $src('TeamRunner')));
$tmp = tempnam(sys_get_temp_dir(), 'pa') . '.php'; file_put_contents($tmp, $code); require $tmp; unlink($tmp);
// (e) ships after queue-truth (both carry PmCommand.php): its check runs only when the folder has it
$R = '\PA\TeamRunner'; $tr = $src('TeamRunner'); $pm = $src('PmCommand'); $br = $src('BatchRun');
// (a) settle by tier
ok($R::settles(1, false, 'gate') && $R::settles(2, false, 'sequence') && $R::settles(0, false, 'stall'), 'Tier 1-2: settled at once, no approval');
ok(!$R::settles(3, false, 'gate') && !$R::settles(4, false, 'tier4-eng') && $R::settles(3, true, 'gate') && $R::settles(4, true, 'tier4-eng'), 'Tier 3-4: only once approved');
ok(!$R::settles(5, true, 'gate') && $R::settles(5, false, 'tier4-money'), 'Tier 5: only a Tier 4 review');
ok(str_contains($tr, 'self::askApproval($pdo, $task, $step, $proposal)') && str_contains($tr, "PmCommand::onEvent(\$pdo, \$task, 'a proposal needs approval')"), 'an unapproved Tier 3-4 proposal becomes the PM\'s approval request (asked and chased by PmCommand::steer)');
ok(str_contains($tr, 'self::settleOpen($pdo);') && str_contains($tr, 'self::settleOpen($pdo, $id);'), 'open proposals are settled each run and on each event');
// (b) lane
ok(str_contains($tr, 'public static function setLanes(') && str_contains($tr, 'QueueDispatch::setLane($pdo, (int) $t[\'id\'], TeamRoster::lane($pdo, $t)') && str_contains($tr, 'self::setLanes($pdo); self::settleOpen($pdo);') && str_contains($tr, 'self::setLanes($pdo, $id);'), 'the PM sets an empty lane from TeamRoster::lane, each run and on each event');
// (c) session ask
ok(str_contains($tr, 'TaskCall::forStall($pdo, $tid)') && str_contains($tr, 'if ($why === \'\') return true;') && !str_contains($tr, "TaskCall::start(\$pdo, (int) \$r['task_id'], 'verify')"), 'a route:session ask calls the task session its stage fits, never a verify by default (Help plan G1); its own record stands for it');
ok(str_contains($tr, "' (no task call: '"), 'a refused call leaves the Help request with the reason');
// (d) batch draft
$t = ['id' => 7, 'ticket' => 'work', 'stage' => 'building', 'state' => 'open', 'goal' => 'g', 'what' => 'w', 'done_when' => 'd', 'cleared_at' => null, 'undone_at' => null];
ok($R::wantsDraft($t) && !$R::wantsDraft(['stage' => 'planning'] + $t) && !$R::wantsDraft(['goal' => ''] + $t) && !$R::wantsDraft(['ticket' => 'resolution'] + $t), 'a draft is wanted only at Building with a goal');
$j = $R::draftJob($t); ok($j['ticket'] === 7 && $j['id'] === 'draft-7' && str_contains($j['prompt'], 'Ticket #7') && $j['model'] === 'claude-sonnet-5-5', 'the draft job names its ticket');
ok(str_contains($tr, 'BatchRun::submitDraft($pdo, $id, self::draftJob($t, $c), 2.0') && str_contains($tr, 'DraftCheck::mayDraft($pdo, $id)'), 'one draft per ticket (a redraft only after its check sent it back, #604), any earlier batch counts');
ok(str_contains($br, 'public static function submitDraft(') && str_contains($br, 'private static function send(') && str_contains($br, 'self::CAP_USD'), 'the draft goes through the same cap and duplicate check as submit()');
// (e) stall flags
if ($pm !== '') ok(str_contains($pm, 'public static function mayRaise(') && str_contains($pm, "if (!self::mayRaise(\$pdo, \$id, \$k,") && str_contains($pm, 'raised_at > UTC_TIMESTAMP() - INTERVAL'), 'a stall flag is raised once per ticket per stall period');
exit($f ? 1 : 0);
