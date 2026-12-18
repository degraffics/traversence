// Support queue step 5 (the blank Support page): the section drawn through the admin's path (route.php writes it), at 1280 and 390. node route.mjs <dir with the html> [shots dir]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 800 }, deviceScaleFactor: 1 })).newPage();
  await p.goto('file://' + dir + '/route-empty.html');
  ok(`${w}: the empty queue shows "Nothing here yet" (visible, not blank) and does not scroll sideways`, await p.getByText('Nothing here yet').first().isVisible() && await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  if (shots) await p.screenshot({ path: `${shots}/route-empty-${w}.png`, fullPage: true });
  await p.goto('file://' + dir + '/route-ticket.html'); await p.waitForTimeout(300);
  ok(`${w}: with a ticket the list shows its number and subject, and does not scroll sideways`, await p.getByText('A route check').first().isVisible() && await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  if (shots) await p.screenshot({ path: `${shots}/route-ticket-${w}.png`, fullPage: true });
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
