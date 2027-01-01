// sm-start-closed-ticket (#418) and the CTO's advisory on #407 (move 2170): the design gate's renders at 1280 and 390 (next_shots.php writes the
// HTML from the real code). Checks each line shows its words whole, with its buttons, and no sideways scroll; writes <shots dir>/<name>-<width>.png:
//   undo-decide: the Undo of the catch-up's decide task: "Nothing runs the Diagnostic's question now. Next: Run … or Escalate …", Run and Escalate
//   undo-escalate: the same Undo when nothing is stopped: Escalate only
//   stood-down: the thread's line for a task whose ticket was closed just before its send
//   node next_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
const openAll = async p => { await p.evaluate(() => { const d = document.getElementById('st-thread'); if (d) d.open = true; }); for (const s of await p.locator('details:not([open]) > summary').all()) { if (await s.isVisible()) await s.click().catch(() => {}); } const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {}); };
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  const shot = async (name, loc) => { await loc.evaluate(el => el.scrollIntoView({ block: 'center' })); await p.waitForTimeout(50); if (shots) await loc.screenshot({ path: `${shots}/${name}-${w}.png` }); };
  const noScroll = async f => ok(`${w} ${f}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  await p.goto('file://' + dir + '/undo-decide.html'); await p.waitForTimeout(100); await openAll(p);
  let l = p.locator('#st-thread tr.hrow', { hasText: "Nothing runs the Diagnostic's question now" }).first(); let t = await l.count() ? await l.innerText() : '';
  ok(`${w} undo-decide: the Undo's line says so and names the next step`, t.includes('Next: Run the Diagnostic again, or Escalate the ticket.'), t);
  ok(`${w} undo-decide: Run and Escalate are buttons on the line, Run live`, await l.locator('button[data-st=trun]:not([disabled])').count() === 1 && await l.locator('button[data-st=esc]').count() === 1);
  if (await l.count()) await shot('undo-decide', l);
  await noScroll('undo-decide');
  await p.goto('file://' + dir + '/undo-escalate.html'); await p.waitForTimeout(100); await openAll(p);
  l = p.locator('#st-thread tr.hrow', { hasText: 'Next: Escalate the ticket' }).first(); t = await l.count() ? await l.innerText() : '';
  ok(`${w} undo-escalate: with nothing stopped, the line points to Escalate only`, await l.count() === 1 && await l.locator('button[data-st=esc]').count() === 1 && await l.locator('button[data-st=trun]').count() === 0, t);
  if (await l.count()) await shot('undo-escalate', l);
  await noScroll('undo-escalate');
  await p.goto('file://' + dir + '/stood-down.html'); await p.waitForTimeout(100); await openAll(p);
  l = p.locator('#st-thread tr.hrow', { hasText: 'Stood down: ' }).first(); t = await l.count() ? await l.innerText() : '';
  ok(`${w} stood-down: the thread says the task was not sent, and why`, t.includes('was not sent') && t.includes('its ticket was closed just before') && t.includes('Nothing was sent.'), t);
  if (await l.count()) await shot('stood-down', l);
  await noScroll('stood-down');
  await ctx.close();
}
await b.close();
console.log(fails ? `${n} checks, ${fails} failed` : `${n} checks, 0 failed`); process.exit(fails ? 1 : 0);
