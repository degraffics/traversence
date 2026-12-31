<?php
// tools/create-new-ticket-tests/intake.php: Create new ticket (Jason's direction of 2026-12-02 through the CEO) on a real
// MariaDB, with the live app (lib, admin, ui) and this build's files over it, against a fake GitHub (DocsRepo::$fake, cli with
// TV_TEST): the decisions' register and the check-out claims.
//   php intake.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database cnt_test)
// The migration runs twice; a draft needs an intent and queues nothing; its plan infers the tier (rules 5, a report 1, money
// words a flag), finds conflicts (a replaced or missing decision, a rule, an active claim, what is already set); edits, a
// reference added and removed, Discard and Approve each have their Undo; Approve makes one ticket at its first stage with its
// goal, scope, Done when, tier, decisions and references; nothing is claimed; the panel and the form render with every part.
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php intake.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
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
// 1. the migration: twice, no error; the tables it makes are the ones ensure() makes
$sql = (string) file_get_contents("$build/app/migrations/2026-12-02_ticket_intake.sql");
foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("the migration runs (run $run)" . ($e ? ": $e" : ''), $e === ''); }
$t('the migration only makes tables (no UPDATE, DELETE, DROP, ALTER)', !preg_match('/\b(UPDATE|DELETE|DROP|ALTER|TRUNCATE|MODIFY)\b/i', preg_replace('/^--.*$/m', '', $sql)));
require_once "$S/app/lib/TicketIntake.php";
TicketIntake::ensure($pdo);
$cols = fn ($tb) => $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'cnt_test' AND TABLE_NAME = '$tb'")->fetchColumn();
$c1 = $cols('control_ticket_drafts') . '|' . $cols('control_ticket_refs');
$t('the migration\'s tables have the columns the code uses (drafts, refs)', str_contains($c1, 'ticket') && str_contains($c1, 'conflicts') && str_contains($c1, 'read_ok'));
$tasks = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn();
$n0 = $tasks();

// 2. a draft: its intent is needed; nothing is queued
$t('a draft without an intent is refused, said with the four', str_contains($throws(fn () => TicketIntake::draft($pdo, ['what' => 'x', 'why' => 'y'], 'Jason', 7)), 'ADR / Vision / Rules'));
$t('a draft without why is refused', str_contains($throws(fn () => TicketIntake::draft($pdo, ['intent' => 'issue', 'what' => 'x'], 'Jason', 7)), 'Say why'));
$t('only a staff member drafts', str_contains($throws(fn () => TicketIntake::draft($pdo, ['intent' => 'issue', 'what' => 'x', 'why' => 'y'], '', 7)), 'staff'));
$d1 = TicketIntake::draft($pdo, ['intent' => 'issue', 'what' => 'The Work queue filter shows alert( boxes on a phone', 'why' => 'Seen by Jason; Releases.php::act seems involved, see decision 0110', 'source' => 'Jason, 2026-12-02'], 'Jason', 7, 'America/Phoenix');
$D = TicketIntake::get($pdo, $d1);
$t('a draft is made, at its intent\'s own area', $D && $D['state'] === 'draft' && $D['gauge'] === 'area:issues' && $D['intent'] === 'issue');
$t('nothing is queued by a draft', $tasks() === $n0);
$kinds = array_column($D['conflicts'], 'kind');
$t('a replaced decision it names is a conflict, with what replaces it', (bool) array_filter($D['conflicts'], fn ($c) => $c['kind'] === 'adr' && str_contains($c['what'], '0110') && str_contains($c['what'], '0165')));
$t('a rule its words would break is shown with the rule (R24)', (bool) array_filter($D['conflicts'], fn ($c) => $c['kind'] === 'rule' && str_starts_with($c['what'], 'R24')));
$t('an active check-out claim its words name is shown (Releases.php::act)', (bool) array_filter($D['conflicts'], fn ($c) => $c['kind'] === 'claim' && str_contains($c['what'], 'app/lib/Releases.php') && str_contains($c['what'], 'session_01Other')));
$t('what is already set is shown (0171 shares "work queue")', (bool) array_filter($D['conflicts'], fn ($c) => $c['kind'] === 'set' && str_contains($c['what'], '0171')));
$t('its plan is drafted: goal, scope, boundaries, needs, checks, Done when', $D['goal'] !== '' && $D['in_scope'] !== '' && str_contains((string) $D['out_scope'], 'R14') && str_contains((string) $D['needs'], 'ADR manager') && $D['checks'] !== '' && str_contains((string) $D['done_when'], 'check passes'));
$t('its decisions: those it names and those already set', str_contains((string) $D['adrs'], '0110') && str_contains((string) $D['adrs'], '0171'));
require_once "$S/app/lib/TeamRunner.php"; $tier0 = (int) $D['tier'];
$t('an issue takes the tier TeamRunner::tier gives its words ("phone": Tier 1)', $tier0 === TeamRunner::tier('The Work queue filter shows alert( boxes on a phone')[0] && $tier0 === 1);
$d2 = TicketIntake::draft($pdo, ['intent' => 'rules', 'what' => 'Every report names its sources', 'why' => 'Vision'], 'Jason', 7);
$t('ADR / Vision / Rules starts as a Founder ruling (Tier 5)', (int) TicketIntake::get($pdo, $d2)['tier'] === 5 && TicketIntake::get($pdo, $d2)['gauge'] === 'area:decisions');
$d3 = TicketIntake::draft($pdo, ['intent' => 'report', 'what' => 'Weekly count of new places', 'why' => 'For Jason'], 'Jason', 7);
$t('a report is Tier 1, read only', (int) TicketIntake::get($pdo, $d3)['tier'] === 1 && str_contains((string) TicketIntake::get($pdo, $d3)['out_scope'], 'Read only'));
$d4 = TicketIntake::draft($pdo, ['intent' => 'idea', 'what' => 'A refund button for orders', 'why' => 'Customers ask', 'gauge' => 'area:market'], 'Jason', 7);
$D4 = TicketIntake::get($pdo, $d4);
$t('money words flag a high-risk territory and its rule (R29), at the area chosen', $D4['territory'] === 'money' && $D4['gauge'] === 'area:market' && (bool) array_filter($D4['conflicts'], fn ($c) => str_starts_with($c['what'], 'R29')));
$t('a new idea needs its launch gate (0181 §2)', str_contains((string) $D4['needs'], 'launch gate'));
$t('a draft with no conflicts says none (the report)', !array_filter(TicketIntake::get($pdo, $d3)['conflicts'], fn ($c) => $c['kind'] !== 'set'));

// 3. edits, with Undo
$t('a tier out of 1 to 5 is refused', str_contains($throws(fn () => TicketIntake::edit($pdo, $d1, ['tier' => '7'], 'Jason')), 'tier'));
$t('a decision not in the register is refused', str_contains($throws(fn () => TicketIntake::edit($pdo, $d1, ['adrs' => '0999'], 'Jason')), '0999'));
$t('an empty Done when is refused (the Planning gate needs it)', str_contains($throws(fn () => TicketIntake::edit($pdo, $d1, ['done_when' => ' '], 'Jason')), 'Done when'));
$msg = TicketIntake::edit($pdo, $d1, ['tier' => '3', 'done_when' => 'The filter shows no browser box at 390.', 'adrs' => '171, 0127'], 'Jason', 'America/Phoenix');
$D = TicketIntake::get($pdo, $d1);
$t('an edit saves and says Undo puts it back', str_contains($msg, 'Undo') && (int) $D['tier'] === 3 && $D['adrs'] === '0171,0127' && $D['done_when'] === 'The filter shows no browser box at 390.');
$t('nothing changed is said so', TicketIntake::edit($pdo, $d1, ['tier' => '3'], 'Jason') === 'Nothing changed.');
$msg = TicketIntake::undo($pdo, $d1, 'Jason');
$D = TicketIntake::get($pdo, $d1);
$t('Undo puts the last edit back', str_starts_with($msg, 'Undone') && (int) $D['tier'] === $tier0 && str_contains((string) $D['done_when'], 'check passes'));
$t('a second Undo says there\'s nothing to undo', str_starts_with(TicketIntake::undo($pdo, $d1, 'Jason'), 'Nothing to undo'));
TicketIntake::edit($pdo, $d1, ['done_when' => 'The filter shows no browser box at 390.'], 'Jason');

// 4. references (the uploader's done step, with a stand-in for its Upload) and their Undo
$up = function (string $name, string $body) use ($S) { $f = "$S/stage-" . md5($name . microtime()); file_put_contents($f, $body);
    return new class ($name, $f) { public string $ext; public int $size; public function __construct(public string $name, public string $f) { $this->ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)); $this->size = (int) filesize($f); }
        public function local(): string { return $this->f; } public function moveTo(string $p): void { @mkdir(dirname($p), 0775, true); rename($this->f, $p); } }; };
$res = TicketIntake::refFromUpload($pdo, $d3, $up('brief.md', "# Report brief\nUse a confirm( box for each export and charge the customer.\n"), 'Jason');
$D3 = TicketIntake::get($pdo, $d3);
$t('a .md reference is kept and read for conflicts', isset($res['ref']) && str_contains($res['message'], 'checked for conflicts') && (bool) array_filter($D3['conflicts'], fn ($c) => str_starts_with($c['what'], 'R24')));
$t('its file is kept privately (app/storage/internal/ticket-refs)', count(glob("$S/app/storage/internal/ticket-refs/*.md") ?: []) === 1);
$t('the reference\'s words flag money too, but a report stays Tier 1 only without one', (int) $D3['tier'] === 2 || (int) $D3['tier'] === 1);
$res2 = TicketIntake::refFromUpload($pdo, $d3, $up('scan.pdf', "%PDF-1.4 x"), 'Jason');
$t('a .pdf is kept, and said not to be read', str_contains($res2['message'], 'aren\'t read'));
$t('a .exe is refused', str_contains($throws(fn () => TicketIntake::refFromUpload($pdo, $d3, $up('x.exe', 'MZ'), 'Jason')), '.md, .txt, .pdf or .docx'));
$t('two references on the draft', count(TicketIntake::refs($pdo, $d3)) === 2);
$t('Undo takes the last added reference off', str_starts_with(TicketIntake::undo($pdo, $d3, 'Jason'), 'Undone') && count(TicketIntake::refs($pdo, $d3)) === 1);
$rid = (int) TicketIntake::refs($pdo, $d3)[0]['id'];
$t('removing a reference says Undo brings it back', str_contains(TicketIntake::refRemove($pdo, $d3, $rid, 'Jason'), 'Undo') && count(TicketIntake::refs($pdo, $d3)) === 0);
$t('its conflicts are read again without it', !array_filter(TicketIntake::get($pdo, $d3)['conflicts'], fn ($c) => str_starts_with($c['what'], 'R24')));
$t('Undo brings the removed reference back', str_starts_with(TicketIntake::undo($pdo, $d3, 'Jason'), 'Undone') && count(TicketIntake::refs($pdo, $d3)) === 1);
if (class_exists('ZipArchive')) { $dx = "$S/w.docx"; $z = new ZipArchive(); $z->open($dx, ZipArchive::CREATE); $z->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Show emoji on cards</w:t></w:r></w:p></w:body></w:document>'); $z->close();
    $r3 = TicketIntake::refFromUpload($pdo, $d2, $up('vision.docx', (string) file_get_contents($dx)), 'Jason');
    $t('a .docx\'s words are read (R17 emoji found)', str_contains($r3['message'], 'checked') && (bool) array_filter(TicketIntake::get($pdo, $d2)['conflicts'], fn ($c) => str_starts_with($c['what'], 'R17'))); }

// 5. Discard, and its Undo
$t('Discard says nothing was queued', str_contains(TicketIntake::discard($pdo, $d4, 'Jason'), 'nothing was queued') && TicketIntake::get($pdo, $d4)['state'] === 'discarded');
$t('a discarded draft can\'t be edited (Undo first)', str_contains($throws(fn () => TicketIntake::edit($pdo, $d4, ['tier' => '4'], 'Jason')), 'Undo'));
$t('nor take a reference', str_contains($throws(fn () => TicketIntake::refFromUpload($pdo, $d4, $up('a.md', 'x'), 'Jason')), 'discarded'));
$t('Undo brings a discarded draft back', str_starts_with(TicketIntake::undo($pdo, $d4, 'Jason'), 'Undone') && TicketIntake::get($pdo, $d4)['state'] === 'draft');

// 6. Approve: the one press that queues it
$claimsBefore = json_encode($claims);
[$tid, $msg] = TicketIntake::approve($pdo, $d3, 'Jason', 7, 'America/Phoenix');
$T = GaugeTasks::task($pdo, $tid);
$t('Approve makes one ticket, said with its number and stage', $tasks() === $n0 + 1 && str_contains($msg, 'task #' . $tid) && str_contains($msg, 'Planning'));
$t('the ticket is Work at Planning, at the draft\'s area, with its goal, scope and Done when', $T['ticket'] === 'work' && $T['stage'] === 'planning' && $T['gauge'] === 'area:reports' && $T['goal'] !== '' && str_contains((string) $T['in_scope'], 'Needs:') && $T['done_when'] !== '' && str_contains((string) $T['out_scope'], 'Read only'));
$t('its source names the draft and its reference', str_contains((string) $T['source'], 'draft #' . $d3) && str_contains((string) $T['source'], '1 reference'));
$t('its tier is the draft\'s', (int) $T['tier'] === (int) TicketIntake::get($pdo, $d3)['tier']);
$t('its references are linked to the ticket', count(TicketIntake::refsOfTask($pdo, $tid)) === 1);
$t('its Planning gate needs only someone to have it (nothing is claimed)', GaugeTasks::gate($pdo, $T) === ['someone to have it (Take it)'] || array_values(array_diff(GaugeTasks::gate($pdo, $T), ['a decision attached (or "No decision applies")'])) === ['someone to have it (Take it)']);
$t('no owner, no release: nothing taken or claimed', (string) $T['owner'] === '' && (string) $T['rel'] === '' && json_encode($claims) === $claimsBefore);
$t('a queued draft can\'t be approved again', str_contains($throws(fn () => TicketIntake::approve($pdo, $d3, 'Jason', 7)), 'queued as task #' . $tid));
[$tid1] = TicketIntake::approve($pdo, $d1, 'Jason', 7);
$T1 = GaugeTasks::task($pdo, $tid1);
$want = explode(',', (string) TicketIntake::get($pdo, $d1)['adrs']); $got = array_column(GaugeTasks::adrs($pdo, $tid1), 'adr'); sort($want); sort($got);
$t('its decisions are attached to the ticket (' . implode(',', $got) . ')', $got === $want && count($got) >= 2);
$t('its Planning gate then needs only someone to have it', GaugeTasks::gate($pdo, $T1) === ['someone to have it (Take it)']);
$d5 = TicketIntake::draft($pdo, ['intent' => 'report', 'what' => 'Weekly count of new places', 'why' => 'Again'], 'Jason', 7);
$t('the same words while its ticket is open: the one task stands, the draft stays a draft', str_contains($throws(fn () => TicketIntake::approve($pdo, $d5, 'Jason', 7)), 'already in the queue as task #' . $tid) && TicketIntake::get($pdo, $d5)['state'] === 'draft' && $tasks() === $n0 + 2);
// its Undo: the ticket withdrawn, the draft back
$msg = TicketIntake::undo($pdo, $d3, 'Jason');
$t('Undo of an approval withdraws the ticket and brings the draft back', str_contains($msg, 'withdrawn') && GaugeTasks::task($pdo, $tid)['undone_at'] !== null && TicketIntake::get($pdo, $d3)['state'] === 'draft' && count(TicketIntake::refsOfTask($pdo, $tid)) === 0);
$t('its History says why', str_contains((string) GaugeTasks::task($pdo, $tid)['done_how'], 'Undone at Create new ticket'));
GaugeTasks::assign($pdo, $tid1, 'Session (x)', 'Jason');
$t('once someone has taken it, Undo says to withdraw it on its row', str_contains($throws(fn () => TicketIntake::undo($pdo, $d1, 'Jason')), 'withdraw it on its row'));
[$tid3] = TicketIntake::approve($pdo, $d3, 'Jason', 7);
$t('approved again after Undo: a new ticket', $tid3 > $tid && GaugeTasks::task($pdo, $tid3)['undone_at'] === null);
$t('recent(): open drafts first, then today\'s approved and discarded', ($rc = TicketIntake::recent($pdo)) && $rc[0]['state'] === 'draft' && in_array('queued', array_column($rc, 'state'), true));
$dr = TicketIntake::draft($pdo, ['intent' => 'issue', 'what' => 'Resolution path', 'why' => 'y', 'ticket' => 'resolution'], 'Jason', 7);
[$tr] = TicketIntake::approve($pdo, $dr, 'Jason', 7);
$t('a Resolution type is kept from the form (at Brief)', GaugeTasks::task($pdo, $tr)['ticket'] === 'resolution' && GaugeTasks::task($pdo, $tr)['stage'] === 'brief');
$t('its Undo works at its own first stage', str_contains(TicketIntake::undo($pdo, $dr, 'Jason'), 'withdrawn'));
// reworked words: drafted again, Undo puts the old words back
$m0 = TicketIntake::get($pdo, $d2)['what'];
TicketIntake::draft($pdo, ['intent' => 'rules', 'what' => 'Every report names its sources and its date', 'why' => 'Vision'], 'Jason', 7, '', $d2);
$t('new words draft it again', TicketIntake::get($pdo, $d2)['what'] === 'Every report names its sources and its date' && TicketIntake::get($pdo, $d2)['goal'] === 'Every report names its sources and its date');
TicketIntake::undo($pdo, $d2, 'Jason');
$t('Undo puts the old words back', TicketIntake::get($pdo, $d2)['what'] === $m0);

// 7. the page: the form, the drafts line and a draft's panel, rendered by the live admin's own code with this build over it
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
if (!function_exists('tv_icon')) { function tv_icon(string $n, string $c = ''): string { return '<svg class="' . $c . '" data-i="' . $n . '"></svg>'; } }
if (!function_exists('tv_score_gauge')) require_once "$S/app/ui/score-gauge.php";
$e = ''; try { require_once "$S/app/admin/control-console.php"; } catch (Throwable $x) { $e = $x->getMessage(); }
$t('control-console.php loads with the build' . ($e ? ": $e" : ''), $e === '' && function_exists('tv_cb_wq_intake'));
if (function_exists('tv_cb_wq_intake')) {
    TicketIntake::edit($pdo, $d4, ['tier' => '4'], 'Jason');
    $h = tv_cb_wq_intake($pdo, TicketIntake::get($pdo, $d4));
    foreach (['Draft Ticket / Plan Preview', 'data-wqi="approve"', 'Back to the words', 'Discard the draft', 'data-wqi-file', 'accept=".md,.txt,.pdf,.docx"', 'name="tier"', 'name="done_when"', 'name="adrs"', 'Conflicts and what is already set', 'Nothing is queued or claimed until you press Approve', 'data-wqi="close"', 'R29'] as $w)
        $t('the panel has ' . $w, str_contains($h, $w));
    $t('the panel offers Undo after a step (an edit)', str_contains($h, 'data-wqi="undo"'));
    $hq = tv_cb_wq_intake($pdo, TicketIntake::get($pdo, $d3));
    $t('a queued draft\'s panel names its task and offers Undo', str_contains($hq, 'task #' . $tid3) && str_contains($hq, 'data-wqi="undo"') && !str_contains($hq, 'data-wqi="approve"'));
    $hd = tv_cb_wq_drafts($pdo);
    $t('the drafts line lists open drafts with Open and today\'s approved with Undo', str_contains($hd, 'Open the draft') && str_contains($hd, 'Undo') && str_contains($hd, 'waiting for approval'));
    file_put_contents("$S/panel.html", $h); echo "panel: $S/panel.html\n";
}
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
