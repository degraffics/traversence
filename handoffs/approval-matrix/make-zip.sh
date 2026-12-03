#!/usr/bin/env bash
# #194 part 1's zip from the newest live copies: bash make-zip.sh <live mirror root> <out zip>
set -euo pipefail
MR=$1; OUT=$2; H=$(cd "$(dirname "$0")" && pwd); B=$(mktemp -d)
mkdir -p $B/app/lib $B/app/admin $B/app/ui
cp $H/build/app/lib/ApprovalMatrix.php $B/app/lib/
python3 - "$MR/sync-app" "$H/build/app" "$B/app" <<'P'
import sys, difflib
live, build, out = sys.argv[1:4]
for rel in ('lib/Orders.php', 'admin/Access.php', 'lib/GaugeTasks.php', 'lib/DesignGate.php'):
    # the build copy is live + this release's edits; refuse if live moved since it was taken
    b = open(f'{build}/{rel}').read(); l = open(f'{live}/{rel}').read()
    removed = [x for x in difflib.unified_diff(l.splitlines(), b.splitlines(), n=0) if x.startswith('-') and not x.startswith('---')]
    assert len(removed) <= 12, (rel, 'live moved since the build copy: rebuild it', len(removed))
    open(f'{out}/{rel}', 'w').write(b)
P
python3 $H/faq-edit.py $MR/sync-app/ui/faq.md $B/app/ui/faq.md
cp $H/release.json $B/
for f in $(cd $B && find . -name '*.php'); do php -l $B/$f >/dev/null; done
rm -f "$OUT"; (cd $B && zip -qr "$OUT" release.json app); echo "$OUT: $(cd $B && find . -type f | wc -l) files"
