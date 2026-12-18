// Support queue step 5, r2: the queue list in Chromium at 1280 and 390 (page.php writes the HTML). node page.mjs <out dir>
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2]; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch(); 
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await ctx.newPage();
  for (const f of ['short', 'page1', 'filtered', 'empty']) {
    await p.goto('file://' + dir + '/' + f + '.html');
    ok(`${w} ${f}: no sideways scroll (default)`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  }
  await p.goto('file://' + dir + '/short.html');
  const first = p.locator('.sq-tg').first();
  await first.click();
  ok(`${w}: a row opens in place (detail visible, aria-expanded true)`, (await first.getAttribute('aria-expanded')) === 'true' && await p.locator('.sq-det:not([hidden])').count() === 1);
  ok(`${w}: open row: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  await p.locator('.sq-tg').nth(1).click();
  ok(`${w}: one at a time: opening another closes the first`, await p.locator('.sq-det:not([hidden])').count() === 1 && (await first.getAttribute('aria-expanded')) === 'false');
  await p.locator('.sq-fil > summary').click();
  ok(`${w}: filter dropdown open: no sideways scroll, Apply visible`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth) && await p.locator('.sq-fil button[type=submit]').isVisible());
  const tg = await p.locator('.sq-tg').first().boundingBox();
  ok(`${w}: the ▾ button is 30px round (touch size)`, tg && Math.round(tg.width) === 30 && Math.round(tg.height) === 30, tg);
  if (w === 1280) {
    ok('1280: header row visible with 8 columns; no phone second line', await p.locator('.sq-t thead th').count() === 8 && await p.locator('.sq-t thead').isVisible() && !(await p.locator('td.c-m').first().isVisible()));
    ok('1280: the badge column is last and the badge is visible', await p.locator('td.c-bd .sq-badge').first().isVisible() && !(await p.locator('td.c-bm').first().isVisible()));
    ok('1280: pager shows the page bar, not the phone pager', await p.locator('.sq-pgs').first().isVisible() && !(await p.locator('.sq-pgm').isVisible()));
  } else {
    await p.goto('file://' + dir + '/page1.html');
    ok('390: no table header; each ticket a card with badge, subject, ▾ on one line and status · due · number under it', !(await p.locator('.sq-t thead').isVisible()) && await p.locator('td.c-bm .sq-badge').first().isVisible() && await p.locator('td.c-m').first().isVisible() && !(await p.locator('td.c-c').first().isVisible()));
    const bx = await p.locator('tr.sq-row').first().boundingBox();
    ok('390: cards run edge to edge (3px) with .5rem corners', bx.x <= 4 && 390 - (bx.x + bx.width) <= 4 && (await p.locator('tr.sq-row').first().evaluate(e => getComputedStyle(e).borderRadius)) === '8px', bx);
    ok('390: the phone pager shows previous/next and "Page 1 of 12"', await p.locator('.sq-pgm').isVisible() && !(await p.locator('.sq-pgs').isVisible()) && (await p.locator('.sq-pgm').innerText()).includes('Page 1 of 12'));
    await p.locator('.sq-tg').first().click();
    const d = await p.locator('.sq-det:not([hidden])').boundingBox();
    ok('390: an open card keeps its width (detail inside the viewport)', d && d.x >= 0 && d.x + d.width <= 391, d);
  }
  await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
