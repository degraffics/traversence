# #628: a draft carries the code its ticket names (release draft-references.zip)

Session session_01CXLi5jTexUzrKFZKEhqX1N, sent by the CEO session on ticket #628 (the PM pipeline), 2026-12-10.
Built on Sync: 2026-12-10 11:01 UTC (mirror 18bf247). Files: `app/lib/DraftCheck.php`, `app/lib/Corrections.php`.
Plan and evidence: #628's record of 2026-12-10 13:20 UTC (queue move 1941).

## The measure (before the fix)

The 7 drafts the CEO returned on 2026-12-10 (`releases/queue-moves.json`, "Draft review: returned"), each read against
its review and its input (the draft's FILES = the ticket's scope; the Brief from `site-audit/results/build-requests.json`):

| Return | Cause | The code it needed | In its input? |
|---|---|---|---|
| #6 r2, r3 | guessed a shape | `OutsideServices::COMPANIES`, `Operations::register/costs` (named in the Brief) | no |
| #8 r2 | guessed a return (null) | `ControlGauges::detail` (named in the Brief) | no |
| #21 r3 | guessed an API ("I can't see QuickBooksPay") | `QuickBooksPay::call` (named in the Brief), `createBill` | no |
| #843 r1 | guessed a caller's behaviour | `Scheduler::run` (its own "Assumes:" line; the Brief asserted it) | no |
| #842 | a limit in code, `BUDGET_SECS = 80`; assumed the worker ignores `rest` | Thresholds rule; `workers/crawler` | rule not in RULES; worker outside the site |
| #864 | code contradicts its plan | `Preflight.php` | yes, whole |
| #22 r2 | an unread count on a hot path | callers | yes |

5 of 7: code not carried; 1: a number in code; 2: reasoning with full input (the review stays the gate for those).

## What was built

1. `collect()` carries each `Class::member` the ticket's words name (what, goal, done_when, scope, brief), and each one
   a past check found assumed, as a read-only `<reference>`: its definition only (function with docblock; constant or
   property to its `;`), from `app/lib/`, `app/lib/crawler/`, `app/lib/stock/`, fingerprinted. A file already carried
   is never a reference (its excerpts gain the named members). References go first when the draft won't fit its model.
2. `check()`: a draft whose "Assumes:" / "can't see" lines name a member defined in the live app/lib that its input
   didn't carry → `stale` ("assumes code it was not given: …"), redrafted at once; `fnsFor()` reads those names back
   (`@refs`) so the redraft carries them. A member the class doesn't define, a class not in the mirror, or PHP's own
   classes are never refused on a guess.
3. `check()`: a new numeric `const`/`define` in code → `stale` when `app/lib/Thresholds.php` is in scope, else
   `questions` (collectable: the collect call adds Thresholds.php). A fixed fact citing `decisions/NNNN` or a URL on its
   line passes; a constant the live file already has passes.
4. `RULES` gain "Limits" (decisions/0163, 0171; Jason 2026-12-10) and "Assumes" (Corrections draft-guessed-api,
   draft-data-shape); the answer format says to name assumed code as `Class::member`.
5. `feedback()`: the newest review's fault and, when newer, the newest non-pass check, so an automatic redraft never
   drops the reviewer's words.
6. `Corrections::TYPES` draft-data-shape and draft-guessed-api name the built fix.

Replay on the saved drafts (live mirror's lib): 6 of the 7 returns caught or prevented (#6 ×2, #8, #21, #843 by
references or the Assumes check; #842 by the number check). Across all 62 saved drafts the new checks fire on 13; none
of them was approved (367-r3, the approved draft, passes).

## Tests

`tools/batch-tests/draftcheck_test.php` 126 passed (was 102); `tools/batch-tests/planstep_test.php` 48 passed (was 46)
on local MariaDB 10.11 (tv/tv). Unchanged against the baseline: corrections_db (1 pre-existing fail: scripts/ not in a
sparse root), chain_test (1 pre-existing), tick-lease (3 pre-existing), queue_review_db (1 pre-existing),
queue_review_apply_db, fastlane, schedpace, mirrorread.

## Release 2: draft-staging-tables.zip (#890)

Release #495 (draft-references) went Live and byte-checked in Sync 2026-12-10 13:39 UTC. The CEO then gave this session
item 9's tickets #887–#890. #888 (data shape) and #889 (guessed API) are what #495 fixes; #887 (other) is #842's number
in code (fixed in #495) plus reasoning faults left to the review; #890: `check()` now sends back a draft whose NEW text
makes a table not classed in `app/lib/staging-tables.php` (a quoted name, a FOLLOWS_LIKE pattern, or the draft's own
addition), stale when the register is in scope, else questions for the collect call (decisions/0165 §3; evidence: #22's
call and corrections-1.zip, both blocked at send by R14). draftcheck_test 133 passed; planstep_test 48 passed.
The PM's own drafts for #887–#890 (site-draft-887 … 890) were built on the pre-#495 DraftCheck and are stale by fingerprint.

## What the system learned

- **A drafter guesses what it isn't shown, and says so.** Every guessed-API return carried its own evidence: an
  "Assumes: Class::member" line. That line is now a check, not a confession for the reviewer to find.
- **The Brief is part of the input.** The PM's Brief named the very code the drafts guessed (#6, #8, #21) but carried
  only the names; a name in a Brief now carries its definition.
- **A rule the drafter isn't told is a rule it breaks.** "Limits are Thresholds settings" lived in DraftCheck's header
  and the reviewer's head, not in RULES; it is in both now, and checked.
- **An automatic redraft must keep the human's words.** Before, the newest check record replaced the review in the
  redraft's prompt; with automatic stale redrafts that would have dropped every reviewer fault.
- **A check at send costs a whole draft.** The zip check's R14 caught unclassed tables only after a draft was
  applied and zipped; the same rule now runs on the draft itself.
- Left to the reviewer: reasoning faults with the full input (#864, #22) and systems outside the site (#842's worker);
  the RULES now tell the drafter to name an outside system's change as a release this one waits on.
