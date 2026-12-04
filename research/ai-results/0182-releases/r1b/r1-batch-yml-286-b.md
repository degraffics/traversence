# #286 "Batch on the record": `batch.yml`, the `pm-batch` request, and the steps' script

## Read this first

1. **The answer-ready event is stopped; its files aren't attached.**
   - The event is the commit that adds the ticket's `result` record (session `Batch (<id>)`) to `releases/queue-moves.json`.
   - The site listens at `/api/queue-pull.php`, which `queue-ping.yml` calls on a push. It applies each move through `GaugeTasks::fromGit` and then `QueueDispatch::record`.
   - A push made with `GITHUB_TOKEN` never starts another workflow, so `batch.yml` must ping the site itself.
   - That step needs **`.github/workflows/queue-ping.yml`** and **`website/api/queue-pull.php`**. I stopped it there rather than invent the request.
   - Until then nothing is lost: the records are on main, and the next queue ping applies them.
2. **`BATCH_API_KEY` must be a repository secret** (Settings → Secrets → Actions). The cloud environment's copy can't be read by Actions.
3. **The $50 a month check counts only committed `cost.json` files.**
   - **Suggest a change to 0182 (Settled 2):** name one ledger where every Batch API dollar is counted, whether it comes from a session or from `batch.yml`.
4. **GitHub keeps only one waiting run per concurrency group.** The PM should send a ticket's next batch only after that ticket's `result` record arrives.
5. **Not attached:** `tools/page-audit/ticket.py` and `checkout.py`.
   - `batch.py` already imports them. The first `workflow_dispatch` run checks they work on a fresh runner.
   - The workflow commits its records itself (`queue.add`, then the same retry loop as `beforeafter.yml`), not through `checkout.commit_to_main`.

---

## Changed file: `tools/batch/batch.py`

The workflow commits the records itself, so `batch.py` gets `--defer-records <file>`. With it, `batch.py` appends its moves, already stamped with who made them, to that file instead of committing them.

**Edit 1**

OLD
```python
SNIPPET = 600
```
NEW
```python
SNIPPET = 600
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)
```

**Edit 2**

OLD
```python
    if not moves:
        return True
    pathlib.Path(moves_file).parent.mkdir(parents=True, exist_ok=True)
```
NEW
```python
    if not moves:
        return True
    if DEFER:
        p = pathlib.Path(DEFER)
        prev = json.loads(p.read_text()) if p.exists() and p.read_text().strip() else []
        p.write_text(json.dumps(prev + [dict(m, session=_who(batch_id)) for m in moves], indent=1, ensure_ascii=False) + "\n")
        return True
    pathlib.Path(moves_file).parent.mkdir(parents=True, exist_ok=True)
```

**Edit 3**

OLD
```python
    ap.add_argument("--no-record", action="store_true", help="tests only")
    ns = ap.parse_args(a)
```
NEW
```python
    ap.add_argument("--no-record", action="store_true", help="tests only")
    ap.add_argument("--defer-records", help="write the ticket's moves to this file; the caller commits them")
    ns = ap.parse_args(a)
    global DEFER
    DEFER = ns.defer_records
```

## New file: `.github/workflows/batch.yml`

```yaml
name: Batch on the record
# decisions/0182 release 1, ticket #286 (widens move 879). The PM asks (AuditClock::batch → repository_dispatch 'pm-batch'
# {jobs, ticket, max_usd}), or a person does (workflow_dispatch). Submit, record it on the ticket, poll with backoff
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
        run: python3 tools/batch/pm_batch.py commit --msg "Batch: task #$TICKET submitted ($BATCH)" || echo "::warning::The submit record goes with the answers' commit."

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
        run: python3 tools/batch/pm_batch.py commit --out "$OUT" --msg "Batch: task #$TICKET answers ($BATCH), $OUT"

      # Tell the site the answer is ready (/api/queue-pull.php): waits for queue-ping.yml and queue-pull.php (see #286's note).

      - name: On a failure, an incident on the ticket (answers kept)
        if: failure()
        run: |
          python3 tools/batch/pm_batch.py incident || true
          python3 tools/batch/pm_batch.py commit --out "${OUT:-}" --msg "Batch: task #$TICKET stopped (${BATCH:-not sent})"
```

## New file: `tools/batch/pm_batch.py`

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
    body = (f'0182: {who} · task #{ticket} · {why} · evidence: {run or "the workflow run"} · '
            f'action: recorded for the Project Manager; batch.yml retries nothing (0182 §2.4)')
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

## Changed file: `app/lib/AuditClock.php` (mirror `sync-app/lib/AuditClock.php`)

This adds the PM's batch request beside `dispatch`, through `askGitHub`.

OLD
```php
        return $code === 0 ? 'GitHub didn\'t answer, twice 5 seconds apart.' : 'GitHub said ' . $code . ($msg !== '' ? ': ' . $msg : '') . '.';
    }
```
NEW
```php
        return $code === 0 ? 'GitHub didn\'t answer, twice 5 seconds apart.' : 'GitHub said ' . $code . ($msg !== '' ? ': ' . $msg : '') . '.';
    }

    /** The Batch API's month (decisions/0180:306; 0182 Settled 2): no one request may ask for more. */
    public const BATCH_MAX_USD = 50.0;

    /**
     * The pm-batch request's payload (0182 release 1, #286; batch.yml checks it again): [payload, ''] or [[], why not].
     * The jobs file is a .jsonl path on main; the ticket is its Work-queue number; max_usd above $0, at most BATCH_MAX_USD.
     */
    public static function batchPayload(string $jobs, int $ticket, float $maxUsd, string $by = 'pm'): array
    {
        $jobs = trim($jobs);
        if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,200}\.jsonl$#', $jobs) || in_array('..', explode('/', $jobs), true)) return [[], 'Name the jobs file as its path on main (a .jsonl file).'];
        if ($ticket < 1) return [[], 'A batch runs on its ticket.'];
        if (!($maxUsd > 0) || $maxUsd > self::BATCH_MAX_USD) return [[], 'max_usd is more than $0 and at most $' . number_format(self::BATCH_MAX_USD, 2) . '.'];
        return [['jobs' => $jobs, 'ticket' => (string) $ticket, 'max_usd' => number_format($maxUsd, 2, '.', ''), 'by' => mb_substr($by, 0, 80)], ''];
    }

    /** The PM asks GitHub to run a batch now (repository_dispatch 'pm-batch' → batch.yml; R38). '' when asked, else why not. */
    public static function batch(string $jobs, int $ticket, float $maxUsd, string $by = 'pm'): string
    {
        [$p, $why] = self::batchPayload($jobs, $ticket, $maxUsd, $by);
        return $why !== '' ? $why : self::askGitHub('pm-batch', $p);
    }
```

## Tests

### `tools/batch/test_pm_batch.py`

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

Run: `python3 -m unittest tools/batch/test_pm_batch.py`

### `app/tests/auditclock_batch_test.php`

This tests the pure function. No PDO or network is needed, so no PDO stub is required.

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/AuditClock.php';
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
[$p, $w] = AuditClock::batchPayload('research/batch/a.jsonl', 286, 10.0, 'system · Project Manager');
$t($w === '' && $p === ['jobs' => 'research/batch/a.jsonl', 'ticket' => '286', 'max_usd' => '10.00', 'by' => 'system · Project Manager'], 'payload');
$t(AuditClock::batchPayload('../a.jsonl', 286, 1.0)[1] !== '', 'no ..');
$t(AuditClock::batchPayload('a.json', 286, 1.0)[1] !== '', '.jsonl only');
$t(AuditClock::batchPayload('a.jsonl', 0, 1.0)[1] !== '', 'a ticket');
$t(AuditClock::batchPayload('a.jsonl', 286, 0.0)[1] !== '', 'above $0');
$t(AuditClock::batchPayload('a.jsonl', 286, 50.01)[1] !== '', 'at most $50');
exit($fail ? 1 : 0);
```

Run: `php app/tests/auditclock_batch_test.php`

## FAQ

None: visitors don't see this.

## Release note

**#286 "Batch on the record" (0182 release 1, widens move 879).**
- A Batch API job now runs with no session. The PM sends the job with `AuditClock::batch(jobs, ticket, max_usd)` (repository_dispatch `pm-batch`), or a person starts it from Actions.
- `batch.yml` then:
  - submits the job and records the submit on the ticket;
  - polls at 1, 2, 4… minutes, capped at 10, for up to 3 hours;
  - fetches the answers and runs the BLANK check;
  - commits the answers to `research/ai-results/<name>/`, with the ticket's `result` record (cost, BLANK count, answer paths).
- Per ticket: one concurrency group. Per month: a guard refuses requests over the Batch API's $50.
- A failure or timeout records an incident on the ticket and retries nothing. The answers are kept.
- Needs: the `BATCH_API_KEY` repository secret.
- Pending: the ping to `/api/queue-pull.php` waits for `queue-ping.yml` and `queue-pull.php` to be attached. Until then, the next queue ping applies the records.