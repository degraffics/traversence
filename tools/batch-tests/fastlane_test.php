<?php
// #628 item 4 (Jason 2026-12-09): a fast lane for Critical tickets. A Critical ticket's draft goes on the regular Messages API at once
// (AiClient, logged, inside the platform's $40 AI cap); every other draft stays on the Batch API. No Critical marker existed, so
// Critical = priority 1 and an open Trip alarm the ticket is linked to (its audit key or its parent Audit ticket's). Checks, on the
// real classes (TeamRunner::draftBatch, BatchRun::fastDraft, AiClient::claudeMessage, DraftCheck) against MariaDB:
//   - critical(): priority 1 + an open Trip alarm linked → Critical; a Warning, a cleared alarm, priority 2 or no link → not;
//   - a Critical draft: one Messages API call with the batch job's own params (model, system, prompt, max_tokens); its cost in
//     ai_jobs as pm_draft (the AI cap); the answer saved where a batch's goes; the same "Batch … ended" result on the ticket;
//     checked at once (a pass applies at once: the check decides, #628 R2); a $0 ledger row against the month's batch limit;
//   - not Critical → the Messages API too (Jason, 22:40 UTC: "regular API for fast quick work, otherwise batch it"), but past 90% of the
//     AI cap → the batch; Critical may use the whole cap; the AI cap reached, or pm_draft switched off → the batch instead;
//   - a call that fails: recorded as an incident on the ticket, the ledger row failed, no retry and no batch in the same run.
// Run: php tools/batch-tests/fastlane_test.php <root>/app   (it resets lv_main; MariaDB, user tv/tv; .env as planstep_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php fastlane_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
$pdo->exec("CREATE TABLE ai_jobs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL, ref_id INT NOT NULL DEFAULT 0, provider VARCHAR(20) NOT NULL DEFAULT '', model VARCHAR(60) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'queued', attempts INT NOT NULL DEFAULT 0, result MEDIUMTEXT NULL, error VARCHAR(500) NULL, tokens_in INT NOT NULL DEFAULT 0, tokens_out INT NOT NULL DEFAULT 0,
    cost_micros BIGINT NOT NULL DEFAULT 0, charged_to VARCHAR(20) NULL, created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, started_at DATETIME NULL, done_at DATETIME NULL)");
$pdo->exec("CREATE TABLE ai_features (feature VARCHAR(40) PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 1, model VARCHAR(60) NOT NULL DEFAULT '', per_day INT NOT NULL DEFAULT 0, month_usd DECIMAL(10,2) NOT NULL DEFAULT 0, searches INT NOT NULL DEFAULT 0)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'AiClient', 'Switches', 'ControlAlarms'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); ControlAlarms::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

foreach (['pm_task_calls', 'team_runner'] as $k) $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, 'on', 0, UTC_TIMESTAMP())")->execute([$k]);
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; };
$batch = []; BatchRun::$fake = function (string $m, string $url, $json) use (&$batch) { $batch[] = $json; return [200, json_encode(['id' => 'msgbatch_' . count($batch)])]; };
$saved = []; BatchRun::$save = function (string $p, string $text, string $msg) use (&$saved) { $saved[$p] = $text; return ['ok' => true]; };
$files = ['app/lib/Foo.php' => "<?php\nfinal class Foo { public const A = 1; }\n"];
DraftCheck::$read = fn (string $p) => $files[$p] ?? null;
$fp = DraftCheck::fp($files['app/lib/Foo.php']);
$answer = fn (int $id) => "PLAN:\nSet A to 2.\nFILES:\n- app/lib/Foo.php @ $fp\nCHANGES:\n=== app/lib/Foo.php ===\n<<<<<<< OLD\npublic const A = 1;\n=======\npublic const A = 2;\n>>>>>>> NEW\n";
$calls = []; $reply = null;
AiClient::$post = function (array $body) use (&$calls, &$reply) { $calls[] = $body; return ($reply)($body); };
$reply = function (array $b) use ($answer) { preg_match('/Ticket #(\d+)/', (string) $b['messages'][0]['content'], $m); return ['content' => [['type' => 'text', 'text' => $answer((int) $m[1])]], 'usage' => ['input_tokens' => 3000, 'output_tokens' => 800], 'stop_reason' => 'end_turn']; };

$add = function (int $id, int $prio, array $x = []) use ($pdo) {
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, priority, audit_key, parent_id, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', ?, ?, 'g', 'd', 'Set A to 2.', 'app/lib/Foo.php', 'system · Project Manager', '', ?, ?, ?, UTC_TIMESTAMP())")
        ->execute([$id, 'w' . $id, 'Ticket ' . $id, $x['ticket'] ?? 'work', $x['stage'] ?? 'building', $prio ?: null, $x['audit_key'] ?? '', $x['parent'] ?? null]);
};
$alarm = function (string $level, bool $open = true) use ($pdo): int {
    $pdo->prepare("INSERT INTO control_alarms (akey, level, kind, title, first_at, last_at, cleared_at) VALUES (?, ?, 'crash', 'Sign-in is down', UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)")->execute(['site:signin:' . mt_rand(), $level, $open ? null : gmdate('Y-m-d H:i:s')]);
    return (int) $pdo->lastInsertId();
};
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$row = fn (int $id) => $pdo->query("SELECT * FROM ai_batches WHERE ticket = $id ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;

// 1. who is Critical
$trip = $alarm('trip'); $warn = $alarm('warning'); $gone = $alarm('trip', false);
$add(700, 0, ['ticket' => 'audit', 'stage' => 'confirmed', 'audit_key' => 'alarm:' . $trip]);
$add(701, 1, ['parent' => 700]);
$add(702, 1, ['audit_key' => 'alarm:' . $warn]);
$add(703, 1, ['audit_key' => 'alarm:' . $gone]);
$add(704, 2, ['parent' => 700]);
$add(705, 1);
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$t('priority 1 and its Audit parent\'s open Trip alarm: Critical, saying why', str_contains(DraftCheck::critical($pdo, $task(701)), 'open Trip alarm #' . $trip));
$t('a Warning alarm is not live harm', DraftCheck::critical($pdo, $task(702)) === '');
$t('a cleared alarm is not', DraftCheck::critical($pdo, $task(703)) === '');
$t('priority 2 is not', DraftCheck::critical($pdo, $task(704)) === '');
$t('priority 1 with no alarm is not', DraftCheck::critical($pdo, $task(705)) === '');

// 2. a Critical ticket's draft on the fast lane
$q = fn (array $ids) => array_map(fn ($i) => GaugeTasks::task($pdo, $i) + ['state' => 'open'], $ids);
$out = TeamRunner::draftBatch($pdo, 701, $q([701]));
$r = $row(701);
$t('Critical: one Messages API call, no batch', count($calls) === 1 && $batch === [] && str_contains($out, 'fast draft made'), [$out, count($calls), count($batch)]);
$t('… with the batch job\'s own params (model, system, prompt with the file, max_tokens)', ($calls[0]['model'] ?? '') === 'claude-sonnet-5-5' && ($calls[0]['max_tokens'] ?? 0) === 8000 && str_contains((string) ($calls[0]['system'] ?? ''), 'You draft the plan') && str_contains((string) $calls[0]['messages'][0]['content'], 'fingerprint="' . $fp . '"'));
$j = $pdo->query("SELECT * FROM ai_jobs WHERE kind = 'pm_draft'")->fetch(PDO::FETCH_ASSOC);
$t('… its cost in ai_jobs as pm_draft (the platform\'s AI cap counts it)', $j && (int) $j['ref_id'] === 701 && (int) $j['cost_micros'] === AiClient::callMicros('claude-sonnet-5-5', 3000, 800) && $j['status'] === 'done', $j);
$t('… a $0 ledger row against the month\'s batch limit, done', $r && $r['status'] === 'done' && (int) $r['cost_micros'] === 0 && str_starts_with((string) $r['batch_id'], 'fast-701-') && $r['name'] === 'site:draft-701' && BatchRun::monthMicros($pdo) === 0, $r);
$t('… the answer saved where a batch\'s goes', isset($saved['research/ai-results/site-draft-701/draft-701.md'], $saved['research/ai-results/site-draft-701/cost.json']), array_keys($saved));
$t('… the same "Batch … ended" result (the apply reads it), naming the fast lane', $rec(701, 'Batch fast-701-% ended.%Output: research/ai-results/site-draft-701/draft-701.md%fast lane%') === 1 && $rec(701, 'Fast draft fast-701-% sent by the site (Critical: priority 1%') === 1);
$t('… checked at once: a pass, and no review asked (the check decides, #628 R2)', $rec(701, 'Draft check: pass%') === 1 && $rec(701, DraftCheck::REVIEW_ASK . '%') === 0);
$t('… its apply gate open at once', DraftCheck::applyGate($pdo, 701) === '');
$st = TaskCall::state($pdo, 701);
$t('… the apply call would read the saved answer', ($st['answer']['files'] ?? []) === ['research/ai-results/site-draft-701/draft-701.md', 'research/ai-results/site-draft-701/cost.json'], $st['answer']);
$t('… and it is not drafted twice', !DraftCheck::mayDraft($pdo, 701));

// 3. not Critical: also the Messages API (Jason 2026-12-09 22:40 UTC: "regular API for fast quick work, otherwise batch it")
$calls = [];
$out = TeamRunner::draftBatch($pdo, 705, $q([705]));
$t('not Critical: the Messages API too (quick work), no batch', count($calls) === 1 && $batch === [] && ($row(705)['status'] ?? '') === 'done' && $rec(705, 'Fast draft fast-705-% (one ticket\'s draft, quick work)%') === 1, $out);
$add(706, 2);
$pdo->exec("INSERT INTO ai_jobs (kind, provider, status, cost_micros, created_at) VALUES ('guide_draft', 'claude', 'done', " . (int) round(AiClient::capUsd() * 0.9 * 1e6) . ", NOW())");
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 706, $q([706]));
$t('not Critical, past 90% of the AI cap: the batch instead', $calls === [] && count($batch) === 1 && ($row(706)['status'] ?? '') === 'sent' && str_contains($out, 'batch draft requested'), $out);
$add(707, 1, ['audit_key' => 'alarm:' . $trip]);
$calls = []; $batch = [];
TeamRunner::draftBatch($pdo, 707, $q([707]));
$t('… while a Critical ticket may still use the rest of the cap', count($calls) === 1 && $batch === []);
$pdo->exec("DELETE FROM ai_jobs WHERE kind = 'guide_draft'");

// 4. the fast lane can't send: the batch instead
$add(710, 1, ['audit_key' => 'alarm:' . $trip]);
$pdo->exec("INSERT INTO ai_jobs (kind, provider, status, cost_micros, created_at) VALUES ('guide_draft', 'claude', 'done', " . (int) round((AiClient::capUsd() - 0.01) * 1e6) . ", NOW())");
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 710, $q([710]));
$t('the AI cap nearly spent: no Messages API call, the batch instead', $calls === [] && count($batch) === 1 && ($row(710)['status'] ?? '') === 'sent', $out);
$pdo->exec("DELETE FROM ai_jobs WHERE kind = 'guide_draft'");
$add(711, 1, ['audit_key' => 'alarm:' . $trip]);
$pdo->exec("INSERT INTO ai_features (feature, enabled, model, per_day) VALUES ('pm_draft', 0, 'claude-sonnet-5-5', 6)");
$rf = new ReflectionProperty(AiClient::class, 'featRows'); $rf->setAccessible(true); $rf->setValue(null, null);
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 711, $q([711]));
$t('pm_draft switched off (AI use): the batch instead', $calls === [] && count($batch) === 1, $out);
$pdo->exec("DELETE FROM ai_features"); $rf->setValue(null, null);

// 5. the call fails: said, not retried, no batch in the same run
$add(712, 1, ['audit_key' => 'alarm:' . $trip]);
$reply = function (array $b) { throw new RuntimeException('Claude is busy; trying again shortly.', 1); };
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 712, $q([712]));
$r = $row(712);
$t('a failed call: the ledger row failed, an incident on the ticket, no batch this run', count($calls) === 1 && $batch === [] && ($r['status'] ?? '') === 'failed' && $rec(712, '%fast draft fast-712-%busy%') === 1 && str_contains($out, 'fast draft failed'), [$out, $r]);
$t('… it waits before it is collected again (the same as a refused batch)', TeamRunner::draftBatch($pdo, 712, $q([712])) === '' && count($calls) === 1);

// 6. #1014 (2026-12-10 13:40 UTC): pm_draft's default of 20 runs a day sent every draft after the 20th to the batch, silently
$pdo->exec("DELETE FROM ai_features"); $rf->setValue(null, null); $reply = function (array $b) use ($answer) { preg_match('/Ticket #(\d+)/', (string) $b['messages'][0]['content'], $m); return ['content' => [['type' => 'text', 'text' => $answer((int) $m[1])]], 'usage' => ['input_tokens' => 3000, 'output_tokens' => 800], 'stop_reason' => 'end_turn']; };
for ($i = 0; $i < 25; $i++) $pdo->exec("INSERT INTO ai_jobs (kind, provider, status, cost_micros, created_at) VALUES ('pm_draft', 'claude', 'done', 1000, NOW())");
$add(720, 2);
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 720, $q([720]));
$t('#1014: 25 fast drafts today and no limit set: still the fast lane (the AI cap bounds it)', count($calls) === 1 && $batch === [] && ($row(720)['status'] ?? '') === 'done', $out);
$pdo->exec("INSERT INTO ai_features (feature, enabled, model, per_day) VALUES ('pm_draft', 1, 'claude-sonnet-5-5', 6)"); $rf->setValue(null, null);
$add(721, 2);
$calls = []; $batch = [];
$out = TeamRunner::draftBatch($pdo, 721, $q([721]));
$t('#1014: a runs-a-day limit set and reached: the batch, and the ticket says why', $calls === [] && count($batch) === 1 && $rec(721, 'Drafted by batch, not the fast lane: %6 runs today%') === 1, [$out, $rec(721, 'Drafted by batch%')]);
$pdo->exec("DELETE FROM ai_features"); $rf->setValue(null, null); $pdo->exec("DELETE FROM ai_jobs WHERE kind = 'pm_draft'");

echo "\nfastlane: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
