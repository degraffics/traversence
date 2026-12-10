<?php declare(strict_types=1); require __DIR__."/../../stubs.php"; ?>
<style>
  .co-dest{margin-top:.5rem}.co-dest-hd{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.4rem 1rem}.co-money{font-size:.92rem}
  .co-lots{width:100%;border-collapse:collapse;margin-top:.5rem;font-size:.92rem}.co-lots th{text-align:left;font:700 .75rem system-ui,sans-serif;letter-spacing:.06em;text-transform:uppercase;color:#8A7355;border-bottom:1px solid #EADFC4;padding:.25rem}
  .co-lots td{padding:.3rem .25rem;border-bottom:1px solid #F1E8D4}.co-lots td.ok{color:#1F5C43;font-weight:700}.co-lots td.warn{color:#B45309;font-weight:700}
  .co-warn{color:#B45309;font-weight:600;margin:.3rem 0 0}.co-okp{color:#1F5C43;margin:.3rem 0 0}
  .co-pack{border:1px solid #EADFC4;background:#FFFBF2;border-radius:.5rem;padding:.5rem .65rem;margin-top:.45rem}.co-pack small{display:block;color:#6B5640}.co-pack-a{display:inline-flex;gap:.6rem;margin-top:.2rem}
  .co-docs ul{list-style:none;margin:.3rem 0;padding:0;display:grid;gap:.25rem}.co-docs li{display:flex;flex-wrap:wrap;gap:.2rem .6rem;align-items:baseline}.co-docs a{color:#92400E;text-decoration:underline}.co-docs small{color:#8A7355}
  .co-docs table{width:100%;border-collapse:collapse;font-size:.92rem;margin-top:.3rem}.co-docs td,.co-docs th{padding:.3rem .25rem;border-bottom:1px solid #F1E8D4;text-align:left;vertical-align:top}.co-docs th{font:700 .72rem system-ui,sans-serif;letter-spacing:.06em;text-transform:uppercase;color:#8A7355}
</style>
  <?php if ($inl): $odocs = array_values(array_filter($files[0] ?? [], fn ($f) => ($f['kind'] ?? '') !== 'label')); ?>
  <div class="hb-card tv-bleed co-docs" id="docs">
    <h2 class="hb-h" style="margin:0">Files &amp; versions</h2>
    <h3 style="margin:.5rem 0 0;font-size:1rem">The order's documents <small>(our team only: a contract, a P.O., a brief, the client's files for the whole job)</small></h3>
    <?php if (!$odocs): ?><p class="co-note" style="margin:.2rem 0">None yet.</p><?php else: ?><ul><?php foreach ($odocs as $f): ?><li><?= $fileLink($f, (ClientOrders::FILE_KINDS[$f['kind']] ?? 'File') . ' · order #' . $oid) ?> <small><?= $e(ClientOrders::FILE_KINDS[$f['kind']] ?? 'File') ?><?= !empty($f['created_at']) ? ' · ' . $e(date('M j', strtotime((string) $f['created_at']))) : '' ?></small>
      <?php if ($anyEd): ?><form method="post" style="display:inline"><?= $hidden('file_remove') ?><input type="hidden" name="file" value="<?= (int) $f['id'] ?>"><button class="co-lk" data-confirm="Take <?= $e($f['file_name']) ?> off the order?" data-yes="Take it off" data-danger>Remove</button></form><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($anyEd): ?><form method="post" enctype="multipart/form-data" class="co-f" style="grid-template-columns:auto minmax(0,1fr) auto;align-items:end"><?= $hidden('order_files') ?>
      <label>Kind<select class="hb-in" name="kind"><?php foreach (array_keys(array_diff_key(ClientOrders::FILE_KINDS, ['label' => 1])) as $k): ?><option value="<?= $k ?>"><?= $e(ClientOrders::FILE_KINDS[$k]) ?></option><?php endforeach; ?></select></label>
      <label>Files: one or several<input class="hb-in" type="file" name="file[]" multiple></label>
      <div><button class="hb-b">Add to the order</button></div></form><?php endif; ?>
    <?php $withFiles = array_filter($lines, fn ($x) => $x['product'] !== 'shipping'); if ($withFiles): ?>
    <h3 style="margin:.7rem 0 0;font-size:1rem">Each item's proofs and files</h3>
    <table><tr><th>Item</th><th>Proofs (the client sees)</th><th>Other files (ours)</th></tr>
    <?php foreach ($withFiles as $x): $xl = (int) $x['id']; $nv = count($x['versions']); $nf = count($files[$xl] ?? []); ?>
      <tr><td><a href="#l<?= $xl ?>"><?= $e($x['title']) ?></a></td>
        <td><button type="button" class="co-lk" data-item-open="<?= $xl ?>" data-tab="proofs"><?php $npf = count($x['proof_files'] ?? []); ?><?= $nv ? 'v' . (int) max(array_keys($x['versions'])) . ' · ' . $npf . ' file' . ($npf === 1 ? '' : 's') . ($nv > 1 ? ' · ' . ($nv - 1) . ' earlier' : '') : 'none yet' ?></button><?= $x['finals'] ? ' · print-ready ' . count($x['finals']) : '' ?></td>
        <td><button type="button" class="co-lk" data-item-open="<?= $xl ?>" data-tab="files"><?= $nf ? $nf . ' file' . ($nf === 1 ? '' : 's') : 'none · add' ?></button></td></tr>
    <?php endforeach; ?></table>
    <small class="co-note">Each item's panel keeps every version: open its Proofs to see them all, replace or remove a file; its Files for artwork, reference, documents and labels.</small>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($shipOk && Shipments::shipped($o)):
    Shipments::ensureLots($pdo, $oid);
    $dests = Shipments::destinations($pdo, $o); $lotsBy = Shipments::lots($pdo, $oid); $packs = Shipments::packs($pdo, $oid);
    $lineBy = array_column($lines, null, 'id'); $carr = ClientOrders::CARRIERS; ?>
  <h2 class="hb-h" id="ship">Shipping &amp; manifests <a class="co-print" href="/admin/manifest.php?id=<?= $oid ?>" target="_blank" rel="noopener">Print the master manifest ↗</a></h2>
  <?php foreach ($dests as $did => $d):
    $dl = []; foreach ($lotsBy as $lid0 => $ls) foreach ($ls as $lt) if ((int) $lt['dest_id'] === $did) $dl[] = $lt;
    $dp = array_filter($packs, fn ($p) => (int) $p['dest_id'] === $did);
    $actual = array_sum(array_map(fn ($p) => (int) $p['cost_cents'], $dp));
    $left = array_sum(array_map(fn ($lt) => max(0, (int) $lt['qty'] - (int) $lt['packed']), $dl)); ?>
  <div class="hb-card tv-bleed co-dest" id="d<?= $did ?>">
    <div class="co-dest-hd"><div><b><?= $e($d['label']) ?></b> <span class="co-note"><?= $e($d['text'] ?: ((int) $d['is_main'] ? 'Fill in Ship to above' : '')) ?></span></div>
      <div class="co-money">Estimate <b><?= $usd((int) $d['est_cents']) ?></b> · actual <b><?= $usd($actual) ?></b><?php if ($dp && $actual !== (int) $d['est_cents']): ?> <span class="hb-pill <?= $actual > (int) $d['est_cents'] ? 'red' : 'ok' ?>"><?= $actual > (int) $d['est_cents'] ? '+' : '−' ?><?= $usd(abs($actual - (int) $d['est_cents'])) ?></span><?php endif; ?>
        · <a class="hb-go" href="/admin/manifest.php?id=<?= $oid ?>&amp;dest=<?= $did ?>" target="_blank" rel="noopener">Manifest ↗</a></div></div>
    <?php if ($anyEd): ?><details class="co-more"><summary>Edit this destination</summary>
      <form method="post" class="co-f" novalidate><?= $hidden('dest_save') ?><input type="hidden" name="dest" value="<?= $did ?>">
        <div class="three"><label>Call it<input class="hb-in" name="label" value="<?= $e($d['label']) ?>" maxlength="80"></label><label>Method (how it goes)<input class="hb-in" name="method" value="<?= $e($d['method']) ?>" maxlength="60" placeholder="UPS Ground, USPS flat rate"></label><label>Shipping estimate (charged)<input class="hb-in" name="est" inputmode="decimal" value="<?= (int) $d['est_cents'] ? number_format($d['est_cents'] / 100, 2, '.', '') : '' ?>" placeholder="0.00"<?= $editable ? '' : ' readonly' ?>></label></div>
        <?php if (!(int) $d['is_main']): ?><div class="three"><label>Name on the package<input class="hb-in" name="name" value="<?= $e($d['name']) ?>" maxlength="120"></label><label>Street<input class="hb-in" name="street" value="<?= $e($d['street']) ?>" maxlength="160"></label><label>Town<input class="hb-in" name="city" value="<?= $e($d['city']) ?>" maxlength="80"></label></div>
        <div class="three"><label>State<input class="hb-in" name="state" value="<?= $e($d['state']) ?>" maxlength="2"></label><label>ZIP<input class="hb-in" name="zip" value="<?= $e($d['zip']) ?>" maxlength="10"></label><span></span></div><?php endif; ?>
        <div><button class="hb-b">Save</button></div></form>
      <?php if (!(int) $d['is_main']): ?><form method="post" style="margin-top:.3rem"><?= $hidden('dest_delete') ?><input type="hidden" name="dest" value="<?= $did ?>"><button class="hb-b no" data-confirm="Remove <?= $e($d['label']) ?>? Its lots go back to Ship to." data-yes="Remove" data-danger>Remove this destination</button></form><?php endif; ?>
    </details><?php endif; ?>
    <table class="co-lots"><thead><tr><th>Item</th><th>Lot</th><th>Qty</th><th>Packed</th></tr></thead><tbody>
      <?php if (!$dl): ?><tr><td colspan="4" class="co-note">Nothing goes here yet. Send items or lots here with their ship icon.</td></tr><?php endif; ?>
      <?php foreach ($dl as $lt): ?><tr><td><?= $e($lineBy[(int) $lt['line_id']]['title'] ?? '') ?></td><td><?= $e($lt['label']) ?></td><td><?= (int) $lt['qty'] ?></td><td class="<?= (int) $lt['packed'] >= (int) $lt['qty'] ? 'ok' : 'warn' ?>"><?= (int) $lt['packed'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php if ($dl && $left): ?><p class="co-warn"><?= $left ?> not packed yet.</p><?php elseif ($dl): ?><p class="co-okp">Everything here is packed.</p><?php endif; ?>
    <?php $pn = 0; foreach ($dp as $pid => $p): $pn++; ?>
    <div class="co-pack"><b>Pack <?= $pn ?></b> <?= $e($p['box']) ?><?= (float) $p['weight_lb'] ? ' · ' . $e(rtrim(rtrim((string) $p['weight_lb'], '0'), '.')) . ' lb' : '' ?><?= $p['carrier'] !== '' ? ' · ' . $e($carr[$p['carrier']] ?? '') : '' ?><?= $p['service'] !== '' ? ' ' . $e($p['service']) : '' ?><?= (int) $p['cost_cents'] ? ' · ' . $usd($p['cost_cents']) : '' ?><?= $p['tracking'] !== '' ? ' · ' . $e($p['tracking']) : '' ?>
      <small><?= $e(implode(', ', array_map(function ($lid1, $q) use ($dl, $lineBy) { foreach ($dl as $lt) if ((int) $lt['id'] === $lid1) return $q . ' × ' . ($lineBy[(int) $lt['line_id']]['title'] ?? '') . ($lt['label'] !== '' ? ' (' . $lt['label'] . ')' : ''); return ''; }, array_keys($p['items'] ?? []), $p['items'] ?? []))) ?: 'Empty' ?></small>
      <span class="co-pack-a"><a class="hb-go" href="/admin/manifest.php?id=<?= $oid ?>&amp;pack=<?= $pid ?>" target="_blank" rel="noopener">Packing slip ↗</a><?php if ($p['label_id']): ?> <a class="hb-go" href="/api/order-proof.php?o=<?= $oid ?>&amp;f=<?= (int) $p['label_id'] ?>" data-proof="image" data-proof-title="Label · pack <?= $pn ?>">Label</a><?php endif; ?></span>
      <details class="co-more"><summary>Edit</summary><?php $pk = $p; include __DIR__ . '/../../app/ui/pack-form.php'; ?>
        <form method="post"><?= $hidden('pack_delete') ?><input type="hidden" name="pack" value="<?= $pid ?>"><button class="hb-b no" data-confirm="Remove this pack?" data-yes="Remove" data-danger>Remove the pack</button></form></details>
    </div>
    <?php endforeach; ?>
    <?php if ($dl): ?><details class="co-more"><summary>+ Add a pack</summary><?php $pk = ['id' => 0, 'dest_id' => $did, 'items' => []]; include __DIR__ . '/../../app/ui/pack-form.php'; ?></details><?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if (Shipments::mode($o) === 'multi'): ?>
  <details class="hb-card tv-bleed co-more"><summary>+ Add a destination</summary>
    <form method="post" class="co-f" novalidate><?= $hidden('dest_save') ?>
      <div class="three"><label>Call it<input class="hb-in" name="label" maxlength="80" placeholder="Store 2, Event venue"></label><label>Name on the package<input class="hb-in" name="name" maxlength="120"></label><label>Street<input class="hb-in" name="street" maxlength="160"></label></div>
      <div class="three"><label>Town<input class="hb-in" name="city" maxlength="80"></label><label>State<input class="hb-in" name="state" maxlength="2" placeholder="AZ"></label><label>ZIP<input class="hb-in" name="zip" maxlength="10" inputmode="numeric"></label></div>
      <div class="two"><label>Method<input class="hb-in" name="method" maxlength="60" placeholder="UPS Ground"></label><label>Shipping estimate (charged)<input class="hb-in" name="est" inputmode="decimal" placeholder="0.00"></label></div>
      <div><button class="hb-b go">Add the destination</button></div></form>
  </details>
  <?php endif; ?>
  <div class="co-dlg" id="co-lots" hidden role="dialog" aria-modal="true" aria-label="Lots and destinations">
   <div class="co-dlg-box" style="width:min(40rem,calc(100% - 24px))">
    <div class="co-dlg-bar"><b>Lots: <span data-lots-title></span></b><span style="flex:1"></span><button type="button" class="co-dlg-x" data-lots-close aria-label="Close">×</button></div>
    <form method="post" class="co-f co-dlg-body" novalidate><?= $hidden('lots_save') ?><input type="hidden" name="line" value="">
      <p class="co-note" style="margin:0">Split the item into lots and send each where it goes. <span data-lots-sum></span></p>
      <div data-lots-rows></div>
      <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center"><button type="button" class="hb-b" data-lot-add>+ Lot</button>
        <span>Split into <input class="hb-in" style="width:4.5rem;display:inline-block" data-split-n inputmode="numeric" placeholder="10"> equal lots <button type="button" class="hb-b" data-lots-split>Split</button></span></div>
      <div><button class="hb-b go">Save the lots</button></div>
    </form>
   </div>
  </div>
  <template id="co-lots-data"><?= $e(json_encode(['dests' => array_map(fn ($d) => ['id' => (int) $d['id'], 'label' => $d['label']], array_values($dests)), 'single' => Shipments::mode($o) === 'single',
      'lines' => array_map(fn ($l) => ['id' => (int) $l['id'], 'title' => $l['title'], 'qty' => Shipments::itemQty($l), 'lots' => array_map(fn ($lt) => ['id' => (int) $lt['id'], 'qty' => (int) $lt['qty'], 'dest' => (int) $lt['dest_id'], 'label' => $lt['label']], $lotsBy[(int) $l['id']] ?? [])], Shipments::shippable($lines))], JSON_UNESCAPED_UNICODE)) ?></template>
  <?php endif; ?>
END
