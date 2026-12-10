PLAN:
I cannot safely draft this. The ticket asks for changes whose exact text is not in the excerpts I was given, so any OLD block I write could miss or mismatch.

- Item 4 asks for tv_cbg_bucket and tv_cbg_finding to become lib-callable, with thin wrappers left in control-console.php. The tv_cbg_dev excerpt shows that function's OLD text, but not what the lib version needs: how tv_cbg_dev builds `$now` from `$items` and `$find`, and what other code calls these two functions. Moving the rule and leaving wrappers is doable, but the lib function would need SiteHealth's open findings (`$find`), and the lib has no stated way to load them.
- FixFollow::onLive must reproduce the state read `$now` that tv_cbg_dev feeds forGauge, per gauge. That read comes from ControlGauges::detail for a given `dev:<id>` gauge, whose signature and return shape are not in the files I have. The open fix rows carry gauge `dev:<id>`, `rt:<id>` or `area:<slug>`, and I do not know which of these have an item list to re-check.
- The "once per release" guard is "like ReleaseWatch::get/put", but ReleaseWatch.php is not provided, so I cannot copy its storage (table, key, or a site setting).
- GaugeTasks::clearFix and triedFix can be written from the file as given (they mirror `advance()`'s done closure and `forGauge`'s clear). The rest of the ticket does not stand without the missing pieces.

FILES:
(none)

CHANGES:
(none)

QUESTIONS:
- Please add app/lib/ControlGauges.php (at least `development()` and `detail()`) and app/lib/ReleaseWatch.php (`get`/`put`/`onLive`) to the file set, so FixFollow can read item state and use the same once-per-release guard.
- For gauges other than `dev:*` (`rt:`, `area:`), what is the item state for a re-check? Should FixFollow skip them, leaving their rows open?
- Should a fix row whose gauge has no item in the current detail (a vanished item) count as a pass, or be left open?
- The brief says a fail keeps the row open with `done_how` 'Fix tried in <rel>, still failing'. Is writing `done_how` on an open row fine? `queue()` and `forGauge` ignore it, but nothing displays it yet, so the "one notice" would be only the release note and the ControlLog line.
