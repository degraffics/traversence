// #2526 (support queue release 2a): the list by status in Chromium at 1280 and 390, on the pages list_status.php writes.
//   node list_status.mjs <out dir of list_status.php> [shots dir]
// Folds last through a reload, are kept apart per login, stay after a sort; Fold all / Unfold all; a search opens a folded section with a match;
// the foot line's words; open in place; Esc closes a menu and puts focus back; no sideways scroll; the phone's order tag focuses Filters.
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import http from 'node:http'; import fs from 'node:fs'; import path from 'node:path';
const dir = process.argv[2], shots = process.argv[3] || '';
if (!dir) { console.error('usage: node list_status.mjs <out dir> [shots dir]'); process.exit(2); }
// a second login: the same page with another staff id
fs.writeFileSync(path.join(dir, 'all-other.html'), fs.readFileSync(path.join(dir, 'all.html'), 'utf8').replace('data-sq-me="x"', 'data-sq-me="y"'));
const srv = http.createServer((q, r) => { const f = path.join(dir, path.basename(new URL(q.url, 'http://x').pathname)); if (!fs.existsSync(f)) { r.writeHead(404); r.end(); return; } r.writeHead(200, { 'content-type': 'text/html' }); r.end(fs.readFileSync(f)); });
await new Promise(ok => srv.listen(0, '127.0.0.1', ok)); const base = 'http://127.0.0.1:' + srv.address().port + '/';
let fails = 0, n = 0; const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await ctx.newPage();
  const vis = async st => p.$$eval(`.sq-grp[data-st="${st}"] .sq-row`, rs => rs.filter(r => r.offsetParent !== null).length);
  const foot = () => p.textContent('[data-sq-foot]');
  await p.goto(base + 'all.html');
  ok(`${w}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => [document.documentElement.scrollWidth, innerWidth]));
  if (w === 1280) {   // #2590: inside the admin at 1280 the list has the window less the side rail (about 240px): live's table ended at 1294 with 'Late by' rows
    const fit = await p.evaluate(() => { const r = document.querySelector('.wrap'); r.style.maxWidth = '1010px'; r.style.marginLeft = '240px'; const t = document.querySelector('table.sq-t'); const o = [Math.round(t.getBoundingClientRect().width), r.clientWidth, document.documentElement.scrollWidth, innerWidth]; r.style.maxWidth = ''; r.style.marginLeft = ''; return o; });
    ok('1280 beside the side rail: the table fits its 1010px, with a Late by row, and the page does not scroll sideways', fit[0] <= 1010 && fit[2] <= fit[3], fit);
  }
  if (w === 390) { const m = await p.$eval('.sq-row', r => { const b = r.getBoundingClientRect(); return [b.left, innerWidth - b.right]; }); ok('390: cards 3px from the edges', Math.abs(m[0] - 3) <= 1 && Math.abs(m[1] - 3) <= 1, m); }
  if (shots) await p.screenshot({ path: `${shots}/list-staff-${w}.png`, fullPage: true });
  const inc = await vis('Incoming');
  ok(`${w}: sections start open (Incoming shows its first 5)`, inc === 5, inc);
  await p.click('[data-sq-fold="Incoming"]');
  ok(`${w}: the heading folds its section, and says "Unfold Incoming"`, await vis('Incoming') === 0 && await p.getAttribute('[data-sq-fold="Incoming"]', 'aria-expanded') === 'false' && await p.getAttribute('[data-sq-fold="Incoming"]', 'title') === 'Unfold Incoming');
  ok(`${w}: folded, the heading keeps its name, count, split and See all`, /Incoming \d+: .*Routine/.test(await p.textContent('.sq-grp[data-st="Incoming"] .sq-sec')) && /See all \d+/.test(await p.textContent('.sq-grp[data-st="Incoming"] .sq-sec')));
  ok(`${w}: the foot line: "the first 5 in each unfolded section"`, /^\d+ of \d+ shown: the first 5 in each unfolded section$/.test(await foot()), await foot());
  if (shots) await p.screenshot({ path: `${shots}/list-folded-${w}.png`, fullPage: true });
  await p.reload();
  ok(`${w}: the fold lasts through a reload`, await vis('Incoming') === 0);
  const stored = await p.evaluate(() => localStorage.getItem('tv-sq-fold:x'));
  ok(`${w}: saved folds hold status names only`, stored === '["Incoming"]', stored);
  await p.goto(base + 'all-other.html');
  ok(`${w}: another login's folds are its own`, await vis('Incoming') === 5);
  await p.goto(base + 'order.html');
  ok(`${w}: the fold stays after a sort`, await vis('Incoming') === 0);
  await p.goto(base + 'search.html');
  ok(`${w}: a search opens a folded section with a match`, await vis('Incoming') === 1);
  ok(`${w}: with a search on, the foot line never reads as fewer matches`, /^1 of 1 shown\.$/.test(await foot()), await foot());
  await p.click('[data-sq-fold="Incoming"]');
  ok(`${w}: folded during a search: "0 of 1 shown. 1 section is folded."`, await foot() === '0 of 1 shown. 1 section is folded.', await foot());
  await p.goto(base + 'all.html');
  ok(`${w}: clearing the search folds it again`, await vis('Incoming') === 0);
  await p.click('[data-sq-foldall]');
  ok(`${w}: Fold all folds every section and becomes Unfold all`, (await p.$$eval('.sq-row', rs => rs.filter(r => r.offsetParent !== null).length)) === 0 && await p.textContent('[data-sq-foldall]') === 'Unfold all');
  if (shots) await p.screenshot({ path: `${shots}/list-folded-all-${w}.png`, fullPage: true });
  await p.click('[data-sq-foldall]');
  ok(`${w}: Unfold all opens them again`, await vis('Incoming') === 5 && await p.textContent('[data-sq-foldall]') === 'Fold all' && /the first 5 in each status$/.test(await foot()));
  // open in place, one at a time
  const tg = w === 390 ? '.sq-grp[data-st="Escalated"] .sq-row td.c-tg .sq-tg' : '.sq-grp[data-st="Escalated"] .sq-row td.c-n .sq-tg';
  const t1 = (await p.$$(tg))[0], t2 = (await p.$$(tg))[1];
  await t1.click(); const d1 = await t1.getAttribute('aria-controls');
  ok(`${w}: a row opens in place`, await p.isVisible('#' + d1));
  await t2.click();
  ok(`${w}: one open at a time`, !(await p.isVisible('#' + d1)) && await p.isVisible('#' + await t2.getAttribute('aria-controls')));
  if (shots) await p.screenshot({ path: `${shots}/list-open-${w}.png`, fullPage: false });
  // Esc closes a menu and focus goes back
  const sum = w === 390 ? '[data-sq-filters]' : 'th .sq-hf summary';
  await p.click(sum); ok(`${w}: the filter opens`, await p.evaluate(s => !!document.querySelector(s).closest('details').open, sum));
  if (shots) await p.screenshot({ path: `${shots}/list-filters-${w}.png`, fullPage: false });
  await p.keyboard.press('Escape');
  ok(`${w}: Esc closes it and focus goes back to what opened it`, await p.evaluate(s => !document.querySelector(s).closest('details').open && document.activeElement === document.querySelector(s), sum));
  await p.click(sum); await p.mouse.click(5, 880);
  ok(`${w}: a click outside closes it`, await p.evaluate(s => !document.querySelector(s).closest('details').open, sum));
  await p.click(sum); await p.click(w === 390 ? '.sq-fil [data-sq-close]' : 'th .sq-hf [data-sq-close]');
  ok(`${w}: its × (Close) closes it`, await p.evaluate(s => !document.querySelector(s).closest('details').open, sum));
  if (w === 390) {
    await p.goto(base + 'order.html'); await p.evaluate(() => { document.querySelector('[data-sq-otag]').setAttribute('href', 'all.html'); });
    await p.click('[data-sq-otag]'); await p.waitForLoadState();
    ok('390: removing the order tag puts the keyboard\'s place on Filters', await p.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-sq-filters')));
  }
  await p.goto(base + 'incoming.html'); if (shots) await p.screenshot({ path: `${shots}/list-incoming-${w}.png`, fullPage: true });
  ok(`${w}: the list keeps its address for the ticket page's Back`, (await p.evaluate(() => sessionStorage.getItem('tv-sq-list'))) === '/incoming.html');
  await ctx.close();
}
await b.close(); srv.close();
console.log(fails ? `FAILED ${fails} of ${n}` : `ALL ${n} PASSED`); process.exit(fails ? 1 : 0);
