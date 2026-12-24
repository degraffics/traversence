#!/usr/bin/env python3
"""The local test database, from a repo config file, not an env prefix (#2383 item 2).

`MYSQL_TEST_DSN=… python3 tools/page-audit/send.py …` never matched its allow rule (the DSN's ';' makes the prefixed command read as two),
so auto mode stopped every builder's send. send.py, donewhen.py's named tests and the PHP tests (tools/test-db.php) now read
tools/test-db.json (committed, loopback only) and tools/test-db.local.json (gitignored, a session's own MariaDB) when the environment
names none: the environment wins, then the local file, then the committed one. A host that isn't loopback (or a unix socket) is refused,
so a config file can never point the tests at a live database.

    python3 tools/page-audit/testdb.py          # prints the variables it would fill (names and hosts only, never a password)

Tests: tools/workflow-tests/test_db_config_test.py.
"""
import json, os, re, sys

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
FILES = ('tools/test-db.local.json', 'tools/test-db.json')   # first wins
LOOPBACK = ('127.0.0.1', 'localhost', '::1')
HOSTS = ('DB_HOST', 'BENCH_DB_HOST')


def dsn_host(dsn):
    """Pure: the host a PDO DSN names, '' for a unix socket, None when it names neither."""
    if re.search(r'(?:^|[:;])unix_socket=', dsn or ''):
        return ''
    m = re.search(r'(?:^|[:;])host=([^;]+)', dsn or '')
    return m.group(1).strip() if m else None


def refused(values):
    """Pure: why these values can't be used ('' when fine): every host is loopback or a socket."""
    for k in HOSTS:
        if k in values and str(values[k]).strip() not in LOOPBACK:
            return '%s is %r: the test database is loopback only (never a live one)' % (k, values[k])
    if 'MYSQL_TEST_DSN' in values:
        h = dsn_host(str(values['MYSQL_TEST_DSN']))
        if h is None or (h and h not in LOOPBACK):
            return 'MYSQL_TEST_DSN names host %r: the test database is loopback only (never a live one)' % h
    return ''


def load(docs=DOCS):
    """The config's values, the local file over the committed one: {name: value}. A refused file raises ValueError."""
    out = {}
    for rel in reversed(FILES):   # committed first, the local file on top
        p = os.path.join(docs, rel)
        if not os.path.isfile(p):
            continue
        with open(p) as f:
            d = json.load(f)
        vals = {k: str(v) for k, v in d.items() if not k.startswith('_')}
        why = refused(vals)
        if why:
            raise ValueError('%s: %s' % (rel, why))
        out.update(vals)
    return out


GROUPS = ('MYSQL_TEST_', 'BENCH_DB_', 'DB_')   # longest first: BENCH_DB_ before DB_


def group(k):
    return next((g for g in GROUPS if k.startswith(g)), k)


def fill(env, docs=DOCS):
    """A copy of env with the config's variables filled in, a group at a time (MYSQL_TEST_*, DB_*, BENCH_DB_*): a group the
    environment sets any of is left wholly to the environment, so a session's own MYSQL_TEST_DSN (a socket, user root) is never
    paired with the file's user tv."""
    out = dict(env)
    taken = {group(k) for k, v in env.items() if v and group(k) in GROUPS}
    for k, v in load(docs).items():
        if group(k) not in taken and not out.get(k):
            out[k] = v
    return out


if __name__ == '__main__':
    try:
        vals = load()
    except ValueError as e:
        sys.exit('Refused: %s' % e)
    for k in sorted(vals):
        secret = k.endswith(('_PASS', '_PASSWORD'))
        print('%s = %s (%s)' % (k, '(set)' if secret else (os.environ.get(k) or vals[k]), 'environment' if os.environ.get(k) else 'config'))
