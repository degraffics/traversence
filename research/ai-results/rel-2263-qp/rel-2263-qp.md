FILE website/api/queue-pull.php
```php
<?php
// No CSRF token on purpose (R07): nothing in the request decides anything; it only makes the site read main sooner, as releases-pull.php.
// (#2283 r2: it also sends the Founder's new messages from releases/batch.json, FounderMail::onPush.)
// /api/queue-pull.php — the Work queue shows what each session is doing, within a minute (the CEO's ticket of 2026-12-02, on
// Jason's question of ~14:35 UTC). The docs repo's workflow (.github/workflows/queue-ping.yml) calls this as soon as a session's
// move lands in releases/queue-moves.json on main, and every 10 minutes besides; the site reads that file from main and applies
// each move not applied yet (GaugeTasks::fromGit: a ticket made, taken, its release named, a stage, given back), then reads the
// claims (a returned claim kicks the deciding PM, #2067 r2e-c) and the plan pool's state (#2067 r6). Like
// /api/releases-pull.php it needs no secret: nothing in the request decides anything, only what is on main, so anyone calling
// it can only make the site look sooner. At most once every 20 seconds. Never on staging.
//   POST (no body)  -> {ok, lines: [...]}   429 when it looked under 20 seconds ago
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/Staging.php';
header('Cache-Control: no-store');
if (Staging::here()) { http_response_code(404); exit; }
Response::requireMethod('POST');
require_once __DIR__ . '/../../app/lib/GaugeTasks.php';
$pdo = Database::connection();
$f = dirname(__DIR__, 2) . '/app/storage/queue-pull-at';
if (is_file($f) && time() - (int) @filemtime($f) < 20) Response::error('Looked under 20 seconds ago: the next look takes it.', 429, 'too_soon');
@touch($f);
try { $lines = GaugeTasks::fromGit($pdo); }
catch (Throwable $x) { error_log('queue-pull: ' . $x->getMessage()); Response::error('The look in git stopped: ' . mb_substr($x->getMessage(), 0, 200), 500, 'failed'); }
// #2263 r5f: the support queue's moves (releases/support-moves.json): a session's finished task, applied with its evidence or refused
// (the run log always says what this step did: the lines applied, or why it stopped, or that nothing was new)
try {
    require_once __DIR__ . '/../../app/lib/SupportRun.php';
    $sl = SupportRun::fromGit($pdo);
    $lines = array_merge($lines, $sl);
    if (!$sl) {
        try {
            $r = $pdo->query('SELECT COUNT(*), MAX(n) FROM support_moves_applied')->fetch(PDO::FETCH_NUM);
            $lines[] = 'Support moves: none new (' . (int) ($r[0] ?? 0) . ', highest n ' . (int) ($r[1] ?? 0) . ')';
        } catch (Throwable $y) { error_log('queue-pull support count: ' . $y->getMessage()); }
    }
}
catch (Throwable $x) {
    error_log('queue-pull support: ' . $x->getMessage());
    $msg = mb_substr($x->getMessage(), 0, 200);
    $lines[] = 'Support moves: stopped: ' . $msg;
    try {
        require_once __DIR__ . '/../../app/lib/SupportIntake.php';
        SupportIntake::receive('system', ['id' => 'queue-pull-support-' . date('Ymd'), 'what' => 'The site could not apply support moves', 'detail' => $msg . ' — find the cause in the server error log (queue-pull support) and fix it; the next ping retries the moves.', 'component' => 'support-queue'], $pdo);
    } catch (Throwable $y) { error_log('queue-pull support ticket: ' . $y->getMessage()); }
}
// #2067 r2e-c: a claim's return is an event (Jason's move 14097: an obstacle change triggers the PM): the claims are read fresh here, on
// queue-ping's check-in push, a run's end and its 10-minute look, and a returned claim kicks the deciding PM (DecidingPm::claimsChanged)
try { require_once __DIR__ . '/../../app/lib/DecidingPm.php'; $c = DecidingPm::claimsChanged($pdo); if ($c !== '') $lines[] = $c; }
catch (Throwable $x) { error_log('queue-pull claims: ' . $x->getMessage()); }
// #2067 r6 (decisions/0183 note 8): the plan pool's state as pm-run's calls found it (releases/plan-pool.json on main; its push pings here):
// while it is out, the site's own task calls wait too (UsageMeter::capacityWhy), and when it answers again the Delayed ones start
try { require_once __DIR__ . '/../../app/lib/UsageMeter.php'; $p = UsageMeter::readPlanPool($pdo); if ($p !== '') $lines[] = $p; }
catch (Throwable $x) { error_log('queue-pull plan pool: ' . $x->getMessage()); }
// #2283 r2 (Jason, 2026-12-18; the senior CEO: one ping route, not a second workflow): a push of releases/batch.json reaches the Founder
// within minutes. FounderMail reads main now and sends each new message once through Notify; a failed send is a ticket event (report).
try { require_once __DIR__ . '/../../app/lib/FounderMail.php'; foreach (FounderMail::onPush($pdo) as $l) $lines[] = $l; }
catch (Throwable $x) { FounderMail::$failed['onPush'] = 'the look in git stopped: ' . mb_substr($x->getMessage(), 0, 200); foreach (FounderMail::report($pdo) as $l) $lines[] = $l; }
Response::success(['lines' => $lines]);
```

FILE tools/support-tests/test_queue_pull_lines.php
```php
<?php
// Usage: php test_queue_pull_lines.php <root>/app   (the endpoint needs the whole app, so this checks the source text)
$app = $argv[1] ?? '';
$file = dirname(rtrim($app, '/\\')) . '/website/api/queue-pull.php';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'ok' : 'FAIL') . ' ' . $name . "\n"; if (!$ok) $fail = 1; }
$src = is_file($file) ? (string) file_get_contents($file) : '';
check('file found', $src !== '');
check('stopped line', strpos($src, "'Support moves: stopped: '") !== false);
check('none new line', strpos($src, "'Support moves: none new ('") !== false);
check('count/max select', strpos($src, 'SELECT COUNT(*), MAX(n) FROM support_moves_applied') !== false);
check('receive call', strpos($src, "SupportIntake::receive('system'") !== false);
check('ticket id', strpos($src, "'queue-pull-support-' . date('Ymd')") !== false);
check('component', strpos($src, "'component' => 'support-queue'") !== false);
$out = []; $code = 1;
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
check('php -l passes', $code === 0);
exit($fail);
```

RELEASE release.json
```json
{"ticket": 2263, "title": "Queue-pull always says what the support step did", "why": "Since 2026-12-18 21:01 UTC no support move was applied and the run log could not say why: a throw in SupportRun::fromGit was only error_logged and an empty result printed nothing. Now the JSON lines always carry 'Support moves: stopped: <message>' (with a ticket event) on a throw, or 'Support moves: none new (<rows>, highest n <max>)' when nothing was applied.", "scope": ["website/api/queue-pull.php"], "tests": ["tools/support-tests/test_queue_pull_lines.php"], "evidence": "The test checks the new source contains both lines, the count/max SELECT and the SupportIntake::receive call, and that php -l passes. It fails on the old file.", "proposals": "", "switch": ""}
```

RISKS: The test is a source-text check, so it does not run the endpoint; a runtime mistake would show only on the next ping. SupportIntake.php is required by path on the assumption that it lives in app/lib; if it is absent the ticket event is skipped (the failure still appears in the JSON line and error_log) and nothing else breaks. The support step's own failure never blocks the later claims, plan-pool and Founder-mail steps.
