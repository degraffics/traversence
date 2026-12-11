PLAN:
This draft is blocked: the brief requires the ticket's own tests and sub-steps, but the files I was given are not enough for a correct change. Details under QUESTIONS.

FILES:
(none)

CHANGES:
(none)

QUESTIONS:
- A correct `ClusterAdmin::merge`/`undoMerge` snapshot needs the live column lists of `cluster_overrides`, `user_places`, `users` and `cluster_subgroups`, and the `Subgroups::moveCluster` source (not given: it moves `cluster_subgroups` rows, and Undo must restore exactly those ids). Please supply `app/lib/crawler/Subgroups.php` (the `moveCluster` function, plus its table/column names) so the repointed `cluster_subgroups` row ids can be logged and restored byte for byte.
- `CrawlerIngest::resolveMicroClusterId` needs to know whether `micro_clusters` has any unique key beyond `(geo_hub_id, slug)` that the name-join insert could hit (the ZIP-in-JSON update is safe). Assumes: `uq_micro_clusters_geo_hub_slug` is the only one.
