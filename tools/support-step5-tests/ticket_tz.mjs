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
  const texts = await p.$$eval('time[data-tv-time]', (l) => l.map((t) => t.textContent));
  ok(`${tz} ${w}: the task added at 13:15 UTC reads "${want}"`, texts.includes(want), texts);
  ok(`${tz} ${w}: every time is labelled with its zone in one form ("12/24/26 6:15 AM MST"), none shows the server's UTC text`, texts.length > 3 && texts.every((x) => /[A-Z]{3}|GMT/.test(x) && !/ UTC$/.test(x) && /^\d{1,2}\/\d{1,2}\/\d\d \d{1,2}:\d\d [AP]M /.test(x)), texts);
  ok(`${tz} ${w}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  const st = await p.$eval('time[data-tz="America/Phoenix"]', (t) => [t.textContent, t.title]);
  ok(`${tz} ${w}: a line stored with its zone shows there ("12/24/26 6:20 AM MST")${tz !== 'America/Phoenix' ? ', with "Your time:" on hover' : ''}`, st[0] === '12/24/26 6:20 AM MST' && (tz === 'America/Phoenix' ? st[1] === '' : st[1].startsWith('Your time: 12/24/26 2:20 PM')), st);
  await p.screenshot({ path: `${out}/tz-${tz.split('/')[1]}-${w}.png`, fullPage: true });
  await p.$$eval('#st-thread, #st-tasks, #st-sum', (l) => l.forEach((d) => { d.open = true; }));   // the panels a person opens (their rows as the page shows them)
  ok(`${tz} ${w}: with every panel open, still no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  await p.screenshot({ path: `${out}/tz-${tz.split('/')[1]}-${w}-open.png`, fullPage: true });
}
await b.close(); console.log('shots: ' + out); console.log(fails ? fails + ' of ' + n + ' FAILED' : 'all ' + n + ' passed'); process.exit(fails ? 1 : 0);
