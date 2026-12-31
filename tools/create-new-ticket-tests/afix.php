<?php
// tools/create-new-ticket-tests/afix.php: Create new ticket as a conversation (the A-fix; decisions/0180's note of 2026-12-02
// ~22:20 UTC) on a real MariaDB, with the live app (lib, admin, ui) and this build's files over it, against a fake GitHub
// (DocsRepo::$fake): the decisions' register and the check-out claims. No AI key, so the PM's rules answer ($0).
//   php afix.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database cnt_test)
// Both migrations run twice; a conversation needs a Title, a Type and words, and queues nothing; the PM answers in the
// thread with the tier, the area in plain words, Done when and what is missing for its Type; replies draft it again, what a
// person set stays; files join the thread; only the Founder's Approve queues it; the PM learns a Type's tier from approvals;
// the page has Title, Type and the thread, and no gauge list.
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php afix.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/TicketIntake.php")) { fwrite(STDERR, "usage: php intake.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/cnt-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website/js", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS cnt_test'); $root->exec('CREATE DATABASE cnt_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=cnt_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

// DocsRepo's cache cleared below (its own folder only); a fake GitHub: the register (0110 replaced by 0165; 0171 the control board; 0127 uploads) and one active claim
$claims = ['claims' => [['path' => 'app/lib/Releases.php', 'functions' => ['act'], 'kind' => 'change', 'session' => 'session_01Other', 'why' => 'pipeline pause', 'release' => 'p.zip',
    'since' => gmdate('Y-m-d\TH:i:s\Z', time() - 600), 'expires' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]]];
$index = "| Num | Title | Status | Replaced by | Notes |\n|---|---|---|---|---|\n"
    . "| 0110 | [0110: Where each table lives](0110-tables.md) | Replaced | 0165 | 0 |\n"
    . "| 0127 | [0127: One uploader for every file](0127-uploads.md) | Accepted |  | 0 |\n"
    . "| 0165 | [0165: Staging is live in safe mode](0165-staging.md) | Accepted |  | 0 |\n"
    . "| 0171 | [0171: The System Control Board and its work queue alarms](0171-board.md) | Accepted |  | 0 |\n"
    . "| 0179 | [0179: Work queue tickets and the release batch](0179-batch.md) | Accepted |  | 0 |\n";
DocsRepo::$fake = function ($m, $url, $json) use ($claims, $index) {
    if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, json_encode($claims)];
    if ($m === 'GET' && str_ends_with($url, '/decisions/index.md')) return [200, $index];
    return [404, '{"message":"Not Found"}'];
};
$r = new ReflectionClass('DocsRepo'); if ($r->hasMethod('dir')) { $m = $r->getMethod('dir'); $m->setAccessible(true); foreach (glob($m->invoke(null) . '/*.txt') ?: [] as $f) @unlink($f); }

$pdo = Database::connection();
// 1. the migrations: twice, no error; ensure() agrees
foreach (['2026-12-02_ticket_intake.sql', '2026-12-03_ticket_thread.sql'] as $mf) {
    $sql = (string) file_get_contents(is_file("$build/app/migrations/$mf") ? "$build/app/migrations/$mf" : __DIR__ . "/../../handoffs/create-new-ticket/build/app/migrations/$mf");
    foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("$mf runs (run $run)" . ($e ? ": $e" : ''), $e === ''); }
}
$t('the thread migration changes no rows (no UPDATE, DELETE, DROP)', !preg_match('/\b(UPDATE|DELETE|DROP|TRUNCATE)\b/i', preg_replace('/^--.*$/m', '', (string) file_get_contents("$build/app/migrations/2026-12-03_ticket_thread.sql"))));
require_once "$S/app/lib/TicketIntake.php";
TicketIntake::ensure($pdo);
$cols = fn ($tb) => (string) $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'cnt_test' AND TABLE_NAME = '$tb'")->fetchColumn();
$t('drafts have pm_tier and kept; the thread table is there', str_contains($cols('control_ticket_drafts'), 'pm_tier') && str_contains($cols('control_ticket_drafts'), 'kept') && str_contains($cols('control_ticket_msgs'), 'cost_micros'));
$tasks = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn();
$n0 = $tasks();

// 2. starting: Title, Type and words; nothing queued; the PM answers
$t('no Title is refused', str_contains($throws(fn () => TicketIntake::start($pdo, ' ', 'issue', 'x', 'Jason', 7)), 'title'));
$t('no Type is refused, said with the four', str_contains($throws(fn () => TicketIntake::start($pdo, 'T', '', 'x', 'Jason', 7)), 'Asking for a Report'));
$t('no words are refused', str_contains($throws(fn () => TicketIntake::start($pdo, 'T', 'issue', ' ', 'Jason', 7)), 'Project Manager'));
$t('only a staff member starts one', str_contains($throws(fn () => TicketIntake::start($pdo, 'T', 'issue', 'x', '', 7)), 'staff'));
$d1 = TicketIntake::start($pdo, 'Filter menu overlaps on phones', 'issue', 'The filter menu covers the list when I open it.', 'Jason', 7, 'America/Chicago');
$D = TicketIntake::get($pdo, $d1); $th = TicketIntake::thread($pdo, $d1);
$t('it is a draft at its Type\'s area, titled', $D['state'] === 'draft' && $D['gauge'] === 'area:issues' && $D['what'] === 'Filter menu overlaps on phones');
$t('nothing is queued', $tasks() === $n0);
$t('the thread: his words, then the PM', count($th) === 2 && $th[0]['role'] === 'person' && $th[1]['role'] === 'pm' && $th[0]['tz'] === 'America/Chicago');
$t('the PM says the tier and the area in plain words', str_contains($th[1]['body'], 'Tier 2') && str_contains($th[1]['body'], 'Issues'));
$t('the PM asks where it is seen and what should happen', str_contains($th[1]['body'], 'Where do you see it') && str_contains($th[1]['body'], 'What should happen'));
$t('with no AI connected it is the rules\' answer, $0', (int) $th[1]['ai'] === 0 && (int) $th[1]['cost_micros'] === 0);
$t('its plan is drafted (goal, Done when)', (string) $D['goal'] !== '' && (string) $D['done_when'] !== '');

// 3. replying: drafted again from everything said; the gaps close
TicketIntake::say($pdo, $d1, 'On /admin/config/control at 390, it should drop below the button instead.', 'Jason', 7);
$th = TicketIntake::thread($pdo, $d1); $last = end($th);
$t('a reply adds his words and a new answer', count($th) === 4 && $last['role'] === 'pm');
$t('the gaps answered, the PM says it has what it needs', str_contains($last['body'], 'I have what I need'));
$t('an empty reply is refused', str_contains($throws(fn () => TicketIntake::say($pdo, $d1, '  ', 'Jason', 7)), 'Write something'));
TicketIntake::say($pdo, $d1, 'It also shows alert( boxes.', 'Jason', 7);
$t('the reply\'s words are read for conflicts (R24)', in_array('rule', array_column((array) TicketIntake::get($pdo, $d1)['conflicts'], 'kind'), true));

// 4. adjusting: what a person sets stays; the area is a known place
$t('an unknown place is refused', str_contains($throws(fn () => TicketIntake::edit($pdo, $d1, ['gauge' => 'nowhere'], 'Jason')), 'Where does it go'));
TicketIntake::edit($pdo, $d1, ['tier' => '3', 'done_when' => 'The menu sits below its button at 390.', 'gauge' => 'area:ideas'], 'Jason');
TicketIntake::say($pdo, $d1, 'One more thing: it happens on the Team page too.', 'Jason', 7);
$D = TicketIntake::get($pdo, $d1);
$t('after more talk, his tier, Done when and place stay', (int) $D['tier'] === 3 && $D['done_when'] === 'The menu sits below its button at 390.' && $D['gauge'] === 'area:ideas');
$t('the rules\' own tier is kept apart (pm_tier 2)', (int) $D['pm_tier'] === 2);
TicketIntake::undo($pdo, $d1, 'Jason');
$t('Undo of an adjustment puts it back', (int) TicketIntake::get($pdo, $d1)['tier'] === 2 && TicketIntake::get($pdo, $d1)['gauge'] === 'area:issues');
TicketIntake::edit($pdo, $d1, ['tier' => '3'], 'Jason');

// 5. the Founder approves; nobody else
$t('Approve without the Founder is refused, the draft kept', str_contains($throws(fn () => TicketIntake::approve($pdo, $d1, 'Sam', 9)), 'Only the Founder') && TicketIntake::get($pdo, $d1)['state'] === 'draft' && $tasks() === $n0);
[$tid] = TicketIntake::approve($pdo, $d1, 'Jason', 7, '', true);
$T = GaugeTasks::task($pdo, $tid);
$t('the Founder\'s Approve makes one Work ticket at Planning, Tier 3', $tasks() === $n0 + 1 && $T['stage'] === 'planning' && (int) $T['tier'] === 3);
// no check-out claim; since the dispatch (Jason, 2026-12-03 §1) the Project Manager holds the approved ticket, where QueueDispatch is in the build
$t('nothing is claimed', !preg_match('/checkout|claim/i', (string) ($T['owner'] ?? '')) && in_array((string) $T['owner'], ['', 'system · Project Manager'], true));
$t('a reply on an approved one is refused (Undo first)', str_contains($throws(fn () => TicketIntake::say($pdo, $d1, 'more', 'Jason', 7)), 'queued as task'));

// 6. learning from outcomes: issues read at Tier 2 that he approved at Tier 3
$d2 = TicketIntake::start($pdo, 'Map pins drift', 'issue', 'Pins drift on /map; they should stay put.', 'Jason', 7);
$t('one approval is not enough to learn from', (int) TicketIntake::get($pdo, $d2)['tier'] === 2);
TicketIntake::edit($pdo, $d2, ['tier' => '3'], 'Jason'); TicketIntake::approve($pdo, $d2, 'Jason', 7, '', true);
$d3 = TicketIntake::start($pdo, 'Search box loses focus', 'issue', 'On /search the box loses focus; it should keep it.', 'Jason', 7);
$D3 = TicketIntake::get($pdo, $d3); $th3 = TicketIntake::thread($pdo, $d3);
$t('after two, the next issue starts at Tier 3', (int) $D3['tier'] === 3 && (int) $D3['pm_tier'] === 2);
$t('and the PM says what it learned', str_contains(end($th3)['body'], 'Learned: the last 2 Fixing or Finding Issues tickets'));
$d4 = TicketIntake::start($pdo, 'Add a rule about pins', 'rules', 'Pins never show sacred sites. See 0066.', 'Jason', 7);
$t('a rule stays a Founder ruling (Tier 5), never learned down', (int) TicketIntake::get($pdo, $d4)['tier'] === 5);
$d5 = TicketIntake::start($pdo, 'Bookings by town', 'report', 'How many bookings per town this month? It is for the CFO.', 'Jason', 7);
$t('a report with who and what: Tier 1, nothing missing', (int) TicketIntake::get($pdo, $d5)['tier'] === 1 && str_contains((string) array_slice(TicketIntake::thread($pdo, $d5), -1)[0]["body"], "I have what I need"));
$d6 = TicketIntake::start($pdo, 'Gift cards', 'idea', 'Sell gift cards.', 'Jason', 7);
$t('an idea is asked for its gate (0181 §2)', str_contains((string) array_slice(TicketIntake::thread($pdo, $d6), -1)[0]["body"], "launch gate"));

// 7. a file in the thread: a fake upload through refFromUpload
$tmp = tempnam(sys_get_temp_dir(), 'ref'); file_put_contents($tmp, "Notes: never use confirm( dialogs here.");
$u = new class ($tmp) { public string $ext = 'md'; public string $name = 'notes.md'; public int $size = 40; public function __construct(public string $f) {} public function local(): string { return $this->f; } public function moveTo(string $p): void { @mkdir(dirname($p), 0775, true); copy($this->f, $p); } };
$e = ''; try { $r = TicketIntake::refFromUpload($pdo, $d6, $u, 'Jason'); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('a file joins the conversation' . ($e ? ": $e" : ''), $e === '' && in_array('file', array_column(TicketIntake::thread($pdo, $d6), 'role'), true));
$t('a screenshot type is accepted', isset(TicketIntake::REF_TYPES['png']) && isset(TicketIntake::REF_TYPES['jpg']));

// 8. the page: the form and a conversation's panel, rendered by the live admin's code with this build over it
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
if (!function_exists('tv_icon')) { function tv_icon(string $n, string $c = ''): string { return '<svg class="' . $c . '" data-i="' . $n . '"></svg>'; } }
if (!function_exists('tv_score_gauge')) require_once "$S/app/ui/score-gauge.php";
$e = ''; try { require_once "$S/app/admin/control-console.php"; } catch (Throwable $x) { $e = $x->getMessage(); }
$t('control-console.php loads with the build' . ($e ? ": $e" : ''), $e === '' && function_exists('tv_cb_wq_intake'));
if (function_exists('tv_cb_wq_intake')) {
    $h = tv_cb_wq_intake($pdo, TicketIntake::get($pdo, $d3));
    foreach (['Conversation', 'data-wqi-say', 'What the Project Manager understood', 'Where it goes', 'Issues: things broken', 'Adjust what it understood', '<optgroup label="By its Type">', 'data-wqi-file', '.png', 'Conflicts and what is already set', 'data-wqi="approve"', 'Discard', 'its rules, $0', 'data-tv-time'] as $w)
        $t('the panel has ' . $w, str_contains($h, $w));
    $t('Approve is greyed with its reason for anyone but the Founder', (bool) preg_match('/data-wqi="approve"[^>]*disabled title="Only the Founder/', $h));
    $t('no "Gauge or area" in the panel', !str_contains($h, 'Gauge or area'));
    $wq = tv_cb_workqueue($pdo);
    $t('the queue offers Create new ticket (a conversation)', str_contains($wq, 'data-wqi="new"') && str_contains($wq, 'Start the conversation') && str_contains($wq, 'name="title"') && substr_count($wq, 'name="intent"') === 4);
    $form = substr($wq, strpos($wq, 'data-wqi-form'), strpos($wq, '</form>', strpos($wq, 'data-wqi-form')) - strpos($wq, 'data-wqi-form'));
    $t('the intake form has no gauge list', !str_contains($form, 'name="gauge"') && !str_contains($form, 'Gauge or area'));
    $t('the conversations line lists them', str_contains($wq, 'being talked through') && str_contains($wq, 'Open the conversation'));
    file_put_contents("$S/panel.html", $h); echo "panel: $S/panel.html\n";
}
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
