<?php
// tools/design-gate-tests/gate.php: design before build, with the specialists (queue move 25, part a; DesignGate) on a real
// MariaDB, with the live app (lib, admin, ui, data, scripts) and this build's files over it, GitHub faked (DocsRepo::$fake).
//   php gate.php <live sync-app> <the unpacked design-gate.zip (make-zip.sh), or its build folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; database dg_test)
// A page-changing ticket can't leave Planning (a person's move or the dispatch) until the UI/UX designer's mockup at 1280 and
// 390, every named specialist's pass and the Project Manager's approval are recorded, in that order; a newer mockup asks them
// again; "changes" holds it with the specialist's words; the PM names and takes off specialists, says it changes no page; a
// ticket with no page change is never held; a session's "design" move records through fromGit, a bad one refused with why;
// the migration runs twice, add-only; the table is in staging's register. #2376 (queue move 20814): no mockup before Planning's
// ADR check (missing() names it, the mockup is refused with that reason, one made before it doesn't count, as #2372's), and the
// ADR manager reviews each behaviour the mockup shows: one no decision sets is "Suggest a change to <decision>", a "changes".
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php gate.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/DesignGate.php")) { fwrite(STDERR, "usage: php gate.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/dg-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS dg_test'); $root->exec('CREATE DATABASE dg_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=dg_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, string $why = '') use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w" . (!$p && $why !== '' ? "\n     $why" : '') . "\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
DocsRepo::$fake = function ($m, $url, $json) { if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, '{"claims":[]}']; return [404, '{"message":"Not Found"}']; };
$pdo = Database::connection();
require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/QueueDispatch.php"; require_once "$S/app/lib/DesignGate.php";
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);   // the gate reads ticket records from the first call
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }

// 1. the migration: twice, no error, add-only; staging's register names the table (once it has run, the mirror keeps no copy)
$mig = is_file("$build/app/migrations/2026-12-03_design_gate.sql") ? "$build/app/migrations/2026-12-03_design_gate.sql" : "$app/migrations/2026-12-03_design_gate.sql";
if (!is_file($mig)) DesignGate::ensure($pdo);   // its table as the class makes it (the migration's own CREATE, add-only)
$sql = is_file($mig) ? (string) file_get_contents($mig) : '';
foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("the migration runs (run $run)", $e === ''); }
$t('the migration changes no rows', !preg_match('/\b(UPDATE|DELETE|DROP|TRUNCATE|MODIFY|ALTER)\b/i', preg_replace('/^--.*$/m', '', $sql)));
$reg = (string) file_get_contents(is_file("$build/app/lib/staging-tables.php") ? "$build/app/lib/staging-tables.php" : "$app/lib/staging-tables.php");
$t('staging\'s register names control_design_reviews as records, linked to its ticket', str_contains($reg, "'control_design_reviews'") && str_contains($reg, "'control_design_reviews.task_id' => 'control_gauge_tasks'"));

$PM = QueueDispatch::pm($pdo);
// Planning's ADR check (#2376): the site's own record, as AdrCheck::record writes it from the ticket's plan
$adr = fn (int $id) => QueueDispatch::record($pdo, $id, 'system · ADR check', 'decision', 'ADR check (the site\'s code index): already set: 0180 (the roster), decisions/0180.md.', 'ADR manager');
$mk = function (string $what, string $why, string $done = 'design-gate-test passes', bool $check = true) use ($pdo, $adr) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, $why, 'test', 'Jason', 7);
    GaugeTasks::edit($pdo, $id, ['goal' => $what, 'done_when' => $done], 'Jason'); GaugeTasks::noDecision($pdo, $id, 'Jason');
    $pdo->prepare('UPDATE control_gauge_tasks SET tier = 2 WHERE id = ?')->execute([$id]);
    if ($check) $adr($id);
    return $id;
};
// a pass: the ADR manager's names the decision behind each behaviour (#2376)
$pass = fn (int $id, string $slug) => DesignGate::record($pdo, $id, 'review', $slug, 'S (' . $slug . ')', 'pass', $slug === DesignGate::ADR ? "The renewal date line: 0058 §11\nThe Check out button: R23" : '');
// 2. no page change: never held by the design gate
$n = $mk('Speed up the nightly crawl merge', 'the crawl job runs long');
$d = QueueDispatch::dispatch($pdo, $n, 'Jason');
$t('a ticket that changes no page: no design review, Ready to Run as before', $d['state'] === 'ready' && GaugeTasks::task($pdo, $n)['stage'] === 'building');

// 3. a page change: held at Planning until the review is done, with its next step in words
$p = $mk('The plans page says when a plan renews', 'members ask when they pay next', 'On /plans.php a member sees the renewal date at 1280 and 390');
$d = QueueDispatch::dispatch($pdo, $p, 'Jason'); $T = GaugeTasks::task($pdo, $p);
$asked = fn ($id) => (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $id AND kind = 'asked'")->fetchColumn();
$lastAsk = fn ($id) => (string) $pdo->query("SELECT note FROM control_design_reviews WHERE task_id = $id AND kind = 'asked' ORDER BY id DESC LIMIT 1")->fetchColumn();
$n0 = $asked($p);   // #2376: the ADR manager may have been asked before its check landed; then the designer, once
$t('R38: held for design, its roles are asked at once, once', $n0 >= 1 && str_contains($lastAsk($p), 'UI/UX designer') && (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p AND kind = 'asked' AND note LIKE '%UI/UX designer%'")->fetchColumn() === 1 && (GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $p)) || true) && $asked($p) === $n0);
$t('R38: the designer is asked first', array_column(DesignGate::due($pdo, GaugeTasks::task($pdo, $p)), 'role') === ['ux-prototyper']);
$t('a page change: held at Planning, the hold names the mockup first', $d['state'] === 'held' && $T['stage'] === 'planning' && str_contains($T['hold'], 'a mockup at 1280 and 390 from the UI/UX designer (27)'));
$t('… and the PM\'s approval', str_contains($T['hold'], 'design approval from the Project Manager (8)'));
$t('a person\'s move is held the same way (GaugeTasks::gate)', str_contains($throws(fn () => GaugeTasks::move($pdo, $p, 'building', 'Jason')), 'mockup at 1280 and 390'));
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $p));
$t('the PM\'s rule names the UI/UX reviewer, the Simplicity Guardian, the Editor and the member and guest advocates', isset($s['named']['ui-ux-reviewer'], $s['named']['cognitive-load'], $s['named']['content-editor'], $s['named']['advocate-member'], $s['named']['advocate-guest']) && !isset($s['named']['advocate-staff-views']));
$t('a review before any mockup is refused', str_contains($throws(fn () => DesignGate::record($pdo, $p, 'review', 'cognitive-load', 'S1', 'pass')), 'no mockup'));
$t('a mockup without both sizes is refused', str_contains($throws(fn () => DesignGate::record($pdo, $p, 'mockup', '', 'Designer', '', '', 'design/plans-1280.png')), '1280 and at 390'));
DesignGate::record($pdo, $p, 'mockup', '', 'Designer (s-d)', '', 'from Done when', 'design/plans-renew-1280.png design/plans-renew-390.png');
$t('an approval before the specialists pass is refused, naming who\'s missing', str_contains($e = $throws(fn () => DesignGate::record($pdo, $p, 'approve', '', 'PM')), 'Not yet') && str_contains($e, 'Simplicity Guardian'));
$t('a review by a role not named on the ticket is refused', str_contains($throws(fn () => DesignGate::record($pdo, $p, 'review', 'privacy-guards', 'S', 'pass')), 'isn\'t named'));
$t('"changes" needs its words', str_contains($throws(fn () => DesignGate::record($pdo, $p, 'review', 'content-editor', 'S', 'changes')), 'Say which changes'));
DesignGate::record($pdo, $p, 'review', 'content-editor', 'Editor (s-e)', 'changes', 'the date reads "renewal anniversary": say "Renews on Jan 1"');
$h = GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $p));
$t('changes asked: held with the Editor\'s own words', (bool) array_filter($h, fn ($x) => str_contains($x, 'changes the Editor (26) asked for') && str_contains($x, 'Renews on Jan 1')));
DesignGate::record($pdo, $p, 'mockup', '', 'Designer (s-d)', '', 'v2: the Editor\'s words', 'design/plans-renew-v2-1280.png design/plans-renew-v2-390.png');
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $p));
$t('a new mockup asks every specialist again', $s['reviews'] === [] && count(array_filter($s['missing'], fn ($x) => str_starts_with($x, 'a design review from'))) === count($s['named']));
$due = DesignGate::due($pdo, GaugeTasks::task($pdo, $p));
$t('… a step that changes who\'s due asks again', $asked($p) >= 2);
$t('R38: each named specialist is asked now, with how to record it', count($due) === count($s['named']) && str_contains($due[0]['ask'], 'queue.py design ' . $p . ' review --role'));
$rep = array_values(array_filter(GaugeTasks::report($pdo)['requests'], fn ($x) => $x['id'] === $p))[0] ?? [];
$t('… and build-requests.json carries them (design_due) for the session manager', count($rep['design_due'] ?? []) === count($s['named']));
$roles = array_keys($s['named']); $last = array_pop($roles);
foreach ($roles as $slug) $pass($p, $slug);
$T = GaugeTasks::task($pdo, $p);
$t('one role still to pass: it waits, nothing approved', $T['stage'] === 'planning' && (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p AND kind = 'approve'")->fetchColumn() === 0);
DesignGate::record($pdo, $p, 'review', $last, 'S (' . $last . ')', 'changes', 'the button reads Submit: say what it does');
$t('… that role asks for changes: still held, never approved', GaugeTasks::task($pdo, $p)['stage'] === 'planning' && (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p AND kind = 'approve'")->fetchColumn() === 0);
DesignGate::record($pdo, $p, 'mockup', '', 'Designer (s-d)', '', 'v3: the button says what it does', 'design/plans-renew-v3-1280.png design/plans-renew-v3-390.png');
foreach ($roles as $slug) $pass($p, $slug);
$T = GaugeTasks::task($pdo, $p);
$lastMsg = $pass($p, $last);
$T = GaugeTasks::task($pdo, $p);
$t('the last pass: the PM\'s approval is the site\'s own, at once, and it dispatches (no approve move needed)', $T['stage'] === 'building' && QueueDispatch::ready($T) && str_contains($lastMsg, 'Approved by the PM (system): every role passed') && str_contains($lastMsg, 'ready to run'), $lastMsg);
$t('… recorded on the ticket as the PM\'s, by the system', (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p AND kind = 'approve' AND who = 'system · Project Manager' AND note = 'Approved by the PM (system): every role passed'")->fetchColumn() === 1);
$t('… its History names each step', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #$p design:%'")->fetchColumn() >= 6);

// 4. the PM names and takes off; an admin page; "notpage" with its reason
$a = $mk('Work queue rows show the session working each', 'the PM sees who works it', 'On /admin/config/control#cb-wq each row names its session');
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $a));
$t('an admin page: the Staff Views advocate is named, not the guest', isset($s['named']['advocate-staff-views']) && !isset($s['named']['advocate-guest']));
DesignGate::record($pdo, $a, 'name', 'privacy-guards', 'PM', '', 'the session id is shown');
DesignGate::record($pdo, $a, 'unname', 'content-editor', 'PM', '', 'no words change, a column only');
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $a));
DesignGate::record($pdo, $a, 'name', 'release-qa-lead', 'PM', '', 'its failure states');
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $a));
$t('the PM can name the Release & QA Engineering Lead', isset($s['named']['release-qa-lead']));
$t('the PM adds the Privacy Guards and takes the Editor off, with its reason', isset($s['named']['privacy-guards']) && !isset($s['named']['content-editor']));
$t('taking one off needs a reason', str_contains($throws(fn () => DesignGate::record($pdo, $a, 'unname', 'cognitive-load', 'PM')), 'Say why'));
$w = $mk('Rename the cards on the crawler page', 'clearer', 'design-gate-test passes');
DesignGate::record($pdo, $w, 'notpage', '', 'PM', '', 'a data label only; no layout or words a person reads change');
$T = GaugeTasks::task($pdo, $w);
$t('"changes no page" lifts the gate and dispatches it', $T['stage'] === 'building' && DesignGate::missing($pdo, $T) === [], 'stage ' . $T['stage'] . '; hold: ' . $T['hold'] . '; gate: ' . implode(' | ', GaugeTasks::gate($pdo, $T)));

// 5. a session's "design" move through fromGit; a bad one refused with why
$b = $mk('The login page shows Show/Hide on the password box', 'R30', 'On /login.php the box has Show/Hide at 390');
$moves = ['moves' => [
    ['n' => 1, 'session' => 'Designer (session_x)', 'id' => $b, 'design' => ['kind' => 'mockup', 'ref' => 'design/login-1280.png design/login-390.png', 'note' => 'from Done when']],
    ['n' => 2, 'session' => 'Simplicity (session_y)', 'id' => $b, 'design' => ['kind' => 'review', 'role' => 'cognitive-load', 'verdict' => 'pass']],
    ['n' => 3, 'session' => 'Somebody (session_z)', 'id' => $b, 'design' => ['kind' => 'review', 'role' => 'cognitive-load', 'verdict' => 'maybe']],
]];
$lines = GaugeTasks::fromGit($pdo, json_encode($moves));
$t('a session\'s mockup and review moves are recorded', str_contains($lines[0] ?? '', 'mockup') && str_contains($lines[1] ?? '', 'passed'));
$t('a bad one is refused with why', str_contains($lines[2] ?? '', 'refused') && str_contains($lines[2] ?? '', '"pass" or "changes"'));
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $b));
$t('… and the state reads them', $s['mockup'] && ($s['reviews']['cognitive-load']['verdict'] ?? '') === 'pass');
$L = DesignGate::lines($pdo, GaugeTasks::task($pdo, $b));
$t('the page\'s lines: the designer done, each specialist, the PM; the next step in words', $L['steps'][0][1] === 'ok' && end($L['steps'])[1] === 'wait' && str_starts_with($L['next'], 'Before Building: '));

// 6. a ticket already at Building isn't touched; an Audit ticket isn't
$x = $mk('A new map card on the home page', 'more to see', 'the card shows at 390');
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'building' WHERE id = ?")->execute([$x]);
$t('a ticket already past Planning: no design hold', DesignGate::missing($pdo, GaugeTasks::task($pdo, $x)) === []);

// 7. #2376: Planning's ADR check before Design; the ADR manager in the review (the site's own check is off here, to read the hold; on in 8)
DesignGate::$autoCheck = false; DesignGate::$since = gmdate('Y-m-d H:i:s', time() - 7200);
$q = $mk('The cart groups items by who pays', 'one account per checkout', 'On /cart.php a member sees one wallet at 1280 and 390', false);
$T = GaugeTasks::task($pdo, $q); $miss = DesignGate::missing($pdo, $T);
$t('no ADR check on the ticket: missing() names "the ADR manager\'s check (Planning)" first', ($miss[0] ?? '') === "the ADR manager's check (Planning)", implode(' | ', $miss));
$t('… the ADR manager is the one asked, not the designer', array_column(DesignGate::due($pdo, $T), 'role') === ['adr-manager']);
$e = $throws(fn () => DesignGate::record($pdo, $q, 'mockup', '', 'Designer (s-d)', '', '', 'design/cart-1280.png design/cart-390.png'));
$t('… a mockup before it is refused, with that reason', str_contains($e, "the ADR manager's check (Planning)") && str_contains($e, 'no ADR check is recorded'), $e);
$t('… a person\'s move and the dispatch are held by it', str_contains($throws(fn () => GaugeTasks::move($pdo, $q, 'building', 'Jason')), "the ADR manager's check (Planning)") && QueueDispatch::dispatch($pdo, $q, 'Jason')['state'] === 'held');
$t('… nothing was recorded', (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $q AND kind = 'mockup'")->fetchColumn() === 0);
// the site's check asks the ADR manager: still no mockup until it's answered
QueueDispatch::record($pdo, $q, 'system · ADR check', 'decision', 'ADR check (the site\'s code index): for the ADR manager: two decisions cover it.', 'ADR manager');
QueueDispatch::record($pdo, $q, 'system · ADR check', 'question', 'For the ADR manager: 0154 and 0166 both cover it. Answer with "already set: <source>" or "open: <what>".', 'ADR manager');
$T = GaugeTasks::task($pdo, $q);
$t('an ADR question still open: the gate still names the check', in_array("the ADR manager's check (Planning)", DesignGate::missing($pdo, $T), true));
$t('… the ADR manager is asked to answer it', str_contains(DesignGate::due($pdo, $T)[0]['ask'] ?? '', ' answer --as "ADR manager'));
$t('… and the mockup is refused, naming the open question', str_contains($throws(fn () => DesignGate::record($pdo, $q, 'mockup', '', 'D', '', '', 'design/cart-1280.png design/cart-390.png')), 'question on the ticket is open'));
sleep(1);
QueueDispatch::record($pdo, $q, 'ADR manager (session_adr1)', 'answer', 'already set: 0154 note 2026-12-24 (one account per checkout), decisions/0154.md.');
$T = GaugeTasks::task($pdo, $q);
$t('answered: the check is recorded, the gate no longer names it', DesignGate::adrCheck($pdo, $q)['done'] && !in_array("the ADR manager's check (Planning)", DesignGate::missing($pdo, $T), true));
$t('… the designer is asked next', array_column(DesignGate::due($pdo, $T), 'role') === ['ux-prototyper']);
$t('a session\'s own ADR record (role ADR manager) counts as the check', (function () use ($mk, $pdo) { $z = $mk('The help page lists the hours', 'asked', 'On /help.php the hours show', false);
    QueueDispatch::record($pdo, $z, 'ADR manager (session_adr2)', 'decision', 'ADR check: already set: 0058 §20, decisions/0058.md.'); $GLOBALS['z2376'] = $z; return DesignGate::adrCheck($pdo, $z)['done']; })());
$t('R38: that decision asks the designer at once (QueueDispatch::record, no report pass)', str_contains($lastAsk($GLOBALS['z2376']), 'UI/UX designer'), $lastAsk($GLOBALS['z2376']));
$t('… another role\'s decision record doesn\'t', (function () use ($mk, $pdo) { $z = $mk('The help page lists the days', 'asked', 'On /help.php the days show', false);
    QueueDispatch::record($pdo, $z, 'Builder (session_b)', 'decision', 'Tier II: built as asked.'); return !DesignGate::adrCheck($pdo, $z)['done']; })());
DesignGate::record($pdo, $q, 'mockup', '', 'Designer (s-d)', '', 'one wallet', 'design/cart-1280.png design/cart-390.png');
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $q));
$t('after the check, the mockup is taken; the ADR manager is named on the review', $s['mockup'] && isset($s['named']['adr-manager']));
// the ADR manager's review: each behaviour, its decision
$e = $throws(fn () => DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'pass'));
$t('the ADR manager\'s review names each behaviour and its decision (an empty one is refused)', str_contains($e, 'each behaviour'), $e);
$e = $throws(fn () => DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'pass', "One wallet per order: 0154 note 2026-12-24\nTwo wallets in one checkout: looks fine"));
$t('… a behaviour that names no decision is refused, quoting it', str_contains($e, 'names neither') && str_contains($e, 'Two wallets'), $e);
$e = $throws(fn () => DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'changes', 'One wallet per order: 0154 §6'));
$t('… "changes" with every behaviour set is refused (it is a pass)', str_contains($e, 'that is a pass'), $e);
$e = $throws(fn () => DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'changes', 'Two wallets: Suggest a change to the cart rules'));
$t('… "Suggest a change to" names its decision', str_contains($e, 'Name the decision to change'), $e);
$msg = DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'pass', "One card per order: 0154 note 2026-12-24\nPaying for a business from your own wallet: Suggest a change to 0166 §6a: a member's wallet pays a business's items");
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $q));
$t('a behaviour no decision sets makes the review "changes", even sent as a pass', ($s['reviews']['adr-manager']['verdict'] ?? '') === 'changes' && str_contains($msg, 'changes asked'), $msg);
$t('… the gate holds it for a new mockup once its tier rules, with the suggestion', (bool) array_filter($s['missing'], fn ($x) => str_contains($x, 'once each is ruled') && str_contains($x, 'Suggest a change to 0166')));
$dq = DesignGate::due($pdo, GaugeTasks::task($pdo, $q));
$t('… the Project Manager is asked to route it (R20) and record the ruling, with the command', (bool) array_filter($dq, fn ($x) => $x['role'] === 'project-manager' && str_contains($x['ask'], 'queue.py record ' . $q . ' decision')));
$t('… the designer is asked to redraw to the ruling, with the command (a way forward, R26)', (bool) array_filter($dq, fn ($x) => $x['role'] === 'ux-prototyper' && str_contains($x['ask'], 'queue.py design ' . $q . ' mockup')));
$t('… TaskCall reads it as the designer\'s mockup call', !is_file("$S/app/lib/TaskCall.php") || (function () use ($pdo, $q, $S) { require_once "$S/app/lib/TaskCall.php"; return TaskCall::gateKindOf(DesignGate::missing($pdo, GaugeTasks::task($pdo, $q)), []) === 'mockup'; })());
QueueDispatch::record($pdo, $q, 'Project Manager (session_pm)', 'decision', 'Ruling on the Suggest a change to 0166 §6a: one account per checkout (move 20811); a member\'s wallet never pays a business\'s items.');
DesignGate::record($pdo, $q, 'mockup', '', 'Designer (s-d)', '', 'r2 to the ruling', 'design/cart-r2-1280.png design/cart-r2-390.png');
DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'pass', "One card per order: 0154 note 2026-12-24\nOne account per checkout: move 20811");
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $q));
$t('recovery: the redraw to the ruling and the ADR manager\'s pass clear its line', ($s['reviews']['adr-manager']['verdict'] ?? '') === 'pass' && !array_filter($s['missing'], fn ($x) => str_contains($x, 'ADR manager')));
$e = $throws(fn () => DesignGate::record($pdo, $q, 'review', 'adr-manager', 'ADR (s-a)', 'pass', "Two wallets in one checkout: breaks 0166 §6a\nSticky bar: 0058 §11"));
$s = DesignGate::state($pdo, GaugeTasks::task($pdo, $q));
$t('a behaviour drawn against a decision ("breaks 0166 §6a") is a "changes" for the designer', $e === '' && ($s['reviews']['adr-manager']['verdict'] ?? '') === 'changes' && !array_filter(DesignGate::due($pdo, GaugeTasks::task($pdo, $q)), fn ($x) => $x['role'] === 'project-manager'), $e);
$t('the ADR manager can\'t be taken off a page change', str_contains($throws(fn () => DesignGate::record($pdo, $q, 'unname', 'adr-manager', 'PM', '', 'not needed')), 'can\'t be taken off'));
$t('pure: adrReview reads "; " lists and rules (R23)', DesignGate::adrReview('pass', 'Delete with Undo: R23; Sticky bar at 390: 0058 §11') === ['pass', '']);
$t('pure: R20\'s other sources count as set (faq.md#…, the Terms page, OutsideServices.php, a queue ruling)', DesignGate::adrReview('pass', "Help link: faq.md#go-codes\nAge line: the Terms page\nMap tiles: OutsideServices.php\nOne card per order: move 20811") === ['pass', '']);
$t('an ADR question isn\'t answered by another role\'s answer (any answer marks every question answered)', (function () use ($mk, $pdo) { $z = $mk('The help page lists the weeks', 'asked', 'On /help.php the weeks show', false);
    QueueDispatch::record($pdo, $z, 'system · ADR check', 'decision', 'ADR check (the site\'s code index): for the ADR manager: Tier 4.', 'ADR manager');
    QueueDispatch::record($pdo, $z, 'system · ADR check', 'question', 'For the ADR manager: Tier 4.', 'ADR manager');
    QueueDispatch::record($pdo, $z, 'Builder (session_b)', 'answer', 'the help request is settled');
    return DesignGate::adrCheck($pdo, $z)['waiting'] !== '' && !DesignGate::adrCheck($pdo, $z)['done']; })());
$t('pure: one suggestion among set behaviours is a "changes"', DesignGate::adrReview('pass', "Sticky bar: 0058 §11\nSave for later: Suggest a change to 0154: keep items for later")[0] === 'changes');
// #2372's case: a mockup recorded before the ADR check doesn't count once the check lands
$c = $mk('The cart shows one checkout per account', 'move 20810', 'On /cart.php the cart shows one wallet', false);
$pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, ref, who) VALUES (?, UTC_TIMESTAMP() - INTERVAL 1 HOUR, 'mockup', 'ux-prototyper', 'design/2372-cart/cart-1280.png design/2372-cart/cart-390.png', 'Designer')")->execute([$c]);
$pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, verdict, who) VALUES (?, UTC_TIMESTAMP() - INTERVAL 50 MINUTE, 'review', 'cognitive-load', 'pass', 'S')")->execute([$c]);
DesignGate::forget($c);   // the rows above were written past the class (as the old history was)
$T = GaugeTasks::task($pdo, $c); $miss = DesignGate::missing($pdo, $T);
$t('#2372: its mockup came before any ADR check: held for the check, the mockup not counted', ($miss[0] ?? '') === "the ADR manager's check (Planning)" && DesignGate::state($pdo, $T)['mockup'] === null, implode(' | ', $miss));
$adr($c); $s = DesignGate::state($pdo, GaugeTasks::task($pdo, $c));
$t('… once the check lands, a new mockup is asked for, made after it (the old one and its passes don\'t count)', $s['mockup'] === null && $s['reviews'] === [] && (bool) array_filter($s['missing'], fn ($x) => str_contains($x, 'made after the ADR manager\'s check')), implode(' | ', $s['missing']));
$L = DesignGate::lines($pdo, GaugeTasks::task($pdo, $c));
$t('the page\'s lines start with the ADR manager\'s check', str_starts_with($L['steps'][0][0], 'ADR manager · Planning check: recorded') && (bool) array_filter($L['steps'], fn ($x) => str_starts_with($x[0], 'ADR manager · mockup review (Design): ')) && $L['steps'][0][1] === 'ok');
// in flight: a mockup recorded before this release keeps counting once the check lands; the ADR manager is asked to review it
$f = $mk('The shop page shows one checkout', 'in flight', 'On /shop.php one checkout shows', false);
$pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, ref, who) VALUES (?, UTC_TIMESTAMP() - INTERVAL 3 HOUR, 'mockup', 'ux-prototyper', 'design/shop-1280.png design/shop-390.png', 'Designer')")->execute([$f]);
$pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, verdict, who) VALUES (?, UTC_TIMESTAMP() - INTERVAL 170 MINUTE, 'review', 'cognitive-load', 'pass', 'S')")->execute([$f]);
DesignGate::forget($f); $T = GaugeTasks::task($pdo, $f);
$t('in flight, no check yet: held for it', (DesignGate::missing($pdo, $T)[0] ?? '') === "the ADR manager's check (Planning)");
$adr($f); $s = DesignGate::state($pdo, GaugeTasks::task($pdo, $f));
$t('… once it lands, the mockup from before the release and its pass still count; the ADR manager reviews it', $s['mockup'] !== null && isset($s['reviews']['cognitive-load']) && in_array('a design review from the ADR manager', $s['missing'], true), implode(' | ', $s['missing']));

// 8. R0: the site runs its own ADR check on a page ticket that has none, and the designer is asked next
DesignGate::$autoCheck = true;
$g = $mk('The about page shows the team', 'asked', 'On /about.php the team shows', false);
GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $g)); $a = DesignGate::adrCheck($pdo, $g);
$t('a page ticket with no ADR record gets the site\'s check by itself (AdrCheck::run, recorded)', $a['any'] && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $g AND session = 'system · ADR check' AND kind = 'decision'")->fetchColumn() === 1);
$t('… done or handed to the ADR manager, never silent', $a['done'] ? str_contains($lastAsk($g), 'UI/UX designer') : array_column(DesignGate::due($pdo, GaugeTasks::task($pdo, $g)), 'role') === ['adr-manager']);
GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $g));
$t('… once: a second gate call records no second check', (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $g AND session = 'system · ADR check' AND kind = 'decision'")->fetchColumn() === 1);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
