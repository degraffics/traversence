# #2397: a refused release says why (plan r1)

Ticket #2397 (move 21408; Jason, 2026-12-24: "Knowing why something fails is instrumental."). Builder: session_01CXLi5kHtrTfNEhexyV75W5.
This is a **"Suggest a change to #2383's `public()`"** (tools/page-audit/release_send.py). It is not applied until Planning is Go.

## What happened

Run 51675412936 refused PR #2886 (support-reply-step-2393.zip). Move 21400 said only "The zip check didn't pass (exit 1, 35 lines of
output kept private); names: …" and "Next: the builder fixes the zip". The cause was `zipcheck.others_pending`: #2387's
donewhen-whole-2387.zip held a claim on `app/lib/SupportRun.php`. The zip needed no fix; the PM had to choose an order (move 21401).
Both facts (the claim, the path) were already public in `releases/checkouts.json`.

## What stays

- The rule from #2383 (CTO M7, move 21159): no file line, test output or diff in a public log, record or artifact.
- Every gate, check and exit code. No refusal is added, removed or loosened. The full text still prints where send.py/zipcheck.py run.
- `next_step.py` stays the one table of Next steps; the new codes take their Next from it wherever it already has one.

## Changes (tools only: no file under app/, website/ or trvgo/, so no zip)

1. **New `tools/page-audit/refusal_reasons.py`**, pure apart from appending to a file:
   - `CODES`: each code's allowed fields, its words and its Next.
   - `add(code, **fields)`: appends one JSON line to the file named by env `TV_REFUSALS` (does nothing when unset, so sessions see no change).
   - `clean(obj)`: keeps a reason only when its code is known and every field passes a strict pattern, else None.
   - `render(reasons)`: the public words, capped, "and N more" beyond the cap.
   - Field types: site or repo path, release stem, session id, UTC time, identifier (function or constant), rule id, git short sha, count.
     There is no free-text field.
2. **`zipcheck.py`**: beside each existing BLOCK print, one `add()`:

   | code | fields | from |
   |---|---|---|
   | in-flight | path, release, session, since | others_pending |
   | claimed | path, names, session, since | checkout.zip_review (clashes) |
   | unclaimed | path | zip_review |
   | stale-mirror | none | current |
   | stale-copy | path, count, base sha | lost_lines |
   | drop | path, name (identifier only; an FAQ question is counted, not quoted) | named() |
   | broken-caller | path, function, calling paths | broken_callers |
   | new-failure | rule id, path, line number, the rule's fixed title from audit.RULES (never the finding's msg) | audit |
   | migration | path, kind (data_reason or removes) | migration_review |
   | service-lists | none | service_defs_check |
   | faq-file | target path | faq_in_one_file |
   | ticket | none | ticket.check |

3. **`send.py`**: `refuse(msg, code, **fields)`. Every existing call gets a code: named-test (test path), chain-test, out-of-scope, removals,
   missing-tests, missing-evidence, runtime-paths, stale-base, map, rules, failure-no-ticket, done-when, switch, name-used, not-site-path,
   not-add-only, data-reason, wrong-database, too-many-files, release-json, delivery-log, team-ticket. Door reasons come from
   package_gate's own fixed prefixes, their paths limited to names in the zip. A `refuse()` with no code adds `unclassified` with the
   send.py function that refused. When zipcheck fails and left reasons, those stand alone.
4. **`release_send.py`**:
   - `cmd_send` and `door()` set `TV_REFUSALS` to a fresh file and read it back.
   - `public()` keeps its headline and exit code, then states the reasons. The bare list of names goes: it included files that weren't the
     cause (faq_split.py, rules_gen.py).
   - The `refused` marker becomes JSON (exit code, line count, reasons). The send job runs PR tests, so `land` trusts none of it: it cleans each
     reason again, drops a path that is neither in the zip nor in the repo or mirror, drops a release with no delivery record or claim,
     and writes the words itself with main's code.
   - The record's Next is the reason's own. In-flight reads: "the Project Manager says on this ticket which release goes first; the other
     waits for it to be Live and synced, then rebuilds the file on the live copy. A push to the branch tries it again." Every record ends with the
     command that prints the full text privately (zipcheck.py … --session …).
   - A refusal with no valid reason, or one marked `unclassified`, says "reason not classified" and `land` opens one ticket, by exact title
     (`queue.py new --gauge area:release --type issue`); an open ticket of that title is named, never duplicated.
5. **`release-send.yml`**: the one line that copies the marker (`head -c 600`) takes up to 20,000 bytes. No new permission, step, secret or artifact.
6. **`donewhen.test_env`** drops `TV_REFUSALS`, so a PR's named test isn't handed the file's path.
7. Docs kept true: release_send.py's and the workflow's headers, builder-playbook.md, tools/page-audit/README.md, handoffs/2383-build.md (one line).

Example, #2393's refusal: "PR #2886 (support-reply-step-2393.zip) not sent: The zip check didn't pass (exit 1). Reason: in-flight:
app/lib/SupportRun.php is held by donewhen-whole-2387 (session_01CXLi5jkxGNj998PySqXg77, claimed 2026-12-24 21:59 UTC). Next: …"

## The one-day artifact: left out

The ticket suggests keeping the full output as a one-day run artifact, if the ADR check allows it. My reading is that it is already set: No.
degraffics/traversence is public, so an artifact publishes whatever private mirror lines the output holds (moves 21150 condition 1, 21155,
21159). The rerun command replaces it. ADR manager to confirm.

## Tests: `tools/workflow-tests/refusal_reasons_test.py`

- The #2393 case, run through the real zipcheck.py on a small repo and mirror with #2387's claim: the record names in-flight,
  app/lib/SupportRun.php, donewhen-whole-2387 and its session, and holds no planted secret line.
- Every code renders with a Next; every `refuse(` in send.py and every BLOCK in zipcheck.py has a code (read from the source, so a new one fails).
- Secrets planted in a file, a test's output, a rule's msg, an FAQ question and a migration never reach the log, marker or record.
- A forged marker (free text, unknown code, unknown path, over-long, not JSON) is cleaned or reads "reason not classified".
- An unclassified refusal opens one ticket; a second refusal of the same kind opens none.
- The existing suites stay green: release_send_test, gates_test, test_zipcheck_*, test_send_*, test_package_gate, test_no_dead_ends.

Proposed Done when, same meaning, readable by the verifier: "refusal_reasons_test passes: a refused handover's record states each reason
(code, path, other claim or failing test) with no file line; refusal_reasons_test passes: the 2393 in-flight case's record names #2387's claim;
refusal_reasons_test passes: an unknown reason says 'reason not classified' and opens a ticket".

## How it reaches main, and the way back

A handover PR can't carry tools/page-audit/, so this goes by an ordinary claude/ PR, merged only after the Planning, Design and Build
gates and the CTO session's Tier 4 on the PR's head sha. If the merge is blocked in auto mode, the builder stops and says so. Way back: a revert PR;
nothing on the live site changes. Verifying: the next refused handover's record, read on its ticket.

## Known limits

- pm-task.yml's agents run send.py too; they already see its full output, so nothing changes there.
- A PR's named test can still forge a well-formed reason about a real path and release. That can mislead a record, not publish a line or pass a gate
  (the exposure accepted in #2383, move 21224).
- A refused head still waits for a new push or the 6-hour trim, even when the in-flight release lands first. Trying it again by itself would be a separate ticket.
