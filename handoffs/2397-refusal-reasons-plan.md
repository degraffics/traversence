# #2397: a refused release says why (plan r2)

Ticket #2397 (move 21408; Jason, 2026-12-24: "Knowing why something fails is instrumental."). Builder: session_01CXLi5kHtrTfNEhexyV75W5.
Reviews of r1: CTO Go with conditions (move 21420: M1-M7, S1-S8); ADR manager Go with conditions (move 21421: A1-A8). r2 takes them all; each is cited where it lands.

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
- `cmd_next`'s own refusals (gates, handover pair, checks) already say why in words. They are unchanged and carry no code.
- `others_pending()` keeps its 3-part result (test_zipcheck_inflight.py pins it).

## Changes (tools only: nothing under app/, website/ or trvgo/, so no zip)

1. **`next_step.py`** stays the only home of Next steps (A3). It gains `BY_CODE`: code -> step, owner, time. Looked up by code, never by words in the text (M4: a path under
   `tools/` or holding "route" gets a playbook step today). Worded for a handover: "push to the branch", never "run send.py". Where the zip must be rebuilt it says the new
   sha needs new Build (and Tier 4) records.
2. **New `refusal_reasons.py`**: `CODES` (allowed fields and words), `add()`, `clean()`, `render()`.
   - `add()` appends a JSON line to the file named by env `TV_REFUSALS`; without it, nothing happens. It caps reasons at 40 and counts the rest (M6).
   - `clean()` drops anything that isn't a known code with fields of the right shape. Any parse failure, `RecursionError` included, reads as no valid reason (M6).
   - No field is free text.
3. **`zipcheck.py`**: an `add()` beside each BLOCK. Codes: in-flight, claimed, unclaimed, stale-mirror, stale-copy, drop, broken-caller, new-failure, migration, service-lists, faq-file, ticket.
   A finding's msg, a lost line and an FAQ question are never passed. A dropped FAQ question is counted.
4. **`send.py`**: `refuse(msg, code, **fields)`, and a code for **`take_claims`' own exit** (M1: `claimed`). Fields (S4):

   | codes | fields |
   |---|---|
   | named-test, missing-tests, chain-test | test path (chain-test also a count) |
   | out-of-scope, runtime-paths, stale-base, failure-no-ticket, not-site-path, not-add-only, data-reason, wrong-database | path (and line where known) |
   | map, rules | map path, the failing item's or rule's id, checked against the map or releases/rules.json |
   | done-when, removals, missing-evidence, switch, name-used, too-many-files, release-json, delivery-log, team-ticket | none: the code's words name the release.json field |

   A `refuse()` with no code, an uncaught exception or any other non-zero exit is `unclassified`.
5. **`release_send.py`**
   - `TV_REFUSALS` is a temp file outside `ho/`, never uploaded (S3, A2). It is removed from the named tests' environment (`donewhen.test_env`) and the chain test's (S3, A6).
   - `cmd_send` cleans the reasons before writing the `refused` marker, because the `sent` artifact is public (A2). `send.txt` gets the same cleaned words.
   - **The headline leak is fixed** (M5): `HEADLINE` crosses line ends today, so a line starting "Refused" with no colon puts the next lines in the public log. The headline becomes one of a
     fixed list of phrases, or "refused".
   - The bare list of names goes: it named files that weren't the cause.
   - **`land` trusts nothing from the send job** (M7). Code and path only are taken from it, and the rest is looked up by main's code:
     - a path must be in the zip, the PR's head, main or the mirror (M2: the PR's own new test counts);
     - release, session and time come from main's `checkouts.json` and `deliveries/`, their recent history included (M3). When one is gone the code and path still stand, and the record says the claim has since been released;
     - an identifier must be defined in the zip's or mirror's copy of that path; a base sha must be a mirror commit; line and count are bounded numbers.
   - The record stays under 3,000 characters with its Next whole; reasons beyond that read "and N more" (S7). For zip-check codes it adds the `zipcheck.py` command that shows the full text privately (M4).
   - **Unclassified** (A4, S2): the record says "reason not classified", and `land` opens a ticket for the tool's missing code, never for the refused release: `queue.py new --gauge area:release --type issue`.
     The title is fixed words plus, at most, a function name found in main's send.py or zipcheck.py. It opens only when this refusal isn't recorded yet and no listed or pending ticket, at any stage, has that title.
6. **`release-send.yml`**: the marker's `head -c 600` becomes 20,000. No new permission, step, secret or artifact.
7. Docs kept true: headers of release_send.py and the workflow, builder-playbook.md, tools/page-audit/README.md, handoffs/2383-build.md.

#2393 would read: "PR #2886 (support-reply-step-2393.zip) not sent: The zip check didn't pass (exit 1). in-flight: app/lib/SupportRun.php is held by donewhen-whole-2387
(session_01CXLi5jkxGNj998PySqXg77, since 2026-12-24 21:59 UTC). Next: the Project Manager says on this ticket which release goes first, at the next check of the queue; the other rebuilds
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

## Tests: `tools/workflow-tests/refusal_reasons_test.py` (run by python3; the Done-when's tool)

- #2393 replayed on a small offline repo and mirror with #2387's real claim, through zipcheck.py, send.py, cmd_send and cmd_land (S6): the record names in-flight, the path, donewhen-whole-2387 and its
  session. The same with the claim released before land.
- Every exit in send.py and every BLOCK in zipcheck.py has a code, and every code has words, a step, an owner and a time (read from the source, so a new one without them fails).
- Lines planted in a file, a test's output, a rule's msg, an FAQ question, a migration and a colon-less "Refused" line never reach the log, marker, send.txt or record.
- The headline leak reproduced (PM, move 21425): a line starting "Refused" with no colon, then private lines; it fails on today's `public()`. The PM's scan of the recorded refusals found none that leaked.
- Forged, oversized, nested and non-JSON markers; a forged session, release, path or identifier.
- One unclassified refusal opens one ticket; the next of its kind opens none, whatever stage that ticket is at.
- Existing suites: release_send, gates, test_db_config, zipcheck (2), send (3), package_gate, no_dead_ends, session_hooks, land.

Done when (A7): three clauses, each "refusal_reasons_test passes", keeping move 21408's meaning. Codes with no path, because no single file is the cause: stale-mirror, service-lists, ticket, unclassified and
the release.json ones. Live check at Verifying: the next refused handover's record, read on its ticket.

## Gates, merge and way back

- The PM's answers (moves 21424-21430): the goal is set; the artifact is left out; the design gate applies to the record and run-log words, reviewed by content-editor, editorial-director, ui-ux-reviewer,
  release-qa-lead and advocate-staff-views, on a mockup of a refused handover's ticket record at 1280 and 390. The Planning Go waits for the CTO's and the ADR manager's re-read of r2.
- Tier 4 from the CTO session: `--sha` takes 64 characters only, so its record names the PR's 40-character head sha in the note.
- An ordinary claude/ PR, merged pinned to that head after every gate, while no release-send run is in progress (S8). If the merge is blocked, the builder stops and Jason is asked.
- Way back: a revert PR. Nothing on the live site changes.

## Known limits

- A PR's named test can still forge a well-formed reason about a real path. That can mislead a record, not publish a line or pass a gate (accepted in move 21224).
- Two gaps that exist today (S5), not fixed here: a `ticket` refusal can't be recorded on a ticket that has left the list, so its head is tried each run; a send job that dies or times out skips `land`, so nothing is recorded.
- A refused head waits for a push or the 6-hour trim even when the in-flight release lands first.
