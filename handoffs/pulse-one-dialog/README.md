# pulse-one-dialog: a Pulse case opened in place is part of the page

The UI/UX manager, 2026-12-02, on the gate 1 ticket "Pulse: the open case stays a modal dialog under a tool's pop-up (two
dialogs)" (task-seed-10, item 4). `app/ui/pulse-ui.php` from the live copy, two lines in `open()` and `home()`. Test:
`tools/pulse-tests/one-dialog.cjs` on the design harness (`handoffs/design-harness`; the staff login now also needs
`$_SESSION['tv_staff']` and a `staff_accounts` row with `level = 'executive'`): before 6 of 12, after all pass (rows
`dailyrep:` for the tool, `outreq:` for Work on it).
