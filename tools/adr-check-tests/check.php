<?php
// tools/adr-check-tests/check.php: the ADR check by the system (Jason, 2026-12-03, the overhaul's R3; Work ticket #187) on a
// real MariaDB, with the live app and this build over it, against a fake GitHub (the decisions' register and two decisions'
// own words). No AI key, so a real conflict the index can't settle goes to the ADR manager ($0).
//   php check.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database adr_test)
// Answers worded "already set: <source>" or "open: <what>"; the code index first (the register, the decisions' words, the
// FAQ with faq.php's anchors, the rules); a named decision that doesn't stand, or several sources, is a real conflict; Tier
// 4–5 and territories go to the ADR manager; the answer shows first among the plan's conflicts and in its Needs; once queued
// it is recorded on the ticket (kind decision) and the ADR manager's question holds it at Planning until answered, when its
// scope gate runs again at once; an AI answer for the same words and sources is reused, never asked twice; both ways in.
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php check.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/AdrCheck.php")) { fwrite(STDERR, "usage: php check.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/adr-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website/js", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS adr_test'); $root->exec('CREATE DATABASE adr_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=adr_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };

$index = "| Num | Title | Status | Replaced by | Notes |\n|---|---|---|---|---|\n"
    . "| 0110 | [0110: Where each table lives](0110-tables.md) | Replaced | 0165 | 0 |\n"
    . "| 0127 | [0127: One uploader for every file](0127-uploads.md) | Accepted |  | 0 |\n"
    . "| 0165 | [0165: Staging is live in safe mode](0165-staging.md) | Accepted |  | 0 |\n"
    . "| 0179 | [0179: Work queue tickets and the release batch](0179-batch.md) | Accepted |  | 0 |\n"
    . "| 0183 | [0183: Gallery photo captions](0183-captions.md) | Accepted |  | 0 |\n"
    . "| 0184 | [0184: Gallery photo captions for members](0184-captions-members.md) | Accepted |  | 0 |\n";
$bodies = ['0127-uploads.md' => "# 0127\nEvery upload goes through tv-upload.js to upload.php and Uploads.php; every file input opens the Gallery.",
    '0179-batch.md' => "# 0179\nWork queue tickets are batched for the Founder's OK; rule 2 lets a proved low-risk release go alone.\n\n> **Note (2026-12-03):** The IT Manager (11) is retired under V12, the roster of record; not on standby.\n> Read it to the end.\n\n> **Note (2026-11-01):** An older note."];
$reads = 0;
DocsRepo::$fake = function ($m, $url, $json) use ($index, $bodies, &$reads) {
    if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, '{"claims":[]}'];
    if ($m === 'GET' && str_ends_with($url, '/decisions/index.md')) return [200, $index];
    foreach ($bodies as $f => $b) if ($m === 'GET' && str_ends_with($url, '/decisions/' . $f)) { $reads++; return [200, $b]; }
    return [404, '{"message":"Not Found"}'];
};
$r = new ReflectionClass('DocsRepo'); if ($r->hasMethod('dir')) { $mm = $r->getMethod('dir'); $mm->setAccessible(true); foreach (glob($mm->invoke(null) . '/*.txt') ?: [] as $f) @unlink($f); }
$pdo = Database::connection();
foreach (['2026-12-02_ticket_intake.sql', '2026-12-03_ticket_thread.sql'] as $mf) {
    $p = is_file("$build/app/migrations/$mf") ? "$build/app/migrations/$mf" : (is_file("$app/migrations/$mf") ? "$app/migrations/$mf" : (is_file($h = __DIR__ . "/../../handoffs/create-new-ticket/build/app/migrations/$mf") ? $h : __DIR__ . "/../../handoffs/create-new-ticket-afix/build/app/migrations/$mf"));
    foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', (string) file_get_contents($p))))) as $q) $pdo->exec($q);
}
require_once "$S/app/lib/TicketIntake.php"; require_once "$S/app/lib/QueueDispatch.php"; require_once "$S/app/lib/AdrCheck.php";
TicketIntake::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
$check = fn (string $what, string $words, int $tier = 2, string $area = '', array $prev = []) => AdrCheck::run($pdo, ['what' => $what, 'why' => $words], $what . "\n" . $words, [], $tier, $area, $prev);

// 1. the code index's answers
$c = $check('Batch rule for low-risk releases', 'Follow decisions/0179 for the batch.');
$t('it names a standing decision: "already set: 0179 (…), decisions/0179-batch.md", by the code index', $c['answer'] === 'set' && str_starts_with($c['line'], 'already set: 0179 (Work queue tickets and the release batch), decisions/0179-batch.md') && $c['by'] === 'code');
$t('a decision\'s newest dated note is cited in the answer (R20: read notes to the end)', str_contains($c['line'], 'latest note 2026-12-03: Note (2026-12-03): The IT Manager (11) is retired under V12'));
$c = $check('Quokka xylophone zebra telescope', 'Something nobody has thought of.');
$t('nothing set covers it: "open: nothing set covers …", a Suggest a change decided by its tier (R3a)', $c['answer'] === 'open' && str_starts_with($c['line'], 'open: nothing set covers "Quokka xylophone zebra telescope"') && str_contains($c['line'], 'R3a'));
$faq = AdrCheck::faq(); $q = null; foreach ($faq as $x) if ($x['q'] === 'I\'m on the Traversence team. Why is a ticket that changes a page held for its design review?') $q = $x;
$c = $check('Held design', 'It should say why.');
$t('one FAQ answer covers it: "already set: \"<question>\", faq.md#<faq.php\'s anchor>"', $q && $c['answer'] === 'set' && str_contains($c['line'], 'faq.md#' . $q['id']) && $q['id'] === 'i-m-on-the-traversence-team-why-is-a-ticket-that-changes-a-p');
$c = $check('Move tables back to where each table lives', 'As 0110 says.');
$t('a named decision that is replaced: a real conflict; no AI here, so the ADR manager is asked, saying why', $c['answer'] === 'ask' && str_contains($c['why'], '0110 is replaced by 0165') && str_starts_with($c['line'], 'for the ADR manager: '));
$c = $check('Gallery photo captions', 'Captions under photos in the gallery.');
$t('two sources cover it equally: the site can\'t tell which, so the ADR manager is asked, naming both', $c['answer'] === 'ask' && str_contains($c['why'], '0183') && str_contains($c['why'], '0184'));
$c = $check('Refund button for orders', 'Refund an order.', 4, 'money');
$t('Tier 4 or a territory: the ADR manager checks it (R20), with what the site found', $c['answer'] === 'ask' && str_contains($c['why'], 'Tier 4') && str_contains($c['why'], 'the ADR manager checks it'));
$c = $check('Rule on pricing', 'A Founder ruling.', 5);
$t('Tier 5: the ADR manager checks it', $c['answer'] === 'ask' && str_contains($c['why'], 'Tier 5'));
$k = $check('Gallery photo captions', 'Captions under photos in the gallery.')['key'];
$c = $check('Gallery photo captions', 'Captions under photos in the gallery.', 2, '', ['answer' => 'set', 'line' => 'already set: 0184 (…)', 'by' => 'ai', 'src' => ['decisions/0184-captions-members.md'], 'why' => '', 'key' => $k]);
$t('an AI answer for the same words and sources stands: never asked twice', $c['by'] === 'ai' && $c['line'] === 'already set: 0184 (…)');
$c = $check('Gallery photo captions', 'Captions under photos in the gallery.', 2, '', ['answer' => 'set', 'line' => 'x', 'by' => 'ai', 'src' => [], 'why' => '', 'key' => 'other']);
$t('… but not for other words or sources', $c['answer'] === 'ask');
$n = $reads; $check('Upload one file through the uploader', 'One uploader.'); $check('Upload one file through the uploader', 'One uploader.');
$t('a decision\'s own words are read from GitHub once and kept (R36, R38)', $reads - $n <= 1);
$t('the AI is asked only within the cap: TicketIntake\'s own feature and day limit', str_contains((string) file_get_contents("$S/app/lib/AdrCheck.php"), 'AiClient::allow($pdo, TicketIntake::AI_FEATURE)') && str_contains((string) file_get_contents("$S/app/lib/AdrCheck.php"), 'TicketIntake::AI_PER_DAY'));

// 2. in the plan (Create new ticket): first among the conflicts, and its Needs line
$d1 = TicketIntake::start($pdo, 'Batch rule for low-risk releases', 'issue', 'On /admin/config/control the batch should follow decisions/0179 instead of waiting.', 'Jason', 7, 'America/Chicago');
$D = TicketIntake::get($pdo, $d1); $cf = (array) $D['conflicts'];
$t('the plan shows the check first among its conflicts ("ADR check: already set: …")', ($cf[0]['kind'] ?? '') === 'check' && str_starts_with((string) $cf[0]['what'], 'ADR check: already set: 0179'));
$t('its Needs carry the answer, not "the ADR manager\'s check" to do', str_starts_with((string) $D['needs'], 'The ADR check (by the site): already set: 0179'));
[$tid] = TicketIntake::approve($pdo, $d1, 'Jason', 7, 'America/Chicago', true);
$recs = QueueDispatch::records($pdo, $tid); $dec = array_values(array_filter($recs, fn ($x) => $x['kind'] === 'decision' && $x['session'] === AdrCheck::BY));
$t('approved: the answer is recorded on the ticket (kind decision, by "system · ADR check")', $dec && str_contains((string) $dec[0]['body'], 'already set: 0179') && str_contains((string) $dec[0]['body'], 'code index'));
$t('… and no question for the ADR manager', !array_filter($recs, fn ($x) => $x['kind'] === 'question'));
$t('nothing is held for the check', !str_contains((string) GaugeTasks::task($pdo, $tid)['hold'], 'ADR manager'));

// 3. the ADR manager's turn: asked on the ticket, held at Planning until answered, then its gate runs again at once
$d2 = TicketIntake::start($pdo, 'Gallery photo captions', 'issue', 'On record #12 the captions should sit under photos instead of over them.', 'Jason', 7, 'America/Chicago');
$D = TicketIntake::get($pdo, $d2);
$t('the plan says it is for the ADR manager, and its Needs say it is asked on the ticket once queued', str_contains((string) ((array) $D['conflicts'])[0]['what'], 'for the ADR manager') && str_starts_with((string) $D['needs'], 'The ADR manager\'s check, asked on the ticket'));
[$tid2] = TicketIntake::approve($pdo, $d2, 'Jason', 7, 'America/Chicago', true);
$q = array_values(array_filter(QueueDispatch::records($pdo, $tid2), fn ($x) => $x['kind'] === 'question'));
$t('queued: the question is on the ticket for the ADR manager, with how to answer it', $q && str_starts_with((string) $q[0]['body'], 'For the ADR manager: ') && str_contains((string) $q[0]['body'], 'queue.py record ' . $tid2 . ' answer'));
$T = GaugeTasks::task($pdo, $tid2);
$t('it holds at Planning: "Still missing in its conversation: The ADR manager\'s check (asked on ticket #N)…"', (string) $T['stage'] === 'planning' && str_contains((string) $T['hold'], 'The ADR manager\'s check (asked on ticket #' . $tid2 . ')'));
QueueDispatch::record($pdo, $tid2, 'ADR manager (session_A)', 'answer', 'already set: 0184 (Gallery photo captions for members).');
$T = GaugeTasks::task($pdo, $tid2);
$t('answered: its scope gate ran again at once (no drain wait, R38) and the hold no longer names the check', !str_contains((string) $T['hold'], 'ADR manager') && ((string) $T['stage'] === 'building' || (string) $T['hold'] !== ''));
$t('… Building · ready to run when nothing else holds it', (string) $T['stage'] === 'building');

// 4. the session way: the same path, the same answer and record
[$tid3, $line] = TicketIntake::fromSession($pdo, ['what' => 'Batch rule for the release batch', 'type' => 'issue', 'words' => 'On /admin/config/control it should follow decisions/0179 instead.'], 'Builder (session_B)');
$dec3 = $tid3 ? array_values(array_filter(QueueDispatch::records($pdo, $tid3), fn ($x) => $x['kind'] === 'decision' && $x['session'] === AdrCheck::BY)) : [];
$t('the session way reaches the same conclusion: queued, the check recorded on its ticket', $tid3 > 0 && $dec3 && str_contains((string) $dec3[0]['body'], 'already set: 0179'));
$t('a ticket from before the check has no question and nothing new held', AdrCheck::waiting($pdo, 999999) === '');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
