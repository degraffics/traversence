# #2034: the batch lane's cost levers (2026-12-16)

Release `batch-cache-2034.zip` (builder session_01CXLi5iz9Eg3j6ppHUUXqXc; Jason, 2026-12-16, move 13477: "Stack prompt caching,
model routing, effort tuning, and context/tool hygiene on top of the Message Batches API's 50% discount"; decisions/0183 §4.6).

- `BatchRun::build`: a job's files go first, each its own text block, its question last. The system and the last file block carry a
  cache marker only when another job of the file shares them; 1 hour when `SHARE_1H` (3) share a prefix of `MIN_CACHE_CHARS`+
  (≈512 tokens), else 5 minutes. The system keeps a 5-minute marker even alone (one-job draft batches reuse it). A file named twice
  is sent once. A job's `kind` (`KINDS`: classify, check → Haiku 5.5 low; review, draft → Sonnet 5.5 low; hard → Opus 5.5 medium) gives
  model, effort and max_tokens; the job's own wins. No files: the request is as before (a string).
- The fan-out waits for the first answer: `split()` sends each 1-hour group's first job now (ledger `jobs_path` `<file>#lead`, name
  `<name>-lead`); `followLead()` (from `tick()`, after `finish()` and at the top of each tick) claims the lead once (`#lead` → `#led`)
  and sends the rest (`<file>#rest`, built from the whole file so its prefix is byte-identical), within `max_micros` less the lead's cost.
  A rest that can't go is an incident on the ticket. A file sharing nothing goes as before.
- `cost()` takes the 1-hour write tokens (2×); `cacheShare()` gives read/written/uncached, hit rate and cost per answer; `chars()`
  counts system and blocks (fastDraft's estimate).
- **Not in this release (agreed with #2032's builder, who holds `finish()`):** `finish()` passing
  `usage.cache_creation.ephemeral_1h_input_tokens` to `cost()`, the answers' `cache_creation_input_tokens`, `cost.json`'s
  `cache => cacheShare($answers)` and the result note's cache line ride in #2032's release. Until it is live, a lead's 1-hour write
  is settled at 1.25× instead of 2×.
- Tests: `tools/batch-tests/batchrun_cache_test.php <app root>` (34); `batchrun_test.php` and `batchrun_run_test.php` updated for the
  block shape and the `jobs_path IN (…)` duplicate check.

## What the system learned
- Before: 283 batches, 468 answers, $0.1081 an answer, 0.3% of input read from the cache. Most batches are one-job site drafts whose
  collected files ride inside the prompt text (`DraftCheck::prompt`), so nothing is shared, not even between a ticket's redrafts
  (#2028 ran r1–r5). Candidate ticket: DraftCheck sends collected files as `files`-style blocks so redrafts within the hour read them.
- Inside one batch, cache hits are best-effort (requests run concurrently); only a lead-then-rest order makes "every job after the
  first reads the cache" a property rather than luck, and it needs the 1-hour TTL because the rest starts after the lead's batch ends.
- Jobs files reach the cache only when they name the same files in the same order; a jobs author lists the shared files first.
