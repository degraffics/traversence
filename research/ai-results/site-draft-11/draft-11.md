The brief is empty, and I don't have the codebase, the ledger code, or the W2 places/refresh/identity modules in front of me. So I can't write the code changes as requested without inventing file names, function signatures and schemas, and a session applying invented diffs "as written" would break things. What follows is a plan whose first step is to find out where the 20 missing records go, plus the questions I need answered before drafting any diff.

**What the ticket tells me**
- The endpoint `/api/crawl/loads` reports `received 100, accounted for 80`. 20 records are neither counted as outcomes (stored, skipped, failed, etc.) nor surfaced as anything else.
- The title also lists "W2's places, refresh and identity warnings." I can't tell whether these are three further symptoms, the categories the 20 missing records fall into, or warning types that should appear in the ledger. Scope says "Loads, W2 places, refresh," so presumably the same accounting gap shows up in those paths, but that is a guess.
- "Done when: Counts add up" is not testable as written. I propose: for every load, `received == sum(all outcome buckets)`, with no bucket allowed to be implicit.

**What I can't know without the code or a sample response**
1. Which outcome buckets exist today (e.g. inserted, updated, duplicate, rejected) and where they are incremented.
2. Whether "received" is counted before or after dedup/filtering. The gap may be a counting bug, or records may be silently dropped.
3. Whether the 20 missing are one cause or several (identity-match merges, place refreshes that no-op, warnings that skip without incrementing).
4. Whether this reproduces on every load or a particular input, and what a real response payload looks like.

**Proposed plan (in order)**
1. **Reproduce.** Capture one `/api/crawl/loads` response where received != accounted. Record the input batch so the same run can be replayed.
2. **Trace.** In the load handler, log each record's terminal disposition. Diff against the reported counters to identify which code paths exit without incrementing a bucket. Expect candidates in the places upsert, the refresh path, and identity-resolution warnings.
3. **Fix at the structure, not the symptom.** Every record must end in exactly one terminal state. Prefer a single place that records the disposition (one function that increments the counter), so a new code path can't skip it. Add an explicit bucket for warning outcomes (e.g. `warned` or `merged_by_identity`) if they are currently uncounted, rather than folding them into an existing bucket.
4. **Invariant check.** At the end of each load, assert `received == sum(buckets)`. On violation, log loudly with the unaccounted IDs rather than throwing, so a crawl isn't aborted by a reporting error. Decide with the owner whether to throw in test environments only.
5. **Tests.** One test per terminal state, plus a mixed batch of 100 that includes places, a refresh, and an identity warning, asserting the totals sum to 100.

**Questions for the ticket owner**
- Should warnings be their own counted outcome, or an annotation on records that already land in another bucket? This changes whether buckets are mutually exclusive.
- Is `/api/crawl/loads` a public/consumed contract? If clients parse the counts, adding a bucket is an API change.
- Can you attach a failing response sample or the load-handler file paths?

Once you provide the handler code (or paths) and a sample payload, I can turn step 3 into concrete PHP 8.0 changes and tests, following R3, R7, R11 and R37. I'd rather hold the diff than hand a session code against files I haven't seen.
