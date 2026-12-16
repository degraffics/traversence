PLAN:
- market/index.php reads ?section= (shops|regional|aftermarket|trade). Shops forces from=business, Aftermarket forces from=people, Regional forces from=business plus f['section']='regional'. Trade shows a "coming" panel with no grid and no queries.
- A section strip goes above the search. Chips, paging and the JS pager keep section through $keep. The "From" filter is hidden when a section is set, and the section is a hidden field in the search form.
- Regional cards show "made in <geo hub name>". The hub name is looked up from geo_hubs by id, in a try/catch that falls back to the card's existing place label.
- MarketBiz::browseWhere adds the regional filter: i.kind IN (ticket, booking, harvest, madetoorder plus the keys of ItemKinds::LEGACY that map to them) and i.geo_hub_id IS NOT NULL. browse() and count() both go through it.
- section-rails.php: the market rail gets Shops, Experiences & Regional Goods, Aftermarket and Trade (coming), each linking to /market/?section=. The lit key follows ?section=.
- market-ui.php: strip CSS in tv_market_css that wraps on narrow screens.
- Assumes: ItemKinds::LEGACY maps old kind => new kind (seen in the reference). Legacy 'class' maps to ticket.
- Assumes: the table geo_hubs has columns id and name (taken from the existing i.geo_hub_id usage). The lookup is wrapped in try/catch so a wrong guess only falls back to the place label.
- Assumes: tv_market_card shows $c['place']. Regional sets the place to "made in <hub name>" before rendering.
- Not done here: faq.md is a stub pointing to per-entry files, so the FAQ entries and tools/ tests are for the apply session (the Tier 4 review is recorded on the ticket).

FILES:
website/market/index.php @ f0f0a1178e714682
app/lib/MarketBiz.php @ 83ee499280a7a35d
app/ui/section-rails.php @ 5e5aa6d27ec4ac58
app/ui/market-ui.php @ 0a9d6dda3da99bf5

CHANGES:
=== website/market/index.php ===
<<<<<<< OLD
$from = in_array((string) ($_GET['from'] ?? ''), ['people', 'business'], true) ? (string) $_GET['from'] : '';
=======
$from = in_array((string) ($_GET['from'] ?? ''), ['people', 'business'], true) ? (string) $_GET['from'] : '';
$SECTIONS = ['shops' => 'Shops', 'regional' => 'Experiences & Regional Goods', 'aftermarket' => 'Aftermarket', 'trade' => 'Trade'];
$section = isset($SECTIONS[(string) ($_GET['section'] ?? '')]) ? (string) $_GET['section'] : '';
if ($section === 'shops' || $section === 'regional') $from = 'business';
elseif ($section === 'aftermarket') $from = 'people';
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
$f = ['q' => $q, 'place' => $place, 'category' => $cat, 'kind' => $kind, 'max' => $max, 'free' => $free ? 1 : 0, 'before_at' => $beforeAt, 'sort' => $needTown ? 'new' : $sort, 'origin' => $origin];
=======
$f = ['q' => $q, 'place' => $place, 'category' => $cat, 'kind' => $kind, 'max' => $max, 'free' => $free ? 1 : 0, 'before_at' => $beforeAt, 'sort' => $needTown ? 'new' : $sort, 'origin' => $origin];
if ($section === 'regional') $f['section'] = 'regional';
if ($section === 'trade') $from = 'none';   // Trade is "coming": no grid, no queries
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
$posts = $ready && $from !== 'business' ? Market::browse($pdo, $f, $uid, $lim)['posts'] : [];
$items = $ready && $from !== 'people' && MarketBiz::ready($pdo) ? MarketBiz::browse($pdo, $f, $lim) : [];
=======
$posts = $ready && $from !== 'business' && $from !== 'none' ? Market::browse($pdo, $f, $uid, $lim)['posts'] : [];
$items = $ready && $from !== 'people' && $from !== 'none' && MarketBiz::ready($pdo) ? MarketBiz::browse($pdo, $f, $lim) : [];
if ($section === 'regional' && $items) {   // "made in <geo hub name>" (decisions/0135 'How it's built for Jan 1')
    $hubIds = array_values(array_unique(array_filter(array_map(fn ($i) => (int) ($i['geo_hub_id'] ?? 0), $items))));
    $hubNames = [];
    if ($hubIds) { try { foreach ($pdo->query('SELECT id, name FROM geo_hubs WHERE id IN (' . implode(',', $hubIds) . ')') as $hr) $hubNames[(int) $hr['id']] = (string) $hr['name']; } catch (Throwable) {} }
    foreach ($items as &$it) { $hn = $hubNames[(int) ($it['geo_hub_id'] ?? 0)] ?? ''; if ($hn !== '') $it['place'] = 'made in ' . $hn; }
    unset($it);
}
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
$total = $ready ? ($from !== 'business' ? Market::count($pdo, $f, $uid) : 0) + ($from !== 'people' ? MarketBiz::count($pdo, $f) : 0) : 0;
=======
$total = $ready && $from !== 'none' ? ($from !== 'business' ? Market::count($pdo, $f, $uid) : 0) + ($from !== 'people' ? MarketBiz::count($pdo, $f) : 0) : 0;
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
$keep = array_filter(['q' => $q,
=======
$keep = array_filter(['section' => $section, 'q' => $q,
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
if ($from !== '') $chips[] = [$from === 'people' ? 'From people' : 'From businesses', $url(['from'])];
=======
if ($from !== '' && $section === '' && $from !== 'none') $chips[] = [$from === 'people' ? 'From people' : 'From businesses', $url(['from'])];
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
$landing = $ready && !$before && $q === '' && $cat === '' && $kind === '' && $from === '' && !$free && !$max && $cats;
=======
$landing = $ready && !$before && $section === '' && $q === '' && $cat === '' && $kind === '' && $from === '' && !$free && !$max && $cats;
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
  <form class="mk-find" method="get" action="/market/" id="mk-find">
=======
  <nav class="mk-sec" aria-label="Marketplace sections">
    <?php foreach ($SECTIONS as $sk => $sl): ?><a class="mk-sec-a<?= $sk === $section ? ' on' : '' ?>" href="/market/?section=<?= $sk ?>"<?= $sk === $section ? ' aria-current="page"' : '' ?>><?= tv_e($sl) ?><?= $sk === 'trade' ? ' <small>(coming)</small>' : '' ?></a><?php endforeach; ?>
    <?php if ($section !== ''): ?><a class="mk-sec-a" href="/market/">All</a><?php endif; ?>
  </nav>
  <?php if ($section === 'regional'): ?><p class="mk-sub" data-tv-status="info" data-tv-label="What qualifies:">Event tickets, bookings, harvest and perishables, and made-to-order goods, each made in a local area. Native-made items are described by the seller, in their own words.</p><?php endif; ?>
  <?php if ($section === 'trade'): ?><p class="mk-empty" data-tv-status="info" data-tv-label="Coming:">Trade is coming. It isn't open yet.</p><?php endif; ?>
  <?php if ($section !== 'trade'): ?>
  <form class="mk-find" method="get" action="/market/" id="mk-find">
    <?php if ($section !== ''): ?><input type="hidden" name="section" value="<?= tv_e($section) ?>"><?php endif; ?>
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
        <label>From<select class="mk-in" name="from"><option value="">People and businesses</option><option value="people"<?= $from === 'people' ? ' selected' : '' ?>>People</option><option value="business"<?= $from === 'business' ? ' selected' : '' ?>>Businesses</option></select></label>
=======
        <?php if ($section === ''): ?><label>From<select class="mk-in" name="from"><option value="">People and businesses</option><option value="people"<?= $from === 'people' ? ' selected' : '' ?>>People</option><option value="business"<?= $from === 'business' ? ' selected' : '' ?>>Businesses</option></select></label><?php endif; ?>
>>>>>>> NEW
=== website/market/index.php ===
<<<<<<< OLD
  <p class="mk-empty"><?= $before ? 'That\'s everything.' : ($keep ? 'Nothing matches yet. Try fewer words, another town, or fewer filters.' : 'Nothing posted yet. Have something to sell, give away or offer? Be the first.') ?> <a class="underline font-semibold" href="/user/market/?new=1">Post something</a></p>
  <?php endif; ?>
  <?php endif; ?>
=======
  <p class="mk-empty"><?= $before ? 'That\'s everything.' : ($keep ? 'Nothing matches yet. Try fewer words, another town, or fewer filters.' : 'Nothing posted yet. Have something to sell, give away or offer? Be the first.') ?> <a class="underline font-semibold" href="/user/market/?new=1">Post something</a></p>
  <?php endif; ?>
  <?php endif; /* not trade */ ?>
  <?php endif; ?>
>>>>>>> NEW

=== app/lib/MarketBiz.php ===
<<<<<<< OLD
        if (!empty($f['free'])) return null;   // a business's items always have a price or Ask
=======
        if (($f['section'] ?? '') === 'regional') {   // Experiences & Regional Goods: not guided services, not physical goods until Q1 (decisions/0135 points 1, 5)
            $rk = ['ticket', 'booking', 'harvest', 'madetoorder'];
            foreach (ItemKinds::LEGACY as $old => $new) if (in_array($new, $rk, true)) $rk[] = $old;
            $w[] = 'i.kind IN (' . implode(',', array_fill(0, count($rk), '?')) . ')'; $a = array_merge($a, $rk);
            $w[] = 'i.geo_hub_id IS NOT NULL';
        }
        if (!empty($f['free'])) return null;   // a business's items always have a price or Ask
>>>>>>> NEW

=== app/ui/section-rails.php ===
<<<<<<< OLD
    if (str_starts_with($p, '/market')) return ['market', str_starts_with($p, '/market/cart') ? 'cart' : (($_GET['sort'] ?? '') === 'near' ? 'near' : 'browse')];
=======
    if (str_starts_with($p, '/market')) return ['market', str_starts_with($p, '/market/cart') ? 'cart' : (in_array((string) ($_GET['section'] ?? ''), ['shops', 'regional', 'aftermarket', 'trade'], true) ? 'sec-' . $_GET['section'] : (($_GET['sort'] ?? '') === 'near' ? 'near' : 'browse'))];
>>>>>>> NEW
=== app/ui/section-rails.php ===
<<<<<<< OLD
                ['key' => 'near', 'label' => 'Near me',
=======
                ['key' => 'sec-shops', 'label' => 'Shops', 'icon' => 'store', 'url' => '/market/?section=shops', 'what' => 'Businesses selling on Traversence'],
                ['key' => 'sec-regional', 'label' => 'Experiences & Regional Goods', 'icon' => 'calendar', 'url' => '/market/?section=regional', 'what' => 'Tickets, bookings, harvest and made to order, by place'],
                ['key' => 'sec-aftermarket', 'label' => 'Aftermarket', 'icon' => 'users', 'url' => '/market/?section=aftermarket', 'what' => 'Used and secondhand, from people'],
                ['key' => 'sec-trade', 'label' => 'Trade (coming)', 'icon' => 'link', 'url' => '/market/?section=trade', 'what' => 'Coming'],
                ['key' => 'near', 'label' => 'Near me',
>>>>>>> NEW

=== app/ui/market-ui.php ===
<<<<<<< OLD
  .mk-grid{display:grid;
=======
  .mk-sec{display:flex;flex-wrap:wrap;gap:.4rem;margin:1rem 0 .2rem;max-width:100%}
  .mk-sec-a{display:inline-block;border:1px solid var(--tv-line-strong,#CBB98D);background:var(--tv-card-a,#FFFBF2);color:var(--tv-ink,#3E2B1F);border-radius:999px;padding:.35rem .8rem;font-size:.86rem;font-weight:600;text-decoration:none;min-width:0}
  .mk-sec-a.on{background:var(--tv-umber,#3E2B1F);border-color:var(--tv-umber,#3E2B1F);color:var(--tv-on-umber,#FFFBF2)}
  .mk-sec-a small{font-weight:400}
  .mk-grid{display:grid;
>>>>>>> NEW

QUESTIONS:
- (none)
