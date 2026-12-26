// #2263, the ticket reads true (move 20666): the pages ticket_true.php writes, in Chromium at 1280 and 390: no sideways scroll; the current Done-when
// is shown in the Request panel; the finished hand-offs fold starts closed and opens on tap; "Waiting on" is shown beside the status, within the width.
//   php ticket_true.php <app> <out> && node ticket_true.mjs <out>      (or: node ticket_true.mjs <site root>/app, which runs ticket_true.php first)
import { createRequire } from 'module'; const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'fs'; import os from 'os'; import cp from 'child_process'; import path from 'path';
let dir = process.argv[2]; let n = 0, fails = 0;
if (!fs.existsSync(dir + '/true.html')) { const out = fs.mkdtempSync(path.join(os.tmpdir(), 'tt-')); const r = cp.spawnSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'ticket_true.php'), dir, out], { encoding: 'utf8' }); if (r.status !== 0) { console.log(r.stdout + r.stderr); process.exit(1); } dir = out; }
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 } })).newPage();
  await p.goto('file://' + dir + '/true.html');
  ok(`${w} true: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  ok(`${w} true: the current Done-when is shown, 3 items`, await p.locator('#st-dwnow').isVisible() && await p.locator('#st-dwnow li').count() === 3);
  const f = p.locator('#st-tdone');   // #2527 r3b (B9): the done tasks, hand-offs among them, fold away under Done
  ok(`${w} true: the finished hand-offs fold starts closed, its rows hidden`, !(await f.evaluate((d) => d.open)) && !(await f.locator('tr.trow').first().isVisible()));
  await f.locator('summary').click();
  ok(`${w} true: a tap opens it, its 3 rows shown`, await f.evaluate((d) => d.open) && await f.locator('tr.trow').count() === 3 && await f.locator('tr.trow').first().isVisible());
  ok(`${w} true: still no sideways scroll with it open`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  await p.goto('file://' + dir + '/escalated.html');
  const wt = p.locator('#st-sum .st-wait');   // #2527 r3b: since 3a, #st-wait is the one true line at the top; waitingOn's own words are in Details' Waiting on row
  if (!(await p.locator('#st-sum').evaluate((d) => d.open))) await p.locator('#st-sum > summary').click();   // Details starts folded at 390
  ok(`${w} escalated: "Waiting on: The Project Manager, …" is shown and within the width`, await wt.isVisible() && /^Waiting on: The Project Manager, /.test(await wt.innerText()) && await wt.evaluate((e) => e.getBoundingClientRect().right <= innerWidth + 1));
  ok(`${w} escalated: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
}
await b.close(); console.log(fails ? fails + ' of ' + n + ' FAILED' : 'all ' + n + ' passed'); process.exit(fails ? 1 : 0);
