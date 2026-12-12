PLAN:
- Add a pure helper `checkout.claim_ticket(c)` returning the ticket a claim belongs to: from its session via `call_ticket`, else from a `why` starting '#<id> ' (what cmd_claim writes: "#<id> · …"), as TaskCall::held does.
- `call_ticket` also reads a session named '#<id> …' (e.g. '#1126 r9') as that ticket's.
- `clashes`: a claim whose why starts '#<mine> ' is the caller's own, as held() does.
- zipcheck `same_ticket` uses the same reading (the ~267 compare), so the zip check and check-out agree.
- Test: call '1126-261212192742' vs claim by '#1126 r9' is no clash; '#1127 r1' still clashes.
- Assumes: TaskCall::held's why test is `str_starts_with(why, '#<id> ')`; the claim dicts carry 'why' (take() sets it).
- Assumes: zipcheck.others_pending skips a claim by session via `same_ticket`; I also pass the claim's why there through a new `same_ticket_claim`.
- Follow-up (FlowGuard counting a send-blocked call's cost) not done here, recorded as a check per the brief.

FILES:
tools/page-audit/checkout.py @ 7662334ad57ce448
tools/page-audit/zipcheck.py @ 01a81e345e0ffda0

CHANGES:
=== tools/page-audit/checkout.py ===
<<<<<<< OLD
CALL = re.compile(r'^(?:PM task call \()?(\d{1,9})-\d{12}\)?$')


def call_ticket(session):
    """Pure: the ticket a PM task call's session name belongs to ("PM task call (698-261212052648)" or "698-261212052648"), else ''."""
    m = CALL.match((session or '').strip())
    return m.group(1) if m else ''
=======
CALL = re.compile(r'^(?:PM task call \()?(\d{1,9})-\d{12}\)?$')
SESSION_TICKET = re.compile(r'^#(\d{1,9})(?:\s|$)')   # a session named '#1126 r9': the same ticket's work, not named like a call


def call_ticket(session):
    """Pure: the ticket a PM task call's session name belongs to ("PM task call (698-261212052648)", "698-261212052648" or "#698 r9"), else ''."""
    s = (session or '').strip()
    m = CALL.match(s) or SESSION_TICKET.match(s)
    return m.group(1) if m else ''


def claim_ticket(c):
    """Pure: the ticket a claim belongs to: by its session's name, else by a why starting '#<id> ' (as TaskCall::held reads it), else ''."""
    t = call_ticket(c.get('session'))
    if t:
        return t
    m = re.match(r'^#(\d{1,9}) ', str(c.get('why') or ''))
    return m.group(1) if m else ''
>>>>>>> NEW
<<<<<<< OLD
        if (mine and call_ticket(c['session']) == mine) or withdrawn_release(c.get('release') or '', docs):
=======
        if (mine and claim_ticket(c) == mine) or withdrawn_release(c.get('release') or '', docs):
>>>>>>> NEW

=== tools/page-audit/zipcheck.py ===
<<<<<<< OLD
    a, b = checkout.call_ticket(theirs), checkout.call_ticket(mine)   # r15: "PM task call (<id>-…)" or "<id>-…", as checkout reads them
    return bool(a and b and a == b)
=======
    a, b = checkout.call_ticket(theirs), checkout.call_ticket(mine)   # r15: "PM task call (<id>-…)" or "<id>-…", as checkout reads them
    return bool(a and b and a == b)


def same_ticket_claim(c, mine):
    """Pure: a claim is this session's ticket's own, by its session name or its why ('#<id> ', as checkout.clashes reads it)."""
    b = checkout.call_ticket(mine)
    return bool(b and checkout.claim_ticket(c) == b)
>>>>>>> NEW
<<<<<<< OLD
or c.get('session') == session or same_ticket(c.get('session'), session) or c['path'] not in mine:
=======
or c.get('session') == session or same_ticket_claim(c, session) or c['path'] not in mine:
>>>>>>> NEW

QUESTIONS:
- None blocking. test_checkout.py needs the new case (clash vs '#1126 r9' is none; '#1127 r1' clashes); the applying session writes it.
