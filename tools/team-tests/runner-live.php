<?php
// decisions/0182 release 0 (Jason, 2026-12-04 ~02:45 UTC: "by 9pm I want the agents and system in control"): the Team's runner
// on the live site against the live queue. Live: off says so; on, it works (no staging-only exit). Events: QueueDispatch::record
// and ::dispatch run the ticket's step at once, once an hour, never re-entering. Steps act within their tier (a proposal
// accepted by its own role); never a ticket a person has; never a Founder ruling; a stall's session ask is the PM's help request
// (a "question" record), carried in report()'s "help". Stall by priority: P1 1 h, P2 4 h, else 12 h. The 5-minute backstop.
// Run: php runner-live.php <root>/app   (it resets lv_main; MariaDB or MySQL, user tv/tv)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php runner-live.php <root>/app\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$run = function (string $f) use ($pdo) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { if (trim($s) === '') continue; $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$run(__DIR__ . '/before-schema.sql');
$H = dirname(__DIR__, 2) . '/handoffs/';
foreach ([$H . 'task-scope/build/app/migrations/2026-11-24_task_scope.sql', $H . 'task-adrs/build/app/migrations/2026-11-24_task_adrs.sql'] as $f) $run($f);
foreach (['2026-11-25_tickets.sql', '2026-11-25_tickets_stage.sql', '2026-11-25_team_roster.sql', '2026-11-25_team_roster_seed.sql', '2026-11-25_team_runs.sql', '2026-11-25_team_flag.sql'] as $f) $run($app . '/migrations/' . $f);
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_permissions (action VARCHAR(80) PRIMARY KEY, min_level VARCHAR(20), departments VARCHAR(200), updated_by INT)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL)");
require_once $app . '/lib/TeamRunner.php'; require_once $app . '/lib/Switches.php'; require_once $app . '/lib/Staging.php'; require_once $app . '/admin/Access.php';
require_once $app . '/lib/QueueDispatch.php'; require_once $app . '/lib/Scheduler.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$here = new ReflectionProperty(Staging::class, 'here'); $here->setAccessible(true);
putenv('STAGING=0'); $here->setValue(null, null);   // the live site, throughout
$sw = function (string $state) use ($pdo) { Switches::set($pdo, 'team_runner', $state, 0, false, 'test', 1); };
$J = 'Jason (test)'; $row = fn ($id) => GaugeTasks::task($pdo, $id);
$runsOn = fn (int $id) => (int) $pdo->query('SELECT COUNT(*) FROM team_runs WHERE task_id = ' . $id)->fetchColumn();
$nRuns = fn () => (int) $pdo->query('SELECT COUNT(*) FROM team_runs')->fetchColumn();
$gap = fn () => $pdo->exec('UPDATE team_runs SET at = at - INTERVAL 2 HOUR');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);

// the rules (no database)
$t('the 5-minute backstop: team_tick and queue_drain_tick every 5 minutes', Scheduler::JOBS['team_tick'][2] === '5min' && Scheduler::JOBS['queue_drain_tick'][2] === '5min');
$t('team_tick logs on live (not QUIET), runs on staging too', !in_array('team_tick', Scheduler::QUIET, true) && !in_array('team_tick', Scheduler::NOT_ON_STAGING, true));
$t('stall by priority: P1 1 h, P2 4 h, P3 and none 12 h', TeamRunner::stallHours(1) === 1 && TeamRunner::stallHours(2) === 4 && TeamRunner::stallHours(3) === 12 && TeamRunner::stallHours(0) === 12);
$t('STEP_AT: every step acts but the brief (a Founder ruling\'s words) and release-watch', !array_filter(TeamRunner::STEP_AT, fn ($m, $k) => in_array($k, ['brief', 'release-watch'], true) ? in_array('act', $m, true) : in_array('propose', $m, true), ARRAY_FILTER_USE_BOTH));
$t('the live script no longer exits on live', !str_contains((string) file_get_contents($app . '/scripts/team_tick.php'), 'if (!Staging::here()) exit'));

// tickets: one ready to leave Planning (a role has it), one a person has, a Resolution
$w = GaugeTasks::add($pdo, 'area:test', 'Ready to build', 'why', 'src', $J, 1);
GaugeTasks::edit($pdo, $w, ['goal' => 'Do it', 'done_when' => 'It works', 'priority' => '2'], $J); GaugeTasks::noDecision($pdo, $w, $J); GaugeTasks::assign($pdo, $w, 'system · Project Manager', $J);
$mine = GaugeTasks::add($pdo, 'area:test', 'A person has this', 'why', 'src', $J, 1);
GaugeTasks::edit($pdo, $mine, ['goal' => 'g', 'done_when' => 'd', 'priority' => '1'], $J); GaugeTasks::noDecision($pdo, $mine, $J); GaugeTasks::assign($pdo, $mine, $J, $J);
$res = GaugeTasks::add($pdo, 'area:test', 'May staff text go to the paid key?', 'privacy', '0164', $J, 1, '', 'resolution');

// 1. live, switched off: says so, nothing runs; events run nothing either
$sw('off');
$t('live, switched off: says so and does nothing', str_contains(TeamRunner::tick($pdo), 'switched off') && $nRuns() === 0);
QueueDispatch::record($pdo, $w, 'test', 'decision', 'an event while off');
$t('… an event while off runs nothing', $nRuns() === 0);

// 2. live, on: the backstop works the live queue
$sw('on');
$out = TeamRunner::tick($pdo);
$t('live, on: one step runs (no staging-only exit)', $nRuns() === 1, $out);
$r1 = $pdo->query('SELECT * FROM team_runs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$t('… the Project Manager acts: the ready ticket moves to Building', $r1['step'] === 'gate' && $r1['state'] === 'done' && (int) $r1['task_id'] === $w && $row($w)['stage'] === 'building', [$r1['step'], $r1['state'], $row($w)['stage'], $out]);
$t('… never the ticket a person has', $row($mine)['stage'] === 'planning' && $runsOn($mine) === 0);
$t('… its Undo stands', TeamRunner::undo($pdo, (int) $r1['id'], $J) !== '' && $row($w)['stage'] === 'planning');

// 3. events: a record runs the ticket's step at once, once an hour, never inside itself
$gap();
$before = $runsOn($w);
QueueDispatch::record($pdo, $w, 'test', 'decision', 'an event');
$t('a record on a ticket runs its step at once', $runsOn($w) === $before + 1, [$before, $runsOn($w)]);
QueueDispatch::record($pdo, $w, 'test', 'decision', 'a second event');
$t('… a second event within the hour runs nothing more', $runsOn($w) === $before + 1);
$wa = GaugeTasks::add($pdo, 'area:test', 'Ready to build too', 'why', 'src', $J, 1);
GaugeTasks::edit($pdo, $wa, ['goal' => 'Do it', 'done_when' => 'It works'], $J); GaugeTasks::noDecision($pdo, $wa, $J); GaugeTasks::assign($pdo, $wa, 'system · Project Manager', $J);
QueueDispatch::record($pdo, $wa, 'test', 'decision', 'first event');
$ra = (int) $pdo->query("SELECT MAX(id) FROM team_runs WHERE task_id = $wa AND step = 'gate'")->fetchColumn();
if ($ra) TeamRunner::undo($pdo, $ra, $J);   // back at Planning, its gate open again, worked within the hour
$before = $runsOn($wa); QueueDispatch::record($pdo, $wa, 'test', 'decision', 'not an answer');
$mid = $runsOn($wa); $p0 = TeamRunner::pick($pdo, $wa); $p1 = TeamRunner::pick($pdo, $wa, true);
$t('… but a person\'s answer isn\'t kept waiting the hour (pick, answered)', $ra > 0 && $mid === $before && $p0 === null && $p1 !== null && $p1[1] === 'gate', [$ra, $before, $mid, $p0 === null, $p1[1] ?? null]);
$gap();
QueueDispatch::dispatch($pdo, $mine, 'test');
$t('a dispatch of a person\'s ticket runs nothing on it', $runsOn($mine) === 0);
$t('a record on a Resolution never answers it: its brief is only proposed', (function () use ($pdo, $res) { QueueDispatch::record($pdo, $res, 'test', 'decision', 'an event'); $r = $pdo->query('SELECT state, settled_at FROM team_runs WHERE task_id = ' . $res)->fetchAll(PDO::FETCH_ASSOC); foreach ($r as $x) if ($x['state'] !== 'proposed' || $x['settled_at'] !== null) return false; return true; })());

// 4. act within its tier: acts()
$t('acts(): never the brief, release-watch or a help request', !TeamRunner::acts($pdo, 'brief', $w, []) && !TeamRunner::acts($pdo, 'release-watch', $w, []) && !TeamRunner::acts($pdo, 'stall', $w, ['route' => 'session']));
$t('acts(): never a person\'s ticket or a Resolution', !TeamRunner::acts($pdo, 'policy', $mine, []) && !TeamRunner::acts($pdo, 'policy', $res, []));
$t('acts(): a Tier 1–2 step on a role\'s Work ticket acts', TeamRunner::acts($pdo, 'policy', $w, []));
$pdo->exec('UPDATE control_gauge_tasks SET tier = 5 WHERE id = ' . $w);
$t('acts(): on a Tier 5 ticket only a Tier 4 review records its verdict', !TeamRunner::acts($pdo, 'policy', $w, []) && TeamRunner::acts($pdo, 'tier4-money', $w, []));
$pdo->exec('UPDATE control_gauge_tasks SET tier = NULL WHERE id = ' . $w);


// 4b. a Tier 1–2 role's proposal is accepted by the role itself (the Operations & Policy Director's policy)
$pdo->exec("UPDATE team_roster SET status = 'active', acts_level = 'staff' WHERE slug = 'ops-policy'");   // this seed predates its waves
$pdo->exec("INSERT INTO team_roster (slug, name, department, kind, status, acts_level, acts_dept, tier_max) SELECT 'cfo', 'Chief Financial Officer', department, kind, 'active', 'executive', '', 4 FROM team_roster WHERE slug = 'project-manager'");
$pol = TeamRoster::bySlug($pdo, 'ops-policy');
$wp = GaugeTasks::add($pdo, 'area:test', 'Fix the FAQ wording', 'why', 'src', $J, 1); GaugeTasks::assign($pdo, $wp, 'system · Project Manager', $J);
$line = TeamRunner::run($pdo, $row($wp), 'policy', $pol);
$rp = $pdo->query("SELECT * FROM team_runs WHERE task_id = $wp AND step = 'policy' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('the policy step acts: its proposal accepted as the role\'s own', $rp && $rp['settled_at'] !== null && str_starts_with((string) $rp['settled_by'], 'system · ') && str_contains($line, 'acted:'), [$line, $rp['settled_by'] ?? null]);
// 4c. a Tier 4 review is recorded on the ticket as the role's verdict (the CFO on a money page)
$cfo = TeamRoster::bySlug($pdo, 'cfo');
$wm = GaugeTasks::add($pdo, 'area:test', 'Change the order page totals', 'why', 'src', $J, 1); GaugeTasks::assign($pdo, $wm, 'system · Project Manager', $J);
$pdo->exec("UPDATE control_gauge_tasks SET build_brief = 'Edit website/order.php and app/lib/Orders.php' WHERE id = $wm");
if (TeamRunner::moneyReview($pdo, $row($wm)) !== null) {
    $line = TeamRunner::run($pdo, $row($wm), 'tier4-money', $cfo);
    $v = $pdo->query("SELECT * FROM control_ticket_sessions WHERE task_id = $wm AND kind = 'decision' AND body LIKE 'Tier 4 verdict%'")->fetchAll(PDO::FETCH_ASSOC);
    $t('the CFO\'s money review is recorded on the ticket as its verdict', count($v) === 1 && $v[0]['role'] === 'cfo' && str_contains($line, 'acted:'), [$line, $v]);
} else $t('the CFO\'s money review finds the money page (setup)', false);

// 5. stall by priority, and the session ask as the PM's help request
$p1 = GaugeTasks::add($pdo, 'area:test', 'Stuck one', 'why', 'src', $J, 1);
GaugeTasks::edit($pdo, $p1, ['priority' => '1'], $J); GaugeTasks::assign($pdo, $p1, 'system · Project Manager', $J);
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = $p1");
$s = TeamRunner::stallFor($pdo, $row($p1));
$t('a P1 ticket idle 2 hours is stalled (P1: 1 hour)', $s !== null && $s['level'] === 'ticket' && $s['hours'] >= 2, $s);
$pdo->exec("UPDATE control_gauge_tasks SET priority = 3 WHERE id = $p1");
$t('… the same at P3 is not (12 hours)', TeamRunner::stallFor($pdo, $row($p1)) === null);
$pdo->exec("UPDATE control_gauge_tasks SET priority = 1 WHERE id = $p1");
$role = TeamRoster::bySlug($pdo, 'project-manager');
$line = TeamRunner::run($pdo, $row($p1), 'stall', $role);
$child = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE parent_id = $p1 ORDER BY id DESC LIMIT 1")->fetchColumn();
$t('the PM acts: it opens the Unstick ticket itself', $child > 0 && str_contains($line, 'Opened task #'), $line);
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = $child");
$s2 = TeamRunner::stallFor($pdo, $row($p1));
$t('its Unstick ticket idle as long: the session rung', $s2 !== null && $s2['level'] === 'session', $s2);
TeamRunner::run($pdo, $row($p1), 'stall', $role);
$q = $pdo->query("SELECT * FROM control_ticket_sessions WHERE task_id = $p1 AND kind = 'question'")->fetchAll(PDO::FETCH_ASSOC);
$t('… asked as the PM\'s help request on the ticket (a question record)', count($q) === 1 && str_starts_with($q[0]['body'], 'Help request'), $q);
$t('… its run settled by the PM, so sessionAsks has nothing left', TeamRunner::sessionAsks($pdo) === []);
$t('… asked once only', TeamRunner::stallFor($pdo, $row($p1)) === null);
$rep = GaugeTasks::report($pdo); $mineRep = array_values(array_filter($rep['requests'], fn ($x) => $x['id'] === $p1));
$t('build-requests.json carries it ("help")', $mineRep && count($mineRep[0]['help']) === 1 && str_starts_with($mineRep[0]['help'][0], 'Help request'));

// 6. a leftover session ask (from before release 0) becomes a help request at the next backstop
$pdo->exec("INSERT INTO team_runs (at, role, task_id, step, seen, did, state, proposal) VALUES (UTC_TIMESTAMP(), 'project-manager', $w, 'stall', 's', 'd', 'proposed', '{\"route\":\"session\",\"child\":0,\"ask\":\"old ask\"}')");
$gap(); TeamRunner::tick($pdo);
$t('a leftover ask is the PM\'s help request now', (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $w AND kind = 'question' AND body LIKE 'Help request%old ask'")->fetchColumn() === 1 && TeamRunner::sessionAsks($pdo) === []);

// 7. the lock: another run going means an event does nothing (the backstop takes it)
$other = new PDO('mysql:host=127.0.0.1;dbname=lv_main', 'tv', 'tv'); TeamRunner::ensure($pdo); $other->exec("REPLACE INTO team_settings (k, v, who, at) VALUES ('tick_lock', 'another0run00000', 'another run', UTC_TIMESTAMP())");   // another run's lease (#604)
$gap(); $n = $nRuns(); QueueDispatch::record($pdo, $w, 'test', 'decision', 'locked');
$t('with the lock held, an event runs nothing', $nRuns() === $n);
$other->exec("DELETE FROM team_settings WHERE k = 'tick_lock'");

// 7b. the drain runs no agent step itself (the backstop's job): many held tickets, no team_runs written by it
$gap(); $n = $nRuns();
for ($i = 0; $i < 5; $i++) { $x = GaugeTasks::add($pdo, 'area:test', 'Held ' . $i, 'why', 'src', $J, 1); }
QueueDispatch::drain($pdo);
$t('the drain writes no agent runs (one step per ticket stays team_tick\'s and the events\')', $nRuns() === $n);
// 7c. leftover asks: 10 a run at most
for ($i = 0; $i < 12; $i++) $pdo->exec("INSERT INTO team_runs (at, role, task_id, step, seen, did, state, proposal) VALUES (UTC_TIMESTAMP() - INTERVAL 3 HOUR, 'project-manager', $w, 'stall', 's', 'd', 'proposed', '{\"route\":\"session\",\"child\":0,\"ask\":\"backlog $i\"}')");
$gap(); TeamRunner::tick($pdo);
$t('a backlog of asks: 10 a run at most', count(TeamRunner::sessionAsks($pdo)) === 2);

// 8. nothing here moves money or calls out
$src = (string) file_get_contents($app . '/lib/TeamRunner.php');
$t('no outside call or paid AI in the runner', !preg_match('/curl_|file_get_contents\(\s*[\'"]https?:|AiClient::(ask|call)|QuickBooksPay::(charge|refund)/', $src));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
