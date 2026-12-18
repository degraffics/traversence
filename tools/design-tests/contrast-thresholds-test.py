#!/usr/bin/env python3
"""#2253: /admin/config/thresholds draws no text in #8A7355 on #FFFBF2 or #a62b2b on #3E2B1F; its meta text passes 4.5:1."""
import re, sys
src = open('traverse-3way-sync/sync-app/admin/sections.php', encoding='utf-8').read()
i = src.index('function tv_admin_mod_thresholds'); j = src.index('\nfunction ', i + 10)
body = src[i:j]
def lum(h):
    c = [int(h[k:k+2], 16) / 255 for k in (0, 2, 4)]
    c = [x / 12.92 if x <= .03928 else ((x + .055) / 1.055) ** 2.4 for x in c]
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]
def ratio(a, b):
    x, y = sorted((lum(a), lum(b)), reverse=True); return (x + .05) / (y + .05)
def mix(a, b, p):  # color-mix(in srgb, a p%, b)
    return ''.join('%02x' % round(int(a[k:k+2], 16) * p + int(b[k:k+2], 16) * (1 - p)) for k in (0, 2, 4))
fails = 0
def check(ok, msg):
    global fails; print(('PASS ' if ok else 'FAIL ') + msg); fails += (not ok)
check(not re.search(r'color:\s*#8a7355', body, re.I), 'no text colour #8A7355 in the thresholds section')
check(not re.search(r'[^-]color:\s*#a62b2b', body, re.I), 'no text colour #a62b2b in the thresholds section')
check(not re.search(r'#3e2b1f', body, re.I), 'no #3E2B1F background in the thresholds section')
meta = mix('2A1D14', '7A6A52', .35)
check(ratio(meta, 'FFFBF2') >= 4.5, 'var(--tv-meta) %s on #FFFBF2 = %.2f:1' % (meta, ratio(meta, 'FFFBF2')))
tok = open('traverse-3way-sync/sync-app/ui/theme-tokens.php').read()
check('--tv-meta:color-mix(in srgb,#2A1D14 35%,#7A6A52)' in tok, 'the token is the one computed')
print('%d failed' % fails); sys.exit(1 if fails else 0)
