# #2261: Direct upload r4 (release direct-upload-r4-2261.zip)

Decided within Tier IV (move 20665 on #2261). Built on Sync 2026-12-24 12:59 UTC (c3395a8). Map: `handoffs/2261-r4-map.json`. Screens: `design/2261-r4/`.

## What it does
- Before you send (`#du-pre`) lists 5 prerequisites, each ok or missing with its next step: the ticket is open, past planning, Done-when set,
  a reason, the files (`DirectUpload::PREREQS`, `prereqs`). "No file is reserved by this ticket yet" when it has neither package nor claims.
- Files (`#du-claims`): each file of the ticket (its package's and its reservations, `ticketFiles`) with who holds it. While another ticket holds
  one, Put it live and Upload manually stay disabled with the holder as their title; the server refuses the same (`apply` passes `ticketFiles`).
- An upload opens its linked ticket citing the reason (`TicketIntake::fromSession`, already live; gate.php now asserts it).

## Tests (MariaDB 10.11, live mirror + this build)
page.php 31/31, page.mjs 46/46 (1280, 390), gate.php 105/105 (LIVE_MIRROR), no_live_upload.py 2/2.

## What the system learned
- A page's readiness count that leaves out one of the server's own refusals ("4 of 4" while the server still refused on a held file) says
  "ready" falsely; the page and the server now read the one list (`prereqs` over `ticketFiles`).
- send.py blocks a zip built on a mirror one sync behind even when the files are unchanged: pull the mirror right before sending.
