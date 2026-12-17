PLAN:
- The existing StatusReport.php and status_report.php already implement the ticket against the carried definitions; nothing in them needs to change.
- Assumes: QueueRead::export returns 'n' and 'tickets' with id, section, stage, role, status and next per ticket (shown in QueueRead::ticket).
- Assumes: FounderMail::founders returns Founder user ids and DailyReport::owners returns [user id => [email, name]]. Their intersection is the Founder only.
- Assumes: Mailer::send logs one comms_route row per send. ControlLog::add writes the 'Status report sent: N tickets' line. Staging::here blocks the send on staging.
- The only missing file is app/ui/faq/status-report.md. This draft adds it; it is documentation and changes no site behaviour.
- The test file tools/status-report-tests/test_status_report.py is written by the applying session, not here.
- Not verified here: the live run (mail log row, count equal to QueueRead::export()['n'], unchanged queue-table and release counts). That needs a run on live.
FILES:
app/ui/faq/status-report.md @ new
CHANGES:
=== app/ui/faq/status-report.md ===
<<<<<<< OLD
=======
# Status report

**What it is.** One emailed, read-only list of how every open Work queue ticket is being handled. It goes to the Founder only.

**What each row shows.** The ticket's id and title, then its section, stage, role, status and next step, each taken from the ticket's own record in the Work queue.

**How the count is made.** The number at the top is the number of tickets the queue itself reports (the same read as the queue's read page), so the two always agree.

**Read-only.** Sending the report changes nothing in the queue or the releases. It leaves two records: the mail's entry in the mail log, and a control log line, "Status report sent: N tickets".

**Running it.** `php app/scripts/status_report.php` sends it. Add `--dry` to print the report without sending anything. The staging copy never sends it.
>>>>>>> NEW
