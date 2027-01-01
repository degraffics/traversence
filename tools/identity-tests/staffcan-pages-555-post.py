#!/usr/bin/env python3
"""#555 (R&Q's build No-go, move 3438): every action POSTed through the real page, and the notice it shows after the redirect.
journeys.php: publish, unpublish, hide, restore, delete (and pg_hide/pg_restore refused with why for Staff in Content); a refused
publish, hide and delete for Staff in Content; landmarks.php's approve refused with its reason for Staff in Content; nations.php's Save
for the test Executive, refused with data.nations' reason for Staff in Content. Each check reads the notice (ok or err) and, for
what changes data, the row itself.
  The bench (staffcan-pages-555-bench/): MariaDB lv_main, `php setup.php <app>` then `mysql lv_main < tables.sql`, then
  `php -S 127.0.0.1:<port> -t <website>` with DB_* set (app/ beside website/).
  python3 staffcan-pages-555-post.py <port>   exit 0 when every check passes."""
import re, subprocess, sys, urllib.parse, urllib.request

port = sys.argv[1] if len(sys.argv) > 1 else '8555'
BASE = 'http://127.0.0.1:%s' % port
CSRF = 'a' * 64   # the bench's seeded sessions (setup.php)
ok = bad = 0


def t(name, cond, got=None):
    global ok, bad
    ok, bad = (ok + 1, bad) if cond else (ok, bad + 1)
    print(('  ok  ' if cond else 'FAIL  ') + name + ('' if cond or got is None else ' — got %r' % (got,)))


def sql(q):
    return subprocess.run(['mysql', '-uroot', '-N', '-B', 'lv_main', '-e', q], capture_output=True, text=True).stdout.strip()


def req(who, path, data=None):
    """GET, or POST data then follow the 303 as a browser does; -> (status, html)."""
    body = urllib.parse.urlencode(dict(data, csrf=CSRF)).encode() if data is not None else None
    r = urllib.request.Request(BASE + path, data=body, headers={'Cookie': 'traversence_session=bench' + who, 'Accept': 'text/html'})
    try:
        with urllib.request.urlopen(r) as resp:
            return resp.status, resp.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace')


def notice(html, cls):
    m = re.search(r'<p class="%s (ok|err)">([^<]*)</p>' % cls, html)
    return (m.group(1), m.group(2).replace('&#039;', "'").replace('&amp;', '&')) if m else (None, '')


J = '/admin/journeys.php'
print('(1) journeys.php: each action through the page, as the test Executive')
sql("UPDATE journeys SET status = 'draft', hidden_reason = '' WHERE id = 1; UPDATE journeys SET status = 'published' WHERE id IN (2, 3)")
for do, jid, extra, want, state in [('publish', 1, {}, 'Published.', 'published'), ('unpublish', 1, {}, 'Back to a draft.', 'draft'),
                                    ('hide', 3, {'why': 'Bench check'}, 'Hidden. Its author still sees it, with your reason.', 'hidden'),
                                    ('restore', 3, {}, 'Restored.', 'published')]:
    st, h = req('exec', J, dict(do=do, id=jid, **extra))
    kind, words = notice(h, 'jm-msg')
    t('%s: the notice says %r and the journey is %s' % (do, want, state), st == 200 and kind == 'ok' and words == want and sql('SELECT status FROM journeys WHERE id = %d' % jid) == state, (st, kind, words))
st, h = req('exec', J, dict(do='delete', id=1))
kind, words = notice(h, 'jm-msg')
t('delete: the notice says Deleted. (not Unknown action.) and the piece is gone', kind == 'ok' and words == 'Deleted.' and sql('SELECT COUNT(*) FROM journeys WHERE id = 1') == '0', (kind, words))
st, h = req('exec', J, dict(do='delete', id=3))
kind, words = notice(h, 'jm-msg')
t('delete of a contributor\'s journey is refused in words, and it stays', kind == 'err' and 'Hide a contributor' in words and sql('SELECT COUNT(*) FROM journeys WHERE id = 3') == '1', (kind, words))
st, h = req('exec', J, dict(do='nosuch', id=2))
t('an unknown action still says so', notice(h, 'jm-msg') == ('err', 'Unknown action.'), notice(h, 'jm-msg'))

print('(2) journeys.php: refused with why for Staff in Content')
sql("INSERT INTO journeys (id, author_id, voice, status, title, body, updated_at) VALUES (1, 2, 'traversence', 'draft', 'Morning at Window Rock', 'A short walk to the arch at sunrise, and where to park.', NOW())")
for do, jid, extra, want in [('publish', 1, {}, 'Publishing needs a Manager or above in Content.'), ('hide', 2, {'why': 'x'}, 'Hiding journeys needs a Manager or above in Content or Operations.'),
                             ('delete', 1, {}, 'Only Traversence pieces can be deleted, by whoever may publish them. Hide a contributor\'s journey instead.'),
                             ('pg_hide', 1, {'why': 'x'}, 'Hiding guides needs a Manager or above in Content or Operations.')]:
    st, h = req('staffcon', J, dict(do=do, id=jid, **extra))
    t('%s: %r' % (do, want), notice(h, 'jm-msg') == ('err', want), notice(h, 'jm-msg'))
t('… and nothing changed', sql('SELECT status FROM journeys WHERE id = 1') == 'draft' and sql('SELECT status FROM journeys WHERE id = 2') == 'published')

print('(3) landmarks.php and nations.php')
sql("UPDATE landmarks SET status = 'waiting' WHERE gnis_id = 101")
st, h = req('staffcon', '/admin/landmarks.php', dict(do='approve', id=101))
t('landmarks approve for Staff in Content: refused with its reason, still waiting', notice(h, 'lk-msg') == ('err', 'Approving needs a Manager or above in Content or Operations.') and sql('SELECT status FROM landmarks WHERE gnis_id = 101') == 'waiting', notice(h, 'lk-msg'))
sql("UPDATE landmarks SET status = 'shown' WHERE gnis_id = 101")
st, h = req('staffcon', '/admin/nations.php?id=1', dict(name='The Hopi Tribe', office='Changed by Staff'))
t('nation Save for Staff in Content: refused with data.nations\' reason, unchanged', notice(h, 'nt-msg') == ('err', 'Saving a nation\'s details needs data.nations: Needs a Manager or above in Content.') and sql('SELECT office FROM nations WHERE id = 1') != 'Changed by Staff', notice(h, 'nt-msg'))
st, h = req('exec', '/admin/nations.php?id=1', dict(name='The Hopi Tribe', office='Hopi Cultural Preservation Office'))
k, w = notice(h, 'nt-msg')
t('nation Save for the test Executive: saved (live: Saving needs an Editor)', k == 'ok' and w.startswith('Saved'), (k, w))
print('\n%d passed, %d failed' % (ok, bad))
sys.exit(1 if bad else 0)
