#!/usr/bin/env python3
"""pm-task.yml's helper (decisions/0182 §2.3-2.4; release 2, move 923).

  outcome.py check             # the payload is sane (env TICKET, KIND, CALL, AS, MAX_TURNS, MINUTES): exit 1 if not
  outcome.py read <exec.json>  # the call's verdict from its RESULT line -> $GITHUB_OUTPUT status, line (always exit 0)
  outcome.py post              # one queue record on the ticket: "Task call <call>: done|timeout|refused|failed · …"

It never retries: a failure is posted once, and the site turns it into an incident and the PM's help request.
"""
import json, os, re, subprocess, sys

KINDS = ('apply', 'verify', 'collect', 'scope', 'approve', 'mockup', 'design-review')   # #628 R3: the Planning gate's scope and approve calls; R4: its design calls
RESULT = re.compile(r'^RESULT:\s*(pass|fail|refused)\b\s*[—:\-]*\s*(.*)$', re.M | re.I)
MAP = {'pass': 'done', 'fail': 'failed', 'refused': 'refused'}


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


def verdict(data):
    """-> (status, line) from claude-code-action's execution file (its messages; the last a 'result')."""
    msgs = data if isinstance(data, list) else [data]
    res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), None)
    if res is None:
        return 'failed', 'no result from the session'
    cost = res.get('total_cost_usd')
    tail = ' (cost $%.2f)' % cost if isinstance(cost, (int, float)) else ''
    found = RESULT.findall(str(res.get('result') or ''))
    if found:
        v, line = found[-1]
        return MAP[v.lower()], (line.strip() or v)[:300] + tail
    if res.get('subtype') == 'error_max_turns':
        return 'failed', 'stopped at its max turns with no RESULT line' + tail
    return 'failed', 'no RESULT line in its answer' + tail


def final(job_result, status, line):
    if status in ('failed', 'refused'):
        return status, line
    if status == 'done':
        return ('done', line) if job_result == 'success' else ('failed', 'the job failed after the session said pass: ' + line)
    if job_result == 'cancelled':
        return 'timeout', 'the job stopped before the session gave its verdict'
    return 'failed', 'the job ended (%s) with no verdict' % (job_result or 'unknown')


def note(call, status, line, url):
    return ('Task call %s: %s · %s · run: %s' % (call, status, re.sub(r'\s+', ' ', line).strip(), url))[:4000]


def post_argv(env):
    status, line = final(env.get('JOB_RESULT', ''), env.get('STATUS', ''), env.get('LINE', ''))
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
        try:
            data = json.load(open(argv[1])) if len(argv) > 1 and argv[1] else None
            status, line = verdict(data) if data is not None else ('failed', 'no execution file')
        except (OSError, ValueError) as e:
            status, line = 'failed', 'execution file unreadable: %s' % e
        out = os.environ.get('GITHUB_OUTPUT')
        text = 'status=%s\nline=%s\n' % (status, re.sub(r'[\r\n]+', ' ', line))
        if out:
            open(out, 'a').write(text)
        else:
            print(text, end='')
        return 0
    if cmd == 'post':
        if check(dict(os.environ, KIND='apply', MAX_TURNS='1', MINUTES='1')):
            sys.exit('Refused: no ticket or call to post to.')
        return subprocess.call(post_argv(os.environ))
    sys.exit(__doc__)


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
