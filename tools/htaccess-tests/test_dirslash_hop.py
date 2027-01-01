#!/usr/bin/env python3
"""sm-dirslash-hop: the root .htaccess adds a folder's slash on the public path (rule 1b).

Runs a local Apache 2.4 with the live layout (the domain root holding .htaccess, website/ and app/; Host
traversence.com) twice: once with the canonical live .htaccess (canonical/public_html-traversence.htaccess in
degraffics/traverse-3way-sync), to show the rig reproduces live's /claim -> /website/claim/ hop, and once with
handoffs/sm-dirslash-hop/_htaccess-staged.txt, to show the hop is gone and nothing else changed.

Needs apache2 (apt-get install apache2); skips when it isn't installed. The canonical copy is read from
$CANONICAL_HTACCESS, else ../traverse-3way-sync/canonical/ beside this repo; without it only the staged checks run.
"""
import os, shutil, socket, subprocess, sys, tempfile, time, unittest, http.client

HERE = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(HERE))
STAGED = os.path.join(REPO, 'handoffs', 'sm-dirslash-hop', '_htaccess-staged.txt')
CANON = os.environ.get('CANONICAL_HTACCESS') or os.path.join(
    os.path.dirname(REPO), 'traverse-3way-sync', 'canonical', 'public_html-traversence.htaccess')
APACHE = shutil.which('apache2') or shutil.which('httpd')
MODS = '/usr/lib/apache2/modules'


def free_port():
    s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p


class Rig:
    def __init__(self, htaccess):
        self.dir = tempfile.mkdtemp(prefix='dirslash-')
        root = os.path.join(self.dir, 'traversence')
        for d in ('website/claim', 'website/experiences', 'website/guides/coast', 'website/_errors', 'app/lib'):
            os.makedirs(os.path.join(root, d))
        for f, body in (('website/index.html', 'home'), ('website/claim/index.html', 'claim folder'),
                        ('website/claim.php', 'claim page'), ('website/experiences/index.html', 'exp'),
                        ('website/guides/coast/index.html', 'coast'), ('website/_errors/403.html', 'no'),
                        ('app/lib/x.php', 'secret')):
            open(os.path.join(root, f), 'w').write(body)
        shutil.copy(htaccess, os.path.join(root, '.htaccess'))
        self.port = free_port()
        conf = os.path.join(self.dir, 'httpd.conf')
        mods = ''.join('LoadModule %s_module %s/mod_%s.so\n' % (m, MODS, m)
                       for m in ('mpm_event', 'authz_core', 'dir', 'mime', 'rewrite', 'alias'))
        open(conf, 'w').write(mods + '''
ServerRoot "{d}"
PidFile "{d}/httpd.pid"
ErrorLog "{d}/error.log"
Listen 127.0.0.1:{p}
ServerName traversence.com
DocumentRoot "{r}"
DirectoryIndex index.html
TypesConfig /etc/mime.types
<Directory "{r}">
  AllowOverride All
  Require all granted
</Directory>
'''.format(d=self.dir, p=self.port, r=root))
        env = dict(os.environ, APACHE_RUN_USER='root', APACHE_RUN_GROUP='root')
        subprocess.run([APACHE, '-f', conf, '-k', 'start'], check=True, env=env, capture_output=True)
        for _ in range(50):
            try:
                socket.create_connection(('127.0.0.1', self.port), 0.2).close(); break
            except OSError:
                time.sleep(0.1)

    def get(self, path, host='traversence.com'):
        c = http.client.HTTPConnection('127.0.0.1', self.port, timeout=5)
        c.request('GET', path, headers={'Host': host}); r = c.getresponse(); r.read(); c.close()
        loc = r.getheader('Location') or ''
        for pre in ('http://%s' % host, 'https://%s' % host):
            if loc.startswith(pre):
                loc = loc[len(pre):]
        return r.status, loc

    def follow(self, path, host='traversence.com', limit=6):
        hops = []
        while True:
            st, loc = self.get(path, host)
            if st not in (301, 302) or len(hops) >= limit:
                return st, path, hops
            hops.append(loc); path = loc

    def stop(self):
        subprocess.run([APACHE, '-f', os.path.join(self.dir, 'httpd.conf'), '-k', 'stop'], capture_output=True)
        time.sleep(0.3); shutil.rmtree(self.dir, ignore_errors=True)


@unittest.skipUnless(APACHE and os.path.isdir(MODS), 'apache2 not installed')
class Staged(unittest.TestCase):
    @classmethod
    def setUpClass(cls): cls.rig = Rig(STAGED)

    @classmethod
    def tearDownClass(cls): cls.rig.stop()

    def test_folder_without_slash_gets_it_on_the_public_path(self):
        for path in ('/claim', '/experiences', '/guides/coast'):
            self.assertEqual(self.rig.get(path), (301, path + '/'), path)

    def test_query_string_kept(self):
        self.assertEqual(self.rig.get('/claim?listing=12&mode=contribute'), (301, '/claim/?listing=12&mode=contribute'))

    def test_www_host_too(self):
        self.assertEqual(self.rig.get('/claim', 'www.traversence.com'), (301, '/claim/'))

    def test_no_hop_ever_shows_website(self):
        for path in ('/claim', '/claim?x=1', '/experiences', '/guides/coast', '/website/claim', '/website/claim/'):
            st, end, hops = self.rig.follow(path)
            self.assertEqual(st, 200, (path, hops))
            self.assertFalse([h for h in hops if '/website/' in h], (path, hops))
            self.assertLessEqual(len(hops), 2, (path, hops))

    def test_unchanged_paths(self):
        self.assertEqual(self.rig.get('/'), (200, ''))
        self.assertEqual(self.rig.get('/claim/'), (200, ''))
        self.assertEqual(self.rig.get('/claim.php'), (200, ''))
        self.assertEqual(self.rig.get('/no-such-page')[0], 404)
        self.assertEqual(self.rig.get('/no-such-folder/deeper')[0], 404)
        self.assertEqual(self.rig.get('/app')[0], 403)
        self.assertEqual(self.rig.get('/app/lib/x.php')[0], 403)
        self.assertEqual(self.rig.get('/website/claim.php'), (301, '/claim.php'))


@unittest.skipUnless(APACHE and os.path.isdir(MODS) and os.path.exists(CANON), 'apache2 or canonical copy missing')
class CanonicalReproducesLive(unittest.TestCase):
    def test_live_hop(self):
        rig = Rig(CANON)
        try:
            self.assertEqual(rig.get('/claim'), (301, '/website/claim/'))
        finally:
            rig.stop()


@unittest.skipUnless(os.path.exists(CANON), 'canonical copy missing')
class OnlyRule1bAdded(unittest.TestCase):
    def test_diff_is_one_block_before_rule_2(self):
        canon = open(CANON).read(); staged = open(STAGED).read()
        start = staged.index('# 1b. '); end = staged.index('# 2. Internally serve')
        self.assertEqual(staged[:start] + staged[end:], canon)
        self.assertLess(staged.index('# 1. If a visitor'), start)


if __name__ == '__main__':
    unittest.main(verbosity=2)
