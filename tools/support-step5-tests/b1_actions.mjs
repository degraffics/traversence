// #2263 Release B1: the ticket page's four actions in Chromium at 1280 and 390, each through the page → /api/support.php → the one applier,
// each leaving its thread line and its Undo; then the Undo itself. b1_actions.php writes the copy and its router first.
//   node b1_actions.mjs <out dir from b1_actions.php | <site root>/app> [shots dir]
import { createRequire } from 'module';
import { spawn } from 'child_process';
import fs from 'fs';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import { execFileSync } from 'child_process';
import path from 'path';
import os from 'os';
// given <root>/app (the release check), it runs b1_actions.php first into a temporary out dir; given an out dir, it uses what is there
let dir = process.argv[2]; const shots = process.argv[3] || '';
if (!fs.existsSync(dir + '/b1.json')) {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'b1-'));
  execFileSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'b1_actions.php'), dir, path.dirname(dir) + '/website', out], { stdio: ['ignore', 'ignore', 'inherit'] });
  dir = out;
}
const cfg = JSON.parse(fs.readFileSync(dir + '/b1.json', 'utf8'));
let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const port = 8700 + Math.floor(Math.random() * 200);
const srv = spawn('php', ['-S', '127.0.0.1:' + port, cfg.root + '/router.php'], { cwd: cfg.root, env: { ...process.env }, stdio: 'ignore' });
await new Promise(r => setTimeout(r, 700));
const base = 'http://127.0.0.1:' + port;
const b = await chromium.launch();
const shot = async (p, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.screenshot({ path: `${shots}/${name}.png`, fullPage: true }); } };
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
// the newest thread line (the thread is newest first)
const newest = p => p.locator('#st-thread tbody tr.hrow').first();
const reload = async p => { await p.waitForEvent('load', { timeout: 8000 }).catch(() => {}); await p.waitForLoadState('networkidle'); };
const openThread = async (p) => { await p.evaluate(() => { const d = document.getElementById('st-thread'); if (d) d.open = true; }); };
const undoNewest = async (p, w, what, why) => {
  await openThread(p);
  const u = newest(p).locator('[data-st=undo]');
  ok(`${w} ${what}: its newest thread line offers Undo`, await u.count() === 1 && await u.isEnabled());
  await u.click();
  const box = p.locator('form.tv-ask'); await box.waitFor({ timeout: 3000 });
  ok(`${w} ${what}: Undo asks why, in the site's own box (never a browser dialog, R24); no sideways scroll`, await box.isVisible() && await noScroll(p));
  await box.locator('.tv-ask-in').fill(why); await Promise.all([reload(p), box.locator('button.yes').click()]);
  await openThread(p);
  ok(`${w} ${what}: the Undo is its own line, and the line it undid is marked Undone`, (await newest(p).innerText()).includes('undo: line #') && await p.locator('#st-thread .chip', { hasText: 'Undone' }).count() >= 1);
};
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 } });
  await ctx.addCookies([{ name: 'T_ROLE', value: 'founder', url: base }]);
  const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('dialog', d => { errs.push('browser dialog: ' + d.message()); d.dismiss(); });
  const url = base + '/ticket/' + cfg.ticket;
  await p.goto(url); await p.waitForLoadState('networkidle');
  ok(`${w}: the page draws, no sideways scroll`, await p.locator('#st').count() === 1 && await noScroll(p));
  await shot(p, `${w}-0-ticket`);
  // DETAILS: one line per row; the Done-when's text in its fold, nothing clipped (incidents 20563, 20568)
  await p.evaluate(() => { document.getElementById('st-sum').open = true; });
  const dwRow = p.locator('#st-sum td.dw');
  const rowH = (await dwRow.boundingBox()).height;
  ok(`${w} DETAILS: the Done-when row is one line ("1 item · from the ticket", ▾ and ✎), not the text stacked`, (await dwRow.innerText()).includes('1 item · from the ticket') && rowH <= 48, rowH);
  const clipped = await p.evaluate(() => [...document.querySelectorAll('#st-sum td, #st-sum td *')].filter(e => e.offsetParent !== null && (e.scrollWidth > e.clientWidth + 1) && getComputedStyle(e).overflow !== 'visible').map(e => e.className || e.tagName));
  const outside = await p.evaluate(() => { const t = document.querySelector('#st-sum').getBoundingClientRect(); return [...document.querySelectorAll('#st-sum td > *')].filter(e => e.offsetParent !== null).filter(e => { const r = e.getBoundingClientRect(); return r.right > t.right + 1 || r.left < t.left - 1; }).map(e => e.outerHTML.slice(0, 80)); });
  const cutSel = await p.evaluate(() => [...document.querySelectorAll('#st-sum select')].filter(e => e.offsetParent !== null).filter(e => { const c = document.createElement('canvas').getContext('2d'); const st = getComputedStyle(e); c.font = st.fontWeight + ' ' + st.fontSize + ' ' + st.fontFamily; return c.measureText(e.options[e.selectedIndex].text).width > e.clientWidth - 26; }).map(e => e.options[e.selectedIndex].text));
  ok(`${w} DETAILS: nothing clipped (a select's chosen value shows whole) and no control past the panel's edge`, clipped.length === 0 && outside.length === 0 && cutSel.length === 0, { clipped, outside, cutSel });
  await p.locator('[data-st=dwtg]').click();
  ok(`${w} DETAILS: ▾ opens the fold with the whole Done-when`, await p.locator('#st-dwf').isVisible() && (await p.locator('#st-dwf').innerText()).includes('The Founder can do all four actions at 1280 and 390'));
  const ic = await p.locator('[data-st=dwedit]').boundingBox();
  ok(`${w} DETAILS: ✎ is a 30px round icon action`, Math.round(ic.width) === 30 && Math.round(ic.height) === 30, ic);

  // 1. ✎ Done-when, with its citation and reason
  await p.locator('[data-st=dwedit]').click();
  ok(`${w} Done-when: ✎ opens its form in place, in the viewport`, await p.locator('#st-dwform').isVisible() && await noScroll(p));
  await p.locator('#dw-text').fill('The Founder can do all four actions at 1280 and 390\nVerify now records per-item results');
  await p.locator('[data-st=dwapply]').click();
  ok(`${w} Done-when: no citation: the form says so in place and nothing is sent`, (await p.locator('[data-st-dw]').innerText()).includes('ruling or approval'));
  await p.locator('#dw-cite').fill('#2263 move 20636'); await p.locator('#dw-why').fill(`the plan's second item (${w})`);
  await shot(p, `${w}-1-donewhen-form`);
  await Promise.all([reload(p), p.locator('[data-st=dwapply]').click()]);
  await p.evaluate(() => { document.getElementById('st-sum').open = true; });
  ok(`${w} Done-when: saved: the row reads "2 items"`, (await p.locator('#st-sum td.dw').innerText()).includes('2 items'));
  await openThread(p);
  ok(`${w} Done-when: its thread line holds the old value and the citation`, (await newest(p).innerText()).includes('(was: The Founder can do all four actions at 1280 and 390) (cite: #2263 move 20636)'));
  await shot(p, `${w}-2-donewhen-line`);
  await undoNewest(p, w, 'Done-when', 'checking the Undo');
  await p.evaluate(() => { document.getElementById('st-sum').open = true; });
  ok(`${w} Done-when: after Undo the row reads "1 item" again`, (await p.locator('#st-sum td.dw').innerText()).includes('1 item'));

  // 2. Tier (the Founder may)
  await p.locator('[data-st=tieredit]').click();
  ok(`${w} Tier: ✎ opens its form in place`, await p.locator('#st-tierform').isVisible() && await noScroll(p));
  await p.locator('#tier-v').selectOption('4'); await p.locator('#tier-why').fill(`a high-risk area (${w})`);
  await Promise.all([reload(p), p.locator('[data-st=tierapply]').click()]);
  ok(`${w} Tier: now IV`, (await p.locator('#st-tierv').textContent()) === 'IV');
  await openThread(p);
  ok(`${w} Tier: its line says II → IV (was: II)`, (await newest(p).innerText()).includes('set tier II → IV (was: II)'));
  await undoNewest(p, w, 'Tier', 'checking the Undo');
  ok(`${w} Tier: after Undo it is II again`, (await p.locator('#st-tierv').textContent()) === 'II');

  // 3. Withdraw task (in the task's fold)
  await p.evaluate(() => { document.getElementById('st-tasks').open = true; });
  const row = p.locator('#st-tasks tr.trow').nth(1);
  await row.locator('[data-st=tg]').click();
  const wd = p.locator('#st-tasks tr.tdet').nth(1).locator('[data-st=twd]');
  ok(`${w} Withdraw: the task's fold offers "Withdraw task"; one-line row, no sideways scroll`, await wd.isVisible() && await noScroll(p) && (await row.boundingBox()).height <= 60, (await row.boundingBox()).height);
  await shot(p, `${w}-3-withdraw-fold`);
  await wd.click();
  const box = p.locator('form.tv-ask'); await box.waitFor({ timeout: 3000 });
  await box.locator('button.yes').click();
  ok(`${w} Withdraw: an empty reason keeps the box open with the site's notice`, await box.isVisible());
  await box.locator('.tv-ask-in').fill('the first task covers it');
  await Promise.all([reload(p), box.locator('button.yes').click()]);
  // #2263 move 20666: a withdrawn task is a finished leftover: it folds away under "Finished hand-offs" (closed), its chip there reads Withdrawn
  ok(`${w} Withdraw: the task moves into the closed "Withdrawn" fold ("set aside, not counted", #2527 r3b B9), its chip reading Withdrawn`, !(await p.locator('#st-twd').evaluate((d) => d.open)) && (await p.locator('#st-twd tr.trow .chip').first().textContent()) === 'Withdrawn' && /set aside, not counted/.test(await p.locator('#st-twd > summary').textContent()));
  await undoNewest(p, w, 'Withdraw', 'it is needed after all');
  ok(`${w} Withdraw: after Undo the task is Queued again`, (await p.locator('#st-tasks tr.trow').nth(1).locator('.chip').innerText()) === 'Queued');

  // 4. Record ruling: the quoted words, who and when
  if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar [data-st=ruling]').click(); }
  else await p.locator('.st-acts [data-st=ruling]').click();
  ok(`${w} Ruling: Record ruling opens its form, "when" filled with now, in the viewport`, await p.locator('#st-rl').isVisible() && (await p.locator('#rl-at').inputValue()).length >= 16 && await noScroll(p));
  await p.locator('#rl-text').fill('Yes it matches. So go, push to live asap.'); await p.locator('#rl-by').fill('Jason (the Founder)');
  await p.locator('#rl-at').fill('2026-12-23T09:50'); await p.locator('#rl-cite').fill('#2263 move 20636');
  await p.locator('[data-st=rlapply]').click();
  ok(`${w} Ruling: no reason: the form says so in place`, (await p.locator('[data-st-rl]').innerText()).includes('Say why'));
  await p.locator('#rl-why').fill(`his approval of the plan (${w})`);
  await shot(p, `${w}-4-ruling-form`);
  await Promise.all([reload(p), p.locator('[data-st=rlapply]').click()]);
  await openThread(p);
  const rl = await newest(p).innerText();
  ok(`${w} Ruling: its line has the quoted words, who, when (a labelled <time>) and the cite`, rl.includes('ruling: by Jason (the Founder), ') && rl.includes(': "Yes it matches. So go, push to live asap." (cite: #2263 move 20636)') && await newest(p).locator('time[data-tv-time]').count() === 2, rl);
  await shot(p, `${w}-5-ruling-line`);
  await undoNewest(p, w, 'Ruling', 'recorded twice');
  ok(`${w}: no script errors and no browser dialogs`, errs.length === 0, errs);
  await shot(p, `${w}-6-after`);
  await ctx.close();

  // anyone else: the tier's ✎ is greyed with the reason (R14, R23)
  const c2 = await b.newContext({ viewport: { width: w, height: 900 } }); await c2.addCookies([{ name: 'T_ROLE', value: 'staff', url: base }]);
  const q = await c2.newPage(); await q.goto(url); await q.waitForLoadState('networkidle'); await q.evaluate(() => { document.getElementById('st-sum').open = true; });
  const te = q.locator('[data-st=tieredit]');
  ok(`${w} staff: the tier's ✎ is shown, greyed, with "Only the Project Manager or the Founder sets the tier"`, await te.isVisible() && await te.isDisabled() && (await te.getAttribute('title')).startsWith('Only the Project Manager or the Founder'));
  await c2.close();
}
await b.close(); srv.kill();
console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
