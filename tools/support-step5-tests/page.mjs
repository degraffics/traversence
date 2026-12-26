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
  const tgs = p.locator('.sq-tg:visible'); const first = tgs.first();   // #2526: each row has two ▾ (the number cell's at 1280, the card's at 390); one shows at a width
  await first.click();
  ok(`${w}: a row opens in place (detail visible, aria-expanded true)`, (await first.getAttribute('aria-expanded')) === 'true' && await p.locator('.sq-det:not([hidden])').count() === 1);
  ok(`${w}: open row: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  await tgs.nth(1).click();
  ok(`${w}: one at a time: opening another closes the first`, await p.locator('.sq-det:not([hidden])').count() === 1 && (await first.getAttribute('aria-expanded')) === 'false');
  if (w === 390) {
    ok('390: the one Filter and sort dropdown is shown; open: no sideways scroll, Apply visible', await p.locator('.sq-fil > summary').isVisible());
    await p.locator('.sq-fil > summary').click();
    ok('390: filter dropdown open: no sideways scroll, Apply visible', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth) && await p.locator('.sq-fil button[type=submit]').isVisible());
  } else {
    ok('1280: the Filter and sort dropdown is not shown (the header icons are the controls)', !(await p.locator('.sq-fil').isVisible()));
    ok('1280: every header has a visible funnel, and all but Status a sort control', await p.locator('.sq-t thead .sq-hf > summary:visible').count() === 8 && await p.locator('.sq-t thead .sq-so:visible').count() === 7);   // #2526: Status has only its filter (22354)
    await p.locator('.sq-t thead .sq-hf > summary').nth(5).click();
    const pop = p.locator('.sq-t thead .sq-hf[open] > form').first();
    ok('1280: a funnel opens its column\'s one control (Date: a date field) with Apply, inside the viewport', await pop.isVisible() && await pop.locator('input[type=date]').isVisible() && (await pop.boundingBox()).x + (await pop.boundingBox()).width <= 1281);
    await p.keyboard.press('Escape');
    ok('1280: Esc closes the popover', await p.locator('.sq-hf[open]').count() === 0);
    await p.locator('.sq-t thead .sq-hf > summary').nth(2).click(); await p.locator('h1, body').first().click({ position: { x: 3, y: 3 } });
    ok('1280: a click outside closes it', await p.locator('.sq-hf[open]').count() === 0);
    ok('1280: no sideways scroll with a popover open', await (async () => { await p.locator('.sq-t thead .sq-hf > summary').nth(7).click(); return p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth); })());
    await p.keyboard.press('Escape');
    ok('1280: the default Priority header has no arrow and names its order', await p.locator('.sq-t thead .ar').count() === 0 && (await p.locator('.sq-t thead th.c-b a').first().getAttribute('title')).includes('Critical first'));
  }
  const tg = await p.locator('.sq-tg:visible').first().boundingBox();
  const want = w === 1280 ? 30 : 44;   // #2526 (mockup list-staff 390): the card's ▾ at right is 44px, a finger's size
  ok(`${w}: the ▾ button is ${want}px round (touch size)`, tg && Math.round(tg.width) === want && Math.round(tg.height) === want && (await p.locator('.sq-tg:visible').first().evaluate(e => getComputedStyle(e).borderRadius)) === '50%', tg);
  if (w === 1280) {
    ok('1280: header row visible with 8 columns; no phone second line', await p.locator('.sq-t thead th').count() === 8 && await p.locator('.sq-t thead').isVisible() && !(await p.locator('td.c-m').first().isVisible()));
    ok('1280: the badge column is last and the badge is visible', await p.locator('td.c-bd .sq-badge').first().isVisible() && !(await p.locator('td.c-bm').first().isVisible()));
    await p.goto('file://' + dir + '/page1.html');
    ok('1280: one status: the pager shows the page bar with the next page', await p.locator('.sq-pgs').first().isVisible() && await p.locator('.sq-pgs a[href*="sq_pg=2"]').count() >= 1);
  } else {
    await p.goto('file://' + dir + '/page1.html');
    ok('390: no table header; each ticket a card with badge, subject, ▾ on one line and status · due · number under it', !(await p.locator('.sq-t thead').isVisible()) && await p.locator('td.c-bm .sq-badge').first().isVisible() && await p.locator('td.c-m').first().isVisible() && !(await p.locator('td.c-c').first().isVisible()));
    const bx = await p.locator('tr.sq-row').first().boundingBox();
    ok('390: cards run edge to edge (3px) with .5rem corners', bx.x <= 4 && 390 - (bx.x + bx.width) <= 4 && (await p.locator('tr.sq-row').first().evaluate(e => getComputedStyle(e).borderRadius)) === '8px', bx);
    const pb = await p.locator('.sq-pgs').boundingBox();
    ok('390: one status: the page bar shows previous/next and the pages, inside the viewport', await p.locator('.sq-pgs').isVisible() && await p.locator('.sq-pgs a[href*="sq_pg=2"]').count() >= 1 && pb.x >= 0 && pb.x + pb.width <= 391, pb);
    await p.locator('.sq-tg:visible').first().click();
    const d = await p.locator('.sq-det:not([hidden])').boundingBox();
    ok('390: an open card keeps its width (detail inside the viewport)', d && d.x >= 0 && d.x + d.width <= 391, d);
  }
  await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
