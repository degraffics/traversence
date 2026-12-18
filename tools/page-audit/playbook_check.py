#!/usr/bin/env python3
"""The support queue's playbook check (decisions/0184 §8; ticket #2272). A playbook is data; code checks it, not a session.

    python3 tools/page-audit/playbook_check.py [releases/support-queue-playbooks.json]

Refuses (exit 1) a step with: no tool or an unknown tool kind; no output check (fields, Go/No-go, evidence kind); no time allowed per
priority C/U/D/R, or one over its status's allowance (0184 §2); an action not in releases/support-queue-actions.json; an owner not on the
roster (releases/support-queue-playbooks.json's roster, names found in decisions/0180); no on-No-go or on-time-exceeded rule (escalate);
a plan step without the R3 reuse search (input and output field); a depends_on that is unknown or later; code_only that disagrees with the owner's kind.
Lists each 'to_build' tool as a gap and each 'live_code' tool as not checked here (exit 0 when nothing is refused). Pure: reads this repo only.
"""
import fnmatch, glob, json, os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import next_step

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))
PRIOS = ('C', 'U', 'D', 'R')
REUSE_IN = 'Existing tools, functions and workflows found by git grep over decisions/, tools/, .github/ and the live mirror, cited'
REUSE_OUT = 'reuse[] cited; each new[] with the search that found nothing'
EVIDENCE = ('page_read', 'screenshot', 'record', 'query_result', 'test_output', 'delivery_log', 'citation')
NO_GO = ('close', 'escalate', 'rework', 'pending', 'decision-brief')
SUB_CLASSES = ('Requester reply', 'Other ticket', 'Outside service', 'Scheduled date')
BARE = {'stop', 'fail', 'failed', 'failure', 'manual', 'manually', 'none', 'n/a', 'tbd', 'retry', 'error', 'abort', 'halt'}
DEAD_END_KEYS = {'on_no_go': NO_GO, 'on_time_exceeded': ('escalate',), 'on_couldnt_check': ('escalate', 'pending', 'rework')}
KINDS = ('live_read', 'smoke', 'test', 'repo_tool', 'live_code', 'to_build')


def load(p):
    with open(p, encoding='utf-8') as f:
        return json.load(f)


def dead_end(st, ids, e):
    """No dead ends (decisions/0184 §5's note, Jason 2026-12-18): a No-go, a time-exceeded and a "couldn't check" each name a next step with an
    owner and a time: rework back to a step with the gap named, Pending with its sub-class and what ends it, or escalate to a tier with its route.
    "stop", "fail" or "manual" alone is refused."""
    for key, allowed in DEAD_END_KEYS.items():
        r = st.get(key)
        if not isinstance(r, dict):
            e('dead end: no %s (a next step with its owner and time)' % key); continue
        a = r.get('action')
        if a not in allowed:
            e('dead end: %s action "%s" is not a next step (%s)' % (key, a, ', '.join(allowed))); continue
        words = [w for w in re.findall(r"[a-z/']+", str(r.get('detail', '')).lower())]
        if len(str(r.get('detail', '')).strip()) < 20 or all(w in BARE for w in words):
            e('dead end: %s detail must say the next step, not just "%s"' % (key, str(r.get('detail', ''))[:30]))
        if len(str(r.get('owner', '')).strip()) < 3 or str(r.get('owner', '')).strip().lower() in BARE:
            e('dead end: %s needs an owner for its next step' % key)
        if not str(r.get('time', '')).strip() or str(r.get('time', '')).strip().lower() in BARE:
            e('dead end: %s needs a time for its next step' % key)
        if a == 'rework' and r.get('back_to') not in ids + [st.get('id')]:
            e('dead end: %s rework needs back_to, a step of this playbook (the gap is named in detail)' % key)
        if a == 'pending' and (r.get('sub_class') not in SUB_CLASSES or not str(r.get('ends_when', '')).strip()):
            e('dead end: %s pending needs a sub_class (%s) and ends_when, what ends it' % (key, ', '.join(SUB_CLASSES)))
        if a in ('escalate', 'decision-brief') and (r.get('tier') in (None, '') or not str(r.get('route', '')).strip()):
            e('dead end: %s %s needs a tier and a route (the Decision Brief route for Tier 5)' % (key, a))


def action_dead_ends(root=ROOT):
    """The action catalogue (releases/support-queue-actions.json): every action's "failures" names, per case, the next step, its owner and its time."""
    errs = []
    for a in load(os.path.join(root, 'releases', 'support-queue-actions.json'))['actions']:
        fl = a.get('failures')
        if not isinstance(fl, list) or not fl:
            errs.append('dead end: action %s has no "failures" (each On failure names its next step, owner and time)' % a.get('id')); continue
        for i, f in enumerate(fl):
            for k in ('when', 'next_step', 'owner', 'time'):
                v = str(f.get(k, '')).strip() if isinstance(f, dict) else ''
                if len(v) < 3 or v.lower() in BARE:
                    errs.append('dead end: action %s failures[%d] needs a real "%s" (not empty, "stop", "fail" or "manual")' % (a.get('id'), i, k))
    return errs


def check(pb, root=ROOT):
    """(errors, gaps, unchecked) for a playbooks document."""
    errs, gaps, unchecked = [], [], []
    actions = {a['id'] for a in load(os.path.join(root, 'releases', 'support-queue-actions.json'))['actions']}
    reg = load(os.path.join(root, 'tools', 'page-audit', 'check-tools.json'))
    adr = open(os.path.join(root, 'decisions', '0180-organization-and-five-tier-governance.md'), encoding='utf-8').read()
    roster = {r['name']: r['number'] for r in pb.get('roster', {}).get('roles', [])}
    for n, num in roster.items():
        if n not in adr:
            errs.append('roster: "%s" is not in decisions/0180' % n)
    allow = pb.get('status_allowances_min', {})
    for play in pb.get('playbooks', []):
        cat = play.get('category', '?')
        ids, per_status = [], {}
        for st in play.get('steps', []):
            sid = st.get('id', '?')
            e = lambda m: errs.append('%s %s: %s' % (cat, sid, m))
            if not st.get('id') or sid in ids:
                e('missing or duplicate id')
            if st.get('action') not in actions:
                e('action "%s" is not in the catalogue' % st.get('action'))
            # owner
            o = st.get('owner') or {}
            role = o.get('role') if o.get('kind') != 'code' else o.get('accountable')
            if o.get('kind') not in ('code', 'role', 'session'):
                e('owner kind must be code, role or session')
            elif role not in roster:
                e('owner "%s" is not on the roster' % role)
            elif o.get('kind') != 'code' or o.get('number') is not None or roster[role] is None:
                if o.get('number') != roster[role]:
                    e('owner number %s does not match the roster (%s)' % (o.get('number'), roster[role]))
            if o.get('kind') == 'code' and not o.get('code'):
                e('a code owner names the code')
            if bool(st.get('code_only')) != (o.get('kind') == 'code'):
                e('code_only must be true exactly when the owner is code')
            # trigger and dependencies
            tr = st.get('trigger') or {}
            if tr.get('status') not in allow:
                e('trigger status "%s" is not one with steps (%s)' % (tr.get('status'), ', '.join(allow)))
            if st.get('status') != tr.get('status'):
                e('status and trigger.status differ')
            for d in st.get('depends_on', []):
                if d not in ids:
                    e('depends_on "%s" is not an earlier step' % d)
            if tr.get('after') is not None and tr['after'] not in ids:
                e('trigger.after "%s" is not an earlier step' % tr['after'])
            # tool
            t = st.get('tool') or {}
            k, ref = t.get('kind'), t.get('ref')
            if k not in KINDS or not ref:
                e('no tool (kind %s) : name one in check-tools.json, a repo tool, or list it as to_build' % k)
            elif k == 'live_read' and ref not in reg['live_read']:
                e('live_read "%s" is not in check-tools.json' % ref)
            elif k == 'smoke' and ref not in reg['smoke']:
                e('smoke "%s" is not in check-tools.json' % ref)
            elif k == 'test' and not (fnmatch.fnmatch(ref, reg['tests_glob']) and os.path.isfile(os.path.join(root, ref))):
                e('test "%s" does not exist under %s' % (ref, reg['tests_glob']))
            elif k == 'repo_tool' and not os.path.isfile(os.path.join(root, ref)):
                e('repo_tool "%s" does not exist' % ref)
            elif k == 'to_build':
                gaps.append('%s %s: %s' % (cat, sid, ref))
            elif k == 'live_code':
                unchecked.append('%s %s: %s' % (cat, sid, ref))
            # output
            out = st.get('output') or {}
            if not out.get('fields') or out.get('go_no_go') is not True or out.get('evidence') not in EVIDENCE:
                e('no output check: fields, go_no_go true and an evidence kind (%s) are required' % ', '.join(EVIDENCE))
            if st.get('action') == 'plan':  # R3: the reuse search comes first, and its result is part of the output
                if REUSE_IN not in (st.get('inputs') or []):
                    e('a plan step needs the R3 reuse search as an input')
                if REUSE_OUT not in (out.get('fields') or []):
                    e('a plan step needs "%s" as an output field' % REUSE_OUT)
            # time
            tm = st.get('time') or {}
            stat = st.get('status')
            for p in PRIOS:
                v = tm.get(p)
                lim = allow.get(stat, {}).get(p)
                if not (isinstance(v, int) and v > 0):
                    e('no time allowed for %s' % p)
                elif isinstance(lim, int):
                    if v > lim:
                        e('time %s=%d exceeds %s allowance %d' % (p, v, stat, lim))
                    per_status.setdefault((stat, p), 0)
                    per_status[(stat, p)] += v
            # failure rules
            if (st.get('on_no_go') or {}).get('action') not in NO_GO or not (st.get('on_no_go') or {}).get('detail'):
                e('on_no_go needs an action (%s) and a detail' % ', '.join(NO_GO))
            if (st.get('on_time_exceeded') or {}).get('action') != 'escalate':
                e('on_time_exceeded must be escalate (0184 §7)')
            dead_end(st, ids, e)
            ids.append(sid)
        for stat in allow:  # a playbook with no step in a status stalls its tickets there
            if not any(x.get('status') == stat for x in play.get('steps', [])):
                errs.append('%s: no step in %s, so a ticket would stall there (every status has its task)' % (cat, stat))
        for (stat, p), tot in sorted(per_status.items()):
            if tot > allow[stat][p]:
                errs.append('%s: steps in %s total %d for %s, over its allowance %d' % (cat, stat, tot, p, allow[stat][p]))
    errs += action_dead_ends(root)
    return [next_step.add(e, 'playbook_check') for e in errs], gaps, unchecked   # no dead ends


def main(argv):
    path = argv[1] if len(argv) > 1 else os.path.join(ROOT, 'releases', 'support-queue-playbooks.json')
    errs, gaps, unchecked = check(load(path))
    import rules_registry   # the rules registry (#2276): refusals and gaps print beside the playbooks'
    for e in rules_registry.registry_errors():
        errs.append(next_step.add('rules.json: ' + e, 'rules_check'))
    reg = rules_registry.load()
    gaps += ['rule %s: %s' % (r['id'], r['source']['quote'][:80]) for r in sorted((r for r in reg['rules'] if r['enforcement'] == 'memory'), key=lambda r: r['harm_rank'])]
    for g in gaps:
        print('GAP (tool to build): ' + g)
    for u in unchecked:
        print('not checked here (live code): ' + u)
    for x in errs:
        print('REFUSED: ' + x)
    print('Go' if not errs else 'No-go: %d refusals' % len(errs), '; %d tools to build' % len(gaps))
    return 0 if not errs else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
