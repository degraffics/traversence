PLAN:
Mirror the decisions (ADR) attach for repo docs, without a new module or page.
- GaugeTasks::ensure() adds control_gauge_task_docs (task_id, path, at, who, removed_at, removed_by); CREATE TABLE IF NOT EXISTS, so safe twice.
- GaugeTasks gets docs(), docOk(), docAttach(), docKeep(), docFind().
- The path allowlist is .md files under handoffs/, research/, design/ or decisions/, no "..", checked by regex, then DocsRepo::raw must return non-null. Attaching the same doc again stands, and each attach or detach writes a History line.
- docFind() searches a path list (max 15). The list is the paths of the task's attached docs plus the known decision files from decisions(). A full repo tree listing isn't given, so a path can also be typed in the find box, which becomes an exact-path candidate.
- api.php: qdoc, qdockeep and qdocfind join the qadr action list with the same who/tz handling.
- admin-control.js: docadd/docpick/docedit mirror adradd/adrpick/adredit.
- control-console.php: a Documents section beside Decisions on the task page, with data-peek-frame links to /admin/config/decisions?f=<path>.
- tools.php: the config/decisions page takes ?f=<path> and renders the allowlisted md read-only.

Assumes: DocsRepo::raw returns the raw md text or null. Assumes: the config/decisions page is rendered by a tv_admin_mod_decisions-style function outside the files given. That function and DocsRepo::html were not provided, so the ?f= view cannot be placed correctly.
Assumes: staging-tables.php classing of the new table (R14) is a one-line addition in app/lib/staging-tables.php, which I was not given.
Assumes: the limit of 15 should be a Thresholds setting; the existing adrfind uses a literal 15, so this mirrors it.

No changes are given, because the tools.php view and the staging class need files I wasn't given.

FILES:

CHANGES:

QUESTIONS:
- Which file renders the System Configuration → Decisions page (where ?d=<n> is handled)? tools.php only holds its list. Please carry that file and DocsRepo::html, so the read-only ?f=<path> view can be added.
- Please carry app/lib/staging-tables.php, so control_gauge_task_docs can be classed (R14); the zip check blocks an unclassed table.
