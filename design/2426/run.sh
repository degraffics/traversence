#!/bin/bash
# run.sh <traverse-3way-sync> <scratch dir>: a fresh copy of the live code, the mockup pages, the shots into this folder. Database: t_design2426 only.
set -e; H=$(cd "$(dirname "$0")" && pwd); C=$(mktemp -d "$2/d2426.XXXX"); cp -r "$1/sync-app" "$C/app"; cp -r "$1/sync-storage" "$C/website"
cp "$H/0120-support-queue-turn.md" "$C/app/ui/faq/180-work-queue/"
# live's folder has no topic.md, so faq.php shows none of its entries (README, "Open"); the copy gets one so the real page can draw the entry
[ -f "$C/app/ui/faq/180-work-queue/topic.md" ] || echo "## Work queue" > "$C/app/ui/faq/180-work-queue/topic.md"
export MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2426" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv DB_HOST=127.0.0.1 DB_DATABASE=t_design2426 DB_USERNAME=tv DB_PASSWORD=tv
php "$H/mockup.php" "$C/app" "$C/html"
php -S 127.0.0.1:8426 -t "$C/website" >"$C/web.log" 2>&1 & P=$!; trap 'kill $P; rm -r "$C"' EXIT; sleep 1
node "$H/shots.mjs" "$C/html" "$H" http://127.0.0.1:8426/faq.php
