// Support queue step 5, r3: the ticket page in Chromium at 1280 and 390 (ticket.php writes the HTML). node ticket.mjs <out dir>
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2]; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await ctx.newPage();
  const sw = () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  for (const f of ['ticket', 'fresh']) { await p.goto('file://' + dir + '/' + f + '.html'); ok(`${w} ${f}: no sideways scroll`, await sw(), await p.evaluate(() => document.documentElement.scrollWidth)); }
  await p.goto('file://' + dir + '/ticket.html');
  ok(`${w}: Save is disabled until a field changes; a change enables it; changing back disables it`, await (async () => {
    const save = p.locator('[data-st=save]:visible').first(); const d0 = await save.isDisabled();
    await p.locator('select[data-f=priority]').selectOption('1'); const d1 = await save.isDisabled();
    await p.locator('select[data-f=priority]').selectOption('2'); const d2 = await save.isDisabled(); return d0 && !d1 && d2; })());
  await p.locator('#st-subj').fill('A new subject'); ok(`${w}: editing the subject enables Save`, !(await p.locator('[data-st=save]:visible').first().isDisabled()));
  if (w === 1280) {
    ok('1280: Details is open and in the left column; the right column starts with the buttons and the Status and Priority controls', await p.locator('#st-sum[open]').count() === 1 && (await p.locator('#st-sum').boundingBox()).x < 100 && await p.locator('.st-top').isVisible() && await p.locator('#st-status').isVisible() && await p.locator('#st-pri').isVisible());
    ok('1280: the phone header, Change status and the sticky bar are not shown', !(await p.locator('.st-mh').isVisible()) && !(await p.locator('.st-mtop').isVisible()) && !(await p.locator('#st-sbar').isVisible()));
    await p.locator('#st-status').selectOption('action_done');
    ok('1280: choosing a status opens the panel asking only for a reason (the engine needs nothing more); Cancel closes it', await p.locator('#st-mvp.on').count() === 1 && await p.locator('#mv-reason').isVisible() && !(await p.locator('[data-need=kind]').isVisible()) && !(await p.locator('[data-need=owner]').isVisible()));
    await p.locator('[data-st=cancel]').click(); ok('1280: Cancel closes the panel and puts the control back', await p.locator('#st-mvp.on').count() === 0 && (await p.locator('#st-status').inputValue()) === '');
    ok('1280: tasks and thread are open; the third and later thread rows are hidden until "Show all"', await p.locator('#st-tasks[open]').count() === 1 && await p.locator('.more-r.hid').count() > 0);
    await p.locator('[data-st=all]').click(); ok('1280: Show all reveals every row', await p.locator('.more-r.hid').count() === 0);
    await p.locator('#st-sum > summary').click(); ok('1280: a panel folds (Details closes)', await p.locator('#st-sum[open]').count() === 0);
  } else {
    ok('390: the phone header shows the number, badge and status; the desktop title and top row are not shown', await p.locator('.st-mh').isVisible() && await p.locator('.st-mh b').isVisible() && !(await p.locator('.st-ttl').isVisible()) && !(await p.locator('#st-status').isVisible()));
    ok('390: Details is folded and runs the full width; Request, tasks and thread are full-width panels', await p.locator('#st-sum[open]').count() === 0 && (await p.locator('#st-sum > summary').boundingBox()).width > 380 && (await p.locator('#st-tasks').boundingBox()).width > 380);
    ok('390: the sticky bar has Respond and Save (two buttons)', await p.locator('#st-sbar').isVisible() && await p.locator('#st-sbar .st-b').count() === 2);
    await p.locator('[data-st=mvopen]').click(); await p.locator('#st-status-m').selectOption('action_done');
    ok('390: Change status opens the panel with its own select; no sideways scroll', await p.locator('#st-mvp.on').count() === 1 && await p.locator('#st-status-m').isVisible() && await sw());
    await p.locator('#st-sum > summary').click(); ok('390: Details opens; Category and Area selects fit; no sideways scroll', await p.locator('#st-sum[open]').count() === 1 && await sw());
    const bx = await p.locator('#st-req').boundingBox(); ok('390: panels run edge to edge (<= 4px each side)', bx.x <= 4 && 390 - (bx.x + bx.width) <= 4, bx);
  }
  await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
