set -e
B=/tmp/claude-0/s/795876897154/scratchpad/build; Z=/tmp/claude-0/s/795876897154/scratchpad/zip; F=/tmp/claude-0/s/795876897154/scratchpad/full; L=/home/user/traverse-3way-sync; D=/home/user/traversence
rm -rf $F && mkdir -p $F/website && cp -r $L/sync-app $F/app && cp -r $L/sync-storage/api $L/sync-storage/admin $F/website/ && cp -r $B/app/. $F/app/ && cp $B/website/api/site-share.php $F/website/api/
cd $D/tools/support-step5-tests && php site_share_display.php $F/app /tmp/claude-0/s/795876897154/scratchpad/ssd | tail -1 && node site_share_display.mjs /tmp/claude-0/s/795876897154/scratchpad/ssd /tmp/claude-0/s/795876897154/scratchpad/shots | tail -1
rm -rf $Z && mkdir -p $Z/app/admin $Z/app/lib $Z/app/ui/faq/180-work-queue $Z/website/api
for f in app/admin/support-console.php app/admin/support-ticket-console.php app/lib/SiteShare.php app/ui/faq/180-work-queue/0140-support-ticket-site-share.md; do cp $B/$f $Z/$f; done
cp $B/website/api/site-share.php $Z/website/api/; cp $D/handoffs/2538-release/release.json $Z/
cd $Z && rm -f ../s.zip && zip -qrX ../s.zip release.json app website
cp ../s.zip $D/releases/handover/support-site-share-display-2538.zip; cp ../s.zip $D/handoffs/2538-release/support-site-share-display-2538.zip; cp /tmp/claude-0/s/795876897154/scratchpad/shots/*.png $D/handoffs/2538-design/
sha256sum $D/releases/handover/support-site-share-display-2538.zip
