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
require $w . '/DraftCheck.php'; require $w . '/SearchIndex.php';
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
ok(str_contains($chk($t, $d)[1], 'changed on the live site') && $chk($t, $d)[0] === 'stale', 'a file changed since its fingerprint → stale');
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
ok(str_contains(DraftCheck::applyGate($pdo, 7), 'review first'), 'review first (on): a passing draft waits');
ok(DraftCheck::waiting($pdo) === [7], 'the PM\'s status lists it as waiting for review');
$R('decision', 'Draft review: approved — fine', 'Project Manager'); ok(str_contains(DraftCheck::applyGate($pdo, 7), 'review first'), 'only the CEO role\'s review counts');
$R('decision', 'Draft review: approved — fine', 'CEO'); ok(DraftCheck::applyGate($pdo, 7) === '' && DraftCheck::waiting($pdo) === [], 'the CEO role\'s approval releases the apply; nothing waits');
$R('decision', 'Draft check: pass — second'); ok(str_contains(DraftCheck::applyGate($pdo, 7), 'review first'), 'an approval of an older check does not carry to a newer draft');
Switches::$state = 'off'; ok(DraftCheck::applyGate($pdo, 7) === '' && DraftCheck::waiting($pdo) === [], 'review-first off: a passing draft applies at once');
Switches::$state = 'on';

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

// ---- the wiring, from the files themselves
$src = fn (string $f) => file_get_contents($dir . '/' . $f);
$br = $src('BatchRun.php'); $tr = $src('TeamRunner.php'); $tc = $src('TaskCall.php'); $qd = $src('QueueDispatch.php'); $gt = $src('GaugeTasks.php'); $sw = $src('Switches.php');
ok(str_contains($br, 'DraftCheck::onAnswer($pdo, $ticket, $tx)') && str_contains($br, "string \$tag = ''") && str_contains($br, "'site:draft-' . \$ticket . (\$tag"), 'BatchRun checks a settled site draft and names a redraft apart');
ok(str_contains($tr, 'DraftCheck::collect($t, DraftCheck::scopeFor($pdo, $t), $read, DraftCheck::fnsFor($pdo, $t))') && str_contains($tr, 'DraftCheck::mayDraft($pdo, $id)') && str_contains($tr, 'DraftCheck::backToPm') && str_contains($tr, 'DraftCheck::keepContext') && str_contains($tr, 'public static function draftJob(array $t, ?array $collected = null)') && str_contains($tr, "'system' => DraftCheck::system()") && str_contains($tr, "'model' => DraftCheck::DRAFT_MODEL, 'max_tokens' => DraftCheck::DRAFT_OUT_TOKENS"), 'the draft collects first and goes back to the PM when it can\'t');
ok(str_contains($tc, 'DraftCheck::applyGate($pdo, $id)') && str_contains($tc, 'DraftCheck::startsApply($kind, $body)'), 'TaskCall asks the gate and starts on a pass or approval');
ok(str_contains($qd, "['outcome', 'result', 'answer', 'decision']"), 'QueueDispatch passes decision records to TaskCall');
ok(str_contains($gt, "'draft_review' => isset(\$rev[(int) \$r['id']])") && str_contains($sw, "'draft_review_first'") && str_contains($sw, "'on'],\n        'staging_ai'"), 'the PM\'s status carries drafts waiting; the switch is on');
foreach (['DraftCheck', 'BatchRun', 'TeamRunner', 'TaskCall', 'QueueDispatch', 'GaugeTasks', 'Switches'] as $f) { exec('php -l ' . escapeshellarg($dir . '/' . $f . '.php') . ' 2>&1', $o, $rc); ok($rc === 0, "$f parses"); }
ok(!preg_match('/\breadonly\s+(class|public|private|protected|\$)|\benum\s+\w+\s*[{:]/', $src('DraftCheck.php')), 'PHP 8.0 (R37)');
echo "draftcheck: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
