PLAN:
- Assumes: nothing beyond the file given. The ticket is a confirmation of #924's G22 behaviour, already live. I verified each item against the carried DraftCheck.php text:
  - noQuestion() exists and parse() skips none-like QUESTIONS lines (none, n/a, nil, nothing, "no questions", "no further questions").
  - FAILED = ['questions', 'stale'], so 'redraft' is not counted by failedChecks() or escalate().
  - FRESH is appended in feedback() after a 'redraft' check or an at-apply stale record.
- A gap in the live-steps check can only be confirmed by running the site and the G22 a-d cases in tools/batch-tests/draftcheck_test.php. I cannot run them here, and tests are the apply session's to run. No QUESTIONS block: nothing blocks.
- Per the Brief, I make no change to app/lib/DraftCheck.php and re-carry it unchanged for the byte-check. The apply session re-runs the tests and confirms the steps on the live site. If it finds a gap, it should come back as a new draft with the failing case named.

FILES:

CHANGES:
