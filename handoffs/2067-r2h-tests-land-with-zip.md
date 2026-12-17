# #2067 r2h: a release's named test lands with its zip (hand-off, 2026-12-17)

Ticket #2067 (Builder). Tools only: `tools/pm-task/land.py`, `tools/page-audit/donewhen.py`, `.github/workflows/beforeafter.yml`.

## The cause (confirmed)
Releases #677 (ticket #614, `founder-mail-pace-614.zip`, run 50038089418) and #678 (ticket #193, `build193.zip`, run
50041789063) withdrew on staging with "no such test in the repo" for `tools/scheduler-tests/critical-lines.php` and
`tools/team-tests/tree-ruling.php`. Neither file is in any commit on any branch: both apply calls wrote the zip and the test
and committed nothing, and `land.py`'s G33 path (`commit_sent`, #1032) committed only the zip and its delivery record
(02eb1a6c6, cb28b2088). The tests died with the runner. Not a timing race: the brief's "branch lands after the run" was close,
but there was no branch at all.

## What changed
- `land.py` `sent_tests`: the new or changed files under `tools/*-tests/` in the job's working tree go into the same commit as
  the zip, so main holds the test before the site takes the zip and the staging look runs it (one copy, in main: R2). A test
  main changed meanwhile is refused with why, never guessed. Other untracked files stay out.
- `donewhen.py` `test_env`: a named test runs with no secret in its environment (names matching TOKEN, SECRET, PASSWORD,
  ACCOUNTS, KEY, AUTH, COOKIE, CREDENTIAL dropped; the local test database's own `tv` password kept).
- `beforeafter.yml`: the named tests run in their own step, without `CHECK_ACCOUNTS`, with the checkout's git credential taken
  out while they run (put back for the verdict's push), the mirror checked out with `persist-credentials: false`, and a local
  MariaDB service on the after look (as `pm-task.yml`'s), so a test that needs a database passes or fails on itself.
- Tests: `tools/pm-task/test_land.py` (27, two new: a sent zip lands with its tests in the same commit; a test main also
  changed is refused); `donewhen.run_tests` on both cases (a present test runs, clean env; a missing one says so);
  `tools/piece3-tests/donewhen-2067.test.mjs` 20 of 20.

## Not chosen
Reading the test from the release's own branch: there was no branch, and running a test from an unmerged branch inside a job
holding the check accounts runs unreviewed code with secrets.

## What the system learned
- "Landed" proved the zip was in main, not that everything the release's checks name was: a release is its zip plus the tests
  its Done when names, and they travel in one commit.
- A builder's test is unreviewed code: wherever the release check runs it, it gets no secret and no push credential.
- A missing named test at the look is a machinery miss, not the release's: with this fix it can only mean the builder never
  wrote it.

## Next
- #614 and #193 are at Planning in the Project Manager's lane; their re-take writes the test again beside the zip (land.py now
  carries it) and their next look passes or fails on the test itself.
