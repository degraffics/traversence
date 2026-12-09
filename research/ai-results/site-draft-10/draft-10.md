I can't draft this one as code yet, because I don't have the material it depends on. Everything below is what I can state, what I can't know, and what I need from you to proceed.

**What I know (from the ticket only)**
- W1 run #2148 on 2026-11-24: the `foursquare_bulk` task failed outright on a single 503 after about an hour of loading.
- `handoffs/loads-reply.md` reportedly establishes that a resent batch is harmless (idempotent). That claim is the safety basis for retrying, and I haven't seen the file.
- Desired behavior: a batch answered 503 is retried after a pause, and one 503 never fails the whole task.

**What I can't know without the repo**
1. Where the batch send lives: the file, function and class in the W1 loads code. I won't invent paths or signatures; a plan written against guessed names would fail when applied.
2. How failures are currently surfaced: exception type, error object, or return code, and how the 503 status is detected.
3. Whether any retry or backoff helper already exists that this should reuse instead of adding a second mechanism.
4. What `loads-reply.md` actually guarantees: whether it covers a 503 where the server may have partially processed the batch, and whether it requires a batch ID or idempotency key on resend.
5. Retry policy values the ticket doesn't give: maximum attempts, pause length, whether backoff grows, and what should happen when retries are exhausted. "Never failing the whole task" can't mean retrying forever, so a terminal behavior must be chosen (for example, mark the batch failed and continue, or fail with a clear error after N attempts).
6. How CLAUDE.md rules R3, R7, R11 and R37 constrain this. I know R37 is stated as PHP 8.0, so I'd avoid anything newer (no readonly properties, no enums, no `never` return type), but I haven't seen the text of the other rules and won't claim compliance with them.

**What I need from you (any of these unblocks me)**
- The W1 loads source file(s) containing the batch send loop and the HTTP call.
- `handoffs/loads-reply.md` and the relevant section of `handoffs/control-board-2026-11-24.md`.
- The text of R3, R7, R11 and R37.
- Decisions on max attempts, pause length and exhaustion behavior (or permission to propose defaults for review).

**Plan skeleton (to be made concrete once I have the code)**
1. Identify the single point where a batch response status is checked.
2. Treat 503 (and only 503, per the ticket, unless you want 502/504 included) as retryable: wait, resend the same batch unchanged, up to the agreed attempt limit.
3. On exhaustion, apply the agreed terminal behavior so the failure is logged against the batch rather than killing the task silently.
4. Log each retry with batch identifier, attempt number and pause so run #2148-style incidents are diagnosable.
5. Test: simulate a 503 followed by a 200 and confirm the task completes; simulate repeated 503s and confirm the exhaustion path; confirm a non-503 error still fails as before.

**Risk to flag for the reviewer:** if `loads-reply.md` only guarantees idempotency for fully rejected batches and not for a 503 that arrived after partial processing, resending could duplicate loaded data. I'd want that confirmed before this ships.

Send the files and decisions above and I'll produce the concrete diff.
