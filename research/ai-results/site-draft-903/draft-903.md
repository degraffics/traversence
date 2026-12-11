PLAN:
The `.ta-b` and `.ta-mb` rules in `app/ui/app-shell.php` already use `var(--tv-btn-inv)` and `var(--tv-btn-inv-text)`, the #E4DCC5 / #92400E pair the ticket asks for. The shell file has nothing left to change; the only possible cause is the token definitions in `theme-tokens.php`.
- I cannot see `app/ui/theme-tokens.php`, so I cannot confirm those two tokens are defined with the ticket's values. If they are not, the fallback is no background and white text, and the contrast would stay low.
- The ticket describes the badges as white on `--tv-copper`, so the pair may be missing from the live `theme-tokens.php`, or the live page may predate this code. A person or a live check has to settle which.
- I also cannot read the live page, so I cannot measure the 4.5:1 result at 1280 and 390.
- Assumes: `theme-tokens.php::tv_theme_tokens` defines `--tv-btn-inv` and `--tv-btn-inv-text`. A draft must not guess that, and I was not given the file.
- No CHANGES: `app/ui/app-shell.php` already matches the ticket's fix, and any change would be a guess.

FILES:

CHANGES:

QUESTIONS:
- Does `app/ui/theme-tokens.php` define `--tv-btn-inv: #E4DCC5` and `--tv-btn-inv-text: #92400E`? If it does, the badges are already fixed in code and the live site is stale or serving a cached copy. If it does not, I need that file to add them.
