<?php
// #2067 r2j: a verify that couldn't look is the machinery's (verify-unread), capped at 2 tries (the senior CEO, 2026-12-17).
//  - TaskCall::machinery reads outcome.py's MACHINERY_UNREAD as 'verify-unread' (before its site-unreachable words, which an older site read)
//  - verify-unread is a machinery type (never counted) and a correction type (the Release & QA lead's, the verify step)
//  - Corrections::typeExisting 'verify-unread' on a failed verify's incident types it; reverify starts nothing off Confirmation
// On the bench's MySQL or MariaDB (DB_DATABASE; its rows use ticket 96701 and are removed first).
//   php tools/verify-reads-tests/verify_unread.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
putenv('TV_TEST=1'); putenv('STAGING=0');
if (!getenv('DB_DATABASE')) putenv('DB_DATABASE=lv_main'); foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv'] as $k => $v) if (!getenv($k)) putenv("$k=$v");   // #2067 r2j: the bench's defaults (release #684's gate had no DB_DATABASE)
require_once $app . '/lib/Database.php'; require_once $app . '/lib/TaskCall.php'; require_once $app . '/lib/Corrections.php'; require_once $app . '/lib/GaugeTasks.php';
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }

$line = "the machinery: the live site could not be read for what this ticket's Done when names (couldn't judge after 2 tries: verify-unread; #2067 r2j): release #673 is live, but the kit page was not in the live read.";
ok(TaskCall::machinery($line) === 'verify-unread', "machinery: outcome.py's unread line is verify-unread (not site-unreachable's endless re-call)");
ok(TaskCall::machinery("the machinery: the live site could not be read by the job's live read (3 tries over about 4 minutes); no session was called") === 'site-unreachable', 'machinery: the site unreachable is still its own');
ok(TaskCall::machinery('release #667 is live, but the Undo button is not on /admin/config/control') === '', 'machinery: a part seen and not true is the ticket\'s');
ok(in_array('verify-unread', TaskCall::MACHINERY, true), 'verify-unread is never counted as the ticket\'s failure (TaskCall::MACHINERY)');
ok(isset(Corrections::TYPES['verify-unread']) && Corrections::TYPES['verify-unread'][1] === 'verify' && Corrections::TYPES['verify-unread'][2] === 'release-qa-lead', 'Corrections: verify-unread, the verify step, the Release & QA lead');
ok(str_contains(TaskCall::UNREAD_WHAT, '2 tries'), 'its one ticket names the 2 tries');

$pdo = Database::connection(); GaugeTasks::ensure($pdo); Corrections::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
$pdo->exec('DELETE FROM control_ticket_sessions WHERE task_id = 96701'); $pdo->exec('DELETE FROM control_gauge_tasks WHERE id = 96701');
$pdo->exec("INSERT INTO control_gauge_tasks (id, kind, gauge, item, what, at, stage, ticket) VALUES (96701, 'fix', 'area:test', 'test-96701', 'Test ticket 96701', UTC_TIMESTAMP(), 'building', 'work')");
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, session, kind, body, at, rule, who_ref) VALUES (96701, 'PM task call (96701-261217102637)', 'incident', ?, UTC_TIMESTAMP(), ?, 'PM task call (96701-261217102637)')")
    ->execute(['Task call 96701-261217102637 its check failed or it gave no verdict: release #673 is live and byte-checked, but the kit page was not in the live read.', TaskCall::RULE]);
$r = Corrections::typeExisting($pdo, 96701, 'the kit page was not in the live read', 'verify-unread', 'the live read (#2067 r2j)', 'Builder');
$et = $pdo->query("SELECT etype FROM control_ticket_sessions WHERE task_id = 96701 AND kind = 'incident'")->fetchColumn();
ok($et === 'verify-unread' && str_starts_with($r, 'typed record'), 'typeExisting: the failed verify\'s incident is typed verify-unread (' . $r . ')');
ok(!str_contains($r, 'verify starts again') && !str_contains($r, 'didn\'t start'), 'reverify: off Confirmation (here Building) no verify starts');
ok(Corrections::reverify($pdo, 96701) === '', 'reverify: nothing for a ticket not at Confirmation');
$pdo->exec('DELETE FROM control_ticket_sessions WHERE task_id = 96701'); $pdo->exec('DELETE FROM control_gauge_tasks WHERE id = 96701');

echo "\n" . ($n - $fails) . " passed, $fails failed\n";
exit($fails ? 1 : 0);
