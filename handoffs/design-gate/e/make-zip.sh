#!/usr/bin/env bash
# the auto-approval's zip: bash make-zip.sh <live mirror root> <out zip>; refuses if live DesignGate moved past #399's copy
set -euo pipefail
MR=$1; OUT=$2; H=$(cd "$(dirname "$0")" && pwd); B=$(mktemp -d); mkdir -p $B/app/lib
cmp -s $MR/sync-app/lib/DesignGate.php $H/../../approval-matrix/build/app/lib/DesignGate.php || { echo "live DesignGate.php isn't #399's copy: rebuild on it"; exit 1; }
cp $H/build/app/lib/DesignGate.php $B/app/lib/; cp $H/release.json $B/; mkdir -p $B/app/ui; python3 $H/faq-edit.py $MR/sync-app/ui/faq.md $B/app/ui/faq.md
php -l $B/app/lib/DesignGate.php >/dev/null
rm -f "$OUT"; (cd $B && zip -qr "$OUT" release.json app); echo "$OUT: $(cd $B && find . -type f | wc -l) files"
