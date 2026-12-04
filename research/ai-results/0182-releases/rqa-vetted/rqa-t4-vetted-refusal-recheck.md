VERDICT: PASS

Pass:
- Releases.php:refusedAtPublish: the demotion to staged applies only to a vetted, unpaused release and clears vetted_by and vetted_at. No unchecked release can go live, and nothing in the diff calls publish().
- Releases.php:autoPublish: the RuntimeException path now returns refusedAtPublish(). It calls nothing again, so there is no loop. recheck-excerpts.md lists every autoPublish call site: intake (928), checkedByAdvocates on a verdict (1951) and the autopub: key (2020). The key is deleted before the call and is set only while paused. None is a tick re-vetting a staged release, and publish-refused.php asserts that exactly 3 call sites exist. My earlier point 1 is answered.
- Releases.php:refusedAtPublish: the dedupe uses auditOpen on pub-refused:<id>. It holds only while a ticket is open, and the test "a refusal after its ticket was closed raises a new one" shows a closed ticket gives a new, visible event. This answers my point 2, and it fits decisions/0182 §7.
- Releases.php:refusedAtPublish: note($r, …, 0) matches the existing system notes in checkedByAdvocates and the live-check pause, as excerpted. This answers my point 3.
- Releases.php:refusedAtPublish: the state change is saved before the ticket call, and the ticket sits in try/catch with error_log. A GaugeTasks failure cannot lose the demotion or break the release flow.
- Releases.php:refusedAtPublish: the way forward now branches on the refusal (a review refusal says to finish the review, otherwise rebuild on the live copy). The test asserts this. The full reason goes to error_log, and the notes carry it cut.
- Releases.php:refusedAtPublish: it spends $0 and makes no outside call. It touches no person's ticket (the parent_id update applies only where parent_id IS NULL) and answers no Founder ruling.
- publish-refused.php: 10/10 covers the demotion, the record note, one ticket, parentage, dedupe, a new ticket after close, the review wording, the call-site count, the paused case and the wiring.

Fix before live:

Suggested, not blocking:
- The review-versus-rebuild branch uses stripos($why, 'review'). A rebuild refusal whose message mentions "review" would get the wrong advice. Key the branch on the refusal type, not its wording.
- The paused test sets `paused` in SQL. Add one run through the real migration-pause route.
- The ticket is raised at priority 2. Confirm that is the intended level; under decisions/0182 §1 it sets the stall clock at 4 hours.
- The call-site test counts the string 'self::autoPublish(' (3), so a new call site fails it. That is the intended guard, but note that the definition line does not match the pattern and the count would need updating if one is added.

Prior Ruling Check:
- decisions/0180 note of 2026-12-03, item 1 (V12 roster): the Release & QA Engineering Lead (CTO) is a Tier 4 reviewer. This review stays within that lane and approves nothing at Tier 5.
- decisions/0182 §1 (Speed): events do the work and the 5-minute backstop catches only what no event reached. The excerpts show the backstop does not re-vet a demoted release, so the loop concern is closed.
- decisions/0182 §2 (Spending): the change adds no spend, only one audit ticket per open refusal.
- decisions/0182 §7 (Accuracy): a refused publish is reconciled to reality (back to staged, said on the record, ticketed) and never left Vetted in silence.
- decisions/0182 note of 2026-12-04 (bootstrap): this verdict is recorded as the Release & QA Lead's batch verdict. Release 0 must still pass once before anything ships on "the system will approve".
- TeamRunner::CHARTERS (project-manager) `never`: the change takes no person's ticket, sets no person's priority, answers no Founder ruling and spends nothing outside the set limits.