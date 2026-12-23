// #2263 B2: Verify now in Chromium at 1280 and 390, through the page → /api/support.php → SupportRun::verifyNow (GitHub stood in: each dispatch
// lands in <copy>/sent.jsonl), then the code's result (what support_verify.py ticket --record writes) applied as the push's ping does (/back →
// SupportRun::fromGit → the one applier's 'verify'): one thread line per item, and the status follows (here: one No-go → Resolving, that item a task).
// b2_verify.php writes the copy and its router first.
//   node b2_verify.mjs <out dir from b2_verify.php | <site root>/app> [shots dir]
import { createRequire } from 'module';
import { spawn, execFileSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import os from 'os';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
let dir = process.argv[2]; const shots = process.argv[3] || '';
if (!fs.existsSync(dir + '/b2.json')) {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'b2-'));
  execFileSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'b2_verify.php'), dir, path.dirname(dir) + '/website', out], { stdio: ['ignore', 'ignore', 'inherit'] });
  dir = out;
}
const cfg = JSON.parse(fs.readFileSync(dir + '/b2.json', 'utf8'));
let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const port = 8900 + Math.floor(Math.random() * 200);
const srv = spawn('php', ['-S', '127.0.0.1:' + port, cfg.root + '/router.php'], { cwd: cfg.root, env: { ...process.env }, stdio: 'ignore' });
await new Promise(r => setTimeout(r, 700));
const base = 'http://127.0.0.1:' + port;
const b = await chromium.launch();
const shot = async (p, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.screenshot({ path: `${shots}/${name}.png`, fullPage: true }); } };
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const openAll = p => p.evaluate(() => document.querySelectorAll('#st details').forEach(d => { d.open = true; }));
const sent = () => fs.existsSync(cfg.root + '/sent.jsonl') ? fs.readFileSync(cfg.root + '/sent.jsonl', 'utf8').trim().split('\n').filter(Boolean).map(l => JSON.parse(l)) : [];
try {
  for (const w of [1280, 390]) {
    const id = cfg.tickets[String(w)];
    const ctx = await b.newContext({ viewport: { width: w, height: 900 } });
    await ctx.addCookies([{ name: 'T_ROLE', value: 'founder', url: base }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('dialog', d => { errs.push('browser dialog: ' + d.message()); d.dismiss(); });
    // the ticket with no Done-when: greyed, its reason as its title
    await p.goto(base + '/ticket/' + cfg.none); await p.waitForLoadState('networkidle');
    const sel = w < 768 ? '.st-sbar [data-st=verify]' : '.st-acts [data-st=verify]';   // the phone has it under ⋯ (with Escalate, Respond, Record ruling)
    const menu = async () => { if (w < 768) await p.locator('.st-sbar details.more > summary').click(); };
    await menu();
    const g = p.locator(sel);
    ok(`${w}: with no Done-when, Verify now is shown greyed with its reason (R14, R23)`, await g.count() === 1 && await g.isVisible() && await g.isDisabled() && (await g.getAttribute('title')).startsWith('It has no Done-when to verify'));
    await p.goto(base + '/ticket/' + id); await p.waitForLoadState('networkidle');
    await menu();
    const v = p.locator(sel); const box = await v.boundingBox();
    ok(`${w}: Verify now is live (after Mark Done; under ⋯ on the phone), whole on the screen, at least 30px tall; no sideways scroll`, await v.isVisible() && await v.isEnabled() && box && box.x >= 0 && box.x + box.width <= w && box.height >= 30 && await noScroll(p), box);
    await shot(p, `${w}-1-verify-now`);
    const before = sent().length;
    await Promise.all([p.waitForEvent('load', { timeout: 8000 }).catch(() => {}), v.click()]);
    await p.waitForLoadState('networkidle');
    const s = sent().slice(before); const call = s.length ? s[0][1].call : '';
    ok(`${w}: one press sends one support-verify for this ticket, with its two items`, s.length === 1 && s[0][0] === 'support-verify' && +s[0][1].ticket === id && JSON.parse(s[0][1].items).length === 2, s);
    await openAll(p);
    const th = await p.locator('#st-thread').textContent();
    ok(`${w}: the thread says it was sent by code and runs while the queue is paused`, th.includes('Verify sent by code (call ' + call + ')') && th.includes('Verify runs by code, not as a task, so the pause does not hold it'), th.slice(0, 400));
    const g2 = p.locator(sel).first();
    ok(`${w}: while it runs, Verify now is greyed naming its call`, await g2.isDisabled() && (await g2.getAttribute('title')).includes(call));
    // the code's result comes back (one Go, one No-go): applied as the push's ping does
    const it = JSON.parse(s[0][1].items);
    const r = await p.evaluate(async (m) => (await fetch('/back', { method: 'POST', body: JSON.stringify(m) })).json(), { n: 1000 + w, event: 'verify_ticket', ticket: id, task: 0, call, run: 'https://github.com/x/actions/runs/' + w, session: 'support-live-read (workflow run ' + w + ')', evidence: 'item 1 Go; item 2 No-go',
      items: [{ n: 1, item: it[0].text, verdict: 'Go', evidence: '/admin/dashboard/support/2 at 1280: read, "Verify now" on it, no sideways scroll; at 390: read' }, { n: 2, item: it[1].text, verdict: 'No-go', evidence: '/admin/dashboard/support/' + id + ' at 390: read; missing or failed: "layout: no sideways scroll"' }] });
    ok(`${w}: the result is applied through the one applier`, Array.isArray(r) && r[0].includes('applied: Verify by code (call ' + call + ')'), r);
    await p.reload(); await p.waitForLoadState('networkidle'); await openAll(p);
    const th2 = await p.locator('#st-thread').textContent(); const sum = await p.locator('#st-sum').textContent(); const tasks = await p.locator('#st-tasks').textContent();   // textContent: older rows fold under Show all
    ok(`${w}: each item has its own line with its verdict and evidence`, th2.includes('Verify item 1 of 2 (call ' + call + '): Go:') && th2.includes('Verify item 2 of 2 (call ' + call + '): No-go:') && th2.includes('Evidence: /admin/dashboard/support/'), th2.slice(0, 600));
    ok(`${w}: the status followed by code: back to Resolving, and the No-go item is a task`, /Status\s*Resolving/.test(sum) && tasks.includes('Done-when item 2 (Verify No-go, call ' + call + ')'), [sum.slice(0, 300), tasks.slice(0, 300)]);
    ok(`${w}: after the result, still no sideways scroll; no script error and no browser dialog (R24)`, await noScroll(p) && errs.length === 0, errs);
    await shot(p, `${w}-2-results`);
    await ctx.close();
  }
} finally { await b.close(); srv.kill(); }
console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
