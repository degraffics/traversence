# #2539: zipcheck's in-flight claims compared by function (queue move 22634)

Expedited machinery fix (0184 §8). Branch `claude/zipcheck-function-claims-2539`.

## What changed
- `tools/page-audit/zipcheck.py`:
  - `touched(path, old, new)` lists the functions a file's new copy changes against the live one, using difflib and `checkout.blocks`. Each line that is removed, replaced or added counts against its innermost function. A comment directly above a function counts with that function. Any other line outside a function, and every line of a non-.php/.js file, counts as `(top)`.
  - `claim_clash(claim_fns, names)` returns `[]` when a claim and the change can sit side by side. Otherwise it returns what they share, or `(the whole file)`, or `(top)`.
  - `zip_touched(zip, mirror)` gives that for each file in a zip. A file the mirror doesn't have counts as `(top)`.
  - `others_pending(..., mirror=)` applies it to claims. `main()` passes `--mirror`. Pending delivery records (zips already sent) still clash on whole files.
- `release_send.holders(..., mirror=)` runs the same test. `resolved()` and `record_refusal()` pass the mirror on. The `in-flight/claim` reason carries `name`.
- `refusal_reasons.py`: `in-flight/claim` gains a `Part: {name}` line. It is shown only when the name was found (`OPTIONAL`).
- Tests:
  - New: `tools/workflow-tests/zipcheck-function-claims-test.py`, 8 tests.
  - `refusal_reasons_test.py`: three fixtures that held a claim on a function the zip didn't change now use `MINE_RUN_TOP` (a top-of-file change), so they still refuse.

## Safety
Each zip still carries whole files. Once the first of two zips with different functions goes live, the second is stopped by the stale-copy check (`lost_lines`) until it is rebuilt on the live copy (0179 rule 1).

## What the system learned
- decisions/0161 §2 and §8 already set claims by function. The zip check's in-flight test had kept the older whole-file rule from #270 (2026-11-23), and that serialized parallel releases.
- When a rule exists in two places (zipcheck's gate, and release_send's explanation of it), both must call the same function. Here that function is `zipcheck.claim_clash`.
