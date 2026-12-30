# support-numbers-tests

Support key sm-key-number (support move 577; ticket #323): a new support ticket's number comes back to main by itself.

- `test_support_numbers.py`: `support_gates.read_main` joins each key in `releases/support-numbers.json` to its number (`support_move.py find --key`, the gates' `linked()`), and `ticket.py` accepts an open support ticket by number or key. `python3 tools/support-numbers-tests/test_support_numbers.py`
- `test_numbers_text.php`: the site's `SupportQueue::numbersText` (id, TRV number, status, a session ticket's key, no words), `SupportRun::fromGit` publishing it, `DocsRepo` writing only that path. `php tools/support-numbers-tests/test_numbers_text.php <site root>/app`
