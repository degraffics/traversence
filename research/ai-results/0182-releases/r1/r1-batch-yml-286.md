# 0182 release 1, #286 "Batch on the record" (widened, move 922): `batch.yml`, the PM's `pm-batch` request, tests

## Read this first

1. **The push won't fire the event, and one part is stopped.** You asked for the commit to be the event. The site listens at `/api/queue-pull.php`, and `queue-ping.yml` calls it when `releases/queue-moves.json` changes on main (from `queue.py`'s header). But `batch.yml` pushes with `GITHUB_TOKEN`, and GitHub never starts another workflow from a push made with that token. So `queue-ping.yml` won't run for this commit.
   - The fix needs files that aren't attached: **`.github/workflows/queue-ping.yml`** (its trigger and how it calls the site) and **`website/api/queue-pull.php`** (method, body, cookie handling). I stopped that step there rather than invent its request.
   - Until it's added, nothing is lost: the records sit on main. `GaugeTasks::fromGit` applies every unapplied move the next time any queue push pings the site. They are only late.
   - Once those two files are attached, the step is either a direct ping (as `beforeafter.yml`'s last step does for `releases-pull.php`) or `gh workflow run queue-ping.yml` (if that file has `workflow_dispatch`).
2. **What the PM listens for.** It's the `result` record on the ticket from the session `Batch (<batch id>)`. It carries the cost, the BLANK count and the answer paths, and it arrives through `/api/queue-pull.php` → `GaugeTasks::fromGit` → `QueueDispatch::record`.
   - Nothing on the site applies an answer yet. That is release 2's apply task.
   - This already happens with `batch.py` today: a `result` record on a ticket still at Planning runs `DesignGate::autoApprove`.
3. **`BATCH_API_KEY` must be a repository secret.** Today it lives in the cloud environment's settings, and the workflow can't read those. Jason adds it under Settings → Secrets → Actions.
4. **Not attached:** `tools/page-audit/ticket.py` and `checkout.py`.
   - `batch.py submit` calls `ticket_rule.check(..., ids_only=True)` before sending. I can't see whether that works on a fresh runner; the first `workflow_dispatch` run is the check.
   - Because I can't see `checkout.py`, the workflow doesn't use `checkout.commit_to_main`. It writes moves with `queue.add` and commits them itself, the same way `beforeafter.yml` commits its verdict.
5. **The month's limit is only partly enforced.** The workflow refuses a request when this month's `research/ai-results/*/cost.json` plus `max_usd` would pass the Batch API's $50 a month (0180:306, 0182 Settled 2). Batches run by hand whose `cost.json` was never committed aren't counted.
   - **Suggest a change to 0182 (Settled 2):** name one ledger where every Batch API dollar is counted (sessions' runs and `batch.yml`'s), so the $50 guard sees all of it.
6. **GitHub queues only one run per group.** With one concurrency group per ticket, a third request for the same ticket while one runs and one waits cancels the waiting one. The PM should send the next batch for a ticket after the `result` record arrives.

---

## New file: `.github/workflows/batch.yml`

```yaml
name: Batch on the record
# decisions/0182 release 1, ticket #286 (widens move 879): a Batch API job runs with no session. The PM asks for it
# (AuditClock::batch → repository_dispatch 'pm-batch' {jobs, ticket, max_usd}), or a person does (workflow_dispatch).
# It submits (tools/batch/batch.py), records the submit on the ticket at once, polls with backoff (1, 2, 4… minutes,
# capped at 10, for 3 hours), fetches, checks for BLANK answers, and commits the answers under research/ai-results/<name>/
# together with the ticket's records (cost, BLANK, paths) in releases/queue-moves.json, the way beforeafter.yml commits
# its verdict: kept aside, written onto the newest main each try, 6 tries.
# The commit's 'result' record from "Batch (<id>)" is the answer-ready event; the site applies it at /api/queue-pull.php.
# A push with GITHUB_TOKEN does not start queue-ping.yml: the ping step waits for that file (see #286's release note).
# A failure or a timeout becomes an incident on the ticket (0182 §2.4), never a retry loop; the answers are kept.
# Resume: batch=<id> polls and fetches an existing batch and sends nothing new.
# Secrets: BATCH_API_KEY.
run-name: pm-batch #${{ github.event.client_payload.ticket || inputs.ticket }} ${{ github.event.client_payload.jobs || inputs.jobs }}
on:
  repository_dispatch:
    types: [pm-batch]   # client_payload: {jobs, ticket, max_usd, by, batch?}
  workflow_dispatch:
    inputs:
      jobs: { description: 'The jobs file on main (a .jsonl path)', required: true }
      ticket: { description: 'Its Work-queue ticket number', required: true }
      max_usd: { description: 'The most it may spend (US dollars, at most 50)', required: true }
      batch: { description: 'Resume only: an existing batch id (nothing new is sent)', required: false, default: '' }

permissions:
  contents: write

jobs:
  batch:
    concurrency:
      group: pm-batch-${{ github.event.client_payload.ticket || inputs.ticket }}
      cancel-in-progress: false
    runs-on: ubuntu-latest
    timeout-minutes: 210   # 3 hours of polling, then the fetch and the commit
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

      - name: What was asked (its ticket, its jobs, the month's limit)
        run: python3 tools/batch/pm_batch.py check

      - name: Submit
        if: env.BATCH_IN == ''
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py submit "$JOBS" --max-usd "$MAX_USD" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the submit stopped (see the run's log; nothing was recorded as sent)" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }
          echo "BATCH=$(python3 tools/batch/pm_batch.py batch-id)" >> "$GITHUB_ENV"

      - name: Record the submit on the ticket now
        if: env.BATCH_IN == ''
        run: python3 tools/batch/pm_batch.py commit --msg "Batch: task #$TICKET submitted ($BATCH)" || echo "::warning::The submit record waits for the answers' commit."

      - name: Poll (1, 2, 4… minutes, capped at 10; 3 hours)
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: python3 tools/batch/pm_batch.py poll

      - name: Fetch
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py fetch "$BATCH" --jobs "$JOBS" --out "$OUT" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the fetch of $BATCH stopped (answers saved so far are kept and committed)" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }

      - name: The BLANK check
        run: python3 tools/batch/pm_batch.py blank --out "$OUT"

      - name: Commit the answers and the ticket's records
        run: python3 tools/batch/pm_batch.py commit --out "$OUT" --msg "Batch: task #$TICKET answers ($BATCH), $OUT"

      # The answer-ready event to the site (/api/queue-pull.php) goes here once queue-ping.yml is attached: a push with
      # GITHUB_TOKEN never starts it. Until then the records are on main and the next queue ping applies them.

      - name: On a failure, an incident on the ticket (the answers kept)
        if: failure()
        run: |
          python3 tools/batch/pm_batch.py incident || true
          python3 tools/batch/pm_batch.py commit --out "${OUT:-}" --msg "Batch: task #$TICKET stopped (${BATCH:-not sent})"
```

## New file: `tools/batch/pm_batch.py`

```python
#!/usr/bin/env python3
"""The steps of .github/workflows/batch.yml (decisions/0182 release 1, ticket #286 "Batch on the record").

    pm_batch.py check                       # JOBS, TICKET, MAX_USD, BATCH_IN: checked; NAME, OUT (and BATCH on resume) set
    pm_batch.py batch-id                    # the batch id batch.py submit saved beside the jobs file
    pm_batch.py poll                        # BATCH: 1, 2, 4… minutes, capped at 10, for 3 hours
    pm_batch.py blank --out DIR             # a warning per BLANK answer (its record on the ticket already says it)
    pm_batch.py incident                    # the run stopped: an incident move on its ticket (0182 §2.4)
    pm_batch.py commit [--out DIR] --msg M  # the answers and the pending moves onto the newest main, 6 tries

The ticket's moves wait in $RUNNER_TEMP/pm-batch-moves.json (batch.py --defer-records) until a commit lands; a failed
commit keeps them for the next one. Spending: the Batch API's $50 a month (decisions/0180:306; 0182 Settled 2).
"""
import argparse, datetime, json, os, pathlib, re, shutil, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
sys.path.insert(0, HERE)

MONTH_CAP_USD = 50.0
TIMEOUT_MIN = 180
CAP_MIN = 10
RESULTS = 'research/ai-results'
REL = 'releases/queue-moves.json'   # tools/page-audit/queue.py's REL
CMDS = ('check', 'batch-id', 'poll', 'blank', 'incident', 'commit')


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
        raise ValueError(f'max_usd is more than $0 and at most ${MONTH_CAP_USD:.2f} (the Batch API\'s month, decisions/0180).')
    bid = (env.get('BATCH_IN') or '').strip()
    if bid and not re.fullmatch(r'[A-Za-z0-9_-]{1,120}', bid):
        raise ValueError('A batch id is letters, digits, _ and -.')
    name = pathlib.PurePosixPath(jobs).stem
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._-]{0,100}', name):
        raise ValueError('The jobs file\'s name makes its folder: letters, digits, . _ and -.')
    return {'jobs': jobs, 'ticket': int(ticket), 'max_usd': mx, 'batch': bid, 'name': name, 'out': f'{RESULTS}/{name}'}


def check_jobs(path, ticket):
    """Every job names this ticket: one batch, one ticket (its concurrency group is the ticket's). Returns the count."""
    p = pathlib.Path(path)
    if not p.is_file():
        raise ValueError(f'No jobs file {path} on main: commit it first, then send the request.')
    n = 0
    for i, line in enumerate(p.read_text().splitlines(), 1):
        if not line.strip():
            continue
        try:
            j = json.loads(line)
        except ValueError:
            raise ValueError(f'Line {i} of {path} isn\'t JSON.')
        t = str(j.get('ticket', '')).strip().lstrip('#')
        if t != str(ticket):
            raise ValueError(f'Line {i} ({j.get("id", "?")}) names ticket {j.get("ticket")!r}, not #{ticket}: one batch, one ticket.')
        n += 1
    if not n:
        raise ValueError(f'{path} has no jobs.')
    return n


def month_spent(root, month):
    """US dollars in this month's committed cost.json files (batch.py fetch writes one per answer folder)."""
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
    """Minutes between looks: 1, 2, 4, 8, 10, 10… until total."""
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
        except (SystemExit, Exception) as e:   # batch.call exits on an HTTP error: one bad answer isn't the batch's end
            print(f'::warning::the status of {bid} couldn\'t be read ({e}); looking again')
            continue
        print(f'{bid}: {s} (after {m} min)')
        if s == 'ended':
            return 'ended'
    return 'timeout'


def batch_id_from_map(jobs):
    mp = pathlib.Path(jobs).with_suffix('.map.json')
    return json.loads(mp.read_text())['batch']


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
    import queue as q   # tools/page-audit/queue.py (path set above), as batch.py imports it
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


def commit(out, mpath, msg, git=