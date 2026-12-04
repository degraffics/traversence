# Hand-off: wave-3 apply, session 2 (2026-12-04)

Builder session_01CXLi5mEL5Kcw2wkjvt3Hfn. Mirror: `/home/user/traverse-3way-sync` (re-clone shallow if gone; **`git -C <mirror> checkout -- .` before `send.py`**). Work branch per batch: `claude/wave3-apply-N` (force pushes are refused; start a new branch name after each merge). Build folders hold the files and release.json: `handoffs/<job>/build/`.

## State by ticket
- **#221** sent as map-confidential-221 (release #415, planned/staging when written). CIO pass recorded (condition: run `tools/search-tests/map_private_location_test.php` against the live copy after the sync; Confirm: signed-out check of /api/search.php and view=map).
- **#227** sent as email-revert-collision-227 (collision block only; CIO pass recorded; Confirm: shipped revert.php shows no password_hash change).
- **#228** built, NOT sent: `handoffs/mail-throttle-228/build` (Auth.php: 3 reset links an hour per account). Zip `mail-throttle-228.zip` in /tmp (gone with the session): rebuild with `cd <build> && zip -qr x.zip release.json app`, claim, send. Register per-IP limit asked on the ticket.
- **#229** built, NOT sent, **after #228 is live and synced** (needs `Auth::recentConfirmations`): `handoffs/resend-limit-229/build`.
- **#231** built, not sent: `handoffs/claim-locations-231/build`, test `tools/security-tests/claim-locations-status-test.php`.
- **#232** built, not sent: `handoffs/evidence-use-232/build`, test `tools/security-tests/evidence-use-freeze-test.php`.
- **#228–#232** need a CIO/Tier 4 review recorded before live (0180 §4, security/privacy): ask the CIO reviewer (session_01CXLi5kVHTohSH3VmMtz8Bz) with the build folders, then send.
- **#230, #233**: not built; decision asks on the tickets (limiter numbers; #223's decision).
- **#235**: not built; wait until #234 (release #412, live 00:37 UTC) is synced (mirror's upload.php must show `PDOException`), then drop `basename(file), line` from the generic message (draft t235 §3), test `tools/upload-tests/s22-upload-error-test.php` (draft §4).
- Parked: #222–#224, #226, #282, #281.

## What the system learned
- Checks added: `tools/auth-tests/mail-throttle-test.php` (#228/#229), `tools/security-tests/claim-locations-status-test.php` (#231), `tools/security-tests/evidence-use-freeze-test.php` (#232).
- A per-account cap needs no new table: `email_confirmations` already records every issued link (`user_id`, `action_type`, `created_at`); `Auth::recentConfirmations` counts them. The 3-an-hour figure is resend-confirmation's (decisions/0014), not invented.
- `queue.py ask <id> --note "…" --as <session>` is the form; `checkout.py claim` needs `--session` with the real session id, or `send.py`'s claim check refuses ("session_current").
- Pushing a rebased branch needs a new branch name (force push is blocked); a squash merge never shows as ancestor, so check the merge commit instead.
- Candidate check (not built, R5): `send.py` refusing a dirty mirror.
