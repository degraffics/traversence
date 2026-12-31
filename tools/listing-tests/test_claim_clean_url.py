#!/usr/bin/env python3
"""clean-claim-url (support #330): /claim/ answers 301 to /claim.php with the query kept, so traversence.com/claim opens the claim page.

Serves the release's website/claim/index.php (from releases/handover/clean-claim-url.zip, or the path in CLAIM_INDEX) with PHP's own
server beside a stand-in claim.php, and checks each address's status and Location. Exit 0 only when every check passes.
"""
import http.client, os, shutil, socket, subprocess, sys, tempfile, time, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
ZIP = os.path.join(HERE, '..', '..', 'releases', 'handover', 'clean-claim-url.zip')
CASES = [('/claim/', '/claim.php'), ('/claim/?listing=123', '/claim.php?listing=123'),
         ('/claim/?listing=123&mode=contribute', '/claim.php?listing=123&mode=contribute'), ('/claim/?new=1', '/claim.php?new=1')]


def main():
    d = tempfile.mkdtemp()
    try:
        os.makedirs(os.path.join(d, 'claim'))
        src = os.environ.get('CLAIM_INDEX')
        body = open(src, 'rb').read() if src else zipfile.ZipFile(ZIP).read('website/claim/index.php')
        open(os.path.join(d, 'claim', 'index.php'), 'wb').write(body)
        open(os.path.join(d, 'claim.php'), 'w').write('<?php echo "claim page";')
        s = socket.socket(); s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]; s.close()
        p = subprocess.Popen(['php', '-S', '127.0.0.1:%d' % port, '-t', d], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            bad = 0
            for path, want in CASES:
                for _ in range(50):
                    try:
                        c = http.client.HTTPConnection('127.0.0.1', port, timeout=5); c.request('GET', path); r = c.getresponse(); break
                    except OSError:
                        time.sleep(0.1)
                ok = r.status == 301 and r.getheader('Location') == want
                bad += not ok
                print(('ok  ' if ok else 'FAIL'), path, r.status, r.getheader('Location'))
            print('%d of %d checks pass' % (len(CASES) - bad, len(CASES)))
            return 1 if bad else 0
        finally:
            p.terminate(); p.wait()
    finally:
        shutil.rmtree(d, ignore_errors=True)


if __name__ == '__main__':
    sys.exit(main())
