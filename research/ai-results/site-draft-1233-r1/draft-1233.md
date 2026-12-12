PLAN:
- checkout.py::call_ticket also reads a session named '#<id> ...' (e.g. '#1126 r9') as that ticket's id, matching TaskCall::held()'s '#<id> ' prefix reading. CALL stays as is.
- checkout.py::clashes already skips a claim whose call_ticket equals the caller's, so it needs no edit. zipcheck.same_ticket calls checkout.call_ticket, so it agrees with no edit.
- Assumes: TaskCall::held() reads a session '#<id> ' as the ticket's own; the site side is right, so no site file changes.
- Assumes: nothing else calls call_ticket expecting '' for a '#<id> ...' name. Its only callers named in the brief are clashes and zipcheck.same_ticket.
- The new test in test_checkout.py is written by the applying session, not here.

FILES:
tools/page-audit/checkout.py @ 7662334ad57ce448

CHANGES:
=== tools/page-audit/checkout.py ===
<<<<<<< OLD
CALL = re.compile(r'^(?:PM task call \()?(\d{1,9})-\d{12}\)?$')
=======
CALL = re.compile(r'^(?:PM task call \()?(\d{1,9})-\d{12}\)?$')
HASH_SESSION = re.compile(r'^#(\d{1,9})\s')   # a session named '#<id> <rest>' (e.g. '#1126 r9'): TaskCall::held() reads the same '#<id> ' prefix
>>>>>>> NEW
=== tools/page-audit/checkout.py ===
<<<<<<< OLD
    m = CALL.match((session or '').strip())
    return m.group(1) if m else ''
=======
    s = (session or '').strip()
    m = CALL.match(s) or HASH_SESSION.match(s)
    return m.group(1) if m else ''
>>>>>>> NEW
