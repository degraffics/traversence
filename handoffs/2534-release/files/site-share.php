<?php
// /api/site-share.php — #2534: how much of the work the site does (decisions/0184 §8's note, move 22459; app/lib/SiteShare.php).
//   GET ?hours=24   → the queue's share over the window: {hours, since_utc, site, session, all, pct, words, tickets: [{id, ticket_no, status, machinery, site, session, all, pct}]}
//   GET ?ids=1,2,3  → per ticket: {tickets: {id: {site, session, all, pct, words}}}
// Read-only. Staff with Back-Office (Access::canOpen('backoffice')), the same audience as the support queue's page and /api/support.php.
// The session manager's check-in reads ?hours=1 through live-read.yml as the test Executive.
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/SiteShare.php';

header('Cache-Control: no-store');
$me = Auth::currentUser();
if (!$me) Response::error('Sign in with your staff login.', 401, 'unauthenticated');
Response::requireMethod('GET');
if (!class_exists('Access')) require_once __DIR__ . '/../../app/admin/Access.php';
require_once __DIR__ . '/../../app/lib/Workspaces.php';
if (!Access::canOpen('backoffice')) Response::error('Your department doesn\'t work in Back-Office.', 403, 'not_allowed');
$pdo = Database::connection();
try {
    $ids = trim((string) ($_GET['ids'] ?? ''));
    if ($ids !== '') {
        $list = array_slice(array_filter(array_map('intval', explode(',', $ids)), fn ($i) => $i > 0), 0, 200);
        $out = [];
        foreach (SiteShare::forTickets($pdo, $list) as $id => $s) $out[$id] = $s + ['words' => SiteShare::words($s)];
        Response::json(['ok' => true, 'tickets' => $out]);
    }
    Response::json(['ok' => true] + SiteShare::summary($pdo, (int) ($_GET['hours'] ?? 24)));
} catch (Throwable $x) {
    SiteShare::ticketEvent($pdo, 'the endpoint', $x);
    Response::error('The share couldn\'t be read just now: try again in a minute, or ask the Project Manager on the support queue.', 500, 'unavailable');
}
