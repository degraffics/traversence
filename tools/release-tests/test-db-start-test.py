#!/usr/bin/env python3
"""tools/release-tests/test-db-start-test.py: #2403's Done-when. The site test setup starts its test database with every container registry
unreachable, and the existing tests pass on it.

  static:   action.yml's database step runs tools/page-audit/test-db-start.sh; the script tries apt before any docker call, then ECR Public,
            mirror.gcr.io and Docker Hub in that order; no workflow still reaches the database through `docker exec "$TV_DB_CONTAINER"`.
  blocked:  with a fake `docker` first on PATH that fails every call the way ECR Public did ("Data limit exceeded"), the script exits 0,
            the database came from apt or MariaDB's own build (archive.mariadb.org), never a registry, and its env file carries every DB_*, BENCH_DB_* and MYSQL_TEST_* value tools/test-db.json names.
  works:    tv signs in on 127.0.0.1:3306, makes its own database and a table, and drops them; TV_DB_ROOT loads a schema.
  tests:    the existing tests run on it: ticket 2's page.php (tools/support-step3-tests, the smoke's) and support-step5's founder_wait.php and related.php (MariaDB), where the
            setup's mirror is ($SITE_APP set: the site-test-setup.yml smoke). Elsewhere they are said as not run (no PASS line), never a pass.
  named:    with apt and MariaDB's build skipped (TV_DB_SKIP_APT=1, TV_DB_SKIP_ARCHIVE=1) and the same fake docker, the start fails, and its error names ECR Public, mirror.gcr.io and Docker Hub.
The blocked, works and tests parts need a throwaway machine with apt and sudo (a GitHub runner); they install MariaDB and replace its MySQL.
Run them only there, or with TV_DB_START_TEST=1 on a disposable container.
  python3 tools/release-tests/test-db-start-test.py   (exit 0: no check failed)
"""
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SCRIPT = os.path.join(DOCS, 'tools', 'page-audit', 'test-db-start.sh')
fails = 0


def ok(name, cond, info=''):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name + ('' if cond or not info else ' — ' + str(info)[-800:]))
    fails += 0 if cond else 1


def read(p):
    with open(os.path.join(DOCS, p), encoding='utf-8') as f:
        return f.read()


def fake_docker(d):
    """A docker that fails every call, as every registry being unreachable does; it logs each call."""
    b = os.path.join(d, 'bin'); os.makedirs(b, exist_ok=True)
    p = os.path.join(b, 'docker')
    with open(p, 'w') as f:
        f.write('#!/bin/sh\necho "docker $*" >> "%s/calls"\n'
                'echo "Error response from daemon: toomanyrequests: Data limit exceeded" >&2\nexit 125\n' % d)
    os.chmod(p, 0o755)
    return b


def start(env_extra):
    d = tempfile.mkdtemp(prefix='tvdb-')
    env = dict(os.environ, PATH=fake_docker(d) + os.pathsep + os.environ.get('PATH', ''), GITHUB_ENV=os.path.join(d, 'env'), TV_DB_BACKOFF='0')
    env.update(env_extra)
    p = subprocess.run(['bash', SCRIPT], capture_output=True, text=True, env=env, timeout=900)
    vals = {}
    if os.path.exists(env['GITHUB_ENV']):
        for line in open(env['GITHUB_ENV']):
            k, _, v = line.rstrip('\n').partition('=')
            vals[k] = v
    calls = open(os.path.join(d, 'calls')).read() if os.path.exists(os.path.join(d, 'calls')) else ''
    return p, vals, calls


# static
act = read('.github/actions/site-test-setup/action.yml')
step = act[act.index('name: The test database'):act.index('name: Node 20')]
ok('static: the setup\'s database step runs tools/page-audit/test-db-start.sh', 'tools/page-audit/test-db-start.sh' in step and 'docker' not in step, step)
sh = read('tools/page-audit/test-db-start.sh')
order = [sh.find(k) for k in ('from_apt strict; then', 'from_archive; then', '"ECR Public|public.ecr.aws/', '"mirror.gcr.io|mirror.gcr.io/', '"Docker Hub|docker.io/')]
ok('static: apt (10.11) is tried first, then MariaDB\'s own 10.11 build, ECR Public, mirror.gcr.io, Docker Hub, and apt\'s any version last', -1 not in order and order == sorted(order) and sh.find('from_apt any; then') > order[-1], order)
ok('static: each failure names its source, and the last error names them all', 'fail apt' in sh and 'fail "$1"' in sh and "couldn't start from any source" in sh)
users = [p for p in os.listdir(os.path.join(DOCS, '.github', 'workflows')) if 'docker exec "$TV_DB_CONTAINER"' in read('.github/workflows/' + p)]
ok('static: no workflow reaches the database through docker exec "$TV_DB_CONTAINER" (TV_DB_ROOT works for either source)', not users, users)
want = [k for k in json.loads(read('tools/test-db.json')) if not k.startswith('_')]
ok('static: the script exports every variable tools/test-db.json names', all(('echo "%s=' % k) in sh for k in want), [k for k in want if ('echo "%s=' % k) not in sh])

runner = os.environ.get('GITHUB_ACTIONS') == 'true' or os.environ.get('TV_DB_START_TEST') == '1'
if not runner:
    print('NOT RUN blocked/works/tests/named: they install MariaDB and replace MySQL; run on a runner or with TV_DB_START_TEST=1 (no PASS line)')
else:
    # named (first: apt skipped, nothing installed by it)
    p, vals, calls = start({'TV_DB_SKIP_APT': '1', 'TV_DB_SKIP_ARCHIVE': '1'})
    err = p.stdout + p.stderr
    last = [l for l in err.splitlines() if l.startswith('::error::')]
    ok('named: with apt and MariaDB\'s build skipped and every registry unreachable, the start fails', p.returncode != 0, err)
    ok('named: its error names ECR Public, mirror.gcr.io and Docker Hub, each with the registry\'s answer',
       bool(last) and all(s in last[-1] for s in ('ECR Public', 'mirror.gcr.io', 'Docker Hub', 'Data limit exceeded')), last or err)
    ok('named: each registry was tried (twice), in order', [m for m in re.findall(r'(public\.ecr\.aws|mirror\.gcr\.io|docker\.io)(?:/docker)?/library/mariadb', calls)] ==
       ['public.ecr.aws', 'public.ecr.aws', 'mirror.gcr.io', 'mirror.gcr.io', 'docker.io', 'docker.io'], calls)

    # blocked
    p, vals, calls = start({})
    ok('blocked: with every registry unreachable, the setup starts the test database (exit 0)', p.returncode == 0, p.stdout + p.stderr)
    ok('blocked: it came from apt or MariaDB\'s own build, with no registry', vals.get('TV_DB_SOURCE') in ('apt', 'mariadb.org'), vals)
    print('source: %s' % vals.get('TV_DB_SOURCE'))
    ok('blocked: the env carries tools/test-db.json\'s values', all(vals.get(k) == str(v) for k, v in json.loads(read('tools/test-db.json')).items() if not k.startswith('_')), vals)

    # works
    env = dict(os.environ, **vals)
    q = ("$p = new PDO(getenv('MYSQL_TEST_DSN'), getenv('MYSQL_TEST_USER'), getenv('MYSQL_TEST_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);"
         "$p->exec('CREATE DATABASE IF NOT EXISTS tv_2403'); $p->exec('CREATE TABLE tv_2403.t (id INT PRIMARY KEY, s VARCHAR(9))');"
         "$p->exec(\"INSERT INTO tv_2403.t VALUES (1, 'ok')\"); echo $p->query('SELECT VERSION()')->fetchColumn(), ' ', $p->query('SELECT s FROM tv_2403.t')->fetchColumn();"
         "$p->exec('DROP DATABASE tv_2403');")
    r = subprocess.run(['php', '-r', q], capture_output=True, text=True, env=env)
    ok('works: tv makes a database and a table on 127.0.0.1:3306 (MariaDB 10.11)', r.returncode == 0 and r.stdout.startswith('10.11.') and r.stdout.endswith(' ok'), r.stdout + r.stderr)
    r = subprocess.run('$TV_DB_ROOT -e "CREATE DATABASE IF NOT EXISTS tv_2403s" && echo "CREATE TABLE t (id INT);" | $TV_DB_ROOT tv_2403s && '
                       '$TV_DB_ROOT -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=\'tv_2403s\'"; $TV_DB_ROOT -e "DROP DATABASE tv_2403s"',
                       shell=True, capture_output=True, text=True, env=env)
    ok('works: $TV_DB_ROOT loads a schema, as pm-run and pm-task do', r.returncode == 0 and r.stdout.strip() == '1', r.stdout + r.stderr)

    # tests
    app = os.environ.get('SITE_APP', '')
    if not app or not os.path.isdir(app):
        print('NOT RUN tests: no $SITE_APP (the setup\'s mirror) here (no PASS line)')
    else:
        out = tempfile.mkdtemp(prefix='tvdb-out-')
        for t in (['php', 'tools/support-step3-tests/page.php', app], ['php', 'tools/support-step5-tests/founder_wait.php', app, out],
                  ['php', 'tools/support-step5-tests/related.php', app, out]):
            r = subprocess.run(t, capture_output=True, text=True, env=env, cwd=DOCS, timeout=600)
            ok('tests: %s passes on the database the blocked start gave' % t[1], r.returncode == 0 and not re.search(r'^FAIL', r.stdout, re.M), (r.stdout + r.stderr)[-800:])

print('%s: %d check(s) failed' % ('FAIL' if fails else 'PASS', fails))
sys.exit(1 if fails else 0)
