#!/usr/bin/env python3
"""G10: move client-order.php's Files and versions and Shipping sections (markup and CSS) into partials, byte for byte."""
import sys, os
src, out = sys.argv[1], sys.argv[2]
b = open(src, 'rb').read().decode('utf-8')
L = b.split('\n')   # L[i] is line i+1

def take(first, last, start_txt, end_txt):
    assert L[first - 1].startswith(start_txt), (first, L[first - 1][:80])
    assert L[last - 1] == end_txt, (last, L[last - 1][:80])
    return L[first - 1:last]

files = take(1097, 1118, "  <?php if ($inl): $odocs = ", "  <?php endif; ?>")
ship = take(1119, 1180, "  <?php if ($shipOk && Shipments::shipped($o)):", "  <?php endif; ?>")
assert L[1180].startswith('  <?php // the item panel (decisions/0107)')
css_ship = take(468, 472, "  .co-dest{margin-top:.5rem}", L[471])
assert L[471].startswith('  .co-pack{')
css_files = take(523, 524, "  .co-docs ul{", L[523])
assert L[523].startswith('  .co-docs table{')
for x in css_ship + css_files:
    assert "'" not in x and '\\' not in x, x[:60]

INC = "__DIR__ . '/../../app/ui/pack-form.php'"
ship_txt = '\n'.join(ship)
assert ship_txt.count(INC) == 2
ship_txt = ship_txt.replace(INC, "__DIR__ . '/pack-form.php'")
files[0] = files[0][2:]   # the page keeps the line's indent before the include
ship_txt = ship_txt[2:]

H_FILES = """<?php
// app/ui/order-files.php — the client order page's "Files & versions" section (admin/client-order.php, #docs): the order's
// own documents (our team only) with their add form, and each item's proofs and files, opening the item panel's tabs
// (decisions/0101, 0107; uploads per 0127). Moved out of the page as it was (help plan G10), rendering the same bytes.
// Included in the page's scope like pack-form.php: expects $inl, $files, $lines, $oid, $anyEd, $hidden, $e, $fileLink.
// Its CSS is tv_order_files_css() (app/ui/order-sections-css.php), printed in the page's <style> block.
?>
"""
H_SHIP = """<?php
// app/ui/order-shipping.php — the client order page's "Shipping & manifests" section (admin/client-order.php, #ship;
// Shipments, decisions/0101): each destination with its estimate and actual, its lots, its packs (app/ui/pack-form.php),
// + Add a destination, and the Lots dialog with its data. Moved out of the page as it was (help plan G10), rendering the
// same bytes. Included in the page's scope like pack-form.php: expects $shipOk, $o, $oid, $lines, $anyEd, $editable,
// $hidden, $e, $usd, $pdo; it sets $dests, $lotsBy, $packs, $lineBy, $carr for the page after it, as before.
// Its CSS is tv_order_shipping_css() (app/ui/order-sections-css.php), printed in the page's <style> block.
?>
"""
CSS = """<?php
// app/ui/order-sections-css.php — the CSS of the client order page's Files & versions (app/ui/order-files.php) and Shipping
// & manifests (app/ui/order-shipping.php) sections, printed where they were in admin/client-order.php's <style> block, so
// the page renders the same bytes (help plan G10; app/ui/cost-tab.php's tv_cost_css() pattern). .co-print stays in the
// page's line with .co-modef; .co-money, .co-warn and .co-okp are also used by the page's other sections.
declare(strict_types=1);

function tv_order_shipping_css(): string
{
    return '%s' . "\\n";
}

function tv_order_files_css(): string
{
    return '%s' . "\\n";
}
""" % ("' . \"\\n\"\n        . '".join(css_ship), "' . \"\\n\"\n        . '".join(css_files))

# The page: CSS lines and sections replaced in place (bottom up, so line numbers hold)
NL = L[:]
NL[1096:1180] = ["  <?php include __DIR__ . '/../../app/ui/order-files.php'; ?>",
                 "  <?php include __DIR__ . '/../../app/ui/order-shipping.php'; ?>"]
NL[522:524] = ["<?= tv_order_files_css() ?>"]
NL[467:472] = ["<?= tv_order_shipping_css() ?>"]
req = "require_once __DIR__ . '/../../app/ui/cost-tab.php';"
i = NL.index(req)
NL.insert(i + 1, "require_once __DIR__ . '/../../app/ui/order-sections-css.php';   // the two sections' CSS (help plan G10)")

os.makedirs(out + '/website/admin', exist_ok=True); os.makedirs(out + '/app/ui', exist_ok=True)
open(out + '/website/admin/client-order.php', 'wb').write('\n'.join(NL).encode())
open(out + '/app/ui/order-files.php', 'wb').write((H_FILES + '\n'.join(files) + '\n').encode())
open(out + '/app/ui/order-shipping.php', 'wb').write((H_SHIP + ship_txt + '\n').encode())
open(out + '/app/ui/order-sections-css.php', 'wb').write(CSS.encode())
print('ok')
