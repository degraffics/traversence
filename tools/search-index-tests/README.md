# #747's tests: only the right pages indexable (decisions/0181 §4, gate 6 part 1)

`test_747.sh <root>` runs real pages and the sitemap on MariaDB (`mariadb < fixtures.sql`, then
`DB_HOST=127.0.0.1 DB_DATABASE=lv747 DB_USERNAME=t747 DB_PASSWORD=pw747 bash test_747.sh <root>`; `<root>` holds `app/` and
`website/`: the mirror's `sync-app` and `sync-storage` with the release over them). 74 checks: with the lock on, every page
says noindex and the sitemap lists nothing; with it off (in the test only: `TV_SEARCH_LOCK` defined false), public
listings, live written guides, shown places off a nation's land, published journeys, how-to and resource guides,
recreation places and our public pages go without noindex, while trial, claimed-unverified, pending, suppressed, hidden
and confidential listings, first-look, draft, taken-down and previewed guides, story-only, held, closed and nation-land
places, draft, mature and hidden journeys, draft guides and every page that doesn't opt in keep it; the sitemap lists
exactly the indexable ones. On the live copy alone, 27 of the 74 fail (page-shell printed noindex on every page).
`head.php`, `page-run.php` and `sitemap-run.php` are the runners.
