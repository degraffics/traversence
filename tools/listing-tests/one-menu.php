<?php
// #337 r1 (listing-consistency): one ⋯ a listing, Claim only in the hero's corner, Edit (admin) inside ⋯, no verb twice.
// Run: php one-menu.php <root>[/app]   (a root holding app/ and website/: the live mirror with the release laid over). No database:
// the bar's counts read through a throwaway SQLite connection and come back as zeros.
declare(strict_types=1);
$root = rtrim($argv[1] ?? '', '/'); if (basename($root) === 'app') $root = dirname($root);   // donewhen passes <root>/app
require "$root/app/lib/Database.php"; require_once "$root/app/lib/Auth.php"; require_once "$root/app/ui/app-shell.php";
require "$root/app/ui/engage-ui.php";
$ok = 0; $bad = 0;
function t(string $n, bool $c): void { global $ok, $bad; echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $c ? $ok++ : $bad++; }
function labels(string $h): array { preg_match_all('#<(?:a|button|span)[^>]*role="menuitem"[^>]*>(.*?)</(?:a|button|span)>#s', $h, $m);
    return array_map(fn ($x) => trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<small>.*?</small>#s', '', $x)))), $m[1]); }
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$lead = '<a role="menuitem" href="tel:1">Call</a><a role="menuitem" href="/api/vcard.php?listing=5">Save to phone contacts</a>';
$o = ['title' => 'Cafe', 'likes' => false, 'fold' => true, 'qr' => true, 'menu_out' => true, 'lead' => $lead, 'last' => '<a role="menuitem" href="/admin/listing-edit.php?id=5">Edit listing (admin)</a>',
      'tools' => ['trip' => ['lat' => 1.0, 'lon' => 2.0], 'claim' => '/claim.php?listing=5', 'link' => '', 'more' => 'Call, directions, map and more']];
$bar = tv_engage_bar($pdo, 'listing', '5', $o);
$menu = tv_engage_menu();
t('menu_out: the bar holds no ⋯', !str_contains($bar, 'class="eg-b eg-more"'));
t('menu_out: the page gets the ⋯ once', str_contains($menu, 'class="eg-b eg-more"') && tv_engage_menu() === '');
t('the placed ⋯ carries the title for Share', str_contains($menu, 'class="eg-mw" data-eg-title="Cafe"'));
$L = labels($menu);
t('Claim is never in ⋯ (0058 §34; move 1217), even when a page passes one', !preg_grep('/^Claim/', $L) && !str_contains($menu, '/claim.php'));
t('no Link to when the page shows its Link beside ⋯', !preg_grep('/^Link to/', $L));
t('lead first after Add to a trip, then Share and QR', array_slice($L, 0, 5) === ['Add to a trip', 'Call', 'Save to phone contacts', 'Share', 'QR code']);
t('Edit listing (admin) is the last item', end($L) === 'Edit listing (admin)');
t('no verb twice in ⋯', count($L) === count(array_unique($L)));
t('⋯ says what is in it', str_contains($menu, 'title="Call, directions, map and more"'));
t('everything that opens closes: ×', str_contains($menu, 'class="eg-mx" aria-label="Close"'));
// other pages: unchanged, except Claim's greyed line is gone
$h2 = tv_engage_bar($pdo, 'lm', '9', ['title' => 'Lake', 'fold' => true, 'tools' => ['map' => '', 'trip' => []]]);
t('a landmark keeps its ⋯ in its own bar', str_contains($h2, 'class="eg-b eg-more"') && tv_engage_menu() === '');
t('a landmark: Link to still first, no greyed Claim', ($l2 = labels($h2))[0] === 'Link to Lake' && !preg_grep('/^Claim/', $l2));
$h3 = tv_engage_bar($pdo, 'exp', '3', ['title' => 'Paddle']);
t('a page without tools: Share and QR on the bar', str_contains($h3, 'data-eg-share') && str_contains($h3, 'data-qr'));
// the listing page itself (read, not run: it needs the live database)
$v = (string) file_get_contents("$root/website/listing/view.php");
t('view.php: the card\'s own toolkit is gone', !str_contains($v, 'lv-tk') && !str_contains($v, 'data-tk-close'));
t('view.php: no Edit (admin) drawn over the card', !str_contains($v, 'lv-admin') && substr_count($v, 'Edit listing (admin)') === 1 && str_contains($v, '$lvLast = $isAdminViewer ?'));
t('view.php: one ⋯, placed beside the Link', substr_count($v, 'tv_engage_menu()') === 1 && str_contains($v, "'menu_out' => true") && str_contains($v, 'data-link-extra '));
t('view.php: Claim only in the corner', !str_contains($v, "'claim' =>") && substr_count($v, 'href="/claim.php?listing=\' . $eid') === 1 && !preg_match('#Are you the owner\? <a#', $v));
t('view.php: See on map still has its button for ⋯ to press', str_contains($v, 'data-eg-click="#lv-map"') && str_contains($v, 'id="lv-map" hidden'));
echo "$ok ok, $bad failed\n";
exit($bad ? 1 : 0);
