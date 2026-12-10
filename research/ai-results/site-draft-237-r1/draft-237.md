PLAN:
- app/lib/Staging.php: rename the private `viewer()` to a public `viewing()`, with the checks unchanged. `guard()` calls `viewing()`, so its behaviour is unchanged.
- website/api/stg-csp.php: after the `Staging::here()` / POST check, send 401 with `X-Tv-Stg-Gate: endpoint` and exit when `!Staging::viewing()`. This runs before the body is read and before `StagingGate::record`.
- Assumes: Staging::viewer is called only from Staging::guard (it was private). I was not given the rest of the repo, so a caller outside Staging.php would break on the rename.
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
        if (!self::viewer()) {
=======
        if (!self::viewing()) {
>>>>>>> NEW
<<<<<<< OLD
    /** Has the viewer given the staging password? Apache checks it first (REMOTE_USER); this checks it again for PHP pages. */
    private static function viewer(): bool
=======
    /** Has the viewer given the staging password? Apache checks it first (REMOTE_USER); this checks it again for PHP pages and for endpoints that skip guard() (stg-csp.php). */
    public static function viewing(): bool
>>>>>>> NEW
