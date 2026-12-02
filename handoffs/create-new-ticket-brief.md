# Brief: "Create new ticket" (the founder intake on Development → Work queue), for a fresh Builder session

Written by the pipeline-pause Builder (session_01CXLi5j43PSRGLytBL5HLWv), 2026-12-02 ~20:45 UTC. The CEO's order, Jason's
direction of ~20:15 UTC, came to this session near its hand-off limit ("hand off before 200k"), so it's handed over here rather
than started. Nothing is claimed or built for it yet.

## The order (the CEO, 2026-12-02 20:40 UTC, quoting Jason's direction as the ruling)
Build "Create new ticket", the PM-backed founder intake on Development → Work queue. It goes live once its system and automated
checks pass: the Founder's OK is given for this ticket only, so it needs no review stop.
0. **Ticket first.** The ADR manager checks it ("already set" or "open", with sources; R3, R20). Seed it with queue.py. Suggested
   title: "Create new ticket: founder intake with four intents, reference uploads and a draft preview before anything is queued".
   The CEO found no existing ticket in the task-seed items or the decisions.
   Today's live code: `sync-app/admin/control-console.php:1752-1790`, "Add a task", with Jason's four fields of 2026-11-24.
   Extend it in place (R3).
1. **Claim first.** Claim every file, function or entry, and the migration (checkout.py) before writing anything. No `--change`
   may overlap an active claim, including #383's (pipeline-pause: Releases.php, BeforeAfter.php::advance,
   StagingPublish.php::start, sections.php::tv_admin_mod_releases and tv_admin_staging_mirror, admin-releases.js,
   releases_tick.php). The FAQ entry stays in the release's own file until publish.
2. **Guardrails.** Nothing outside the manifests: no new sidebar item and no orphan page (R14). Uploads go through
   tv-upload.js → upload.php → Uploads.php with a new target in upload-targets.php (R31). Nothing touches money.
3. **Behaviour:**
   (a) "Add a task" is renamed "Create new ticket".
   (b) Four intents: ADR / Vision / Rules; New Ideas; Fixing or Finding Issues; Asking for a Report.
   (c) .md or document files are uploaded as reference data, each stored as an artifact linked to the draft or ticket. Any
       conflict with existing rules, ADRs or active check-out claims is shown.
   (d) An editable Draft Ticket / Plan Preview: the inferred tier, scope and boundaries, needs and checks, and "Done when".
       Nothing is queued or claimed until Jason presses approve. Every step has an Undo and a way back (R23, R24, R26). Check
       the page at 390.
4. **Checks:** its tests, zipcheck.py, the R34 migration check, and the lock and guardrail checks. Then a normal release (no
   review stop). Once it's live: the sync, the byte check, the ticket moved to Confirmation, the claims checked in.
   **Staging conflict:** until 0179's order 1 (parallel releases) is live, there is one release at a time (R10). #383 holds
   staging, waiting for Jason's PASS. Build and test now; if staging is still held when the build is ready, tell the CEO
   (session_01CXLi5iCdnq53AU3mLSTS9w). Don't route around it.
   Report to the CEO, briefly: the claims, files added and changed, the check and zipcheck results, and the live
   confirmation with the byte check.

## What this session learned that saves time
- Mirror: sparse-clone `degraffics/traverse-3way-sync` with `--filter=blob:none --sparse`. `git grep` over it is slow (each
  blob is fetched): use `git ls-tree -r HEAD --name-only` and `git show HEAD:<path> | grep`.
- Test bench: `apt-get install -y mariadb-server`, then start `mysqld_safe`, then add user t/t. Copy `sync-app/lib` and
  `admin/` into a scratch `app/`, put the build on top, then run the suite (see tools/pipeline-pause-tests/pause.php and
  tools/task-seed-tests/seed12.php for the patterns; DocsRepo::$fake stands in for GitHub when TV_TEST is set).
- send.py: pass the zip's absolute path. A migration whose quoted text holds the words UPDATE or DELETE needs a "data_reason".
  zipcheck can read a page function's lines as a nearby function's: claim the one it names.
- A stale pending delivery record (releases-parallel, release #372, withdrew itself) blocks Releases.php and faq.md. Pass
  `--allow-pending releases-parallel` and give the reason in the note.
