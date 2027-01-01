// sm-thread-words (#518, support move 2828): the renders at 1280 and 390 (thread_words_shots.php writes the HTML from the real code). Checks the
// thread's lines and its Who column carry no record numbers (line #N, task #N), no internal ids or staff codes and no brackets inside brackets, that
// each line's ▾ still holds the stored line whole, and no sideways scroll; writes <shots dir>/thread-words-<width>.png.
//   node thread_words_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 400) : '')); if (!c) fails++; };
const bad = (s) => /(?:line|task) #\d+|call st-\d|\(st-[a-z0-9-]+\)|\(TRV-\d{4}\)|\([^()]*\(/i.test(s);
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  await p.goto('file://' + dir + '/thread-words.html'); await p.waitForTimeout(100);
  const sys = p.locator('[data-st=sys]'); if (await sys.count()) await sys.check().catch(() => {});
  const all = p.locator('[data-st=all]:visible'); for (let i = 0; i < await all.count(); i++) await all.nth(i).click().catch(() => {});
  const rows = p.locator('#st-thread tr.hrow'); const c = await rows.count(); const what = [], who = [];
  for (let i = 0; i < c; i++) { what.push((await rows.nth(i).locator('td').nth(1).textContent()).trim()); who.push((await rows.nth(i).locator('td').nth(2).textContent()).trim()); }
  if (w === 1280) console.log(what.slice(0, 10).map((x, i) => '  · ' + x.replace(/\s+/g, ' ') + '  [' + who[i] + ']').join('\n'));
  ok(`${w} the retry names the task by its kind, once, flat`, what.some(x => x.startsWith("The Project Manager's decision runs once more, try 1 of 1: its last run stopped, and the No-go line says why.")), what);
  ok(`${w} the No-go line says why in plain words`, what.some(x => x.includes("stopped with a No-go: it sent 2 actions, and one at most is taken") || x.includes('it gave 2 answers')), what);
  ok(`${w} the Undo: who and what came back, no line number or staff code`, what.some(x => x.startsWith('Undo by Ann Lee: the Editor pick is undone (was: Ann Lee). Why: picked the wrong person.')), what);
  ok(`${w} the refused Undo says nothing changed`, what.some(x => x.startsWith("Project Manager's Undo was refused, so nothing changed: that line was already undone")), what);
  const mine = (x) => x.startsWith('Thanks. See line #12');
  ok(`${w} no record numbers, ids or brackets in brackets in the system lines`, !what.filter(x => !mine(x)).some(bad), what.filter(x => !mine(x) && bad(x)));
  ok(`${w} a person's reply stays as written (move 4239, 3)`, what.some(x => x.startsWith('Thanks. See line #12 (TRV-0012) for what I tried first.')), what);
  ok(`${w} the Queued line: the session first, no ". sent to" (move 4239, 1)`, what.some(x => x.startsWith("Queued for the Project Manager's session: the Project Manager's decision; it shows Running")) && !what.some(x => x.includes('. sent to')), what);
  ok(`${w} the No-go says its reason once (move 4239, 2)`, what.some(x => x.startsWith("The Project Manager's decision stopped with a No-go: HTTP 500.")) && !what.some(x => /could not do it/.test(x)), what);
  ok(`${w} Who shows names only ("Project Manager", not "(st-pm)")`, who.includes('Project Manager') && !who.some(bad), who);
  const latest = await p.locator('#st-thread .latest').innerText().catch(() => '');
  ok(`${w} "Latest" reads in the same words as its row`, latest === '' || what.some(x => latest.replace(/^Latest: /, '').replace(/\s+/g, ' ').startsWith(x.replace(/\s+/g, ' ').slice(0, 60))), latest);
  const tg = rows.first().locator('[data-st=tg]'); await tg.click().catch(() => {});
  const raw = await p.locator('#st-thread tr.tdet .raw').first().textContent().catch(() => '');
  ok(`${w} the ▾ still holds the stored line whole`, /Line \d+ · /.test(raw), raw.slice(0, 200)); await tg.click().catch(() => {});
  ok(`${w} no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  if (shots) { await p.evaluate(() => { const d = document.querySelector('#st-thread'); if (d) { d.open = true; d.classList.add('all'); } }); await p.addStyleTag({ content: '.st-acts,.st .bar{display:none!important}' }).catch(() => {}); await p.locator('#st-thread').screenshot({ path: `${shots}/thread-words-${w}.png` }); }
  await ctx.close();
}
await b.close(); console.log(`${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
