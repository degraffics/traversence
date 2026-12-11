PLAN:
- The offender is `.tvn-badge` in app/ui/header.php: white (#fff) on --tv-copper #C85A17 measures 4.26:1.
- Change that one CSS rule to the token pair already used by `.tvn-up` in the same file (--tv-btn-inv / --tv-btn-inv-text, #92400E on #E4DCC5, 5.18:1 per #513).
- Add `border:1px solid var(--tv-copper)` so the badge stays visible on the umber bar. The badge keeps `box-sizing` as it is; the 1px border adds 2px to its 18px height, which is negligible for a pill.
- No other rule or file changes. The rail badges `.ta-b` and `.ta-mb` in app/ui/app-shell.php are outside this ticket's scope and, per the brief, already pass.
- Assumes: tv_theme_tokens() (theme-tokens.php) defines --tv-btn-inv and --tv-btn-inv-text. `.tvn-up` in this same file already uses both, so this holds.
- The apply session adds tools/design-tests/test_badge_contrast.py and any faq.md note (not drafted here).

FILES:
app/ui/header.php @ 08cf2b345e0244e2

CHANGES:
=== app/ui/header.php ===
<<<<<<< OLD
border-radius:999px;background:var(--tv-copper);color:#fff;font-size:.68rem;font-weight:700;display:flex;align-items:center;justify-content:center}
=======
border-radius:999px;background:var(--tv-btn-inv);color:var(--tv-btn-inv-text);border:1px solid var(--tv-copper);font-size:.68rem;font-weight:700;display:flex;align-items:center;justify-content:center}
>>>>>>> NEW
