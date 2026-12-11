<?php
// Piece 3, P3-3 (with Jason's Tier 2 ruling and the add-only migration ruling, 2026-11-25): rule 1 and rule 2 kept by the site (Releases::rule2, the switch rule2_autopublish; decisions/0179) on a real
// MySQL or MariaDB. Off: nothing waits. On: a release in today's approved batch goes; a proved low-risk kind the advocates
// passed goes alone, noted "Published alone (low-risk: …)"; not proved, or not passed by the advocates, waits for the batch
// (review), saying why; only the Founder turns the switch on; the Work queue's strip lists what went alone with Undo.
// Run: php rule2.php <root>/app   (it resets lv_main)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php rule2.php <root>/app\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$run = function (string $f) use ($pdo) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$H = dirname(__DIR__, 2) . '/handoffs/';
$run(dirname(__DIR__) . '/team-tests/before-schema.sql');
foreach ([$H . 'task-scope/build/app/migrations/2026-11-24_task_scope.sql', $H . 'task-adrs/build/app/migrations/2026-11-24_task_adrs.sql', $H . 'piece2-build/team-tickets/build/app/migrations/2026-11-25_tickets.sql'] as $f) $run($f);
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, email VARCHAR(190) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'active')");
require_once $app . '/lib/Staging.php'; require_once $app . '/lib/Switches.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/BeforeAfter.php'; require_once $app . '/lib/GaugeTasks.php'; require_once $app . '/admin/Access.php';
putenv('STAGING=0');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$rule2 = new ReflectionMethod(Releases::class, 'rule2'); $rule2->setAccessible(true);
$faq = (string) file_get_contents($app . '/ui/faq.md');
$mk = function (string $name, array $files, string $kind, bool $advocates) use ($pdo) {
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'r2') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode(['title' => $name, 'kind' => $kind])); foreach ($files as $p => $c) $z->addFromString($p, $c); $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp);
    Releases::noteFromCheck($pdo, $id, 'Came from git: releases/inbox/' . $name . ' (git 0123456789).');
    if ($kind !== '') $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['kind:' . $id, $kind]);
    $items = [['PHP files parse', true, '0 checked']]; if ($advocates) $items[] = [BeforeAfter::ITEM, true, '12 views'];
    $pdo->prepare("UPDATE site_releases SET state = 'staged', checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => $items, 'first_fail' => '']), $id]);
    return $id; };
$why = fn (int $id) => $rule2->invoke(null, $pdo, Releases::get($pdo, $id));
$faqNew = $faq . "\n### I'm testing rule 2. Is this a new question?\nYes.\n";
$a = $mk('r2-faq.zip', ['app/ui/faq.md' => $faqNew], 'faq', true);
$t('off (as shipped): nothing waits', Switches::DEFS['rule2_autopublish'][2] === 'off' && $why($a) === '');
// only the Founder turns it on
try { Switches::set($pdo, 'rule2_autopublish', 'on', 0, false, 't', 1); $t('a staff member can\'t turn rule 2 on', false); } catch (RuntimeException $x) { $t('a staff member (or no staff session) can\'t turn rule 2 on', str_contains($x->getMessage(), 'Only the Founder')); }
$sp = new ReflectionProperty(Access::class, 'staff'); $sp->setAccessible(true); $lp = new ReflectionProperty(Access::class, 'loaded'); $lp->setAccessible(true);
$sp->setValue(null, ['id' => 1, 'status' => 'active', 'role' => 'owner', 'level' => 'founder', 'name' => 'Jason (test)', 'user_id' => 1]); $lp->setValue(null, true);
Switches::set($pdo, 'rule2_autopublish', 'on', 0, false, 'rule2 test', 1);
$t('the Founder turns it on', Switches::all($pdo)['rule2_autopublish']['state'] === 'on');
$sp->setValue(null, null);
$t('on: a proved FAQ release the advocates passed goes alone, its record says "Published alone (low-risk: faq)"', $why($a) === '' && str_starts_with(Releases::lastWordFor(Releases::get($pdo, $a)), 'Published alone (low-risk: faq)'), Releases::lastWordFor(Releases::get($pdo, $a)));
$b = $mk('r2-faq-nocheck.zip', ['app/ui/faq.md' => $faqNew], 'faq', false);
$t('… the same, the advocates not passed yet: it waits, saying so', str_contains($why($b), 'the advocates haven\'t passed it'), $why($b));
// Jason, 2026-11-25 (0179's note "Tier 2 publishes on its own once Piece 3 is live"): only Tier 3 stops
$last = fn (int $id) => Releases::lastWordFor(Releases::get($pdo, $id));
$c = $mk('r2-wording-bad.zip', ['app/ui/faq.md' => $faqNew], 'wording', true);
$t('a kind that isn\'t proved (wording, but a .md), the advocates passed: Tier 2, it goes alone, "Published alone (Tier 2)"', $why($c) === '' && str_starts_with($last($c), 'Published alone (Tier 2)'), [$why($c), $last($c)]);
$d = $mk('r2-none.zip', ['app/lib/R2Test.php' => "<?php\n"], '', true);
$t('no kind, nothing in a high-risk territory, the advocates passed: Tier 2, it goes alone', $why($d) === '' && str_starts_with($last($d), 'Published alone (Tier 2)'));
$d2 = $mk('r2-none-nocheck.zip', ['app/lib/R2Test2.php' => "<?php\n"], '', false);
$t('… Tier 2 the advocates haven\'t passed: it waits, saying so', str_contains($why($d2), 'Tier 2, but the advocates haven\'t passed it'), $why($d2));
GaugeTasks::approve($pdo, 'area:batch-' . gmdate('Y-m-d'), 'batch', 'other.zip, r2-none-nocheck.zip', 'the daily batch', 'Jason (test)', 1);
$t('… once today\'s approved batch names its zip, it goes', $why($d2) === '');
$m = $mk('r2-create.zip', ['app/migrations/2026-12-01_r2x.sql' => "CREATE TABLE IF NOT EXISTS r2x (id INT, at DATETIME ON UPDATE CURRENT_TIMESTAMP);", 'app/lib/R2X.php' => "<?php\n"], 'additive', true);
$t('a CREATE TABLE IF NOT EXISTS migration with a new library, kind additive: proved Tier 1, it goes alone (the add-only ruling)', $why($m) === '' && str_starts_with($last($m), 'Published alone (low-risk: additive)'), [$why($m), $last($m)]);
$g = $mk('r2-drop.zip', ['app/migrations/2026-12-01_r2d.sql' => "CREATE TABLE IF NOT EXISTS r2y (id INT);\nDROP TABLE r2_old;"], 'additive', true);
$t('a migration that DROPs: high-risk (data), it waits for its Tier 4 review first (the CIO; decisions/0180 §3-§4, #188)', str_contains($why($g), 'high-risk territory (data)') && str_contains($why($g), 'Tier 4 review'), $why($g));
$h0 = $mk('r2-insert.zip', ['app/migrations/2026-12-01_r2i.sql' => "INSERT INTO team_roster (slug) SELECT 'x' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM team_roster WHERE slug = 'x');"], '', true);
$t('a migration that only adds rows (INSERT): no hold since ruling 1 (2026-11-28); passed by the advocates, it goes alone', $why($h0) === '', $why($h0));
$h1 = $mk('r2-update.zip', ['app/migrations/2026-12-01_r2u.sql' => "UPDATE team_roster SET name = 'y' WHERE slug = 'x';"], '', true);
$t('a migration that changes rows (UPDATE, its data_reason): it waits, as a high-risk territory (data), for its Tier 4 review', str_contains($why($h1), 'high-risk territory (data)') && str_contains($why($h1), 'Tier 4 review'), $why($h1));
$e = $mk('r2-order.zip', ['website/order.php' => "<?php echo 'x';"], 'additive', true);
$n0 = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE ticket = 'resolution'")->fetchColumn();
$t('a high-risk territory (money) is never published alone, whatever its kind says', str_contains($why($e), 'high-risk territory (money)'), $why($e));
// its Tier 4 review (#188): the CFO's record on its Work ticket; "ruling" opens the Founder's Decision Brief
require_once $app . '/lib/QueueDispatch.php'; QueueDispatch::ensureRecords($pdo);
$tk = GaugeTasks::add($pdo, 'area:issues', 'Order page change', 'test', 'test', 'Jason', 7);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $e, (string) $tk]);
$t('… with its ticket and no review yet: held for the CFO, saying how to record it', str_starts_with($why($e), 'Held: it touches money') && str_contains($why($e), 'CFO'), $why($e));
QueueDispatch::record($pdo, $tk, 'CFO (session_F)', 'decision', 'Tier 4 review of release #' . $e . ': ruling. It changes a price rule.');
$why($e); $why($e); $rs = $pdo->query("SELECT what FROM control_gauge_tasks WHERE ticket = 'resolution' ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN);
$t('… its Decision Brief: one Resolution ticket in the Work queue, once however often it\'s asked, and its record says so', count($rs) === $n0 + 1 && str_contains($rs[0], 'Release #' . $e) && str_contains($rs[0], 'money') && str_contains($last($e), 'Decision Brief #'), [$rs, $last($e)]);
// through checkedByAdvocates → autoPublish: one that must wait goes for review, never live
$f = $mk('r2-wait.zip', ['website/order.php' => "<?php echo 'y';"], '', false);
$out = Releases::checkedByAdvocates($pdo, $f, ['verdict' => 'pass', 'first' => '', 'views' => 5, 'run' => '', 'blocks' => 0, 'seconds' => 0], false);
$lg = array_column((array) Releases::get($pdo, $f)['log'], 'msg');
$t('passed by the advocates but high-risk and not in the batch: it waits for review, its record saying why', (bool) preg_grep('/^Waits for the daily batch: .*Tier 4 review/', $lg) && Releases::get($pdo, $f)['state'] === 'staged', [$out, $lg]);
// the Work queue's strip
$pdo->prepare("UPDATE site_releases SET state = 'live', live_at = UTC_TIMESTAMP() WHERE id IN (?, ?)")->execute([$a, $d]);
if (!function_exists('tv_icon')) { function tv_icon(string $n, $c = ''): string { return ''; } }
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/ControlGauges.php'; require_once $app . '/admin/control-console.php';
$h = tv_cb_wq_batch($pdo, []);
$t('the strip: "Published alone today (Tier 1 and Tier 2)" with each release, its kind or Tier 2, and Undo', str_contains($h, 'Published alone today (Tier 1 and Tier 2') && str_contains($h, '#' . $a . ' r2-faq.zip') && str_contains($h, 'data-wq="relback" data-id="' . $a . '"') && str_contains($h, ' · faq · ') && str_contains($h, '#' . $d . ' r2-none.zip</b> · Tier 2 · '), strip_tags($h));
$pdo->prepare("UPDATE site_releases SET state = 'rolled_back' WHERE id IN (?, ?)")->execute([$a, $d]);
$t('… rolled back: it says undone, no button', str_contains(tv_cb_wq_batch($pdo, []), 'undone (rolled back)') && !str_contains(tv_cb_wq_batch($pdo, []), 'data-wq="relback"'));
// P3-6: an agent's release (release.json "team_ticket"; Jason, 2026-11-26: "Let the backen release go live")
if (method_exists(Releases::class, 'agentGate')) {
    require_once $app . '/lib/TeamRunner.php'; require_once $app . '/lib/ControlGauges.php';
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)");
    $gf = sys_get_temp_dir() . '/ag-gauges-' . getmypid() . '.json';
    $base = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/site-audit/results/gauges.json'), true);
    file_put_contents($gf, json_encode(['fence' => ['at' => '2026-11-26T00:16:00Z', 'backend' => ['app/lib/AdminReport.php']]] + $base)); ControlGauges::$source = $gf; $pdo->exec('DELETE FROM page_cache');
    $gate = new ReflectionMethod(Releases::class, 'agentGate'); $gate->setAccessible(true);
    $ag = fn (int $id) => $gate->invoke(null, $pdo, Releases::get($pdo, $id));
    $mkA = function (string $name, array $files, bool $advocates, int $ticket = 41) use ($mk, $pdo) { $id = $mk($name, $files, '', $advocates); $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ticket:' . $id, (string) $ticket]); return $id; };
    // A7 (Jason's ruling, 2026-12-11, #1014 move 6005): the effect decides, not the files' reach
    require_once $app . '/lib/QueueDispatch.php'; require_once $app . '/lib/GaugeTasks.php';
    try { GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); } catch (Throwable $x) {}
    if (!GaugeTasks::task($pdo, 41)) $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, at) VALUES (41, 'area:backlog', 't41', 'an agent ticket', 'A7 test', 'test', 'fix', UTC_TIMESTAMP())")->execute();
    $vis = fn (int $id, ?array $v) => $v === null ? $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['visitor:' . $id]) : $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['visitor:' . $id, json_encode($v)]);
    $rec = fn (int $tk, string $as, string $body) => $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, session, role, kind, body, at) VALUES (?, ?, ?, 'decision', ?, UTC_TIMESTAMP())")->execute([$tk, $as, $as, $body]);
    $x1 = $mkA('ag-admin.zip', ['website/admin/report-x.php' => "<?php echo 'r';", 'app/lib/AdminReport.php' => "<?php\n", 'app/lib/AgentNew.php' => "<?php\n", 'app/migrations/2026-12-01_ag.sql' => 'CREATE TABLE IF NOT EXISTS ag_x (id INT);'], true);
    $vis($x1, []);
    $t('A7: an agent\'s release whose after look changed no visitor-facing page: published alone, said in its record', $ag($x1) === '' && str_starts_with(Releases::lastWordFor(Releases::get($pdo, $x1)), 'Published alone (agent, no visitor-facing change)'), [$ag($x1), Releases::lastWordFor(Releases::get($pdo, $x1))]);
    $xs = $mkA('ag-shared.zip', ['app/lib/QueueDispatch.php' => "<?php\n"], true); $vis($xs, []);
    $t('… a shared library the old fence called front (#767, #1031, #1033), no visitor page changed: published alone', $ag($xs) === '', $ag($xs));
    $x3 = $mkA('ag-public.zip', ['website/admin/report-z.php' => "<?php echo 'r';", 'app/ui/header.php' => "<?php\n"], true);
    $vis($x3, ['visitor|/|phone']);
    $t('A7: a visitor-facing change holds on staging for the Design reviewer and its Tier 4 executive, naming the page', str_starts_with($ag($x3), Releases::AGENT_HOLD) && str_contains($ag($x3), 'visitor|/|phone') && str_contains($ag($x3), 'Design reviewer') && str_contains($ag($x3), 'Tier 4'), $ag($x3));
    $vis($x3, null);
    $t('… a look that didn\'t say (no visitor record): held as changing them, never published unreviewed', str_starts_with($ag($x3), Releases::AGENT_HOLD) && str_contains($ag($x3), 'didn\'t say'), $ag($x3));
    $vis($x3, ['visitor|/|phone']);
    $rec(41, 'Design reviewer (s1)', 'Design review of release #' . $x3 . ': pass — brand and 390 kept');
    $t('… the Design reviewer\'s pass alone: still held, for the executive only', str_starts_with($ag($x3), Releases::AGENT_HOLD) && !str_contains($ag($x3), 'Design reviewer\'s review') && str_contains($ag($x3), 'Tier 4'), $ag($x3));
    $rec(41, 'Bookkeeper (s9)', 'Tier 4 review of release #' . $x3 . ': pass');
    $t('… a Tier 4 pass by someone who isn\'t its executive doesn\'t count', str_starts_with($ag($x3), Releases::AGENT_HOLD), $ag($x3));
    $rec(41, 'CTO (s2)', 'Tier 4 review of release #' . $x3 . ': pass — 0058 §11 kept');
    $t('… both passed: it goes on (published alone, visitor-facing, said)', $ag($x3) === '' && str_starts_with(Releases::lastWordFor(Releases::get($pdo, $x3)), 'Published alone (agent, visitor-facing)'), [$ag($x3), Releases::lastWordFor(Releases::get($pdo, $x3))]);
    $x7 = $mkA('ag-changes.zip', ['app/ui/footer.php' => "<?php\n"], true); $vis($x7, ['member|/user/|1280']);
    $rec(41, 'CTO (s2)', 'Tier 4 review of release #' . $x7 . ': pass');
    $rec(41, 'Design reviewer (s1)', 'Design review of release #' . $x7 . ': changes — the button overlaps at 390');
    $w7 = $ag($x7);
    $t('A7: a review asking for changes: withdrawn (nothing live changed), back to the agent, said on its ticket', str_starts_with($w7, Releases::AGENT_BACK) && Releases::get($pdo, $x7)['state'] === 'withdrawn' && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 41 AND body LIKE 'Release #" . $x7 . " withdrawn:%'")->fetchColumn() === 1, [$w7, Releases::get($pdo, $x7)['state']]);
    $x8 = $mkA('ag-flow.zip', ['app/ui/nav.php' => "<?php\n"], false);
    $o8 = Releases::checkedByAdvocates($pdo, $x8, ['verdict' => 'pass', 'first' => '', 'views' => 12, 'run' => '', 'blocks' => 0, 'seconds' => 1, 'far' => [], 'visitor' => ['visitor|/faq.php|phone']], false);
    $held8 = (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'agenthold:" . $x8 . "'")->fetchColumn();
    $t('A7 through the pipeline: a passed look that changed a visitor page holds on staging (not sent to the Founder), the exact records asked on its ticket once', Releases::get($pdo, $x8)['state'] === 'staged' && $held8 === 1 && Releases::review($pdo, $x8) === null && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 41 AND body LIKE 'Release #" . $x8 . " held for its reviews:%'")->fetchColumn() === 1, [$o8, Releases::get($pdo, $x8)['state']]);
    $t('… looked at again with nothing new: still waiting, said once', Releases::agentReviewed($pdo, $x8) === '' && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 41 AND body LIKE 'Release #" . $x8 . " held%'")->fetchColumn() === 1);
    $rec(41, 'Design reviewer (s1)', 'Design review of release #' . $x8 . ': pass'); $rec(41, 'CTO (s2)', 'Tier 4 review of release #' . $x8 . ': pass');
    $o8b = Releases::agentReviewed($pdo, $x8);
    $t('… both reviews recorded: it publishes by itself, its hold cleared', Releases::get($pdo, $x8)['state'] !== 'staged' && (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'agenthold:" . $x8 . "'")->fetchColumn() === 0, [$o8b, Releases::get($pdo, $x8)['state']]);
    $x2 = $mkA('ag-unchecked.zip', ['website/admin/report-y.php' => "<?php echo 'r';"], false);
    $t('… not passed by the advocates (the check off, or its minutes spent): it waits, never unchecked', str_contains($ag($x2), 'never goes live unchecked'), $ag($x2));
    $x4 = $mkA('ag-drop.zip', ['app/migrations/2026-12-01_agd.sql' => 'DROP TABLE ag_old;'], true);
    $t('… high-risk (a migration that DROPs): a Decision Brief, never alone', str_contains($ag($x4), 'high-risk territory (data)'), $ag($x4));
    $x5 = $mkA('ag-rows.zip', ['app/migrations/2026-12-01_agi.sql' => "INSERT INTO team_roster (slug) VALUES ('x');"], true);
    $vis($x5, []);
    $t('… a migration that only adds rows, no visitor page changed: the agent gate leaves it to rule 2 (Tier 2, as any release)', $ag($x5) === '', $ag($x5));
    $x6 = $mk('not-agent.zip', ['app/ui/cart2.php' => "<?php\n"], '', false);
    $t('… not an agent\'s release: the gate says nothing (rule 1 and 2 as before)', $ag($x6) === '');
    $f2 = $mkA('ag-wait.zip', ['website/admin/report-w.php' => "<?php echo 'r';"], false);
    $out = Releases::checkedByAdvocates($pdo, $f2, ['verdict' => 'incomplete', 'first' => '', 'views' => 0, 'run' => '', 'blocks' => 0, 'seconds' => 0], false);
    $t('through the pipeline: an incomplete look leaves an agent\'s release on staging for review, never live', Releases::get($pdo, $f2)['state'] === 'staged', $out);
    @unlink($gf);
}
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
