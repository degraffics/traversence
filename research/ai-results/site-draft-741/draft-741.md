PLAN:
Cannot produce a correct change from the files given; blocking facts are under QUESTIONS.
Assumes: QueueDispatch::record($pdo, int $id, string $session, string $kind, string $body, string $role = '', array $x = []): int, as shown in its reference.
Assumes: kind 'decision' is a key of QueueDispatch::RECORD_KINDS (the carried part of record() does not show the constant); not verified.
Assumes: QueueTruth::waitingOn($r, $c) takes the ticket row plus a context array ('hold', 'gate', 'approval', 'design', 'batch', 'help', 'pm') and returns [kind, words] or null. The reference shows it, but not how to build $c from the live ticket (GaugeTasks::gate, DesignGate::due and others), so a "why is #X stuck?" answer cannot be assembled by guessing.
Assumes: PmCommand::mismatches($r, $recs, $now) is the signature shown.
Assumes: the page-level ask box would sit in tv_cb_workqueue, but its markup, the thread/ask form and the new qask action cannot be written without PmAsk existing first.

FILES:

CHANGES:

QUESTIONS:
- QueueTruth::waitingOn needs a $c context array (hold, gate, approval, design, batch, help, pm). Which existing function builds that array for a ticket, so PmAsk::answer can call it without duplicating the logic?
- "Direction recorded on the queue" must go through QueueDispatch::record with kind 'decision', but the ticket is optional at page level and record() requires a ticket id. Which ticket id holds page-level directions (an existing area ticket such as area:goals, or a new one)?
- Is 'decision' confirmed as a key of QueueDispatch::RECORD_KINDS? The constant is not in the carried excerpt.
