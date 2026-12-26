# Hand-off: #2590, the support list fits the admin at 1280 (release support-list-wrap-2590)

**Handed over; waiting for gates; not live.** Zip `releases/handover/support-list-wrap-2590.zip`, built on Sync 2026-12-26 06:30 UTC (c29b958).
The diff is `handoffs/2590-release/2590.diff`: one CSS rule in `tv_support_status_list`'s style.

## What it does
The Date and Due cells now wrap their second line ("Active 6:00 AM UTC", "Late by 12 days"), and the date itself stays on one line. The table's least
width drops from 1060px to 1005px, so it fits beside the admin's side rail at 1280.

## Tests
`list_status.php` now makes two tickets late. `list_status.mjs` checks the table beside a 240px rail at 1280 (live fails, 1060px in 1010; fixed passes, 47/0).

## What the system learned
- **A test page wider than the real page hides a sideways scroll.** The test shell gave the list 1240px. Inside the admin, the list gets the window less
  the side rail. A 1280 check should hold the rail's width too.
- **Every line added under a value needs its own wrap rule.** 2b's "Late by" went into a cell kept on one line for its date. Keep no-wrap on
  the value, not on its cell.
