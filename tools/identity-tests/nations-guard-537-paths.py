#!/usr/bin/env python3
"""#537 (sm-nations-guard-3; the Guard's advisories (a), (b), (c), move 3009; the CTO's 3026, 3062; R33, decisions/0066), after #510:
the release's code paths, read from its files.
(1) CrawlerIngest::upsertEntity writes the point and its nation hold in one transaction (pointAndHold): its own only when the caller
    has none, the hold table made before it (no DDL inside), rolled back and rethrown on any failure; both writes of the point use it;
(2) the Undo's confirmer is a staff account data.nations allows (Nations::confirmers, Access::canAs with UNDO_RULE), chosen from a
    list on the page with who can be picked in plain words (R25), and undoHold records the account, refusing a typed name from a page;
(3) the rollback from a page takes an incident ticket only (Nations::rollbackTicket: support_tickets.category Issue or Alert), checked
    in undoSource before anything is put back, with a plain reason and the way forward (R23, R26); the page says so.
(4) #548 (sm-nations-page-access; R14, decisions/0109): the page opens on its manifest section (Local → Nations) through Access
    (Nations::pageAllowed: Modules::canSection with a staff login, the tool's own rule with none), no longer Journeys::staffCan('content');
    the Undo keeps data.nations, Save its own permission; a refusal says why and the way forward (R26).
  python3 nations-guard-537-paths.py <root with app/ and website/>   exit 0 when every check passes."""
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


ci_all = read('app/lib/CrawlerIngest.php')
ci = fn(ci_all, 'public static function upsertEntity', 'private static function pointAndHold')
pah = fn(ci_all, 'private static function pointAndHold', 'public static function upsertMetadataKey')
t('(1) pointAndHold: its own transaction only when the caller has none', '$own = !$pdo->inTransaction();' in pah and 'if ($own) $pdo->beginTransaction();' in pah and 'if ($own) $pdo->commit();' in pah)
t('(1) … the hold table made before it opens (no DDL inside a transaction)', 0 <= pah.find('Nations::holdReady($pdo)') < pah.find('beginTransaction'))
t('(1) … the write, then its hold, inside the same try', 0 <= pah.find('try {') < pah.find('$id = $write();') < pah.find("Nations::guardEntity($pdo, $id, 'crawler:upsertEntity')") < pah.find('catch (Throwable $x)'))
t('(1) … any failure rolls back its own transaction and is thrown (never swallowed)', 'if ($own && $pdo->inTransaction()) $pdo->rollBack();' in pah and 'throw $x;' in pah)
t('(1) upsertEntity: the insert and the unclaimed re-crawl update both write through pointAndHold',
  ci.count('self::pointAndHold(') == 2 and '$insert->execute($insertRow)' in ci and '$update->execute($updateRow)' in ci
  and ci.count('->execute($insertRow)') == 1 and ci.count('->execute($updateRow)') == 1)
t('(1) … and no separate guard after the metadata any more (the old two-step write)', "Nations::guardNow($pdo, $entityId, 'crawler:upsertEntity')" not in ci)

na = read('app/lib/Nations.php')
co = fn(na, 'public static function confirmers', 'public static function confirmer(')
t('(2) confirmers: active staff accounts, never test logins, by data.nations (canAs with UNDO_RULE); no Assistant',
  "status = 'active'" in co and 'StaffLogin::NOT_TEST' in co and 'Workspaces::isTestLogin($s)' in co and 'Access::canAs(self::UNDO_ACCESS, $lv, $dep, self::UNDO_RULE)' in co and "$lv === 'assistant'" in co)
t('(2) undoAllowed and confirmers read the same rule (UNDO_RULE)', 'Access::can(self::UNDO_ACCESS, self::UNDO_RULE)' in fn(na, 'public static function undoAllowed', 'public static function confirmers'))
uh = fn(na, 'public static function undoHold', 'public static function undoSource')
t('(2) undoHold: the confirmer resolved to its account (its label recorded); from a page a typed name is refused',
  '$acct = self::confirmer($pdo, $confirmedBy);' in uh and "$confirmedBy = $acct['label'];" in uh and 'elseif (self::web()' in uh and 'Choose who confirmed it from the list' in uh
  and uh.find('self::confirmer($pdo') < uh.find('self::restore('))
ad = read('website/admin/nations.php')
t('(2) the page: the confirmer is a choice of Nations::confirmers, sent as staff:<id>', '$who = Nations::confirmers($pdo);' in ad and '<select name="confirmed_by" required>' in ad
  and 'value="staff:<?= (int) $c[\'id\'] ?>"' in ad and 'name="confirmed_by" maxlength' not in ad)
t('(2) … who can be picked, in plain words (R25); none to pick greys Undo with why and the way forward',
  'Only an Editor in Content, or someone above an Editor, with an active staff login can be picked.' in ad and '(!$who ? $noWho' in ad and '/admin/people.php?sec=logins' in ad)

us = fn(na, 'public static function undoSource', 'public static function heldList')
rt = fn(na, 'public static function rollbackTicket', 'private static function goMove')
t('(3) ROLLBACK_CATEGORIES: Issue and Alert (SupportQueue::CATEGORIES\' incidents)', "public const ROLLBACK_CATEGORIES = ['Issue', 'Alert'];" in na)
t('(3) rollbackTicket reads the ticket\'s category and refuses anything else, with why and the way forward',
  'SELECT category FROM support_tickets WHERE id = ?' in rt and 'in_array((string) $cat, self::ROLLBACK_CATEGORIES, true)' in rt and "isn\\'t in the support queue" in rt and 'not an incident' in rt and 'use its Undo instead' in rt)
t('(3) undoSource: from a page, checked before anything is put back', 0 <= us.find('if (self::web()) { [$inc, $why] = self::rollbackTicket($pdo, $tk);') < us.find('self::restore('))
t('(3) the page says the rollback is for incident tickets only', '<b>For an incident only:</b>' in ad and 'category Issue or Alert' in ad and 'Incident ticket <input' in ad)
t('(3) … the refusal reaches the person as the notice under the title (the flash), the same as every Undo refusal', "$_SESSION['nt_flash'] = [false, $e->getMessage()];" in ad)
t('no browser dialogs on the page', not re.search(r'\b(alert|confirm|prompt)\(', ad))
pa = fn(na, 'public static function pageAllowed', 'public static function undoAllowed')
t('(4) Nations::PAGE_SECTION is the manifest\'s Local → Nations, and the manifest has it for this page',
  "public const PAGE_SECTION = ['local', 'nations'];" in na and "'nations' => $W('Nations', 'compass', [['table', 'local/nations']], ['/admin/nations.php'])" in read('app/admin/manifests.php'))
t('(4) pageAllowed: canSection with a staff login, the tool\'s own rule (canTool → Access::can) with none',
  'if (Access::staff() !== null) return Modules::canSection($mod, $sec);' in pa and "return Modules::canTool($mod . '/' . $sec);" in pa)
t('(4) the page gates viewing on pageAllowed, not Journeys::staffCan(\'content\')', '[$viewOk, $viewNo] = $uid ? Nations::pageAllowed() : [false, \'\'];' in ad
  and "staffCan($pdo, $uid, 'content')" not in ad and 'if (!$viewOk || !$ready) {' in ad)
t('(4) … the refusal says why and the way forward: a staff login, or Staff logins (R26)', 'tv_e(rtrim($viewNo, \'.\'))' in ad and '/admin/login.php?next=/admin/nations.php' in ad and '/admin/people.php?sec=logins' in ad)
t('(4) the Undo keeps data.nations (undoAllowed), Save its own permission (#555: data.nations through Access, not Journeys::staffCan)', "[$undoOk, $undoNo] = Nations::undoAllowed('editor');" in ad
  and "Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE)" in ad and "$can = ['publish' => $saveOk];" in ad and "if (!$can['publish'])" in ad and 'Journeys::staffCan($pdo' not in ad)
faq = read('app/ui/faq/020-exploring-places/0500-how-do-tribal-lands-appear.md')
t('FAQ 0500: the anchor heading kept; it says the confirming staff account is recorded', faq.startswith('### How do tribal lands appear?') and 'the staff account that confirmed it is recorded' in faq and 'opens for staff who work in Get Local (Operations or Content) and for Executives' in faq)

print(f'\n{ok} passed, {fail} failed')
sys.exit(1 if fail else 0)
