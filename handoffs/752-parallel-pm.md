# #752: parallel PM delivery runs (Builder, 2026-12-17)

Jason's direction (2026-12-17 ~12:20 UTC, #2035 move 16154): every ticket handled fast, none unattended, 339 open → zero. His gate for
parallel runs ("2 clean hours") was met ~12:40 UTC. #752's earlier scope (decisions/0179 order 1, `deliveries/releases-parallel.json`,
withdrawn as release #372) is replaced by this build.

## What shipped
- **Site** (`app/lib/DecidingPm.php`, zip `parallel-pm-752.zip`): `kick()` asks up to N delivery runs at once (`slots()`, N=3, the setting
  `queue.py pm 2035 parallel:<1-5>`, Undo: the same with the old N). `going()` counts runs on GitHub's list plus asks too recent to be listed
  (run ids only grow: each ask keeps the highest id seen). Triage stays one run at a time. `fallBack()` drops N to 1, recorded on #2035 and
  #752, on a write collision (`PM collision (#752): …` from lock.py, or a delivery send.py refused on *another* pm-run's claim) or two run
  failures within an hour (`runFailed()` from the run's end record); `restore()` brings N back after 2 clean hours.
- **Workflow** (`.github/workflows/pm-run.yml`): a deliver run's concurrency group is its own (`pm-run-deliver-<run id>`), triage keeps
  `pm-run`. The read job takes `do-groups` candidates (6× the groups wanted) and `tools/pm-run/lock.py take` keeps the first free one(s); the
  end job frees the lock.
- **Lock** (`tools/pm-run/lock.py`, `releases/pm-locks.json` on main): compare-and-swap on main (as checkout.py's claims): a group is taken
  only if no other live run's lock names one of its tickets or scope files (the add-only FAQ excepted). A lock ends with its run, when
  GitHub says the run completed, or after 200 minutes.
- **Releases** from parallel runs need nothing new: the site takes inbox zips one at a time under `tv_rel_git`'s lock and StagingPublish
  publishes in order; each keeps its own before/after and Done-when gates. The faq.md merge #752 first asked for is moot: since #2035 r3d
  each FAQ entry is its own file, and checkout.SHARED never claims it.

## Tests
- `tools/pm-run/test_lock_752.py` (real git, three runs racing: three different tickets; overlap skipped; plans locked too).
- `tools/deciding-pm-tests/parallel_752_db.php` (MariaDB, the live mirror's lib: 35/35). The older one-run tests (claims_2067, r3f, r3g,
  landing_2061) now set N=1 first: they are the fallback's behaviour.

## What the system learned
- A workflow-level `concurrency: group: pm-run` silently made "one run at a time" a property of GitHub, not of the site: any parallel ask
  would have been queued and the older pending one cancelled. Parallelism needs both sides changed together, the workflow first.
- Locks that matter across runners belong on main by compare-and-swap (one commit per take, a lost push re-reads), never in a run's own
  files: the read job's `taken()` check only saw other runs *after* their deliver job recorded, too late for runs asked together.
- RUN_END needs a 6+ digit run id: a test with short ids never reaches `outcome()`.
- Throughput before (from main's queue moves, 07–12 UTC): ~8.6 tickets delivered an hour on ~8 deliver runs an hour, one at a time.

## Outcome (2026-12-17 13:41 UTC)
- Release #682 (parallel-pm-752.zip) Live 13:17 UTC, byte-checked (sync f6f296a); the lock ran on main from 12:38 (`releases/pm-locks.json`).
  pm-run reached 2 at once (13:25), not 3: triage work pre-empts deliveries in `DecidingPm::work()`.
- The CEO set the parallel runs back to N=1 (move 16402; the senior CEO's condition: first-time-right ≥70% over 2 hours before N>1).
  The brief from the senior CEO (12:19 UTC) said ship with N=1; #682 shipped with N=3 as the default. The setting is
  `queue.py pm 2035 parallel:<n>`.
- #2102 (#752 r2: one triage run beside up to N-1 deliveries) is parked as written: nothing sent (send.py refused on #2067 r2k's
  claim on DecidingPm.php; no zip reached the inbox, no claims held). Its code and test are in `handoffs/752-r2-parked.patch`,
  built on live DecidingPm as of Sync 13:30 UTC; rebase it after r2k → r4 → r3 land.
- Throughput before: ~8.6 tickets delivered an hour (07–12 UTC). After: not measured. N=3 ran only ~20 minutes, mostly behind triage.

## What the system learned (part 2)
- A session holding its ticket blocks the Tier 4 review call for its own release: #682 sat held on staging 12:43–13:15, and its
  release-review call (752-261217131501) started only after `queue.py free 752`. A session's release needs its ticket freed (or
  the review path has to cover a held ticket) once it's on staging.
- A setting that changes how much runs at once should ship off (N=1), with a separate recorded move to turn it on.
- Triage first, else deliver (`work()`) means any parallel delivery setting has almost no effect while new tickets keep arriving.
