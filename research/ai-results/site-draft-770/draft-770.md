PLAN:
I can't give a correct change from what I've been given, so this draft has no CHANGES and I'm asking the questions below.

- Missing code: the live code for `tv_cb_wq_trow` and `GaugeTasks::sendBrief` is in the files I have. The Needs Founder fold (oldest-only cut, "1 of N waiting", the Decide button) already sits in `tv_cb_wq_list`, so the two Needs Founder items in the Brief are already live.
- `auditOpen`: it takes `$owner` and has no lane argument, and it calls `self::add('area:audit', ...)`. I was not given the Site health finding path, so I cannot tell whether a Site health finding reaches `auditOpen` at all.
- `faq.md`: the file given is only its header comment. The Needs Founder entry lives in a file under `app/ui/faq/` that I was not given, so I cannot edit it. By the rules, faq.md is also written by the apply session.
- Assumes: `TeamRoster::LANES` includes `'it-manager'` and `TeamRoster::laneName($pdo, 'it-manager')` returns "Release & QA Engineering Lead", as `tv_cb_wq_trow` and `tv_cb_wq_tables` already assume.

Why no OLD/NEW blocks:
- Complete-brief gate on re-read: `GaugeTasks::sendBrief` already refuses an incomplete brief, because `move()` calls `gate()`, which lists the missing `BRIEF` fields, so nothing empty reaches `FounderMail`. It does not name "A and B" parts separately, but the gate already names each missing field.
- Brief stage → Backlog: `tv_cb_wq_trow` already routes a draft Resolution to Backlog with its missing fields in the sub-line.
- Re-check at read: `tv_cb_wq_trow` uses `$tier5 = ... && $sg === 'waiting'` but does not re-verify that the brief is complete at read time. This is the one real gap in the given code, and I can't safely patch it without knowing whether a "waiting" brief can become incomplete after a send (a field edit is blocked outside `brief` by `briefEdit`).

QUESTIONS:
- Which code path opens a ticket for a Site health finding with no owning area (file and function)? `GaugeTasks::auditOpen` takes an owner argument and I was given no caller, so I can't say where to route to `it-manager`.
- Should the re-check at read also demote a `waiting` Resolution with an incomplete brief back to Backlog? Today `briefEdit` blocks field edits after send, so it cannot become incomplete, and a demotion would add a state transition the Brief doesn't specify.
