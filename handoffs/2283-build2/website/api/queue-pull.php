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
try { require_once __DIR__ . '/../../app/lib/SupportRun.php'; $lines = array_merge($lines, SupportRun::fromGit($pdo)); }
catch (Throwable $x) { error_log('queue-pull support: ' . $x->getMessage()); }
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
