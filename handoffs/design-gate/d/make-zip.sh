#!/usr/bin/env bash
# Part (d)'s zip from the newest live copies: bash make-zip.sh <live mirror root> <out zip>
set -euo pipefail
MR=$1; OUT=$2; H=$(cd "$(dirname "$0")" && pwd); B=$(mktemp -d)
mkdir -p $B/app/lib $B/app/admin $B/app/ui $B/website/admin
for f in app/lib/BeforeAfter.php app/admin/ba-screens.php website/admin/api.php; do cp $H/build/$f $B/$f; done
python3 $H/wire.py $MR/sync-app $B
python3 $H/faq-edit.py $MR/sync-app/ui/faq.md $B/app/ui/faq.md
cp $H/release.json $B/
for f in $(cd $B && find . -name '*.php'); do php -l $B/$f >/dev/null; done
rm -f "$OUT"; (cd $B && zip -qr "$OUT" release.json app website); echo "$OUT: $(cd $B && find . -type f | wc -l) files"
