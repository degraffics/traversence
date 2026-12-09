I can't draft a plan from this ticket yet, because it is too thin to act on, and a guess here would produce code that looks plausible and does the wrong thing.

**What the ticket gives me**
- Title: "Request a fix's follow-through: its check runs when the fix goes live, one notice"
- Goal: "Check runs when the fix goes live · one notice"
- Done when: "Requests clear by themselves"
- Scope: empty
- Brief: empty

**What I can't determine from it**
1. **What a "request" is.** I don't know whether it's a database row, a queue item, a ticket status, or something else, or which model or table holds it.
2. **What "its check" is.** It could be a verification job, a health check, a re-test, or a monitor. I don't know what it executes or where that logic lives.
3. **What "goes live" means.** It could be a deploy event, a merge, a status flip, or a feature-flag change. I don't know what signal the code can listen to, or whether that signal exists today.
4. **What "one notice" means.** I can't tell whether it is one notification per fix, one per request, or a deduplicated notice across several requests, who receives it, or through which channel.
5. **What "clear by themselves" means.** I can't tell whether requests should be closed, deleted, archived, or marked resolved, and under what condition (check passes only, or also on failure or timeout).
6. **Which files to touch.** Scope is empty, and I have no repository access here, so I can't see the existing code, naming, or conventions that R3, R7, R11 and R37 would apply to.

Anything I wrote now would invent class names, tables, and events, and the session applying it would be building on fiction.

**What I need to proceed**
- Fill in Scope and Brief, or answer the six points above.
- The relevant code or file paths (the request model, the fix/deploy hook, the notification code), pasted here or named so I can reason from the real structure.
- Confirmation of the "one notice" rule, since it's the easiest part to get subtly wrong (duplicates, missed sends, retries).

Once I have those, I'll return a concrete plan with the exact changes, written for PHP 8.0 and checked against R3, R7, R11 and R37, and I'll flag anything I still can't verify from the code you give me.
