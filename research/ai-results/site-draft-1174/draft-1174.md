PLAN:
Verification pass; no behaviour change is required. I read each Done-when clause against the given files and found it already met.
- app/lib/UsageMeter.php:
  - LIMIT parses "(limit seven_day… NN%, resets …)".
  - limitSignal() keeps only seven_day* records.
  - report() pauses only for (a) a live signal that is "rejected", or "allowed_warning" at or past claude_week_stop_pct, or (b) Jason's newest reading that is fresh (READING_HOLDS 86400, in the week) and at or past the stop.
  - The estimate (`pct`) is computed and shown and is never read in the pause conditions. pausedWhy() returns '' unless paused.
- app/lib/TaskCall.php: start() has a single usage gate, UsageMeter::pausedWhy(). I found no other use of the cost estimate. Its only cost reads are the KINDS dollar limits sent to the job.
- app/admin/sections.php (Thresholds & gates, "Claude this week"): the text "An estimate only: it never stops anything." is present, and the stop copy names the reading and the signal.

Assumes:
- Thresholds::GATES defines claude_week_stop_pct (default 75), claude_week_reset_day and claude_week_reset_hour, because report() and weekStart() read them with Thresholds::get.
- SearchIndex::state / setState exist, because UsageMeter::readings() and addReading() call them.
- outcome.py writes "(limit seven_day … NN%, resets …Z)" into the call outcome body. It is not in the files given, so I cannot verify the output format.

Test for the apply session (under tools/): UsageMeter::pausedWhy with
- an estimate over the stop and no signal → '';
- a rejected seven_day signal → paused;
- an allowed_warning at or past the stop → paused;
- a fresh in-week reading at or past the stop → paused;
- a stale (over 24h) or pre-reset reading → not paused;
- a newer reading under the stop → not paused.

FILES:
(none; nothing changes)

CHANGES:
(none)
