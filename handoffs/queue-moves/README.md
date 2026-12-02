# queue-moves: the Work queue shows what each session is doing, within a minute (the Builder, 2026-12-02)

Ticket "The Work queue shows what each session is doing, within a minute" (the CEO, on Jason's question of ~14:35 UTC).

- A session: `python3 tools/page-audit/queue.py take <id> --as "<role> (<session id>)"`, then `release <id> <zip>`,
  `stage <id> <stage>`, `free <id>`; new work first: `queue.py new --gauge … --goal "<goal's title>" --what … --why … --take`.
- The push to `releases/queue-moves.json` runs `.github/workflows/queue-ping.yml` → `/api/queue-pull.php` →
  `GaugeTasks::fromGit`, which applies each move once, in order, through the queue's own steps (History; gates hold).
- Test: `php tools/queue-tests/queue-moves.php <mirror>/sync-app/lib handoffs/queue-moves/build/app/lib/GaugeTasks.php` (12 of 12).
- Suggested rule for CLAUDE.md (the session manager's call): "Every session claims its ticket with queue.py before starting
  and moves it as it goes; new work is a ticket first."
