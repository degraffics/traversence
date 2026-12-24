// #2393: the ticket page's thread with the Reply step's drafted reply, in Chromium at 1280 and 390 (reply_shots.php writes the HTML).
// Opens the thread's "Show all", checks the reply line reads whole (its items one a line, its delivery words) with no sideways scroll,
// and writes <shots dir>/<file>-<width>.png for the design gate.   node reply_shots.mjs <html dir> [<shots dir>]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], shots = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  for (const [f, words] of [['reply-account', 'In their Pulse; email accepted by the mail server.'], ['reply-founder', 'Recorded on the thread, not sent: there is no requester account to write to (it came in as Founder).']]) {
    await p.goto('file://' + dir + '/' + f + '.html'); await p.waitForTimeout(100);
    if (await p.locator('#st-thread').getAttribute('open') === null) await p.locator('#st-thread > summary').click();   // sections fold on the phone (R15)
    const all = p.locator('#st-thread [data-st=all]:visible'); if (await all.count()) await all.first().click();
    const row = p.locator('#st-thread tr', { hasText: 'Your request is done' }).first();
    ok(`${w} ${f}: the reply line is on the thread`, await row.count() === 1);
    const t = await row.innerText();
    ok(`${w} ${f}: it ends with its delivery words`, t.includes(words), t.slice(-160));
    ok(`${w} ${f}: its lines break where the reply's do (one a line, nl2br)`, (await row.locator('br').count()) >= 2);
    ok(`${w} ${f}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
    if (shots) { await row.scrollIntoViewIfNeeded(); await p.locator('#st-thread').screenshot({ path: `${shots}/${f}-${w}.png` }); }
  }
  await ctx.close();
}
await b.close();
console.log(fails ? `${n} checks, ${fails} failed` : `${n} checks, 0 failed`); process.exit(fails ? 1 : 0);
