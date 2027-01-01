// #407 r4 sq-decide-407d: the design gate's renders at 1280 and 390 (decide_shots.php writes the HTML from the real code). Checks each shows its
// words whole with no sideways scroll, and writes <shots dir>/<name>-<width>.png:
//   decide-task: the Project Manager's decide task under Resolution tasks (its choices in plain words, no code names, no record number: PM move 2078)
//   decide-question: the Diagnostic's question line on the thread: one short question first, naming its runner (no "?.", no record number)
//   decide-question-open: the same line with its ▾ open: the run's details, as the record keeps them
//   decide-sweep-undo: the catch-up's line with its Undo (no release name, no record number)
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
  const task = p.locator('tr.trow', { hasText: "Decide the Diagnostic's No-go: " }).first();
  const tw = await task.count() ? await task.locator('.tw').innerText() : '';
  ok(`${w} decide-task: the decide task is shown with its choices in plain words`, await task.count() === 1 && tw.includes('Close as a duplicate (with its link) · Close, already set (with its source) · Cause found · Escalate') && tw.includes('the Diagnostic runs again once'), tw);
  ok(`${w} decide-task: no code names and no record number in its words`, tw !== '' && !/closed_duplicate|closed_set|cause_found|\(escalate\)|#\d/.test(tw), tw);
  if (await task.count()) await shot('decide-task', task);
  const q = p.locator('#st-thread tr.hrow', { hasText: 'whose decision task answers it' }).first();
  const qt = await q.count() ? await q.locator('td').nth(1).innerText() : '';
  ok(`${w} decide-question: the line leads with one short question and names its runner`, await q.count() === 1 && qt.startsWith('The Diagnostic stopped: run it again, change it, or withdraw it?'), qt);
  ok(`${w} decide-question: no "?." and no record number; the run's details are not in the line`, qt !== '' && !qt.includes('?.') && !/#\d/.test(qt) && !qt.includes('Diagnostic run 2'), qt);
  if (await q.count()) await shot('decide-question', q);
  if (await q.count()) {
    await q.locator('[data-st=tg]').click(); await p.waitForTimeout(50); const det = q.locator('xpath=following-sibling::tr[1]');
    const dt = await det.isVisible() ? await det.innerText() : '';
    ok(`${w} decide-question-open: its ▾ opens the run's details (the raw line)`, dt.includes('the Diagnostic gave No-go') && dt.includes('Question to Project Manager'), dt.slice(0, 200));
    if (shots && dt) { await q.evaluate(el => el.scrollIntoView({ block: 'start' })); const a = await q.boundingBox(), c = await det.boundingBox(); await p.screenshot({ path: `${shots}/decide-question-open-${w}.png`, clip: { x: a.x, y: a.y, width: a.width, height: c.y + c.height - a.y } }); }
  }
  await noScroll('decide-event');
  await p.goto('file://' + dir + '/decide-sweep.html'); await p.waitForTimeout(100); await openAll(p);
  const u = p.locator('#st-thread tr.hrow', { hasText: 'catch-up for stopped checks' }).first();
  const ut = await u.count() ? await u.innerText() : '';
  ok(`${w} decide-sweep-undo: the catch-up's line is on the thread with its Undo`, await u.count() === 1 && /Undo/.test(ut), ut);
  ok(`${w} decide-sweep-undo: no release name and no record number`, ut !== '' && !ut.includes('sq-decide') && !/#\d/.test(ut), ut);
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
