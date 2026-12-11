<!-- Draft for decisions/0182-the-system-runs-the-work-pm-in-full-command.md: append after the note of 2026-12-10 (Jason's ruling 3).
     Ticket #1136. The build session fills <move N> with the queue move that records the CEO's approved scope for #1136. -->

**Note (2026-12-11, Tier 2; the CEO's approved scope for ticket #1136 with the Founder's approval of 2026-12-11, <move N>; carried out by
release pipeline-repairs-1136): the apply scope covers repository tooling. A change to §2.1–2.2.**
Source: `handoffs/pipeline-map-2026-12-11.md` §3 S14 and §5 order 4: "A path for tools-only tickets: a plan may name `tools/` and
`.github/` files; their draft and apply land on main with no site release (land.py already lands; send.py is not needed)… Suggest a
change to decisions/0182 §2.1–2.2: the apply scope covers repo tooling." Before it, §2.1's apply was "a fetched batch answer onto
the live mirror, tests, `send.py`" and §2.2's scope "the paths it may touch, from its plan" was read as site files only
(`DraftCheck::setPlan`: "A scope names the site files it touches"), so fixes to the pipeline's own runner (#1032, #82, #89, #700,
#47) could be neither drafted nor applied by agents; each ended in a question ("touches no site file", queue move 4874).

1. **§2.1, apply.** An apply is one of two, by the ticket's plan. A plan that names any site file (`app/`, `website/`, `trvgo/`) is
   a site release, unchanged: onto the live mirror, tests, `send.py`; tests under `tools/` stay the apply session's. A plan that
   names repository tooling (`tools/…`, `.github/…`) and **no** site file is **tools-only**: its draft carries those files from this
   repository's main, the same draft check runs on them, and its apply changes them in this repository on the call's branch
   (`pm-task-<call>`), runs their tests and sends nothing. The job lands the branch on main (`tools/pm-task/land.py`), and only when
   every file it changes is under `tools/` or `.github/`.
2. **§2.2, the brief's scope.** "The paths it may touch, from its plan" are the plan's site files, or, for a tools-only plan, its
   tooling files. Never both in one draft: a mixed plan is a site release.
3. **Evidence (Settled 7 unchanged: a stage moves only on evidence).** A tools-only ticket names no release, so Live and the
   byte-check don't apply. Its evidence is its commit in main: the job's outcome says "landed on main with no site release
   (<commit>)" only when main holds it; the site then asks GitHub itself and records "Landed on main: <commit>" as the Project
   Manager's. With that record the ticket moves Building → Implementation → Confirmation and its verify call starts; it is Done
   when every step is confirmed or, with no steps, when its verify call passed. A commit GitHub doesn't find in main doesn't count
   (a failed call, §2.4); GitHub not answering is asked again at the 5-minute backstop (Settled 1).
4. **What stays high-risk.** Nothing is loosened: a ticket's tier and the seven territories (0180 §4) decide as before, and a draft
   that touches `.github/workflows/` (the jobs that hold the repository's secrets and permissions) is high-risk: it waits for an
   executive's "Tier 4 review of the draft: pass" before its apply (0180's notes of 2026-11-28: never one of money, security,
   private data or 0066). **Suggest a change to decisions/0180 §4:** name "the repository's workflows and secrets" among the
   territories' detection lists (`TeamRunner::TERRITORIES`), so the Planning gate's tier sees it too, not only the draft check.
5. **Not changed.** A task call still never moves a stage, merges to main itself or changes a ticket (§2.5, R0); real money (R29);
   the limits per call (§2.2).
