PLAN:
Assumes: DraftCheck::onStaleApply, TaskCall::onAsked and TaskCall::machinery exist as given in the files and already do what the ticket describes. The drafted files show G15, G17 and G20 wired in; I change only what the files show is still wrong, and I could not run the code to check the live behaviour.
Assumes: send.py's --team-ticket fence is outside the files in scope and is not changed here. TaskCall::fenced() already refuses every build call (apply, scope and the rest, not only verify) for a ticket the Team holds under front:<id>, so a Founder-held ticket gets no apply call from this code.
The one gap I can see in the given code: fenceWhy() takes a `$brief` argument that is documented as unread, so a ticket with brief_to founder but no front:<id> setting is not fenced. I cannot confirm what briefFor/brief_to stores or where it is read, so I make no change for it and raise no blocking question.
No code change is justified by the files given: the ask-ended-as-asked path (outcome(), onAsked()), the stale-apply path (outcome() calls DraftCheck::onStaleApply) and the site-unreachable retry (outcome() reads machinery() and siteMisses()) are all present and consistent. A change here would be a guess at the live failure.
FILES:
CHANGES:
QUESTIONS:
- The given TaskCall.php and DraftCheck.php already contain the G15, G17 and G20 handling the ticket asks for. Which live call (call id or ticket) still ends RESULT: fail or raises a help request, and what is its outcome record's text? Only that record shows which branch of TaskCall::outcome it misses.
