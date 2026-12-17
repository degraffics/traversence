<?php
// website/api/stg-csp.php — staging's Content Security Policy reports (decisions/0165 §1): what a page on staging tried to
// load and the policy blocked, kept in the held ledger (kind csp) so a third-party script that would track or report out
// shows in Held. Staging only; on live it's not there (404). Nothing is sent anywhere.
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/Staging.php';
if (!Staging::here() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(404); exit; }
// Only a request that passed staging's viewing password may write the held ledger (a launch-gate review of Held stays trustworthy).
if (!Staging::viewing()) { http_response_code(401); header('X-Tv-Stg-Gate: endpoint'); exit; }
require_once __DIR__ . '/../../app/lib/StagingGate.php';
// #2142: each page reports what it blocked itself, its addresses wrapped past ModSecurity (Staging::cspReporter()); the
// browser's own report-uri body was refused with a 406 before it got here. StagingGate::cspReport() reads both.
$r = StagingGate::cspReport((string) file_get_contents('php://input', false, null, 0, 20000));
if ($r !== null) {
    [$blocked, $page, $dir] = $r;
    StagingGate::record('csp', StagingGate::serviceOf($blocked), $blocked, 'Blocked on ' . $page . ' (' . $dir . ')', '', 'not allowed to load on staging (its Content Security Policy)');
}
http_response_code(204);
