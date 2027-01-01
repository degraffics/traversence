#!/usr/bin/env python3
"""#489 (sm-ingest-nations-guard; Guard move 2612): every ingest write of a listing's point goes through Nations::pin.
Reads the release's files (or a mirror's) and checks each write path calls Nations::guardEntity inside its own transaction:
api/ingest.php's upsert closure, IntakeStager::approveNew after upsertEntity, IntakeStager::merge after its core point write;
and SearchIndex::indexListings shows a listing's point only through nationsPoint (Nations::pin).
  python3 nations-guard-489-paths.py <root with app/ and website/>     exit 0 when every path is guarded."""
import os, re, sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
read = lambda p: open(os.path.join(root, p), encoding='utf-8').read()
ok = fail = 0


def t(name, cond):
    global ok, fail
    print(('  ok  ' if cond else 'FAIL  ') + name)
    ok, fail = ok + bool(cond), fail + (not cond)


ing = read('website/api/ingest.php')
m = re.search(r'Database::transaction\(\s*function \(PDO \$pdo\) use \(\$record\): array \{(.*?)\n            \}', ing, re.S)
t('api/ingest.php: the upsert and Nations::guardEntity run in one transaction, the guard after the write',
  bool(m) and m.group(1).find('upsertEntity') < m.group(1).find('Nations::guardEntity') and 'upsertEntity' in m.group(1))
t('api/ingest.php: no other upsert outside the guarded closure', ing.count('CrawlerIngest::upsertEntity(') == 1)
st = read('app/lib/crawler/IntakeStager.php')
a = st[st.index('private static function approveNew'):st.index('public static function adminSave')]
t('IntakeStager::approveNew: guarded right after upsertEntity, inside its transaction',
  re.search(r'upsertEntity\(.*?\]\);\s*\$entityId = \(int\) \$result\[\'entity_id\'\];\s*self::nationsGuard\(', a, re.S) is not None and a.find('nationsGuard') < a.find('return [\'entity_id\'', a.find('nationsGuard')))
mg = st[st.index('public static function merge'):st.index('private static function nationsGuard')]
t('IntakeStager::merge: a point it writes is guarded in the same transaction', re.search(r"UPDATE entities SET \$set.*?->execute\(\$core \+ \['id' => \$entityId\]\);\s*if \(isset\(\$core\['latitude'\]\)\) self::nationsGuard\(", mg, re.S) is not None)
t('IntakeStager::nationsGuard calls Nations::guardEntity', 'Nations::guardEntity($pdo, $entityId, $source)' in st)
si = read('app/lib/SearchIndex.php')
il = si[si.index('public static function indexListings'):si.index('private static function nationsPoint')]
t("SearchIndex::indexListings: a listing's lat and lon come only from nationsPoint", "'lat' => $plat, 'lon' => $plon" in il and "$e['latitude'] !== null ? (float) $e['latitude']" not in il)
t('SearchIndex::nationsPoint pins through Nations::pin, never snapping onto its own row', 'Nations::pin($pdo, $lat, $lon, $id)' in si)
t('SearchIndex::refresh runs the one-time walk', 'self::nationsWalk($pdo);' in si)
li = read('app/lib/ListingIdentity.php')
pp = li[li.index('public static function publicPlace'):li.index('private static function shapesLoaded')]
t('ListingIdentity::publicPlace: a held nations point holds the pair', 'Nations::heldAny($pdo, $ids)' in pp)
t("ListingIdentity::publicPlace: any party at its ZIP's middle holds the pair", 'foreach ($pts as $p) if (self::zipCentre(' in pp and '$own = array_filter' not in pp)
print('\n%d passed, %d failed' % (ok, fail))
sys.exit(1 if fail else 0)
