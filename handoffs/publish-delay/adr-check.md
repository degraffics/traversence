# ADR manager's check: §2B Publish & Runner Delay Fix (Jason's FRD, 2026-12-02 ~21:05 UTC), 2026-12-02

**Verdict: open, on already-set ground.** No decision sets how the site learns that a look's run started, finished or lost
its verdict. Already set, and kept (cited, not reinvented):

| Part | Already set: source |
|---|---|
| The before-and-after check, before = staging just before the change | 0179 Piece 3 DB1; `BeforeAfter.php` |
| No answer: asked again once, then a Work-queue ticket | 0179 Piece 3 (`LATE_MINUTES` 60, `GIVE_UP_MINUTES` 120, ruling 1 of 2026-11-28) |
| The verdict pings the site at once; releases_tick every 10 minutes is the fallback | Jason, 2026-11-28 ("Push to live should be done immediately, upon pass"); `beforeafter.yml`; `BeforeAfter::tickLine` |
| W3: reuse the last after look as the before look | 0179 DB1's note of 2026-12-02, **only once the 2026-12-02 note's order 2 is live** (not live: not built here) |

**Measured (git and GitHub Actions, 2026-12-02):**
- #381: its after look finished at 15:17, but its verdict never reached main. `Commit the verdict` hit a conflict in
  `site-audit/results/beforeafter/audit.json` with another run, every retry failed, and the step still passed (the push loop
  ends 0). The site waited for `LATE_MINUTES` and asked again at 16:19, then published at 16:32. **74 minutes lost.**
- #383: the site asked for its before look at 19:12:20, but GitHub's run only started at 19:22:59 (repository_dispatch
  latency). Until 60 minutes pass, the site can't tell a dispatch that never started from a look that's still running, and
  its card says only "asked N min ago".

**Built (B):**
1. `beforeafter.yml`: the verdict's commit never loses to a concurrent run. On a conflict it resets to main, writes its own
   `<N>.json` again and re-merges `audit.json`. Six tries; if it still can't push, the step fails with an error. Each run is
   named `before-after #<N> <phase>`, so the site can find it.
2. `BeforeAfter.php`: the one re-ask (rule kept: asked again once, then the ticket) comes as soon as the evidence shows the
   look won't answer: no run 10 minutes after asking, or a run finished with no verdict on main 5 minutes later. It no
   longer waits out the 60 minutes, which stay the fallback. The card and the Releases page say what the run is doing
   (not started yet, running since …, finished), with its link.
