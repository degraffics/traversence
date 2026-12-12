#!/usr/bin/env python3
"""S05 (#224): search.php's ?removed= blocks only for staff on a POST with the matching csrf field; search-panel.js POSTs it."""
import os, re, subprocess, sys
R = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
def src(rel):
    for base in ([os.environ['TV_SRC']] if os.environ.get('TV_SRC') else []) + ['traverse-3way-sync/sync-storage', 'website']:
        p = os.path.join(R, base, rel)
        if os.path.exists(p): return open(p).read()
    sys.exit('missing ' + rel)
php, js = src('api/search.php'), src('js/search-panel.js')
i = php.index("isset($_GET['removed'])"); blk = php[i:i + 1400]
assert "REQUEST_METHOD" in blk and "'POST'" in blk and "hash_equals" in blk and "$_POST['csrf']" in blk
assert "$staffBlock ? Auth::currentUserId() : null" in blk and "$canTeach ? Auth::currentUserId()" not in blk, 'a GET with a staff session must pass null staff'
assert "'csrf' => (string) $_SESSION['csrf_token']" in php and php.index("'csrf' =>") < php.index("session_write_close()", php.index("$sugCsrf = []")) 
assert "sendBeacon(API + '?removed='" in js and re.search(r"\?removed=.*?, fd\)", js, re.S) and "fd.append('csrf', staffCsrf)" in js and "d.csrf" in js
print('ok')
