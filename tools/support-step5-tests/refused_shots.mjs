// #407 r5 sq-refused-407e: the design gate's renders at 1280 and 390 (refused_shots.php writes the HTML from the real code). Checks the refused
// decision's lines read in plain words (no code names), whole, with no sideways scroll, and writes <shots dir>/decide-refused-<width>.png.
//   node refused_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  await p.goto('file://' + dir + '/decide-refused.html'); await p.waitForTimeout(100);
  for (const s of await p.locator('details:not([open]) > summary').all()) { if (await s.isVisible()) await s.click().catch(() => {}); }
  const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {});
  const rows = p.locator('#st-thread tr.hrow', { hasText: "decision was refused, so nothing changed" });
  const c = await rows.count(); const t = []; for (let i = 0; i < c; i++) t.push(await rows.nth(i).locator('td').nth(1).innerText());
  ok(`${w} decide-refused: both refusals are on the thread, each saying why in plain words and what happens next`, c === 2 && t.some(x => x.includes('it gave 2 answers, and it gives one. It is asked once more with the exact form')) && t.some(x => x.includes('without naming the ticket it duplicates. It was asked once more already, so there is no further hand-off: the ticket is escalated.')), t);
  ok(`${w} decide-refused: no code names in the lines`, c === 2 && !t.some(x => /closed_duplicate|closed_set|cause_found|one typed action/.test(x)), t);
  ok(`${w} decide-refused: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  if (shots && c) { await rows.first().evaluate(el => el.scrollIntoView({ block: 'start' })); const a = await rows.first().boundingBox(), z = await rows.nth(c - 1).boundingBox(); const y0 = Math.min(a.y, z.y), y1 = Math.max(a.y + a.height, z.y + z.height); await p.screenshot({ path: `${shots}/decide-refused-${w}.png`, clip: { x: 0, y: Math.max(0, y0 - 40), width: w, height: Math.min(900, y1 - y0 + 80) } }); }
  await ctx.close();
}
await b.close(); console.log(`${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
