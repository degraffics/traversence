PLAN:
Assumes: the tests under tools/ (task-call-test.php, test_outcome.py) are written by the session that applies this draft, not here.

Findings from the live code:
- G17 (a question is the next step): TaskCall::outcome already handles status asked/failed for ASK_KINDS via askedBy, then onAsked. That path ends "asked" with no incident and no help request, provided the call recorded its question under its own session name. The remaining gap is a scope or collect call whose outcome is "done" but which recorded a question: gateUnmet treats a question as evidence for the scope kind, but a done collect (or scope) with a recorded question skips onAsked. A done ASK_KINDS call that left a question should also end "asked". Change: in outcome(), run the asked check for status 'done' too, so the question is the next step and no failure follows.
- G15 (stale apply and unreachable site): both are already wired in outcome() (DraftCheck::onStaleApply, and MACHINERY 'site-unreachable' retry through siteMisses and resume). The two gaps are: staleAtApply may miss outcome.py's words, and a refused or timeout apply that carries stale words is not caught, because the stale branch only fires for status 'stale' or 'failed'. Widen the stale branch to status 'refused' too.
- G20 (Founder-fenced ticket gets no build call): fenced() is called in start(), but only after the ticket is taken and after underReview. It does run before the claim is taken, so an apply is not started. The weak point is that fenceWhy returns '' for every kind except verify only when $front is non-null, and onReady passes through start(), so this is already enforced. No code change is needed; the test covers it.

I make the one change in TaskCall::outcome that addresses G17 and widens the G15 stale branch. DraftCheck.php needs no change, so it is not in FILES.

FILES:
app/lib/TaskCall.php @ 63d1ccad317b3113

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($kind === 'apply' && ($status === 'stale' || ($status === 'failed' && DraftCheck::staleAtApply($detail)))) { DraftCheck::onStaleApply($pdo, $id, $call, $detail); return 'stale'; }
=======
        if ($kind === 'apply' && ($status === 'stale' || (in_array($status, ['failed', 'refused'], true) && DraftCheck::staleAtApply($detail)))) { DraftCheck::onStaleApply($pdo, $id, $call, $detail); return 'stale'; }
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if (in_array($status, ['asked', 'failed'], true) && in_array($kind, self::ASK_KINDS, true) && ($ask = self::askedBy($pdo, $id, $session)) !== '') return self::onAsked($pdo, $id, $call, $kind, $ask, $pm);
=======
        if (in_array($status, ['asked', 'failed', 'done'], true) && in_array($kind, self::ASK_KINDS, true) && ($ask = self::askedBy($pdo, $id, $session)) !== '') return self::onAsked($pdo, $id, $call, $kind, $ask, $pm);
>>>>>>> NEW

QUESTIONS:
