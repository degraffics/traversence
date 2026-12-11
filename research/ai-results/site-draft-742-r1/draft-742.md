PLAN:
- Blocked: ChainTest.php is new, but the steps depend on code not carried here. No CHANGES given.
- The draft needs QueueDispatch::record's meaning for a 'decision' kind on a ticket that is a chain test, how a chain test ticket is recognised (a flag or source text), and a way to read records back by body prefix. I have QueueDispatch::record but not QueueDispatch::records' row shape or any "chain test" marker.
- Assumes: GaugeTasks::task returns the ticket row with the 'source' field (source 'the chain test (staging)' is the marker).
- Assumes: QueueDispatch::records(PDO,int) returns rows with 'kind', 'body', 'at' (used by tv_cb_wq_page).
- Assumes: Releases::get row has no ticket link; ReleaseWatch::ticketsOf(PDO,array) supplies the tickets a release carries out (given).
- Assumes: TeamRunner::log is private static and runs for the ticket in $task with $step in {gate, tier4-*}; a chain:tier4 record would hook the 'tier4-*' steps' acted path (actOn already records a 'decision' verdict).
- Not given and needed for a correct change: the click handler exists in files 5-6, but the api.php qchaintest action uses the qadd Access check, which sits in the large qadd block and is clear; the blocking items are below.

QUESTIONS:
- None answerable here beyond the Assumes above, but the draft cannot be written without a drafting pass that carries QueueDispatch::records and Releases::get; resend with those carried.
