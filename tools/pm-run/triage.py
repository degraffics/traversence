#!/usr/bin/env python3
"""The deciding PM's triage, Part 1 of the one-week trial (#2035; Jason's rulings of 2026-12-16, queue move 13497).

One PM run (.github/workflows/pm-run.yml) reads the open Work queue once (live-read's queue-review export), splits it into batches of
like tickets (by lane, then area), and the Project Manager gives each ticket ONE verdict: Do (grouped and prioritised, its scope and
Done when checked, the team it needs), Merge into #N, Close (with its reason), Done (a cited live release) or Tier 5 (the question for a
Decision Brief). The executive over each lane spot-checks a sample of the closing verdicts (Merge, Close, Done) in its own call: a
judging role, independent of the PM (ruling 1). What the executive disagrees with stays open as Do. The verdicts then go to the site as
ONE reviewed apply (QueueReview::apply: a copy of the tables first, merged, retired as History, kept, each verdict recorded on its
ticket), with ONE Undo: queue.py undo-review 2035 <key>.

    triage.py batches <queue.json> --out DIR [--size 30] [--max 0] [--done DIR]   # prints matrix=[…] and n=<batches>
    triage.py brief <batch.json> <verdicts.json>                                  # the PM's brief for one batch
    triage.py check <batch.json> <verdicts.json>                                  # exit 1 with the problems
    triage.py sample <batches DIR> <verdicts DIR> --out sample.json [--per-lane 4]
    triage.py review-brief <sample.json> <review.json>                            # the executives' brief
    triage.py check-review <sample.json> <review.json>
    triage.py plan <batches DIR> <verdicts DIR> --review review.json --key K --move N --out apply.json --summary summary.json
    triage.py cost <execution_file>…                                              # the calls' cost in dollars
  Release 2 (Part 2, delivery):
    triage.py capacity <health.json>                                              # ok=1|0, why=… (health.php's claude_capacity)
    triage.py do-groups <queue.json> --done DIR --out DIR [--max 1] [--tickets 12,34]   # matrix=[…], n=<groups>: the Do tickets to deliver
    triage.py deliver-brief <group.json> --key <run id>                           # the builder's brief for one group
    triage.py result <execution_file>                                             # status=done|question|refused|failed, line=…
    triage.py ticket-result <status> <line> <id>                                  # #2061 r2c: status=… why=… (and rest=… for a partial) for one ticket
    triage.py queue-ok <queue.json>                                               # #2061 r2a: exit 0 when the direct read (queue-read.php) is a usable export

Pure files in, files out: no network, no queue move. The workflow does the moves (queue.py).
"""
import argparse, datetime, glob, json, os, random, re, sys
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import ticket as ticket_rule   # #2067 r6e: the one stage order (STAGE_OF, stage_blocker)

TICKET = 2035
NOTE = 'PM triage (#2035): '
VERDICTS = ('do', 'merge', 'close', 'done', 'tier5')
CLOSING = ('merge', 'close', 'done')
TEAM = ('builder', 'design', 'tier4', 'verifier')
# The executive over each lane (decisions/0180's roster, rows 8-14: L3 -> COO, CFO, CTO and CIO, CMO); the IT Manager's lane is the
# Release & QA lead's now (TeamRoster::RETIRED_LANES)
EXEC = {'project-manager': 'COO', 'customer-service-manager': 'COO', 'accounting-manager': 'CFO', 'it-manager': 'CTO',
        'release-qa-lead': 'CTO', 'editorial-director': 'CMO', 'marketing-director': 'CMO', 'sales-director': 'CMO'}
KEEP_FIELDS = ('id', 'title', 'what', 'why', 'section', 'ticket', 'stage', 'stage_key', 'status', 'sub', 'next', 'lane', 'area', 'role', 'owner',
               'session', 'release', 'priority', 'level', 'tier', 'due', 'checklist', 'goal', 'done_when', 'in_scope', 'out_scope',
               'hold', 'blocks', 'parent', 'source', 'created_by', 'created_at', 'asked_by', 'history', 'history_total', 'retake', 'retake_by',
               'replan', 'watch', 'escalated', 'expedited', 'retriage')


def lane_of(t):
    return (t.get('lane') or '').strip() or 'project-manager'


def exec_of(lane):
    return EXEC.get(lane, 'COO')


def trimmed(t):
    out = {k: t.get(k) for k in KEEP_FIELDS if t.get(k) not in (None, '', [])}
    for k in ('what', 'why', 'done_when', 'in_scope', 'out_scope'):
        if isinstance(out.get(k), str) and len(out[k]) > 2500:
            out[k] = out[k][:2500] + ' …'
    if isinstance(out.get('history'), list):
        out['history'] = [h[:3] for h in out['history'][-10:]]
    return out


def triaged_ids(done_dir):
    """Tickets a run already gave a verdict (the committed verdicts under research/ai-results/2035-triage/run-*/)."""
    ids = set()
    for p in glob.glob(os.path.join(done_dir or '', 'run-*', 'verdicts.json')):
        try:
            for v in json.load(open(p)).get('tickets', []):
                ids.add(int(v['id']))
        except Exception:
            pass
    return ids


VERDICT_LINE = 'PM triage (#%d): ' % TICKET   # a verdict's record on its ticket (plan()'s NOTE; DecidingPm::note logs it as its History line)
STALE_HOURS = 24


def _when(s):
    """A History line's time ('YYYY-MM-DD HH:MM:SS', UTC, as control_log stores it), or None."""
    import datetime
    m = re.match(r'(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2})?)', str(s or ''))
    if not m:
        return None
    try:
        return datetime.datetime.fromisoformat(m.group(1) + 'T' + (m.group(2) + ':00')[:8])
    except ValueError:
        return None


def stale(t, now, hours=STALE_HOURS):
    """#2035 (Jason, 2026-12-17, move 16154: "no ticket sits unattended"): '' when a triaged ticket is not stale, else why it is.
    Stale: its newest verdict is older than `hours` and nothing has moved on it since (no History line after the verdict's own,
    beyond the apply's minutes). The two runs of 2026-12-16 (49838208633, 49841708566) were applied (moves 13809, 13817), but the
    site's apply keeps a ticket that is exempt (QueueReview::exempt: a release in flight, Critical, a Resolution waiting, the draft
    loop), so 56 of their close and merge verdicts left the tickets open with only a note, and --done then skipped them for good.
    A stale ticket is triaged again from what is true now. The verdict's line gone from the newest 15: stale only if all are old."""
    import datetime
    span = datetime.timedelta(hours=hours)
    lines = [(_when(h[0]), str(h[-1])) for h in (t.get('history') or []) if isinstance(h, (list, tuple)) and h]
    v = max((x for x, w in lines if x and VERDICT_LINE in w), default=None)
    if v is None:
        last = max((x for x, _ in lines if x), default=None)
        if last is not None and now - last <= span:
            return ''
        return 'its verdict is older than %dh and nothing has moved on it since%s' % (hours, (' ' + last.strftime('%Y-%m-%d')) if last else '')
    if now - v <= span:
        return ''
    if any(x and x > v + datetime.timedelta(minutes=15) and VERDICT_LINE not in w for x, w in lines):
        return ''
    return 'its verdict of %s UTC was not carried out and nothing has moved on it since' % v.strftime('%Y-%m-%d %H:%M')


def overdue_retriage_ids(q):
    """#2067 r4c (the CEO's pace, 14:43 UTC): {id: why} of the tickets the site's overdue check sent back to triage: an Overdue record
    whose act is "it is triaged again first" after the ticket's newest verdict line. Decided again from what is true now: do, merge, close
    or re-time (a dated event it rightly waits on, as a watched condition)."""
    out = {}
    for t in q.get('tickets', []):
        i = int(t.get('id') or 0)
        if i <= 0 or i == TICKET:
            continue
        hs = [str(h[-1] if isinstance(h, (list, tuple)) else h) for h in (t.get('history') or [])]
        o = max((j for j, h in enumerate(hs) if OVERDUE in h and OVERDUE_RETRIAGE in h), default=-1)
        v = max((j for j, h in enumerate(hs) if VERDICT_LINE in h), default=-1)
        # the History is oldest first (QueueRead::ticket reverses control_log's newest 15): a larger index is newer
        if o >= 0 and o > v:
            out[i] = 'past its expected time with no move (#2067 r4c): decide again from what is true now: do, merge, close, or re-time it'
    return out


def stale_ids(q, triaged, now, hours=STALE_HOURS):
    """{id: why} of the triaged open tickets that are stale (stale()). triaged: the ids, or {id: latest verdict}. A ticket still open
    whose latest verdict closes it (merge, close, done) and is older than `hours` is stale whatever moved since: the apply kept it
    (pm-run 50053521885's read: 39 close and 17 merge verdicts on open tickets, most with site lines after them)."""
    import datetime
    out = {}
    verdict = triaged if isinstance(triaged, dict) else {}
    for t in q.get('tickets', []):
        i = int(t.get('id') or 0)
        if i > 0 and i in triaged and i != TICKET:
            w = stale(t, now, hours)
            if not w and verdict.get(i) in CLOSING:
                v = max((x for x, s in ((_when(h[0]), str(h[-1])) for h in (t.get('history') or []) if isinstance(h, (list, tuple)) and h)
                         if x and VERDICT_LINE in s), default=None)
                if v is None or now - v > datetime.timedelta(hours=hours):
                    w = 'its %s verdict was not carried out: the ticket is still open' % verdict[i]
            if w:
                out[i] = w
    return out


FOUNDER_ANSWERED = 'The Founder answered its Decision Brief, task #'   # GaugeTasks::FOUNDER_ANSWERED / DecidingPm::FOUNDER_ANSWERED (#2067 r2k)


def answered_ids(q, latest):
    """#2067 r2k (Jason, 2026-12-17, #201 move 16304: "I address the brief and the ticket moves on"): {id: why} of the open tickets whose
    latest verdict is tier5 and whose Decision Brief the Founder has since answered (the site's record on the held ticket, from the Decide
    button or a session relaying his words: one GaugeTasks::answer). Each is triaged again with his answer, on that event (the site's
    DecidingPm::work() counts it as triage work), never left waiting on a ruling already given."""
    out = {}
    for t in q.get('tickets', []):
        i = int(t.get('id') or 0)
        if i <= 0 or i == TICKET or latest.get(i) != 'tier5':
            continue
        hs = [str(h[-1] if isinstance(h, (list, tuple)) else h) for h in (t.get('history') or []) if h]
        v = max((k for k, h in enumerate(hs) if VERDICT_LINE in h), default=-1)
        a = max((k for k, h in enumerate(hs) if FOUNDER_ANSWERED in h), default=-1)
        if a > v:
            out[i] = 'the Founder answered its Decision Brief since its Tier 5 verdict: ' + short(hs[a].split(FOUNDER_ANSWERED, 1)[-1], 500)
    return out


def latest_verdicts(done_dir):
    """{id: its latest verdict} over the committed runs (oldest run first)."""
    out = {}
    for p in sorted(glob.glob(os.path.join(done_dir or '', 'run-*', 'verdicts.json'))):
        try:
            for v in json.load(open(p)).get('tickets', []):
                out[int(v['id'])] = v.get('verdict')
        except (ValueError, KeyError, TypeError):
            pass
    return out


def make_batches(q, size, most, skip):
    open_ = [t for t in q.get('tickets', []) if int(t.get('id') or 0) > 0 and int(t['id']) not in skip and int(t['id']) != TICKET]
    # like tickets together: by lane, then area, then title; the oldest first inside
    open_.sort(key=lambda t: (lane_of(t), (t.get('area') or ''), (t.get('title') or '').lower(), int(t['id'])))
    lanes = {}
    for t in open_:
        lanes.setdefault(lane_of(t), []).append(trimmed(t))
    chunks = []
    for lane in sorted(lanes):
        xs = lanes[lane]
        chunks += [xs[k:k + size] for k in range(0, len(xs), size)]
    # small lanes' tickets share a batch (one PM call is the cost unit), never past the size
    out = []
    for c in chunks:
        if out and len(c) < size // 2 and len(out[-1]) + len(c) <= size and len(out[-1]) < size // 2 + len(c):
            out[-1] = out[-1] + c
        else:
            out.append(c)
    return out[:most] if most else out


def brief(batch_path, verdicts_path):
    b = json.load(open(batch_path))
    ids = [t['id'] for t in b['tickets']]
    return f"""You are Traversence's Project Manager (role 8), the deciding PM of ticket #{TICKET} (Jason's rulings of 2026-12-16, queue move 13497).
This run is Part 1 of the one-week trial: triage. You give each open ticket in {batch_path} exactly ONE verdict and write them to {verdicts_path}.
You change nothing else: no queue move, no file outside {verdicts_path}, no commit. The workflow applies your verdicts as one reviewed apply with one Undo.

The tickets ({len(ids)}, lane {b.get('lane', '')}): {', '.join('#' + str(i) for i in ids)}. Each carries its words, stage, lane, History (newest 10) and fields.
The whole open queue's titles are in {b.get('index', 'batches/index.json')} (id, title, lane, stage), for finding what a ticket duplicates.

How you decide (cite what is set, invent nothing; CLAUDE.md R3, R20):
- First the ADR manager's check: `git grep -n` this repository's decisions/, faq.md and handoffs/ for what the ticket names; the live code is
  in traverse-3way-sync/ (sync-app = app/, sync-storage = website/). A verdict's "why" cites its source (file and section, a release, a ticket).
- do: real, still wanted, not done on live. Check its scope (what it changes; "ok" or "missing: …") and its Done when ("ok" or "missing: …":
  a Done when must be checkable on live). Name its group (a short label shared by like tickets in this batch), a priority (P1 live harm or
  money, P2 a Launch Checklist item or revenue goal, P3 the rest; R5), and the team it needs: always "builder" and "verifier"; "design" only
  if a visitor sees the change; "tier4" only if it touches money, privacy or access (then "tier4_exec": CFO for money, else the executive over
  its lane: COO, CTO or CMO).
- merge: the same work as another open ticket ("into": that ticket's number, which must be open and not itself merged or closed). Prefer the
  ticket that is further along as the one kept.
- close: not needed any more: a duplicate of closed work, superseded by a later decision or ruling (cite it), a guard-rail or Unstick ticket
  whose cause is gone or recorded on its own ticket (Jason, 2026-12-16: a guard's trip is a state on its ticket, never a new ticket), or
  asking for something a decision rules out. Say why in one line with the source.
- done: already true on live: cite the release ("release #N") that made it so, in "evidence".
- tier5: only a Founder ruling (decisions/0180 §1: a new policy, money beyond the set limits, the brand, a high-risk territory's rule):
  "question" is the decision Jason must make, one line. Nothing below Tier 5 goes to him.
A ticket a person or a release in flight has (owner a person, a session working it, stage implementation or confirmation) is "do" unless
it is plainly a duplicate. When unsure between do and close, choose do.
A ticket with "retriage" had a verdict over 24 h ago (its "PM triage (#2035): …" line in its History) that was not carried out, and nothing
has moved on it since: decide again from what is true now, not by repeating the old verdict. The site's apply keeps a ticket open that has a
release in flight (Implementation or Confirmation), is Critical, or is a Resolution waiting for Jason, so a close or merge on such a ticket is
not carried out: give it "do" (finish or verify it) or "tier5", never close or merge it.
A ticket whose "retriage" starts "the Founder answered its Decision Brief" had a Tier 5 verdict and the Founder has ruled (#2067 r2k): his
answer is the ruling, quoted there. Decide again carrying it out (do, with the scope his answer sets, or close if he said not to), never
"tier5" on the same question again.
A ticket whose "retriage" says it is past its expected time with no move (#2067 r4c) is decided again the same way: do (it is still
wanted as it stands), merge, close (its reason), or re-time: do, with "why" naming the dated event it rightly waits on ("waits on <event>,
<YYYY-MM-DD>"). Its verdict is its new move: its next expected time starts from it.

Write {verdicts_path} as JSON, exactly:
{{"batch": "{os.path.basename(batch_path)}", "tickets": [
  {{"id": 123, "verdict": "do", "why": "…", "group": "…", "priority": "P2", "scope": "ok", "done_when": "missing: …", "team": ["builder", "verifier"]}},
  {{"id": 124, "verdict": "merge", "into": 123, "why": "…"}},
  {{"id": 125, "verdict": "close", "why": "…"}},
  {{"id": 126, "verdict": "done", "evidence": "release #601", "why": "…"}},
  {{"id": 127, "verdict": "tier5", "question": "…", "why": "…"}}
]}}
Every ticket listed above exactly once; "why" at most 300 characters. Then check it: `python3 tools/pm-run/triage.py check {batch_path} {verdicts_path}`
and fix what it reports. End your answer with one line: RESULT: done · <n> do, <n> merge, <n> close, <n> done, <n> tier5.
"""


def problems(batch, v, open_ids=None):
    bad = []
    want = [int(t['id']) for t in batch['tickets']]
    got = {}
    for x in (v.get('tickets') if isinstance(v, dict) else None) or []:
        try:
            i = int(x.get('id'))
        except Exception:
            bad.append('a verdict without its ticket'); continue
        if i in got:
            bad.append('#%d has two verdicts' % i)
        got[i] = x
        verdict = x.get('verdict')
        if verdict not in VERDICTS:
            bad.append('#%d: verdict must be one of %s' % (i, ', '.join(VERDICTS))); continue
        if not str(x.get('why') or '').strip():
            bad.append('#%d: no why' % i)
        if verdict == 'merge':
            into = int(x.get('into') or 0)
            if into <= 0 or into == i:
                bad.append('#%d: merge names the ticket it goes into ("into")' % i)
            elif open_ids is not None and into not in open_ids:
                bad.append('#%d: merge into #%d, which is not an open ticket' % (i, into))
        if verdict == 'done' and not re.search(r'release #\d+', str(x.get('evidence') or ''), re.I):
            bad.append('#%d: done cites its release ("release #N") in evidence' % i)
        elif verdict == 'done' and UNPROVEN.search(str(x.get('evidence') or '') + ' ' + str(x.get('why') or '')):
            bad.append('#%d: done says "%s": an unproven claim is no claim (#2061 r2c)' % (i, UNPROVEN.search(str(x.get('evidence') or '') + ' ' + str(x.get('why') or '')).group(0)))
        if verdict == 'tier5' and not str(x.get('question') or '').strip():
            bad.append('#%d: tier5 says the question' % i)
        if verdict == 'do':
            team = x.get('team') or []
            if not isinstance(team, list) or 'builder' not in team or 'verifier' not in team or any(m not in TEAM for m in team):
                bad.append('#%d: do names its team: builder and verifier, plus design and tier4 only where they apply' % i)
    for i in want:
        if i not in got:
            bad.append('#%d has no verdict' % i)
    for i in got:
        if i not in want:
            bad.append('#%d is not in this batch' % i)
    # a merge chain: into a ticket this batch closes or merges
    for i, x in got.items():
        if x.get('verdict') == 'merge':
            t = got.get(int(x.get('into') or 0))
            if t and t.get('verdict') in CLOSING:
                bad.append('#%d: merges into #%s, which this batch also closes or merges' % (i, x.get('into')))
    return bad


def load_dir(d, pat):
    out = {}
    for p in sorted(glob.glob(os.path.join(d, pat))):
        out[os.path.basename(p)] = json.load(open(p))
    return out


def all_verdicts(bdir, vdir):
    """{id: (verdict, ticket)} over the batches whose verdicts passed their check; a batch without them is left for the next run."""
    res = {}
    for name, b in load_dir(bdir, 'b*.json').items():
        vp = os.path.join(vdir, name)
        if not os.path.exists(vp):
            continue
        v = json.load(open(vp))
        if problems(b, v):
            continue
        tix = {int(t['id']): t for t in b['tickets']}
        for x in v['tickets']:
            res[int(x['id'])] = (x, tix[int(x['id'])])
    return res


def sample(bdir, vdir, per_lane, seed=TICKET):
    rnd = random.Random(seed)
    by = {}
    for i, (x, t) in all_verdicts(bdir, vdir).items():
        if x['verdict'] in CLOSING:
            by.setdefault(lane_of(t), []).append({'id': i, 'lane': lane_of(t), 'executive': exec_of(lane_of(t)), 'verdict': x['verdict'],
                                                  'into': x.get('into'), 'evidence': x.get('evidence'), 'why': x.get('why'),
                                                  'title': t.get('title'), 'what': (t.get('what') or '')[:1500], 'stage': t.get('stage') or t.get('stage_key')})
    out = []
    for lane in sorted(by):
        xs = sorted(by[lane], key=lambda s: s['id'])
        out += rnd.sample(xs, min(per_lane, len(xs)))
    return {'items': out}


def review_brief(sample_path, review_path):
    s = json.load(open(sample_path))
    lines = '\n'.join('- #%d (%s, its lane %s): the PM says %s%s: %s' % (x['id'], x['executive'], x['lane'], x['verdict'],
                      (' into #%s' % x['into']) if x.get('into') else '', x.get('why') or '') for x in s['items'])
    return f"""You are the executive suite's spot-check of the deciding PM's triage (ticket #{TICKET}; Jason's rulings of 2026-12-16, move 13497:
"Close with reason and Undo spot-checked by each lane's executive"). You are a judging role, independent of the PM: for each item below, act as
the executive named (COO, CFO, CTO or CMO, decisions/0180's roster) and judge whether the PM's closing verdict is right. The tickets' words are
in {sample_path}; the decisions are in decisions/ and the live code in traverse-3way-sync/ (`git grep -n` to check what a verdict cites).

{lines}

Agree when the verdict is right and its reason holds; disagree when the ticket is still wanted, the merge target is different work, or the cited
release doesn't make it true on live. A disagreement keeps the ticket open (Do). Change nothing else. Write {review_path} as JSON, exactly:
{{"reviews": [{{"id": 123, "executive": "COO", "agree": true, "why": "…"}}]}}
one entry per item, "why" at most 300 characters. Then run `python3 tools/pm-run/triage.py check-review {sample_path} {review_path}` and fix what it
reports. End your answer with one line: RESULT: done · <n> agreed, <n> disagreed.
"""


def review_problems(s, r):
    bad = []
    want = {int(x['id']) for x in s.get('items', [])}
    got = {}
    for x in (r.get('reviews') if isinstance(r, dict) else None) or []:
        try:
            got[int(x['id'])] = x
        except Exception:
            bad.append('a review without its ticket'); continue
        if not isinstance(x.get('agree'), bool):
            bad.append('#%s: agree is true or false' % x.get('id'))
        if not str(x.get('why') or '').strip():
            bad.append('#%s: no why' % x.get('id'))
    for i in want - set(got):
        bad.append('#%d has no review' % i)
    for i in set(got) - want:
        bad.append('#%d was not in the sample' % i)
    return bad


def short(s, n=300):
    s = re.sub(r'\s+', ' ', str(s or '')).strip()
    return s if len(s) <= n else s[:n - 1] + '…'


def jasons(t):
    """Why a ticket is Jason's own request ('' when not): he asked for it or made it, it is expedited on his direction, or its why
    quotes him."""
    if JASON.search(str(t.get('asked_by') or '')):
        return 'asked by Jason'
    if JASON.search(str(t.get('created_by') or '')):
        return 'made by Jason'
    if str(t.get('expedited') or '').strip() and JASON.search(str(t.get('expedited'))):
        return 'expedited on his direction'
    if re.search(r'\bJason\b[^.]{0,40}(said|asked|wrote|ruled|direction|:)|\bJason,? 20\d\d-', str(t.get('why') or '')):
        return 'his words in its why'
    return ''


def plan(bdir, vdir, review, key, move, open_ids=None):
    vs = all_verdicts(bdir, vdir)
    rv = {int(x['id']): x for x in (review or {}).get('reviews', [])}
    undo = ' · Undo: queue.py undo-review %d %s' % (TICKET, key)
    groups, retire, done, keep, notes = {}, [], [], [], []
    final = {}
    for i, (x, t) in sorted(vs.items()):
        v = x['verdict']
        r = rv.get(i)
        if v in CLOSING and r is not None and r.get('agree') is False:
            final[i] = 'do'
            notes.append({'id': i, 'note': NOTE + 'Do: kept open. The PM proposed %s%s (%s); the %s disagreed on the spot-check: %s%s' % (
                v, (' into #%s' % x.get('into')) if v == 'merge' else '', short(x.get('why'), 200), r.get('executive') or exec_of(lane_of(t)), short(r.get('why'), 200), undo)})
            continue
        # #2035 (the senior CEO's guard, 2026-12-17): none of Jason's own requests is closed by a triage unless it is Done or merged
        # into a live ticket: a close on one stays open as Do, with the reason
        if v == 'close' and jasons(t):
            final[i] = 'do'
            notes.append({'id': i, 'note': NOTE + 'Do: kept open. The PM proposed close (%s), but it is Jason\'s own request (%s): only Done '
                          'or a merge into a live ticket closes it%s' % (short(x.get('why'), 200), jasons(t), undo)})
            continue
        final[i] = v
    # a merge whose target isn't kept open by this plan (closed here, or not an open ticket) stays open as Do
    for i, (x, t) in sorted(vs.items()):
        if final.get(i) != 'merge':
            continue
        into = int(x['into'])
        if final.get(into) in CLOSING or (into not in vs and open_ids is not None and into not in open_ids):
            final[i] = 'do'
            notes.append({'id': i, 'note': NOTE + 'Do: kept open. The PM proposed a merge into #%d, which this run closes or is not open: %s%s' % (into, short(x.get('why'), 200), undo)})
    noted = {n['id'] for n in notes}
    for i, (x, t) in sorted(vs.items()):
        v = final[i]
        r = rv.get(i)
        chk = (' · spot-checked by the %s: agreed (%s)' % (r.get('executive'), short(r.get('why'), 120))) if r and r.get('agree') else ''
        if v == 'merge':
            groups.setdefault(int(x['into']), []).append(i)
            if i not in noted:
                notes.append({'id': i, 'note': NOTE + 'Merge into #%s: %s%s%s' % (x['into'], short(x.get('why')), chk, undo)})
        elif v == 'close':
            retire.append({'id': i, 'why': NOTE + 'Close: ' + short(x.get('why'), 200)})
            notes.append({'id': i, 'note': NOTE + 'Close: %s%s%s' % (short(x.get('why')), chk, undo)})
        elif v == 'done':
            done.append({'id': i, 'evidence': short(x.get('evidence'), 120)})
            notes.append({'id': i, 'note': NOTE + 'Done: %s: %s%s%s' % (short(x.get('evidence'), 120), short(x.get('why')), chk, undo)})
        elif v == 'tier5':
            keep.append(i)
            notes.append({'id': i, 'note': NOTE + 'Tier 5: %s (%s). The CEO takes it to Jason as a Decision Brief.%s' % (short(x.get('question'), 300), short(x.get('why'), 200), undo)})
        elif i not in noted:   # do
            keep.append(i)
            team = ['the builder', 'the verifier'] + (['the Design reviewer'] if 'design' in (x.get('team') or []) else []) + (
                ['the %s (Tier 4)' % (x.get('tier4_exec') or exec_of(lane_of(t)))] if 'tier4' in (x.get('team') or []) else [])
            notes.append({'id': i, 'note': NOTE + 'Do: %s · group: %s · %s · scope: %s · Done when: %s · team: %s%s' % (
                short(x.get('why')), short(x.get('group') or 'none', 80), x.get('priority') or 'P3', short(x.get('scope') or 'not said', 200),
                short(x.get('done_when') or 'not said', 200), ', '.join(team), undo)})
        else:
            keep.append(i)
    anchors = set(groups)
    keep = [i for i in keep if i not in anchors]
    p = {'key': key, 'ticket': TICKET, 'review_move': int(move),
         'groups': [{'anchor': a, 'replaces': sorted(groups[a])} for a in sorted(groups)],
         'done': done, 'retire': retire, 'keep': sorted(keep), 'notes': sorted(notes, key=lambda n: n['id'])}
    counts = {k: sum(1 for v in final.values() if v == k) for k in VERDICTS}
    sampled = [i for i in rv if i in vs]
    summary = {'key': key, 'tickets': len(vs), 'counts': counts,
               'spot_check': {'sampled': len(sampled), 'agreed': sum(1 for i in sampled if rv[i].get('agree') is True)},
               'tier5': [{'id': i, 'question': vs[i][0].get('question')} for i in sorted(vs) if final[i] == 'tier5'],
               # the senior CEO's guard: every Critical ticket a triage closes or merges is listed with its reason (in the run's result
               # on #2035, the digest's source), each reopened by the apply's one Undo
               'critical_closed': [{'id': i, 'verdict': final[i], 'into': vs[i][0].get('into'), 'why': short(vs[i][0].get('why') or vs[i][0].get('evidence'), 200)}
                                   for i in sorted(vs) if final[i] in CLOSING and str(vs[i][1].get('level') or '') == 'critical'],
               'by_lane': {}}
    for i, (x, t) in vs.items():
        summary['by_lane'].setdefault(lane_of(t), {k: 0 for k in VERDICTS})[final[i]] += 1
    return p, summary


def plan_problems(p):
    """The site's own check (QueueReview::planProblems), here first so a refused plan never reaches main."""
    bad, seen = [], {}
    def see(i, where):
        i = int(i)
        if i in seen:
            bad.append('#%d named twice (%s, %s)' % (i, seen[i], where))
        seen[i] = where
    if not re.fullmatch(r'[a-z0-9-]{3,40}', p.get('key', '')):
        bad.append('no key')
    for g in p['groups']:
        see(g['anchor'], 'anchor')
        for o in g['replaces']:
            if o != g['anchor']:
                see(o, 'group')
    for d in p['done']:
        see(d['id'], 'done')
    for d in p['retire']:
        see(d['id'], 'retire')
    for k in p['keep']:
        see(k, 'keep')
    ids = [n['id'] for n in p['notes']]
    if len(ids) != len(set(ids)):
        bad.append('a ticket noted twice')
    return bad


def cost(paths):
    tot = 0.0
    for p in paths:
        try:
            d = json.load(open(p))
            msgs = d if isinstance(d, list) else [d]
            res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), {})
            c = res.get('total_cost_usd')
            if isinstance(c, (int, float)):
                tot += c
        except Exception:
            pass
    return round(tot, 2)


# ---- Release 2 (Part 2): delivery -------------------------------------------------------------------------------------------------
DELIVER = 'PM delivery (#2035): '      # DecidingPm::DELIVER: the run's plan on a ticket (the site lets its event calls start)
WAIT = 'PM run waits for capacity (#2035): '   # DecidingPm::WAIT: a state on #2035, resumed by the site (DecidingPm::resume)
PRIO = {'P1': 1, 'P2': 2, 'P3': 3}
GROUP_MAX = 3   # tickets in one release: one coherent release (playbook §2), small enough for one builder call


def capacity(health):
    """Pure: (ok, why) from health.php's JSON. No claude_capacity (an older site) or an unknown answer is not ok: the run never
    spends past a check it couldn't read (#2032: never bypass it)."""
    c = (health or {}).get('claude_capacity')
    if not isinstance(c, dict):
        return False, 'the site gave no claude_capacity (health.php), so the run cannot check capacity'
    if c.get('ok') is True and not c.get('session'):
        return True, ''
    return False, str(c.get('session') or 'capacity unknown')


PLAN = 'PM plan (#2035): '       # DecidingPm::PLAN: a plan step's record on its ticket (route first; "planned" when the session call ended)
PLAN_MAX = 8   # Do tickets one plan call takes: one group's words and decisions read once
STEPS = {'triage': ('triage',), 'deliver': ('build', 'plan')}   # the run steps a mode starts with (the reviews and verify are the site's)


# #2067 r5b, the two-pool rule (decisions/0183 note 8: "the API balance and the plan's usage are separate pools: one running short
# delays only the calls that draw on it"; the gap recorded on #2067 move 17244). 2026-12-17 14:49-17:00 UTC the plan (subscription)
# pool was out and the site didn't know (capacityWhy said free): every step was routed to a plan call and failed with an empty
# modelUsage (pm-runs 50082144872, 50083129794). The run's own call is the signal: a call that ended in error having used no model
# marks the plan pool out (releases/plan-pool.json, until its reset or an hour; a call that used a model clears it). While it is out,
# a step the Batch lane can run (thinking only) goes there (tools/batch, the API credit), and only a step that needs a builder's
# tools waits.
BATCHABLE = ('triage', 'plan', 'scope', 'analysis')   # thinking-only steps: their words travel in the prompt (batch_jobs, DecidingPm::plans)
PLAN_DRAWN = ('agent', 'session')                    # routes that draw on the plan pool; code, api and batch don't
PLAN_STATE = 'releases/plan-pool.json'
PLAN_OUT_MINUTES = 60   # ASSUMPTION: with no reset time in the call's rate-limit status, the pool is taken as out for an hour (a call that
                        # uses a model clears it sooner); measured on the next plan-out from its resetsAt when the call carries one
# sm-agent-job-split release 2 (the CTO's note): plan-out reads an agent's execution file in the pusher job, so what it writes to main is
# bounded whatever that file says: `until` at most PLAN_OUT_MAX_HOURS ahead, the why, run and step cut short, no other key.
PLAN_OUT_MAX_HOURS = 8


def plan_out_of(data):
    """Pure: (out, why, resets ISO or '') from a claude-code-action execution file: out when its result is an error and it used no
    model (empty modelUsage: the 14:49 pattern), or its rate-limit status was rejected, or its words say a usage limit stopped it.
    A result that used a model is (False, 'used', ''): the plan pool answered."""
    msgs = data if isinstance(data, list) else [data]
    res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), None)
    resets = ''
    rejected = False
    for m in msgs:
        info = m.get('rate_limit_info') if isinstance(m, dict) and m.get('type') == 'rate_limit_event' else None
        if isinstance(info, dict) and str(info.get('status')) == 'rejected':
            rejected = True
            r = info.get('resetsAt', info.get('resets_at'))
            if isinstance(r, (int, float)) and not isinstance(r, bool) and 0 < r < 1e14:
                try:
                    resets = datetime.datetime.fromtimestamp(r / 1000 if r > 1e11 else r, datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
                except (OverflowError, OSError, ValueError):
                    resets = ''
    if res is None:
        return (True, 'its plan call was refused (rate limit rejected)', resets) if rejected else (False, 'no result', '')
    used = res.get('modelUsage') or res.get('model_usage') or {}
    words = str(res.get('result') or '')
    if rejected:
        return True, 'its plan call was refused (rate limit rejected)', resets
    if re.search(r"usage limit (?:reached|hit)|hit your (?:usage |weekly |session )?limit|(?:usage|rate) limit (?:reached|exceeded)", words, re.I):
        return True, 'its plan call said a usage limit stopped it', resets
    if res.get('is_error') and not used:
        return True, 'its plan call ended in error having used no model (empty modelUsage)', resets
    return (False, 'used', '') if used else (False, 'no model usage read', '')


def plan_pool(state, now=None):
    """Pure: (out, why) from releases/plan-pool.json's state, out while now is before its `until`."""
    if not isinstance(state, dict) or not state.get('out'):
        return False, ''
    now = now or datetime.datetime.now(datetime.timezone.utc)
    try:
        until = datetime.datetime.strptime(str(state.get('until')), '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc)
    except ValueError:
        return False, ''
    if now >= until:
        return False, ''
    return True, 'the plan pool is out since %s UTC (%s; run %s), until %s UTC or a call that uses a model' % (
        str(state.get('since', ''))[11:16], state.get('why', ''), state.get('run', ''), str(state.get('until'))[11:16])


def plan_state(path, now=None):
    """(out, why) from the state file on disk (missing or unreadable: the pool is taken as in)."""
    try:
        return plan_pool(json.load(open(path)), now)
    except Exception:
        return False, ''


def two_pools(r, why, step, plan):
    """Pure: the site's route for a step, with the two-pool rule laid over it. plan = (out, why) from plan_pool."""
    out, pwhy = plan or (False, '')
    if not out or r not in PLAN_DRAWN:
        return r, why
    if step in BATCHABLE:
        return 'batch', '%s; %s is thinking only, so it runs on the Batch lane (tools/batch, the API credit), a separate pool (decisions/0183 note 8)' % (pwhy, step)
    return 'wait', '%s; %s needs a builder\'s tools, so only it waits for the plan pool (decisions/0183 note 8)' % (pwhy, step)


def route(health, step, urgent=False, plan=None):
    """Pure (#2035 r3; Jason, move 13860: "a should use, because route"): (route, because) for a run step from health.php's
    claude_capacity.routes, which the site computes (DecidingPm::route: what the step needs, its urgency, what is free now).
    An older site, or no answer, is a wait with that reason: the run never spends past a check it couldn't read (#2032).
    #2067 r5b: plan = (out, why) from the plan pool's state; while it is out, two_pools() moves a batchable step to 'batch'."""
    r, why = _site_route(health, step, urgent)
    r, why = two_pools(r, why, step, plan)
    return batch_first(r, why, step, health)


def batch_first(r, why, step, health):
    """Pure (#2033 r3, Done when item h): while the site says batch_first (health.php claude_capacity: the promotional balance lasts,
    BatchFeeder::capacity), a thinking-only step on a plan-drawn route goes to the Batch lane first, sparing the plan pool; else as is."""
    c = (health or {}).get('claude_capacity')
    if r not in PLAN_DRAWN or step not in BATCHABLE or not isinstance(c, dict) or c.get('batch_first') is not True:
        return r, why
    return 'batch', '%s is thinking only and the site says batch first (%s), so it runs on the Batch lane (#2033 item h)' % (step, c.get('batch_first_why') or 'the promotional balance lasts')


def batch_first_of(path):
    """The site's batch-first line from a saved health.json ('' when it isn't on or can't be read): pm-run.yml's triage lane reads it."""
    try:
        c = json.load(open(path)).get('claude_capacity') or {}
    except Exception:
        return ''
    return str(c.get('batch_first_why') or 'batch first') if c.get('batch_first') is True else ''


def _site_route(health, step, urgent=False):
    c = (health or {}).get('claude_capacity')
    if not isinstance(c, dict):
        return 'wait', 'the site gave no claude_capacity (health.php: %s), so the run cannot check what is free' % ((health or {}).get('_http') or 'no answer')
    r = ((c.get('routes') or {}).get(step) or {}).get('urgent' if urgent else 'routine')
    # #2035 r3f: 'agent' is a run's own call (a GitHub run on the plan); 'session' is an escalation the site turns into one help request
    if not isinstance(r, dict) or r.get('route') not in ('code', 'api', 'batch', 'agent', 'session', 'wait'):
        ok, why = capacity(health)   # a site before release 3: an agent run when one may start, else wait
        return ('agent', 'an agent run may start now (the site names no routes yet)') if ok else ('wait', why)
    return r['route'], str(r.get('because') or '')


def routes(health, mode, plan=None):
    """The routes of the mode's first steps: ({step: (route, because)}, ok) where ok means at least one step can go now."""
    rs = {st: route(health, st, plan=plan) for st in STEPS.get(mode, ('triage',))}
    return rs, any(r != 'wait' for r, _ in rs.values())


def planned(t):
    """Whether a Do ticket's plan step ended (the session's "PM plan (#2035): planned", or the site's scope call done after a batch route)."""
    hs = [str(h[-1] if isinstance(h, list) else h) for h in (t.get('history') or [])]
    if any(PLAN + 'planned' in h for h in hs):
        return True
    b = max((i for i, h in enumerate(hs) if PLAN + 'route: batch' in h), default=-1)
    return b >= 0 and bool((t.get('done_when') or '').strip()) and any(re.match(r'Task call \S+: done\b', h) for h in hs[b + 1:])


def planning(t):
    """Whether its plan step is under way: routed to the site's scope call (the site starts it, restarts it or says why: DecidingPm::plans)
    and not planned yet. A session-route plan that ended without "planned" is taken again by the next run: never left between steps."""
    return not planned(t) and any(PLAN + 'route: batch' in str(h[-1] if isinstance(h, list) else h) for h in (t.get('history') or []))


def do_verdicts(done_dir):
    """The latest Do verdict per ticket from the committed runs (research/ai-results/2035-triage/run-*/verdicts.json, oldest run first)."""
    out = {}
    for p in sorted(glob.glob(os.path.join(done_dir or '', 'run-*', 'verdicts.json'))):
        try:
            for v in json.load(open(p)).get('tickets', []):
                out[int(v['id'])] = v
        except Exception:
            pass
    return {i: v for i, v in out.items() if v.get('verdict') == 'do'}


DELIVERY_END = re.compile(r'PM delivery run \d+: (done|question|refused|failed|already|partial|watch|review)\b')   # pm-run.yml's result record on each ticket
# #2061 r2c (the CEO's brief, item 2): verdicts need evidence. "Already done" or "fixed" counts only citing a commit, a file:line on the live
# mirror, a passing test or a live-read row; "likely" or any unproven word is no claim (DecidingPm::claimCounts, the same words on the site).
UNPROVEN = re.compile(r'\b(?:likely|probably|presumably|possibly|should (?:now )?(?:be|work|pass)|seems?|appears?|may (?:be|have|already)|might|I think|believed?|assum(?:e|ed|ing)|not (?:re)?(?:built|run|tested|verified|checked)|only (?:syntax-)?checked|unverified)\b', re.I)
ALREADY = re.compile(r'\balready (?:done|built|true|live|fixed|in place)\b|\bwas already\b', re.I)
# a question that is the machinery's, not a person's: send.py stopped on files another release holds (#199, run 49863476884)
SEND_HELD = re.compile(r'send\.py (?:blocks|blocked|refus)|unlanded zip|\b(?:held|claimed) by (?:another|a pending)|its files (?:are )?held|\bis (?:claimed|held) for #?\d+ by\b|blocked by a claim', re.I)
RETAKE_MAX = 3   # deliveries of one ticket that ended without a release before it stays with the PM's question
# #2067 r2i (decisions/0183 §5: repeated failure, two in a stage, trips a guard rail that pauses only the offender; the senior CEO's
# steer, 2026-12-17 11:41): a release its checks on staging withdrew twice in a row is never re-taken blindly a third time. The PM
# decides split, rescope or close in a plan step (REPLAN), routed by this run's plan groups; a rescope lets deliveries start again.
RETAKE_MAX_WITHDRAWN = 2
REPLAN = 'PM replan (#2067): '   # the PM's choice after two self-withdrawals: "PM replan (#2067): split|rescope|close — <why>"
REPLAN_CHOICE = re.compile(re.escape(REPLAN) + r'(split|rescope|close)\b', re.I)


def _line(h):
    return str(h[-1] if isinstance(h, list) else h)


# any self-withdrawal: its checks on staging failed, or (#2067 r2f) its Done when isn't met on staging (#677, #678)
WITHDRAWN = re.compile(r'Release withdrawn: its release (\S+) \(release #(\d+)\) was withdrawn: Withdrawn by itself: (?:its checks on staging failed)?(.*?)(?:\.? Back at Building|$)', re.S)
NOT_LANDED = re.compile(r'\bnot landed on main\b', re.I)
TOOLS_DONE = re.compile(r'\btools-only\b|\bbranch pm-task-', re.I)
LANDED_OR_ZIP = re.compile(r'\blanded on main with no site release \([0-9a-f]{7,40}|\.zip\b', re.I)
HELD_FILE = re.compile(r'\b(?:is|still|remains?) (?:still )?(?:under a (?:whole-file )?change claim|claimed|held)\b', re.I)
SITE_PATH = re.compile(r'\b(?:app|website|trvgo|tools|workers|\.github)/[\w./-]+\.[a-z]{2,4}\b')


def claim_watch(text, mine=(), docs=None, run_state=None):
    """#2061: the first file named in a held-files question that another holder still holds with its work active, said as
    "<path> held by <session> for #N: <why>", else '' (nothing held now, or its holder's work isn't active: taken again)."""
    docs = docs or os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
    sys.path.insert(0, os.path.join(docs, 'tools', 'page-audit'))
    try:
        import checkout
        d = checkout.norm(json.load(open(os.path.join(docs, 'releases', 'checkouts.json'))))
    except Exception:
        return ''
    for path in dict.fromkeys(SITE_PATH.findall(str(text or ''))):
        for c, _hit in checkout.clashes(d, '-', path, [], docs=docs):
            if c['session'] in mine:
                continue   # this ticket's earlier runs: freed at the re-take
            live, why = checkout.holder(c, docs, run_state)
            if live:
                tk = checkout.claim_ticket(c)
                return '%s held by %s%s: %s' % (path, c['session'], ' for #' + tk if tk else '', why)
    return ''


# ---- #2067 r2e-c: a ticket whose scope another holder claims waits on that claim's end; the next group goes (0183 §5: a guard pauses
# only the offender). pm-run 49979285494 took #905 while session …Bao6 held TaskCall::decide; send.py refused it and the whole PM stopped.
SCOPE_PATH = re.compile(r'(?<![\w/.-])(?:sync-app|sync-storage|sync-trvgo|app|website|trvgo|workers|tools|\.github)/[\w./-]+\.[a-z]{2,4}\b')
HELD_NOTE = 'PM hold (#2067): '                    # the run's one note on a held ticket, per holder (a record, never a WATCH: it ends by itself)


def site_path(p):
    """Pure: a mirror path as the site's ("sync-app/lib/X.php" -> "app/lib/X.php"; DecidingPm::sitePath)."""
    p = str(p or '').strip().lstrip('/')
    for a, b in (('sync-app/', 'app/'), ('sync-storage/', 'website/'), ('sync-trvgo/', 'trvgo/')):
        if p.startswith(a):
            return b + p[len(a):]
    return p


def scope_held(t, mine=(), docs=None, run_state=None):
    """#2067 r2e-c: the first file of the ticket's scope another ticket's holder claims for a change with its work active, said as
    "<file> held by <holder> for #N: <why active>", else ''. Its own claims (its ticket, its earlier runs: freed at the re-take) and a
    holder whose work isn't active (checkout.holder: its run ended, its release Live) hold nothing (the claim frees them)."""
    files = {site_path(p) for p in SCOPE_PATH.findall(str(t.get('in_scope') or ''))}
    if not files:
        return ''
    docs = docs or os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
    sys.path.insert(0, os.path.join(docs, 'tools', 'page-audit'))
    try:
        import checkout
        d = checkout.norm(json.load(open(os.path.join(docs, 'releases', 'checkouts.json'))))
    except Exception:
        return ''
    for c in checkout.active(d):
        if c.get('kind') != 'change' or site_path(c.get('path')) not in files or c.get('session') in mine:
            continue
        if checkout.claim_ticket(c) == str(int(t.get('id') or 0)):
            continue
        live, why = checkout.holder(c, docs, run_state)
        if live:
            tk = checkout.claim_ticket(c)
            fn = ('::' + ','.join(c['functions'])) if c.get('functions') else ''
            return '%s%s held by %s%s: %s' % (site_path(c['path']), fn, c['session'], ' for #' + tk if tk else '', why)
    return ''


# ---- #2061 r2e: repeats, watched conditions, held tickets, each ticket's own verdict --------------------------------------------------
ASKED = re.compile(r'\basked: ')
ANSWER = re.compile(r'\banswered: |\bQuestion #\d+ answered\b|\bTier \d answer: |\bEscalation done\b', re.I)
SELF_ANSWER = 'PM delivery (#2035) answer:'          # pm-run's own re-take line, never an answer to a question
OVERDUE = 'Overdue (#2067 r4): '                  # ExpectedTime::OVERDUE: past its expected time with no move (#2067 r4)
OVERDUE_RETAKE = 'The PM acts: its delivery is taken again'   # ExpectedTime::ACTS['retake'], as the record says it
OVERDUE_RETRIAGE = 'The PM acts: it is triaged again first'    # ExpectedTime::ACTS['retriage'] (#2067 r4c)
WATCH = 'Watched condition (#2061): '               # DecidingPm::WATCH (the site skips it in work(); QueueRead exports it as "watch")
WATCH_END = 'Watch ended (#2061): '                 # DecidingPm::WATCH_END
ESCALATION = 'PM escalation (#2061): '              # the PM's one escalation of a repeat (a question its answerer gets: DecidingPm::questions)
REVIEW_NOTE = 'PM review route (#2061): '           # a review-record ticket sent to its reviewer lane (a question naming its Tier 4 role)
NEW_EVIDENCE = re.compile(r' edited: |\bbrief edited\b|\bEscalation done\b|Watch ended \(#2061\)|PM plan \(#2035\): planned\b|\bgoal: |\bdone[ _]when: |\bscope: ', re.I)
AGENT = re.compile(r'\(pm-run \d+|PM task call|\bsystem\b|the deciding PM')
# #2067 r4c (the CEO, 14:48 UTC: #124 and #135 re-asked at 14:27 after the CEO answered both at 13:13): an answer that says the ticket is
# not to be planned (a hold on the Founder's word, a watched condition on another ticket's result) is a watched condition, never re-asked
HOLD_ANSWER = re.compile(r"\b(?:don'?t|do not|never) (?:plan|ask)\b|\bnothing to plan\b|\bwatched condition\b|\bhold (?:stands|on (?:his|Jason'?s|the Founder'?s) word)\b|\bon hold by (?:Jason|the Founder)\b", re.I)
# a Done when that is an event, not a build (#118: "go/no-go passed Thu Dec 31"; #700, #712, #713: "5 green paths.mjs runs")
WATCH_LIKE = re.compile(r'\bgo/no-go\b[^.;]{0,90}|\b(?:\d+|two|three|four|five|six|seven|ten) (?:green|consecutive|clean|passing|successful) [\w./ -]{0,40}?runs?\b[^.;]{0,60}', re.I)
UMBRELLA = re.compile(r'\b(?:umbrella|parent goal|company goal|launch goal)\b', re.I)
# a delivery's question that says the ticket is an event or an umbrella, not a build (#118's three builders said so)
WATCH_SAID = re.compile(r'\b(?:dated event|date-bound|a measure on a future date|company goal|parent goal|umbrella|launch goal|not a buildable release|no (?:build|zip|release) can make)\b', re.I)
# a ticket that is a review's record, not a build (#637: "the CIO's (with the CTO's) Tier 4 review record ... route to the reviewers")
REVIEW_RECORD = re.compile(r'\b(?:Tier 4 review(?: record)?|review record|Prior Ruling Check|(?:CIO|CTO|CFO|COO|CMO)\'s (?:\(with the \w+\'s\) )?(?:Tier 4 )?review)\b', re.I)
REVIEW_SAID = re.compile(r'\breview(?:er)?s?(?: record)?\b.{0,120}\b(?:not a build|no code change|route (?:it )?to the reviewers?|reviewer lane)\b|\bnot a build\b.{0,80}\breview', re.I | re.S)


def _who(h):
    """The writer part of a History line ("Task #N · <who> asked: …" -> "<who> asked")."""
    return _line(h).split(': ', 1)[0]


def open_question(t):
    """#2061 r2e: the newest question on the ticket while nothing answered it since ('' when none or answered). pm-run's own re-take line
    is no answer. A plan or a re-take waits on it: #43's plan asked (move 14434), the next plan re-asked "still open" (14454) and the third
    planned anyway (14478) with the question never answered."""
    hs = [_line(h) for h in (t.get('history') or [])]
    qs = [i for i, h in enumerate(hs) if ASKED.search(h)]
    if not qs:
        return ''
    if any(ANSWER.search(h) and SELF_ANSWER not in h for h in hs[qs[-1] + 1:]):
        return ''
    return hs[qs[-1]].split(' asked: ', 1)[-1].strip()[:300]


def answered_hold(t):
    """#2067 r4c: the words of the newest person's or session's answer that says the ticket waits (not planned, a hold on the Founder's word, a
    watched condition), when no plan or edit came after it ('' when none). #124: "don't plan it and don't ask again ... a hold on his word";
    #135: "don't plan it ... a watched condition on the capacity test (#107)"."""
    hs = [_line(h) for h in (t.get('history') or [])]
    ans = [i for i, h in enumerate(hs) if ANSWER.search(h) and SELF_ANSWER not in h and not AGENT.search(_who(h)) and HOLD_ANSWER.search(h)]
    if not ans or any(NEW_EVIDENCE.search(h) or WATCH_END in h for h in hs[ans[-1] + 1:]):
        return ''
    return hs[ans[-1]].split('answered: ', 1)[-1].strip()


UNTIL_CLOSES = re.compile(r"\bhold(?:ing)? (?:it )?until #(\d+) (?:closes|is closed|is done|closed|done)\b", re.I)


def until_hold(t, live):
    """#2067 r6e (move 18504): a PM's or a person's answer "hold until #N closes" is a queue hold, never just a note: the (newest) #N it names,
    while #N is still open ('' when none, or once N left the list or a plan or edit came after the answer)."""
    hs = [_line(h) for h in (t.get('history') or [])]
    ans = [i for i, h in enumerate(hs) if ANSWER.search(h) and SELF_ANSWER not in h and UNTIL_CLOSES.search(h)]
    if not ans or any(NEW_EVIDENCE.search(h) or WATCH_END in h for h in hs[ans[-1] + 1:]):
        return ''
    n = int(UNTIL_CLOSES.search(hs[ans[-1]]).group(1))
    return ('held until #%d closes (its answer: "%s")' % (n, short(hs[ans[-1]].split('answered: ', 1)[-1], 200))) if n in live else ''


def plan_question(t):
    """#2061 r2e: an open question that holds the plan step: any but a builder's (a delivery's question about missing words is what the
    plan step answers, #1144); '' when none."""
    hs = [_line(h) for h in (t.get('history') or [])]
    qs = [h for h in hs if ASKED.search(h)]
    q = open_question(t)
    return '' if not q or (qs and re.search(r'\bBuilder \(pm-run', _who(qs[-1]))) else q


def new_evidence(lines):
    """#2061 r2e: whether anything between two deliveries can change the next one: an edit of its words (goal, Done when, scope), a plan,
    "Escalation done", a watch's end, or a person's or session's answer. An agent's answer that only says "already set" is not (#118)."""
    for h in lines:
        if NEW_EVIDENCE.search(h):
            return True
        if ANSWER.search(h) and SELF_ANSWER not in h and not AGENT.search(_who(h)):
            return True
    return False


def escalated(t):
    return bool(t.get('escalated')) or any(ESCALATION in _line(h) for h in (t.get('history') or []))


def watch_of(t):
    """#2061 r2e: the ticket's watched condition ('' when none): the export's "watch" (the site's records), else its History."""
    if (t.get('watch') or '').strip():
        return t['watch'].strip()
    w = ''
    for h in t.get('history') or []:
        x = _line(h)
        if WATCH in x:
            w = x.split(WATCH, 1)[1].strip()
        elif WATCH_END in x:
            w = ''
    return w


def watch_due(t):
    """#2061 r2e: the event a Do ticket's Done when names when it is an event, not a build ('' when it is a build): a dated go/no-go or a
    measure over runs (#118, #700, #712, #713). Such a ticket becomes a watched condition on that event, never a delivery."""
    m = WATCH_LIKE.search(str(t.get('done_when') or ''))
    if m:
        return m.group(0).strip(' ,')
    if UMBRELLA.search(' '.join(str(t.get(k) or '') for k in ('title', 'what'))) and not (t.get('in_scope') or '').strip():
        return 'its child tickets (an umbrella: its own Done when is theirs)'
    return ''


def review_record(t):
    """#2061 r2e: a ticket that is a review's record, not a build (#637), so its reviewer lane records the verdicts, never a builder."""
    return bool(REVIEW_RECORD.search(' '.join(str(t.get(k) or '') for k in ('title', 'what'))))


def is_audit(t):
    """#2067 r2g: an Audit ticket (QueueRead's "ticket", else its stage: GaugeTasks::STAGES['audit'] is found, diagnosing, confirmed). It
    has no Planning: its work goes on the Work ticket it opens, so it is planned by opening that ticket (queue.py open-work) and never
    delivered itself. pm-run 50026425210 planned Audit #684 at Found: its goal and Done when were refused, its question left unanswered."""
    tk = str((t or {}).get('ticket') or '').lower()
    return tk == 'audit' or (not tk and str((t or {}).get('stage_key') or (t or {}).get('stage') or '').lower() in ('found', 'diagnosing', 'confirmed'))


def at_confirmation(t):
    """#2067 r6: a ticket at the Work stage Confirmation (its verify decides; never planned or delivered again from the plan step). An Audit
    ticket there too: a counted claim put #215, #274 and #1121 there (moves 17176, 17408-17410); the site now opens its Work ticket instead.
    Never an Audit ticket's own "confirmed"."""
    return str((t or {}).get('stage_key') or (t or {}).get('stage') or '').strip().lower() == 'confirmation'


def scoped(t):
    """#2061 r2e: its goal, Done when and scope are written (#1144 was delivered with all three "none written"): the plan step first."""
    return all(str(t.get(k) or '').strip() for k in ('goal', 'done_when', 'in_scope'))


def taken(moves, tid, run=''):
    """#2061 r2e: who holds ticket tid now by the moves on main ('' when nobody): a session's take with no free after it, or another
    pm-run's plan or delivery on it whose run has no end record ("PM run N ended") yet. pm-run 49969130394 planned #2061 a minute after
    a session took it (move 14521), from a queue read made before the take."""
    who, runs, ended = '', {}, set()
    for m in moves or []:
        if not isinstance(m, dict):
            continue
        body = str((m.get('record') or {}).get('body') or '')
        e = re.match(r'PM run (\d+) ended\b', body)
        if e:
            ended.add(e.group(1))
        if m.get('id') != tid:
            continue
        if m.get('take'):
            who = str(m.get('session') or '')
        elif m.get('free'):
            who = ''
        r = re.search(r'\(pm-run (\d+)', str(m.get('session') or ''))
        if r and (body.startswith(PLAN) or body.startswith(DELIVER)):
            runs[r.group(1)] = str(m.get('session'))
    if who and not (run and re.search(r'\(pm-run %s\b' % re.escape(str(run)), who)):
        return 'taken by ' + who
    for r, s in runs.items():
        if r != str(run) and r not in ended:
            return 'pm-run %s has it (%s), not ended' % (r, s)
    return ''


def load_moves(path, support=''):
    """The Work queue's moves at path (its history, R3), then the support moves (support move 494: the run records and a session's
    start/end on a Work ticket's support ticket land there now; Release & QA's No-go, move 1210) in the Work queue's shape
    (run_record.work_moves). support: support-moves.json's path, else the one beside a releases/queue-moves.json path."""
    try:
        d = json.load(open(path))
        q = d.get('moves', []) if isinstance(d, dict) else d
    except Exception:
        q = []
    import run_record
    return run_record.merged_moves(q, run_record.load_json(support or run_record.support_beside(path)))


def delivery(t, held=None):
    """#2035 r3c: (state, why). state '' — never delivered; 'delivered' — under way, shipped, or waiting for its question's answer;
    'again' — its last delivery ended with no release (a question send.py raised on held files, refused, or failed), so the next deliver
    run takes it again (#199: run 49882474355 skipped it as "delivered already" after its delivery ended on send.py's block);
    'replan' — #2067 r2i: its releases were withdrawn by their checks on staging twice in a row, so its PM decides split, rescope or
    close (a plan step, plan_brief) before any third delivery. A rescope starts its deliveries afresh: only what follows it counts."""
    hs = [_line(h) for h in (t.get('history') or [])]
    r = max((i for i, h in enumerate(hs) if (lambda m: m and m.group(1).lower() == 'rescope')(REPLAN_CHOICE.search(h))), default=-1)
    hs = hs[r + 1:]
    plans = [i for i, h in enumerate(hs) if DELIVER in h]
    if not plans:
        return '', ''
    if (str(t.get('release') or '')).strip() or re.search(r'implement|confirm', str(t.get('stage_key') or t.get('stage') or ''), re.I):
        return 'delivered', 'its release is named'
    ends = [(i, m.group(1)) for i, h in enumerate(hs) if i > plans[-1] for m in [DELIVERY_END.search(h)] if m]
    # #2061 r2d (rework): a PM release its checks on staging withdrew comes back at once as a re-take with the findings as its brief, and is
    # sent again as a fixed build (#99: g99.zip, release #638, withdrew itself at 02:23 on its contrast finding and sat delivered)
    gone = [m for h in hs[plans[-1]:] for m in [WITHDRAWN.search(h)] if m]
    n = withdrawn_in_a_row(hs)
    if gone and n >= RETAKE_MAX_WITHDRAWN:   # #2067 r2i: twice withdrawn by its checks, the PM decides; never a third blind re-take
        c = replan_choice(hs)
        if c:
            return 'delivered', 'its PM chose %s after %d withdrawals on staging' % (c, n)
        else:
            m = gone[-1]
            return 'replan', ('its releases were withdrawn by their checks on staging %d times in a row (the last %s, release #%s: %s): '
                              'not re-taken a third time; the PM decides split, rescope or close (decisions/0183 §5)' % (
                                  n, m.group(1), m.group(2), m.group(3).strip()[:400]))
    if gone and len(plans) < RETAKE_MAX and n < RETAKE_MAX_WITHDRAWN:
        m = gone[-1]
        return 'again', ('its release %s (release #%s) was withdrawn by its checks on staging: the rework, sent again as a fixed build '
                         '(a new name, "replaces": ["%s"]); the checks found: %s' % (m.group(1), m.group(2), m.group(1), m.group(3).strip()[:700]))
    # #2067 r4 (result vs time, Jason's moves 14102 and 14104): the site found its delivery past its expected time with no move and said the
    # PM re-takes it (ExpectedTime::check's Overdue record, the same rule DecidingPm::work reads): a run that died silently is taken again
    od = [j for j, h in enumerate(hs) if j > plans[-1] and OVERDUE in h and OVERDUE_RETAKE in h]
    if od and len(plans) < RETAKE_MAX and not any(i > od[-1] for i, _ in ends):
        return 'again', 'its delivery is overdue with no move: ' + short(hs[od[-1]].split(OVERDUE, 1)[-1], 300)
    if not ends:
        return 'delivered', 'its delivery is under way'
    i, st = ends[-1]
    if st == 'done' and len(plans) < RETAKE_MAX and (NOT_LANDED.search(hs[i]) or (TOOLS_DONE.search(hs[i]) and not LANDED_OR_ZIP.search(hs[i]))):
        # #2061 r2d: a tools-only "done" counts only once on main (land.py; the site records Landed on main): #81's and #89's branches
        # were never found ("Nothing to land") and their work died with the runner, while triage called them delivered
        nl = re.search(r'not landed on main: (.*)', hs[i], re.S)
        if nl and re.search(r'\.zip\b', hs[i]) and not TOOLS_DONE.search(hs[i]):   # #2067 r2i: a zip land.py refused (e.g. a named test missing)
            return 'again', 'its release was refused at landing, never sent to staging: ' + short(nl.group(1), 500)
        return 'again', 'its tools-only delivery ended done but never landed on main'
    if st == 'done':
        return 'delivered', 'its delivery ended done'
    if st == 'already':   # #2061 r2c: a counted claim goes to the verifier (DecidingPm::alreadyDone), never re-taken (#82, #89)
        return 'delivered', 'its builder found it already done, with evidence: the verifier proves it on live'
    if st in ('watch', 'review'):
        return 'delivered', 'its delivery said it is %s, not a build: the PM routed it' % ('a watched condition' if st == 'watch' else 'a review record')
    # #2061 r2e: no re-run without new evidence: two deliveries in a row that ended the same way (question, refused, failed) with nothing
    # between them that could change the next (#118 was taken 3x, each ending on the same question, the answers only "already set")
    every = [(j, m.group(1)) for j, h in enumerate(hs) for m in [DELIVERY_END.search(h)] if m]
    if len(every) >= 2 and every[-1][0] == i and every[-2][1] == st and st in ('question', 'refused', 'failed') and not SEND_HELD.search(hs[i]) and not new_evidence(hs[every[-2][0] + 1:]):
        if escalated(t):
            return 'delivered', 'escalated once already: it waits for new evidence (an edit of its words, a plan, or "Escalation done")'
        return 'escalate', 'its last two deliveries ended %s with no new evidence between them (%s)' % (st, short(hs[i].split(': ', 2)[-1], 240))
    if len(plans) >= RETAKE_MAX:
        return 'delivered', 'delivered %d times without a release: the PM asks' % len(plans)
    if st == 'question' and not SEND_HELD.search(hs[i]) and not any(re.search(r'\banswer(?:ed)?: ', h) for h in hs[i + 1:]):
        return 'delivered', 'its question waits for its answer'
    if SEND_HELD.search(hs[i]) or (st == 'question' and HELD_FILE.search(hs[i])):
        # #2061 (Jason's move 14443): a file another ticket's holder still works on is a watched condition on that holder's end, never a
        # re-take now (#160 was taken twice on #722's claim of TeamRunner.php); a holder whose work isn't active is released at the claim
        w = (held or claim_watch)(' '.join(hs[plans[-1]:]), retake_by(t))
        if w:
            return 'delivered', 'watched: ' + w
    return 'again', 'its delivery ended %s with no release%s' % (st, ' (send.py stopped on held files)' if SEND_HELD.search(hs[i]) else '')


def replan_choice(hs):
    """#2067 r2i: the PM's latest REPLAN choice ('split', 'rescope', 'close'), '' when none since the last self-withdrawal."""
    last_w = max((i for i, h in enumerate(hs) if WITHDRAWN.search(h)), default=-1)
    c = ''
    for h in hs[last_w + 1:]:
        m = REPLAN_CHOICE.search(h)
        if m:
            c = m.group(1).lower()
    return c


def withdrawn_in_a_row(hs):
    """#2067 r2i: how many of the ticket's latest deliveries in a row ended withdrawn by their checks on staging (any cause),
    A delivery with no withdrawal (or one still under way after a withdrawn one) ends the run."""
    plans = [i for i, h in enumerate(hs) if DELIVER in h]
    n = 0
    for k in range(len(plans) - 1, -1, -1):
        seg = hs[plans[k]:(plans[k + 1] if k + 1 < len(plans) else len(hs))]
        if any(WITHDRAWN.search(h) for h in seg):
            n += 1
        else:
            break
    return n


def evidence(s):
    """#2061 r2c: the evidence a claim cites, '' when none (DecidingPm::evidence)."""
    s = str(s or ''); o = []
    m = re.findall(r'(?<![\w/.-])(?=[0-9a-f]*\d)(?=[0-9a-f]*[a-f])[0-9a-f]{7,40}(?![\w-])', s)
    if m:
        o.append('commit ' + ', '.join(list(dict.fromkeys(m))[:3]))
    m = re.findall(r'[\w./-]+\.(?:php|js|mjs|cjs|py|yml|yaml|json|md|css|sql|sh|html)(?::|#L| line )\d+', s)
    if m:
        o.append('file:line ' + ', '.join(list(dict.fromkeys(m))[:3]))
    m = re.search(r'\b(?:\d+\s*(?:/|of)\s*\d+\s*(?:checks?\s*)?(?:pass(?:es|ed)?|ok)|pass(?:es|ed)\s*\(?\d+\s*(?:/|of)\s*\d+|(?:all|every) \d+ (?:checks? )?pass(?:es|ed)?|tests? pass(?:es|ed))\b', s, re.I)
    if m:
        o.append('a passing test (%s)' % m.group(0))
    m = re.search(r'\b(?:live[- ]read(?: row)?|release #\d+ (?:is )?Live|byte[- ]check(?:ed)?|the live mirror shows)\b', s, re.I)
    if m:
        o.append('a live read (%s)' % m.group(0))
    return '; '.join(o)


def claim_counts(s):
    """#2061 r2c: (counted, why) for a claim of done: only with evidence and no unproven word."""
    m = UNPROVEN.search(str(s or ''))
    if m:
        return False, 'it says "%s": an unproven claim counts as no claim' % m.group(0)
    e = evidence(s)
    return (True, e) if e else (False, 'it cites no commit, file:line on the live mirror, passing test or live-read row')


def asked_in(moves, who, tid):
    """#2061 r2e: the question this run's builder ($AS) recorded on ticket tid ('' when none): its own words for its own ticket."""
    out = ''
    for m in moves or []:
        if isinstance(m, dict) and m.get('id') == int(tid) and str(m.get('session') or '') == who and (m.get('record') or {}).get('kind') == 'question':
            out = str(m['record'].get('body') or '')
    return out


def ticket_result(st, line, tid, ids=(), asked=''):
    """#2061 r2c: one ticket's status from its group's RESULT (status, line): 'already' (a claim of already done with its evidence: the
    site sends it to the verifier), 'partial' (a step: it stays open, the rest added to its Done when), 'failed' for a claim that isn't
    counted (no claim: delivered again as usual), else the status as it was. A group's line that speaks of this ticket alone ("#149 was not
    rebuilt, only recorded as likely fixed") decides for it."""
    line = str(line or ''); own = ''
    m = re.search(r'#%d\b([^#]{0,200})' % int(tid), line)
    if m:
        own = m.group(1)
    # #2061 r2e: each ticket its own verdict. Its own question in this run says what it is (a watched condition, a review record, or a
    # question), and a group line that speaks only of other tickets is no verdict for this one: #366's "already done" was set on #637 and
    # #1144, whose builder had asked a question on each (run 49969130394)
    said = asked or own
    if WATCH_SAID.search(said) or (st == 'question' and not asked and WATCH_SAID.search(line)):
        return 'watch', 'its Done when is an event or an umbrella, not a build: ' + short(said or line, 240)
    if REVIEW_SAID.search(said) or (st == 'question' and not asked and REVIEW_SAID.search(line)):
        return 'review', 'a review record, not a build: its reviewer lane records the verdicts'
    if asked and not own:
        return 'question', 'its own question in this run: ' + short(asked, 240)
    others = [int(x) for x in re.findall(r'#(\d+)\s+(?:is |was )?(?:already|fixed|done|partial)', line) if int(x) != int(tid)]
    if not own and others and set(others) & {int(x) for x in ids or ()}:
        return 'failed', 'the group\'s result spoke for #%s only, nothing for #%d: delivered again with its own brief' % (', #'.join(map(str, others)), int(tid))
    said = own if own and (ALREADY.search(own) or UNPROVEN.search(own) or re.search(r'\bfixed\b', own, re.I)) else ''
    if said:
        ok, why = claim_counts(said)
        return ('already', why) if ok and (ALREADY.search(said) or re.search(r'\bfixed\b', said, re.I)) else ('failed', 'no claim for #%d: %s' % (int(tid), why))
    if st == 'refused' and ALREADY.search(line):
        ok, why = claim_counts(line)
        return ('already', why) if ok else ('failed', 'no claim: ' + why)
    if st == 'done' and re.search(r'\bpartial(?:ly)?\b', line, re.I):
        return 'partial', 'a partial delivery: the rest is added to its Done when'
    return st, ''


def result_act(st, why, tid, run=''):
    """#2061 r2e: the PM's one move after a delivery that said the ticket is no build: a watched condition (#118) or its reviewer lane (#637)."""
    if st == 'watch':
        m = WATCH_LIKE.search(why)
        ev = m.group(0).strip(' ,') if m else 'the event or child tickets its Done when names'
        return {'id': tid, 'kind': 'decision', 'note': WATCH + '%s; exits on that event\'s record ("%s…" on this ticket), its child tickets carry the builds. '
                'Set by pm-run %s: its builder found it no build (%s).' % (ev, WATCH_END, run or '?', short(why, 200))}
    if st == 'review':
        return {'id': tid, 'kind': 'question', 'note': REVIEW_NOTE + 'this ticket is a review\'s record, not a build: its Tier 4 review records the verdicts '
                '(the executive over its lane, with the Prior Ruling Check), never a builder (pm-run %s; #637, run 49969130394).' % (run or '?')}
    return None


def rest_of(line):
    """#2061 r2c: what a partial delivery left ("b151.zip (partial: the Work queue page's count is still to add)" -> the words after partial)."""
    m = re.search(r'\bpartial(?:ly)?\b[:;,—-]*\s*(.+?)\)?\s*$', str(line or ''), re.I)
    return (m.group(1).strip() if m else str(line or '').strip())[:600]


def delivered(t):
    return delivery(t)[0] == 'delivered'


def retake_by(t):
    """The earlier delivery's builder sessions ("Builder (pm-run N, group G)") on a re-taken ticket: their claims are released at the
    re-take, since their zip lived only on their runner (#199: run 49893288187 stopped on run 49863476884's claim of FounderMail.php)."""
    out = []
    for h in t.get('history') or []:
        for m in re.findall(r'Builder \(pm-run \d+, group \d+\)', _line(h) + ' ' + (str(h[1]) if isinstance(h, list) and len(h) > 1 else '')):
            if m not in out:
                out.append(m)
    return out


def order_key(r):
    """#186: one order for the Work queue and the PM's delivery. A ticket's place on the queue's In order fold ("order": the site's
    QueueTruth::sortKey, decisions/0183 §3: expedited, live harm, priority, due date, oldest) comes first; a read without it (an older
    site) falls back to the triage's priority, then the ticket's level, then its number, as before."""
    t = r[4] if len(r) > 4 else {}
    o = t.get('order') if isinstance(t, dict) else None
    j = 0 if jason_asked(t) else 1   # #2061 r2e: Jason's own requests first, then the queue's one order
    return (j, 0, int(o), 0, r[2]) if isinstance(o, int) or (isinstance(o, str) and o.isdigit()) else (j, 1, r[0], r[1], r[2])


# #2172 (Jason, 2026-12-18 01:50 UTC: "Now means now. I want the confirmation verify working right now"; the CEO's cause, move 18978): a
# verify that ended usage-stopped, cancelled or skipped with no verdict is lost (TaskCall::markVerifyLost), and a verify that passed
# independently ("Verify: pass" by a verifier session) with no PM verdict after it was never closed: #2090 had both (move 18414
# usage-stopped, move 18521 independent pass) and no run took it. Each run takes these Confirmation tickets before new delivery.
VERIFY_LOST = 'Verify lost (#2172): '        # TaskCall::VERIFY_LOST
VERIFY_REDO = 'Verify lost (#2172) dispatched again: '   # TaskCall::VERIFY_REDO
LOST_TAKE = 'PM verify retake (#2172): '
_CALLED = re.compile(r'Called a task session \(([\w-]+), call (\S+?)\)')
_STOPPED = re.compile(r'Task call (\S+?)(?::|\s).*?(?:usage or rate limit stopped|usage-stopped|cancelled|canceled|wasn.t run|skipped)', re.I | re.S)
_VERDICT = re.compile(r'(?:^|[\s(])Verify\s*:\s*(?:pass|fail)', re.I)
_PM_VERDICT = re.compile(r'\bPM (?:verdict|confirmed|closed)\b|closed to Done by the PM|Done set by the PM|unconfirm', re.I)


def lost_verify(t):
    """'' or why: a ticket at Confirmation whose verify was lost (no verdict since), or that has an independent 'Verify: pass' with no PM
    verdict after it. Pure, from its history (oldest first)."""
    if not at_confirmation(t):
        return ''
    kinds, lost, passed, redo = {}, False, False, False
    for h in t.get('history') or []:
        ln = _line(h)
        m = _CALLED.search(ln)
        if m:
            kinds[m.group(2)] = m.group(1)
        if ln.find(VERIFY_REDO) >= 0 or LOST_TAKE in ln:
            lost, redo = False, True
            continue
        if ln.find(VERIFY_LOST) >= 0:
            lost = True; continue
        sm = _STOPPED.search(ln)
        if sm and kinds.get(sm.group(1).rstrip(':')) == 'verify':
            lost = True; continue
        if _PM_VERDICT.search(ln):
            lost = passed = False; continue
        if _VERDICT.search(ln) and not _STOPPED.search(ln):
            lost = False
            passed = bool(re.search(r'Verify\s*:\s*pass', ln, re.I))
    return ('verify lost: no verdict since its call stopped' if lost else
            'independent Verify: pass with no PM verdict' if passed else '')


def lost_verifies(q, only=None):
    """#2172: [(id, why)] the Confirmation tickets whose verify is lost or passed unclosed, before new delivery: Critical and expedited
    first, then the queue's one order (priority, then oldest), never P3 ahead of them."""
    out = []
    for t in q.get('tickets', []):
        i = int(t.get('id') or 0)
        if i <= 0 or (only and i not in only):
            continue
        w = lost_verify(t)
        if w:
            hot = 0 if str(t.get('level') or '').lower() == 'critical' else 1 if t.get('expedited') else 2
            out.append((hot, int(t.get('priority') or 4), i, w))
    out.sort()
    return [(i, w) for _, _, i, w in out]



NAMED = 'PM run (named): '
PLAN_STEP_WHYS = ('its scope or Done when is missing: its plan step', 'an Audit ticket: its plan opens its Work ticket')


def named_note(acts, t, why):
    """#2182: a ticket pm-run was asked for by number (tickets=) that is neither planned nor delivered gets one note on it saying why,
    never silence; the same reason is not written twice (the kind of reason, before any ':' detail, is the key)."""
    key = NAMED + why.split(':')[0]
    if any(key in _line(h) for h in t.get('history') or []) or any(x['id'] == t['id'] and key in x['note'] for x in acts):
        return
    acts.append({'id': t['id'], 'kind': 'decision', 'note': key + '. Named for this run (tickets=) but not planned or delivered now: ' + short(why, 300) +
                 '. It is taken when that clears (#2182).'})


def do_groups(q, done_dir, most=1, only=None, plans=None, acts=None, moves=None, run='', held=None):
    """Pure-ish: the Do tickets ready to deliver, grouped (the triage's group, at most GROUP_MAX a release), the most urgent first.
    Ready: still open in the queue, its goal, Done when and scope written (#2061 r2e: the plan step writes them first), no session or
    other run holding it, not delivered already, not at Confirmation, no question of its own waiting, not a watched condition and not a
    review's record. A Do ticket whose words are missing waits for its plan step, named in skipped. #2061 r2e: acts (a list) gets the PM's
    one-time moves the run records: a watched condition for an event or umbrella ticket, a review record's route to its reviewer lane,
    and one escalation of a repeat with no new evidence; moves (main's queue-moves) and run say who holds a ticket since the read."""
    vs = do_verdicts(done_dir); live = {int(t['id']): t for t in q.get('tickets', []) if int(t.get('id') or 0) > 0}
    ready, skipped = [], {}
    acts = [] if acts is None else acts
    # #2172: do_verdicts holds only the tickets a committed triage run judged, so a ticket made since (#2172 itself, Critical, asked for with
    # --tickets 2172 in runs 50205340112, 50205785723, 50206221904) was never a candidate and never even counted as skipped. A ticket the run
    # was asked for by number, or a Critical or expedited one, is a Do candidate on its own words (its plan step writes what is missing).
    vs = dict(vs)
    for i, t in live.items():
        if i not in vs and (i in (only or ()) or str(t.get('level') or '').lower() == 'critical' or t.get('expedited')) and not at_confirmation(t):
            vs[i] = {'id': i, 'verdict': 'do', 'priority': 'P1' if str(t.get('level') or '').lower() == 'critical' or t.get('expedited') else 'P3',
                     'scope': 'ok' if scoped(t) else 'missing', 'done_when': 'ok' if str(t.get('done_when') or '').strip() else 'missing', 'why': 'no triage verdict yet (#2172)'}
    # #2172: a lost verify is started again by the site itself (TaskCall::lostVerifySweep, on the drain and when capacity frees); lost_verifies()
    # stays a read-only list (the lost-verifies command), never a move each run, so a ticket's History isn't written to on every run
    for i, v in vs.items():
        t = live.get(i)
        w = watch_of(t) if t else ''
        held_by = '' if not t or w else (answered_hold(t) or until_hold(t, live))
        if held_by:   # #2067 r4c: recorded once as its watched condition (the site's work() and ExpectedTime read it), never planned or asked again
            w = held_by
            acts.append({'id': i, 'kind': 'decision', 'note': WATCH + '%s; exits on that answer\'s event ("%s…" on this ticket). Set from the answer on '
                         'this ticket, so it is never planned or asked again until then (#2067 r4c).' % (short(held_by, 300), WATCH_END)})
        due = '' if not t or w else watch_due(t)
        plans_n = sum(1 for h in (t or {}).get('history') or [] if PLAN + 'planned' in _line(h))
        unscoped = bool(t) and not scoped(t) and not str(t.get('release') or '').strip()
        why = ('not open' if not t else 'only these tickets were asked' if only and i not in only else
               'stage order: ' + ticket_rule.stage_blocker(i, live) if ticket_rule.stage_blocker(i, live) else
               'watched: ' + short(w, 120) if w else
               'a session has it' if (t.get('session') or '').strip() else
               'at Confirmation' if at_confirmation(t) else   # #2067 r6: before the Audit check (#215, #274, #1121 were planned at Confirmation)
               (lambda h: 'held: ' + h if h else '')(taken(moves, i, run)) or (   # #2067 r6: a take since the read holds at every stage, not only at Confirmation
               'an Audit ticket: its plan opens its Work ticket' if is_audit(t) else
               'a watched condition now: ' + short(due, 120) if due else
               'a review record: its reviewer lane' if review_record(t) else
               ('its plan found it already done: its verify decides, never another plan' if any(PLAN + 'already done' in _line(h) for h in t.get('history') or []) else
                'its question waits for its answer' if plan_question(t) else
                'its plan left its goal, Done when or scope empty twice: the PM asks' if plans_n >= 2 else
                'its plan step is under way' if planning(t) else 'its scope or Done when is missing: its plan step') if unscoped else
               'delivered already' if delivered(t) else
               'its question waits for its answer' if open_question(t) and delivery(t)[0] != 'again' else
               '' if v.get('scope') == 'ok' and v.get('done_when') == 'ok' or planned(t) else
               'its plan step is under way' if planning(t) else 'its scope or Done when is missing: its plan step'))
        if t and due and why.startswith('a watched condition now'):
            acts.append({'id': i, 'kind': 'decision', 'note': WATCH + '%s; exits on that event\'s record ("%s…" on this ticket), its child tickets carry the builds. '
                         'Outside the Do set until then (#2061 r2e: a Done when that is an event is watched, never delivered).' % (due, WATCH_END)})
        if t and why == 'a review record: its reviewer lane' and REVIEW_NOTE not in ' '.join(_line(h) for h in t.get('history') or []):
            acts.append({'id': i, 'kind': 'question', 'note': REVIEW_NOTE + 'this ticket is a review\'s record, not a build: its Tier 4 review records the verdicts '
                         '(the executive over its lane, with the Prior Ruling Check), never a builder (#637, run 49969130394).'})
        if why in ('its scope or Done when is missing: its plan step', 'an Audit ticket: its plan opens its Work ticket') and plans is not None:
            plans.append((PRIO.get(v.get('priority'), 3), int(t.get('priority') or 4), i, v, t))
        if why and only and i in only and t and not (plans is not None and why in PLAN_STEP_WHYS):
            named_note(acts, t, why)   # #2182: a ticket the run was asked for by number says why it is not delivered, on the ticket
        if why:
            skipped[why if not why.startswith(('watched: ', 'held: ', 'stage order: ', 'a watched condition now')) else why.split(':')[0]] = skipped.get(why if not why.startswith(('watched: ', 'held: ', 'stage order: ', 'a watched condition now')) else why.split(':')[0], 0) + 1
            continue
        h = held(t, retake_by(t)) if held else ''
        if h:   # #2067 r2e-c: its files are another holder's now: it waits on that claim's end, outside this run; the next group goes
            skipped['held'] = skipped.get('held', 0) + 1
            who = h.split(' held by ', 1)[-1].split(':', 1)[0]
            if acts is not None and not any(HELD_NOTE in _line(x) and who in _line(x) for x in t.get('history') or []):
                acts.append({'id': i, 'kind': 'decision', 'note': HELD_NOTE + 'not taken now: %s. It waits on that claim\'s end (its return kicks the PM) '
                             'and the next group goes; nothing else stops (decisions/0183 §5).' % short(h, 300)})
            continue
        st, again = delivery(t)
        if st == 'escalate':
            acts.append({'id': i, 'kind': 'question', 'note': ESCALATION + again + '. Not taken again without new evidence: its answerer decides the next step '
                         '(an edit of its words, a split into child tickets, a watched condition, or a close), once (the CEO\'s guard, #2061).'})
            skipped['escalated once'] = skipped.get('escalated once', 0) + 1
            continue
        if st == 'replan':   # #2067 r2i: twice withdrawn on staging: the PM's plan step decides split, rescope or close, never a 3rd take
            hs = [_line(h) for h in t.get('history') or []]
            w = max((k for k, h in enumerate(hs) if WITHDRAWN.search(h)), default=-1)
            tries = sum(1 for h in hs[w + 1:] if PLAN + 'route: ' in h)
            if tries >= 2:
                skipped['its replan ended twice with no choice: the PM asks'] = skipped.get('its replan ended twice with no choice: the PM asks', 0) + 1
                if ESCALATION not in ' '.join(hs[w + 1:]):
                    acts.append({'id': i, 'kind': 'question', 'note': ESCALATION + again + '. Its replan step ran twice and recorded no choice: '
                                 'its answerer records "%ssplit|rescope|close — <why>" (decisions/0183 §5; #2067 r2i).' % REPLAN})
                continue
            skipped['withdrawn twice: its PM replans'] = skipped.get('withdrawn twice: its PM replans', 0) + 1
            if plans is not None:
                plans.append((PRIO.get(v.get('priority'), 3), int(t.get('priority') or 4), i, v, dict(t, replan=again)))
            continue
        if st == 'again':
            t = dict(t, retake=again, retake_by=retake_by(t))   # pm-run answers its earlier question and frees the earlier run's claims
        ready.append((PRIO.get(v.get('priority'), 3), int(t.get('priority') or 4), i, v, t))
    for i in sorted(only or ()):   # #2182: a named ticket with no candidate (not open, at Confirmation, no Do verdict) is told why too
        if i not in vs:
            t = live.get(i)
            named_note(acts, t or {'id': i, 'history': []}, 'not open' if not t else 'at Confirmation' if at_confirmation(t) else
                       'no Do verdict and not Critical or expedited: its triage decides')
    ready.sort(key=order_key)
    groups, seen = [], set()
    for p, qp, i, v, t in ready:
        if i in seen:
            continue
        g = [(i, v, t)] + [(j, w, u) for _, _, j, w, u in ready if j != i and j not in seen and (w.get('group') or '') == (v.get('group') or '') and v.get('group')][:GROUP_MAX - 1]
        seen.update(x[0] for x in g)
        team = sorted({m for _, w, _ in g for m in (w.get('team') or [])} | {'builder', 'verifier'}, key=TEAM.index)
        groups.append({'group': v.get('group') or 'ticket %d' % i, 'priority': v.get('priority') or 'P3', 'team': team,
                       'tier4_exec': next((w.get('tier4_exec') for _, w, _ in g if w.get('tier4_exec')), ''),
                       'tickets': [dict(trimmed(u), verdict=w) for _, w, u in g]})
    return (groups[:most] if most else groups), skipped


def plan_take(g, moves, run='', locks=None):
    """Pure (#2067 r6, move 17277): the plan job's group after the takes since the read. Its tickets a session or another run took are
    dropped (left: [(id, who)]); with none left, the first of its `next` candidates (lock.py spare_next) with a ticket nobody took is the
    group instead, so the run's one plan slot is used (pm-run 50109067020 dropped #2090 and planned nothing while the expedited #2109
    waited). locks: main's releases/pm-locks.json, whose other runs' tickets are held too. Returns (group, left, the next group's name or '')."""
    held = {int(x) for l in ((locks or {}).get('locks') or []) if str(l.get('run')) != str(run) for x in (l.get('tickets') or [])}
    left = []

    def keep(grp):
        out = []
        for t in grp.get('tickets') or []:
            i = int(t['id'])
            w = taken(moves, i, run) or ('locked by pm-run %s' % next(str(l.get('run')) for l in locks['locks'] if i in [int(x) for x in l.get('tickets') or []] and str(l.get('run')) != str(run)) if i in held else '')
            if w:
                left.append((i, w))
            else:
                out.append(t)
        return out
    nxt = list(g.get('next') or [])
    ts = keep(g)
    if ts:
        return dict(g, tickets=ts, next=nxt), left, ''
    for k, h in enumerate(nxt):
        ts = keep(h)
        if ts:
            return dict(h, tickets=ts, next=nxt[k + 1:]), left, str(h.get('group') or 'ticket %s' % ts[0]['id'])
    return dict(g, tickets=[], next=[]), left, ''


def plan_groups(plans, most=1):
    """The Do tickets for their plan step, grouped by the triage's group (PLAN_MAX a call), the most urgent first."""
    plans.sort(key=order_key); groups, seen = [], set()
    for p, qp, i, v, t in plans:
        if i in seen:
            continue
        g = [(i, v, t)] + [(j, w, u) for _, _, j, w, u in plans if j != i and j not in seen and v.get('group') and (w.get('group') or '') == v.get('group')
                           and is_audit(u) == is_audit(t) and bool(u.get('replan')) == bool(t.get('replan'))][:PLAN_MAX - 1]   # #2067 r2g: Audit tickets plan apart (open-work, an agent's step); r2i: replans too
        seen.update(x[0] for x in g)
        groups.append({'group': v.get('group') or 'ticket %d' % i, 'priority': v.get('priority') or 'P3', 'audit': is_audit(t), 'replan': bool(t.get('replan')),
                       'urgent': any(PRIO.get(w.get('priority'), 3) == 1 or int(u.get('priority') or 4) <= 2 for _, w, u in g),
                       'tickets': [dict(trimmed(u), verdict=w) for _, w, u in g]})
    return groups[:most] if most else groups


def replan_brief(g, key):
    """#2067 r2i: the PM's plan step for tickets whose releases were withdrawn by their checks on staging twice in a row (decisions/0183
    §5; the senior CEO's steer, 2026-12-17 11:41): one choice each, split, rescope or close, recorded; never a third blind re-take."""
    ids = [int(t['id']) for t in g['tickets']]
    L = ['TASK BRIEF · the deciding PM\'s replan step (#2067 r2i) · pm-run %s · group "%s" · tickets %s' % (key, g['group'], ', '.join('#%d' % i for i in ids)),
         'You are the Project Manager. Each ticket below had its release withdrawn by its own checks on staging twice in a row. A third',
         'delivery as it stands would repeat it (decisions/0183 §5: repeated failure, two in a stage, pauses only the offender). Read each',
         'ticket\'s History (both withdrawals and what their checks found), its Done when and scope, the decisions it cites (git grep',
         'decisions/) and the live code (traverse-3way-sync/), then choose ONE per ticket, from what is there (CLAUDE.md R3):', '', '1. The tickets']
    for t in g['tickets']:
        L += ['- #%d %s' % (int(t['id']), t.get('title') or ''), '  Why here: ' + short(t.get('replan'), 900),
              '  Done when now: ' + short(t.get('done_when') or 'none written', 500), '  In scope now: ' + short(t.get('in_scope') or 'not written', 500)]
    L += ['', '2. The choice (each is one or two commands; --as is set by $QUEUE_AS)',
          '- split: the ticket holds more than one release\'s work, or one part keeps failing. Open each part as its own Work ticket with its goal,',
          '  Done when and scope (python3 tools/page-audit/queue.py new --gauge area:<area> --what "<the part>" --why "split from #<id> after two',
          '  withdrawals (#2067 r2i)" --goal "<outcome>"), then record: python3 tools/page-audit/run_record.py record <id> decision --role project-manager',
          '  --note "%ssplit — <the child tickets and why>"' % REPLAN,
          '- rescope: the work is right but its Done when or scope set it up to fail (a check staging can\'t pass, a file outside its scope, a',
          '  test it names that nobody writes). Rewrite them (queue.py done-when <id> "…"; queue.py plan <id> --scope "…"), then record:',
          '  python3 tools/page-audit/run_record.py record <id> decision --role project-manager --note "%srescope — <what changed and why>"' % REPLAN,
          '  (its deliveries start afresh after this record).',
          '- close: no longer wanted, already done (with evidence: a commit, file:line on the live mirror, a passing test, a live read), or',
          '  replaced by another ticket. python3 tools/page-audit/queue.py withdraw <id> --note "<why>" (or consolidate <id> <into>), then record:',
          '  python3 tools/page-audit/run_record.py record <id> decision --role project-manager --note "%sclose — <why, with the evidence>"' % REPLAN,
          '- A real gap (a decision not set, a Founder ruling): instead record ONE question: python3 tools/page-audit/run_record.py record <id> question --note "<what is missing and who decides it>"',
          '', 'End with exactly one last line: RESULT: done — <n> split, <m> rescoped, <k> closed, <q> asked | RESULT: refused — <why>.']
    return '\n'.join(L)


def plan_brief(g, key):
    if g.get('replan'):
        return replan_brief(g, key)
    ids = [int(t['id']) for t in g['tickets']]
    L = ['TASK BRIEF · the deciding PM\'s plan step (#%d, the CEO\'s order 2 of release 3) · pm-run %s · group "%s" · tickets %s' % (
        TICKET, key, g['group'], ', '.join('#%d' % i for i in ids)),
        'You are the Project Manager. The triage decided these tickets are Do, but found each one\'s scope or Done when missing (said below).',
        'Write what is missing, so the next delivery run can build them. Read each ticket, the decisions it cites (git grep decisions/) and',
        'the live code it names (traverse-3way-sync/), then write ONLY from what is there: never invent a setting (CLAUDE.md R3).', '', '1. The tickets']
    for t in g['tickets']:
        v = t.get('verdict') or {}
        L += ['- #%d %s' % (int(t['id']), t.get('title') or '') + (' · an AUDIT ticket at %s: open its Work ticket (below), never goal or done-when on it' % (
                  t.get('stage_key') or t.get('stage') or 'found') if is_audit(t) else ''), '  What: ' + short(t.get('what'), 1200),
              '  Goal now: ' + short(t.get('goal') or 'none written', 300), '  Done when now: ' + short(t.get('done_when') or 'none written', 500),
              '  In scope now: ' + short(t.get('in_scope') or 'not written', 500),
              '  The triage found: scope %s; Done when %s' % (short(v.get('scope'), 200), short(v.get('done_when'), 200))]
    L += ['', '2. For each ticket, the moves (each is one command; --as is set by $QUEUE_AS)',
          '- Its goal, one line: python3 tools/page-audit/queue.py goal <id> "<the outcome, for whom>"',
          '- Its Done when, ";"-separated clauses (decisions/0183 §2: the staging-checkable items pass before publish; #2067 r2f, r2g): write each',
          '  clause staging can show as "/admin/<module>/<section> shows \'<words>\'" (the section\'s path from app/admin/manifests.php, or a public',
          '  path such as "/listing/<slug> shows \'<words>\'"; the words in quotes, as the page prints them) or "<name>-test passes" (a test the',
          '  builder writes under tools/<area>-tests/); keep live-only clauses (live data, a run on live, an email) as they are. Never a file name',
          '  for a page ("promotions.php") or words without quotes: #673\'s Done when had both, so nothing of it was checked on staging.',
          '  (a test a Done when names must exist in the repo, or be named with --adds "tools/<area>-tests/<file>" as a file its release adds; #2067 r2j)',
          '  python3 tools/page-audit/queue.py done-when <id> "<clause>; <clause>"  (refused when no clause is staging-checkable; only then, with',
          '  --live-only "<why only live shows it>")',
          '- Its scope (the site files it touches, app/… or website/…; tools/… for this repository\'s own tooling): python3 tools/page-audit/queue.py plan <id> --scope "<paths>"',
          '- All three (goal, Done when, scope) before "planned": a delivery takes only a ticket with all three written (#2061 r2e; #1144 was delivered with none).',
          '- An AUDIT ticket (Found, Diagnosing, Confirmed) has no Planning: goal and done-when on it are refused. Instead, one command opens its',
          '  Work ticket at Planning with all three and its plan record, and replaces the Audit ticket (#2067 r2g; #684): python3 tools/page-audit/queue.py',
          '  open-work <id> --goal "<the outcome>" --done-when "<clause>; <clause>" --scope "<paths>" [--what "<the fix, one line>"]. Nothing else on it.',
          '- Then: python3 tools/page-audit/run_record.py record <id> decision --role project-manager --note "PM plan (#2035): planned — <one line: what you wrote, the decision cited>"',
          '- A real gap (a decision not set, a Founder ruling): instead record ONE question: python3 tools/page-audit/run_record.py record <id> question --note "<exactly what is missing and who decides it>"',
          '- FIRST, before writing anything: is it already done on live? Check the live mirror and main. If it is, record (instead of planning it):',
          '  python3 tools/page-audit/run_record.py record <id> decision --role project-manager --note "PM plan (#2035): already done — <the evidence>"',
          '  The evidence is a commit, a file:line on the live mirror (traverse-3way-sync/…:N), a passing test you ran (its name and N of N), or a',
          '  live-read row. "Likely", "should", "appears" or anything you did not check is no claim and is not counted (#2061). The site sends a',
          '  counted claim to the verifier, who proves it on live before the ticket closes. No longer wanted: say so in its plan record.',
          '', 'End with exactly one last line: RESULT: done — <n> planned, <m> asked | RESULT: refused — <why>.']
    return '\n'.join(L)


def deliver_brief(g, key):
    ids = [int(t['id']) for t in g['tickets']]; lead = ids[0]
    L = ['TASK BRIEF · the deciding PM\'s delivery (#%d, Jason\'s rulings of 2026-12-16, move 13497) · pm-run %s · group "%s" · tickets %s' % (
        TICKET, key, g['group'], ', '.join('#%d' % i for i in ids)),
        'You are the builder the Project Manager calls within its run: build ONE coherent release that makes these tickets\' Done when true,',
        'test it, and send it with send.py. Then record it and end. The PM run already decided them (Do) and checked their scope and Done when.', '',
        '1. The tickets']
    for t in g['tickets']:
        v = t.get('verdict') or {}
        L += ['- #%d %s' % (int(t['id']), t.get('title') or ''),
              '  What: ' + short(t.get('what'), 1500), '  Goal: ' + short(t.get('goal') or 'none written', 300),
              '  Done when: ' + short(t.get('done_when') or 'none written', 600),
              '  In scope: ' + short(t.get('in_scope') or 'not written', 600), '  The PM\'s triage: ' + short(v.get('why'), 400)]
    L += ['', '2. The team (the PM\'s call)',
          '- You (the builder), then the verifier after Live and the byte check (the site starts it on that event: TaskCall::onLive).',
          '- ' + ('The Design reviewer reviews it on staging (a visitor sees it): keep decisions/0058 §11, R17 at 1280 and 390.' if 'design' in g['team'] else 'No Design reviewer: no visitor sees it. If your change turns out visible to visitors, say so in your result.'),
          '- ' + ('The %s (Tier 4) reviews it on staging with the Prior Ruling Check (money, privacy or access).' % (g.get('tier4_exec') or 'executive over its lane') if 'tier4' in g['team'] else 'No Tier 4 review: nothing high-risk (money, privacy, access). If it touches any, say so in your result.'),
          '', '3. How (the rules that apply; read each before writing)',
          '- CLAUDE.md (loaded) and handoffs/builder-playbook.md: R3 build on what is there (git grep decisions/ and the live mirror first, cite what is set); R7 end to end; R10 the release path; R16 faq.md; R29 no real money; R37 PHP 8.0.',
          '- The live mirror is traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/). Start every file from it; build in a folder OUTSIDE the mirror (send.py puts the mirror back from its own commit).',
          '- Claim before writing: python3 tools/page-audit/checkout.py claim <path>[::<fn>,…] --change|--add --ticket %d --why "<one line>".' % lead,
          '- Test the happy path, the failures and the recovery (php -l every PHP file; the area\'s tools/*-tests where they exist; a test database is running: MariaDB at 127.0.0.1, user tv, password tv; lv_main and tvh hold the live tables\' structure, no rows, when live-read/schema.json says it was read; a design-harness test (tools/order-tests) with DB_DATABASE=tvh).',
          '- release.json: {"ticket": %d, "team_ticket": %d, "title": …, "why": …}; the zip holds real paths (app/…, website/…) and an FAQ entry for what changed, as its own file under app/ui/faq/<topic>/ (tools/page-audit/faq_split.py new gives its path; never wait on another release for it).' % (lead, lead),
          '- Send: python3 tools/page-audit/send.py <zip> --mirror traverse-3way-sync --team-ticket %d --note "<what>; built on Sync: <the mirror\'s last Sync commit time>". Then name it on the ticket: python3 tools/page-audit/queue.py release %d <zip name> --as "$QUEUE_AS". The job hands it over on a claude/ PR for release-send\'s gates (tools/pm-task/handoff_land.py); never push.' % (lead, lead),
          '- A re-take whose release was withdrawn by its checks (its "retake" says what they found): fix exactly that, and send it again under a new name (<zip>-2) with "replaces": ["<the withdrawn zip>"] in release.json; nothing else changes.',
          '- A tools-only change (this repository only, no site file): no zip and no send.py; commit it on the branch pm-task-$CALL (git checkout -b pm-task-$CALL && git add <paths> && git commit) and stop; never push or merge: the job opens its PR for review (tools/pm-task/handoff_land.py).',
          '- Never: a live-site action, a real payment, a file outside its claims, a drop (the zip check blocks drops).',
          '', '4. When you cannot',
          '- A real gap (a decision not set, a key, money): record one question on the ticket (python3 tools/page-audit/run_record.py record %d question --as "$QUEUE_AS" --note "<exactly what is missing and who decides it>") and end with RESULT: question — <it>.' % lead,
          '- A step no agent run can do (it needs a person-attended session: a login, a device, a judgment no decision covers): record it once (python3 tools/page-audit/run_record.py record %d decision --role project-manager --as "$QUEUE_AS" --note "PM delivery (#2035) step: route: session, because <why>.") and end with RESULT: question — <it>. The site opens one help request on the ticket (Waiting on a session, the CEO\'s lane), never a new ticket (#2035 r3f).' % lead,
          '- Already true on live: end with RESULT: refused — already done: <evidence>, where the evidence is a commit, a file:line on the live mirror, a passing test you ran (its name and N of N) or a live-read row. "Likely", "should", "appears" or anything you did not run is no claim and is not counted (#2061): the ticket is delivered again. A counted claim goes to the verifier, who proves it on live before the ticket closes. In a group, say each ticket\'s own claim as "#N already done: <evidence>".',
          '- Part of it only: say "partial: <what is left>" in the RESULT line; the ticket stays open with the rest added to its Done when.',
          '- No build at all (#2061 r2e): a Done when that is a dated event or a measure over runs, or an umbrella over child tickets, record one question saying "not a buildable release: <the event>"; a ticket that is a review\'s record, say "a review record, not a build: route to the reviewers". The PM makes it a watched condition or sends it to its reviewer lane.',
          '- In a group, each ticket gets its own result: a question about one ticket goes on that ticket only, and the RESULT line names each ("#N done: …; #M question: …").',
          '', 'End with exactly one last line: RESULT: done — <zip name> | RESULT: question — <the question> | RESULT: refused — <why>.']
    return '\n'.join(L)


def sent_zip(data):
    """#2061 r2e: the zip a builder's send.py call sent (its command named it and its output did not refuse it), '' when none."""
    msgs = data if isinstance(data, list) else [data]
    cmds = {}
    for m in msgs:
        for c in ((m.get('message') or {}).get('content') or []) if isinstance(m, dict) else []:
            if not isinstance(c, dict):
                continue
            if c.get('type') == 'tool_use':
                z = re.search(r'send\.py\s+(?:\S*/)?([\w.-]+\.zip)\b', str((c.get('input') or {}).get('command') or ''))
                if z:
                    cmds[c.get('id')] = z.group(1)
            elif c.get('type') == 'tool_result' and c.get('tool_use_id') in cmds:
                out = c.get('content'); out = ' '.join(x.get('text', '') for x in out if isinstance(x, dict)) if isinstance(out, list) else str(out or '')
                if c.get('is_error') or re.search(r'\bRefused\b|\bnot sent\b|Traceback', out):
                    cmds.pop(c.get('tool_use_id'))
                else:
                    cmds[c.get('tool_use_id')] = cmds[c.get('tool_use_id')] + '\0ok'
    ok = [z[:-3] for z in cmds.values() if z.endswith('\0ok')]
    return ok[-1] if ok else ''


def group_status(sts):
    """#2061 r2e: a group's summary status from its tickets' own ("done" only when every ticket's is; #160 and #81 were partial)."""
    sts = [s for s in sts if s]
    return '' if not sts else sts[0] if len(set(sts)) == 1 else 'mixed'


def jason_asked(t):
    """#2061 r2e (the CEO's guard): Jason's own requests ("Asked by Jason", expedited on his recorded direction) come first in the order."""
    return isinstance(t, dict) and bool(re.search(r'\bJason\b|\bFounder\b', str(t.get('asked_by') or '')) or t.get('expedited'))


def result(path):
    """The builder call's RESULT line from its execution file: (status, line). No RESULT line is a failure."""
    text = ''; data = []
    try:
        data = json.load(open(path))
        for m in data if isinstance(data, list) else [data]:
            if isinstance(m, dict) and m.get('type') == 'result':
                text = str(m.get('result') or '')
            elif isinstance(m, dict) and m.get('type') == 'assistant':
                for c in (m.get('message') or {}).get('content') or []:
                    if isinstance(c, dict) and c.get('type') == 'text':
                        text = c.get('text') or text
    except Exception as e:
        return 'failed', 'the call left no readable steps (%s)' % str(e)[:120]
    ms = re.findall(r'RESULT:\s*(done|question|refused)\s*[—-]+\s*(.+)', text)
    if not ms:
        z = sent_zip(data)
        if z:   # #2061 r2e (the CEO's guard): the call hit its max turns after send.py took its zip: done, on that evidence
            return 'done', '%s (send.py sent it; the call ended at its max turns before its RESULT line)' % z
        return 'failed', 'the call ended with no RESULT line'
    st, line = ms[-1]
    return st, short(line.strip().splitlines()[0], 300)


def queue_ok(path):
    """#2061 r2a: the direct queue read (/api/queue-read.php) is used only when it is the export the browser read makes: ok true, at
    least one ticket, each with its id, stage and words (what, done_when, history), so batches and do-groups read it unchanged."""
    try:
        with open(path, encoding='utf-8') as fh:
            q = json.load(fh)
    except (OSError, ValueError) as e:
        return False, 'not JSON (%s)' % str(e)[:80]
    if not isinstance(q, dict) or q.get('ok') is not True:
        return False, 'the site said: %s' % (((q or {}).get('error') or {}).get('message') if isinstance(q, dict) and isinstance(q.get('error'), dict) else 'not ok')
    ts = q.get('tickets')
    if not isinstance(ts, list) or not ts or q.get('n') != len(ts):
        return False, 'no tickets (n=%s)' % q.get('n')
    need = ('id', 'stage_key', 'title', 'what', 'done_when', 'history', 'releases')
    bad = [str(t.get('id', '?')) for t in ts if not isinstance(t, dict) or any(k not in t for k in need)]
    if bad:
        return False, 'tickets without the export\'s fields: #' + ', #'.join(bad[:5])
    return True, '%d open tickets, %d release records%s' % (len(ts), len(q.get('releases') or []), ('; not read: ' + '; '.join(map(str, q['errors'][:3]))) if q.get('errors') else '')


def now_utc(s=''):
    import datetime
    return _when(s) or datetime.datetime.now(datetime.timezone.utc).replace(tzinfo=None)


# ---- the Batch lane for triage (#2035; Jason, 2026-12-17, move 16154: a sweep this size goes by the Batch API, half price, from the
# API credit, counted, under --max-usd; tools/batch/batch.py). A thinking-only step: no tools, so the ticket's words, the open queue's
# titles and the decisions' names travel in the prompt, and the executives' spot-check (a session, with git grep) checks what closes.
BATCH_SYSTEM = ('You are Traversence\'s Project Manager (role 8), the deciding PM of ticket #%d. You answer with the verdicts JSON only, '
                'in one ```json block, nothing after it.' % TICKET)


def batch_prompt(batch_path):
    b = json.load(open(batch_path))
    tool_free = brief(batch_path, 'the JSON block of your answer')
    # the session brief's tool steps don't apply here: say so once, and the words a verdict can cite come in the prompt
    tool_free = re.sub(r'Every ticket listed above exactly once;.*', 'Every ticket listed above exactly once; "why" at most 300 characters. '
                       'Answer with the JSON in one ```json block and nothing after it.', tool_free, flags=re.S)
    root = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
    decisions = sorted(os.path.basename(p)[:-3] for p in glob.glob(os.path.join(root, 'decisions', '0*.md')))
    idx = b.get('index')
    index = json.load(open(idx)) if idx and os.path.exists(idx) else []
    return (tool_free + '\n\nThis call has no tools (the Batch API): you cannot run git grep. Cite a decision by its file name below and a ticket '
            'or release by its number from the words given; where you cannot check that something is already set or done, choose do.\n\n'
            '<decisions>\n' + '\n'.join(decisions) + '\n</decisions>\n\n<open_queue_index>\n' +
            '\n'.join('#%s %s (%s, %s)' % (x.get('id'), x.get('title'), x.get('lane'), x.get('stage')) for x in index) +
            '\n</open_queue_index>\n\n<tickets>\n' + json.dumps(b['tickets'], ensure_ascii=False, indent=1) + '\n</tickets>\n')


def batch_jobs(bdir, out, model='claude-opus-5-5'):
    """One Batch API job per batch file (tools/batch/batch.py's jobs.jsonl), each on #2035."""
    n = 0
    with open(out, 'w') as f:
        for p in sorted(glob.glob(os.path.join(bdir, 'b*.json'))):
            k = len(json.load(open(p))['tickets'])
            f.write(json.dumps({'id': 'triage-' + os.path.basename(p)[:-5], 'ticket': TICKET, 'model': model, 'effort': 'medium',
                                'max_tokens': 32000, 'expect_tokens': 220 * k + 2000, 'system': BATCH_SYSTEM, 'prompt': batch_prompt(p)},
                               ensure_ascii=False) + '\n')
            n += 1
    return n


def answer_json(text):
    """The verdicts object in an answer: its last ```json block, else its last {...} that reads."""
    blocks = re.findall(r'```(?:json)?\s*(\{.*?\})\s*```', text or '', re.S)
    for c in reversed(blocks):
        try:
            return json.loads(c)
        except ValueError:
            pass
    i = (text or '').find('{')
    while i >= 0:
        try:
            return json.loads(text[i:text.rindex('}') + 1])
        except ValueError:
            i = text.find('{', i + 1)
    return None


def batch_verdicts(fetch_dir, bdir, out):
    """batch.py fetch's answers (<job id>.md) to verdicts/b*.json, each checked as the session's are (a batch that fails is left)."""
    os.makedirs(out, exist_ok=True)
    r = {'ok': 0, 'bad': 0, 'lines': []}
    for p in sorted(glob.glob(os.path.join(bdir, 'b*.json'))):
        name = os.path.basename(p)
        ap_ = os.path.join(fetch_dir, 'triage-' + name[:-5] + '.md')
        v = answer_json(open(ap_).read()) if os.path.exists(ap_) else None
        b = json.load(open(p))
        if not isinstance(v, dict):
            r['bad'] += 1; r['lines'].append('%s: no verdicts in the answer' % name); continue
        v['batch'] = name
        idx = b.get('index')
        open_ids = {int(t['id']) for t in json.load(open(idx))} if idx and os.path.exists(idx) else None
        bad = problems(b, v, open_ids)
        json.dump(v, open(os.path.join(out, name), 'w'), ensure_ascii=False, indent=1)
        if bad:
            r['bad'] += 1; r['lines'].append('%s: %s' % (name, '; '.join(bad[:4])))
        else:
            r['ok'] += 1; r['lines'].append('%s: ok, %d verdicts' % (name, len(v['tickets'])))
    return r


# ---- the daily burn-down on #2035 (Jason, 2026-12-17, move 16154: get the open tickets to zero) -------------------------------------
JASON = re.compile(r'\bjason\b', re.I)


def burndown(q, done_dir, prev_path, now, hours=STALE_HOURS):
    """{'line', 'state'}: today's open count and what left since the last burn-down (prev_path: its state on main), split by how it left:
    merged, closed or done by a triage apply (the plans' groups, retire and done), else verified Done by the delivery flow; Jason's own
    requests (asked_by) open and finished; the open ones by their latest verdict (do, tier5, none) and how many are stale."""
    ts = [t for t in q.get('tickets', []) if int(t.get('id') or 0) > 0 and int(t['id']) != TICKET]
    ids = {int(t['id']) for t in ts}
    prev = {}
    if prev_path and os.path.exists(prev_path):
        try:
            prev = json.load(open(prev_path))
        except ValueError:
            prev = {}
    merged, closed, tdone = set(), set(), set()
    for p in glob.glob(os.path.join(done_dir or '', 'apply-*.json')):
        try:
            pl = json.load(open(p))
        except ValueError:
            continue
        for g in pl.get('groups', []):
            merged |= {int(x) for x in g.get('replaces', []) if int(x) != int(g.get('anchor') or 0)}
        closed |= {int(d['id']) for d in pl.get('retire', [])}
        tdone |= {int(d['id']) for d in pl.get('done', [])}
    was = {int(i) for i in prev.get('open', [])}
    left = was - ids
    lm, lc, ltd = left & merged, left & closed - merged, left & tdone - merged - closed
    lv = left - lm - lc - ltd
    jason_was = {int(i) for i in prev.get('jason', [])}
    jason = {int(t['id']) for t in ts if JASON.search(str(t.get('asked_by') or '')) or JASON.search(str(t.get('created_by') or ''))}
    latest = latest_verdicts(done_dir)
    by = {}
    for i in ids:
        k = latest.get(i) or 'none'
        by[k] = by.get(k, 0) + 1
    st = stale_ids(q, latest, now, hours)
    since = (' since %s' % prev['at']) if prev.get('at') else ''
    line = ('Burn-down (#%d), %s UTC: %d open%s; left%s: %d (%d merged, %d closed, %d done by triage, %d verified Done by delivery); '
            'Jason\'s own requests: %d open, %d finished%s; open by verdict: %s; stale (verdict over %dh, nothing since): %d.') % (
        TICKET, now.strftime('%Y-%m-%d %H:%M'), len(ids), (' (was %d)' % len(was)) if prev else '', since, len(left), len(lm), len(lc), len(ltd),
        len(lv), len(jason), len(jason_was - jason), since, ', '.join('%d %s' % (by[k], k) for k in sorted(by)), int(hours), len(st))
    return {'line': line, 'state': {'at': now.strftime('%Y-%m-%d %H:%M'), 'open': sorted(ids), 'jason': sorted(jason), 'counts': {
        'open': len(ids), 'left': len(left), 'merged': len(lm), 'closed': len(lc), 'done_by_triage': len(ltd), 'verified_done': len(lv),
        'jason_open': len(jason), 'jason_finished': len(jason_was - jason), 'by_verdict': by, 'stale': len(st)}}}


def plan_out_state(data, run, step, now=None, prev=None):
    """Pure: (state or None when unchanged, out, why) from one plan call's execution file: out -> the new state; a call that used a
    model while the state says out -> cleared ({'out': False, ...}); else None."""
    now = now or datetime.datetime.now(datetime.timezone.utc)
    out, why, resets = plan_out_of(data)
    stamp = now.strftime('%Y-%m-%dT%H:%M:%SZ')
    run, step, why = str(run)[:40], str(step)[:40], ' '.join(str(why).split())[:200]
    if out:
        cap = (now + datetime.timedelta(hours=PLAN_OUT_MAX_HOURS)).strftime('%Y-%m-%dT%H:%M:%SZ')
        until = resets if resets and resets > stamp else (now + datetime.timedelta(minutes=PLAN_OUT_MINUTES)).strftime('%Y-%m-%dT%H:%M:%SZ')
        until = min(until, cap)
        return {'out': True, 'since': stamp, 'until': until, 'why': why, 'run': run, 'step': step,
                'source': 'tools/pm-run/triage.py plan-out (#2067 r5b; decisions/0183 note 8)'}, True, why
    if why == 'used' and isinstance(prev, dict) and prev.get('out'):
        return {'out': False, 'since': stamp, 'why': 'run %s %s used a model: the plan pool answers again' % (run, step), 'run': run, 'step': step,
                'source': 'tools/pm-run/triage.py plan-out (#2067 r5b)'}, False, 'used'
    return None, False, why


def plan_out_cli(a):
    try:
        data = json.load(open(a.args[0]))
    except Exception:
        data = []
    path = a.plan_state or PLAN_STATE
    try:
        prev = json.load(open(path))
    except Exception:
        prev = None
    st, out, why = plan_out_state(data, a.run, a.step, prev=prev)
    if st is not None and a.commit:
        sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
        import checkout
        old_rel, old_norm = checkout.REL, checkout.norm
        checkout.REL, checkout.norm = PLAN_STATE, (lambda d: d if isinstance(d, dict) else {})
        try:
            checkout.commit_to_main(lambda d: (d.clear(), d.update(st), True)[-1], 'Plan pool (#2067 r5b): %s (run %s, %s)' % ('out' if out else 'answers again', a.run, a.step))
        finally:
            checkout.REL, checkout.norm = old_rel, old_norm
    elif st is not None:
        json.dump(st, open(path, 'w'), indent=1)
    print('out=%d' % out)
    if out:
        r, because = two_pools('agent', '', a.step, plan_pool(st))
        print('route=' + r); print('because=' + because.replace('\n', ' ')[:500])
    else:
        print('route='); print('because=' + ' '.join(str(why).split())[:200])
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['batches', 'batch-jobs', 'batch-verdicts', 'burndown', 'brief', 'check', 'sample', 'review-brief', 'check-review', 'plan', 'cost', 'capacity', 'do-groups', 'deliver-brief', 'result', 'route', 'routes', 'plan-out', 'plan-brief', 'queue-ok', 'ticket-result', 'group-status', 'taken', 'plan-take', 'record-acts', 'lost-verifies'])
    ap.add_argument('args', nargs='*')
    ap.add_argument('--out'); ap.add_argument('--size', type=int, default=30); ap.add_argument('--max', type=int, default=0)
    ap.add_argument('--done'); ap.add_argument('--per-lane', type=int, default=4); ap.add_argument('--review')
    ap.add_argument('--key'); ap.add_argument('--move', type=int, default=0); ap.add_argument('--summary'); ap.add_argument('--index')
    ap.add_argument('--tickets', default=''); ap.add_argument('--urgent', action='store_true'); ap.add_argument('--mode', default='triage')
    ap.add_argument('--plans')
    ap.add_argument('--support-moves', default='')   # move 1210: main's releases/support-moves.json (default: beside --moves)
    ap.add_argument('--locks', default='')   # plan-take: main's releases/pm-locks.json (#2067 r6)
    ap.add_argument('--moves', default=''); ap.add_argument('--run', default=''); ap.add_argument('--as', dest='as_', default='')
    ap.add_argument('--ids', default=''); ap.add_argument('--acts', default='')
    ap.add_argument('--stale-hours', type=float, default=0); ap.add_argument('--now', default='')
    ap.add_argument('--model', default='claude-opus-5-5'); ap.add_argument('--history', default='')
    ap.add_argument('--plan-state', default='')   # #2067 r5b: releases/plan-pool.json
    ap.add_argument('--step', default='triage'); ap.add_argument('--commit', action='store_true')
    a = ap.parse_args(argv)
    if a.cmd == 'batches':
        q = json.load(open(a.args[0]))
        os.makedirs(a.out, exist_ok=True)
        skip = triaged_ids(a.done)
        st = stale_ids(q, {i: v for i, v in latest_verdicts(a.done).items() if i in skip}, now_utc(a.now), a.stale_hours) if a.stale_hours > 0 else {}
        st.update(answered_ids(q, {i: v for i, v in latest_verdicts(a.done).items() if i in skip}))   # #2067 r2k: released by the Founder's answer
        st.update({i: w for i, w in overdue_retriage_ids(q).items() if i not in st})   # #2067 r4c: the overdue check's re-triage
        for t in q.get('tickets', []):
            if int(t.get('id') or 0) in st:
                t['retriage'] = st[int(t['id'])]
        bs = make_batches(q, max(4, a.size), a.max, skip - set(st))
        index = [{'id': t['id'], 'title': t.get('title'), 'lane': lane_of(t), 'stage': t.get('stage') or t.get('stage_key')} for t in q.get('tickets', [])]
        json.dump(index, open(os.path.join(a.out, 'index.json'), 'w'), ensure_ascii=False)
        for n, b in enumerate(bs):
            json.dump({'lane': ', '.join(sorted({lane_of(t) for t in b})), 'index': os.path.join(a.out, 'index.json'), 'tickets': b}, open(os.path.join(a.out, 'b%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
        print('matrix=' + json.dumps(['%03d' % n for n in range(len(bs))]))
        print('n=%d' % len(bs))
        print('tickets=%d' % sum(len(b) for b in bs))
        print('stale=%d' % sum(1 for b in bs for t in b if t.get('retriage')))
        return 0
    if a.cmd == 'batch-jobs':
        n = batch_jobs(a.args[0], a.out, a.model)
        print('jobs=%d' % n); return 0
    if a.cmd == 'batch-verdicts':
        r = batch_verdicts(a.args[0], a.args[1], a.out)
        print('\n'.join(r['lines'])); print('ok=%d' % r['ok']); print('bad=%d' % r['bad']); return 0
    if a.cmd == 'burndown':
        b = burndown(json.load(open(a.args[0])), a.done, a.history, now_utc(a.now), a.stale_hours or STALE_HOURS)
        if a.out:
            json.dump(b['state'], open(a.out, 'w'), ensure_ascii=False, indent=1)
        print('line=' + b['line']); return 0
    if a.cmd == 'brief':
        print(brief(a.args[0], a.args[1])); return 0
    if a.cmd == 'check':
        b = json.load(open(a.args[0]))
        try:
            v = json.load(open(a.args[1]))
        except Exception as e:
            print('The verdicts file does not read as JSON: %s' % e); return 1
        idx = b.get('index')
        open_ids = {int(t['id']) for t in json.load(open(idx))} if idx and os.path.exists(idx) else None
        bad = problems(b, v, open_ids)
        print('\n'.join(bad) if bad else 'ok: %d verdicts' % len(v['tickets']))
        return 1 if bad else 0
    if a.cmd == 'sample':
        s = sample(a.args[0], a.args[1], a.per_lane)
        json.dump(s, open(a.out, 'w'), ensure_ascii=False, indent=1)
        print('n=%d' % len(s['items'])); return 0
    if a.cmd == 'review-brief':
        print(review_brief(a.args[0], a.args[1])); return 0
    if a.cmd == 'check-review':
        s = json.load(open(a.args[0]))
        try:
            r = json.load(open(a.args[1]))
        except Exception as e:
            print('The review file does not read as JSON: %s' % e); return 1
        bad = review_problems(s, r)
        print('\n'.join(bad) if bad else 'ok: %d reviews' % len(r['reviews']))
        return 1 if bad else 0
    if a.cmd == 'plan':
        review = json.load(open(a.review)) if a.review and os.path.exists(a.review) else {}
        idx = a.index or os.path.join(a.args[0], 'index.json')
        open_ids = {int(t['id']) for t in json.load(open(idx))} if os.path.exists(idx) else None
        p, s = plan(a.args[0], a.args[1], review, a.key, a.move, open_ids)
        bad = plan_problems(p)
        if bad:
            print('The plan is refused: ' + '; '.join(bad[:5])); return 1
        os.makedirs(os.path.dirname(a.out) or '.', exist_ok=True)
        json.dump(p, open(a.out, 'w'), ensure_ascii=False, indent=1)
        if a.summary:
            json.dump(s, open(a.summary, 'w'), ensure_ascii=False, indent=1)
        c = s['counts']
        print('line=%d tickets: %d do, %d merge, %d close, %d done, %d tier5; the executives agreed with %d of %d spot-checked' % (
            s['tickets'], c['do'], c['merge'], c['close'], c['done'], c['tier5'], s['spot_check']['agreed'], s['spot_check']['sampled']))
        print('n=%d' % s['tickets'])
        return 0
    if a.cmd == 'cost':
        print('usd=%.2f' % cost(a.args)); return 0
    if a.cmd == 'capacity':
        try:
            h = json.load(open(a.args[0]))
        except Exception as e:
            h = {}
        ok, why = capacity(h)
        print('ok=%d' % ok); print('why=' + why.replace('\n', ' ')[:400]); return 0
    if a.cmd == 'do-groups':
        only = {int(x) for x in re.findall(r'\d+', a.tickets)} or None
        ps = [] if a.plans else None
        acts = []
        gs, skipped = do_groups(json.load(open(a.args[0])), a.done, a.max, only, ps, acts, load_moves(a.moves, a.support_moves) if a.moves else None, a.run, held=scope_held)
        if a.acts:   # #2061 r2e: the PM's one-time moves (watched conditions, review routes, one escalation), recorded by the read job
            json.dump(acts, open(a.acts, 'w'), ensure_ascii=False, indent=1)
            print('acts=%d' % len(acts))
        if a.plans:   # the plan step's groups (#2035 r3): the Do tickets whose scope or Done when is missing, planned in this run
            pg = plan_groups(ps, a.max); os.makedirs(a.plans, exist_ok=True)
            for n, g in enumerate(pg):
                json.dump(g, open(os.path.join(a.plans, 'p%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
            print('pmatrix=' + json.dumps(['%03d' % n for n in range(len(pg))]))
            print('pn=%d' % len(pg))
        os.makedirs(a.out, exist_ok=True)
        for n, g in enumerate(gs):
            json.dump(g, open(os.path.join(a.out, 'g%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
        print('matrix=' + json.dumps(['%03d' % n for n in range(len(gs))]))
        print('n=%d' % len(gs))
        print('skipped=' + ', '.join('%d %s' % (c, w) for w, c in sorted(skipped.items())))
        return 0
    if a.cmd in ('route', 'routes'):
        try:
            h = json.load(open(a.args[0]))
        except Exception as e:
            h = {'_http': 'unreadable answer (%s)' % str(e)[:80]}
        code = a.args[2] if a.cmd == 'route' and len(a.args) > 2 else a.args[1] if a.cmd == 'routes' and len(a.args) > 1 else ''
        if code:   # the HTTP status curl wrote, said in the reason when there is no answer
            h['_http'] = 'no answer within the time limit (curl 000)' if code in ('000', '0') else 'HTTP ' + code
        pool = plan_state(a.plan_state) if a.plan_state else None
        if a.cmd == 'route':
            r, why = route(h, a.args[1], a.urgent, plan=pool)
            print('route=' + r); print('because=' + why.replace('\n', ' ')[:500]); return 0
        rs, ok = routes(h, a.mode, plan=pool)
        print('ok=%d' % ok)
        print('why=' + '; '.join('%s: %s' % (st, why) for st, (r, why) in rs.items() if r == 'wait').replace('\n', ' ')[:600])
        print('line=' + '; '.join('%s: route: %s, because %s' % (st, r, why) for st, (r, why) in rs.items()).replace('\n', ' ')[:1500])
        for st, (r, why) in rs.items():
            print('route_%s=%s' % (st, r))
        return 0
    if a.cmd == 'plan-out':   # #2067 r5b: a plan call's execution file -> the plan pool's state (out=1|0, route, because)
        return plan_out_cli(a)
    if a.cmd == 'plan-brief':
        print(plan_brief(json.load(open(a.args[0])), a.key or '')); return 0
    if a.cmd == 'deliver-brief':
        print(deliver_brief(json.load(open(a.args[0])), a.key or '')); return 0
    if a.cmd == 'group-status':
        print(group_status(a.args)); return 0
    if a.cmd == 'plan-take':   # #2067 r6: the plan group after the takes since the read, else its next candidate (move 17277)
        g = json.load(open(a.args[0]))
        try:
            locks = json.load(open(a.locks)) if a.locks else None
        except Exception:
            locks = None
        g2, left, took = plan_take(g, load_moves(a.moves, a.support_moves) if a.moves else [], a.run, locks)
        json.dump(g2, open(a.args[0], 'w'), ensure_ascii=False, indent=1)
        for i, w in left:
            print('left=%d\t%s' % (i, ' '.join(str(w).split())[:300]))
        print('took_next=' + took)
        print('ids=' + ' '.join(str(t['id']) for t in g2['tickets']))
        return 0
    if a.cmd == 'lost-verifies':   # #2172: ids=… (the order they are taken in)
        q = json.load(open(a.args[0])); L = lost_verifies(q)
        for i, w in L:
            print('lost=%d\t%s' % (i, w))
        print('ids=' + ' '.join(str(i) for i, _ in L)); return 0
    if a.cmd == 'taken':   # #2061 r2e: exit 1 with who holds it when a session or another run took the ticket since the read
        w = taken(load_moves(a.moves or os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'releases', 'queue-moves.json'), a.support_moves), int(a.args[0]), a.run)
        print(w); return 1 if w else 0
    if a.cmd == 'record-acts':   # #2061 r2e: each act once; support move 494: as a run record on the support queue (run_record.py)
        import subprocess
        q = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit', 'run_record.py')
        for x in json.load(open(a.args[0])):
            cmd = ['python3', q, 'record', str(int(x['id'])), x['kind'], '--note', x['note']] + (['--role', 'project-manager'] if x['kind'] == 'decision' else []) + (['--as', a.as_] if a.as_ else [])
            r = subprocess.run(cmd, capture_output=True, text=True)
            print('#%d %s: %s' % (int(x['id']), x['kind'], (r.stdout or r.stderr).strip().splitlines()[-1:] or ['?']))
        return 0
    if a.cmd == 'ticket-result':
        ids = [int(x) for x in re.findall(r'\d+', a.ids)]
        asked = asked_in(load_moves(a.moves, a.support_moves), a.as_, int(a.args[2])) if a.moves and a.as_ else ''
        st, why = ticket_result(a.args[0], a.args[1], int(a.args[2]), ids, asked)
        print('status=' + st); print('why=' + why.replace('\n', ' '))
        if st == 'partial':
            print('rest=' + rest_of(a.args[1]).replace('\n', ' '))
        x = result_act(st, why, int(a.args[2]), a.run)
        if x:   # #2061 r2e: the PM's move for a ticket its builder found an event, an umbrella or a review record (once: delivery() never re-takes it)
            print('act_kind=' + x['kind']); print('act_note=' + x['note'].replace('\n', ' '))
        return 0
    if a.cmd == 'queue-ok':
        ok, why = queue_ok(a.args[0])
        print(('queue read: ' if ok else 'queue read unusable: ') + why); return 0 if ok else 1
    if a.cmd == 'result':
        st, line = result(a.args[0])
        print('status=' + st); print('line=' + line.replace('\n', ' ')); return 0


if __name__ == '__main__':
    sys.exit(main())
