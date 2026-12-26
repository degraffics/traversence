// Support queue step 5, r3: the ticket page in Chromium at 1280 and 390 (ticket.php writes the HTML). node ticket.mjs <out dir> [<site root>/website]  (or: node ticket.mjs <site root>/app)
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'fs'; import os from 'os'; import cp from 'child_process'; import path from 'path';
// #2527 r3b: also `node ticket.mjs <site root>/app` (as the release check runs a named test): ticket.php writes the pages first, the website beside the app
let dir = process.argv[2], site = process.argv[3] || ''; let n = 0, fails = 0;
if (!fs.existsSync(dir + '/ticket.html')) { const app = dir; const out = fs.mkdtempSync(path.join(os.tmpdir(), 'tk-')); const r = cp.spawnSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'ticket.php'), app, out], { encoding: 'utf8' }); if (r.status !== 0) { console.log(r.stdout + r.stderr); process.exit(1); } dir = out; if (!site && fs.existsSync(path.dirname(app) + '/website/js/tv-time.js')) site = path.dirname(app) + '/website'; }
const timeJs = site ? site + '/js/tv-time.js' : '';
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  const sw = () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  for (const f of ['ticket', 'fresh']) { await p.goto('file://' + dir + '/' + f + '.html'); ok(`${w} ${f}: no sideways scroll`, await sw(), await p.evaluate(() => document.documentElement.scrollWidth)); }
  await p.goto('file://' + dir + '/ticket.html'); if (timeJs) await p.addScriptTag({ path: timeJs }); await p.waitForTimeout(150);
  ok(`${w}: Save is disabled until a field changes; a change enables it; changing back disables it`, await (async () => {
    const save = p.locator('[data-st=save]:visible').first(); const d0 = await save.isDisabled();
    await p.locator('select[data-f=priority]').selectOption('1'); const d1 = await save.isDisabled();
    await p.locator('select[data-f=priority]').selectOption('2'); const d2 = await save.isDisabled(); return d0 && !d1 && d2; })());
  await p.locator('[data-st=sjedit]').click(); ok(`${w}: the ✎ opens the subject in place on the Request bar (the Request block stays closed-or-open as it was) and nothing else moves`, await p.locator('#st-subj').isVisible() && await p.locator('#st-req[open]').count() === 1 && await p.locator('#st-req .st-req input').count() === 0);
  await p.locator('#st-subj').fill('A new subject'); ok(`${w}: editing the subject enables Save`, !(await p.locator('[data-st=save]:visible').first().isDisabled()));
  {
    const short = /^\d{1,2}\/\d{1,2}\/\d\d \d{1,2}:\d\d [AP]M MST$/;
    const th0 = (await p.locator('#st-thread time').allTextContents()); const tk0 = (await p.locator('#st-tasks tr.tdet time').allTextContents());
    ok(`${w}: R27 thread times are written by TvTime in the viewer's zone in the short form ("12/17/26 4:05 PM MST"), all of them`, th0.length > 0 && th0.every((x) => short.test(x)), th0.slice(0, 3));
    ok(`${w}: R27 task times (in the ▾ detail) are in the same short form; no fixed "UTC" in tasks or thread`, tk0.length > 0 && tk0.every((x) => short.test(x)) && !/UTC/.test(await p.locator('#st-tasks, #st-thread').allInnerTexts().then((a) => a.join(' '))), tk0.slice(0, 3));
    // #2527 r3b (#2487 t6-running, B9): the open tasks are rows (the name, then "#id · started <time>"); the done ones fold under Done
    const rows = p.locator('#st-tasks > table.g tr.trow'); const nrows = await rows.count(); const ndone = await p.locator('#st-tdone tr.trow').count();
    ok(`${w}: 3 open task rows, and the 2 done ones in the closed Done fold ("2 tasks")`, nrows === 3 && ndone === 2 && !(await p.locator('#st-tdone').evaluate((d) => d.open)) && /2 tasks/.test(await p.locator('#st-tdone > summary').innerText()), [nrows, ndone]);
    ok(`${w}: the heading counts as the list does: "Tasks 2 of 5 done"`, /^2 of 5 done/.test(await p.locator('#st-tcount').innerText()));
    ok(`${w}: each row gives its number and start under its words`, /^#\d+ · started \d/.test(await rows.first().locator('.tu').innerText()));
    if (w === 390) {
      let tall = 0; for (let i = 0; i < nrows; i++) { const bb = await rows.nth(i).boundingBox(); if (bb.height > 96) tall++; }
      ok('390: each task row stays compact (height <= 96px): check, words, number and start, status chip, ▾', tall === 0, tall);
      ok('390: the task row\'s agent is not shown on the line (it is in the ▾)', !(await rows.first().locator('td.ag').isVisible()));
      await rows.nth(2).locator('[data-st=tg]').click(); const det = p.locator('#st-tasks > table.g tr.tdet').nth(2);
      ok('390: ▾ opens the detail with agent, time and evidence under the row', await det.isVisible() && /Agent/.test(await det.innerText()) && /Evidence/.test(await det.innerText()) && await sw());
    } else {
      ok('1280: the task row shows its words, number and start, the agent, the status chip and ▾', await rows.first().locator('.tu').isVisible() && await rows.first().locator('td.ag').isVisible() && (await rows.first().boundingBox()).height < 80);
      await rows.nth(2).locator('[data-st=tg]').click(); ok('1280: ▾ opens the detail row (agent, time, evidence)', await p.locator('#st-tasks > table.g tr.tdet').nth(2).isVisible() && /Evidence/.test(await p.locator('#st-tasks > table.g tr.tdet').nth(2).innerText()));
      const ag = p.locator('#st-thread td.ag').first(); const bb = await ag.boundingBox(); const tl = await ag.evaluate((e) => { const r = document.createRange(); r.selectNodeContents(e); return [r.getBoundingClientRect().height, parseFloat(getComputedStyle(e).lineHeight) || 22]; });
      ok('1280: the thread\'s Agent cell does not wrap ("Support agent" on one line) and has a minimum width', tl[0] <= tl[1] * 1.3 && bb.width >= 120 && !/\n/.test(await ag.innerText()), [bb, tl]);
    }
  }
  if (w === 1280) {
    ok('1280: Details is open and in the left column; the right column starts with the buttons and the Status and Priority controls', await p.locator('#st-sum[open]').count() === 1 && (await p.locator('#st-sum').boundingBox()).x < 100 && await p.locator('.st-top').isVisible() && await p.locator('#st-status').isVisible() && await p.locator('#st-pri').isVisible());
    ok('1280: the phone header, Change status and the sticky bar are not shown', !(await p.locator('.st-mh').isVisible()) && !(await p.locator('.st-mtop').isVisible()) && !(await p.locator('#st-sbar').isVisible()));
    { const st = await p.locator('#st-status').evaluate((el) => { const cs = getComputedStyle(el); const c = document.createElement('canvas').getContext('2d'); c.font = cs.font; const txt = el.options[el.selectedIndex].text; return { txt, need: c.measureText(txt).width, box: el.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight), right: el.getBoundingClientRect().right, col: el.closest('.r').getBoundingClientRect().right }; });
      ok('1280: the Status select shows its whole status (Pending · Requester reply (now)), with room for its arrow (24px), within its column (Release & QA 23006, PM condition 4)', /Pending · Requester reply \(now\)/.test(st.txt) && st.need + 24 <= st.box && st.right <= st.col + 1, st); }
    await p.locator('#st-status').selectOption('action_done');
    ok('1280: choosing a status opens the panel asking only for a reason (the engine needs nothing more); Cancel closes it', await p.locator('#st-mvp.on').count() === 1 && await p.locator('#mv-reason').isVisible() && !(await p.locator('[data-need=kind]').isVisible()) && !(await p.locator('[data-need=owner]').isVisible()));
    await p.locator('[data-st=cancel]').click(); ok('1280: Cancel closes the panel and puts the control back', await p.locator('#st-mvp.on').count() === 0 && (await p.locator('#st-status').inputValue()) === '');
    const nrow = await p.locator('#st-thread tr.hrow:not(.sys)').count(); const nsys = await p.locator('#st-thread tr.hrow.sys').count();   // #2527 r3b (B2): system steps wait behind their switch
    ok('1280: tasks and thread are open; only the latest 3 thread rows show, and "Show all (n)" is drawn because entries are hidden', await p.locator('#st-tasks[open]').count() === 1 && await p.locator('#st-thread[open]').count() === 1 && await p.locator('#st-thread tr.hrow:visible').count() === 3 && nrow > 3 && await p.locator('[data-st=all]').isVisible() && (await p.locator('[data-st=all]').innerText()) === 'Show older lines');
    ok('1280: the "Latest:" line of the folded bar is not shown on desktop', !(await p.locator('#st-thread .latest').isVisible()));
    await p.locator('[data-st=all]').click(); ok('1280: Show older lines reveals every row but the system steps, and the link goes', await p.locator('#st-thread tr.hrow:visible').count() === nrow && !(await p.locator('[data-st=all]').isVisible()));
    if (nsys) { await p.locator('[data-st=sys]').check(); ok('1280: System steps too shows them as well (B2)', await p.locator('#st-thread tr.hrow:visible').count() === nrow + nsys); await p.locator('[data-st=sys]').uncheck(); ok('1280: and unticked hides them again', await p.locator('#st-thread tr.hrow:visible').count() === nrow); }
    { const tg = p.locator('#st-thread tr.hrow:visible [data-st=tg]').first(); await tg.click(); ok('1280: a line\'s ▾ opens its raw record (B2)', (await tg.getAttribute('aria-expanded')) === 'true' && /^Line \d+ · /.test(await p.locator('#st-thread tr.tdet:visible .raw').first().innerText())); await tg.click(); }
    await p.locator('#st-sum > summary').click(); ok('1280: a panel folds (Details closes)', await p.locator('#st-sum[open]').count() === 0);
  } else {
    ok('390: the phone header shows the number, badge and status; the desktop title and top row are not shown', await p.locator('.st-mh').isVisible() && await p.locator('.st-mh b').isVisible() && !(await p.locator('.st-ttl').isVisible()) && !(await p.locator('#st-status').isVisible()));
    ok('390: Details is folded and runs the full width; Request, tasks and thread are full-width panels', await p.locator('#st-sum[open]').count() === 0 && (await p.locator('#st-sum > summary').boundingBox()).width > 380 && (await p.locator('#st-tasks').boundingBox()).width > 380);
    ok('390: the sticky bar has two buttons (Save, Mark Done) and a ⋯ menu (Escalate, Respond), each 44px tall', await p.locator('#st-sbar').isVisible() && await p.locator('#st-sbar > .st-b').count() === 2 && await p.locator('#st-sbar details.more').count() === 1 && await p.locator('#st-sbar > .st-b').evaluateAll((a) => a.every((x) => Math.round(x.getBoundingClientRect().height) >= 44)) && Math.round((await p.locator('#st-sbar details.more > summary').boundingBox()).height) >= 44);
    {
      const nr = await p.locator('#st-thread tr.hrow:not(.sys)').count();
      ok('390: the thread is folded and its bar shows only the latest entry ("Latest: …")', await p.locator('#st-thread[open]').count() === 0 && await p.locator('#st-thread .latest').isVisible() && /^Latest: /.test(await p.locator('#st-thread .latest').innerText()));
      await p.locator('#st-thread > summary').click(); await p.waitForTimeout(250);
      ok('390: opened, only the latest entry shows, with "Show older lines" because the rest are hidden', await p.locator('#st-thread tr.hrow:visible').count() === 1 && nr > 1 && await p.locator('[data-st=all]').isVisible() && (await p.locator('[data-st=all]').innerText()) === 'Show older lines' && !(await p.locator('#st-thread .latest').isVisible()) && await sw());
      await p.locator('[data-st=all]').click(); ok('390: Show all reveals every entry; no sideways scroll', await p.locator('#st-thread tr.hrow:visible').count() === nr && await sw());
    }
    await p.locator('[data-st=mvopen]').click(); await p.locator('#st-status-m').selectOption('action_done');
    ok('390: Change status opens the panel with its own select; no sideways scroll', await p.locator('#st-mvp.on').count() === 1 && await p.locator('#st-status-m').isVisible() && await sw());
    await p.locator('#st-sum > summary').click(); ok('390: Details opens; Category and Area selects fit; no sideways scroll', await p.locator('#st-sum[open]').count() === 1 && await sw());
    const bx = await p.locator('#st-req').boundingBox(); ok('390: panels run edge to edge (<= 4px each side)', bx.x <= 4 && 390 - (bx.x + bx.width) <= 4, bx);
  }
  await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
