<?php
// Ticket #286 (decisions/0182 release 1): BatchRun, the site's own batch path. No database, no network. Run: php tools/batch-tests/batchrun_test.php [mirror sync-app root]
// (default: the live mirror, ../traverse-3way-sync/sync-app). #2033 r2: checks 2 and 3 follow the live code (a refusal before any request is
// any code < 0, -2 being ServiceHealth's hold; the lock is read in send(), as fastDraft has its own since #628), and the ledger's migration
// is read from its build folder here, since migrations run once and never sync.
declare(strict_types=1);
$root = rtrim($argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-app', '/') . '/lib/';
$src = file_get_contents($root . 'BatchRun.php');
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
require_once $root . 'BatchRun.php';
// backoff: 1, 2, 4, 8, then 10 at most
$t(array_map('BatchRun::backoff', [0, 1, 2, 3, 4, 9]) === [1, 2, 4, 8, 10, 10], 'backoff 1, 2, 4, 8, capped at 10');
// batch prices are half the list (4/20 -> 2/10 for Opus)
$t(abs(BatchRun::cost('claude-opus-5-5', 1000000, 1000000) - 12.0) < 1e-9, 'Opus at the batch price');
$t(abs(BatchRun::cost('claude-haiku-5-5', 2000000, 0) - 0.10) < 1e-9, 'Haiku at the batch price');
// build: one ticket per batch, files read from main, estimate counted
$read = fn ($f) => $f === 'a/b.md' ? 'FILE' : null;
$line = fn (array $j) => json_encode($j);
[$r, $m, $e] = BatchRun::build($line(['id' => 'x', 'ticket' => 286, 'model' => 'claude-haiku-5-5', 'max_tokens' => 100, 'prompt' => 'hi', 'files' => ['a/b.md']]), 286, $read);
$t(count($r) === 1 && $r[0]['custom_id'] === 'x' && str_contains($r[0]['params']['messages'][0]['content'][0]['text'] ?? '', '<file path="a/b.md">') && ($r[0]['params']['messages'][0]['content'][1]['text'] ?? '') === 'hi' && $m === ['x' => 'claude-haiku-5-5'] && $e > 0, 'a job becomes a request with its file attached (#2034: the file first, the question last)');
$t(BatchRun::build($line(['id' => 'x', 'ticket' => 287, 'prompt' => 'hi']), 286, $read)[3] !== '', 'a job of another ticket is refused');
$t(BatchRun::build($line(['id' => 'x', 'ticket' => 286, 'prompt' => 'hi', 'model' => 'gpt']), 286, $read)[3] !== '', 'an unknown model is refused');
$t(BatchRun::build($line(['id' => 'x', 'ticket' => 286, 'prompt' => 'hi', 'files' => ['nope.md']]), 286, $read)[3] !== '', 'a file not on main is refused');
$t(BatchRun::build("\n", 286, $read)[3] === 'The jobs file has no jobs.', 'no jobs is refused');
[$r2] = BatchRun::build($line(['id' => 's', 'ticket' => 286, 'model' => 'claude-sonnet-5-5', 'prompt' => 'p']), 286, $read);
$t(($r2[0]['params']['thinking']['type'] ?? '') === 'between_tools' && $r2[0]['params']['output_config']['effort'] === 'low', 'Sonnet: thinking capped, effort low');
// the API's own error line reaches the incident; never the key
$body = json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'This API key is not scoped to a workspace']]);
$t(BatchRun::errorLine(400, $body) === 'This API key is not scoped to a workspace', "the API's error line is kept");
$t(BatchRun::errorLine(0, 'Couldn\'t reach Claude (timeout).') === 'Couldn\'t reach Claude (timeout).', 'a network failure keeps its words');
// the path 0180 sets: the hold, the cap, the reserve, never a retry, no key in the code
$t(str_contains($src, 'StagingGate::hold(') && str_contains($src, 'Automation::provider(\'claude\')'), 'through StagingGate::hold and the pause switch');
$t(str_contains($src, 'Thresholds::get($pdo, \'batch_month_usd\')') && str_contains($src, 'monthMicros($pdo) / 1e6') && str_contains($src, '$cap = self::capUsd($pdo)') && substr_count($src, 'self::CAP_USD') === 1, 'never past the month\'s batch limit (Thresholds batch_month_usd, #2033; CAP_USD only its fallback)');
$t(str_contains($src, 'est_micros') && str_contains($src, 'cost_micros = ?') && str_contains($src, 'COALESCE(cost_micros, est_micros)'), 'reserved at submit, settled at the result');
$t(!preg_match('/getMessage\(\)\s*\)?\s*;?\s*return|Response::error/', $src) && !str_contains($src, 'getenv(\'ANTHROPIC'), 'no exception text to users; the key only through AiClient::claudeKey()');
$t(str_contains($src, 'AiClient::claudeKey()') && !str_contains($src, 'x-api-key: \' . $_'), 'the key is read once, in http()');
$t(str_contains($src, 'QueueDispatch::incident(') && str_contains($src, "'start'") && str_contains($src, "'result'"), 'start, result and incident on the ticket');
$t(!preg_match('/\breadonly\b|\benum\s+\w/', $src), 'PHP 8.0 only');
// the CFO's Tier 4 fixes (#286, move 979): nothing possibly charged leaves the cap; one at a time; no double submit; no orphan; settle once
$t(!str_contains($src, "AND status <> 'failed'") && str_contains($src, "gmdate('Y-m-01')") && !preg_match('/(?<!gm)date\\(\'Y-m-01\'\\)/', $src), '1, 7: every row counts toward the month, in UTC');
$t(str_contains($src, '$refused = ($code >= 400 && $code < 500) || $code < 0;') && str_contains($src, "cost_micros = \" . (\$refused ? '0' : 'est_micros')"), '2: only a 4xx books $0; a timeout or 5xx keeps the reserve');
$send = (string) strstr($src, 'private static function send(');
$t(str_contains($send, "GET_LOCK('tv-batch-cap'") && str_contains($send, "RELEASE_LOCK('tv-batch-cap')") && strpos($send, "GET_LOCK('tv-batch-cap'") < strpos($send, 'self::monthMicros($pdo) / 1e6') && strpos($send, 'self::monthMicros($pdo) / 1e6') < strpos($send, 'self::consoleUsd($pdo)') && strpos($send, 'self::consoleUsd($pdo)') < strpos($send, 'INSERT INTO'), '3: the cap check, the Console-limit check (#2033) and the reserve are one step under a lock');
$t(str_contains($src, "status IN ('sending', 'sent')") && str_contains($src, 'one batch at a time per file'), '4: a file already out is not sent twice');
$t(str_contains($src, "status = 'sending' AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)") && str_contains($src, 'left sending'), '5: an orphan sending row is closed, reserved and said');
$t(str_contains($src, "WHERE id = ? AND status = 'sent' AND next_at <= UTC_TIMESTAMP()") && str_contains($src, "WHERE id = ? AND status = 'sent'\");") && str_contains($src, 'was already settled'), '6: a tick claims the batch; the result is settled once');
$mig = (string) @file_get_contents(__DIR__ . '/../../handoffs/site-batch-286/build/app/migrations/2026-12-04_ai_batches.sql');
$t(str_contains($mig, 'KEY ticket_file (ticket, jobs_path)') && str_contains($mig, 'CREATE TABLE IF NOT EXISTS') && !str_contains($mig, 'DELIMITER'), 'the ledger: indexed for the duplicate check, add-only, safe twice');
echo $fail ? "$fail failing\n" : "all passed\n"; exit($fail ? 1 : 0);
