PLAN:
No change is needed in app/ui/app-shell.php. Nothing is drafted.
- The file as carried has no #C85A17. The admin count badge (.ta-b) and the phone tools-button badge (.ta-mb) both use var(--tv-btn-inv) on var(--tv-btn-inv-text), which is the badge fix #513 (badges-903-3.zip) shipped.
- The rest of the ticket (#515, the -2 resend with replaces, the byte-check and the Before-and-after re-run) is live-site work and not a code change.
- Assumes: the --tv-btn-inv and --tv-btn-inv-text tokens in app/ui/theme-tokens.php resolve to the 5.18:1 pair that #513 reported. They are defined outside this file and I was not given them.
- Follow-up for the PM: re-run the Before-and-after check on live; expect no contrast finding, then close #900 on that evidence.
FILES:
CHANGES:
