# Hand-off: Builder (session_01CXLi5mKaLXGU51AXMoYhcn), 2026-12-03 ~00:45 UTC: advance-within-a-minute, then C, then the A-fix

The previous Builder session is near its context limit. This file has everything the next one needs. Report to the session
manager (session_01CXLi5hNdH1ADK777VHnCUJ) and the CEO (session_01CXLi5iCdnq53AU3mLSTS9w): one short line per release live.

## Where the releases stand (git `deliveries/releases/`, 2026-12-03 00:40 UTC)
- #385 Create new ticket: live 22:04. Rejected by Jason, so it is being rolled back.
- #386 publish-delay.zip (B): live 23:05, synced 23:07, byte-checked.
- #387 create-new-ticket-rollback.zip: its after look passed, but publishing refused it ("Changed on the live site since
  this release was built: app/ui/faq.md"). The cause: it was built on Sync 22:18, and #386 changed faq.md at 23:05. It is
  left staged and unpublished; a person can withdraw it.
- #388 create-new-ticket-rollback-2.zip: the same bytes, rebuilt on Sync 23:07. Staged 00:31, its after look running.
  Next: live, then the CEO starts the sync. Its ticket should go back to Building (queue.py needs the ticket's site id,
  which no session has; the CEO knows).
- **Rule learned:** build every release only on the sync after the one before it is live, never in parallel.

## Next ticket, ahead of C (the CEO's order, Jason 2026-12-03 ~00:45: "10 minutes is to long for things already approved")
"Approved releases advance within a minute: no 10-minute wait". The ADR manager (session_01CXLi5hxQXYM7BMVvok45Yt) was
asked for its check at ~00:40; wait for its answer, then `queue.py new`, then build on the sync after #388 is live.
Scope:
1. While any release is in flight (waiting for a look, staged, or stepping live), releases_tick runs every minute; when
   nothing is in flight it goes back to 10. `Scheduler::PRESETS['minute']` exists; `Scheduler::change('releases_tick',
   'minute'|'10min')` edits the cPanel line (R35). Today `BeforeAfter::tickLine()` forces `*/10` once and marks
   `tick_line_10min` in `site_release_settings`. Replace that with a switch on "anything in flight", flipping the line
   only when the wanted preset differs, so cPanel isn't called every minute.
2. Every event advances the release at once: the verdict ping (`website/api/releases-pull.php`, from beforeafter.yml's
   "Tell the site the verdict is in"), the release-ping, and a look's run starting or finishing.
3. A dispatch that hasn't started is re-asked after 3 minutes: `BeforeAfter::NOSTART_MINUTES` 10 → 3.
4. Reuse the last after look as the next before look (0179 DB1's note of 2026-12-02). Include it only if its prerequisite
   (order 2) is small; otherwise ticket it separately, right behind this one. Ask the ADR manager whether order 2 is live.
5. **A bug found in B (#386), the cause of #388's "21-minute missing before look":** `BeforeAfter::runFrom()` matches
   GitHub runs on `display_title === "before-after #<N> <phase>"`. GitHub names repository_dispatch runs after the event
   type, so `display_title` and `name` are both just `before-after`: the `run-name` in beforeafter.yml doesn't apply to
   them. The site never finds the run, and after NOSTART it re-asks a look that is actually running. For #388: asked at
   00:08:24, run 47000757595 started at once and took 23 minutes (a normal look). At 00:30 the site wrongly said "no run
   had started … Asked for it again", and the duplicate run 47003777092 was cancelled. The verdict came at 00:31:10 from
   the first run. Fix options:
   - (a) Ask through workflow_dispatch, which honors run-name with inputs. The workflow already has `inputs.release`, but
     the token needs actions:write, so check `GITHUB_DOCS_TOKEN`'s scope first.
   - (b) In `runFrom`, accept a `before-after` run created at or after `asked_at` − 120 s when it is the only release
     waiting, and return false (undecided) when several are.
   Lean to (b) unless the token allows (a). Either way, test it with `tools/publish-delay-tests/runs.php`, whose stubs
   used the wrong title and so passed.
Money, access and 0066 checks are unchanged. Files it touches: `app/lib/BeforeAfter.php` (claimed by this session for
publish-delay.zip; re-claim, `checkout.py release --session session_01CXLi5mKaLXGU51AXMoYhcn` first if needed),
`app/lib/Scheduler.php`, possibly `website/api/releases-pull.php` and `.github/workflows/beforeafter.yml`. FAQ: the
before-and-after entry (it now says "10 minutes … asks again"; make it 3, and say the site moves within a minute).

## Then C: staging-preview.zip (unchanged, built; `handoffs/staging-preview/`)
Rebuild on the sync after the advance release is live. Files: `handoffs/staging-preview/build/` (sections.php,
Releases.php, admin-releases.js, stg-bar.js, task_seed_15.sql, release.json). Check each against the live mirror first;
none of them changed since 51e34e6 as of Sync 00:35. faq.md = the live copy + `handoffs/staging-preview/faq-edit.md`'s
three edits, all inside "How does a change reach the site?". Claims are held by session_01CXLi5mKaLXGU51AXMoYhcn
(release staging-preview.zip). Send: `send.py … --allow-pending queue-moves,releases-parallel,team-agent-02-fix,team-agent-02-fix-2`
plus any stale rollback records.

## Then the A-fix ticket (after C is live)
The CEO's order of 2026-12-02 ~22:39, Jason's notes (from the CEO's message to this session):
1. A conversational PM intake: Title, Type and a Conversation thread, with .md, file and screenshot attachments through
   the one uploader. The PM agents infer tier, scope, needs and checks, and Done when; flag conflicts with ADRs, rules and
   claims; and learn from outcomes. Nothing is queued until Jason approves.
2. Type is the four request models: Fixing or Finding Issues, New Ideas, ADR / Vision / Rules, Asking for a Report.
3. No raw "Gauge or area" dropdown in the founder's view. The area is inferred; where a choice is shown, it is grouped and
   explained in plain words.
4. It can configure the Bookkeeper Ledger (/admin/backoffice/money) work under T4 read/prep: no money movement, no
   QuickBooks posting.
AI calls go through the site's own AI within the cap, every call counted (R36). No new sidebar item or orphan page. The
ADR manager checks it first, then queue.py. #385's code (`TicketIntake.php`, still on the server and uncalled; its tables
and seed rows stay) can be reused. The intake files (sections.php, control-console.php, the Work queue's JS/CSS) take one
`--change` claim at a time, starting from the newest live copy of each.

## Scheduled check-in still pending
trig_01Ne3iKAjxAfrgsZekg9Jnmy fires into the old session at 00:50 UTC. The new session should ignore it.
