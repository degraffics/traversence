// #2563 (support queue release 3c; design #2487 B15): the title's pencil in Chromium at 1280 and 390, through the page → /api/support.php → the
// one applier: the form opens by the heading and inside the width; Save title wants a reason; the new title is the heading, the phone's title
// and the tab after the reload; the thread keeps the old and new title and the reason; Undo (with its reason) brings the old one back; Esc and
// Cancel close the form; a private ticket shows staff outside it no pencil and only its number in the tab. support_title_edit.php writes the copy.
//   node support_title_edit.mjs <out dir from support_title_edit.php | <site root>/app> [shots dir]
import { createRequire } from 'module';
import { spawn, execFileSync } from 'child_process';
import fs from 'fs'; import path from 'path'; import os from 'os';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
let dir = process.argv[2]; const shots = process.argv[3] || '';
if (!fs.existsSync(dir + '/ttl.json')) {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'ttl-'));
  execFileSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'support_title_edit.php'), dir, path.dirname(dir) + '/website', out], { stdio: ['ignore', 'ignore', 'inherit'] });
  dir = out;
}
const cfg = JSON.parse(fs.readFileSync(dir + '/ttl.json', 'utf8'));
let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const port = 8900 + Math.floor(Math.random() * 90);
const srv = spawn('php', ['-S', '127.0.0.1:' + port, cfg.root + '/router.php'], { cwd: cfg.root, env: { ...process.env }, stdio: 'ignore' });
await new Promise(r => setTimeout(r, 700));
const base = 'http://127.0.0.1:' + port;
const b = await chromium.launch();
const shot = async (p, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.waitForTimeout(800); await p.screenshot({ path: `${shots}/${name}.png`, fullPage: true }); } };
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const newest = p => p.locator('#st-thread tbody tr.hrow').first();
const reload = async p => { await p.waitForEvent('load', { timeout: 8000 }).catch(() => {}); await p.waitForLoadState('networkidle'); };
const openThread = p => p.evaluate(() => { const d = document.getElementById('st-thread'); if (d) d.open = true; });
const NEW = { 1280: "New hours don't show", 390: "New hours don't show on the page" };
let was = cfg.was;
try {
  for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 });
    await ctx.addCookies([{ name: 'T_ROLE', value: 'pm', url: base }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('dialog', d => { errs.push('browser dialog: ' + d.message()); d.dismiss(); });
    await p.goto(base + '/ticket/' + cfg.ticket); await p.waitForLoadState('networkidle');
    const head = w === 1280 ? p.locator('#st-h1') : p.locator('.st-mtt');
    const pen = p.locator('[data-st=ttledit]:visible');
    ok(`${w}: one pencil shows, beside the title, named "Change the title"`, await pen.count() === 1 && (await pen.getAttribute('aria-label')) === 'Change the title' && await head.isVisible());
    const hb = await head.boundingBox(), pb = await pen.boundingBox();
    ok(`${w}: the pencil sits on the title's line, right of it`, pb.x >= hb.x + hb.width - 2 && Math.abs((pb.y + pb.height / 2) - (hb.y + hb.height / 2)) < hb.height, { hb, pb });
    ok(`${w}: the pencil is at least 30px (R23's round icon action)`, pb.width >= 30 && pb.height >= 30, pb);
    await shot(p, `${w}-0-ticket`);
    await pen.click();
    const form = p.locator('#st-ttlform');
    ok(`${w}: the pencil opens the form under the title, the title box filled in and focused`, await form.isVisible() && (await p.locator('#ttl-v').inputValue()) === was && await p.evaluate(() => document.activeElement && document.activeElement.id === 'ttl-v'));
    const fb = await form.boundingBox(); const hb2 = await head.boundingBox();
    ok(`${w}: the form is inside the width and under the title; no sideways scroll`, fb.x >= 0 && fb.x + fb.width <= w && fb.y >= hb2.y + hb2.height - 1 && await noScroll(p), { fb, hb2 });
    await p.keyboard.press('Escape');
    ok(`${w}: Esc closes the form`, !(await form.isVisible()));
    await pen.click(); await p.locator('[data-st=ttlcancel]').click();
    ok(`${w}: Cancel closes it, and the pencil has the focus again`, !(await form.isVisible()) && await p.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-st') === 'ttledit'));
    await pen.click(); await p.locator('#ttl-v').fill(NEW[w]); await p.locator('[data-st=ttlapply]').click();
    const note = p.locator('[data-st-ttl]');
    ok(`${w}: Save title with no reason asks for it in the form; nothing is sent`, await note.isVisible() && /Say why: it is kept on the thread\./.test(await note.innerText()) && (await head.innerText()) === was);
    await p.locator('#ttl-why').fill("the first one didn't say what is wrong");
    ok(`${w}: typing the reason clears the ask`, !(await note.isVisible()));
    await shot(p, `${w}-1-form`);
    await Promise.all([reload(p), p.locator('[data-st=ttlapply]').click()]);
    ok(`${w}: after Save title the heading is the new title`, (await (w === 1280 ? p.locator('#st-h1') : p.locator('.st-mtt')).innerText()) === NEW[w], await head.innerText());
    ok(`${w}: the tab reads the new title and the number`, (await p.title()).startsWith(NEW[w] + ' · TRV-'), await p.title());
    await openThread(p);
    const line = await newest(p).innerText();
    ok(`${w}: What has happened keeps the old title, the new one and the reason (B15)`, line.includes(`changed the title from "${was}" to "${NEW[w]}"`) && !line.includes('set_field') && line.includes("(why: the first one didn't say what is wrong)"), line);
    const u = newest(p).locator('[data-st=undo]');
    ok(`${w}: its line offers Undo; no sideways scroll`, await u.count() === 1 && await noScroll(p));
    await newest(p).scrollIntoViewIfNeeded(); await shot(p, `${w}-2-saved`);
    await u.click();
    const box = p.locator('form.tv-ask'); await box.waitFor({ timeout: 3000 });
    ok(`${w}: Undo asks why in the site's own box (R24)`, await box.isVisible());
    await box.locator('.tv-ask-in').fill('back as it was'); await Promise.all([reload(p), box.locator('button.yes').click()]);
    await openThread(p);
    const h2 = await (w === 1280 ? p.locator('#st-h1') : p.locator('.st-mtt')).innerText();
    ok(`${w}: after Undo the old title is the heading again, and the Undo is its own line; the first is marked Undone`, h2 === was && (await newest(p).innerText()).includes(`changed the title back from "${NEW[w]}" to "${was}" (Undo; why: back as it was)`) && await p.locator('#st-thread .chip', { hasText: 'Undone' }).count() >= 1, h2);
    await shot(p, `${w}-3-undone`);
    ok(`${w}: no script error and no browser dialog`, errs.length === 0, errs);
    // a private ticket, read by a Support agent outside it
    const ctx2 = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 });
    await ctx2.addCookies([{ name: 'T_ROLE', value: 'staff', url: base }]);
    const q = await ctx2.newPage(); await q.goto(base + '/ticket/' + cfg.private); await q.waitForLoadState('networkidle');
    ok(`${w} private: staff outside it get no pencil, and the tab is its number alone`, await q.locator('[data-st=ttledit]').count() === 0 && /^Support ticket TRV-/.test(await q.title()), await q.title());
    await shot(q, `${w}-4-private-outside`);
    await ctx.close(); await ctx2.close();
  }
} finally { await b.close(); srv.kill(); }
console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
