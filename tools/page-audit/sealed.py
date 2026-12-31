#!/usr/bin/env python3
"""tools/page-audit/sealed.py — sm-liveread-artifact (support move 1236): open a sealed artifact (.github/actions/sealed-upload: a .tgz
encrypted with openssl enc -aes-256-cbc -pbkdf2 -iter 200000 to the LIVE_READ_KEY repository secret). The repository is public, so a
live read's artifact is never readable without the key; only the workflows that hold LIVE_READ_KEY open it (verifier_read.py in
pm-task.yml), and they delete the artifact once read.
  python3 tools/page-audit/sealed.py <file.tgz.enc | artifact.zip> <out dir>   (LIVE_READ_KEY in the environment) -> its files, extracted
"""
import io, os, subprocess, sys, tarfile, zipfile

ITER = '200000'


class SealError(Exception):
    pass


def seal(data, key):
    """bytes -> the sealed bytes (as the action writes them; tests use it)."""
    return _openssl(['-e'], data, key)


def _openssl(mode, data, key):
    if not key:
        raise SealError("LIVE_READ_KEY isn't set: the sealed artifact can't be opened")
    p = subprocess.run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', ITER, '-salt', *mode, '-pass', 'env:LIVE_READ_KEY'],
                       input=data, capture_output=True, env=dict(os.environ, LIVE_READ_KEY=key))
    if p.returncode:
        raise SealError('openssl: %s' % p.stderr.decode('utf-8', 'replace').strip()[:200])
    return p.stdout


def unseal(blob, key=None):
    """A sealed .tgz.enc (or the artifact's zip holding one) -> {basename: bytes}. Raises SealError on a wrong or missing key."""
    key = os.environ.get('LIVE_READ_KEY', '') if key is None else key
    if blob[:2] == b'PK':   # the artifact's zip, as the REST API serves it
        with zipfile.ZipFile(io.BytesIO(blob)) as zf:
            names = [n for n in zf.namelist() if n.endswith('.tgz.enc')]
            if not names:
                raise SealError('the artifact holds no sealed file (an old, readable artifact is never opened)')
            blob = zf.read(names[0])
    tgz = _openssl(['-d'], blob, key)
    out = {}
    try:
        with tarfile.open(fileobj=io.BytesIO(tgz), mode='r:gz') as tf:
            for m in tf.getmembers():
                if m.isfile():
                    out[os.path.basename(m.name)] = tf.extractfile(m).read()
    except tarfile.TarError as e:
        raise SealError('not a sealed tarball: %s' % e)
    return out


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    with open(sys.argv[1], 'rb') as f:
        files = unseal(f.read())
    os.makedirs(sys.argv[2], exist_ok=True)
    for n, b in files.items():
        if n and not n.startswith('.') and '/' not in n:
            with open(os.path.join(sys.argv[2], n), 'wb') as g:
                g.write(b)
    print('\n'.join(sorted(files)))
