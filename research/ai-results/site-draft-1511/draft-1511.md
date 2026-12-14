PLAN:
- In IdentityJobs::complete, add `'seen' => count($found)` and `'kept' => $stored` to all three return arrays (error path, missing listing, normal), so ControlLedger::counts takes its {seen, kept} branch (stored = kept, refused = seen - kept, reason 'not kept'). Received then equals stored + refused for every call, including errors and vanished jobs.
- Old keys 'stored', 'applied', 'waiting' stay for the worker.
- Assumes: ControlLedger::counts is called on the merged answer that website/api/crawl/identity.php builds from complete()'s array, as the brief says; the 'seen'+'staged' branch is not triggered because no 'staged' key is present.
- Assumes: the endpoint's n_received is count($found) (the unsliced array), the same as 'seen' here.
- Known limit: the 'applied' array (a list of fact names) is no longer counted as stored, since the {seen,kept} branch returns before the generic COUNTS loop. This is intended by the brief.
- Not changed: ControlLedger, the endpoint, tests (the apply session adds them).

FILES:
app/lib/IdentityJobs.php @ 03840fcff6e18f0a

CHANGES:
=== app/lib/IdentityJobs.php ===
<<<<<<< OLD
                ->execute([date('Y-m-d H:i:s', time() + 6 * 3600), mb_substr('Stopped: ' . $error, 0, 300), $jobId]);
            return ['stored' => 0, 'applied' => [], 'waiting' => 0];
=======
                ->execute([date('Y-m-d H:i:s', time() + 6 * 3600), mb_substr('Stopped: ' . $error, 0, 300), $jobId]);
            return ['stored' => 0, 'applied' => [], 'waiting' => 0, 'seen' => count($found), 'kept' => 0];
>>>>>>> NEW
<<<<<<< OLD
$pdo->prepare('DELETE FROM ' . Database::t('identity_jobs') . ' WHERE id = ?')->execute([$jobId]); return ['stored' => 0, 'applied' => [], 'waiting' => 0]; }
=======
$pdo->prepare('DELETE FROM ' . Database::t('identity_jobs') . ' WHERE id = ?')->execute([$jobId]); return ['stored' => 0, 'applied' => [], 'waiting' => 0, 'seen' => count($found), 'kept' => 0]; }
>>>>>>> NEW
<<<<<<< OLD
        return ['stored' => $stored, 'applied' => $applied, 'waiting' => $waiting];
=======
        return ['stored' => $stored, 'applied' => $applied, 'waiting' => $waiting, 'seen' => count($found), 'kept' => $stored];
>>>>>>> NEW
