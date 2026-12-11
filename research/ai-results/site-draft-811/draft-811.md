PLAN:
- ControlLedger::counts: add `listed` and `closed` to the 'updated' keys and `unmatched` to the 'refused' keys. `seen` is in no list, so it is never summed.
- OpenLoads::batch: outcomes become disjoint, one per row.
  - A row that resolves to a listing counts as `listed` only.
  - `staged` counts the new rows only; listed rows still stage their source but are not counted.
  - Rows dropped by ListingIdentity::fold count as `skipped` (before minus after fold), so seen = staged+listed+closed+skipped.
  - Stage the whole fold output as before, and count staged as the number of new ones among the staged and auto_imported results. Listed ones get `staged` removed from the count by their own total.
- places.php: the answer adds `unmatched` (results read minus matched), so matched+unmatched = results read. `closed` stays a note: the ledger's 'updated' keys don't include `closed`, because `closed` is already added to 'updated' in counts. A places answer would then double-count it. So the places answer will carry it as `closed_flagged` instead (a name counts() doesn't read).
- Refresh::complete and IdentityJobs::complete: add `updated` (1 when anything was filled, applied or staged, else 0) and `refused` (1 with `nothing_found`, else 0). Existing keys are kept.
- IdentityJobs::complete: `updated` is also 0 and `refused` 1 on the error and no-listing paths. The error path is one item received with an outcome of "stopped", so it counts as refused.
- Refresh::complete: the skipped path and the non-ok site paths get `refused`=1 (site not read). The archived description fill path gets `updated`=1.
- Refresh and IdentityJobs return arrays of different shapes, so each return site gets its own change.

Assumes: ListingIdentity::fold returns a list, so count($cands) after it is the number of distinct finds. Assumes: IntakeStager::stage returns 'staged' and 'auto_imported' lists, as the existing code reads them.

FILES:
app/lib/ControlLedger.php @ 245e87801f15ecd0
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/places.php @ caedf093fc8d298d
website/api/crawl/refresh.php @ a0d40cea84868ea3
app/lib/IdentityJobs.php @ 03840fcff6e18f0a
app/lib/crawler/Refresh.php @ 5488eac84c3e1b91

CHANGES:
=== app/lib/ControlLedger.php ===
<<<<<<< OLD
        'updated' => ['updated', 'filled', 'applied', 'refreshed', 'changed', 'merged'],
        'refused' => ['refused', 'already_known', 'skipped', 'rejected', 'dropped', 'junk', 'held', 'duplicates'],
=======
        // listed and closed: a loads row whose source joined an existing listing, or a closure signal against one (an update each)
        'updated' => ['updated', 'filled', 'applied', 'refreshed', 'changed', 'merged', 'listed', 'closed'],
        'refused' => ['refused', 'already_known', 'skipped', 'rejected', 'dropped', 'junk', 'held', 'duplicates', 'unmatched'],
>>>>>>> NEW

=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = ListingIdentity::fold($cands);
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        $touched = $touched ?? [];
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] = count($r['staged']) + count($r['auto_imported']);
=======
        $before = count($cands);
        $cands = ListingIdentity::fold($cands);
        $out['skipped'] += $before - count($cands);   // rows folded into another: one outcome each, so seen adds up
        $new = []; $touched = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11), but count as listed only
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] = max(0, count($r['staged']) + count($r['auto_imported']) - $out['listed']);
>>>>>>> NEW

=== website/api/crawl/places.php ===
<<<<<<< OLD
$matched = 0; $closed = 0;
=======
$matched = 0; $closed = 0; $read = 0;
>>>>>>> NEW
<<<<<<< OLD
foreach (array_slice((array) ($b['results'] ?? []), 0, 50) as $x) {
    $id = (int) ($x['id'] ?? 0);
=======
foreach (array_slice((array) ($b['results'] ?? []), 0, 50) as $x) {
    $read++;
    $id = (int) ($x['id'] ?? 0);
>>>>>>> NEW
<<<<<<< OLD
Response::json(['ok' => true, 'matched' => $matched, 'closed' => $closed]);
=======
// unmatched: results read but not matched (ids not found too); the 50 cap is counted with them, so matched + unmatched = results received.
// closed_flagged is a note (closures sent to Review), not an outcome
$unmatched = max(0, count((array) ($b['results'] ?? [])) - $matched);
Response::json(['ok' => true, 'matched' => $matched, 'unmatched' => $unmatched, 'closed_flagged' => $closed, 'closed' => $closed]);
>>>>>>> NEW

=== website/api/crawl/refresh.php ===
<<<<<<< OLD
    Response::json(['ok' => true] + Refresh::complete(
=======
    Response::json(['ok' => true] + Refresh::complete(
>>>>>>> NEW

=== app/lib/IdentityJobs.php ===
<<<<<<< OLD
                ->execute([date('Y-m-d H:i:s', time() + 6 * 3600), mb_substr('Stopped: ' . $error, 0, 300), $jobId]);
            return ['stored' => 0, 'applied' => [], 'waiting' => 0];
=======
                ->execute([date('Y-m-d H:i:s', time() + 6 * 3600), mb_substr('Stopped: ' . $error, 0, 300), $jobId]);
            return ['stored' => 0, 'applied' => [], 'waiting' => 0, 'updated' => 0, 'refused' => 1, 'reason' => 'stopped'];
>>>>>>> NEW
<<<<<<< OLD
        if (!$l) { $pdo->prepare('DELETE FROM ' . Database::t('identity_jobs') . ' WHERE id = ?')->execute([$jobId]); return ['stored' => 0, 'applied' => [], 'waiting' => 0]; }
=======
        if (!$l) { $pdo->prepare('DELETE FROM ' . Database::t('identity_jobs') . ' WHERE id = ?')->execute([$jobId]); return ['stored' => 0, 'applied' => [], 'waiting' => 0, 'updated' => 0, 'refused' => 1, 'reason' => 'listing gone']; }
>>>>>>> NEW
<<<<<<< OLD
        return ['stored' => $stored, 'applied' => $applied, 'waiting' => $waiting];
    }

    public static function evidenceOnly
=======
        $did = $stored > 0 || $applied;
        return ['stored' => $stored, 'applied' => $applied, 'waiting' => $waiting, 'updated' => $did ? 1 : 0, 'refused' => $did ? 0 : 1] + ($did ? [] : ['reason' => 'nothing found']);
    }

    public static function evidenceOnly
>>>>>>> NEW

=== app/lib/crawler/Refresh.php ===
<<<<<<< OLD
            return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => 'skipped'];
=======
            return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => 'skipped', 'updated' => 0, 'refused' => 1, 'reason' => 'not read this run'];
>>>>>>> NEW
<<<<<<< OLD
            return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => 'not read: its robots.txt asks us not to (held for a person)'];
=======
            return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => 'not read: its robots.txt asks us not to (held for a person)', 'updated' => 0, 'refused' => 1, 'reason' => 'robots.txt'];
>>>>>>> NEW
<<<<<<< OLD
                return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => $said . '; paused: its About held for Review'];
=======
                return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => $said . '; paused: its About held for Review', 'updated' => 1, 'refused' => 0];
>>>>>>> NEW
<<<<<<< OLD
                return ['filled' => ['description'], 'staged' => 0, 'auto_imported' => 0, 'site' => $said];
        }
        if ($status !== 'ok') return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => $said];
=======
                return ['filled' => ['description'], 'staged' => 0, 'auto_imported' => 0, 'site' => $said, 'updated' => 1, 'refused' => 0];
        }
        if ($status !== 'ok') return ['filled' => [], 'staged' => 0, 'auto_imported' => 0, 'site' => $said, 'updated' => 0, 'refused' => 1, 'reason' => 'site not read'];
>>>>>>> NEW
<<<<<<< OLD
        return ['filled' => $filled, 'staged' => $staged, 'auto_imported' => $auto, 'site' => $said];
    }

    /** What the website said, acted on
=======
        $did = $filled || $staged || $auto || $asked;
        return ['filled' => $filled, 'staged' => $staged, 'auto_imported' => $auto, 'site' => $said, 'updated' => $did ? 1 : 0, 'refused' => $did ? 0 : 1] + ($did ? [] : ['reason' => 'nothing found']);
    }

    /** What the website said, acted on
>>>>>>> NEW

QUESTIONS:
none
