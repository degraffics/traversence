PLAN:
- Default IDS in buy-runners.mjs becomes 'plan-buy,shop-buy,market-buy', so market-buy is exercised by default (plan-buy first, per the paths.mjs comment).
- Header comment updated to list all three ids.
- Keep the non-staging guard for shop-buy and add a market-buy guard line (0 taps expected), looping over both ids.
- Assumes: stagingRunners (tools/page-audit/paths-staging.mjs) returns an object keyed 'plan-buy', 'shop-buy' and 'market-buy', each a function (w, page) that refuses with w.stuck set and 0 taps when ACC.staging.site is not the site under test (the brief gives the runners at paths-staging.mjs 325/348/369). If 'market-buy' has no runner, the call throws and the file shows that honestly.
- Not verifiable here: whether market-buy reaches goal true on the harness; that needs running the file with QB_ENV=mock.

FILES:
tools/path-checker-tests/buy-runners.mjs @ 98fd89fa0ae164b8

CHANGES:
=== tools/path-checker-tests/buy-runners.mjs ===
<<<<<<< OLD
// Run: IDS=plan-buy,shop-buy node tools/path-checker-tests/buy-runners.mjs   (TW_INJECT: a script standing in for
// Tailwind's CDN, optional). Expect each goal true; then the guard: on a site that isn't staging, 0 taps.
=======
// Run: IDS=plan-buy,shop-buy,market-buy node tools/path-checker-tests/buy-runners.mjs   (the default runs all three;
// TW_INJECT: a script standing in for Tailwind's CDN, optional). Expect each goal true; then the guard: on a site
// that isn't staging, 0 taps for shop-buy and market-buy.
>>>>>>> NEW
=== tools/path-checker-tests/buy-runners.mjs ===
<<<<<<< OLD
for (const id of (process.env.IDS || 'shop-buy,plan-buy').split(',')) {
=======
for (const id of (process.env.IDS || 'plan-buy,shop-buy,market-buy').split(',')) {
>>>>>>> NEW
=== tools/path-checker-tests/buy-runners.mjs ===
<<<<<<< OLD
  const w = new W(page); await SR['shop-buy'](w, page); console.log('guard on a non-staging site:', w.stuck, '| taps', w.taps); await ctx.close(); }
=======
  for (const gid of ['shop-buy', 'market-buy']) { const w = new W(page); await SR[gid](w, page); console.log('guard on a non-staging site (' + gid + '):', w.stuck, '| taps', w.taps); }
  await ctx.close(); }
>>>>>>> NEW
