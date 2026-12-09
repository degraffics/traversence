I can't draft the code changes for this ticket yet, because the ticket gives me three condition names and nothing that lets me write code against them. Anything I produced now would be invented, and a session applying invented code "as written" is exactly the failure mode to avoid. Here is what I have, what's missing, and a proposed plan that is safe to confirm.

**What the ticket text gives me**
- Three Tier 4 conditions on the #434 queue-truth change: (1) Undo for approve, (2) R3a never extends a Tier 5 ruling, (3) the data_reason exemption stated.
- Done-when: each condition is in code with a test, and Release & QA rechecks and records a pass.
- Origin: Release & QA batch msgbatch_016xpnQWTx6KvpNVSMJ9ys6J, recorded on #368. #434 shipped before the conditions were met.

**What I cannot know from here**
- The #434 code itself: file paths, the approve action's current shape, how a ruling or tier is stored, what R3a refers to in the rule text, and what data_reason is (field, column, or parameter) and where it's currently exempted or not.
- The exact wording of the three conditions in #368. The ticket paraphrases them; the batch result is the authoritative statement, and I haven't seen it.
- The test framework and conventions in use (PHPUnit or otherwise), and whether Undo should be a state transition, a reversal record, or a delete.
- Whether Undo must be bounded (time window, only if no downstream action has consumed the approval).

**Questions the session needs answered before coding**
1. For Undo: what state does an approved item return to, and what happens if work has already started on it?
2. For R3a: what is a "Tier 5 ruling" in the data model (a flag, a decision reference, a tier field), and what does "extend" mean here: re-approving, auto-carrying a ruling to similar items, or widening its scope?
3. For data_reason: which code path exempts it today (or fails to), and is "stated" a code comment, a validation rule, or user-visible text?

**Proposed plan, once those are answered**
1. Pull the three conditions verbatim from #368 and the batch result; paste them into the ticket so each has a testable sentence.
2. Read the #434 approve path and write one failing test per condition first.
3. Implement each condition as a small, separate change:
   - **Undo for approve:** a guarded reverse transition, logged, refusing when the approval has been consumed.
   - **R3a guard:** a check at the point a ruling would be applied or carried forward that rejects anything whose source is a Tier 5 ruling, with a clear error.
   - **data_reason exemption:** an explicit named constant or rule listing the exemption, referenced by the validation code, with the reason stated beside it.
4. Run the tests, then hand to Release & QA for the recheck and have the pass recorded on #368 and #373.

**Constraints I'll keep when writing the code:** PHP 8.0 syntax only (no 8.1 features such as enums, readonly properties, or never return types), and the changes must stay within what R3, R7, R11 and R37 permit. I haven't been given those rule texts, so I can't confirm compliance until I see them.

Send me the #368 condition text, the #434 diff or the files it touched, and the R3a rule text, and I'll turn this into concrete code and tests. If you'd rather I proceed on assumptions, say so and I'll label each one explicitly in the draft so the applying session can verify them before committing.
