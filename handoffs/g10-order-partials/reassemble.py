#!/usr/bin/env python3
"""Proof (G10): the new page, with each include put back as its partial's body and each CSS call as the function's
string, is byte for byte the live client-order.php; and the CSS functions return exactly the lines they replaced."""
import sys, subprocess, re
orig, build = sys.argv[1], sys.argv[2]
o = open(orig, 'rb').read().decode()
n = open(build + '/website/admin/client-order.php', 'rb').read().decode()
def body(p):
    s = open(build + '/app/ui/' + p).read()
    s = s.split('\n?>\n', 1)[1]          # drop the header block (its ?>\n prints nothing)
    s = s.replace("__DIR__ . '/pack-form.php'", "__DIR__ . '/../../app/ui/pack-form.php'")
    assert s.endswith('<?php endif; ?>\n'); return s
css = subprocess.run(['php', '-r', 'require $argv[1]; echo json_encode([tv_order_shipping_css(), tv_order_files_css()]);', build + '/app/ui/order-sections-css.php'], capture_output=True, text=True, check=True).stdout
import json; cs, cf = json.loads(css)
r = n.replace("require_once __DIR__ . '/../../app/ui/order-sections-css.php';   // the two sections' CSS (help plan G10)\n", '', 1)
r = r.replace("<?= tv_order_shipping_css() ?>\n", cs, 1).replace("<?= tv_order_files_css() ?>\n", cf, 1)
r = r.replace("<?php include __DIR__ . '/../../app/ui/order-files.php'; ?>\n", body('order-files.php'), 1)
r = r.replace("<?php include __DIR__ . '/../../app/ui/order-shipping.php'; ?>\n", body('order-shipping.php'), 1)
print('reassembled == live:', r == o, len(r), len(o))
sys.exit(0 if r == o else 1)
