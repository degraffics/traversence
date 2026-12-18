#!/usr/bin/env python3
"""releases/roles.json (queue ticket #2276 h2, moves 20507 and 20550): one entry per role, generated from the four sources that already
hold a role's parameters (handoffs/roles-h2-mapping-2276.md); nothing is invented here (R3).

  python3 tools/page-audit/roles_gen.py --mirror <traverse-3way-sync checkout>          write releases/roles.json
  python3 tools/page-audit/roles_gen.py --mirror <checkout> --check                    exit 1 when the file is not what the sources give
  python3 tools/page-audit/roles_gen.py --mirror <checkout> --out <file>               write elsewhere

Sources: releases/support-queue-playbooks.json (roster, step owners, tools, outputs, times, escalation) in this repo; and, read from the
live mirror's sync-app/lib/ with php (constants only, nothing run): TaskCall::KINDS/VERDICT, TeamRunner::STEPS/CHARTERS/STEP_COST_MICROS/
TERRITORIES, DesignGate::ROLES/KINDS. It refuses (exit 2, nothing written) when php, the mirror or a class is missing: never a partial file.
Key = the roster's name; the slugs of TeamRunner and DesignGate are `aliases`. A role missing from a source says so in its `sources`.
Read by tools/session-hooks/align.py role_params (QUEUE_ROLE), and by the site's TaskCall/DesignGate in r5h.
"""
import argparse, json, os, re, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))
OUT = os.path.join(ROOT, 'releases', 'roles.json')
PLAYBOOKS = 'releases/support-queue-playbooks.json'
# decisions/0180 §5: Layer 3's seven middle managers are Tier 3, the executive suite (roster 2-7) Tier 4, the Founder Tier 5; specialists have no tier of their own.
TIER_BY_NUMBER = {1: 5, 2: 4, 3: 4, 4: 4, 5: 4, 6: 4, 7: 4, 8: 3, 9: 3, 10: 3, 12: 3, 13: 3, 14: 3}
GENERIC_TOOLS = ['python3', 'git', 'gh']
OUTPUT_ALWAYS = 'a record on the ticket (queue.py record)'
TIER5_ROUTE = 'the CEO, as a Decision Brief (Tier 5 only; 0184 §7)'
PHP = r'''require $argv[1]; $o=[]; foreach((new ReflectionClass($argv[2]))->getConstants() as $k=>$v) if(in_array($k,explode(",",$argv[3]),true)) $o[$k]=$v; echo json_encode($o);'''
WANT = {'TaskCall': 'KINDS,VERDICT,REVIEW_LINE,SESSION_TASKS', 'TeamRunner': 'STEPS,CHARTERS,STEP_COST_MICROS,TERRITORIES,TIER5_WORDS,SESSION_TASKS',
        'DesignGate': 'ROLES,KINDS,DESIGNER,PM'}


class Refuse(Exception):
    pass


def php_consts(mirror, cls):
    f = os.path.join(mirror, 'sync-app', 'lib', cls + '.php')
    if not os.path.isfile(f):
        raise Refuse('%s is not in the mirror (%s)' % (cls, f))
    try:
        r = subprocess.run(['php', '-r', PHP, f, cls, WANT[cls]], capture_output=True, text=True, timeout=60)
    except (OSError, subprocess.SubprocessError) as e:
        raise Refuse('php did not run for %s: %s' % (cls, e))
    try:
        d = json.loads(r.stdout)
    except ValueError:
        raise Refuse('php could not read %s::constants: %s' % (cls, (r.stderr or r.stdout)[:200]))
    want = WANT[cls].split(',')
    miss = [k for k in want if k not in d and k not in ('SESSION_TASKS', 'REVIEW_LINE')]
    if miss:
        raise Refuse('%s no longer has %s' % (cls, ', '.join(miss)))
    return d


def build(mirror, root=ROOT):
    pb = json.load(open(os.path.join(root, PLAYBOOKS), encoding='utf-8'))
    tc, tr, dg = (php_consts(mirror, c) for c in ('TaskCall', 'TeamRunner', 'DesignGate'))
    roster = {r['name']: r['number'] for r in pb['roster']['roles']}
    roles = {n: {'number': num, 'aliases': [], 'steps': [], 'tools': set(GENERIC_TOOLS), 'scripts': set(), 'outputs': set(), 'escalation': set(),
                 'time': {}, 'src': {'roster': PLAYBOOKS + ' roster'}} for n, num in roster.items()}
    # 1. the playbook steps each roster role owns (owner.role, or the accountable role of a code step)
    for p in pb['playbooks']:
        for s in p['steps']:
            o = s['owner']
            n = o.get('role') or o.get('accountable')
            r = roles.get(n)
            if not r or o.get('kind') == 'code':
                continue
            r['steps'].append(s['id'])
            r['src']['playbook'] = PLAYBOOKS + ' playbooks[].steps[].owner'
            t = s['tool']
            if t['kind'] == 'repo_tool':
                r['scripts'].add(os.path.basename(t['ref'].split()[0]))
            r['outputs'].update(s['output']['fields'])
            ex = s.get('on_time_exceeded') or {}
            if ex.get('route'):
                r['escalation'].add(ex['route'])
            for k, v in (s.get('time') or {}).items():
                r['time'][k] = max(r['time'].get(k, 0), v)
    # 2. TeamRunner: the agent's charter (slug -> roster name by name), its steps' cost and department
    for slug, c in tr['CHARTERS'].items():
        r = roles.get(c.get('name'))
        if not r:
            continue
        r['aliases'].append(slug)
        r['src']['teamrunner'] = 'TeamRunner::CHARTERS[%s]' % slug
        depts = sorted({d for st in c.get('steps', []) for d in (tr['STEPS'].get(st, [None, None, None, {}])[3] or {}).get('depts', [])})
        r['areas'] = depts or None
        r['cost_micros'] = sum(tr['STEP_COST_MICROS'].get(st, 0) for st in c.get('steps', []))
        if c.get('escalation'):
            r['escalation'].add(c['escalation'])
    # 3. DesignGate: a slug's role is a roster role by its number "(27)" or its name; the rest are design-only roles keyed by their own name
    byno = {v: k for k, v in roster.items() if v}
    for slug, (name, checks) in dg['ROLES'].items():
        m = re.search(r'\((\d+)\)', name)
        key = byno.get(int(m.group(1))) if m else (name if name in roster else None)
        if key is None:
            key = name
            roles.setdefault(key, {'number': None, 'aliases': [], 'steps': [], 'tools': set(GENERIC_TOOLS), 'scripts': set(), 'outputs': set(),
                                   'escalation': set(), 'time': {}, 'src': {}})
        r = roles[key]
        r['aliases'].append(slug)
        r['src']['designgate'] = 'DesignGate::ROLES[%s]' % slug
        r['checks'] = checks
        r['outputs'].add('a design record on the ticket: ' + ' / '.join(k for k in ('mockup' if slug == dg['DESIGNER'] else 'review', 'approve' if slug == dg['PM'] else '')
                                                                         if k))
        if TIER_BY_NUMBER.get(r['number']) not in (3, 4):   # a manager's budget is the Tier review's (approve), whatever else it signs
            r['budget_kind'] = 'mockup' if slug == dg['DESIGNER'] else 'design-review'
    # 4. TaskCall: the budget of the call kind a role runs; tier 3 and 4 roles give the Tier review (approve) with its exact verdict line
    for n, r in roles.items():
        tier = TIER_BY_NUMBER.get(r['number'])
        r['tier'] = tier
        if tier in (3, 4) and 'budget_kind' not in r:
            r['budget_kind'] = 'approve'
        if r.get('budget_kind') == 'approve':
            r['outputs'].add('the verdict line "<role> Tier <3|4> review: pass|changes|tier 5 — <why>"')
        if r.get('budget_kind') in tc['KINDS']:
            turns, mins, usd, what = tc['KINDS'][r['budget_kind']]
            r['budget'] = {'kind': r['budget_kind'], 'turns': turns, 'minutes': mins, 'usd': usd}
            r['src']['taskcall'] = 'TaskCall::KINDS[%s]' % r['budget_kind']
        else:
            r['budget'] = None
    out = {}
    for n in sorted(roles, key=lambda k: (roles[k]['number'] is None, roles[k]['number'] or 0, k)):
        r = roles[n]
        esc = sorted(r['escalation'])
        if r['tier'] in (4, 5):
            esc = [TIER5_ROUTE]
        outs = [OUTPUT_ALWAYS] + sorted(r['outputs'])
        e = {'number': r['number'], 'aliases': sorted(set(r['aliases'])), 'tier': r['tier'], 'tools': GENERIC_TOOLS, 'scripts': sorted(r['scripts']) or None,
             'areas': r.get('areas'), 'budget': r['budget'], 'outputs': outs,
             'escalation': ('; '.join(esc) if esc else "the Project Manager, on the ticket's thread"),
             'steps': r['steps'], 'time_min': r['time'] or None, 'checks': r.get('checks'), 'cost_micros': r.get('cost_micros'), 'sources': {}}
        for src in ('roster', 'playbook', 'teamrunner', 'taskcall', 'designgate'):
            e['sources'][src] = r['src'].get(src) or 'none: no entry for this role in this source'
        out[n] = e
    return {'_about': 'Generated by tools/page-audit/roles_gen.py from the playbooks roster and steps, TaskCall, TeamRunner and DesignGate (queue #2276 h2); never edit by hand. '
                      'Key = the roster name; `aliases` are the slugs of TeamRunner and DesignGate. tools are the first words a Bash command may start with; scripts, when set, '
                      'are the tools/page-audit scripts the role\'s playbook steps use (the gated queue.py, send.py, support_move.py always allowed).',
            'sources': {'playbooks': PLAYBOOKS, 'mirror': ['TaskCall', 'TeamRunner', 'DesignGate']},
            'verdict_line': tc['VERDICT'], 'tier5_words': tr['TIER5_WORDS'], 'roles': out}


def dump(d):
    return json.dumps(d, indent=1, ensure_ascii=False, sort_keys=False) + '\n'


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('--mirror', required=True)
    ap.add_argument('--out', default=OUT)
    ap.add_argument('--check', action='store_true')
    a = ap.parse_args(argv)
    try:
        text = dump(build(a.mirror))
    except Refuse as e:
        print('roles_gen refused, nothing written: %s. Next: give --mirror a checkout of degraffics/traverse-3way-sync with sync-app/lib/ and php on the path; owner this session, now.' % e)
        return 2
    if a.check:
        try:
            same = open(a.out, encoding='utf-8').read() == text
        except OSError:
            same = False
        print('releases/roles.json matches its sources' if same else 'releases/roles.json is not what its sources give. Next: python3 tools/page-audit/roles_gen.py --mirror <checkout>; owner this session, now.')
        return 0 if same else 1
    open(a.out, 'w', encoding='utf-8').write(text)
    print('wrote %s (%d roles)' % (a.out, len(json.loads(text)['roles'])))
    return 0


if __name__ == '__main__':
    sys.exit(main())
