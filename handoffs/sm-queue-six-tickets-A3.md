# sm-queue-six-tickets, Release A3: the Alert fold takes a Closed source (2027-01-02 ~02:25 UTC)

Ticket: support #644 (key sm-queue-six-tickets). Diagnosis move 4987, decision 4990. Built by session_01CXLi5jNabze93X5fwM3KPM on Sync
4f0d303 (2027-01-02 01:58 UTC, Release B #975 live). Claims (release sm-queue-six-a3-644): `app/lib/SupportRun.php::foldAlertTickets`,
`app/lib/SupportQueue.php::merge`, `app/ui/faq/180-work-queue/0188-support-move-not-applied-own-ticket.md`.

## What is built

- `SupportQueue::merge(..., ?callable $within = null, bool $intoClosed = false)`: with the flag, the "is closed: reopen it" refusal is
  skipped; nothing else changes; the kept ticket's status is never written (the source stays Closed).
- `SupportRun::foldAlertTickets`: no longer skips a Closed source; passes `null, true`. The only caller that does: website/api/support.php
  (six args), SupportIntake and SupportSettle (seven) keep the refusal for every person's merge.
- FAQ 0188 and both doc comments say so. The change is `handoffs/sm-queue-six-a3-build/live-to-build.diff`.
- Test: `tools/support-tests/test_move_fail_no_ticket.php` case (8): 5 of 7 FAIL on live, 26/26 on the build.
- Handover: `releases/handover/sm-queue-six-a3-644.zip` + `.json` (tier4_roles cto); map `handoffs/644-sm-queue-six-a3-map.json` (map_check Go).

## State

Designed (decision 4990), built, tested, zipped, handed over on a claude/ PR. Not merged; gates to record on the zip's sha256: planning,
design, build, CTO tier4 (and the Privacy & 0066 Guard's if release_send names it).

What the system learned: a fold that skips a target state its own data always has (every Alert ticket named a source that was Closed by
the time the fold shipped) folds nothing and says nothing; a sweep's Done-when needs the live count of what it should move (the open
Alert tickets), not only a test with an open target.
