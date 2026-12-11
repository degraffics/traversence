PLAN:
Change the one CSS rule `.tvn-badge` in app/ui/header.php: swap white-on-copper for the button-inverse pair (--tv-btn-inv background, --tv-btn-inv-text text, 5.18:1) and add a copper 1px border so the badge stays visible on the umber bar. This is the same pair `.tvn-up` uses in this file.
Assumes: tokens `--tv-btn-inv` and `--tv-btn-inv-text` are emitted by `tv_theme_tokens()` (theme-tokens.php); `.tvn-up` already uses them in this file, so they exist.
Assumes: `.ta-b`/`.ta-mb` in app/ui/app-shell.php already use this pair (shipped #513, per the ticket's brief), so no change there.
With the 1px border added, the badge box grows by 2px (box-sizing is not set in this rule); the height of 18px and the flex centring are left as they are, and the visual difference is negligible.
No test or faq changes here; the apply session writes tools/design-tests/test_badge_contrast.py.
FILES:
app/ui/header.php @ 08cf2b345e0244e2
CHANGES:
=== app/ui/header.php ===
<<<<<<< OLD
border-radius:999px;background:var(--tv-copper);color:#fff;font-size:.68rem;font-weight:700;display:flex;align-items:center;justify-content:center}
=======
border-radius:999px;background:var(--tv-btn-inv);color:var(--tv-btn-inv-text);border:1px solid var(--tv-copper);font-size:.68rem;font-weight:700;display:flex;align-items:center;justify-content:center}
>>>>>>> NEW
