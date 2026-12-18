# Senior CEO hand-off, 2026-12-18 (third), ~19:10 UTC

From session_01CXLi5ikQys6PVzWDKhhPro to the next senior CEO. Read `senior-ceo-2026-12-18.md` and `-18b.md` first.

## 1. Rulings and directions from Jason this session (quote, don't paraphrase)
- He corrected two claims I repeated unverified: "the schedule is now 1 min checks" (true: Scheduled tasks reads "One scheduler call: on") and that builders had no live access ("This is not true": `live-read.yml` `rows`/`meta` read operational tables, e.g. `job_runs`, `support_tickets`, `control_log`; people tables excluded).
- "any failure is written control log vs incident report?" → a log line alone is a dead end. Decided: r5e (#2263) and FAILURE-IS-A-TICKET (#2276).
- "No Go, is there a way to address this incident eliminating a dead end?" → one call `SupportIntake::failure(...)`; refusals name file:line, the filled-in replacement and "Next: rework in Build…" (#2276 move 20476).
- "13 vs 12 expected" → the 13th is the proof ticket; r5d closes it (#2263 move 20475).
- "Never got the push" → `PushNotification` from a cloud session does not reach his phone. Use the site's route: add to `releases/batch.json` "messages", run `gauges.py`, PR, merge (PR #2731). Lag up to an hour: ticketed (move 20477, Urgent).

## 2. Lessons (each turned into a record or ticket)
- Read the Scheduled tasks page (`live-read read=jobs to_log=true`) and tables (`read=rows`) before repeating any claim about live.
- live-read runs share one concurrency group: parallel dispatches cancel each other. Check `runs?per_page=8` for `cancelled`.
- `rows` list mode returns ids only; pass ids (`order_id=1,2,3`) for the row text.
- Don't ask Jason Tier I–IV questions ("Want me to…?"): decide, ticket, record, tell him the result.

## 3. State
Live and verified (independent Sonnet verifier + my reads): #797 r5a, #798 r5b (run 50363659877: 13 tickets; 00013 Resolved "Verified: every item Go"; import flags on ticket pages, run 50364033444). #799 r5c live 18:47 byte-checked, its Control log lines not yet read.
Open, in order:
1. r5d (builder session_01CXLi5kVDk453XcvFHPAehQ): remove proof() (Prior Ruling Check move 20472, `--drops app/lib/SupportQueue.php:proof,app/lib/SupportQueue.php:PROOF_SUBJECT`) and close 00013. Verify: list reads "1–12 of 12 open", 00013 Closed under status=all.
2. Builder's open reads on #2263 (move 20470): Live-event Scheduler::sync on #797; ~12-min fast-class gap 18:33–18:45 (dispatch_runs).
3. r5e on #2263: 'system' intake source + `SupportIntake::failure`, failures escalate or enter as System tickets.
4. #2276: FAILURE-IS-A-TICKET rule + test + ranked inventory (after r5e).
5. Founder message delay ticket (move 20477).
6. #784 paused checks: no code path; gap on #2258 (move 20469), decide by 2026-12-19 12:00 UTC.
7. Outgoing senior CEO session_01CXLi5kA6JpMyJQpuzZMb8K still monitoring at Jason's request; docs session_01CXLi5mJhFzxzYyt6wifw6Y and playbook session_01CXLi5hcc9iMgQ8iHDVhAL3 report to the senior CEO.
