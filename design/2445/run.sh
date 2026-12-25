#!/bin/bash
# run.sh <traverse-3way-sync> <scratch dir> [first]: a fresh copy of the live code, the mockup pages, the shots into this folder; "first" draws the first release only. Database: t_design2445 only.
set -e; H=$(cd "$(dirname "$0")" && pwd); C=$(mktemp -d "$2/d2445.XXXX"); trap 'kill $P 2>/dev/null; rm -r "$C"' EXIT
cp -r "$1/sync-app" "$C/app"; cp -r "$1/sync-storage" "$C/website"; cp "$H"/0*.md "$C/app/ui/faq/180-work-queue/"; cp "$H"/3050-*.md "$C/app/ui/faq/030-the-directory-get-local/"
# live's folder has no topic.md, so faq.php shows none of its entries (README, "Open"); the copy gets one so the real page can draw the entry
[ -f "$C/app/ui/faq/180-work-queue/topic.md" ] || echo "## Work queue" > "$C/app/ui/faq/180-work-queue/topic.md"
export MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2445" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv DB_HOST=127.0.0.1 DB_DATABASE=t_design2445 DB_USERNAME=tv DB_PASSWORD=tv
if [ "$3" = first ]; then   # its three FAQ entries, the others as live has them
  for f in "$H"/0*.md "$H"/3050-*.md; do d=$(cd "$1/sync-app/ui/faq" && ls */"$(basename "$f")"); cp "$1/sync-app/ui/faq/$d" "$C/app/ui/faq/$d"; done; cp "$H"/first/0*.md "$C/app/ui/faq/180-work-queue/"
fi
php "$H/mockup.php" "$C/app" "$C/html"
php -S 127.0.0.1:8445 -t "$C/website" >"$C/web.log" 2>&1 & P=$!; sleep 1
node "$H/shots.mjs" "$C/html" "$H" http://127.0.0.1:8445/faq.php $3
