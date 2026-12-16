<?php
// Ticket #2034 (Jason, 2026-12-16: "Stack prompt caching, model routing, effort tuning, and context/tool hygiene on top of the Message
// Batches API's 50% discount"; decisions/0183 §4.6): the request shape BatchRun sends. A job's files go before its question as cached
// blocks (a 1-hour marker when SHARE_1H jobs share them and they're big enough; none when no other job does); a shared group's first job
// goes first and the rest follow once it ends, with the same markers; a job's kind gives its model, effort and limit; the cost of a
// 1-hour write is 2×; the cache share is recorded. No database, no network.
// Run: php tools/batch-tests/batchrun_cache_test.php [mirror sync-app root or a build's app root] (default: ../traverse-3way-sync/sync-app)
declare(strict_types=1);
$root = rtrim($argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-app', '/') . '/lib/';
$lib = sys_get_temp_dir() . '/batchcache-test-' . getmypid() . '/lib';
@mkdir($lib, 0777, true);
copy($root . 'BatchRun.php', $lib . '/BatchRun.php');
file_put_contents($lib . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } public static function connection() { return $GLOBALS["pdo"]; } }');
file_put_contents($lib . '/Automation.php', '<?php final class Automation { public static function provider(string $p): ?string { return null; } }');
file_put_contents($lib . '/StagingGate.php', '<?php final class StagingGate { public static function hold(string $u, string $w = "", string $r = "", bool $b = false): ?string { return null; } }');
file_put_contents($lib . '/ApiBalance.php', '<?php final class ApiBalance { public static function stopWhy($p): string { return ""; } }');
file_put_contents($lib . '/AiClient.php', '<?php final class AiClient { public static function claudeKey(): string { return "k"; } }');
file_put_contents($lib . '/DocsRepo.php', '<?php final class DocsRepo { public static function now(string $p): ?string { return $GLOBALS["files"][$p] ?? null; } }');
file_put_contents($lib . '/QueueDispatch.php', '<?php final class QueueDispatch { public static function record(PDO $p, int $id, string $s, string $k, string $b, string $r = "", array $x = []): int { $GLOBALS["notes"][] = [$id, $k, $b]; return 1; }
  public static function incident(PDO $p, int $id, string $rule, string $who, string $what, string $ev, string $act, string $by = "", string $role = ""): int { $GLOBALS["notes"][] = [$id, "incident", $what]; return 1; } }');
file_put_contents($lib . '/AuditClock.php', '<?php final class AuditClock { public static function batchPayload(string $j, int $t, float $m, string $by = "pm"): array { return [["jobs" => $j], ""]; } }');
file_put_contents($lib . '/Thresholds.php', '<?php final class Thresholds { public static function get($p, string $k) { return 109.0; } }');
file_put_contents($lib . '/SearchIndex.php', '<?php final class SearchIndex { public static function state($p, string $k): string { return ""; } public static function setState($p, string $k, string $v): void {} }');
putenv('TV_TEST=1');

class StubStmt extends PDOStatement { public $v; public $sql; public function __construct() {} public function execute($a = null): bool { $GLOBALS['exec'][] = [$this->sql, $a]; return true; } public function fetch($m = 0, $o = 0, $x = 0): mixed { return $this->v; } public function fetchColumn($c = 0): mixed { return $this->v; } public function fetchAll($m = 0, ...$a): array { return []; } public function rowCount(): int { return 1; } }
class StubPDO extends PDO {
    public function __construct() {}
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) { $s = new StubStmt(); $s->sql = $sql; $s->v = str_contains($sql, 'GET_LOCK') ? 1 : (str_contains($sql, 'SUM(COALESCE') ? 0 : null); return $s; }
    #[\ReturnTypeWillChange] public function prepare($sql, $o = []) { $s = new StubStmt(); $s->sql = $sql; $s->v = false; return $s; }
    public function lastInsertId($n = null): string|false { return '7'; }
}
$fail = 0; $t = function (bool $ok, string $what, $show = null) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; if ($show !== null) echo '     ' . substr(json_encode($show), 0, 600) . "\n"; } };
require $lib . '/BatchRun.php';

$big = str_repeat('The shared rules and code every job reads. ', 120);           // ~5,300 characters: over MIN_CACHE_CHARS
$files = ['a/rules.md' => $big, 'a/code.php' => $big . '<?php // code', 'a/small.md' => 'tiny', 'a/own.md' => $big . 'own'];
$read = fn ($f) => $files[$f] ?? null;
$job = fn (string $id, array $x = []) => json_encode($x + ['id' => $id, 'ticket' => 2034, 'system' => 'You classify one Work ticket. ' . $big, 'prompt' => 'Ticket ' . $id . ': which lane?', 'files' => ['a/rules.md', 'a/code.php']]);
$ten = implode("\n", array_map(fn ($i) => $job('j' . $i, ['kind' => 'classify']), range(1, 10)));

// 1. ten jobs sharing files and rules: files first, question last, 1-hour markers on the system and the last shared file
[$r, $m, $e] = BatchRun::build($ten, 2034, $read);
$p = $r[0]['params']; $c = $p['messages'][0]['content'];
$t(count($r) === 10 && is_array($c) && count($c) === 3 && str_starts_with($c[0]['text'], '<file path="a/rules.md">') && str_starts_with($c[1]['text'], '<file path="a/code.php">') && $c[2]['text'] === 'Ticket j1: which lane?', 'a job\'s files go before its question, each its own block; the question is the last block', $c);
$t(($c[1]['cache_control'] ?? null) === ['type' => 'ephemeral', 'ttl' => '1h'] && !isset($c[0]['cache_control']) && !isset($c[2]['cache_control']), 'the last shared file carries the one files marker, 1 hour (10 jobs share it); the question carries none', $c);
$t(($p['system'][0]['cache_control'] ?? null) === ['type' => 'ephemeral', 'ttl' => '1h'], 'the shared system is cached an hour too (a 1-hour marker never follows a 5-minute one)', $p['system']);
$same = array_unique(array_map(fn ($q) => json_encode([$q['params']['system'], array_slice($q['params']['messages'][0]['content'], 0, 2)]), $r));
$t(count($same) === 1, 'all ten send the same bytes up to the marker: one prefix, read by nine');
// TTL order in every request: no 1-hour marker after a 5-minute one
$order = true; foreach ($r as $q) { $seen5 = false; foreach (array_merge($q['params']['system'] ?? [], is_array($q['params']['messages'][0]['content']) ? $q['params']['messages'][0]['content'] : []) as $b) { $tt = $b['cache_control']['ttl'] ?? (isset($b['cache_control']) ? '5m' : ''); if ($tt === '5m') $seen5 = true; if ($tt === '1h' && $seen5) $order = false; } }
$t($order && count(array_filter(array_merge($p['system'], $c), fn ($b) => isset($b['cache_control']))) <= 4, 'markers keep the API\'s order (1 hour before 5 minutes) and stay within 4');

// 2. a job no other job shares: no files marker (no write premium on bytes never read back); its system keeps a 5-minute marker (one-job draft batches reuse it)
[$r1] = BatchRun::build($job('solo', ['files' => ['a/own.md']]), 2034, $read);
$c1 = $r1[0]['params']['messages'][0]['content'];
$t(!str_contains(json_encode($c1), 'cache_control') && ($r1[0]['params']['system'][0]['cache_control'] ?? null) === ['type' => 'ephemeral'], 'a lone job: no marker on its files, a 5-minute one on its system', $r1[0]['params']);
// two jobs sharing: a 5-minute marker, not the 1-hour write
[$r2] = BatchRun::build($job('x1') . "\n" . $job('x2'), 2034, $read);
$t(($r2[0]['params']['messages'][0]['content'][1]['cache_control'] ?? null) === ['type' => 'ephemeral'], 'two jobs sharing: the 5-minute marker (the 2× write pays only from the third read)', $r2[0]['params']['messages'][0]['content'][1] ?? null);
// a prefix too small to cache never takes the 1-hour write
$tiny = fn (string $id) => json_encode(['id' => $id, 'ticket' => 2034, 'prompt' => 'q' . $id, 'files' => ['a/small.md']]);
[$r3] = BatchRun::build(implode("\n", [$tiny('s1'), $tiny('s2'), $tiny('s3')]), 2034, $read);
$t(($r3[0]['params']['messages'][0]['content'][0]['cache_control'] ?? null) === ['type' => 'ephemeral'] && BatchRun::split($r3)[1] === [], 'a prefix under MIN_CACHE_CHARS: no 1-hour write and no waiting', $r3[0]['params']);
// a file named twice is sent once
[$r4] = BatchRun::build($job('d', ['files' => ['a/rules.md', 'a/rules.md']]), 2034, $read);
$t(substr_count(implode('', array_column($r4[0]['params']['messages'][0]['content'], 'text')), '<file path="a/rules.md">') === 1, 'a file named twice is sent once');
// a job with no files is sent as it always was (a string)
[$r5] = BatchRun::build(json_encode(['id' => 'n', 'ticket' => 2034, 'prompt' => 'hi']), 2034, $read);
$t($r5[0]['params']['messages'][0]['content'] === 'hi' && $r5[0]['params']['model'] === 'claude-haiku-5-5' && $r5[0]['params']['max_tokens'] === 2000 && $r5[0]['params']['output_config'] === ['effort' => 'low'], 'no files, no kind: the same request as before (Haiku 5.5, low, 2000)', $r5[0]['params']);

// 3. model and effort by kind; a job's own choice wins; an unknown kind is refused
$k = function (array $x) use ($read) { [$q, , , $why] = BatchRun::build(json_encode($x + ['id' => 'k', 'ticket' => 2034, 'prompt' => 'p']), 2034, $read) + [3 => '']; return $q ? $q[0]['params'] : $why; };
$a = $k(['kind' => 'classify']); $t($a['model'] === 'claude-haiku-5-5' && $a['output_config']['effort'] === 'low' && $a['max_tokens'] === 1000 && !isset($a['thinking']), 'classify: Haiku 5.5, low effort, 1000 out', $a);
$a = $k(['kind' => 'check']); $t($a['model'] === 'claude-haiku-5-5' && $a['output_config']['effort'] === 'low', 'check: Haiku 5.5, low effort', $a);
$a = $k(['kind' => 'draft']); $t($a['model'] === 'claude-sonnet-5-5' && $a['output_config']['effort'] === 'low' && $a['max_tokens'] === 4000 && ($a['thinking']['type'] ?? '') === 'between_tools', 'draft: Sonnet 5.5, low, thinking between tools, 4000 out', $a);
$a = $k(['kind' => 'review']); $t($a['model'] === 'claude-sonnet-5-5' && ($a['thinking']['type'] ?? '') === 'between_tools', 'review: Sonnet 5.5', $a);
$a = $k(['kind' => 'hard']); $t($a['model'] === 'claude-opus-5-5' && $a['output_config']['effort'] === 'medium' && $a['max_tokens'] === 16000 && !isset($a['thinking']), 'hard: Opus 5.5 at medium (thinking can\'t be turned off there)', $a);
$a = $k(['kind' => 'classify', 'model' => 'claude-sonnet-5-5', 'effort' => 'medium', 'max_tokens' => 300]); $t($a['model'] === 'claude-sonnet-5-5' && $a['output_config']['effort'] === 'medium' && $a['max_tokens'] === 300, 'a job\'s own model, effort and limit win over its kind', $a);
$t(is_string($k(['kind' => 'poem'])) && str_contains($k(['kind' => 'poem']), 'unknown kind poem'), 'an unknown kind is refused before anything is sent');

// 4. the fan-out waits for the first answer (0183 §4.6): one lead per shared prefix now, the rest later; jobs sharing nothing go now
[$now, $later] = BatchRun::split($r);
$t(count($now) === 1 && $now[0]['custom_id'] === 'j1' && count($later) === 9, 'ten sharing: one goes now, nine wait for it', $later);
$mix = $ten . "\n" . $job('solo1', ['files' => ['a/own.md']]) . "\n" . json_encode(['id' => 'plain', 'ticket' => 2034, 'prompt' => 'hi']);
[$now] = BatchRun::split(BatchRun::build($mix, 2034, $read)[0]);
$t(array_column($now, 'custom_id') === ['j1', 'solo1', 'plain'], 'jobs that share nothing go with the lead, not after it', array_column($now, 'custom_id'));
// the rest, built alone from the file, sends the lead's exact prefix (its markers counted over the whole file)
[$rest] = BatchRun::build($ten, 2034, $read, ['j2', 'j3']);
$t(count($rest) === 2 && json_encode([$rest[0]['params']['system'], array_slice($rest[0]['params']['messages'][0]['content'], 0, 2)]) === json_encode([$r[0]['params']['system'], array_slice($r[0]['params']['messages'][0]['content'], 0, 2)]), 'the rest sends the lead\'s exact prefix, 1-hour markers and all');

// 5. submit: the lead goes alone, marked '#lead'; followLead sends the rest once it ends, with the lead's markers
$GLOBALS['files'] = ['r/ten.jsonl' => $ten] + $files; $GLOBALS['notes'] = []; $GLOBALS['exec'] = []; $sent = [];
$GLOBALS['pdo'] = $pdo = new StubPDO();
BatchRun::$fake = function ($m, $u, $j) use (&$sent) { $sent[] = $j; return [200, json_encode(['id' => 'msgbatch_' . count($sent)])]; };
$why = BatchRun::submit($pdo, 'r/ten.jsonl', 2034, 5.0, 'test');
$ins = array_values(array_filter($GLOBALS['exec'], fn ($x) => str_contains((string) $x[0], 'INSERT INTO')))[0][1] ?? [];
$t($why === '' && count($sent) === 1 && count($sent[0]['requests']) === 1 && $sent[0]['requests'][0]['custom_id'] === 'j1', 'the submit sends one request: the group\'s lead', [$why, count($sent[0]['requests'] ?? [])]);
$t(($ins[2] ?? '') === 'r/ten.jsonl#lead' && ($ins[1] ?? '') === 'ten-lead' && json_decode((string) ($ins[3] ?? ''), true) === ['j1' => 'claude-haiku-5-5'], 'its ledger row is the file\'s lead (answers in ten-lead/), holding the lead\'s job only', $ins);
$t(str_contains($GLOBALS['notes'][0][2] ?? '', 'the other 9 follow when it ends'), 'the start note says the rest follow the lead', $GLOBALS['notes']);
$GLOBALS['exec'] = []; $GLOBALS['notes'] = [];
$line = BatchRun::followLead($pdo, ['id' => 7, 'ticket' => 2034, 'jobs_path' => 'r/ten.jsonl#lead', 'jobs' => json_encode(['j1' => 'claude-haiku-5-5']), 'batch_id' => 'msgbatch_1', 'max_micros' => 5000000, 'cost_micros' => 10000, 'by_who' => 'test', 'status' => 'done']);
$claim = $GLOBALS['exec'][0] ?? [];
$t(str_contains((string) ($claim[0] ?? ''), "SET jobs_path = ?") && ($claim[1][0] ?? '') === 'r/ten.jsonl#led', 'followLead claims the lead once (#lead → #led) before sending', $claim);
$t(count($sent) === 2 && count($sent[1]['requests']) === 9 && !in_array('j1', array_column($sent[1]['requests'], 'custom_id'), true) && str_contains($line, '9 job(s)'), 'the rest (nine) goes once the lead has ended', [$line, count($sent[1]['requests'] ?? [])]);
$t(json_encode([$sent[1]['requests'][0]['params']['system'], array_slice($sent[1]['requests'][0]['params']['messages'][0]['content'], 0, 2)]) === json_encode([$sent[0]['requests'][0]['params']['system'], array_slice($sent[0]['requests'][0]['params']['messages'][0]['content'], 0, 2)]), 'the rest\'s prefix is byte for byte the lead\'s: it reads the hour\'s cache');
$ins = array_values(array_filter($GLOBALS['exec'], fn ($x) => str_contains((string) $x[0], 'INSERT INTO')))[0][1] ?? [];
$t(($ins[2] ?? '') === 'r/ten.jsonl#rest' && ($ins[1] ?? '') === 'ten' && abs((int) ($ins[5] ?? 0) - 4990000) <= 1, 'the rest\'s row: the file\'s answers dir, its limit what the lead left', $ins);
$t(BatchRun::followLead($pdo, ['id' => 8, 'ticket' => 2034, 'jobs_path' => 'r/ten.jsonl#rest']) === '', 'a rest never sends another rest');
$one = json_encode(['id' => 'z', 'ticket' => 2034, 'prompt' => 'hi']); $GLOBALS['files']['r/one.jsonl'] = $one; $sent = []; $GLOBALS['exec'] = [];
BatchRun::submit($pdo, 'r/one.jsonl', 2034, 1.0, 'test');
$ins = array_values(array_filter($GLOBALS['exec'], fn ($x) => str_contains((string) $x[0], 'INSERT INTO')))[0][1] ?? [];
$t(($ins[2] ?? '') === 'r/one.jsonl' && ($ins[1] ?? '') === 'one', 'a file with nothing shared is sent as before: one batch, its own path and name', $ins);

// 6. what it costs and what the record shows
$t(abs(BatchRun::cost('claude-opus-5-5', 0, 0, 0, 1000000, 1000000) - 4.0) < 1e-9 && abs(BatchRun::cost('claude-opus-5-5', 0, 0, 0, 1000000) - 2.5) < 1e-9, 'a 1-hour write costs 2× the batch input price, a 5-minute one 1.25×');
$t(abs(BatchRun::cost('claude-haiku-5-5', 0, 0, 1000000) - 0.005) < 1e-12, 'Haiku 5.5 cache reads at 0.1× the batch price');
$cs = BatchRun::cacheShare([['in' => 100, 'cache_creation_input_tokens' => 9000, 'usd' => 0.01], ['in' => 100, 'cache_read_input_tokens' => 9000, 'usd' => 0.002], ['in' => 100, 'cache_read_input_tokens' => 9000, 'usd' => 0.002]]);
$t($cs['read'] === 18000 && $cs['written'] === 9000 && $cs['uncached'] === 300 && abs($cs['hit_rate'] - 65.9) < 0.05 && abs($cs['per_answer_usd'] - 0.0047) < 1e-9, 'the cache share: read, written, uncached, hit rate and cost per answer', $cs);
$t(BatchRun::chars(['system' => [['text' => 'abc']], 'messages' => [['content' => [['text' => 'de'], ['text' => 'f']]]]]) === 6 && BatchRun::chars(['messages' => [['content' => 'xyz']]]) === 3, 'chars() counts the system and the question, string or blocks (fastDraft\'s estimate)');
$src = file_get_contents($lib . '/BatchRun.php');
$t(!preg_match('/\breadonly\b|\benum\s+\w|\bmatch\s*\(/', $src), 'PHP 8.0 only');

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit($fail ? 1 : 0);
