PLAN:
- The ticket's code (app/lib/StatusReport.php, app/scripts/status_report.php) is already in place, so I make no code change. What is missing is the FAQ page app/ui/faq/status-report.md (a new file); the tests under tools/ are written by the applying session.
- Add the FAQ page describing the Status report (what it is, who gets it, how to run it, that it is read-only).
- Assumes: QueueRead::export($pdo, false) returns ['n' => int, 'tickets' => [...]] with each ticket carrying id, section, stage, role, status, next and title keys. QueueRead::ticket builds those entries and was not given, so the key names are unconfirmed.
- Assumes: FounderMail::founders($pdo) returns a list of account ids, DailyReport::owners($pdo) returns [id => [email, name]], Mailer::send($email, $subject, $body, $name) is callable that way, and ControlLog::add($pdo, 'control', 'status_report', $text) is the right signature. None of these were given.
- Assumes: Staging::here() returns a bool.
- Not changed: no tables, no migration, no new limit. The report reads only, and its single write is a control_log line plus the Mailer::log row.

FILES:
app/ui/faq/status-report.md @ new

CHANGES:
=== app/ui/faq/status-report.md ===
<<<<<<< OLD
=======
# Status report

**What it is.** An emailed, read-only list of how every open Work queue ticket is being handled. It is drawn from the queue's own records (the same read as the queue read API), so the ticket count in the email equals that read's count.

**Each row shows:** the ticket id and title, its section, stage, role, status and what comes next.

**Who gets it.** The Founder only. It is never sent from staging.

**How it runs.** `php app/scripts/status_report.php` sends it. Add `--dry` to print the report and send nothing.

**What it changes.** Nothing in the queue or the releases. It records one control log line, "Status report sent: N tickets", and the mail's own entry in the mail log.

**If it does not send.** It says so in plain words: no Founder address on file, or the queue read did not add up. Nothing is sent in either case.
>>>>>>> NEW
