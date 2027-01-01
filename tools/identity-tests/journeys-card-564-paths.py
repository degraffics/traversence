#!/usr/bin/env python3
"""#564 (sm-journeys-card-390, move 3433; 0058 §11, R17): each Journeys admin card's views, likes and comments on one line, each a 30px
round brand icon and its count, not an icon on its own line followed by '0 ·' (the site's svg{display:block} broke tv-ei there).
Move 3463 (CTO advisory from Go 3460): Journeys::remove asks the Journey workflow's Publish itself, with no caller flag; the page calls it bare.
  python3 journeys-card-564-paths.py <root with app/ and website/>   exit 0 when every check passes."""
import os, re, sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
read = lambda p: open(os.path.join(root, p), encoding='utf-8').read()
ok = bad = 0


def t(name, cond):
    global ok, bad
    ok, bad = (ok + 1, bad) if cond else (ok, bad + 1)
    print(('  ok  ' if cond else 'FAIL  ') + name)


jm, jl = read('website/admin/journeys.php'), read('app/lib/Journeys.php')
t('the counts are no longer inline tv-ei icons in the meta line', "tv_icon('eye', 'tv-ei')" not in jm and "tv_icon('heart', 'tv-ei')" not in jm)
t('… they are one row (.jm-c) of views, likes and comments, each an icon chip and its number',
  '<div class="jm-c">' in jm and "['views' => ['eye', 'Views'], 'likes' => ['heart', 'Likes'], 'comments' => ['comment', 'Comments']]" in jm
  and 'class="jm-i" aria-hidden="true"><?= tv_icon($ic) ?>' in jm and '<span class="sr-only"><?= $lbl ?></span>' in jm)
t('… on one line that never wraps, the icon a 30px circle (0058 §11)', re.search(r'\.jm-c\{display:flex;flex-wrap:nowrap', jm) is not None
  and 'width:30px;height:30px;flex:0 0 30px;border-radius:999px' in jm and '.jm-n{display:inline-flex;align-items:center;gap:.3rem;white-space:nowrap}' in jm)
t('… brand SVG, never emoji', '<div class="jm-c">' in jm and not re.search('[\U0001F300-\U0001FAFF\u2764\U0001F441]', jm.split('<div class="jm-c">')[1].split('</div>')[0]))
t('remove() takes no staffChecked flag and asks canMove(publish) for Traversence pieces itself',
  'public static function remove(PDO $pdo, int $uid, int $id): void' in jl and '$staffChecked' not in jl
  and "!self::canEdit($pdo, $j, $uid) && !($j['voice'] === 'traversence' && self::canMove($pdo, 'publish')[0])" in jl)
t('… and the admin page calls it bare', 'Journeys::remove($pdo, $uid, $id);' in jm and 'Journeys::remove($pdo, $uid, $id, true)' not in jm)
print('\n%d passed, %d failed' % (ok, bad))
sys.exit(1 if bad else 0)
