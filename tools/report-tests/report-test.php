<?php
// tools/report-tests/report-test.php — #2090's Done when (1) on the live mirror's copy: the System Control Board
// (/admin/config/control) shows "Report" (a rail view, ?tab=report, and the phone's ☰), and its page has the sections
// Objectives, Done, In progress, Needs attention and Numbers, in that order, read only; a session's text (/api/report.php,
// what `queue.py report` prints) is the same lines; the board is inside the manifests (R14), no new admin page.
//   php report-test.php <app folder: the live mirror's app/ (or sync-app/) with the build laid over it; its website/ (or sync-storage/) beside it>
//   (DB_HOST, DB_USERNAME, DB_PASSWORD: a test MariaDB, as the staging gate's named tests have; donewhen.py run_tests)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
$web = is_dir(dirname($app) . '/website') ? dirname($app) . '/website' : dirname($app) . '/sync-storage';
if (!is_file("$app/lib/Report.php")) { fwrite(STDERR, "usage: php report-test.php <app folder>\n"); exit(2); }
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// ---- the code: the view, its route, its script, the endpoint ---------------------------------------------------------------
$cc = file_get_contents("$app/admin/control-console.php"); $js = file_get_contents("$web/js/admin-control.js"); $api = (string) @file_get_contents("$web/api/report.php");
$man = file_get_contents("$app/admin/manifests.php");
$ok(str_contains($man, "'control' => \$W('System Control Board'") && !preg_match('/report/i', (string) preg_replace('/.*?(\'control\' => [^\n]*).*/s', '$1', $man)), 'R14: the Report is a view of the board\'s manifest entry (config/control), not a page of its own');
$ok(str_contains($cc, "'report' => ['Report', ") && str_contains($cc, 'data-cb-tab="report" data-cb-rail="report"'), 'the board\'s rail has the Report view (TV_CB_VIEWS[report])');
$ok(str_contains($cc, "isset(\$_GET['sreport'])") && str_contains($cc, 'id="cb-report"') && str_contains($cc, '<div data-cb-rp>') && !str_contains($cc, 'sreport=1&amp;peek=1'), 'its part is drawn in place when the view opens (fetched, no frame)');
$ok(str_contains($js, "['#cb-report', 'report']") && str_contains($js, "tab === 'report' ? 'report'") && str_contains($js, "report: 'Report'"), 'admin-control.js: the view shows its part only, the rail marks it, the phone\'s ☰ names it');
$ok(!str_contains($js, "'#cb-rpcard'"), 'admin-control.js: no view hides the Report card (on phones the Board opens on another view: #685)');
$ok(str_contains($js, "fetch(location.pathname + '?sreport=1'") && str_contains($js, "getElementById('cb-rp')") && str_contains($js, 'TvTime.paint(slot)') && str_contains($js, 'data-cb-rpre'), 'admin-control.js: rpLoad draws the Report once, its times in the viewer\'s zone, a failure with Try again (R26)');
$ok(str_contains($api, 'HEALTH_TOKEN') && str_contains($api, 'Report::text') && str_contains($api, "format") && !preg_match('/\b(INSERT|UPDATE|DELETE)\b/', $api), '/api/report.php: locked by HEALTH_TOKEN, the same Report::text, writes nothing');
$lib = file_get_contents("$app/lib/Report.php");
$ok(!preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE INTO|ALTER|CREATE|DROP)\b/', $lib), 'Report.php: read only (no write of its own)');

// ---- drawn: the rail and the page, on a MariaDB copy ----------------------------------------------------------------------
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_rep2090v'); $pdo->exec('CREATE DATABASE qa_test_rep2090v CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_rep2090v');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(255) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, staged_at DATETIME NULL, checks_ok TINYINT NULL, log MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(190) PRIMARY KEY, v TEXT NULL)");
$id = GaugeTasks::add($pdo, 'area:control-board', 'A ticket <b>with</b> & marks', 'asked', '', 'tester', 1);
$pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'planning' WHERE id = ?")->execute([$id]);
require_once "$app/admin/control-console.php";
if (!function_exists('tv_w_e')) require_once "$app/admin/widgets.php";
$rail = tv_cb_rail_items([], [], 'observe');
$ok(str_contains($rail, '>Report</button>') && str_contains($rail, 'data-cb-rail="report"'), 'drawn: the rail shows "Report"');
$card = tv_cb_report_card();
$cardW = preg_match_all('/data-rp-go="rp-([a-z]+)">([^<]+)<\/button>/', $card, $cm) ? $cm[2] : [];
$ok($cardW === ['Objectives', 'Done', 'In progress', 'Needs attention', 'Numbers'] && substr_count($card, 'data-cb-tab="report"') === 5, 'drawn: the Board shows the Report with its five parts, each opening the Report view there');
$page = tv_cb_sreport_page($pdo);
$ok(str_contains($page, '<div id="cb-rp">'), 'drawn: the part the view takes (#cb-rp)');
$titles = preg_match_all('/<h3 class="rp-t">([^<]+)<\/h3>/', $page, $m) ? $m[1] : [];
$ok($titles === ['Objectives', 'Done', 'In progress', 'Needs attention', 'Numbers'], 'drawn: the page\'s sections, in order (' . implode(', ', $titles) . ')');
$ok(str_contains($page, 'A ticket &lt;b&gt;with&lt;/b&gt; &amp; marks') && !str_contains($page, '<b>with</b>'), 'drawn: a ticket\'s words escaped');
$ok(str_contains($page, 'data-tv-time') && str_contains($page, 'queue.py report'), 'drawn: its times labelled for the viewer\'s zone (R27), and the session\'s command named');
$ok(!preg_match('/\balert\(|\bconfirm\(|\bprompt\(/', $page) && !preg_match('/[\x{1F300}-\x{1FAFF}]/u', $page), 'R24/R17: no browser dialogs, no emoji');
require_once "$app/lib/Report.php";
$t = Report::text(Report::build($pdo));
$ok(str_contains($t, "\nObjectives\n") && str_contains($t, "\nNumbers\n") && strpos($t, "\nDone\n") < strpos($t, "\nIn progress\n") && strpos($t, "\nIn progress\n") < strpos($t, "\nNeeds attention\n"), 'the session\'s text: the same sections in the same order');
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE qa_test_rep2090v');
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
