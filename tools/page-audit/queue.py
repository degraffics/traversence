#!/usr/bin/env python3
"""The Work queue shows what each session is doing, within a minute (the CEO's ticket of 2026-12-02, on Jason's question of
~14:35 UTC: "the work queue is our list of things to do right, so why does it not reflect what the sessions are working on
right now?").

A session writes each move on its ticket to releases/queue-moves.json on main; the push pings the live site
(.github/workflows/queue-ping.yml → /api/queue-pull.php), which applies it through the queue's own steps within a minute.
No release per move. New work is a ticket first.

    python3 tools/page-audit/queue.py new  --gauge area:records --goal "<goal's title>" --what "…" --why "…" [--source …]
                                          [--priority routine] [--asked-by NAME] [--due 2026-12-05] [--done-when "…"] [--take]
                                          # the site opens or links its support ticket through the one door as it makes the Work
                                          # ticket (SupportIntake::linkWork, with its Done when; Jason, 2026-12-24), so the two never
                                          # diverge; a session's own request with no Work ticket uses support_move.py new
    python3 tools/page-audit/queue.py take    <id>                      # it's yours (who has it: your role and session)
    python3 tools/page-audit/queue.py release <id> <zip>                # being fixed in <zip>; done by itself once live
    python3 tools/page-audit/queue.py stage   <id> <planning|building|implementation|confirmation> [--note "why"]
    python3 tools/page-audit/queue.py free    <id> [--note "why"]       # given back to the queue
    python3 tools/page-audit/queue.py due     <id> <YYYY-MM-DD|none> --note "why"   # its due date, and who needs it by then (#186 r2)
    python3 tools/page-audit/queue.py pm 2035 on|undo                   # the deciding PM on, or back (#2035); pm <id> unconfirm: the Undo of its Done on <id>; pm <id> reopen: a Tier 4 "changes" verdict reopens it
    python3 tools/page-audit/queue.py priority <id> <critical|urgent|due|routine> [--asked-by NAME]   # its level (#609; #262)
    python3 tools/page-audit/queue.py expedite <id> "<Jason, 2026-12-11, queue move 7899>"|none   # taken next, ahead of the queue's order (#1136): only on the
                                                                        # Founder's recorded direction, cited (who and where: a queue move, a decision or
                                                                        # its date); none clears it (its Undo). The order only: no gate or review is skipped
    python3 tools/page-audit/queue.py goal    <id> "<its goal>"          # its goal, e.g. its Launch Checklist item (#185, #194)
                                                                        # #2067 r6: past Planning the terms are locked (decisions/0183 §2): goal, done-when
                                                                        # and plan --scope rewrite a written one only with --why "<what changed and why>"
    python3 tools/page-audit/queue.py done-when <id> "<clause>; <clause>" [--live-only "why"] [--adds "tools/<area>-tests/<file>"]   # its Done when; at least one clause the staging
                                                                        # gate checks: "/admin/<module>/<section> shows '<words>'" or "<name>-test passes"
                                                                        # (decisions/0183 §2; #2067 r2g), else --live-only says why only live shows it
    python3 tools/page-audit/queue.py open-work <audit id> --goal "…" --done-when "…" --scope "<paths>" [--what "…"] [--brief "…"] [--live-only "why"]
                                                                        # #2067 r2g: an Audit ticket's work goes on the Work ticket it opens (GaugeTasks::STAGES:
                                                                        # Found → Confirmed → "the ticket it opens"; an Audit ticket never reaches Planning):
                                                                        # one commit opens it at Planning with its goal, Done when and scope, replacing the Audit ticket
    python3 tools/page-audit/queue.py adr     <id> <0179[,0180…]|none>  # the decisions it rests on (none: No decision applies)
    python3 tools/page-audit/queue.py withdraw <id> --note "why"         # withdrawn with its reason (a duplicate, not needed)
    python3 tools/page-audit/queue.py batch <moves.json>                # several moves in one commit: a list of moves as above
    python3 tools/page-audit/queue.py lane    <id> <lane>                # its area role (accounting-manager, it-manager, …: TeamRoster::LANES)
    python3 tools/page-audit/queue.py record  <id> <kind> --note "…"    # documented back to the ticket: start, end, decision, question,
                                                                        # answer, files, release, result, outcome (Jason, 2026-12-03),
                                                                        # incident ("R6: …": a rule broken; #200 r2); the hand-off:
                                                                        # record <id> end --context <k> --cost <usd> --note "…" (spend totalled on the ticket)
    python3 tools/page-audit/queue.py ask     <id> --note "…"           # a question about the ticket goes to the ticket (the PM answers there)
    python3 tools/page-audit/queue.py report                            # #2090: the standard Report (objectives, done, in progress, needs attention,
                                                                        # numbers) from the live records, read only: the same text as the Control Board's
                                                                        # Report view (/admin/config/control?tab=report). With HEALTH_TOKEN set it reads
                                                                        # /api/report.php itself; otherwise it runs live-read.yml READ=report and reads its log's counts (the text stays in the artifact)
    python3 tools/page-audit/queue.py design  <id> <kind> [--role <slug>] [--verdict pass|changes] [--note "…"] [--link "…"]
                                                                        # a step of its design review (queue move 25; DesignGate): mockup
                                                                        # (--link: the files or links at 1280 and 390), review (--role, --verdict),
                                                                        # approve, name / unname (--role), page / notpage (--note why)
    python3 tools/page-audit/queue.py new ... --type issue|idea|rules|report --words "…" [--ref file.md …]
                                                                        # the session way: the same intake path as Create new ticket
    python3 tools/page-audit/queue.py brief   <id> <field> --note "…"   # a Founder ruling's brief, one field (#201; GaugeTasks::briefEdit):
                                                                        # decision, why_you, boundary, a_text, a_pros, a_cons, b_text, b_pros,
                                                                        # b_cons, recommend (a|b), delay_impact, cost
    python3 tools/page-audit/queue.py brief   <id> send                 # sent to the Founder: refused until every required field is filled
    python3 tools/page-audit/queue.py brief   <id> answer a|b|o --note "<the Founder's exact words>"
                                                                        # #2067 r2k: his answer given in a session, relayed: the site applies
                                                                        # it through the Decide button's own GaugeTasks::answer (decided, its
                                                                        # precedent ticket, the held work back to the PM), as "Jason (relayed
                                                                        # by <session>)"; refused unless a Resolution waits with its brief sent
    python3 tools/page-audit/queue.py hold    <id> --note "why"         # parked (On hold), not withdrawn: never in Needs Founder, never dispatched
    python3 tools/page-audit/queue.py unhold  <id> [--note "why"]       # back to the stage it was parked from
    python3 tools/page-audit/queue.py plan    <id> --scope "app/lib/X.php, website/y.php" [--brief "…"]
                                                                        # its plan: the site files it touches (in_scope) and its build
                                                                        # brief (build_brief), each recorded on the ticket; a scope answers
                                                                        # a "Draft needs the Project Manager" ask (CEO move 1190; DraftCheck::setPlan)
    python3 tools/page-audit/queue.py review  <id> --note "why"         # Under review (#618): agents stop working it; a release in flight,
                                                                        # a Resolution for Jason, Critical and the live draft loop keep running
    python3 tools/page-audit/queue.py unreview <id> [--note "why"]      # back from review (its Undo)
    python3 tools/page-audit/queue.py consolidate <id> <new id>         # "Consolidated into #N": closed, History kept; retired (hidden, never
                                                                        # deleted) when #N is done (#618; Jason, 2026-12-09: "Retire them, don't delete")
    python3 tools/page-audit/queue.py unconsolidate <id>                # its Undo; unretire <id> puts a retired one back open
    python3 tools/page-audit/queue.py new … --replaces 12,34            # #618 release 2: a new ticket issued with the tickets it replaces
                                                                        # (each Consolidated into it in the same move; one in flight is kept)
    python3 tools/page-audit/queue.py apply-review <ticket> <plan.json> # #618 release 2: the reviewed apply (its plan on main, by its sha1;
                                                                        # safe twice); undo-review <ticket> <key> is its Undo
    python3 tools/page-audit/queue.py clean 2030                       # #2030: the Work queue's cleanup (guard-rail tickets into the ticket they
                                                                        # name, the Unstick/privacy loop into its real ticket, the empty proving
                                                                        # set's hold lifted); run again, it goes on; Undo: undo-review 2030 clean-2030
    python3 tools/page-audit/queue.py pm 2035 on|undo                    # #2035: the deciding PM: the stage-dispatched task calls switched off
                                                                        # (pm_task_calls, its state kept), the PM's runs (pm-run.yml) work the
                                                                        # queue; undo puts the switch back as it stood
    python3 tools/page-audit/queue.py switch 1126 front-off|front-on     # open|undo retired with the proving set (#2035, Jason 2026-12-16)
                                                                        # #1126 r2 (g): the switch, one move with one Undo, flipped by the CEO: open
                                                                        # empties releases/proving-set.json (its list kept under "was") and, in the
                                                                        # same commit, the move lifts the set's review pause on the site; front-end
                                                                        # releases hold at Ready to publish; undo puts both back; front-off lifts
                                                                        # the front-end hold (Jason's word), front-on its Undo
    python3 tools/page-audit/queue.py record  <id> <kind> --note "…" --etype <type> --eby "<role or step>"
                                                                        # a correction carries its error type and who or what made it
                                                                        # (item 9, #612): required on an incident and a "Draft review:
                                                                        # returned …"; the daily audit tallies them (Corrections::TYPES)
    python3 tools/page-audit/queue.py correct <id> --match "<words in it>" --etype <type> --eby "<role or step>"
                                                                        # types a correction already on the ticket (its newest record
                                                                        # containing those words)
    python3 tools/page-audit/queue.py list                              # the moves on main, newest last

<id> is the ticket's number on the queue (https://traversence.com/admin/config/control#cb-wq), or --what "<exact title>".
Who you are: --as "<role> (<session id>)", else QUEUE_AS, else "Session (<CLAUDE_CODE_REMOTE_SESSION_ID>)".
--local works on the working copy (tests). The site's answer for each move (applied, or refused with why) is in the
ticket's History and in /api/queue-pull.php's lines.
"""
import argparse, datetime, glob, json, os, re, sys, tempfile, time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import checkout  # noqa: E402  (its git helpers and the commit straight to main)
import gate_roles  # noqa: E402  (the role a gate's Go must carry, as release_send reads it)

REL = 'releases/queue-moves.json'
DOCS = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
STAGES = ('planning', 'building', 'implementation', 'confirmation')
GATES = ('planning', 'adr', 'build', 'tier4')   # #2383: the stage gates release-send.yml reads (design is DesignGate's own records)
RECORDS = ('start', 'end', 'decision', 'question', 'answer', 'files', 'release', 'result', 'outcome', 'incident')   # QueueDispatch::RECORD_KINDS (incident: #200 r2)
DESIGN = ('mockup', 'review', 'approve', 'name', 'unname', 'page', 'notpage')   # DesignGate::KINDS
BRIEF = ('decision', 'why_you', 'boundary', 'a_text', 'a_pros', 'a_cons', 'b_text', 'b_pros', 'b_cons', 'recommend', 'delay_impact', 'cost')   # GaugeTasks::BRIEF
ANY_STAGE = ('record', 'correct', 'ask', 'brief', 'hold', 'unhold', 'plan')   # documenting a ticket works at Brief, Waiting and On hold too (#201)
# A correction's error type (item 9, #612): Corrections::TYPES on the site (tools/corrections-tests checks they agree). A new
# type is added to both as it appears.
ETYPES = ('wrong-role', 'empty-brief', 'no-done-when', 'no-priority', 'stale-claim', 'wrong-stage', 'bad-draft', 'draft-data-shape',
          'draft-guessed-api', 'draft-dead-code', 'draft-staging-tables', 'draft-folder-scope', 'apply-send-blocked', 'mirror-unreadable',
          'review-sql-unrun', 'session-rule', 'review-unverified-cause', 'verify-unread')   # #2067 r2j: a verify that couldn't look
KEEP = 400   # at least this many moves kept in the file (the site remembers each number it applied)
# Every move of the last KEEP_HOURS stays too, however many (#1136 release 3): the site takes 50 moves a look, on each push and
# every 10 minutes, so a move trimmed sooner may never have been read. The CEO's 548-move proving batch (move 8618, 2026-12-11
# 17:59 UTC) was cut to its last 400 as it was written: the reviews of #41, #81, #82, #193, #603 and every ticket below #701 never
# reached the site, and their calls ran on. The site now also records a gap in the numbers it reads (GaugeTasks::fromGit).
KEEP_HOURS = 6


def is_verifier(a):
    """#2067 r6d: the record is a verifier's: --role verifier, or it acts as "Verifier (<session>)"."""
    return (getattr(a, 'role', '') or '').strip().lower() == 'verifier' or who(a).lower().startswith('verifier')


def who(a):
    w = (a.as_ or os.environ.get('QUEUE_AS') or '').strip()
    mine = (os.environ.get('CLAUDE_CODE_REMOTE_SESSION_ID') or '').replace('cse_', 'session_')
    # #2383 (Tier 4, move 21224 (4)): a session may act as another role, never as another session: the gates read who made a move
    named = re.findall(r'session_[A-Za-z0-9]{8,64}', w.replace('cse_', 'session_'))
    if mine and re.search(r'\bpm-run \d{6,}\b|\bpm-\d{6,}', w):   # a session is never a pm-run (CTO r9 should-fix)
        raise SystemExit('Refused: --as/QUEUE_AS names a pm-run id, but this is a session (%s). Act as a role with your own id.' % mine)
    if mine and any(n != mine for n in named):
        raise SystemExit('Refused: --as/QUEUE_AS names %s, but this session is %s. Act as a role with your own id: --as "<role> (%s)".'
                         % (', '.join(sorted(set(n for n in named if n != mine))), mine, mine))
    if not w:
        sid = mine
        w = 'Session (%s)' % sid if sid else ''
    if not w:
        raise SystemExit('Say who you are: --as "<role> (<session id>)" (it shows on the ticket as who has it).')
    return w[:80]


def ticket_moves(ticket):
    """Every move on the ticket main's queue file has held (release_send.moves_history); [] when git can't say."""
    try:
        import release_send
        return release_send.moves_history(int(ticket), checkout.DOCS)
    except Exception:
        return []


def move_of(a):
    m = {'session': who(a)}
    if a.cmd == 'new':
        if not a.what or not a.why or not re.fullmatch(r'(dev|rt|area):[A-Za-z0-9_-]{1,60}', a.gauge or ''):
            raise SystemExit('A new ticket needs --gauge (area:…), --what and --why.')
        n = {'gauge': a.gauge, 'what': a.what[:400], 'why': a.why[:400], 'source': (a.source or '')[:255], 'goal': a.goal or ''}
        if (a.goal or '').strip():   # help plan G29: the site sets the ticket's goal from goal_words ('goal' only finds a parent goal
            n['goal_words'] = a.goal.strip()[:400]   # ticket), so without it #921, #924 and #925 were made with no goal and held at Planning
        if a.priority:   # its level (#609): critical, urgent, due (with --due) or routine; none: the PM sets it
            n['level'] = a.priority
        if a.asked_by is not None:   # a special request: a tag (who asked), starting Urgent
            n['asked_by'] = a.asked_by.strip()[:120]
        if a.due:
            datetime.date.fromisoformat(a.due)
            # Jason, 2026-12-16 (move 13476) and 2026-12-25 ("that's an arbitrary date"): a new ticket's date says why, as `due` does
            if len((a.note or '').strip()) < 5:
                raise SystemExit('Say why this date: new … --due <YYYY-MM-DD> --note "who needs it by then, and why" (it goes in --why too). Without a reason, leave --due off: the priority sets the time allowed (0184 §2).')
            n['due_on'] = a.due
        if a.done_when:
            n['done_when'] = a.done_when
        if not a.type and not (a.goal or '').strip():   # item 10 (5) (#618): a new ticket names its goal (the session way's is its intake plan's)
            raise SystemExit('A new ticket names its goal: --goal "<its Launch Checklist item, a live harm, the revenue goal or the money it protects>".')
        if a.replaces:   # #618: the tickets it replaces, consolidated into it in the same move
            n['replaces'] = [int(x.strip().lstrip('#')) for x in a.replaces.split(',') if x.strip()]
        if a.type:   # the session way: through the intake's own path on the site (TicketIntake::fromSession)
            n['type'] = a.type
            n['words'] = (a.words or a.why)[:20000]
            n['refs'] = [{'name': os.path.basename(f), 'text': open(f, encoding='utf-8').read()[:20000]} for f in (a.ref or [])]
        m['new'] = n
        if a.take:
            m['take'] = True
        if a.expedite:   # #1136: taken next once it is a ticket, on the Founder's recorded direction (cited)
            m['expedite'] = expedite_cite(a.expedite)
        return m
    if a.id:
        m['id'] = int(a.id)
    elif a.what:
        m['what'] = a.what
    else:
        raise SystemExit('Which ticket? Its number, or --what "<its exact title>".')
    if a.cmd in ('take', 'release', 'stage', 'lane', 'priority', 'expedite', 'record', 'correct', 'ask', 'design', 'goal', 'done-when', 'brief', 'hold', 'unhold', 'plan', 'review', 'unreview', 'consolidate'):   # no ticket, no work (Jason, 2026-12-03): an unknown id is refused before anything is written
        import ticket as ticket_rule
        why = ticket_rule.check(m.get('id') or m.get('what'), ticket_rule.DOCS if not a.local else os.getcwd())
        # help plan G30: the site starts a task call only on an open ticket, and a call on a ticket made a minute ago runs before the
        # site's list in git shows it (#996's call 996-261210213326: its start, result and end were refused, "isn't open"); the call's
        # own ticket passes here, and the site checks it again when it applies the move
        own = re.fullmatch(r'PM task call \((\d+)-\d+\)', who(a))
        if why and own and int(own.group(1)) == m.get('id') and "isn't open on the Work queue" in why:
            why = ''
        # #2067 r6d: a verifier's records on a ticket code closed in the last 30 minutes are its evidence, kept on its History (the site
        # applies a record to a closed ticket): #2030's independent verifier was refused at 20:49 UTC, minutes after a PM task call's
        # pass closed it, and the evidence went to handoffs/queue-cleanup-2030.md instead
        if why and a.cmd == 'record' and "isn't open on the Work queue" in why and is_verifier(a) and ticket_rule.closed_within(m.get('id') or 0, 30):
            why = ''
        # #2067 r2e-b: consolidate links a ticket closed before it was replaced (QueueReview::consolidate; its rescues count on the new one)
        if why and a.cmd == 'consolidate' and "isn't open on the Work queue" in why:
            why = ''
        if why and a.cmd in ('goal', 'done-when') and audit_of(m.get('id')):
            raise SystemExit('Refused: #%s is an Audit ticket (at %s): its goal and Done when go on the Work ticket it opens, never on it '
                             '(GaugeTasks::STAGES; #684, pm-run 50026425210). One move does it: queue.py open-work %s --goal "…" --done-when "…" '
                             '--scope "<paths>" (#2067 r2g).' % (m.get('id'), audit_of(m.get('id')), m.get('id')))
        # #2067 r6e: a later blueprint stage is neither taken nor started while an earlier stage's ticket is open
        if not why and (a.cmd == 'take' or (a.cmd == 'record' and a.arg == 'start')) and m.get('id'):
            why = ticket_rule.stage_blocker(m['id'], ticket_rule.listed(ticket_rule.DOCS if not a.local else os.getcwd()).keys())
        if why and not ((a.cmd == 'stage' or a.cmd in ANY_STAGE) and 'is at' in why):
            raise SystemExit('Refused: ' + why)
    if a.cmd == 'take':
        m['take'] = True
    elif a.cmd == 'free':
        m['free'] = True
    elif a.cmd == 'release':
        if not re.fullmatch(r'[A-Za-z0-9._-]{1,120}', a.zip or ''):
            raise SystemExit('Name its release as its zip is named (e.g. work-queue.zip).')
        m['release'] = a.zip
    elif a.cmd == 'withdraw':
        if not (a.note or '').strip():
            raise SystemExit('Say why it is withdrawn: --note "…" (kept with the ticket).')
        m['withdraw'] = a.note[:300]
    elif a.cmd == 'goal':
        if not (a.arg or '').strip():
            raise SystemExit('Say its goal: goal <id> "<its Launch Checklist item or goal>".')
        m['goal'] = a.arg.strip()[:400]
    elif a.cmd == 'done-when':   # its Done when (#628 R3: the scope call fills the Planning gate; a session may too)
        if not (a.arg or '').strip():
            raise SystemExit('Say its Done when: done-when <id> "<what a check confirms on the live site or in its records>".')
        dw_check(a.arg, a.live_only, getattr(a, 'adds', ''))
        m['done_when'] = a.arg.strip()[:2000]
    elif a.cmd == 'due':
        if a.arg != 'none':
            datetime.date.fromisoformat(a.arg or '')
            # #186 r2 (Jason, 2026-12-16, move 13476: "we don't create arbitrary dates and due"): a date says why; Late counts only against one
            if len((a.note or '').strip()) < 5:
                raise SystemExit('Say why this date: due <id> <YYYY-MM-DD> --note "who needs it by then, and why". A date without a reason is never Late.')
            m['note'] = a.note.strip()[:255]
        m['due'] = '' if a.arg == 'none' else a.arg
    elif a.cmd == 'adr':
        v = [x.strip() for x in (a.arg or '').split(',') if x.strip()]
        if not v or not all(x == 'none' or re.fullmatch(r'\d{1,4}', x) for x in v):
            raise SystemExit('Decisions by number (0179,0180), or none.')
        m['adrs'] = [x if x == 'none' else x.zfill(4) for x in v]
    elif a.cmd == 'priority':   # its level (#609; #262): Critical emails Jason, so only for live harm, money or the site down
        if a.arg not in LEVELS and a.asked_by is None:
            raise SystemExit('A priority is one of %s (Critical only for live harm, money or the site down), and/or --asked-by NAME.' % ', '.join(LEVELS))
        if a.arg in LEVELS:
            m['level'] = a.arg
        if a.asked_by is not None:
            m['asked_by'] = a.asked_by.strip()[:120]
    elif a.cmd == 'expedite':   # #1136: taken next, ahead of the queue's order; none: back in its order (the Undo)
        m['expedite'] = '' if (a.arg or '').strip().lower() == 'none' else expedite_cite(a.arg or a.expedite or '')
    elif a.cmd == 'lane':
        if not re.fullmatch(r'[a-z-]{3,40}', a.arg or ''):
            raise SystemExit('Its area role as a lane: accounting-manager, project-manager, it-manager, customer-service-manager, …')
        m['lane'] = a.arg
    elif a.cmd == 'record':
        if a.arg not in RECORDS or not (a.note or '').strip():
            raise SystemExit('A record is one of %s, with --note "what happened".' % ', '.join(RECORDS))
        # #370/#237 (2026-12-12): an escalation's resolution posted as a 'decision' left both help requests open for 7 h; the site reads
        # only a session's "Escalation done" result (or an answer) as one (TaskCall::resolution, TaskCall.php onRecord)
        if a.note.strip().startswith('Escalation done') and a.arg != 'result':
            raise SystemExit('An "Escalation done" note resolves the help request only as a result: record %s result --note "Escalation done: …".' % a.id)
        # the role it acts as (Jason, 2026-12-11, #1136 move 7967: sessions mirror the agents): --role "<role or call kind>" (apply, verify, collect,
        # scope, approve, mockup, design-review, or "<role> · <kind>"), else the role in --as; the site reads a session's question and outcome
        # records under a call kind's role as that call's (TaskCall::actsAs, openAsked, sessionOutcome)
        m['record'] = {'kind': a.arg, 'body': a.note[:8000], 'role': ((a.role or '').strip() or (a.as_ or '').split(' (')[0])[:80]}
        if a.gate or a.sha:   # #2383: a stage gate's verdict, structured, for release-send.yml's gates.py (the words stay in the body too)
            if a.arg != 'decision' or a.gate not in GATES or a.verdict not in ('go', 'nogo'):
                raise SystemExit('A gate is recorded as: record <id> decision --gate %s --verdict go|nogo --note "…" [--sha <the zip\'s sha256>].' % '|'.join(GATES))
            if a.sha and not re.fullmatch(r'[0-9a-f]{64}|[0-9a-f]{40}', a.sha):   # move 23212: a non-release PR's review cites its head commit
                raise SystemExit('--sha is the zip\'s sha256 (64 hex, sha256sum <zip>), or for a non-release PR its head commit (40 hex).')
            bad = gate_roles.problem(a.gate, m['record']['role'])   # move 22833: refused now, not ignored later by release_send
            if not bad and m.get('id'):   # the PM's addition (R3a): a gate from the ticket's own builder is refused now, not ignored later
                bad = gate_roles.builder_problem(a.gate, m['session'], ticket_moves(m['id']), m['id'])
            if bad:
                raise SystemExit('Not recorded: %s (release_send.py takes no other).' % bad)
            m['record']['gate'], m['record']['verdict'] = a.gate, a.verdict
            if a.sha:
                m['record']['sha'] = a.sha
            word = 'Go' if a.verdict == 'go' else 'No-go'
            if not re.match(r'\s*Gate %s: %s\b' % (a.gate, word), m['record']['body']):
                m['record']['body'] = ('Gate %s: %s. ' % (a.gate, word) + m['record']['body'])[:8000]
        elif a.verdict and a.arg == 'decision':
            raise SystemExit('--verdict on a record goes with --gate %s (a design review takes --verdict pass|changes).' % '|'.join(GATES))
        if a.context is not None or a.cost is not None:   # a hand-off's spend, totalled on the ticket (#200 r2; plan O3)
            if a.arg != 'end':
                raise SystemExit('--context and --cost go on the hand-off move: record <id> end --context <k tokens> --cost <usd>.')
            if a.context is not None:
                m['record']['context_k'] = max(0, min(int(a.context), 100000))
            if a.cost is not None:
                m['record']['cost_usd'] = round(max(0.0, min(float(a.cost), 100000.0)), 2)
        if a.arg == 'incident':   # a rule broken: its rule first, as the site keeps its history per rule and per session
            if not re.match(r'^(R\d{1,2}[a-z]?|0\d{3})\b', a.note.strip()):
                raise SystemExit('An incident starts with its rule ("R6: …", or a decision "0179: …"), then who, the evidence link and the action.')
        if a.etype or a.eby:   # a correction's type and who made it (item 9, #612)
            if a.etype not in ETYPES:
                raise SystemExit('An error type is one of: %s (a new one is added to queue.py ETYPES and Corrections::TYPES).' % ', '.join(ETYPES))
            m['record']['etype'] = a.etype
            if (a.eby or '').strip():
                m['record']['eby'] = a.eby.strip()[:80]
        elif a.arg == 'incident' or a.note.strip().startswith('Draft review: returned'):
            raise SystemExit('A correction carries its error type and who made it (item 9, #612): --etype <%s> --eby "<role or step>".' % '|'.join(ETYPES))
        a.note = ''
    elif a.cmd == 'correct':   # a correction already recorded, typed (item 9, #612)
        if a.etype not in ETYPES or len((a.match or '').strip()) < 4:
            raise SystemExit('correct <id> --match "<words in the record>" --etype <%s> --eby "<role or step>".' % '|'.join(ETYPES))
        m['correct'] = {'match': a.match.strip()[:200], 'type': a.etype, 'by': (a.eby or '').strip()[:80]}
    elif a.cmd == 'design':
        if a.arg not in DESIGN:
            raise SystemExit('A design step is one of: ' + ', '.join(DESIGN) + '.')
        d = {'kind': a.arg}
        if a.arg == 'mockup' and not (re.search(r'1280', a.link or '') and re.search(r'390', a.link or '')):
            raise SystemExit('A mockup names its files or links at 1280 and at 390: --link "design/<name>-1280.png design/<name>-390.png".')
        if a.arg in ('review', 'name', 'unname') and not re.fullmatch(r'[a-z-]{3,40}', a.role or ''):
            raise SystemExit('Say whose: --role <slug> (cognitive-load, content-editor, privacy-guards, advocate-guest, …).')
        if a.arg == 'review' and a.verdict not in ('pass', 'changes'):
            raise SystemExit('A review passes or asks for changes: --verdict pass|changes.')
        if (a.arg in ('unname', 'notpage') or a.verdict == 'changes') and not (a.note or '').strip():
            raise SystemExit('Say why: --note "…" (kept with the ticket).')
        for k, v in (('role', a.role), ('verdict', a.verdict), ('ref', a.link)):
            if v:
                d[k] = v[:1000]
        if (a.note or '').strip():
            d['note'] = a.note[:4000]
        a.note = ''
        m['design'] = d
    elif a.cmd == 'ask':
        if not (a.note or '').strip():
            raise SystemExit('Ask with --note "the question" (it goes into the ticket; the Project Manager answers there).')
        m['ask'] = a.note[:4000]
        a.note = ''
    elif a.cmd == 'brief':
        if a.arg == 'send':
            m['brief'] = {'send': True}
        elif a.arg == 'answer':   # #2067 r2k: the Founder's answer, relayed by the session he gave it in
            m['brief'] = {'answer': brief_answer(a, m.get('id'), os.getcwd() if a.local else None)}
        elif a.arg in BRIEF and (a.note or '').strip():
            m['brief'] = {'fields': {a.arg: a.note[:4000]}}
        else:
            raise SystemExit('A brief move is brief <id> <field> --note "…" (fields: %s), brief <id> send, or brief <id> answer a|b|o '
                             '--note "<the Founder\'s exact words>".' % ', '.join(BRIEF))
        a.note = ''
    elif a.cmd == 'plan':   # its scope and build brief (CEO move 1190): what DraftCheck needs to draft it
        if a.scope is None and a.brief is None:
            raise SystemExit('A plan move says --scope "<the site files it touches>" or --brief "<its build brief>", or both.')
        if a.scope is not None:
            # #1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a fix to this repository's own tooling that touches no site file names
            # its tools/… or .github/… files; the site drafts them from this repository and its apply lands on main with no site release
            # (#1136 r4: or its workers/… files, this repository's own workers; #10's fix is workers/crawler/crawler.py)
            if not re.search(r'(?<![\w/])(app|website|trvgo|tools|\.github|workers)/[\w./-]+', a.scope):
                raise SystemExit('A scope names the site files it touches (app/…, website/… or trvgo/… paths) or, for a tools-only fix, its tools/…, .github/… or workers/… files.')
            m['scope'] = a.scope.strip()[:4000]
        if a.brief is not None:
            if not a.brief.strip():
                raise SystemExit('A build brief can\'t be empty.')
            m['build_brief'] = a.brief.strip()[:4000]
    elif a.cmd == 'hold':
        if not (a.note or '').strip():
            raise SystemExit('Say why it goes on hold: --note "…" (it shows on its row and stays in its History).')
        m['hold'] = a.note[:300]
        a.note = ''
    elif a.cmd == 'review':   # #618: Under review while the queue is reviewed (exempt ones are left running, named in its History)
        if not a.note:
            raise SystemExit('Say why it is under review: --note "the queue review, #618".')
        m['review'] = a.note[:250]
    elif a.cmd == 'unreview':
        m['unreview'] = (a.note or '')[:250]
    elif a.cmd == 'consolidate':   # #618: Consolidated into #N (closed, its History kept; retired when #N is done)
        if not a.arg or not re.fullmatch(r'#?\d+', a.arg):
            raise SystemExit('Name the ticket that replaces it: consolidate <id> <new id>.')
        m['consolidate'] = int(a.arg.lstrip('#'))
    elif a.cmd in ('unconsolidate', 'unretire'):   # #618's Undo
        m[a.cmd] = True
    elif a.cmd == 'apply-review':   # #618 release 2: the plan on main, applied only as reviewed (its sha1)
        path = os.path.relpath(os.path.abspath(a.arg or ''), checkout.DOCS)
        if not re.fullmatch(r'research/ai-results/[a-z0-9-]+/apply[a-z0-9-]*\.json', path):
            raise SystemExit('Name the plan: research/ai-results/<folder>/apply.json (committed on main).')
        import hashlib, subprocess
        subprocess.run(['git', '-C', checkout.DOCS, 'fetch', '-q', 'origin', 'main'], capture_output=True)
        r = subprocess.run(['git', '-C', checkout.DOCS, 'show', 'origin/main:' + path], capture_output=True)   # its bytes as on main (the site's sha1)
        if r.returncode != 0:
            raise SystemExit('The plan isn\'t on main yet: merge it first (the site reads it from main).')
        m['apply_review'] = {'path': path, 'sha1': hashlib.sha1(r.stdout).hexdigest()}
    elif a.cmd == 'clean':   # #2030: the Work queue's cleanup, one move with one Undo (undo-review 2030 clean-2030); run again, it goes on
        if (a.id or '').lstrip('#') != '2030':
            raise SystemExit('queue.py clean 2030')
        m['clean_queue'] = 2030
    elif a.cmd == 'pm':   # #2035: the deciding PM, one move with one Undo (Jason, 2026-12-16, move 13497)
        tid = (a.id or '').lstrip('#')
        if a.arg == 'unconfirm' and tid.isdigit():   # #2035 r3c: the Undo of the PM's Done on a ticket (DecidingPm::unconfirm)
            m['deciding_pm'] = 'unconfirm:' + tid
        elif a.arg == 'reopen' and tid.isdigit():   # #2035 r3g: its newest Tier 4 "changes" verdict reopens a Done ticket (DecidingPm::reopenLatest; Undo: unconfirm)
            m['deciding_pm'] = 'reopen:' + tid
        elif tid == '2035' and re.fullmatch(r'parallel:[1-5]', a.arg or ''):   # #752: how many delivery runs go at once (DecidingPm::setParallel)
            m['deciding_pm'] = a.arg
        elif tid != '2035' or a.arg not in ('on', 'undo'):
            raise SystemExit('queue.py pm 2035 on|undo|parallel:<1-5>, or queue.py pm <id> unconfirm|reopen')
        else:
            m['deciding_pm'] = a.arg
    elif a.cmd == 'undo-review':
        if not re.fullmatch(r'[a-z0-9-]{3,40}', a.arg or ''):
            raise SystemExit('Name the apply to undo by its key (e.g. 618-r2).')
        m['undo_review'] = a.arg
    elif a.cmd == 'unhold':
        m['unhold'] = (a.note or '')[:300]
        a.note = ''
    elif a.cmd == 'stage':
        if a.stage not in STAGES:
            raise SystemExit('A stage is one of: ' + ', '.join(STAGES))
        m['stage'] = a.stage
    if a.cmd in ('goal', 'done-when', 'plan') and (getattr(a, 'why', '') or '').strip():
        # #2067 r6 (decisions/0183 §2: the terms lock at the Plan gate's exit): past Planning a rewrite of a written goal, Done when or
        # scope applies only with its why, recorded on the ticket as its new plan (GaugeTasks::termsLock); without one the site refuses it
        m['terms_why'] = ' '.join(a.why.split())[:400]
    if a.note:
        m['note'] = a.note[:400]
    return m


AUDIT_STAGES = ('found', 'diagnosing', 'confirmed')   # GaugeTasks::STAGES['audit']


def audit_of(i, docs=None):
    """#2067 r2g: the stage of ticket i when it is an open Audit ticket ('' otherwise): the site's list (build-requests.json)."""
    import ticket as ticket_rule
    r = ticket_rule.listed(docs or ticket_rule.DOCS).get(int(i or 0)) or {}
    return r.get('stage') if r.get('ticket') == 'audit' and r.get('stage') in AUDIT_STAGES else ''


def tree_tests(docs):
    """The test files under tools/*-tests/ in the working tree, as repo paths (send.py's, #2067 r2i)."""
    out = set()
    for d in glob.glob(os.path.join(docs, 'tools', '*-tests')):
        for root, _, fs in os.walk(d):
            for f in fs:
                out.add(os.path.relpath(os.path.join(root, f), docs).replace(os.sep, '/'))
    return out


def dw_check(text, live_only=None, adds=None, docs=None):
    """#2067 r2g: a Done when names at least one clause the staging gate checks before publish (donewhen.plan_problem; decisions/0183
    §2), or says why only live shows it (--live-only). #673's named "promotions.php" and unquoted words: nothing was checked on staging.
    #2067 r2j (the CEO, 2026-12-17: pm-run 50046986049 rewrote #2067's Done when at 11:58 UTC to name deciding_pm_r2e/r3/r4/r5 tests that
    don't exist, and every release for it was refused at send): every test it names is in the repo, or named by --adds as a file its
    release adds (tools/<area>-tests/…), live-only or not."""
    import donewhen
    have = set(tree_tests(docs or DOCS)) | {x.strip() for x in (adds or '').split(',') if x.strip()}
    miss = donewhen.missing_tests(text, {}, have)
    if miss:
        raise SystemExit('Refused: it names %s, which %s not in the repo. Name a test that exists, or the file its release adds with '
                         '--adds "tools/<area>-tests/<file>" (#2067 r2j: a plan never names a test nobody writes).' % ('; '.join(miss)[:500], 'is' if len(miss) == 1 else 'are'))
    # #2067 r6b: every clause one its verifier can read (the site's Plan gate, GaugeTasks::doneWhenUnread, refuses it otherwise), live-only or not
    mirror = os.environ.get('TV_MIRROR') or os.path.join(os.path.dirname(DOCS), 'traverse-3way-sync')
    why = donewhen.verifier_problem(text, donewhen.sections(mirror), donewhen.jobs(mirror))
    if why:
        raise SystemExit('Refused: ' + why + '.')
    if (live_only or '').strip():
        return
    why = donewhen.plan_problem(text)
    if why:
        raise SystemExit('Refused: ' + why + '.')


def brief_answer(a, tid, docs=None):
    """#2067 r2k (Jason, 2026-12-17, #201 move 16304: "Even if I answer here in the session the ticket would still function the same
    from either place"): the Founder's answer to a sent brief, relayed by the session he answered in. The site applies it through the
    same GaugeTasks::answer as the Decide button (answerRelayed: who "Jason (relayed by <session>)", his words quoted), so the stage,
    precedent ticket, History and the PM's pickup are the button's. Refused here unless it names a, b or o with his exact words and
    the site's list shows a Resolution waiting for the Founder (its brief sent); the site checks again when it applies it."""
    import ticket as ticket_rule
    ans = (getattr(a, 'arg2', None) or '').strip().lower()
    words = (a.note or '').strip()
    if ans not in ('a', 'b', 'o'):
        raise SystemExit('brief <id> answer a|b|o --note "<the Founder\'s exact words>": a is option A, b option B, o his own words.')
    if not words:
        raise SystemExit('Quote the Founder\'s exact words with --note: a relayed answer carries them (they become the precedent).')
    docs = docs or ticket_rule.DOCS
    r = ticket_rule.listed(docs).get(int(tid or 0)) if tid else None
    if not r:
        raise SystemExit('Refused: #%s isn\'t on the site\'s list as a Resolution waiting for the Founder (its brief sent); '
                         'name its number (#%s).' % (tid or a.what, '<id>'))
    if r.get('ticket') != 'resolution':
        raise SystemExit('Refused: #%s is a %s ticket: only a Resolution (a Founder ruling\'s brief) takes his answer.' % (tid, r.get('ticket') or 'work'))
    if r.get('stage') == 'brief' and not brief_sent(int(tid), docs):
        raise SystemExit('Refused: #%s\'s brief isn\'t sent yet (at Brief): send it first (brief %s send), then record his answer.' % (tid, tid))
    if r.get('stage') not in ('brief', 'waiting'):
        raise SystemExit('Refused: #%s is at %s, not waiting for the Founder: a correction after it is decided is his own, on the page.' % (tid, r.get('stage') or 'no stage'))
    return {'ans': ans, 'words': words[:4000]}


def brief_sent(tid, docs=None):
    """A "brief <id> send" move on main for the ticket (the site's list can lag the send by up to its next export)."""
    import ticket as ticket_rule
    d = ticket_rule._load(docs or ticket_rule.DOCS, REL) or {}
    return any(isinstance(m, dict) and m.get('id') == tid and isinstance(m.get('brief'), dict) and m['brief'].get('send') for m in d.get('moves', []))


def open_work(a, docs=None):
    """#2067 r2g: an Audit ticket's work on the Work ticket it opens (GaugeTasks::auditConfirm's "Fix: <what>", the state model's own
    step; an Audit ticket has no Planning, so goal and Done when on it were refused: #684, pm-run 50026425210, move 15630). The moves,
    one commit: (1) the Work ticket, new at Planning with its goal, Done when, scope and the PM's plan record, replacing the Audit ticket
    ("Consolidated into #N", QueueReview::replaceInto); (2) the Audit ticket withdrawn with its Work ticket named, for when replaceInto
    keeps it (a plan already set on it reads as the draft loop): the site refuses (2) as "already done or withdrawn" when (1) closed it."""
    stage = audit_of(a.id, docs)
    if not stage:
        raise SystemExit('Refused: open-work takes an open Audit ticket (found, diagnosing or confirmed); #%s isn\'t one. A Work ticket takes '
                         'goal, done-when and plan.' % a.id)
    if not (a.goal or '').strip() or not (a.done_when or '').strip() or not (a.scope or '').strip():
        raise SystemExit('open-work <id> --goal "<the outcome, for whom>" --done-when "<check>; <check>" --scope "<paths>": all three (#2061 r2e).')
    if not re.search(r'(?<![\w/])(app|website|trvgo|tools|\.github|workers)/[\w./-]+', a.scope):
        raise SystemExit('A scope names the site files it touches (app/…, website/… or trvgo/… paths) or, for a tools-only fix, its tools/…, .github/… or workers/… files.')
    dw_check(a.done_when, a.live_only, getattr(a, 'adds', ''))
    import ticket as ticket_rule
    old = ticket_rule.listed(docs or ticket_rule.DOCS)[int(a.id)]
    what = ' '.join((a.what or ('Fix: ' + old['what'])).split())[:400]
    me = who(a)
    n = {'gauge': 'area:audit', 'what': what, 'why': ('Opened from Audit #%s (at %s) by the plan step: %s' % (a.id, stage, old['what']))[:400],
         'source': 'task #%s (Audit)' % a.id, 'goal': '', 'goal_words': a.goal.strip()[:400], 'done_when': a.done_when.strip()[:2000],
         'replaces': [int(a.id)]}
    w = {'session': me, 'new': n, 'goal': a.goal.strip()[:400], 'done_when': a.done_when.strip()[:2000], 'scope': a.scope.strip()[:4000],
         'record': {'kind': 'decision', 'role': 'project-manager',
                    'body': 'PM plan (#2035): planned — opened from Audit #%s (#2067 r2g: an Audit ticket\'s work goes on the Work ticket it opens); '
                            'goal, Done when and scope written%s.' % (a.id, '; live-only Done when: ' + a.live_only.strip()[:200] if (a.live_only or '').strip() else '')}}
    if a.brief is not None and a.brief.strip():
        w['build_brief'] = a.brief.strip()[:4000]
    x = {'session': me, 'id': int(a.id), 'withdraw': ('its work goes on the Work ticket it opened, "%s" (#2067 r2g; replaced by it)' % what)[:300]}
    return [w, x]


def expedite_cite(v):
    """An expedite's citation (#1136; QueueTruth::expedite refuses the same): the Founder's recorded direction, naming him and
    where it is recorded (a queue move, a decision or its date)."""
    v = ' '.join((v or '').split())[:255]
    if not re.search(r'\b(Jason|the Founder|Founder)\b', v, re.I) or not re.search(r'(\bmove\s+#?\d+|\bdecisions/\d{4}|\b20\d\d-\d\d-\d\d\b)', v, re.I):
        raise SystemExit('An expedite cites the Founder\'s recorded direction: who (Jason) and where it is recorded (a queue move, a decision '
                         'or its date), e.g. expedite 1136 "Jason, 2026-12-11, queue move 7899"; or none to clear it.')
    return v


def add(d, m):
    d.setdefault('moves', [])
    m = dict(m, n=max([int(x.get('n', 0)) for x in d['moves']] + [int(d.get('last_n', 0))]) + 1,
             at=datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'))
    d['moves'].append(m)
    trim(d)
    return m


def trim(d, now=None):
    """Keep the newest KEEP moves and every move of the last KEEP_HOURS (never a move the site may not have read yet)."""
    if len(d['moves']) <= KEEP:
        return
    now = now or datetime.datetime.now(datetime.timezone.utc)
    since = (now - datetime.timedelta(hours=KEEP_HOURS)).strftime('%Y-%m-%dT%H:%M:%SZ')
    cut = len(d['moves']) - KEEP
    while cut > 0 and str(d['moves'][cut - 1].get('at') or '') >= since:
        cut -= 1
    if cut > 0:
        d['last_n'] = max([int(x['n']) for x in d['moves']] + [int(d.get('last_n', 0))])
        d['moves'] = d['moves'][cut:]


SET = 'releases/proving-set.json'


def switch_files(d, act, me, now):
    """Pure (#1126 r2 (g)): the proving set's file after the switch's act, from the file as it is ('' when it doesn't change)."""
    if act == 'open':
        if not d.get('tickets'):
            raise SystemExit('The proving set is already empty: the switch is open (its Undo: queue.py switch 1126 undo).')
        return {'why': 'Emptied by the switch (#1126; %s, %s): agent task calls run for every ticket. Undo: queue.py switch 1126 undo puts the list under "was" back.' % (me, now),
                'tickets': [], 'was': {'why': d.get('why', ''), 'tickets': d.get('tickets', [])}}
    if act == 'undo':
        w = d.get('was')
        if not isinstance(w, dict) or not w.get('tickets'):
            raise SystemExit('The proving set holds no list to put back: the switch isn\'t open.')
        return {'why': w.get('why', ''), 'tickets': w['tickets']}
    return ''


def commit_switch(act, me):
    """One commit to main: releases/proving-set.json (open, undo) and the move on queue-moves.json, so pm-task.yml's gate and the site
    change together. Retries when someone else's push wins, as checkout.commit_to_main."""
    git, docs = checkout.git, checkout.DOCS
    for n in range(5):
        git('fetch', '-q', 'origin', 'main', docs=docs)
        rc, out, _ = git('show', 'origin/main:' + SET, docs=docs)
        cur = json.loads(out) if rc == 0 and out else {'tickets': []}
        now = datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%d %H:%M UTC')
        new = switch_files(cur, act, me, now)
        rc, out, _ = git('show', 'origin/main:' + REL, docs=docs)
        d = json.loads(out) if rc == 0 and out else {'moves': []}
        m = {'session': me, 'id': 1126, 'flow_switch': act}
        if act == 'open':
            m['set'] = [int(i) for i in cur.get('tickets', [])]
        res = add(d, m)
        files = {REL: json.dumps(d, indent=1, ensure_ascii=False) + '\n'}
        if new != '':
            files[SET] = json.dumps(new, indent=1) + '\n'
        idx = tempfile.mktemp(prefix='switch-index-')
        env = dict(os.environ, GIT_INDEX_FILE=idx)
        try:
            git('read-tree', 'origin/main', docs=docs, env=env)
            for path, body in files.items():
                _, blob, _ = git('hash-object', '-w', '--stdin', docs=docs, inp=body)
                git('update-index', '--add', '--cacheinfo', '100644,%s,%s' % (blob, path), docs=docs, env=env)
            _, tree, _ = git('write-tree', docs=docs, env=env)
        finally:
            if os.path.exists(idx):
                os.remove(idx)
        _, base, _ = git('rev-parse', 'origin/main', docs=docs)
        _, c, err = git('commit-tree', tree, '-p', base, '-m', 'Queue: %s switch 1126 %s' % (me, act), docs=docs)
        if not c:
            raise SystemExit('Couldn\'t write the switch commit: ' + err)
        rc, _, err = git('push', '-q', 'origin', c + ':refs/heads/main', docs=docs)
        if rc == 0:
            git('fetch', '-q', 'origin', 'main', docs=docs)
            return res
        time.sleep(1 + n * 2)
    raise SystemExit('Main kept moving: the switch didn\'t land after 5 tries. Run it again.')


def commit(apply, msg, local):
    docs = checkout.DOCS
    path = os.path.join(docs, REL)
    if local:
        d = json.load(open(path)) if os.path.exists(path) else {'moves': []}
        res = apply(d)
        open(path, 'w').write(json.dumps(d, indent=1, ensure_ascii=False) + '\n')
        return res
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) else {'moves': []})
    try:
        return checkout.commit_to_main(apply, msg, docs)
    finally:
        checkout.REL, checkout.norm = old, old_norm


LEVELS = ['critical', 'urgent', 'due', 'routine']   # the queue's priority levels (#609; QueueTruth::LEVELS)


SITE = 'https://traversence.com'
REPORT_VIEW = SITE + '/admin/config/control?tab=report'


def counts_from_log(log):
    """sm-liveread-words (move 1228): the Report's counts from live-read.yml READ=report's log (report_counts.py's CHECK lines; the
    repository is public, so the Report's text is never in the log) -> {'read', 'lines', 'chars', 'sections': {name: bool}} or {}."""
    out = {}
    for ln in (log or '').splitlines():
        body = re.sub(r'^\ufeff?\d{4}-\d\d-\d\dT[\d:.]+Z ?', '', ln.lstrip('\ufeff')).strip()
        m = re.match(r'^CHECK (PASS|FAIL) report (read|section-[a-z-]+)$', body)
        if m:
            if m.group(2) == 'read':
                out['read'] = m.group(1) == 'PASS'
            else:
                out.setdefault('sections', {})[m.group(2)[8:]] = m.group(1) == 'PASS'
            continue
        m = re.match(r'^CHECK VALUE report size (\d+) (\d+)$', body)
        if m:
            out['lines'], out['chars'] = int(m.group(1)), int(m.group(2))
    return out


def report_counts_text(c, run_url):
    """What `queue.py report` says without HEALTH_TOKEN: the counts, and where the text is (never a public log)."""
    secs = ', '.join('%s %s' % (k.replace('-', ' '), 'shown' if v else 'MISSING') for k, v in (c.get('sections') or {}).items()) or 'none read'
    return ('The Report was read (%s): %d lines, %d characters; sections: %s.\n'
            'Its text is never put in the run\'s log (the repository is public). Read it on the Control Board\'s Report view (%s), '
            'in the run\'s one-day artifact (live-read/report.txt), or here with HEALTH_TOKEN set.\n'
            % (run_url, c.get('lines', 0), c.get('chars', 0), secs, REPORT_VIEW))


def report(wait=600):
    """#2090: the standard Report's text, read only. HEALTH_TOKEN (or CHECK_ACCOUNTS' health_token) set: /api/report.php?format=text
    directly. Otherwise live-read.yml READ=report reads it with the repository's token and prints it in its log, which is read here
    and then deleted. The repository is public, so that log has the Report's counts only (sm-liveread-words, move 1228): without the
    token this says the counts and where the text is (the Report view, the run's artifact)."""
    import subprocess, urllib.request
    tok = os.environ.get('HEALTH_TOKEN', '')
    if not tok and os.environ.get('CHECK_ACCOUNTS'):
        try:
            tok = json.loads(os.environ['CHECK_ACCOUNTS']).get('health_token', '')
        except ValueError:
            tok = ''
    if tok:
        req = urllib.request.Request(SITE + '/api/report.php?format=text', headers={'Authorization': 'Bearer ' + tok, 'User-Agent': 'traversence-queue-report'})
        with urllib.request.urlopen(req, timeout=150) as r:
            return r.read().decode('utf-8')
    repo = 'repos/degraffics/traversence/actions'
    gh = lambda *a: subprocess.run(['gh', 'api', *a], capture_output=True, text=True)
    t0 = datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    p = gh('-X', 'POST', repo + '/workflows/live-read.yml/dispatches', '-f', 'ref=main', '-f', 'inputs[read]=report')
    if p.returncode != 0:
        raise SystemExit('The Report read (live-read.yml READ=report) didn\'t start: ' + (p.stdout or p.stderr).strip()[:300])
    run, end = None, time.time() + wait
    while time.time() < end:
        time.sleep(8)
        p = gh(repo + '/workflows/live-read.yml/runs?event=workflow_dispatch&per_page=5&created=%3E%3D' + t0)
        try:
            runs = json.loads(p.stdout or '{}').get('workflow_runs', [])
        except ValueError:
            runs = []
        run = runs[0] if runs else run
        if run and run.get('status') == 'completed':
            break
    if not run or run.get('status') != 'completed':
        raise SystemExit('The Report read is still running after %d s: its run is on GitHub Actions (live-read.yml).' % wait)
    jobs = json.loads(gh(repo + '/runs/%d/jobs' % run['id']).stdout or '{}').get('jobs', [])
    log = gh(repo + '/jobs/%d/logs' % jobs[0]['id']).stdout if jobs else ''
    c = counts_from_log(log)
    gh('-X', 'DELETE', repo + '/runs/%d/logs' % run['id'])
    url = 'https://github.com/degraffics/traversence/actions/runs/%d' % run['id']
    if not c.get('read'):
        raise SystemExit('The Report read ended %s with no Report counts in its log: %s' % (run.get('conclusion'), url))
    return report_counts_text(c, url)


SUPPORT_POINTER = ('python3 tools/page-audit/support_move.py record <start|decision|question|answer|action|files|release|result|end> '
                   '(--ticket <support id> | --key <its key>) --role "<role>" --note "…"')


def support_only(cmd, gate='', sha='', env=None):
    """Pure (support move 476, Jason 2026-12-26 ~19:35 UTC: "stop using old work queue numbers, support queue numbers only"): why queue.py
    refuses this new record, else ''. A gate (record --gate/--sha, design) is refused from anyone: release-send reads gates from the release's
    support ticket only (support_gates.py). Any other record is refused from a session; the workflows' own run records (pm-run, pm-task,
    run-failures) still land here until their own move to the support thread."""
    env = os.environ if env is None else env
    if cmd == 'design' or (cmd == 'record' and (str(gate or '').strip() or str(sha or '').strip())):
        return ('Refused (support move 476): gates are recorded on the release\'s SUPPORT ticket, not the Work queue (Jason, 2026-12-26: '
                '"support queue numbers only"): python3 tools/page-audit/support_move.py record decision --ticket <support id> --gate '
                'planning|adr|build|tier4|design --verdict go|nogo (design: approve|notpage|changes|reopen) [--sha <zip sha256 | PR head>] '
                '--role "<role>" --note "…". Find a Work ticket\'s support ticket: support_move.py find --work <id>.')
    if cmd == 'record' and str(env.get('GITHUB_ACTIONS') or '').lower() != 'true':
        return ('Refused (support move 476): a session records on its SUPPORT ticket, not the Work queue (Jason, 2026-12-26: "support queue '
                'numbers only"): %s. Open one first if it has none: support_move.py new … (--work <Work id> links an in-flight Work ticket).'
                % SUPPORT_POINTER)
    return ''


def main(argv=None):
    p = argparse.ArgumentParser(description='A session\'s moves on the Work queue (releases/queue-moves.json).')
    p.add_argument('cmd', choices=['report', 'new', 'take', 'release', 'stage', 'free', 'due', 'adr', 'withdraw', 'lane', 'record', 'ask', 'design', 'goal', 'done-when', 'brief', 'hold', 'unhold', 'plan', 'batch', 'list', 'priority', 'expedite', 'review', 'unreview', 'consolidate', 'unconsolidate', 'unretire', 'apply-review', 'undo-review', 'clean', 'correct', 'switch', 'pm', 'open-work'])
    p.add_argument('--replaces', help='new: the tickets it replaces (12,34), each consolidated into it (#618)')
    p.add_argument('--type', choices=['issue', 'idea', 'rules', 'report'])
    p.add_argument('--words')
    p.add_argument('--ref', action='append')
    p.add_argument('id', nargs='?')
    p.add_argument('arg', nargs='?')
    p.add_argument('arg2', nargs='?', help='brief <id> answer a|b|o: the Founder\'s answer (#2067 r2k)')
    for f in ('--gauge', '--goal', '--what', '--why', '--source', '--due', '--done-when', '--note', '--role', '--verdict', '--link', '--scope', '--gate', '--sha'):
        p.add_argument(f)
    p.add_argument('--priority', choices=LEVELS)
    p.add_argument('--asked-by', dest='asked_by', help='new/priority: a special request\'s tag, who asked (it starts Urgent)')
    p.add_argument('--expedite', help='new: taken next once it is a ticket, on the Founder\'s recorded direction, cited (#1136; see expedite)')
    p.add_argument('--brief', dest='brief', help='plan: the ticket\'s build brief')
    p.add_argument('--etype', help='record/correct: a correction\'s error type (ETYPES; item 9, #612)')
    p.add_argument('--eby', help='record/correct: the role or step that made the error (CEO review, batch draft, collect, apply…)')
    p.add_argument('--match', help='correct: words the record contains (its draft, call id or first words)')
    p.add_argument('--take', action='store_true')
    p.add_argument('--adds', default='', help='done-when/open-work: the test files its release adds (tools/<area>-tests/…, comma-separated), named by the Done when before they exist (#2067 r2j)')
    p.add_argument('--live-only', dest='live_only', help='done-when/open-work: why only live can show this Done when (no clause for the staging gate; #2067 r2g)')
    p.add_argument('--context', type=int, help='record end: the session\'s context at hand-off, in thousands of tokens')
    p.add_argument('--cost', type=float, help='record end: the session\'s cost in US dollars (get_session)')
    p.add_argument('--as', dest='as_')
    p.add_argument('--local', action='store_true')
    a = p.parse_args(argv)
    why = support_only(a.cmd, a.gate, a.sha, os.environ)   # support move 476: gates and session records live on the support ticket
    if why:
        raise SystemExit(why)
    if a.cmd == 'report':   # #2090: read only, nothing committed
        sys.stdout.write(report())
        return 0
    if a.cmd == 'list':
        rc, out, _ = checkout.git('show', 'origin/main:' + REL, docs=checkout.DOCS)
        for m in (json.loads(out).get('moves', []) if rc == 0 and out else []):
            print(json.dumps(m, ensure_ascii=False))
        return 0
    if a.cmd == 'batch':
        ms = json.load(open(a.id))
        me = who(a)
        for m in ms:
            if not isinstance(m, dict) or not (m.get('id') or m.get('what') or m.get('new')):
                raise SystemExit('Each move names its ticket (id or what) or is a new one.')
            m.setdefault('session', me)
        res = commit(lambda d: [add(d, dict(m)) for m in ms][-1], 'Queue: %s, %d moves' % (me, len(ms)), a.local)
        print('Moves up to %s %s.' % (res['n'], 'in the working copy (--local)' if a.local else 'on main: the site applies them within a minute'))
        return 0
    if a.cmd == 'open-work':
        ms = open_work(a)
        res = commit(lambda d: [add(d, dict(m)) for m in ms][-1], 'Queue: %s open-work %s' % (who(a), a.id), a.local)
        print('Moves up to %s %s: the Work ticket "%s" opens at Planning with its goal, Done when and scope; Audit #%s is replaced by it.'
              % (res['n'], 'in the working copy (--local)' if a.local else 'on main (the site applies them within a minute)', ms[0]['new']['what'], a.id))
        return 0
    if a.cmd == 'switch':   # #1126 r2 (g)
        if (a.id or '').lstrip('#') != '1126' or a.arg not in ('open', 'undo', 'front-off', 'front-on'):
            raise SystemExit('queue.py switch 1126 open|undo|front-off|front-on')
        if a.arg in ('open', 'undo'):   # #2035: the proving set is retired (Jason, 2026-12-16 ~15:25 UTC: "remove the proving set so it doesn't gate our work any more")
            raise SystemExit('The proving set is retired (#2035, Jason 2026-12-16): its file no longer gates any call, so switch 1126 %s has nothing to move. '
                             'front-off and front-on still work.' % a.arg)
        res = commit_switch(a.arg, who(a))
        print('Move %s on main: the switch (%s) is applied by the site within a minute (its History says how it went).' % (res['n'], a.arg))
        return 0
    if a.cmd == 'release':
        a.zip = a.arg
    if a.cmd == 'stage':
        a.stage = a.arg
    if a.what and a.id and a.arg is None and not re.fullmatch(r'#?\d+', a.id):   # named by --what: the one positional is its kind
        a.id, a.arg = None, a.id
        if a.cmd == 'release':
            a.zip = a.arg
        if a.cmd == 'stage':
            a.stage = a.arg
    if a.id and not re.fullmatch(r'#?\d+', a.id):
        raise SystemExit('A ticket\'s number is digits (e.g. 151).')
    a.id = a.id.lstrip('#') if a.id else None
    m = move_of(a)
    res = commit(lambda d: add(d, m), 'Queue: %s %s %s' % (m['session'], a.cmd, m.get('id') or m.get('what') or (m.get('new') or {}).get('what', '')), a.local)
    print(('Move %s in the working copy (--local).' if a.local else 'Move %s on main: the site applies it within a minute (its History says how it went).') % res['n'])
    return 0


if __name__ == '__main__':
    sys.exit(main())
