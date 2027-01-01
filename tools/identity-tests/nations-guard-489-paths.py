#!/usr/bin/env python3
"""#489 (sm-ingest-nations-guard; Guard move 2612): every ingest write of a listing's point goes through Nations::pin.
Reads the release's files (or a mirror's) and checks each write path calls Nations::guardEntity inside its own transaction:
api/ingest.php's upsert closure, IntakeStager::approveNew after upsertEntity, IntakeStager::merge after its core point write;
and SearchIndex::indexListings shows a listing's point only through nationsPoint (Nations::pin).
r2 (Guard move 2699): the guard sits inside the Geocoder's point writer (the Census batch, locateOne, setPoint for a site's
map, so crawler/Refresh.php's setPoint('site') is guarded too) and ListingLocation's ZIP-middle write; api/locate.php
returns only the point the listing shows; the walk runs Nations::guardEntity on stored points; only 'verified' is the
owner's; a held point is never overwritten (no REPLACE); and the 11 pages that read a listing's point read it from
entities (the guarded column), never from the hold table.
  python3 nations-guard-489-paths.py <root with app/ and website/> [<mirror root with sync-app/ and sync-storage/>]
  exit 0 when every path is guarded. With a mirror, the pages' reads are checked in the mirror's live copies."""
import os, re, sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
read = lambda p: open(os.path.join(root, p), encoding='utf-8').read()


class Sec(str):
    def index(self, sub, *a):
        try: return str.index(self, sub, *a)
        except ValueError: return 0   # the function isn't there (the live code): its checks fail, the rest still run
ok = fail = 0


def t(name, cond):
    global ok, fail
    print(('  ok  ' if cond else 'FAIL  ') + name)
    ok, fail = ok + bool(cond), fail + (not cond)


ing = Sec(read('website/api/ingest.php'))
m = re.search(r'Database::transaction\(\s*function \(PDO \$pdo\) use \(\$record\): array \{(.*?)\n            \}', ing, re.S)
t('api/ingest.php: the upsert and Nations::guardEntity run in one transaction, the guard after the write',
  bool(m) and m.group(1).find('upsertEntity') < m.group(1).find('Nations::guardEntity') and 'upsertEntity' in m.group(1))
t('api/ingest.php: no other upsert outside the guarded closure', ing.count('CrawlerIngest::upsertEntity(') == 1)
st = Sec(read('app/lib/crawler/IntakeStager.php'))
a = st[st.index('private static function approveNew'):st.index('public static function adminSave')]
t('IntakeStager::approveNew: guarded right after upsertEntity, inside its transaction',
  re.search(r'upsertEntity\(.*?\]\);\s*\$entityId = \(int\) \$result\[\'entity_id\'\];\s*self::nationsGuard\(', a, re.S) is not None and a.find('nationsGuard') < a.find('return [\'entity_id\'', a.find('nationsGuard')))
mg = st[st.index('public static function merge'):st.index('private static function nationsGuard')]
t('IntakeStager::merge: a point it writes is guarded in the same transaction', re.search(r"UPDATE entities SET \$set.*?->execute\(\$core \+ \['id' => \$entityId\]\);\s*if \(isset\(\$core\['latitude'\]\)\) self::nationsGuard\(", mg, re.S) is not None)
t('IntakeStager::nationsGuard calls Nations::guardEntity', 'Nations::guardEntity($pdo, $entityId, $source)' in st)
si = Sec(read('app/lib/SearchIndex.php'))
il = si[si.index('public static function indexListings'):si.index('private static function nationsPoint')]
t("SearchIndex::indexListings: a listing's lat and lon come only from nationsPoint", "'lat' => $plat, 'lon' => $plon" in il and "$e['latitude'] !== null ? (float) $e['latitude']" not in il)
t('SearchIndex::nationsPoint pins through Nations::pin, never snapping onto its own row', 'Nations::pin($pdo, $lat, $lon, $id)' in si)
t('SearchIndex::refresh runs the one-time walk', 'self::nationsWalk($pdo);' in si)
nw = Sec(si[si.index('private static function nationsWalk'):])
nw = nw[:nw.index('\n    }\n') + 6]
t('SearchIndex::nationsWalk holds stored points (Nations::walk, which runs guardNow per listing) and reindexes what it changed',
  'Nations::walk($pdo' in nw and 'self::indexListings($pdo, $r[\'ids\'])' in nw)
li = Sec(read('app/lib/ListingIdentity.php'))
pp = li[li.index('public static function publicPlace'):li.index('private static function shapesLoaded')]
t('ListingIdentity::publicPlace: a held nations point holds the pair', 'Nations::heldAny($pdo, $ids)' in pp)
t("ListingIdentity::publicPlace: any party at its ZIP's middle holds the pair", 'foreach ($pts as $p) if (self::zipCentre(' in pp and '$own = array_filter' not in pp)
na = Sec(read('app/lib/Nations.php'))
t("Nations::machinePoint: only a 'verified' listing is the owner's", "return $status !== 'verified' && !in_array($geocodeSource, self::PERSON_SOURCES, true);" in na)
t('Nations: a held point is never overwritten (no REPLACE; one row per raw point, lat and lon never updated)',
  'REPLACE' not in na and 'UNIQUE KEY entity_point (entity_id, lat, lon)' in na and re.search(r'ON DUPLICATE KEY UPDATE[^;]*\blat\s*=', na) is None)
wk = Sec(na[na.index('public static function walk'):])
t('Nations::walk runs guardNow (the hold first, one transaction) on each stored point in a nation\'s box', 'self::guardNow($pdo, $id, self::WALK)' in wk)
t('Nations::walk: a failure is kept (failed_ids) and tried again first; it stops at WALK_MAX_FAILED rather than pass listings by',
  "$out['failed_ids'][] = $id" in wk and 'foreach ($retry as $id)' in wk and 'self::WALK_MAX_FAILED) break;' in wk)
t("Nations::walk: one ticket a run ('nations-walk', after the loop), never one per listing",
  wk.count('SupportIntake::receive(') == 1 and "'id' => 'nations-walk'," in wk and wk.find('SupportIntake::receive(') > wk[:wk.find('return $out;')].rfind('foreach ('))
t("SearchIndex::nationsWalk: done only when nothing failed and none is left to try again",
  "$r['failed'] === 0 && !$r['failed_ids'] ? 'done'" in nw and "'nations_walk1_failed_ids'" in nw)
t('a confirmed undo stands: guardEntity never holds it again, search shows it as stored',
  'if (self::undone($pdo, $id, $lat, $lon)) return null;' in na and 'undone_at = NULL' not in na and 'Nations::undone($pdo, $id, $lat, $lon)) return [$lat, $lon];' in si)
ge = na[na.index('public static function guardEntity'):na.index('public static function guardNow')]
t('Nations::guardEntity writes the hold row before the listing\'s point', ge.find('INSERT INTO') < ge.find('UPDATE entities'))
t('Nations: an Undo that restores the held point (undoHold, undoSource)', 'public static function undoHold' in na and 'public static function undoSource' in na)
# r2c (Guard move 2769; the session manager's addition): who may undo, with what, and the rollback never exempts
uh = na[na.index('public static function undoHold'):na.index('public static function undoSource')]
us = na[na.index('public static function undoSource'):na.index('public static function walk')]
ua = na[na.index('public static function undoAllowed'):na.index('private static function ticketNo')]
un = na[na.index('public static function undone'):na.index('public static function guardNow')]
t('Nations::undoAllowed: only the Guard or an Editor (UNDO_ROLES), and from a page Access::can(data.nations) with its reason',
  "'privacy-guard' =>" in na and "'editor' =>" in na and "UNDO_ACCESS = 'data.nations'" in na and 'Access::can(self::UNDO_ACCESS' in ua and 'if (self::web())' in ua)
t('Nations::undoHold refuses without the role, a ticket, a reason in UNDO_WHY, the Editor and a public https source',
  'self::undoAllowed($role)' in uh and 'self::ticketNo($ticket)' in uh and 'isset(self::UNDO_WHY[$why])' in uh and "$confirmedBy === ''" in uh and "'#^https://" in uh and uh.find('self::restore(') > uh.find("'#^https://"))
t('Nations::undoSource (the rollback) refuses without a ticket and a role, checks undoAllowed, and from the CLI needs the Guard\'s Go',
  "$tk === ''" in us and "$role === ''" in us and 'self::undoAllowed($role)' in us and "!self::web() && $go === ''" in us and us.find('self::restore(') > us.find("!self::web() && $go === ''"))
t("the rollback marks undone_by 'rollback' with the ticket and no Editor or reason (never an exemption)",
  "'by' => self::ROLLBACK, 'ticket' => $tk" in us and "'why' => null, 'confirmed_by' => null" in us)
t('Nations::undone counts only a confirmed undo (ticket, Editor, reason), never a rollback row',
  'confirmed_by IS NOT NULL' in un and 'undo_ticket IS NOT NULL' in un and "undo_why IN ('off-land', 'nation-opens')" in un and 'self::ROLLBACK' in un)
t('the next machine write holds a rolled-back row again (ON DUPLICATE clears undone_at only where no Editor confirmed it)',
  'undone_at = IF(confirmed_by IS NULL, NULL, undone_at)' in ge)
mig = read('app/migrations/2027-01-01_nation_held_points.sql')
t('the migration: one CREATE TABLE IF NOT EXISTS, the unique raw point, the undo\'s columns (r2c), no rows written', mig.count('CREATE TABLE IF NOT EXISTS') == 1 and all(c in mig and c in na for c in ('undo_ticket', 'undo_role', 'undo_why', 'confirmed_by', 'undo_source')) and 'UNIQUE KEY entity_point (entity_id, lat, lon)' in mig and not re.search(r'\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP)\b', re.sub(r'--[^\n]*', '', mig)))

gc = Sec(read('app/lib/Geocoder.php'))
wr = Sec(gc[gc.index('private static function write'):])
wr = wr[:wr.index('\n    }\n') + 6]
t('Geocoder: its only point write is write(), which guards a machine point in the same transaction',
  gc.count('UPDATE entities SET latitude') == 1 and 'UPDATE entities SET latitude' in wr and wr.find('UPDATE entities SET latitude') < wr.find('Nations::guardEntity(') and 'beginTransaction' in wr and 'rollBack' in wr)
t('Geocoder::write: only staff, owner and visitor points skip the guard', "in_array($source, Nations::PERSON_SOURCES, true) ? null : Nations::guardEntity(" in wr)
ap = gc[gc.index('private static function apply'):gc.index('public static function runOrHandOff')]
t('Geocoder::apply (the Census batch, run and the worker\'s backup) writes through write()', "self::write($pdo, $id, (float) $hit['lat'], (float) $hit['lon'], 'census')" in ap)
lo = gc[gc.index('public static function locateOne'):gc.index('private static function mark')]
t('Geocoder::locateOne writes through write() and returns only the point shown (null when none)',
  "self::write($pdo, $id, $lat, $lon, 'census')" in lo and "return ['lat' => $shown[0], 'lon' => $shown[1]" in lo and "return ['lat' => $lat" not in lo)
sp = gc[gc.index('public static function setPoint'):gc.index('private static function write')]
t("Geocoder::setPoint writes through write() (so crawler/Refresh.php's setPoint('site') is guarded)", '$shown = self::write($pdo, $id, $lat, $lon, $source);' in sp)
t('Geocoder: the identity records the point shown, not the raw one', 'self::record($pdo, $id, (float) $shown[0], (float) $shown[1], $source)' in wr and gc.count('self::record(') == 1)
lp = read('website/api/locate.php')
t('api/locate.php returns only lat and lon from locateOne (the point shown), never a raw point',
  "['ok' => true, 'lat' => $pt['lat'], 'lon' => $pt['lon']" in lp and '+ $pt' not in lp)
ll = read('app/lib/ListingLocation.php')
t("ListingLocation::setAddress: the ZIP's middle it writes is guarded", re.search(r"UPDATE entities SET latitude = \?, longitude = \? WHERE id = \?'\)->execute\(\[\$c\['latitude'\], \$c\['longitude'\], \$id\]\);\s*require_once __DIR__ \. '/Nations\.php';\s*Nations::guardNow\(", ll) is not None)

# the pages that read a listing's point read it from entities, the column the guard and the walk keep: never a raw point
mirror = sys.argv[2] if len(sys.argv) > 2 else ''
def live(p):
    q = os.path.join(root, p)
    if os.path.isfile(q): return open(q, encoding='utf-8').read()
    if mirror:
        m = os.path.join(mirror, p.replace('app/', 'sync-app/', 1).replace('website/', 'sync-storage/', 1))
        if os.path.isfile(m): return open(m, encoding='utf-8').read()
    return None
pages = {
    'website/listing/view.php': r'SELECT e\.id, e\.name, e\.status, e\.is_suppressed, e\.category_id, e\.micro_cluster_id, e\.latitude, e\.longitude',
    'app/lib/VCard.php': r'SELECT e\.id, e\.name, e\.category_id, e\.primary_zip, e\.latitude, e\.longitude, e\.status, e\.is_suppressed FROM entities e',
    'app/lib/UniversalSearch.php': r'SELECT e\.id, e\.name, e\.status, e\.category_id, e\.latitude, e\.longitude, c\.name AS category, c\.slug AS category_slug FROM entities e',
    'website/api/search_listings.php': r'e\.latitude',
    'website/discovery/index.php': r'e\.latitude AS lat, e\.longitude AS lon',
    'website/api/place.php': r'SELECT e\.id, e\.name, e\.category_id, e\.latitude, e\.longitude, e\.primary_zip',
    'app/lib/ListingLocation.php': r'SELECT e\.id, e\.name, e\.category_id, e\.latitude, e\.longitude, e\.primary_zip FROM entities e',
    'app/lib/Trips.php': r'SELECT e\.id, e\.name, e\.category_id, e\.latitude, e\.longitude',
    'app/lib/JourneyPlan.php': r'e\.latitude|FROM entities',
    'app/lib/Nexus.php': r'e\.latitude AS lat, e\.longitude AS lon',
    'app/lib/Experiences.php': r'latitude',
}
for p, rx in pages.items():
    src = live(p)
    if src is None:
        t('%s: read (give the mirror as the second argument)' % p, False); continue
    t('%s: reads a listing\'s point from entities (guarded by the walk and every writer), never the hold table' % p,
      re.search(rx, src) is not None and 'nation_held_points' not in src and 'HOLD_TABLE' not in src)

if mirror:
    # every literal write of a listing's point across the site (the release's files over the mirror's): only the two guarded ones
    hits = []
    for top, rel in (('sync-app', 'app'), ('sync-storage', 'website')):
        for d, _, fs in os.walk(os.path.join(mirror, top)):
            for f in fs:
                if not f.endswith('.php'): continue
                rp = rel + os.path.relpath(os.path.join(d, f), os.path.join(mirror, top))[1:] if False else rel + '/' + os.path.relpath(os.path.join(d, f), os.path.join(mirror, top))
                src = live(rp) or ''
                hits += [rp] * len(re.findall(r'UPDATE entities SET latitude = \?', src))
    want = ['app/lib/Geocoder.php', 'app/lib/ListingLocation.php', 'app/lib/Nations.php', 'app/lib/Nations.php']   # write(), the ZIP middle, guardEntity's pin and undoHold
    t('every write of a listing\'s point to a value (UPDATE entities SET latitude = ?) is a guarded one: Geocoder::write, ListingLocation\'s ZIP middle, Nations\' own', sorted(hits) == want)
    if sorted(hits) != want: print('      writers:', sorted(hits))

print('\n%d passed, %d failed' % (ok, fail))
sys.exit(1 if fail else 0)
