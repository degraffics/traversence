#!/usr/bin/env python3
"""pm-task.yml's helper (decisions/0182 §2.3-2.4; release 2, move 923).

  outcome.py check             # the payload is sane (env TICKET, KIND, CALL, AS, MAX_TURNS, MINUTES): exit 1 if not
  outcome.py read <exec.json>  # the call's verdict from its RESULT line -> $GITHUB_OUTPUT status, line (always exit 0)
  outcome.py post              # one queue record on the ticket: "Task call <call>: done|timeout|refused|failed|stale|asked · …"

It never retries: a failure is posted once, and the site turns it into an incident and the PM's help request.
#628 (2026-12-10): an apply is "done" only when its zip reached main (releases/inbox/<zip> in main's history; land.py lands it):
call 21-261210163003 said done with PR #2175 unmerged. An apply that apply_draft.py refused only because the draft's fingerprint
no longer matches the live file is "stale": the site redrafts it on the live copy (DraftCheck::onStaleApply), no failure counted.
#1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a tools-only apply names no zip; it is "done" only when main holds the commit of
its branch pm-task-<call> (land.py's line, checked here against main again), and its line then ends "landed on main with no site
release (<commit>)", which the site reads (DraftCheck::LANDED) and checks itself before it counts.
Help plan G17: a scope or collect call that recorded its one question ends "RESULT: question", posted "asked": its result, neither a
failure nor a help request (TaskCall::onAsked); the role the question names answers it.
"""
import json, os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import land

KINDS = ('apply', 'verify', 'collect', 'scope', 'approve', 'mockup', 'design-review', 'release-review')   # #628 R3: the Planning gate's scope and approve calls; R4: its design calls; #1136 r7: a held agent release's reviews
RESULT = re.compile(r'^RESULT:\s*(pass|fail|refused|stale|question|unread)\b\s*[—:\-]*\s*(.*)$', re.M | re.I)
MAP = {'pass': 'done', 'fail': 'failed', 'refused': 'refused', 'stale': 'stale', 'question': 'asked', 'unread': 'unread'}
# #1126: Claude's usage or rate limit stopped the session (its words, or a rejected rate-limit status): the machinery's, never the ticket's.
# TaskCall::USAGE_WORDS reads USAGE_LINE: the ticket is Delayed at its stage and its call starts again when capacity returns.
USAGE = re.compile(r"\b(?:Claude (?:AI )?usage limit (?:reached|hit)|you(?:'ve| have) hit your (?:usage |weekly |session )?limit|rate_limit_error|"
                   r"(?:usage|rate) limit (?:reached|exceeded)|overloaded_error)\b", re.I)
USAGE_LINE = 'the machinery: usage-stopped (Claude\'s usage or rate limit stopped the session before its verdict)'
# apply_draft.py's fingerprint refusal, in its own words or a session's (calls 4-261210163002, 891-261210163003: "apply_draft refused: the
# draft's fingerprint … doesn't match the live file"). Only that: an OLD block that no longer matches stays a failure.
STALE = re.compile(r'fingerprint\b.{0,160}?(?:live file is [0-9a-f]{16}|(?:doesn\'t|does not|didn\'t|did not) match|mismatch)|Refused \(stale\)', re.I | re.S)


# #628 (CEO, 2026-12-10: #21's verify, run 48598266078, posted "no execution file" and opened a help request when the job's sign-in
# couldn't reach the site): the words TaskCall::machinery reads as 'site-unreachable' (not counted; the verify is called again).
MACHINERY_SITE = 'the machinery: the live site could not be read by the job\'s live read (3 tries over about 4 minutes); no session was called'
# help plan G25: live-read.mjs exit 2, the site answered but the reader found no tickets (#506 renamed the queue's sections and
# four calls read as the site's outage): TaskCall::machinery reads 'live-read-empty' (no retry, a ticket for the Release & QA lead).
MACHINERY_READER = 'the machinery: the job\'s live read reached the site but its reader found no tickets (live-read-empty; live-read.mjs exit 2); no session was called'


# #2067 r2j (the CEO, 2026-12-17: about half the day's failed verifies failed because the verifier couldn't look: #3, #43, #48, #139,
# #14's m2b "couldn't run here (no schema in the test database)"): "not read" is never a fail. A verify whose look couldn't judge
# (RESULT: unread, or a fail that only says a page or test wasn't read, rendered or run) is "unread": pm-task.yml reads the live
# site again once, with the pages it names, and calls the verify again; still unread after that, it is posted in the words
# TaskCall::machinery reads as 'site-unreachable' (the live site could not be read): called again, not counted, no rework.
UNREAD_WORDS = re.compile(r"\b(?:(?:was|were|is|are)(?:n't| not)|not|never)\s+(?:been\s+)?(?:in\s+(?:the\s+)?live[- ]read|read|rendered|opened|fetched|captured|included)\b"
                          r"|\bnot\s+(?:rendered\s+or\s+read|in\s+(?:the\s+)?live[- ]read(?:/|\s+pages)?)|\bcouldn'?t\s+(?:be\s+)?(?:read|open|look|judge|see\s+it)"
                          r"|\bcould\s+not\s+(?:be\s+)?(?:read|open|judge)|\b(?:couldn'?t|could\s+not|can'?t)\s+run\s+(?:it\s+)?here\b|\bno\s+schema\b|\blive-read/?\s+(?:is\s+)?missing", re.I)
# After 2 tries (the look and its re-read; the senior CEO, 2026-12-17: "cap at 2 tries; after that it goes to the verifier lane as a machine fault,
# never a silent pass"): 'verify-unread' (TaskCall::onVerifyUnread: one ticket for the Release & QA lead, no third try). Until the site knows that
# type, the same words read as 'site-unreachable' (re-called, not counted): never the ticket's failure either way.
MACHINERY_UNREAD = 'the machinery: the live site could not be read for what this ticket\'s Done when names (couldn\'t judge after 2 tries: verify-unread; #2067 r2j)'


def unread(kind, status, line, dw=None):
    """Pure (#2067 r2j): a verify that failed only because it couldn't look is 'unread'; anything else is as it was. dw is the live
    read's donewhen.json: a fail naming a page it lists as not read is unread too."""
    if kind != 'verify' or status != 'failed':
        return status
    if re.match(r'the machinery:|no result from the session|stopped at its max turns|no RESULT line|execution file', line or ''):
        return status
    if UNREAD_WORDS.search(line or ''):
        return 'unread'
    for u in (dw or {}).get('unread') or []:
        if str(u).split(' ')[0] and str(u).split(' ')[0] in (line or ''):
            return 'unread'
    return status


PAGE = re.compile(r'(?<![\w.])(/(?:admin|business|member|account|listing|trvgo|[a-z][\w-]*)(?:/[\w.\-]+)+/?(?:\?[\w=&%.-]+)?)')


def reread_pages(line, dw=None):
    """Pure (#2067 r2j): the pages a re-read opens: those the look's line names by path and those the read couldn't open."""
    out = [m.group(1).rstrip('/.') for m in PAGE.finditer(line or '') if not m.group(1).startswith(('/tmp', '/home', '/usr'))]
    out += [str(u).split(' ')[0] for u in (dw or {}).get('unread') or []]
    return ','.join(dict.fromkeys(p for p in out if p))[:1500]


def stale(kind, status, line):
    """Pure: an apply that failed only on a stale fingerprint is 'stale'; anything else is as it was."""
    if kind != 'apply':
        return 'failed' if status == 'stale' else status
    return 'stale' if status == 'stale' or (status == 'failed' and STALE.search(line or '')) else status


def check(env):
    if not re.fullmatch(r'\d{1,9}', env.get('TICKET', '')):
        return 'no ticket id'
    if env.get('KIND') not in KINDS:
        return 'not a task kind (' + ', '.join(KINDS) + ')'
    call = env.get('CALL', '')
    if not re.fullmatch(r'\d{1,9}-\d{12}', call) or env.get('AS') != 'PM task call (%s)' % call:
        return 'no call id or name'
    for k, hi in (('MAX_TURNS', 200), ('MINUTES', 120)):
        v = env.get(k, '')
        if not v.isdigit() or not 1 <= int(v) <= hi:
            return '%s out of range' % k
    return ''


def limit_tail(msgs):
    """Pure (#1014 move 5014, A0): the run's Claude rate-limit status, when its messages carry one, as ' (limit <type> <status>[ NN%][,
    resets <ISO>Z])' for UsageMeter's second signal; the seven-day window first. '' when none (the execution file may carry none)."""
    seen = []
    for m in msgs:
        if not isinstance(m, dict):
            continue
        info = m.get('rate_limit_info') if m.get('type') == 'rate_limit_event' else None
        if not isinstance(info, dict):
            continue
        kind = str(info.get('rateLimitType') or info.get('rate_limit_type') or 'unknown')
        status = str(info.get('status') or 'unknown')
        if not re.fullmatch(r'\w{1,40}', kind) or not re.fullmatch(r'\w{1,40}', status):
            continue
        u = info.get('utilization')
        pct = '' if not isinstance(u, (int, float)) else ' %s%%' % ('%.1f' % (u * 100 if u <= 1 else u)).rstrip('0').rstrip('.')
        r = info.get('resetsAt', info.get('resets_at'))
        when = ''
        if isinstance(r, (int, float)) and r > 0:
            import datetime
            when = ', resets ' + datetime.datetime.fromtimestamp(r / 1000 if r > 1e11 else r, datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
        seen.append((kind.startswith('seven_day'), ' (limit %s %s%s%s)' % (kind, status, pct, when)))
    week = [t for w, t in seen if w]
    return week[-1] if week else (seen[-1][1] if seen else '')


def verdict(data):
    """-> (status, line) from claude-code-action's execution file (its messages; the last a 'result')."""
    msgs = data if isinstance(data, list) else [data]
    res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), None)
    if res is None:
        return 'failed', 'no result from the session'
    cost = res.get('total_cost_usd')
    tail = ' (cost $%.2f)' % cost if isinstance(cost, (int, float)) else ''
    tail += limit_tail(msgs)
    found = RESULT.findall(str(res.get('result') or ''))
    if not found and (USAGE.search(str(res.get('result') or '')) or re.search(r'\(limit \w+ rejected\b', tail)):
        return 'failed', USAGE_LINE + tail
    if found:
        v, line = found[-1]
        return MAP[v.lower()], (line.strip() or v)[:300] + tail
    if res.get('subtype') == 'error_max_turns':
        return 'failed', 'stopped at its max turns with no RESULT line' + tail
    return 'failed', 'no RESULT line in its answer' + tail


def final(job_result, status, line):
    if status == 'unread':   # #2067 r2j: a look that couldn't judge, with no second look after it: the machinery's, re-called
        return 'failed', MACHINERY_UNREAD + ': ' + line
    if status in ('failed', 'refused', 'stale', 'asked'):
        return status, line
    if status == 'done':
        return ('done', line) if job_result == 'success' else ('failed', 'the job failed after the session said pass: ' + line)
    if job_result == 'cancelled':
        return 'timeout', 'the job stopped before the session gave its verdict'
    return 'failed', 'the job ended (%s) with no verdict' % (job_result or 'unknown')


def note(call, status, line, url):
    return ('Task call %s: %s · %s · run: %s' % (call, status, re.sub(r'\s+', ' ', line).strip(), url))[:4000]


LANDED = re.compile(r'^(pm-task-\d{1,9}-\d{12}) is in main \(([0-9a-f]{40})\b')


def tools_commit(call, why, in_main):
    """The commit a tools-only call landed, from land.py's line, only when it is this call's branch and main holds it (in_main(sha)); else ''."""
    m = LANDED.match(why or '')
    if not m or m.group(1) != 'pm-task-' + (call or ''):
        return ''
    return m.group(2) if in_main(m.group(2)) else ''


def truth(kind, status, line, zipname, sha, why='', commit=''):
    """Pure: an apply is done only when its zip reached main, or (tools-only, no zip) its commit did; else failed, with why (#628: call 21-261210163003, PR #2175)."""
    if kind != 'apply' or status != 'done':
        return status, line
    if not zipname and commit:
        return 'done', '%s · landed on main with no site release (%s)' % (line, commit)
    if not zipname and why and why != 'no zip named on the ticket' and re.match(r'the PR for branch pm-task-|PR #\d+|the branch pm-task-', why):
        # a tools-only call's branch that didn't land says why (call 10-261212071225 read "named no zip" when main kept moving)
        # (the words "named no zip on the ticket" kept: TaskCall::NOT_ON_MAIN reads them)
        return 'failed', 'the session said pass but named no zip on the ticket and its branch did not land on main: %s · %s' % (why, line)
    if not zipname:
        return 'failed', 'the session said pass but named no zip on the ticket (queue.py release): nothing reached releases/inbox · ' + line
    if not sha:
        return 'failed', 'the session said pass but %s is not in releases/inbox on main (%s) · %s' % (zipname, why or 'its PR not merged', line)
    return 'done', '%s · %s reached releases/inbox on main (%s)' % (line, zipname, sha)


def evidence(kind, status, line, zipname, sha):
    """Pure (#1126, #1200's apply 1200-261212125405, the CEO 13:0x UTC): an apply that ran out of turns, or ended with no RESULT line,
    after naming its zip and landing it is judged by its evidence, not its missing line: its zip in releases/inbox on main is what
    "done" means for an apply (truth), and send.py let it in only with its tests and the chain test passing. So it is done, and the
    site goes on to stage and publish it, not to rework. One whose zip did not reach main stays failed (unlanded says why)."""
    if kind != 'apply' or status != 'failed' or not zipname or not sha:
        return status, line
    if not re.match(r'(stopped at its max turns with no RESULT line|no RESULT line in its answer)', line or ''):
        return status, line
    return 'done', 'judged by its evidence (%s): %s reached releases/inbox on main (%s), its checks passed at send' % ((line or '').split(' (cost')[0], zipname, sha) + (' (cost' + line.split(' (cost', 1)[1] if ' (cost' in (line or '') else '')


def unlanded(kind, status, line, zipname, sha, why=''):
    """Pure (help plan G24): a failed apply that named a zip which never reached main says so, so the site doesn't count its
    release move (TaskCall::NOT_ON_MAIN: the ticket goes back to Building); anything else is as it was."""
    if kind != 'apply' or status == 'done' or not zipname or sha or 'is not in releases/inbox on main' in (line or ''):
        return status, line
    return status, '%s · %s is not in releases/inbox on main (%s)' % (line, zipname, why or 'its PR not merged')


def post_argv(env, landed=None, commit=''):
    """landed: (zip, sha on main) for an apply, read from main by post; None reads nothing (a test, or not an apply). commit: a tools-only call's commit on main."""
    status, line = final(env.get('JOB_RESULT', ''), env.get('STATUS', ''), env.get('LINE', ''))
    if landed is not None:
        status, line = evidence(env.get('KIND', ''), status, line, landed[0], landed[1])
        status, line = truth(env.get('KIND', ''), status, line, landed[0], landed[1], env.get('LAND_WHY', ''), commit)
        status, line = unlanded(env.get('KIND', ''), status, line, landed[0], landed[1], env.get('LAND_WHY', ''))
    return ['python3', 'tools/page-audit/queue.py', 'record', env['TICKET'], 'outcome', '--as', env['AS'],
            '--note', note(env['CALL'], status, line, env.get('RUN_URL', ''))]


def main(argv):
    cmd = argv[0] if argv else ''
    if cmd == 'check':
        why = check(os.environ)
        if why:
            sys.exit('Refused: ' + why)
        return 0
    if cmd == 'read':
        if os.environ.get('KIND') == 'verify' and os.environ.get('READ_OK') in ('0', '2'):
            # #628: the site not answering the job's live read is the machinery's (TaskCall::machinery 'site-unreachable'), not the ticket's;
            # help plan G25: a reader that reached the site and found nothing is its own type ('live-read-empty')
            status, line = 'failed', MACHINERY_READER if os.environ.get('READ_OK') == '2' else MACHINERY_SITE
            out = os.environ.get('GITHUB_OUTPUT')
            text = 'status=%s\nline=%s\n' % (status, line)
            open(out, 'a').write(text) if out else print(text, end='')
            return 0
        try:
            data = json.load(open(argv[1])) if len(argv) > 1 and argv[1] else None
            status, line = verdict(data) if data is not None else ('failed', 'no execution file')
            # TaskCall::outcome reads "stale" (taskcall-g17-628.zip, help plan G15): an apply refused only on a stale fingerprint redrafts
            status = stale(os.environ.get('KIND', ''), status, line)
        except (OSError, ValueError) as e:
            status, line = 'failed', 'execution file unreadable: %s' % e
        dw = None
        try:
            dw = json.load(open(os.environ.get('DW_FILE') or 'live-read/donewhen.json'))
        except (OSError, ValueError):
            pass
        status = unread(os.environ.get('KIND', ''), status, line, dw)   # #2067 r2j: not read is never a fail
        pages = reread_pages(line, dw) if status == 'unread' else ''
        if status == 'unread' and os.environ.get('RE_READ') == '1':   # read again once already: the machinery's, never the ticket's
            status, line = 'failed', MACHINERY_UNREAD + ': ' + line
        out = os.environ.get('GITHUB_OUTPUT')
        text = 'status=%s\nline=%s\npages=%s\n' % (status, re.sub(r'[\r\n]+', ' ', line), pages)
        if out:
            open(out, 'a').write(text)
        else:
            print(text, end='')
        return 0
    if cmd == 'post':
        if check(dict(os.environ, KIND='apply', MAX_TURNS='1', MINUTES='1')):
            sys.exit('Refused: no ticket or call to post to.')
        landed = None
        commit = ''
        if os.environ.get('KIND') == 'apply':
            try:
                z = land.call_zip(land.main_moves('.'), os.environ.get('AS', ''))
                landed = (z, land.on_main(z, '.') if z else '')
                if not z:   # #1136: a tools-only call: land.py's line, and main read again here
                    commit = tools_commit(os.environ.get('CALL', ''), os.environ.get('LAND_WHY', ''), lambda s: land.in_main(s, '.'))
            except (RuntimeError, OSError) as e:
                landed = ('', '')
                os.environ['LAND_WHY'] = 'main unreadable: %s' % e
        return subprocess.call(post_argv(os.environ, landed, commit))
    sys.exit(__doc__)


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
