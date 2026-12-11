"""Header count badge (.tvn-badge) meets 4.5:1 (ticket #1018; white on copper was 4.26:1)."""
import re, sys, pathlib

def lum(h):
    h = h.lstrip('#'); c = [int(h[i:i+2], 16) / 255 for i in (0, 2, 4)]
    c = [x / 12.92 if x <= .03928 else ((x + .055) / 1.055) ** 2.4 for x in c]
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]

def ratio(a, b):
    x, y = sorted((lum(a), lum(b)), reverse=True)
    return (x + .05) / (y + .05)

root = pathlib.Path(__file__).resolve().parents[2]
src = None
for p in (root / 'build/app/ui/header.php', root / 'traverse-3way-sync/sync-app/ui/header.php', root / 'app/ui/header.php'):
    if p.exists():
        src = p.read_text(); break
assert src, 'header.php not found'
rule = re.search(r'\.tvn-badge\{[^}]*\}', src).group(0)
assert 'background:var(--tv-btn-inv)' in rule and 'color:var(--tv-btn-inv-text)' in rule, rule
r = ratio('#92400E', '#E4DCC5')
assert r >= 4.5, r
assert ratio('#ffffff', '#C85A17') < 4.5  # the old pair, for the record
print('ok', round(r, 2))
