<?php
// No CSRF token on purpose (R07): nothing in the request decides anything; it only makes the site read main now, as queue-pull.php.
// /api/founder-pull.php — the Founder's messages reach him within minutes of their merge (ticket #2283, Jason 2026-12-18: "Never
// got the push"; R38: events, not timers). The docs repo's workflow (.github/workflows/founder-ping.yml) calls this when a push
// lands releases/batch.json on main; the site reads that file from main as it is this moment (DocsRepo::now) and sends each
// message not sent yet, once, to the Founder alone by the site's email and push (FounderMail → Notify). The request carries
// nothing that decides what is sent, so anyone calling it can only make the site look sooner. At most once every 20 seconds.
// A send that fails becomes a ticket event with its next step (FounderMail::report). Never on staging.
//   POST (no body)  -> {ok, lines: [...]}   429 when it looked under 20 seconds ago
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/Staging.php';
header('Cache-Control: no-store');
if (Staging::here()) { http_response_code(404); exit; }
Response::requireMethod('POST');
require_once __DIR__ . '/../../app/lib/FounderMail.php';
$f = dirname(__DIR__, 2) . '/app/storage/founder-pull-at';
if (is_file($f) && time() - (int) @filemtime($f) < 20) Response::error('Looked under 20 seconds ago: the next look takes it.', 429, 'too_soon');
@touch($f);
$pdo = Database::connection();
try { $lines = FounderMail::onPush($pdo); }
catch (Throwable $x) {
    FounderMail::$failed['onPush'] = 'the look in git stopped: ' . mb_substr($x->getMessage(), 0, 200);
    $lines = FounderMail::report($pdo);
    Response::error('The look in git stopped: ' . mb_substr($x->getMessage(), 0, 200), 500, 'failed', ['lines' => $lines]);
}
Response::success(['lines' => $lines]);
