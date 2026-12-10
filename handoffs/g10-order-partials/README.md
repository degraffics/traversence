# G10: the order page's Files & versions and Shipping & manifests sections in their own files (ticket #1014)

Help plan G10 (`releases/help-plan.json`): #48's collect call failed and #14's plan left the order page out, because these
two sections were inline template and CSS in `website/admin/client-order.php` (318 KB) with nothing to name. Release
`order-partials.zip`, built on Sync 2026-12-10 22:01 UTC, moves them out unchanged:

| What | Was (live copy, Sync 22:01) | Now |
|---|---|---|
| Files & versions (`#docs`) | `client-order.php` l.1097–1118 | `app/ui/order-files.php` |
| Shipping & manifests (`#ship`), its destinations, packs, + Add a destination, the Lots dialog and its data | l.1119–1180 | `app/ui/order-shipping.php` (its two `pack-form.php` includes now `__DIR__ . '/pack-form.php'`) |
| Their CSS | l.468–472, l.523–524 of the page's `<style>` | `tv_order_shipping_css()`, `tv_order_files_css()` in `app/ui/order-sections-css.php` |

Patterns followed (R3): `app/ui/pack-form.php` (a partial included in the page's scope, the variables it expects in its
header) and `app/ui/cost-tab.php`'s `tv_cost_css()` (a section's CSS from a function). The partials declare
`strict_types` as the page does, so nothing runs differently. `.co-print` stays in the page (it shares a line with
`.co-modef`); `.co-money`, `.co-warn`, `.co-okp` are also used by the page's other sections.

**For #48 and #14's next collect call:** name `app/ui/order-files.php`, `app/ui/order-shipping.php` and
`app/ui/order-sections-css.php` (`tv_order_files_css`, `tv_order_shipping_css`) instead of `client-order.php`.

## Proof that nothing renders differently

- `reassemble.py <live client-order.php> <build>`: the new page with each include put back as its partial's body and each
  CSS call as its string is the live file byte for byte (True, 317,983 characters).
- `render/old.php` vs `render/new.php` with `render/stubs.php` (PHP 8.3, strict types): both sections and their CSS
  rendered from the live lines and from the partials, byte-identical in 4 states (files and shipping shown or not,
  editable or not; 14,771 / 11,880 / 1,440 bytes).
- Live (R7's way, `live-read.yml`, order #12 as the test Executive): before, 1280 px 7,562 characters, 390 px 7,458, no
  sideways scroll; after (22:48, live since 22:19:57, synced 22:21, all 4 files byte-match): the same counts, the page text
  identical at both widths.
- No local render of the whole page: no MariaDB harness in this container (the order harness's database `tvh` isn't
  set up in cloud sessions).

`split.py` made the build from the live copy with its anchors asserted (one-off, kept here per R11).

## State

Release #523 `order-partials.zip` live 2026-12-10 22:19:57 UTC; ticket #1014 at Confirmation; answers on #48 and #14;
help plan G10 done. #628 is closed, so the queue refused the PM's record there (the note is on #1014).

## What the system learned

- A 300 KB page with inline sections blocks the collect step, which names functions or files: sections of the order page
  now live in `app/ui/`, and the next split of `client-order.php` follows the same two patterns.
- `live-read.yml`'s artifact can't be fetched from a cloud session (its blob host is refused); its `to_log` input is the
  way, and the job's log through `gh api …/jobs/<id>/logs` works.
- `send.py` refuses a `done_when` that isn't `{page, shows|absent|selector, size, who}`: a sentence isn't accepted.
- A workflow dispatch through `gh api` can return "unexpected end of JSON input" and not start: check the run list and send again.
