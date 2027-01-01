# #565 sm-dup-answer-live (builder record)

Builder: session_01CXLi5juopbqPwqBvJwhgXb (start move 3458). Support ticket #565 (move 3453), from the CTO's diagnosis (move 3451).
Built on Sync 2027-01-01 12:12 UTC (0bcadb2; release #953 sq-dup-407f live, SupportSettle.php unchanged since, sha fd623964…).
Handover: `releases/handover/sm-dup-answer-live.zip`, sha256 `ddee23ae5b755ba4619cacfb08378e9eaa51a39eb0a5543fac92955cdc100da8`.

## The live shape (live-read.yml, numbers and patterns only; runs kept)

| What | Live | Runs |
|---|---|---|
| Diagnostic ADR lines | 3329 | 53131526219 |
| of them "ADR check (Go: open, for the ADR manager at Planning)" | 1420 | 53133739487 |
| duplicate-check No-go lines ("possible duplicate of") | 706; 214 name build-job-end-725's ticket first | 53131505589, 53133612839 |
| run-number pairing | the ADR line and the duplicate line are adjacent rows with the same run number (tickets 454 runs 4, 3; 563 runs 2, 1) | 53131839171 |
| ADR half of the sampled pure-duplicate candidates | the Planning mark with evidence answer "ask" (454), or "Go" with "set" (563, 532) | 53131839171, 53135293299 |
| duplicate half | "duplicate check (No-go: possible duplicate of TRV-…)", evidence found[].ticket = the ticket numbers | 53132666933, 53135167384 |
| keys of the named tickets | system:build-job-end-<ticket> and system:release-job-cannot-<ticket> (#516's rekeyed family, no call); the names are other tickets' jobs (725, 999, 2056, 2762; 2525, 2263, 2529) | 53133350313, 53134582483, 53134776701 |
| the one same-family pair seen (532 and 440, release-job-cannot-2334) | already merged (ADR half "set", so not code's) | 53134776701, 53135293299 |
| Queued decide tasks sampled (1924-1926) | Agent/Audit Work-queue imports, intake key empty | 53135889716, 53136010022 |
| "Answered by code" / "Settled by code: TRV" | 0 / 0 | 53135012523, 53134914150 |

## The cause

Condition 1 failed on the ADR half: `pureDup` took only `ADR check (Go): ` with evidence answer `open`, but `SupportQueue::diagnose`
writes an answer code can't settle (`ask`) as `ADR check (Go: open, for the ADR manager at Planning): ` (Jason, 2026-12-19: it goes on
as open), 43% of live's ADR lines, the fixture's "open" shape almost never. Conditions 2 to 6 read live's shapes correctly.

## The fix

`SupportSettle::pureDup` takes both open marks, each only with its own answer (`Go` with open, `ADR_OPEN_ASK` with ask); set, couldn't
check and crossed pairs stay not pure. Nothing else changes. FAQ 0185 names the mark.

## Tests (live mirror 0bcadb2 with the zip laid over; MariaDB 10.11, PHP 8.3)

no_dead_ends 113/113 (3 of its 5 new live-shape checks fail before), settle_by_code 71/71, run_cap 22/22, settle_work 54/54,
queue_turn 62/62, sweep_starve 10/10, lost_calls 4/4, task_contract 31/31, pause_allow 12/12, pause_code_runs 12/12,
session_door 122/124 (the same two fail before).

## What the system learned

- A reader of another function's words must be tested against the words that function writes, not a fixture's: the Diagnostic's own
  `diagnose` is the seam now (the test writes the ADR line through it with answer ask).
- Even read right, code's answer will be rare on live: #516's fold merges same-family System tickets before their Diagnostic, the
  decide tasks waiting are mostly keyless Work-queue imports (condition 2 can't hold) and System tickets whose duplicate check names
  other findings by their words (build-job-end-725 beside -2056). Suggest a change to 0184 §5 (the CTO's): the duplicate check of a
  System ticket with an intake family should not name another family's ticket, so those Diagnostics go Go with no decide task at all.
