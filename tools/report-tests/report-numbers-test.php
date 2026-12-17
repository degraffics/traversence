<?php
// tools/report-tests/report-numbers-test.php — #2090's Done when (2) on a real MariaDB: every number in the standard Report
// (app/lib/Report.php) equals the records read the same minute: open tickets by stage (the Work queue's own rows), closed or
// merged, verified Done, first-time-right %, Jason's own requests live; the five sections in their order; read only.
//   php report-numbers-test.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Report.php")) { fwrite(STDERR, "usage: php report-numbers-test.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'Report'] as $c) require_once "$app/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// ---- pure: the verify verdict ----------------------------------------------------------------------------------------------
$c = fn (string $o) => ['call' => 'x', 'at' => 1, 'outcome' => $o];
$ok(Report::verdict([$c('done')], false) === [true, true, false], 'verdict: a first verify that passed is verified and first time right');
$ok(Report::verdict([$c('failed'), $c('done')], false) === [true, false, false], 'verdict: failed then passed is verified, not first time right');
$ok(Report::verdict([$c('timeout'), $c('done')], false) === [true, true, false], 'verdict: a timeout is the machinery\'s, not the work\'s');
$ok(Report::verdict([$c('done'), $c('failed')], false) === [true, true, true], 'verdict: its last verify failed is a failed verify now');
$ok(Report::verdict([], true) === [true, true, false] && Report::verdict([], false) === [false, false, false], 'verdict: the PM\'s confirm "closed" alone verifies; nothing, nothing');
$n0 = ['open' => 5, 'days_to_zero' => null, 'past_expected' => 2, 'ftr_pct' => 80, 'verified_today' => 1, 'jason_live' => 1, 'jason_all' => 3];
$ok(str_starts_with(Report::value('open tickets to zero; no ticket without a move past its expected time', $n0), '5 open (not falling) · 2 past expected time'), 'value: a measure that is a number on the site shows it');
$ok(Report::value('the brand reads as one voice', $n0) === 'no number on the site measures it yet', 'value: never guessed');

// ---- pure: In progress per Jason's steer (2026-12-17, on #2090): a line per stage with its flow, Building now in one table, the exceptions by name
$row = fn (int $id, string $sec, array $x = []) => $x + ['id' => $id, 'title' => 'T' . $id, 'stage' => ucfirst($sec), 'at' => gmdate('c', time() - 3600), 'cond' => ['k' => 'queued', 'why' => '', 'until' => ''], 'status' => ['word' => 'Queued'], 'sub' => '', 'sort' => ['due' => PHP_INT_MAX]];
$secs = ['needs' => [$row(90, 'needs')], 'planning' => [], 'building' => [], 'implementation' => [], 'confirmation' => [], 'stuck' => [], 'done' => [$row(80, 'done', ['_state' => 'done', '_stage' => 'confirmation', 'at' => gmdate('c', time() - 60)])]];
for ($i = 1; $i <= 12; $i++) $secs['building'][] = $row($i, 'building', ['cond' => ['k' => 'progress', 'why' => 'building it', 'until' => ''], 'sess' => $i % 2 ? 'Session (session_x' . $i . ')' : 'PM task call (apply, call ' . $i . ')', 'status' => ['word' => 'In progress']]);
for ($i = 20; $i < 25; $i++) $secs['planning'][] = $row($i, 'planning', $i === 20 ? ['_late' => true] : []);
$pin = ['now' => time(), 'since' => time() - 86400, 'since_label' => '24 hours ago', 'sections' => $secs, 'verifies' => [], 'confirms' => [], 'releases' => [], 'withdrawn' => [],
    'questions' => [], 'run_failures' => [], 'rulings' => [], 'jason' => [21], 'opened' => [time() - 100, time() - 200],
    'moves' => [['id' => 3, 'from' => 'Planning', 'to' => 'Building', 'at' => time() - 500], ['id' => 4, 'from' => 'Planning', 'to' => 'Building', 'at' => time() - 400], ['id' => 5, 'from' => 'Building', 'to' => 'Implementation', 'at' => time() - 90000]]];
$pr = Report::compose($pin); $pt = Report::text($pr); $ph = Report::html($pr);
$ok(str_contains($pt, 'Planning: 5 · since 24 hours ago: 2 in, 2 out · 1 past expected time') && str_contains($pt, 'Building: 12 · since 24 hours ago: 2 in, 0 out · 0 past expected time') && str_contains($pt, 'Confirmation: 0 · since 24 hours ago: 0 in, 1 out'), 'In progress: a line per stage with its count and its flow since the last report (a move before it isn\'t counted)');
$ok(str_contains($pt, 'Building now: 12') && str_contains($pt, '  Who · Ticket · What · Where it is · Next step') && substr_count($pt, ' · #') === 10 && str_contains($pt, 'and 2 more in progress'), 'Building now: sessions and agent runs in one table, 10 rows, then the count');
$ok(str_contains($pt, 'Session (session_x1) · #1 · T1') && str_contains($pt, 'PM task call (apply, call 2) · #2 · T2'), 'Building now: a session and an agent run side by side, never a separate list');
$ok(str_contains($pt, 'Jason\'s own requests open: 1') && str_contains($pt, '  #21 T21 · Planning') && !str_contains($pt, '  #22 T22'), 'by name: Jason\'s own requests; the rest counted, not listed');
$ok(str_contains($pt, 'Named under Needs attention: 1 past expected time, 0 failed verifies, 0 withdrawn releases, 1 waiting on Jason.'), 'the other exceptions named once, under Needs attention');
$ok(str_contains($ph, 'href="/admin/config/control?tab=development#wq-planning"') && str_contains($ph, '<table class="rp-tb">') && substr_count($ph, '<tr>') === 11 && !preg_match('/[\x02\x04\x05]/', $pt . $ph), 'the page: each stage links to its section on the Work queue; Building now a table; no marks left in text or page');

// #692's live read: a direction with no "Measure:" got a number guessed from its words; a row's session ({who, id, href}) read "Array"
$pin2 = $pin; $pin2['rulings'] = [['id' => 201, 'at' => time() - 60, 'body' => "Founder's direction (Jason, 2026-12-17 ~13:00 UTC): 'I want to see the briefs from the queue.'"]];
$pin2['sections']['building'][0]['sess'] = ['who' => 'Session', 'id' => 'session_01X', 'href' => 'https://claude.ai/code/session_01X'];
$pt2 = Report::text(Report::compose($pin2));
$ok(!str_contains($pt2, 'I want to see the briefs') && str_contains($pt2, 'Directions with no measure set: 1 (') && str_contains($pt2, 'the CEO sets one') && !str_contains($pt2, 'of Jason\'s requests live\nFounder'), 'Objectives: a direction with no measure is counted, not listed, naming who sets one; no number guessed from its words (#692; the CEO\'s verify, move 17865)');
$ok(str_contains($pt2, '  Session · #1 · ') && !str_contains($pt2, 'Array'), 'Building now: a session row\'s {who, id, href} reads as its who, never "Array" (#692)');

// ---- MariaDB: the live tables, a known set of records ------------------------------------------------------------------------
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_rep2090'); $pdo->exec('CREATE DATABASE qa_test_rep2090 CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_rep2090');
$pdo->exec("SET time_zone = '+00:00'");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(255) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, staged_at DATETIME NULL, checks_ok TINYINT NULL, log MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(190) PRIMARY KEY, v TEXT NULL)");
$mk = function (string $what, string $stage, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:control-board', $what, 'asked', '', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = ?, done_when = 'it works', in_scope = 'app/lib/X.php' WHERE id = ?")->execute([$stage, $id]);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET `$k` = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
$rec = function (int $id, string $kind, string $body, string $at = '') use ($pdo) {
    $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, 'tester', 'CEO', ?, ?)")->execute([$id, $at !== '' ? $at : gmdate('Y-m-d H:i:s'), $kind, $body]);
};
$plan1 = $mk('Plan one', 'planning'); $plan2 = $mk('Plan two', 'planning', ['asked_by' => 'Jason']);
$build = $mk('Build one', 'building');
$now = gmdate('Y-m-d H:i:s');
// closed: one verified first time (Jason's, with a live release), one verified on its second verify, one closed with no verify, one withdrawn
$v1 = $mk('Verified first time', 'confirmation', ['asked_by' => 'Jason', 'rel' => 'v1-x.zip']);
$v2 = $mk('Verified second time', 'confirmation');
$nv = $mk('Closed, no verify', 'confirmation');
$wd = $mk('Withdrawn one', 'planning');
$rec($v1, 'decision', 'Called a task session (verify, call 1-a) for its Done when'); $rec($v1, 'outcome', 'Task call 1-a: done · all checks pass');
$rec($v2, 'decision', 'Called a task session (verify, call 2-a) for its Done when'); $rec($v2, 'outcome', 'Task call 2-a: failed · a check failed');
$rec($v2, 'decision', 'Called a task session (verify, call 2-b) for its Done when'); $rec($v2, 'outcome', 'Task call 2-b: done · all checks pass');
$pdo->prepare("INSERT INTO site_releases (zip_name, title, state, live_at, updated_at) VALUES ('v1-x.zip', 'v1', 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute();
$pdo->prepare("INSERT INTO site_releases (zip_name, title, state, updated_at) VALUES ('gone-y.zip', 'gone', 'withdrawn', UTC_TIMESTAMP())")->execute();
foreach ([$v1, $v2, $nv] as $id) $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = ?, done_how = 'Done: test' WHERE id = ?")->execute([$now, $id]);
$pdo->prepare("UPDATE control_gauge_tasks SET undone_at = ?, done_how = 'Withdrawn: test' WHERE id = ?")->execute([$now, $wd]);
// an open ticket whose last verify failed, an open question, a run failure, and the Founder's direction with its measure
$rec($build, 'decision', 'Called a task session (verify, call 3-a) for its Done when'); $rec($build, 'outcome', 'Task call 3-a: failed · its page 404s');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'tester', 'Builder', 'question', 'Which page?')")->execute([$plan1]);
$rec($plan1, 'result', 'Workflow run failed (#2061 r2e): PM run run 1 ended failure');
$rec($plan2, 'decision', "Founder's direction (Jason, 2026-12-17 ~12:20 UTC): 'never a ticket sitting unattended.' Measure: open tickets to zero; no ticket without a move past its expected time.");
$rec($plan2, 'decision', 'A plain PM decision, not the Founder\'s.');
$before = [(int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM site_releases')->fetchColumn()];

$in = Report::read($pdo, time());
$r = Report::compose($in);
$n = $r['numbers'];
// the same records, read directly the same minute
$secs = $in['sections'];
$direct = ['planning' => 0, 'building' => 0, 'implementation' => 0, 'confirmation' => 0, 'hold' => 0];   // the queue's own stage records (GaugeTasks::report's rows)
foreach ($pdo->query("SELECT stage, COUNT(*) FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL GROUP BY stage")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $direct[(string) $k] = (int) $v;
$openDirect = array_map('intval', $pdo->query("SELECT id FROM control_gauge_tasks WHERE cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_COLUMN));
$ok($n['open'] === count($openDirect) && $n['open'] === array_sum($n['by_stage']), 'open: ' . $n['open'] . ' = the open tickets in the table (' . count($openDirect) . ') = the sum by stage' . ($r['errors'] ? ' (not read: ' . implode('; ', $r['errors']) . ')' : ''));
ksort($direct); $bs = $n['by_stage']; ksort($bs);
$ok($bs === $direct, 'open by stage = the queue\'s own stage records (' . json_encode($n['by_stage']) . ')');
$closedDirect = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE cleared_at IS NOT NULL OR undone_at IS NOT NULL")->fetchColumn();
$ok(array_sum($n['closed']) === $closedDirect && $n['closed']['withdrawn'] >= 1, 'closed or merged: ' . array_sum($n['closed']) . ' = the closed tickets (' . $closedDirect . '), withdrawn ' . $n['closed']['withdrawn']);
$doneIds = array_map(fn ($x) => (int) $x['id'], array_filter($secs['done'] ?? [], fn ($x) => ($x['_state'] ?? '') === 'done'));
$ok($n['verified'] === 2 && $n['verified_today'] === 2 && in_array($v1, $doneIds, true) && in_array($v2, $doneIds, true), 'verified Done: 2 (the two with a passed verify; the closed one with none isn\'t)');
$ok($n['first_time_right'] === 1 && $n['ftr_pct'] === 50, 'first time right: 1 of 2 = 50%');
$ok($n['jason_all'] === 2 && $n['jason_live'] === 1 && $n['jason_open'] === 1, 'Jason\'s own requests: 1 live of 2, 1 open');
$ok(array_keys($r['sections']) === ['objectives', 'done', 'progress', 'attention', 'numbers'] && array_column($r['sections'], 'title') === ['Objectives', 'Done', 'In progress', 'Needs attention', 'Numbers'], 'the five sections, in their order');
$text = Report::text($r);
$ok(str_contains($text, "Founder's direction (Jason, 2026-12-17 ~12:20 UTC)") && str_contains($text, 'Measure: open tickets to zero') && !str_contains($text, 'A plain PM decision'), 'Objectives: the Founder\'s direction with its measure, read from its record; a plain decision isn\'t one');
$ok((bool) preg_match('/Now: ' . $n['open'] . ' open .*· ' . $n['past_expected'] . ' past expected time/', $text), 'Objectives: the measure\'s current value from the same numbers');
$ok(str_contains($text, '#' . $v1 . ' Verified first time · release #1 (v1-x.zip)') && str_contains($text, '#' . $v2 . ' Verified second time') && str_contains($text, 'not first time right'), 'Done: each verified Done with its release #');
$ok(str_contains($text, 'Failed verifies: 1') && str_contains($text, '#' . $build . ' Build one · its last verify failed'), 'Needs attention: the open ticket whose last verify failed');
$ok(str_contains($text, 'Withdrawn releases (7 days): 1') && str_contains($text, 'gone-y.zip'), 'Needs attention: the withdrawn release');
$ok(str_contains($text, 'Unanswered questions: 1') && str_contains($text, '#' . $plan1 . ' Plan one · 1 open question'), 'Needs attention: the unanswered question');
$ok((bool) preg_match('/Run failures since [^:]+: 1/', $text), 'Needs attention: the run failure');
$ok(str_contains($text, 'Open: ' . $n['open'] . ' (Planning ' . $n['by_stage']['planning']) && str_contains($text, 'First time right: 50% (1 of 2') && str_contains($text, 'Jason\'s own requests: 1 live of 2 (1 open)'), 'Numbers: the lines say the numbers');
// the page and the session read the same lines
$html = Report::html($r);
$norm = fn (string $s) => array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), explode("\n", $s)), fn ($l) => $l !== ''));
$flat = fn (string $h) => $norm(html_entity_decode(strip_tags(preg_replace(['/<\/t[dh]><t[dh][^>]*>/', '/<\/tr>/'], [' · ', "\n"], str_replace(['<br>', '</li>', '</h3>', '</p>'], ["\n", "\n", "\n", "\n"], $h))), ENT_QUOTES, 'UTF-8'));
$pageLines = $flat($html);
$textLines = $norm($text); array_shift($textLines);
$missing = array_values(array_diff($textLines, $pageLines));
$pm = array_values(array_diff($norm($pt), $flat($ph))); array_shift($pm);
$ok(!$pm, 'pure: the page (its table too) shows every line of the text' . ($pm ? ' (missing: ' . implode(' | ', array_slice($pm, 0, 3)) . ')' : ''));
$ok(!$missing, 'the page shows every line the session\'s text has' . ($missing ? ' (missing: ' . implode(' | ', array_slice($missing, 0, 3)) . ')' : ''));
$ok(substr_count($html, 'data-tv-time') >= 3 && !str_contains($html, "\x01"), 'times on the page in the viewer\'s zone (data-tv-time, R27), none left raw');
$after = [(int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM site_releases')->fetchColumn()];
$ok($after[0] === $before[0] && $after[2] === $before[2], 'read only: no ticket and no release added');
$r2 = Report::compose(Report::read($pdo, time()));
$ok($r2['numbers'] === $n, 'read again: the same numbers');
if (getenv('SHOW')) echo $text;
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE qa_test_rep2090');
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
