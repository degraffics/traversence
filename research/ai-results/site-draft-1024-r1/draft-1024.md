PLAN:
This draft cannot be given as code yet: the two files it must create or edit most (the migration and the cluster_subgroups table's shape) depend on facts I cannot see.

Assumes: Subgroups::moveCluster (app/lib/crawler/Subgroups.php) DELETEs the from-cluster's sub-groups whose name the target already has, then repoints the rest. So a faithful Undo cannot restore those deleted rows from the refs alone. The log must snapshot the full cluster_subgroups rows of the from-cluster (all columns) before moveCluster runs.
Assumes: Subgroups::forHub returns rows with an `id` per sub-group. I need the full cluster_subgroups column list to snapshot and re-insert it, and it is not given.
Assumes: the micro_clusters columns beyond those ClusterAdmin::row reads (center_lat, center_lon, source, confidence_score, created_at, updated_at) are all the table has. The from_row JSON snapshot is `SELECT *`, so the migration needs no column list. The re-insert needs the real column list, which is read from the snapshot's keys at run time.
Assumes: the migration runner's file convention (what a migration file returns or calls) is not shown, and no existing migration file was given as a model. I cannot write a correct R11/R34 migration without it.

QUESTIONS:
- Show one existing file from app/migrations/ (e.g. the latest information_schema-guarded one) so the new migration matches the runner's contract (function name, return value, how it receives the PDO).
- Give the cluster_subgroups schema (columns, unique keys), so that undoMerge can restore the rows moveCluster dropped for a name clash without a duplicate-key error.
