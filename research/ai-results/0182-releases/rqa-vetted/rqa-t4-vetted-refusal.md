VERDICT: CHANGES

Pass:
- Releases.php:refusedAtPublish: the demotion to staged touches only a vetted, unpaused release, and it clears vetted_by and vetted_at. No unchecked release is published. publish() is still the only path to live, and nothing here calls it.
- Releases.php:autoPublish: it now returns refusedAtPublish() on a RuntimeException. Nothing in the diff calls publish() or autoPublish() again, so the code itself has no re-entry or loop.
- Releases.php:refusedAtPublish: the ticket uses a deduped key (pub-refused:<id>) and is wrapped in try/catch with error_log. A GaugeTasks failure cannot break the release flow or lose the state change, since save() runs before the ticket call.
- Releases.php:refusedAtPublish: the ticket is created via auditOpen only and spends nothing. It touches no person's ticket (the parent_id update applies only where parent_id IS NULL). It answers no Founder ruling and makes no outside call.
- publish-refused.php: 7/7 covers the demotion, the record note, a single ticket, parentage, a deduped second refusal, the paused case and the call site.

Fix before live:
1. Releases.php:refusedAtPublish: the state is demoted from vetted to staged, which only holds if no tick re-vets a staged release. The diff does not show what picks up staged releases. Which function sets vetted again (the review-verdict event, the 5-minute backstop) is not in the attached files, and the test never exercises it. #410's refusal is "Its review isn't finished". If that gate is still unfinished, re-vetting and re-refusal would run every tick (a loop). If it re-vets, the dedupe stops a second ticket, but the note is re-written and the release flaps each tick. What fixes it: show the re-vet path (or add a test that runs it once on a demoted release) proving it does not re-vet without a new passing verdict, or record a refused flag (e.g. a site_release_settings key pub-refused:<id>) that the re-vet path checks before calling autoPublish again, cleared when the release is rebuilt or replaced.
2. Releases.php:refusedAtPublish: the dedupe is not shown to hold after the ticket is closed or done. auditOpen's behaviour on a closed ticket with the same key is not in the attachments. If it reopens or ignores, a later refusal either spawns a stray duplicate or goes silent again. What fixes it: add a test case that closes the ticket and refuses again, and state the expected result.
3. Releases.php:refusedAtPublish: the first note is written with a user id of 0 on a release the system moved. Please confirm that self::note($r, ..., 0) is the normal system author in this file. It is not shown, and 0 may be rejected or attributed to the wrong user. What fixes it: use the same system id that the other automatic notes use.

Suggested, not blocking:
- The test's "stays Vetted" case runs against a state with `paused` set directly in SQL, not via the migrations path that really sets it. Add one run through the real pause route.
- The ticket text says "name the old zip under 'replaces'", which assumes #426 only. For #410 (review unfinished) the way forward is to finish the review, not to rebuild. Branch the wording on the refusal message.
- mb_substr truncation at 300 and 400 chars is fine, but log the full reason to error_log so nothing is lost.
- Priority 2 on the audit ticket: confirm that is the intended level for a P1 release's refusal.

Prior Ruling Check:
- decisions/0180 note 2026-12-03 item 1 (V12 roster): my lane is the Release & QA Engineering Lead (roles 20–22); this review is within it and Tier 4.
- decisions/0182 §7 (Accuracy): moving a stage only on evidence and reconciling on each event. Demoting to staged on a refusal fits; item 1 above is the open reconciliation question (does anything re-advance without new evidence).
- decisions/0182 §1 (Speed and the backstop): the 5-minute backstop "catches only what no event reached", which is why the re-vet path in item 1 must be shown not to loop.
- decisions/0182 §2 (Spending): the change adds no spending; one audit ticket only.
- decisions/0182 note 2026-12-04 (bootstrap): this verdict is recorded as the Release & QA Lead's and I submit nothing myself; release 0 must pass once before anything ships on "the system will approve".
- CHARTERS (PM) `never`: the change takes no person's ticket and sets no priority a person set, and it creates the ticket under the release's own ticket only where parent_id is empty.