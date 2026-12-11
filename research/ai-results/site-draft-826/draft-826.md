PLAN:
- Cannot be completed correctly from what I was given. The report needs table and column facts and helpers I was not shown, and guessing them would break R3 and R7.
- Assumes: PlatformCounts::top(PDO, metric, days, limit, like, minVisits) returns k => ['n','visits'] (given). The 'land' metric's key shape is unknown to me.
- Assumes: listing_invites and listing_claims tables, with created_at and an approved/status column. Their schema was not shown.
- Assumes: Billing/Plan expose a paying count. Neither was shown, nor the method that returns it.
- Assumes: Thresholds::GATES needs entries for the ladder targets (10 / 73 / 100) and the top-N for taps. Thresholds.php was not given, so I cannot add them (R "Limits are Thresholds settings").
- Assumes: staging-tables.php needs ladder_reports classed (R14). That file was not given.
- Scheduler.php changes are clear (add the ladder_report_tick JOBS entry plus AUTO), but cron presets have no "weekly Monday" option, so a new preset is needed. Doing that without the other files would ship a half-change.
- No CHANGES given: a partial change would break R14 and the Limits rule.

QUESTIONS:
- Please carry app/lib/Thresholds.php, app/lib/staging-tables.php, the listing_invites and listing_claims schema (migration or ensure), and the Billing/Plan paying-count method. Is there any multiplier "partnered" source (Claims or MarketBiz stage)? If not, I will report 'not tracked yet'.
