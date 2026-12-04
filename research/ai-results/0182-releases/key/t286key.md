The Founder step only fires on the missing-key failure. The workflow gets one new step right after checkout, and `incident_move` adds the Founder text only when the reason is exactly `BATCH_API_KEY missing`. Other incidents keep their existing text.

I haven't run the tests.

.github/workflows/batch.yml
```yaml
name: Batch on the record
# decisions/0182 release 1, ticket #286 (widens move 879). The PM asks (AuditClock::batch → repository_dispatch 'pm-batch'
# {jobs, ticket, max_usd, by, batch?}), or a person does (workflow_dispatch). Submit, record it on the ticket, poll with backoff
# (1, 2, 4… min, capped at 10, 3 h), fetch, BLANK check, then commit the answers under research/ai-results/<name>/ with
# the ticket's records (cost, BLANK, paths) in releases/queue-moves.json, the way beforeafter.yml commits its verdict.
# A failure or timeout becomes an incident on the ticket (0182 §2.4), never a retry. Resume: batch=<id>.
# Secrets: BATCH_API_KEY.
run-name: pm-batch #${{ github.event.client_payload.ticket || inputs.ticket }} ${{ github.event.client_payload.jobs || inputs.jobs }}
on:
  repository_dispatch:
    types: [pm-batch]   # client_payload: {jobs, ticket, max_usd, by, batch?}
  workflow_dispatch:
    inputs:
      jobs: { description: 'The jobs file on main (.jsonl)', required: true }
      ticket: { description: 'Its Work-queue ticket number', required: true }
      max_usd: { description: 'The most it may spend (US dollars, at most 50)', required: true }
      batch: { description: 'Resume only: an existing batch id', required: false, default: '' }

permissions:
  contents: write

jobs:
  batch:
    concurrency:
      group: pm-batch-${{ github.event.client_payload.ticket || inputs.ticket }}
      cancel-in-progress: false
    runs-on: ubuntu-latest
    timeout-minutes: 210
    env:
      JOBS: ${{ github.event.client_payload.jobs || inputs.jobs }}
      TICKET: ${{ github.event.client_payload.ticket || inputs.ticket }}
      MAX_USD: ${{ github.event.client_payload.max_usd || inputs.max_usd }}
      BATCH_IN: ${{ github.event.client_payload.batch || inputs.batch }}
      RUN: ${{ github.server_url }}/${{ github.repository }}/actions/runs/${{ github.run_id }}
    steps:
      - uses: actions/checkout@v4

      - name: BATCH_API_KEY is set
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          if [ -z "$BATCH_API_KEY" ]; then
            echo "BATCH_API_KEY missing" > "$RUNNER_TEMP/pm-batch-why.txt"
            echo "::error::BATCH_API_KEY missing"
            exit 1
          fi

      - name: Who commits
        run: |
          git config user.name "pm-batch"
          git config user.email "pm-batch@users.noreply.github.com"

      - name: What was asked
        run: python3 tools/batch/pm_batch.py check

      - name: Submit
        if: env.BATCH_IN == ''
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py submit "$JOBS" --max-usd "$MAX_USD" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the submit stopped: nothing was sent" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }
          echo "BATCH=$(python3 tools/batch/pm_batch.py batch-id)" >> "$GITHUB_ENV"

      - name: Record the submit on the ticket now
        if: env.BATCH_IN == ''
        run: |
          python3 tools/batch/pm_batch.py commit --msg "Batch: task #$TICKET submitted ($BATCH)" || echo "::warning::The submit record goes with the answers' commit."

      - name: Poll (1, 2, 4… minutes, capped at 10; 3 hours)
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: python3 tools/batch/pm_batch.py poll

      - name: Fetch
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py fetch "$BATCH" --jobs "$JOBS" --out "$OUT" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the fetch of $BATCH stopped; answers saved so far are kept" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }

      - name: The BLANK check
        run: python3 tools/batch/pm_batch.py blank --out "$OUT"

      - name: Commit the answers and the ticket's records
        run: |
          python3 tools/batch/pm_batch.py commit --out "$OUT" --msg "Batch: task #$TICKET answers ($BATCH), $OUT"

      - name: Tell the site the answer is ready (/api/queue-pull.php)
        if: always()
        continue-on-error: true
        run: |
          url=https://traversence.com/api/queue-pull.php
          cookie='humans_21909=1'   # the host's bot check (research/bluehost-bot-check-2026-11-15.md)
          for try in 1 2 3; do
            code=$(curl -sS -o out.txt -w '%{http_code}' -X POST --max-time 60 -A 'Mozilla/5.0 (compatible; TraversenceQueuePing/1.0)' -H 'Content-Type: application/json' -H 'Accept: application/json, */*' --data '{}' -b "$cookie" "$url" || echo 000)
            echo "try $try: $code"; head -c 1500 out.txt; echo
            if [ "$code" = 200 ] || [ "$code" = 404 ]; then exit 0; fi
            if [ "$code" = 409 ]; then n=$(grep -o 'humans_[0-9]*=[0-9]*' out.txt | head -1); [ -n "$n" ] && cookie="$n"; fi
            if [ "$code" = 429 ]; then sleep 25; continue; fi
            sleep 10
          done
          echo "::warning::The site didn't apply the moves now; the next ping (10 minutes) will."

      - name: On a failure, an incident on the ticket (answers kept)
        if: failure()
        run: |
          python3 tools/batch/pm_batch.py incident || true
          python3 tools/batch/pm_batch.py commit --out "${OUT:-}" --msg "Batch: task #$TICKET stopped (${BATCH:-not sent})"
```

tools/batch/pm_batch.py
```python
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
```

tools/batch/test_pm_batch.py
```python
import json, os, pathlib, re, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pm_batch as pb

ROOT = pathlib.Path(__file__).resolve().parents[2]


class Inputs(unittest.TestCase):
    def env(self, **k):
        e = {'JOBS': 'research/batch/a.jsonl', 'TICKET': '286', 'MAX_USD': '10', 'BATCH_IN': ''}
        e.update(k)
        return e

    def test_ok(self):
        i = pb.inputs(self.env())
        self.assertEqual((i['ticket'], i['name'], i['out']), (286, 'a', 'research/ai-results/a'))

    def test_refused(self):
        for k in ({'JOBS': '../x.jsonl'}, {'JOBS': 'a.json'}, {'TICKET': ''}, {'TICKET': 'x'},
                  {'MAX_USD': '0'}, {'MAX_USD': '51'}, {'MAX_USD': 'ten'}, {'BATCH_IN': 'a b'}):
            with self.assertRaises(ValueError):
                pb.inputs(self.env(**k))


class Jobs(unittest.TestCase):
    def test_one_ticket(self):
        d = tempfile.mkdtemp(); p = pathlib.Path(d, 'j.jsonl')
        p.write_text('{"id":"a","ticket":286}\n\n{"id":"b","ticket":"#286"}\n')
        self.assertEqual(pb.check_jobs(p, 286), 2)
        p.write_text('{"id":"a","ticket":287}\n')
        with self.assertRaises(ValueError):
            pb.check_jobs(p, 286)

    def test_month(self):
        d = tempfile.mkdtemp()
        for n, at, usd in (('a', '2026-12-01T00:00Z', 3.5), ('b', '2026-11-30T00:00Z', 9)):
            pathlib.Path(d, pb.RESULTS, n).mkdir(parents=True)
            pathlib.Path(d, pb.RESULTS, n, 'cost.json').write_text(json.dumps({'at': at, 'usd': usd}))
        self.assertEqual(pb.month_spent(d, '2026-12'), 3.5)


class Poll(unittest.TestCase):
    def test_waits(self):
        w = pb.waits()
        self.assertEqual(w[:5], [1, 2, 4, 8, 10]); self.assertEqual(sum(w), 180); self.assertLessEqual(max(w), 10)

    def test_ended_and_timeout(self):
        seq = iter(['in_progress', 'ended'])
        self.assertEqual(pb.poll('b', status=lambda b: next(seq), sleep=lambda s: None), 'ended')
        self.assertEqual(pb.poll('b', status=lambda b: 'in_progress', sleep=lambda s: None, total=5), 'timeout')

    def test_bad_status_looks_again(self):
        seq = iter([SystemExit('500'), 'ended'])
        def st(b):
            x = next(seq)
            if isinstance(x, BaseException): raise x
            return x
        self.assertEqual(pb.poll('b', status=st, sleep=lambda s: None), 'ended')


class Records(unittest.TestCase):
    def test_incident(self):
        m = pb.incident_move('286', 'msgbatch_1', 'timeout', 'u')
        self.assertEqual(m['record']['kind'], 'incident')
        self.assertTrue(re.match(r'^0182: Batch \(msgbatch_1\)', m['record']['body']))

    def test_missing_key_incident_names_founder_step(self):
        run = 'https://github.com/degraffics/traversence/actions/runs/1'
        m = pb.incident_move('286', '', pb.MISSING_KEY, run)
        b = m['record']['body']
        self.assertEqual(m['record']['kind'], 'incident')
        self.assertIn('BATCH_API_KEY missing', b)
        self.assertIn(run, b)
        self.assertIn('https://github.com/degraffics/traversence/settings/secrets/actions/new', b)
        self.assertIn('Founder step', b)

    def test_present_key_failure_has_no_founder_step(self):
        run = 'https://github.com/degraffics/traversence/actions/runs/1'
        m = pb.incident_move('286', 'msgbatch_1', 'the fetch of msgbatch_1 stopped', run)
        b = m['record']['body']
        self.assertNotIn('BATCH_API_KEY missing', b)
        self.assertNotIn('Founder step', b)
        self.assertNotIn('settings/secrets', b)

    def test_commit_retries_then_clears(self):
        d = tempfile.mkdtemp(); os.chdir(d)
        mp = pathlib.Path(d, 'm.json'); pb.append_moves(mp, [{'id': 286, 'record': {'kind': 'result', 'body': 'x'}}])
        calls = {'push': 0}
        def git(*a):
            if a[0] == 'push':
                calls['push'] += 1; return 0 if calls['push'] == 2 else 1
            return 1 if a[:2] == ('diff', '--cached') else 0
        self.assertEqual(pb.commit('', mp, 'm', git=git, sleep=lambda s: None), 0)
        self.assertFalse(mp.exists())
        self.assertEqual(json.loads(pathlib.Path(pb.REL).read_text())['moves'][0]['id'], 286)


class Workflow(unittest.TestCase):
    def test_steps_name_real_commands(self):
        y = (ROOT / '.github/workflows/batch.yml').read_text()
        for c in re.findall(r'pm_batch\.py ([a-z-]+)', y):
            self.assertIn(c, ('check', 'batch-id', 'poll', 'blank', 'incident', 'commit'))
        for s in ('types: [pm-batch]', 'group: pm-batch-${{', 'secrets.BATCH_API_KEY', 'git config user.name "pm-batch"', '--defer-records'):
            self.assertIn(s, y)

    def test_key_check_step_names_the_error(self):
        y = (ROOT / '.github/workflows/batch.yml').read_text()
        self.assertIn('BATCH_API_KEY missing', y)
        self.assertLess(y.index('BATCH API_KEY is set'.replace('API_KEY', '_API_KEY')), y.index('name: Who commits'))


class Defer(unittest.TestCase):
    def test_batch_defers(self):
        import batch
        p = pathlib.Path(tempfile.mkdtemp(), 'm.json'); batch.DEFER = str(p)
        try:
            self.assertTrue(batch.write_records([{'id': 286, 'record': {'kind': 'start', 'body': 'x'}}], 'b1', 'unused', 'submit'))
        finally:
            batch.DEFER = None
        self.assertEqual(json.loads(p.read_text())[0]['session'], 'Batch (b1)')


if __name__ == '__main__':
    unittest.main()
```