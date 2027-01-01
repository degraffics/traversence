#!/usr/bin/env python3
"""The loop guard for push-triggered workflows (sm-main-writer-apps, #562; the CTO's condition (2), move 3485).

A push made with GITHUB_TOKEN starts no workflow, but one made with an app's token does. So once RECORDS_WRITER_APP_ID is set, a
workflow that pushes to the paths another push-triggered workflow watches starts it. release-send is the one that also watches the paths
it writes itself (releases/queue-moves.json, releases/support-moves.json).

Two guards, both in release-send.yml's `loop-guard` job:
  self     a push whose head commit release-send wrote itself (author "release-send") starts nothing. That's today's behaviour, when
           its GITHUB_TOKEN pushes started nothing.
  count    a push by a bot (an actor ending "[bot]": the two apps and github-actions) starts a run only while fewer than LIMIT of this
           workflow's push runs started in the last hour. Past it the run is skipped with a warning. Its own schedule and the next dispatch
           still rescan every open handover, so nothing is lost. A person's push (degraffics, today's sessions and the site's PAT) is never
           counted, so today nothing changes.
Usage (in the workflow): python3 tools/page-audit/run_count.py --workflow release-send.yml --event push --actor "$ACTOR" \
    --head-author "$HEAD_AUTHOR" --self-author release-send --out "$GITHUB_OUTPUT"      (reads GitHub with gh api; GH_TOKEN)
Exit 0 always; prints ok=true|false and why. Tests: tools/workflow-tests/test_main_writer.py (RunCount).
"""
import argparse, datetime, json, os, subprocess, sys

LIMIT = 30          # push runs of one workflow in one hour started by bots: far above a busy hour's real work, far below a loop's
WINDOW = 3600


def verdict(event, actor, head_author, self_author, recent_bot_push_runs, limit=LIMIT):
    """(ok, why). Pure."""
    if event != 'push':
        return True, 'not a push (%s)' % (event or '?')
    if self_author and head_author == self_author:
        return False, 'its own push (head commit by %s): nothing new for it' % self_author
    if not str(actor).endswith('[bot]'):
        return True, 'a person\'s push (%s): never counted' % actor
    if recent_bot_push_runs >= limit:
        return False, '%d push runs by bots in the last hour (the limit is %d): skipped; the schedule and the next dispatch rescan' % (recent_bot_push_runs, limit)
    return True, '%d of %d push runs by bots in the last hour' % (recent_bot_push_runs, limit)


def count_bot_push_runs(runs, now, window=WINDOW):
    """How many of `runs` (GitHub's workflow_runs) were push runs started by a bot within `window` seconds before `now`."""
    n = 0
    for r in runs or []:
        if r.get('event') != 'push':
            continue
        who = ((r.get('triggering_actor') or r.get('actor') or {}).get('login') or '')
        if not who.endswith('[bot]'):
            continue
        try:
            t = datetime.datetime.strptime(r.get('created_at', ''), '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc)
        except ValueError:
            continue
        if 0 <= (now - t).total_seconds() <= window:
            n += 1
    return n


def recent_runs(repo, workflow, now, run=subprocess.run):
    since = (now - datetime.timedelta(seconds=WINDOW)).strftime('%Y-%m-%dT%H:%M:%SZ')
    r = run(['gh', 'api', '-X', 'GET', 'repos/%s/actions/workflows/%s/runs' % (repo, workflow), '-f', 'event=push', '-f', 'per_page=100',
             '-f', 'created=>=' + since], capture_output=True, text=True, timeout=30)
    if r.returncode != 0:
        return None
    try:
        return json.loads(r.stdout).get('workflow_runs', [])
    except ValueError:
        return None


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('--workflow', required=True)
    ap.add_argument('--event', default='')
    ap.add_argument('--actor', default='')
    ap.add_argument('--head-author', default='')
    ap.add_argument('--self-author', default='')
    ap.add_argument('--repo', default=os.environ.get('GITHUB_REPOSITORY', ''))
    ap.add_argument('--out', default='')
    a = ap.parse_args(argv)
    now = datetime.datetime.now(datetime.timezone.utc)
    n = 0
    if a.event == 'push' and a.head_author != a.self_author and a.actor.endswith('[bot]'):
        runs = recent_runs(a.repo, a.workflow, now)
        if runs is None:
            print('::warning::run_count: GitHub did not list the runs; this run goes ahead (a missed count never stops work)')
        else:
            n = max(0, count_bot_push_runs(runs, now) - 1)   # this run is listed too
    ok, why = verdict(a.event, a.actor, a.head_author, a.self_author, n)
    print('ok=%s: %s' % ('true' if ok else 'false', why))
    if not ok:
        print('::warning::loop guard: ' + why)
    if a.out:
        with open(a.out, 'a') as f:
            f.write('ok=%s\n' % ('true' if ok else 'false'))
    return 0


if __name__ == '__main__':
    sys.exit(main())
