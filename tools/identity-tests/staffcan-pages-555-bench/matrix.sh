#!/bin/bash
# #555's page bench matrix: each account on each changed page, its HTTP code, heading, greyed count and the Save/Approve reason.
#   bash matrix.sh <port>
cd /tmp/claude-0/s/233817989523/scratchpad
for a in exec founder editor staffcon sales member; do for p in landmarks.php journeys.php "nations.php?id=1" "suggestion.php?id=0"; do
  c=$(curl -s -o bench/m.html -w '%{http_code}' -b "traversence_session=bench$a" -H 'Accept: text/html' "http://127.0.0.1:$1/admin/$p")
  h=$(grep -o '<h1[^>]*>[^<]*' bench/m.html | head -1 | sed 's/<h1[^>]*>//')
  x=$(grep -c 'disabled aria-disabled' bench/m.html)
  s=$(grep -o 'Saving needs an Editor\|needs data.nations[^<"]*\|Approving needs [^<";]*\|Sign in with your staff login\|Needs Staff[^<.]*' bench/m.html | head -1)
  echo "$a | $p | $c | $h | greyed:$x | $s"
done; done
