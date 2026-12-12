PLAN:
- app/lib/Staging.php: keep the private `viewer()` exactly as it is (guard() still calls it) and add a public `viewing()` that returns `self::viewer()`. Nothing is removed or renamed, so the zip check finds no drop (R3). (Amended 2026-12-12 by the escalation session for #237: the first form renamed viewer(), and send.py's zip check refused it as a drop, call 237-261211152503.)
- website/api/stg-csp.php: after the `Staging::here()` / POST check, send 401 with `X-Tv-Stg-Gate: endpoint` and exit when `!Staging::viewing()`. This runs before the body is read and before `StagingGate::record`.
- Assumes: the guard's other Basic-auth path is unaffected; a 401 here carries no `WWW-Authenticate` header because the browser already holds credentials for this origin, so no prompt is needed (a report post is not interactive).
- Not covered: the test under tools/staging-tests/ is added by the apply session, as the ticket says.

FILES:
website/api/stg-csp.php @ 0d0fed27a10fa282
app/lib/Staging.php @ 5b9ec74cc7d910f2

CHANGES:
=== website/api/stg-csp.php ===
<<<<<<< OLD
if (!Staging::here() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(404); exit; }
=======
if (!Staging::here() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(404); exit; }
// Only a request that passed staging's viewing password may write the held ledger (a launch-gate review of Held stays trustworthy).
if (!Staging::viewing()) { http_response_code(401); header('X-Tv-Stg-Gate: endpoint'); exit; }
>>>>>>> NEW

=== app/lib/Staging.php ===
<<<<<<< OLD
    /** Has the viewer given the staging password? Apache checks it first (REMOTE_USER); this checks it again for PHP pages. */
    private static function viewer(): bool
=======
    /** Has the viewer given the staging password? For endpoints that skip guard() (stg-csp.php): the same checks as viewer(). */
    public static function viewing(): bool
    {
        return self::viewer();
    }

    /** Has the viewer given the staging password? Apache checks it first (REMOTE_USER); this checks it again for PHP pages. */
    private static function viewer(): bool
>>>>>>> NEW
