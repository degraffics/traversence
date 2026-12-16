# #2035 Tier 5: the ADR manager's check, and the Decision Briefs left (2026-12-16)

The deciding PM's triage (#2035, release #605; runs 49838208633 and 49841708566) marked 20 tickets Tier 5. The ADR manager
(a session mirroring the role, R0) checked each against `decisions/`, `faq.md`, the Terms/Privacy texts (0142,
`handoffs/founder-briefs/131-legal-texts-review.md`) and Jason's recorded rulings (to move 13497, #2035). Each verdict is
recorded on its ticket (role "ADR manager"). Only what no source settles reaches Jason, in the two briefs below.

## Verdicts

| # | Verdict | Source | Move |
|---|---|---|---|
| 702 | already set | R0 (Jason, 2026-12-03: every finding ends as a check); corrections are already typed and tallied (item 9, #612, `Corrections::TYPES`); R38: on events, not a daily timer | Do |
| 703 | already set | as #702 (its Decide ticket) | Close |
| 705 | already set | 0183 §2 (accepted 2026-12-12): the stages are Plan, Build, Implement, Confirm | Close |
| 706 | already set | as #705 (its Decide ticket) | Close |
| 739 | already set | 0183 §2 (Plan sets scope, goal, Done when), §3 (dispatch order); move 13497 (1)-(2) (the deciding PM triages with scope and Done when); move 13476 (no invented due dates) | Close |
| 1136 | already set | 0183 §3 and §11 (expedite and the Founder's lane, from #1136's moves 7899, 7967, 10043, 10078); expedite live | Do (its other repairs, ordered by the deciding PM under move 13497 (4)) |
| 758 | already set | 0181 §1 item 5 and its note of 2026-12-03 (2): the real purchase is Jason's own press on the checklist item, not a ruling; 0180 §4.1; as #129 (2026-12-03) | Do (his step once the sandbox checklist passes) |
| 124 | already set | Jason, 2026-12-03 ~16:05 UTC: pulled, he brings his pricing rework to the CEO (`founder-briefs/needs-founder-2026-12-03.md`) | On hold |
| 127 | already set | Jason, 2026-12-03 ~16:14 UTC: Order #12 comes back through the in-admin money-record correction flow (0178), not a brief; M2b stays paused | On hold |
| 135 | already set | 0163 (the fallback copy when Bluehost is down); the ADR check of 2026-12-03: briefed only if B.6's capacity test fails | Do (B.6 first) |
| 1321 | below Tier 5 | 0161 §6 already releases a claim "when the work is dropped"; closing a withdrawn release's record carries it out (0180 §3 Prior Ruling Check passes): Tier 4 (CTO) records the check, a Tier 2 tools fix | Do |
| 1322 | below Tier 5 | as #1321 (its Decide ticket) | Merge into #1321 |
| 131 | open | Brief 1a | Merge into #1164 |
| 113, 1164 | open | Brief 1a (0142: texts are attorney-reviewed before they publish; publishing earlier amends it) | #113 on hold; #1164 the brief |
| 134 | open | Brief 1b | Merge into #749 |
| 748, 749 | open | Brief 1b (0181 §4: "Lifting it is Jason's call alone: the date and the Search Console account") | #748 on hold; #749 the brief |
| 1160, 1169 | open | Brief 2 (no decision covers verifying a person; biometric data is high-risk, 0180 §4; `design/identity-verification-reference.md` §3) | #1160 on hold; #1169 the brief |

Counts: already set 10, below Tier 5 2, open 8 (two briefs).

---

## Brief 1: Launch: the legal texts and the search lock (#1164, #749)

**Decision (nothing changes on the site yet).** Two rulings the launch waits on; both are yours under the decisions.

1. **Territory or rule:** (a) 0142: the Terms, Privacy Policy and Seller Agreement are attorney-reviewed before they publish;
   publishing earlier amends 0142 (0180 §2). The Mission's boundaries and Money (refund terms). (b) 0181 §4: lifting the
   search lock (date and Search Console account) is yours alone. Public addresses and routing.
2. **Options and impact:**
   - **1a. Legal texts** (full brief: `handoffs/founder-briefs/131-legal-texts-review.md`, sent 2026-12-03, unanswered):
     - **A.** Publish all texts before the code freeze (Dec 22); the attorney's review advised, not required (as 0164's
       note for regions). Launch isn't held; the Seller Agreement's shield clauses go live unreviewed.
     - **B.** Publish nothing until an attorney signs every text. Lowest risk; sign-up and checkout wait on the attorney's
       date and fee (R36).
     - **C.** Split by risk: the Platform Terms and Privacy Policy publish before the freeze (sign-ups and our Shop);
       Marketplace sellers go live only after an attorney reviews the Seller Agreement and the store-policy master.
       Our Shop launches on time; Marketplace selling may start after Jan 1 (it already waits on your payment keys).
   - **1b. The search lock:**
     - **A.** Lift it when the Dec 31 go/no-go finds the Launch Checklist complete (an event, not a set date; Jan 1 if it
       passes); Search Console under the company's Google account. Search opens with launch.
     - **B.** A later date after launch: weeks of live use before search traffic; no organic search at launch.
3. **Executive recommendation:** 1a **C**; 1b **A**.
4. **Your ruling:** 1a A, B or C; 1b A or B (and the Google account, if not the company's). Reply to the CEO.

If delayed: past Dec 21, checkout can't go live without published, accepted Terms (0142), and the lock's release can't be
scheduled inside the freeze. Cost: 1a A and C $0 now (C an attorney's fee for the Seller Agreement only); 1b none.

---

## Brief 2: Identity verification of a person, built in-house (#1169)

**Decision (nothing changes on the site yet).**

1. **Territory or rule:** Privacy and identity (0180 §4). New policy: no decision covers verifying a *person* (today only
   businesses, 0070). Your direction of 2026-12-03 is recorded: our own process, no outside service, for business claims
   and credibility scores, not regulated checks (`design/identity-verification-reference.md` §3).
2. **Options and impact:**
   - **A.** Approve stage 1 only: desktop-to-phone QR, the ID's back barcode read in the browser, name match (normalised),
     anything unsure to staff review; keep only the result, date and method, never the ID image or its data. No biometrics.
     Stages 2-3 (selfie match, liveness) come back as their own brief once stage 1 is live. $0 (a text ~1¢); most of the
     value; nothing to leak.
   - **B.** Approve all three stages now, the face match and liveness run on the phone so no face data leaves it. Fuller
     check; biometric consent and state laws (Illinois, Texas) apply, and the home-built liveness is the weakest part.
3. **Executive recommendation:** **A**.
4. **Your ruling:** A or B. Reply to the CEO.

If delayed: claims and credibility scores rest on business checks only (the Verify number and a rep's visit, 0070). Cost:
$0 beyond texts.
