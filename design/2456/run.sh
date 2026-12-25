#!/bin/bash
# run.sh <traverse-3way-sync> <scratch dir>: a fresh copy of the live code, release 1's mockup machinery (design/2445 at the commit below, which draws release 1's page on it), this folder's pages and shots.
# Needs MariaDB on 127.0.0.1:3306 with an empty database t_design2445 (its name in the 2445 machinery) for tv/tv, and playwright.
set -e; H=$(cd "$(dirname "$0")" && pwd); BASE=${BASE_2445:-7fadf25a6}; DRAFT=${DRAFT_2456:-cbb2deb195}   # DRAFT: the commit on claude/2456-founder-wait-r2 whose handoffs/2456-draft.patch holds Mailer::card
C=$(mktemp -d "$2/d2456.XXXX"); trap 'kill $P 2>/dev/null || true; rm -r "$C"' EXIT
cp -r "$1/sync-app" "$C/app"; cp -r "$1/sync-storage" "$C/website"; mkdir "$C/r1"; git -C "$(git -C "$H" rev-parse --show-toplevel)" archive --format=tar $BASE:design/2445 | tar -x -C "$C/r1"
F="$C/app/ui/faq"; cp "$C"/r1/first/0*.md "$F/180-work-queue/"; cp "$H"/faq/0020-*.md "$H"/faq/0080-*.md "$F/180-work-queue/"; cp "$H"/faq/0930-*.md "$F/030-the-directory-get-local/"
[ -f "$F/180-work-queue/topic.md" ] || echo "## Work queue" > "$F/180-work-queue/topic.md"   # live's folder has none, so its FAQ page shows none of these entries (design/2445's README, F7)
git -C "$H" show $DRAFT:handoffs/2456-draft.patch > "$C/draft.patch"; (cd "$C" && git apply --include=app/lib/Mailer.php draft.patch); grep -q "function card(" "$C/app/lib/Mailer.php"
export MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2445" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv DB_HOST=127.0.0.1 DB_DATABASE=t_design2445 DB_USERNAME=tv DB_PASSWORD=tv
php "$H/mockup.php" "$C/app" "$C/html" "$C/r1"
php -S 127.0.0.1:8456 -t "$C/website" >"$C/web.log" 2>&1 & P=$!; sleep 1
node "$H/shots.mjs" "$C/html" "$H" http://127.0.0.1:8456/faq.php
