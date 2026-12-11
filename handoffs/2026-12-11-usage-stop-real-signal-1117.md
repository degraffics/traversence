# The weekly Claude stop acts only on a real signal (2026-12-11, #1117)

Jason's ruling, Tier 5, 2026-12-11, through the CEO: "current usage is at 45% so an arbitrary pause on something that was
not actual got it fired". His real reading at 13:05 UTC: this week 48%, resets Tuesday 6:00 PM (Phoenix).

**What happened:** release #526 (A0, #1014) added `UsageMeter`, which estimated the week's share from task-call and session
costs at dollars a percent seeded from one reading (38% at 2026-12-10 23:15 UTC). The estimate passed 75% and
`TaskCall::start` started nothing from about 02:58 UTC: every agent call paused on an estimate while the real number was 48%.

**The release:** `usage-stop-real-signal-2.zip` (it replaces `usage-stop-real-signal.zip`, release #528, which withdrew itself on staging: see below; built on Sync 713059c, 2026-12-11 03:18 UTC; ticket #1117, lane it-manager).
Files: `app/lib/UsageMeter.php`, `app/lib/Thresholds.php` (claude_week_stop_pct's note), `app/lib/TaskCall.php` (a comment),
`app/admin/sections.php` (the Claude this week panel), `app/ui/faq.md` (one entry),
`app/migrations/2026-12-11_usage_reading_1117.sql`. Its `release.json` and the two files written new are in
`handoffs/usage-stop-real-signal/build/`.

## What stops now (the CEO's order on Jason's ruling)

- (a) a Claude call's own weekly rate-limit status in its outcome ("(limit seven_day … NN%, resets …)", outcome.py):
  `rejected`, or `allowed_warning` at or past `claude_week_stop_pct`, until the reset it names (the week's reset when it
  names none). `five_hour` statuses and `allowed` stop nothing (as #526: only seven_day was read).
- (b) the newest reading (by its own time) at or past the stop, entered within the last 24 hours
  (`UsageMeter::READING_HOLDS`) and inside the week in progress. A newer reading under the stop lifts it at once.
- The estimate (`report()['pct']`, `pct_is`) is shown on Thresholds & gates as "Estimate … An estimate only: it never
  stops anything", and is never read for the stop. Everything else in #526 is kept.
- Data: Jason's 48% at 2026-12-11 13:05 UTC added to `claude_week_readings` (safe twice; the Undo is in the file).

Tests (MariaDB 10.11, tv/tv, the live lib with the build over it): `tools/queue-tests/usage-meter.php` 48/48. Unchanged
against the live code: gate-calls 34/34, design-calls 34/34, step-ledger, task-call-test 48/48. Rendered with sample state
(runs; paused by a reading; paused by a rejected limit) at 1280 and 390, no sideways scroll.

## What the system learned

- A stop is for harm that is real (playbook principle 2). An estimate of a number the system can't read is a gauge, never
  a stop: #526's stated assumption ("the rest of the week's usage grows in step with the recorded spend") was the part
  that failed, and a failed assumption paused every agent for ten hours. A stop reads a real signal or a person's reading.
- A person's reading goes stale: it holds 24 hours and only inside its own week, so an old number can't hold work either.
- The outcomes of this week carry only `five_hour allowed` statuses (78 of them); no `seven_day` status has appeared yet,
  so signal (a) is unproven on live data until Claude sends one. Signal (b) is the one working today.
- A colour in CSS that nothing draws passes every look until something draws it: #526's bar green (#3F6212, not a palette
  colour) was first drawn on staging when this release gave the bar a width, and the design rules withdrew #528. A new
  part's colours are taken from `design-rules.mjs`'s PALETTE when it's written, drawn or not.
- The test database: `apt-get update && apt-get install -y mariadb-server`, start `mysqld_safe`, create tv/tv, and run with
  `DB_HOST=127.0.0.1 DB_DATABASE=lv_main DB_USERNAME=tv DB_PASSWORD=tv`.
