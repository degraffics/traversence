# #2397: a refused release says why (plan r3)

Ticket #2397 (move 21408; Jason, 2026-12-24: "Knowing why something fails is instrumental."). Builder: session_01CXLi5kHtrTfNEhexyV75W5.
Reviews of r1: CTO Go with conditions (move 21420: M1-M7, S1-S8); ADR manager Go with conditions (move 21421: A1-A8).
Reviews of r2: ADR manager No-go, six text fixes (move 21433: F1-F6); CTO Go with conditions (move 21434: N1, N2). r3 takes them all; each is cited where it lands.
Reviews of r3: CTO Go with one condition (move 21440: N3); ADR manager Go with one point (move 21441: G1). Both are written in below and checked at the Build gate.

This is a **"Suggest a change to #2383's `public()`"**, and it **widens a set rule** (A1). Set today: "logs carry file names and hashes only" (PM, move 21159);
headline, paths, counts and hashes (CTO's M7, move 21164). Added to the public list: reason code, release stem, session id, claim time,
function or constant name, line number, rule id and title, mirror short sha. Each is already public in `releases/checkouts.json`, `deliveries/` or
`audit.RULES`, except line numbers and names of functions no one has claimed. The CTO session confirms the wider list at Tier 4.

## What happened

Run 51675412936 refused PR #2886 (support-reply-step-2393.zip). Move 21400 said only "The zip check didn't pass (exit 1, 35 lines of output kept private)",
eight names and "Next: the builder fixes the zip". The cause was `zipcheck.others_pending`: donewhen-whole-2387.zip held a claim on `app/lib/SupportRun.php`.
The zip needed no fix; the PM had to choose an order (move 21401).

## What stays

- No file line, test output or diff in a public log, record or artifact.
- Every gate, check and exit code. The full text still prints where a session runs send.py or zipcheck.py.
- release_send.py's own refusals already say why in words, so they are unchanged and carry no code: `cmd_next`'s (handover pair, checks) and `cmd_land`'s (gates, a moved head, a swapped zip). The Done when covers
  what `send.py` and the zip check refuse, which is what move 21408 names (F5).
- `others_pending()` keeps its 3-part result (test_zipcheck_inflight.py pins it).

## Changes (tools only: nothing under app/, website/ or trvgo/, so no zip)

1. **`next_step.py`** stays the only home of Next steps (A3). It gains `BY_CODE`: code -> step, owner, time. Looked up by code, never by words in the text (M4: a path under
   `tools/` or holding "route" gets a playbook step today). Worded for a handover: "push to the branch", never "run send.py". Where the zip must be rebuilt it says the new
   sha needs new Build (and Tier 4) records.
2. **New `refusal_reasons.py`**: `CODES` (allowed fields and words), `add()`, `clean()`, `render()`.
   - `add()` appends a JSON line to the file named by env `TV_REFUSALS`; without it, nothing happens. It keeps 8 places for a code and 40 in all, and counts the rest by code (M6), so no code is lost to the cap.
   - `clean()` drops anything that isn't a known code with fields of the right shape. Any parse failure, `RecursionError` included, reads as no valid reason (M6).
   - No field is free text.
3. **`zipcheck.py`**: an `add()` beside each BLOCK. An in-flight reason carries the path only: `land` looks up every holder itself (N2) and would ignore a name sent to it. Codes: in-flight, claimed, unclaimed, stale-mirror, stale-copy, drop, broken-caller, new-failure, migration, service-lists, faq-file, ticket.
   A finding's msg, a lost line and an FAQ question are never passed. A dropped FAQ question is counted.
4. **`send.py`**: `refuse(msg, code, **fields)`, and a code for **`take_claims`' own exit** (M1: `claimed`). Fields (S4):

   | codes | fields |
   |---|---|
   | named-test, missing-tests, chain-test | test path (chain-test also a count) |
   | out-of-scope, runtime-paths, stale-base, removals, failure-no-ticket, not-site-path, not-add-only, data-reason, wrong-database | path (and line where known) |
   | map, rules | map path, the failing item's or rule's id, checked against the map or releases/rules.json |
   | base-not-provable, no-sync-time, no-scope, no-tests, no-map | none: nothing named, or no single file is the cause |
   | done-when, missing-evidence, switch, name-used, too-many-files, release-json, delivery-log, team-ticket | none: the code's words name the release.json field |

   **Each door reason gets its code where it is made** (N1): `package_gate.problems`, `map_problems` and `failure_problems` each `add()` their own, so one refusal at the door with several reasons gives
   several codes. Their returned text is unchanged. `base-not-provable` is separate from `stale-base`: its Next is a step the builder can do (G1), true before and after the stale-base ticket's fix:
   "The builder compares the zip's files between its base and the newest Sync on a full copy of the mirror, within the step's own time allowed. None changed: set the handover note to that Sync's time and push; the zip and its
   gate records stand. One changed: rebuild that file on the newest live copy."
   A `refuse()` with no code and nothing already added, an uncaught exception or any other non-zero exit is `unclassified`.
5. **`release_send.py`**
   - `TV_REFUSALS` is a temp file outside `ho/`, never uploaded (S3, A2). It is removed from the named tests' environment (`donewhen.test_env`), the chain test's (S3, A6) and
     `service_defs_check`'s php, which runs the zip's own service-defs.php (F4).
   - `cmd_send` cleans the reasons before writing the `refused` marker, because the `sent` artifact is public (A2). `send.txt` gets the same cleaned words.
   - **The headline leak is fixed** (M5): `HEADLINE` crosses line ends today, so a line starting "Refused" with no colon puts the next lines in the public log. The headline becomes one of a
     fixed list of phrases, or "refused".
   - The bare list of names goes: it named files that weren't the cause.
   - **`land` trusts nothing from the send job** (M7). Code and path only are taken from it, and the rest is looked up by main's code:
     - a path must be in the zip, the PR's head, main or the mirror (M2: the PR's own new test counts);
     - release, session and time are looked up where zipcheck looks (N2): main's `checkouts.json` and `deliveries/`, and delivery records on recently pushed branches, as they stood when send ran (its start time is
       in the marker, bounded by the run's own). The record says "since released" only when main's history shows that release. If nothing is found, it gives the code and path and says the holder could not be read back;
     - an identifier must be defined in the zip's or mirror's copy of that path; a base sha must be a mirror commit; line and count are bounded numbers.
   - **A field that can't be checked is left out; its code stays** (N3a). "Not classified" is only for a refusal with no known code. For `missing-tests` and `map`, where the file's absence is the reason, a path named in the zip's
     release.json or the ticket's Done when also counts (N3b). An item id counts when it is one map_check or rules_check can give, `kinds`, `map` and labels like `map.path` included (N3c).
   - The record stays under 3,000 characters with its Next whole; reasons beyond that read "and N more" (S7). It adds the command that shows the full text privately (M4): `zipcheck.py` for zip-check codes, the test's own
     command for a named test, `map_check.py` or `rules_check.py` for theirs. For the other door codes it says a session with the mirror reads it from `package_gate.problems`.
   - **Unclassified** (A4, S2): the record says "reason not classified", and `land` opens a ticket for the tool's missing code, never for the refused release: `queue.py new --gauge area:release --type issue`.
     The title is fixed words plus, at most, a function name found in main's send.py or zipcheck.py. It opens only when this refusal isn't recorded yet and no listed or pending ticket, at any stage, has that title.
   - **One command re-runs a failed test, through the check's own code** (added at Design, moves 21537 and 21546: shell steps copied into the record didn't match the check twice; the CTO's Go with
     conditions R1-R5, move 21548). `python3 tools/page-audit/donewhen.py tests --zip <zip> --mirror <mirror> --test <path>` (`--test` repeats):
     - **R1.** It is an option on the `tests` command `donewhen.py` already has, not a second runner. Its `--expected` use in `beforeafter.yml` keeps the same file, output and exit code.
     - **R2.** The chain-test comparison is only moved out of `send.py`'s `pipeline_check` (same folders, rules and words) into `donewhen.py`, so a session's command never loads `send.py`. `pipeline_check`
       stays and passes in `PIPELINE` and `E2E` (`test_r12_sends.py` replaces `send.E2E` and passes unedited). `test_db_config_test.py` reads `env = testdb.fill(os.environ)` in `send.py`'s text: it points at the new place.
     - **R3.** Both kinds of test run through `donewhen.test_env`, so no token reaches one. The chain test drops and recreates its database, so any `DB_HOST` that isn't loopback is refused, one already set included.
     - **R4.** It accepts only files under `tools/<area>-tests/` with a known ending, refuses to run in GitHub Actions (public logs), and prints once that the output must not go into a record.
     - **R5.** It gives the check's own answer: the layover choice comes from release.json's `map`; it says when `donewhen.py`, `layover.py` or `testdb.py` differ from main, and prints the mirror's Sync; "could not run
       here" is never shown as a pass; it says when the zip touches no pipeline file, and when a timed-out test gave no output.
     - **The ADR manager's C1-C6** (move 21570, Go with conditions):
       - **C1.** chain-test also carries check names. The marker keeps up to 8 check names, each looked up in main's file; the record shows four, then "and N more like these". `cmd_send` keeps a name only when its step and its name are each in the chain test's file on main; otherwise it writes
         "held back", never the text. `land` checks it again.
       - **C2.** Only `--test` is refused in GitHub Actions. The `--expected` use is tested with `GITHUB_ACTIONS=true` and gives the same file and exit code.
       - **C3.** `--test` writes no file; `--test` with `--out` or `--expected` is refused.
       - **C4.** The moved function uses `test_env` for `pipeline_check` too, so both give one answer. This is the only change to the door; in release-send.yml the database values are the same. A missing `DB_HOST` is
         refused as well as one that isn't loopback. If that refusal reaches `pipeline_check`, its code is chain-test/not-run.
       - **C5.** Integration map (0184 §3). Search terms "--test", "rerun", "re-run a", "run_one" over decisions/, tools/, .github/ and the playbook: no other command re-runs a refused release's test.
         - `donewhen.py tests`: read by beforeafter.yml:158, and by workflow_setup.py's rule that a job running it needs the test setup.
         - `run_tests` and `test_env`: send.py's guard and its chain test (`pipeline_check`), support_verify.py, beforeafter.yml and the rerun command. Changed for all of them: `TV_REFUSALS` is dropped, and so is every
           `GIT_CONFIG_*` variable. No workflow in .github sets one, so only a session's runs change. The `GIT_CONFIG_*` part is the second half of #2402 (move 21484).
         - `pipeline_check`: send.py, test_r12_sends.py, release_send_test.py, test_db_config_test.py.
         - `checkout.take()` returns 'parts' and `zip_review()` takes parts=: read by send.py's `take_claims` and zipcheck.py; checkout.py's own claim command and test_checkout.py are unchanged.
         - `failure_problems` (rules_check.py) adds its reasons: read by send.py.
         - `ticket_done_when` moved to donewhen.py: read by send.py, release_send.py and the rerun command; tools/pm-task/land.py has its own function of that name.
         - `release_send.PIPELINE`: now also read by donewhen.py's rerun command; gates_test.py keeps it equal to send.py's.
       - **C6.** Each rerun case sets or removes `GITHUB_ACTIONS` itself. The timeout case shortens the limit inside the suite only. The suite prints no output of the tests it runs, only its own PASS and FAIL lines.
     - **The chain test named as a release's own test** (move 21559): the command gives the named-test answer as well as the chain check's, each labelled, because the check runs that file both ways.
     - It marks each new check with the record's own words, "New failing check:", and prints the marked ones again as its last lines (moves 21557, 21559).
     - Words for the test that stopped before naming a check (moves 21555 to 21558): the line about live is left out, the last step opens "If the test stops without the zip too:", and the lead sentence
       ends "the way the release check does, with and without the zip:".
6. **`release-send.yml`**: the marker's `head -c 600` becomes 20,000. No new permission, step, secret or artifact.
7. Docs kept true: headers of release_send.py and the workflow, builder-playbook.md, tools/page-audit/README.md, handoffs/2383-build.md.

#2393 would read: "PR #2886 (support-reply-step-2393.zip) not sent: The zip check didn't pass (exit 1). in-flight: app/lib/SupportRun.php is held by donewhen-whole-2387
(session_01CXLi5jkxGNj998PySqXg77, since 2026-12-24 21:59 UTC). Next: the Project Manager says on this ticket which release goes first, within the step's own time allowed; the other rebuilds
on the live copy after its Sync. A push to the branch tries it again."

## The one-day artifact: left out, for the PM to accept

Move 21408 asks for the full output in a one-day run artifact; the PM's brief to the builder adds "if the ADR check allows it". The ADR check says No, already set: the workflow "must never print or
export mirror contents (the repo is public)" (move 21159; move 21150, condition 1). The rerun command replaces it. **The PM's Go needs to accept this by name.**

Accepted by the PM (move 21425).

## Integration map (A5; CTO's, move 21420)

| Changes | Read by | Handled |
|---|---|---|
| `public()` | cmd_send (log, send.txt, marker); door() (log, record); release_send_test | 5; the test that asserts the bare path list is rewritten (S1) |
| `refused` marker | release-send.yml, cmd_land | 5, 6 |
| `sent` marker, `refusal_key`, `recorded` | cmd_land, cmd_next (head prefix) | unchanged; a claim's time in the text can't cause a resend |
| `refuse()`, zipcheck's exits | sessions, pm-task.yml's agents, release_send | text and exit codes unchanged |
| record text | no_person.py ("Sent and merged" only), ticket history | unchanged for a sent release |

Search behind the new file (R3): `next_step.py` (steps from text, no facts), `package_gate.py` (text with fixed prefixes), `map_check`/`rules_check` (item ids), `land.py`. None holds a structured refusal.
Run on main and the live mirror (F3): "refusal_reason", "reason_code", "refusal code", "TV_REFUSALS", "structured reason", "unclassified", "not classified" over decisions/, tools/, .github/, handoffs/ and
sync-app, sync-storage, sync-trvgo. Nothing in decisions/, tools/ or .github/. Elsewhere only handoffs/control-board-plan/step3/03-cards.md ("not classified") and three word lists on the mirror ("unclassified").

## Tests: `tools/workflow-tests/refusal_reasons_test.py` (run by python3; the Done-when's tool)

- #2393 replayed on a small offline repo and mirror with #2387's real claim, through zipcheck.py, send.py, cmd_send and cmd_land (S6): the record names in-flight, the path, donewhen-whole-2387 and its
  session. The same with the claim released before land, and with a holder known only
  from a branch's delivery record.
- `base-not-provable` (N1; move 21431's reason): a shallow mirror that does not reach the base, with a later sync, gives `base-not-provable` with its own Next, never "not classified".
- Every exit in send.py, every BLOCK in zipcheck.py and every reason of package_gate, map_problems and failure_problems has a code, and every code has words, a step, an owner and a time (read from the source, so a new one without them fails).
- Lines planted in a file, a test's output, a rule's msg, an FAQ question, a migration and a colon-less "Refused" line never reach the log, marker, send.txt or record.
- The headline leak reproduced (PM, move 21425): a line starting "Refused" with no colon, then private lines; it fails on today's `public()`. The PM's scan of the recorded refusals found none that leaked.
- N3: a named test nobody added, a map file that isn't there, and each unusual item id keep their code and never read "not classified"; an uncheckable field is left out alone.
- Forged, oversized, nested and non-JSON markers; a forged session, release, path or identifier.
- One unclassified refusal opens one ticket; the next of its kind opens none, whatever stage that ticket is at.
- The release check must be able to run it: `donewhen.run_tests` calls a test as `python3 <test> <root>/app`, and a plain `unittest.main()` reads that folder as a test's name and fails with nothing tested (reproduced 2026-12-24). So the suite starts with `unittest.main(argv=sys.argv[:1])`, prints a PASS or FAIL line for each Done-when clause (support_verify.py's evidence), finishes inside the 120 seconds, and is run once through the real `donewhen.run_tests` before the Build gate, its result on the ticket.
- The rerun command (move 21548): it and `send.py`'s guard agree on a named test that passes, fails, times out, can't run or reads `TV_APP`, and on migrations with and without `map`; it and `pipeline_check` agree on no new
  failure, a new failure, a crash with no named check, an `app/data` file and no pipeline file. `send` and `checkout` are never loaded, and the repo, mirror and claims are unchanged. Planted tokens never reach a test;
  a host that isn't loopback, an outside path and GitHub Actions are each refused before anything runs. `beforeafter.yml`'s use gets the same file and exit code.
- Release & QA's five (move 21559), each run at the Build gate, not read:
  1. The suite takes the command from a rendered record and runs that exact line, for a named test, two named tests and the chain test.
  2. The chain test named as a release's own test: the command gives the named-test answer as well as the chain check's, each labelled.
  3. Every new failing check is printed and marked, and the marked list is the record's list, also when a failure is printed far above the end of the output.
  4. The test stops with the zip only, and with and without it: the command says which. It also says each thing R5 promises: a tool that differs from main, the mirror's Sync, could not run here, no pipeline file, no output after a timeout.
  5. Before the Build gate, one real run of the command and of `pipeline_check` on the same zips, with the test database: no real change, a real break, and lib that needs a new `app/data` file. Both results go on the ticket.
- C1: a check name built while the test runs, holding a planted private line, reaches no marker, send.txt, log or record.
- Existing suites: release_send, gates, test_db_config, zipcheck (2), send (3), package_gate, no_dead_ends, session_hooks, land. Before this build, `test_db_config` already fails on main: `tools/support-step5-tests/done_when_whole.php` (#2387) reads `MYSQL_TEST_DSN` without
  loading `test-db.php`. That file isn't this ticket's to change; it is reported to the session manager.

Done when (A7, F5): three clauses, each "refusal_reasons_test passes", keeping move 21408's meaning for refusals by send.py or the zip check. Codes with no path, because no single file is the cause: stale-mirror,
service-lists, ticket, base-not-provable, no-sync-time, no-scope, no-tests, no-map, unclassified and the release.json ones. Live check at Verifying (F3): the independent verifier reads the next refused handover's record
in releases/queue-moves.json on main.

## Gates, merge and way back

- **Order:** #2398 (session_01CXLi5iHSGbn2Bm9dfmyypJ) changes `sync_log()` in package_gate.py and merges first. This build edits that file only from the main that has it. After #2398, move 21431's own case passes the door.
- The PM's answers (moves 21424-21430): the goal is set; the artifact is left out; the design gate applies to the record and run-log words, reviewed by content-editor, editorial-director, ui-ux-reviewer,
  release-qa-lead and advocate-staff-views, on a mockup of a refused handover's ticket record at 1280 and 390. The mockup is made by the UI/UX designer, never the builder. The Simplicity
  Guardian (cognitive-load) is the sixth reviewer (move 21439). The Done when is confirmed by the PM. The Planning Go is the PM's to record.
- Tier 4 from the CTO session: `--sha` takes 64 characters only, so its record names the PR's 40-character head sha in the note.
- An ordinary claude/ PR, merged pinned to that head after every gate, while no release-send run is in progress (S8). If the merge is blocked, the builder stops and tells the session
  manager, who takes it on (F1; R0, R20); it is never routed around.
- Way back: a revert PR. Nothing on the live site changes.

## What the build changed from this plan

- Design's twelve changes to the plan's words (`design/2397/words.md`, "Where the plan's words should change") are built: among them the key is the record's last line, words come before the code, and the bare
  list of names is gone.
- `clean()` is two functions: `read()` (shape and size, in the send job) and `verify()` (each fact looked up, in both jobs).
- `ticket_done_when()` moved from send.py to donewhen.py with the chain comparison, so the rerun command reads the Done when without loading send.py. send.py imports it.
- A refusal whose ticket for the tool couldn't be opened has its own form, `unclassified/no-ticket`.
- A chain-test marker keeps up to 8 check names, each looked up in main's file; the record shows four, then "and N more like these".
- On a mirror too shallow to reach the base, a stale-base hit reads `base-not-provable`: the oldest commit such a copy holds lists every file as new, so the hit may not be a change.
- `test_env` drops every `GIT_CONFIG_*` variable together, for every caller. It dropped only `GIT_CONFIG_KEY_n`, so in a cloud session any test that used git failed (move 21617).
- An unreadable zip entry or a failed look-up still ends in one keyed record, with the codes alone (move 21596).
- The rerun command says whether the test stops without the zip too, or runs on and fails checks of its own there.

## Known limits

- A PR's named test can still forge a well-formed reason about a real path. That can mislead a record, not publish a line or pass a gate (accepted in move 21224).
- Two gaps that exist today (S5), ticketed on their own (F6, "release-send leaves a record on the ticket when its send job dies …"): a `ticket` refusal can't be recorded on a ticket that has left the list, so its head is tried each run; a send job that dies or times out skips `land`, so nothing is recorded.
- The stale-base check itself refuses any handover after a later sync on a shallow mirror. That defect has its own ticket ("A handover is refused as a stale base after any later sync …"); this one only names it.
- A refused head waits for a push or the 6-hour trim even when the in-flight release lands first.
