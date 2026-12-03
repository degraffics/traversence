<?php
// No CSRF token on purpose (R07): nothing in the request decides anything; it only makes the site read main sooner, as releases-pull.php.
// /api/queue-pull.php — the Work queue shows what each session is doing, within a minute (the CEO's ticket of 2026-12-02, on
// Jason's question of ~14:35 UTC). The docs repo's workflow (.github/workflows/queue-ping.yml) calls this as soon as a session's
// move lands in releases/queue-moves.json on main, and every 10 minutes besides; the site reads that file from main and applies
// each move not applied yet (GaugeTasks::fromGit: a ticket made, taken, its release named, a stage, given back). Like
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
Response::success(['lines' => $lines]);
