// #2379: the support ticket page's times in the viewer's own zone, labelled (R27), in Chromium at 1280 and 390, in Jason's zone (America/Phoenix, MST)
// and one other: the task added at 13:15 UTC reads "6:15 AM MST" (it read "1:15 PM", the server's UTC text, because tv-time.js was never loaded).
//   node ticket_tz.mjs <site root>/app    (runs ticket_tz.php first; MYSQL_TEST_DSN set)
import { createRequire } from 'module'; const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'fs'; import os from 'os'; import cp from 'child_process'; import path from 'path';
const app = process.argv[2]; let n = 0, fails = 0;
const out = fs.mkdtempSync(path.join(os.tmpdir(), 'tz-'));
const r = cp.spawnSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'ticket_tz.php'), app, out], { encoding: 'utf8' });
if (r.status !== 0) { console.log(r.stdout + r.stderr); process.exit(1); }
const js = path.join(path.dirname(app.replace(/\/$/, '')), 'website/js/tv-time.js');
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const [tz, want] of [['America/Phoenix', '12/24/26 6:15 AM MST'], ['Europe/Berlin', '12/24/26 2:15 PM GMT+1']]) for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: tz })).newPage();
  await p.route('**/js/tv-time.js*', (rt) => rt.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(js, 'utf8') }));
  await p.goto('file://' + out + '/tz.html'); await p.waitForFunction(() => !!window.TvTime);
  // release-qa-lead: every time the page shows, as a person opens it: the panels, the task's ▾ detail and the thread's Show all (390 hides older rows until then)
  await p.$$eval('#st-thread, #st-tasks, #st-sum', (l) => l.forEach((d) => { d.open = true; }));
  for (const sel of ['[data-st=tg]', '[data-st=all]']) { const el = p.locator(sel).first(); if (await el.count() && await el.isVisible()) await el.click(); }
  await p.waitForTimeout(350);   // the folds' animation, before reading and the shots
  const ZONE = tz === 'America/Phoenix' ? 'MST' : 'GMT\\+1';
  const texts = await p.$$eval('time[data-tv-time]:not([data-tz])', (l) => l.filter((t) => t.offsetParent !== null).map((t) => t.textContent));
  ok(`${tz} ${w}: the task added at 13:15 UTC reads "${want}"`, texts.includes(want), texts);
  ok(`${tz} ${w}: every time in the viewer's zone reads in one form, "M/D/YY H:MM AM ${ZONE.replace('\\', '')}", none the server's UTC text`, texts.length >= 5 && texts.every((x) => new RegExp('^\\d{1,2}/\\d{1,2}/\\d\\d \\d{1,2}:\\d\\d [AP]M ' + ZONE + '$').test(x)), texts);
  const due = await p.$eval('#st-sum', (d) => { const r = [...d.querySelectorAll('tr')].find((x) => /^Due$/i.test((x.querySelector('th') || {}).textContent || '')); return r ? r.querySelector('td').textContent.trim() : null; });
  const dueWant = '12/25/26, end of day UTC (' + (tz === 'America/Phoenix' ? '12/25/26 4:59 PM MST' : '12/26/26 12:59 AM GMT+1') + ' your time)';
  ok(`${tz} ${w}: Due is its date, says what it is and the viewer's time: "${dueWant}"`, due === dueWant, due);
  const cells = await p.$$eval('time[data-tv-time], .tz-mine, .due-at', (l) => l.filter((t) => t.offsetParent !== null).map((t) => t.getClientRects().length));
  ok(`${tz} ${w}: every time on the page sits on one line (the task detail, the "your time" lines and Due's too)`, cells.length >= 6 && cells.every((c) => c === 1), cells);
  const wraps = await p.$$eval('.tz-mine', (l) => l.filter((m) => m.offsetParent !== null).map((m) => { const lh = parseFloat(getComputedStyle(m).lineHeight) || parseFloat(getComputedStyle(m).fontSize) * 1.4; return m.getBoundingClientRect().height <= lh * 1.2 && m.scrollWidth <= m.clientWidth + 1; }));
  const dueFits = await p.$eval('.due-at', (a) => { const c = a.closest('td').getBoundingClientRect(), r = a.getBoundingClientRect(); return r.right <= c.right + 0.5 && a.getClientRects().length === 1; }).catch(() => false);
  ok(`${tz} ${w}: Due's own time sits on one line inside its cell`, dueFits);
  ok(`${tz} ${w}: each "your time" line is one line high and fits its cell (a block's rects can't show a wrap)`, wraps.every(Boolean), wraps);
  ok(`${tz} ${w}: no sideways scroll with every panel, the task detail and Show all open`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  const st = await p.$eval('time[data-tz="America/Phoenix"]', (t) => [t.textContent, t.title, t.classList.contains('tz-else')]);
  ok(`${tz} ${w}: a line stored with its zone shows there ("12/24/26 6:20 AM MST")`, st[0] === '12/24/26 6:20 AM MST', st);
  if (tz === 'America/Phoenix') ok(`${tz} ${w}: in the viewer's own zone it carries no marker and no second line`, st[1] === '' && !st[2] && (await p.$$('.tz-mine')).length === 0, st);
  else {
    const mine = await p.$eval('time[data-tz="America/Phoenix"] + .tz-mine', (m) => [m.textContent, m.offsetParent !== null]).catch(() => null);
    ok(`${tz} ${w}: in another zone it is marked and the viewer's own time is written under it, on screen ("12/24/26 2:20 PM GMT+1 your time", the page's one form: a phone has no hover)`, st[2] && st[1] === 'Your time: 12/24/26 2:20 PM GMT+1' && mine && mine[0] === '12/24/26 2:20 PM GMT+1 your time' && mine[1], [st, mine]);
  }
  const order = await p.$$eval('#st-thread tr.hrow td.ts time[data-tv-time]', (l) => l.map((t) => t.getAttribute('datetime')));
  ok(`${tz} ${w}: the thread reads newest first, in time order`, order.length === 3 && order.every((x, i) => i === 0 || x <= order[i - 1]), order);
  await p.addStyleTag({ content: '.st-sbar{position:static!important}' });   // the shot only: the sticky Save bar would cover rows in a full-page shot
  await p.screenshot({ path: `${out}/tz-${tz.split('/')[1]}-${w}.png`, fullPage: true });
}
// #2379 r2: the queue list never scrolls sideways at 1280 or 390 (release #843 widened it to 1432 at 1280), and its dates read as dates where a person sees them
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix' })).newPage();
  await p.goto('file://' + out + '/list.html'); await p.waitForTimeout(200);
  ok(`queue list ${w}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  ok(`queue list ${w}: the table is no wider than its container (no box scrolls on its own)`, await p.$eval('table.sq-t', (t) => t.getBoundingClientRect().width <= t.parentElement.clientWidth + 1), await p.$eval('table.sq-t', (t) => [t.getBoundingClientRect().width, t.parentElement.clientWidth]));
  const seen = await p.$$eval('td.c-d, td.c-du', (l) => l.filter((t) => t.offsetParent !== null).map((t) => [t.textContent.trim(), t.getClientRects().length, (t.querySelector('.sq-date') || {}).title || '']));
  if (w === 1280) ok(`queue list ${w}: every Date and Due cell reads as a date on one line, its zone on its title`, seen.length >= 16 && seen.every(([x, n, ti]) => /^\d{1,2}\/\d{1,2}\/\d\d$/.test(x) && n === 1 && /UTC/.test(ti)), seen.slice(0, 3));
  else {
    const card = await p.$$eval('td.c-m', (l) => l.filter((t) => t.offsetParent !== null).map((t) => t.textContent.replace(/\s+/g, ' ').trim()));
    ok(`queue list ${w}: the card a phone shows reads "due <date>" (its Date and Due columns are hidden)`, seen.length === 0 && card.length >= 8 && card.every((x) => / · due \d{1,2}\/\d{1,2}\/\d\d · /.test(x)), card.slice(0, 2));
  }
  await p.screenshot({ path: `${out}/list-${w}.png`, fullPage: true });
}
await b.close(); console.log('shots: ' + out); console.log(fails ? fails + ' of ' + n + ' FAILED' : 'all ' + n + ' passed'); process.exit(fails ? 1 : 0);
