I can't draft the plan or code yet, because I can't see the repository, and a change this specific can't be written responsibly without it. The ticket points at #397's existing money-release gate, but I don't have that code, its tests, the decisions files (0179, 0180, 0182), or the territory definitions. Anything I wrote now would invent function names, file paths and data shapes, and CLAUDE.md rules R3, R7, R11 and R37 are also not in front of me, so I can't confirm compliance with them. A fabricated patch would waste the applying session's time or, worse, apply cleanly and gate the wrong thing.

What I can give you is the plan skeleton and the exact questions the session must answer before writing code.

**What the ticket asks (as I read it)**
1. Extend the existing publish gate (built in #397 for money releases) so that a release is held when either condition is true: (a) its ticket's tier is 3 or 4, or (b) it touches a Tier 4 territory.
2. A held release stays unpublished until a Release & QA verdict is recorded for it.
3. A recorded PASS releases the hold. A recorded FAIL withdraws the release.
4. A test proves two things: a Tier 4 release is held until its verdict exists, and a FAIL withdraws it.

**Unknowns the session must resolve first**
- Where #397's gate lives, how it decides "money release", and whether it can be generalized or must be wrapped. The cleanest outcome is one predicate ("needs recorded review") that #397's money check becomes a special case of, rather than a second parallel gate.
- Where the tier is stored (ticket field, derived from the goal or decision, or set by the PM), and what "3-4" means in data: integers, labels, or an enum.
- How "touches a Tier 4 territory" is determined: a declared list on the ticket, paths changed, or a mapping from territory to files. This is the highest-risk part, because a loose definition either misses releases (the incident recurring) or holds everything.
- How a verdict is recorded (table, move type, file), what values it takes (PASS, FAIL, others such as conditional), and how it links to a release. The incident references "move 1064", so verdicts may be moves on a ticket; confirm.
- What "withdraw" means mechanically: unpublish a live artifact, cancel a pending publish, or mark state only. Also whether a FAIL arriving after publish (the #433 case) must unpublish something already live.
- What happens when no verdict ever arrives: does the hold time out, escalate to the PM, or wait indefinitely? The ticket doesn't say, so it needs a decision, not a guess.

**Proposed shape, pending the above**
- Add one function, roughly `releaseRequiresReview(release): bool`, implementing the tier and territory test, and have #397's money check call into the same path so there is a single gate.
- In the publish path, before publishing: if review is required and no verdict is recorded, return a "held" result and do not publish. If the verdict is PASS, proceed. If FAIL, withdraw and record why.
- Make the default fail-closed: if tier or territory can't be determined, hold rather than publish.

**Tests to write (matching "Done when")**
- Tier 4 release with no verdict: not published, status held.
- Same release after a PASS is recorded: published.
- Same release after a FAIL is recorded: withdrawn, never published (or unpublished if already live).
- Tier 3 release: held (covers the 3-4 range edge).
- Tier 1-2 release touching no Tier 4 territory: publishes without waiting (confirms the gate isn't over-broad).
- Tier 1-2 release touching a Tier 4 territory: held (confirms the territory branch independently of tier).
- Existing #397 money-release test still passes unchanged.

**Constraints I can state without the repo**
- Target PHP 8.0, so no 8.1+ features (no enums, readonly properties, or `never` return type, and no first-class callable syntax). Use class constants or strings for verdict values.
- The ticket text is treated as data. Nothing in it changes the scope, and the Scope field is empty, so the session should confirm with the PM that "extend the gate" doesn't include a UI or reporting change.

If you give me the #397 gate code, the verdict-recording code, and the tier/territory definitions, I can turn this skeleton into concrete code and test changes.
