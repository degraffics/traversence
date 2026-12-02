# releases-parallel: releases in parallel (order 1 of Jason's direction, 2026-12-02)

decisions/0179's note of 2026-12-02, order 1: several releases on staging at once, published in order; a file that moved
on live is rebased or refused loudly, never silently. Ticket: "A passed after-look verdict isn't acted on (#351, #353
stuck at staged)".

**What was wrong.** `Releases::autoPublish` set a passed release to `vetted`, then `publish()` threw "Changed on the
live site since this release was built" (an earlier release of the same line had gone live with the same file), and the
catch only returned a line to the job: nothing on the record, no email, no ticket (#351, #353, #355).

**What changed (`build/app/lib/Releases.php`).**
- `"built_on": ["<zip name>", …]` in release.json, kept as the setting `on:<id>` when the build is taken (`fromGitLocked`).
- `autoPublish`: built on a release still on its way: it waits (`waits:<id>`, said once on its record); built on one that
  was withdrawn, rolled back or turned off: `refused()`. After a publish, `waiting()` publishes the ones that waited.
- `publish()`: a moved file is accepted only when live's copy is the very file (sha) of a live release it is built on;
  `live_was` becomes that copy and the record says "Rebased on release #N". Any other move throws as before.
- `refused()`: the record, `alert()` and an Audit ticket `rel-refused:<id>` for the IT Manager, once.
- `tick()` calls `waiting()`.

**Tier 4 (IT Manager's lane), recorded here:** the release pipeline's own code. It only narrows when a moved file is
accepted (the built-on release's very copy) and adds a wait; no check is skipped, nothing publishes that didn't pass.

**Not in this release (labelled):** W6 of `handoffs/adr-manager/delay-2026-12-02.md` (the site adding a release's FAQ entries to the live `faq.md` at publish, so the zip needn't carry the whole file): the playbook says it is built with order 1; it is NOT in this build and is the Builder's next step on this ticket. Until then a release whose `faq.md` is stacked on another's names it in `built_on` and is rebased. Also: `send.py` doesn't write `built_on` by itself; a session names it in release.json
when its zip is stacked on one still on its way (the `--allow-pending` list is the same names). The before and after
looks still run one release at a time per look (order 2 removes them where no page is touched).

**Test:** `php tools/piece3-tests/parallel.php <a copy of app/ in a folder of its own>` (20). It makes and drops its own
database `lv_parallel`; never the bench's lv_main.
