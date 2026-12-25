#!/bin/bash
# run.sh <traverse-3way-sync> <scratch dir>: a fresh copy of the live code, the mockup pages, the shots into this folder. Database: design2427 only.
set -e; H=$(cd "$(dirname "$0")" && pwd); C=$(mktemp -d "$2/d2427.XXXX"); cp -r "$1/sync-app" "$C/app"; cp -r "$1/sync-storage" "$C/website"
# live's folder has no topic.md, so faq.php shows none of its entries (#2426's README, "Open"); the copy gets one so the real page can draw the entry
[ -f "$C/app/ui/faq/180-work-queue/topic.md" ] || echo "## Work queue" > "$C/app/ui/faq/180-work-queue/topic.md"
mariadb -h127.0.0.1 -utv -ptv -e 'CREATE DATABASE IF NOT EXISTS design2427 CHARACTER SET utf8mb4'
export MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=design2427;charset=utf8mb4" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv DB_HOST=127.0.0.1 DB_DATABASE=design2427 DB_USERNAME=tv DB_PASSWORD=tv
trap 'kill $P 2>/dev/null; rm -r "$C"' EXIT
php "$H/mockup.php" "$C/app" "$C/html"
php -S 127.0.0.1:8427 -t "$C/website" >"$C/web.log" 2>&1 & P=$!; sleep 1
node "$H/shots.mjs" "$C/html" "$H" http://127.0.0.1:8427/faq.php
