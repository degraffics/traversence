// #407 r4 sq-decide-407d: the design gate's renders at 1280 and 390 (decide_shots.php writes the HTML from the real code). Checks each shows its
// words whole with no sideways scroll, and writes <shots dir>/<name>-<width>.png:
//   decide-task: the Project Manager's decide task under Resolution tasks (its typed answers in its words)
//   decide-question: the Diagnostic's question line on the thread, naming its runner
//   decide-sweep-undo: the one-time sweep's line with its Undo, and the decide task it made
//   faq-0180: the FAQ entry, opened
//   node decide_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
const openAll = async p => { for (const s of await p.locator('details:not([open]) > summary').all()) { if (await s.isVisible()) await s.click().catch(() => {}); } const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {}); };
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  const shot = async (name, loc) => { await loc.evaluate(el => el.scrollIntoView({ block: 'center' })); await p.waitForTimeout(50); if (shots) await loc.screenshot({ path: `${shots}/${name}-${w}.png` }); };
  const noScroll = async f => ok(`${w} ${f}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  await p.goto('file://' + dir + '/decide-event.html'); await p.waitForTimeout(100); await openAll(p);
  const task = p.locator('tr, li, .st-task, [data-task]', { hasText: "Decide the Diagnostic's No-go on task #" }).first();
  ok(`${w} decide-task: the decide task is shown with its typed answers`, await task.count() === 1 && (await task.innerText()).includes('the Diagnostic runs again once'));
  if (await task.count()) await shot('decide-task', task);
  const q = p.locator('#st-thread tr', { hasText: 'Its answer is run by code' }).first();
  ok(`${w} decide-question: the question line names its runner`, await q.count() === 1);
  if (await q.count()) await shot('decide-question', q);
  await noScroll('decide-event');
  await p.goto('file://' + dir + '/decide-sweep.html'); await p.waitForTimeout(100); await openAll(p);
  const u = p.locator('#st-thread tr', { hasText: 'one-time sweep' }).first();
  ok(`${w} decide-sweep-undo: the sweep's line is on the thread with its Undo`, await u.count() === 1 && /Undo/.test(await u.innerText()), await u.count() ? await u.innerText() : '');
  if (await u.count()) await shot('decide-sweep-undo', u);
  await noScroll('decide-sweep');
  await p.goto('file://' + dir + '/faq-0180.html'); await p.waitForTimeout(100);
  const f = p.locator('details').first();
  ok(`${w} faq-0180: the entry reads whole`, (await f.innerText()).includes('Staff only: this is the team'));
  await noScroll('faq-0180'); await shot('faq-0180', f);
  await ctx.close();
}
await b.close();
console.log(fails ? `${n} checks, ${fails} failed` : `${n} checks, 0 failed`); process.exit(fails ? 1 : 0);
