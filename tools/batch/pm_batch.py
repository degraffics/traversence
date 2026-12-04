#!/usr/bin/env python3
"""The steps of .github/workflows/batch.yml (decisions/0182 release 1, ticket #286).

    pm_batch.py check                       # JOBS, TICKET, MAX_USD, BATCH_IN checked; NAME, OUT (BATCH on resume) set
    pm_batch.py batch-id                    # the batch id batch.py submit saved beside the jobs file
    pm_batch.py poll                        # BATCH: 1, 2, 4… minutes, capped at 10, for 3 hours
    pm_batch.py blank --out DIR             # a warning per BLANK answer (its ticket record already says it)
    pm_batch.py incident                    # the run stopped: an incident move on its ticket (0182 §2.4)
    pm_batch.py commit [--out DIR] --msg M  # answers + pending moves onto the newest main, 6 tries

Pending moves wait in $RUNNER_TEMP/pm-batch-moves.json (batch.py --defer-records) until a commit lands.
Spending: the Batch API's $50 a month (decisions/0180:306; 0182 Settled 2).
"""
import argparse, datetime, json, os, pathlib, re, shutil, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
sys.path.insert(0, HERE)

MONTH_CAP_USD = 50.0
TIMEOUT_MIN = 180
CAP_MIN = 10
RESULTS = 'research/ai-results'
REL = 'releases/queue-moves.json'   # queue.py's REL
MISSING_KEY = 'BATCH_API_KEY missing'
SECRETS_URL = 'https://github.com/degraffics/traversence/settings/secrets/actions/new'


def _tmp():
    return pathlib.Path(os.environ.get('RUNNER_TEMP') or tempfile.gettempdir())


def moves_path():
    return _tmp() / 'pm-batch-moves.json'


def why_path():
    return _tmp() / 'pm-batch-why.txt'


def fail(why):
    why_path().write_text(why + '\n')
    print('::error::' + why)
    sys.exit(1)


def _env(k, v):
    f = os.environ.get('GITHUB_ENV')
    if f:
        with open(f, 'a') as h:
            h.write(f'{k}={v}\n')


def inputs(env):
    jobs = (env.get('JOBS') or '').strip()
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._/-]{0,200}\.jsonl', jobs) or '..' in jobs.split('/'):
        raise ValueError('Name the jobs file as its path in the repository (a .jsonl file, no "..").')
    ticket = (env.get('TICKET') or '').strip().lstrip('#')
    if not re.fullmatch(r'[0-9]{1,7}', ticket) or int(ticket) < 1:
        raise ValueError('A batch runs on its ticket: give its number.')
    try:
        mx = float(env.get('MAX_USD') or '')
    except ValueError:
        raise ValueError('max_usd is a number of US dollars.')
    if not (0 < mx <= MONTH_CAP_USD):
        raise ValueError(f'max_usd is more than $0 and at most ${MONTH_CAP_USD:.2f}.')
    bid = (env.get('BATCH_IN') or '').strip()
    if bid and not re.fullmatch(r'[A-Za-z0-9_-]{1,120}', bid):
        raise ValueError('A batch id is letters, digits, _ and -.')
    name = pathlib.PurePosixPath(jobs).stem
    return {'jobs': jobs, 'ticket': int(ticket), 'max_usd': mx, 'batch': bid, 'name': name, 'out': f'{RESULTS}/{name}'}


def check_jobs(path, ticket):
    """Every job names this ticket (one batch, one ticket: its concurrency group). Returns the count."""
    p = pathlib.Path(path)
    if not p.is_file():
        raise ValueError(f'No jobs file {path} on main: commit it first.')
    n = 0
    for i, line in enumerate(p.read_text().splitlines(), 1):
        if not line.strip():
            continue
        try:
            j = json.loads(line)
        except ValueError:
            raise ValueError(f'Line {i} of {path} isn\'t JSON.')
        if str(j.get('ticket', '')).strip().lstrip('#') != str(ticket):
            raise ValueError(f'Line {i} ({j.get("id", "?")}) names ticket {j.get("ticket")!r}, not #{ticket}.')
        n += 1
    if not n:
        raise ValueError(f'{path} has no jobs.')
    return n


def month_spent(root, month):
    usd = 0.0
    for f in pathlib.Path(root, RESULTS).glob('*/cost.json'):
        try:
            c = json.loads(f.read_text())
        except (OSError, ValueError):
            continue
        if str(c.get('at', '')).startswith(month):
            usd += float(c.get('usd') or 0)
    return round(usd, 4)


def waits(total=TIMEOUT_MIN, cap=CAP_MIN):
    """Minutes between looks: 1, 2, 4, 8, 10, 10… summing to total."""
    out, w, t = [], 1, 0
    while t < total:
        step = min(w, cap, total - t)
        out.append(step)
        t += step
        w *= 2
    return out


def _status(bid):
    import batch
    return json.loads(batch.call('GET', f'{batch.API}/{bid}'))['processing_status']


def poll(bid, status=None, sleep=time.sleep, total=TIMEOUT_MIN):
    status = status or _status
    for m in waits(total):
        sleep(m * 60)
        try:
            s = status(bid)
        except (SystemExit, Exception) as e:   # batch.call exits on an HTTP error: look again
            print(f'::warning::status of {bid} unread ({e}); looking again')
            continue
        print(f'{bid}: {s} (after {m} min)')
        if s == 'ended':
            return 'ended'
    return 'timeout'


def batch_id_from_map(jobs):
    return json.loads(pathlib.Path(jobs).with_suffix('.map.json').read_text())['batch']


def blank(out):
    try:
        return list(json.loads(pathlib.Path(out, 'cost.json').read_text()).get('blank') or [])
    except (OSError, ValueError):
        return []


def incident_move(ticket, bid, why, run):
    who = f'Batch ({bid})' if bid else f'Batch (task #{ticket}, not sent)'
    tail = 'action: recorded for the Project Manager; batch.yml retries nothing (0182 §2.4)'
    if why == MISSING_KEY:
        body = (f'0182: {who} · task #{ticket} · {MISSING_KEY} · evidence: {run or "the workflow run"} · '
                f'Founder step (add the secret BATCH_API_KEY): {SECRETS_URL} · {tail}')
    else:
        body = (f'0182: {who} · task #{ticket} · {why} · evidence: {run or "the workflow run"} · {tail}')
    return {'id': int(ticket), 'session': who, 'record': {'kind': 'incident', 'body': body[:8000], 'role': 'batch.yml'}}


def append_moves(path, moves):
    p = pathlib.Path(path)
    prev = json.loads(p.read_text()) if p.exists() and p.read_text().strip() else []
    p.write_text(json.dumps(prev + list(moves), indent=1, ensure_ascii=False) + '\n')


def merge_moves(rel, moves):
    """Each move onto the queue's file through queue.add (its numbering), as queue.py --local writes it."""
    import queue as q   # tools/page-audit/queue.py, as batch.py imports it
    p = pathlib.Path(rel)
    d = json.loads(p.read_text()) if p.exists() else {'moves': []}
    if not isinstance(d, dict):
        d = {'moves': []}
    for m in moves:
        q.add(d, dict(m))
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_text(json.dumps(d, indent=1, ensure_ascii=False) + '\n')


def _git(*a):
    return subprocess.run(('git',) + a).returncode


def commit(out, mpath, msg, git=_git, tries=6, sleep=time.sleep):
    """Answers kept aside, written onto the newest main each try (as beforeafter.yml does). 0 on success."""
    mpath = pathlib.Path(mpath)
    keep = pathlib.Path(tempfile.mkdtemp()) / 'out'
    if out and pathlib.Path(out).is_dir():
        shutil.copytree(out, keep)
    moves = json.loads(mpath.read_text()) if mpath.exists() and mpath.read_text().strip() else []
    if not moves and not keep.exists():
        print('Nothing to commit.')
        return 0
    for i in range(1, tries + 1):
        if git('fetch', '-q', 'origin', 'main') or git('reset', '-q', '--hard', 'origin/main'):
            sleep(i * 4)
            continue
        paths = []
        if keep.exists():
            shutil.rmtree(out, ignore_errors=True)
            shutil.copytree(keep, out)
            paths.append(out)
        if moves:
            merge_moves(REL, moves)
            paths.append(REL)
        git('add', '--', *paths)
        if git('diff', '--cached', '--quiet') == 0:
            mpath.unlink(missing_ok=True)
            return 0
        if git('commit', '-q', '-m', msg) == 0 and git('push', '-q', 'origin', 'HEAD:main') == 0:
            print(f'Pushed on try {i}.')
            mpath.unlink(missing_ok=True)
            return 0
        sleep(i * 4)
    print(f'::error::Couldn\'t push in {tries} tries; the answers are in this run\'s workspace.')
    return 1


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['check', 'batch-id', 'poll', 'blank', 'incident', 'commit'])
    ap.add_argument('--out', default='')
    ap.add_argument('--msg', default='Batch: records')
    a = ap.parse_args(argv)
    env = os.environ
    if a.cmd == 'check':
        try:
            i = inputs(env)
            n = check_jobs(i['jobs'], i['ticket'])
        except ValueError as e:
            fail(str(e))
        if not i['batch']:
            month = datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m')
            spent = month_spent('.', month)
            if spent + i['max_usd'] > MONTH_CAP_USD:
                fail(f'This month has ${spent:.2f} of the Batch API\'s ${MONTH_CAP_USD:.0f}; ${i["max_usd"]:.2f} more would pass it.')
        _env('NAME', i['name'])
        _env('OUT', i['out'])
        if i['batch']:
            _env('BATCH', i['batch'])
        print(f'Task #{i["ticket"]}: {n} jobs from {i["jobs"]}, at most ${i["max_usd"]:.2f}, answers to {i["out"]}')
        return 0
    if a.cmd == 'batch-id':
        print(batch_id_from_map(env['JOBS']))
        return 0
    if a.cmd == 'poll':
        bid = env.get('BATCH', '')
        if poll(bid) != 'ended':
            fail(f'{bid} had no answer in {TIMEOUT_MIN // 60} hours; the batch is kept: resume with batch={bid}')
        return 0
    if a.cmd == 'blank':
        for cid in blank(a.out):
            print(f'::warning::BLANK answer {cid} (no text; see {a.out}/{cid}.BLANK.json)')
        return 0
    if a.cmd == 'incident':
        why = why_path().read_text().strip() if why_path().exists() else 'the run stopped'
        append_moves(moves_path(), [incident_move(env.get('TICKET', '0'), env.get('BATCH', ''), why, env.get('RUN', ''))])
        return 0
    return commit(a.out, moves_path(), a.msg)


if __name__ == '__main__':
    sys.exit(main())
