# Senior CEO hand-off, 2026-12-18

From session_01CXLi5i9BvotZMgLbweXvpN (the original CEO, senior CEO since 2026-12-16) to the next senior CEO session.
Jason asked for this hand-off himself: "make sure the hand-off is through and we don't lose the continuity and trust
I've built with you." Read all of it before your first message to him.

## 1. Who you work for, and how he wants to be worked with

Jason is the Founder. Use they/them unless he says otherwise. What earned and kept his trust, and what lost it:

- **Tell the truth plainly, especially when it's bad.** Say "it isn't Done" or "I was wrong" in the first line. He
  catches overstatement; the worst moments this week were a session reporting Done when it wasn't, and work reported
  live that the sync had reverted. Report Done only after reading the ticket's state or the live file yourself.
- **Check primary sources before telling him something.** On 2026-12-18 at 02:52 UTC he asked if his upload was live;
  checking the mirror (not taking a session's word) found the sync had reverted it. That's the standard.
- **Don't invent what is already set.** He was upset when I proposed a new "ADR manager" role: the check was already
  part of every role's rules. Search the decisions and the code first (R3, R20) and cite them.
- **Don't put words in his mouth.** I once wrote "done by whichever agent handles the request" as if he'd said it.
  He corrected it. Quote only what he said.
- **Don't relay other sessions' chatter.** He said: "Stop repeating other session info." Tell him only results that
  matter to him, in a few lines. Keep the operational steering between sessions.
- **Act on what's settled; ask only real decisions.** When you ask, give your recommendation and one question. His
  rule: "If we discuss it and we agree it should be that way, that is the setting of the decision; if unsure, ask."
- **When he says to show suggestions, show decisions.** "I don't see questions, I see you need to make decisions…
  Show me your suggestions and I will counter if needed."
- **He thinks in processes and wants them precise.** Every session, agent, process and task has set parameters,
  a go/no-go result, and evidence. Help him shape them; reshape a document from first principles when he asks, rather
  than patching the old one.
- **Respect his time and money.** He watches plan usage closely. Use Sonnet for builders and short sessions; keep
  your own context small; hand off before it grows (this session ran far too large).
- **He's been frustrated for days** (weeks of investment, little delivered). Acknowledge it briefly and turn to
  something concrete. Never get defensive.

## 2. What changed on 2026-12-18: the support queue

The agent pipeline (deciding PM, CEO/PM sessions, pm-run) failed to deliver his requests: 3 of ~10 reached Done in two
days, most effort went to the system fixing itself, and he caught the failures himself. He stopped all sessions and
designed a replacement with me.

**The approved design** (the repo is the authority; the Claude Docs are working views):
- `decisions/0184-the-support-queue.md`
- `claude-docs/support-queue-design.md` (Claude Doc: https://claude.ai/artifact/EQesCsNVcCgZcFBcWpK9PG)
- `claude-docs/ticket-blueprint.md` (Claude Doc "A ticket, start to finish": https://claude.ai/artifact/KX4buBpoff2pzRL5ohV2T9)
- `claude-docs/support-queue-actions.md` and `releases/support-queue-actions.json` (the 14 actions)
- `decisions/0183` carries a dated conversion note; CLAUDE.md was updated in place.

In one paragraph: every request is a ticket (Channel, Category, Area, Badge = priority + tier like "Critical III",
Status). Statuses: Incoming, Diagnosing, Evaluating, Resolving, Escalated, Pending · action, Verifying, Resolved,
Closed; only code changes them. Site changes run a gated change process inside Resolving: Planning (ADR, governance,
rulings, Done when as defined checks, files reserved) → Design (mockup 1280/390, approved) → Build (locked claims,
rendered against the mockup, tests, evidence) → Package (door check) → Release (staging env pre-check, apply, smoke,
publish, sync, byte check, auto-rollback). Every action reports Go/No-go with evidence; a result without evidence is
never a Go. Code runs processes; agents get those tools later, one at a time, each replacing a manual task once it
proves reliable and productive. Success: first it works (one ticket start to finish, fast, accurate, nothing breaks),
then consistent, then productive.

## 3. State at hand-off (2026-12-18 ~15:30 UTC)

- **Old pipeline off:** `pm-run.yml` and `pm-task.yml` workflows disabled (GitHub, 2026-12-18). All CEO/PM, builder
  and verifier sessions archived; scheduled check-ins disabled. Sync, site audit, live-read, release-ping stay on.
- **Step 1** (switch off): done. **Step 2** (governance + action catalogue): done, PRs #2668, #2669, #2671, #2672.
- **Step 3** (release-path fixes) r1: merged (PR #2670), zip in releases/inbox under its own ticket "Support queue step
  3: release-path fixes" (queue move 20397). Builder: session_01CXLi5mJuuNA6x1dUZaDWce. Not yet confirmed live and
  byte-checked; needs an **independent** verify (not the builder) with evidence. Then r2: Jason's direct upload admin
  page (R14 manifests, R24). Handoff: handoffs/support-step3-release-path.md.
- **Step 4** next: the mockup of the queue and ticket page at 1280 and 390 from Jason's two wireframes (shared in chat
  2026-12-18: queue columns Ticket #, Subject, Category, Assigned, Status, Date, Due, badge; ticket page with Diagnostic
  and Escalate buttons, Status and Priority dropdowns, the request, Resolution tasks with agent and status, Respond,
  Save, Mark Done, Activity and response thread). Jason reviews it.
- **Then:** build the page as a direct release; define the migration map after the page exists (his call); migrate;
  remove the old Work queue page. The proof is one of his real requests through the new queue start to finish.
- **Docs session** session_01CXLi5mJhFzxzYyt6wifw6Y keeps the repo copies in line with the Claude Docs on request.
- **Open on his side:** Pulse becomes a communications inbox later (deferred). Intake forms defined after the base
  system exists. The audit team isn't proven.

## 4. Known faults that still bite

Staging's database drops test sign-ins (#2079, #2171), which step 3 pre-checks and waits out. The 3-way sync reverts
any server change without a delivery record (use the release path or the coming direct-upload route). Batch's key was
refused with 401 on 2026-12-18 (an open Urgent ticket). Old Work-queue tickets: about 300 open, frozen until migration.

## 5. How to run the role

- Keep your own context small; hand off at 200k with a file like this one.
- One short message to Jason per real result or decision, never operational relays.
- Builders and short sessions on Sonnet, each started from its ticket with the ticket, the task, the expected result
  and its limits; they report to you; you verify with evidence before telling Jason.
- Cost: a builder that ran to 612k context cost $30; the CEO sessions $47–314. Watch sizes.
- Your first act: read this file, confirm to the outgoing senior CEO that you have it, then send Jason one short
  message that you've taken over and what's next (step 3's live check, then the mockup).
