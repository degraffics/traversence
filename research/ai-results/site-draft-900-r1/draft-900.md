PLAN:
No code change. The fix for this ticket is already in `app/ui/app-shell.php` and is live. Both admin count badges use the design tokens, not the failing colour:
- `.ta-b` (the rail badge) uses `background:var(--tv-btn-inv); color:var(--tv-btn-inv-text)`.
- `.ta-menu .ta-mb` (the phone tools-button badge) uses the same two tokens.
- No `#C85A17` appears in this file.

The ticket's brief says the tokens resolve to #E4DCC5 on #92400E (5.18:1, above the 4.5:1 minimum). That is read from `theme-tokens.php`, which I was not given. So I did not check it.

The remaining work is on the session that applies this, not a file change here:
1. Confirm #513 (badges-903-3.zip) and #515 (design-calls-904-2.zip) are live and byte-identical, as the brief states.
2. Re-run the Before-and-after check on live and expect no text-contrast finding.
3. The PM closes #900 on that evidence.

Assumes: `tv_theme_tokens()` (in `app/ui/theme-tokens.php`) defines `--tv-btn-inv` as #E4DCC5 and `--tv-btn-inv-text` as #92400E, as the brief states. Nothing in this draft depends on it beyond the contrast claim.

FILES:

CHANGES:
