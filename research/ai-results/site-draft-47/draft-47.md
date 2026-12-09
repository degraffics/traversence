I can't produce a usable plan or code changes for this ticket yet, because the ticket doesn't give me what the work depends on, and I'd have to invent it.

**What the ticket tells me**
- Four suites fail the same way on the live files: m1, collect-balance, complete-owed, and m1b's vendor-bill steps.
- The intended fix is bringing the harness schema into line with the live tables, and making each seed clear about what it counts.
- Success is every suite in tools/order-tests passing.

**What I don't have, and can't know from the ticket**
1. The failure itself. "Fail the same way" is stated, but the actual error or assertion output isn't included. I can't tell whether this is missing columns, renamed tables, changed constraints, or seed counts that no longer match.
2. The harness schema. I haven't seen the schema definition or fixture files in tools/order-tests, so I can't write a diff against them.
3. The live tables. I don't have the current table and column definitions to align against, so any ALTER or schema edit I wrote would be a guess.
4. The seeds. I don't know what each seed currently counts or what "clear on what it counts" should mean concretely (a named constant, an assertion on row counts, a comment, a helper).
5. The source handoff. handoffs/order-management-m2.md ("M3's first fix", Final hand-off) is cited as the source, but its contents aren't in the ticket.
6. Decision 0180. It's listed as the governing decision, but I haven't been given its text. The reference to a "hard money line" suggests vendor-bill and balance handling may fall under it, which matters for how far I can change behaviour versus only fixing the test harness. I won't assume what it permits.

**Why I'm not drafting code anyway**
Writing schema changes or seed edits without the real files would produce plausible-looking code that may not match the live tables. The session applying it would then be applying fiction as written. For something touching order and vendor-bill money paths, a wrong schema assumption could also mask a real bug behind a green run.

**What I need to proceed**
- The failing output from one of the four suites (the first error is enough).
- The harness schema/fixture files in tools/order-tests.
- The live table definitions for the order, balance, owed, and vendor-bill tables.
- The seed files for the failing suites.
- The M3 section of handoffs/order-management-m2.md and the text of decision 0180.

With those, I can give you a precise plan: which harness definitions change, what each seed asserts about its counts, how to verify each of the four suites, and whether anything strays outside the "harness only" scope. Within that scope I'd keep changes to the test harness and seeds and flag anything that would require touching live application code.

Send those over, or point me at the repo paths if the session can read them, and I'll turn this around.
