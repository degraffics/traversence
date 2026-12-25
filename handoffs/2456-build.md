# #2456: the 2-day reminder of a question that waits for Jason (release 2a, built and live, 2026-12-25)

**Live** as Release #856 (11:30 UTC, sync a453927): `support-founder-remind-2456.zip`, sha256 f52a0a75…, PR #2923.
**Its words, corrected after Jason's ruling of the same day,** live as Release #857 (12:12 UTC, sync 7140737): `support-reminder-words-2456.zip`, sha256 1ca85e2d…, PR #2927.
Both byte-checked by the site. Plan: `2456-plan.md` (r8; part 2b is #2460's). Map: `2456-map.json`. Words: `2456-design-r3.md`. Evidence: `2456-release/release.json`,
`2456-words-release/release.json`. The rule as built: `decisions/0184-the-support-queue.md`, the last note (PR #2925).

## Open on #2456
- **No real reminder has gone out.** The first is ticket 5's, due 2026-12-27 06:38 UTC. Its thread must then say that it was sent ("email accepted by the mail server"), or held or failed and
  what happens next. If it says none of these, the CEO reminds Jason by hand. The Project Manager watches for it (outcome move 22215).
- **Ticket 5's page on live wasn't read by the builder.** The live read ran (Actions run 51778405096), but its artifact is on a host the session couldn't reach.
- Never checked: Gmail or Outlook, a push on a device, PHP 8.0, MySQL 5.7. The look on Jason's own devices waits for his return.

## For #2460 (2b)
- **The scope changed:** Jason's ruling (0184 §2's note of 2026-12-25 ~11:35 UTC, PR #2924, moves 22199 and 22224) replaces the 7-day close of a wait on him with a weekly reminder after
  the first. Plan 2b's B1 (the close) and what hangs on it (B10, B12, the count in B16) need planning again. Every other requester keeps the 7-day close.
- **One key means one reminder today:** `FounderMail::supportKey` is ticket, brief and the line it was asked on, and `once()`, the hand message, the CEO's task and `founder_mail_sent` all
  rest on it. Weekly ones need a key for each round, without breaking a hand message under today's key.
- **Words that go untrue with the weekly ones:** "one reminder for each question" in FAQ 180/0020, 180/0080 and 030/0930, and in `Notify::KINDS['founder.reminder']`; "counts as the one
  reminder" in 0080 (content editor, move 22230).
- **A test to add:** in `FounderMail::remind`, the `waits()` read just before `Notify::retryEmail`. Taken out, `founder_remind.php` still passes (Release & QA, move 22195).
- With two Founder logins each gets the reminder, but delivery is read from the first message only.

## Found outside, with the Project Manager
A ruling cut at 1,500 characters (22206); `hasMarker` fooled by evidence (22207); `next_step.php` on an empty database (22208); release-send.yml's `pull_request_target` runs end in
startup_failure, its push runs work; three FAQ folders with no `topic.md`, 46 files not shown on /faq.php (21725).

## What the system learned
- **Run a test in live's time zone, not only in UTC.** Live's PHP is at -07:00 and `Notify::now()` writes that. 118 of 118 passed in UTC while the code was 7 hours wrong (move 22162).
  `founder_remind.php` now runs in America/Phoenix by default; `FR_TZ=UTC` runs it in UTC.
- **Go by a check's exit code, not its last line.** `zipcheck.py` prints "Checked clean" under a BLOCK. It cost a no-go (move 22249).
- **A removed constant is a drop.** It needs the Tier 4 executive's Prior Ruling Check on the ticket and `"drops"` in the handover's json.
- **A phrase found on a page proves nothing about which file it came from.** "After 2 days…" showed on /faq.php from 030/0930; 180/0080 was never shown there.
- **Search for words without asking for text around them.** A pattern that wanted 90 characters after the phrase missed the sentence at the end of the email.
- **A ticket at confirmation takes no release.** The Project Manager reopens it, and the site's exported list follows a few minutes later.
- **Read `main` for new rulings just before a release goes out,** its words above all: this one landed minutes after the first release did.
