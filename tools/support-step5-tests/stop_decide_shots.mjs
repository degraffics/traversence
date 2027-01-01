// #566 sm-stopped-question-runner (the CTO's No-go 3500 reworked): the design gate's renders at 1280 and 390, on decide_shots.mjs's bench
// (stop_decide_shots.php writes the HTML from the real code). Checks each line shows its words whole with no sideways scroll, and writes
// <shots dir>/<name>-<width>.png:
//   sd-task: the Project Manager's decide task under Resolution tasks (its ticket's moves only, in plain words, no code names)
//   sd-question: the stopped task's question line on the thread, naming its runner
//   sd-task-done, sd-answered-none: answered with no action: the task Done, and the line that runs the stopped task once more
//   sd-answered-escalate: answered Escalate: the stopped task withdrawn by it
//   sd-refused: an answer that is none of its choices: refused, naming only its ticket's moves
//   sd-sweep-undo, sd-undone: the catch-up's line with its Undo, and the Undo's line (Run or Escalate next)
//   sd-standdown: the stand-down line (its stopped task answered another way)
//   faq-0181: the FAQ entry, opened
//   node stop_decide_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
const openAll = async p => { for (const s of await p.locator('details:not([open]) > summary').all()) { if (await s.isVisible()) await s.click().catch(() => {}); } await p.evaluate(() => document.querySelectorAll('#st-thread, #st details.blk').forEach(d => { d.open = true; })); const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {}); };
const lines = [
  ['sd-event', 'sd-question', 'whose decision task answers it', t => t.includes('The task "Build the map tile fix" stopped: run it again, change it, or withdraw it? Asked of the Project Manager, whose decision task answers it.')],
  ['sd-none', 'sd-answered-none', 'The stopped task runs once more', t => t.includes("the Project Manager's decision answered so; a second stop escalates the ticket")],
  ['sd-escalate', 'sd-answered-escalate', 'The stopped task is withdrawn', t => t.includes("the Project Manager's decision answered it (the ticket is Escalated)")],
  ['sd-refused', 'sd-refused', 'decision was refused', t => t.includes('it was not one of its choices (escalate, or run the stopped task again).') && !t.includes('close as a duplicate')],
  ['sd-sweep', 'sd-sweep-undo', 'catch-up for stopped tasks', t => t.includes('Undo withdraws it.') && /undo/i.test(t.replace('Undo withdraws it.', ''))],
  ['sd-undone', 'sd-undone', 'Nothing runs the stopped task', t => t.includes('Next: Run its stopped task again')],
  ['sd-standdown', 'sd-standdown', 'decision task is withdrawn', t => t.includes('its stopped task was answered another way (it is Withdrawn), so nothing is left to decide.')],
];
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  const shot = async (name, loc) => { await loc.evaluate(el => el.scrollIntoView({ block: 'center' })); await p.waitForTimeout(50); if (shots) await loc.screenshot({ path: `${shots}/${name}-${w}.png` }); };
  const noScroll = async f => ok(`${w} ${f}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  const taskRow = async (page, name, status) => {
    await p.goto('file://' + dir + '/' + page + '.html'); await p.waitForTimeout(100); await openAll(p);
    const task = p.locator('tr.trow', { hasText: 'Decide the stopped task: ' }).first();
    const tw = await task.count() ? await task.innerText() : '';
    ok(`${w} ${name}: the decide task offers its ticket's one move in plain words (Resolving: Escalate), ${status}`, await task.count() === 1 && tw.includes('choose one: Escalate. With no choice, the stopped task runs again once.') && tw.includes(status), tw);
    ok(`${w} ${name}: no code names and no key in its words`, tw !== '' && !/closed_duplicate|closed_set|cause_found|Decide the stopped task #\d/.test(tw), tw);
    if (await task.count()) await shot(name, task);
  };
  await taskRow('sd-event', 'sd-task', 'Queued');
  for (const [page, name, has, good] of lines) {
    if (page !== 'sd-event') { await p.goto('file://' + dir + '/' + page + '.html'); await p.waitForTimeout(100); await openAll(p); }
    const l = p.locator('#st-thread tr.hrow:visible', { hasText: has }).first();
    const lt = await l.count() ? await l.innerText() : '';
    ok(`${w} ${name}: the line reads whole`, await l.count() === 1 && good(lt.replace(/\s+/g, ' ')), lt);
    ok(`${w} ${name}: no release name and no code names`, lt !== '' && !/sm-stopped|stop_decide|closed_duplicate|closed_set|cause_found/.test(lt), lt);
    if (await l.count()) await shot(name, l);
    await noScroll(page);
    if (page === 'sd-none') await taskRow('sd-none', 'sd-task-done', 'Done');
  }
  await p.goto('file://' + dir + '/faq-0181.html'); await p.waitForTimeout(100);
  const f = p.locator('details').first();
  ok(`${w} faq-0181: the entry reads whole`, (await f.innerText()).includes('Staff only'), (await f.innerText()).slice(0, 200));
  await noScroll('faq-0181'); await shot('faq-0181', f);
  await ctx.close();
}
await b.close();
console.log(fails ? `${n} checks, ${fails} failed` : `${n} checks, 0 failed`); process.exit(fails ? 1 : 0);
