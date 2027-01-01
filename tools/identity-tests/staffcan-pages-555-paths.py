#!/usr/bin/env python3
"""#555 (sm-staffcan-pages, move 3284; R14, R26, decisions/0109): the four admin places that gated on Journeys::staffCan ask Access.
(1) landmarks.php opens on Local → Landmarks (Modules::pageAllowed), Approve is landmark.move.approve (Workflow::canMove), greyed with
    its reason; (2) suggestion.php's shown at once is landmark.move.approve; (3) journeys.php opens on Journeys & Exploration →
    Journeys, its Publish/Unpublish/Hide/Restore are journey.move.* and greyed with why, Write/Edit stay the composer's member roles
    (greyed with why), Delete passes the page's own check to Journeys::remove; (4) nations.php's Save is data.nations through Access,
    greyed with why. Each refusal says who opens the page and the way forward (a staff login, or Staff logins).
  python3 staffcan-pages-555-paths.py <root with app/ and website/>   exit 0 when every check passes."""
import os, sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
read = lambda p: open(os.path.join(root, p), encoding='utf-8').read()
ok = bad = 0


def t(name, cond):
    global ok, bad
    ok, bad = (ok + 1, bad) if cond else (ok, bad + 1)
    print(('  ok  ' if cond else 'FAIL  ') + name)


mods, wf, jl = read('app/admin/AdminModules.php'), read('app/admin/Workflow.php'), read('app/lib/Journeys.php')
t('Modules::pageAllowed: canSection with a staff login, the section\'s tool\'s rule with none', 'public static function pageAllowed(string $mod, string $sec): array' in mods
  and 'if (Access::staff() !== null) return self::canSection($mod, $sec);' in mods)
t('Workflow::canMove: the move\'s own permission (<wf>.move.<key>), read only', 'public static function canMove(PDO $pdo, string $key, string $moveKey): array' in wf
  and "return Access::can($key . $mid . $moveKey, self::who($m));" in wf and 'self::seed' not in wf.split('function canMove', 1)[1].split('private static function who', 1)[0])

lm = read('website/admin/landmarks.php')
t('(1) landmarks.php: no Journeys::staffCan; opens on Local → Landmarks; Approve is landmark.move.approve', 'Journeys::staffCan($pdo' not in lm
  and "Modules::pageAllowed('local', 'places')" in lm and "Workflow::canMove($pdo, 'landmark', 'approve')" in lm)
t('(1) … its refusal says who opens it and the way forward (R26)', 'tv_e(rtrim($viewNo, \'.\'))' in lm and '/admin/login.php?next=/admin/landmarks.php' in lm and '/admin/people.php?sec=logins' in lm)
t('(1) … Approve greyed with its reason where it can\'t be taken (R14)', 'disabled aria-disabled="true"' in lm and 'title="<?= tv_e($pubWhy) ?>">Approve</button>' in lm)
t('(1) … Landmarks::visibleSql()/visible() reads untouched (R33)', 'Landmarks::visible($r)' in lm)

sg = read('website/admin/suggestion.php')
t('(2) suggestion.php: shown at once is landmark.move.approve, no Journeys::staffCan', 'Journeys::staffCan($pdo' not in sg and "[$showNow] = Workflow::canMove($pdo, 'landmark', 'approve');" in sg
  and 'createPlace($pdo, $sid, $_POST, $uid, $showNow)' in sg and "<?= $showNow ? '' : ' once an Editor approves it' ?>" in sg)

jm = read('website/admin/journeys.php')
t('(3) journeys.php: opens on Journeys & Exploration → Journeys; its moves are journey.move.*', "Modules::pageAllowed('explore', 'journeys')" in jm
  and "['publish' => 'publish', 'unpublish' => 'unpublish', 'journeys' => 'hide', 'restore' => 'restore']" in jm and 'Journeys::canMove($pdo, $move)' in jm)
t('(3) … Journeys::staffCan only for writing (the composer\'s own gate)', jm.count('Journeys::staffCan($pdo') == 1 and "$can['content'] = Journeys::staffCan($pdo, $uid, 'content');" in jm)
t('(3) … the refusal says who opens it and the way forward (R26)', '/admin/login.php?next=/admin/journeys.php' in jm and '/admin/people.php?sec=logins' in jm and 'tv_e(rtrim($viewNo, \'.\'))' in jm)
t('(3) … every action it can\'t take shows greyed with why (R14)', all(x in jm for x in ["$off('✎ Write as Traversence'", "$off('Publish'", "$off('Unpublish'", "$off('Hide'", "$off('Restore'", "$off('Delete'"]))
t('(3) … Publish and Unpublish are checked on the server too', "if (!$can['publish']) throw" in jm and "if (!$can['unpublish']) throw" in jm and "if (!$can['restore']) throw" in jm)
t('(3) Journeys::setEditorial also takes the Journey workflow\'s move; remove() asks it itself for Traversence pieces only (#564, move 3463: no caller flag)',
  "!self::canMove($pdo, $publish ? 'publish' : 'unpublish')[0]" in jl and "($j['voice'] === 'traversence' && self::canMove($pdo, 'publish')[0])" in jl
  and '$staffChecked' not in jl and 'Journeys::remove($pdo, $uid, $id);' in jm)

nt = read('website/admin/nations.php')
t('(4) nations.php: Save is data.nations through Access, no Journeys::staffCan', 'Journeys::staffCan($pdo' not in nt and 'Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE)' in nt and "$can = ['publish' => $saveOk];" in nt)
t('(4) … greyed Save with its reason (R14)', 'title="<?= tv_e($saveWhy) ?>">Save</button>' in nt and "if (!$can['publish']) throw new InvalidArgumentException($saveWhy . '.');" in nt)
t('(4) … viewing stays #548\'s (Nations::pageAllowed) and the Undo data.nations', '[$viewOk, $viewNo] = $uid ? Nations::pageAllowed() : [false, \'\'];' in nt and "Nations::undoAllowed('editor')" in nt)

faq = read('app/ui/faq/030-the-directory-get-local/3090-i-m-on-the-traversence-team-who-opens-landmarks-journeys-and-nations.md')
t('FAQ: says who opens Landmarks, Journeys and Nations, and that a step you can\'t take shows greyed with why', faq.startswith('### ') and 'greyed' in faq and 'Landmarks' in faq and 'Journeys' in faq)
print(f'\n{ok} passed, {bad} failed')
sys.exit(1 if bad else 0)
