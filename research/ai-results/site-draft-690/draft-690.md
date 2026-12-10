PLAN:
Cannot produce a correct change set from the files given; blocking facts are under QUESTIONS.

- The brief needs a merge-log table (ClusterAdmin::merge snapshots into it, undoMerge restores from it). The brief names that table's migration as a follow-up, so its name, columns, and the classing in app/lib/staging-tables.php (R14) are not decided anywhere I can see, and neither the migration nor staging-tables.php is among the files I may change.
- Assumes: ClusterAdmin::merge, undoMerge and the new merge log must exist before the cluster-tools.php Undo list and CrawlerIngest::resolveMicroClusterId changes can be built against it. Assumes: the Subgroups table (Subgroups::moveCluster) moves are also part of "refs" to snapshot, but Subgroups.php is not given, so its row shape for restore is unknown.
- ClusterRecluster::plan() has no notion of the ten "Albuquerque" clusters or "1A"; they are not legacy stubs (isLegacyStub requires slug cluster-auto-NNNNN), so what plan() should merge them into (the real area's cluster id/slug) is data I cannot see.
- CrawlerIngest::resolveMicroClusterId already checks ZIP coverage before inserting; the missing check is by name/town, which needs a rule for what "same area" means.

FILES:

CHANGES:

QUESTIONS:
- What is the merge-log table's name and columns (e.g. one row per merge holding the from-cluster row as JSON and the repointed ref ids per table), and does the migration (with its staging-tables.php class) ship in this release or the follow-up? Without it, merge()/undoMerge() cannot be written against a real table.
- Which cluster is the "real area" for the ten "Albuquerque" clusters and for 1A (an id or slug), and by what rule should plan() recognise them (name match "Albuquerque" in the same geo-hub, or explicit ids)?
- For CrawlerIngest, should "an existing cluster covering the ZIP/name" match on the ZIP's city equalling a cluster's displayName in the same geo-hub (case-insensitive), joining that cluster instead of seeding a new one?
