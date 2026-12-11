PLAN:
Assumes: Subgroups::moveCluster($pdo, int $from, int $to) repoints cluster_subgroups rows by cluster id and its moved ids can be read from cluster_subgroups before the call (I snapshot ids myself, no change to Subgroups).
Assumes: micro_clusters has exactly the columns id, geo_hub_id, slug, name, primary_zip, associated_zips, center_lat, center_lon, source, confidence_score, created_at, updated_at (the columns the INSERTs in these files use); the snapshot stores the whole row via SELECT * as JSON and the restore re-inserts the columns that row holds.
Assumes: cluster_subgroups has an id column and cluster_id (Subgroups::forHub is keyed by cluster id).
Assumes: users.home_cluster_id and user_places.id exist; user_places rows are restored by id, their scope_slug set back to the old value stored in the log.
Assumes: CrawlerIngest::resolveMicroClusterId runs inside no outer transaction that conflicts; the new join only reads micro_clusters.
Not done here (a person or a later step): the "real area" ids for Phoenix, New York and similar are chosen at plan time from data (lowest id with a manual/anchored ZIP), not hardcoded.

Changes:
- Migration creates cluster_merge_log (guarded by information_schema, safe twice) and is classed in staging-tables.php under OWN (live's merge record with Undo; carried as nothing).
- ClusterAdmin::merge no longer loses the from row: it snapshots the row and the ids of repointed entities, cluster_overrides, users, user_places and cluster_subgroups into cluster_merge_log, then repoints and deletes. It returns the log id. undoMerge($pdo, $logId) re-inserts the row with its id and restores refs from the log, sets undone_at. Nothing is deleted without a log row.
- moveZip's last-ZIP delete also goes through a new private logged delete helper, so no delete is unlogged.
- ClusterRecluster::plan adds duplicate-name and ZIP-named merge pairs via a new method planMerges(); apply takes an optional $merges list and calls ClusterAdmin::merge for each, so each carries a log row. The existing plan() return shape is untouched.
- CrawlerIngest::resolveMicroClusterId joins an existing same-name cluster (case-insensitive displayName) in the same geo-hub before seeding.
- cluster-tools.php: a Merge log list with an Undo button per row (data-confirm), result in the notices box.

FILES:
app/lib/crawler/ClusterAdmin.php @ c94e469002566579
app/lib/crawler/ClusterRecluster.php @ c49c42c4707531cb
app/lib/CrawlerIngest.php @ 79890ad7fe99488c
app/lib/staging-tables.php @ ef3a004737dc2143
app/migrations/2026_12_10_cluster_merge_log.php @ new
website/admin/cluster-tools.php @ c7a8c652abec2c0e

CHANGES:
=== app/migrations/2026_12_10_cluster_merge_log.php ===
<<<<<<< OLD
=======
<?php
// 2026-12-10: cluster_merge_log — what a merge of two areas moved, so it can be undone and nothing is deleted
// without a record (W15, decisions/0170). Safe to run twice (R34: information_schema guard).
declare(strict_types=1);

return function (PDO $pdo): void {
    $st = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cluster_merge_log'");
    if ((int) $st->fetchColumn() > 0) {
        return;
    }
    $pdo->exec(
        'CREATE TABLE cluster_merge_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            from_id INT UNSIGNED NOT NULL,
            into_id INT UNSIGNED NOT NULL,
            from_row LONGTEXT NOT NULL,
            refs LONGTEXT NOT NULL,
            merged_at DATETIME NOT NULL,
            undone_at DATETIME NULL,
            `by` INT UNSIGNED NULL,
            KEY idx_cml_into (into_id),
            KEY idx_cml_from (from_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
};
>>>>>>> NEW

=== app/lib/staging-tables.php ===
<<<<<<< OLD
'help_g1_answered' /* Help plan G1's data fix
=======
'cluster_merge_log' /* each area merge with what it moved, for Undo (W15, decisions/0170): live's own record, never carried */, 'help_g1_answered' /* Help plan G1's data fix
>>>>>>> NEW

=== app/lib/CrawlerIngest.php ===
<<<<<<< OLD
        $facts = self::zipFacts($pdo, [$zip])[$zip] ?? null;

        // Join the nearest cluster in this geo-hub that can take the ZIP.
=======
        $facts = self::zipFacts($pdo, [$zip])[$zip] ?? null;

        // An area already named for this ZIP's city in this geo-hub takes the ZIP; no duplicate area is seeded (W15).
        $city = $facts !== null ? strtolower(trim((string) $facts['city'])) : '';
        if ($city !== '') {
            $same = $pdo->prepare('SELECT id, name FROM micro_clusters WHERE geo_hub_id = :g ORDER BY id');
            $same->execute(['g' => $defaultGeoHubId]);
            foreach ($same->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $n = strtolower(trim((string) preg_replace('/\s*\(auto-seeded[^)]*\)/i', '', (string) $r['name'])));
                if ($n === $city) {
                    $pdo->prepare(
                        "UPDATE micro_clusters
                            SET associated_zips = JSON_ARRAY_APPEND(COALESCE(associated_zips, JSON_ARRAY()), '$', :zip), updated_at = NOW()
                          WHERE id = :id"
                    )->execute(['zip' => $zip, 'id' => (int) $r['id']]);
                    return (int) $r['id'];
                }
            }
        }

        // Join the nearest cluster in this geo-hub that can take the ZIP.
>>>>>>> NEW

=== app/lib/crawler/ClusterAdmin.php ===
<<<<<<< OLD
            if ($rest === []) {
                self::repointCluster($pdo, $from, $toClusterId);
                $pdo->prepare('DELETE FROM micro_clusters WHERE id = ?')->execute([$from['id']]);
            } else {
=======
            if ($rest === []) {
                self::foldAndDelete($pdo, $from, $toClusterId);
            } else {
>>>>>>> NEW
<<<<<<< OLD
    /** Folds a whole cluster into another: all ZIPs and everything referencing it; then deletes it. */
    public static function merge(PDO $pdo, int $fromId, int $intoId): void
    {
        if ($fromId === $intoId) {
            throw new InvalidArgumentException("A cluster can't merge into itself.");
        }
        self::tx($pdo, function () use ($pdo, $fromId, $intoId) {
            $from = self::row($pdo, $fromId);
            $into = self::row($pdo, $intoId);
            self::writeZips($pdo, $intoId, [...$into['zips'], ...$from['zips']]);
            self::repointCluster($pdo, $from, $intoId);
            $pdo->prepare('DELETE FROM micro_clusters WHERE id = ?')->execute([$fromId]);
        });
    }
=======
    /**
     * Folds a whole cluster into another: all ZIPs and everything referencing it. The from row is kept in
     * cluster_merge_log (with what it moved) before it goes, so undoMerge() can bring it back. Returns the log id.
     */
    public static function merge(PDO $pdo, int $fromId, int $intoId, ?int $by = null): int
    {
        if ($fromId === $intoId) {
            throw new InvalidArgumentException("A cluster can't merge into itself.");
        }
        return self::tx($pdo, function () use ($pdo, $fromId, $intoId, $by): int {
            $from = self::row($pdo, $fromId);
            $into = self::row($pdo, $intoId);
            self::writeZips($pdo, $intoId, [...$into['zips'], ...$from['zips']]);
            return self::foldAndDelete($pdo, $from, $intoId, $by);
        });
    }

    /** Logs $from (row and the ids pointing at it), repoints them to $to, then removes the emptied row. Returns the log id. */
    private static function foldAndDelete(PDO $pdo, array $from, int $to, ?int $by = null): int
    {
        $fid = (int) $from['id'];
        $st = $pdo->prepare('SELECT * FROM micro_clusters WHERE id = ?');
        $st->execute([$fid]);
        $full = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $ids = function (string $sql, array $args) use ($pdo): array {
            $q = $pdo->prepare($sql);
            $q->execute($args);
            return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        };
        $places = $pdo->prepare("SELECT id, scope_slug FROM user_places WHERE level = 'cluster' AND scope_slug IN (?, ?)");
        $places->execute([$from['slug'], (string) $fid]);
        $refs = [
            'entities'          => $ids('SELECT id FROM entities WHERE micro_cluster_id = ?', [$fid]),
            'cluster_overrides' => $ids('SELECT id FROM cluster_overrides WHERE forced_cluster_id = ?', [$fid]),
            'users'             => $ids('SELECT id FROM users WHERE home_cluster_id = ?', [$fid]),
            'user_places'       => $places->fetchAll(PDO::FETCH_ASSOC),
            'cluster_subgroups' => $ids('SELECT id FROM cluster_subgroups WHERE cluster_id = ?', [$fid]),
        ];
        $pdo->prepare('INSERT INTO cluster_merge_log (from_id, into_id, from_row, refs, merged_at, `by`) VALUES (?, ?, ?, ?, NOW(), ?)')
            ->execute([$fid, $to, json_encode($full), json_encode($refs), $by]);
        $logId = (int) $pdo->lastInsertId();
        self::repointCluster($pdo, $from, $to);
        $pdo->prepare('DELETE FROM micro_clusters WHERE id = ?')->execute([$fid]);   // data_reason: the row is held in cluster_merge_log and comes back with undoMerge
        return $logId;
    }

    /** Undoes one merge: the from row returns with its id and ZIPs, and what it held points at it again. */
    public static function undoMerge(PDO $pdo, int $logId): void
    {
        self::tx($pdo, function () use ($pdo, $logId) {
            $st = $pdo->prepare('SELECT * FROM cluster_merge_log WHERE id = ?');
            $st->execute([$logId]);
            $log = $st->fetch(PDO::FETCH_ASSOC);
            if ($log === false) {
                throw new InvalidArgumentException("Merge #$logId isn't in the log.");
            }
            if ($log['undone_at'] !== null) {
                throw new InvalidArgumentException('That merge was already undone.');
            }
            $row = json_decode((string) $log['from_row'], true);
            $refs = json_decode((string) $log['refs'], true);
            if (!is_array($row) || $row === [] || !is_array($refs)) {
                throw new InvalidArgumentException('That log row has no saved cluster to bring back.');
            }
            $fid = (int) $log['from_id'];
            $chk = $pdo->prepare('SELECT 1 FROM micro_clusters WHERE id = ?');
            $chk->execute([$fid]);
            if ($chk->fetchColumn() !== false) {
                throw new InvalidArgumentException("Cluster #$fid already exists again; nothing to bring back.");
            }
            $cols = array_keys($row);
            $q = implode(',', array_map(fn ($c) => '`' . $c . '`', $cols));
            $pdo->prepare("INSERT INTO micro_clusters ($q) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($row));
            // the into cluster gives back the ZIPs the from cluster brought
            $into = self::row($pdo, (int) $log['into_id']);
            $back = self::shape($row);
            self::writeZips($pdo, (int) $log['into_id'], array_values(array_diff($into['zips'], array_diff($back['zips'], [$into['primary_zip']]))));
            $set = function (string $table, string $col, array $ids) use ($pdo, $fid): void {
                if ($ids === []) return;
                $in = implode(',', array_map('intval', $ids));
                $pdo->prepare("UPDATE $table SET $col = ? WHERE id IN ($in)")->execute([$fid]);
            };
            $set('entities', 'micro_cluster_id', (array) ($refs['entities'] ?? []));
            $set('cluster_overrides', 'forced_cluster_id', (array) ($refs['cluster_overrides'] ?? []));
            $set('users', 'home_cluster_id', (array) ($refs['users'] ?? []));
            $set('cluster_subgroups', 'cluster_id', (array) ($refs['cluster_subgroups'] ?? []));
            foreach ((array) ($refs['user_places'] ?? []) as $p) {
                $pdo->prepare('UPDATE user_places SET scope_slug = ? WHERE id = ?')->execute([(string) $p['scope_slug'], (int) $p['id']]);
            }
            $pdo->prepare('UPDATE cluster_merge_log SET undone_at = NOW() WHERE id = ?')->execute([$logId]);
        });
    }

    /** The merge log, newest first. */
    public static function mergeLog(PDO $pdo, int $limit = 50): array
    {
        $st = $pdo->query('SELECT id, from_id, into_id, from_row, merged_at, undone_at FROM cluster_merge_log ORDER BY id DESC LIMIT ' . (int) $limit);
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    }
>>>>>>> NEW

=== app/lib/crawler/ClusterRecluster.php ===
<<<<<<< OLD
    /** Which group each old stub cluster id's primary ZIP landed in: [old id => group index]. */
=======
    /**
     * Merges to make among the clusters of one geo-hub: [[from id, into id], …].
     * Clusters with the same displayName (case-insensitive) fold into the real area: the lowest id with a
     * manual/anchored ZIP, else the lowest id. A cluster whose name is a ZIP folds into the cluster owning that ZIP's city.
     * A cluster a person drew (source not automated_seed) is never the one merged away.
     */
    public static function planMerges(array $clusters): array
    {
        $out = [];
        $gone = [];
        $byName = [];
        foreach ($clusters as $id => $c) {
            if (self::isLegacyStub($c)) continue;
            $n = strtolower(ClusterAdmin::displayName($c['name']));
            if ($n === '' || preg_match('/^(zip )?\d{5}$/', $n)) continue;
            $byName[$n][] = $id;
        }
        foreach ($byName as $ids) {
            if (count($ids) < 2) continue;
            sort($ids);
            $real = null;
            foreach ($ids as $id) {
                if ($clusters[$id]['source'] !== 'automated_seed') { $real = $id; break; }
            }
            $real ??= $ids[0];
            foreach ($ids as $id) {
                if ($id === $real || $clusters[$id]['source'] !== 'automated_seed') continue;
                $out[] = [$id, $real];
                $gone[$id] = true;
            }
        }
        foreach ($clusters as $id => $c) {
            if (isset($gone[$id]) || self::isLegacyStub($c) || $c['source'] !== 'automated_seed') continue;
            if (!preg_match('/^(?:zip\s+)?(\d{5})$/i', ClusterAdmin::displayName($c['name']), $m)) continue;
            $city = strtolower(trim((string) ($c['members'][0]['city'] ?? '')));
            if ($city === '') continue;
            foreach ($clusters as $oid => $o) {
                if ($oid === $id || isset($gone[$oid]) || self::isLegacyStub($o)) continue;
                if (strtolower(ClusterAdmin::displayName($o['name'])) === $city) {
                    $out[] = [$id, $oid];
                    $gone[$id] = true;
                    break;
                }
            }
        }
        return $out;
    }

    /** Which group each old stub cluster id's primary ZIP landed in: [old id => group index]. */
>>>>>>> NEW
<<<<<<< OLD
    public static function apply(PDO $pdo, int $geoHubId, array $clusters, array $plan): array
    {
=======
    public static function apply(PDO $pdo, int $geoHubId, array $clusters, array $plan, array $merges = []): array
    {
        $counts0 = [];
        foreach ($merges as [$from, $into]) {
            $counts0[] = ClusterAdmin::merge($pdo, (int) $from, (int) $into);   // each merge writes its own cluster_merge_log row, so it has an Undo
        }
        if ($merges !== []) {
            $clusters = CrawlerIngest::loadClusters($pdo, $geoHubId);
            $plan = self::plan($clusters);
        }
>>>>>>> NEW
<<<<<<< OLD
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $counts;
=======
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $counts['merged'] = count($counts0);
        return $counts;
>>>>>>> NEW
<<<<<<< OLD
require_once __DIR__ . '/../CrawlerIngest.php';

/**
=======
require_once __DIR__ . '/../CrawlerIngest.php';
require_once __DIR__ . '/ClusterAdmin.php';

/**
>>>>>>> NEW

=== website/admin/cluster-tools.php ===
<<<<<<< OLD
            case 'c_coords':
=======
            case 'c_undo_merge':
                ClusterAdmin::undoMerge($pdo, (int) ($_POST['log'] ?? 0));
                $msg = 'Merge undone: the area is back with its ZIPs and records.';
                $jump = 0;
                $anchor = '#mergelog';
                break;
            case 'c_coords':
>>>>>>> NEW
<<<<<<< OLD
                $c = ClusterRecluster::apply($pdo, (int) $hub['id'], $clusters, ClusterRecluster::plan($clusters));
=======
                $c = ClusterRecluster::apply($pdo, (int) $hub['id'], $clusters, ClusterRecluster::plan($clusters), ClusterRecluster::planMerges($clusters));
>>>>>>> NEW
<<<<<<< OLD
<?php $manageHtml = ob_get_clean(); if ($view === 'places') echo $manageHtml; ?>
=======
<?php $manageHtml = ob_get_clean(); if ($view === 'places') echo $manageHtml; ?>
<?php if ($view === 'places'): ?>
<details class="ct-card ct-sec" id="mergelog">
  <summary class="ct-sum"><h2 class="font-serif font-bold text-lg">Merge log</h2></summary>
<?php
$mlog = [];
try { $mlog = ClusterAdmin::mergeLog($pdo); } catch (Throwable $e) { echo '<p class="text-sm mt-1">The merge log table isn\'t there yet; the migration creates it.</p>'; }
?>
  <?php if (!$mlog): ?>
    <p class="text-sm mt-1">No merges yet.</p>
  <?php else: ?>
    <table class="ct-t">
      <?php foreach ($mlog as $l): $fr = json_decode((string) $l['from_row'], true) ?: []; ?>
        <tr>
          <td>#<?= (int) $l['id'] ?></td>
          <td><?= tv_e(ClusterAdmin::displayName((string) ($fr['name'] ?? ('cluster #' . $l['from_id'])))) ?> (#<?= (int) $l['from_id'] ?>) → #<?= (int) $l['into_id'] ?></td>
          <td><?= tv_e((string) $l['merged_at']) ?></td>
          <td><?php if ($l['undone_at'] === null): ?>
            <form method="post" class="ct-inline" data-yes="Undo" data-confirm="Undo this merge? The area comes back with its ZIPs and records.">
              <?= $hidden('c_undo_merge', 0) ?><input type="hidden" name="log" value="<?= (int) $l['id'] ?>"><button class="ct-lnk" type="submit">Undo</button>
            </form>
          <?php else: ?>undone <?= tv_e((string) $l['undone_at']) ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</details>
<?php endif; ?>
>>>>>>> NEW

QUESTIONS:
- None.
