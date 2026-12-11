<?php
// Ticket #1123 (Jason, 2026-11-28 and 2026-12-11), the site's side: (2) the resend fast path: a release that replaces one
// the release check withdrew reuses that one's before look when staging hasn't changed since and it changes no file that
// one didn't: no before look is asked for, and its after look carries "reuse"; anything else gets the full check. (1) What
// the check found that the release didn't cause opens one Work-queue ticket in its owner's lane, the same finding never
// twice, and never blocks. (3) The check is recorded as "Release check (before and after)"; a release recorded under the
// old name still reads as checked. Run: php resend-fast.php <root>/app   (it resets lv_main; its setup is ruling1.php's)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php resend-fast.php <root>/app\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$run = function (string $f) use ($pdo) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$T = dirname(__DIR__) . '/team-tests'; $H = dirname(__DIR__, 2) . '/handoffs/';
$run($T . '/before-schema.sql');
foreach ([$H . 'task-scope/build/app/migrations/2026-11-24_task_scope.sql', $H . 'task-adrs/build/app/migrations/2026-11-24_task_adrs.sql', $H . 'piece2-build/team-tickets/build/app/migrations/2026-11-25_tickets.sql', $H . 'piece2-build/team-runner/build/app/migrations/2026-11-25_team_flag.sql'] as $f) $run($f);
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, email VARCHAR(190) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'active')");
require_once $app . '/lib/Staging.php'; require_once $app . '/lib/Switches.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/BeforeAfter.php'; require_once $app . '/lib/GaugeTasks.php';
$here = new ReflectionProperty(Staging::class, 'here'); $here->setAccessible(true);
$stage = function (bool $on) use ($here) { putenv('STAGING=' . ($on ? '1' : '0')); $here->setValue(null, null); };
$stage(false);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$asks = []; $askSays = ''; $files = [];
BeforeAfter::$askFn = function ($e, $p) use (&$asks, &$askSays) { $asks[] = [$e, $p]; return $askSays; };
BeforeAfter::$readFn = function ($path) use (&$files) { return $files[$path] ?? null; };
$verdict = function (int $id, array $v) use (&$files) { $files['site-audit/results/beforeafter/' . $id . '.json'] = json_encode(['release' => (string) $id] + $v); };
$mk = function (string $name, string $file, array $plan = []) use ($pdo) {
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'p1123') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode($plan + ['title' => $name])); $z->addFromString($file, "<?php\n// " . $name . "\n"); $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp);
    Releases::noteFromCheck($pdo, $id, 'Came from git: releases/inbox/' . $name . ' (git 0123456789).');
    return $id; };
$sha = str_repeat('a', 40);
$rel = fn (int $id) => Releases::get($pdo, $id);
$ba = fn (int $id) => BeforeAfter::state($pdo, $id);
$stagedNow = function (int $id) use ($pdo) { $pdo->prepare("UPDATE site_releases SET state = 'staged', staged_at = UTC_TIMESTAMP(), checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => [['PHP files parse', true, '1 checked']], 'first_fail' => '']), $id]); };
Switches::set($pdo, 'before_after', 'on', 0, false, '1123 test', 1);
try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NULL"); } catch (Throwable $e) {}
$run1 = 'https://github.com/degraffics/traversence/actions/runs/';
$item = fn (int $id, string $n = BeforeAfter::ITEM) => array_values(array_filter((array) ($rel($id)['checks']['items'] ?? []), fn ($i) => $i[0] === $n))[0] ?? null;
$notes = fn (int $id) => array_column((array) $rel($id)['log'], 'msg');
$ticket = function (int $id, string $tk) use ($pdo) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $id, $tk]); };
// a release through its full check to a verdict
$full = function (string $name, string $file, string $tk, string $what, string $run, array $more = []) use ($mk, $ticket, $sha, $stagedNow, $verdict, $pdo) {
    $id = $mk($name, $file); if ($tk !== '') $ticket($id, $tk); BeforeAfter::begin($pdo, $id, $name, $sha, false);
    $verdict($id, ['phase' => 'before-done', 'verdict' => 'waiting', 'seconds' => 0]); $stagedNow($id); BeforeAfter::advance($pdo);
    $verdict($id, ['phase' => 'after-done', 'verdict' => $what, 'first' => $what === 'block' ? 'Design rules: new colour #3f6212 (executive, /admin/config/thresholds, desktop)' : '', 'blocks_total' => $what === 'block' ? 1 : 0, 'views' => 12, 'seconds' => 60, 'run' => $run] + $more);
    BeforeAfter::advance($pdo); return $id; };
$aud = [['lane' => 'IT Manager (11)', 'owner' => 'it-manager', 'rule' => 'design', 'who' => 'executive', 'page' => '/admin/config/thresholds', 'size' => 'desktop', 'what' => 'Colours from the brand palette (css-theme-brand.md): new colour #3f6212', 'cause' => 'older, or caused elsewhere: #3f6212 is in sync-storage/css/admin.css on the live site already; none of it in the lines this release changes'],
        ['lane' => 'IT Manager (11)', 'owner' => 'it-manager', 'rule' => 'design', 'who' => 'executive', 'page' => '/admin/config/thresholds', 'size' => 'phone', 'what' => 'Colours from the brand palette (css-theme-brand.md): new colour #3f6212', 'cause' => 'older']];

// (3) the check's name on the record
$p = $full('n-pass.zip', 'app/lib/N1.php', '', 'pass', $run1 . '1');
$t('a pass is recorded as "Release check (before and after)", never the advocates\' look', (bool) preg_grep('/^The release check \(before and after\): passed \(12 views, before and after: nothing this release caused is worse\)\.$/', $notes($p)) && !preg_grep('/advocate/i', $notes($p)), $notes($p));
$h = $mk('n-held.zip', 'app/lib/N2.php', ['review' => true]); $pdo->prepare("UPDATE site_releases SET state = 'staged', checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => [['PHP files parse', true, '1 checked']], 'first_fail' => '']), $h]);
Releases::checkedByAdvocates($pdo, $h, ['verdict' => 'pass', 'views' => 3, 'run' => $run1 . '9', 'first' => '', 'blocks' => 0, 'visitor' => []], true);
$t('… its check item is "Release check (before and after)", not the advocates\' name', ($item($h)[1] ?? null) === true && $item($h, BeforeAfter::ITEM_WAS) === null, $rel($h)['checks']['items'] ?? null);
$t('a release recorded under the old name still reads as the check\'s item', BeforeAfter::isItem('Before and after (advocates)') && BeforeAfter::isItem(BeforeAfter::ITEM) && !BeforeAfter::isItem('PHP files parse'));

// (1) what it didn't cause: a ticket in its owner's lane, once, never a block
$a1 = $full('a-one.zip', 'app/lib/A1.php', '', 'pass', $run1 . '2', ['audit' => $aud]);
$tk = $pdo->query("SELECT id, lane, what, why FROM control_gauge_tasks WHERE audit_key LIKE 'ba-audit:%'")->fetchAll(PDO::FETCH_ASSOC);
$t('a finding it didn\'t cause: the release passes and one ticket is opened (two widths, one finding)', (bool) preg_grep('/^The release check \(before and after\): passed/', $notes($a1)) && count($tk) === 1 && str_contains($tk[0]['what'], '/admin/config/thresholds: Colours from the brand palette') && str_contains($tk[0]['why'], 'release #' . $a1), $tk);
$t('… in its owner\'s lane (the IT Manager\'s, held by the Release & QA Lead)', ($tk[0]['lane'] ?? '') === 'release-qa-lead', $tk);
$t('… and the release\'s log says it went to the audit, not a block, with the task', (bool) preg_grep('/^The release check passed 1 finding to the audit, not a block: .*Work-queue task #' . (int) $tk[0]['id'] . '\.$/', $notes($a1)), $notes($a1));
$a2 = $full('a-two.zip', 'app/lib/A2.php', '', 'pass', $run1 . '3', ['audit' => $aud]);
$t('the same finding on a later release: the same ticket, not a second one', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key LIKE 'ba-audit:%'")->fetchColumn() === 1 && (bool) preg_grep('/Work-queue task #' . (int) $tk[0]['id'] . '\./', $notes($a2)), $notes($a2));

// (2) the resend fast path
$pdo->exec("UPDATE site_releases SET staged_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, live_at = NULL WHERE staged_at IS NOT NULL");   // the earlier ones went on staging well before
$o = $full('fix.zip', 'app/admin/sections.php', '1117', 'block', $run1 . '10');
$t('the release check withdrew it', $rel($o)['state'] === 'withdrawn' && ($item($o)[1] ?? null) === false, [$rel($o)['state'], $item($o)]);
$n = $mk('fix-2.zip', 'app/admin/sections.php'); $ticket($n, '1117'); $n0 = count($asks);
$line = BeforeAfter::begin($pdo, $n, 'fix-2.zip', $sha, false);
$t('its resend (same ticket, same file, staging unchanged): no before look is asked for', count($asks) === $n0 && ($ba($n)['reuse'] ?? 0) === $o && str_contains($line, 'resend fast path'), [$line, $ba($n)]);
$t('… its log says whose before look is reused and why', (bool) preg_grep('/^Resend fast path: it replaces release #' . $o . ', which the release check withdrew, and staging hasn\'t changed since/', $notes($n)), $notes($n));
$stagedNow($n); $out = BeforeAfter::advance($pdo);
$t('… on staging, its recheck is asked for with the withdrawn release\'s before look', count($asks) === $n0 + 1 && end($asks)[1]['phase'] === 'after' && (end($asks)[1]['reuse'] ?? '') === (string) $o && $ba($n)['phase'] === 'after', [end($asks), $out]);
$fl = 'Resend fast path: release #' . $o . '\'s before look reused (staging unchanged since); rechecked what withdrew it (Design rules: new colour #3f6212) on /admin/config/thresholds and the pages its changed files reach: resolved; no new before look.';
$verdict($n, ['phase' => 'after-done', 'verdict' => 'pass', 'first' => '', 'views' => 6, 'seconds' => 40, 'run' => $run1 . '11', 'fast' => ['reused' => (string) $o, 'resolved' => true, 'line' => $fl]]); BeforeAfter::advance($pdo);
$t('… resolved: it passes and its log carries the fast path\'s line', (bool) preg_grep('/^The release check \(before and after\): passed/', $notes($n)) && in_array($fl, $notes($n), true) && $ba($n) === null, $notes($n));

// what gets the full check instead
$again = function (string $name, string $file, string $tk, array $replaces = []) use ($mk, $ticket, $sha, $pdo, $ba, &$asks) {
    $id = $mk($name, $file); if ($tk !== '') $ticket($id, $tk); $c = count($asks); BeforeAfter::begin($pdo, $id, $name, $sha, false, $replaces);
    return [$id, ($ba($id)['reuse'] ?? 0), count($asks) - $c]; };
$o2 = $full('g.zip', 'app/admin/sections.php', '1200', 'block', $run1 . '20');
[$x, $re, $asked] = $again('g-2.zip', 'app/lib/Other.php', '1200');
$t('a resend that changes a file the withdrawn one didn\'t: the full check (a before look asked for)', $re === 0 && $asked === 1, [$re, $asked]);
$pdo->prepare("UPDATE site_releases SET state = 'withdrawn' WHERE id = ?")->execute([$x]);
[$x, $re, $asked] = $again('g-3.zip', 'app/admin/sections.php', '', ['g.zip']);
$t('named by "replaces" in its release.json, no ticket: the fast path', $re === $o2 && $asked === 0, [$re, $asked]);
$ticket($x, '1200'); $pdo->prepare("UPDATE site_releases SET state = 'withdrawn', staged_at = UTC_TIMESTAMP(), checks = ? WHERE id = ?")->execute([json_encode(['ok' => false, 'items' => [[BeforeAfter::ITEM, false, 'still there']]]), $x]);   // the fast resend was withdrawn by the check too
[$x, $re, $asked] = $again('g-4.zip', 'app/admin/sections.php', '1200');
$t('a resend of a fast resend, which had no before look of its own: the full check', $re === 0 && $asked === 1, [$re, $asked]);
$o3 = $full('h.zip', 'app/admin/sections.php', '1300', 'pass', $run1 . '30');
$pdo->prepare("UPDATE site_releases SET state = 'withdrawn' WHERE id = ?")->execute([$o3]);
[$x, $re, $asked] = $again('h-2.zip', 'app/admin/sections.php', '1300');
$t('a release withdrawn for something else (its check passed): the full check', $re === 0 && $asked === 1, [$re, $asked]);
[$x, $re, $asked] = $again('i.zip', 'app/admin/sections.php', '');
$t('a release that replaces nothing: the full check', $re === 0 && $asked === 1, [$re, $asked]);

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
