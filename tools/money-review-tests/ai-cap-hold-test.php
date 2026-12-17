<?php
// tools/money-review-tests/ai-cap-hold-test.php <build app/lib dir> (#2144): at the month's AI cap, AiClient::allow refuses and writes ONE hold line
// for the month; a second refused call adds none; the hold line costs nothing; under the cap nothing is written. The real AiClient runs against stubs;
// MariaDB at 127.0.0.1 (tv/tv); no AI call, no money (R29).
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/') . '/lib'; const DBN = 'ai_cap_hold_test';   // the build's app/ folder (the release check passes it) const DBN = 'ai_cap_hold_test';
$dir = sys_get_temp_dir() . '/ai-cap-hold-' . getmypid(); @mkdir($dir); @mkdir("$dir/crawler");
copy("$lib/AiClient.php", "$dir/AiClient.php");
file_put_contents("$dir/Database.php", '<?php final class Database { public static function t(string $t): string { return "`" . $t . "`"; } public static function connection(): PDO { return new PDO("mysql:host=127.0.0.1;dbname=' . DBN . '", "tv", "tv", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
file_put_contents("$dir/Thresholds.php", '<?php final class Thresholds { public static function get(PDO $p, string $k) { return $k === "ai_month_usd" ? 40.0 : null; } }');
file_put_contents("$dir/Automation.php", '<?php final class Automation { public static function feature(PDO $p, string $f): ?string { return null; } public static function provider(string $p): ?string { return null; } }');
file_put_contents("$dir/Staging.php", '<?php final class Staging { public static function allow(string $w): bool { return true; } }');
file_put_contents("$dir/ApiBalance.php", '<?php final class ApiBalance { public static function stopWhy(PDO $p): string { return ""; } }');
file_put_contents("$dir/crawler/CrawlService.php", '<?php final class CrawlService { public const FEATURE_WF = []; }'); file_put_contents("$dir/WorkflowSettings.php", '<?php final class WorkflowSettings {}');
putenv('ANTHROPIC_API_KEY=test');
$root = new PDO('mysql:host=127.0.0.1', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('CREATE DATABASE IF NOT EXISTS ' . DBN); $pdo = Closure::bind(fn () => new PDO('mysql:host=127.0.0.1;dbname=' . DBN, 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]), null, null)();
$pdo->exec('DROP TABLE IF EXISTS ai_jobs'); $pdo->exec('DROP TABLE IF EXISTS ai_features');
$pdo->exec('CREATE TABLE ai_jobs (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), ref_id INT DEFAULT 0, provider VARCHAR(20) NULL, model VARCHAR(60) NULL, status VARCHAR(20), error VARCHAR(500) NULL, cost_micros BIGINT NOT NULL DEFAULT 0, charged_to VARCHAR(30), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE ai_features (feature VARCHAR(40) PRIMARY KEY, enabled TINYINT, model VARCHAR(60), per_day INT, month_usd DECIMAL(8,2), searches INT, provider VARCHAR(20) NULL, updated_by INT NULL, updated_at DATETIME NULL)');
require "$dir/Database.php"; require "$dir/AiClient.php";
$ok = 0; $n = 0; $t = function (string $w, bool $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'ok   ' : 'FAIL ') . "$w\n"; };
$holds = fn () => (int) $pdo->query("SELECT COUNT(*) FROM ai_jobs WHERE kind = 'cap_hold'")->fetchColumn();
[$a] = AiClient::allow($pdo, 'topic_assist');
$t('under the cap: allowed, no hold line', $a === true && $holds() === 0);
$pdo->exec("INSERT INTO ai_jobs (kind, status, provider, cost_micros) VALUES ('topic_assist', 'done', 'claude', 39950000)");   // $39.95 of $40
[$a] = AiClient::allow($pdo, 'topic_assist'); $t('$39.95 of $40: still allowed', $a === true && $holds() === 0);
$pdo->exec("INSERT INTO ai_jobs (kind, status, provider, cost_micros) VALUES ('topic_assist', 'done', 'claude', 60000)");   // $40.01
[$a, $why] = AiClient::allow($pdo, 'topic_assist');
$t('at the cap: refused, saying it starts again on the 1st', $a === false && str_contains($why, 'starts again on the 1st'));
$t('at the cap: one hold line', $holds() === 1);
AiClient::allow($pdo, 'guide_draft'); AiClient::allow($pdo, 'topic_assist');
$t('a second and third refused call the same month add no second line', $holds() === 1);
$t('the hold line costs nothing', (int) $pdo->query("SELECT SUM(cost_micros) FROM ai_jobs WHERE kind = 'cap_hold'")->fetchColumn() === 0);
$t('the spend is unchanged by it', abs(AiClient::monthUsd($pdo) - 40.01) < 1e-6);
$pdo->exec("UPDATE ai_jobs SET created_at = DATE_SUB(created_at, INTERVAL 40 DAY) WHERE kind = 'cap_hold'");
AiClient::allow($pdo, 'topic_assist'); $t('a new month, held again: a new line', $holds() === 2);
$root->exec('DROP DATABASE ' . DBN);
echo "$ok of $n\n"; exit($ok === $n ? 0 : 1);
