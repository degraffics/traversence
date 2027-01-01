// #407 r6 sq-dup-407f: the design gate's renders at 1280 and 390 (dup_shots.php writes the HTML from the real code). Checks the merge by code's
// lines read in plain words (no code names), whole, with no sideways scroll, and writes <shots dir>/dup-<page>-<width>.png.
//   node dup_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const pages = [
  ['kept', 'Settled by code: ', t => t.some(x => x.includes('merged into this ticket, the Project Manager\'s decision given by code as a duplicate of') && x.includes('Undo brings it back to Diagnosing with its decision task, and code never merges these two again'))],
  ['back', 'Back on its own after the merge by code was undone', t => t.some(x => x.includes('The Project Manager\'s decision task decides it in its turn.'))],
  ['undone', 'merge by code is undone', t => t.some(x => x.includes('its Project Manager\'s decision task waits for its turn again, and code never merges these two again'))],
];
const b = await chromium.launch();
for (const w of [1280, 390]) {
  for (const [name, has, test] of pages) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
    await p.goto('file://' + dir + '/dup-' + name + '.html'); await p.waitForTimeout(100);
    for (const s of await p.locator('details:not([open]) > summary').all()) { if (await s.isVisible()) await s.click().catch(() => {}); }
    const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {});
    const rows = p.locator('#st-thread tr.hrow', { hasText: has });
    const c = await rows.count(); const t = []; for (let i = 0; i < c; i++) t.push(await rows.nth(i).locator('td').nth(1).innerText());
    ok(`${w} dup-${name}: its line is on the thread, whole, saying what happened and what comes next`, c >= 1 && test(t), t);
    ok(`${w} dup-${name}: no code names in the line`, c >= 1 && !t.some(x => /closed_duplicate|settle_merge|dupAnswer|intake_key|\bsystem:/.test(x)), t);
    ok(`${w} dup-${name}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
    if (shots && c) { await rows.first().evaluate(el => el.scrollIntoView({ block: 'start' })); const a = await rows.first().boundingBox(), z = await rows.nth(c - 1).boundingBox(); const y0 = Math.min(a.y, z.y), y1 = Math.max(a.y + a.height, z.y + z.height); await p.screenshot({ path: `${shots}/dup-${name}-${w}.png`, clip: { x: 0, y: Math.max(0, y0 - 40), width: w, height: Math.min(900, y1 - y0 + 80) } }); }
    await ctx.close();
  }
}
await b.close(); console.log(`${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
