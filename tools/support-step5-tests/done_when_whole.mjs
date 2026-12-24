// #21221 (Work #2387): the ticket page's Done-when box in Chromium at 1280 and 390. A 9-item, ~3,500-character Done-when pasted into the box is
// kept whole (no 2,000 maxlength cut), the size line counts it live, Save Done-when stores it whole through /api/support.php → applyActions,
// and a Done-when over Verify's read shows its held note; no sideways scroll at 390, no browser dialog, no page error. Screenshots are the mockup.
// done_when_whole.php writes the copy and its router first.
//   node done_when_whole.mjs <out dir from done_when_whole.php> [shots dir]
import { createRequire } from 'module';
import { spawn } from 'child_process';
import fs from 'fs';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2]; const shots = process.argv[3] || '';
const cfg = JSON.parse(fs.readFileSync(dir + '/dww.json', 'utf8'));
let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const port = 9100 + Math.floor(Math.random() * 200);
const srv = spawn('php', ['-S', '127.0.0.1:' + port, cfg.root + '/router.php'], { cwd: cfg.root, env: { ...process.env }, stdio: 'ignore' });
await new Promise(r => setTimeout(r, 700));
const base = 'http://127.0.0.1:' + port;
const b = await chromium.launch();
const shot = async (p, name, sel) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); const l = p.locator(sel).first(); await l.scrollIntoViewIfNeeded(); await l.screenshot({ path: `${shots}/${name}.png` }); } };
const openAll = p => p.evaluate(() => document.querySelectorAll('details').forEach(d => { d.open = true; }));
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
try {
  for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 });
    await ctx.addCookies([{ name: 'T_ROLE', value: 'founder', url: base }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('dialog', d => { errs.push('browser dialog: ' + d.message()); d.dismiss(); });
    await p.goto(base + '/ticket/' + cfg.tickets[String(w)]); await p.waitForLoadState('networkidle');
    ok(w + ': "Done-when now" lists 9 items', (await p.locator('#st-dwnow li').count()) === 9);
    ok(w + ': the box takes 8,000 characters', (await p.getAttribute('#dw-text', 'maxlength')) === '8000');
    await openAll(p); await p.click('[data-st=dwedit]');
    const longer = cfg.dw9 + '\n10. One more check: the page at 390 has no sideways scroll.';
    await p.fill('#dw-text', longer);
    ok(w + ': a ~3,600-character paste is kept whole in the box', (await p.inputValue('#dw-text')) === longer, (await p.inputValue('#dw-text')).length);
    const size = (await p.textContent('#dw-size')).trim();
    ok(w + ': the size line counts it live (characters of 8,000, 10 items)', /of 8,000 characters, 10 items$/.test(size), size);
    await shot(p, 'donewhen-box-' + w, '#st-dwform');
    await p.fill('#dw-cite', 'Work #2387 move 21249'); await p.fill('#dw-why', 'the full Done-when, read whole');
    await p.click('[data-st=dwapply]'); await p.waitForTimeout(900);
    await p.goto(base + '/ticket/' + cfg.tickets[String(w)]); await p.waitForLoadState('networkidle');
    ok(w + ': saved whole: "Done-when now" lists 10 items', (await p.locator('#st-dwnow li').count()) === 10);
    await openAll(p); await p.click('[data-st=dwedit]'); await p.fill('#dw-text', Array.from({ length: 21 }, (_, i) => (i + 1) + '. check ' + (i + 1)).join('\n'));
    const over = (await p.textContent('#dw-size')).trim();
    ok(w + ': 21 items: the size line says Verify reads up to 20, before Save', /: Verify reads up to 20 items$/.test(over), over);
    await shot(p, 'donewhen-over-' + w, '#st-dwform');
    await p.click('[data-st=dwcancel]');
    ok(w + ': no sideways scroll', await noScroll(p));
    await p.goto(base + '/ticket/' + cfg.held); await p.waitForLoadState('networkidle'); await openAll(p);
    ok(w + ': a held Done-when says so under "Done-when now"', /Verify reads only part of it, so it is held: the Done-when has 23 items/.test(await p.textContent('#st-dwnow')));
    await shot(p, 'donewhen-held-' + w, '#st-dwnow');
    ok(w + ': no sideways scroll (held)', await noScroll(p));
    ok(w + ': no page error, no browser dialog', errs.length === 0, errs);
    await ctx.close();
  }
} finally { await b.close(); srv.kill(); }
console.log('\n' + n + ' checks, ' + fails + ' failed'); process.exit(fails ? 1 : 0);
