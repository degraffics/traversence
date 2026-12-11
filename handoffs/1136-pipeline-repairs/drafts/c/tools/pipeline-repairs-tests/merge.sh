#!/bin/sh
# Builds the app folder the tests run on: the live mirror's sync-app/lib with this build's app/lib over it.
#   sh merge.sh <live sync-app> <build root (holds app/lib)> <out folder>   → prints <out>/app
set -e
LIVE="$1"; BUILD="$2"; OUT="$3"
rm -rf "$OUT/app"; mkdir -p "$OUT/app"
cp -r "$LIVE/lib" "$OUT/app/lib"
[ -d "$LIVE/admin" ] && cp -r "$LIVE/admin" "$OUT/app/admin" || true
cp -r "$BUILD/app/lib/." "$OUT/app/lib/"
[ -d "$BUILD/app/migrations" ] && cp -r "$BUILD/app/migrations" "$OUT/app/migrations" || true
echo "$OUT/app"
