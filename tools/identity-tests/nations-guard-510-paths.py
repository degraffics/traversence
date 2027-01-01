#!/usr/bin/env python3
"""#510 (sm-nations-guard-2; R33, decisions/0066), after #489: the release's code paths, read from its files.
(1) AddBusiness::create guards its ZIP-middle fallback inside the insert's transaction, the hold table made before it;
(2) Nations::at decodes rings once per shape (a cache keyed by the rings' hash, bounded); guardNow makes the hold table first;
(3) CrawlerIngest::upsertEntity guards the point it writes itself, at both writes of the point (since #537 in pointAndHold's one transaction);
(4) undoHold from the command line needs the Guard's recorded Go (goMove), as undoSource does;
(5) the map card: api/locate.php passes 'nation' only with the shown point, and map-view.js's card says the pin was moved to
    the nation's public place, not the street address, when it's there;
(6) /admin/nations.php?held=1: Undo and the rollback through Nations::undoHold/undoSource, allowed by Nations::undoAllowed
    (Access::can('data.nations') from a page), greyed with the reason, a ticket, a reason, the Editor and a public source,
    confirmed through data-confirm (no browser dialogs), CSRF-checked; and the FAQ says it.
  python3 nations-guard-510-paths.py <root with app/ and website/>   exit 0 when every check passes."""
import os, re, sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
read = lambda p: open(os.path.join(root, p), encoding='utf-8').read()
ok = fail = 0


def t(name, cond):
    global ok, fail
    print(('  ok  ' if cond else 'FAIL  ') + name)
    ok, fail = ok + bool(cond), fail + (not cond)


def fn(src, name, nxt):
    i = src.find(name)
    return src[i:src.find(nxt, i + 1)] if i >= 0 else ''


ab = fn(read('app/lib/AddBusiness.php'), 'public static function create', 'private static function setCategories')
i = ab.find('Database::transaction')
tx = ab[i:ab.find('}); }', i)] if i >= 0 else ''
t('(1) AddBusiness::create: the ZIP\'s middle marked as a machine\'s point', "$zipMiddle = true;" in ab and 'fallbackCoordinates' in ab)
t('(1) … guarded inside the insert\'s transaction, after the insert', "Nations::guardEntity($pdo, $id, 'add-business:zip-middle', 'zip')" in tx and tx.find('INSERT INTO entities') < tx.find('Nations::guardEntity'))
t('(1) … the hold table made before the transaction (a CREATE inside would commit it)', 0 <= ab.find('Nations::holdReady($pdo)') < ab.find('Database::transaction'))

na = read('app/lib/Nations.php')
at = fn(na, 'public static function at(', 'public static function ringsCached')
t('(2) Nations::at: rings decoded into a cache keyed by their MD5, bounded', 'MD5(rings)' in at and 'self::$ringCache[' in at and 'RING_CACHE_MAX' in at and at.count('json_decode') == 1)
t('(2) … and decoded only for a shape not in the cache', "array_key_exists((string) $s['h'], self::$ringCache)" in at)
hr = fn(na, 'public static function holdReady', 'public static function guardEntity')
t('(0) holdReady: a SELECT reads the table; CREATE only outside a transaction, else it throws (no DDL in a transaction)',
  0 <= hr.find("SELECT 1 FROM ' . self::HOLD_TABLE") < hr.find('if ($pdo->inTransaction()) throw new RuntimeException') < hr.find('CREATE TABLE'))
gn = fn(na, 'public static function guardNow', 'private static function web')
t('(2b) guardNow makes the hold table before its own transaction', 0 <= gn.find('self::holdReady($pdo)') < gn.find('beginTransaction'))

ci = fn(read('app/lib/CrawlerIngest.php'), 'public static function upsertEntity', 'public static function upsertMetadataKey')
# #537 (sm-nations-guard-3): the guard moved into pointAndHold, one transaction with each write of the point (537-paths checks it)
pah = fn(read('app/lib/CrawlerIngest.php'), 'private static function pointAndHold', 'public static function upsertMetadataKey')
t('(3) upsertEntity: guards the point it wrote (Nations::guardEntity in pointAndHold) before it returns', "Nations::guardEntity($pdo, $id, 'crawler:upsertEntity')" in pah and 0 <= ci.find('self::pointAndHold(') < ci.rfind("return ['entity_id'"))
t('(3) … for both writes: the insert and the update of an unclaimed listing', ci.count('self::pointAndHold(') == 2 and ci.count('$wrotePoint =') == 3 and '$wrotePoint = !$keepPoint' in ci)

uh = fn(na, 'public static function undoHold', 'public static function undoSource')
us = fn(na, 'public static function undoSource', 'public static function heldList')
t('(4) undoHold: from the command line it needs the Guard\'s recorded Go', "if (!self::web() && $go === '')" in uh and 'self::goMove($guardGo)' in uh and "string $guardGo = ''" in uh)
t('(4) … the Go kept on the row with who ran it', "trim($by) . ($go !== '' ?" in uh)
t('(4) undoSource: the same Go rule (goMove)', 'self::goMove($guardGo)' in us and "if (!self::web() && $go === '')" in us)

geo = read('app/lib/Geocoder.php')
lo = fn(geo, 'public static function locateOne', 'private static function mark')
t('(5) Geocoder::locateOne: \'nation\' only with the point shown (held and moved onto a public place)', "isset($shown[2]) && $shown[0] !== null" in lo and "'nation' => $shown[2]" in lo)
t('(5) Geocoder::write: the nation from guardEntity\'s answer', "(string) $g['nation']" in fn(geo, 'private static function write', 'private static function record'))
loc = read('website/api/locate.php')
t('(5) api/locate.php: nation passed only inside the ok answer with the shown point', "isset($pt['nation']) ? ['nation'" in loc and 0 <= loc.find("'ok' => true") < loc.find("isset($pt['nation'])") < loc.rfind("['ok' => false]", 0, loc.find('catch')))
mv = fn(read('website/js/map-view.js'), 'function fixPin', 'function close')
t('(5) map-view.js: moved to the nation\'s public place, not the street address, when the answer names the nation',
  re.search(r"d\.nation \? 'On ' \+ d\.nation \+ ' land, .*moved to the nation\\'s public place near it, not the street address\.' : 'Pin moved to the street address\.'", mv) is not None)

ad = read('website/admin/nations.php')
t('(6) the admin page: allowed by Nations::undoAllowed (Access::can(data.nations) from a page)', "[$undoOk, $undoNo] = Nations::undoAllowed('editor');" in ad)
t('(6) … Undo calls undoHold with the ticket, reason, Editor and source; the rollback undoSource(WALK) with its ticket',
  "Nations::undoHold($pdo, (int) ($_POST['hold'] ?? 0), $undoBy, 'editor', (string) ($_POST['ticket'] ?? ''), (string) ($_POST['why'] ?? '')," in ad
  and "(string) ($_POST['confirmed_by'] ?? ''), (string) ($_POST['source'] ?? ''));" in ad
  and "Nations::undoSource($pdo, Nations::WALK, $undoBy, (string) ($_POST['ticket'] ?? ''), 'editor')" in ad)
j = ad.find("in_array((string) ($_POST['what']")
post = ad[j:ad.find("header('Location: /admin/nations.php?held=1'")] if j >= 0 else ''
t('(6) … CSRF checked and refused with the reason when not allowed, before either call', 0 <= post.find('hash_equals') < post.find('if (!$undoOk) throw new InvalidArgumentException($undoWords)') < post.find('Nations::undoHold'))
t('(6) … the form asks for every field (ticket, reason from UNDO_WHY, Editor, https source)', all(f'name="{n}"' in ad for n in ('ticket', 'why', 'confirmed_by', 'source')) and 'Nations::UNDO_WHY as $k' in ad and 'type="url"' in ad)
t('(6) … greyed with the reason (disabled + title + the words), never hidden', '$dis($no)' in ad and '$dis($undoWords)' in ad and '<small class="nt-no"><?= tv_e($no) ?></small>' in ad and 'Undo is greyed. <?= tv_e($undoWords) ?>' in ad)
t('(6) … a point changed since greys Undo with why (stillShown)', 'Nations::stillShown($r)' in ad and 'would overwrite a newer point' in ad)
t('(6) … confirmed through data-confirm (TvAsk), never alert/confirm/prompt', ad.count('data-confirm=') >= 2 and not re.search(r'\b(alert|confirm|prompt)\(', ad))
t('(6) … the list names the listing, the nation and what it shows; undone rows say by whom and on which ticket', 'Nations::heldList($pdo, 100' in ad and "'Rolled back' : 'Undone'" in ad and 'data-tv-time=' in ad)
t('(6) … staff see plain words: what held each point (the stored value in a title) and what the permission lets someone do and who has it',
  "'geocoder:census' => 'the Census address lookup'" in ad and "'crawler:upsertEntity' => 'the guide crawler'" in ad and "'add-business:zip-middle' => 'Add a business, from the ZIP\\'s centre'" in ad
  and '<span title="\' . tv_e($src)' in ad and "$heldBy((string) $r['source'])" in ad and 'Only an Editor in Content, or someone above an Editor, can do it.' in ad and 'data.nations permission' not in ad)
t('(6) … reached from the Nations list', 'href="/admin/nations.php?held=1"' in ad)
t('(6) #548: the held list opens to whoever opens the page (Nations::pageAllowed, the Local → Nations section through Access); Undo still its own data.nations',
  '[$viewOk, $viewNo] = $uid ? Nations::pageAllowed() : [false, \'\'];' in ad and "Journeys::staffCan($pdo, $uid, 'content')" not in ad
  and ad.find('if (!$viewOk || !$ready) {') < ad.find('$held = !empty($_GET[\'held\']);') < ad.find("Nations::undoAllowed('editor')"))
faq = read('app/ui/faq/020-exploring-places/0500-how-do-tribal-lands-appear.md')
t('FAQ 0500: the anchor heading kept; it says the ZIP middle follows the rule and how an Editor puts a pin back', faq.startswith('### How do tribal lands appear?') and "ZIP area's middle" in faq and 'an Editor can put the pin back' in faq)

print(f'\n{ok} passed, {fail} failed')
sys.exit(1 if fail else 0)
