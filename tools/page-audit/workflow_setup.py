#!/usr/bin/env python3
"""tools/page-audit/workflow_setup.py — every job that runs the site's tests uses the one test setup (ticket #2377, queue move 20815 item 2).

Jason, 2026-12-24: "why does it keep coming up as a problem?" Each runner built its own setup and was fixed one at a time; support-task.yml
had none, so ticket 2's task #191 couldn't run page.php, page.mjs or gate.php (support move 249). The one setup is the composite action
.github/actions/site-test-setup (the live mirror as <root>/app and <root>/website, MariaDB, Chromium). This check fails when a workflow's
job runs the site's tests without it:
  - a job runs a tools/*-tests file, or a runner of them (donewhen.py tests, support_verify.py ticket, send.py), or a Claude session
    (anthropics/claude-code-action) that may be asked to run one;
  - and it has no step `uses: ./.github/actions/site-test-setup` with the mirror on (mirror: 'false' is a read-only job's Chromium alone).
A job that runs a session but never a test says so in a comment inside the job: `# site-tests: none (<why>)`; the reason is required.
A job whose tools/*-tests read only this repo says `# site-tests: repo-only (<why>)` (it excuses nothing else: not send.py, donewhen.py, a session).
The setup's mirror is on only when `mirror:` is left out or is the literal 'true'.
  python3 tools/page-audit/workflow_setup.py [workflow files…]     (default: .github/workflows/*.yml; exit 1 on a miss)
"""
import glob
import os
import re
import sys

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SETUP = './.github/actions/site-test-setup'
RUNS_TESTS = [
    (re.compile(r'\btools/[\w-]+-tests\b'), 'it runs a tools/*-tests file'),   # a folder too (rules-registry.yml: pytest -q tools/rules-tests; CTO, #2377 round 1)
    (re.compile(r'\bdonewhen\.py\s+tests\b'), 'it runs donewhen.py tests (a Done-when\'s named tests)'),
    (re.compile(r'\bsupport_verify\.py\s+ticket\b'), 'it runs support_verify.py ticket (a ticket\'s named tests)'),
    (re.compile(r'\bsend\.py\b'), 'it runs send.py (its checks run the release\'s tests)'),
    (re.compile(r'\banthropics/claude-code-action\b'), 'it runs a Claude session, which may be asked to run a test'),
]
EXEMPT = re.compile(r'#\s*site-tests:\s*none\s*\(([^)]{8,})\)')
# a job whose tools/*-tests read only this repo (never the site, its mirror or a database) says so: `# site-tests: repo-only (<why>)`
REPO_ONLY = re.compile(r'#\s*site-tests:\s*repo-only\s*\(([^)]{8,})\)')


def jobs(text):
    """Pure: [(name, first line no, job text)] of a workflow's jobs (two-space keys under `jobs:`), comments kept."""
    lines = text.splitlines()
    try:
        start = next(i for i, l in enumerate(lines) if re.match(r'^jobs:\s*(#.*)?$', l))
    except StopIteration:
        return []
    out, cur = [], None
    for i in range(start + 1, len(lines)):
        l = lines[i]
        if re.match(r'^\S', l) and not l.startswith('#'):
            break
        m = re.match(r'^  ([A-Za-z0-9_-]+):\s*(#.*)?$', l)
        if m:
            cur = [m.group(1), i + 1, []]
            out.append(cur)
        if cur is not None:
            cur[2].append(l)
    return [(n, ln, '\n'.join(b)) for n, ln, b in out]


def code(job):
    """Pure: the job's text without its comment lines (a trailing comment stays: '#2263' and the like are inside values)."""
    return '\n'.join(l for l in job.splitlines() if not l.lstrip().startswith('#'))


def has_setup(job):
    """Pure: (uses the setup, with the mirror on)."""
    body = code(job).splitlines()
    for i, l in enumerate(body):
        if re.match(r'^\s*(?:-\s+)?uses:\s*' + re.escape(SETUP) + r'\s*$', l):
            ind = len(l) - len(l.lstrip(' -'))
            mirror_off = False
            for k in body[i + 1:]:
                if k.strip() and (len(k) - len(k.lstrip(' '))) < ind or re.match(r'^\s*-\s', k):
                    break
                mm = re.match(r"^\s*mirror:\s*(.*?)\s*$", k)
                if mm and mm.group(1).strip('\'"') != 'true':   # only a literal 'true' is on: false, or an expression (${{ … }}), is not (CTO, #2377 round 1)
                    mirror_off = True
            return True, not mirror_off
    return False, False


def check_text(name, text):
    """Pure: the misses in one workflow, each 'file job (line n): why'."""
    out = []
    for job, ln, body in jobs(text):
        why = [w for rx, w in RUNS_TESTS if rx.search(code(body))]
        if not why:
            continue
        uses, mirror = has_setup(body)
        if uses and mirror:
            continue
        ex = EXEMPT.search(body)
        if ex and not any(w.startswith('it runs a tools/') or 'donewhen' in w or 'support_verify' in w or 'send.py' in w for w in why):
            continue
        if REPO_ONLY.search(body) and all(w.startswith('it runs a tools/') for w in why):
            continue
        out.append('%s job %s (line %d): %s, but %s' % (name, job, ln, '; '.join(why),
                   'its setup has the mirror off (mirror: \'false\')' if uses else 'it does not use %s (the live mirror as <root>/app and <root>/website, MariaDB, Chromium)%s' % (
                       SETUP, '' if not any('Claude session' in w for w in why) else '; a session that runs no test says so: # site-tests: none (<why>)')))
    return out


def main(argv):
    files = argv or sorted(glob.glob(os.path.join(DOCS, '.github', 'workflows', '*.yml')) + glob.glob(os.path.join(DOCS, '.github', 'workflows', '*.yaml')))
    misses = []
    for f in files:
        misses += check_text(os.path.relpath(f, DOCS), open(f, encoding='utf-8').read())
    for m in misses:
        print('MISS ' + m)
    print('%d workflow(s) read: %s' % (len(files), 'every job that runs the site\'s tests uses the one setup' if not misses else '%d job(s) run tests without the one setup' % len(misses)))
    return 1 if misses else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
