#!/usr/bin/env bash
# #747's tests (decisions/0181 §4, gate 6 part 1): with the lock on, every page says noindex and the sitemap lists nothing;
# with the lock off (here only: TV_SEARCH_LOCK defined false, as the lift would), only the pages that should be indexed go
# without noindex, the held ones (trial and unverified listings, first-look and draft guides, story-only places and places
# on a nation's land, draft and mature journeys, drafts) keep it, and the sitemap lists exactly the indexable ones.
# Real pages on MariaDB: mariadb < fixtures.sql, then
#   DB_HOST=127.0.0.1 DB_DATABASE=lv747 DB_USERNAME=t747 DB_PASSWORD=pw747 bash test_747.sh <root>
# where <root> holds app/ and website/ (the mirror's sync-app and sync-storage with the release laid over them).
R=${1:?root}; cd "$(dirname "$0")"; pass=0; fail=0
ok() { if [ "$2" = "$3" ]; then pass=$((pass+1)); else fail=$((fail+1)); echo "FAIL $1: got '$2', want '$3'"; fi; }
robots() { php page-run.php "$R" "$1" "$2" "$3" 2>/dev/null | tail -1 | cut -d' ' -f1; }
head() { php head.php "$R" "$1" "$2" 2>/dev/null; }
locs() { php sitemap-run.php "$R" "$1" "$2" 2>/dev/null | grep -o '<loc>[^<]*</loc>' | sed 's#<loc>https://traversence.com##; s#</loc>##' | tr '\n' ' '; }

# 1. page-shell itself
ok 'locked, index=true: noindex' "$(head 1 '{"index":true}' | grep -c 'name="robots" content="noindex"')" 1
ok 'locked, default: noindex' "$(head 1 '{}' | grep -c 'name="robots" content="noindex"')" 1
ok 'open, default: noindex' "$(head 0 '{}' | grep -c 'name="robots" content="noindex"')" 1
ok 'open, index=true: no robots tag' "$(head 0 '{"index":true}' | grep -c 'name="robots"')" 0
ok 'no placeholder description' "$(head 0 '{}' | grep -c 'placeholder')" 0
ok 'canonical from a path' "$(head 0 '{"index":true,"canonical":"/guide/how.php?id=4"}' | grep -c 'rel="canonical" href="https://traversence.com/guide/how.php?id=4"')" 1
ok 'og:url with it' "$(head 0 '{"canonical":"/x"}' | grep -c 'property="og:url" content="https://traversence.com/x"')" 1
ok 'no canonical, no og' "$(head 0 '{}' | grep -c 'og:')" 0

# 2. real pages, lock ON: every one says noindex, indexable or not
for c in 'listing/view.php {"id":101}' 'listing/view.php {"id":102}' 'place/landmark.php {"id":201}' 'hub/index.php {"hub":"four-corners"}' \
         'journeys/view.php {"id":301}' 'guide/how.php {"id":401}' 'guide/resources.php {"id":501}' 'place/recreation.php {"id":"f1001"}' \
         'our-approach.php {}' 'privacy.php {}' 'terms.php {}' 'community/index.php {}' 'market/index.php {}' 'directory/index.php {}' \
         'place/landmark.php {"id":203}' 'listing/view.php {"id":105}'; do
  set -- $c; ok "locked: $1 $2" "$(robots 1 "$1" "$2")" noindex
done

# 3. real pages, lock OFF: the indexable ones
for c in 'listing/view.php {"id":101}' 'listing/view.php {"id":102}' 'place/landmark.php {"id":201}' 'place/landmark.php {"id":202}' \
         'hub/index.php {"hub":"four-corners"}' 'journeys/view.php {"id":301}' 'guide/how.php {"id":401}' 'guide/resources.php {"id":501}' \
         'place/recreation.php {"id":"f1001"}' 'our-approach.php {}' 'privacy.php {}' 'terms.php {}' 'community/index.php {}' \
         'market/index.php {}' 'directory/index.php {}' 'discovery/index.php {}'; do
  set -- $c; ok "open, indexable: $1 $2" "$(robots 0 "$1" "$2")" index
done
# ... and the held ones
for c in 'listing/view.php {"id":103}' 'listing/view.php {"id":104}' 'listing/view.php {"id":105}' 'listing/view.php {"id":106}' \
         'listing/view.php {"id":107}' 'listing/view.php {"id":108}' 'listing/view.php {"id":999}' \
         'place/landmark.php {"id":203}' 'place/landmark.php {"id":204}' 'place/landmark.php {"id":205}' 'place/landmark.php {"id":206}' \
         'hub/index.php {"hub":"first-look"}' 'hub/index.php {"hub":"draft-hub"}' 'hub/index.php {"hub":"held-hub"}' 'hub/index.php {"hub":"empty-hub"}' \
         'hub/index.php {"hub":"four-corners","preview":"1"}' 'journeys/view.php {"id":302}' 'journeys/view.php {"id":303}' 'journeys/view.php {"id":304}' \
         'guide/how.php {"id":402}' 'guide/resources.php {"id":502}' 'place/recreation.php {"id":"f1002"}' \
         'directory/index.php {"q":"pizza"}' 'discovery/index.php {"view":"map"}' 'listing/requests.php {}'; do
  set -- $c; ok "open, held: $1 $2" "$(robots 0 "$1" "$2")" noindex
done

# 4. the sitemap: empty while locked; exactly the indexable pages once open
ok 'locked sitemap: nothing' "$(locs 1 '')" ''
ok 'locked sitemap part: nothing' "$(locs 1 listings)" ''
ok 'open: index names every part' "$(locs 0 '')" '/sitemap.php?part=pages /sitemap.php?part=hubs /sitemap.php?part=journeys /sitemap.php?part=guides /sitemap.php?part=listings&amp;n=1 /sitemap.php?part=landmarks&amp;n=1 '
ok 'open: listings' "$(locs 0 listings)" '/listing/view.php?id=101 /listing/view.php?id=102 '
ok 'open: landmarks' "$(locs 0 landmarks)" '/place/landmark.php?id=201 /place/landmark.php?id=202 '
ok 'open: guides (places)' "$(locs 0 hubs)" '/hub/?hub=four-corners '
ok 'open: journeys' "$(locs 0 journeys)" '/journeys/view.php?id=301 '
ok 'open: how-to and resource guides' "$(locs 0 guides)" '/guide/how.php?id=401 /guide/resources.php?id=501 '
ok 'open: pages (no Plans: it asks you to sign in)' "$(locs 0 pages | grep -c plans)" 0

echo "$pass passed, $fail failed"; [ "$fail" = 0 ]
