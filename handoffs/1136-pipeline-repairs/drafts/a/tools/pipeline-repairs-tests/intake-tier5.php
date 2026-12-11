<?php
// tools/pipeline-repairs-tests/intake-tier5.php: ticket #1136 (pipeline repairs), item 7: only Tier 5 goes to the Founder
// (Jason, 2026-12-11, queue move 7899; decisions/0180's note of 2026-12-03 (7)). On a real MariaDB, with the live app (lib,
// admin, ui, data, scripts) and this build's files over it, against a fake GitHub (DocsRepo::$fake: the register, one claim).
//   php intake-tier5.php <live sync-app> <build folder> [<another build folder> …]   (DB_HOST, DB_USERNAME, DB_PASSWORD; database pr7_test)
// The session way (TicketIntake::fromSession, GaugeTasks::fromGit): Tier 1–2 is queued as before; a rule conflict, a claim, a
// replaced decision, a territory (Tier 4) and Tier 3 are queued and held at Planning by their own tier's check, never for the
// Founder; Tier 5 still waits under New tickets; a duplicate makes no second ticket (the draft discarded, with Undo); a bad
// Type is refused; the page's Approve stays the Founder's. The data fix (the three replaced drafts): exactly those, backed up
// first, twice, both Undos, Bluehost-safe.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $builds = array_map(fn ($b) => rtrim($b, '/'), array_slice($argv, 2));
if (!is_file("$app/lib/GaugeTasks.php") || !$builds || !array_filter($builds, fn ($b) => is_file("$b/app/lib/TicketIntake.php"))) { fwrite(STDERR, "usage: php intake-tier5.php <live sync-app> <build folder> [<build folder> …]\n"); exit(2); }
$S = sys_get_temp_dir() . '/pr7-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
foreach ($builds as $b) exec('cp -r ' . escapeshellarg("$b/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pr7_test'); $root->exec('CREATE DATABASE pr7_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=pr7_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $show = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; if (!$p && $show !== null) echo '       ' . json_encode($show) . "\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$claims = ['claims' => [['path' => 'app/lib/Releases.php', 'functions' => ['act'], 'kind' => 'change', 'session' => 'session_01Other', 'why' => 'pipeline pause', 'release' => 'p.zip',
    'since' => gmdate('Y-m-d\TH:i:s\Z', time() - 600), 'expires' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]]];
$index = "| Num | Title | Status | Replaced by | Notes |\n|---|---|---|---|---|\n"
    . "| 0110 | [0110: Where each table lives](0110-tables.md) | Replaced | 0165 | 0 |\n"
    . "| 0165 | [0165: Staging is live in safe mode](0165-staging.md) | Accepted |  | 0 |\n"
    . "| 0179 | [0179: Work queue tickets and the release batch](0179-batch.md) | Accepted |  | 0 |\n"
    . "| 0180 | [0180: The organization and five-tier governance](0180-governance.md) | Accepted |  | 0 |\n";
DocsRepo::$fake = function ($m, $url, $json) use ($claims, $index) {
    if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, json_encode($claims)];
    if ($m === 'GET' && str_ends_with($url, '/decisions/index.md')) return [200, $index];
    return [404, '{"message":"Not Found"}'];
};
$r = new ReflectionClass('DocsRepo'); if ($r->hasMethod('dir')) { $m = $r->getMethod('dir'); $m->setAccessible(true); foreach (glob($m->invoke(null) . '/*.txt') ?: [] as $f) @unlink($f); }
$pdo = Database::connection();
require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/TicketIntake.php"; require_once "$S/app/lib/QueueDispatch.php";
TicketIntake::ensure($pdo); GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
$SESSION = 'CEO (session_C)';
$draft = fn (int $id) => $pdo->query('SELECT * FROM control_ticket_drafts WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$draftOf = function (string $what) use ($pdo) { $st = $pdo->prepare('SELECT * FROM control_ticket_drafts WHERE what = ? ORDER BY id DESC LIMIT 1'); $st->execute([$what]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
$tasksOf = function (string $what) use ($pdo) { $st = $pdo->prepare("SELECT COUNT(*) FROM control_gauge_tasks WHERE kind = 'fix' AND what = ? AND undone_at IS NULL"); $st->execute([$what]); return (int) $st->fetchColumn(); };
$logHas = function (string $like) use ($pdo) { $st = $pdo->prepare('SELECT COUNT(*) FROM control_log WHERE what LIKE ?'); $st->execute([$like]); return (int) $st->fetchColumn() > 0; };
$recs = fn (int $tid) => QueueDispatch::records($pdo, $tid);
$waits = fn (string $line) => str_contains($line, 'waits for the Founder');
$plain = 'On /admin/config/control the history line is cut short; it should wrap instead.';

// 1. Tier 1–2 with nothing to check: queued and dispatched, as before
[$t1, $l1] = TicketIntake::fromSession($pdo, ['what' => 'Tidy the history words', 'type' => 'issue', 'words' => $plain, 'adrs' => '0179'], $SESSION);
$T1 = GaugeTasks::task($pdo, $t1);
$t('Tier 2, nothing to check: queued the session way (regression)', $t1 > 0 && !$waits($l1) && str_contains($l1, 'made task #' . $t1 . ' the session way') && (int) $T1['tier'] === 2, $l1);
$t('… its draft says which ticket it became', ($draftOf('Tidy the history words')['state'] ?? '') === 'queued' && (int) $draftOf('Tidy the history words')['task_id'] === $t1);
$t('… the logbook line for a session\'s draft says how it is queued, not "until the Founder approves"', $logHas('Ticket draft #% started (%Tidy the history words. The session way: queued by its tier%only Tier 5 waits for the Founder%') && !$logHas('Ticket draft #% started (%Tidy the history words. Nothing is queued until the Founder approves.'));

// 2. a rule conflict (R17: emoji) at Tier 2: it waited for the Founder; now queued, the check recorded on its ticket
[$t2, $l2] = TicketIntake::fromSession($pdo, ['what' => 'Swap the emoji on the tools row', 'type' => 'issue', 'words' => 'On /admin/config/control the tools row shows an emoji; it should be the brand icon instead.', 'adrs' => '0179'], $SESSION);
$D2 = $draftOf('Swap the emoji on the tools row'); $cf2 = json_decode((string) $D2['conflicts'], true) ?: [];
$t('a rule conflict (R17) is found on the plan', (bool) array_filter($cf2, fn ($c) => ($c['kind'] ?? '') === 'rule' && str_starts_with((string) $c['what'], 'R17')), $cf2);
$t('… and it is queued, not held for the Founder', $t2 > 0 && !$waits($l2) && $D2['state'] === 'queued' && $tasksOf('Swap the emoji on the tools row') === 1, $l2);
$t('… the move\'s line says the conflict is recorded on it and checked in its lane', str_contains($l2, 'conflict') && str_contains($l2, 'recorded on it') && str_contains($l2, 'not by the Founder'), $l2);
$t('… the ADR check is recorded on the ticket (AdrCheck::record)', (bool) array_filter($recs($t2), fn ($x) => $x['kind'] === 'decision' && str_starts_with((string) $x['body'], 'ADR check (')), array_column($recs($t2), 'body'));
$t('… no logbook line says it waits for the Founder', !$logHas('Ticket draft #' . (int) $D2['id'] . ' (opened by%waits for the Founder%') && $logHas('Ticket draft #' . (int) $D2['id'] . ' queued the session way (Tier 2, %'));

// 3. an active claim and a replaced decision: queued too
[$t3, $l3] = TicketIntake::fromSession($pdo, ['what' => 'Pause wording in Releases.php', 'type' => 'issue', 'words' => 'On /admin/config/releases the pause line in Releases.php reads wrong; it should say paused instead. See decisions/0110.'], $SESSION);
$cf3 = json_decode((string) $draftOf('Pause wording in Releases.php')['conflicts'], true) ?: []; $kinds3 = array_column($cf3, 'kind');
$t('a claim and a replaced decision are found on the plan', in_array('claim', $kinds3, true) && in_array('adr', $kinds3, true), $kinds3);
$t('… and it is queued, not held for the Founder', $t3 > 0 && !$waits($l3) && $tasksOf('Pause wording in Releases.php') === 1, $l3);

// 4. a high-risk territory: Tier 4, queued, held at Planning for its executive (never the Founder)
[$t4, $l4] = TicketIntake::fromSession($pdo, ['what' => 'Fix app/lib/QuickBooksPay.php totals', 'type' => 'issue', 'words' => 'On /admin/backoffice/money the QuickBooks totals in app/lib/QuickBooksPay.php add wrong; they should match the order lines instead.', 'adrs' => '0180'], $SESSION);
$D4 = $draftOf('Fix app/lib/QuickBooksPay.php totals'); $T4 = $t4 ? GaugeTasks::task($pdo, $t4) : [];
$t('a territory (QuickBooksPay): the plan flags it', (string) $D4['territory'] !== '', $D4['territory']);
$t('… it is Tier 4 (0180 §4), queued, not held for the Founder', $t4 > 0 && !$waits($l4) && (int) $D4['tier'] === 4 && (int) ($T4['tier'] ?? 0) === 4 && $D4['state'] === 'queued', [$l4, $D4['tier']]);
$sc4 = $T4 ? QueueDispatch::scope($pdo, $T4) : [];
$t('… at Planning its gate holds it for its Tier 4 review, with no Tier 5 or Founder reason', ($T4['stage'] ?? '') === 'planning' && (bool) array_filter($sc4, fn ($w) => str_starts_with($w, 'Tier 4 review')) && !preg_grep('/Tier 5|Founder/', $sc4) && str_contains((string) ($T4['hold'] ?? ''), 'Tier 4'), $sc4);
$t('… its ADR check asks the ADR manager as Tier 4, not as "a Founder ruling (Tier 5)"', !preg_grep('/Founder ruling/', array_column($recs($t4), 'body')), array_column($recs($t4), 'body'));
$t('… the ticket carries its territory flag', (string) ($T4['flag'] ?? '') !== '');

// 5. Tier 3 (learned from outcomes): queued, held for its lane manager
$pdo->exec("INSERT INTO control_ticket_drafts (at, who, uid, intent, gauge, what, why, tier, pm_tier, state, updated_at) VALUES (UTC_TIMESTAMP(), 'Jason', 7, 'idea', 'area:ideas', 'Seed A', 'x', 3, 2, 'queued', UTC_TIMESTAMP()), (UTC_TIMESTAMP(), 'Jason', 7, 'idea', 'area:ideas', 'Seed B', 'x', 3, 2, 'queued', UTC_TIMESTAMP())");
[$t5, $l5] = TicketIntake::fromSession($pdo, ['what' => 'A launch gate summary line', 'type' => 'idea', 'words' => 'A summary line for the launch gate on /admin/config/control; it serves the launch checklist.', 'adrs' => '0179'], $SESSION);
$D5 = $draftOf('A launch gate summary line'); $T5 = $t5 ? GaugeTasks::task($pdo, $t5) : [];
$t('Tier 3: queued, not held for the Founder', $t5 > 0 && !$waits($l5) && (int) $D5['tier'] === 3 && (int) ($T5['tier'] ?? 0) === 3, [$l5, $D5['tier']]);
$sc5 = $T5 ? QueueDispatch::scope($pdo, $T5) : [];
$t('… at Planning its gate holds it for its lane manager (Tier 3), with no Tier 5 or Founder reason', ($T5['stage'] ?? '') === 'planning' && (bool) array_filter($sc5, fn ($w) => str_starts_with($w, 'Tier 3')) && !preg_grep('/Tier 5|Founder/', $sc5), $sc5);

// 6. Tier 5 still waits for the Founder: a rule (ADR / Vision / Rules), directly and through a git move
[$t6, $l6] = TicketIntake::fromSession($pdo, ['what' => 'Rule: every ticket names its gate', 'type' => 'rules', 'words' => 'Change 0181 so every ticket names its gate.'], $SESSION);
$D6 = $draftOf('Rule: every ticket names its gate');
$t('Tier 5 (a rule): no ticket, the draft waits under New tickets', $t6 === 0 && $tasksOf('Rule: every ticket names its gate') === 0 && $D6['state'] === 'draft' && (int) $D6['tier'] === 5);
$t('… the line says it waits for the Founder, and why: Tier 5', str_contains($l6, 'draft #' . (int) $D6['id'] . ' waits for the Founder under New tickets (Needs Founder): Tier 5: Founder ruling.'), $l6);
$t('… and the logbook says so', $logHas('Ticket draft #' . (int) $D6['id'] . ' (opened by ' . $SESSION . ') waits for the Founder: Tier 5%'));
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => $SESSION, 'new' => ['gauge' => 'area:decisions', 'what' => 'Rule: a second one', 'why' => 'x', 'type' => 'rules', 'words' => 'Change 0180 so tiers are six.'], 'take' => true]]]));
$t('a git move for a Tier 5 ticket: waits for the Founder, nothing else applies', $waits(implode(' ', $lines)) && $tasksOf('Rule: a second one') === 0, $lines);
// a report that touches a territory is Tier 4, not the report's Tier 1 (0180 §4: the territory's check takes precedence)
$dR = TicketIntake::start($pdo, 'Report on app/lib/QuickBooksPay.php totals', 'report', 'A report for the CFO: how many totals in app/lib/QuickBooksPay.php differ?', 'Jason', 7);
$t('on the page too: a territory draft is Tier 4 (was 5), a plain report Tier 1', (int) $draft($dR)['tier'] === 4 && (int) $draft($dR)['pm_tier'] === 4
    && (int) $draft(TicketIntake::start($pdo, 'Report on sign-ups', 'report', 'A report for the CEO: how many sign-ups this week?', 'Jason', 7))['tier'] === 1);
// a rule that also touches a territory stays Tier 5 (its Type is a Founder ruling)
[$t6b] = TicketIntake::fromSession($pdo, ['what' => 'Rule: refunds in app/lib/QuickBooksPay.php', 'type' => 'rules', 'words' => 'Change 0178 so app/lib/QuickBooksPay.php refunds by itself.'], $SESSION);
$t('a rule that touches a territory stays Tier 5 and waits', $t6b === 0 && (int) $draftOf('Rule: refunds in app/lib/QuickBooksPay.php')['tier'] === 5);

// 7. the one task stands: a duplicate makes no second ticket, and isn't a Founder hold
[$t7, $l7] = TicketIntake::fromSession($pdo, ['what' => 'Tidy the history words', 'type' => 'issue', 'words' => $plain], 'Builder (session_B)');
$D7 = $draftOf('Tidy the history words');
$t('a duplicate: the ticket that stands is returned, no second one made', $t7 === $t1 && $tasksOf('Tidy the history words') === 1, [$t7, $l7]);
$t('… the line says "already task #N … not made twice", not a Founder hold', str_contains($l7, 'already task #' . $t1) && str_contains($l7, 'not made twice') && !$waits($l7), $l7);
$t('… its draft is discarded, not left under New tickets', $D7['state'] === 'discarded' && (int) $D7['id'] !== (int) $pdo->query('SELECT id FROM control_ticket_drafts WHERE task_id = ' . $t1)->fetchColumn());
$u7 = TicketIntake::undo($pdo, (int) $D7['id'], 'Jason');
$t('… and Undo brings that draft back', $draft((int) $D7['id'])['state'] === 'draft' && str_contains($u7, 'Undone'), $u7);
TicketIntake::discard($pdo, (int) $D7['id'], 'Jason');
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_B)', 'new' => ['gauge' => 'area:issues', 'what' => 'Tidy the history words', 'why' => 'x', 'type' => 'issue', 'words' => $plain]]]]));
$t('a git move with the same title: "already task #N", no second ticket', str_contains(implode(' ', $lines), 'already task #' . $t1) && $tasksOf('Tidy the history words') === 1, $lines);

// 8. failures and what stays the Founder's
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_drafts')->fetchColumn();
$e = $throws(fn () => TicketIntake::fromSession($pdo, ['what' => 'No type given', 'type' => 'gossip', 'words' => 'x'], $SESSION));
$t('a Type that isn\'t one of the four is refused, and makes no draft', str_contains($e, 'Choose its Type') && (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_drafts')->fetchColumn() === $n0, $e);
$e = $throws(fn () => TicketIntake::fromSession($pdo, ['what' => '', 'type' => 'issue', 'words' => 'x'], $SESSION));
$t('no title is refused', str_contains($e, 'Give it a title'), $e);
$dP = TicketIntake::start($pdo, 'A draft made on the page', 'issue', $plain, 'A staff member', 9);
$e = $throws(fn () => TicketIntake::approve($pdo, $dP, 'A staff member', 9, '', false));
$t('the page\'s Approve stays the Founder\'s (his own drafts: 0180\'s notes of 2026-12-02 and 2026-12-03 (7))', str_contains($e, 'Only the Founder approves') && $draft($dP)['state'] === 'draft', $e);
$t('… and the page\'s draft is logged as before ("until the Founder approves")', $logHas('Ticket draft #' . $dP . ' started (%A draft made on the page. Nothing is queued until the Founder approves.'));
$t('no Tier 1–4 draft of a session is left waiting: the only open session drafts are Tier 5',
    (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_drafts WHERE state = 'draft' AND uid = 0 AND COALESCE(tier, 2) < 5")->fetchColumn() === 0);

// 9. the data fix: the three replaced "flow release" drafts (queue moves 7093, 7193, 7496), discarded with their backup and Undo
$mig = ''; foreach ($builds as $b) if (is_file("$b/app/migrations/2026-12-11-pipeline-repairs-1136-drafts.sql")) $mig = "$b/app/migrations/2026-12-11-pipeline-repairs-1136-drafts.sql";
if ($mig === '') { $t('the data fix\'s migration is in the build', false); }
else {
    $sql = (string) file_get_contents($mig); $CEO = 'Session (session_01CXLi5i9BvotZMgLbweXvpN)';
    $titles = ['Agents carry tickets start to finish: questions answered, \'changes no page\' decided, lost calls retried, tools-only tickets, withdrawn releases, the copy loop stopped, an expedite lane',
        'The flow release: agents carry a ticket from intake to Done with no person in the loop',
        'Agent pipeline flow fixes: answers, no-page, lost calls, tools path, withdrawn releases, copy loop, expedite, publish hold'];
    // as the site made them: the session way's start(), left as drafts (held under the old rule)
    $mk = function (string $title, string $who, int $uid = 0) use ($pdo) { return TicketIntake::start($pdo, $title, 'issue', 'Jason, 2026-12-11: "agents doing work start to finish". Pipeline map.', $who, $uid, '', $uid === 0); };
    $three = array_map(fn ($x) => $mk($x, $CEO), $titles);
    TicketIntake::edit($pdo, $three[1], ['goal' => 'Agents work tickets start to finish'], $CEO);   // one with a step behind it (prev and last_act set)
    $otherWho = $mk($titles[1], 'Session (session_01Someone)');   // the same title, another opener
    $otherTitle = $mk('The flow release, part two', $CEO);   // the same opener, another title
    $founders = $mk($titles[2], 'Jason', 7);   // the same title, a person's draft on the page
    $gone = $mk($titles[0], $CEO); TicketIntake::discard($pdo, $gone, $CEO);   // one already discarded
    $queued = $mk($titles[2], $CEO); $pdo->exec("UPDATE control_ticket_drafts SET state = 'queued', task_id = $t1 WHERE id = $queued");   // one already a ticket
    $before = []; foreach (array_merge($three, [$otherWho, $otherTitle, $founders, $gone, $queued]) as $id) $before[$id] = $draft($id);
    $pdo->exec("UPDATE control_ticket_drafts SET updated_at = updated_at - INTERVAL 1 HOUR WHERE id IN (" . implode(',', array_keys($before)) . ")"); foreach (array_keys($before) as $id) $before[$id] = $draft($id);
    $runMig = function () use ($pdo, $sql) { foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $sql)) as $q) if (trim($q) !== '') $pdo->exec($q); };
    $state = fn (int $id) => (string) $draft($id)['state'];
    $e = $throws($runMig);
    $t('data fix: it runs' . ($e ? ": $e" : ''), $e === '');
    $t('… the three drafts are discarded', array_map($state, $three) === ['discarded', 'discarded', 'discarded'], array_map($state, $three));
    $t('… the same title from another opener, the opener\'s other draft, a person\'s draft, one already discarded and one already queued are untouched',
        $draft($otherWho) == $before[$otherWho] && $draft($otherTitle) == $before[$otherTitle] && $draft($founders) == $before[$founders] && $draft($gone) == $before[$gone] && $draft($queued) == $before[$queued]);
    $bk = $pdo->query('SELECT * FROM pipeline_1136_drafts_discarded ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $same = true; foreach ($bk as $b) { $w = $before[(int) $b['id']] ?? null; if (!$w || $b['was_state'] !== 'draft' || $b['was_prev'] !== $w['prev'] || $b['was_last_act'] !== $w['last_act'] || $b['was_updated_at'] !== $w['updated_at'] || $b['what'] !== $w['what']) $same = false; }
    $t('… backed up first: exactly those three rows, each as it was (state, prev, last_act, updated_at)', array_map(fn ($b) => (int) $b['id'], $bk) === $three && $same, $bk);
    $t('… each discard is in the logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Ticket draft #% discarded (nothing was queued): %' AND why LIKE 'Replaced by task #1136%'")->fetchColumn() === 3);
    $t('… no ticket was made, withdrawn or changed', $tasksOf($titles[0]) + $tasksOf($titles[1]) + $tasksOf($titles[2]) === 0);
    $at1 = $draft($three[0])['updated_at']; $logs1 = (int) $pdo->query('SELECT COUNT(*) FROM control_log')->fetchColumn(); sleep(1); $e = $throws($runMig);
    $t('… safe twice: nothing more backed up, discarded or logged, times unchanged', $e === '' && (int) $pdo->query('SELECT COUNT(*) FROM pipeline_1136_drafts_discarded')->fetchColumn() === 3 && $draft($three[0])['updated_at'] === $at1
        && (int) $pdo->query('SELECT COUNT(*) FROM control_log')->fetchColumn() === $logs1 && $draft($otherWho) == $before[$otherWho], $e);
    $t('… the statements are Bluehost-safe (no DELIMITER, no procedure, no IF NOT EXISTS inside ALTER; R34), and nothing is deleted or dropped',
        !preg_match('/\bDELIMITER\b|\bPROCEDURE\b|ALTER TABLE[^;]*IF NOT EXISTS|\bDELETE\b|\bDROP\b|\bTRUNCATE\b/i', preg_replace('/^--.*$/m', '', $sql)));
    // Undo on the page (for a day): the draft is back, and a second run doesn't discard it again
    $u = TicketIntake::undo($pdo, $three[0], 'Jason');
    $t('… Undo on the draft (TicketIntake::undo) puts it back as a draft', $state($three[0]) === 'draft' && str_contains($u, 'Undone'), $u);
    $runMig();
    $t('… and a later run leaves a draft someone brought back alone', $state($three[0]) === 'draft');
    // Undo by the file's own statement: the other two exactly as they were
    preg_match('/^--\s+(UPDATE control_ticket_drafts d JOIN pipeline_1136_drafts_discarded.*;)\s*$/m', $sql, $um);
    $t('… its Undo is written in the file', isset($um[1]));
    if (isset($um[1])) { $pdo->exec(rtrim($um[1], ';'));
        $t('… and the Undo puts the discarded ones back exactly as they were, touching nothing else', $draft($three[1]) == $before[$three[1]] && $draft($three[2]) == $before[$three[2]] && $state($three[0]) === 'draft' && $draft($gone) == $before[$gone] && $draft($queued) == $before[$queued],
            [$draft($three[1]), $before[$three[1]]]); }
    // the backup table is live's own on staging (staging-tables.php), as help_g1_answered is
    $st = (string) @file_get_contents("$S/app/lib/staging-tables.php");
    $t('… its backup table is classed in staging-tables.php', str_contains($st, "'pipeline_1136_drafts_discarded'"));
}

// 11. the catch-up (the CEO, 2026-12-11): session drafts held under the old rule are settled by tier; duplicates discarded; Tier 5 and a person's drafts stay
$pdo->exec("UPDATE control_ticket_drafts SET state = 'discarded' WHERE state = 'draft' AND uid = 0 AND intent <> 'rules'");   // a clean bench
$held = fn (string $title, string $words, string $type = 'issue', string $who = 'Builder (session_H)', int $uid = 0) => TicketIntake::start($pdo, $title, $type, $words, $who, $uid, '', $uid === 0);
$hRule = $held('Swap the emoji on the alarms row', 'On /admin/config/alarms the row shows an emoji; it should be the brand icon instead.');   // a rule conflict, Tier 2
$hTerr = $held('Fix app/lib/QuickBooksPay.php rounding', 'On /admin/backoffice/money the rounding in app/lib/QuickBooksPay.php is wrong; it should round half up instead.');
$pdo->exec("UPDATE control_ticket_drafts SET tier = 5, pm_tier = 5 WHERE id = $hTerr");   // as the old rules stored a territory
$hDup = $held('Tidy the history words', $plain);   // the same title as open ticket $t1
$hFive = $held('Rule: sessions name their lane', 'Change 0180 so sessions name their lane.', 'rules');
$hMine = $held('The Founder is still talking this through', $plain, 'issue', 'Jason', 7);
$hFresh = $held('A draft a move is settling right now', $plain);
$pdo->exec("UPDATE control_ticket_drafts SET updated_at = updated_at - INTERVAL 10 MINUTE WHERE id IN ($hRule, $hTerr, $hDup, $hFive, $hMine)");
$mineBefore = $draft($hMine); $fiveBefore = $draft($hFive);
$lines = TicketIntake::catchUp($pdo);
$t('catch-up: a held Tier 2 draft with a conflict is queued by its tier', $draft($hRule)['state'] === 'queued' && $tasksOf('Swap the emoji on the alarms row') === 1, $lines);
$TT = GaugeTasks::task($pdo, (int) $draft($hTerr)['task_id']);
$t('… a territory draft stored as Tier 5 by the old rules is planned again, queued at Tier 4 and held for its executive', $draft($hTerr)['state'] === 'queued' && (int) ($TT['tier'] ?? 0) === 4 && !preg_grep('/Tier 5|Founder/', QueueDispatch::scope($pdo, $TT)), $lines);
$t('… the ticket keeps its opener; the logbook says the catch-up queued it', ($TT['who'] ?? '') === 'Builder (session_H)' && $logHas('Ticket draft #' . $hTerr . ' queued by the catch-up for drafts held under the old rule (#1136) (Tier 4,%'), $TT['who'] ?? null);
$t('… a duplicate of an open ticket is discarded with its reason, and no second ticket is made', $draft($hDup)['state'] === 'discarded' && str_contains((string) $draft($hDup)['last_act'], 'already task #' . $t1) && $tasksOf('Tidy the history words') === 1, $draft($hDup)['last_act']);
TicketIntake::undo($pdo, $hDup, 'Jason');
$t('… and its Undo brings it back', $draft($hDup)['state'] === 'draft'); TicketIntake::discard($pdo, $hDup, 'Jason');
$t('… a Tier 5 draft stays for the Founder, untouched', $draft($hFive) == $fiveBefore);
$t('… a person\'s own conversation draft (the Founder\'s) is never touched', $draft($hMine) == $mineBefore);
$t('… a draft a move is still settling (fresh) is left for that move', $draft($hFresh)['state'] === 'draft');
$n1 = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn(); $l2 = TicketIntake::catchUp($pdo);
$t('… safe twice: a second run settles nothing more', $l2 === [] && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn() === $n1, $l2);
$hBad = $held('A draft that can\'t be queued', $plain); $pdo->exec("UPDATE control_ticket_drafts SET updated_at = updated_at - INTERVAL 10 MINUTE, gauge = 'nonsense' WHERE id = $hBad");
$l3 = TicketIntake::catchUp($pdo); $l4 = TicketIntake::catchUp($pdo);
$t('… one that can\'t be queued is left a draft, its reason on it, and isn\'t tried again every run', $draft($hBad)['state'] === 'draft' && str_starts_with((string) $draft($hBad)['last_act'], 'Catch-up couldn\'t queue it') && count($l3) === 1 && $l4 === [], [$l3, $l4, $draft($hBad)['last_act']]);
$t('the drain runs the catch-up (QueueDispatch::drain)', str_contains((string) file_get_contents("$S/app/lib/QueueDispatch.php"), 'TicketIntake::catchUp($pdo)'));
$pdo->exec("UPDATE control_ticket_drafts SET updated_at = updated_at - INTERVAL 10 MINUTE WHERE id = $hFresh"); QueueDispatch::drain($pdo);
$t('… and through the drain the waiting draft is queued', $draft($hFresh)['state'] === 'queued');

// 10. words stay true: the code's own comments describe the new rule
$src = (string) file_get_contents("$S/app/lib/TicketIntake.php"); $gsrc = (string) file_get_contents("$S/app/lib/GaugeTasks.php");
$t('TicketIntake no longer says "anything else stays here … for the Founder"', !str_contains($src, 'anything else stays here under New tickets for the Founder') && str_contains($src, 'queue move 7899'));
$t('GaugeTasks\' session-way comments say only Tier 5 waits', !str_contains($gsrc, 'Tier 1–2 with nothing to check is queued and dispatched; anything') && str_contains($gsrc, 'only Tier 5 waits under New tickets for the Founder'));
foreach (['TicketIntake'] as $f) { $o = []; exec('php -l ' . escapeshellarg("$S/app/lib/$f.php") . ' 2>&1', $o, $rc); $t("$f.php parses", $rc === 0, $o); }
$t('PHP 8.0 only: no readonly, enum, never, first-class callable or new in an initializer in TicketIntake.php', !preg_match('/\breadonly\b|^\s*enum\s+\w+|\):\s*never\b|\w\(\.\.\.\)|=\s*new\s+\w+\([^)]*\)\s*[,)]\s*\{/m', $src));

exec('rm -rf ' . escapeshellarg($S));
echo "\nintake-tier5: $ok passed, $bad failed\n"; exit($bad ? 1 : 0);
