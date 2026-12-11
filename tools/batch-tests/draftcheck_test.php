<?php
// #604 release 2: collect before draft, check before apply, review first (DraftCheck), plus the wiring in BatchRun, TeamRunner, TaskCall,
// QueueDispatch, GaugeTasks and Switches. In-memory SQLite stands in for the database; no network, no Claude.
// Run: php tools/batch-tests/draftcheck_test.php [dir holding the lib files (default: the live mirror's sync-app/lib)]
declare(strict_types=1);
$dir = rtrim($argv[1] ?? '/home/user/traverse-3way-sync/sync-app/lib', '/');
putenv('TV_TEST=1');
$w = sys_get_temp_dir() . '/draftcheck-test-' . getmypid() . '/lib'; @mkdir($w, 0777, true);
copy($dir . '/DraftCheck.php', $w . '/DraftCheck.php'); copy($dir . '/Thresholds.php', $w . '/Thresholds.php');
file_put_contents($w . '/SearchIndex.php', '<?php final class SearchIndex { public static $s = []; public static function state(PDO $p, string $k): string { return self::$s[$k] ?? ""; } }');
file_put_contents($w . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } }');
file_put_contents($w . '/QueueDispatch.php', '<?php final class QueueDispatch { public static function pm(PDO $p): string { return "system · Project Manager"; }
  public static function record(PDO $p, int $id, string $s, string $k, string $b, string $r = "", array $x = []): int { $p->prepare("INSERT INTO control_ticket_sessions (task_id, session, role, kind, body) VALUES (?,?,?,?,?)")->execute([$id, $s, $r, $k, $b]); return (int) $p->lastInsertId(); } }');
file_put_contents($w . '/Switches.php', '<?php final class Switches { public static $state = "on"; public static function ready(PDO $p): bool { return true; } public static function all(PDO $p): array { return ["draft_review_first" => ["killed" => false, "state" => self::$state]]; } }');
// TaskCall's resolution point stands in (the real one is tested on MariaDB in tools/queue-tests/returns-checks.php)
// TeamRunner::onPlan stands in for the redraft's event (#628: a stale draft at apply is redrafted now on the live copy)
file_put_contents($w . '/TeamRunner.php', '<?php final class TeamRunner { public static $asked = []; public static function onPlan(PDO $p, int $id): string { self::$asked[] = $id; return "Draft asked for #" . $id; } }');
file_put_contents($w . '/TaskCall.php', '<?php final class TaskCall { public const MAX_FAILS = 2; public const DONE = "Escalation done"; public static $at = 0; public static function resolvedAt(PDO $p, int $id): int { return self::$at; } }');
require $w . '/DraftCheck.php'; require $w . '/SearchIndex.php'; require_once $w . '/TeamRunner.php';
$pass = 0; $fail = 0;
function ok($c, string $m): void { global $pass, $fail; if ($c) $pass++; else { $fail++; echo "FAIL: $m\n"; } }

$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE control_ticket_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INT, session TEXT, role TEXT, kind TEXT, body TEXT, answered_at TEXT NULL)');
$pdo->exec('CREATE TABLE ai_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, ticket INT, status TEXT)');

// ---- the files and the ticket
$files = ['app/lib/Foo.php' => "<?php\nfinal class Foo { public static function a(): int { return 1; } }\n"];
DraftCheck::$read = function ($p) use (&$files) { return $files[$p] ?? null; };
$t = ['id' => 7, 'what' => 'Foo returns 2', 'goal' => 'a returns 2', 'done_when' => 'Foo::a() is 2', 'in_scope' => 'app/lib/Foo.php', 'build_brief' => 'Change a() in app/lib/Foo.php.', 'stage' => 'building', 'state' => 'open', 'cleared_at' => null, 'undone_at' => null];
$read = fn ($p) => DraftCheck::mirrorRead($p);

// ---- (a) collect
ok(DraftCheck::mirrorPath('app/lib/Foo.php') === 'sync-app/lib/Foo.php' && DraftCheck::mirrorPath('website/x.php') === 'sync-storage/x.php' && DraftCheck::mirrorPath('trvgo/i.php') === 'sync-trvgo/i.php' && DraftCheck::mirrorPath('tools/x.py') === null, 'mirror paths');
$c = DraftCheck::collect($t, ['app/lib/Foo.php']);
ok($c['why'] === '' && $c['files']['app/lib/Foo.php']['fp'] === DraftCheck::fp($files['app/lib/Foo.php']) && $c['ctx']['hash'] === DraftCheck::ticketHash($t), 'collect carries the file, fingerprinted');
$p = DraftCheck::prompt($t, $c);
ok(str_contains($p, 'fingerprint="' . $c['files']['app/lib/Foo.php']['fp'] . '"') && str_contains($p, 'final class Foo') && str_contains($p, 'R37') && str_contains($p, 'CLAUDE.md R3') && str_contains($p, 'Done when: Foo::a() is 2'), 'the prompt has the file, its fingerprint, the rules with sources and the ticket');
// help plan G13 (#864): the drafter sees the ticket's why and source (an alarm ticket's open alarm and its key), not only its title
$pa = DraftCheck::prompt(['why' => 'It stays down: open since Nov 18. Now: 77 sources are read outside our region.', 'source' => 'The system: an alarm (w3:offregion)'] + $t, $c);
ok(str_contains($pa, "Ticket #7: Foo returns 2\nWhy (its words): It stays down") && str_contains($pa, 'Source: The system: an alarm (w3:offregion)') && strpos($pa, 'Source:') < strpos($pa, 'Goal:'), 'G13: the prompt carries the ticket\'s why and source under its title');
ok(!str_contains($p, 'Why (its words):') && !str_contains($p, "\nSource:"), 'G13: … and nothing when the ticket has neither');
ok(str_contains(DraftCheck::formatWords(), 'PLAN:') && str_contains(DraftCheck::formatWords(), '<<<<<<< OLD'), 'the format is told');
foreach ([['build_brief', '', 'a Brief'], ['done_when', '  ', 'Done when']] as [$k, $v, $m]) { $e = DraftCheck::collect([$k => $v] + $t, ['app/lib/Foo.php']); ok($e['why'] !== '' && str_contains($e['why'], $m) && !$e['retry'] && !$e['files'], "no draft without $m"); }
ok(str_contains(DraftCheck::collect($t, [])['why'], 'names no file') && str_contains(DraftCheck::collect($t, ['tools/x.py', 'releases/a.json'])['why'], 'names no file'), 'no draft with no site file in the plan');
$room = DraftCheck::room();
ok($room === 1000000 - 8000 && DraftCheck::DRAFT_MODEL === 'claude-sonnet-5-5', 'a draft\'s room is its model\'s context window (1M tokens, the Models API) less its answer\'s 8000 tokens, counted in bytes (a token is at least a byte)');
$files['app/admin/mid.php'] = "<?php\n" . str_repeat("// a 400 KB file, larger than the old 160 KB gate ...........................\n", 5000);
$mid = DraftCheck::collect($t, ['app/admin/mid.php']); ok($mid['why'] === '' && $mid['files']['app/admin/mid.php']['text'] === $files['app/admin/mid.php'] && !isset($mid['files']['app/admin/mid.php']['excerpt']), 'a file over the old byte gate is carried whole while the draft fits its model (Jason: "Why limit size")');
$files['app/lib/Big.php'] = str_repeat('x', $room + 1); $bw = DraftCheck::collect($t, ['app/lib/Big.php'])['why'];
ok(str_contains($bw, 'too large to carry whole') && str_contains($bw, 'app/lib/Big.php::fn1,fn2') && str_contains($bw, 'claude-sonnet-5-5'), 'a draft past its model\'s context window, no functions named: not drafted, and the refusal names the path::fn1,fn2 syntax');

// ---- (a2) a large file carried as its named functions (#628)
$pad = "\n" . str_repeat("    // filler line to make the file large, never carried ........................................\n", (int) ($room / 180)) . "\n";
$head = "<?php\n// app/admin/huge.php: the head of the file\n";
$huge = $head . "function tv_one(PDO \$p): string\n{\n    return 'one';\n}\n" . $pad
    . "/**\n * The second: its docblock rides with it.\n */\nfunction tv_two(array \$x): string\n{\n    \$s = '}'; // a brace in a string } and a comment\n    \$h = <<<HTML\n<div>{\$s} }</div>\nHTML;\n    if (\$x) { ?>\n<p>{ unbalanced html</p>\n<?php }\n    return \$s . 'two-unique';\n}\n"
    . $pad . "function tv_three(): string { return 'three'; }\n" . $pad . "final class K {\n    public function tv_two(): int { return 2; }\n}\n";
$files['app/admin/huge.php'] = $huge;
ok(strlen($huge) > $room, 'the test file is larger than the draft model reads');
$x = DraftCheck::collect($t, ['app/admin/huge.php', 'app/lib/Foo.php'], null, ['app/admin/huge.php' => ['tv_two', 'tv_new'], 'app/lib/Foo.php' => ['a']]);
$xf = $x['files']['app/admin/huge.php'] ?? [];
ok($x['why'] === '' && ($xf['excerpt'] ?? null) === ['tv_two'] && ($xf['missing'] ?? null) === ['tv_new'] && ($xf['bytes'] ?? 0) === strlen($huge), 'a large file with named functions is carried as excerpts: ' . $x['why']);
ok(($xf['fp'] ?? '') === DraftCheck::fp($huge) && $x['ctx']['files']['app/admin/huge.php'] === DraftCheck::fp($huge), 'its fingerprint is the WHOLE file\'s');
ok(str_contains($xf['text'], '// app/admin/huge.php: the head of the file') && str_contains($xf['text'], ' * The second: its docblock rides with it.') && str_contains($xf['text'], "return \$s . 'two-unique';\n}\n") && str_contains($xf['text'], 'public function tv_two(): int { return 2; }'), 'the head, each definition of the function with its docblock, brace-matched past strings, comments, a heredoc and inline HTML');
ok(DraftCheck::lim('draft_excerpt_lines') === 40 && substr_count($xf['text'], 'filler line') < DraftCheck::lim('draft_excerpt_lines') && !str_contains($xf['text'], 'tv_three') && strlen($xf['text']) < 6000 && preg_match('/⋯⋯ lines \d+–\d+ of \d+ not carried ⋯⋯/u', $xf['text']), 'nothing else is carried past the head\'s ' . DraftCheck::lim('draft_excerpt_lines') . ' lines; gaps are marked');
ok(!isset($x['files']['app/lib/Foo.php']['excerpt']) && $x['files']['app/lib/Foo.php']['text'] === $files['app/lib/Foo.php'], 'only the large file goes to excerpts; a small one stays whole, functions named or not');
$xb = DraftCheck::collect($t, ['app/admin/huge.php', 'app/lib/Big.php'], null, ['app/admin/huge.php' => ['tv_two']]);
ok($xb['why'] !== '' && str_contains($xb['why'], 'app/lib/Big.php::fn1,fn2') && !$xb['files'], 'excerpts of one file still too large with another whole: refused, naming the largest file left whole');
$xp = DraftCheck::prompt($t, $x);
ok(str_contains($xp, 'excerpt="tv_two"') && str_contains($xp, 'bytes="' . strlen($huge) . '"') && str_contains($xp, 'EXCERPTS: app/admin/huge.php') && str_contains($xp, 'exactly once in the whole file') && str_contains($xp, 'Not in the file yet: tv_new'), 'the prompt labels the excerpts and says OLD blocks occur once in the whole file');
ok(str_contains(DraftCheck::formatWords(), 'Assumes: …') && str_contains(DraftCheck::formatWords(), 'faq.md are written by the session that applies the draft') && str_contains(DraftCheck::formatWords(), 'only what blocks a correct change') && str_contains(DraftCheck::system(), 'Assumes: …'), 'the format keeps questions to what blocks: tests and faq.md are the apply session\'s, assumptions go in PLAN, OLD matching is the site\'s check (#628, CEO 2026-12-10)');
ok(str_contains(DraftCheck::formatWords(), 'excerpt=') && str_contains(DraftCheck::formatWords(), 'WHOLE file'), 'the answer format (both lanes\' system words) says the same');
$mw = DraftCheck::collect($t, ['app/admin/huge.php'], null, ['app/admin/huge.php' => ['tv_nowhere']])['why'];
ok(str_contains($mw, 'has none of the functions') && str_contains($mw, 'app/admin/huge.php::fn1,fn2') && DraftCheck::collectDue('Draft needs the Project Manager: ' . $mw, 0, 0, true) === '', 'none of the named functions in the file: refused, naming the syntax, and a collect call answers it');
$cw = DraftCheck::collect($t, ['app/admin/huge.php'], null, ['app/admin/huge.php' => ['tv_two']]);
$hfp = DraftCheck::fp($huge); $hscope = ['app/admin/huge.php'];
$hchk = fn (string $old) => DraftCheck::check($t, $cw['ctx'], DraftCheck::parse("PLAN:\n- x\nFILES:\napp/admin/huge.php @ $hfp\nCHANGES:\n=== app/admin/huge.php ===\n<<<<<<< OLD\n$old\n=======\nreturn \$s . 'two-changed';\n>>>>>>> NEW\n"), $hscope, 1.0, $read, fn (array $p) => '');
ok($hchk("    return \$s . 'two-unique';")[0] === 'pass', 'an OLD block from an excerpt, once in the whole file → pass (the check reads the whole file)');
ok($hchk('    // filler line to make the file large, never carried ........................................')[0] === 'stale', 'an OLD block that occurs many times in the whole file → stale');
ok($hchk('⋯⋯ lines 7–8 of 9 not carried ⋯⋯')[0] === 'stale', 'a gap line is not the file\'s text → stale');
$two = DraftCheck::collect($t, ['app/admin/huge.php', 'app/lib/Foo.php'], null, ['app/admin/huge.php' => ['tv_one', 'tv_two', 'tv_three']]);
ok($two['why'] === '' && strlen($two['files']['app/admin/huge.php']['text']) < 7000 && DraftCheck::fits($t, $two), 'what fits is what is carried, not the whole file');
ok(DraftCheck::blockEnd("function f() { \$r = /[&<>\"']/g; return '}'; } X", 0) === strlen("function f() { \$r = /[&<>\"']/g; return '}'; }") && DraftCheck::blockEnd("abstract function g(): int; X", 0) === strlen('abstract function g(): int;'), 'brace matching skips a JavaScript regex literal; a body-less method ends at its ";"');

$n = DraftCheck::collect($t, ['app/lib/New.php']); ok($n['why'] === '' && $n['files']['app/lib/New.php']['fp'] === 'new' && str_contains(DraftCheck::prompt($t, $n), 'a new file'), 'a new file is carried as new');
ok(DraftCheck::collect($t, ['app/lib'])['why'] !== '', 'a folder is not a file');
$fp = DraftCheck::fp($files['app/lib/Foo.php']);

// ---- the limits are Thresholds settings (decisions/0163, 0171; #628)
foreach (DraftCheck::LIMITS as $k) ok(isset(Thresholds::GATES[$k]) && Thresholds::GATES[$k][1] === 'number', "$k is a setting in the Thresholds register");
ok(!defined('DraftCheck::MAX_FILE_BYTES') && !defined('DraftCheck::MAX_CARRY_BYTES') && !defined('DraftCheck::MAX_FILES') && !defined('DraftCheck::MAX_DRAFTS') && !defined('DraftCheck::COLLECT_PER_DAY'), 'no limit left only in code');
SearchIndex::$s['gate:draft_max_files'] = json_encode(['v' => 1, 'by' => 1, 'at' => 'now']); DraftCheck::limits($pdo);
ok(DraftCheck::lim('draft_max_files') === 1 && str_contains(DraftCheck::collect($t, ['app/lib/Foo.php', 'app/lib/New.php'])['why'], 'at most 1'), 'a setting made in Thresholds is what the draft obeys');
SearchIndex::$s = []; $mp = new ReflectionProperty(Thresholds::class, 'memo'); $mp->setAccessible(true); $mp->setValue(null, []); DraftCheck::limits($pdo); ok(DraftCheck::lim('draft_max_files') === 12, '… and without one, its default');

// ---- parse
$good = "PLAN:\n- a() returns 2\nFILES:\napp/lib/Foo.php @ $fp\nCHANGES:\n=== app/lib/Foo.php ===\n<<<<<<< OLD\nreturn 1;\n=======\nreturn 2;\n>>>>>>> NEW\n";
$d = DraftCheck::parse($good);
ok($d['ok'] && $d['files'] === ['app/lib/Foo.php' => $fp] && $d['changes'] === [['app/lib/Foo.php', 'return 1;', 'return 2;']] && $d['plan'] === '- a() returns 2', 'a draft in the format parses');
ok(!DraftCheck::parse("I can't draft this: I can't see the repository.")['ok'], 'the old "can\'t see the repository" answer is not a draft');
ok(!DraftCheck::parse("PLAN:\nx\nFILES:\napp/lib/Foo.php @ $fp\n")['ok'], 'no CHANGES: not a draft');
ok(!DraftCheck::parse(str_replace('app/lib/Foo.php @', 'app/lib/Bar.php @', $good))['ok'], 'a change to a file FILES does not list is refused');
$q = DraftCheck::parse($good . "QUESTIONS:\n- Which tier is this?\n"); ok(!$q['ok'] && $q['questions'] === ['Which tier is this?'], 'questions make it not ready');
// G22 (c): "none" under QUESTIONS is no question (#678's "- none", #43's "None.")
foreach (["- none", "None.", "n/a", "-", "No questions.", "- None", "* nothing"] as $nq) { $q = DraftCheck::parse($good . "QUESTIONS:\n" . $nq . "\n"); ok($q['ok'] && $q['questions'] === [], 'QUESTIONS "' . $nq . '" is no question: the draft is ready'); }
$q = DraftCheck::parse($good . "QUESTIONS:\n- none\n- Which lane owns it?\n"); ok(!$q['ok'] && $q['questions'] === ['Which lane owns it?'], 'a real question beside a "none" still counts');
ok(!DraftCheck::noQuestion('None of the callers pass a tier: which default?'), 'a question that starts with "None" is a question');
ok(DraftCheck::parse("PLAN:\nx\nFILES:\nnot a path\nCHANGES:\n")['ok'] === false, 'junk is not a draft');

// ---- (b) check
$live = function () use (&$files) { DraftCheck::$read = function ($p) use (&$files) { return $files[$p] ?? null; }; };
$live(); $no = fn (array $p) => ''; $ctx = $c['ctx']; $scope = ['app/lib/Foo.php'];
$chk = fn (array $tt, array $dd, array $cx = null, float $m = 1.0, ?callable $rk = null) => DraftCheck::check($tt, $cx ?? $ctx, $dd, $scope, $m, $read, $rk ?? $no);
ok($chk($t, $d)[0] === 'pass', 'a good draft passes: ' . $chk($t, $d)[1]);
ok($chk($t, DraftCheck::parse('nope'))[0] === 'questions', 'not the format → questions');
ok($chk($t, $q)[0] === 'questions', 'questions → questions');
ok($chk(['goal' => 'changed'] + $t, $d)[0] === 'stale', 'the ticket changed → stale');
foreach ([['stage', 'planning'], ['stage', 'implementation'], ['cleared_at', '2026-12-09'], ['undone_at', '2026-12-09'], ['state', 'withdrawn']] as [$k, $v]) ok($chk([$k => $v] + $t, $d)[0] === 'stale', "not open at Building ($k) → stale");
$files['app/lib/Foo.php'] .= "// edited\n"; $live();
ok(str_contains($chk($t, $d)[1], 'changed on the live site') && $chk($t, $d)[0] === 'redraft', 'a file changed since its fingerprint → redraft (another release moved it: the pipeline\'s, not the draft\'s; G22)');
$files['app/lib/Foo.php'] = str_replace("// edited\n", '', $files['app/lib/Foo.php']); $live();
$d2 = $d; $d2['changes'][0][1] = 'return 9;'; ok($chk($t, $d2)[0] === 'stale', 'an OLD block that is not in the file → stale');
$d3 = $d; $d3['changes'][0][1] = ' '; ok($chk($t, $d3)[0] === 'stale', 'an OLD block must match once');
$d4 = $d; $d4['files'] = ['app/lib/Foo.php' => '0000000000000000']; ok($chk($t, $d4)[0] === 'stale', 'a wrong fingerprint in the draft → stale');
$d5 = $d; $d5['files']['app/lib/Other.php'] = 'new'; $d5['changes'][] = ['app/lib/Other.php', '', 'x']; ok($chk($t, $d5)[0] === 'questions' && str_contains($chk($t, $d5)[1], 'not a file the ticket'), 'out of scope → questions');
$d6 = $d; $d6['changes'][0][2] = str_repeat('y', 50000); ok($chk($t, $d6)[0] === 'questions', 'too large a change → questions');
$d7 = $d; for ($i = 0; $i < 13; $i++) $d7['files']["app/lib/F$i.php"] = 'new'; ok($chk($t, $d7)[0] === 'questions', 'too many files → questions');
$d8 = $d; $d8['changes'][] = ['app/lib/Foo.php', '', 'x']; ok($chk($t, $d8)[0] === 'questions', 'an empty OLD on an existing file → questions');
ok($chk($t, $d, null, 1.0, fn (array $p) => 'Money, billing')[0] === 'high-risk', 'a high-risk territory → Tier 4');
ok($chk($t, $d, null, 49.5)[0] === 'budget' && $chk($t, $d, null, 47.0)[0] === 'pass', 'no budget room → budget; room → pass');
ok($chk($t, $d, [])[0] === 'stale', 'no kept context → stale');
$live();

// ---- records: context, results, the apply gate, review first
DraftCheck::keepContext($pdo, 7, $ctx); ok(DraftCheck::contextOf($pdo, 7) === $ctx, 'the context is kept on the ticket and read back');
ok(DraftCheck::resultOf('Draft check: pass — fine') === 'pass' && DraftCheck::resultOf('Draft check: high-risk — x') === 'high-risk' && DraftCheck::resultOf('Draft check: other') === '', 'results parse');
ok(DraftCheck::startsApply('decision', 'Draft check: pass — ok') && DraftCheck::startsApply('decision', 'Draft review: approved — ok') && !DraftCheck::startsApply('decision', 'Draft check: stale — x') && !DraftCheck::startsApply('result', 'Draft check: pass') && !DraftCheck::startsApply('decision', 'Called a task session (apply)'), 'which records start an apply');
$R = fn (string $k, string $b, string $role = 'project-manager') => QueueDispatch::record($pdo, 7, 'x', $k, $b, $role);
ok(DraftCheck::applyGate($pdo, 7) === '', 'a ticket with no site draft is not gated (a session\'s own batch)');
$R('result', "Batch msgbatch_1 ended. Cost: \$0.1.\nOutput: research/ai-results/site-draft-7/draft-7.md, research/ai-results/site-draft-7/cost.json.");
ok(str_contains(DraftCheck::applyGate($pdo, 7), 'not been checked'), 'a draft not yet checked does not apply');
$R('decision', 'Draft check: stale — a file changed'); ok(str_contains(DraftCheck::applyGate($pdo, 7), 'stale'), 'a stale draft does not apply');
$R('decision', 'Draft check: pass — ok');
// #628 R2 (Jason's ruling 1 of 2026-12-10, move 1990): the check decides; no person-review gate
ok(DraftCheck::applyGate($pdo, 7) === '', 'the check decides: a passing draft applies at once, with no review record');
ok(!method_exists('DraftCheck', 'reviewFirst') && !method_exists('DraftCheck', 'waiting') && !defined('DraftCheck::SWITCH'), 'review-first is replaced: no switch, no waiting list');
$R('decision', 'Draft check: high-risk — Money'); ok(str_contains(DraftCheck::applyGate($pdo, 7), 'Tier 4'), 'high-risk still waits for its Tier 4 review');
$R('decision', 'Tier 4 review of the draft: pass — fine', 'CFO'); ok(DraftCheck::applyGate($pdo, 7) === '', '… and applies once an executive\'s Tier 4 pass is recorded');

// ---- failed checks since the last resolution → the escalation flow (#628 R2; CEO Tier 4 ruling G3, move 2088)
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 12"); $pdo->exec("DELETE FROM ai_batches WHERE ticket = 12");
$R12 = fn (string $k, string $b) => QueueDispatch::record($pdo, 12, 'x', $k, $b, 'project-manager');
$pdo->exec("INSERT INTO ai_batches (ticket, status) VALUES (12, 'done')");
$R12('decision', 'Draft check: stale — a file changed'); ok(!DraftCheck::escalate($pdo, 12) && DraftCheck::failedChecks($pdo, 12) === 1, 'one failed check: redrafted, no escalation');
$R12('decision', 'Draft check: high-risk — Money'); ok(DraftCheck::failedChecks($pdo, 12) === 1, 'high-risk is not a failed check');
$R12('decision', 'Draft check: redraft — app/lib/X.php changed on the live site since the draft carried it (a → b).'); $R12('decision', 'Draft check: redraft — Its PLAN ' . DraftCheck::ASSUMED . 'Svc::X (app/lib/Svc.php).');
ok(DraftCheck::failedChecks($pdo, 12) === 1 && !DraftCheck::escalate($pdo, 12), 'the pipeline\'s redrafts (a moved file, an uncarried reference) are not failed checks: no escalation (G22)');
ok(DraftCheck::resultOf('Draft check: redraft — x') === 'redraft', 'resultOf reads redraft');
$R12('decision', 'Draft check: questions — Brief unclear'); ok(DraftCheck::escalate($pdo, 12), 'MAX_FAILS failed checks: the escalation help request');
ok(!DraftCheck::escalate($pdo, 12) && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 12 AND body LIKE 'Help request (escalation)%'")->fetchColumn() === 1, '… once while it is open');
ok(DraftCheck::escalated($pdo, 12) && !DraftCheck::mayDraft($pdo, 12), 'no draft while a session has it');
$last = (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = 12")->fetchColumn();
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = 'now' WHERE task_id = 12"); TaskCall::$at = $last;
ok(DraftCheck::failedChecks($pdo, 12) === 0 && !DraftCheck::escalated($pdo, 12) && DraftCheck::mayDraft($pdo, 12), 'after the session\'s resolution: the count starts again and drafts resume');
TaskCall::$at = 0;

// ---- a draft gone stale before its apply (#628, 2026-12-10: calls 4-261210163002 and 891-261210163003 became failures and help requests)
ok(DraftCheck::staleAtApply("apply_draft refused: the draft's fingerprint 0123456789abcdef doesn't match the live file") && DraftCheck::staleAtApply('Refused (stale): app/lib/X.php: the draft names fingerprint 0123456789abcdef, the live file is fedcba9876543210'), 'the fingerprint refusal is read as stale, in the session\'s words or apply_draft.py\'s');
ok(!DraftCheck::staleAtApply('app/lib/X.php block 2 (OLD begins "x") occurs 0 times in the live file') && !DraftCheck::staleAtApply('tests failed'), '… and nothing else is');
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 13"); $pdo->exec("DELETE FROM ai_batches WHERE ticket = 13");
$R13 = fn (string $k, string $b) => QueueDispatch::record($pdo, 13, 'x', $k, $b, 'project-manager');
$pdo->exec("INSERT INTO ai_batches (ticket, status) VALUES (13, 'done')");
$R13('result', "Batch msgbatch_13 ended.\nOutput: research/ai-results/site-draft-13/draft-13.md.");
$R13('decision', 'Draft check: stale — a file changed'); $R13('decision', 'Draft check: pass — ok');
ok(DraftCheck::applyGate($pdo, 13) === '' && !DraftCheck::mayDraft($pdo, 13), 'a passed draft applies and is not redrafted');
TeamRunner::$asked = [];
$line = DraftCheck::onStaleApply($pdo, 13, '13-261210163002', "apply_draft refused: the draft's fingerprint 0123456789abcdef doesn't match the live file · run: https://github.com/x/actions/runs/1");
$rec = (string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = 13 ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_starts_with($rec, DraftCheck::AT_APPLY . 'task call 13-261210163002: apply_draft refused') && !str_contains($rec, 'run: https') && DraftCheck::resultOf($rec) === 'stale', 'the reason is carried on the ticket as a stale check (the run link left to the outcome record)');
ok(TeamRunner::$asked === [13] && $line === 'Draft asked for #13', 'the redraft is asked at once (TeamRunner::onPlan, R38)');
ok(DraftCheck::mayDraft($pdo, 13) && str_contains(DraftCheck::applyGate($pdo, 13), 'stale'), 'the redraft may start (2 checked drafts of draft_max 3: the at-apply record is not one), and the stale draft is not applied');
ok(DraftCheck::failedChecks($pdo, 13) === 1 && !DraftCheck::escalate($pdo, 13), 'it is not a failed check: the one earlier stale stays the only one, no escalation');
ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 13 AND kind IN ('question', 'incident')")->fetchColumn() === 0, 'no help request and no incident');
$R13('decision', 'Draft check: questions — Brief unclear'); ok(DraftCheck::escalate($pdo, 13), 'a redraft that fails its check goes the normal way (2 failed checks: escalation)');

// ---- redraft rules
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 8");
$R8 = fn (string $k, string $b) => QueueDispatch::record($pdo, 8, 'x', $k, $b, 'project-manager');
ok(DraftCheck::mayDraft($pdo, 8), 'no batch yet: may draft');
DraftCheck::backToPm($pdo, 8, 'Brief missing'); DraftCheck::backToPm($pdo, 8, 'Brief missing');
ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 8 AND kind = 'question'")->fetchColumn() === 1, 'back to the PM once while its ask is open');
ok(!DraftCheck::mayDraft($pdo, 8), 'not drafted while the PM\'s ask is open');
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = 'now' WHERE task_id = 8"); ok(DraftCheck::mayDraft($pdo, 8), 'after the PM fills it: may draft');
$pdo->exec("INSERT INTO ai_batches (ticket, status) VALUES (8, 'done')");
ok(DraftCheck::mayDraft($pdo, 8), 'a batch with no check record (sent before the check, #445): it counts as needing a redraft');
$R8('decision', 'Draft check: pass — first'); ok(!DraftCheck::mayDraft($pdo, 8), 'a batch whose check passed: no second draft');
$R8('decision', 'Draft check: stale — x'); ok(DraftCheck::mayDraft($pdo, 8), 'stale → redraft by batch');
$pdo->exec("INSERT INTO ai_batches (ticket, status) VALUES (8, 'sent')"); ok(!DraftCheck::mayDraft($pdo, 8), 'not while a batch is out');
$pdo->exec("UPDATE ai_batches SET status = 'done' WHERE ticket = 8"); $R8('decision', 'Draft check: stale — y');
ok(!DraftCheck::mayDraft($pdo, 8), 'three checked drafts at most');
$pdo->exec("DELETE FROM ai_batches WHERE ticket = 8"); $pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 8"); $pdo->exec("INSERT INTO ai_batches (ticket, status) VALUES (8, 'done')");
$R8('decision', 'Draft check: pass — ok'); ok(!DraftCheck::mayDraft($pdo, 8), 'a pass is not redrafted'); $R8('decision', 'Draft review: returned — wrong approach'); ok(DraftCheck::mayDraft($pdo, 8), 'a review that returns it → redraft');

// ---- references, unseen assumptions, numbers in code (#628, 2026-12-10: 5 of 7 returned drafts guessed code their input didn't carry,
// 1 put a limit in code; evidence on #628's record of 13:20 UTC)
ok(DraftCheck::refsIn("Operations::register() and OutsideServices::COMPANIES[\$k][3], PDO::FETCH_ASSOC, self::x, static::y, Foo::class, \\Ns\\Bar::z, Cache::\$hits, Operations::register again")
    === ['Operations' => ['register'], 'OutsideServices' => ['COMPANIES'], 'Cache' => ['$hits']], 'refsIn: Class::member once each; self/static, ::class, namespaced and PHP\'s own classes left out; a property keeps its $');
$svc = "<?php\nfinal class Svc\n{\n    /** The companies: [name, kind, plan, [[label, url], …]]. */\n    public const COMPANIES = [\n        'cf' => ['Cloudflare', 'cdn', 0, [['Dashboard', 'https://dash.example/;x'], ['Billing', 'https://dash.example/billing']]],\n    ];\n    private static \$hits = 0;\n    public static function other(): int { return 1; }\n}\n";
$sched = "<?php\nfinal class Sched\n{\n    /** Runs a job; its shutdown records ok=0 only on a fatal error. */\n    public static function run(string \$job): void\n    {\n        register_shutdown_function(function () { \$e = error_get_last(); \$ok = \$e && in_array(\$e['type'], [E_ERROR, E_USER_ERROR], true) ? 0 : 1; });\n    }\n}\n";
$files['app/lib/Svc.php'] = $svc; $files['app/lib/crawler/Sched.php'] = $sched;
$ex = DraftCheck::excerpt($svc, ['COMPANIES', '$hits', 'nothing'], true, 0);
ok($ex['found'] === ['COMPANIES', '$hits'] && $ex['missing'] === ['nothing'] && str_contains($ex['text'], "['Billing', 'https://dash.example/billing']]],\n    ];") && str_contains($ex['text'], 'The companies: [name, kind') && str_contains($ex['text'], 'private static $hits = 0;') && !str_contains($ex['text'], 'function other') && !str_contains($ex['text'], 'final class Svc'), 'excerpt carries a constant (with its docblock, past a ";" in a string, to its own ";") and a property; with no head lines');
$tr = ['build_brief' => 'Read the bill link from Svc::COMPANIES; end like Sched::run expects; Foo::a stays; Nope::x; PDO::FETCH_ASSOC.'] + $t;
$cr = DraftCheck::collect($tr, ['app/lib/Foo.php']);
ok($cr['why'] === '' && array_keys($cr['refs']) === ['app/lib/Svc.php', 'app/lib/crawler/Sched.php'] && $cr['refs']['app/lib/Svc.php']['names'] === ['Svc::COMPANIES'] && $cr['refs']['app/lib/crawler/Sched.php']['fp'] === DraftCheck::fp($sched), 'collect carries each Class::member the ticket names as a reference from the live mirror (app/lib and its folders), fingerprinted; a carried file\'s class and an unknown class are not references: ' . $cr['why']);
ok($cr['ctx']['v'] === 2 && $cr['ctx']['refs'] === ['Svc::COMPANIES', 'Sched::run'] && $cr['ctx']['excerpts'] === [] && !isset($cr['ctx']['files']['app/lib/Svc.php']), 'the context names the references given (never as files)');
$pr = DraftCheck::prompt($tr, $cr);
ok(str_contains($pr, 'REFERENCES (read-only') && str_contains($pr, '<reference path="app/lib/crawler/Sched.php" fingerprint="' . DraftCheck::fp($sched) . '" names="Sched::run">') && str_contains($pr, 'records ok=0 only on a fatal error') && str_contains($pr, 'never change them or list them in FILES'), 'the prompt carries them, labelled read-only');
ok(str_contains(implode(' ', array_column(DraftCheck::RULES, 1)), 'never a number in code') && str_contains(implode(' ', array_column(DraftCheck::RULES, 1)), 'Never guess code you were not given') && str_contains(DraftCheck::formatWords(), 'name the code it is about as Class::member'), 'the rules and the format say both (limits are Thresholds settings; name what you assume)');
$crm = DraftCheck::collect($tr, ['app/lib/Foo.php'], null, ['@refs' => ['Other::thing', 'Svc::$hits']]);
ok(($crm['refs']['app/lib/Svc.php']['names'] ?? []) === ['Svc::COMPANIES', 'Svc::$hits'] && !isset($crm['refs']['app/lib/Other.php']), 'a past check\'s assumed names (fnsFor\'s @refs) are carried too');
$files['app/lib/Big2.php'] = "<?php\nfinal class Big2 { public const ALL = [\n" . str_repeat("  'x',\n", (int) ($room / 6) + 10) . "]; }\n";
$cb = DraftCheck::collect(['build_brief' => 'Big2::ALL is long.'] + $t, ['app/lib/Foo.php']);
ok($cb['why'] === '' && $cb['refs'] === [] && DraftCheck::fits($t, $cb), 'references that don\'t fit the model are dropped first; the draft is still asked');
$rd = function ($p) use ($svc) { return $p === 'app/lib/Svc.php' ? [502, null] : DraftCheck::mirrorRead($p); };
$cf = DraftCheck::collect($tr, ['app/lib/Foo.php'], $rd); ok($cf['retry'] && str_contains($cf['why'], 'a reference the ticket names') && !$cf['files'], 'the mirror not answering for a reference: asked again later');
$files['app/lib/Huge.php'] = "<?php\nfinal class Huge {\n    public static function one(): int { return 1; }\n" . $pad . "    public static function two(): int { return 2; }\n" . $pad . "}\n";
$ch = DraftCheck::collect(['build_brief' => 'Change Huge::one; it reads Huge::two.'] + $t, ['app/lib/Huge.php'], null, ['app/lib/Huge.php' => ['one']]);
ok($ch['why'] === '' && ($ch['files']['app/lib/Huge.php']['excerpt'] ?? null) === ['one', 'two'] && $ch['ctx']['excerpts'] === ['app/lib/Huge.php' => ['one', 'two']] && !isset($ch['refs']['app/lib/Huge.php']) && isset($ch['refs']['app/lib/Foo.php']), 'a carried file too large to carry whole: the members the ticket names ride in its excerpts (a carried file is never a reference; Done when\'s Foo::a is one): ' . $ch['why']);
unset($files['app/lib/Huge.php'], $files['app/lib/Big2.php']);
// check: an Assumes line about code not given (#843's own words); given; unknown; not defined there
$files['app/lib/Foo.php'] = "<?php\nfinal class Foo {\n    public static function a(): int { return 1; }\n    const KEEP = 3;\n}\n"; $fpf = DraftCheck::fp($files['app/lib/Foo.php']);
$da = fn (string $plan, string $new = '    public static function a(): int { return 2; }') => DraftCheck::parse("PLAN:\n$plan\nFILES:\napp/lib/Foo.php @ $fpf\nCHANGES:\n=== app/lib/Foo.php ===\n<<<<<<< OLD\n    public static function a(): int { return 1; }\n=======\n$new\n>>>>>>> NEW\n");
$ctxr = DraftCheck::collect($tr, ['app/lib/Foo.php'])['ctx']; $ctx0 = ['refs' => [], 'excerpts' => []] + $ctxr;
$ck = fn ($dd, $cx, $sc = ['app/lib/Foo.php']) => DraftCheck::check($tr, $cx, $dd, $sc, 1.0, $read, $no);
ok(DraftCheck::assumeLines("- x\n- Assumes: Sched::run('staging_night_tick') marks the run as ran unless the script exits non-zero.\n- Because I can't see `QuickBooksPay`, try shapes\n- y") === ["- Assumes: Sched::run('staging_night_tick') marks the run as ran unless the script exits non-zero.", "- Because I can't see `QuickBooksPay`, try shapes"], 'assumeLines: an Assumes line and an "I can\'t see" line (#843 r1, #21 r3)');
$r1 = $ck($da("- Assumes: Sched::run('staging_night_tick') marks the run as ran unless the script exits non-zero."), $ctx0);
ok($r1[0] === 'redraft' && str_contains($r1[1], DraftCheck::ASSUMED . 'Sched::run (app/lib/crawler/Sched.php)'), 'a draft assuming code it wasn\'t given (defined in the live app/lib) → stale, naming it, for a redraft that carries it: ' . $r1[1]);
ok($ck($da("- Assumes: Sched::run marks it ran."), $ctxr)[0] === 'pass', 'given as a reference → pass');
ok($ck($da("- Assumes: Foo::a is called once; Nope::x exists; Svc::nothing is a list; PDO::FETCH_ASSOC rows."), $ctx0)[0] === 'pass', 'a carried file\'s class, a class not in the mirror, a member not defined there, PHP\'s own: not refused on a guess');
$ra = $ck($da("- Svc::COMPANIES is read (nothing taken on faith)."), $ctx0); ok($ra[0] === "pass", "only assumption lines count: " . $ra[1]);
ok($ck($da("- Assumes: Svc::COMPANIES[\$k][3] is the bill url."), ['refs' => [], 'v' => 1] + $ctxr)[0] === 'redraft', 'an older context (v1, no references): the class\'s file not carried → redraft');
ok($ck($da("- Assumes: Foo::a."), ['excerpts' => ['app/lib/Foo.php' => ['a']]] + $ctxr)[0] === 'pass' && $ck($da("- Assumes: Foo::a."), ['excerpts' => ['app/lib/Foo.php' => ['b']]] + $ctxr)[0] === 'redraft', 'a file carried as excerpts gives only the functions it carried');
// numbers in code (#842: BUDGET_SECS = 80)
$n1 = $ck($da('- x', "    private const BUDGET_SECS = 80;   // under the worker's 120 s read\n    public static function a(): int { return 2; }"), $ctxr);
ok($n1[0] === 'questions' && str_contains($n1[1], DraftCheck::NUMBER . 'BUDGET_SECS = 80 (app/lib/Foo.php)') && str_contains($n1[1], 'Add app/lib/Thresholds.php to the scope') && DraftCheck::collectDue('Draft needs the Project Manager: ' . $n1[1], 0, 0, true) === '', 'a new numeric constant → questions the collect call answers (add Thresholds.php to the scope): ' . $n1[1]);
$files['app/lib/Thresholds.php'] = "<?php\n";
$n2 = $ck($da('- x', "    const MAX_ROWS = 2000;\n    public static function a(): int { return 2; }"), $ctxr, ['app/lib/Foo.php', 'app/lib/Thresholds.php']);
ok($n2[0] === 'stale' && str_contains($n2[1], 'The redraft adds that key'), 'Thresholds.php in scope → stale (redrafted with the key)');
ok($ck($da('- x', "    define('TV_WAIT', 30);\n    public static function a(): int { return 2; }"), $ctxr)[0] === 'questions', 'define() too');
ok($ck($da('- x', "    const HTTP_GONE = 410;   // RFC 9110: https://www.rfc-editor.org/rfc/rfc9110#410\n    public static function a(): int { return 2; }"), $ctxr)[0] === 'pass', 'a fixed fact citing its source on its line → pass');
ok($ck($da('- x', "    const KEEP = 4;\n    public static function a(): int { return 2; }"), $ctxr)[0] === 'pass' && $ck($da('- x', "    const NAME = 'x';\n    public static function a(): int { return 2; }"), $ctxr)[0] === 'pass', 'a constant the live file has already, or not a number → pass');
// a table not classed for staging (#890; decisions/0165 §3, the zip check's R14: #22's call and corrections-1 were blocked at send)
ok(DraftCheck::tablesIn("CREATE TABLE IF NOT EXISTS widget_posts (id INT)\n\$p->exec('CREATE TABLE IF NOT EXISTS ' . Database::t('gizmo_rows') . ' (id INT)'); CREATE TABLE `odd_one` (x INT); CREATE TEMPORARY TABLE tmp_x (y INT)") === ['widget_posts', 'gizmo_rows', 'odd_one'], 'tablesIn: plain, through Database::t(), backticked; a temporary table is not one');
$regT = "<?php\nfinal class StagingTables {\n    public const RECORDS = ['entities', 'widget_old'];\n    public const FOLLOWS_LIKE = ['/_cache\$/', '/^search_/'];\n}\n";
ok(DraftCheck::classed($regT, '', 'widget_old') && DraftCheck::classed($regT, '', 'thing_cache') && !DraftCheck::classed($regT, '', 'widget_posts') && DraftCheck::classed($regT, "'widget_posts',", 'widget_posts'), 'classed: a quoted name, a FOLLOWS_LIKE pattern, or the draft\'s own addition to the register');
$files['app/lib/staging-tables.php'] = $regT;
$mk = fn (string $tb) => "    public static function ensure(PDO \$p): void { \$p->exec('CREATE TABLE IF NOT EXISTS $tb (id INT)'); }\n    public static function a(): int { return 2; }";
$u1 = $ck($da('- x', $mk('widget_posts')), $ctxr);
ok($u1[0] === 'questions' && str_contains($u1[1], DraftCheck::UNCLASSED . 'widget_posts (app/lib/Foo.php)') && str_contains($u1[1], 'Add app/lib/staging-tables.php to the scope') && DraftCheck::collectDue('Draft needs the Project Manager: ' . $u1[1], 0, 0, true) === '', 'a new table not classed → questions the collect call answers: ' . $u1[1]);
ok($ck($da('- x', $mk('widget_posts')), $ctxr, ['app/lib/Foo.php', 'app/lib/staging-tables.php'])[0] === 'stale', 'the register in scope → stale (the redraft classes it)');
ok($ck($da('- x', $mk('widget_old')), $ctxr)[0] === 'pass' && $ck($da('- x', $mk('thing_cache')), $ctxr)[0] === 'pass', 'a classed table, or one a pattern classes → pass');
unset($files['app/lib/staging-tables.php']); ok($ck($da('- x', $mk('widget_posts')), $ctxr)[0] === 'pass', 'the register not read: not refused on a guess (the zip check still blocks)');
ok(str_contains(implode(' ', array_column(DraftCheck::RULES, 1)), 'classed in app/lib/staging-tables.php'), 'the rules say it');
$files['app/lib/Foo.php'] = "<?php\nfinal class Foo { public static function a(): int { return 1; } }\n";
// feedback keeps the reviewer's fault through a check's automatic redraft
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 9"); $R9 = fn (string $b) => QueueDispatch::record($pdo, 9, 'x', 'decision', $b, 'CEO');
$R9('Draft review: returned — the bill link is a list of [label, url] pairs'); $R9('Draft check: stale — Its PLAN ' . DraftCheck::ASSUMED . 'Svc::COMPANIES (app/lib/Svc.php). The redraft carries …');
$fb = DraftCheck::feedback($pdo, 9); ok(str_contains($fb, 'a list of [label, url] pairs') && str_contains($fb, DraftCheck::ASSUMED), 'feedback: the review and the newer check both ride');
ok(!str_contains($fb, DraftCheck::FRESH), 'a draft\'s own stale check carries no "carried fresh" note');
$R9('Draft check: redraft — app/lib/Svc.php changed on the live site since the draft carried it (aaaa → bbbb).');
$fb = DraftCheck::feedback($pdo, 9); ok(str_contains($fb, 'changed on the live site') && str_contains($fb, DraftCheck::FRESH), 'G22 (d): after a moved file the redraft is told the files are carried fresh, so it drafts instead of asking about the fingerprint');
$R9('Draft check: pass — ok'); $R9('Draft review: returned — second fault'); $fb = DraftCheck::feedback($pdo, 9);
ok(str_contains($fb, 'second fault') && !str_contains($fb, 'pairs') && !str_contains($fb, DraftCheck::ASSUMED), 'feedback: a newer review alone when no check is newer');

// ---- the wiring, from the files themselves
$src = fn (string $f) => file_get_contents($dir . '/' . $f);
$br = $src('BatchRun.php'); $tr = $src('TeamRunner.php'); $tc = $src('TaskCall.php'); $qd = $src('QueueDispatch.php'); $gt = $src('GaugeTasks.php'); $sw = $src('Switches.php');
ok(str_contains($br, 'DraftCheck::onAnswer($pdo, $ticket, $tx)') && str_contains($br, "string \$tag = ''") && str_contains($br, "'site:draft-' . \$ticket . (\$tag"), 'BatchRun checks a settled site draft and names a redraft apart');
$dsrc = (string) file_get_contents($dir . '/DraftCheck.php'); $oa = substr($dsrc, strpos($dsrc, 'public static function onAnswer('), 2600);
ok(str_contains($oa, "\$res === 'redraft' && !str_contains(\$why, 'did not answer')") && str_contains($oa, 'TeamRunner::onPlan($pdo, $id)') && !in_array('redraft', DraftCheck::FAILED, true), 'G22: onAnswer redrafts the pipeline\'s redraft at once (a mirror that didn\'t answer waits for the next run), never as a failed check');
ok(str_contains($tr, 'DraftCheck::collect($t, DraftCheck::scopeFor($pdo, $t), $read, DraftCheck::fnsFor($pdo, $t))') && str_contains($tr, 'DraftCheck::mayDraft($pdo, $id)') && str_contains($tr, 'DraftCheck::backToPm') && str_contains($tr, 'DraftCheck::keepContext') && str_contains($tr, 'public static function draftJob(array $t, ?array $collected = null)') && str_contains($tr, "'system' => DraftCheck::system()") && str_contains($tr, "'model' => DraftCheck::DRAFT_MODEL, 'max_tokens' => DraftCheck::DRAFT_OUT_TOKENS"), 'the draft collects first and goes back to the PM when it can\'t');
ok(str_contains($tc, 'DraftCheck::applyGate($pdo, $id)') && str_contains($tc, 'DraftCheck::startsApply($kind, $body)'), 'TaskCall asks the gate and starts on a pass or approval');
ok(str_contains($qd, "['outcome', 'result', 'answer', 'decision']"), 'QueueDispatch passes decision records to TaskCall');
ok(!str_contains($gt, "'draft_review'") && !str_contains($sw, "'draft_review_first'") && !str_contains($tc . $gt, 'DraftCheck::waiting'), 'review-first is gone from the PM\'s status and the switches (#628 R2)');
foreach (['DraftCheck', 'BatchRun', 'TeamRunner', 'TaskCall', 'QueueDispatch', 'GaugeTasks', 'Switches'] as $f) { exec('php -l ' . escapeshellarg($dir . '/' . $f . '.php') . ' 2>&1', $o, $rc); ok($rc === 0, "$f parses"); }
ok(!preg_match('/\breadonly\s+(class|public|private|protected|\$)|\benum\s+\w+\s*[{:]/', $src('DraftCheck.php')), 'PHP 8.0 (R37)');
// #887: a limit assigned to a variable or plain name is caught, and the side-effect rule is in the review's rules
ok(str_contains($src('DraftCheck.php'), '#887: a literal assigned to a limit-like name') && str_contains($src('DraftCheck.php'), "'R7 (side effects)'") && str_contains($src('DraftCheck.php'), "'0180 §4'"), '#887: DraftCheck catches limits assigned to variables and carries 0180 §4 and the R7 side-effect rule');
echo "draftcheck: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
