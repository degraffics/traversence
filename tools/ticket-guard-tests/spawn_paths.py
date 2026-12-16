#!/usr/bin/env python3
"""#2031: no ticket-making path can open a ticket per tick or per slow ticket (Jason, 2026-12-16: "a ticket should not spawn
multiple tickets that clog the queue").

Reads the live mirror's app/lib (or a build's) and fails when:
  1. a Work-queue ticket is inserted anywhere but GaugeTasks (every ticket goes through GaugeTasks::add, where TicketGuard stands);
  2. GaugeTasks::add no longer passes a system-made ticket through TicketGuard::before and ::opened;
  3. a call that opens a ticket (GaugeTasks::add, auditOpen, auditConfirm, GaugeTasks' own self::add) sits in a function not in
     REGISTER below, or a registered function gains or loses one: each is reviewed for how it stays one ticket per cause;
  4. the paths #2031 moved onto their subject open a ticket again: FlowGuard's slow-ticket trip, the privacy check, the Tier 4 data
     review, the before-and-after check's late ticket per release.

    python3 tools/ticket-guard-tests/spawn_paths.py <app folder>     (the mirror's sync-app, or a build's app/)
"""
import os, re, sys

# (file, function) -> (call sites, how it stays one ticket per cause). Every system-made ticket also passes TicketGuard (one open per path
# and subject, never nested, a flooding path paused); a person's or a session's own ticket never does.
REGISTER = {
    ('BeforeAfter.php', 'auditTickets'): (1, 'one audit ticket per finding key (ba-audit:<k>)'),
    ('BeforeAfter.php', 'step'): (1, 'ONE open ticket for the late check (ba-late), every late release said on it (#2031)'),
    ('Corrections.php', 'open'): (1, 'one per correction type (the same what: openFor)'),
    ('Dispatcher.php', 'result'): (1, 'one per job: skipped while its ticket is open'),
    ('FlowGuard.php', 'trip'): (1, 'one cause ticket per kind of trip, offenders said on it; a slow ticket opens none (#2031)'),
    ('MarketCheckout.php', 'writeOrder'): (1, 'one per order (the same what)'),
    ('MarketCheckout.php', 'copyFailed'): (1, 'one per order (the same what)'),
    ('PmCommand.php', 'ask'): (1, 'a Tier 5 brief once per ticket (pm_approvals.brief_id)'),
    ('Preflight.php', 'stallTicket'): (1, 'one open (openFor, updated in place)'),
    ('QueueReview.php', 'apply'): (1, "a person's applied review (TicketGuard::PERSON_SOURCES)"),
    ('ReleaseWatch.php', 'ticket'): (1, 'one per finding, through TicketGuard'),
    ('Releases.php', 'briefFor'): (1, 'once per release (its settings key)'),
    ('Releases.php', 'onItsTicket'): (1, "said on the release's own open ticket; an audit ticket per key only when it names none (#2031)"),
    ('SiteHealth.php', 'tickets'): (1, 'one per finding id'),
    ('SystemTickets.php', 'upsert'): (1, 'one per alarm or pre-flight line (system_tickets)'),
    ('TaskCall.php', 'onReaderFault'): (1, 'one open (the same what)'),
    ('TeamRunner.php', 'unstick'): (1, 'nothing calls it since #1126 r2; TicketGuard refuses nesting and repeats'),
    ('TeamRunner.php', 'accept'): (3, "a person's Accept of a split, an onboarding or a retention step: one open per subject, never of a system-made ticket (TicketGuard); privacy and Tier 4 data open none (#2031)"),
    ('TeamRunner.php', 'audit'): (2, "the daily audit: one per audit key, its confirmation once per finding"),
    ('TeamVet.php', 'run'): (1, "a person's test ticket (TicketGuard::PERSON_SOURCES)"),
    ('TicketIntake.php', 'approve'): (1, "the Founder's own approval (a person's account)"),
    ('TicketGuard.php', 'growth'): (1, 'its own one ticket per paused path'),
    ('GaugeTasks.php', 'answer'): (1, 'once per ticket'),
    ('GaugeTasks.php', 'auditOpen'): (1, 'one per audit key'),
    ('GaugeTasks.php', 'auditConfirm'): (1, "the audit's designed child, once per finding"),
    ('GaugeTasks.php', 'settleFlag'): (1, 'once per ticket'),
    ('GaugeTasks.php', 'fromGit'): (1, "a session's queue move (never the guard's: its own duplicate check)"),
}
CALL = re.compile(r'GaugeTasks::(?:add|auditOpen|auditConfirm)\(')
SELF = re.compile(r'self::add\(\$pdo')
FN = re.compile(r'function\s+(\w+)\s*\(')


def sites(lib):
    out = {}
    for f in sorted(os.listdir(lib)):
        if not f.endswith('.php'):
            continue
        fn = '(top)'
        for line in open(os.path.join(lib, f), encoding='utf-8', errors='replace'):
            m = FN.search(line)
            if m and re.search(r'\b(public|private|protected|static)\b', line):
                fn = m.group(1)
            n = len(CALL.findall(line)) + (len(SELF.findall(line)) if f == 'GaugeTasks.php' else 0)
            if n and not line.lstrip().startswith(('//', '*', '/*')):
                out[(f, fn)] = out.get((f, fn), 0) + n
    return out


def main(app):
    lib = os.path.join(app, 'lib')
    if not os.path.isfile(os.path.join(lib, 'GaugeTasks.php')):
        sys.exit('usage: spawn_paths.py <app folder>')
    fails = []
    for f in os.listdir(lib):
        if f.endswith('.php') and f != 'GaugeTasks.php' and re.search(r'INSERT\s+INTO\s+control_gauge_tasks\b', open(os.path.join(lib, f), encoding='utf-8', errors='replace').read()):
            fails.append('1. %s inserts a ticket outside GaugeTasks::add (round the ticket guard)' % f)
    g = open(os.path.join(lib, 'GaugeTasks.php'), encoding='utf-8').read()
    add = g[g.index('public static function add('):]
    add = add[:add.index('\n    }\n')]
    if 'TicketGuard::before(' not in add or 'TicketGuard::opened(' not in add:
        fails.append('2. GaugeTasks::add no longer passes system-made tickets through TicketGuard::before and ::opened')
    found = sites(lib)
    for k, n in sorted(found.items()):
        if k not in REGISTER:
            fails.append('3. %s::%s opens a ticket and is not in the register: say how it stays one ticket per cause' % k)
        elif REGISTER[k][0] != n:
            fails.append('3. %s::%s opens tickets from %d places, the register says %d: review it' % (k[0], k[1], n, REGISTER[k][0]))
    for k in REGISTER:
        if k not in found:
            fails.append('3. %s::%s is in the register but opens no ticket now: take it out' % k)
    fg = open(os.path.join(lib, 'FlowGuard.php'), encoding='utf-8').read()
    if "str_starts_with($k, 'guard:s:')" not in fg[fg.index('public static function trip('):]:
        fails.append('4. FlowGuard::trip opens a ticket for a slow ticket again')
    tr = open(os.path.join(lib, 'TeamRunner.php'), encoding='utf-8').read()
    for step in ('privacy', 'tier4-data'):
        a = tr.index("if ($r['step'] === '%s')" % step)
        b = tr.index("if ($r['step'] ===", a + 10)
        if 'GaugeTasks::add(' in tr[a:b]:
            fails.append('4. TeamRunner::accept opens a ticket for the %s step again' % step)
    ba = open(os.path.join(lib, 'BeforeAfter.php'), encoding='utf-8').read()
    if "'ba-late:' . $id" in ba:
        fails.append('4. the before-and-after check opens a late ticket per release again')
    for x in fails:
        print('FAIL', x)
    print('%d ticket-making sites, %d registered; %s' % (sum(found.values()), len(REGISTER), 'FAILED' if fails else 'ALL PASS'))
    return 1 if fails else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else ''))
