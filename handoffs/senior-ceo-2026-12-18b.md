# Senior CEO hand-off, 2026-12-18 (second), ~18:30 UTC

From session_01CXLi5kA6JpMyJQpuzZMb8K (senior CEO since ~15:20 UTC) to the next senior CEO. Read
`handoffs/senior-ceo-2026-12-18.md` first (how Jason wants to be worked with); this file adds today's rulings, lessons and state.

## 1. Jason's rulings today (all recorded; quote them, never paraphrase into his mouth)

- **Only Tier V reaches him, on its ticket** (0184 §7 note, PR #2725/#2726): "the only issues that I need are Tier 5… I open the ticket and… do like all others". No daily summary. Tiers I–IV decide and record on the ticket (Prior Ruling Check via `queue.py record <id> decision --role ceo`). "if we follow the rules we dont have to entertain excuses."
- **Planning must map integration** (0184 §3 note, PR #2704): data and structures, existing vs new tools; checked by code (`map_check.py`), not by a session reviewing ("we outline process for each agent or phase so it doesnt cost usage").
- **No dead ends** (0184 §5 note, PR #2717): every No-go / couldn't check / time exceeded names next step, owner, time; enforced by `playbook_check`, catalogue `failures[]`, "Next:" on every gate refusal (PR #2723).
- **Rules enforced by code, for everyone**: `releases/rules.json` (52 rules; 36 still memory, ranked in `handoffs/rules-registry-2276-handoff.md`), `rules_check.py` in send.py, drift workflow on decisions/CLAUDE.md.
- **Direct upload** is the Release step's fallback, started from its ticket; manual upload allowed; no emailed code (0184 §6 note, PR #2681). Live as #788.
- **Support queue lives in Dashboard** ("Move to Dashboard", AOS §8 workspace 1) — in r5a, not yet live.
- **Intake is one door** (`SupportIntake::receive`), source maps as data, unmapped fields flagged never defaulted; category → playbook → tasks.
- **Playbooks as code** (`releases/support-queue-playbooks.json`, Issue playbook with the geo-hub example, r0 fix-the-cause); draft awaits Jason's review only if a Tier V point exists — otherwise Tier IV.
- Push him (PushNotification) when something truly needs him; he asked for that.

## 2. Lessons (each already turned into a check or rule)

- I reported things from stale data and approved without checking decisions (Back-Office placement; the migration-map "his call" excuse). Read primary sources; run the rules.
- The blank Support page (#789–#791, fixed #792) passed every gate: tests ran on a tree live doesn't have; smoke check counted the sign-in redirect; verifiers accepted it. Now: `layover.py`, runtime-read lint, signed-in `live-read support` (auto after support releases), smoke redirect = couldn't check (#794).
- Verifiers must never accept a redirect or byte match as "works"; the signed-in live read is the evidence. Artifacts can't be downloaded here (blob host blocked): read the job log lines.

## 3. State

Live today: #784 (step 3 r1, still paused from a 15:20 timeout on / or /faq.php — Jason never answered whether to clear it), #785, #786 withdrawn, #788 direct upload, #787 r1 engine, #789 list, #790 ticket page, #791 Related, #792 blank fix, #793 r4a, #794 smoke, #795 r4b replies, #796 r5 (truthful delivery, clock, proof).

Open, in order:
1. **r5's proof ticket**: not seen at 18:10 UTC because AUTO jobs get their cron line from `Scheduler::sync()` at most hourly — expect by ~19:05 UTC. Run `gh api -X POST repos/degraffics/traversence/actions/workflows/live-read.yml/dispatches -f ref=main -f 'inputs[read]=support'`, read the job log lines. Then tell r5a's builder to remove `SupportQueue::proof()`.
2. **r5a** (session_01CXLi5kVDk453XcvFHPAehQ): intake door + Jason's 12 tickets (map approved Tier IV, move 20461), Dashboard move (approved by Jason "yes", move 20463), badge colour fix, Live-event `Scheduler::sync`, support_tick under Automation::JOBS, live-read status=all. Verify independently + signed-in read once live.
3. Tickets to build after: Tier V notify (move 20464), inbound replies and bounces (#2274), markDelivery migration bug (#2266), rules conversions in the hand-off's order.
4. Asked Jason, not answered (don't re-ask unless needed): visitor-page/content additions to the gate tooling (signed-out and member/business reads; text-matches-source).
5. Docs session session_01CXLi5mJhFzxzYyt6wifw6Y keeps repo and Claude Docs equal; playbook session session_01CXLi5hcc9iMgQ8iHDVhAL3 stands by.

## 4. How I ran it (keep doing)

One Sonnet session per release, started from its ticket with the hand-off; they hand off at ~120k; a Sonnet subagent verifies each release (never the builder); I read screenshots and live-read logs myself before telling Jason; record every decision on the ticket. Costs today: builders $1.9–9.1 each.
